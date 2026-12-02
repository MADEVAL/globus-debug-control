<?php
/**
 * Cross-promo card for the BotBlocker Security plugin.
 *
 * Rendered from the section navigation when GDC_PROMO_ENABLED is true.
 *
 * @package GlobusDebugControl
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$gdc_promo_url  = 'https://wordpress.org/plugins/botblocker-security/';
$gdc_promo_logo = GDC_ASSETS_URL . 'img/botblocker-security.webp';
?>
<div class="gdc-promo">
	<div class="gdc-promo-eyebrow"><?php esc_html_e( 'Also from GLOBUS.studio', 'globus-debug-control' ); ?></div>
	<a class="gdc-promo-logo" href="<?php echo esc_url( $gdc_promo_url ); ?>" target="_blank" rel="noopener noreferrer">
		<img src="<?php echo esc_url( $gdc_promo_logo ); ?>" width="360" height="100" alt="<?php esc_attr_e( 'BotBlocker Security', 'globus-debug-control' ); ?>" loading="lazy" decoding="async" />
	</a>
	<p class="gdc-promo-text"><?php esc_html_e( 'Complete security platform for WordPress.', 'globus-debug-control' ); ?></p>
	<a class="gdc-btn gdc-btn--pri gdc-btn--block gdc-promo-cta" href="<?php echo esc_url( $gdc_promo_url ); ?>" target="_blank" rel="noopener noreferrer">
		<?php echo GDC_UI::icon( 'shieldCheck' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
		<span><?php esc_html_e( 'Get BotBlocker Security', 'globus-debug-control' ); ?></span>
	</a>
	<div class="gdc-promo-meta"><?php esc_html_e( 'Free on WordPress.org', 'globus-debug-control' ); ?></div>
</div>
