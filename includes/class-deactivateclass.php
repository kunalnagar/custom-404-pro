<?php
/**
 * Handles plugin deactivation.
 *
 * @package Custom_404_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deactivation class.
 */
class DeactivateClass {

	/**
	 * Runs on plugin deactivation.
	 *
	 * Unschedules the daily log-pruning cron event: on every site for a network
	 * deactivation, otherwise on the current site. Recurring events never
	 * expire, so before 3.16.3, when only the current site was cleaned up,
	 * every other site kept firing the event for a callback that was gone.
	 *
	 * @since 3.14.0
	 * @since 3.16.3 Added $network_wide.
	 * @param bool $network_wide Whether the plugin is being network-deactivated.
	 */
	public static function deactivate( bool $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			foreach ( Helpers::network_site_ids() as $blog_id ) {
				switch_to_blog( $blog_id );
				wp_unschedule_hook( 'custom_404_pro_prune_logs' );
				restore_current_blog();
			}
		} else {
			wp_unschedule_hook( 'custom_404_pro_prune_logs' );
		}
	}
}
