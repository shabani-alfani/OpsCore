# OpsCore

OpsCore is a Laravel operations platform for task coordination, infrastructure monitoring, deployments, and secure remote file management.

## Modules

- Task Core with scheduling, reminders, email, and SMS delivery
- Server, database, SSL certificate, and website monitoring
- Deployment Manager with controlled SSH and Git workflows
- File Manager with approved-root SFTP access and verified transfers
- Encrypted credentials and reusable SSH gateway/tunnel profiles

## Local setup

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Configure PostgreSQL, mail, SMS, queues, and monitoring settings in `.env`. Never commit `.env`, private keys, database files, or production credentials.

For scheduled monitoring and notifications, run the Laravel scheduler and queue worker:

```bash
php artisan schedule:work
php artisan queue:work
```

## Tests

```bash
php artisan test
```
