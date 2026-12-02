<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Enums\Auth\Portal;
use App\Exceptions\ApiException;
use App\Models\AdminUser\AdminUser;
use App\Models\User\User;
use App\Services\Audit\AuditLogger;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;

/**
 * TOTP (RFC 6238) via pragmarx/google2fa, a reviewed library. Replaces the
 * consultancy's hand-written Authenticator (see docs/reuse-register.md).
 *
 *  - Secrets are generated server-side, encrypted at rest (model cast), and
 *    rendered as a QR code LOCALLY. They are never sent to a third-party QR API.
 *  - Replay protection: the accepted time step is stored in
 *    `last_mfa_counter`; verification runs under a row lock and only accepts
 *    steps strictly newer than the stored one.
 *  - Recovery codes: shown once, stored as HMAC-SHA256 hashes inside the
 *    encrypted column, consumed atomically.
 */
final class MfaService
{
    public const string ENROLLMENT = 'sathi.mfa_enrollment';

    public function __construct(
        private readonly Google2FA $google2fa,
        private readonly Session $session,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Starts (or restarts) enrollment: the candidate secret lives only in the
     * session, encrypted, until a valid code confirms it.
     *
     * @return array{secret: string, otpauth_url: string, qr_svg: string}
     */
    public function startEnrollment(Portal $portal, User|AdminUser $identity): array
    {
        if ($identity->is_mfa_enabled) {
            throw ApiException::conflict('Two-factor authentication is already enabled.', 'MFA_ALREADY_ENABLED');
        }

        $secret = $this->google2fa->generateSecretKey(32);

        $this->session->put(self::ENROLLMENT, [
            'portal' => $portal->value,
            'id' => (int) $identity->getKey(),
            'secret' => Crypt::encryptString($secret),
            'expires_at' => now()->addSeconds((int) config('sathi.auth.mfa_enrollment_ttl_seconds'))->getTimestamp(),
        ]);

        $otpauth = $this->google2fa->getQRCodeUrl((string) config('app.name'), (string) $identity->email, $secret);

        return [
            'secret' => $secret,
            'otpauth_url' => $otpauth,
            'qr_svg' => $this->qrSvg($otpauth),
        ];
    }

    /**
     * Confirms enrollment with a valid code. Returns fresh recovery codes
     * (plain text, shown once).
     *
     * @return list<string>
     */
    public function confirmEnrollment(Portal $portal, User|AdminUser $identity, string $code): array
    {
        $enrollment = $this->session->get(self::ENROLLMENT);

        if (! is_array($enrollment)
            || $enrollment['portal'] !== $portal->value
            || $enrollment['id'] !== (int) $identity->getKey()
            || $enrollment['expires_at'] < now()->getTimestamp()) {
            throw ApiException::conflict('Start two-factor enrollment again.', 'MFA_ENROLLMENT_EXPIRED');
        }

        $secret = Crypt::decryptString($enrollment['secret']);
        $step = $this->google2fa->verifyKeyNewer($secret, $code, 0, (int) config('sathi.auth.mfa_window'));

        if (! is_int($step)) {
            throw ApiException::invalid('code', 'The code is invalid.', 'MFA_CODE_INVALID');
        }

        [$plainCodes, $hashes] = $this->makeRecoveryCodes();

        DB::transaction(function () use ($identity, $secret, $step, $hashes): void {
            $locked = $identity->newQuery()->lockForUpdate()->findOrFail($identity->getKey());

            if ($locked->is_mfa_enabled) {
                throw ApiException::conflict('Two-factor authentication is already enabled.', 'MFA_ALREADY_ENABLED');
            }

            $locked->forceFill([
                'mfa_secret_code' => $secret,
                'mfa_recovery_codes' => $hashes,
                'is_mfa_enabled' => true,
                'mfa_confirmed_at' => now(),
                'last_mfa_counter' => $step,
            ])->save();

            $this->audit->record(Portal::forIdentity($locked)->value.'.mfa.enabled', $locked, $locked);
        });

        $this->session->forget(self::ENROLLMENT);
        $identity->refresh();

        return $plainCodes;
    }

    /** Verifies a TOTP code with replay protection. */
    public function verifyTotp(User|AdminUser $identity, string $code): bool
    {
        if (! $identity->is_mfa_enabled || preg_match('/^\d{6}$/', $code) !== 1) {
            return false;
        }

        return DB::transaction(function () use ($identity, $code): bool {
            $locked = $identity->newQuery()->lockForUpdate()->findOrFail($identity->getKey());

            $step = $this->google2fa->verifyKeyNewer(
                (string) $locked->mfa_secret_code,
                $code,
                (int) ($locked->last_mfa_counter ?? 0),
                (int) config('sathi.auth.mfa_window'),
            );

            if (! is_int($step)) {
                return false;
            }

            $locked->forceFill(['last_mfa_counter' => $step])->save();
            $identity->setRawAttributes($locked->getAttributes(), true);

            return true;
        });
    }

    /** Consumes one recovery code atomically; each code works exactly once. */
    public function consumeRecoveryCode(User|AdminUser $identity, string $code): bool
    {
        $candidate = $this->hashRecoveryCode($code);

        return DB::transaction(function () use ($identity, $candidate): bool {
            $locked = $identity->newQuery()->lockForUpdate()->findOrFail($identity->getKey());
            $hashes = (array) ($locked->mfa_recovery_codes ?? []);

            foreach ($hashes as $index => $hash) {
                if (hash_equals((string) $hash, $candidate)) {
                    unset($hashes[$index]);
                    $locked->forceFill(['mfa_recovery_codes' => array_values($hashes)])->save();
                    $identity->setRawAttributes($locked->getAttributes(), true);
                    $this->audit->record(Portal::forIdentity($locked)->value.'.mfa.recovery_code_used', $locked, $locked, ['remaining' => count($hashes)]);

                    return true;
                }
            }

            return false;
        });
    }

    /** @return list<string> */
    public function regenerateRecoveryCodes(User|AdminUser $identity): array
    {
        [$plainCodes, $hashes] = $this->makeRecoveryCodes();

        $identity->forceFill(['mfa_recovery_codes' => $hashes])->save();
        $this->audit->record(Portal::forIdentity($identity)->value.'.mfa.recovery_codes_regenerated', $identity, $identity);

        return $plainCodes;
    }

    public function disable(User $user): void
    {
        $user->forceFill([
            'is_mfa_enabled' => false,
            'mfa_secret_code' => null,
            'mfa_recovery_codes' => null,
            'mfa_confirmed_at' => null,
            'last_mfa_counter' => null,
        ])->save();

        $this->audit->record('user.mfa.disabled', $user, $user);
    }

    public function remainingRecoveryCodes(User|AdminUser $identity): int
    {
        return count((array) ($identity->mfa_recovery_codes ?? []));
    }

    /** @return array{0: list<string>, 1: list<string>} plain codes, hashes */
    private function makeRecoveryCodes(): array
    {
        $plain = [];
        for ($i = 0; $i < (int) config('sathi.auth.recovery_code_count'); $i++) {
            $plain[] = implode('-', str_split(strtolower(bin2hex(random_bytes(6))), 4));
        }

        return [$plain, array_map($this->hashRecoveryCode(...), $plain)];
    }

    private function hashRecoveryCode(string $code): string
    {
        $normalized = strtolower(preg_replace('/[^a-z0-9]/i', '', $code) ?? '');

        return hash_hmac('sha256', $normalized, (string) config('app.key'));
    }

    private function qrSvg(string $otpauth): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd)))->writeString($otpauth);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
