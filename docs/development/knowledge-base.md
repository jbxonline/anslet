# Markdown knowledge bases

## Organise the files

Set `knowledge_base.path` in `config/anslet.php` to the folder containing your Markdown files. Paths start at the Laravel application's base directory, even with a leading slash. For a single section with a guide at `blah/welcome.md`, use the following configuration.

```php
'knowledge_base' => [
    'path' => '/blah',
],
```

The default path is `/docs/knowledgebase/{slug}`. Anslet replaces `{slug}` with the section slug wherever it occurs in the path. If you previously configured a root such as `/guides` and want to keep a subfolder per slug, change it to `/guides/{slug}`. Open the section on the dashboard to see its resulting folder.

```text
docs/knowledgebase/
├── getting-started/
│   ├── welcome.md
│   └── account/
│       └── password.md
└── billing/
    └── invoices.md
```

For independent locations, set `section_paths` by slug. Each entry replaces the entire path for that section. This example reads `blah/welcome.md` for Getting started, `help/accounts/invoices.md` for Billing and the default folders for other sections.

```php
'knowledge_base' => [
    'path' => '/docs/knowledgebase/{slug}',
    'section_paths' => [
        'getting-started' => '/blah',
        'billing' => '/help/accounts',
    ],
],
```

Active sections need distinct folders. The indexer rejects identical or overlapping source folders so one section cannot accidentally include another's articles.

Use UTF-8 Markdown with a leading level-one heading for the article title. Otherwise Anslet derives a title from the filename. In `welcome.md`, link to the password guide with `[Reset your password](account/password.md)`. The dashboard keeps the same relative paths. It strips raw HTML and disables unsafe Markdown links. Serve images separately through the host.

## Refresh the index

Run `php artisan migrate` when installing or upgrading. Run `php artisan anslet:knowledge-base:index` after adding sections or changing the files, root or driver. On [Laravel Cloud](https://laravel.com/cloud/docs/environments#deploy-commands), include the Markdown files in the deployment and put the indexing command after migrations in **Deploy Commands**.

The command scans nested `.md` and `.markdown` files, ignoring hidden files, file symlinks and other extensions. It stores each article's relative path, title, plain text and Markdown in `anslet_knowledge_base_articles`. Pages read this snapshot, so file changes take effect on the next run. Every indexed file is readable in its section. Keep drafts elsewhere.

- Edits retain the article URL. Moving or deleting a file removes its old URL on the next run.
- An empty folder clears that section's entries. For a path ending in `/{slug}`, a missing slug folder under an existing parent counts as empty. Inactive sections are excluded.
- A missing literal path or parent folder fails the command and preserves the previous index. Keep empty folders in Git with a `.gitkeep` file if needed. Use real repository directories for the configured paths. A symlink in place of a directory fails the command.

## Configure Scout

Composer installs [Laravel Scout](https://laravel.com/php/docs/13.x/scout) with Anslet. A new application can run the indexing command and search its database without publishing `config/scout.php`. Scout reads its own environment variables. Anslet supplies the driver and article settings in `config/anslet.php` under `knowledge_base.scout`.

| Setting | Effect |
| --- | --- |
| `ANSLET_SCOUT_DRIVER` | Selects the Scout engine for knowledge base articles only. |
| `SCOUT_DRIVER` | Selects the host's engine and, unless overridden, the article engine. |
| Neither variable set | Articles use Scout's `database` engine. |

To follow a driver chosen in PHP by the host, set `knowledge_base.scout.driver` to `null`. Anslet leaves the global `scout.driver` setting alone.

Search covers the title, relative path and plain text. Scout's engine decides how to match and rank results. The [database engine](https://laravel.com/php/docs/13.x/scout#database-engine) uses substring matches for these fields, including on Laravel Cloud's [MySQL](https://laravel.com/cloud/docs/resources/databases/laravel-mysql) and [Postgres](https://laravel.com/cloud/docs/resources/databases/postgres). Browsing with an empty query lists the local articles alphabetically.

### Use a hosted engine

Install the chosen engine's PHP client in the host application. Set its credentials through the host environment. Use a distinct `SCOUT_PREFIX` for each application and environment sharing a search service. The service receives one record per file with the article title, path, plain text, document ID and numeric section ID. Keep the index and credentials private.

The example settings in `knowledge_base.scout.index_settings` apply to the selected driver and the `Anslet\Models\KnowledgeBaseArticle` index only. If the host already has `config/scout.php`, its settings for that index take precedence. Preserve the `section_id` filter when overriding the filter settings.

#### Algolia

Install the [Algolia client](https://laravel.com/php/docs/13.x/scout#algolia) with `composer require algolia/algoliasearch-client-php`. Check [Algolia's record size limits](https://www.algolia.com/doc/guides/scaling/algolia-service-limits) for long guides. Anslet supplies `filterOnly(section_id)` under `attributesForFaceting`.

```dotenv
ANSLET_SCOUT_DRIVER=algolia
SCOUT_PREFIX=myapp_production_
ALGOLIA_APP_ID=your-app-id
ALGOLIA_SECRET=your-server-key
```

```sh
php artisan scout:sync-index-settings --driver=algolia
php artisan anslet:knowledge-base:index
```

#### Meilisearch

Install the [Meilisearch client](https://laravel.com/php/docs/13.x/scout#meilisearch) with `composer require meilisearch/meilisearch-php`. Anslet includes `section_id` in `filterableAttributes`.

```dotenv
ANSLET_SCOUT_DRIVER=meilisearch
SCOUT_PREFIX=myapp_production_
MEILISEARCH_HOST=https://your-search-host.example
MEILISEARCH_KEY=your-server-key
```

```sh
php artisan scout:sync-index-settings --driver=meilisearch
php artisan anslet:knowledge-base:index
```

### Switch engines

Refresh cached configuration after changing drivers or credentials. For a hosted engine, sync settings first. Scout's settings command applies all configured indexes for the specified driver. Run the Anslet command to submit all articles, including unchanged files. If `SCOUT_QUEUE` is enabled, run the host's queue workers. Hosted engines may also process updates asynchronously.

To use the database locally, set `ANSLET_SCOUT_DRIVER=database` and rerun the Anslet command. Only the selected engine receives changes. Retire unused external indexes separately. If returning to an old hosted service, use a fresh index prefix or clear the old article index before repopulating it.

## Use a host page

The package routes are administrator-only. To offer articles elsewhere, authorise the reader for the selected section on **both** search and detail requests. Inject `Anslet\KnowledgeBase` as `$library` and pass an active `Anslet\Models\Section`. Validate search input as a string of up to 200 characters.

- `$library->search($section, $query)` returns a paginator. Use an empty string to browse. Use each result's `path`, `title` and `excerpt($query)` for the listing.
- `$library->article($section, $path)` reads the indexed article by its section-relative path, such as `account/password.md`. Render `{{ $article->title }}` and `{{ $article->formattedContent() }}` in Blade. Preserve the folder structure in the page URL for relative links.
