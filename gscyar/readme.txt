=== GSCYar ===
Contributors: hparviz
Tags: search console, seo, internal links, cannibalization, keywords
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.8.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See Search Console data and the SEO tasks for each page right inside the WordPress editor, from the Search Console Yar Google Sheet.

== Description ==

GSCYar is the WordPress plugin of Search Console Yar, a Google Sheets tool that analyzes Search Console data: rankings, cannibalization, quick wins, internal link ideas and a prioritized action plan. This plugin brings its results into WordPress, next to the content they are about.

**In the editor of every post, page and product**

* Clicks, impressions, CTR and average position, with the monthly change.
* The queries that bring visitors, and which of them are missing from the title and text.
* Queries that are in neither the title nor an H2 heading are tagged "Not in the headings".
* Cannibalization warnings: other pages on your site that compete for the same queries.
* Internal links to add in this page, with ready HTML and the anchor text, and pages that should link here.
* Open tasks from the sheet's action plan, with a "Done" button. Done tasks are recorded in the sheet (with the date) on its next run.

**In the posts, pages and products lists**

* Search clicks, position and open tasks columns, sortable.
* Filters for dropping pages, pages with open tasks, pages with the most clicks and pages with no search data.

**A site-wide "Open tasks" page** sorted by the estimated extra clicks, with filters by type, priority and author, a search box and CSV download. A **dashboard widget** with charts; authors see only their own posts there.

**A Dashboard tab** with charts of the whole site and cards that compare the last 7 and 28 days with the period before.

**On the site itself**, logged-in editors see the clicks, position and open tasks of the page they are viewing in the toolbar.

**Effect of an edit**: the panel shows the weekly clicks of the page and compares the weeks after its last content edit with the weeks before.

**Content check** in the panel: query coverage, simple on-page checks and question queries to answer in an FAQ.

**Old and dropping**: the posts list flags pages that lose clicks and have not been updated for six months, with a filter to list them.

**In the block editor sidebar** a short summary, and **before publishing** a check whether other pages already rank for the focus keyword.

**One-click internal links**: the suggested link is added on the anchor text in the content.

**Title and meta description ideas** for page-one pages with a low CTR. With Yoast SEO or Rank Math, one click fills their field.

**Categories, tags and product categories** get the same panel and a clicks column.

**Content edits are measured**: when a page with data is edited, the sheet records it as an event and shows its effect.

**Optional weekly email** to each author with only their own posts that need work.

GSCYar is an independent project. It is not affiliated with or endorsed by Google; "GSC" is short for Search Console, and the plugin only shows the data that your own copy of the sheet sends.

= How the data gets here =

The plugin does not connect to Google and makes no outgoing requests. The sheet sends the data to your site through the WordPress REST API, using a private connection key shown on the plugin's settings page. Data is stored in your own database, so the admin stays fast and the last data stays available if the connection is down. If your host blocks requests from Google servers, you can upload a data file made by the sheet instead.

= Privacy =

The plugin stores only the Search Console figures and task lists the sheet sends. It sends nothing to any third party. On the front end it only adds a toolbar item for logged-in users who can edit the page; visitors see nothing.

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

= 1.8.1 =
* Closing the full panel from the block editor sidebar now shrinks the whole meta box area, not only the Search Console Yar box.

= 1.8.0 =
* Dashboard: most growing and most dropping pages, quick wins across the site, low CTR pages on page one with the clicks they lose, work done in the last 30 days per person, and the old and dropping pages.
* Panel: content check (title length, words, H2 headings, internal links, image alt text, meta description), query coverage score, question queries to answer in an FAQ, and a link that opens the page in Search Console.

= 1.7.2 =
* Database queries rewritten so Plugin Check reports no warnings.

= 1.7.1 =
* The "Show the full panel" button in the block editor sidebar now also closes the panel when it is open.
* Readme: note that the plugin is not affiliated with Google.

= 1.7.0 =
* Plugin slug and text domain are now gscyar (plugin name GSCYar). Existing installs keep working and keep updating.
* Toolbar item on the site: clicks, position and open tasks of the page you are viewing, with a link to its panel.
* Dashboard: cards that compare the last 7 and 28 days of clicks and impressions with the period before.
* Open tasks: filter by type, priority and author, search, and CSV download.
* Posts list: "Old and dropping" flag and filter for pages that lose clicks and were not updated for six months.
* Panel: weekly clicks of the page and the effect of the last content edit (needs sheet 1.77.3 or later).
* Panel: "Not in the headings" tag for queries missing from the title and H2 headings.
* Dashboard widget: authors see only their own posts; a clicks chart and bars for priorities and page trends.
* The "Show the full panel" button in the block editor sidebar now opens and scrolls to the panel even when it is hidden or collapsed.
* Each chart of the Dashboard tab has a short explanation.

= 1.6.0 =
* New Dashboard tab, opened first: key figures and charts of the whole site (daily clicks, impressions and position, pages by position, growing and dropping pages, open tasks by type and priority, top pages, clicks by content type). The daily charts need sheet version 1.77.2 or later.
* Open tasks moved to their own tab.

= 1.5.0 =
* New look for the plugin pages, like WPNoinlink: a banner with status and guide on every tab, tabs for Open tasks, Connection and About, quick links to each section, cards with icons, and a sidebar with the author card, help links and updates.

= 1.4.1 =
* Plugins page: author name is translated, and the links are GitHub, Telegram, Instagram, LinkedIn and Setup guide (Connection and About sit beside Deactivate).

= 1.4.0 =
* New About page: what Search Console Yar is, how the sheet and the plugin work together, and the author's site and social links.
* Plugin list: Connection, About, Telegram and Instagram links.

= 1.3.0 =
* Block editor sidebar: clicks, position, CTR, open tasks and what to fix, without scrolling to the panel.
* "Insert in the text": adds a suggested internal link on the anchor text in one click (block and classic editor).
* Before you publish: checks whether other pages of the site already get impressions for the focus keyword.
* Content edits of pages with data are sent to the sheet, which records them as events to measure their effect.
* Title and meta description ideas for page-one pages with a low CTR, with a button that fills Yoast SEO or Rank Math.
* Dashboard widget with dropping pages and the most valuable open tasks.
* The panel and a clicks column for categories, tags and other taxonomy archives.
* Optional weekly email to each author with their own posts that need work.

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
