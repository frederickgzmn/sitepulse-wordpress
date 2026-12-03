<?php
/**
 * Plugin Name: SitePulse Troubleshooting Helper
 * Description: Lets an administrator turn plugins off for their own browser session with SitePulse's plugin troubleshooting. Nobody else is affected. SitePulse put this file here on an administrator's request: remove it under SitePulse > Troubleshooting, or delete it.
 * Version: 1.0.0
 * Author: Frederic Guzman
 * License: GPL-2.0+
 *
 * SitePulse-Managed-File: sitepulse-troubleshoot
 *
 * WordPress decides which plugins to load before it loads any of them, so a plugin cannot leave
 * another one out: this file can, because must-use plugins load first. It does nothing for a
 * request without SitePulse's troubleshooting cookie, on a multisite network, or while SitePulse
 * is not active. The rules themselves are in SitePulse (class/plugin_troubleshoot.php), so this
 * file stays the same when SitePulse updates.
 *
 * @package SitePulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

( static function () {
	// Every visitor but the administrator who is troubleshooting stops here.
	if ( empty( $_COOKIE['sitepulse_troubleshoot'] ) || is_multisite() ) {
		return;
	}

	// The plugin folder SitePulse recorded when it wrote this file, and only while that plugin is active.
	$installed = get_option( 'sitepulse_troubleshoot_mu' );
	$plugin    = is_array( $installed ) && isset( $installed['plugin'] ) && is_string( $installed['plugin'] ) ? $installed['plugin'] : '';
	$active    = get_option( 'active_plugins', array() );
	if ( '' === $plugin || false !== strpos( $plugin, '..' ) || ! is_array( $active ) || ! in_array( $plugin, $active, true ) ) {
		return;
	}

	$class = dirname( WP_PLUGIN_DIR . '/' . $plugin ) . '/class/plugin_troubleshoot.php';
	if ( ! is_readable( $class ) ) {
		return;
	}

	require_once $class;
	if ( is_callable( array( 'Sitepulse_Plugin_Troubleshoot', 'start_filtering' ) ) ) {
		Sitepulse_Plugin_Troubleshoot::start_filtering( $active, $plugin );
	}
} )();
