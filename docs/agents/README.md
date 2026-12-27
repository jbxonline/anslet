# Working on Anslet

Start with the [product decisions](../README.md), [MVP plan](../development/README.md) and [package setup](../../README.md#develop-the-package). Use `docker compose run --rm -T php composer test` for Pest with Orchestra Testbench and `docker compose run --rm -T php composer lint` for Pint.

Keep the package usable in a plain Laravel application. Check the [host boundary](../development/architecture.md) and [audience rules](../compliance/README.md) before changing access. Keep each host's integration work in its own repository.

## Review cases

1. **Install.** Discover the provider, publish configuration and migrate twice. Verify an empty dashboard at the default path and at a custom path.
2. **Access.** Check guests, unlisted users, empty settings, configured email addresses and a real Spatie role. Try posting directly after losing access.
3. **Create.** Save each type, then add a second section of one type. Refresh and check the list. Invalid input must leave existing data intact.
4. **Editor.** Try bold, italics, both list styles and adding, changing and removing links. Paste formatted HTML with unsafe links and confirm that only safe formatting survives a save and reload. Check desktop and phone widths.
5. **Publish.** Keep drafts out of the host view. Publish, edit, unpublish and delete an FAQ. Try a different section's URL, a non-FAQ section and a submission after access is revoked.
6. **Knowledge base.** Index two [section folders](../development/knowledge-base.md) with matching filenames. Search for the same term in both. Check that results and links stay in the right section. Rename one file, delete another and reindex. Try again with an external Scout engine and a separate test index.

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

The knowledge base was checked in a separate Laravel 13 app with cached routes and configuration. Scout's database engine and a local Meilisearch instance worked without publishing Scout configuration. The Algolia check used Scout's Algolia engine with a mocked PHP client. Headless Chromium rendered the library, search results and reader at desktop and phone widths. Each host still needs to choose its reader permissions and search backend.
