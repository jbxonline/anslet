# Laravel integration

Target Laravel 13 and PHP 8.3 or newer for the first package. See the [installation guide](../../README.md) for setup and development commands.

## Where the work belongs

| The host application supplies | Anslet supplies |
| --- | --- |
| Sign-in, session and authenticated user | Checks on every dashboard read and write |
| Dashboard path, access settings and optional gate overrides | Default configuration and named routes |
| Database connection | Package migrations, sections, FAQ entries and indexed articles |
| Storage and search infrastructure | Section author roles, Markdown editing, publication, Scout search and article views |
| Navigation to the dashboard and optional Blade layouts | Standalone views and readers that fit inside a host layout |

Use a discoverable service provider to register configuration, routes, migrations and views. Keep host-specific role names, plan codes and model classes in the host. Applications sharing a database server need separate databases or table namespaces.

## Dashboard and sections

Group the dashboard and its form submission under the configured path. Use Laravel's web session, CSRF protection and the host's authentication. Check `admins` on each request unless the host defines `anslet.admin`, which replaces that check across Anslet. Never trust an administrator flag sent by a client.

Store each named section in `anslet_sections` with an ID, name, slug, type, position, visibility, allowed roles, optional icon and colour, and timestamps. `SectionType` defines the labels and default icons and colours. List sections by position and then ID. Keep content and workflows specific to each type out of the shared table.

Shared sections offer [four audiences](../../README.md#give-readers-access) and default to Hidden. Ticket sections use Private or Hidden with separate posting and agent roles. A null visibility preserves the original host gate or inherited Home access for upgraded installations and legacy calls to `Section::add`. Set `visibility` explicitly when creating sections in application code. The package uses `EnsureCanViewSection` for reader pages and polls. Account routes, the mention directory and writes also require authentication.

Use the section ID for settings, content ownership and FAQ editing. Generate a unique slug from the name at creation unless the administrator supplies one. Keep existing slugs when editing other fields. Sections with FAQs, indexed articles, forum topics or channel posts retain their type so their content stays accessible.

Section routes bind by `route_path`, the effective prefix and slug together. A null `prefix` follows `base_url`, an empty string selects the site root and a custom path applies only to that section. [SectionRoutes](../../src/Http/SectionRoutes.php) checks for route collisions while saving. For custom paths it reuses the named routes’ constraints, controllers and middleware after Laravel tries host routes and before the fallback. Prefix changes take effect without rebuilding the route cache.

The web menu filters accessible sections by `show_in_navigation`, keeping dimmed links for admins. The current section’s `navigation` controls whether the web menu appears in full, as icons or at all. Desktop requests use `show_on_desktop` for all users and always use Anslet’s layout. The sidebar starts expanded and saves each user’s full or collapsed preference in local storage per installation. Menu settings leave the audience, Support Home results and root redirect unchanged.

The [root redirect](../../README.md#root-redirect) uses one row in `anslet_settings`. A null section ID means the first visible section. [RootRedirect](../../src/Http/RootRedirect.php) checks the setting before Laravel matches a request to the support root. It leaves an explicit host route alone and adds the redirect only when enabled. A request flag keeps an earlier redirect from matching after an administrator disables it in a long-running worker. This keeps database reads out of application boot and the setting out of the route cache.

Use `route('anslet.home')` to generate the support URL. [UrlRoutes](../../src/Http/UrlRoutes.php) checks Laravel’s registered routes first and supplies the support URL only when that name is missing. The host keeps its own missing-route resolver, including with cached routes. The redirect is registered on demand, so `Route::has('anslet.home')` and `route:list` do not indicate whether it is enabled.

The [role manager](roles.md) checks `role_managers` in addition to administrator access on every role request. The host can override this second check with `anslet.manage-roles`. Both checks use `DashboardAccess` to evaluate a gate or match an email or Spatie role on the active guard.

The service provider selects the driver for the dashboard and facade. Spatie remains optional. Custom roles and memberships belong to Anslet, while Spatie role names and assignments belong to the host. The Spatie driver protects the configured role manager role and any additional names reserved by the host.

Pest feature tests boot Laravel through Orchestra Testbench. Exercise the optional role path with Spatie installed for development. Keep the runtime usable without it. Run Pint to check PHP style.

## Desktop sign-in

[Desktop sign-in](../../README.md#desktop-sign-in) is opt-in. The client opens the host's `account/desktop/authorize` route under the support prefix in the default browser. The browser authenticates normally. The CSRF-protected approval binds the account and pending request for ten minutes. The only return address is `http://127.0.0.1:{port}/anslet/callback` on the originating computer. The desktop checks the state and issuer and exchanges the single-use code with its S256 PKCE verifier within 60 seconds. The approval and code exchange require the configured origin. Use HTTPS outside loopback development.

The desktop gets a separate Secure, HttpOnly, host-only session cookie. Its main process uses OS-backed encryption to save that credential per connection and restore it on launch. The server keeps its digest in `anslet_desktop_devices` without a scheduled expiry. [DesktopSession](../../src/Http/Middleware/DesktopSession.php) checks the device, current user, security fingerprint and optional `anslet.connect-desktop` gate on each Anslet request. It sets the guard's user for that request only. Host pages and device approvals require their own browser sign-in. Desktop sign-out and browser revocation at `account/desktop/devices` delete the corresponding device record.

The upgrade migration discards expired approvals and preserves current ones. Start the updated desktop before the previous cookie expires to import it. The support root confirms a desktop connection with no visible sections when the user lacks dashboard access. Direct section and dashboard requests still require permission.

When the host requires a session version, map the session key to the user attribute in `config/anslet.php`, for example `'desktop' => ['session_versions' => ['security.version' => 'security_version']]`. Approval requires an exact match. A change to the stored version, account password, auth provider or application key invalidates the device. Never map recent confirmation, recovery or MFA proof fields. Enforce suspension or other login-only restrictions in the connection gate as well.

## Agent connections

The [connection page](../../README.md#agent-connections-mcp) and approval form use the host's authenticated web session and CSRF protection. The separate `anslet.mcp` route runs [AnsletServer](../../src/Mcp/AnsletServer.php) over Streamable HTTP. Laravel MCP handles protocol negotiation, origin validation and tool discovery. The server runs inside the Laravel application.

**Discovery and consent**

1. The unauthenticated MCP response advertises the protected resource metadata URL in `WWW-Authenticate`. Both the resource and issuer are the full MCP endpoint URL. Serve `/.well-known/oauth-protected-resource/anslet/api/mcp` and `/.well-known/oauth-authorization-server/anslet/api/mcp` through Laravel, substituting the configured Anslet prefix. These paths leave the host's root discovery documents alone.
2. The agent registers at `/register` under the MCP endpoint. Anslet accepts HTTPS and local loopback callbacks, and supports public clients, `client_secret_basic` and `client_secret_post`. Following [RFC 7591](https://www.rfc-editor.org/rfc/rfc7591#section-2), omitted methods default to `client_secret_basic` and omitted grants to `authorization_code` alone. The registration endpoint allows 10 requests per minute. Anslet does not fetch client metadata documents.
3. The agent opens `/authorize` in the browser with the resource URL, registered callback and S256 challenge. The host should return users to the intended URL after login. Anslet binds the request to the session and account for 10 minutes and checks the selected section permissions again on submission. The OAuth scope `mcp:use` lets the agent request a connection. The user's choices determine all section grants.
4. [The OAuth server](../../src/Mcp/OAuth/Server.php) uses League's authorization code and refresh grants. The agent exchanges the single-use code within five minutes at `/token` using the original resource URL, callback and PKCE verifier. The endpoint accepts form data and allows 60 requests per minute. Agents that register for refresh tokens must include the same resource on refresh.
5. Access tokens last up to an hour. Each refresh replaces both credentials under a database lock. Reuse of a spent refresh token revokes the connection. Refresh cannot extend the original approval. Changing `APP_KEY` invalidates codes and refresh tokens. Already issued access tokens can last until expiry or revocation. Changing the resource URL requires reconnecting.

Run the Laravel scheduler to prune expired approvals, unredeemed codes past expiry and registrations older than 30 days with no connections. Expiry checks work independently of the scheduler.

**Tool access**

[AuthenticateMcp](../../src/Http/Middleware/AuthenticateMcp.php) looks up a token digest, checks expiry and reloads the owner by ID through the default guard's user provider. Use a guard with `getProvider()` and `forgetUser()`, such as Laravel's session guard. The guard, provider name, user class and exact account ID must still match. The middleware sets the owner for this request and restores the previous principal afterward. The endpoint limits authenticated accounts to 120 requests per minute.

[SectionAccess](../../src/Mcp/SectionAccess.php) intersects the saved grants with the current account's permissions. An explicit `anslet.connect-mcp` gate can admit readers or exclude staff, including suspended accounts. Apply host restrictions that normally run only during browser sign-in here as well. The gate cannot make a ticket poster an agent or a reader an author. A section added later receives no access. If a role returns before expiry, the original grants can become active again.

| Tool | Behaviour |
| --- | --- |
| `list-sections` | Returns eligible section IDs, URLs and effective grants. Pass `section_id` to every other tool. |
| `list-articles`, `get-article` | Filter by title or fetch one article by `article_id`. Published pages return text. Editable drafts include Markdown and a revision for write connections. |
| `save-article-draft` | Supply `title`, `markdown` and an optional new article `folder`. For edits, pass `article_id` and `revision` from `get-article`. The full title and body replace the draft, preserving its other fields. |
| `list-faqs` | Returns published questions and sanitised answers. |
| `list-tickets`, `get-ticket` | Choose `mine` (default), `inbox`, `closed` or the admin-only `assigned` box. Fetch a conversation by `ticket_id`. Pass `next_before_id` as `before_id` for earlier messages. |
| `reply-to-ticket` | Supply `ticket_id`, `message` and the `revision` from the most recent page of `get-ticket`. The revision covers the audience and last message. |

Paged lists return `next_page` for the next `page`. A changed draft, new message or changed ticket audience invalidates the previous revision. Fetch the item again and review changes before retrying. Both writes recheck permissions under lock. The tools cannot publish or delete articles, change ticket assignments, manage users or roles, or access forums and channels.

## Host layouts

The [layout registry](../../src/Support/HostLayouts.php) resolves stable keys in the application's [layout configuration](../../README.md#host-layouts). Only the key is saved on the section. The dashboard lists components that Blade can resolve, validates the submitted key and clears it when a section changes to an unsupported type. A null or unavailable layout uses the standalone view.

Documentation, Knowledge base and FAQ reader views use the same [reader component](../../resources/views/components/reader.blade.php). It passes the title and default slot to the configured component. The documentation contents tree shares the slot with the article and responds to the available column width. Host pages load [scoped styles](../../resources/views/reader/stylesheets.blade.php) and leave the host's header, appearance and form handling alone. Section routes, access checks and publication queries stay the same.

FAQ sections with a host layout show the published reader to administrators too. **Manage FAQs** leads to the existing admin-only list and writes return there. Standalone sections retain the admin list at the section URL.

## FAQ entries

Each row in `anslet_faqs` belongs to a section. Scoped route bindings enforce ownership and middleware checks the section type. Only the publication action can change `is_published`. The [published view](../../README.md#display-published-faqs) uses the filtered relationship and renders escaped questions and sanitised answers.

The `answer` column stores Markdown. [FaqAnswer](../../src/Support/FaqAnswer.php) renders it with raw HTML stripped and unsafe links disabled. Symfony HTML Sanitizer restricts the output to formatting tags and HTTP, HTTPS and mailto links. Draft validation checks the rendered text and rejects empty answers. Hosts should call `formattedAnswer()` when displaying an answer.

## Icon picker

Use the [icon picker](../../resources/views/components/icon-picker.blade.php) inside a form in the Anslet layout. It submits `icon` and `icon_color`. Both are nullable so the default icon and colour can change independently. Give each picker distinct `name` and `color-name` attributes if a form needs more than one.

```blade
<x-anslet::icon-picker :value="old('icon', $item?->icon)" :color="old('icon_color', $item?->icon_color)" />
```

Pass `depends-on` with the name of a radio group, select or checkbox and `:defaults` with a map of values to icon and colour pairs to change the preview with the form. See [section fields](../../resources/views/sections/fields.blade.php). The picker loads the local Font Awesome catalogue and fonts on demand. [FontAwesome](../../src/Support/FontAwesome.php) validates submissions and renders the installed SVGs on reader pages.

## Shared editor

The [Blade editor](../../resources/views/components/editor.blade.php) keeps a named textarea as the form field. Milkdown Crepe preserves the original Markdown for unchanged content and reads the current document synchronously on submit. If the editor fails to load, the textarea stays visible. Conversation forms clear the editor and its undo history only after a confirmed send with no intervening changes.

Message forms use one visual editor. The [message input rules](../../resources/js/message-input.mjs) extend Crepe's Markdown shortcuts with typed links and block formatting after a line break. Shift + Enter continues a list or quote and exits on an empty line. Chat and forum mention suggestions replace the current handle at the cursor.

Articles and FAQs opt into the Visual and Markdown selector with `:source-mode="true"`. They use `toolbar="fixed"`, as do tickets. The default floating toolbar appears on a text selection. The `article` preset adds slash commands, linked images and [image uploads](knowledge-base.md#add-images). The `faq` and `compact` presets simplify formatting for FAQ answers, tickets and chat. Only article editors load images.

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

## Channels

Each [channel](../../README.md#channels) is a section. The section audience and host gate control reading. `anslet_channel_settings` controls who can start a message, whether the host can publish and whether signed-in readers can reply or react. Each write locks the section and checks current permissions. A fingerprint of the section, account, audience and thread rejects stale drafts after an audience change.

The timeline uses `anslet_feed_entries.id` as the order for both sources. System posts store Markdown and an optional event ID on the entry. A human post points to its original `anslet_chat_messages` row through `chat_message_id`. Its entry has an empty message field. This keeps the original mention targets and the existing thread IDs intact. Creating a chat message through Eloquent creates its timeline entry in the same request transaction. [MessageMarkdown](../../src/Support/MessageMarkdown.php) renders history and live posts. Only member messages enable mentions.

The latest 50 posts load first. Subsequent requests fetch posts by increasing entry ID. Older pages use cursors. `anslet_chat_readers.last_read_message_id` tracks the highest entry loaded in the full timeline. The migration translates the former chat message IDs to entry IDs. `last_read_update_id` tracks the filtered view separately. Delayed polls cannot rewind either value. The menu counts unread app posts and other members’ messages only in accessible channels. Guests never write read positions.

The [Anslet facade](../../src/Facades/Anslet.php) resolves the [publisher](../../src/SystemFeed.php) through Laravel's container. Publishing is synchronous and independent of the web session. The publisher verifies the enabled publishing key under lock. The optional event ID is unique within the channel. Reader routes scope each thread to the authorised channel. Each reaction is unique per entry, emoji and user.

### Incoming webhooks

[Create a URL](../../README.md#incoming-webhooks) in the dashboard. The stateless POST route is `anslet.webhooks.slack`, normally `/anslet/hooks/slack/{token}`. It follows `anslet.base_url`. The per-section prefix, slug and publishing key can change independently. Dashboard routes require the normal administrator session and CSRF protection. Section type changes require revoking any remaining webhooks as well as clearing the channel history.

The [receiver](../../src/Http/Controllers/SlackWebhookController.php) looks up the SHA-256 digest of a random 32-byte token. [SystemFeed](../../src/SystemFeed.php) locks the original section, checks that it still accepts system messages and rechecks the webhook ID and digest under lock. A successful transaction records the last use and stores the sender name, icon and colour on the new feed entry. It uses the same live delivery and unread counts as other system posts. Rolling back the migration deletes the webhook credentials and sender details while preserving posts.

[SlackMessage](../../src/Support/SlackMessage.php) prefers supported blocks over fallback text and includes legacy attachment titles, links, fields, actions and footers. It handles headers, sections, dividers, context, basic rich text, Markdown, image descriptions and URL buttons. Layouts and styles are approximate. Unsupported blocks are skipped. Images and callbacks are never fetched. Requests containing `thread_ts` are rejected to avoid posting a reply as a new message.

| HTTP status | Plain text | Meaning |
| --- | --- | --- |
| 200 | `ok` | The update was saved. |
| 400 | `invalid_payload`, `no_text`, `msg_too_long` or `too_many_attachments` | Check the JSON, supported content, 5,000-character limit after conversion and maximum of 100 attachments. |
| 404 | `no_service` | The URL is unknown, revoked, replaced or paused. |
| 413 | `invalid_payload` | The request body exceeds 256 KiB. |
| 429 | `rate_limited` | Wait the number of seconds in `Retry-After`. Each webhook allows 60 requests per minute. Unknown tokens share a limit by IP address. |

Use a shared Laravel cache across web servers for consistent rate limits and enforce the request size limit at the edge.

### Live delivery

[Live channels](../../README.md#live-channels) are opt-in. The host supplies a Laravel broadcast connection. [Realtime](../../src/Support/Realtime.php) selects public Echo settings from the default connection at request time. The packaged client uses these settings even when the host builds assets before deployment. Only the host needs provider credentials.

After the outer database transaction commits, a new feed entry sends one `anslet.changed` event to both `private-anslet.channel.{id}` and `private-anslet.unread.{id}`. Creating a human message or a new app update uses the same entry hook. Retrying an existing app event ID creates no entry. Replies, reactions and settings changes signal the active channel. Publishing is synchronous. Exceptions are reported without failing the committed write.

[RealtimeController](../../src/Http/Controllers/RealtimeController.php) authorises only Anslet channel names under the host's authenticated web session with CSRF protection. Each subscription checks the channel type, section visibility, host gate and profile. The sidebar subscribes to unread signals for other visible channels and fetches reader-specific counts. The active channel uses a private subscription for refresh signals and scoped typing whispers. An optional presence subscription supplies a roster of connected members.

The shared conversation script starts polling independently of the [Echo bundle](../../resources/js/realtime.js). Subscription success triggers an immediate catch-up and cancels the five-second timer. Refreshes are serialised. Changes received during a fetch request another pass, and a page with more results drains immediately. Reconnects and tab visibility changes also reconcile reply and reaction counts for the latest displayed posts. Access or audience changes detected on refresh stop the subscription. Guests, missing dependencies and failed subscriptions retain polling.

## Direct messages

[Direct messages](../../README.md#direct-messages) use the section audience and host gate for both accounts. [MemberDirectory](../../src/Support/MemberDirectory.php) resolves eligible contacts for search, history, avatars, writes and subscriptions. Every message query is scoped to the section and the signed-in participant. A thread can only start on a top-level message in that conversation. The conversation fingerprint binds each draft to its contact and optional parent ID.

The latest page and earlier history use the shared conversation script and cursor pagination. Reading a page marks incoming messages through the last loaded ID in that timeline. Replies keep their own read times until the corresponding thread is opened. The sidebar aggregates unread messages and replies for recent contacts. [DirectReactions](../../src/Support/DirectReactions.php) validates emoji against the same local palette served to the picker. Run `npm run build` to regenerate the palette and asset licences after updating `emojibase-data`.

The [live connection](#live-delivery) uses one private conversation per pair and a private inbox per account in each section. Both names include a keyed digest of the participants. After commit, messages and replies signal the conversation and both inboxes. Reactions signal the conversation alone. Read events update the reader’s other tabs through their own inbox. Clients fetch the actual content and counts under the current account’s permissions.

## Support tickets

Each [ticket section](../../README.md#support-tickets) stores role keys and the inactivity period in `anslet_ticket_settings`. Dashboard admins have agent privileges across sections. [Ticket](../../src/Models/Ticket.php) scopes direct links, lists and unread counts to the section and current role. Writes lock the section, recheck access and lock the visible ticket before changing it. A null assignee and null closure time put a ticket in every agent’s inbox. Reopening clears both fields.

Ticket messages use the shared Markdown renderer without mentions. A null author identifies a system message. The last message ID on the ticket and each reader’s highest displayed message ID determine unread status. Opening older history cannot rewind the read position. Transferring a ticket resets the new agent’s read position. Returning it to the Inbox resets agent read positions and preserves the poster’s.

[TicketAssignments](../../src/Support/TicketAssignments.php) checks the active role driver, administrator access and section gate both when listing agents and when applying a transfer. Role removals and section edits check open assignments immediately. Inbox visits, the admin assignment list and scheduled maintenance also catch external changes. A missing or ineligible account triggers a second check under lock before its open tickets return to the Inbox.

The package schedules [CloseInactiveTickets](../../src/Console/CloseInactiveTickets.php) every five minutes. The command checks for due warnings and closures by section, then checks the settings and ticket again under lock. A warning leaves the last activity time unchanged. The ticket stays open until both the inactivity period and a day after the actual warning have elapsed.

[Ticket email](ticket-email.md) uses the host's Laravel mailer. Jobs are dispatched after commit with identifiers and a notice type. Delivery rechecks the section and current poster, including the host gate. The Cloudflare Worker and custom HTTP adapters sign a common payload. [ReceiveTicketReply](../../src/TicketEmail/ReceiveTicketReply.php) also accepts that payload directly from trusted PHP code. It verifies the tagged address, checks the current poster and deduplicates deliveries under the same section and ticket locks as web replies. A unique per-ticket message hash protects against concurrent retries.

## Pilot integrations

- **First host.** Expose support to verified testers before they finish business setup. Use existing invitations to decide access to any beta forum.
- **Second host.** Supply independent staff permissions and a different layout. Permission to reply to a support request should confer no access to private application data.
