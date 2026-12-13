<?php
/**
 * Settings page view.
 *
 * @package Custom_404_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$c4p_tab    = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$active_tab = empty( $c4p_tab ) ? 'global-redirect' : $c4p_tab;

?>

<div class="wrap">
	<h1><?php esc_html_e( 'Settings', 'custom-404-pro' ); ?></h1>
	<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Settings sections', 'custom-404-pro' ); ?>">
		<?php
		foreach (
			array(
				'global-redirect' => __( 'Redirect', 'custom-404-pro' ),
				'general'         => __( 'General', 'custom-404-pro' ),
			) as $c4p_tab_slug => $c4p_tab_label
		) :
			$c4p_is_active = $c4p_tab_slug === $active_tab;
			?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=c4p-settings&tab=' . $c4p_tab_slug ) ); ?>" class="nav-tab<?php echo $c4p_is_active ? ' nav-tab-active' : ''; ?>"<?php echo $c4p_is_active ? ' aria-current="page"' : ''; ?>>
				<?php echo esc_html( $c4p_tab_label ); ?>
			</a>
		<?php endforeach; ?>
	</nav>
</div>

<?php

switch ( $active_tab ) {
	case '':
		include 'settings-global-redirect.php';
		break;
	case 'global-redirect':
		include 'settings-global-redirect.php';
		break;
	case 'general':
		include 'settings-general.php';
		break;
}
?>
