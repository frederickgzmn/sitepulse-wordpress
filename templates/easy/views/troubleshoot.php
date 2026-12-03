<?php
/**
 * Easy Mode — Troubleshooting view: turn plugins off for your own browser session to find the one
 * behind a problem, and install or remove the helper file this needs.
 *
 * Every change is a plain form or link (admin-post.php, with a nonce), so the page keeps working
 * when the problem being looked for breaks scripts.
 *
 * @package SitePulse
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sp_ts = Sitepulse_Plugin_Troubleshoot::view( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which result to show.
?>

<div class="sp-page-header sp-dashboard-header">
	<div class="sp-dashboard-header-left">
		<h2 class="sp-page-title"><?php echo esc_html__( 'Plugin Troubleshooting', 'sitepulse' ); ?></h2>
		<p class="sp-page-subtitle"><?php echo esc_html__( 'Turn plugins off for yourself only, to find the one behind a problem. Your visitors keep getting the full site.', 'sitepulse' ); ?></p>
	</div>
</div>

<?php if ( ! $sp_ts['supported'] ) : ?>
<div class="sp-card sp-mb-16">
	<div class="sp-empty" style="padding:32px;">
		<div class="sp-empty-icon"><span class="dashicons dashicons-admin-plugins" style="color:var(--sp-neutral);"></span></div>
		<p class="sp-empty-title"><?php echo esc_html__( 'Not available on this site', 'sitepulse' ); ?></p>
		<p class="sp-empty-desc"><?php echo esc_html__( 'Troubleshooting works on single sites, and not while the discontinued SitePulse Pro plugin is active. On a multisite network the must-use plugins folder it needs belongs to every site.', 'sitepulse' ); ?></p>
	</div>
</div>
<?php else : ?>

	<?php if ( $sp_ts['message'] ) : ?>
<div class="sp-alert sp-alert-<?php echo esc_attr( $sp_ts['message'][0] ); ?> sp-mb-16" role="status">
	<span class="dashicons dashicons-info"></span>
	<div><?php echo esc_html( $sp_ts['message'][1] ); ?></div>
</div>
	<?php endif; ?>

	<?php if ( $sp_ts['pro_file'] ) : ?>
<div class="sp-alert sp-alert-warning sp-mb-16">
	<span class="dashicons dashicons-warning"></span>
	<div>
		<strong><?php echo esc_html__( 'A file of the discontinued SitePulse Pro plugin is still installed', 'sitepulse' ); ?></strong>
		<p class="sp-text-xs" style="margin:2px 0 0;">
			<?php echo esc_html__( 'SitePulse does not use it and did not write it, so it leaves it where it is. While you troubleshoot here, its own plugin filter is switched off so plugins are not filtered twice. You can delete it:', 'sitepulse' ); ?>
			<code><?php echo esc_html( $sp_ts['pro_file'] ); ?></code>
		</p>
	</div>
</div>
	<?php endif; ?>

<div class="sp-card sp-mb-16">
	<div class="sp-card-header">
		<div>
			<h3 class="sp-card-title">
				<span class="dashicons dashicons-editor-help"></span>
				<?php echo esc_html__( 'How it works', 'sitepulse' ); ?>
			</h3>
		</div>
	</div>
	<div class="sp-card-body">
		<ul style="margin:0 0 0 18px;list-style:disc;">
			<li><?php echo esc_html__( 'The plugins you choose stop loading for your browser only. They stay active for everyone else and nothing is deactivated.', 'sitepulse' ); ?></li>
			<li><?php echo esc_html__( 'It ends when you exit, when you log out or close your browser, and by itself after 12 hours.', 'sitepulse' ); ?></li>
			<li><?php echo esc_html__( 'SitePulse itself always stays on, and the toolbar shows a way out on every page.', 'sitepulse' ); ?></li>
			<li>
				<?php echo esc_html__( 'If the site stops working for you while a plugin is off, open this address: it loads every plugin once, so you can exit.', 'sitepulse' ); ?>
				<code><?php echo esc_html( $sp_ts['pause_url'] ); ?></code>
			</li>
		</ul>
	</div>
</div>

<div class="sp-card sp-mb-16" id="sitepulse-troubleshoot-helper">
	<div class="sp-card-header">
		<div>
			<h3 class="sp-card-title">
				<span class="dashicons dashicons-media-code"></span>
				<?php echo esc_html__( 'Helper file', 'sitepulse' ); ?>
			</h3>
			<p class="sp-card-subtitle"><?php echo esc_html__( 'WordPress chooses the plugins to load before it loads any of them, so SitePulse needs one small file in the must-use plugins folder.', 'sitepulse' ); ?></p>
		</div>
		<span class="sp-badge <?php echo 'installed' === $sp_ts['status'] ? 'sp-badge-success' : 'sp-badge-neutral'; ?>">
			<?php echo 'installed' === $sp_ts['status'] ? esc_html__( 'Installed', 'sitepulse' ) : esc_html__( 'Not installed', 'sitepulse' ); ?>
		</span>
	</div>
	<div class="sp-card-body">
		<?php if ( 'foreign' === $sp_ts['status'] ) : ?>
			<p style="margin:0;">
				<?php echo esc_html__( 'A file with the helper\'s name is already there, and SitePulse did not write it. SitePulse will not replace or delete it. Move it away to use troubleshooting:', 'sitepulse' ); ?>
				<code><?php echo esc_html( $sp_ts['path'] ); ?></code>
			</p>
		<?php elseif ( 'missing' === $sp_ts['status'] ) : ?>
			<p style="margin:0 0 12px;">
				<?php echo esc_html__( 'Nothing is installed yet. The button below copies one file from SitePulse to this place, outside SitePulse\'s own folder:', 'sitepulse' ); ?>
				<code><?php echo esc_html( $sp_ts['path'] ); ?></code>
			</p>
			<p class="sp-text-xs sp-text-muted" style="margin:0 0 12px;"><?php echo esc_html__( 'The file does nothing until you start troubleshooting, and only for your own browser. You can remove it here at any time; SitePulse also removes it when you deactivate or delete SitePulse.', 'sitepulse' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( Sitepulse_Plugin_Troubleshoot::ACTION ); ?>">
				<input type="hidden" name="do" value="install">
				<?php wp_nonce_field( Sitepulse_Plugin_Troubleshoot::ACTION ); ?>
				<button type="submit" class="sp-btn sp-btn-primary sp-btn-sm"><?php echo esc_html__( 'Install the helper file', 'sitepulse' ); ?></button>
			</form>
		<?php else : ?>
			<p style="margin:0 0 12px;">
				<?php echo esc_html__( 'SitePulse wrote this file:', 'sitepulse' ); ?>
				<code><?php echo esc_html( $sp_ts['path'] ); ?></code>
			</p>
			<div class="sp-flex sp-gap-8 sp-items-center">
				<?php if ( 'outdated' === $sp_ts['status'] ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( Sitepulse_Plugin_Troubleshoot::ACTION ); ?>">
					<input type="hidden" name="do" value="install">
					<?php wp_nonce_field( Sitepulse_Plugin_Troubleshoot::ACTION ); ?>
					<button type="submit" class="sp-btn sp-btn-primary sp-btn-sm"><?php echo esc_html__( 'Update the helper file', 'sitepulse' ); ?></button>
					<span class="sp-text-xs sp-text-muted"><?php echo esc_html__( 'It comes from another version of SitePulse. Update it to troubleshoot.', 'sitepulse' ); ?></span>
				</form>
				<?php endif; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( Sitepulse_Plugin_Troubleshoot::ACTION ); ?>">
					<input type="hidden" name="do" value="remove">
					<?php wp_nonce_field( Sitepulse_Plugin_Troubleshoot::ACTION ); ?>
					<button type="submit" class="sp-btn sp-btn-outline sp-btn-sm"><?php echo esc_html__( 'Remove the helper file', 'sitepulse' ); ?></button>
				</form>
			</div>
		<?php endif; ?>
	</div>
</div>

	<?php if ( 'installed' === $sp_ts['status'] ) : ?>
<div class="sp-card sp-mb-16" id="sitepulse-troubleshoot-plugins">
	<div class="sp-card-header">
		<div>
			<h3 class="sp-card-title">
				<span class="dashicons dashicons-admin-plugins"></span>
				<?php echo esc_html__( 'Plugins to turn off for you', 'sitepulse' ); ?>
			</h3>
			<p class="sp-card-subtitle"><?php echo esc_html__( 'Tick the plugins you suspect, save, and look at the problem again. When it is gone, one of them is behind it.', 'sitepulse' ); ?></p>
		</div>
		<span class="sp-badge <?php echo $sp_ts['active'] ? 'sp-badge-solid-danger' : 'sp-badge-neutral'; ?>">
			<?php echo $sp_ts['active'] ? esc_html__( 'On', 'sitepulse' ) : esc_html__( 'Off', 'sitepulse' ); ?>
		</span>
	</div>
	<div class="sp-card-body">
		<?php if ( $sp_ts['active'] ) : ?>
		<div class="sp-alert sp-alert-warning sp-mb-16">
			<span class="dashicons dashicons-warning"></span>
			<div>
				<strong><?php echo esc_html__( 'Troubleshooting is on for you', 'sitepulse' ); ?></strong>
				<p class="sp-text-xs" style="margin:2px 0 0;">
					<?php
					/* translators: %s: a length of time, such as "11 hours" */
					echo esc_html( sprintf( __( 'It ends by itself in %s.', 'sitepulse' ), human_time_diff( time(), $sp_ts['expires'] ) ) );
					?>
					<a class="sp-troubleshoot-exit" href="<?php echo esc_url( $sp_ts['exit_url'] ); ?>"><?php echo esc_html__( 'Exit troubleshooting', 'sitepulse' ); ?></a>
				</p>
			</div>
		</div>
		<?php endif; ?>

		<?php if ( empty( $sp_ts['plugins'] ) ) : ?>
		<p class="sp-text-muted" style="margin:0;"><?php echo esc_html__( 'No other plugin is active, so there is nothing to turn off.', 'sitepulse' ); ?></p>
		<?php else : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( Sitepulse_Plugin_Troubleshoot::ACTION ); ?>">
			<input type="hidden" name="do" value="save">
			<?php wp_nonce_field( Sitepulse_Plugin_Troubleshoot::ACTION ); ?>
			<div style="max-height:420px;overflow-y:auto;margin-bottom:12px;">
				<?php foreach ( $sp_ts['plugins'] as $sp_ts_plugin ) : ?>
				<label class="sp-list-item" style="padding:8px 4px;cursor:pointer;">
					<input type="checkbox" name="plugins[]" value="<?php echo esc_attr( $sp_ts_plugin['file'] ); ?>" <?php checked( $sp_ts_plugin['off'] ); ?>>
					<span class="sp-list-item-body">
						<span class="sp-list-item-title"><?php echo esc_html( $sp_ts_plugin['name'] ); ?></span>
						<span class="sp-list-item-meta"><?php echo esc_html( $sp_ts_plugin['file'] ); ?></span>
					</span>
				</label>
				<?php endforeach; ?>
			</div>
			<button type="submit" class="sp-btn sp-btn-primary sp-btn-sm"><?php echo $sp_ts['active'] ? esc_html__( 'Save changes', 'sitepulse' ) : esc_html__( 'Start troubleshooting', 'sitepulse' ); ?></button>
			<span class="sp-text-xs sp-text-muted"><?php echo esc_html__( 'Saving with nothing ticked exits troubleshooting.', 'sitepulse' ); ?></span>
		</form>
		<?php endif; ?>
	</div>
</div>
	<?php endif; ?>

<?php endif; ?>
