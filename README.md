# Agency Lead Bridge

A WordPress plugin that gives visitors an instant price range and sends each lead to a Make.com webhook, which adds it to Google Sheets.

**The problem:** small service businesses lose leads when a form only sends an email, and visitors leave when they can't see a price. This plugin shows the price first, checks every lead on the server, and never tells a visitor their request was delivered when it wasn't.

- **Live demo:** https://live-peak-sports-rehab.pantheonsite.io
- **Demo theme:** [peak-sports-rehab-theme](https://github.com/diegofco2004/peak-sports-rehab-theme)
- **Sister project:** Apex Climate Systems (Next.js), [demo](https://apex-climate-seven.vercel.app/) and [code](https://github.com/diegofco2004/apex-climate). Both projects send leads with the same schema to the same Make and Google Sheets flow.

> Pantheon shows a notice before sandbox sites. Press **Continue** to open the demo. The sandbox is temporary, but the plugin installs on any compatible WordPress site from its `.zip` file.

Peak Sports Rehab is a fictional clinic. Please use the form's **Fill sample lead** button instead of real details.

## Screenshots

![Home page of the Peak Sports Rehab demo, with an illustrated runner and a button to get an estimate](docs/home.jpg)

The form shows the price range before the visitor sends anything.

![Lead form filled with sample data, showing an estimate of $140 to $220](docs/estimate.jpg)

![Services section with a price range and a bar for each service](docs/services.jpg)

## How it works

```mermaid
flowchart LR
    A[Lead form] -->|JSON| B[REST endpoint]
    B --> C{Origin, honeypot<br>and field validation}
    C -->|invalid| X[400 or 403]
    C -->|valid| D{IP and site<br>rate limits}
    D -->|over limit| Y[429]
    D -->|ok| E{Webhook set and<br>daily cap free?}
    E -->|no| S[200 simulated]
    E -->|yes| F[Make webhook]
    F -->|2xx| G[Google Sheets]
    F -->|error| Z[502]
```

A filled honeypot gets a normal-looking simulated answer, and nothing is stored or sent. Every lead that passes the rate limits is saved in the admin log, whether it was live, simulated or failed.

## The JSON contract

This is what the webhook receives. The data is made up.

```json
{
  "id": "3f0c1a52-8f5e-4d0b-9a63-0c5b7f1e2d44",
  "createdAt": "2026-01-15T17:30:00.000Z",
  "source": "wordpress_plugin",
  "name": "Jordan Sample",
  "email": "jordan.sample@example.com",
  "phone": "(303) 555-0142",
  "zipCode": "80202",
  "serviceType": "sports_injury_rehab",
  "urgency": "this_week",
  "homeSize": null,
  "message": "This is a sample request from the demo form.",
  "preferredLanguage": "en",
  "estimatedRange": { "min": 140, "max": 220 }
}
```

Apex Climate Systems, a Next.js app, sends leads to the same webhook. Both projects use the same keys, order and formats, so one Make scenario handles both and `source` tells them apart. `homeSize` only applies to Apex, so this plugin always sends `null` instead of leaving it out.

The server creates `id`, `createdAt`, `source` and `estimatedRange`. If the browser sends them, they are ignored.

### Endpoint

`POST /wp-json/agency-lead-bridge/v1/submit`

- `200`: accepted. `mode` is `live` or `simulated`.
- `400`: invalid JSON or fields. Field messages are in `errors`.
- `403`: the request came from another site.
- `429`: too many requests. See the `Retry-After` header.
- `502`: the webhook failed. The visitor keeps what they typed and can try again.

## Technical decisions

- **No public nonce.** The form is anonymous, so a nonce would not protect anyone, and a cached page would serve expired ones. An origin check, a honeypot, strict validation and rate limits do the work instead. These stop casual abuse. They do not authenticate the sender.
- **Three limits, each for a different risk.**
  - 5 valid requests per IP every 10 minutes, to slow down one visitor.
  - 30 requests per hour for the whole site, to contain traffic from many IPs.
  - 10 live webhook attempts per UTC day, to protect the Make quota. After that, leads are simulated.
- **Simulated is not the same as failed.** With no webhook, or once the daily cap is reached, the form answers `200` and clearly says **Simulated**. If a configured webhook fails, it answers `502`. A failure is never dressed up as a success.
- **History in `wp_options`.** Fifteen records don't need a custom table or migrations. The option is not autoloaded, and it keeps the full payload so a failed lead can be recovered by hand.
- **A PHP constant for the webhook.** The URL works like a password. `AGENCY_LEAD_BRIDGE_WEBHOOK_URL` keeps it out of the database and always wins over the saved setting. An empty constant forces simulated mode. The admin page only shows a masked version.
- **Whole-number pricing.** PHP and JavaScript use the same integer math, so the preview and the final estimate round the same way. The server's number is the one that counts.

## Install

Requires WordPress 6.4 or later and PHP 8.2 or later. There is no build step and there are no dependencies.

1. Upload `agency-lead-bridge.zip` in **Plugins > Add New Plugin > Upload Plugin**, or copy this folder to `wp-content/plugins/`.
2. Activate the plugin.
3. Add `[agency_lead_form]` to any page.

Deactivating keeps your data. Deleting the plugin removes its options and transients.

## Configure

Go to **Settings > Agency Lead Bridge** to set the business name and up to six services with their price ranges. You can also send a test lead and read the log there.

Without a webhook, the plugin runs in simulated mode and sends nothing. To go live, define the constant from a secret that is not in Git:

```php
define( 'AGENCY_LEAD_BRIDGE_WEBHOOK_URL', $webhook_url_from_your_secret_store );
```

You can also save the URL on the settings page, but then it lives in the database and travels with every database copy.

### Filters

- `agency_lead_bridge_services`: the services, keyed by slug, each with `label`, `min` and `max`.
- `agency_lead_bridge_allowed_origins`: the URLs that may submit the form. Default: the site's own addresses.
- `agency_lead_bridge_ip_limit`: valid requests per IP every 10 minutes. Default: 5.
- `agency_lead_bridge_global_limit`: requests per hour for the whole site. Default: 30.
- `agency_lead_bridge_daily_live_cap`: live attempts per UTC day. Default: 10.

```php
add_filter( 'agency_lead_bridge_daily_live_cap', fn() => 25 );
```

## Test

There is no automated test suite. To check the main path by hand, with no webhook set:

1. Open the form and press **Fill sample lead**. The preview should read **$140 to $220**.
2. Press **Send request**. The result should be marked **Simulated** with the same range.
3. Open **Settings > Agency Lead Bridge**. The lead should be at the top of the log.
4. Send an empty form. Each required field should show its own message.

To check PHP syntax:

```bash
find . -name '*.php' -exec php -l {} \;
```

## Package

Run this from the plugin folder. It packages the last commit and leaves out the development files listed in `.gitattributes`.

```bash
git archive --format=zip --prefix=agency-lead-bridge/ --output="$HOME/Downloads/agency-lead-bridge.zip" HEAD
```

## Dev, Test and Live on Pantheon

**Checked so far:** the project was deployed from Dev to Test to Live on Pantheon. A real submission from Live was accepted by Make with HTTP 200 and reached Google Sheets.

- **Code moves up:** commit to Dev, then deploy to Test, then to Live.
- **The database is cloned** between environments, usually from Live down to Dev or Test. A webhook URL saved on the settings page would be cloned too, and so would the lead log.
- **Only Live gets the webhook.** Define the constant in every environment and leave it empty outside Live, so a cloned database can't start sending leads:

```php
// wp-config.php. "alb_webhook_url" is an example secret name.
$alb_is_live = 'live' === ( $_ENV['PANTHEON_ENVIRONMENT'] ?? '' );
define(
	'AGENCY_LEAD_BRIDGE_WEBHOOK_URL',
	$alb_is_live && function_exists( 'pantheon_get_secret' ) ? (string) pantheon_get_secret( 'alb_webhook_url' ) : ''
);
```

This snippet is a suggested setup. See [Pantheon Secrets](https://docs.pantheon.io/guides/secrets) for how to create the secret.

## Limitations

- **Not HIPAA compliant.** The form asks people to leave out medical details, but it can't enforce that. Don't use it for health information.
- **Counters are not atomic.** Requests that arrive at the same instant can slip slightly past a limit.
- **The log keeps 15 leads.** It is a safety net, not a CRM. Older leads are dropped, and the log holds contact details in the database until they are.
- **No automatic retries.** After a timeout, the lead may have arrived anyway, so a second try can create a duplicate.
- **IP limits depend on the host.** Visitors who share an IP share its limit. If a proxy hides the visitor's address, everyone behind it counts as one.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
