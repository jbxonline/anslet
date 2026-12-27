# Anslet MVP plan

The first user is a SaaS administrator setting up support. They install Anslet, configure access, open the dashboard and add their first section. They can return later and see the sections they created.

## First milestone

1. **Install the package.** Use Composer discovery in a plain Laravel 13 app. Publish the configuration and run the migrations. Repeat setup without duplicating data.
2. **Set administrator access.** Use the host's login. Accept a matching email or the configured Spatie role. With neither configured, nobody has access. Apply the same checks to the page and to direct submissions.
3. **Open the dashboard.** Show the empty state on a fresh install, then list saved sections by name and type. Honour a custom path for the dashboard and its actions. The default is `/anslet/dashboard`.
4. **Add a section.** Choose one of the five types and give it a name. Validate both fields, persist the section and show it in the list after a reload. Two FAQs such as “Billing” and “Onboarding” can coexist.
5. **Verify the integration.** Use Pest with Orchestra Testbench for package tests and Laravel Pint for linting. Exercise installation in a separate Laravel app without Spatie as well.

Section renaming, deletion and reordering remain outside this milestone.

## FAQ management

1. Open a named FAQ section and add a short question and formatted answer. Save as a draft.
2. Preview, edit, publish, unpublish or permanently delete an entry. Confirm deletion first. Editing a published entry takes effect immediately.
3. Let the host [display published entries](../../README.md#display-published-faqs) from one active section. The host controls the audience and the page URL.

## Knowledge bases

1. Add a Knowledge base section and put Markdown guides in its [repository folder](knowledge-base.md).
2. Run the indexing command, then browse, search and read guides in the dashboard.
3. Let the host choose the audience for its own article pages and the Scout engine for search. The default engine is `database`.

## Proposed build order after knowledge bases

Define the audience, permissions and acceptance cases for each type before building its customer experience.

| Section type | First useful journey |
| --- | --- |
| System feed | The host posts an event to a selected audience. A retry produces one entry. |
| Forum | Invited testers start titled topics, reply and find answers later. |
| Chat | Members of a channel exchange messages in time order. Start with refresh or polling. |

## Private support proposal

Decide separately whether to add **Support tickets**. A private request has a named requester and authorised staff. A chat or forum can have a group audience. Joining a group must never expose another customer's request history.

If adopted, start with a subject and opening message, a shared staff inbox, replies, resolution and a per-reader unread indicator. Show the audience before submission. Keep resolved history readable. Decide whether requests can reopen, colleagues can share them, email is needed and whether help opens in context or on a dedicated page.

## Pilot

Try the chosen customer journey during signup in one host application. Install the same package independently in a second host with different branding and staff rules. Run the applicable [review cases](../agents/README.md#review-cases) with invented data. Record the tested version and any gaps. Agree [how to handle support data](../compliance/README.md) before a live pilot.

Leave attachments, voting, direct messages between customers, presence, native apps and external webhooks for later review.
