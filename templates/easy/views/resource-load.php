<?php
/**
 * Easy Mode — Plugin Activity view (site-wide hook and plugin profiler).
 *
 * Zones:
 *  1. Controls & Stats — Profiler toggle, link to Page Analysis, key stats
 *  2. Event Footprint  — Detailed hook events table
 *
 * @package SitePulse
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sp_stats = isset( $stats ) ? $stats : array();
$sp_snap   = isset( $snapshot_time ) ? $snapshot_time : null;
$sp_pi_count = isset( $active_plugins_count ) ? (int) $active_plugins_count : 0;
$sp_profiler_on = get_option( 'sitepulse_profiler_enabled', null );
?>

<!-- Page Header -->
<div class="sp-page-header sp-dashboard-header">
	<div class="sp-dashboard-header-left">
		<h2 class="sp-page-title"><?php echo esc_html__( 'Plugin Activity', 'sitepulse' ); ?></h2>
		<p class="sp-page-subtitle"><?php echo esc_html__( 'Which plugins and theme code run behind the scenes across your site, and how long each takes', 'sitepulse' ); ?></p>
	</div>
</div>


<!-- ═══════════════════════════════════════════════════════════════════════
     ZONE 1: Controls & Stats
     ═══════════════════════════════════════════════════════════════════════ -->
<div class="sp-zone sp-zone--health">

<div class="sp-grid sp-grid-2 sp-mb-16">
	<!-- Control Panel -->
	<div class="sp-card">
		<div class="sp-card-header">
			<h3 class="sp-card-title"><span class="dashicons dashicons-admin-settings"></span> <?php echo esc_html__( 'Control Panel', 'sitepulse' ); ?></h3>
		</div>
		<div class="sp-card-body">
			<!-- Profiler Toggle -->
			<div class="sp-flex sp-justify-between sp-items-center sp-mb-16">
				<div>
					<p class="sp-text-sm sp-fw-500 sp-mb-0"><?php echo esc_html__( 'Performance Monitor', 'sitepulse' ); ?></p>
					<p class="sp-text-xs sp-text-muted sp-mb-0"><?php echo esc_html__( 'Record how long each action takes', 'sitepulse' ); ?></p>
				</div>
				<label class="sp-toggle">
					<input type="checkbox" class="sp_profiler" <?php checked( $sp_profiler_on, '1' ); ?>>
					<span class="sp-toggle-track"></span>
				</label>
			</div>

			<!-- One page instead of the whole site -->
			<div class="sp-alert sp-alert-info">
				<span class="dashicons dashicons-search"></span>
				<div>
					<strong><?php echo esc_html__( 'Looking at one slow page?', 'sitepulse' ); ?></strong>
					<span class="sp-text-xs" style="display:block;"><?php echo esc_html__( 'This list covers your whole site. Page Analysis shows what runs on one page and how long each part takes.', 'sitepulse' ); ?></span>
					<a class="sp-text-xs sp-fw-600" href="<?php echo esc_url( Sitepulse_Page_Analysis::admin_link() ); ?>"><?php echo esc_html__( 'Analyze a page', 'sitepulse' ); ?> &rarr;</a>
				</div>
			</div>
		</div>
	</div>

	<!-- Statistics -->
	<div class="sp-card">
		<div class="sp-card-header">
			<h3 class="sp-card-title"><span class="dashicons dashicons-chart-bar"></span> <?php echo esc_html__( 'Statistics', 'sitepulse' ); ?></h3>
		</div>
		<div class="sp-card-body">
			<div class="sp-flex sp-justify-between sp-items-center sp-mb-12">
				<span class="sp-text-sm"><?php echo esc_html__( 'Actions in the Last 24 Hours', 'sitepulse' ); ?></span>
				<span class="sp-badge sp-badge-accent"><?php echo esc_html( count( $sp_stats ) ); ?></span>
			</div>
			<div class="sp-flex sp-justify-between sp-items-center sp-mb-12">
				<span class="sp-text-sm"><?php echo esc_html__( 'Active Plugins', 'sitepulse' ); ?></span>
				<span class="sp-badge sp-badge-info"><?php echo esc_html( $sp_pi_count ); ?></span>
			</div>
			<div class="sp-flex sp-justify-between sp-items-center sp-mb-12">
				<span class="sp-text-sm"><?php echo esc_html__( 'Snapshot', 'sitepulse' ); ?></span>
				<span class="sp-text-xs sp-text-muted"><?php echo $sp_snap ? esc_html( wp_date( 'M j, g:i A', strtotime( $sp_snap ) ) ) : '—'; ?></span>
			</div>
			<?php if ( ! empty( $sp_stats ) ) : ?>
				<button type="button" class="sp-btn sp-btn-outline sp-btn-sm sp-clear-profiler-btn sp-mt-8" style="width:100%;">
					<span class="dashicons dashicons-trash"></span> <?php echo esc_html__( 'Clear Data', 'sitepulse' ); ?>
				</button>
			<?php endif; ?>
		</div>
	</div>
</div>

</div><!-- /sp-zone--health -->

<div>
	<div class="sp-zone-header sp-zone-header--info">
		<span class="dashicons dashicons-info-outline"></span>
		<span class="sp-zone-title"><?php /* translators: %d: number of seconds */ echo esc_html( sprintf( __( 'Figures cover the last 24 hours, slowest first. Active means the callback ran recently; Inactive means it has not run in the last %d seconds.', 'sitepulse' ), SITEPULSE_SETTINGS_PROFILER_INACTIVE_AFTER_SECONDS ) ); ?></span>
	</div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════════
     ZONE 2: Event Footprint
     ═══════════════════════════════════════════════════════════════════════ -->
<div class="sp-zone sp-zone--infra">
	<div class="sp-zone-header">
		<span class="dashicons dashicons-performance"></span>
		<span class="sp-zone-title"><?php echo esc_html__( 'Activity Details', 'sitepulse' ); ?></span>
	</div>

<div class="sp-card sp-mb-16">
	<div class="sp-card-body sp-p-0">
		<?php if ( ! empty( $sp_stats ) ) : ?>
			<?php
			// Slowest first: own time per page load over the last 24 hours
			usort( $sp_stats, function( $a, $b ) {
				return $b['load_ms'] <=> $a['load_ms'];
			});
			?>
			<div class="sp-table-responsive">
				<table class="sp-table sp-table-hover">
					<thead>
						<tr>
							<th><?php echo esc_html__( 'Source', 'sitepulse' ); ?></th>
							<th><?php echo esc_html__( 'Hook', 'sitepulse' ); ?></th>
							<th><?php echo esc_html__( 'File', 'sitepulse' ); ?></th>
							<th><?php echo esc_html__( 'Signature', 'sitepulse' ); ?></th>
							<th><?php echo esc_html__( 'Calls', 'sitepulse' ); ?></th>
							<th title="<?php echo esc_attr__( 'Time spent in this code itself on each page load it ran on', 'sitepulse' ); ?>"><?php echo esc_html__( 'Per Page Load', 'sitepulse' ); ?></th>
							<th><?php echo esc_html__( 'Current Load Time', 'sitepulse' ); ?></th>
							<th><?php echo esc_html__( 'Avg Time', 'sitepulse' ); ?></th>
							<th><?php echo esc_html__( 'Status', 'sitepulse' ); ?></th>
							<th><?php echo esc_html__( 'Last run', 'sitepulse' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php
						// Every row is on the page; those after the first 50 wait for "Show all".
						$sp_row = 0;
						foreach ( $sp_stats as $footprint ) :
							$sp_row++;
							$load_time = isset( $footprint['current_load_time'] ) ? (float) $footprint['current_load_time'] : 0;
							$fp_calls = isset( $footprint['calls'] ) ? (int) $footprint['calls'] : 1;
							$fp_avg = round( (float) $footprint['avg_ms'], 1 );
							$fp_load = (float) $footprint['load_ms'];
						?>
						<tr<?php echo $sp_row > 50 ? ' hidden' : ''; ?>>
							<td class="sp-text-xs sp-fw-500"><?php echo esc_html( isset( $footprint['source'] ) ? $footprint['source'] : '—' ); ?></td>
							<td class="sp-cell-mono sp-text-xs sp-cell-truncate" style="max-width:140px;" title="<?php echo esc_attr( isset( $footprint['hook'] ) ? $footprint['hook'] : '' ); ?>"><?php echo esc_html( isset( $footprint['hook'] ) ? $footprint['hook'] : '—' ); ?></td>
							<td class="sp-cell-mono sp-text-xs sp-cell-truncate" style="max-width:140px;" title="<?php echo esc_attr( isset( $footprint['fileline'] ) ? $footprint['fileline'] : '' ); ?>"><?php echo esc_html( isset( $footprint['fileline'] ) ? $footprint['fileline'] : '—' ); ?></td>
							<td class="sp-cell-mono sp-text-xs sp-cell-truncate" style="max-width:140px;" title="<?php echo esc_attr( isset( $footprint['sig'] ) ? $footprint['sig'] : '' ); ?>"><?php echo esc_html( isset( $footprint['sig'] ) ? $footprint['sig'] : '—' ); ?></td>
							<td class="sp-text-center"><?php echo esc_html( $fp_calls ); ?></td>
							<td>
								<span class="sp-badge <?php echo $fp_load > 1000 ? 'sp-badge-danger' : ( $fp_load > 500 ? 'sp-badge-warning' : 'sp-badge-success' ); ?>">
									<?php echo esc_html( Sitepulse_Utils::format_time( $fp_load, 'ms' ) ); ?>
								</span>
							</td>
							<td class="sp-text-center">
								<?php
								// Microseconds to seconds
								if ( $load_time > 1000 ) {
									$load_time = round( $load_time / 1000, 1 );
									$unit = 's';
								} else {
									$unit = 'ms';
								}

								echo esc_html( round( $load_time, 1 ) );
								?>
								<span class="sp-text-xs sp-text-muted"><?php echo esc_html( $unit ); ?></span></td>
							<td>
								<span class="sp-badge <?php echo $fp_avg > 500 ? 'sp-badge-danger' : ( $fp_avg > 100 ? 'sp-badge-warning' : 'sp-badge-success' ); ?>">
									<?php echo esc_html( $fp_avg ); ?>ms
								</span>
							</td>
							<td>
								<?php
								if ( isset( $footprint['key'] ) ) {
									// Check activity status
									$is_active = Sitepulse_Profiler::is_active( $footprint['key'] );

									if ( $is_active ) : ?>
										<span class="sp-badge sp-badge-success">
											<?php echo esc_html__( 'Active', 'sitepulse' ); ?>
										</span>
									<?php else : ?>
										<span class="sp-badge sp-badge-neutral">
											<?php echo esc_html__( 'Inactive since ' . SITEPULSE_SETTINGS_PROFILER_INACTIVE_AFTER_SECONDS . 's', 'sitepulse' ); ?>
										</span>
									<?php endif; ?>

								<?php
								} else {
								?>
									<span class="sp-badge sp-badge-warning">
										<?php echo esc_html__( 'Unknown', 'sitepulse' ); ?>
									</span>
								<?php } ?>
							</td>
							<td>
								<?php
									if ( isset( $footprint['date_time'] ) ) {
										// time ago format
										$date_time = date_create_immutable(
											$footprint['date_time'],
											wp_timezone()
										);

										$time_ago = human_time_diff( $date_time->getTimestamp(), time() );
										echo esc_html( $time_ago . ' ago' );
									}
								?>
								<br>
								<small>
									<?php 
										if ( isset( $footprint['current_url'] ) && ! empty( $footprint['current_url'] ) ) {
											// limit characters
											echo esc_html( mb_strimwidth( $footprint['current_url'], 0, 30, '...' ) ); 
										}
									?>
								</small>
							</td>
						</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<?php if ( $sp_row > 50 ) : ?>
				<div class="sp-show-all-rows-bar">
					<button type="button" class="sp-btn sp-btn-outline sp-btn-sm sp-show-all-rows">
						<?php /* translators: %d: number of rows */ echo esc_html( sprintf( __( 'Show all %d', 'sitepulse' ), $sp_row ) ); ?>
					</button>
				</div>
			<?php endif; ?>
		<?php else : ?>
			<div class="sp-empty" style="padding: 48px;">
				<div class="sp-empty-icon"><span class="dashicons dashicons-performance" style="font-size:36px;width:36px;height:36px;color:var(--sp-info);"></span></div>
				<p class="sp-empty-title"><?php echo esc_html__( 'No Activity in the Last 24 Hours', 'sitepulse' ); ?></p>
				<p class="sp-empty-desc"><?php echo esc_html__( 'Make sure the Performance Monitor is on, then visit a few pages of your site to see what runs behind the scenes.', 'sitepulse' ); ?></p>
			</div>
		<?php endif; ?>
	</div>
</div>

</div><!-- /sp-zone--infra -->
