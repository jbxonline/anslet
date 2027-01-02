# Knowledge bases and documentation

Anslet creates, edits and publishes Markdown articles through the package. The host controls storage and search infrastructure. Each Knowledge base or Documentation section has its own audience, authors and content.

## Set up a section

1. Under **Add section**, choose **Knowledge base** for a library of cards or **Documentation** for a reading pane with a folder tree. Give the section a name and URL slug.
2. Set **Access** for readers. [Section permissions](../../README.md#give-readers-access) and the optional host gate also apply to authors.
3. Under **Author roles**, select the roles that can contribute. Leave every box unchecked to give only admins authoring access.
4. If your developer has registered [host layouts](../../README.md#host-layouts), choose a **Page layout** for readers. Your site can supply the header and footer while Anslet handles search, folders and articles.
5. Save the section. Open it from the dashboard to write the first article.

Role keys use the configured [role driver](roles.md). Changing a role's name keeps its assignments. Removing membership or clearing the author role prevents further edits. A private section may have different reader and author roles. A contributor needs both permissions. Hidden sections remain admin-only.

| Action | Reader | Author | Administrator |
| --- | --- | --- | --- |
| Browse or search published pages | Yes | Yes | Yes |
| Create articles | No | Yes | Yes |
| Manage drafts, edit and publish | No | Own articles | All articles |
| Create folder introductions or permanently delete articles | No | No | Yes |

## Write and publish

Choose **New article** and enter the title. Use the fixed toolbar in **Visual**, type `/` on an empty line to choose a block, or switch to **Markdown** to edit the source.

Add a category, a short card summary or comma-separated tags. Under **Icon and colour**, choose **Change** to search Font Awesome Free by name or keyword. Choose a colour and click **Apply**. A folder introduction sets the icon for the folder card. **Use defaults** restores the standard file or folder icon on cards and removes the custom icon from the heading.

Use **Save draft** to keep working or **Publish article** to make the page available to readers. **Manage articles** lists the pages you can edit. Moving a published page to draft removes it from reader pages, shortcuts and search.

To group articles, enter a folder such as `account/billing`. Use lowercase words separated by hyphens and forward slashes. Publishing creates any missing folders. Admins can choose **Use this page as the folder introduction** for one page per folder. Leave the folder blank to introduce the knowledge base itself.

A page titled “Change plan” in that folder opens at `/read/account/billing/change-plan` under the section URL. A folder opens at `/browse/account/billing`. Editing the title keeps the original URL. Markdown links such as `[Change plan](change-plan.md)` resolve relative to the current logical folder. Raw HTML is stripped and unsafe links are disabled.

## Add images

In **Visual**, choose **Insert image** to select a file or enter a web URL. You can also drop files or paste a screenshot in either editing mode. Double-click an image in **Visual** to add a description for screen readers. Leave it blank for a decorative image.

Drag the lower-right handle to change the display width while keeping the aspect ratio. You can also tab to the handle and use the arrow keys. Hold Shift for one-pixel steps. Double-click the handle to restore the natural size. The image always fits within the reader's column.

The editor accepts PNG, JPEG and WebP files up to 20 MB and 40 megapixels. Use still images. Converting an animated file can flatten it to one frame.

- The browser keeps files that fit within 2,048 pixels on the longest side and 512 KB. It scales larger dimensions proportionally. For screenshots, it tries lossless PNG first. Larger files use WebP where supported, adjusting quality and dimensions to target 512 KB.
- Laravel checks the file type, dimensions and a hard limit of 1 MB per upload. Anslet stores one copy of the uploaded result. Resizing changes the Markdown width marker, so you can enlarge the image again without another upload.
- Uploaded images use the article storage driver and follow the section's access rules. Save a draft within 24 hours to keep an upload. Pending files are private to the uploader and expire after 24 hours. Later uploads clear expired files in batches.
- Each upload belongs to one article. Saving after removing its last reference deletes the file. Linked web images stay on the external host. Readers load those URLs directly.

In Markdown, keep the generated `anslet-image:` identifier intact. The optional suffix `#anslet-width=360` sets a width of 360 pixels. Anslet resolves the identifier when rendering the page, so changing the section URL or moving storage keeps the image available.

## Read documentation

For example, name a Documentation section **Docs** and choose **Public** to make it available to everyone. Drag it to the desired position in the dashboard. On the web, Documentation defaults to a collapsed section menu. Choose **Full**, **Collapsed** or **Hidden** in the section settings. In Anslet Desktop each user can collapse or expand the sidebar. The contents tree with search, folders and published articles remains available in every mode. On small screens, open **Contents**.

The reader opens the section introduction first. To choose that page, publish an article with **Use this page as the folder introduction** checked and leave the folder blank. A folder link opens its own introduction. Without an introduction, the reader opens the first published article in that branch. Articles appear alphabetically before subfolders.

Expand a folder and choose an article to read it. Direct links expand the path to the selected article. Submit a search to see matches from this section in the sidebar and read the first match. Choose a result to return to the tree at that article. **Clear** returns to the section start.

## Configure authors

New articles use the signed-in account as their owner. The byline can show the current name and avatar for supported user IDs. Configure the host user lookup under `authors` in `config/anslet.php`. The [profile driver](../../README.md#support-profiles) determines which display name and avatar readers see. Older bylines are preserved separately from edit permissions.

The default user lookup follows the current guard's table and primary key. To resolve names from a related table, set `authors.name_column` to a qualified field such as `profiles.display_name` and `authors.name_user_column` to its user key. For private avatar paths, set `authors.avatar_column`, `authors.avatar_disk` and `authors.avatar_directory`. Render the same byline in another Blade view with `<x-anslet::author :author="$article->author" />`.

## Configure storage and search

Set the following keys in the host's `config/anslet.php`. Section administrators never choose a disk, credential, path or search engine.

| Key | Default | Purpose |
| --- | --- | --- |
| `knowledge-base.storage.driver` | `database` | Select `database` or `disk`. |
| `knowledge-base.storage.disk` | `local` | Name of a private disk defined in `config/filesystems.php`. |
| `knowledge-base.scout.driver` | `ANSLET_SCOUT_DRIVER`, then `SCOUT_DRIVER`, then `database` | External Scout engine for disk storage. Set to `null` in PHP to follow the host's Scout driver. |

**Database storage** keeps Markdown, card summaries and searchable text in the database. Anslet always uses Scout's database engine in this mode. The host's global Scout driver stays unchanged.

**Disk storage** uses private Markdown files with random names and a separate private text file for an optional card summary. The database retains the title, logical path, tags, category, icon, author, publication status and file references. Renaming a section leaves the files in place. Use persistent storage shared by the web and queue workers. A local disk works on a persistent single host. A cloud disk can serve multiple instances.

Disk storage requires an external Scout engine. The built-in database, collection and null engines cannot be used. Install the client for the selected engine in the host application and supply credentials through Scout. For example, with a private disk named `s3` and Meilisearch, set these values.

```dotenv
ANSLET_KNOWLEDGE_BASE_DRIVER=disk
ANSLET_KNOWLEDGE_BASE_DISK=s3
ANSLET_SCOUT_DRIVER=meilisearch
SCOUT_PREFIX=myapp_production_
```

For Algolia, set `ANSLET_SCOUT_DRIVER=algolia`. The package supplies default filter settings for both engines under `knowledge-base.scout.index_settings`. Keep `section_id` filterable if overriding them. After configuring the engine, sync index settings with `php artisan scout:sync-index-settings --driver=meilisearch` or the equivalent for your driver.

Publication sends the title, logical path, plain text, category, tags, summary, document ID, section ID and publication details to Scout. Returning a page to draft or deleting it removes the search document. Run queue workers if `SCOUT_QUEUE` is enabled. Keep external indexes private. Use separate index namespaces for different databases or tenants because section IDs can repeat. Hosts with multiple tenants must establish the correct database and Scout prefix for requests, commands and queued jobs.

## Upgrade or move existing articles

1. Before upgrading, use the previous version to index any repository changes you want to keep. Unindexed files and unpublished repository drafts are outside the database snapshot.
2. Run `php artisan migrate`. Existing article IDs, links, folders, bylines and embedded images remain available. Admins manage legacy pages because bylines alone cannot establish ownership.
3. Replace the former `knowledge_base` block in any published configuration with the [current settings](../../config/anslet.php). Repository paths and section overrides are retired. Refresh the application's cached configuration.
4. When changing storage or disk names, keep the previous disk accessible. Back up the database and files, then run `php artisan anslet:knowledge-base:index --move`. The command moves uploaded images and existing pages, including drafts, to the configured storage and submits published articles to external Scout. It commits one image or article at a time, so a retry can continue after an interruption.

Ordinary edits update search automatically. Run `php artisan anslet:knowledge-base:index` to repopulate a new external index from managed articles. It never scans a repository or discovers files placed on the disk manually. If the command reports a storage mismatch, run it with `--move`. Retire unused indexes and credentials separately.

## Use a host page

Check `Anslet\Http\Middleware\EnsureCanViewSection::allowed($section)` on every reader request. Inject `Anslet\KnowledgeBase` as `$library`. Pass a Knowledge base or Documentation section and validate any search query as a string of up to 200 characters.

- `$library->browse($section, 'account')` returns the overview, immediate folders and articles. Omit the path for the root.
- `$library->search($section, $query)` returns paginated results. Use `$article->excerpt($query)` for the listing.
- `$library->read($section, 'account/change-plan')` looks up a published article by reader path.
- Use `$article->url($libraryUrl)` and `$article->formattedContent($libraryUrl)` to generate article URLs and render Markdown with internal links.
