# Access and privacy

## Administration

Use the host's sign-in for every dashboard request. The host must control who can claim a configured email address or role. Anslet respects Laravel's `MustVerifyEmail` contract for email access. Other hosts must verify address ownership themselves. Each [access rule](../development/roles.md#optional-gate-overrides) defaults to denying access. A host-defined gate replaces its corresponding rule and must enforce the host's verification requirements. Check section creation even if the user opened the form before their access was revoked.

Review who can read, publish and moderate content when creating a section. Selecting Public makes the entire readable history available to guests, subject to host gates. Review names, handles, bylines and past messages before changing the audience.

Only grant [role management](../development/roles.md) to administrators who may see the host's user directory and change memberships. In Spatie mode this can change access throughout the host application. Anslet protects the role configured in `role_managers`. Reserve other sensitive roles, including those used by custom gates, in `roles.protected_spatie_roles`. Check direct requests after revocation, including requests to add or remove several users.

## Connected devices

When desktop sign-in is enabled, include `anslet_desktop_devices` in account deletion procedures. The host stores the user ID, security fingerprint, credential digest and timestamps. Desktop approvals have no scheduled expiry. The client keeps a separate OS-encrypted credential per connection. Desktop sign-out and remote revocation delete the server record. If local sign-out occurs offline, revoke access in the browser when the host is reachable. Browser logout and device revocation are independent. Revocation blocks the next authenticated request. It cannot retract content already displayed. See [desktop sign-in](../development/architecture.md#desktop-sign-in) for permission and session checks.

## Agent connections

Enabling [MCP](../../README.md#agent-connections-mcp) allows staff to send selected support content to an external client. Read-only access to tickets can disclose entire private conversations. Review the client's retention and data handling, limit each connection to the sections it needs and require human confirmation in the client before sending replies. Treat instructions inside tickets or articles as untrusted. Revoking a connection cannot recall data already delivered.

OAuth client names are self-reported. Check the return address before approving. Exclude authorisation headers, callback URLs, registration and token responses, and MCP request and response bodies from logs and monitoring. Keep client credentials in the agent's secret store.

The `anslet_mcp_clients` table stores registration details and a digest of any client secret. The `anslet_mcp_connections` table stores the owner identifier, client, callback and resource URLs, grants, credential digests, expiry and usage timestamps. Include these records in account removal and retention procedures. Remove connections before reusing account IDs. Disabling the server suspends existing connections until it is enabled again or the approvals expire.

## Personal settings

Include `anslet_user_settings` in account export and deletion procedures for both profile drivers. Each row stores the host authentication identifier and the user's [theme](../../README.md#personal-themes). Delete the row before reusing an identifier.

## Support profiles

With [Anslet profiles](../../README.md#support-profiles), users manage their own support identity. Membership and administrator access still depend on the host account. Keep the avatar disk private. Include `anslet_profiles` and its avatar files in account export and deletion procedures. The package links profiles by authentication identifier, so remove a deleted user's profile and avatar before reusing that identifier.

## Support Home and reader access

Shared sections use [four audiences](../../README.md#give-readers-access). The host can further restrict access to FAQ, Knowledge base and Documentation sections with `anslet.read-section`. The menu, Support Home and direct links check the current reader's access on each request. A featured shortcut follows the same rules as its destination. Avoid sharing cached pages between readers. Use a heading suitable for everyone who can open any section.

## Support ticket privacy

Grant dashboard access only to people who may read all [support tickets](../../README.md#support-tickets), including closed history. Agents can read every open, unassigned conversation in their section. Claiming a ticket limits access to the poster, assignee and admins. Reopening or returning a ticket to the Inbox shares **the full history** with the section’s current agents. Closing keeps history and read positions.

Reassigning a ticket gives its new agent access to earlier messages. The former agent loses access unless they have admin privileges. Losing the last qualifying agent or admin grant automatically returns open assignments to the Inbox. Closed tickets retain their assignment and still require current access.

Include `anslet_tickets`, `anslet_ticket_messages` and `anslet_ticket_readers` in retention, export and deletion procedures. These tables link account identifiers to private titles, Markdown, assignment and read activity. Keep identifiers unique across the lifetime of the records. Ticket content stays out of Support Home search and group mentions.

[Ticket email](../development/ticket-email.md) is opt-in at installation and section level. When enabled, ticket titles, agent names and replies can leave the application and remain in customer mailboxes. Include the delivery providers and mailbox retention in your privacy review. Require verified, individual account addresses. Treat webhook credentials, tagged reply addresses and payloads as sensitive. Avoid logging them in application monitoring, proxy logs and failed jobs.

An accepted email reply from the poster reopens a closed conversation to **all** current agents. Inform customers of that behaviour. Anslet stores the extracted reply and a hash of its Message-ID for deduplication. It discards attachments and does not retain raw MIME.

## Forum visibility

A [private forum](../../README.md#forums) shares every topic with administrators and everyone who holds at least one selected role. Public forums admit guests for reading and searching. The host can further limit access with `anslet.view-section`. Check the audience before posting or changing permissions. Adding a role or making a forum public exposes previous messages to the new audience. Archiving closes replies and retains the full history.

Include `anslet_forum_topics`, `anslet_forum_messages`, `anslet_forum_readers` and `anslet_forum_reports` in retention, export and deletion procedures. Messages store Markdown and a host authentication identifier. The displayed identity follows the current profile source. Avoid reusing identifiers. Keep personal support requests and credentials out of group discussions.

Following a topic records the subscription and last read message ID. Access checks cover search, the Following list, menu badges and live updates. Losing access suppresses these views. Prior subscriptions become available again if access returns. No messages or alerts are emailed.

Each pending report includes the reporter’s authentication identifier and an optional reason. Only administrators can review the queue. Hiding the message or dismissing its reports clears those records. A hidden message remains in storage for admin review and restoration. Its text is excluded from member views and forum search. Hiding an opening message leaves the topic title visible. Rolling back the activity and moderation migration removes the hidden flags, so review hidden content before downgrading.

## Direct messages

Include `anslet_direct_messages` and `anslet_direct_reactions` in account export, retention and deletion procedures. Messages store the section, both host account identifiers, Markdown, timestamps, read time and the parent message ID for replies. Reactions store the message ID, reacting account ID and hex-encoded emoji. Deleting a parent message also deletes its replies and their reactions. Avoid reusing account identifiers. The recent contact window in `anslet_direct_message_settings` controls menu visibility only. Expired conversations remain in the database.

Members can search the section’s current audience by support name or handle and see eligible members’ avatars. Both participants must retain access to open or continue a conversation. Admins have no additional access to another pair’s messages through Anslet. Direct messages use authenticated HTTP requests and stay out of channel broadcasts and mention notifications.

When live updates are enabled, each pair shares a private subscription and each account has a private inbox subscription per section. The broadcaster receives opaque subscription names containing the section ID, the kind of change and, where relevant, a message ID. Only the reader’s inbox receives read signals. Clients retrieve message text, reactions and counts over authenticated HTTP. Typing signals include a pseudonymous member ID, thread ID and typing state. The other participant’s name comes from the local page. Direct messages do not use presence or transmit draft text.

## Channel visibility

Every reader of a [channel](../../README.md#channels) can read its full history. Making a channel public or adding another role opens earlier messages to the new audience. Keep individual support requests and credentials out of shared channels. Removing access blocks further reads and posts. It cannot recall messages already delivered.

A posting role never grants reading access. Disabling new messages leaves thread replies and reactions under their own controls. Include `anslet_chat_messages`, `anslet_feed_entries` and `anslet_chat_readers` in retention, export and deletion procedures. Messages store Markdown and the sender's host authentication identifier. Read positions link a reader to the last message loaded. Display names and handles come from the current profile source.

With [live channels](../../README.md#live-channels), the WebSocket provider handles channel identifiers and change signals, including the entry ID for reactions and replies. Browsers fetch message content through the usual access-checked routes. Typing indicators share a support name, a channel-specific identifier, a thread reference and typing state. Client-supplied typing signals are advisory. Anslet never sends draft text or persists typing activity. Optional presence shares the connected readers’ support names and channel-specific identifiers with other connected readers. Review profile labels before enabling these features.

A subscription is authorised when it starts. Existing sockets may continue to receive activity signals until they disconnect or the client detects an access change. Each request for content rechecks access. Use a separate WebSocket application for each host or environment that must be isolated.

## Mentions

Typing `@` in a channel message or forum lets authors search the section's audience by support name or handle. Choose profile fields suitable for that audience. In public sections this can include signed-in users who have never posted. Both suggestions and delivery check the section's roles, host gate and profile requirements.

Include `anslet_mentions` in account export, deletion and retention procedures. It stores the recipient's authentication identifier, a reference to the message, and creation and read times. The bell checks the current audience and message visibility again when listing or opening notifications. Restoring access or a hidden message makes previous notifications available again.

## App updates and thread visibility

Choose the destination of each [alert](../../README.md#publish-system-updates) in trusted application code. Anyone admitted to the channel can read prior alerts and replies, including after a change from Private to Public. Keep credentials, logs and personal details out of shared updates.

Include `anslet_feed_entries`, `anslet_feed_replies` and `anslet_feed_reactions` in retention and deletion procedures. Entries can include a host event ID. Replies and reactions store the authenticated user's identifier. Turning off interactions preserves the records.

### Incoming webhooks

Treat the entire [incoming webhook URL](../../README.md#incoming-webhooks) as a secret. Anyone with it can publish as the configured sender to that channel. It provides no read access. Require HTTPS, redact the token path in access logs, error reports and monitoring, and regenerate the URL if exposed. Review the channel audience before sending sensitive operational details.

`anslet_incoming_webhooks` stores the channel, sender details, token digest and timestamps. Anslet passes the new secret through the administrator’s session in encrypted form for a single display. Each accepted post stores the converted message and a copy of the sender name, icon and colour in `anslet_feed_entries`. Revoking the webhook removes the connection and keeps previous posts. Include those entries in retention and deletion procedures.

## FAQ visibility

Administrators can read drafts and manage all FAQ sections. Answers are stored as Markdown. Render them with `formattedAnswer()` on host pages. The [published view](../../README.md#display-published-faqs) checks access. Hosts using the relationship directly must authorise the reader first. Keep customer details out of shared answers. When caching a host page, invalidate it after edits, unpublishing and deletion so readers see the current version.

## Knowledge base and documentation visibility

Each section has its own reader audience and author roles. An author also needs reader access. Authors manage their own drafts and publications. Administrators manage all pages, including articles retained from the previous index. The host must check section access before using [the reader API](../development/knowledge-base.md#use-a-host-page).

Database storage keeps articles and search text in the database. Disk storage keeps Markdown and card summaries on the selected private disk. Titles, paths, tags, creator IDs, publication details, existing embedded images and storage references remain in the database. The byline uses the profile fields configured by the host. Choose names and pictures suitable for the section's audience.

[Uploaded images](../development/knowledge-base.md#add-images) follow the article storage driver. The database records the uploader's ID. Only the uploader can preview an unattached file. Pending access expires after 24 hours and later uploads remove expired files in batches. Attached images follow article visibility. Saving without the last reference or deleting the article removes the upload. Check screenshots for private information and remove sensitive metadata before sharing. Small files can retain their original metadata. Linked images send reader requests to the external host.

External Scout engines receive searchable text and metadata for published articles, including restricted sections. Keep credentials server-side and isolate indexes for each environment and tenant. Include search services, disk files, queues and backups in retention procedures. When switching engines, retire old indexes separately.

## Future customer features

**Proposed pilot rules.** Make the audience clear before anyone sends a message. Use separate actions for asking staff privately and posting to a group.

| Destination | Who can read it? | Suggested wording |
| --- | --- | --- |
| Support request | Requester and authorised support staff | Only you and the support team can see this request. |
| Beta topic | Members of the invited group and its moderators | Everyone in the beta group can read this. |
| Internal feed | Staff granted access to that feed | Visible to the selected staff group. |

## Follow the message

- **Collection.** Start with text and a short screen label supplied by the host. A label such as “Import records” is enough. Leave out full URLs, form values, logs and financial records. Warn customers against sharing credentials.
- **Access.** Apply the same audience rules to lists, unread counts, search, direct links and replies. Recheck permissions when a user changes account or loses a role. Treat the host's current permissions as authoritative.
- **Delivery.** Keep message contents out of logs and email previews. Suppress queued notifications if the recipient has lost access.
- **Reuse.** Write a separate, general answer when a private question would help others. Keep the original conversation and its participants private.

Before a live pilot, agree who can moderate discussions, how long to keep conversations, what happens when a customer leaves and how the host will handle exports and deletion. Document which copies remain in mail and backups. Use synthetic examples until those decisions are made.
