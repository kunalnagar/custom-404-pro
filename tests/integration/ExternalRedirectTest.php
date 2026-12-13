<?php
/**
 * Integration tests for the custom URL redirect mode.
 *
 * URL mode exists to send 404s to another site. From 3.12.3 to 3.16.2 the
 * redirect went through wp_safe_redirect(), which swaps any host outside
 * allowed_redirect_hosts for wp-admin, so visitors landed on the login screen
 * instead. These tests run against real WordPress with no allowlist, the way
 * a real site does.
 *
 * @package Custom_404_Pro
 */

/**
 * External redirect test case.
 */
class C404P_Integration_ExternalRedirectTest extends WP_UnitTestCase {

	/**
	 * Off-site target. The test site itself is example.org.
	 */
	const OFF_SITE = 'https://help.example.net/not-found?from=c4p#top';

	/**
	 * Admin class under test.
	 *
	 * @var AdminClass
	 */
	private $admin;

	/**
	 * Helpers instance.
	 *
	 * @var Helpers
	 */
	private $helpers;

	/**
	 * Every redirect wp_redirect() was asked to send, in order.
	 *
	 * @var array<int, array{0: string, 1: int}>
	 */
	private $redirects = array();

	/**
	 * Sets up an administrator, the plugin's tables and a 404 request.
	 */
	public function setUp(): void {
		parent::setUp();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		ActivateClass::create_tables();
		ActivateClass::initialize_options();

		$this->helpers   = Helpers::singleton();
		$this->admin     = new AdminClass();
		$this->redirects = array();

		add_filter( 'wp_redirect', array( $this, 'capture_redirect' ), 10, 2 );

		$GLOBALS['wp_query']         = new WP_Query();
		$GLOBALS['wp_query']->is_404 = true;

		$_POST    = array();
		$_REQUEST = array();
	}

	/**
	 * Removes the capture filter and the logs table.
	 */
	public function tearDown(): void {
		global $wpdb;
		remove_filter( 'wp_redirect', array( $this, 'capture_redirect' ), 10 );
		unset( $GLOBALS['wp_query'] );
		$_POST    = array();
		$_REQUEST = array();
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . $this->helpers->table_logs ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		parent::tearDown();
	}

	/**
	 * Records the redirect and cancels it, so no headers are sent and exit is skipped.
	 *
	 * @param string $location Redirect target.
	 * @param int    $status   HTTP status.
	 * @return false
	 */
	public function capture_redirect( $location, $status ) {
		$this->redirects[] = array( $location, $status );
		return false;
	}

	/**
	 * Submits the redirect settings form as the current administrator.
	 *
	 * @param array $fields Form fields.
	 */
	private function save_redirect_settings( array $fields ) {
		$fields['form-settings-global-redirect'] = wp_create_nonce( 'form-settings-global-redirect' );
		$_POST                                   = $fields;
		$_REQUEST                                = $fields;
		$this->admin->form_settings_global_redirect();
	}

	/**
	 * An off-site URL is redirected to as configured, not replaced with wp-admin.
	 */
	public function test_url_mode_redirects_off_site() {
		$this->helpers->update_settings( array( 'mode' => 'url', 'mode_url' => self::OFF_SITE, 'redirect_error_code' => 301 ) );

		$this->admin->custom_404_pro_redirect();

		$this->assertCount( 1, $this->redirects, 'Exactly one redirect should be sent.' );
		$this->assertNotSame( admin_url(), $this->redirects[0][0], 'The off-site URL was swapped for wp-admin.' );
		$this->assertSame( self::OFF_SITE, $this->redirects[0][0] );
		$this->assertSame( 301, $this->redirects[0][1] );
	}

	/**
	 * A same-site path still works.
	 */
	public function test_url_mode_redirects_to_a_same_site_url() {
		$target = home_url( '/help/' );
		$this->helpers->update_settings( array( 'mode' => 'url', 'mode_url' => $target ) );

		$this->admin->custom_404_pro_redirect();

		$this->assertSame( $target, $this->redirects[0][0] ?? null );
	}

	/**
	 * A stored non-http URL is never redirected to.
	 *
	 * Versions before 3.16.3 saved the URL with sanitize_text_field() only, so
	 * a stored value can be anything; it is checked again at redirect time.
	 *
	 * @dataProvider unusable_urls
	 *
	 * @param string $url Stored URL.
	 */
	public function test_url_mode_does_not_redirect_to_an_unusable_stored_url( string $url ) {
		$this->helpers->update_settings( array( 'mode' => 'url', 'mode_url' => $url ) );

		$this->admin->custom_404_pro_redirect();

		$this->assertSame( array(), $this->redirects, "Redirected for stored URL '{$url}'." );
	}

	/**
	 * URLs that must not be redirected to.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function unusable_urls(): array {
		return array(
			'empty'      => array( '' ),
			'javascript' => array( 'javascript:alert(1)' ),
			'data'       => array( 'data:text/html,<script>alert(1)</script>' ),
			'ftp'        => array( 'ftp://files.example.net/' ),
		);
	}

	/**
	 * Saving an off-site URL stores it unchanged.
	 */
	public function test_saving_an_off_site_url_stores_it() {
		$this->save_redirect_settings( array( 'mode' => 'url', 'mode_url' => self::OFF_SITE ) );

		$this->assertSame( 'url', $this->helpers->get_setting( 'mode' ) );
		$this->assertSame( self::OFF_SITE, $this->helpers->get_setting( 'mode_url' ) );
	}

	/**
	 * Saving URL mode with an unusable URL changes nothing and reports an error.
	 *
	 * @dataProvider unusable_urls
	 *
	 * @param string $url Submitted URL.
	 */
	public function test_saving_an_unusable_url_is_rejected( string $url ) {
		$this->helpers->update_settings( array( 'mode' => 'url', 'mode_url' => 'https://before.example.net/' ) );
		$before = $this->helpers->get_settings();

		$this->save_redirect_settings( array( 'mode' => 'url', 'mode_url' => $url ) );

		$this->assertSame( $before, $this->helpers->get_settings(), "Settings changed when saving '{$url}'." );
		$this->assertStringContainsString( 'c4p-notice=invalid-url', $this->redirects[0][0] ?? '', 'The admin should be told the URL was rejected.' );
	}
}
