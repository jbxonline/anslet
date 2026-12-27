# Product brief

A small SaaS team already knows who has signed in, which features they can use and who is testing the next release. Anslet should let the team use that context to help people without asking customers to join another workspace.

## Setting up support

An administrator creates an FAQ section for billing and a knowledge base for onboarding. They can draft a billing answer, preview it and publish it on the host's help page. A second FAQ section can cover a product line with its own recurring questions. A [private forum](../../README.md#forums) lets invited testers discuss shared feedback.

## A possible later use case for private support

An invited tester gets stuck importing records during setup. They choose **Get help**, see who will receive the message and ask a question. A member of staff replies from a shared inbox. The tester returns to the conversation and finishes setup.

If several people ask the same question, staff could write a general answer for the beta group. The original request stays private. The team can then judge whether a shared discussion would save time.

## What to learn from the pilot

| Who | What to observe |
| --- | --- |
| Administrator | Can they choose the right type and find a saved section without developer help? |
| Customer | Can they get help before finishing setup and identify the audience when sending a message? |
| Support team | If tickets are added, can a second staff member pick up a question and see who owes the next reply? |
| Developer | Can they install the same release in another app, change the branding and apply different access rules without editing the package? |

Compare the experience with the team's current support email. Record where customers give up, how many requests need a second explanation and which questions repeat. Use those findings to prioritise the next feature.

## Build or reuse?

Forum topics and [chat channels](../../README.md#chat-channels) use Anslet's existing profiles and permissions. Before expanding to more advanced discussions, compare [Waterhole](https://waterhole.dev/docs/0.7/laravel), [Laravel Forum](https://www.teamteatime.net/docs/laravel-forum/8.x/general/features/) and [Wirechat](https://packagist.org/packages/wirechat/wirechat) against the chosen scope. Check host permissions, integration work, licence terms and the need for additional services.

Licensing, pricing and public distribution remain open.
