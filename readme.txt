=== Supportivo Ticketing & Helpdesk Portal ===
Contributors: codiji
Tags: customer support, helpdesk, client portal, tickets, woocommerce
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.7
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A client portal with support hours tracking: clients open tickets, share files and see their remaining support hours, all inside WordPress.

== Description ==

Supportivo is a **client portal with support hours tracking** for WordPress. Your clients log in to their own portal, open tickets, reply and attach files. Your team answers in the same thread and logs the time spent when a ticket is closed, and each client sees their remaining support-hours balance in the portal. No separate app, no third-party helpdesk.

https://www.youtube.com/watch?v=UjZAHH8BePE

Activate the plugin and it creates its own database tables and the client portal pages automatically, with no configuration file to edit by hand. A short Setup Wizard then lets you switch on only the modules you need.

**Everything in one thread.**
Clients log in to their own portal to open a ticket, exchange messages with your team, and attach files — no more requests scattered across email, DMs, and messengers. Every reply updates the ticket's status: a staff reply sets it to "In Progress", and a client reply puts it back to "Open." Nobody manages status by hand.

**Files, without the re-uploading.**
Every ticket accepts file attachments, and a "My Files" library means a client never has to upload the same file twice — receipts, contracts, design assets, whatever they send you, it's reusable across every ticket they open.

**Support hours the client can always see.**
Add hours to a client's balance from wp-admin, and log the minutes spent when a ticket is closed: they come off the balance and show up in the client's history. You can also require remaining hours before a client can open a new ticket. On Premium, sell support hours as WooCommerce products with Hours plans: one-off plans, or monthly and yearly plans with a subscriptions plugin. Hours are credited when the order is paid, the client sees the hours wherever a plan is bought, and the wizard can install WooCommerce for you.

**Closing a ticket doesn't require a stopwatch.**
When a ticket is resolved, the client can close it themselves without ever being asked to estimate how long it took. If Support Hours is enabled, the ticket stays flagged until staff log the actual time afterward, so hours are never silently missed. Tickets that go quiet close themselves too — set a number of inactive days, and a daily check closes anything nobody's touched, routed through that same staff-review step so time still gets logged.

**Built for how your team actually works (Premium).**
Pick a Business Type template — Developer, Designer, Accountant, or Digital Agency — and get ready-made categories and fields for that industry from day one. Add multi-level categories and subcategories, per-category custom fields, and a priority that's set automatically by category, so clients never have to guess how urgent their own request is. Give staff their own dedicated agent logins, with bulk CSV import/export for onboarding a whole team at once.

= Features =
* Client Portal with Support Hours Tracking
* Ticketing with Threaded Replies
* File Attachments and a Reusable File Library
* Client Invitations from wp-admin
* Guided Setup Wizard
* Login codes by email for portal clients
* Personal data export and erasure
* Hours plans sold as WooCommerce products (Premium)

= Links =
* [Website](https://getsupportivo.com)
* [Built by Codiji](https://codiji.com)

= Free Features =
* A client portal: dashboard with the support-hours balance, tickets, My Files, Support Hours history and profile pages, created on activation
* A simple, ready-to-use ticket form (subject, description, and file attachments) — no setup required
* File attachments, checked on upload and downloaded through the plugin, with a "My Files" library so a file can be reused across tickets instead of re-uploading it
* Support Hours tracking (add hours per client, log the minutes spent when a ticket is closed), with an option to require remaining hours before a client can open a new ticket
* A wp-admin ticket list with status tabs, search by title or ticket ID, and a "Needs hours review" flag
* Client invitations from wp-admin (Supportivo → Clients): a new client gets WordPress's own email to set a password, an existing user just gets portal access
* Email notifications for new tickets and replies, sent to both the client and your team (switch them on in the Setup Wizard or in Settings)
* A frontend client profile page (company details, VAT number, avatar, password)
* Client self-service ticket closing, with automatic staff follow-up when Support Hours is enabled
* Auto-close inactive tickets after a set number of quiet days, routed through the same staff-review step so hours don't go untracked
* A streamlined Setup Wizard (Welcome → Features → Finish)
* Login codes by email for portal clients, at every login or once to confirm the email address (off by default)
* Clients page with hours left, open tickets and last activity, and client import from existing WordPress users or a CSV file
* Supportivo data in WordPress's personal data export and erasure tools, and a "Request deletion of my data" button on the client profile
* Tickets from the chat of the Ushera plugin on the same site, marked for your team in the ticket list
* Portal and admin pages that work on phones
* Built-in Greek and English translations, and fully translation-ready for any other language

= Premium Features =
* Business Type templates — pick Developer, Designer, Accountant, or Digital Agency and get ready-made categories and fields for that industry
* Full category-based ticketing — multi-level categories and subcategories, per-category dynamic fields, and a priority set automatically by category
* Priority by category — every category carries a priority, shown on the ticket page
* Staff Management — dedicated agent logins so your team can work tickets under their own account, with bulk CSV import/export. Every agent can view and reply to every ticket
* Hours plans — sell support hours as ordinary WooCommerce products: one-off plans, or monthly and yearly plans with WooCommerce Subscriptions or Flexible Subscriptions. A product for each plan, or all plans in one product with a choice list, and an existing product can be made an hours plan. Hours are credited when the order is paid, taken back on refunds, and shown on the product page, cart, checkout, order emails and My account
* Email templates you can override from your theme (a `supportivo/emails/` folder)

== Installation ==

1. **Visit** Plugins → Add New from your WordPress admin, search for "Supportivo," then **Install** and **Activate**. (If you have the Premium `.zip`, upload it instead via Plugins → Add New → Upload Plugin.)
2. **Activation** creates the plugin's database tables and a first set of client-portal pages automatically — you'll see a one-time admin notice listing them, each with a clickable link.
3. **Click** Start Setup in the "Complete your Supportivo setup" notice to launch the Setup Wizard, and choose which modules you need (File Manager, Support Hours, Email Notifications, Profile Page, etc). You can always change these later from Settings.
4. **If you're on Premium** and plan to sell support-hour packages, either install WooCommerce first or let the wizard's WooCommerce step install and activate it for you.
5. **Invite** your first client from Supportivo → Clients. A new client gets WordPress's own email to set a password, then logs in and opens their first ticket from the portal.

== Frequently Asked Questions ==

= Does this work without WooCommerce? =

Yes. WooCommerce is only used for the Premium feature that lets clients purchase support-hour packages as store products — every core ticketing feature works without it.

= Is it compatible with any theme? =

Yes. The client portal pages are regular WordPress pages that use Supportivo shortcodes, so they appear inside your theme's own layout.

= What's the difference between Free and Premium? =

Free gives you a complete, ready-to-use client portal out of the box: a simple ticket form, file attachments, support-hours tracking, client invitations, email notifications, and a client profile. Premium adds industry-specific Business Type templates, full category-based ticketing with per-category custom fields and priorities, dedicated staff/agent logins with CSV import/export, WooCommerce support-hour packages, and email templates you can override from your theme.

= Can I assign a ticket to a specific staff member? =

No. Supportivo has no per-ticket assignment: administrators and, on Premium, every support agent can view and reply to every ticket.

= Can clients close their own tickets? =

Yes. A client can close their own resolved ticket without ever being asked to estimate how long it took. If Support Hours is enabled, the ticket is flagged for your staff to log the actual time spent afterward, so it's never missed.

= What happens if a client runs out of support hours? =

If you've turned on "Require hours to open a ticket," a client with none left won't see the ticket form — instead they see a message explaining they're out of hours, with a Buy Support Hours button if you sell packages via WooCommerce (Premium), or a note asking them to contact you directly.

= Does Supportivo do full SLA management with breach alerts? =

No. Premium sets a priority per ticket category, but there are no response-time deadlines on screen, breach alerts or escalation.

= Which subscriptions plugins work with Hours plans? =

WooCommerce Subscriptions or Flexible Subscriptions, one of them at a time (Premium). Each renewal adds the plan's hours. A plan change made with WooCommerce Subscriptions' own switching is recorded, and the new plan's hours come with the next renewal. Flexible Subscriptions has no plan change. Flexible Subscriptions needs PHP 8.0 or later.

= How does it work with Ushera? =

When the Ushera chat plugin on the same site supports it, a visitor can ask for a ticket from the chat. A client who is signed in gets it at once. Anyone else gets an email first, and the ticket opens when they confirm; a new client gets a portal account and sets a password with the same link. A request that is not confirmed is not shown to your team and is deleted after 7 days. Your team sees an "Ushera" label and a filter in the ticket list, and a link to the conversation on the ticket. Clients see an ordinary ticket. These tickets open also when the client has no hours left: with "Require hours to open a ticket" on, they are marked "Needs hours review". Nothing is sent to another server, and without Ushera nothing changes.

= How are uploaded files protected? =

Files are stored in wp-content/uploads/supportivo-files under random names and are only served through WordPress, to users allowed to see them. On Apache the plugin blocks direct access with an .htaccess file. nginx does not read .htaccess files, so add a rule to the server block of your site: `location ^~ /wp-content/uploads/supportivo-files/ { deny all; }` (^~ makes it win over other rules, such as a rule for images or PDF files). If the files can still be opened by direct URL, the Supportivo admin pages show a notice with the exact rule for your uploads folder.

= What languages are supported? =

Supportivo ships with Greek and English translations built in, and is fully translation-ready for any other language via standard WordPress `.po`/`.mo` files.

== Screenshots ==

1. The wp-admin ticket list: status tabs, search by title or ticket ID, filters by client, priority and date, and a "Needs hours review" flag on tickets the client closed.
2. A ticket in the client portal: the conversation with your team, file attachments and the ticket details.
3. The client portal's Create New Ticket form: subject, description and file attachments.
4. The client portal dashboard: the remaining support-hours balance, open tickets and recent tickets.
5. My Files: every file the client has uploaded, ready to reuse in new tickets.
6. Support Hours in wp-admin: clients who are almost out of hours, and the hours credited, used and remaining per client, by month.
7. The Setup Wizard's Features step: switch on only the modules you need, and change them later from Settings.
8. Categories in three levels (category, subcategory, specific issue), each with a type and a priority, plus CSV import. (Premium)
9. The category-based ticket form: the client picks a category, subcategory and specific issue, and fills in the custom fields for it. (Premium)
10. Staff Management: support agents with their own logins, who can view and reply to every ticket, with CSV import and export. (Premium)
11. Buy Support Hours in the client portal: support-hours plans sold as WooCommerce products, next to the client's current balance. (Premium)

== Changelog ==

= 1.0.7 =
* New: tickets from the chat of the Ushera plugin on the same site. A signed-in client's ticket opens at once; anyone else confirms by email first, and a new client sets a password for the portal with the same link
* New: an "Ushera" label and a "Source: Ushera" filter in the ticket list, and a "Source" box on the ticket with a link to the conversation. Only your team sees them
* New: a ticket from the chat of a client without hours opens with "Needs hours review", when "Require hours to open a ticket" is on
* New: requests that are not confirmed are deleted after 7 days, with the account made for them if it was never used. They are part of WordPress's personal data export and erasure
* Fixed (Premium): license and update checks are more reliable, and an update that is no longer available is not offered any more
* New, for developers: supportivo_create_ticket() and supportivo_bridge_version(). The supportivo_ticket_created action also gives the source of these tickets

= 1.0.6 =
* New: a new Supportivo icon, the squares of the logo, in the WordPress menu, the admin pages and the Setup Wizard
* Fixed (Premium): in Buy Support Hours, going back from the checkout and pressing "Continue to checkout" again no longer adds the same plan a second time; choosing another plan replaces the first. Everything else in the cart stays as it is
* Fixed (Premium): "Continue to checkout" follows the cart rules of WooCommerce Subscriptions, like the buttons of your shop: a plan is not added next to a subscription renewal
* Fixed (Premium): prices on the Hours plans page are written the way your shop writes them, for example €225.00
* Fixed (Premium): the last page of the Setup Wizard no longer offers "Set up plans later" when you already have plans
* Fixed: on WordPress 7.2, some icons in the Setup Wizard were drawn only in part
* Fixed: the Setup Wizard no longer turns off "Require hours to open a ticket" when you pass through it with support hours off
* Fixed (Premium): selling support hours in WooCommerce starts off in every step of the Setup Wizard, the same as in Settings. Sites that have already chosen keep their choice
* Fixed: "Delete all data when the plugin is deleted" also removes the company name of your clients. The company of users who never used Supportivo stays
* Fixed: the supportivo_ticket_status_changed action, for developers, now runs on every status change (replies, closing, auto-close, reopening), and also gives the old status
* Improved: the Setup Wizard is wider on large screens, with the same width on every step, and fits small phones without sideways scrolling
* Improved: step names in the Setup Wizard are no longer cut off in Greek
* Improved: the text of "Auto-close Inactive Tickets" says that the minimum is 1 day and that 0 or an empty field does not turn it off
* Translations: texts that stayed in English now follow the language of the site: some entries of the support hours history, the titles of new portal pages and the message when an update cannot be downloaded

= 1.0.5 =
* Security: the folder of uploaded ticket files gets .htaccess and index.php files, also for folders made by earlier versions, and a daily check puts them back if one is missing. On nginx, see the FAQ
* Security: every file link (downloads, My Files, previews of ticket and reply attachments) is handled the same way: opened by someone not allowed to see the file it answers "forbidden" and sends nothing; a visitor who is not signed in goes to the sign-in page (also with a login code) and then back to the same link; a link that has expired or belongs to an earlier session, as it does after signing in again, offers a new link to the same file
* Security: improved the CSV exports of logs and support agents, and CSV imports read quoted values the standard way
* Security: login codes are kept only as a hash and end after 10 minutes; 5 wrong codes within a day lock the sign-in for 15 minutes, and for longer if it happens again; at most 3 codes are sent per sign-in, one a minute, and 6 an hour per account
* Security (Premium): the license key is stored encrypted; the key of an earlier version is encrypted by itself and the license stays active. If the security keys (salts) in wp-config.php change, Premium stays on and the License page asks for the key again
* Added: login codes by email for portal clients, at every login or once to confirm the email address, off by default. While a client needs a code, application passwords and XML-RPC are closed to that client
* Added: Supportivo data in WordPress's personal data export and erasure tools, and "Request deletion of my data" on the client profile
* Added: "Delete all data when the plugin is deleted" in Settings › Data and privacy, off by default
* Added: Clients page (hours left, open tickets, last activity, company), client details page, and Import clients from existing WordPress users or a CSV file
* Added: "Choose from My Files" in the Create New Ticket form
* Added: the portal and the admin pages work on phones; notification emails fill a phone screen
* Added: a "Start 30-day trial" link on the Settings page. It is a plain link to the trial page on account.codiji.com; the plugin sends nothing
* Added: a request for a review on WordPress.org after 14 days and at least one ticket, with "Not now" and "Don't ask again"
* Added (Premium): Hours plans, support hours sold as ordinary WooCommerce products. A product for each plan by default, or all plans in one product with a choice list. Ready plans (Basic, Professional, Business), a box and a "Support hours" field on WooCommerce's own product screen, the hours on the product page, cart, checkout, order emails and My account, and one set of buttons (Buy, Subscribe, Choose plan). An existing WooCommerce product can be made an hours plan ("Make it an hours plan"); orders placed before that give no hours
* Added (Premium): monthly and yearly plans with WooCommerce Subscriptions or Flexible Subscriptions; each renewal adds the plan's hours, or replaces the unused ones (set for each plan). A plan change made with WooCommerce Subscriptions' own switching is recorded, and the new plan's hours come with the next renewal, once; the hours the client has stay. Flexible Subscriptions has no plan change
* Changed (Premium): a subscription order gives the hours of what it paid for, also when the shop changed the plan, or its hours, while the order waited. An order that charged nothing for the period (resubscribing before the paid period ends, a first payment moved to a later date) gives none; they come with the next paid renewal
* Added (Premium): older support-hour packages can be moved to Hours plans (one without a price is made turned off); the older products keep working for their orders and can be hidden from the shop
* Changed: new look for the Supportivo admin pages (Settings in tabs with search, Tickets, Support Hours, Clients, Staff, License) and the Setup Wizard
* Added (Premium): the WooCommerce order page shows, for each line with support hours, the hours credited, used and unused, and a suggested refund for the unused ones. A warning appears when a refund is for more than that
* Changed: a partial refund takes back the hours of the refunded share, at most what is left of that order
* Changed (Premium): with "replace" on renewal, tickets use the subscription's hours before hours that end later, because the renewal replaces what is left of them
* Changed (Premium): a cancelled subscription order takes back what is left of its own hours, as a refunded one does. A refund that finds the customer's hours busy is tried again; if it still cannot be done, the order gets a note and the admin a notice
* Changed (Premium): the unused hours of a cancelled, expired or deleted subscription end also when the subscriptions plugin was off at that moment, or its product no longer gives hours
* Changed (Premium): a refund takes the hours from the customer who got them, also when the order was moved to another customer. A deleted refund gives its hours back
* Changed (Premium): with "replace" on renewal, an older order paid after a newer renewal neither adds nor ends hours; the order gets a note and the admin a notice
* Changed (Premium): a paid order whose customer is not the customer of its subscription adds no hours; the order gets a note and the admin a notice
* Changed: portal pages are not kept by page caches, so a client sees a new ticket or reply at once
* Fixed: files with upper-case types, such as a phone's IMG_0012.JPG, were refused. A file that is not accepted is now named, with the reason
* Fixed: gz, rar and wma files were refused when an administrator allowed them
* Fixed: the Clients search was lost when a tab or a column header was clicked, if it had a character such as & or +
* Fixed: file uploads stayed switched off when the Setup Wizard was skipped
* Fixed: file uploads failed on servers where the WordPress files belong to another user than the one PHP runs as
* Fixed: inactive tickets were auto-closed a few hours too early or too late, depending on the site's time zone
* Fixed: each ticket email is written in its recipient's language
* Fixed: forms are sent once, also on a slow upload or a double click
* Fixed: the plugin works when network-activated on a multisite network
* Fixed: inactive tickets were not auto-closed on the other sites of a network
* Fixed: the CSV imports of clients, and in Premium of agents and categories, read the files of a Greek Excel (Windows-1253 and Unicode Text, not only UTF-8). A file whose letters cannot be read is refused whole, with a message
* Fixed: a new client whose starting hours could not be saved is named in a message and in the log
* Fixed: a first message or title that is too long is refused before the ticket is made, with a message
* Fixed: the files ticked in "Choose from My Files" stay ticked on its next page
* Changed (Premium): the names of categories and fields are shown exactly as they were written, on every screen and in every language; Supportivo no longer replaces them with a word of its own ("Ισοζύγιο" was shown as "Ισολογισμός")
* Changed (Premium): the Greek ticket templates use the usual English technical terms ("Penetration test", "Hosting", "Server", "Domain"). Templates already installed are updated once, only where the name was not changed; tickets and answers stay as they are
* Fixed (Premium): with a single main category, the new ticket form showed an empty choice
* Fixed (Premium): an answer of 0 in a ticket's field is shown on the ticket
* Fixed (Premium): "One simple product" in Hours plans keeps a plan out of the shop when its product was a draft, private or hidden
* Fixed (Premium): a resubscribe and another hours plan paid in the same order: each subscription keeps and gets its own hours
* Fixed (Premium): the hours of a subscription the shop cancels after an early renewal last until the end of the time that was paid
* Fixed (Premium): an unpaid or failed subscription order with support hours, paid later from My account, is that same order paid as it is: its amount, tax, quantity and hours, also when the plan changed or was turned off meanwhile. The payment method chosen then is used for its renewals too, and only methods allowed at checkout for subscriptions are offered
* Fixed (Premium): support hours given late for a payment made before a subscription was cancelled end on the same day as before, also after a cancel that was refused earlier
* Fixed (Premium): a refund of an order paid under 1.0.4 takes back only the hours 1.0.4 gave for each line of that order: not those of another order of the same customer credited a minute before, a free line of the same package keeps its own hours, a package line keeps its package hours next to a line of the product's own hours, a line of the product's own hours takes back what 1.0.4 gave it, whatever its quantity and even if the product's hours changed since, and a line whose package was gone under 1.0.4 takes back the product's own hours 1.0.4 gave it
* Fixed (Premium): a product of yours made an hours plan keeps its shop visibility, category and image when Hours plans › Shop is saved, also when the plans get a new category or image
* Fixed (Premium): Hours plans: saving the Shop settings or the plans no longer changes the visibility, category or image of plan products you changed in WooCommerce
* Fixed (Premium): an older support hours product that is a draft, private or hidden stays off sale or hidden when it is moved to plans
* Fixed (Premium): what you change in WooCommerce on a plan moved from an older product (hidden or shown, on or off sale) stays as you set it; its password and "on backorder" are kept
* Fixed (Premium): a subscription product that gave support hours before it became a plan keeps them when you take it out of the plans
* Fixed: the ticket search finds titles with code or links such as %20
* Fixed (Premium): the hours of a subscription cancelled in its free trial, or in a shorter first period, end with it
* Fixed (Premium): support hours typed for the first time on a choice of a product give nothing to the orders made before
* Fixed (Premium): order pages and emails show the support hours a subscription was sold with, also after the plan changed
* Fixed (Premium): a plan price such as 1.200, where the comma is the decimal sign, is refused with a message; it was saved as 1,20
* Fixed: ticket titles, messages and fields are kept as typed. Links with Greek letters or spaces (%CE%B5, %20) and code with "<" lost parts of them
* Fixed: texts saved by 1.0.4 with a "<" and no ">" after it showed "&amp;amp;" or "&amp;quot;" in place of the characters typed after it. They are corrected once, at the update, and so are long fields of 1.0.4 that showed "&amp;amp;" or "&amp;gt;". A link typed in a ticket field opens as typed
* Fixed: a file that cannot be removed from the server is no longer shown as deleted
* Fixed: a ticket whose first message could not be saved leaves no empty ticket
* Fixed: a long import of clients, or in Premium of agents, could stop at the server's time limit. A client's starting hours are added before their email goes out
* Fixed: erasing a person's data changes only texts with personal data. It could change other values of their tickets (priority, files, numbers) that were the same as their name, username or company
* Fixed: erasing a person's data also finds a name or company with "&", a phone number written with its country code, a VAT or phone number in a field of any type, and the debug log. If a text could not be saved, the next erasure still finds everything, though the profile is already erased; that note is deleted with the plugin's data. A name is no longer changed inside a longer word of a link
* Fixed: the personal data export shows a typed "&copy;" as typed
* Fixed: erasing a person's data also finds their email and name inside links, and says which texts it could not save
* Fixed: a typed "&copy;" in a ticket is shown as typed, and the tickets list says so when it cannot load
* Fixed: older messages of a ticket say so when they cannot load. A page left open too long asks to be reloaded, instead of a general error
* Fixed: a file that could not be deleted, or a message that could not be sent, because the page had been open too long now shows a message
* Fixed: a "<" in a ticket's title is written as it is in email subjects
* Fixed: a number left empty in Settings ("Auto-close Inactive Tickets", log retention, list sizes) was saved as the smallest one; it now keeps its value
* Fixed (Premium): the Setup Wizard makes the other plans when one cannot be made, and says which one and why
* Fixed (Premium): the categories import reads files with semicolons, and categories or fields with similar long Greek names are no longer left out
* Fixed (Premium): categories such as "C", "C++" and "C#" are kept apart, and a field name written in another case is the same field
* Fixed (Premium): a stray "]" at the end of some field names in the Greek templates, also in those already installed; answers in older tickets stay
* Fixed: category names in the tickets list of wp-admin are translated
* Fixed: texts that were always shown in English (Support Agent role name, "No files yet", "Failed to log hours")
* Fixed: WooCommerce listed the plugin as incompatible with its High-performance order storage. Compatibility with the WooCommerce 11.4 features it works with (order storage, Cart and Checkout blocks, caching, emails) is now declared
* Tested with WordPress 7.2 and WooCommerce 11.4

= 1.0.4 =
* Fixed: a fatal error on some sites when the plugin upgraded and the Login page had no content yet

= 1.0.3 =
* Removed the Freemius SDK, including its opt-in screen, deactivation form and data connection, and removed the External services section from this readme
* Leftover data from that SDK is cleaned up automatically, unless another plugin on the site still uses it
* Upgrade links now open getsupportivo.com
* The free version stays inactive while Supportivo Premium is active, and Premium deactivates it automatically on activation; tickets, users and settings are unchanged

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

= 1.0.7 =
Tickets from the chat of the Ushera plugin on the same site. Premium: more reliable license and update checks.

= 1.0.6 =
Premium: a support-hours plan can no longer end up in the cart twice. Also fixes the Setup Wizard on WordPress 7.2, and brings a new icon.

= 1.0.5 =
Security improvements for uploaded files, CSV exports and login codes. Adds login codes by email, personal data tools and, in Premium, Hours plans.

= 1.0.1 =
Completes the Greek translation of the plugin.

= 1.0.0 =
Initial release.
