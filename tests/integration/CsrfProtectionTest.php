<?php
/**
 * Integration tests for CSRF protection on every state-changing handler.
 *
 * CVE-2025-9947 was partly a CSRF flaw. PHPCS's nonce sniff cannot guard the
 * fix on its own: it checks that *a* nonce verification exists somewhere in
 * the function, not that each branch verifies its own action before acting.
 * custom_404_pro_admin_init() routes four actions through one function, so a
 * single branch could lose its check with lint still green. These tests are
 * what pin down per-branch behaviour.
 *
 * Every handler is exercised with no nonce, a garbage nonce, a valid nonce
 * minted for a different action, a valid nonce minted for a different user,
 * and a valid nonce held by a user without manage_options. Each must leave
 * data untouched. A positive case per handler proves the request is otherwise
 * well-formed, so the rejections are not passing for an unrelated reason.
 *
 * @package Custom_404_Pro
 */

/**
 * CSRF protection test case.
 */
class C404P_Integration_CsrfProtectionTest extends WP_UnitTestCase {

	/**
	 * AdminClass instance under test.
	 *
	 * @var AdminClass
	 */
	private $admin;

	/**
	 * Helpers instance for seeding and inspecting data.
	 *
	 * @var Helpers
	 */
	private $helpers;

	/**
	 * The administrator the requests are made as.
	 *
	 * @var int
	 */
	private $admin_id;

	/**
	 * Set up: an administrator, a logs table holding three rows, default settings.
	 *
	 * wp_redirect is short-circuited so wp_safe_redirect() returns false and the
	 * handlers do not call exit.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin_id );

		ActivateClass::create_tables();
		ActivateClass::initialize_options();

		$this->helpers = Helpers::singleton();
		$this->admin   = new AdminClass();

		$this->seed_logs( 3 );

		add_filter( 'wp_redirect', '__return_false' );
		$this->clear_request();
	}

	/**
	 * Tear down: drop the logs table and request state.
	 */
	public function tearDown(): void {
		global $wpdb;
		remove_filter( 'wp_redirect', '__return_false' );
		$this->clear_request();
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . $this->helpers->table_logs ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		parent::tearDown();
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	/**
	 * Inserts log rows.
	 *
	 * @param int $count Number of rows.
	 */
	private function seed_logs( int $count ) {
		$logs = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$log             = new stdClass();
			$log->ip         = '127.0.0.1';
			$log->path       = '/missing-' . $i;
			$log->referer    = '';
			$log->user_agent = 'PHPUnit';
			$logs[]          = $log;
		}
		$this->helpers->create_logs( $logs, false );
	}

	/**
	 * Returns the IDs of all log rows.
	 *
	 * @return int[]
	 */
	private function log_ids(): array {
		return array_map( 'intval', wp_list_pluck( $this->helpers->get_logs(), 'id' ) );
	}

	/**
	 * Resets all request superglobals the handlers read.
	 */
	private function clear_request() {
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
	}

	/**
	 * Simulates a log action request routed through admin_init.
	 *
	 * @param string      $action The c4p-logs--* action.
	 * @param string|null $nonce  The _wpnonce value, or null to omit it.
	 * @param array       $extra  Additional request parameters.
	 */
	private function request_log_action( string $action, $nonce, array $extra = array() ) {
		$params = array_merge( array( 'action' => $action ), $extra );
		if ( null !== $nonce ) {
			$params['_wpnonce'] = $nonce;
		}
		$_GET     = $params;
		$_REQUEST = $params;

		$this->admin->custom_404_pro_admin_init();
	}

	/**
	 * Simulates a settings form POST, returning whether WordPress rejected it.
	 *
	 * check_admin_referer() calls wp_die() on a bad nonce, which the test suite
	 * turns into a WPDieException.
	 *
	 * @param string      $handler    AdminClass method handling the form.
	 * @param string      $nonce_name Nonce field (and action) name.
	 * @param string|null $nonce      Nonce value, or null to omit it.
	 * @param array       $fields     Submitted form fields.
	 * @return bool True if the request was rejected with wp_die().
	 */
	private function submit_settings_form( string $handler, string $nonce_name, $nonce, array $fields ): bool {
		if ( null !== $nonce ) {
			$fields[ $nonce_name ] = $nonce;
		}
		$_POST    = $fields;
		$_REQUEST = $fields;

		try {
			$this->admin->$handler();
		} catch ( WPDieException $e ) {
			return true;
		}
		return false;
	}

	/**
	 * Returns a valid nonce for an action, minted for a different administrator.
	 *
	 * @param string $action Nonce action.
	 * @return string
	 */
	private function nonce_from_another_admin( string $action ): string {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$nonce = wp_create_nonce( $action );
		wp_set_current_user( $this->admin_id );
		return $nonce;
	}

	/**
	 * Switches to a subscriber and returns their own valid nonce for an action.
	 *
	 * @param string $action Nonce action.
	 * @return string
	 */
	private function become_subscriber_with_nonce( string $action ): string {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		return wp_create_nonce( $action );
	}

	/**
	 * Nonces that must never authorize the given action.
	 *
	 * @param string $action       The action being protected.
	 * @param string $other_action A different, real action of this plugin.
	 * @return array<string, string|null>
	 */
	private function forged_nonces( string $action, string $other_action ): array {
		return array(
			'missing'                => null,
			'empty'                  => '',
			'garbage'                => 'not-a-nonce',
			'valid for other action' => wp_create_nonce( $other_action ),
			'valid for other admin'  => $this->nonce_from_another_admin( $action ),
		);
	}

	// -------------------------------------------------------------------------
	// Delete selected logs: c4p-logs--delete
	// -------------------------------------------------------------------------

	/**
	 * Deleting selected logs is rejected without a valid delete nonce.
	 */
	public function test_delete_selected_logs_rejects_forged_nonces() {
		$ids = $this->log_ids();

		foreach ( $this->forged_nonces( 'c4p-logs--delete', 'c4p-logs--prune' ) as $case => $nonce ) {
			$this->request_log_action( 'c4p-logs--delete', $nonce, array( 'path' => $ids ) );
			$this->assertSame( $ids, $this->log_ids(), "Logs were deleted with a {$case} nonce." );
		}
	}

	/**
	 * Deleting selected logs is rejected for a user without manage_options.
	 */
	public function test_delete_selected_logs_rejects_non_admins() {
		$ids = $this->log_ids();

		$this->request_log_action( 'c4p-logs--delete', $this->become_subscriber_with_nonce( 'c4p-logs--delete' ), array( 'path' => $ids ) );

		$this->assertSame( $ids, $this->log_ids() );
	}

	/**
	 * With a valid nonce only the selected logs are deleted.
	 */
	public function test_delete_selected_logs_works_with_valid_nonce() {
		$ids = $this->log_ids();

		$this->request_log_action( 'c4p-logs--delete', wp_create_nonce( 'c4p-logs--delete' ), array( 'path' => array( $ids[0] ) ) );

		$this->assertSame( array_slice( $ids, 1 ), $this->log_ids() );
	}

	// -------------------------------------------------------------------------
	// Delete all logs: c4p-logs--delete-all
	// -------------------------------------------------------------------------

	/**
	 * Deleting all logs is rejected without the confirmation panel's nonce.
	 *
	 * Includes the single-delete nonce: holding the right to delete selected
	 * rows must not grant the right to wipe the table.
	 */
	public function test_delete_all_logs_rejects_forged_nonces() {
		foreach ( $this->forged_nonces( 'c4p-logs--delete-all', 'c4p-logs--delete' ) as $case => $nonce ) {
			$this->request_log_action( 'c4p-logs--delete-all', $nonce );
			$this->assertSame( 3, $this->helpers->get_logs_count(), "All logs were deleted with a {$case} nonce." );
		}
	}

	/**
	 * Deleting all logs is rejected for a user without manage_options.
	 */
	public function test_delete_all_logs_rejects_non_admins() {
		$this->request_log_action( 'c4p-logs--delete-all', $this->become_subscriber_with_nonce( 'c4p-logs--delete-all' ) );

		$this->assertSame( 3, $this->helpers->get_logs_count() );
	}

	/**
	 * The list table's bulk-logs nonce only opens the confirmation.
	 *
	 * Before 3.17.0 it was enough to empty the table, so Delete All took
	 * effect the moment it was chosen in the bulk menu.
	 */
	public function test_delete_all_logs_needs_the_confirmation_nonce() {
		$this->request_log_action( 'c4p-logs--delete-all', wp_create_nonce( 'bulk-logs' ) );

		$this->assertSame( 3, $this->helpers->get_logs_count() );
	}

	/**
	 * With the confirmation's nonce every log is deleted.
	 */
	public function test_delete_all_logs_works_with_valid_nonce() {
		$this->request_log_action( 'c4p-logs--delete-all', wp_create_nonce( 'c4p-logs--delete-all' ) );

		$this->assertSame( 0, $this->helpers->get_logs_count() );
	}

	// -------------------------------------------------------------------------
	// Prune logs: c4p-logs--prune
	// -------------------------------------------------------------------------

	/**
	 * Pruning is rejected without a valid prune nonce.
	 */
	public function test_prune_logs_rejects_forged_nonces() {
		$this->helpers->update_settings( array( 'log_retention_count' => 1 ) );

		foreach ( $this->forged_nonces( 'c4p-logs--prune', 'bulk-logs' ) as $case => $nonce ) {
			$this->request_log_action( 'c4p-logs--prune', $nonce );
			$this->assertSame( 3, $this->helpers->get_logs_count(), "Logs were pruned with a {$case} nonce." );
		}
	}

	/**
	 * Pruning is rejected for a user without manage_options.
	 */
	public function test_prune_logs_rejects_non_admins() {
		$this->helpers->update_settings( array( 'log_retention_count' => 1 ) );

		$this->request_log_action( 'c4p-logs--prune', $this->become_subscriber_with_nonce( 'c4p-logs--prune' ) );

		$this->assertSame( 3, $this->helpers->get_logs_count() );
	}

	/**
	 * With a valid nonce logs are pruned down to the retention limit.
	 */
	public function test_prune_logs_works_with_valid_nonce() {
		$this->helpers->update_settings( array( 'log_retention_count' => 1 ) );

		$this->request_log_action( 'c4p-logs--prune', wp_create_nonce( 'c4p-logs--prune' ) );

		$this->assertSame( 1, $this->helpers->get_logs_count() );
	}

	// -------------------------------------------------------------------------
	// Export logs: c4p-logs--export-csv
	// -------------------------------------------------------------------------

	/**
	 * Exporting is rejected without a valid bulk-logs nonce: nothing is output.
	 *
	 * The valid case streams the CSV and calls exit, so it cannot run in-process.
	 * Reaching the assertion at all proves the export (and its exit) never ran.
	 */
	public function test_export_logs_rejects_forged_nonces() {
		foreach ( $this->forged_nonces( 'bulk-logs', 'c4p-logs--delete' ) as $case => $nonce ) {
			ob_start();
			$this->request_log_action( 'c4p-logs--export-csv', $nonce );
			$this->assertSame( '', ob_get_clean(), "Logs were exported with a {$case} nonce." );
		}
	}

	/**
	 * Exporting is rejected for a user without manage_options.
	 */
	public function test_export_logs_rejects_non_admins() {
		ob_start();
		$this->request_log_action( 'c4p-logs--export-csv', $this->become_subscriber_with_nonce( 'bulk-logs' ) );
		$this->assertSame( '', ob_get_clean() );
	}

	// -------------------------------------------------------------------------
	// Global redirect settings form: admin_post_form-settings-global-redirect
	// -------------------------------------------------------------------------

	/**
	 * Fields an attacker would submit to hijack the 404 redirect.
	 *
	 * @var array
	 */
	const HIJACK_REDIRECT = array(
		'mode'     => 'url',
		'mode_url' => 'https://attacker.example/',
	);

	/**
	 * The redirect settings form is rejected without a valid nonce.
	 */
	public function test_redirect_settings_form_rejects_forged_nonces() {
		$before = $this->helpers->get_settings();

		foreach ( $this->forged_nonces( 'form-settings-global-redirect', 'form-settings-general' ) as $case => $nonce ) {
			$rejected = $this->submit_settings_form( 'form_settings_global_redirect', 'form-settings-global-redirect', $nonce, self::HIJACK_REDIRECT );
			$this->assertTrue( $rejected, "Redirect settings form accepted a {$case} nonce." );
			$this->assertSame( $before, $this->helpers->get_settings(), "Redirect settings changed with a {$case} nonce." );
		}
	}

	/**
	 * The redirect settings form is rejected for a user without manage_options.
	 */
	public function test_redirect_settings_form_rejects_non_admins() {
		$before = $this->helpers->get_settings();
		$nonce  = $this->become_subscriber_with_nonce( 'form-settings-global-redirect' );

		$this->submit_settings_form( 'form_settings_global_redirect', 'form-settings-global-redirect', $nonce, self::HIJACK_REDIRECT );

		$this->assertSame( $before, $this->helpers->get_settings() );
	}

	/**
	 * With a valid nonce the redirect settings are saved.
	 */
	public function test_redirect_settings_form_works_with_valid_nonce() {
		$rejected = $this->submit_settings_form( 'form_settings_global_redirect', 'form-settings-global-redirect', wp_create_nonce( 'form-settings-global-redirect' ), self::HIJACK_REDIRECT );

		$this->assertFalse( $rejected );
		$this->assertSame( 'url', $this->helpers->get_setting( 'mode' ) );
		$this->assertSame( 'https://attacker.example/', $this->helpers->get_setting( 'mode_url' ) );
	}

	// -------------------------------------------------------------------------
	// General settings form: admin_post_form-settings-general
	// -------------------------------------------------------------------------

	/**
	 * Fields an attacker would submit to change logging and notifications.
	 *
	 * @var array
	 */
	const TAMPER_GENERAL = array(
		'logging_enabled'     => 'enabled',
		'send_email'          => 'on',
		'redirect_error_code' => '301',
		'log_retention_count' => '1',
	);

	/**
	 * The general settings form is rejected without a valid nonce.
	 */
	public function test_general_settings_form_rejects_forged_nonces() {
		$before = $this->helpers->get_settings();

		foreach ( $this->forged_nonces( 'form-settings-general', 'form-settings-global-redirect' ) as $case => $nonce ) {
			$rejected = $this->submit_settings_form( 'form_settings_general', 'form-settings-general', $nonce, self::TAMPER_GENERAL );
			$this->assertTrue( $rejected, "General settings form accepted a {$case} nonce." );
			$this->assertSame( $before, $this->helpers->get_settings(), "General settings changed with a {$case} nonce." );
		}
	}

	/**
	 * The general settings form is rejected for a user without manage_options.
	 */
	public function test_general_settings_form_rejects_non_admins() {
		$before = $this->helpers->get_settings();
		$nonce  = $this->become_subscriber_with_nonce( 'form-settings-general' );

		$this->submit_settings_form( 'form_settings_general', 'form-settings-general', $nonce, self::TAMPER_GENERAL );

		$this->assertSame( $before, $this->helpers->get_settings() );
	}

	/**
	 * With a valid nonce the general settings are saved.
	 */
	public function test_general_settings_form_works_with_valid_nonce() {
		$rejected = $this->submit_settings_form( 'form_settings_general', 'form-settings-general', wp_create_nonce( 'form-settings-general' ), self::TAMPER_GENERAL );

		$this->assertFalse( $rejected );
		$this->assertSame( 301, (int) $this->helpers->get_setting( 'redirect_error_code' ) );
		$this->assertSame( 1, (int) $this->helpers->get_setting( 'log_retention_count' ) );
	}
}
