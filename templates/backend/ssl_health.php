<?php
/**
 * Certificate check in the System Information of the Advanced dashboard.
 *
 * @package SitePulse
 *
 * @var array $sp_ssl_health See Sitepulse_SSL_Health::view().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sp_ssl_health_badges = array(
	'success' => 'badge bg-success',
	'danger'  => 'badge bg-danger',
	'neutral' => 'badge bg-secondary',
);
?>
<div class="sp-detail-item" id="sitepulse-ssl-health">
	<div class="sp-detail-main">
		<div class="sp-detail-info">
			<div class="sp-detail-title"><?php echo esc_html__( 'Secure connections', 'sitepulse' ); ?></div>
			<?php foreach ( $sp_ssl_health['rows'] as $sp_ssl_health_row ) : ?>
				<div class="sp-detail-meta"><span class="<?php echo esc_attr( $sp_ssl_health_badges[ $sp_ssl_health_row['tone'] ] ); ?>"><?php echo esc_html( $sp_ssl_health_row['label'] ); ?></span> <strong><?php echo esc_html( $sp_ssl_health_row['title'] ); ?></strong> <?php echo esc_html( $sp_ssl_health_row['detail'] ); ?></div>
				<?php if ( '' !== $sp_ssl_health_row['message'] ) : ?>
					<div class="sp-detail-meta font-monospace"><?php echo esc_html( $sp_ssl_health_row['message'] ); ?></div>
				<?php endif; ?>
			<?php endforeach; ?>
			<div class="sp-detail-meta"><?php echo esc_html( $sp_ssl_health['note'] ); ?> <?php echo esc_html__( 'This server asks the site and api.wordpress.org for one page each and verifies their certificates. The result stays on this site.', 'sitepulse' ); ?></div>
			<a class="btn btn-sm btn-outline-secondary mt-2" href="<?php echo esc_url( $sp_ssl_health['url'] ); ?>"><?php echo esc_html__( 'Check now', 'sitepulse' ); ?></a>
		</div>
	</div>
</div>
