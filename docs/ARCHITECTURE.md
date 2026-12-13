# KneaYerng Reporting System — Architecture

A multi-branch **reporting** platform (not inventory / stock management). Branch staff
record purchased and free products per day; approvers validate; management sees
consolidated analytics; Telegram groups receive automatic daily and monthly reports.

## 1. Stack

| Layer | Technology |
|---|---|
| Backend | Laravel 13 (PHP 8.3+), MySQL 8, Sanctum (SPA cookie auth), database queue, scheduler |
| Frontend | React 19 + TypeScript SPA served by Laravel/Vite, Tailwind CSS 4, shadcn-style components (Radix), Recharts, TanStack Query |
| Exports | OpenSpout (XLSX), mPDF (PDF, Khmer-capable) |
| Integration | Telegram Bot API (server-side only) |

The SPA lives in `resources/js` and is served by `routes/web.php` (catch-all → `app.blade.php`).
All data goes through the REST API in `routes/api.php`. Every permission and branch rule is enforced
on the backend; the frontend only hides what the user cannot use.

## 2. Entity-relationship diagram

```mermaid
erDiagram
    roles ||--o{ users : "has"
    roles }o--o{ permissions : "permission_role"
    users }o--o{ branches : "branch_user"
    branches }o--o{ brands : "branch_brand (allowed brands)"
    brands ||--o{ products : "owns"
    product_categories ||--o{ products : "groups"
    product_units ||--o{ products : "measured in"
    branches ||--o{ reports : "files"
    users ||--o{ reports : "created_by / approved_by"
    reports ||--|{ report_items : "lines"
    products ||--o{ report_items : "reported as"
    reports ||--o{ report_approvals : "workflow history + snapshots"
    reports ||--o{ report_attachments : "files"
    branches ||--o{ telegram_groups : "BRANCH groups"
    telegram_groups ||--o{ telegram_logs : "deliveries"
    users ||--o{ audit_logs : "actor"

    reports {
        string report_number UK
        date report_date
        string status "DRAFT|SUBMITTED|UNDER_REVIEW|APPROVED|REJECTED|RESUBMITTED"
        int version
    }
    report_items {
        string product_type "PURCHASED|FREE"
        string free_source "FROM_PURCHASE|EXTERNAL|null"
        decimal quantity "14,2 > 0"
        decimal purchase_price "nullable"
        string product_code "snapshot"
        string product_name "snapshot"
    }
    telegram_logs {
        string dedupe_key UK "type|period|branch|group"
        string status "PENDING|SENDING|SENT|FAILED"
        int attempts
    }
```

Supporting tables: `report_schedules` (configurable send times), `settings` (key/value system settings),
plus Laravel's `sessions`, `jobs`, `failed_jobs`, `cache`.

Key integrity rules:

- Foreign keys everywhere; master data uses soft deletes and `RESTRICT` so history is never orphaned.
- `report_items` stores code/name/unit **snapshots**, so renaming a product never rewrites old reports.
- Unique: `reports.report_number`, `branches.code`, `brands.code`, `products.code`, `telegram_groups.chat_id`,
  `telegram_logs.dedupe_key`, pivot pairs.
- Indexes on `(branch_id, report_date, status)`, `(report_date, status)`, item `(report_id, product_type)`.

## 3. Roles & branch isolation

| Role | Scope | Can |
|---|---|---|
| Super Admin | all branches | everything |
| General Manager | all branches | dashboard, all reports, exports, audit log |
| Branch Manager | assigned branches | create / edit any editable report / submit / delete drafts, exports |
| Staff | assigned branches | create, edit **own** drafts, submit |
| Report Approver | all branches (configurable) | review, approve, reject, request correction |

Permissions live in `permissions` and are editable per role (Users → Roles & permissions).
`branches.all_access` decides whether a user sees every branch or only those in `branch_user`.
Isolation is applied in `ReportPolicy`, `Report::scopeVisibleTo`, `ScopesBranches` (summaries, dashboard,
item listings, exports) and `LookupController`. Approvers can never approve a report they created.

## 4. Report workflow

```mermaid
stateDiagram-v2
    [*] --> DRAFT : create
    DRAFT --> SUBMITTED : submit
    SUBMITTED --> UNDER_REVIEW : start review
    UNDER_REVIEW --> APPROVED : approve
    UNDER_REVIEW --> REJECTED : reject (reason)
    REJECTED --> RESUBMITTED : edit + resubmit
    RESUBMITTED --> UNDER_REVIEW
    APPROVED --> REJECTED : request correction (version + 1, snapshot kept)
```

- **Approval is optional** (System Settings → "Reports require approval", default **off**). When off, *Submit* moves a report straight to `APPROVED` (recorded as auto-approved in `report_approvals`) and the Approval Center is hidden. When on, the full workflow above applies.
- Only `DRAFT` and `REJECTED` reports are editable; approved reports are never silently changed.
- Every transition writes `report_approvals` (who, when, from → to, comment, version). Approvals and
  correction requests store a full JSON **snapshot** of the report, so each version can be viewed.
- Every create/update/transition also writes `audit_logs` with old/new values.
- All writes go through `App\Services\ReportService` inside DB transactions with row locks.

Validation (`SaveReportRequest` + `ReportService::syncItems`): PURCHASED lines must not have a free
source; FREE lines require `FROM_PURCHASE` or `EXTERNAL`; quantity > 0; product must be active and
belong to the given brand; if the branch has brand assignments, only those brands are allowed; the
user must be assigned to the branch; report date cannot be in the future.

## 5. Aggregation rules (`App\Services\ReportAggregator`)

Grouping: **Branch → Brand → Product**, columns Purchased, Free from Purchase, External Free, Total Free, Total.

- Official quantities count **APPROVED reports only**.
- Each branch gets a status: `APPROVED`, `PARTIAL` (approved + pending/rejected), `PENDING`, `REJECTED`,
  or `MISSING` (no submitted report). Pending quantities are shown separately and never added to totals.
  A branch without approved reports is therefore never presented as "zero activity".
- Monthly summaries add reported days / expected days (never counting future days) and the missing dates.

## 6. Telegram automation

```mermaid
sequenceDiagram
    participant Cron as cron (every minute)
    participant Runner as reports:run-schedules
    participant Disp as TelegramDispatcher
    participant DB as telegram_logs
    participant Q as queue worker
    participant TG as Telegram Bot API
    Cron->>Runner: schedule:run
    Runner->>Runner: due? (21:00 Asia/Phnom_Penh, last_period claim)
    Runner->>Disp: daily(date) / monthly(month)
    Disp->>DB: createOrFirst(dedupe_key)
    alt new row
        Disp->>Q: SendTelegramNotification(log)
    else already exists
        Disp-->>Runner: skipped (no duplicate)
    end
    Q->>DB: atomic claim PENDING/FAILED → SENDING
    Q->>Q: aggregate (branch-scoped), build message, Excel, PDF
    Q->>TG: sendMessage, sendDocument ×2 (steps recorded, not repeated on retry)
    Q->>DB: SENT (or FAILED + error, retried with backoff 1/5/15 min)
```

- **Daily (21:00):** each active MANAGEMENT group gets the consolidated report for all branches, including
  missing-report notices; each active BRANCH group gets only its own branch.
- **Monthly (last day of month, 21:30 by default):** each BRANCH group subscribed to MONTHLY gets its own
  branch's monthly report grouped by brand and product.
- Duplicate prevention: unique `dedupe_key = type|period|branch|group`, atomic job claim, and per-step
  progress (`message_ids`) so a retry never resends parts that were already delivered.
- Isolation guard in the job: a branch notification is refused unless the group's branch matches.
- Failed deliveries are visible in Telegram Settings → Delivery history and can be retried manually.
- The bot token lives only in `TELEGRAM_BOT_TOKEN`; error messages never include the request URL.

Manual commands: `php artisan reports:send-daily --date=2026-12-12`, `php artisan reports:send-monthly --month=2026-12`.

## 7. API overview

| Area | Endpoints |
|---|---|
| Auth | `POST /api/auth/login`, `POST /api/auth/logout`, `GET /api/auth/me`, `PUT /api/auth/profile` |
| Reports | `GET/POST /api/reports`, `GET/PUT/DELETE /api/reports/{id}`, `POST /api/reports/{id}/{submit,start-review,approve,reject,request-correction}`, attachments |
| Report data | `GET /api/report-items` (+ `/export`), `GET /api/summaries/{daily,monthly}`, `GET /api/summaries/{type}/export?format=xlsx|pdf`, `GET /api/dashboard`, `GET /api/lookups` |
| Master data | `branches`, `brands`, `products` (+ `GET products/import-template`, `POST products/import` — Excel/CSV with NAME, SKU; brand and unit chosen per import), `product-categories`, `product-units` |
| System | `users`, `roles`, `telegram/{status,groups,logs,send}`, `settings`, `schedules/{id}`, `audit-logs` |

## 8. Frontend pages

Login · Dashboard · Create/Edit Report · Report detail · Purchased Products · Free Products · Daily Reports ·
Monthly Reports · Approval Center · Report History · Branches · Brands · Products (+ categories, units) ·
Users (+ roles & permissions) · Telegram Settings · Audit Logs · System Settings.

Design tokens are in `resources/css/app.css` (light + dark). Status colours: green = approved,
orange = pending, red = rejected/missing, always paired with a label. Charts use one validated
two-hue pair (Purchased blue / Free aqua) in both themes. UI language: English and Khmer
(`resources/js/lib/i18n.tsx`; missing Khmer strings fall back to English).

Fast entry on the report form: product search by code or name, arrow keys + Enter to pick,
Enter in Qty adds the next line, Ctrl+S saves the draft, default purchase price pre-filled.

## 9. Known limitations

- Excel and PDF exports are bilingual (English + Khmer). PDFs are rendered with mPDF using Noto Sans for Latin text and the bundled Khmer OS font with OpenType shaping for Khmer.
- Branch "missing report" logic expects every active branch to report every day (no per-branch holiday calendar yet).
