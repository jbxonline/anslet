# Access and privacy

## Administration

Use the host's sign-in for every dashboard request. The host must control who can claim a configured email address or role. Anslet respects Laravel's `MustVerifyEmail` contract for email access. Other hosts must verify address ownership themselves. Empty admin settings grant no access. Check section creation even if the user opened the form before their access was revoked.

Creating a section gives it a name and type. It grants no customer access. Decide who can read, publish and moderate content separately for each type.

## FAQ visibility

Administrators can read drafts and manage all FAQ sections. The host controls access to pages that include published FAQs. Use the [published view or relationship](../../README.md#display-published-faqs) there. Keep customer details out of shared answers. When caching a host page, invalidate it after edits, unpublishing and deletion so readers see the current version.

## Knowledge base visibility

All indexed articles in an active section are available to administrators. Keep drafts, credentials and private customer information out of the source folders. The host must check the reader's access to a section on search and direct article requests before using the [host integration](../development/knowledge-base.md#use-a-host-page).

Reindex after removing documents. If using an external Scout engine, include that service in data retention and deletion procedures. It holds searchable text and receives search queries. Keep each environment's index separate and restrict its credentials to the server.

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
