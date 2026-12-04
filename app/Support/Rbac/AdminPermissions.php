<?php

declare(strict_types=1);

namespace App\Support\Rbac;

use App\Models\Rbac\Role;

/**
 * Fixed, server-defined admin permission catalog (blueprint section 12.3) and
 * the built-in role bundles. Permissions are seeded, never created via API.
 */
final class AdminPermissions
{
    public const string USERS_VIEW = 'users.view';

    public const string USERS_SUSPEND = 'users.suspend';

    public const string USERS_PASSWORD = 'users.password';

    public const string USERS_IMPERSONATE = 'users.impersonate';

    public const string USERS_MANAGE = 'users.manage';

    public const string IDENTITY_REVIEW = 'identity.review';

    public const string ACTIVITIES_MODERATE = 'activities.moderate';

    public const string REPORTS_MANAGE = 'reports.manage';

    public const string CATALOG_VIEW = 'catalog.view';

    public const string CATALOG_MANAGE = 'catalog.manage';

    public const string MATCHING_VIEW = 'matching.view';

    public const string MATCHING_MANAGE = 'matching.manage';

    public const string ADMINS_MANAGE = 'admins.manage';

    public const string ROLES_MANAGE = 'roles.manage';

    public const string AUDIT_VIEW = 'audit.view';

    public const string SETTINGS_MANAGE = 'settings.manage';

    public const string CMS_MANAGE = 'cms.manage';

    /** @return array<string, array{module: string, description: string}> */
    public static function all(): array
    {
        return [
            self::USERS_VIEW => ['module' => 'users', 'description' => 'View public user accounts (no credentials).'],
            self::USERS_SUSPEND => ['module' => 'users', 'description' => 'Suspend or restore public users with a reason.'],
            self::USERS_PASSWORD => ['module' => 'users', 'description' => 'Set a new password for a member; it is emailed to them and they must change it at next sign-in (audited, needs fresh MFA).'],
            self::USERS_MANAGE => ['module' => 'users', 'description' => 'Add member accounts, edit their name, username, email and mobile, and close (delete) accounts (audited; closing needs fresh MFA).'],
            self::USERS_IMPERSONATE => ['module' => 'users', 'description' => 'Open a read-only, 30-minute staff view of the member portal as a member; private messages stay hidden (audited, needs fresh MFA).'],
            self::IDENTITY_REVIEW => ['module' => 'users', 'description' => 'View identity documents and family details; approve or reject verification (audited).'],
            self::ACTIVITIES_MODERATE => ['module' => 'activities', 'description' => 'View and cancel activities/rides; moderate reviews.'],
            self::REPORTS_MANAGE => ['module' => 'reports', 'description' => 'Handle authorized report cases and evidence.'],
            self::CATALOG_VIEW => ['module' => 'catalog', 'description' => 'Read categories, interests and locations.'],
            self::CATALOG_MANAGE => ['module' => 'catalog', 'description' => 'Create, edit, archive and restore catalog entries.'],
            self::MATCHING_VIEW => ['module' => 'matching', 'description' => 'Read matching configuration versions.'],
            self::MATCHING_MANAGE => ['module' => 'matching', 'description' => 'Create and activate matching configuration versions.'],
            self::ADMINS_MANAGE => ['module' => 'access', 'description' => 'Provision and manage staff accounts.'],
            self::ROLES_MANAGE => ['module' => 'access', 'description' => 'Manage roles and role assignments.'],
            self::AUDIT_VIEW => ['module' => 'audit', 'description' => 'Review redacted audit logs.'],
            self::SETTINGS_MANAGE => ['module' => 'cms', 'description' => 'Edit site settings, branding and map configuration (no secrets).'],
            self::CMS_MANAGE => ['module' => 'cms', 'description' => 'Create, edit, publish and archive website content.'],
        ];
    }

    /**
     * Built-in roles. super_admin is granted every permission explicitly (and
     * also bypasses checks in HasAdminRoles).
     *
     * @return array<string, array{description: string, permissions: list<string>}>
     */
    public static function roles(): array
    {
        return [
            Role::SUPER_ADMIN => [
                'description' => 'Full platform administration, staff and role management.',
                'permissions' => array_keys(self::all()),
            ],
            Role::ADMIN_MANAGER => [
                'description' => 'Operations: users, moderation, catalogs, matching and audit review.',
                'permissions' => [
                    self::USERS_VIEW, self::USERS_SUSPEND, self::IDENTITY_REVIEW, self::ACTIVITIES_MODERATE, self::REPORTS_MANAGE,
                    self::CATALOG_VIEW, self::CATALOG_MANAGE, self::MATCHING_VIEW, self::MATCHING_MANAGE, self::AUDIT_VIEW, self::CMS_MANAGE,
                ],
            ],
            Role::MODERATOR => [
                'description' => 'Report handling and content moderation; read-only catalogs.',
                'permissions' => [
                    self::USERS_VIEW, self::ACTIVITIES_MODERATE, self::REPORTS_MANAGE, self::CATALOG_VIEW, self::MATCHING_VIEW,
                ],
            ],
        ];
    }
}
