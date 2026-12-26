# Anslet

A support dashboard for Laravel 13 applications running PHP 8.3 or newer. Administrators can list and create FAQ, Knowledge base, Forum, Chat and System feed sections. Customer-facing content and conversations are [planned separately](docs/development/README.md).

## Install from a local checkout

Start in an application with Laravel's web session and sign-in configured. Adjust the path to the Anslet checkout as needed.

```sh
composer config repositories.anslet path ../anslet
composer require "jbxonline/anslet:@dev"
php artisan vendor:publish --tag=anslet-config
php artisan migrate
```

Composer discovers the service provider. The package loads its own routes, migration and Blade views. No frontend build is required.

## Configure administrators

Edit the host's `config/anslet.php`. Both access options are empty by default, so the dashboard starts closed.

```php
return [
    'dashboard' => [
        'path' => '/anslet/dashboard',
    ],

    'admins' => [
        'emails' => ['admin@example.com'],
        'role' => null,
    ],
];
```

- **Email access** uses an exact match against the signed-in user's email. If the user implements Laravel's `MustVerifyEmail` contract, the address must be verified. Otherwise the host must establish ownership of the address.
- **Role access** uses a single role name such as `'support-admin'`. This option needs Spatie Laravel Permission configured on the host user via `HasRoles`. The role must belong to the current authentication guard.
- **Either match grants access.** Set `emails` to `[]` for role-only access, or leave `role` as `null` for email-only access. The host handles guest sign-in through its normal `auth` middleware. Signed-in users without access receive HTTP 403.

If the host caches configuration or routes, rebuild those caches after changing the settings. Both the dashboard and section creation use the configured path. Link to the dashboard with `route('anslet.dashboard')`.

## Use the dashboard

Sign in as an administrator and visit `/anslet/dashboard` or the configured path. Enter a name of up to 100 characters, choose a type and select **Add section**. The list shows the saved name and type. You can have multiple sections of each type.

## Develop the package

Run these commands from the Anslet checkout with Docker Compose. The `php` service runs one command at a time in the Composer image. It mounts the checkout at `/app`, so dependencies and formatting changes persist after the container exits.

```sh
docker compose run --rm -T php composer install --no-interaction
docker compose run --rm -T php composer lint
docker compose run --rm -T php composer test
```

Pest runs the feature tests with Orchestra Testbench and an in-memory SQLite database. Spatie is installed as a development dependency to exercise real roles. No running web server or database service is required.

To run one Pest file or apply Pint fixes to a specific file, pass its path after `--`.

```sh
docker compose run --rm -T php composer test -- tests/Feature/DashboardTest.php
docker compose run --rm -T php composer format -- src/Models/Section.php
```

With local PHP, Composer and the SQLite extension, omit `docker compose run --rm -T php`. The `composer lint` command checks style without writing files.

See the [documentation index](docs/README.md) for the MVP, integration decisions and review cases.
