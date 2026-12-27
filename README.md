# Publish FAQs and search Markdown guides in Laravel

[![Latest Version on Packagist](https://img.shields.io/packagist/v/jbxonline/anslet.svg?style=flat-square)](https://packagist.org/packages/jbxonline/anslet)
[![MIT License](https://img.shields.io/badge/license-MIT-brightgreen.svg?style=flat-square)](LICENSE.md)
[![Total Downloads](https://img.shields.io/packagist/dt/jbxonline/anslet.svg?style=flat-square)](https://packagist.org/packages/jbxonline/anslet)

Anslet adds a support dashboard to your Laravel application. Write and publish FAQs from the dashboard, or keep guides in your Git repository and make them searchable with one Artisan command.

Your application handles sign-in and decides who can read each section. Anslet includes Blade views and [Laravel Scout](https://laravel.com/php/docs/13.x/scout), so you can get started without a frontend build or a separate search service.

## Installation

Anslet requires PHP 8.3 or later and Laravel 13.

Install the package via Composer.

```bash
composer require jbxonline/anslet
```

Publish the configuration and run the migrations.

```bash
php artisan vendor:publish --tag="anslet-config"
php artisan migrate
```

Laravel discovers the service provider automatically. Anslet loads its migrations directly from the package.

## Configuration

By default, nobody can access the dashboard. Add an administrator's email address to the `admins` array in [`config/anslet.php`](config/anslet.php).

```php
'admins' => [
    'emails' => ['admin@example.com'],
    'role' => null,
],
```

If your user model uses the `HasRoles` trait from [Spatie Laravel Permission](https://spatie.be/docs/laravel-permission), you can set `role` to a role such as `support-admin` on the current guard. A matching email **or** role grants access. For role-only access, leave `emails` empty.

Email addresses must match exactly. If your user model implements Laravel's `MustVerifyEmail` contract, the address must also be verified for email access.

## Usage

Sign in as an administrator and visit `/anslet/dashboard`. Give your section a name, choose a type and click **Add section**. You can create multiple sections of the same type.

To change the dashboard URL, edit `dashboard.path` in `config/anslet.php`. Use the named route in your navigation so the link follows that setting.

```blade
<a href="{{ route('anslet.dashboard') }}">Support dashboard</a>
```

### Manage roles

Run `php artisan migrate` after upgrading. To see **Roles**, a user must pass **both** the [administrator and role manager checks](#configuration). If you already define `anslet.manage-roles`, it continues to decide which administrators can manage roles. Remove that definition to use `role_managers` instead.

Under `roles` in `config/anslet.php`, set `driver` to `custom` (the default) for Anslet-only roles or `spatie` to manage the application's existing roles. **Spatie role changes can grant or revoke access across your application.** Anslet automatically protects the Spatie role configured under `role_managers`. Add other sensitive role names, including any used by your own gates, to `roles.protected_spatie_roles`.

Open **Dashboard → Roles** to create a role, choose a display name, color and icon, or manage users. See the [role guide](docs/development/roles.md) for host requirements, membership filters and the `AnsletRoles` facade.

### Display published FAQs

Create an **FAQ** section named **Billing**. Open it and click **Add FAQ**. Enter a question and answer, then click **Save draft**. Back in the FAQ list, expand the question to preview the answer and click **Publish** when it's ready.

Retrieve the section in your controller and pass it to your view as `$section`.

```php
use Anslet\Models\Section;

return view('billing', [
    'section' => Section::where('slug', 'billing')->firstOrFail(),
]);
```

Include the published FAQs in `resources/views/billing.blade.php`.

```blade
@include('anslet::faqs.published', ['section' => $section])
```

The view excludes drafts and inactive sections. For a custom layout, loop over `$section->publishedFaqs` and render `{{ $faq->question }}` and `{{ $faq->formattedAnswer() }}`.

### Index a knowledge base

Create a **Knowledge base** section named **Getting started**. Open it to see the source folder, then add a file such as `docs/knowledgebase/getting-started/welcome.md`.

```markdown
# Welcome

Learn how to set up your account and invite your team.
```

Run the indexing command whenever you add, edit, move or delete a guide.

```bash
php artisan anslet:knowledge-base:index
```

You can now browse and search the guides in the dashboard. To search from your own application, check the reader's access to the section before calling `search`.

```php
use Anslet\KnowledgeBase;
use Anslet\Models\Section;

$section = Section::where('slug', 'getting-started')->firstOrFail();

$articles = app(KnowledgeBase::class)->search($section, 'invite');
```

The default path is `/docs/knowledgebase/{slug}`. For a single section, set `knowledge_base.path` to a folder such as `/guides` to read Markdown files directly from that folder in your repository.

Scout uses the database by default. Set `ANSLET_SCOUT_DRIVER` to override your application's `SCOUT_DRIVER` for articles.

## Documentation

See the [knowledge base guide](docs/development/knowledge-base.md) for per-section paths, Algolia and Meilisearch examples, and rendering articles in your application. The [configuration file](config/anslet.php) lists all available settings.

<a name="develop-the-package"></a>

## Testing

```bash
composer test
```

## Contributing

Found a bug? [Open an issue](https://github.com/jbxonline/anslet/issues) with your PHP and Laravel versions and the steps to reproduce it.

## Credits

- [jbxonline](https://github.com/jbxonline)
- [All contributors](https://github.com/jbxonline/anslet/graphs/contributors)

## License

Anslet is available under the [MIT license](LICENSE.md).

The bundled copies of [Squire](resources/js/vendor/squire.LICENSE) and [DOMPurify](resources/js/vendor/purify.LICENSE) retain their own licenses.
