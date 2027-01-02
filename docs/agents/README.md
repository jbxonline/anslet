# Working on Anslet

Start with the [product decisions](../README.md), [MVP plan](../development/README.md) and [package setup](../../README.md#installation). Use `docker compose run --rm -T php composer test` for Pest with Orchestra Testbench and `docker compose run --rm -T php composer lint` for Pint.

Keep the package usable in a plain Laravel application. Check the [host boundary](../development/architecture.md) and [audience rules](../compliance/README.md) before changing access. Keep each host's integration work in its own repository.

## Review cases

1. **Install.** Discover the provider, publish configuration and migrate twice. Verify an empty dashboard at the default path and at a custom path.
2. **Access.** Check guests, unlisted users, empty settings, configured email addresses and a real Spatie role. Test an explicit `anslet.admin` grant with empty settings and a denial with a listed email. Try posting directly after losing access.
3. **Sections.** Save each type with a generated or custom slug, then add a second section of one type. Open settings from the cog and change the name, slug, position and status. Check the order after a reload. Invalid input and duplicate custom slugs must leave existing data intact.
4. **Editor.** Switch between Visual and Markdown in articles and FAQs. Check that message forms have no mode selector. Try Markdown shortcuts in tickets, forums, channels, direct messages and threads. Check that Shift + Enter continues both list styles and quotes, then exits on an empty line. Select text to open the floating toolbar, paste formatted HTML and check links after saving and reloading. Verify the source textarea with JavaScript disabled. Check mentions, chat line breaks, failed sends and edits during a send. Test desktop and phone widths.
5. **Publish.** Keep drafts out of the host view. Publish, edit, unpublish and delete an FAQ. Try a different section's URL, a non-FAQ section and a submission after access is revoked.
6. **Knowledge base.** Create guides with the same title in two [knowledge bases](../development/knowledge-base.md). Check author roles, draft privacy, cross-section access and publishing. Try the image picker, drop a large photo and paste a screenshot. Resize with the handle and arrow keys, edit the description, toggle modes and reload. Check that failed uploads leave no placeholder in Markdown. Exercise database storage, then a private disk with a separate external Scout test index. Verify the reader and image URLs survive a storage move.
7. **Roles.** Check that role pages require both `admins` and `role_managers`. Override each with its gate independently. Revoke access before submitting an edit or bulk assignment. Exercise each [driver](../development/roles.md), search and filter a second page of users, change memberships and confirm that unrelated roles survive. Try changing the configured manager role by name and by ID, including after an external rename. Test a plain install without Spatie.
8. **Forums.** Try both [forum audiences](../../README.md#forums) and both role drivers. Remove a role during a conversation and check navigation, direct links, polling and posting. Keep replies open while disabling member-created topics. Archive and restore an open topic and a read-only topic. Check the message history across a page boundary.
9. **Forum activity.** Follow a topic as one reader and reply as another. Check the unread badges, search an older reply, pin a topic, choose an answer and report it. Hide and restore the answer with an open chat. Check that hidden text disappears from search, notifications and the conversation while an unsent draft survives. Try each action through another forum’s URL.
10. **Channels.** Open a [channel](../../README.md#channels) in two sessions. Send a multiline message, scroll up during an update and check unread counts in another channel. Remove a role with a draft open. Verify the history disappears and the next post fails. Switch a private channel to public and check that an old draft cannot be sent to the new audience.
11. **App updates.** Publish with and without an event ID, retry an event and change the channel name. Check each [interaction setting](../../README.md#channels) independently. Try a stale reply after changing the audience and a direct thread link after revoking a role.
12. **Live channels.** Run `npm test`. In a host with [Reverb enabled](../../README.md#live-channels), try two accounts in the same channel and a third in another. Check typing indicators, expiry, reduced motion, thread isolation, presence joins and departures, unread badges and reaction counts. Drop only the WebSocket connection. Send during the outage, restore the socket and check for missing or duplicate posts. Verify that five-second message requests stop once subscribed. Disable live channels and check polling again.
13. **Support tickets.** Open the same ticket as two agents, then claim it in one session and try to reply from the other. Check both admin filters, the poster’s closed history and the shared inbox after reopening. Transfer an open ticket, remove the new agent’s last grant and verify it returns to the Inbox. Try a stale assignment form. Run `anslet:tickets:close-inactive` twice at the warning threshold and check for a single warning. Reply, advance the clock and check the new deadline.

## Future pilot cases

Use these cases as the relevant features are implemented.

1. **First question.** A verified tester who has not finished onboarding can ask for help. Reloading the page shows one question. A guest following the link must sign in.
2. **Another customer.** Give another customer the exact request URL. They cannot read, reply or resolve it. Its subject and unread count never appear in their lists.
3. **Staff handover.** One staff member reads the question and another replies. The customer sees an unread reply until they open it. After resolution, both sides can still read the conversation.
4. **Lost access.** Remove a staff member's access with the page open. Their next read and reply fail. If a notification is waiting, it is suppressed.
5. **Independent installations.** Give two test applications users with the same local ID. Different staff rules, branding and messages stay local to each installation.
6. **Optional features.** Revoke a tester's group access and revisit a bookmarked topic. Retry an app event and check for a single feed entry. Run each case only if the feature is included.

When handing over, distinguish running behaviour from proposals. Record what was tested, where it ran and the next unresolved decision.

## Foundation checks

The dashboard has been tested with Laravel 13.49, Testbench 11.5, Pest 4.7 and SQLite on PHP 8.3 and 8.5. Pint passed. A separate Laravel 13 app without Spatie exercised Composer path installation, discovery, config publishing, repeat migrations, cached routes and configuration, sign-in, denied access, CSRF protection and section creation. Desktop and phone checks used headless Chromium and synthetic accounts. Neither pilot app has been integrated.

The FAQ editor and publishing workflow have also been exercised in a standalone Laravel app with cached routes and a custom dashboard path. Each host still needs to decide where to display published answers and who can read them.

The earlier repository-based knowledge base was checked in a separate Laravel 13 app with cached routes and configuration. Scout's database engine and a local Meilisearch instance worked without publishing Scout configuration. The Algolia check used Scout's Algolia engine with a mocked PHP client. Headless Chromium rendered the library, search results and reader at desktop and phone widths. Each host still needs to choose its reader permissions and search backend.

Role tests exercised both drivers on SQLite with Laravel 13.49, PHP 8.5 and Spatie 8.6.7. Separate Laravel runs with production dependencies and no Spatie covered repeat migrations, custom roles, user assignment, dashboard pages, deletion and the missing dependency error. The role page also passed checks for configured emails, an unavailable Spatie role and both gate overrides without Spatie installed. Headless Chrome rendered the role list at desktop width and dashboard, list, editor and membership pages at 320 and 375 pixels. The host chooses who may manage roles and which additional Spatie names to protect.
