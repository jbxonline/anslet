# Support Home

Run `php artisan migrate`, open the Anslet dashboard and choose **Support Home**. Use the suggested name or choose your own. The usual slug rules apply. With the default [root redirect](../../README.md#root-redirect), visiting the configured `base_url` opens Home for readers in the chosen Home audience. Administrators can also open an empty Home and follow the setup link.

## What readers see

The page starts with **How can we help?** and skips blocks without content.

| Block | Behaviour |
| --- | --- |
| Search | Search readable knowledge bases, documentation and published FAQ questions together. Results appear in two groups of up to ten items per page. Each result names its source section. |
| Start here | Up to three shortcuts to a section, article or published FAQ. A question opens with the answer expanded. |
| Browse support | Each accessible section appears once, in dashboard order. Forums and channels with member messages check the profile when the reader opens the section. |
| Latest articles | Up to five guides ordered by `publish_date`, newest first. Folder overviews and featured articles are excluded. When all remaining guides are undated, **Explore guides** lists them alphabetically. Reindexing does not reset their dates. |
| Frequently asked questions | Up to five expandable published answers. Anslet takes one from each readable FAQ section in turn, in section and FAQ order, skipping featured questions. |

Use **Support Home settings** to edit the heading or select shortcuts in display order. Leaving the heading blank restores the default. Shortcuts refer to the underlying records. Renaming an item updates its label and link. Unpublishing an FAQ or removing a guide from the index hides its shortcut. The settings page flags unavailable items so you can replace them or save to clear them.

For example, an admin pins **Reset your password** and **Download an invoice**. A reader with access to Account and Billing sees both. A reader with only Account sees the password shortcut, Account guides and Account answers. A reader with only Forum access sees a link to the forum without an empty search box or article list.

## Section order

Each installation can have one Support Home, visible or hidden. Adding Home reserves position **0** and increases every other position by **1**, including hidden sections. New sections then follow the highest position. Ties retain their original order. Without Home, the usual default of **0** applies.

Home's type and position are fixed. To stop using it, set its access to **Hidden**. The root redirect skips hidden sections. Changing its audience back restores it without moving anything else.

Reordering on the dashboard assigns consecutive positions starting at **0**. The submitted list must include every section exactly once, with Home first if configured.

The `anslet_support_home` row holds the heading and shortcuts. Section creation, reordering and settings updates lock that row in a transaction. A unique index on `anslet_sections` enforces the single Home rule. Rolling back the Support Home migration removes Home and its settings and shifts the other sections back one position.

## Reader access

Choose a [section audience](../../README.md#give-readers-access) for Home independently of its sources. The host can further restrict each source through its reader gate. Upgraded Home sections with inherited access still require sign-in and at least one accessible source until an administrator chooses an audience.

[Section access](../../src/Http/Middleware/EnsureCanViewSection.php) resolves visible sections once per request. The menu, base redirect, Home, [reader routes](../../routes/web.php) and legacy article redirects use that audience. A shortcut grants no access. Even administrators see only published answers on Home. Their FAQ section pages still include draft and editing tools.

Home restricts Scout searches to readable Knowledge base and Documentation sections and rechecks the database rows before rendering. FAQ searches match question text locally. Host pages that call Anslet's PHP APIs directly must enforce their own access rules.

## Future community activity

Home currently links to visible forums. A future **Active discussions** block could list active topics by last visible reply. Introduce **Trending topics** only when there is enough history to measure growth. A starting rule is to rank by the increase in distinct contributors over the previous seven-day period, requiring at least three contributors this week and positive growth. Show up to five readable topics. Hide the block when none qualify.

Respect topic visibility, moderation and profile requirements before computing activity. Never include chat excerpts, private requests or raw searches. A future **Latest updates** block could show system updates from readable channels.

## Acceptance checks

- Positions `0, 0, 7` become `1, 1, 8` plus Home at `0`. Check a failed slug, simultaneous adds, a concurrent ordinary add, direct type and position edits, hiding and restoring Home.
- Try an admin, a guest, a user with no sections, a forum-only user and two readers with different document access. Check custom base paths, navigation, direct links, and revoking access between requests. A permissive community gate alone must expose no guides or FAQs.
- Put the newest article, a matching result and a pin in a restricted section. Verify no title, snippet, URL, count or missing result slot reveals it. Repeat with drafts, future dates, hidden sections, deleted pins and stale Scout hits.
- Check empty and undated libraries, repeat indexing, duplicate titles across sections and an unpublished FAQ. Verify keyboard navigation and a single-column phone layout.
