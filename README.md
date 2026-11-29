# TLDers Uptime Monitor

Website uptime and response-time monitoring inside WordPress: parallel HTTP checks, down/up alerts by email or Slack/Discord webhook, and a public status page with 90-day history.

**Requires:** [TLDers Core](https://github.com/tlderscom/tlders-core-wordpress) **0.3.0 or newer**.
**Requirements:** WordPress 6.5+, PHP 8.0+.

## Features
- **Uptime Monitors** under the TLDers menu. Each monitor has:
  - a URL and a check interval (5, 10, 15, 30 or 60 minutes)
  - expected status codes (`200-399` by default, or lists like `200,401`)
  - optional "page must contain" text, which switches the check from HEAD to GET
  - a timeout, plus alert and status-page switches
- **Parallel checks:** all due monitors are checked at once. Every result (up/down, HTTP code, response time, error) is stored. Errors are summarised as "Timed out", "DNS lookup failed", "SSL/TLS error" and so on.
- **Alerts without false alarms:** a site has to fail twice in a row (configurable) before it counts as down. You get one "🔴 down" alert and one "🟢 back up after 15 minutes" alert, by email and/or webhook. The webhook JSON works with both Slack (`text`) and Discord (`content`).
- **Admin list:** live status, how long it has been in that state, 24-hour and 30-day uptime, average response time, last check, and a **Check now** row action.
- **Status page** (`[tlders_status]`): an overall banner (all operational / partial outage / major outage), and for each public monitor a bar per day (green ≥ 99.9%, amber ≥ 95%, red below, grey for no data), 30-day uptime and average response time. Monitor URLs are never shown publicly, and the page is cached for a minute.
- **History retention:** 90 days by default, purged daily.

## Accurate timing: use a real cron
WP-Cron only runs when someone visits your site. For checks every 5 minutes, add the URL from **TLDers → Uptime Settings** to your server's crontab or an external cron service:

```bash
*/5 * * * * curl -fsS "https://your-site.com/wp-json/tlders/v1/uptime/run?key=YOUR_KEY" >/dev/null
```

The key only allows triggering checks.

## Shortcode
| Example | Shows |
|---|---|
| `[tlders_status]` | Status page with 90 days of history |
| `[tlders_status days="30" title="Service status"]` | Shorter history, custom title |

## Free and Pro
Everything above is free and complete. [TLDers Pro](https://tlders.com/) adds three features:
- **Incidents:** post updates that appear on the status page, with an incident history.
- **Maintenance windows:** alerts pause for the chosen monitors, and the status page announces the work.
- **Monthly report:** an uptime email on the 1st of each month.

Without Pro, monitoring and alerts work exactly as before.

**Hooks** (version 0.2.0):
- `tlders_uptime_send_alert` can hold an alert back.
- `tlders_status_before` and `tlders_status_after` add content to the status page.
- `tlders_uptime_settings_extra` adds content to the settings screen.

## Your data
Deleting the plugin stops all checks. Monitors and history are kept unless **Delete a TLDers plugin's data when the plugin is deleted** is ticked on the TLDers dashboard. See `uninstall.php`.

## Install
Copy this folder to `wp-content/plugins/tlders-uptime-monitor/` (the folder must be named `tlders-uptime-monitor`), or zip it and upload it in **Plugins → Add New → Upload**. Then activate it.
