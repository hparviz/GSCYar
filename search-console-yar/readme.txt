=== Search Console Yar ===
Contributors: hparviz
Tags: search console, seo, internal links, cannibalization, keywords
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See Search Console data and the SEO tasks for each page right inside the WordPress editor, from the Search Console Yar Google Sheet.

== Description ==

Search Console Yar is a Google Sheets tool that analyzes Search Console data: rankings, cannibalization, quick wins, internal link ideas and a prioritized action plan. This plugin brings its results into WordPress, next to the content they are about.

**In the editor of every post, page and product**

* Clicks, impressions, CTR and average position, with the monthly change.
* The queries that bring visitors, and which of them are missing from the title and text.
* Cannibalization warnings: other pages on your site that compete for the same queries.
* Internal links to add in this page, with ready HTML and the anchor text, and pages that should link here.
* Open tasks from the sheet's action plan, with a "Done" button. Done tasks are recorded in the sheet (with the date) on its next run.

**In the posts, pages and products lists**

* Search clicks, position and open tasks columns, sortable.
* Filters for dropping pages, pages with open tasks, pages with the most clicks and pages with no search data.

**A site-wide "Open tasks" page** sorted by the estimated extra clicks.

= How the data gets here =

The plugin does not connect to Google and makes no outgoing requests. The sheet sends the data to your site through the WordPress REST API, using a private connection key shown on the plugin's settings page. Data is stored in your own database, so the admin stays fast and the last data stays available if the connection is down. If your host blocks requests from Google servers, you can upload a data file made by the sheet instead.

= Privacy =

The plugin stores only the Search Console figures and task lists the sheet sends. It sends nothing to any third party and adds nothing to the front end of your site.

== Installation ==

1. Install and activate the plugin.
2. Go to Search Console Yar > Connection and copy the site address and the connection key.
3. In the Search Console Yar sheet, open the menu, choose WordPress plugin > Connect to WordPress and paste both.
4. Choose WordPress plugin > Send to WordPress. After that, every full run of the sheet updates the site.

== Frequently Asked Questions ==

= Do I need the Search Console Yar sheet? =

Yes. The plugin shows the sheet's analysis; it does not read Search Console by itself.

= The sheet says my site cannot be reached =

Some hosts and firewalls block requests from Google servers or block the REST API. Allow requests to /wp-json/scyar/ (or ?rest_route=/scyar/), or use "File for manual upload" in the sheet and upload the file on the plugin's Connection page.

= Which post types are supported? =

All public post types, including WooCommerce products. Developers can change the list with the `scyar_post_types` filter.

= What happens when I delete the plugin? =

Its table and settings are removed.

== Changelog ==

= 1.2.0 =
* Updates card on the Connection page with the installed version.

= 1.1.1 =
* The "open tasks" link in the posts list opens the editor at the Search Console Yar panel (expanded) in the block editor too.

= 1.1.0 =
* Only one copy of the plugin can be active at a time; a clear message explains how to switch.
* Translation template (.pot) included for translators.

= 1.0.1 =
* All data received from the sheet (push or file) is sanitized before it is stored.
* Done buttons accept only tasks the sheet sent for that page.

= 1.0.0 =
* First release: editor panel, open tasks with Done sync, list columns and filters, open tasks page, manual file upload.
