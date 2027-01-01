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

## Channels

1. Create a [channel](../../README.md#channels). Choose its audience, posting roles and whether to accept app updates. Enable reactions and threaded replies independently.
2. Exchange messages between two accounts. Publish with `Anslet::alert()` and retry with the same event ID. Confirm that only one update appears.
3. Check unread counts, filtering, live delivery, threads and older messages. Revoke viewing and posting roles separately with a draft open.
4. Enable [live channels](../../README.md#live-channels) and check typing, optional presence and recovery from a dropped WebSocket connection.
5. Create two [incoming webhooks](../../README.md#incoming-webhooks). Test a Slack notification, regenerate one URL and revoke the other. Verify that the previous URLs stop working and earlier posts remain visible.

## Support tickets

1. Add a [Support tickets section](../../README.md#support-tickets) and choose posting roles, agent roles and an inactivity period.
2. Submit a ticket and check the inbox as two agents. Claim it, reply, close and reopen. Check private history and the admin filters.
3. Verify the scheduled warning and closure, including after a participant replies during the warning period.
4. Optionally set up [ticket email](ticket-email.md), check the acknowledgement and send a customer reply through the configured adapter.

## Pilot

Try the chosen customer journey during signup in one host application. Install the same package independently in a second host with different branding and staff rules. Run the applicable [review cases](../agents/README.md#review-cases) with invented data. Record the tested version and any gaps. Agree [how to handle support data](../compliance/README.md) before a live pilot.

Leave attachments, voting, direct messages between customers, native apps and general-purpose webhooks for later review.
