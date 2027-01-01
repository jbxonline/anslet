# Anslet

Anslet is a business support platform for SaaS teams, distributed as a Laravel package. Each host can choose which support sections it needs and use its existing sign-in.

**Available now** · Administrators can create named sections, handle [support tickets](../README.md#support-tickets), run [forums](../README.md#forums) and [channels](../README.md#channels), manage FAQs and write [Markdown knowledge bases](development/knowledge-base.md). Hosts can [display published FAQs](../README.md#display-published-faqs) on their own pages. See the [installation guide](../README.md) and [MVP plan](development/README.md).

## Decisions so far

- The host configures the dashboard path and administrator access. The default path is `/anslet/dashboard`.
- Administrators can add one [Support Home](development/support-home.md) and multiple FAQ, Knowledge base, Documentation, Forum, Support tickets and Channel sections.
- Each host owns its data, staff rules and infrastructure. Anslet requires no separate service. Extra traffic, storage and email can still cost money.
- Customers should never need another account to get help.

## Find a guide

| I want to… | Read |
| --- | --- |
| Understand who Anslet serves and why they'd choose it | [Product brief](business/README.md) |
| See what ships first and what comes later | [MVP plan](development/README.md) |
| Decide what belongs in the package | [Laravel integration](development/architecture.md) |
| Enable role management and assign users | [Roles](development/roles.md) |
| Give an agent limited access to articles or tickets | [Agent connections](../README.md#agent-connections-mcp) |
| Send ticket updates and receive customer replies | [Ticket email](development/ticket-email.md) |
| Enable live messages, typing and presence on Laravel Cloud | [Live channels](../README.md#live-channels) |
| Send application alerts to a channel | [System updates](../README.md#publish-system-updates) |
| Receive notifications from apps that support Slack webhooks | [Incoming webhooks](../README.md#incoming-webhooks) |
| Publish guides and choose article storage | [Knowledge bases and documentation](development/knowledge-base.md) |
| Style dropdowns and show form errors | [Style guide](styleguide/README.md) |
| Decide who can see support data | [Access and privacy](compliance/README.md) |
| Pick up the work or review a change | [Agent guide and review cases](agents/README.md) |
