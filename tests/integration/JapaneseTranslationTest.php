<?php
/**
 * Integration tests for the bundled Japanese translation.
 *
 * @package Custom_404_Pro
 */

/**
 * The bundled languages/custom-404-pro-ja.mo loads through WordPress and
 * translates what the plugin actually prints.
 *
 * The plugin is not installed under WP_PLUGIN_DIR in the test environment,
 * so the .mo is loaded by its path here. PluginClassTest covers the path
 * the plugin itself registers with load_plugin_textdomain().
 */
class C404P_Integration_JapaneseTranslationTest extends WP_UnitTestCase {

	/**
	 * The locale switcher WordPress booted with.
	 *
	 * @var WP_Locale_Switcher
	 */
	private $original_switcher;

	/**
	 * Switches to Japanese and loads the bundled translation.
	 */
	public function setUp(): void {
		parent::setUp();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ActivateClass::create_tables();
		ActivateClass::initialize_options();

		// The test install has no Japanese core files, so declare ja available.
		// WP_Locale_Switcher reads the available languages once, when it is
		// built, so build a fresh one after adding the filter. Its hooks are
		// removed when WP_UnitTestCase restores the hooks after each test.
		add_filter( 'get_available_languages', array( $this, 'add_japanese' ) );
		$this->original_switcher = $GLOBALS['wp_locale_switcher'];
		$GLOBALS['wp_locale_switcher'] = new WP_Locale_Switcher();
		$GLOBALS['wp_locale_switcher']->init();
		$this->assertTrue( switch_to_locale( 'ja' ), 'Could not switch to ja.' );
		$this->assertTrue(
			load_textdomain( 'custom-404-pro', dirname( __DIR__, 2 ) . '/languages/custom-404-pro-ja.mo', 'ja' ),
			'WordPress could not load languages/custom-404-pro-ja.mo.'
		);
	}

	/**
	 * Restores English and drops the logs table.
	 */
	public function tearDown(): void {
		global $wpdb;
		unload_textdomain( 'custom-404-pro' );
		restore_current_locale();
		$GLOBALS['wp_locale_switcher'] = $this->original_switcher;
		remove_filter( 'get_available_languages', array( $this, 'add_japanese' ) );
		$_GET     = array();
		$_REQUEST = array();
		set_current_screen( 'front' );
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'custom_404_pro_logs' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		parent::tearDown();
	}

	/**
	 * Adds ja to the installed languages.
	 *
	 * @param string[] $languages Installed languages.
	 * @return string[]
	 */
	public function add_japanese( $languages ): array {
		return array_merge( (array) $languages, array( 'ja' ) );
	}

	/**
	 * The Logs screen renders in Japanese.
	 */
	public function test_logs_screen_renders_in_japanese() {
		if ( ! function_exists( 'set_current_screen' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
			require_once ABSPATH . 'wp-admin/includes/screen.php';
		}
		set_current_screen( 'toplevel_page_c4p-main' );
		$_GET     = array( 'page' => 'c4p-main' );
		$_REQUEST = $_GET;

		// WordPress 6.4 prints the bulk actions and Export only for a table with rows.
		$log             = new stdClass();
		$log->ip         = '203.0.113.7';
		$log->path       = '/missing';
		$log->referer    = '';
		$log->user_agent = 'PHPUnit';
		Helpers::singleton()->create_logs( array( $log ), false );

		ob_start();
		( new AdminClass() )->page_logs();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '<h1>ログ</h1>', $html );
		$this->assertStringContainsString( 'ログの総数: 1件', $html );
		$this->assertStringContainsString( '>すべて削除<', $html );
		$this->assertStringContainsString( '>すべてエクスポート (.csv)<', $html );
	}

	/**
	 * Formatted and plural messages come out whole, with their numbers in place.
	 */
	public function test_notice_with_a_count_is_translated() {
		$this->assertSame( array( 'success', '3件のログを削除しました。' ), AdminClass::notice_message( 'logs-pruned', 3 ) );
		$this->assertSame( array( 'success', '1件のログを削除しました。' ), AdminClass::notice_message( 'logs-pruned', 1 ) );
		$this->assertSame( array( 'success', '保存しました。' ), AdminClass::notice_message( 'saved' ) );
	}
}
