=== Sablecraft Item Library ===
Contributors: sablednah
Tags: woocommerce, library, lending, memberships, rental
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Run a lending library from your WooCommerce shop. Members borrow and return items with limits set per WooCommerce Memberships plan.

== Description ==

Sablecraft Item Library turns your WooCommerce shop into a lending library. Members browse a catalogue of items (kits, books, games, tools, costumes – you choose what they are called), request one, and you post it to them. When they are done they request a return label, and you track every loan from request to completed.

How much each member can borrow is set per **WooCommerce Memberships** plan, so you can sell different library tiers as ordinary membership products.

**Requirements:** Item Library needs [WooCommerce](https://wordpress.org/plugins/woocommerce/) and **WooCommerce Memberships**. WooCommerce Memberships is a paid extension sold on WooCommerce.com; it is not included with this plugin.

= Features =

* **Library items** – a dedicated item type with title, description, excerpt, featured image, tracking/barcode ID, per-item loan duration and optional restriction to specific membership plans.
* **Per-plan limits** – items at a time, borrows per rolling period, period length, loan duration and free return labels per period, for every WooCommerce Memberships plan.
* **Pick or mystery** – members choose their own item, or (for "mystery" plans) request one and you choose for them, helped by suggestions of the items out least recently.
* **`[sablecraft_item_library]` shortcode** – a responsive item grid plus the member's "My Items" list. Loaded with AJAX, so it works with page caching.
* **Guest browsing** – optionally show the catalogue to logged-out visitors, read-only, with "Checked Out" and "Back soon" overlays.
* **My Account tab** – members see current loans and borrowing history in WooCommerce My Account.
* **Return labels** – members request a return label; free labels per period are tracked, and paid returns can automatically create a WooCommerce order for the member to pay.
* **Checkouts screen** – a clear status flow (New Request → Shipped → With User → Return Requested → Awaiting Return → Returned → Completed), private admin notes, search, filters, sorting, paging and CSV export.
* **Reports** – overdue items, items out for a long time (configurable bands) and members whose membership has expired while they still have items.
* **Customisable text** – every front-end heading, button and message can be changed, with {item}/{items} tokens.
* **HTML emails** – eight editable email templates with tokens, your logo, and a test-email sender.
* **Built-in Help page** – Library → Help explains setup, statuses, settings, tokens and common questions.
* **Translation ready** and compatible with WooCommerce High-Performance Order Storage (HPOS).
* **No tracking, no external calls.** All data stays in your WordPress database.

== Installation ==

1. Install and activate WooCommerce and WooCommerce Memberships, and create at least one membership plan.
2. Upload the `sablecraft-item-library` folder to `/wp-content/plugins/`, or install the plugin from Plugins → Add New, then activate it.
3. Go to **Library → Settings → General**. Set your item names (e.g. "Kit" / "Kits"), switch on the membership plans that may borrow and set their limits, then save.
4. Add items under the **Library** menu (Add New).
5. Create a page and add the shortcode `[sablecraft_item_library]`.
6. Manage requests under **Library → Checkouts**. See **Library → Help** for a full walkthrough.

== Frequently Asked Questions ==

= Does Item Library need WooCommerce Memberships? =

Yes. WooCommerce Memberships (a paid extension sold on WooCommerce.com) decides who may borrow and with what limits. Without it the admin screens and guest browsing still work, but no one can request an item.

= Which members can borrow? =

Only members with an active membership on a plan that is switched "On" in Settings → General → Membership Plan Settings. If a member has several plans, the first enabled one is used. You can also restrict individual items to specific plans from the item's edit screen.

= How do return labels work? =

When a checkout is "With User" the member can press "Request Return Label". Each plan has a number of free return labels per period: blank means unlimited, 0 means every return is paid. If the return is free you are emailed to send a label. If it is paid and a return shipping product is set, a pending WooCommerce order for that product is created and the member is emailed a payment link; otherwise the member is told you will be in touch. The plugin does not buy or print postage labels itself.

= Can visitors browse without logging in? =

Yes – tick "Enable guest browse" in Settings → General. Guests see the catalogue read-only, with items that are out shown as "Checked Out" or "Back soon", and restricted items labelled with the plan's short name. They cannot request anything.

= How do mystery requests work? =

Set a plan's selection to "Mystery". Its members see a single "Request a Mystery Item" button instead of the grid. You pick the item on the Checkouts screen using "Assign item", which suggests the items that have been out least recently.

= How are due dates worked out? =

The loan duration comes from the item's "Duration override" if set, otherwise from the plan's duration. A duration of 0 means no due date ("No rush"). Overdue items are listed on the Reports page; the plugin never charges late fees.

= How do I change the wording on the front end? =

Use Settings → Frontend Text. Every heading, button and message can be changed, and the {item}/{items} tokens insert your item name. Leave a field blank to keep the default. The plugin is also fully translatable with the text domain `sablecraft-item-library`.

= What happens when a membership expires? =

Existing checkouts are kept, but the member can no longer request new items or request a return label from the site. A warning appears on all Library admin pages and the member is listed on Reports → Expired Membership Checkouts so you can arrange the return yourself.

= Does it work with page caching? =

Yes. The shortcode outputs a small placeholder and the library is loaded with AJAX for the current visitor, so cached pages still show the right items and buttons.

= Where is my data stored? =

Items are a custom post type (`itemlib_item`) with their tracking ID, plan restrictions and duration override stored as post meta. Checkouts are stored in the database table `{prefix}itemlib_checkouts`. Settings are stored in the option `itemlib_settings`. Paid return orders are ordinary WooCommerce orders. Nothing is sent to any external service.

= I am upgrading from version 1.x. Do I need to do anything? =

Yes, one thing: edit your library page and change its shortcode to `[sablecraft_item_library]`. Version 2.0 renamed its internal identifiers and migrates your settings, items, item details and checkout history automatically the first time it loads. Take a database backup before updating, as you would for any major update. If you have custom code that used the old `il_` names, update it to the new `itemlib_` names.

= What happens when I uninstall the plugin? =

Deactivating never removes anything. Deleting the plugin keeps all data unless you have ticked "Delete all Item Library data when the plugin is deleted" in Settings → General; then the items, checkout table, settings and caches are removed. WooCommerce orders are never deleted.

== Screenshots ==

1. The member library grid created by the `[sablecraft_item_library]` shortcode.
2. The "My Items" list, showing current loans and the Request Return Label button.
3. Library → Checkouts: every loan with its status, notes, filters and CSV export.
4. Library → Reports: overdue items, items out a long time and expired memberships.
5. Library → Settings → General: item names, guest browsing, returns and per-plan limits.
6. Library → Settings → Emails: editable email templates with tokens and a test-email sender.

== Changelog ==

= 2.0.0 =
* Changed: renamed to Sablecraft Item Library (slug and text domain `sablecraft-item-library`). The shortcode is now `[sablecraft_item_library]`.
* Fixed: activation no longer records the database as installed if the checkouts table could not be created; the install is retried and an admin notice explains the problem.
* Changed: dependency notices appear only on the Plugins screen and the Library pages.
* Changed: all internal identifiers now use the unique `itemlib_` / `Itemlib_` / `ITEMLIB_` prefix (classes, functions, constants, options, database table, post type, post meta, AJAX actions, hooks, transients, script handles and nonces). Admin pages are now `admin.php?page=itemlib-…`; old links redirect automatically.
* Added: automatic, one-time migration from 1.x – settings, the checkouts table, library items, item meta, nav-menu references and screen options are moved to the new names without losing data.
* Added: Library → Help page with a getting-started guide, status flow, settings and email-token reference, and FAQ.
* Added: "Settings" and "Help" links on the Plugins screen.
* Added: "Delete all Item Library data when the plugin is deleted" option (off by default) and an uninstall routine that respects it.
* Added: admin notices when WooCommerce or WooCommerce Memberships is not active; all integration calls are guarded.
* Added: declared compatibility with WooCommerce HPOS and Cart/Checkout blocks; order links use the HPOS-aware edit URL.
* Security: input is unslashed and sanitised everywhere, all output is escaped late, every query uses `$wpdb->prepare()`, item search escapes LIKE wildcards, admin AJAX validates item/checkout IDs, CSV export is protected against spreadsheet formula injection, and status-update errors are no longer echoed from the URL.
* Changed: inline scripts moved into the admin script file; all user-facing strings (including default texts and email templates) are translatable.
* Removed: CHANGELOG.md (history now lives here).

= 1.6.1 – 2026-05-29 =
* Added: email tester on the Emails settings tab.
* Fixed: email logo auto-detection now falls back from the WordPress custom logo to the theme logo and then the site icon.
* Fixed: the expired-membership alert cache now clears when a membership or checkout status changes; cache lifetime reduced to 2 minutes.

= 1.6.0 – 2026-05-29 =
* Added: tabbed settings (General, Frontend Text, Emails).
* Added: all 26 front-end strings are editable, with {item}/{items} tokens.
* Added: editable subject and HTML body for all 8 emails, with token lists and default previews.
* Added: email logo (manual URL or auto-detected).
* Changed: tidier membership plan settings table.

= 1.5.0 – 2026-05-28 =
* Added: expired membership report and admin alert banner.
* Added: "Back soon" overlay in guest mode; item excerpts and a "Read more" description modal.
* Added: Checkouts paging, per-page selector, sorting, search, item/user filters and CSV export.
* Added: returned/completed dates, membership links and return order links on the Checkouts screen.
* Added: "See full history" link from My Items.
* Changed: classic editor for items; completed checkouts hidden from My Items; return notes go to admin notes.
* Fixed: responsive table labels on small screens.

= 1.4.0 and earlier =
* Initial development: library item post type, checkouts table with full status lifecycle, WooCommerce Memberships limits, library shortcode with pick and mystery modes, return label requests, Checkouts/Reports/Settings admin pages, email notifications, My Account endpoint and guest browsing.

== Upgrade Notice ==

= 2.0.0 =
Major update: internal names change from il_ to itemlib_. Your settings, items and checkout history are migrated automatically. Back up your database first, and update any custom code that uses the old il_ names. The plugin folder is now sablecraft-item-library: deactivate Item Library 1.x before activating this version, then delete 1.x. Change the shortcode on your library page to [sablecraft_item_library].
