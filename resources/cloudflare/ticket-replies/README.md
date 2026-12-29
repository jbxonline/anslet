# Cloudflare Worker for Anslet ticket replies

This Worker receives customer replies through Cloudflare Email Routing. It sends the signed message to an Anslet installation over HTTPS. Outgoing mail continues through the Laravel application's mailer.

## Before you start

1. In your Laravel application, run `php artisan migrate`. Set `APP_URL` to the public HTTPS application URL. Configure a working Laravel mailer that preserves each message’s `Reply-To` address.
2. Choose a dedicated address such as `support@replies.example.com`. Use a short local part (up to 11 letters, numbers, dots, underscores or hyphens). Cloudflare must be the **receiving MX** for this route. Review [Email Routing setup](https://developers.cloudflare.com/email-service/get-started/route-emails/) and [subdomain setup](https://developers.cloudflare.com/email-service/configuration/subdomains/) before changing DNS. Sending through Cloudflare alone does not configure incoming mail. Preserve existing MX records if other mailboxes depend on them. Use a separate domain or a custom adapter if onboarding would disrupt them.
3. Generate a fresh webhook secret per installation, for example with `openssl rand -hex 32`. Store it securely in the application environment. Use the exact same string for the Worker secret. Keep it separate from the Laravel application key.
4. Configure the Laravel environment. Replace the example addresses and the secret. Set `ANSLET_TICKET_EMAIL_MAILER` only if you want a named mailer in `config/mail.php` instead of the default.

```dotenv
ANSLET_TICKET_EMAIL_ENABLED=true
ANSLET_TICKET_EMAIL_REPLY_TO=support@replies.example.com
ANSLET_TICKET_EMAIL_WEBHOOK_SECRET=<your-generated-secret>
ANSLET_TICKET_EMAIL_FROM=help@example.com
```

Refresh cached configuration, restart long-running queue workers and keep the scheduler running. In Laravel Cloud, use the environment's variables, deploy and configure a queue for Laravel jobs. The package starts with customer email switched off in every section.

## Install and deploy

From the Laravel project root, publish the template once with `php artisan vendor:publish --tag=anslet-ticket-worker`. In the resulting `cloudflare/anslet-ticket-replies` directory, edit `wrangler.jsonc`.

- Give the Worker a unique name for this environment.
- Set `ANSLET_WEBHOOK_URL` to the public HTTPS URL for the named route `anslet.tickets.inbound`. The default path is `/anslet/api/tickets/inbound`. Check `php artisan route:list --name=anslet.tickets.inbound` when using a custom Anslet base path. Use the final URL without redirects, interactive login or browser challenges.
- Keep the secret out of this file and version control.

Use Node.js 22.19 or later. In the published directory, run the following commands. Skip login if Wrangler already has credentials for the intended account.

```sh
npm ci
npm test
npx wrangler login
npm run deploy -- --dry-run
npm run deploy
npx wrangler secret put ANSLET_WEBHOOK_SECRET
```

Paste the generated string at the secret prompt. Finish this step before routing mail. The Worker handles email events and needs no public Worker URL or outbound email binding. On upgrades, review the new template in `vendor/jbxonline/anslet/resources/cloudflare/ticket-replies` and merge changes without overwriting environment-specific settings.

## Route and test

1. Under **Compute → Email Service → Email Routing → Settings**, enable [subaddressing](https://developers.cloudflare.com/email-service/configuration/email-routing-addresses/). Add the reply subdomain to Email Routing if needed.
2. Create one literal rule for `support@replies.example.com` or your chosen address. Select **Send to a Worker** and choose the deployed Worker. Cloudflare preserves the full tagged envelope address. One rule handles all sections in this installation.
3. In the Anslet dashboard, edit a **Support tickets** section. Check **Enable customer emails and replies**, enter the acknowledgement message with your service level, then save.
4. Use a customer account with a verified email address to create a ticket. Check that the acknowledgement has a tagged reply address. Assign the ticket, send an agent reply and reply from the customer's original address above the line. Check for one new message and an unread ticket for the agent. Use invented data for this test.
5. If delivery fails, check the routing activity, the receiving address, queue failures, application and Worker secrets, and the HTTPS endpoint. Keep message bodies, headers, signatures and tagged addresses out of logs.

## Delivery policy

The Worker checks the [first authentication result added by Cloudflare](https://developers.cloudflare.com/email-service/api/route-emails/email-handler/) and requires a DMARC pass and one From address. This authenticates the sending domain. Anslet also verifies the address against the current poster, their permissions and the signed ticket address. Customers whose providers fail these checks can still reply in the dashboard.

Automatic replies and bounces are skipped. Messages over 5 MiB are rejected. The Worker ignores attachments and sends only text or an HTML fallback. It retries a network failure, HTTP 429 or a server error once. An unsuccessful delivery produces a generic rejection directing the customer to the dashboard. There is no durable mail spool in the Worker. Replaying a previously accepted Message-ID on the same ticket cannot create a second reply.
