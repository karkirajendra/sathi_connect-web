<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Exceptions\ApiException;
use App\Services\AdminUser\AdminProvisioningService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * Protected bootstrap of the FIRST super-admin (blueprint §4.2). Refuses when
 * an active super-admin exists. No password is set or shown: the admin
 * receives an invitation (admin broker) link, sets a password and must enrol
 * MFA on first sign-in.
 */
final class BootstrapSuperAdmin extends Command
{
    protected $signature = 'sathi:admin:bootstrap
        {email : Staff email address}
        {--first-name= : Given name}
        {--last-name= : Family name}
        {--username= : Staff username (lowercase)}';

    protected $description = 'Provision the first SathiConnect super-admin and send an invitation link';

    public function handle(AdminProvisioningService $provisioning): int
    {
        $input = [
            'email' => mb_strtolower(trim((string) $this->argument('email'))),
            'first_name' => (string) ($this->option('first-name') ?? $this->ask('First name')),
            'last_name' => (string) ($this->option('last-name') ?? $this->ask('Last name')),
            'username' => mb_strtolower(trim((string) ($this->option('username') ?? $this->ask('Username')))),
        ];

        $validator = Validator::make($input, [
            'email' => ['required', 'email:rfc', 'max:254', 'unique:admin_users,email'],
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[a-z0-9_.]+$/', 'unique:admin_users,username'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        try {
            $result = $provisioning->bootstrapSuperAdmin($input['email'], $input['first_name'], $input['last_name'], $input['username']);
        } catch (ApiException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Super-admin {$result['admin']->email} created. An invitation email has been queued.");

        // The one-time link is printed only outside production (local mail may be the log driver).
        if (! app()->isProduction()) {
            $this->warn('Local only, one-time invitation link (expires per admin broker):');
            $this->line($result['invitation_url']);
        }

        return self::SUCCESS;
    }
}
