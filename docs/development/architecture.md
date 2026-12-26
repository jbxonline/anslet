# Laravel integration

Target Laravel 13 and PHP 8.3 or newer for the first package. See the [installation guide](../../README.md) for setup and development commands.

## Where the work belongs

| The host application supplies | Anslet supplies |
| --- | --- |
| Sign-in, session and authenticated user | Checks on every dashboard read and write |
| Dashboard path, administrator emails or a Spatie role | Default configuration and named routes |
| Database connection | Package migrations and section records |
| Navigation to the dashboard | Standalone Blade views with no frontend build |

Use a discoverable service provider to register configuration, routes, migrations and views. Keep host-specific role names, plan codes and model classes in the host. Applications sharing a database server need separate databases or table namespaces.

## Dashboard and sections

Group the dashboard and its form submission under the configured path. Use Laravel's web session, CSRF protection and the host's authentication. Check the email list and optional role on each request. Never trust an administrator flag sent by a client.

Store each named section in `anslet_sections` with an ID, name, slug, type, position, active flag and timestamps. A PHP enum defines the accepted types and labels. List sections by position and then ID. Keep content and workflows specific to each type out of the shared table.

Pest feature tests boot Laravel through Orchestra Testbench. Exercise the optional role path with Spatie installed for development. Keep the runtime usable without it. Run Pint to check PHP style.

## Later section features

Give each section separate rules for reading, posting and moderating. For example, a tester could read a release feed and start a topic in the beta forum, while only staff could publish releases. Check the rules on the server for every action. Keep paid UI packages and WebSockets optional.

For a system feed, offer a PHP method accepting a destination, host event identifier and display text. Restrict destinations to feeds the host can publish into. Store each event identifier once per feed and return the existing entry on retry.

If support tickets are added, store the requester, subject, status and chronological messages. Start with **Open** and **Resolved**. Derive whose turn it is from the last reply. Track the last message each reader has seen so staff cannot clear a customer's unread indicator.

## Pilot integrations

- **First host.** Expose support to verified testers before they finish business setup. Use existing invitations to decide access to any beta forum.
- **Second host.** Supply independent staff permissions and a different layout. Permission to reply to a support request should confer no access to private application data.
