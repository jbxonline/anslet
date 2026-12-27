# Laravel integration

Target Laravel 13 and PHP 8.3 or newer for the first package. See the [installation guide](../../README.md) for setup and development commands.

## Where the work belongs

| The host application supplies | Anslet supplies |
| --- | --- |
| Sign-in, session and authenticated user | Checks on every dashboard read and write |
| Dashboard path, administrator emails or a Spatie role | Default configuration and named routes |
| Database connection | Package migrations, sections, FAQ entries and indexed articles |
| Markdown files and optional search service | Section-specific indexing, Scout search and article views |
| Navigation to the dashboard | Standalone Blade views with no frontend build |

Use a discoverable service provider to register configuration, routes, migrations and views. Keep host-specific role names, plan codes and model classes in the host. Applications sharing a database server need separate databases or table namespaces.

## Dashboard and sections

Group the dashboard and its form submission under the configured path. Use Laravel's web session, CSRF protection and the host's authentication. Check the email list and optional role on each request. Never trust an administrator flag sent by a client.

Store each named section in `anslet_sections` with an ID, name, slug, type, position, active flag and timestamps. A PHP enum defines the accepted types and labels. List sections by position and then ID. Keep content and workflows specific to each type out of the shared table.

Pest feature tests boot Laravel through Orchestra Testbench. Exercise the optional role path with Spatie installed for development. Keep the runtime usable without it. Run Pint to check PHP style.

## FAQ entries

Each row in `anslet_faqs` belongs to a section. Scoped route bindings enforce ownership and middleware checks the section type. Only the publication action can change `is_published`. The [published view](../../README.md#display-published-faqs) uses the filtered relationship and renders escaped questions and sanitised answers.

The form uses Squire for rich text editing and DOMPurify for HTML pasted or loaded into the editor. Symfony HTML Sanitizer applies the same tag list on save and display. Only links retain an attribute (`href`), with HTTP, HTTPS and mailto schemes. The textarea allows editing the HTML source when JavaScript is unavailable.

The admin script combines the local files under `resources/js`. For upgrades, use the browser distributions from the npm packages `squire-rte` 2.4.11 (`dist/squire.js`, MIT) and `dompurify` 3.5.2 (`dist/purify.min.js`, Apache-2.0 option). Keep the licence notices and accompanying licence files in `resources/js/vendor`, omit source map references and repeat the [editor review](../agents/README.md#review-cases).

## Knowledge base

The [indexing command](knowledge-base.md) and dashboard resolve the same repository path for each active knowledge base. A section-specific path overrides the default, and `{slug}` is optional. The database key combines the section ID and relative path in a fixed-length hash. Rebuilding replaces the local snapshot in a transaction. Web requests only read indexed rows.

`Anslet\KnowledgeBase` scopes browsing, queries and article lookups to an active section. `KnowledgeBaseArticle` uses Laravel Scout for all searches. Search applies the section filter in Scout and rechecks it when loading database rows. The host chooses the engine and supplies credentials. Anslet provides article index settings for the selected engine, preserving the host's overrides and other models.

## Later section features

Give each section separate rules for reading, posting and moderating. For example, a tester could read a release feed and start a topic in the beta forum, while only staff could publish releases. Check the rules on the server for every action. Keep paid UI packages and WebSockets optional.

For a system feed, offer a PHP method accepting a destination, host event identifier and display text. Restrict destinations to feeds the host can publish into. Store each event identifier once per feed and return the existing entry on retry.

If support tickets are added, store the requester, subject, status and chronological messages. Start with **Open** and **Resolved**. Derive whose turn it is from the last reply. Track the last message each reader has seen so staff cannot clear a customer's unread indicator.

## Pilot integrations

- **First host.** Expose support to verified testers before they finish business setup. Use existing invitations to decide access to any beta forum.
- **Second host.** Supply independent staff permissions and a different layout. Permission to reply to a support request should confer no access to private application data.
