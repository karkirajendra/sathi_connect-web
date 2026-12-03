<?php

declare(strict_types=1);

namespace App\Services\Cms;

use App\Enums\Cms\EnquiryStatus;
use App\Exceptions\ApiException;
use App\Models\AdminUser\AdminUser;
use App\Models\Cms\Enquiry;
use App\Models\Rbac\Role;
use App\Models\User\User;
use App\Notifications\Cms\EnquiryReceivedNotification;
use App\Notifications\Cms\EnquiryReplyNotification;
use App\Services\Audit\AuditLogger;
use App\Support\Rbac\AdminPermissions;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\HttpFoundation\Response;

/**
 * Contact form enquiries. Submission is public (throttled + honeypot); staff
 * read, reply by email, archive or delete. Audit entries carry ids and
 * statuses only — never the enquirer's name, email or message.
 */
final class EnquiryService
{
    public const array SORTS = ['created_at', 'status', 'replied_at'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array{name: string, email: string, phone: ?string, subject: string, message: string} $data */
    public function submit(array $data, ?User $user): Enquiry
    {
        return DB::transaction(function () use ($data, $user): Enquiry {
            $enquiry = new Enquiry;
            $enquiry->forceFill($data + ['status' => EnquiryStatus::New, 'user_id' => $user?->id])->save();
            Notification::send($this->staff(), new EnquiryReceivedNotification($enquiry->id, $enquiry->subject));

            return $enquiry;
        });
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Enquiry>
     */
    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        $sort = in_array($filters['sort'] ?? null, self::SORTS, true) ? $filters['sort'] : 'created_at';
        $direction = ($filters['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        $like = filled($filters['q'] ?? null) ? '%'.addcslashes(trim((string) $filters['q']), '%_\\').'%' : null;

        return Enquiry::query()
            ->with('repliedBy')
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($like, fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('subject', 'like', $like)))
            ->orderBy($sort, $direction)->orderBy('id', $direction)
            ->paginate($perPage)->withQueryString();
    }

    /** Opening an enquiry marks it read. */
    public function open(AdminUser $admin, int $id): Enquiry
    {
        return DB::transaction(function () use ($admin, $id): Enquiry {
            $enquiry = Enquiry::query()->with('repliedBy')->lockForUpdate()->find($id) ?? throw $this->notFound();
            if ($enquiry->status === EnquiryStatus::New) {
                $enquiry->forceFill(['status' => EnquiryStatus::Read, 'read_at' => now()])->save();
                $this->audit->record('cms.enquiry.read', $admin, $enquiry);
            }

            return $enquiry;
        });
    }

    public function reply(AdminUser $admin, int $id, string $message): Enquiry
    {
        return DB::transaction(function () use ($admin, $id, $message): Enquiry {
            $enquiry = Enquiry::query()->lockForUpdate()->find($id) ?? throw $this->notFound();
            if ($enquiry->status === EnquiryStatus::Archived) {
                throw ApiException::conflict('Archived enquiries cannot be replied to.', 'ENQUIRY_ARCHIVED');
            }
            $enquiry->forceFill([
                'status' => EnquiryStatus::Replied,
                'read_at' => $enquiry->read_at ?? now(),
                'reply_message' => $message,
                'replied_at' => now(),
                'replied_by_admin_user_id' => $admin->id,
            ])->save();

            Notification::route('mail', $enquiry->email)->notify(new EnquiryReplyNotification($enquiry->name, $enquiry->subject, $message));
            $this->audit->record('cms.enquiry.replied', $admin, $enquiry);

            return $enquiry->load('repliedBy');
        });
    }

    public function setStatus(AdminUser $admin, int $id, EnquiryStatus $status): Enquiry
    {
        return DB::transaction(function () use ($admin, $id, $status): Enquiry {
            $enquiry = Enquiry::query()->lockForUpdate()->find($id) ?? throw $this->notFound();
            $enquiry->forceFill(['status' => $status, 'read_at' => $enquiry->read_at ?? now()])->save();
            $this->audit->record('cms.enquiry.status', $admin, $enquiry, ['status' => $status->value]);

            return $enquiry->load('repliedBy');
        });
    }

    public function delete(AdminUser $admin, int $id): void
    {
        DB::transaction(function () use ($admin, $id): void {
            $enquiry = Enquiry::query()->find($id) ?? throw $this->notFound();
            $enquiry->delete();
            $this->audit->record('cms.enquiry.deleted', $admin, $enquiry);
        });
    }

    public function unreadCount(): int
    {
        return Enquiry::query()->where('status', EnquiryStatus::New)->count();
    }

    /** @return array<string, mixed> */
    public static function present(Enquiry $e, bool $detail = false): array
    {
        return [
            'id' => $e->id,
            'name' => $e->name,
            'email' => $e->email,
            'phone' => $e->phone,
            'subject' => $e->subject,
            'status' => $e->status->value,
            'is_member' => $e->user_id !== null,
            'created_at' => $e->created_at?->toIso8601String(),
            'replied_at' => $e->replied_at?->toIso8601String(),
        ] + ($detail ? [
            'message' => $e->message,
            'reply_message' => $e->reply_message,
            'replied_by' => $e->repliedBy ? trim($e->repliedBy->first_name.' '.$e->repliedBy->last_name) : null,
            'read_at' => $e->read_at?->toIso8601String(),
        ] : []);
    }

    private function staff(): Collection
    {
        return AdminUser::query()
            ->where('is_active', true)
            ->whereHas('roles', fn ($r) => $r->where('is_active', true)->where(fn ($w) => $w
                ->where('name', Role::SUPER_ADMIN)
                ->orWhereHas('permissions', fn ($p) => $p->where('name', AdminPermissions::CMS_MANAGE))))
            ->get();
    }

    private function notFound(): ApiException
    {
        return new ApiException('Resource not found.', 'NOT_FOUND', Response::HTTP_NOT_FOUND);
    }
}
