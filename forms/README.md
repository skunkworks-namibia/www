# Namibia enquiry service

Serve only `public/` on a TLS-enabled PHP 8.3+ runtime with cURL, PDO SQLite and sessions. GitHub Pages serves the marketing pages in `docs/`. The form uses a separate origin and handles its own GET, POST and confirmation pages. A new deployment starts with intake disabled.

## Mail and access

Verify the Namibia Microsoft tenant and the mailboxes `info@skunkworks.na` and `support@skunkworks.na`. Link an Azure App Service system-assigned managed identity to Exchange Online application RBAC with mail-send authority restricted to the designated sender, `info@skunkworks.na`. Check effective access for an allowed and an unrelated mailbox. Avoid granting a second tenant-wide permission that would bypass the scope. The application obtains a Microsoft Graph token using the App Service identity endpoint. The only destinations are the two constants in the application. Customers' addresses become a Reply-To address.

## Runtime and testing

Set `RATE_LIMIT_KEY` to a random server-side value of at least 32 characters. Set `RATE_LIMIT_DB` to a writable absolute path outside the web root. Use one application instance with durable local session and rate-limit state for the pilot. Before scaling, replace local state with shared atomic storage. Validate the address in `REMOTE_ADDR` behind the chosen gateway. Configure TLS, a 16 KB request limit and gateway throttling. Keep request bodies, tokens and form values out of access logs.

Run `php forms/tests/enquiry.php`. Exercise a valid sales enquiry, an existing support request, a refused consent, a reused form token, a throttled request and a mail-service outage. HTTP 202 from Graph confirms acceptance for sending. An administrator must confirm arrival in both mailboxes, Reply-To behaviour and the approved mailbox retention rules. Staff should close the loop on a synthetic lead before publishing the form URL.

## Activation and rollback

Set `LEADS_ENABLED=1` for controlled acceptance testing on the approved host. When the checks pass, set the service landing links to `https://forms.skunkworks.na/?topic=<service-handle>` and the enquiry page link to `https://forms.skunkworks.na/`. Keep the group contact link available. Set `LEADS_ENABLED=0` and restore the group route to pause intake.

[Microsoft Graph sendMail](https://learn.microsoft.com/en-us/graph/api/user-sendmail) · [Exchange application RBAC](https://learn.microsoft.com/en-us/exchange/permissions-exo/application-rbac) · [PHP on Azure App Service](https://learn.microsoft.com/en-us/azure/app-service/quickstart-php)
