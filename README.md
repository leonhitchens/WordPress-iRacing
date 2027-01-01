# Racing Stats for iRacing — WordPress Plugin

A WordPress plugin that displays racing statistics on any page or post using a Gutenberg block or shortcode. Built by **Leon Hitchens** using data from the [Garage61 API](https://garage61.net).

The public dashboard is designed to sit inside a normal WordPress theme: it inherits the theme font, scopes its CSS, and stays readable if Garage61 is slow or down.

This plugin is independent and is not affiliated with or endorsed by iRacing.com Motorsport Simulations, LLC or Garage 61.

---

## Features

- **Driver header** — name, iRating, and a license card for each racing category
- **Stat cards** — starts, laps, time on track, clean-lap rate, practice vs racing time, and active days
- **Rating trends** — inline SVG charts for iRating and safety rating (no Chart.js)
- **Last 30 days** — daily time-on-track bars
- **Breakdowns** — tracks, cars, and series with share bars
- **Recent races** — from Garage61 events, with laps and car when available
- **Best laps, cleanest tracks, recent tracks and cars**
- **Two display methods** — Gutenberg block or `[racing_stats_for_iracing]` shortcode (`[iracing_stats]` still works)
- **Caching** — WordPress transients, last-good fallback, and no remote calls on a warm page load
- **Loading and empty states** — the page never fatals or dumps an API error to visitors

---

## Requirements

- WordPress 5.8 or later
- PHP 8.0 or later
- A [Garage61](https://garage61.net) account with a Personal Access Token
- Your driver ID

---

## Installation

1. Upload the zip from **Plugins → Add New → Upload Plugin**, or copy the `racing-stats-for-iracing` folder to `/wp-content/plugins/`.
2. Activate **Racing Stats for iRacing**.
3. Go to **Settings → Racing Stats** and enter your credentials if they are not already saved.

If you previously ran the GitHub plugin from the `iracing-racing-stats` folder, deactivate that plugin and activate this one. Saved tokens, driver ID, cache TTL, the `[iracing_stats]` shortcode, and the previous dashboard block keep working.

---

## Configuration

| Setting | Description |
|---|---|
| **Garage61 API Key** | Personal Access Token. Leave the field blank to keep the saved token. |
| **Driver ID** | Driver ID. Used as a cache key. |
| **Cache Duration** | 1–1440 minutes, default 60. |

Garage61 is contacted only after both the token and driver ID are saved.

After upgrading, use **Clear Cache** once so the dashboard rebuilds.

---

## Usage

### Gutenberg Block

Search for **"Racing Dashboard"**.

### Shortcode

```
[racing_stats_for_iracing]
```

The previous shortcode still works:

```
[iracing_stats]
```

Optional driver override (cache key only; Garage61 still uses the saved token):

```
[iracing_stats driver_id="123456"]
```

---

## How It Works

The plugin talks to Garage61 with `Authorization: Bearer <token>`.

| Endpoint | Data |
|---|---|
| `/me/accounts?ratingHistory=true` | Name, licenses, iRating, rating history (`at` timestamps) |
| `/me/statistics` | Per day / car / track / session totals |
| `/cars`, `/tracks` | ID → name maps, cached for a day |
| `/events` | Recent events, filtered to races |
| `/laps` | Race laps for personal-best times (`drivers=me`, `sessionTypes=3`) |

A warm cache is rendered on the server. A cold cache shows a loading state and fetches `/wp-json/racing-stats-for-iracing/v1/dashboard` in the browser so the page HTML is not blocked on Garage61. If a refresh fails, the last good payload is shown.

The public REST route never returns the API token.

---

## File Structure

```
racing-stats-for-iracing/
├── racing-stats-for-iracing.php
├── readme.txt
├── uninstall.php
├── includes/
│   ├── class-options.php
│   ├── class-garage61-api.php
│   ├── class-renderer.php
│   ├── class-rest.php
│   ├── class-fixtures.php
│   ├── class-settings-page.php
│   └── class-shortcode.php
├── templates/dashboard.php
├── blocks/racing-dashboard/
└── assets/
    ├── css/racing-stats.css
    └── js/racing-stats.js
```

Build an uploadable zip:

```
./scripts/build-zip.sh
```

The zip contains a top-level `racing-stats-for-iracing/` folder.

---

## WordPress.org

The directory slug is `racing-stats-for-iracing`. After WordPress.org approves the plugin and creates the SVN repository:

1. Add `SVN_USERNAME` and `SVN_PASSWORD` as GitHub repository secrets.
2. Tag a release without a `v` prefix, for example `3.1.0`. The deploy workflow pushes that tag to WordPress.org.
3. Pushes to `main` run the assets workflow, which updates the directory readme, screenshots, banners, and icons from `.wordpress-org/`.

Banner, icon, and screenshot images still need to be added to `.wordpress-org/`. See the notes in that folder.

---

## Security

- The API key is stored in options and is not printed in front-end HTML or REST responses.
- The settings field does not echo the saved token back into the page.
- Cache clearing requires `manage_options` and a nonce.
- Output is escaped. Uninstall deletes options and plugin transients.

---

## Changelog

See [racing-stats-for-iracing/readme.txt](racing-stats-for-iracing/readme.txt).

---

## Credits

Built by **Leon Hitchens**.

Data provided by the [Garage61 API](https://garage61.net). See the [Garage61 developer documentation](https://garage61.net/developer/endpoints), [Terms of Service](https://garage61.net/docs/terms-of-service), and [Privacy Policy](https://garage61.net/docs/privacy).

---

## License

GPL-2.0-or-later — see [https://www.gnu.org/licenses/gpl-2.0.html](https://www.gnu.org/licenses/gpl-2.0.html)
