# Deployment Guide

Target: a Linux server (Ubuntu 22.04/24.04) with Nginx, PHP-FPM 8.3+, MySQL 8, Node 20+ (build only),
Supervisor and cron.

## 1. Server prerequisites

```bash
sudo apt install nginx mysql-server supervisor unzip \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml php8.3-zip php8.3-gd php8.3-curl php8.3-bcmath php8.3-intl
# Composer: https://getcomposer.org/download/ · Node.js 20+ for building assets
```

Required PHP extensions: `pdo_mysql, mbstring, xml, dom, zip, gd, curl, bcmath` (`intl` recommended).

## 2. Database

```sql
CREATE DATABASE report_daily CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'report_user'@'localhost' IDENTIFIED BY '<strong password>';
GRANT ALL PRIVILEGES ON report_daily.* TO 'report_user'@'localhost';
```

## 3. Application

```bash
cd /var/www/kneayerng-reporting
git clone <repo> .            # or upload the release
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
```

Edit `.env`:

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://reports.example.com
APP_TIMEZONE=Asia/Phnom_Penh
DB_CONNECTION=mysql
DB_DATABASE=report_daily
DB_USERNAME=report_user
DB_PASSWORD=...
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
QUEUE_CONNECTION=database
SANCTUM_STATEFUL_DOMAINS=reports.example.com
ADMIN_EMAIL=owner@example.com
ADMIN_PASSWORD=<initial strong password — change after first login>
TELEGRAM_BOT_TOKEN=<from @BotFather>
```

Then:

```bash
php artisan migrate --force
php artisan db:seed --force          # roles, permissions, units, schedules, first Super Admin — no demo data
npm ci && npm run build              # builds public/build (fonts are self-hosted at build time)
php artisan storage:link
php artisan config:cache && php artisan route:cache && php artisan view:cache
sudo chown -R www-data:www-data storage bootstrap/cache
```

> Never run `DemoSeeder` in production — it refuses to run when `APP_ENV=production`.

## 4. Nginx

```nginx
server {
    listen 443 ssl http2;
    server_name reports.example.com;
    root /var/www/kneayerng-reporting/public;
    index index.php;
    client_max_body_size 12M;

    location / { try_files $uri $uri/ /index.php?$query_string; }
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }
    location ~ /\.(?!well-known).* { deny all; }
}
```

## 5. Queue worker (Supervisor)

`/etc/supervisor/conf.d/kneayerng-worker.conf`:

```ini
[program:kneayerng-worker]
command=php /var/www/kneayerng-reporting/artisan queue:work database --sleep=3 --tries=4 --max-time=3600
user=www-data
numprocs=1
autostart=true
autorestart=true
stopwaitsecs=120
redirect_stderr=true
stdout_logfile=/var/www/kneayerng-reporting/storage/logs/worker.log
```

```bash
sudo supervisorctl reread && sudo supervisorctl update && sudo supervisorctl start kneayerng-worker:*
```

After every deploy: `php artisan queue:restart`.

## 6. Scheduler (cron)

```cron
* * * * * cd /var/www/kneayerng-reporting && php artisan schedule:run >> /dev/null 2>&1
```

The scheduler checks `report_schedules` every minute. Defaults: daily report 21:00 and monthly report
21:30 on the last day of the month, Asia/Phnom_Penh. Times are editable in **System Settings**.
If the server was down at 21:00, the report is sent as soon as the scheduler runs again that day.

## 7. Telegram setup

1. Create a bot with **@BotFather**. In **Telegram Settings → Set bot token**, paste the token: it is verified with Telegram and stored encrypted (it is never shown again). Alternatively set `TELEGRAM_BOT_TOKEN` in `.env` and run `php artisan config:cache`; a token saved in the UI takes precedence. If `APP_KEY` ever changes, enter the token again.
2. Add the bot to the management group and to every branch group (give it permission to post).
3. Get each group's chat ID (e.g. forward a group message to @RawDataBot, or call `getUpdates`).
4. In **Telegram Settings**, add each group: type MANAGEMENT (daily consolidated) or BRANCH (choose
   the branch; daily and/or monthly). Use the ⚡ button to send a test message.
5. Use **Send now** to trigger a report manually; already-delivered periods are skipped automatically.

## 8. Backup and recovery

Daily database dump (keep 30 days) and weekly file backup of `storage/app` (attachments):

```cron
30 2 * * * mysqldump --single-transaction --routines report_daily | gzip > /backups/db/report_daily_$(date +\%F).sql.gz && find /backups/db -mtime +30 -delete
0 3 * * 0 tar czf /backups/files/storage_$(date +\%F).tgz -C /var/www/kneayerng-reporting storage/app
```

Store a copy off-server. Restore:

```bash
gunzip -c report_daily_YYYY-MM-DD.sql.gz | mysql report_daily
tar xzf storage_YYYY-MM-DD.tgz -C /var/www/kneayerng-reporting
php artisan config:cache && php artisan queue:restart
```

Generated export files under `storage/app/private/exports` can be deleted safely at any time.

## 9. Updating

```bash
php artisan down
git pull && composer install --no-dev --optimize-autoloader
php artisan migrate --force && php artisan db:seed --class=RolePermissionSeeder --force
npm ci && npm run build
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan queue:restart && php artisan up
```

## 10. Verification checklist

- `php artisan test` passes (branch isolation, workflow, free-source maths, Telegram delivery, duplicates, security).
- `php artisan schedule:list` shows `reports:run-schedules` every minute.
- Telegram Settings shows the bot as connected; a test message reaches each group.
- Log in as a Staff user: only the assigned branch is visible.
