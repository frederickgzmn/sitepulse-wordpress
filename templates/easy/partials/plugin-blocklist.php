<?php
/**
 * Plugin blocklist settings on the Simple dashboard.
 *
 * @package SitePulse
 *
 * @var array $sp_blocklist See Sitepulse_Plugin_Blocklist::view().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="sp-zone sp-zone--tools" id="sitepulse-plugin-blocklist">
	<div class="sp-zone-header">
		<span class="dashicons dashicons-dismiss"></span>
		<span class="sp-zone-title"><?php echo esc_html__( 'Plugin Blocklist', 'sitepulse' ); ?></span>
	</div>

	<div class="sp-card sp-mb-16">
		<div class="sp-card-header">
			<h3 class="sp-card-title"><span class="dashicons dashicons-admin-plugins"></span> <?php echo esc_html__( 'Plugins That Cannot Be Installed', 'sitepulse' ); ?></h3>
			<span class="sp-badge <?php echo esc_attr( $sp_blocklist['count'] > 0 ? 'sp-badge-warning' : 'sp-badge-neutral' ); ?>"><?php echo esc_html( $sp_blocklist['label'] ); ?></span>
		</div>
		<div class="sp-card-body">
			<?php if ( $sp_blocklist['notice'] ) : ?>
				<div class="sp-alert sp-alert-<?php echo esc_attr( $sp_blocklist['notice']['type'] ); ?> sp-mb-16" role="status">
					<span class="dashicons dashicons-info"></span>
					<div><?php echo esc_html( $sp_blocklist['notice']['text'] ); ?></div>
				</div>
			<?php endif; ?>

			<p class="sp-text-sm sp-mb-8"><?php echo esc_html__( 'Stop plugins from being installed on this site. A blocked plugin still shows on the Add Plugins screen, with your message in place of the Install button, and WordPress refuses to install it: from that screen, from an uploaded zip file and from any other tool.', 'sitepulse' ); ?></p>
			<p class="sp-text-xs sp-text-muted sp-mb-16"><?php echo esc_html__( 'Plugins that are already installed are not affected: they keep working and updating. SitePulse itself is never blocked. The list stays on this site and is not sent to SitePulse.', 'sitepulse' ); ?></p>

			<form method="post" action="<?php echo esc_url( $sp_blocklist['action'] ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( $sp_blocklist['nonce_action'] ); ?>">
				<?php wp_nonce_field( $sp_blocklist['nonce_action'] ); ?>

				<div class="sp-mb-16">
					<label class="sp-text-xs sp-fw-500 sp-mb-4" style="display:block;" for="sitepulse_blocklist_terms"><?php echo esc_html__( 'Blocked terms', 'sitepulse' ); ?></label>
					<textarea name="sitepulse_blocklist_terms" id="sitepulse_blocklist_terms" class="sp-form-control sp-form-control-sm" rows="4" style="width:100%;" placeholder="<?php echo esc_attr__( 'file manager, backup', 'sitepulse' ); ?>"><?php echo esc_textarea( $sp_blocklist['terms'] ); ?></textarea>
					<p class="sp-text-xs sp-text-muted sp-mt-4"><?php echo esc_html__( 'One term per line, or separated by commas. A term blocks every plugin whose slug or name contains it, in capitals or not: "file" also blocks profile-builder. With several words, such as "file manager", a plugin is blocked when all of them are there. Hyphens, underscores and dots count as spaces.', 'sitepulse' ); ?></p>
				</div>

				<div class="sp-mb-16">
					<label class="sp-text-xs sp-fw-500 sp-mb-4" style="display:block;" for="sitepulse_blocklist_exact"><?php echo esc_html__( 'Exact slugs', 'sitepulse' ); ?></label>
					<textarea name="sitepulse_blocklist_exact" id="sitepulse_blocklist_exact" class="sp-form-control sp-form-control-sm" rows="3" style="width:100%;" placeholder="<?php echo esc_attr__( 'hello-dolly', 'sitepulse' ); ?>"><?php echo esc_textarea( $sp_blocklist['exact'] ); ?></textarea>
					<p class="sp-text-xs sp-text-muted sp-mt-4"><?php echo esc_html__( 'One slug per line, to block a single plugin and nothing else. The slug is the last part of the plugin\'s address on WordPress.org, such as hello-dolly.', 'sitepulse' ); ?></p>
				</div>

				<div class="sp-mb-16">
					<label class="sp-text-xs sp-fw-500 sp-mb-4" style="display:block;" for="sitepulse_blocklist_message"><?php echo esc_html__( 'Message on blocked plugins', 'sitepulse' ); ?></label>
					<input type="text" name="sitepulse_blocklist_message" id="sitepulse_blocklist_message" class="sp-form-control sp-form-control-sm" style="width:100%;" maxlength="<?php echo esc_attr( (string) $sp_blocklist['max_length'] ); ?>" value="<?php echo esc_attr( $sp_blocklist['message'] ); ?>">
					<p class="sp-text-xs sp-text-muted sp-mt-4"><?php echo esc_html__( 'Shown on the card of a blocked plugin, and when WordPress refuses to install one.', 'sitepulse' ); ?></p>
				</div>

				<button type="submit" class="sp-btn sp-btn-primary sp-btn-sm"><?php echo esc_html__( 'Save blocklist', 'sitepulse' ); ?></button>
			</form>
		</div>
	</div>
</div>
