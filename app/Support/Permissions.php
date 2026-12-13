<?php

namespace App\Support;

/**
 * Single source of truth for permission slugs and the default role matrix.
 * Seeded into the roles / permissions tables; checks always go through the database.
 */
final class Permissions
{
    public const DASHBOARD_VIEW = 'dashboard.view';

    public const BRANCHES_ALL = 'branches.all_access';

    public const REPORTS_VIEW = 'reports.view';

    public const REPORTS_CREATE = 'reports.create';

    public const REPORTS_UPDATE_ANY = 'reports.update_any';

    public const REPORTS_SUBMIT = 'reports.submit';

    public const REPORTS_DELETE = 'reports.delete';

    public const REPORTS_REVIEW = 'reports.review';

    public const REPORTS_REOPEN = 'reports.reopen';

    public const REPORTS_EXPORT = 'reports.export';

    public const BRANCHES_MANAGE = 'branches.manage';

    public const BRANDS_MANAGE = 'brands.manage';

    public const PRODUCTS_MANAGE = 'products.manage';

    public const USERS_MANAGE = 'users.manage';

    public const TELEGRAM_MANAGE = 'telegram.manage';

    public const SETTINGS_MANAGE = 'settings.manage';

    public const AUDIT_VIEW = 'audit.view';

    public const SUPER_ADMIN = 'super_admin';

    /** @return array<string, array{name: string, group: string}> */
    public static function all(): array
    {
        return [
            self::DASHBOARD_VIEW => ['name' => 'View dashboard', 'group' => 'dashboard'],
            self::BRANCHES_ALL => ['name' => 'Access data of all branches', 'group' => 'branches'],
            self::REPORTS_VIEW => ['name' => 'View reports', 'group' => 'reports'],
            self::REPORTS_CREATE => ['name' => 'Create reports', 'group' => 'reports'],
            self::REPORTS_UPDATE_ANY => ['name' => 'Edit any editable report in assigned branches', 'group' => 'reports'],
            self::REPORTS_SUBMIT => ['name' => 'Submit reports', 'group' => 'reports'],
            self::REPORTS_DELETE => ['name' => 'Delete draft reports', 'group' => 'reports'],
            self::REPORTS_REVIEW => ['name' => 'Approve / reject reports', 'group' => 'reports'],
            self::REPORTS_REOPEN => ['name' => 'Request correction on approved reports', 'group' => 'reports'],
            self::REPORTS_EXPORT => ['name' => 'Export Excel / PDF reports', 'group' => 'reports'],
            self::BRANCHES_MANAGE => ['name' => 'Manage branches', 'group' => 'master'],
            self::BRANDS_MANAGE => ['name' => 'Manage brands', 'group' => 'master'],
            self::PRODUCTS_MANAGE => ['name' => 'Manage products', 'group' => 'master'],
            self::USERS_MANAGE => ['name' => 'Manage users', 'group' => 'system'],
            self::TELEGRAM_MANAGE => ['name' => 'Manage Telegram settings', 'group' => 'system'],
            self::SETTINGS_MANAGE => ['name' => 'Manage system settings', 'group' => 'system'],
            self::AUDIT_VIEW => ['name' => 'View audit logs', 'group' => 'system'],
        ];
    }

    /** @return array<string, array{name: string, description: string, permissions: list<string>}> */
    public static function defaultRoles(): array
    {
        return [
            self::SUPER_ADMIN => [
                'name' => 'Super Admin',
                'description' => 'Full access to the system.',
                'permissions' => array_keys(self::all()),
            ],
            'general_manager' => [
                'name' => 'General Manager',
                'description' => 'Views all branch reports, analytics and consolidated reports.',
                'permissions' => [
                    self::DASHBOARD_VIEW, self::BRANCHES_ALL, self::REPORTS_VIEW, self::REPORTS_EXPORT, self::AUDIT_VIEW,
                ],
            ],
            'branch_manager' => [
                'name' => 'Branch Manager',
                'description' => 'Manages reports of assigned branches.',
                'permissions' => [
                    self::DASHBOARD_VIEW, self::REPORTS_VIEW, self::REPORTS_CREATE, self::REPORTS_UPDATE_ANY,
                    self::REPORTS_SUBMIT, self::REPORTS_DELETE, self::REPORTS_EXPORT,
                ],
            ],
            'staff' => [
                'name' => 'Staff',
                'description' => 'Creates, edits own drafts and submits reports.',
                'permissions' => [
                    self::DASHBOARD_VIEW, self::REPORTS_VIEW, self::REPORTS_CREATE, self::REPORTS_SUBMIT, self::REPORTS_DELETE,
                ],
            ],
            'report_approver' => [
                'name' => 'Report Approver',
                'description' => 'Reviews, approves, rejects and requests corrections.',
                'permissions' => [
                    self::DASHBOARD_VIEW, self::BRANCHES_ALL, self::REPORTS_VIEW, self::REPORTS_REVIEW,
                    self::REPORTS_REOPEN, self::REPORTS_EXPORT,
                ],
            ],
        ];
    }
}
