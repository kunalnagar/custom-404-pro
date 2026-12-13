<?php
/**
 * Integration tests for activation, deactivation, uninstall and site deletion
 * on Multisite.
 *
 * Runs only in the CI job with WP_MULTISITE=1; skipped on single-site runs.
 *
 * @package Custom_404_Pro
 */

/**
 * Multisite lifecycle test case.
 */
class C404P_Integration_MultisiteLifecycleTest extends WP_UnitTestCase {

	/**
	 * Sites created by the test, deleted in tearDown.
	 *
	 * @var int[]
	 */
	private $created = array();

	/**
	 * Skips on single site, and fails if multisite was requested but is off.
	 */
	public function setUp(): void {
		parent::setUp();
		if ( '1' === getenv( 'WP_MULTISITE' ) ) {
			$this->assertTrue( is_multisite(), 'WP_MULTISITE=1 but WordPress is not running as Multisite; these tests would be skipped.' );
		}
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}

		// What PluginClass registers on a real install.
		add_filter( 'wpmu_drop_tables', array( 'Helpers', 'add_site_tables' ) );
		$this->reset_site( get_current_blog_id() );
	}

	/**
	 * Deletes created sites and the main site's plugin data.
	 */
	public function tearDown(): void {
		if ( is_multisite() ) {
			foreach ( $this->created as $site_id ) {
				wp_delete_site( $site_id );
			}
			$this->reset_site( get_current_blog_id() );
			remove_filter( 'wpmu_drop_tables', array( 'Helpers', 'add_site_tables' ) );
		}
		parent::tearDown();
	}

	/**
	 * Removes this plugin's table, options and cron event from a site.
	 *
	 * @param int $site_id Site ID.
	 */
	private function reset_site( int $site_id ) {
		global $wpdb;
		switch_to_blog( $site_id );
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'custom_404_pro_logs' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		delete_option( Helpers::OPTION_KEY );
		delete_option( 'custom_404_pro_db_version' );
		wp_unschedule_hook( 'custom_404_pro_prune_logs' );
		restore_current_blog();
	}

	/**
	 * Creates sites, remembering them for cleanup.
	 *
	 * @param int $count Number of sites.
	 * @return int[] Site IDs.
	 */
	private function create_sites( int $count ): array {
		$ids           = self::factory()->blog->create_many( $count );
		$this->created = array_merge( $this->created, $ids );
		return $ids;
	}

	/**
	 * Whether a site has the plugin's logs table.
	 *
	 * @param int $site_id Site ID.
	 * @return bool
	 */
	private function has_table( int $site_id ): bool {
		global $wpdb;
		// Queried rather than looked up with SHOW TABLES: the test framework turns
		// CREATE TABLE into CREATE TEMPORARY TABLE, which SHOW TABLES does not list.
		$suppress = $wpdb->suppress_errors( true );
		$count    = $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->get_blog_prefix( $site_id ) . 'custom_404_pro_logs' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->suppress_errors( $suppress );
		return null !== $count;
	}

	/**
	 * Whether a site has the prune event scheduled.
	 *
	 * @param int $site_id Site ID.
	 * @return bool
	 */
	private function has_cron( int $site_id ): bool {
		switch_to_blog( $site_id );
		$scheduled = (bool) wp_next_scheduled( 'custom_404_pro_prune_logs' );
		restore_current_blog();
		return $scheduled;
	}

	/**
	 * Activating on one site sets up that site and no other.
	 */
	public function test_activating_on_one_site_sets_up_only_that_site() {
		list( $site, $other ) = $this->create_sites( 2 );

		switch_to_blog( $site );
		ActivateClass::activate( false );
		restore_current_blog();

		$this->assertTrue( $this->has_table( $site ) );
		$this->assertTrue( $this->has_cron( $site ) );
		$this->assertFalse( $this->has_table( $other ), 'Activating on one site created tables on another.' );
		$this->assertFalse( $this->has_table( get_main_site_id() ), 'Activating on one site created tables on the main site.' );
		$this->assertFalse( get_blog_option( $other, Helpers::OPTION_KEY ), 'Activating on one site seeded settings on another.' );
	}

	/**
	 * Network activation, deactivation and uninstall reach every site, past 100.
	 *
	 * get_sites() stops at 100 sites by default.
	 */
	public function test_network_lifecycle_covers_more_than_100_sites() {
		$this->create_sites( 101 );
		$all = Helpers::network_site_ids();
		$this->assertGreaterThan( 100, count( $all ) );

		ActivateClass::activate( true );
		foreach ( $all as $site_id ) {
			$this->assertTrue( $this->has_table( $site_id ), "Network activation skipped site {$site_id}." );
			$this->assertTrue( $this->has_cron( $site_id ), "Network activation did not schedule pruning on site {$site_id}." );
		}

		DeactivateClass::deactivate( true );
		foreach ( $all as $site_id ) {
			$this->assertFalse( $this->has_cron( $site_id ), "Network deactivation left the prune event on site {$site_id}." );
		}

		UninstallClass::uninstall();
		foreach ( $all as $site_id ) {
			$this->assertFalse( $this->has_table( $site_id ), "Uninstall left the logs table on site {$site_id}." );
			$this->assertFalse( get_blog_option( $site_id, Helpers::OPTION_KEY ), "Uninstall left settings on site {$site_id}." );
		}
	}

	/**
	 * Deactivating on one site leaves the others running.
	 */
	public function test_deactivating_on_one_site_leaves_other_sites_alone() {
		list( $site, $other ) = $this->create_sites( 2 );
		ActivateClass::activate( true );

		switch_to_blog( $site );
		DeactivateClass::deactivate( false );
		restore_current_blog();

		$this->assertFalse( $this->has_cron( $site ) );
		$this->assertTrue( $this->has_cron( $other ), 'Deactivating on one site unscheduled another.' );
	}

	/**
	 * Deleting a site drops its logs table along with core's tables.
	 */
	public function test_deleting_a_site_drops_its_logs_table() {
		list( $site ) = $this->create_sites( 1 );
		switch_to_blog( $site );
		ActivateClass::activate( false );
		restore_current_blog();
		$this->assertTrue( $this->has_table( $site ) );

		wp_delete_site( $site );
		$this->created = array_diff( $this->created, array( $site ) );

		$this->assertFalse( $this->has_table( $site ), 'The deleted site left its logs table behind.' );
	}
}
