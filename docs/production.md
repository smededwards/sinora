# Production deployment and recovery

This runbook covers the smallest safe production setup for Sinora’s Laravel,
MySQL, Redis, and queue-worker services. Keep production secrets outside Git
and test a restore before relying on a backup.

## Required configuration

Create the production environment from `.env.example` and set at least:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_KEY=<generated once and stored securely>
APP_URL=https://reader.example.com
ASSET_URL=https://reader.example.com

DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=sinora
DB_USERNAME=sinora
DB_PASSWORD=<unique database password>

QUEUE_CONNECTION=redis
CACHE_STORE=redis
REDIS_HOST=redis
```

Generate `APP_KEY` once with `php artisan key:generate --show`. Never rotate
it casually: existing encrypted cookies and data will no longer decrypt.

Use HTTPS, a private MySQL and Redis network, a non-default database password,
and a secret manager or protected environment configuration for credentials.

## Deploy

Run these steps from the release directory after the new application files are
available:

```sh
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan optimize:clear
php artisan config:cache
php artisan view:cache
php artisan queue:restart
```

Keep one long-running queue worker and one scheduler invocation per production
environment. The worker must use the same release and environment as Laravel:

```sh
php artisan queue:work redis --queue=feeds,default --sleep=1 --tries=3 --timeout=3600
* * * * * cd /var/www/sinora && php artisan schedule:run >> /dev/null 2>&1
```

The scheduler refreshes feeds every 30 minutes and prunes sync mutations and
feed refresh history daily. Monitor worker failures and the feed health state
in Sinora after deployment.

## Backup

Create a compressed MySQL backup from the running Compose stack. Store it off
the application host and retain at least one recent backup outside the primary
region or storage provider.

```sh
backup="sinora-$(date -u +%Y%m%dT%H%M%SZ).sql.gz"
docker compose exec -T mysql sh -c \
    'exec mysqldump --single-transaction --quick --routines --triggers -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"' \
    | gzip -9 > "$backup"
sha256sum "$backup" > "$backup.sha256"
```

Check that the archive is non-empty and its checksum is stored with the
backup. Do not back up `.env` into the same location as the database dump.

## Restore check

Restore into a disposable database or isolated environment first. A restore
into the live database overwrites current data and requires an explicit change
window.

```sh
gzip -t sinora-<timestamp>.sql.gz
sha256sum --check sinora-<timestamp>.sql.gz.sha256
gunzip -c sinora-<timestamp>.sql.gz | docker compose exec -T mysql sh -c \
    'exec mysql -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"'
php artisan migrate:status
php artisan test
```

After a recovery, confirm that the application can sign in, the article queue
loads, a feed refresh can be queued, and the Redis worker processes it. Check
that downloaded article state and feed refresh history are present before
returning the service to normal traffic.

## Recovery checklist

- Put the application into maintenance mode before a live restore.
- Stop the queue worker before restoring, then restart it afterwards.
- Confirm the restored database and `APP_KEY` belong to the same release.
- Run migrations only after the restore has completed.
- Check application logs, queue failures, feed health, and the scheduler.
- Record the restore time, backup checksum, and any lost writes.
