<?php
/**
 * Integration tests for the admin screens' structure: headings, the settings
 * tab navigation, the logs search box and the default log order.
 *
 * @package Custom_404_Pro
 */

/**
 * Admin markup test case.
 */
class C404P_Integration_AdminMarkupTest extends WP_UnitTestCase {

	/**
	 * Admin class under test.
	 *
	 * @var AdminClass
	 */
	private $admin;

	/**
	 * Sets up an administrator with three log rows.
	 */
	public function setUp(): void {
		parent::setUp();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ActivateClass::create_tables();
		ActivateClass::initialize_options();
		$this->admin = new AdminClass();

		foreach ( array( '/first', '/second', '/third' ) as $path ) {
			$log             = new stdClass();
			$log->ip         = '203.0.113.7';
			$log->path       = $path;
			$log->referer    = '';
			$log->user_agent = 'PHPUnit';
			Helpers::singleton()->create_logs( array( $log ), false );
		}

		if ( ! function_exists( 'set_current_screen' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
			require_once ABSPATH . 'wp-admin/includes/screen.php';
		}
		set_current_screen( 'toplevel_page_c4p-main' );
	}

	/**
	 * Resets the request and drops the logs table.
	 */
	public function tearDown(): void {
		global $wpdb;
		$_GET     = array();
		$_REQUEST = array();
		set_current_screen( 'front' );
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'custom_404_pro_logs' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		parent::tearDown();
	}

	/**
	 * Renders an admin page and returns it as an XPath over the DOM.
	 *
	 * @param string $method AdminClass page method.
	 * @param array  $query  Query args for the request.
	 * @return DOMXPath
	 */
	private function render( string $method, array $query ): DOMXPath {
		$_GET     = $query;
		$_REQUEST = $query;
		ob_start();
		$this->admin->$method();
		$html = (string) ob_get_clean();

		$doc = new DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><div>' . $html . '</div>' );
		libxml_clear_errors();
		return new DOMXPath( $doc );
	}

	/**
	 * Every plugin screen has exactly one h1, which assistive tech uses as the page title.
	 *
	 * @dataProvider pages
	 *
	 * @param string $method AdminClass page method.
	 * @param string $slug   Page slug.
	 */
	public function test_each_screen_has_one_h1( string $method, string $slug ) {
		$xpath = $this->render( $method, array( 'page' => $slug ) );

		$this->assertSame( 1, $xpath->query( '//h1' )->length, "{$slug} must have exactly one h1." );
		$this->assertNotSame( '', trim( $xpath->query( '//h1' )->item( 0 )->textContent ) );
	}

	/**
	 * Plugin screens.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function pages(): array {
		return array(
			'logs'     => array( 'page_logs', 'c4p-main' ),
			'settings' => array( 'page_settings', 'c4p-settings' ),
			'about'    => array( 'page_about', 'c4p-about' ),
		);
	}

	/**
	 * The settings tabs are a labelled nav, and only the open tab is marked current.
	 *
	 * @dataProvider tabs
	 *
	 * @param string $tab      Requested tab ('' for the default).
	 * @param string $expected Slug of the tab that should be current.
	 */
	public function test_settings_tabs_mark_the_open_tab_as_current( string $tab, string $expected ) {
		$query = array( 'page' => 'c4p-settings' );
		if ( '' !== $tab ) {
			$query['tab'] = $tab;
		}
		$xpath = $this->render( 'page_settings', $query );

		$nav = $xpath->query( '//nav[contains(@class,"nav-tab-wrapper")][@aria-label]' );
		$this->assertSame( 1, $nav->length, 'The tabs must be a labelled nav element.' );

		$current = $xpath->query( '//nav//a[@aria-current="page"]' );
		$this->assertSame( 1, $current->length, 'Exactly one tab must be marked current.' );
		$this->assertStringEndsWith( 'tab=' . $expected, $current->item( 0 )->getAttribute( 'href' ) );
		$this->assertStringContainsString( 'nav-tab-active', $current->item( 0 )->getAttribute( 'class' ) );
	}

	/**
	 * Tabs and which one is current.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function tabs(): array {
		return array(
			'default' => array( '', 'global-redirect' ),
			'redirect' => array( 'global-redirect', 'global-redirect' ),
			'general' => array( 'general', 'general' ),
		);
	}

	/**
	 * The search box shows the search term exactly, without padding.
	 *
	 * The hand-written box wrapped the value in newlines and tabs, so the field
	 * showed the term indented and searching again sent the whitespace too.
	 */
	public function test_search_box_shows_the_term_exactly() {
		$xpath = $this->render( 'page_logs', array( 'page' => 'c4p-main', 's' => 'second' ) );

		$inputs = $xpath->query( '//form[@id="form_logs"]//input[@name="s"]' );
		$this->assertSame( 1, $inputs->length, 'The logs form must have one search field.' );
		$this->assertSame( 'second', $inputs->item( 0 )->getAttribute( 'value' ) );

		$id = $inputs->item( 0 )->getAttribute( 'id' );
		$this->assertSame( 1, $xpath->query( '//label[@for="' . $id . '"]' )->length, 'The search field must have a label.' );
	}

	/**
	 * With no sort chosen, the newest 404s come first.
	 */
	public function test_logs_list_newest_first_by_default() {
		$table = new LogsClass();
		$table->prepare_items();

		$this->assertSame( array( '/third', '/second', '/first' ), wp_list_pluck( $table->items, 'path' ) );
	}

	/**
	 * Inserts one log row as the 404 handler would store it.
	 *
	 * @param string $path       Path, percent-encoded as esc_url_raw() leaves it.
	 * @param string $referer    Referer.
	 * @param string $user_agent User agent.
	 */
	private function add_log( string $path, string $referer = '', string $user_agent = 'PHPUnit' ) {
		$log             = new stdClass();
		$log->ip         = '203.0.113.7';
		$log->path       = $path;
		$log->referer    = $referer;
		$log->user_agent = $user_agent;
		Helpers::singleton()->create_logs( array( $log ), false );
	}

	/**
	 * Text of every cell in one column of the rendered logs table.
	 *
	 * @param DOMXPath $xpath  Rendered page.
	 * @param string   $column Column key, e.g. path.
	 * @return string[]
	 */
	private function column_text( DOMXPath $xpath, string $column ): array {
		$cells = array();
		foreach ( $xpath->query( '//table//td[contains(concat(" ", @class, " "), " column-' . $column . ' ")]' ) as $cell ) {
			$cells[] = trim( $cell->textContent );
		}
		return $cells;
	}

	/**
	 * The Logs screen shows a percent-encoded path exactly as it was logged.
	 *
	 * Regression: rows went through sanitize_text_field(), which deletes every
	 * %XX sequence, so the screen listed paths that were never requested.
	 *
	 * @dataProvider encoded_paths
	 *
	 * @param string $path Logged path.
	 */
	public function test_logs_screen_shows_encoded_paths_as_logged( string $path ) {
		$this->add_log( $path, 'https://example.com/from%20here' );

		$xpath = $this->render( 'page_logs', array( 'page' => 'c4p-main' ) );

		$this->assertContains( $path, $this->column_text( $xpath, 'path' ) );
		$this->assertContains( 'https://example.com/from%20here', $this->column_text( $xpath, 'referer' ) );
	}

	/**
	 * Paths the 404 handler stores with percent-encoding.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function encoded_paths(): array {
		return array(
			'accented slug' => array( '/caf%C3%A9-menu' ),
			'space in file' => array( '/files/annual%20report%202025.pdf' ),
			'query string'  => array( '/search?q=red%20shoes' ),
			'CJK slug'      => array( '/%E4%B8%AD%E6%96%87/' ),
		);
	}

	/**
	 * Searching for a percent-encoded path finds that row and no others.
	 *
	 * The search term was stripped the same way, so "caf%C3%A9" searched for
	 * "caf" and matched every path that merely started with it.
	 */
	public function test_search_matches_percent_encoded_text() {
		$this->add_log( '/caf%C3%A9-menu' );
		$this->add_log( '/cafeteria' );

		$xpath = $this->render( 'page_logs', array( 'page' => 'c4p-main', 's' => 'caf%C3%A9' ) );

		$this->assertSame( array( '/caf%C3%A9-menu' ), $this->column_text( $xpath, 'path' ) );
	}

	/**
	 * Logged values are printed as text, never as markup.
	 *
	 * Request headers are attacker-controlled. Rows are no longer passed
	 * through sanitize_text_field(), so this checks the output escaping that
	 * now protects the screen on its own.
	 */
	public function test_logged_markup_is_printed_as_text() {
		$payload = '<img src=x onerror=alert(1)>';
		$this->add_log( '/xss', '', $payload );

		$xpath = $this->render( 'page_logs', array( 'page' => 'c4p-main' ) );

		$this->assertSame( 0, $xpath->query( '//table//img' )->length, 'A logged user agent must not become an element.' );
		$this->assertContains( $payload, $this->column_text( $xpath, 'user_agent' ) );
	}

	/**
	 * Log times are shown in the site's time zone and date format.
	 *
	 * Regression: the raw MySQL value was printed, in whatever zone the database
	 * session used, so on a site set to India every time was 5.5 hours off.
	 * The row is pinned to one moment, 2023-11-14 22:13:20 UTC, and rendered
	 * under two MySQL session zones; the screen must not depend on either.
	 *
	 * @dataProvider mysql_session_zones
	 *
	 * @param string $session_zone MySQL time_zone for the connection.
	 */
	public function test_created_is_shown_in_the_sites_time_zone( string $session_zone ) {
		global $wpdb;
		update_option( 'timezone_string', 'Asia/Kolkata' );
		update_option( 'date_format', 'Y-m-d' );
		update_option( 'time_format', 'H:i' );

		$previous_zone = $wpdb->get_var( 'SELECT @@session.time_zone' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'SET time_zone = %s', $session_zone ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( 'UPDATE ' . $wpdb->prefix . 'custom_404_pro_logs SET created = FROM_UNIXTIME(1700000000)' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared

		$xpath = $this->render( 'page_logs', array( 'page' => 'c4p-main' ) );
		$wpdb->query( $wpdb->prepare( 'SET time_zone = %s', $previous_zone ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		$this->assertSame( array( '2023-11-15 03:43', '2023-11-15 03:43', '2023-11-15 03:43' ), $this->column_text( $xpath, 'created' ) );
		$this->assertSame( '2023-11-14T22:13:20+00:00', $xpath->query( '//td[contains(@class, "column-created")]//time' )->item( 0 )->getAttribute( 'datetime' ) );
	}

	/**
	 * MySQL session time zones to render under.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function mysql_session_zones(): array {
		return array(
			'UTC'      => array( '+00:00' ),
			'UTC+9:00' => array( '+09:00' ),
		);
	}
}
