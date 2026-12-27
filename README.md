# Anslet

A support dashboard for Laravel 13 applications running PHP 8.3 or newer. Administrators can create FAQ, Knowledge base, Forum, Chat and System feed sections. FAQ sections support editing and publishing. The [MVP plan](docs/development/README.md) covers the remaining types.

## Install from a local checkout

Start in an application with Laravel's web session and sign-in configured. Adjust the path to the Anslet checkout as needed.

```sh
composer config repositories.anslet path ../anslet
composer require "jbxonline/anslet:@dev"
php artisan vendor:publish --tag=anslet-config
php artisan migrate
```

Composer discovers the service provider. The package loads its own routes, migrations and Blade views. No frontend build is required.

If upgrading from the initial dashboard, update the package with Composer and run `php artisan migrate` to add the FAQ table.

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

If the host caches configuration or routes, rebuild those caches after changing the settings. All admin routes use the configured dashboard path. Link to the dashboard with `route('anslet.dashboard')`.

## Use the dashboard

Sign in as an administrator and visit `/anslet/dashboard` or the configured path. Enter a name of up to 100 characters, choose a type and select **Add section**. The list shows the saved name and type. You can have multiple sections of each type.

## Manage FAQs

Open an FAQ section by name and select **Add FAQ**. Enter a single-line question of up to 255 characters and an answer of up to 50,000 characters including markup. Use the toolbar for bold, italics, bulleted lists, numbered lists and links. Select text and press **Ctrl+K** or **Cmd+K** to add or edit a link.

**Save draft** keeps the FAQ private. Expand a question to preview its answer. **Publish** makes it available to the host. Edits to a published FAQ go live as soon as you save. **Unpublish** returns it to draft. **Delete** asks for confirmation and removes the FAQ permanently.

## Display published FAQs

The host chooses where to display FAQs and who can see them. Anslet adds no public route. Pass an FAQ `Anslet\Models\Section` as `$section` to a host page and include the Blade view there.

```blade
@include('anslet::faqs.published', ['section' => $section])
```

For a custom layout, read `$section->publishedFaqs` and render `{{ $faq->question }}` and `{{ $faq->formattedAnswer() }}`. The relationship excludes drafts and inactive sections. The editor is local to the admin form. Published answers need no JavaScript.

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
