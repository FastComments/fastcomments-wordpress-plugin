=== Comments by FastComments - Live, Privacy-First Comment System ===
Contributors: winrid
Tags: comments, comment form, commenting system, live comments, disqus
Requires at least: 4.6
Tested up to: 7.1.4
Stable tag: 3.20.0
Requires PHP: 5.2.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A live, fast, privacy-focused commenting system with advanced spam prevention capabilities.

FastComments prioritizes speed and user experience above all else. It doesn't spy on you or your users and has the features you care about.

== Description ==

**FastComments is the fast, privacy-first commenting system trusted by 4,100+ organizations serving over 541 million page loads per year.** Drop-in replacement for WordPress default comments, Disqus, Jetpack Comments, and wpDiscuz -- with zero ads, zero data harvesting, and load times measured in milliseconds.

= Why Site Owners Switch to FastComments =

* **No Ads, Ever** -- Unlike Disqus, FastComments never injects sponsored content or ads into your comment threads.
* **No Data Harvesting** -- Your visitors' data is never sold to third parties. Full GDPR compliance with optional EU data residency.
* **Blazing Fast** -- Comments load in milliseconds. Users report significant reductions in page weight and fewer dependencies vs. other comment systems.
* **Comments Stay In Sync** -- FastComments keeps your WordPress comment database in sync. Cancel anytime and your comments stay intact.
* **Migrate In Minutes** -- One-click import from Disqus, Hyvor, WordPress native comments, and more. Avatars and images migrate automatically.

= Live, Real-Time Commenting =

* Comments appear instantly for all viewers -- no page refresh needed
* Live moderation: approve, delete, and edit comments in real time
* Real-time reply notifications keep discussions active
* Streaming Chat mode for live events and AMAs

= Powerful Moderation & Spam Prevention =

* Automated spam detection blocks bot submissions before they appear
* Unverified/anonymous comments auto-removed after configurable period
* Full moderation dashboard with search, filter, and bulk actions
* Comment flagging and user blocking

= Built for Engagement =

* Threaded reply-to-reply conversations with unlimited nesting depth
* Upvoting and downvoting with smart duplicate prevention
* Image and GIF attachments in comments
* Full-text comment search for readers
* @mentions and reply notifications
* Commenter ranking system

= Developer & Site Admin Friendly =

* Single Sign-On (SSO) for seamless authentication with your existing users
* Works without JavaScript -- accessible commenting for all visitors
* Full REST API and webhook support
* Custom CSS and JavaScript injection for complete design control
* LearnDash LMS compatibility
* Block-based theme support (FSE)
* Password-protected post support

= Localization =

Fully localized with automatic browser locale detection. Currently available in English, French, and Spanish. Community translations welcome.

= Trusted By Many =

* 4,100+ organizations
* 1,775,632+ registered users
* 541 million+ page loads served in the past year
* 5-star rating on WordPress.org

= Pricing =

FastComments offers flexible, traffic-based pricing starting well under $5/month for most sites. No per-comment charges. No surprise fees. See full pricing at [fastcomments.com/traffic-pricing](https://fastcomments.com/traffic-pricing).

= Support =

Responsive, hands-on support from the development team. Migration assistance included. Most issues resolved within hours.

== Frequently Asked Questions ==

= Is FastComments free? =

There is no official free tier. Pricing starts well under $5/month for most sites and is based on monthly page loads, not per comment. If you run an open source project with low traffic, or are adding comments to OSS documentation, reach out after signing up and we can make exceptions.

= Can I migrate my existing WordPress comments? =

Yes. The plugin includes a one-click import that brings over all your existing comments, including nested threads, author information, and timestamps. Migration completes in under a minute for most sites. Imports from Disqus, Hyvor, and other systems are also supported, and avatars and images migrate automatically.

= Will my comments be lost if I uninstall the plugin? =

No. FastComments syncs comments back to your WordPress database, so your comments stay intact in your database whether or not the plugin is active. You can cancel at any time without losing data.

= How does FastComments compare to Akismet? =

Akismet is a spam filter that sits on top of the default WordPress comment system. FastComments replaces the entire comment system with a purpose-built platform that includes multiple layers of spam protection (AI classifiers, trust scoring, bot blocking, profanity filters), plus real-time commenting, SSO, and a full moderation dashboard. It is a complete solution, not just a filter.

= Will switching to FastComments affect my SEO? =

No. FastComments syncs comments back to your WordPress database, so search engines continue to index your comment content. Comments are also rendered in a way that is accessible to crawlers, even without JavaScript.

= Will FastComments slow down my site? =

No. The widget loads asynchronously and is served from a global CDN, so it has no measurable impact on initial page load. Users report meaningful reductions in page weight after switching from Disqus or wpDiscuz because FastComments has fewer dependencies.

= Do I need to add a cookie banner? =

No. FastComments only sets functional cookies required for login. We do not set tracking cookies or any cookies that would personally identify your visitors, so no cookie banner is required for FastComments specifically.

= Can I keep my data in the EU? =

Yes. If your account resides on eu.fastcomments.com, all of your data stays in the EU. The plugin supports switching data location during or after setup.

= Can I customize the look of the comments? =

Yes. The widget is fully customizable via the plugin's Custom CSS and Custom JavaScript settings. You can match it to your theme's typography, spacing, and color palette.

= What about my users who already have accounts on my site? =

FastComments supports Single Sign-On (SSO), so your existing logged-in users do not need to register a second time. Roles like Admin and Moderator are preserved on their comments.

= Does FastComments work with WordPress Multisite? =

Yes. Each site of a network is connected separately by its own administrator and needs its own FastComments account, because comment threads are tied to a site's posts.

= Can I cancel at any time? =

Yes. You can cancel without any intervention from customer support. Your comments stay synced in your WordPress database, so nothing is lost on cancellation.

= What happens on a staging copy of my site? =

A copy of your database carries your FastComments connection with it. The plugin notices that the copy runs at a different address, stops syncing comments and users from it, and shows a notice asking what the site is. Choose "This is a copy" to keep sync off and make comments read-only there, "The site moved" if this address replaces the old one, or "This is a new site" to disconnect it and set it up separately. Hosts and developers can also set `define('FASTCOMMENTS_SAFE_MODE', true);` in wp-config.php to keep a site paused, or `false` to turn the check off.

== Screenshots ==

1. Beautiful threaded conversations with votes, avatars, and badges
2. Dark mode support built in
3. Deeply threaded discussions
4. @Mentions with autocomplete
5. Powerful moderation dashboard
6. Simple WordPress admin panel

== Changelog ==

= 3.20.0 =
* Staging and development copies: a copy of your site no longer syncs comments or users with your FastComments account. When the plugin finds itself at a different address than the one it was connected at, it pauses sync and asks an administrator whether the site is a copy, has moved, or is a new site.
* Moving your site to a new address is now confirmed with "The site moved" on the FastComments page, instead of being picked up automatically. Comments keep working in the meantime.
* Multisite: site administrators can now complete setup on their own site, sites nobody has set up no longer contact FastComments, and network deactivation, uninstall and site deletion clean up every site.
* Uninstalling now removes the plugin's own tables. Your comments stay in WordPress.
* Setup, sync and SSO settings now require the manage_options capability. Moderators keep access to the FastComments dashboard links.

= 3.19.11 =
* FastComments support can now move a site to its own account without reinstalling the plugin: the plugin picks up the new account on its next sync and sends its comments there.

= 3.19.10 =
* The comment widget script now loads deferred in the footer, so it no longer holds up page rendering, most noticeably on block themes.

= 3.19.9 =
* The Recent Comments, Recent Discussions and Top Pages sidebar widgets now load asynchronously, keep working with caching and script optimization plugins, and update live in the Customizer.
* The comment count script now works with script optimization plugins that move or defer inline scripts.
* Follows the WordPress VIP coding standards: output escaping, and errors go to the FastComments log instead of the PHP error log.

= 3.19.8 =
* The plugin now tells FastComments when your site's address changes, for example after moving from a staging host to your live domain, so comments keep syncing to WordPress.

= 3.19.7 =
* Users are now kept in sync on their own. When a user is added or edited in WordPress (name, email, role or avatar), the change is sent to FastComments right away, so the user sync only has to run once.

= 3.19.6 =
* WordPress users are now opted in to email notifications for pages they subscribe to, on login and when users are synced.

= 3.19.5 =
* New "Sync Users" section on the SSO settings page. It creates a FastComments account for each of your WordPress users.
* After you enable SSO, the plugin now offers to sync your existing users.

= 3.19.4 =
* The initial upload of your existing comments to FastComments now completes on its own after you leave the plugin's setup page. On sites with many comments it could previously stop partway through until the next scheduled sync.
* The "Upload Comments to FastComments" dialog now reports when an upload fails instead of showing the sync as complete.

= 3.19.3 =
* New "Sync Interval" option under Advanced Settings controls how often comments are pulled from FastComments into WordPress (every 5 minutes, 15 minutes, hour, or 24 hours; default 24 hours).
* Plugin updates no longer delay the next scheduled sync by 24 hours.
* Deactivating the plugin now removes the scheduled sync event.

= 3.19.2 =
* Fixed a fatal error while uninstalling a partially-installed plugin folder (missing core files), which could leave the plugin stuck and impossible to delete or reinstall. Uninstall now removes plugin data and completes even when core files are absent.

= 3.19.1 =
* Render comments in an amp-iframe on AMP pages (e.g. with the AMP or Newspack plugins), where custom JavaScript is stripped.
* Fixed a PHP warning ("Undefined variable $post") when the comments widget renders via the block editor's comments block.

= 3.19.0 =
* Adds new widgets available in block editor.
* Adds in-admin feedback prompt to ask long-time users to share their experience on WordPress.org.
* Plugin name, banner, and tag updates.

= 3.18.0 =
* Improved sync reliability: "Download FC to WP" now sends WP IDs back to FastComments, eliminating slow table scans on future syncs.
* Fixed duplicate comments when re-syncing after plugin reinstall.
* Sync mapping failures are now queued and automatically retried on the next cron tick.
* Improved error logging for failed comment inserts during sync.

= 3.17.0 =
* Admin theme update.
* Admin notice prompting setup completion now appears on all WP admin pages until setup is done.

= 3.16.2 =
* Improved initial sync reliability
* Further improvements to prevent bots from submitting spam around the plugin, but in a way that interferes with other themes/plugins less.

= 3.16.1 =
* Prevent bots from submitting spam directly to the WP endpoint when the plugin is installed

= 3.16.0 =
* Improved compatibility with some other plugins like LearnDash LMS.
* Adds some flexibility around SSO Setup.

= 3.15.0 =
* Support for the Streaming Chat widget. You can change widgets under Advanced Settings.

= 3.14.0 =
* Support for newer block-based themes.

= 3.13.0 =
* Comment section now respects post password protection requirements (it will not show).

= 3.12.7 =
* WordPress 6.0.4

= 3.12.6 =
* Compatibility improvements for some themes that might move the FastComments javascript around on the page.

= 3.12.5 =
* Performance improvements for the initial sync.

= 3.12.4 =
* Fixing Malformed SSO message shown when SSO is enabled and nobody is logged in. The "login to comment" option is now shown as expected.

= 3.12.3 =
* Decreasing time to wait in some cases after setup complete.

= 3.12.2 =
* Bugfixes on initial sync after changing data location.

= 3.12.1 =
* Improved support for keeping your data in the EU.

= 3.12.0 =
* Support for keeping your data in the EU.

= 3.11.1 =
* WordPress 6

= 3.11.0 =
* Option to opt out of initial sync during setup.
* Ability to perform full sync manually at any time.
* Sync improvements (no longer misses first comment in database...).

= 3.10.5 =
* Improvements to the chunk splitting algorithm for initial setup. No longer gets stuck on sites with very large number of large comments.

= 3.10.4 =
* Support for syncing all of your Comment data from FastComments back to WordPress has been added.

= 3.10.3 =
* Comment count accuracy has been improved.

= 3.10.2 =
* Friendly setup note.

= 3.10.1 =
* JavaScript is no longer required to leave or view comments.

= 3.9.10 =
* When using SSO, Admins and Moderators now have the appropriate tags shown on with comments. Additionally, configuration has been added for the FastComments log level.

= 3.9.9 =
* Sync now supports sites more comments for a more reliable migration. They do not have to fit in memory during sync.

= 3.9.8 =
* Improved support for re-running the sync multiple times without creating duplicate data.

= 3.9.7 =
* Dynamically adjust request size on initial sync to ensure all comments are migrated while still keeping the initial sync fast.

= 3.9.6 =
* Improved accuracy on initial sync with parent/child comments.

= 3.9.5 =
* Improved comment date accuracy on reverse sync + switching to WordPress built in mechanisms for HTTP requests.

= 3.9.4 =
* Support for custom integrations to pass custom values for "comment thread ids" while retaining the WordPress Post and User IDs on sync.

= 3.9.3 =
* Stability improvements and sync-related bugfixes.

= 3.9.2 =
* Stability improvements and sync-related bugfixes. Initial setup made more intuitive in some areas.

= 3.9.1 =
* Initial sync has been sped up and some bugs fixed.

= 3.9 =
* Sync of comments from WordPress to FastComments when there are many comments improved.

= 3.8 =
* Improvements for when upgrading from 2.1.

= 3.7 =
* Improvements for when upgrading from 2.1.

= 3.6 =
* Tested with WordPress 5.8.

= 3.5 =
* When upgrading from 2.1, ensure user goes through setup process properly, but allow comments to still load.

= 3.4 =
* Improves the process of upgrading from 2.1.

= 3.3 =
* Fixes an issue causing some sites to not load.

= 3.2 =
* Sync related improvements (don't try to sync when no token set).

= 3.1 =
* Improvements to how the plugin syncs with the FastComments backend. Improved support for our customers with strict firewalls and DDOS protection.

= 2.1 =
* Latest version of FastComments. A completely new look!

= 1.9 =
* WordPress 5.7

= 1.8 =
* Support for async-javascript like plugins.

= 1.7 =
* Updated branding.

= 1.6 =
* Enabling reply notifications for SSO users.

= 1.5 =
* Improved compatibility with other plugins

= 1.4 =
* Support (Diagnostic) Improvements

= 1.3 =
* Sync Improvements
    - Deletes from the FastComments moderation page put WordPress comments in the trash.
* Tested with latest WP Version (5.5)

= 1.2 =
* Sync Improvements

= 1.1 =
* SSO Support!
* Admin area bug fixes/improvements
* Sync fixes

= 1.0 =
* Initial release! Full, fast syncing support with good user experience. Hello world!
