<?php
/**
 * Plugin blocklist settings on the Advanced dashboard.
 *
 * @package SitePulse
 *
 * @var array $sp_blocklist See Sitepulse_Plugin_Blocklist::view().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="sp-setting-item" id="sitepulse-plugin-blocklist">
	<div class="sp-setting-header">
		<span class="form-check-label fw-semibold"><?php echo esc_html__( 'Plugin Blocklist', 'sitepulse' ); ?></span>
		<span class="badge <?php echo esc_attr( $sp_blocklist['count'] > 0 ? 'bg-warning text-dark' : 'bg-secondary' ); ?>"><?php echo esc_html( $sp_blocklist['label'] ); ?></span>
	</div>
	<?php if ( $sp_blocklist['notice'] ) : ?>
		<div class="alert alert-<?php echo esc_attr( $sp_blocklist['notice']['type'] ); ?>" role="status"><?php echo esc_html( $sp_blocklist['notice']['text'] ); ?></div>
	<?php endif; ?>
	<div class="sp-setting-description">
		<p><?php echo esc_html__( 'Stop plugins from being installed on this site. A blocked plugin still shows on the Add Plugins screen, with your message in place of the Install button, and WordPress refuses to install it: from that screen, from an uploaded zip file and from any other tool.', 'sitepulse' ); ?></p>
		<p><?php echo esc_html__( 'Plugins that are already installed are not affected: they keep working and updating. SitePulse itself is never blocked. The list stays on this site and is not sent to SitePulse.', 'sitepulse' ); ?></p>
	</div>
	<form method="post" action="<?php echo esc_url( $sp_blocklist['action'] ); ?>">
		<input type="hidden" name="action" value="<?php echo esc_attr( $sp_blocklist['nonce_action'] ); ?>" />
		<?php wp_nonce_field( $sp_blocklist['nonce_action'] ); ?>

		<div class="sp-setting-options">
			<label for="sitepulse_blocklist_terms" class="sp-setting-label"><?php echo esc_html__( 'Blocked terms', 'sitepulse' ); ?></label>
			<textarea name="sitepulse_blocklist_terms" id="sitepulse_blocklist_terms" class="form-control" rows="4" placeholder="<?php echo esc_attr__( 'file manager, backup', 'sitepulse' ); ?>"><?php echo esc_textarea( $sp_blocklist['terms'] ); ?></textarea>
			<div class="sp-setting-help"><?php echo esc_html__( 'One term per line, or separated by commas. A term blocks every plugin whose slug or name contains it, in capitals or not: "file" also blocks profile-builder. With several words, such as "file manager", a plugin is blocked when all of them are there. Hyphens, underscores and dots count as spaces.', 'sitepulse' ); ?></div>
		</div>

		<div class="sp-setting-options">
			<label for="sitepulse_blocklist_exact" class="sp-setting-label"><?php echo esc_html__( 'Exact slugs', 'sitepulse' ); ?></label>
			<textarea name="sitepulse_blocklist_exact" id="sitepulse_blocklist_exact" class="form-control" rows="3" placeholder="<?php echo esc_attr__( 'hello-dolly', 'sitepulse' ); ?>"><?php echo esc_textarea( $sp_blocklist['exact'] ); ?></textarea>
			<div class="sp-setting-help"><?php echo esc_html__( 'One slug per line, to block a single plugin and nothing else. The slug is the last part of the plugin\'s address on WordPress.org, such as hello-dolly.', 'sitepulse' ); ?></div>
		</div>

		<div class="sp-setting-options">
			<label for="sitepulse_blocklist_message" class="sp-setting-label"><?php echo esc_html__( 'Message on blocked plugins', 'sitepulse' ); ?></label>
			<input type="text" name="sitepulse_blocklist_message" id="sitepulse_blocklist_message" class="form-control" maxlength="<?php echo esc_attr( (string) $sp_blocklist['max_length'] ); ?>" value="<?php echo esc_attr( $sp_blocklist['message'] ); ?>" />
			<div class="sp-setting-help"><?php echo esc_html__( 'Shown on the card of a blocked plugin, and when WordPress refuses to install one.', 'sitepulse' ); ?></div>
		</div>

		<div class="sp-settings-actions">
			<button type="submit" class="button sp-action-btn"><?php echo esc_html__( 'Save blocklist', 'sitepulse' ); ?></button>
		</div>
	</form>
</div>
