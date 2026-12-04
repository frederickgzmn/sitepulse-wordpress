<?php
/** Boundaries of the plugin blocklist: WordPress.org's plugin catalog, and WordPress's escaping of a textarea's text. */

/** What WordPress.org answers about a plugin: slug => its name, or whatever else plugins_api() is to return for it. */
final class Sitepulse_Test_Plugin_Catalog {
    public static $plugins = array();
    /** The requests made: action and slug. */
    public static $calls = array();
    public static function reset() { self::$plugins = array(); self::$calls = array(); }
}

if (!function_exists('plugins_api')) {
    /** A plugin the catalog does not list is not found, as on WordPress.org. */
    function plugins_api($action, $args = array()) {
        $slug = (string) (((array) $args)['slug'] ?? '');
        Sitepulse_Test_Plugin_Catalog::$calls[] = array($action, $slug);
        if (!array_key_exists($slug, Sitepulse_Test_Plugin_Catalog::$plugins)) { return new WP_Error('plugins_api_failed', 'Plugin not found.'); }
        $known = Sitepulse_Test_Plugin_Catalog::$plugins[$slug];
        return is_string($known) ? (object) array('slug' => $slug, 'name' => $known) : $known;
    }
}
if (!function_exists('esc_textarea')) {
    /** Like WordPress, every special character is encoded, also one that is part of an entity already. */
    function esc_textarea($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
}
