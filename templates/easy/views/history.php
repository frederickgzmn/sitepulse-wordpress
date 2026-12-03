<?php
/**
 * Easy Mode — Performance History view: the slowest hooks and external requests of each of the
 * last 30 days, and two days side by side.
 *
 * @package SitePulse
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sp_history         = Sitepulse_Performance_History::view( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only choice of the two days to compare.
$sp_history_days    = $sp_history['days'];
$sp_history_compare = $sp_history['compare'];
?>

<div class="sp-page-header sp-dashboard-header">
	<div class="sp-dashboard-header-left">
		<h2 class="sp-page-title"><?php echo esc_html__( 'Performance History', 'sitepulse' ); ?></h2>
		<p class="sp-page-subtitle"><?php echo esc_html__( 'The slowest hooks and external requests of each day, for the last 30 days. Kept on this site only.', 'sitepulse' ); ?></p>
	</div>
</div>

<?php if ( empty( $sp_history_days ) ) : ?>
<div class="sp-card sp-mb-16">
	<div class="sp-empty" style="padding:32px;">
		<div class="sp-empty-icon"><span class="dashicons dashicons-clock" style="color:var(--sp-info);"></span></div>
		<p class="sp-empty-title"><?php echo esc_html__( 'No history yet', 'sitepulse' ); ?></p>
		<p class="sp-empty-desc"><?php echo esc_html__( 'While monitoring is on, SitePulse notes the slowest hooks and external requests once an hour. The first day appears here after the site has had some page loads.', 'sitepulse' ); ?></p>
	</div>
</div>
<?php else : ?>

<div class="sp-card sp-mb-16">
	<div class="sp-card-header">
		<div>
			<h3 class="sp-card-title">
				<span class="dashicons dashicons-chart-area"></span>
				<?php echo esc_html__( 'Day by day', 'sitepulse' ); ?>
			</h3>
			<p class="sp-card-subtitle"><?php echo esc_html__( 'Each day keeps its slowest hour: the time of its slowest hook per page load and of its slowest external request.', 'sitepulse' ); ?></p>
		</div>
		<span class="sp-badge sp-badge-info">
			<?php
			/* translators: %d: number of days */
			echo esc_html( sprintf( _n( '%d day', '%d days', count( $sp_history_days ), 'sitepulse' ), count( $sp_history_days ) ) );
			?>
		</span>
	</div>
	<div class="sp-card-body sp-p-0" style="max-height:420px; overflow-y:auto;">
		<?php foreach ( $sp_history_days as $sp_history_day ) : ?>
			<div class="sp-list-item sp-history-item" style="padding:10px 20px;">
				<div style="min-width:64px;">
					<span class="sp-text-xs sp-fw-600"><?php echo esc_html( $sp_history_day['label'] ); ?></span>
				</div>
				<div class="sp-list-item-body"></div>
				<div class="sp-flex sp-gap-8 sp-items-center">
					<span class="sp-badge sp-badge-warning"><?php echo esc_html__( 'Hook:', 'sitepulse' ); ?> <?php echo esc_html( Sitepulse_Utils::format_time( $sp_history_day['hooks']['max_time'] ) ); ?></span>
					<span class="sp-badge sp-badge-info"><?php echo esc_html__( 'Request:', 'sitepulse' ); ?> <?php echo esc_html( Sitepulse_Utils::format_time( $sp_history_day['requests']['max_time'] ) ); ?></span>
				</div>
			</div>
		<?php endforeach; ?>
	</div>
</div>

	<?php if ( null !== $sp_history_compare ) : ?>
<div class="sp-card sp-mb-16" id="sp-history-compare">
	<div class="sp-card-header">
		<div>
			<h3 class="sp-card-title">
				<span class="dashicons dashicons-columns"></span>
				<?php echo esc_html__( 'Compare two days', 'sitepulse' ); ?>
			</h3>
			<p class="sp-card-subtitle"><?php echo esc_html__( 'See what was slowest on each day, for example before and after an update.', 'sitepulse' ); ?></p>
		</div>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="sp-flex sp-gap-8 sp-items-center sp-date-filters">
			<input type="hidden" name="page" value="wpsp_sitepulse">
			<input type="hidden" name="sp_view" value="history">
			<label class="screen-reader-text" for="sp-history-date-a"><?php echo esc_html__( 'Day', 'sitepulse' ); ?></label>
			<select name="sp_date_a" id="sp-history-date-a" class="sp-form-control sp-form-control-sm" style="max-width:130px;">
				<?php foreach ( $sp_history_days as $sp_history_date => $sp_history_day ) : ?>
					<option value="<?php echo esc_attr( $sp_history_date ); ?>"<?php selected( $sp_history_date, $sp_history_compare['a'] ); ?>><?php echo esc_html( $sp_history_day['label'] ); ?></option>
				<?php endforeach; ?>
			</select>
			<span class="sp-text-muted sp-text-xs"><?php echo esc_html__( 'compared with', 'sitepulse' ); ?></span>
			<label class="screen-reader-text" for="sp-history-date-b"><?php echo esc_html__( 'Day to compare with', 'sitepulse' ); ?></label>
			<select name="sp_date_b" id="sp-history-date-b" class="sp-form-control sp-form-control-sm" style="max-width:130px;">
				<?php foreach ( $sp_history_days as $sp_history_date => $sp_history_day ) : ?>
					<option value="<?php echo esc_attr( $sp_history_date ); ?>"<?php selected( $sp_history_date, $sp_history_compare['b'] ); ?>><?php echo esc_html( $sp_history_day['label'] ); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="submit" class="sp-btn sp-btn-outline sp-btn-sm"><?php echo esc_html__( 'Compare', 'sitepulse' ); ?></button>
		</form>
	</div>
	<div class="sp-card-body">
		<p class="sp-text-sm" style="margin:0 0 4px;">
			<strong><?php echo esc_html__( 'Slowest hook:', 'sitepulse' ); ?></strong>
			<?php echo esc_html( Sitepulse_Performance_History::change_text( $sp_history_compare['hooks'], $sp_history_days[ $sp_history_compare['a'] ]['label'], $sp_history_days[ $sp_history_compare['b'] ]['label'] ) ); ?>
		</p>
		<p class="sp-text-sm" style="margin:0 0 16px;">
			<strong><?php echo esc_html__( 'Slowest external request:', 'sitepulse' ); ?></strong>
			<?php echo esc_html( Sitepulse_Performance_History::change_text( $sp_history_compare['requests'], $sp_history_days[ $sp_history_compare['a'] ]['label'], $sp_history_days[ $sp_history_compare['b'] ]['label'] ) ); ?>
		</p>
		<div class="sp-grid sp-grid-2">
			<?php foreach ( array( $sp_history_compare['a'], $sp_history_compare['b'] ) as $sp_history_date ) : ?>
				<div class="sp-history-compare-day" data-date="<?php echo esc_attr( $sp_history_date ); ?>">
					<h4 class="sp-text-sm sp-fw-600" style="margin:0 0 8px;"><?php echo esc_html( $sp_history_days[ $sp_history_date ]['label'] ); ?></h4>

					<p class="sp-text-xs sp-text-muted" style="margin:0 0 4px;"><?php echo esc_html__( 'Slowest hooks, per page load', 'sitepulse' ); ?></p>
					<?php if ( empty( $sp_history_days[ $sp_history_date ]['hooks']['top_5'] ) ) : ?>
						<p class="sp-text-xs sp-history-nothing"><?php echo esc_html__( 'No hooks recorded on this day.', 'sitepulse' ); ?></p>
					<?php endif; ?>
					<?php foreach ( $sp_history_days[ $sp_history_date ]['hooks']['top_5'] as $sp_history_entry ) : ?>
						<div class="sp-list-item" style="padding:6px 0;">
							<div class="sp-list-item-body"><p class="sp-list-item-title sp-text-xs" style="word-break:break-word;"><?php echo esc_html( Sitepulse_Performance_History::hook_label( $sp_history_entry ) ); ?></p></div>
							<span class="sp-badge sp-badge-warning"><?php echo esc_html( Sitepulse_Utils::format_time( isset( $sp_history_entry['time'] ) && is_numeric( $sp_history_entry['time'] ) ? $sp_history_entry['time'] : 0 ) ); ?></span>
						</div>
					<?php endforeach; ?>

					<p class="sp-text-xs sp-text-muted" style="margin:12px 0 4px;"><?php echo esc_html__( 'Slowest external requests', 'sitepulse' ); ?></p>
					<?php if ( empty( $sp_history_days[ $sp_history_date ]['requests']['top_5'] ) ) : ?>
						<p class="sp-text-xs sp-history-nothing"><?php echo esc_html__( 'No external requests recorded on this day.', 'sitepulse' ); ?></p>
					<?php endif; ?>
					<?php foreach ( $sp_history_days[ $sp_history_date ]['requests']['top_5'] as $sp_history_entry ) : ?>
						<div class="sp-list-item" style="padding:6px 0;">
							<div class="sp-list-item-body"><p class="sp-list-item-title sp-text-xs" style="word-break:break-word;"><?php echo esc_html( Sitepulse_Performance_History::request_label( $sp_history_entry ) ); ?></p></div>
							<span class="sp-badge sp-badge-info"><?php echo esc_html( Sitepulse_Utils::format_time( isset( $sp_history_entry['elapsed'] ) && is_numeric( $sp_history_entry['elapsed'] ) ? $sp_history_entry['elapsed'] : 0 ) ); ?></span>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endforeach; ?>
		</div>
	</div>
</div>
	<?php endif; ?>
<?php endif; ?>
