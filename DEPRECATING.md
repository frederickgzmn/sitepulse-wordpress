# Deprecating code

Follow this when you rename, replace or remove something that code outside this plugin may use. It is adapted from [Yoast SEO's process](https://github.com/Yoast/wordpress-seo/blob/trunk/DEPRECATING.md).

## What counts as public

- Actions and filters named `sitepulse_*`. Some exist for SitePulse Pro and other extensions.
- Public methods of `Sitepulse_*` classes, and global `sitepulse_*` functions.
- Constants defined in `loader.php`.
- REST routes under `sitepulse/v1`.
- Cron hooks, and stored options and transients.

Private methods, and code nothing outside its own file can reach, can be changed or removed directly.

## 1. Find who uses it

1. Search this repository for the name, including as a string: hook callbacks, templates, `assets/` and `tests/`.
2. Search SitePulse Pro and any other SitePulse extension.
3. Search [Veloria](https://veloria.dev/) and GitHub for other plugins and themes. See [docs/COMPATIBILITY.md](docs/COMPATIBILITY.md) for how, and for what Veloria cannot see.

If an actively maintained plugin uses it, tell its maintainer before the release. No results does not prove that nobody uses it: deprecate public code, do not delete it.

## 2. Move the code first

Put the implementation in its new place, then make the old name call the new one. Never keep two copies of the logic.

## 3. Mark the old name

Always write the version as `'SitePulse X.Y.Z'`, using the release that deprecates it. The prefix tells site owners which plugin the notice is about.

### Methods and functions

Call `_deprecated_function()` on the first line, then return the replacement's result:

```php
/**
 * @deprecated 1.6.0 Use Sitepulse_Example::new_name() instead.
 */
public static function old_name( $value ) {
	_deprecated_function( __METHOD__, 'SitePulse 1.6.0', 'Sitepulse_Example::new_name' );
	return self::new_name( $value );
}
```

Use `__FUNCTION__` in a global function. First update every call in this repository to the new name.

### Classes

Add `@deprecated` to the class, and a notice to its constructor and to each public method that can be called on its own. Do not use `_deprecated_class()`: it needs WordPress 6.4, and SitePulse supports 5.5.

### Actions and filters

Replace the old call with the deprecated variant and add the new hook. Arguments go in an array:

```php
do_action_deprecated( 'sitepulse_old', array( $a, $b ), 'SitePulse 1.6.0', 'sitepulse_new' );
do_action( 'sitepulse_new', $a, $b );

$value = apply_filters_deprecated( 'sitepulse_old', array( $value ), 'SitePulse 1.6.0', 'sitepulse_new' );
$value = apply_filters( 'sitepulse_new', $value );
```

The notice appears only when something is attached to the old hook. `sitepulse_profiler_record` fires for every measured callback, so a deprecated version still in use would add many notices to each page and distort the timings. Agree a plan with its users before changing it.

### Everything else

| What | How |
|---|---|
| Constant | Keep defining it with its old value and add `@deprecated`. PHP cannot show a notice when it is read. |
| REST route | Keep the old route working through the same callback as the new one. |
| Option or transient | Migrate it in `maybe_upgrade()` and raise `SCHEMA_VERSION`. Remove the old key there and in `uninstall.php`. |
| Cron hook | Unschedule the old hook in `maybe_upgrade()` and on deactivation. |
| Remote management | Change `docs/remote-management.md` and the API repository's copy together. Sites update at different times, so the API must accept both forms. |

## 4. Test it

Test that the old name gives the notice and still returns the right result. The first time, add doubles for the `_deprecated_*` and `*_deprecated` WordPress functions to `tests/php/Support/WordPress.php`, which has none yet. Do not use `@codeCoverageIgnore`: CI requires 100% line coverage, and deprecated code still runs on customers' sites.

## 5. Announce it

Add a line to the `readme.txt` changelog: `* Deprecated: sitepulse_old. Use sitepulse_new instead.`

## 6. Remove it

Remove deprecated code once the release that deprecated it is at least one year old:

1. Repeat step 1.
2. Remove the code and its tests.
3. Add a `* Removed:` line to the changelog, naming the version that deprecated it.

Keep option migrations longer, because a site may skip many releases.

## Checklist

- [ ] Searched this repository (including strings), Pro, Veloria and GitHub
- [ ] Old name calls the new one, with no copied logic
- [ ] Notice uses `'SitePulse X.Y.Z'` and names the replacement
- [ ] `@deprecated` added
- [ ] No calls to the old name left in this repository, except its test
- [ ] Old name covered by a test
- [ ] Changelog updated
- [ ] `composer test` and `npm test` pass
