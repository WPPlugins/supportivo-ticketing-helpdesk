=== Supportivo Ticketing & Helpdesk Portal ===
Contributors: codiji
Tags: support, helpdesk, tickets, customer support, woocommerce
Requires at least: 6.0
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A complete client support and helpdesk portal — ticketing, file uploads, and support-hours tracking in one branded dashboard.

== Description ==

Supportivo turns any WordPress site into a client support and helpdesk portal — a complete ticketing system for handling client requests, without sending anyone to a separate app or a third-party helpdesk tool.

Activate the plugin and it creates its own database tables and a first set of frontend pages automatically — no configuration file to edit by hand. A short Setup Wizard then walks you through exactly which modules you need.

**Everything in one thread.**
Clients log in to their own portal to open a ticket, exchange messages with your team, and attach files — no more requests scattered across email, DMs, and messengers. Every reply automatically updates the ticket's status: staff replying marks it "Staff replied," the client replying puts it back to "Open." Nobody manages status by hand.

**Files, without the re-uploading.**
Every ticket supports secure file attachments, and a "My Files" library means a client never has to upload the same file twice — receipts, contracts, design assets, whatever they send you, it's reusable across every ticket they open.

**Support hours that track themselves.**
Log time spent per client manually, or, on Premium, sell support-hour packages as real WooCommerce products — Supportivo can even install WooCommerce for you from inside the wizard. Hours are credited automatically on purchase and the balance is always visible to the client in their portal.

**Closing a ticket doesn't require a stopwatch.**
When a ticket is resolved, the client can close it themselves without ever being asked to estimate how long it took. If Support Hours is enabled, the ticket stays flagged until staff log the actual time afterward, so hours are never silently missed. Tickets that go quiet close themselves too — set a number of inactive days, and a daily check closes anything nobody's touched, routed through that same staff-review step so time still gets logged.

**Built for how your team actually works (Premium).**
Pick a Business Type template — Developer, Designer, Accountant, or Digital Agency — and get ready-made categories and fields for that industry from day one. Add multi-level categories and subcategories, per-category custom fields, and a priority that's set automatically by category, so clients never have to guess how urgent their own request is. Give staff their own dedicated agent logins, with bulk CSV import/export for onboarding a whole team at once.

= Features =
* Complete Ticketing System
* Secure File Attachments
* Support Hours Tracking
* Guided Setup Wizard
* WooCommerce Support Packages (Premium)

= Links =
* [Website](https://getsupportivo.com)
* [Built by Codiji](https://codiji.com)

= Free Features =
* A simple, ready-to-use ticket form (subject, description, and file attachments) — no setup required
* Secure file attachments, with a "My Files" library so a file can be reused across tickets instead of re-uploading it
* Support Hours tracking (manually log time spent per client), with an option to require remaining hours before a client can open a new ticket
* Automatic email notifications for new tickets and replies, sent to both the client and your team
* A frontend client profile page (company details, VAT number, avatar, password)
* Client self-service ticket closing, with automatic staff follow-up when Support Hours is enabled
* Auto-close inactive tickets after a set number of quiet days, routed through the same staff-review step so hours don't go untracked
* A streamlined Setup Wizard (Welcome → Features → Finish)
* Built-in Greek and English translations, and fully translation-ready for any other language

= Premium Features =
* Business Type templates — pick Developer, Designer, Accountant, or Digital Agency and get ready-made categories and fields for that industry
* Full category-based ticketing — multi-level categories and subcategories, per-category dynamic fields, and a priority set automatically by category
* Response-time targets by priority — set a target per priority and template, and a deadline is calculated automatically when the ticket is created
* Staff Management — dedicated agent logins so your team can work tickets under their own account, with bulk CSV import/export
* WooCommerce Support Packages — sell support hours as real WooCommerce products, with automatic minute-crediting and optional hours-expiry rules
* Custom email templates

== Installation ==

1. **Visit** Plugins → Add New from your WordPress admin, search for "Supportivo," then **Install** and **Activate**. (If you have the Premium `.zip`, upload it instead via Plugins → Add New → Upload Plugin.)
2. **Activation** creates the plugin's database tables and a first set of client-portal pages automatically — you'll see a one-time admin notice listing them, each with a clickable link.
3. **Click** Start Setup on that notice to launch the Setup Wizard, and choose which modules you need (File Manager, Support Hours, Email Notifications, Profile Page, etc). You can always change these later from Settings.
4. **If you're on Premium** and plan to sell support-hour packages, either install WooCommerce first or let the wizard's WooCommerce step install and activate it for you.
5. **Send** the Login page link (created automatically) to your first client so they can create an account and submit their first ticket.

== Frequently Asked Questions ==

= Does this work without WooCommerce? =

Yes. WooCommerce is only used for the Premium feature that lets clients purchase support-hour packages as store products — every core ticketing feature works without it.

= Is it compatible with any theme? =

Yes. The client portal pages render independently of your active theme's page templates, so they work with any theme.

= What's the difference between Free and Premium? =

Free gives you a complete, ready-to-use support system out of the box: a simple ticket form, file attachments, manual support-hours tracking, email notifications, and a client profile. Premium adds industry-specific Business Type templates, full category-based ticketing with per-category custom fields and response-time targets, dedicated staff/agent logins with CSV import/export, WooCommerce support-hour packages, and custom email templates.

= Can clients close their own tickets? =

Yes. A client can close their own resolved ticket without ever being asked to estimate how long it took. If Support Hours is enabled, the ticket is flagged for your staff to log the actual time spent afterward, so it's never missed.

= What happens if a client runs out of support hours? =

If you've turned on "Require hours to open a ticket," a client with none left won't see the ticket form — instead they see a message explaining they're out of hours, with a Buy Support Hours button if you sell packages via WooCommerce (Premium), or a note asking them to contact you directly.

= Does Supportivo do full SLA management with breach alerts? =

Not yet. Premium currently lets you set a response-time target per priority and template, and calculates a deadline automatically when the ticket is created — a deadline calculator, not automated breach alerts or escalation. Visual SLA dashboards and breach notifications are on the roadmap for a future update.

= What languages are supported? =

Supportivo ships with Greek and English translations built in, and is fully translation-ready for any other language via standard WordPress `.po`/`.mo` files.

== Screenshots ==

1. The wp-admin ticket list — dashboard overview with unlimited tickets and replies, staff/team assignment, and a full audit trail per ticket.
2. Hierarchical categories — category, subcategory, and sub-subcategory (3 levels), with per-category custom fields and CSV import. (Premium)
3. Priority and response-time target settings — a priority badge shown on every ticket, with an optional deadline calculated automatically by category. (Premium)
4. Staff management — the dedicated Support Agent role, bulk CSV import/export, and unassigned and assigned ticket views. (Premium)
5. The Setup Wizard's guided step-by-step flow, with sensible defaults for every module and the option to re-run it any time from Settings.
6. The client portal ticket list — front-end submission and follow-up, with the support-hours balance visible to the client.
7. The client portal's Buy Support Hours screen — any package size or price, with the balance auto-deducted and visible to the client. (Premium)

== External services ==

This plugin bundles the Freemius SDK (in `vendor/freemius/`). Freemius is a third-party service provided by Freemius, Inc. Supportivo uses it for the opt-in connection, the deactivation feedback form, the upgrade and checkout flow, and Premium licensing and updates.

The SDK communicates with `api.freemius.com`, `wp.freemius.com` and `checkout.freemius.com`. The data sent, and when:

* **When an administrator accepts the opt-in screen:** the administrator's first name, last name and email address; the site's homepage URL and a hashed site identifier; the plugin and SDK versions; and whether the plugin is active and whether it is the Premium version. Two further groups are optional: the WordPress and PHP versions, site language and site title; and the names, slugs, versions and active status of installed plugins and themes.
* **After opting in:** when the plugin is deactivated or uninstalled, and during a periodic background sync, the SDK sends updated values of the data above, including whether the plugin is still active or has been uninstalled.
* **Deactivation feedback form:** if an administrator submits the form shown when deactivating the plugin, the selected reason and any comment (up to 128 characters) are sent. On a site that has not opted in, ticking "Anonymous feedback" sends them with only the hashed site identifier; otherwise they are sent together with the opt-in data listed above.
* **Upgrading to Premium:** the checkout is loaded from `checkout.freemius.com` when an administrator opens it, and the details entered there are sent to Freemius. Activating a Premium license sends the license key to Freemius, and the SDK's activation screen also requests the "License Essentials" permission, which covers the homepage URL, plugin version and SDK version. The Premium version contacts Freemius to check for and download updates.

The opt-in data above is sent when an administrator accepts the opt-in screen, or submits the deactivation feedback form without ticking "Anonymous feedback". The background sync runs only on sites that have opted in.

Freemius [Terms of Service](https://freemius.com/terms/) and [Privacy Policy](https://freemius.com/privacy/).

== Changelog ==

= 1.0.2 =
* Corrected the license statement in README.md to GPLv2 or later
* Added an External services section to this readme describing the Freemius SDK
* Removed the inactive Staff page file and the business template data files from the free package

= 1.0.1 =
* Completed the Greek (el) translation: every translatable string in the plugin is now translated, including the Clients page and client invite flow, the client invite email, the Setup Wizard re-run prompt, and the portal's notice dialogs
* Regenerated the bundled translation template (.pot) from the current code and removed strings that are no longer used
* Fixed: the level filter on the Logs screen now shows translated level names (Error, Warning, Info, Debug) instead of always showing them in English

= 1.0.0 =
* Initial release
* Ticket system with a simple submission form, threaded replies, and automatic status updates
* Secure file attachments with a reusable "My Files" library
* Support Hours tracking (manual), with an option to require hours before opening a ticket
* Auto-close inactive tickets, routed through the staff hours-review step
* Automatic email notifications for clients and staff
* Frontend client profile page
* Client self-service ticket closing, with staff hours follow-up
* Guided Setup Wizard
* Business Type templates and full category-based ticketing with automatic priorities (Premium)
* Staff Management with CSV import/export (Premium)
* WooCommerce support hour packages (Premium)
* Custom email templates (Premium)

== Upgrade Notice ==

= 1.0.1 =
Completes the Greek translation of the plugin.

= 1.0.0 =
Initial release.
