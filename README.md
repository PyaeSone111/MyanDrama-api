# MyanDrama Laravel API

Central REST API for the MyanDrama short-drama streaming platform.

## Stack

- Laravel 13
- PHP 8.3+
- MySQL 8
- Laravel Sanctum
- Redis-ready queue and cache configuration

## Local setup

```bash
cd laravel
cp .env.example .env
composer install
php artisan key:generate
```

Configure MySQL credentials in `.env`, then create migrations/seeders in later phases.

Start the API:

```bash
php artisan serve
```

Default origin: `http://localhost:8000`

Health check:

```text
GET /api/v1/health
```

## Notes

- Do not expose Bunny Stream API keys or signing keys to React apps.
- Admin APIs will live under `/api/v1/admin`.
- Customer APIs live under `/api/v1`.
- Database migrations are created with Artisan and are not executed automatically by this foundation phase.
