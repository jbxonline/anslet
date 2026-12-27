# Markdown knowledge bases

## Organise the files

Set `knowledge_base.path` in `config/anslet.php` to the folder containing your Markdown files. Paths start at the Laravel application's base directory, even with a leading slash. For a single section with a guide at `blah/welcome.md`, use the following configuration.

```php
'knowledge_base' => [
    'path' => '/blah',
],
```

The default path is `/docs/knowledgebase/{slug}`. Anslet replaces `{slug}` with the section slug. For example, `/anslet/getting-started` uses the folder `docs/knowledgebase/getting-started`. If you previously configured a root such as `/guides` and want to keep a subfolder per slug, change it to `/guides/{slug}`. Open section settings to see the resulting folder.

```text
docs/knowledgebase/
├── getting-started/
│   ├── index.md
│   ├── welcome.md
│   └── account/
│       ├── index.md
│       └── password.md
└── billing/
    └── invoices.md
```

For independent locations, key `section_paths` by section slug. This example reads `blah/welcome.md` for Getting started, `help/accounts/invoices.md` for Billing and the default folders for other sections.

```php
'knowledge_base' => [
    'path' => '/docs/knowledgebase/{slug}',
    'section_paths' => [
        'getting-started' => '/blah',
        'billing' => '/help/accounts',
    ],
],
```

All sections need distinct folders. The indexer rejects identical or overlapping source folders so one section cannot accidentally include another's articles.

Article paths are relative to the section folder. Changing `base_url` from `/anslet` to `/help` keeps the same folder, indexed paths and article IDs. If you change the slug, check the source folder in section settings before reindexing.

## Browse folders

The root and each nested folder use the same layout.

1. The optional `index.md` supplies the heading and full introduction.
2. Each immediate subfolder gets a square card in a grid. Opening a card shows that folder's contents.
3. Each other Markdown file in the current folder gets a full-width article link.

Both groups are sorted by title. A folder without an index still appears, even when empty. Use one index per folder. Anslet also recognises `index.markdown` and ignores case when identifying index files. Search covers the entire knowledge base. A matching index opens its folder.

Use UTF-8 Markdown. In `welcome.md`, link to the password guide with `[Reset your password](account/password.md)` and the folder with `[Your account](account/index.md)` or `[Your account](account/)`. Anslet resolves relative links to indexed guides and folders. The dashboard strips raw HTML and disables unsafe Markdown links.

Reader URLs use `/browse/account` and `/read/account/password` under the section URL. Old links ending in a Markdown filename redirect to the corresponding page. When filenames in one folder produce the same article slug, Anslet adds a numeric suffix such as `-2`.

## Customise cards

Add a YAML block at the start of a file. Use the same fields in an article or a folder's index. For example, put this in `account/index.md`.

```markdown
---
title: Your account
category: Course
icon: graduation-cap
intro: Learn how to sign in and protect your account.
tags: [login, security]
featured_image: img/account.svg
author: writer@example.test
published: true
publish_date: '2026-01-01'
---

Start by setting your password. Then invite your team.
```

All fields are optional. Quote text containing a colon followed by a space.

| Field | Default |
| --- | --- |
| `title` | The leading level-one heading, then a readable file or folder name. The root falls back to the section name. |
| `category` | Section for a folder, Article for a guide. Cards also use this default when the category repeats the title. Scout retains the original category. |
| `icon` | `folder` or `file-text`. Use a Font Awesome Free icon name such as `book-open`, `fa-receipt` or `graduation-cap`. Unknown names use the default. |
| `intro` | The opening paragraph, shortened to 180 characters. |
| `tags` | An empty list. Use a YAML list of searchable terms. |
| `featured_image` | No image. Use a path in the section's `img` directory. |
| `author` | No byline. Supply a name, user ID or email. |
| `published` | `true`. Set to `false` to exclude a draft. |
| `publish_date` | No restriction. Use `YYYY-MM-DD` to include a page on the first reindex on or after that date in the application's timezone. |

The title appears once on the page, even when the file also starts with a heading. The intro customises the card only. Readers see the full Markdown body when they open the page. Invalid YAML or multiple index files in one folder stop the rebuild and leave the previous snapshot intact.

An unpublished or future-dated `index.md` excludes the entire folder and its descendants. Schedule a regular reindex if you use publication dates.

## Embed private images

Put images under `img/` at the root of each knowledge base. The indexer skips directories named `img` at every level, including any Markdown files inside them. For a section rooted at `/docs/knowledge-base`, use `featured_image: /docs/knowledge-base/img/account.svg` or `featured_image: img/account.svg`. From `account/password.md` you can also write `![Reset form](../img/reset.png)`.

Anslet stores each referenced PNG, JPEG, GIF, WebP or SVG once per section in `anslet_knowledge_base_images` and embeds it as a data URI. Missing files, symlinks and files outside the section's image directory cannot be embedded. Allow `data:` in your site's `img-src` policy if needed. Font Awesome Free SVGs come from the Composer dependency.

## Configure authors

Use `author: Support team` for a literal name. Numeric IDs, UUIDs, ULIDs and email addresses are looked up when the page opens. A missing user or blank display name hides the byline. A missing avatar leaves the name visible. Changing a user's name or avatar takes effect without reindexing.

With [separate support profiles](../../README.md#support-profiles), Anslet resolves the author reference to a host user ID, then reads only that user's Anslet display name and avatar. Make sure `authors.id_column` matches the authentication identifier. Until the author sets a support display name, the byline stays hidden. Literal names still appear as written.

With host profiles, the default lookup follows the active guard's user table and primary key, using `email` and `name`. Set `authors` in `config/anslet.php` to match your schema. These database settings are independent of the signed-in user's `profile.host` attributes. For example, an application with a members table and separate profile and photo tables could use these settings.

```php
'authors' => [
    'users_table' => 'members',
    'id_column' => 'id',
    'email_column' => 'email',
    'name_column' => 'profiles.display_name',
    'name_user_column' => 'member_id',
    'avatar_table' => 'photos',
    'avatar_column' => 'url',
    'avatar_user_column' => 'member_id',
],
```

For a name on the users table, set `name_column` to `name`, `display_name` or a qualified column such as `members.display_name`. A related table joins its configured user column (default `user_id`) to the users table's primary key. Use one profile and one avatar row per user. The active user model's scopes apply when querying its table. A different users table uses the default database connection directly.

If `avatar_column` is unset, Anslet checks `avatar_url`, `profile_photo_url` and `avatar` on the user. For a URL on the users table, set `avatar_column` and leave `avatar_table` unset. For private files such as `avatars/writer.jpg`, set `avatar_column` to the path field, `avatar_disk` to the Laravel disk name and `avatar_directory` to `avatars`. The component embeds PNG, JPEG, GIF and WebP files up to 2 MiB.

Reuse the byline in any Blade view.

```blade
<x-anslet::author :author="$article->author" />
```

## Refresh the index

Run `php artisan migrate` followed by `php artisan anslet:knowledge-base:index` when installing or upgrading. Reindex after changing sections, folders, files, the root or the driver. On [Laravel Cloud](https://laravel.com/cloud/docs/environments#deploy-commands), include the Markdown files in the deployment and put the indexing command after migrations in **Deploy Commands**.

The command scans nested `.md` and `.markdown` files, skipping hidden entries, symlinks, image directories and other extensions. It stores the folder tree in `anslet_knowledge_base_folders` and each page's path, slug, metadata, plain text and Markdown body in `anslet_knowledge_base_articles`. Pages read this snapshot, so file changes take effect on the next run.

- Edits retain the article URL. Moving or deleting a file removes its old URL on the next run.
- An empty folder clears that section's entries. For a path ending in `/{slug}`, a missing slug folder under an existing parent counts as empty. Hidden sections stay indexed for administrators.
- A missing literal path or parent folder fails the command and preserves the previous index. Keep empty folders in Git with a `.gitkeep` file if needed. Use real repository directories for the configured paths. A symlink in place of a directory fails the command.

## Configure Scout

Composer installs [Laravel Scout](https://laravel.com/php/docs/13.x/scout) with Anslet. A new application can run the indexing command and search its database without publishing `config/scout.php`. Scout reads its own environment variables. Anslet supplies the driver and article settings in `config/anslet.php` under `knowledge_base.scout`.

| Setting | Effect |
| --- | --- |
| `ANSLET_SCOUT_DRIVER` | Selects the Scout engine for knowledge base articles only. |
| `SCOUT_DRIVER` | Selects the host's engine and, unless overridden, the article engine. |
| Neither variable set | Articles use Scout's `database` engine. |

To follow a driver chosen in PHP by the host, set `knowledge_base.scout.driver` to `null`. Anslet leaves the global `scout.driver` setting alone.

Search covers the title, relative path, plain text, category, tags and intro. Scout's engine decides how to match and rank results. The [database engine](https://laravel.com/php/docs/13.x/scout#database-engine) uses substring matches for these fields, including on Laravel Cloud's [MySQL](https://laravel.com/cloud/docs/resources/databases/laravel-mysql) and [Postgres](https://laravel.com/cloud/docs/resources/databases/postgres).

### Use a hosted engine

Install the chosen engine's PHP client in the host application. Set its credentials through the host environment. Use a distinct `SCOUT_PREFIX` for each application and environment sharing a search service. The service receives the six search fields, document ID, numeric section ID, publication flag and publish date. Raw front matter, author references, avatars, icons and image data stay local. Keep the index and credentials private.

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

The built-in pages allow administrators and readers granted [section access](../../README.md#give-readers-access). To offer articles elsewhere, authorise the reader for the selected section on **both** search and detail requests. Inject `Anslet\KnowledgeBase` as `$library` and pass an active `Anslet\Models\Section`. Validate search input as a string of up to 200 characters.

- `$library->browse($section, 'account')` returns an array with `overview`, `folders` and `articles`. Omit the path for the root. Each folder has a `title()` and an optional `overview` article with the card fields.
- `$library->search($section, $query)` returns a paginator. An empty query still returns an alphabetical list of all indexed documents. Use each result's `title` and `excerpt($query)` for the listing.
- If you follow the dashboard URL scheme, use `$folder->url($libraryUrl)` and `$article->url($libraryUrl)` for links. Pass the same section URL to `$article->formattedContent($libraryUrl)` to resolve internal links. Use `$library->read($section, 'account/password')` to look up a guide by its reader path.
- `$library->article($section, $path)` reads the indexed article by its section-relative path, such as `account/password.md`. Render `{{ $article->title }}` and `{{ $article->formattedContent() }}` in Blade. Preserve the folder structure in the page URL for relative links.
