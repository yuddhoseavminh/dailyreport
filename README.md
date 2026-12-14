# KneaYerng Reporting System

Multi-branch reporting platform for daily and monthly **purchased** and **free** product reports, with an
approval workflow, management dashboard, Excel/PDF exports and automatic Telegram delivery.
This is a reporting system only: no stock balances, transfers or deductions.

- Architecture, ERD, workflow and Telegram flow: [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)
- Production deployment, queue, cron, backups: [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md)

## Local development

Requirements: PHP 8.3+, Composer, Node 20+, MySQL 8.

```bash
composer install
npm install
cp .env.example .env && php artisan key:generate   # set DB_* in .env
php artisan migrate
php artisan db:seed                       # roles, permissions, units, schedules, Super Admin
php artisan db:seed --class=DemoSeeder    # optional sample branches/products/reports (local only)
composer run dev                          # app + Vite + queue worker + scheduler (all needed for Telegram)
```

Without `ADMIN_EMAIL`/`ADMIN_PASSWORD` in `.env`, a local Super Admin `admin@kneayerng.local` is created
(see `database/seeders/AdminUserSeeder.php`). Demo users from `DemoSeeder` use the password printed by the seeder.

## Run with Docker

Runs the app, queue worker, scheduler, PostgreSQL 18 and Redis (cache, sessions, queue). Needs only Docker and a
`.env` with `APP_KEY` and `DB_PASSWORD` set.

```bash
docker compose up -d --build --wait    # http://localhost:8090 — also run this after changing code
docker compose logs -f app queue       # logs
docker compose down                    # stop; data is kept (adding -v deletes it)
```

Set `APP_PORT` in `.env` to use another port. `compose.yaml` is for local use: it serves plain HTTP on this machine only.

## Useful commands

| Command | Purpose |
|---|---|
| `php artisan test` | Feature test suite (in-memory SQLite) |
| `DB_CONNECTION=mysql DB_DATABASE=report_daily_test php artisan test` | Same suite on MySQL — run before releases; catches MySQL-only SQL issues |
| `php artisan reports:send-daily --date=YYYY-MM-DD` | Queue daily Telegram reports |
| `php artisan reports:send-monthly --month=YYYY-MM` | Queue monthly branch Telegram reports |
| `php artisan reports:run-schedules` | Run due schedules (cron calls this every minute via `schedule:run`) |
| `php artisan queue:work` | Process Telegram deliveries |
