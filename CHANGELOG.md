# Changelog

## 1.0.0

First release.

- `[agency_lead_form]` shortcode with an instant self-pay estimate and a sample lead button.
- Public REST endpoint with an origin check, a honeypot and server-side validation.
- Webhook delivery to Make.com, with a simulated mode when no webhook is set.
- Limits per IP, per site and per day.
- Settings page with services, test lead, masked webhook URL and a log of the last 15 leads.
- `AGENCY_LEAD_BRIDGE_WEBHOOK_URL` constant to keep the webhook out of the database.
- Clean uninstall.
