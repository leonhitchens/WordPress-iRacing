=== Racing Stats for iRacing ===
Contributors: leonhitchens
Tags: racing, stats, dashboard, motorsport, sim racing
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 3.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show a driver's racing stats on any page with a block or shortcode, using your own Garage61 token.

== Description ==

Racing Stats for iRacing displays a driver's racing statistics on a WordPress page or post. After you save a Garage61 Personal Access Token and driver ID, the plugin can show:

* Driver name, iRating, and license cards
* Starts, laps, time on track, clean-lap rate, practice time, racing time, and active days
* iRating and safety-rating trend charts
* Time on track over the last 30 days
* Track, car, and series breakdowns
* Recent races, best laps, cleanest tracks, and recent tracks and cars

Add the Racing Dashboard block, or use the `[racing_stats_for_iracing]` shortcode. The previous `[iracing_stats]` shortcode still works.

The dashboard inherits the theme font, scopes its CSS, and keeps a cached copy so a slow or unavailable Garage61 response does not break the page.

This plugin is an independent project. It is not affiliated with or endorsed by iRacing.com Motorsport Simulations, LLC or Garage 61.

= External services =

This plugin connects to the Garage61 API at `https://garage61.net/api/v1` to load the site owner's racing statistics.

Garage61 is contacted only after an administrator saves a Personal Access Token and driver ID under Settings → Racing Stats. The plugin does not contact Garage61 on install, and it does not contact Garage61 for visitors when those settings are empty.

When a dashboard needs fresh data, the plugin sends:

* The saved Garage61 Personal Access Token, in the `Authorization: Bearer` header
* Query parameters required by the endpoint, such as `ratingHistory=true`, `platform=iracing`, `drivers=me`, and `sessionTypes=3`
* A User-Agent that includes the plugin version and the site URL

The plugin requests:

* `/me/accounts` for the driver name, licenses, iRating, and rating history
* `/me/statistics` for laps, time on track, and per-car or per-track totals
* `/cars` and `/tracks` for ID-to-name maps
* `/events` for recent events
* `/laps` for race laps used to find personal-best times

Responses are cached in WordPress transients. A warm cache is rendered on the server and does not call Garage61. The API token is never printed in page HTML or REST responses.

Garage61 is operated by Rocketeer Comm. Use of the service is covered by:

* [Garage61 Terms of Service](https://garage61.net/docs/terms-of-service)
* [Garage61 Privacy Policy](https://garage61.net/docs/privacy)
* [Garage61 developer documentation](https://garage61.net/developer/endpoints)

== Installation ==

1. Upload the plugin zip from Plugins → Add New → Upload Plugin, or copy the `racing-stats-for-iracing` folder to `/wp-content/plugins/`.
2. Activate Racing Stats for iRacing.
3. Go to Settings → Racing Stats and save your Garage61 Personal Access Token and driver ID.
4. Add the Racing Dashboard block to a page, or insert `[racing_stats_for_iracing]`.

If you previously used the GitHub plugin named iRacing Racing Stats, deactivate that plugin, activate this one, and confirm the saved token and driver ID are still present. The old shortcode and block keep working.

== Frequently Asked Questions ==

= Do I need a Garage61 account? =

Yes. Create a Personal Access Token at garage61.net, then save it with your driver ID in Settings → Racing Stats.

= Does the plugin contact Garage61 before I save credentials? =

No. Remote requests start only after a token and driver ID are saved.

= Will my existing shortcode keep working? =

Yes. `[iracing_stats]` still renders the dashboard. New pages can use `[racing_stats_for_iracing]`.

= Where is the API token stored? =

In the WordPress database. The settings field does not echo the saved token back into the page, and the public dashboard never prints it.

== Screenshots ==

1. Driver header, license cards, and career totals.
2. iRating and safety-rating charts with the last 30 days on track.
3. Track, car, and series breakdowns.
4. Recent races and supporting tables.
5. Settings screen for the Garage61 token, driver ID, and cache.

== Changelog ==

= 3.1.0 =
* Prepared the plugin for the WordPress.org directory.
* Renamed the plugin to Racing Stats for iRacing, with a matching slug and text domain.
* Added a readme with an External services disclosure for the Garage61 API.
* Contact Garage61 only after an administrator saves a token and driver ID.
* Prefixed functions, classes, options, and transients.
* Migrated settings saved by the previous plugin, and kept the old shortcode and block working.
* Tightened sanitization, escaping, capability checks, and uninstall cleanup.

= 3.0.1 =
* License cards sit in two balanced full-width rows, including the common 5-license layout.
* Cleanest tracks, recent tracks, and recent cars use a consistent table grid.
* Dates display in the site timezone and stay on one line.

== Upgrade Notice ==

= 3.1.0 =
Directory-ready release. Existing Garage61 credentials, the `[iracing_stats]` shortcode, and the previous dashboard block keep working.
