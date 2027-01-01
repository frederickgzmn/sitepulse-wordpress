# Compatibility with other plugins

SitePulse wraps other plugins' hooks, loads before them and calls the code of two backup plugins. Follow this when you change any of that, and before each release.

## Searching with Veloria

[Veloria](https://veloria.dev/) searches the source of the plugins, themes and WordPress versions published on WordPress.org, using Go RE2 regular expressions. Choose **Private** on the website, because public searches are listed for everyone.

It also has an MCP server for code editors and other tools, at `https://veloria.dev/mcp` (Streamable HTTP, no API key).

Its `search_code` tool searches every plugin and `grep_file` searches one.

| Question | Search |
|---|---|
| Who uses our hooks, functions or classes? | `sitepulse_\|Sitepulse_` |
| Who else moves itself to load first? | `array_unshift\(\s*\$(active_)?plugins` |
| Who else filters the active plugins? | `pre_option_active_plugins` |
| Who inspects other plugins' callbacks? | `is_array\(\s*\$\w+\[\s*.function.\s*\]\s*\)` |
| Who else changes the fatal error handler? | `wp_fatal_error_handler_enabled` |

In the first search, write a plain `|`; the backslash is only for this table. Results include SitePulse itself.

Veloria cannot see paid plugins, private code or site snippets. A match is only a possible conflict: read the code, then confirm it on a real site.

## Before each release

1. **Backup plugins.** In the latest UpdraftPlus (`updraftplus`) and BackWPup (`backwpup`), search for each class, method, hook and option used in `class/remote_backups.php` and `class/remote_recovery.php`. If one is gone or its signature changed, fix SitePulse before the release.
2. **Supported versions.** Compare the latest versions with `UPDRAFTPLUS_MIN_VERSION` and `BACKWPUP_MAJOR`. UpdraftPlus has no upper limit, so a release that breaks SitePulse still counts as supported.
3. **Real site.** Load `blueprint.json` in WordPress Playground, activate the plugins the change affects and check wp-admin, the front end and the SitePulse dashboard.

Do not add Veloria requests to the test suites: an outage there must not fail CI.

## When changing how SitePulse hooks in

- **Callbacks:** the profiler replaces callbacks in `$wp_filter` with closures. Keep each callback's ID, so `remove_action()` with the original callback still works.
- **Classes:** do not autoload another plugin's class to inspect it. See the `WP_List_Table` entry in [KNOWN_DEFECTS.md](KNOWN_DEFECTS.md).
- **Other plugins' code:** check that it is present before calling it, and handle it being absent or too old.
- **Handlers:** pass errors and exceptions on to the handler that was there before.
- **Mail after a fatal error:** `Sitepulse_Error_Handler::send_deferred_notification()` loads WordPress's `pluggable.php` only in the shutdown function, when the request is over. Never load it earlier: a plugin that defines its own `wp_mail()` or another pluggable function would collide with WordPress's. Test a change there on a real site with a plugin that breaks while it loads: the email, WordPress's critical error page and WordPress's recovery email must all arrive.

## To investigate

Found by reading code in December 2026. Nothing here is fixed yet. When one is, move it to [KNOWN_DEFECTS.md](KNOWN_DEFECTS.md) with its regression test.

- **`sitepulse_reorder_active_plugins_for_conflict()` has no effect by itself.** It expects an array, but `wp_load_alloptions()` returns `active_plugins` as serialized text. The double in `tests/php/Support/WordPress.php` returns an array, so the tests do not show it. WordPress may also have chosen the load order before the filter is added, so decide whether to fix or remove it.
- **Wrapped callbacks may be hidden from plugins that look for a class name** (not reproduced). WP Mail SMTP, for example, could remove its own notices from its settings pages when the profiler has wrapped them.
