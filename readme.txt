=== Tahhan JMAP Mailer ===
Contributors: mustafatahhan
Tags: email, mail, jmap, smtp, transactional-email
Requires at least: 6.4
Tested up to: 7.2
Stable tag: 1.5.0
Requires PHP: 8.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Send WordPress emails via the modern JMAP protocol — no SMTP ports needed.

== Description ==

Tahhan JMAP Mailer replaces WordPress's built-in mailer with the modern **JMAP protocol** (RFC 8620 / RFC 8621). JMAP is the successor to IMAP and SMTP, designed from scratch for the modern web. It communicates over standard HTTPS, works through firewalls and NAT without any special port configuration, and is natively supported by leading mail servers such as Stalwart Mail Server, Fastmail, and Cyrus IMAP.

Unlike SMTP plugins that require relay credentials, third-party services, or open ports, Tahhan JMAP Mailer connects directly to your own JMAP-capable mail server using HTTP Basic authentication over an encrypted HTTPS connection. The JMAP session is auto-discovered from `/.well-known/jmap` — no manual API URL configuration needed.

Tahhan JMAP Mailer is built as a proper WordPress plugin: it uses `wp_remote_get/post`, `WP_Error`, WordPress nonces, and the standard sanitization and escaping APIs throughout. There are zero external PHP dependencies. It hooks into `pre_wp_mail` to intercept every `wp_mail()` call site-wide and deliver the email through a two-step JMAP pipeline: `Email/set` to create the email object, followed by `EmailSubmission/set` to submit it for delivery.

Every send attempt is logged (recipient, subject, status, JMAP IDs) in a capped mail log — message bodies are never stored. The plugin ships with a full admin UI including a setup wizard, live connection testing, multi-account management, conditional routing rules, a retry queue with exponential backoff, open tracking, CSV log export, and WooCommerce email type detection.

== Features ==

* **JMAP Protocol** — Full RFC 8620 / RFC 8621 implementation, two-step Email/set + EmailSubmission/set delivery
* **Auto-discovery** — JMAP session discovered automatically from `/.well-known/jmap`
* **Multi-account** — Configure multiple JMAP accounts (Primary, Transactional, etc.)
* **Advanced routing rules** — Route emails based on recipient domain/email (with wildcard and regex support), subject, body, attachments, or plugin type. Override the From address and set a fallback account per rule
* **Retry queue** — Failed sends automatically retried via WP-Cron with exponential backoff
* **Open tracking** — Optional 1x1 pixel tracking for HTML emails, entirely self-hosted
* **WooCommerce integration** — Detect and route WooCommerce order, customer, and admin emails
* **Mail log** — Last 100 send attempts with recipient, subject, status, JMAP IDs, error details
* **CSV export** — Download the full mail log as a CSV file
* **Multiple identities** — Per-account JMAP sending identities with auto-resolve support
* **Setup wizard** — Guided first-time configuration with step-by-step instructions
* **Live connection testing** — AJAX-based JMAP session test with step-by-step feedback
* **No external dependencies** — Zero third-party PHP libraries required

== Compatible Servers ==

Tahhan JMAP Mailer works with any mail server that implements RFC 8621 (JMAP for Mail):

* **Stalwart Mail Server** — Full JMAP support, recommended for self-hosted setups
* **Fastmail** — Full JMAP support, commercial hosted service
* **Cyrus IMAP** — Full JMAP support, enterprise self-hosted
* **Apache James** — Full JMAP support, open source Java-based server
* **Any RFC 8621-compliant server** — The plugin uses only standard JMAP capabilities

== Installation ==

1. Download the plugin ZIP from the WordPress.org plugin directory or the GitHub releases page.
2. In your WordPress admin, go to **Plugins -> Add New -> Upload Plugin**.
3. Upload the ZIP file and click **Install Now**.
4. Click **Activate Plugin**.
5. Go to **Tahhan JMAP Mailer** in the left menu and follow the setup wizard to configure your JMAP server.

== Frequently Asked Questions ==

= What is JMAP? =
JMAP (JSON Meta Application Protocol) is a modern, open-standard protocol (RFC 8620 / RFC 8621) designed as the successor to IMAP and SMTP. It communicates over HTTPS using JSON, works through firewalls without special port configuration, and is significantly more efficient than legacy email protocols.

= How is JMAP different from SMTP? =
SMTP was designed in 1982 and requires specific TCP ports (25, 465, 587) that are often blocked by firewalls and hosting providers. JMAP works over standard HTTPS (port 443), requires no relay configuration, has no port restrictions, and uses a modern JSON-based API that is far easier to work with programmatically.

= Which mail servers support JMAP? =
Stalwart Mail Server, Fastmail, Cyrus IMAP, and Apache James all support JMAP fully. Any server implementing RFC 8621 will work with Tahhan JMAP Mailer.

= Does Tahhan JMAP Mailer work with WooCommerce? =
Yes. Tahhan JMAP Mailer includes WooCommerce email type detection. You can create routing rules that detect WooCommerce emails (order confirmations, customer invoices, admin notifications) and route them to a dedicated transactional email account for better deliverability.

= Can I use multiple JMAP accounts? =
Yes. The Accounts tab lets you configure multiple JMAP accounts. You can set one as the Primary account (used by default) and configure additional accounts such as a dedicated transactional account for WooCommerce or a support-specific account.

= How do routing rules work? =
Routing rules are evaluated in order from top to bottom. The first matching rule wins. Each rule can match on recipient email, recipient domain, sender email, subject content, or plugin/email type. You can match ANY condition (OR logic) or ALL conditions (AND logic). Non-matching emails fall back to the Primary account.

= What is the retry queue? =
When an email fails to send, Tahhan JMAP Mailer can automatically retry it via WP-Cron. You configure the maximum number of retry attempts (1-5) and an initial delay (5 minutes to 1 hour). Each subsequent retry doubles the delay (exponential backoff). Permanently failed emails are marked as "exhausted" in the mail log.

= What is open tracking? =
Open tracking embeds a 1x1 transparent pixel in outgoing HTML emails. When a recipient opens the email, the pixel loads from your WordPress site, recording the open event. Plain-text emails are never tracked. All tracking data stays on your own server — nothing is sent to external services. You should disclose tracking in your privacy policy.

= What is the mail log? =
The mail log records every send attempt: timestamp, recipient address, subject line, send status (sent/failed), JMAP account and identity IDs, email object ID, and any error message. Message bodies, CC/BCC addresses, and attachment contents are never stored. The log is capped at 100 entries.

= Can I export the mail log? =
Yes. On the Mail Log tab, click "Export CSV" to download all log entries as a CSV file. The export includes timestamp, recipient, subject, status, account ID, identity ID, email ID, and error message.

= What PHP version is required? =
PHP 7.4 or higher. The plugin is tested with PHP 7.4, 8.0, 8.1, 8.2, and 8.3.

= What WordPress version is required? =
WordPress 5.8 or higher. The plugin is tested up to WordPress 6.7.

= What is the Primary account? =
The Primary account is the fallback account used for all emails that do not match a routing rule. It is created automatically during setup from your initial JMAP credentials. You can edit the Primary account's credentials on the Connection tab or in the Accounts tab.

= How do sender identities work? =
A JMAP identity defines the "From" name and email address used when sending. Tahhan JMAP Mailer can auto-resolve the correct identity by matching your configured From Email to an identity on the JMAP server. You can also manually select a specific identity from the Connection tab by clicking "Load identities" after saving your credentials.

= How do I test the connection? =
Go to **Tahhan JMAP Mailer -> Connection** and click "Test connection". The plugin will discover the JMAP session, resolve your sender identity, and verify server capabilities. You can also click "Send test email" to fire a real email through the full send pipeline to your configured test recipient.

== Screenshots ==

1. General tab — enable/disable toggle, sender information, automatic retry settings, and open tracking configuration.
2. Connection tab — JMAP server credentials, identity selection with auto-resolve, and live connection testing with step-by-step feedback.
3. Mail Log tab — expandable log entries showing recipient, subject, status badges, JMAP IDs, and error details.
4. Setup wizard — guided first-time configuration: server connection, sender information, and activation.
5. Routing rules editor — condition builder with field/value pairs and match operator (ANY/ALL).
6. Accounts tab — multiple JMAP account cards showing status, server URL, and username.
7. Routing tab — routing rules table with priority ordering, condition summary, account badges, and enable/disable status.

== Changelog ==

= 1.5.0 =
* New: Mail log moved from wp_options to a dedicated database table (`{prefix}postwave_mail_log`) — supports unlimited entries, faster queries, and automatic rotation via WP-Cron
* New: Statistics dashboard (Stats tab) with KPI tiles, 14-day send/fail trend chart (native Canvas), per-account breakdown, and per-rule breakdown
* New: Improved mail log table — AJAX-driven with live search, status filter (All / Sent / Failed), 25-per-page pagination, and sort controls
* New: Filter-aware CSV export — exports only the rows matching the active search and status filter
* New: Routing tab now shows per-rule stat badges ("X sent / Y% err — 7d") sourced from the mail log
* New: `log_cap` setting (100–10 000 entries, default 500) with automatic cron-based cleanup of oldest rows
* Improved: Mail log data is automatically migrated from the old wp_options format on upgrade; no manual action required
* Improved: `get_stats()` now uses a single SQL aggregation query instead of a PHP loop over all log entries

= 1.4.2 =
* Compatibility: Tested up to WordPress 7.2
* Compatibility: Minimum WordPress version raised to 6.4 (5.8 is long EOL)
* Compatibility: Minimum PHP version raised to 8.0 (7.4 is EOL since November 2022)

= 1.4.1 =
* Fixed: Wizard Step 2 identity fields were outside any form and never saved — wrapped in a proper form so identity settings are now stored when clicking Save & Continue
* Fixed: "Test connection" button in Accounts tab tested the primary account instead of the new account being created — now requires saving the account first
* Fixed: `has_attachments` routing condition now also accepts `true`, `on`, `false`, `off` as valid values (previously only `yes`/`no`/`1`/`0` were recognised)
* Fixed: Regex condition values are now validated for syntax and length at save time, preventing malformed patterns from being stored
* Fixed: `routed_to` (the plugin account ID used for routing) is now stored in the mail log and visible in log entries
* Fixed: Identity fallback now logs a PHP notice when no JMAP identity matches the configured From email, making misconfiguration easier to diagnose
* Fixed: CSV export Content-Length header now uses byte-accurate `mb_strlen(..., '8bit')`, preventing download issues with multibyte subjects
* Fixed: `wp_unslash()` added before `sanitize_key()` on `$_POST['account_id']` and `$_POST['rule_id']` in delete handlers
* Fixed: Password field now applies `wp_unslash()` before storing, preventing backslash corruption on special-character passwords
* Security: Capability check (`current_user_can`) now runs before nonce verification in all three AJAX handlers, following WordPress best practices
* Security: Open tracking pixel endpoint now rate-limits to 60 requests per minute per IP using transients
* Improved: `esc_attr()` added to status badge class attribute in mail log table
* Improved: Tested up to WordPress 6.8

= 1.4.0 =
* Added: Wildcard matching for recipient email, recipient domain, and sender email conditions — e.g. *@example.com, orders.*
* Added: Regex matching (/pattern/i) for email, domain, subject, and body conditions
* Added: "Body contains" routing condition — route emails based on message body text
* Added: "Has attachments" routing condition — route emails with or without file attachments
* Added: Per-rule From override — set a custom From name and email address per routing rule
* Added: Fallback account per routing rule — if the target account fails to connect, automatically try a fallback account before falling back to primary

= 1.3.7 =
* Fixed: Routing rules with to_email and to_domain conditions now correctly match display-name address format (e.g. "John Doe <john@example.com>")
* Fixed: Attachment path check no longer permits sibling directories that share a prefix with the uploads directory
* Fixed: get_identity() and get_mailbox_id_by_role() now auto-discover the JMAP session when called before request(), preventing empty accountId errors
* Fixed: Account name in routing table was double-escaped, causing & to render as &amp;amp;
* Fixed: Added fallback guards for $accounts and $rules variables in the settings template
* Improved: Removed dead wizard JavaScript code (initWizard, goStep, renderProgress, validateStep) that targeted non-existent elements and silently did nothing
* Improved: Merged two DOMContentLoaded handlers into one for predictable boot order

= 1.3.6 =
* Security: Block cross-origin redirects during JMAP session discovery
* Security: Restrict email attachments to the WordPress uploads directory
* Security: Add nonce verification to wizard dismiss action
* Security: Sanitize CSV export against formula injection attacks
* Fixed: REST namespace updated to tahhan-jmap-mailer/v1
* Fixed: Asset version string was incorrectly suffixed with .5
* Fixed: CSV export filename now uses correct plugin name
* Fixed: Tested up to changed to 6.7 (WordPress 7.0 does not exist)
* Improved: has_filter check replaced with precise Mailer::is_hooked() method


= 1.3.5 =
* Fixed: Text domain is 'tahhan-jmap-mailer' throughout, matching the plugin slug
* Fixed: Output escaping issues in admin template
* Fixed: Input sanitization now uses wp_unslash() before processing POST data
* Improved: Tested up to WordPress 6.7

= 1.3.4 =
* Fixed: Stats block appeared twice on the General tab

= 1.3.3 =
* Fixed: "Message has to belong to at least one mailbox" — the plugin now resolves a fallback mailbox when the server has no Sent folder with role "sent". It tries sent → archive → inbox → first available mailbox before giving up.

= 1.3.2 =
* Fixed: "No JMAP mailbox found with role sent" — the Sent mailbox is now optional; emails send successfully even when the server has no Sent folder with that role
* Fixed: Mail log Details panel now pops up as an overlay instead of wrapping inside the narrow table column
* Improved: Error and email addresses in the Details panel wrap cleanly without character-by-character breaks

= 1.3.1 =
* Fixed: Fatal syntax error in admin template (unexpected endif) preventing plugin from loading
* Improved: Mail log now shows a dedicated "Opened" column with date/time instead of a small badge
* Improved: Open tracking status is now clearly visible per email in the log table

= 1.3.0 =
* Added: Setup wizard overlay for first-time configuration
* Added: Status bar on General tab showing sent today, sent this week, failed today, and total logged counts
* Added: Empty state screens for Accounts, Routing, and Mail Log tabs
* Added: Toast notifications for save actions
* Added: uninstall.php for clean plugin removal (deletes all plugin options and scheduled hooks)
* Improved: Admin UI polish and accessibility
* Improved: Screenshot and documentation updates

= 1.2.0 =
* Added: Multi-account support — configure multiple JMAP accounts
* Added: Routing rules — route emails to specific accounts based on conditions
* Added: WooCommerce email type detection for routing rules
* Added: Account management UI with add, edit, delete, and connection test
* Added: Routing rule editor with condition builder and priority ordering

= 1.1.0 =
* Added: Retry queue — failed sends automatically retried via WP-Cron with exponential backoff
* Added: Open/read tracking pixel with privacy controls
* Added: CSV log export
* Added: Multiple JMAP sending identities with auto-resolve and manual selection
* Added: Identity loader — fetch identities from JMAP server directly in the admin UI

= 1.0.0 =
* Initial release
* Full JMAP RFC 8620 / RFC 8621 implementation
* Auto-discovery via `/.well-known/jmap`
* Email/set + EmailSubmission/set two-step delivery
* HTML + plain-text multipart support
* File attachment support via blob upload
* CC, BCC, Reply-To header parsing
* Reverse-proxy URL normalisation
* Mail log (last 100 entries, no message bodies stored)
* Professional admin UI with setup wizard
* Live connection testing (AJAX)

== Upgrade Notice ==

= 1.3.3 =
Critical fix: emails failed with "Message has to belong to at least one mailbox". The plugin now finds a fallback mailbox automatically.

= 1.3.2 =
Critical fix: emails were blocked when the JMAP server had no Sent mailbox with role "sent". Update immediately.

= 1.3.1 =
Bug fix: resolves a fatal syntax error that prevented the plugin from loading. Update immediately.

= 1.3.0 =
UI polish update with empty states, toast notifications, and improved setup wizard. No database changes — safe to upgrade.
