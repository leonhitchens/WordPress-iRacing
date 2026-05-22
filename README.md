# iRacing Racing Stats — WordPress Plugin

A WordPress plugin that displays your iRacing driver statistics on any page or post using a Gutenberg block or shortcode. Built by **Leon Hitchens** using data from the [Garage61 API](https://garage61.net).

---

## Overview

This plugin connects to the Garage61 API to pull live iRacing data and render a full stats dashboard on your WordPress site. It shows your driver profile, career statistics, recent race results, track and car breakdowns, personal best lap times, and an interactive iRating history chart.

---

## Features

- **Driver Profile** — Display name, all license class badges (color-coded per iRacing category), iRating badge, and safety rating
- **Career Stats** — Starts, total laps, and time on track. Conditionally shows wins, win %, top-5 finishes, total incidents, and incidents-per-race when the API provides those fields
- **iRating Chart** — Interactive Chart.js line chart showing your iRating history, anchored to today on the right edge
- **Top Tracks** — Your five most-driven tracks by total time on track
- **Cleanest Laps** — Your five tracks with the highest clean-lap percentage (min. 10 laps)
- **Recent Tracks** — The six tracks you've driven most recently, in a clean date/laps table
- **Fastest Laps by Track** — Your personal best lap time at each track with the car used (M:SS.mmm format)
- **Fastest Laps by Car** — Your personal best lap time in each car with the track it was set at
- **Recent Cars** — The six cars you've used most recently, in a clean date/laps table
- **Recent Races** — Scrollable table of your last 10 races with date, series, track, start/finish position, and iRating delta (green for gains, red for losses). Conditionally adds Car and Incidents columns when the API returns those fields
- **Two Display Methods** — Gutenberg block or `[iracing_stats]` shortcode
- **Caching** — WordPress transient caching with configurable TTL (default 60 minutes)
- **Dark Theme UI** — Responsive, dark-themed dashboard with fluid typography

---

## Requirements

- WordPress 5.8 or later
- PHP 8.0 or later
- A [Garage61](https://garage61.net) account with a Personal Access Token
- Your iRacing Driver ID

---

## Installation

1. Upload the `iracing-racing-stats` folder to your `/wp-content/plugins/` directory.
2. Activate the plugin from the **Plugins** screen in WordPress admin.
3. Go to **Settings → iRacing Stats** and enter your credentials.

---

## Configuration

Navigate to **Settings → iRacing Stats** in the WordPress admin panel.

| Setting | Description |
|---|---|
| **Garage61 API Key** | Your Personal Access Token from garage61.net |
| **Driver ID** | Your iRacing Driver ID |
| **Cache Duration** | How long to cache API responses (1–1440 minutes, default 60) |

The settings page also includes a **Clear Cache** button to manually flush cached data. After updating the plugin it is recommended to clear the cache so fresh API data is processed through the latest normalization code.

---

## Usage

### Gutenberg Block

In the WordPress block editor, search for **"iRacing Racing Dashboard"** and insert it anywhere on a page or post.

### Shortcode

Add `[iracing_stats]` to any page, post, or widget area.

To display stats for a different driver, pass a `driver_id` attribute:

```
[iracing_stats driver_id="123456"]
```

---

## How It Works

The plugin uses the **Garage61 API** as the data source for iRacing statistics. Garage61 provides a developer API that exposes iRacing member data including driver profiles, career stats, season data, and race history.

API responses are cached using WordPress transients to avoid excessive API calls on each page load. The cache is automatically cleared whenever you save new settings.

### Data Fetched

| Endpoint | Data |
|---|---|
| `/me/accounts` | Driver name, license class, iRating, safety rating, iRating history |
| `/me/statistics` | Career totals, per-track/car breakdowns (laps, time, incidents, fastest laps) |
| `/cars` | Car ID → name lookup table |
| `/tracks` | Track ID → name lookup table |
| `/laps` | Last 10 race results with positions, iRating change, car, and incidents |

---

## Dashboard Sections

### Driver Header
Shows the driver's display name, all license class badges (one per iRacing category — Road, Oval, Dirt Road, Dirt Oval — each color-coded to its class letter), and the overall iRating badge.

### Career Stat Cards
Always shown: **Starts**, **Laps**, **Time on Track**.
Shown when the API provides the data: **Wins**, **Win %**, **Top 5s**, **Incidents**, **Inc / Race**.

### iRating History Chart
Renders iRating history as an interactive line chart. The right edge is always anchored to today so the timeline is consistent regardless of how recently you last raced. Hover to see individual data point values.

### Track & Car Tables
All table sections only render when data is available:

| Section | Sorted by | Columns |
|---|---|---|
| Top Tracks | Most time on track | Track, Time on Track, Laps |
| Cleanest Laps | Highest clean-lap % (≥10 laps) | Track, Clean %, Laps |
| Recent Tracks | Most recently driven | Track, Last Driven, Laps |
| Fastest Laps by Track | Fastest personal best | Track, Best Lap, Car |
| Fastest Laps by Car | Fastest personal best | Car, Best Lap, Track |
| Recent Cars | Most recently used | Car, Last Used, Laps |

### Recent Races
Last 10 race results. Always shows: Date, Series, Track, Start, Finish, iRating change.
Adds **Car** and **Inc** columns automatically when the `/laps` endpoint returns those fields.

---

## File Structure

```
iracing-racing-stats/
├── iracing-racing-stats.php          # Plugin entry point and hooks
├── includes/
│   ├── class-garage61-api.php        # Garage61 API client with caching
│   ├── class-settings-page.php       # Admin settings page
│   └── class-shortcode.php           # [iracing_stats] shortcode handler
├── templates/
│   └── dashboard.php                 # HTML/PHP dashboard template
├── blocks/
│   └── racing-dashboard/
│       ├── block.json                # Gutenberg block metadata
│       ├── index.js                  # Block editor registration
│       └── editor.css                # Editor placeholder styling
└── assets/
    ├── css/
    │   └── racing-stats.css          # Frontend dashboard styles
    └── js/
        └── racing-chart.js           # Chart.js iRating chart integration
```

---

## Security

- The API key is stored in the WordPress database and never exposed in front-end output.
- API errors and credential warnings are only shown to logged-in administrators.
- All output is sanitized and escaped using WordPress core functions.
- Cache clearing uses nonce verification to prevent CSRF.

---

## Changelog

### 2.0
- **Fixed iRating chart bunching** — The chart was rendering all data points on the left edge. Root cause: the Garage61 API returns millisecond Unix timestamps; the plugin was treating them as seconds, pushing all dates to year ~57,000, which Luxon can't parse. Date normalization now correctly detects and converts millisecond timestamps. Compact `YYYYMMDD` strings are also handled.
- **Chart anchored to today** — The x-axis right edge is always set to today's date, giving a consistent timeline regardless of how recently the driver last raced.
- **Multi-category license badges** — All iRacing license categories (Road, Oval, Dirt Road, Dirt Oval) now display as separate color-coded badges under the driver name. Previously only the first category was reliably captured.
- **Hardened license class parsing** — Type detection now catches `license`-prefixed API fields in addition to `safety` and `sr`. Display string parsing is case-insensitive. Verbose class names (`Rookie`, `Pro`, `WorldChampionship`) map correctly to their iRacing letter codes. Additional fallback field names (`ratingDisplay`, `displayAs`, `licenseClass`) are checked.

### 1.15
- Added **Recent Tracks** table (most recently driven tracks with last-driven date and laps)
- Added **Fastest Laps by Track** table (personal best lap time per track, M:SS.mmm format, with car used)
- Added **Fastest Laps by Car** table (personal best lap time per car, with track where it was set)
- iRating history chart now shows the **last 3 months** only, so the line fills the full chart width
- Recent Tracks and Recent Cars now use a clean **table layout** instead of card grids
- Career stat cards conditionally show **Wins**, **Win %**, **Top 5s**, **Incidents**, and **Inc / Race** when the API returns those fields
- Recent Races table conditionally adds **Car** and **Incidents** columns when available

### 1.0.0
- Initial release

---

## Credits

Built by **Leon Hitchens**.

Data provided by the [Garage61 API](https://garage61.net). Garage61 offers a developer API for accessing iRacing statistics — refer to the [Garage61 developer documentation](https://garage61.net/developer/endpoints) for endpoint references and authentication details used to build this plugin.

iRating chart rendered using [Chart.js v4](https://www.chartjs.org/).

---

## License

GPL-2.0-or-later — see [https://www.gnu.org/licenses/gpl-2.0.html](https://www.gnu.org/licenses/gpl-2.0.html)
