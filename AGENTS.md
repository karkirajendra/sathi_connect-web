# SathiConnect — agent guidance

- Requirements: `docs/SathiConnect_Project_Blueprint.md` (authoritative). Track progress in `docs/development-progress.md`; record deviations in `docs/architecture.md` / `docs/database-design.md`.
- Two identities, never merged: `App\Models\User\User` (guard `web`) and `App\Models\AdminUser\AdminUser` (guard `admin`).
- Migrations: literal CHECK value lists (never read enums); keep `EnumSchemaParityTest` passing. Forward-only after deployment.
- Persist UTC: call `->utc()` on client-supplied instants before saving.
- Tests run on MySQL `sathiconnect_testing`; never run `migrate:fresh` against any other database.
- Consultancy repos under `/var/www/html` are read-only references; log any reuse in `docs/reuse-register.md`.
