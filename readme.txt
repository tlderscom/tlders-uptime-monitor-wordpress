=== TLDers Uptime Monitor ===
Contributors: tlders
Tags: uptime, monitoring, status page, downtime, alerts
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.0
Requires Plugins: tlders-core
Stable tag: 0.2.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Uptime and response-time monitoring in WordPress: parallel checks, alerts by email, Slack or Discord, and a public status page.

== Description ==

* **Monitors:** a URL, a check interval (5 to 60 minutes), expected status codes and a timeout. Checks are HEAD requests: only the status code and the response time count, and page content is never downloaded.
* **Parallel checks:** all due monitors are checked at once, and every result is stored.
* **Alerts without false alarms:** a site must fail twice in a row (configurable) before it counts as down. You get one "down" alert and one "back up" alert, by email and/or a Slack or Discord webhook.
* **Status page:** `[tlders_status]` shows an overall banner and, for each public monitor, daily uptime bars for 90 days, 30-day uptime and average response time. Monitor URLs are never shown.
* **Real cron support:** a private URL for your server's crontab, so checks run on time on quiet sites.

= TLDers Pro =

Everything above is free and complete. The optional TLDers Pro add-on adds:
* incident updates on the status page
* maintenance windows that pause alerts
* a monthly uptime report by email

= Your data =

Deleting the plugin stops all checks. Monitors and history are kept unless you tick **Delete a TLDers plugin's data when the plugin is deleted** on the TLDers dashboard first.

= External services =

The plugin sends HTTP HEAD requests to the URLs you choose to monitor, from your server, at the interval you set. It uses only the status code and the response time; page content is never downloaded or examined. If you enter a webhook URL (for example Slack: https://slack.com/terms-of-service, privacy: https://slack.com/trust/privacy/privacy-policy; or Discord: https://discord.com/terms, privacy: https://discord.com/privacy), the plugin sends the monitor name, its URL and the down/up message to that webhook whenever a monitor changes state. Nothing else is sent anywhere.

== Changelog ==

= 0.2.3 =
* Filter and escape output (WordPress.org plugin review).
* Requires TLDers Core 0.4.0.

= 0.2.2 =
* Removed the "page must contain" check. Monitors now check only status codes and response times, with HEAD requests.

= 0.2.1 =
* Tested with WordPress 7.1. Code fixes found by Plugin Check.

= 0.2.0 =
* Free vs Pro: Pro feature declarations, plus alert and status page hooks.
* Requires TLDers Core 0.3.0.

= 0.1.0 =
* First release.
