<?php
/**
 * Easy Mode — Database Queries view: the switch of the query monitor, what it writes and records,
 * and the recorded page loads with their slow and repeated queries.
 *
 * @package SitePulse
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sp_sql        = Sitepulse_Sql_Monitor::view( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: the outcome of a button, shown as a notice.
$sp_sql_status = $sp_sql['status'];
$sp_sql_stats  = $sp_sql['statistics'];
$sp_sql_states = array(
	'on'          => array( 'sp-badge-success', __( 'On', 'sitepulse' ) ),
	'off'         => array( 'sp-badge-neutral', __( 'Off', 'sitepulse' ) ),
	'unavailable' => array( 'sp-badge-danger', __( 'Unavailable', 'sitepulse' ) ),
);
$sp_sql_state  = $sp_sql_states[ $sp_sql['state'] ];
?>

<div class="sp-page-header sp-dashboard-header">
	<div class="sp-dashboard-header-left">
		<h2 class="sp-page-title"><?php echo esc_html__( 'Database Queries', 'sitepulse' ); ?></h2>
		<p class="sp-page-subtitle"><?php echo esc_html__( 'Slow and repeated database queries on your wp-admin pages and on the pages you analyze. Recorded on this site only.', 'sitepulse' ); ?></p>
	</div>
</div>

<?php if ( null !== $sp_sql['notice'] ) : ?>
<div class="sp-alert sp-alert-<?php echo esc_attr( $sp_sql['notice']['type'] ); ?> sp-mb-16" id="sp-sql-notice" role="status">
	<span class="dashicons dashicons-info"></span>
	<div><?php echo esc_html( $sp_sql['notice']['text'] ); ?></div>
</div>
<?php endif; ?>

<div class="sp-card sp-mb-16" id="sp-sql-setup">
	<div class="sp-card-header">
		<div>
			<h3 class="sp-card-title">
				<span class="dashicons dashicons-database"></span>
				<?php echo esc_html__( 'Query monitoring', 'sitepulse' ); ?>
			</h3>
			<p class="sp-card-subtitle" id="sp-sql-status" data-reason="<?php echo esc_attr( $sp_sql_status['reason'] ); ?>"><?php echo esc_html( $sp_sql_status['message'] ); ?></p>
		</div>
		<span class="sp-badge <?php echo esc_attr( $sp_sql_state[0] ); ?>" id="sp-sql-state"><?php echo esc_html( $sp_sql_state[1] ); ?></span>
	</div>
	<div class="sp-card-body">
		<p class="sp-text-sm" style="margin:0 0 8px;">
			<strong><?php echo esc_html__( 'What turning it on changes:', 'sitepulse' ); ?></strong>
			<?php echo esc_html__( 'to time database queries, SitePulse adds one file to your site, wp-content/db.php. It is a copy of the file inc/drop-ins/db.php of the SitePulse plugin, and WordPress loads a file with that name before it connects to the database. Your database and wp-config.php are not changed. SitePulse removes the file when you turn query monitoring off, and when you deactivate or delete SitePulse. While query monitoring is on, SitePulse keeps the file in place: it puts it back when it is missing and replaces it when an update of SitePulse brings a newer one. Deactivating SitePulse turns query monitoring off, so after you activate SitePulse again nothing is written until you turn it on here. If another plugin already uses wp-content/db.php, SitePulse leaves that file alone and query monitoring stays unavailable.', 'sitepulse' ); ?>
		</p>
		<p class="sp-text-sm" style="margin:0 0 16px;">
			<strong><?php echo esc_html__( 'What is recorded:', 'sitepulse' ); ?></strong>
			<?php echo esc_html__( 'only wp-admin pages opened by an administrator, and Page Analysis runs. For each of those page loads SitePulse keeps how many queries ran and how long they took, up to 20 slow queries (slower than 100 ms) and up to 10 groups of repeated queries, each with its kind of statement (SELECT, UPDATE and so on), its duration and the code that ran it. Table names and values are left out, because they can hold personal data. The last 50 page loads stay in the database of this site and are not sent to SitePulse or anywhere else.', 'sitepulse' ); ?>
		</p>
		<?php foreach ( $sp_sql['buttons'] as $sp_sql_do => $sp_sql_label ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sp-sql-form" style="display:inline-block;margin:0 8px 0 0;">
				<input type="hidden" name="action" value="<?php echo esc_attr( Sitepulse_Sql_Monitor::ACTION ); ?>">
				<input type="hidden" name="sp_sql_do" value="<?php echo esc_attr( $sp_sql_do ); ?>">
				<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( Sitepulse_Sql_Monitor::ACTION ) ); ?>">
				<button type="submit" class="sp-btn sp-btn-sm <?php echo 'enable' === $sp_sql_do ? 'sp-btn-primary' : 'sp-btn-outline'; ?>"><?php echo esc_html( $sp_sql_label ); ?></button>
			</form>
		<?php endforeach; ?>
	</div>
</div>

<?php if ( 0 === $sp_sql_stats['requests'] ) : ?>
<div class="sp-card sp-mb-16" id="sp-sql-empty">
	<div class="sp-empty" style="padding:32px;">
		<div class="sp-empty-icon"><span class="dashicons dashicons-database" style="color:var(--sp-info);"></span></div>
		<p class="sp-empty-title"><?php echo esc_html__( 'No page loads recorded yet', 'sitepulse' ); ?></p>
		<p class="sp-empty-desc"><?php echo $sp_sql_status['enabled'] ? esc_html__( 'Open a few wp-admin pages or run a Page Analysis, then come back here.', 'sitepulse' ) : esc_html__( 'Turn query monitoring on to see which database queries are slow or run more than once.', 'sitepulse' ); ?></p>
	</div>
</div>
<?php else : ?>

	<?php
	$sp_sql_cards = array(
		array( 'dashicons-admin-page', 'info', number_format_i18n( $sp_sql_stats['requests'] ), __( 'Page loads recorded', 'sitepulse' ) ),
		array( 'dashicons-database', 'accent', number_format_i18n( $sp_sql_stats['avg_queries'] ), __( 'Queries per page load', 'sitepulse' ) ),
		array( 'dashicons-clock', 'accent', Sitepulse_Utils::format_time( $sp_sql_stats['avg_time'] ), __( 'Database time per page load', 'sitepulse' ) ),
		array( 'dashicons-warning', $sp_sql_stats['slow'] > 0 ? 'warning' : 'success', number_format_i18n( $sp_sql_stats['slow'] ), __( 'Slow queries', 'sitepulse' ) ),
	);
	?>
<div class="sp-grid sp-grid-4 sp-mb-16" id="sp-sql-statistics">
	<?php foreach ( $sp_sql_cards as $sp_sql_card ) : ?>
		<div class="sp-card sp-card--metric">
			<?php
			list( $metric_icon, $metric_color, $metric_value, $metric_label ) = $sp_sql_card;
			$metric_trend = '';
			require __DIR__ . '/../partials/metric-card.php';
			?>
		</div>
	<?php endforeach; ?>
</div>

	<?php if ( $sp_sql['partial'] ) : ?>
<div class="sp-alert sp-alert-warning sp-mb-16" id="sp-sql-partial">
	<span class="dashicons dashicons-info"></span>
	<div>
		<strong><?php echo esc_html__( 'Some page loads were recorded in part.', 'sitepulse' ); ?></strong>
		<?php echo esc_html__( 'A page load with more than 2,000 queries, or with very long ones, is counted in full, but only its first queries are looked at. Its slow and repeated queries below are the ones found among those.', 'sitepulse' ); ?>
	</div>
</div>
	<?php endif; ?>

<div class="sp-card sp-mb-16" id="sp-sql-requests">
	<div class="sp-card-header">
		<div>
			<h3 class="sp-card-title">
				<span class="dashicons dashicons-list-view"></span>
				<?php echo esc_html__( 'Recent page loads', 'sitepulse' ); ?>
			</h3>
			<p class="sp-card-subtitle"><?php echo esc_html__( 'The newest first. A page load without slow or repeated queries is listed when it is a wp-admin screen.', 'sitepulse' ); ?></p>
		</div>
	</div>
	<div class="sp-card-body sp-p-0">
		<div class="sp-table-responsive">
			<table class="sp-table sp-table-hover">
				<thead>
					<tr>
						<th><?php echo esc_html__( 'When', 'sitepulse' ); ?></th>
						<th><?php echo esc_html__( 'Page', 'sitepulse' ); ?></th>
						<th><?php echo esc_html__( 'Queries', 'sitepulse' ); ?></th>
						<th><?php echo esc_html__( 'Database time', 'sitepulse' ); ?></th>
						<th><?php echo esc_html__( 'Slow', 'sitepulse' ); ?></th>
						<th><?php echo esc_html__( 'Repeated', 'sitepulse' ); ?></th>
						<th><?php echo esc_html__( 'Slowest query', 'sitepulse' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $sp_sql['requests'] as $sp_sql_request ) : ?>
						<tr class="sp-sql-request">
							<td class="sp-text-xs sp-text-muted"><?php echo esc_html( $sp_sql_request['when'] ); ?></td>
							<td class="sp-cell-mono sp-text-xs" style="word-break:break-all;"><?php echo esc_html( $sp_sql_request['url'] ); ?></td>
							<td><?php echo esc_html( number_format_i18n( $sp_sql_request['queries'] ) ); ?><?php echo $sp_sql_request['partial'] ? ' <span class="sp-badge sp-badge-warning">' . esc_html__( 'in part', 'sitepulse' ) . '</span>' : ''; ?></td>
							<td><?php echo esc_html( Sitepulse_Utils::format_time( $sp_sql_request['time'] ) ); ?></td>
							<td><span class="sp-badge <?php echo $sp_sql_request['slow'] > 0 ? 'sp-badge-danger' : 'sp-badge-success'; ?>"><?php echo esc_html( number_format_i18n( $sp_sql_request['slow'] ) ); ?></span></td>
							<td><span class="sp-badge <?php echo $sp_sql_request['repeated'] > 0 ? 'sp-badge-warning' : 'sp-badge-success'; ?>"><?php echo esc_html( number_format_i18n( $sp_sql_request['repeated'] ) ); ?></span></td>
							<td class="sp-text-xs"><?php echo esc_html( null === $sp_sql_request['slowest'] ? '—' : implode( ' · ', array_filter( array( Sitepulse_Utils::format_time( $sp_sql_request['slowest']['time'] ), $sp_sql_request['slowest']['type'], $sp_sql_request['slowest']['caller'] ) ) ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>
</div>

<div class="sp-card sp-mb-16" id="sp-sql-slow">
	<div class="sp-card-header">
		<div>
			<h3 class="sp-card-title">
				<span class="dashicons dashicons-warning"></span>
				<?php echo esc_html__( 'Slow queries', 'sitepulse' ); ?>
			</h3>
			<p class="sp-card-subtitle"><?php echo esc_html__( 'Queries that took longer than 100 ms, the slowest first, with the code that ran them. The time covers the whole query call: sending the query and reading its result.', 'sitepulse' ); ?></p>
		</div>
	</div>
	<div class="sp-card-body sp-p-0">
		<?php if ( empty( $sp_sql['slow'] ) ) : ?>
			<p class="sp-text-sm sp-text-muted sp-sql-nothing" style="padding:16px 20px;margin:0;"><?php echo esc_html__( 'No slow queries in the recorded page loads.', 'sitepulse' ); ?></p>
		<?php else : ?>
			<div class="sp-table-responsive">
				<table class="sp-table sp-table-hover">
					<thead>
						<tr>
							<th><?php echo esc_html__( 'Duration', 'sitepulse' ); ?></th>
							<th><?php echo esc_html__( 'Statement', 'sitepulse' ); ?></th>
							<th><?php echo esc_html__( 'Run by', 'sitepulse' ); ?></th>
							<th><?php echo esc_html__( 'Page', 'sitepulse' ); ?></th>
							<th><?php echo esc_html__( 'When', 'sitepulse' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $sp_sql['slow'] as $sp_sql_row ) : ?>
							<tr class="sp-sql-slow-row">
								<td><span class="sp-badge <?php echo $sp_sql_row['time'] > 1 ? 'sp-badge-danger' : 'sp-badge-warning'; ?>"><?php echo esc_html( Sitepulse_Utils::format_time( $sp_sql_row['time'] ) ); ?></span></td>
								<td class="sp-cell-mono sp-text-xs"><?php echo esc_html( $sp_sql_row['type'] ); ?></td>
								<td class="sp-cell-mono sp-text-xs" style="word-break:break-all;"><?php echo esc_html( '' === $sp_sql_row['caller'] ? '—' : $sp_sql_row['caller'] ); ?></td>
								<td class="sp-cell-mono sp-text-xs" style="word-break:break-all;"><?php echo esc_html( $sp_sql_row['url'] ); ?></td>
								<td class="sp-text-xs sp-text-muted"><?php echo esc_html( $sp_sql_row['when'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
	</div>
</div>

<div class="sp-card sp-mb-16" id="sp-sql-repeated">
	<div class="sp-card-header">
		<div>
			<h3 class="sp-card-title">
				<span class="dashicons dashicons-controls-repeat"></span>
				<?php echo esc_html__( 'Repeated queries', 'sitepulse' ); ?>
			</h3>
			<p class="sp-card-subtitle"><?php echo esc_html__( 'The same query run more than once in one page load, the most repeated first. Code that asks the database the same question again and again can often keep the answer instead.', 'sitepulse' ); ?></p>
		</div>
	</div>
	<div class="sp-card-body sp-p-0">
		<?php if ( empty( $sp_sql['repeated'] ) ) : ?>
			<p class="sp-text-sm sp-text-muted sp-sql-nothing" style="padding:16px 20px;margin:0;"><?php echo esc_html__( 'No repeated queries in the recorded page loads.', 'sitepulse' ); ?></p>
		<?php else : ?>
			<div class="sp-table-responsive">
				<table class="sp-table sp-table-hover">
					<thead>
						<tr>
							<th><?php echo esc_html__( 'Times run', 'sitepulse' ); ?></th>
							<th><?php echo esc_html__( 'Total time', 'sitepulse' ); ?></th>
							<th><?php echo esc_html__( 'Statement', 'sitepulse' ); ?></th>
							<th><?php echo esc_html__( 'Run by', 'sitepulse' ); ?></th>
							<th><?php echo esc_html__( 'Page', 'sitepulse' ); ?></th>
							<th><?php echo esc_html__( 'When', 'sitepulse' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $sp_sql['repeated'] as $sp_sql_row ) : ?>
							<tr class="sp-sql-repeated-row">
								<td><span class="sp-badge sp-badge-warning"><?php echo esc_html( number_format_i18n( $sp_sql_row['count'] ) ); ?>&times;</span></td>
								<td><?php echo esc_html( Sitepulse_Utils::format_time( $sp_sql_row['time'] ) ); ?></td>
								<td class="sp-cell-mono sp-text-xs"><?php echo esc_html( $sp_sql_row['type'] ); ?></td>
								<td class="sp-cell-mono sp-text-xs" style="word-break:break-all;"><?php echo esc_html( '' === $sp_sql_row['caller'] ? '—' : $sp_sql_row['caller'] ); ?></td>
								<td class="sp-cell-mono sp-text-xs" style="word-break:break-all;"><?php echo esc_html( $sp_sql_row['url'] ); ?></td>
								<td class="sp-text-xs sp-text-muted"><?php echo esc_html( $sp_sql_row['when'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
	</div>
</div>
<?php endif; ?>
