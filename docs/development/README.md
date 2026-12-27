# Anslet MVP plan

The first user is a SaaS administrator setting up support. They install Anslet, configure access, open the dashboard and add their first section. They can return later and see the sections they created.

## First milestone

1. **Install the package.** Use Composer discovery in a plain Laravel 13 app. Publish the configuration and run the migrations. Repeat setup without duplicating data.
2. **Set administrator access.** Use the host's login. Configure `admins` and, for [role management](roles.md), `role_managers`. Each check defaults to denying access and accepts an email or Spatie role unless the host overrides it with a gate. Apply the same checks to the page and to direct submissions.
3. **Open the dashboard.** Show the empty state on a fresh install, then list saved sections by name and type. Honour a custom path for the dashboard and its actions. The default is `/anslet/dashboard`.
4. **Manage sections.** Choose a type and give it a name. Accept a custom slug or generate one under `base_url`. Use the settings cog to edit a saved section. Two FAQs such as “Billing” and “Onboarding” can coexist. An optional [Support Home](support-home.md) appears first and brings together each reader's sections.
5. **Verify the integration.** Use Pest with Orchestra Testbench for package tests and Laravel Pint for linting. Exercise installation in a separate Laravel app without Spatie as well.

Section deletion remains outside this milestone.

## FAQ management

1. Open a named FAQ section and add a short question and formatted answer. Save as a draft.
2. Preview, edit, publish, unpublish or permanently delete an entry. Confirm deletion first. Editing a published entry takes effect immediately.
3. Let the host [display published entries](../../README.md#display-published-faqs) from one section. The published view enforces section access.

## Knowledge bases and documentation

1. Add a [Knowledge base or Documentation section](knowledge-base.md) and choose its reader audience and author roles separately.
2. Let authors draft and publish their own guides in Anslet. Administrators can manage every article.
3. Configure the host to store Markdown in the database with database search, or on a private Laravel disk with an external Scout engine.

## Forums

1. Add a [forum](../../README.md#forums), choose the audience and decide who can create topics.
2. Start a topic with a title and opening message. Exchange replies and revisit older messages.
3. Close replies, archive a topic or restore it. Revoke a member's access and verify that reads, polling and posts stop.

## System feeds

1. Create a [system feed](../../README.md#system-feeds), give it a unique channel name and choose its audience.
2. Publish from the host with `Anslet::alert()`. Retry an event with the same optional event ID and confirm a single entry.
3. Enable reactions and threaded replies independently. Check access after changing roles and settings.

## Chat

1. Add a [Chat section](../../README.md#chat-channels) for each channel. Choose Registered users to require sign-in or Private for administrators and selected roles.
2. Exchange messages between two accounts. Check unread counts, live delivery and older messages.
3. Remove a role or change the audience with a draft open. Verify the next poll and submission respect the change.

## Private support proposal

Decide separately whether to add **Support tickets**. A private request has a named requester and authorised staff. A chat or forum can have a group audience. Joining a group must never expose another customer's request history.

If adopted, start with a subject and opening message, a shared staff inbox, replies, resolution and a per-reader unread indicator. Show the audience before submission. Keep resolved history readable. Decide whether requests can reopen, colleagues can share them, email is needed and whether help opens in context or on a dedicated page.

## Pilot

Try the chosen customer journey during signup in one host application. Install the same package independently in a second host with different branding and staff rules. Run the applicable [review cases](../agents/README.md#review-cases) with invented data. Record the tested version and any gaps. Agree [how to handle support data](../compliance/README.md) before a live pilot.

Leave attachments, voting, direct messages between customers, presence, native apps and external webhooks for later review.
