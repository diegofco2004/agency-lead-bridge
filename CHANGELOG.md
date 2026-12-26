# Changelog

## 1.1.0

- The form now asks for the service and time frame first and shows the estimate right below them.
- The estimate counts from the old price to the new one. Screen readers only hear the final price, and reduced motion skips the count.
- The form has distinct empty, ready, sending, sent and error states, and scrolls the result into view.
- After an error, focus goes to the first field with a problem in the order shown on screen.
- Screen readers no longer hear the same estimate again while someone types.

## 1.0.0

First release.

- `[agency_lead_form]` shortcode with an instant self-pay estimate and a sample lead button.
- Public REST endpoint with an origin check, a honeypot and server-side validation.
- Webhook delivery to Make.com, with a simulated mode when no webhook is set.
- Limits per IP, per site and per day.
- Settings page with services, test lead, masked webhook URL and a log of the last 15 leads.
- `AGENCY_LEAD_BRIDGE_WEBHOOK_URL` constant to keep the webhook out of the database.
- Clean uninstall.
