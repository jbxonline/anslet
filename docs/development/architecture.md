# Laravel integration

Target Laravel 13 and PHP 8.3 or newer for the first package. See the [installation guide](../../README.md) for setup and development commands.

## Where the work belongs

| The host application supplies | Anslet supplies |
| --- | --- |
| Sign-in, session and authenticated user | Checks on every dashboard read and write |
| Dashboard path, access settings and optional gate overrides | Default configuration and named routes |
| Database connection | Package migrations, sections, FAQ entries and indexed articles |
| Storage and search infrastructure | Section author roles, Markdown editing, publication, Scout search and article views |
| Navigation to the dashboard | Standalone Blade views with no frontend build |

Use a discoverable service provider to register configuration, routes, migrations and views. Keep host-specific role names, plan codes and model classes in the host. Applications sharing a database server need separate databases or table namespaces.

## Dashboard and sections

Group the dashboard and its form submission under the configured path. Use Laravel's web session, CSRF protection and the host's authentication. Check `admins` on each request unless the host defines `anslet.admin`, which replaces that check across Anslet. Never trust an administrator flag sent by a client.

Store each named section in `anslet_sections` with an ID, name, slug, type, position, visibility, allowed roles and timestamps. A PHP enum defines the accepted types and labels. List sections by position and then ID. Keep content and workflows specific to each type out of the shared table.

All section types share [four audiences](../../README.md#give-readers-access). The dashboard defaults to Hidden. A null visibility preserves the original host gate or inherited Home access for upgraded installations and legacy calls to `Section::add`. Set `visibility` explicitly when creating sections in application code. The package uses `EnsureCanViewSection` for reader pages and polls. Account routes, the mention directory and writes also require authentication.

Use the section ID for settings, content ownership and FAQ editing. Bind the section page and its article URLs by slug under `base_url`. Generate the slug from the name at creation unless the administrator supplies one. Keep existing slugs when editing other fields. Sections with FAQs, indexed articles, forum topics, chat messages or feed entries retain their type so their content stays accessible.

The [role manager](roles.md) checks `role_managers` in addition to administrator access on every role request. The host can override this second check with `anslet.manage-roles`. Both checks use `DashboardAccess` to evaluate a gate or match an email or Spatie role on the active guard.

The service provider selects the driver for the dashboard and facade. Spatie remains optional. Custom roles and memberships belong to Anslet, while Spatie role names and assignments belong to the host. The Spatie driver protects the configured role manager role and any additional names reserved by the host.

Pest feature tests boot Laravel through Orchestra Testbench. Exercise the optional role path with Spatie installed for development. Keep the runtime usable without it. Run Pint to check PHP style.

## FAQ entries

Each row in `anslet_faqs` belongs to a section. Scoped route bindings enforce ownership and middleware checks the section type. Only the publication action can change `is_published`. The [published view](../../README.md#display-published-faqs) uses the filtered relationship and renders escaped questions and sanitised answers.

The `answer` column stores Markdown. [FaqAnswer](../../src/Support/FaqAnswer.php) renders it with raw HTML stripped and unsafe links disabled. Symfony HTML Sanitizer restricts the output to formatting tags and HTTP, HTTPS and mailto links. Draft validation checks the rendered text and rejects empty answers. Hosts should call `formattedAnswer()` when displaying an answer.

## Shared editor

The [Blade editor](../../resources/views/components/editor.blade.php) keeps a named textarea as the form field. Milkdown Crepe starts in Visual mode and preserves the original Markdown for unchanged content. Switching to Markdown or submitting the form reads the current document synchronously. If the editor fails to load, the textarea stays visible. Conversation forms clear the editor and its undo history only after a confirmed send with no intervening changes.

Use `toolbar="fixed"` for articles and FAQs. The default floating toolbar appears on a text selection. The `article` preset adds slash commands, linked images and [image uploads](knowledge-base.md#add-images). The `faq` and `compact` presets simplify formatting for FAQ answers and chat. Only article editors load images. Chat and forum mention suggestions replace the current handle at the cursor in either mode.

Only pages with an editor request the local CSS and JavaScript from the authenticated asset route under `base_url`. To change the editor, run `npm ci` and `npm run build` in the package directory. Include the updated files in `resources/dist` with the source and lockfile. The build includes the licences for the bundled packages. Repeat the [editor checks](../agents/README.md#review-cases).

## Knowledge base and documentation

The host configures [storage and search](knowledge-base.md) once. Each section keeps its author role keys in `anslet_knowledge_base_settings`. The editor checks section access, current membership and article ownership on the server. Administrators can manage every article, including older pages without a known creator.

The section ID and logical path identify each article. Physical file names use random UUIDs independent of slugs. With disk storage, the database holds metadata and private file locations. Anslet reads Markdown from the selected Laravel disk for display and sends searchable text to the configured external Scout engine after publication. With database storage, Scout searches the database directly.

The [image plugin](../../resources/js/article-images.js) tracks the insertion point during an upload. Saving scans CommonMark image nodes and attaches pending uploads in the article transaction. [KnowledgeBaseImages](../../src/Support/KnowledgeBaseImages.php) checks ownership and retires unused files. The reader maps each identifier to a section route that checks publication and access on every request. Database storage uses the image table's existing data URI field. Disk storage keeps image bytes on the private disk.

`Anslet\KnowledgeBase` scopes browsing, search and article lookups to published pages in the given section. Support Home and section searches apply the section filter in Scout and recheck publication and section membership when loading database rows.

The [Documentation reader](knowledge-base.md#read-documentation) builds its directory from published article paths and titles in one query. Only the selected page needs its Markdown loaded. A folder disappears from the tree when its last visible article is unpublished or deleted.

## Forums

Each [forum](../../README.md#forums) stores its topic creation policy in `anslet_forum_settings`. Selected roles use the driver's name and role ID. The role picker lists labels without user counts and grants no membership management access.

Topic routes resolve the section by slug, check access and profile requirements, then look up the topic through that section. Topic creation saves the title and opening message in one transaction. Replies check the topic under a write lock so that a concurrent moderation action cannot leave a closed topic accepting new messages.

Messages use the authenticated user's identifier. The views resolve current profiles and render Markdown. Forum and chat notifications use the same Markdown parser as the displayed messages. Anslet profiles use initials in discussions because the personal avatar endpoint serves only its owner. The latest page polls for messages after the last displayed ID. Older pages use cursor pagination.

`anslet_forum_readers` stores a single subscription and read position per topic and user. Conditional updates only advance the position. The sections menu counts followed topics with unread messages in accessible forums. [ForumTopics](../../src/Support/ForumTopics.php) searches the selected list directly in the database, so forum posts stay out of the knowledge base search index.

Each pending report is unique per message and reporter. Moderation and answer selection lock the topic before looking up the message within it. Hiding a message clears its reports and any matching accepted answer. The topic revision changes when a message is hidden or restored or an answer changes. An open chat checks that revision and refreshes the conversation without replacing the reply form.

## Chat channels

Each [Chat section](../../README.md#chat-channels) owns one channel. Guests can read public history without writing a read position. The signed-in reader’s roles are resolved once per menu.

The channel loads the latest 50 messages, then polls by increasing message ID. Older pages use cursors. Each write locks the section and rechecks the audience. The open page also sends a fingerprint of the section ID, account and audience settings so a change stops the composer. The fingerprint protects against stale forms and never grants access.

Chat stores the original Markdown. Both history and live updates use [MessageMarkdown](../../src/Support/MessageMarkdown.php), shared with forums and system feeds. It renders GitHub Flavored Markdown, preserves line breaks, escapes raw HTML, disables unsafe links and displays image descriptions without requesting the images.

`anslet_chat_readers` records the highest message ID loaded per user and channel. The menu counts other users' messages beyond that position in visible channels. A delayed poll or an older page cannot move the position backwards.

## System feeds

The [Anslet facade](../../src/Facades/Anslet.php) resolves the [publisher](../../src/SystemFeed.php) through Laravel's container. Publishing is synchronous and independent of the web session. A transaction locks the section and checks its unique channel before inserting an entry. An optional event ID is unique within that section. Changing the URL or channel leaves the history attached to the section.

Only the host publishes entries. Reader routes scope each thread to the authorised feed. Replies and reactions recheck section access and their individual settings under the section lock. Each reaction is unique per entry, emoji and user. The timeline groups counts in one query and indicates the current reader's own reactions. Replies use the same profile lookup and conversation view as chat.

## Later section features

Give each section separate rules for reading, posting and moderating. For example, a tester could read a release feed and start a topic in the beta forum, while only staff could publish releases. Check the rules on the server for every action. Keep paid UI packages and WebSockets optional.

If support tickets are added, store the requester, subject, status and chronological messages. Start with **Open** and **Resolved**. Derive whose turn it is from the last reply. Track the last message each reader has seen so staff cannot clear a customer's unread indicator.

## Pilot integrations

- **First host.** Expose support to verified testers before they finish business setup. Use existing invitations to decide access to any beta forum.
- **Second host.** Supply independent staff permissions and a different layout. Permission to reply to a support request should confer no access to private application data.
