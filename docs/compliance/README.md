# Access and privacy

## Administration

Use the host's sign-in for every dashboard request. The host must control who can claim a configured email address or role. Anslet respects Laravel's `MustVerifyEmail` contract for email access. Other hosts must verify address ownership themselves. Each [access rule](../development/roles.md#optional-gate-overrides) defaults to denying access. A host-defined gate replaces its corresponding rule and must enforce the host's verification requirements. Check section creation even if the user opened the form before their access was revoked.

Review who can read, publish and moderate content when creating a section. Public forums admit signed-in customers immediately unless the host further restricts access.

Only grant [role management](../development/roles.md) to administrators who may see the host's user directory and change memberships. In Spatie mode this can change access throughout the host application. Anslet protects the role configured in `role_managers`. Reserve other sensitive roles, including those used by custom gates, in `roles.protected_spatie_roles`. Check direct requests after revocation, including requests to add or remove several users.

## Support profiles

With [Anslet profiles](../../README.md#support-profiles), users manage their own support identity. Membership and administrator access still depend on the host account. Keep the avatar disk private. Include `anslet_profiles` and its avatar files in account export and deletion procedures. The package links profiles by authentication identifier, so remove a deleted user's profile and avatar before reusing that identifier.

## Support Home and reader access

The host grants read access to active FAQ and Knowledge base sections with [`anslet.read-section`](../../README.md#give-readers-access). The menu, Support Home and direct links check the current reader's access on each request. A featured shortcut follows the same rules as its destination. Avoid sharing cached pages between readers. Use a heading suitable for everyone who can open any section.

## FAQ visibility

Administrators can read drafts and manage all FAQ sections. The host controls access to pages that include published FAQs. Use the [published view or relationship](../../README.md#display-published-faqs) there. Keep customer details out of shared answers. When caching a host page, invalidate it after edits, unpublishing and deletion so readers see the current version.

## Knowledge base visibility

All indexed articles in an active section are available to administrators. Keep drafts, credentials and private customer information out of the source folders. The host must check the reader's access to a section on search and direct article requests before using the [host integration](../development/knowledge-base.md#use-a-host-page).

Reindex after removing documents. If using an external Scout engine, include that service in data retention and deletion procedures. It holds searchable text, paths, categories, tags and publication details and receives search queries. Keep each environment's index separate and restrict its credentials to the server.

The local snapshot includes author references and embedded guide images. The byline reads the current display name and avatar from the configured profile source. Choose fields and pictures suitable for every reader of the section. Scout excludes these references and images.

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
