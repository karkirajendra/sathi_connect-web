# Identity verification

**Status:** implemented 2026-12-03 at the project owner's request.

This is a scope change. Blueprint §1.2 excluded identity-document uploads from the MVP. Record the change with the supervisor.

## Flow

1. A member registers. Email, mobile and the 18+ declaration are required.
2. The member verifies their email and signs in.
3. The member can browse and complete their profile. A banner and a "Verification: Required" badge point to `/app/verification`.
4. The member submits:
   - document type (citizenship, national ID, driving licence or passport) and document number;
   - issuing district, date of birth (must be 18+) and mobile;
   - father's, mother's and grandfather's names, plus spouse's name (optional);
   - an emergency contact (name, relation, phone);
   - photos: document front, document back (not needed for a passport) and a selfie holding the document;
   - a consent checkbox.
5. Staff with `identity.review` (super-admin and admin manager) get a queued **email and in-app notification**. The admin portal has a bell icon.
6. A reviewer opens the case under **Admin → Identity verification**, compares the documents and details, and then either:
   - **approves**: `users.identity_verified_at` is set and the member is notified by email and in-app; or
   - **rejects with a reason**: the member sees the reason and can submit again.
7. Approval unlocks participation. The member's legal name is then locked (`IDENTITY_NAME_LOCKED`) and can only be corrected through staff.

## What is gated

- `user.identity` middleware on:
  - creating and publishing activities;
  - join requests;
  - offering rides and ride seat requests;
  - sending and accepting connection requests;
  - sending messages.
- `UserEligibility` also requires identity approval. So unverified members never appear in Find Sathi or recommendations, and every server-side eligibility check (joins, connections, chat access) enforces it.
- **Never gated:** browsing, profile and settings, verification itself, reports and blocks.

## Data protection

| Item | Protection |
|---|---|
| Document number, date of birth, family names, emergency contact | `encrypted` Eloquent casts (APP_KEY), `$hidden` on the model, emitted only by `IdentityVerificationView` to the owner or to `identity.review` staff |
| Document images | Decoded and re-encoded to WebP (drops EXIF/GPS and embedded payloads), max 2000 px, encrypted, then written to the `identity` disk (`storage/app/private/identity`). That disk has no URL and is never served. |
| Image delivery | Authorized endpoints only. Owner: `/api/v1/user/identity-verification/files/{id}`. Staff: `/api/v1/admin/identity-verifications/{case}/files/{id}`. Responses are `no-store`, `nosniff`, sandboxed CSP and same-origin CORP. |
| Staff access | Opening a case (`identity.viewed`) and each document (`identity.document_viewed`) is written to the audit log. Audit rows hold ids and document type only, never personal values. |
| Notifications and mail | Carry the case id and username only. |
| Retention | Owner decision: documents are **kept** after review. The member sees them on their Verification page; staff see them in the case and user detail. Decide a retention period with the supervisor. |

Mobile numbers are format-checked (Nepali `97/98/96…`, stored as `+977…`). They are **not** confirmed by SMS, because no SMS provider is configured.

## Operations

- The queue worker must run for the reviewer email and notifications: `php artisan queue:work`. Restart it after deploying (`php artisan queue:restart` when supervised).
- Back up `storage/app/private/identity` together with the database **and** the `APP_KEY`. The files can't be decrypted without the key.
- The tests use `Storage::fake('identity')`. See `tests/Feature/User/IdentityVerificationTest.php`.
