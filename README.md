# SitePulse — See What's Powering (or Slowing) Your Site

[![WordPress compatibility](https://plugintests.com/plugins/wporg/sitepulse/wp-badge.svg)](https://plugintests.com/plugins/wporg/sitepulse/latest)
[![PHP compatibility](https://plugintests.com/plugins/wporg/sitepulse/php-badge.svg)](https://plugintests.com/plugins/wporg/sitepulse/latest)
[![Plugin version](https://img.shields.io/wordpress/plugin/v/sitepulse?label=version&logo=wordpress&logoColor=white)](https://wordpress.org/plugins/sitepulse/)
[![Downloads](https://img.shields.io/wordpress/plugin/dt/sitepulse?label=downloads)](https://wordpress.org/plugins/sitepulse/advanced/)
[![Active installs](https://img.shields.io/wordpress/plugin/installs/sitepulse?label=active%20installs)](https://wordpress.org/plugins/sitepulse/advanced/)
[![License: GPL-2.0+](https://img.shields.io/badge/license-GPL--2.0%2B-green.svg)](LICENSE)

Find the plugin, hook, or external request slowing WordPress — and see the next place to investigate.

## Welcome to the SitePulse GitHub repository

While the [plugin documentation](https://wordpress.org/plugins/sitepulse/) and [support forums](https://wordpress.org/support/plugin/sitepulse/) live on WordPress.org, here you can browse the source of the project, find and discuss open issues, and even [contribute yourself](#contributing).

SitePulse helps you **stop guessing why WordPress feels slow**. It monitors activity inside your own WordPress installation, highlights the slowest plugins and hooks, and reveals delayed external requests such as payment, email, analytics, and licensing calls.

Activate it, visit a few pages as you normally would, then open **SitePulse → Dashboard** — the *Recommended next step* card points you to the most useful finding first.

> **🎮 Try it instantly in WordPress Playground** — [launch the demo](https://playground.wordpress.net/?plugin=sitepulse&login=yes&url=/wp-admin/admin.php?page=wpsp_sitepulse): a temporary WordPress environment in your browser with SitePulse pre-installed. No account or installation required.

## Screenshots

| Dashboard | Performance Overview | Onboarding Wizard |
| --- | :---: | :---: |
| ![Real-time Admin Dashboard](https://ps.w.org/sitepulse/assets/screenshot-1.png) | ![Performance Overview](https://ps.w.org/sitepulse/assets/screenshot-2.png) | ![Interactive Setup Wizard](https://ps.w.org/sitepulse/assets/screenshot-5.png) |

More views — including Plugin Activity, settings, and Page Analysis — are available in the [PluginTests report](https://plugintests.com/plugins/wporg/sitepulse/latest) and on [WordPress.org](https://wordpress.org/plugins/sitepulse/#screenshots).

## Key Features

### Performance Profiling

* **Hook-level timing** — measured execution time for every WordPress hook and callback.
* **Slow plugin profiler** — see which plugins are bottlenecks and how much time they consume.
* **Per-page tracking** — detailed load-time breakdowns for individual pages and posts.
* **Performance rankings** — sort plugins and hooks by execution time to focus on what matters.

### External Request Monitoring

* Records slow outbound HTTP/cURL calls — payments, email, analytics, licensing — with response times.
* Flags slow third-party services and shows exactly which endpoints are slow, including HTTP status codes.
* Configurable slow-request threshold.

### Site Health & Stability

* **Automatic fatal-error detection** with an email to the address you set, at most once an hour.
* A log of PHP fatal errors and warnings with automatic cleanup. WordPress's recovery mode keeps working.
* Cron job management plus a non-blocking fallback runner for stale tasks.
* Per-plugin memory usage tracking.

### Smart Experience

* **Page Analysis** — paste any address (product, post, archive, shop, search) or click *Analyze this page* in the toolbar to see which plugins, theme code and external requests slow that page, with plain-English findings.
* **One guided dashboard** — a health score, a getting-started checklist and plain-English tips, in light or dark (saved per user), with hook-level detail under *Plugin Activity*.
* **2-step onboarding wizard** that ends with a real check-up of your homepage.
* **Admin bar widget** for quick metrics, page analysis and pausing monitoring from anywhere.
* **Google PageSpeed Insights & AI diagnostics** as cloud features: on by default, and you can turn them off.

## Measured Footprint

Independently verified by [PluginTests.com](https://plugintests.com/plugins/wporg/sitepulse/latest) on WordPress 7.0.2 / PHP 8.1.12. This run is from an earlier SitePulse release.

| Metric | Result |
| --- | --- |
| PHP errors, warnings, notices | None ✅ |
| JavaScript exceptions | None ✅ |
| Average memory increase | ~1.0 MB |
| Average page-load impact | +0.058 s |

Every tracker is optional and can be toggled off at any time from the dashboard.

## Installation

### Option 1 — WordPress Playground (no install)

Open the demo blueprint in your browser: [Launch SitePulse Demo](https://playground.wordpress.net/?plugin=sitepulse&login=yes&url=/wp-admin/admin.php?page=wpsp_sitepulse)

### Option 2 — Standard install

1. Install directly from **Plugins → Add New** in wp-admin, or upload the `sitepulse` folder to `/wp-content/plugins/`.
2. Activate **SitePulse** from the Plugins screen.
3. The setup wizard launches automatically — open **SitePulse → Dashboard** when you're done.
4. *(Optional)* Configure scheduled checks via WP-Cron or your hosting panel's cron jobs.

## Configuration

Fine-tune SitePulse with constants in `wp-config.php`:

```php
/** Verbose SitePulse debugging (off by default) */
define( 'SITEPULSE_DEBUG', false );

/** Aggressive tracking mode for load testing (off by default) */
define( 'SITEPULSE_STRESS_MODE', false );

/** Slow HTTP request threshold, in seconds (default: 1) */
define( 'WPSLOWHTTP_THRESHOLD', 1.5 );
```

| Constant | Type | Default | Purpose |
| --- | --- | --- | --- |
| `SITEPULSE_DEBUG` | `bool` | `false` | Verbose debugging output |
| `SITEPULSE_STRESS_MODE` | `bool` | `false` | Aggressive tracking mode |
| `WPSLOWHTTP_THRESHOLD` | `float` | `1` (s) | Threshold for flagging slow HTTP requests |

The Performance Monitor, External Requests tracker, and Plugin Profiler can each be toggled at runtime from **SitePulse → Settings**.

## Privacy First

Local monitoring runs on your site: hook timings, plugin profiling, request tracking and error logs.

Cloud features (PageSpeed, AI reports, vulnerability checks and remote management) use `api.sitepulse.me`. **Cloud Services is on by default** and can be turned off in the settings. The plugin sends technical data: the site address and name, the server's IP address, versions, speed data, slow external requests and error counts. While remote management is on, it also sends PHP fatal errors (the first line of the message, the file and the line). It does not send visitor data, content or passwords.

You can turn Cloud Services off at any time in the settings. The local features keep working. No data is sold. `readme.txt` has the full list of what is sent and when.

Full details: [sitepulse.me/privacy](https://sitepulse.me/privacy/)

## FAQ

**Does SitePulse slow my site down?**
It adds a small amount of work, because it measures each page that WordPress builds — see the measured footprint above. Each tracker is optional, and you can pause monitoring from the toolbar at any time.

**Does it work with WooCommerce or multisite?**
Yes. SitePulse works on any page or post type, also on WooCommerce pages. It also runs on a multisite network. A site of a network cannot connect to the SitePulse dashboard yet.

**Is this a "Lite" version with limited features?**
No. This is the full Core version — a complete, unlimited performance monitor. Core features are **free forever**.

**What is SitePulse Pro?**
The paid dashboard at [sitepulse.me](https://sitepulse.me/pricing/). It works with this free plugin, so there is no second plugin to install. In WordPress, open **SitePulse → Settings → Remote Management**, get a connection key and add the site to the dashboard. Every plan has a 14-day trial, and a card or PayPal is required.

## Support

This is a developer's portal for SitePulse and should not be used for support. Please visit the [support forums on WordPress.org](https://wordpress.org/support/plugin/sitepulse/).

## Reporting bugs

If you find an issue, [let us know here](https://github.com/frederickgzmn/sitepulse-wordpress/issues/new)! Including the following makes bugs much easier to fix:

* WordPress version, PHP version, and active plugin list
* Steps to reproduce
* Relevant entries from the SitePulse dashboard (Security → error log)

## Contributing

Anyone is welcome to contribute to SitePulse. There is no build step required — the assets ship pre-built.

Within your WordPress installation, navigate to `wp-content/plugins` and clone the repository. The folder name must be `sitepulse`, so that WordPress loads it like the released plugin:

```bash
git clone https://github.com/frederickgzmn/sitepulse-wordpress.git sitepulse
cd sitepulse
```

Then activate **SitePulse** from wp-admin. For a disposable test environment, the [Playground blueprint](blueprint.json) reproduces our standard demo setup.

There are various ways you can contribute:

* ⭐ [Leave a review](https://wordpress.org/plugins/sitepulse/reviews/) on WordPress.org
* 🐛 [Raise an issue](https://github.com/frederickgzmn/sitepulse-wordpress/issues) on GitHub
* 🔀 Send us a Pull Request with bug fixes and/or new features
* 🌍 Translate SitePulse into your language ([instructions](https://developer.wordpress.org/plugins/internationalization/how-to-internationalize-your-plugin/))

## Requirements

| | Minimum | Tested up to |
| --- | --- | --- |
| WordPress | 5.5 | 7.1 |
| PHP | 7.4 | 8.5, the newest version in the automatic tests |

## Development tests

Install test dependencies with `composer install` and `npm ci`, then run `composer test` for PHP and `npm test` for JavaScript. Tests use an isolated WordPress harness and jsdom; they do not access the local site's database or external APIs. See [the testing guide](docs/README.md) for requirements, coverage, focused runs, and runtime-check limitations, and [the development guide](docs/DEVELOPMENT.md) for the commands and the architecture.

Run `XDEBUG_MODE=coverage composer test:coverage` (Xdebug 3 required) and `npm run test:coverage` to enforce 100% executable-line coverage. PHP templates, loader, and uninstall are included. Branch and function coverage are reported separately.

## License

SitePulse is licensed under the [GNU General Public License v2.0 or later](LICENSE).
