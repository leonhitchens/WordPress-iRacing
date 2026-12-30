# iRacing Racing Stats — WordPress Plugin

A WordPress plugin that displays iRacing driver statistics on any page or post using a Gutenberg block or shortcode. Built by **Leon Hitchens** using data from the [Garage61 API](https://garage61.net).

The public dashboard is designed to sit inside a normal WordPress theme: it inherits the theme font, scopes its CSS, and stays readable if Garage61 is slow or down.

---

## Features

- **Driver header** — name, iRating, and a license card for each iRacing category
- **Stat cards** — starts, laps, time on track, clean-lap rate, practice vs racing time, and active days
- **Rating trends** — inline SVG charts for iRating and safety rating (no Chart.js)
- **Last 30 days** — daily time-on-track bars
- **Breakdowns** — tracks, cars, and series with share bars
- **Recent races** — from Garage61 events, with laps and car when available
- **Best laps, cleanest tracks, recent tracks and cars**
- **Two display methods** — Gutenberg block or `[iracing_stats]` shortcode
- **Caching** — WordPress transients, last-good fallback, and no remote calls on a warm page load
- **Loading and empty states** — the page never fatals or dumps an API error to visitors

---

## Requirements

- WordPress 5.8 or later
- PHP 8.0 or later
- A [Garage61](https://garage61.net) account with a Personal Access Token
- Your iRacing Driver ID

---

## Installation

1. Upload the zip from **Plugins → Add New → Upload Plugin**, or copy the `iracing-racing-stats` folder to `/wp-content/plugins/`.
2. Activate **iRacing Racing Stats**.
3. Go to **Settings → iRacing Stats** and enter your credentials if they are not already saved.

Existing tokens, Driver ID, cache TTL, shortcode, and block keep working after upgrade.

---

## Configuration

| Setting | Description |
|---|---|
| **Garage61 API Key** | Personal Access Token. Leave the field blank to keep the saved token. |
| **Driver ID** | iRacing Driver ID. Used as a cache key. |
| **Cache Duration** | 1–1440 minutes, default 60. |

After upgrading, use **Clear Cache** once so the new dashboard rebuilds.

---

## Usage

### Gutenberg Block

Search for **"iRacing Racing Dashboard"**.

### Shortcode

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
| `/events` | Recent iRacing events, filtered to races |
| `/laps` | Race laps for personal-best times (`drivers=me`, `sessionTypes=3`) |

A warm cache is rendered on the server. A cold cache shows a loading state and fetches `/wp-json/iracing-stats/v1/dashboard` in the browser so the page HTML is not blocked on Garage61. If a refresh fails, the last good payload is shown.

The public REST route never returns the API token.

---

## File Structure

```
iracing-racing-stats/
├── iracing-racing-stats.php
├── uninstall.php
├── includes/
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

The zip contains a top-level `iracing-racing-stats/` folder so WordPress upgrades the existing plugin in place.

---

## Security

- The API key is stored in options and is not printed in front-end HTML or REST responses.
- The settings field does not echo the saved token back into the page.
- Cache clearing requires `manage_options` and a nonce.
- Output is escaped. Uninstall deletes options and plugin transients.

---

## Changelog

### 3.0.1
- License cards now sit in two balanced full-width rows, including the common 5-license layout.
- Cleanest tracks, recent tracks, and recent cars use a consistent table grid. A lone card goes full width.
- Dates display as `Jun 1, 2026` in the site timezone and stay on one line.
- Empty series cells show a muted `Practice`, `Hosted`, or `Not listed` label.
- Warm cache pages load minified CSS only. The tiny refresh script loads only when a fetch is needed.
- Charts keep explicit sizes and lazy rendering below the fold.

### 3.0.0
- Redesigned the dashboard to sit on a light theme: inherited fonts, scoped CSS, license cards, stat cards, and share bars.
- Added iRating and safety-rating trend charts as inline SVG, plus a 30-day activity chart.
- Fixed Garage61 history parsing (`at` instead of `date`) so rating charts actually appear.
- Fixed `/laps` query parameters (`drivers`, `sessionTypes=3`) and switched recent races to `/events`.
- Personal-best laps now come from race laps, because `/me/statistics` does not include lap times.
- Warm cache renders immediately. Cold cache loads asynchronously. Failures fall back to the last good data.
- Removed Chart.js, Luxon, and the Luxon adapter from the front end.
- Hardened settings (token is no longer echoed), REST refresh, uninstall cleanup, empty/loading states, and mobile tables.
- Existing shortcode, block, options, and credentials are unchanged.

### 2.1
- Cache-bust and license badge fixes from the 2.0 line.

### 2.0
- iRating chart date handling, chart anchored to today, multi-category license badges.

### 1.15
- Recent tracks, fastest laps, last-three-months chart window, extra career cards.

### 1.0.0
- Initial release.

---

## Credits

Built by **Leon Hitchens**.

Data provided by the [Garage61 API](https://garage61.net). See the [Garage61 developer documentation](https://garage61.net/developer/endpoints).

---

## License

GPL-2.0-or-later — see [https://www.gnu.org/licenses/gpl-2.0.html](https://www.gnu.org/licenses/gpl-2.0.html)
