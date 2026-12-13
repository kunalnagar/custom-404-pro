<?php
/**
 * Integration tests for the plugin's admin notices.
 *
 * Until 3.17.0 a redirect put the notice's text in the URL
 * (c4pmessage=Saved!&c4pmessageType=success) and the notice printed whatever
 * text it found, so a crafted link showed an administrator any message the
 * attacker chose, styled as a genuine notice inside wp-admin.
 *
 * @package Custom_404_Pro
 */

/**
 * Admin notices test case.
 */
class C404P_Integration_AdminNoticesTest extends WP_UnitTestCase {

	/**
	 * Admin class under test.
	 *
	 * @var AdminClass
	 */
	private $admin;

	/**
	 * Redirect locations captured from wp_redirect.
	 *
	 * @var string[]
	 */
	private $redirects = array();

	/**
	 * Logs in an administrator and captures redirects.
	 */
	public function setUp(): void {
		parent::setUp();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ActivateClass::create_tables();
		ActivateClass::initialize_options();
		$this->admin     = new AdminClass();
		$this->redirects = array();
		add_filter( 'wp_redirect', array( $this, 'capture_redirect' ) );
		$this->set_query( array() );
	}

	/**
	 * Restores the request and drops the logs table.
	 */
	public function tearDown(): void {
		global $wpdb;
		remove_filter( 'wp_redirect', array( $this, 'capture_redirect' ) );
		$this->set_query( array() );
		$_POST = array();
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'custom_404_pro_logs' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		parent::tearDown();
	}

	/**
	 * Records a redirect and cancels it.
	 *
	 * @param string $location Target.
	 * @return false
	 */
	public function capture_redirect( $location ) {
		$this->redirects[] = $location;
		return false;
	}

	/**
	 * Sets the query string of the current request.
	 *
	 * @param array $query Query args.
	 */
	private function set_query( array $query ) {
		$_GET     = $query;
		$_REQUEST = $query;
	}

	/**
	 * Renders the notices for a query string.
	 *
	 * @param array $query Query args.
	 * @return string
	 */
	private function notices_for( array $query ): string {
		$this->set_query( $query );
		ob_start();
		$this->admin->custom_404_pro_notices();
		return (string) ob_get_clean();
	}

	/**
	 * Follows a redirect captured from a handler back to the notices it produces.
	 *
	 * @return string Rendered notice HTML.
	 */
	private function notice_after_redirect(): string {
		$this->assertNotEmpty( $this->redirects, 'The handler did not redirect.' );
		$query = array();
		wp_parse_str( (string) wp_parse_url( end( $this->redirects ), PHP_URL_QUERY ), $query );
		return $this->notices_for( $query );
	}

	/**
	 * Each notice code renders its own message with its own type.
	 *
	 * @dataProvider notice_codes
	 *
	 * @param string $code    Notice code.
	 * @param string $type    Expected notice type.
	 * @param string $message Expected text.
	 */
	public function test_each_code_renders_its_message( string $code, string $type, string $message ) {
		$html = $this->notices_for( array( 'page' => 'c4p-main', 'c4p-notice' => $code, 'c4p-count' => '3' ) );

		$this->assertStringContainsString( 'notice-' . $type, $html );
		$this->assertStringContainsString( $message, $html );
	}

	/**
	 * Notice codes and what they render.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public function notice_codes(): array {
		return array(
			'saved'              => array( 'saved', 'success', 'Saved!' ),
			'invalid-url'        => array( 'invalid-url', 'error', 'Please enter a valid URL' ),
			'logs-deleted'       => array( 'logs-deleted', 'success', 'Log(s) successfully deleted!' ),
			'logs-none-selected' => array( 'logs-none-selected', 'warning', 'Please select a few logs' ),
			'logs-all-deleted'   => array( 'logs-all-deleted', 'success', 'All Logs successfully deleted!' ),
			'logs-pruned'        => array( 'logs-pruned', 'success', 'Pruned 3 log rows.' ),
		);
	}

	/**
	 * Text in the URL is never shown, under the old parameters or the new one.
	 *
	 * @dataProvider crafted_queries
	 *
	 * @param array $query Query args from a crafted link.
	 */
	public function test_text_from_the_url_is_never_shown( array $query ) {
		$html = $this->notices_for( array_merge( array( 'page' => 'c4p-main' ), $query ) );

		$this->assertSame( '', $html );
	}

	/**
	 * Links an attacker could send.
	 *
	 * @return array<string, array{0: array}>
	 */
	public function crafted_queries(): array {
		$text = 'Your licence expired. Re-enter your password at evil.example';
		return array(
			'old message parameter' => array( array( 'c4pmessage' => $text, 'c4pmessageType' => 'error' ) ),
			'text as notice code'   => array( array( 'c4p-notice' => $text ) ),
			'unknown code'          => array( array( 'c4p-notice' => 'licence-expired' ) ),
		);
	}

	/**
	 * Notices only appear on the plugin's own screens.
	 */
	public function test_no_notice_on_other_screens() {
		$this->assertSame( '', $this->notices_for( array( 'c4p-notice' => 'saved' ) ), 'Shown with no page.' );
		$this->assertSame( '', $this->notices_for( array( 'page' => 'other-plugin', 'c4p-notice' => 'saved' ) ), 'Shown on another plugin\'s page.' );
	}

	/**
	 * Users without manage_options see nothing.
	 */
	public function test_no_notice_for_non_admins() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->assertSame( '', $this->notices_for( array( 'page' => 'c4p-main', 'c4p-notice' => 'saved' ) ) );
	}

	/**
	 * The count is an integer, whatever the URL says.
	 */
	public function test_count_is_an_integer() {
		$html = $this->notices_for( array( 'page' => 'c4p-main', 'c4p-notice' => 'logs-pruned', 'c4p-count' => '<b>9</b>' ) );

		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertStringContainsString( 'Pruned 0 log rows.', $html );
	}

	/**
	 * Saving settings redirects with the "saved" code, and that shows "Saved!".
	 */
	public function test_saving_settings_shows_saved() {
		$_POST = array(
			'form-settings-general' => wp_create_nonce( 'form-settings-general' ),
			'logging_enabled'       => 'enabled',
		);
		$this->set_query( $_POST );

		$this->admin->form_settings_general();

		$this->assertStringContainsString( 'c4p-notice=saved', end( $this->redirects ) );
		$this->assertStringNotContainsString( 'c4pmessage', end( $this->redirects ) );
		$this->assertStringContainsString( 'Saved!', $this->notice_after_redirect() );
	}

	/**
	 * Pruning redirects with the count, and the notice reports it.
	 */
	public function test_pruning_reports_the_number_of_rows_pruned() {
		$helpers = Helpers::singleton();
		$helpers->update_settings( array( 'log_retention_count' => 1 ) );
		for ( $i = 0; $i < 3; $i++ ) {
			$log             = new stdClass();
			$log->ip         = '';
			$log->path       = '/p' . $i;
			$log->referer    = '';
			$log->user_agent = '';
			$helpers->create_logs( array( $log ), false );
		}
		$this->set_query( array( 'action' => 'c4p-logs--prune', '_wpnonce' => wp_create_nonce( 'c4p-logs--prune' ) ) );

		$this->admin->custom_404_pro_admin_init();

		$this->assertStringContainsString( 'Pruned 2 log rows.', $this->notice_after_redirect() );
	}

	/**
	 * WordPress strips the notice parameters from the address bar.
	 */
	public function test_notice_parameters_are_removable_query_args() {
		$args = $this->admin->removable_query_args( array( 'updated' ) );

		$this->assertContains( 'updated', $args );
		$this->assertContains( 'c4p-notice', $args );
		$this->assertContains( 'c4p-count', $args );
	}
}
