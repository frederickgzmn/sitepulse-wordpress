<?php
/**
 * Certificate check on the Simple dashboard's Site Information.
 *
 * @package SitePulse
 *
 * @var array $sp_ssl_health See Sitepulse_SSL_Health::view().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sp_ssl_health_badges = array(
	'success' => 'sp-badge sp-badge-success',
	'danger'  => 'sp-badge sp-badge-danger',
	'neutral' => 'sp-badge sp-badge-neutral',
);
?>
<div class="sp-card sp-mb-16" id="sitepulse-ssl-health">
	<div class="sp-card-header">
		<h3 class="sp-card-title"><span class="dashicons dashicons-lock"></span> <?php echo esc_html__( 'Secure Connections', 'sitepulse' ); ?></h3>
	</div>
	<div class="sp-card-body">
		<?php foreach ( $sp_ssl_health['rows'] as $sp_ssl_health_row ) : ?>
			<div class="sp-flex sp-justify-between sp-gap-16 sp-mb-8">
				<div>
					<p class="sp-text-sm sp-fw-500 sp-mb-0"><?php echo esc_html( $sp_ssl_health_row['title'] ); ?></p>
					<p class="sp-text-sm sp-mb-0"><?php echo esc_html( $sp_ssl_health_row['detail'] ); ?></p>
					<?php if ( '' !== $sp_ssl_health_row['message'] ) : ?>
						<p class="sp-text-xs sp-mono sp-mb-0"><?php echo esc_html( $sp_ssl_health_row['message'] ); ?></p>
					<?php endif; ?>
				</div>
				<div><span class="<?php echo esc_attr( $sp_ssl_health_badges[ $sp_ssl_health_row['tone'] ] ); ?>"><?php echo esc_html( $sp_ssl_health_row['label'] ); ?></span></div>
			</div>
		<?php endforeach; ?>
		<div class="sp-flex sp-justify-between sp-items-center sp-gap-16">
			<p class="sp-text-xs sp-text-muted sp-mb-0"><?php echo esc_html( $sp_ssl_health['note'] ); ?> <?php echo esc_html__( 'This server asks the site and api.wordpress.org for one page each and verifies their certificates. The result stays on this site.', 'sitepulse' ); ?></p>
			<a class="sp-btn sp-btn-outline sp-btn-sm" href="<?php echo esc_url( $sp_ssl_health['url'] ); ?>"><?php echo esc_html__( 'Check now', 'sitepulse' ); ?></a>
		</div>
	</div>
</div>
