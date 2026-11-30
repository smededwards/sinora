# Sinora

Personal RSS and Atom reader built for the web and a Google Pixel 6.

See [MILESTONES.md](MILESTONES.md) for release slices and [TASKS.md](TASKS.md)
for the current implementation ledger. User-facing changes are recorded in
[CHANGELOG.md](CHANGELOG.md).

Production deployment, backup, restore, and recovery checks are documented in
[docs/production.md](docs/production.md).

## Local development

The local app URL is `https://app.sinora.local`.

Add the hostname before starting the stack:

```sh
sudo sh -c 'printf "127.0.0.1 app.sinora.local\\n" >> /etc/hosts'
```

Start the shared Traefik proxy once, then Sinora:

```sh
cd /Users/smededwards/Developer/effemeral
docker compose -f .docker/traefik/compose.yaml up -d

cd /Users/smededwards/Developer/sinora
docker compose up -d
```

The Sinora stack mirrors Effemeral’s Laravel Sail setup: PHP 8.4, MySQL 8.4, Redis, a queue worker, and shared `dev-proxy` routing.

## Feed import

Import the Inoreader OPML while skipping the five feeds that failed the initial live check. Each imported feed is queued for refresh, so keep the queue worker running:

```sh
docker compose exec laravel.test php artisan sinora:import-opml \
    '/path/to/Inoreader Feeds 20261128.xml' \
    --skip='https://symfony.com/blog/rss.xml' \
    --skip='https://php.watch/feed/' \
    --skip='https://www.therialto.co.uk/feed/' \
    --skip='https://www.worksinprogress.co/feed/' \
    --skip='https://www.theanfieldwrap.com/feed/'
```

## Checks

```sh
composer run lint
composer run analyse
php artisan test
npm run build
```
