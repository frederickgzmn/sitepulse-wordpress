<?php
/**
 * Main layout shell of the dashboard.
 * Wraps sidebar + topbar + content area.
 *
 * Available vars: $easy_view, $easy_theme, plus allowlisted data variables.
 *
 * @package SitePulse
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="sp-easy sp-fade-in" data-theme="<?php echo esc_attr( $easy_theme ); ?>">
	<div class="sp-easy-shell">
		<div class="sp-sidebar-overlay"></div>

		<?php require __DIR__ . '/partials/sidebar.php'; ?>

		<div class="sp-easy-main">
			<?php require __DIR__ . '/partials/topbar.php'; ?>
			<?php
				// Deprecated: Not needed.
				/* if ( null !== SITEPULSE_CONFLICTING_PLUGIN ) {
					// Wordpress notifications to show the admin that SitePulse is not the first plugin in the active plugins list
					?>
					<div class="notice notice-error">
						<p><?php printf( esc_html__( 'SitePulse free is having conflict with %s. Sitepulse will ignore all metrics based on this plugin to avoid errors.', 'sitepulse' ), SITEPULSE_CONFLICTING_PLUGIN ); ?></p>
					</div> -->
					<?php
				}*/
			?>

			<div class="sp-easy-content">
				<?php
				// Notes of the dashboard. wp-admin notices are removed on SitePulse screens, so what an
				// administrator has to know is said here. Each one is dismissed with its button
				// (assets/js/easy-mode.js: the data attribute names the request that forgets it).
				$sp_reset_note = Sitepulse_Settings::reset_note();
				?>
				<?php if ( $sp_reset_note ) : ?>
					<div class="sp-alert sp-alert-warning sp-mb-16 sp-note sp-blocking-reset-note" role="status" style="align-items:center;">
						<span class="dashicons dashicons-warning"></span>
						<div style="flex:1;">
							<strong>
								<?php
								echo esc_html( implode( ', ', array_intersect_key( array(
									'email' => __( 'Email Blocking was switched off', 'sitepulse' ),
									'cron'  => __( 'Pause Background Tasks was switched off', 'sitepulse' ),
								), array_flip( $sp_reset_note ) ) ) );
								?>
							</strong>
							<span class="sp-text-xs" style="display:block;margin-top:2px;"><?php echo esc_html__( 'Earlier versions of SitePulse saved these switches but never applied them, so this site kept sending email and running its scheduled tasks. They work from this version on. To keep the site running as it was, what was switched on has been switched off: turn it on again under Settings if you want it.', 'sitepulse' ); ?></span>
						</div>
						<a class="sp-btn sp-btn-outline sp-btn-sm" href="<?php echo esc_url( admin_url( 'admin.php?page=wpsp_sitepulse&sp_view=settings' ) ); ?>"><?php echo esc_html__( 'Settings', 'sitepulse' ); ?></a>
						<button type="button" class="sp-btn sp-btn-outline sp-btn-sm sp-note-dismiss" data-rest="sitepulse/v1/blocking_note/dismiss"><?php echo esc_html__( 'Got it', 'sitepulse' ); ?></button>
					</div>
				<?php endif; ?>
				<?php if ( Sitepulse_Easy_Mode::shows_advanced_view_retired_note() ) : ?>
					<div class="sp-alert sp-alert-info sp-mb-16 sp-note sp-advanced-retired-note" role="status" style="align-items:center;">
						<span class="dashicons dashicons-info"></span>
						<div style="flex:1;">
							<strong><?php echo esc_html__( 'The Advanced view has been retired', 'sitepulse' ); ?></strong>
							<span class="sp-text-xs" style="display:block;margin-top:2px;"><?php echo esc_html__( 'SitePulse now has a single dashboard. You will find hook timings in Plugin Activity, outgoing requests in External Requests, and slow queries and autoloaded options on the Dashboard.', 'sitepulse' ); ?></span>
						</div>
						<button type="button" class="sp-btn sp-btn-outline sp-btn-sm sp-note-dismiss" data-action="sitepulse_toggle_easy_mode"><?php echo esc_html__( 'Got it', 'sitepulse' ); ?></button>
					</div>
				<?php endif; ?>
				<?php if ( Sitepulse_Onboarding::getInstance()->shows_wizard_reminder() ) : ?>
					<div class="sp-alert sp-alert-info sp-mb-16 sp-note sp-wizard-reminder" role="status" style="align-items:center;">
						<span class="dashicons dashicons-welcome-learn-more"></span>
						<div style="flex:1;">
							<?php
							printf(
								/* translators: %s: link to the setup wizard */
								esc_html__( 'Want to get started with SitePulse? Run the %s to configure the plugin.', 'sitepulse' ),
								'<a href="' . esc_url( admin_url( 'admin.php?page=wpsp_sitepulse_onboarding' ) ) . '">' . esc_html__( 'setup wizard', 'sitepulse' ) . '</a>'
							);
							?>
						</div>
						<button type="button" class="sp-btn sp-btn-outline sp-btn-sm sp-note-dismiss" data-rest="sitepulse/v1/onboarding_notice/dismiss"><?php echo esc_html__( 'Dismiss', 'sitepulse' ); ?></button>
					</div>
				<?php endif; ?>
				<?php
				// Load the requested view
				$view_path = __DIR__ . '/views/' . $easy_view . '.php';
				if ( file_exists( $view_path ) ) {
					require $view_path;
				}
				?>
			</div>
		</div>
	</div>

	<?php require __DIR__ . '/partials/pet-assistant.php'; ?>

</div>
