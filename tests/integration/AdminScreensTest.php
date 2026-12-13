<?php
/**
 * Integration tests for the admin menu, admin assets and settings markup.
 *
 * These cover the parts of the plugin that WordPress core changes underneath
 * it between releases without the plugin's own code changing: admin menu icon
 * rendering (inline SVGs since WordPress 7.2) and the bundled jQuery
 * (jQuery Migrate 3.6.0 in 7.2, ahead of jQuery 4). Running them against each
 * WordPress version in the integration matrix is what makes a "Tested up to"
 * bump mean something for the admin screens.
 *
 * @package Custom_404_Pro
 */

/**
 * Tests AdminClass menu registration, asset enqueueing and settings page output.
 */
class C404P_Integration_AdminScreensTest extends WP_UnitTestCase {

	/**
	 * The DOM IDs custom-404-pro-admin.js reads and toggles on the settings page.
	 *
	 * If any of these disappear from the markup the script fails silently: the
	 * Page and URL rows stop showing and hiding with the Mode dropdown.
	 *
	 * @var string[]
	 */
	const SCRIPT_DOM_IDS = array( 'c4p_mode', 'c4p_page', 'c4p_url', 'mode_url' );

	/**
	 * AdminClass instance under test.
	 *
	 * @var AdminClass
	 */
	private $admin;

	/**
	 * Loads the admin menu API, which the test suite does not load on its own.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	/**
	 * Set up: an administrator, empty menus and a fresh script and style registry.
	 */
	public function setUp(): void {
		parent::setUp();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		ActivateClass::create_tables();
		ActivateClass::initialize_options();

		$this->admin = new AdminClass();

		$GLOBALS['menu']        = array();
		$GLOBALS['submenu']     = array();
		$GLOBALS['wp_scripts']  = null;
		$GLOBALS['wp_styles']   = null;
		unset( $_REQUEST['page'], $_GET['tab'] );
	}

	/**
	 * Tear down: drop request state and globals so other test classes start clean.
	 */
	public function tearDown(): void {
		unset( $_REQUEST['page'], $_GET['tab'] );
		$GLOBALS['menu']       = array();
		$GLOBALS['submenu']    = array();
		$GLOBALS['wp_scripts'] = null;
		$GLOBALS['wp_styles']  = null;
		parent::tearDown();
	}

	/**
	 * Returns the registered top-level menu entry for a slug, or null.
	 *
	 * @param string $slug Menu slug.
	 * @return array|null The $menu entry.
	 */
	private function find_menu( string $slug ) {
		foreach ( $GLOBALS['menu'] as $item ) {
			if ( isset( $item[2] ) && $slug === $item[2] ) {
				return $item;
			}
		}
		return null;
	}

	// -------------------------------------------------------------------------
	// Admin menu
	// -------------------------------------------------------------------------

	/**
	 * The top-level menu registers with the Dashicon slug.
	 *
	 * WordPress 7.2 renders core Dashicons in the admin menu as inline SVGs by
	 * mapping this slug, so it must reach core unchanged.
	 */
	public function test_create_menu_registers_top_level_page_with_dashicon() {
		$this->admin->create_menu();

		$item = $this->find_menu( 'c4p-main' );
		$this->assertNotNull( $item, 'The c4p-main top-level menu was not registered.' );
		$this->assertSame( 'manage_options', $item[1] );
		$this->assertSame( 'dashicons-chart-bar', $item[6] );
	}

	/**
	 * Logs, Settings and About are registered as submenus, in that order.
	 */
	public function test_create_menu_registers_all_submenus() {
		$this->admin->create_menu();

		$this->assertArrayHasKey( 'c4p-main', $GLOBALS['submenu'] );
		$this->assertSame(
			array( 'c4p-main', 'c4p-settings', 'c4p-about' ),
			array_column( $GLOBALS['submenu']['c4p-main'], 2 )
		);
	}

	/**
	 * Users without manage_options get no menu at all.
	 */
	public function test_create_menu_registers_nothing_for_non_admins() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->admin->create_menu();

		$this->assertNull( $this->find_menu( 'c4p-main' ) );
		$this->assertArrayNotHasKey( 'c4p-main', $GLOBALS['submenu'] );
	}

	// -------------------------------------------------------------------------
	// Admin script
	// -------------------------------------------------------------------------

	/**
	 * Pages that load the admin script.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function script_pages(): array {
		return array(
			'settings' => array( 'c4p-settings' ),
			'logs'     => array( 'c4p-main' ),
		);
	}

	/**
	 * The admin script is enqueued on the plugin pages that use it.
	 *
	 * @dataProvider script_pages
	 *
	 * @param string $page The page query arg.
	 */
	public function test_admin_script_is_enqueued_on_plugin_pages( string $page ) {
		$_REQUEST['page'] = $page;

		$this->admin->enqueue_scripts();

		$this->assertTrue( wp_script_is( 'custom-404-pro-admin-js', 'enqueued' ) );
	}

	/**
	 * The admin script is not enqueued on any other admin page.
	 */
	public function test_admin_script_is_not_enqueued_elsewhere() {
		$_REQUEST['page'] = 'some-other-plugin';
		$this->admin->enqueue_scripts();
		$this->assertFalse( wp_script_is( 'custom-404-pro-admin-js', 'enqueued' ) );

		unset( $_REQUEST['page'] );
		$this->admin->enqueue_scripts();
		$this->assertFalse( wp_script_is( 'custom-404-pro-admin-js', 'enqueued' ) );
	}

	/**
	 * The admin script depends on the core jQuery handle and nothing else.
	 *
	 * Depending on jquery-migrate (or a jQuery UI handle) directly would tie the
	 * plugin to whatever core bundles; 'jquery' is the stable public handle.
	 */
	public function test_admin_script_depends_only_on_core_jquery() {
		$_REQUEST['page'] = 'c4p-settings';

		$this->admin->enqueue_scripts();

		$script = wp_scripts()->query( 'custom-404-pro-admin-js', 'registered' );
		$this->assertInstanceOf( _WP_Dependency::class, $script );
		$this->assertSame( array( 'jquery' ), $script->deps );
	}

	/**
	 * The admin script's whole dependency chain resolves on this WordPress version.
	 *
	 * If core renamed, split or dropped a jQuery handle (as a jQuery 4 move
	 * might), the script would silently not print. all_deps() returns false
	 * when any dependency in the chain is unregistered.
	 */
	public function test_admin_script_dependency_chain_resolves() {
		$_REQUEST['page'] = 'c4p-settings';
		$this->admin->enqueue_scripts();

		$scripts = wp_scripts();
		$this->assertTrue( $scripts->all_deps( array( 'custom-404-pro-admin-js' ) ), 'A dependency of the admin script is not registered.' );
		$this->assertContains( 'jquery-core', $scripts->to_do, 'jQuery itself is not in the resolved dependency chain.' );
	}

	// -------------------------------------------------------------------------
	// Admin stylesheet
	// -------------------------------------------------------------------------

	/**
	 * The admin stylesheet is enqueued on all three plugin pages.
	 */
	public function test_admin_style_is_enqueued_on_every_plugin_page() {
		foreach ( array( 'c4p-main', 'c4p-settings', 'c4p-about' ) as $page ) {
			$GLOBALS['wp_styles'] = null;
			$_REQUEST['page']     = $page;

			$this->admin->enqueue_styles();

			$this->assertTrue( wp_style_is( 'custom-404-pro-admin-css', 'enqueued' ), "Stylesheet not enqueued on {$page}." );
		}
	}

	/**
	 * The admin stylesheet is not enqueued on any other admin page.
	 */
	public function test_admin_style_is_not_enqueued_elsewhere() {
		$_REQUEST['page'] = 'some-other-plugin';

		$this->admin->enqueue_styles();

		$this->assertFalse( wp_style_is( 'custom-404-pro-admin-css', 'enqueued' ) );
	}

	// -------------------------------------------------------------------------
	// Settings page markup
	// -------------------------------------------------------------------------

	/**
	 * The settings page renders every element the admin script relies on.
	 */
	public function test_settings_page_renders_the_elements_the_admin_script_uses() {
		ob_start();
		$this->admin->page_settings();
		$html = ob_get_clean();

		foreach ( self::SCRIPT_DOM_IDS as $id ) {
			$this->assertStringContainsString( 'id="' . $id . '"', $html, "Settings page is missing #{$id}, which custom-404-pro-admin.js uses." );
		}
	}

	/**
	 * Every DOM ID the settings page must render is actually used by the script.
	 *
	 * Keeps SCRIPT_DOM_IDS honest: if the script stops using an ID, this list
	 * (and the markup test above) should be updated with it.
	 */
	public function test_admin_script_uses_every_listed_dom_id() {
		$js = file_get_contents( dirname( __DIR__, 2 ) . '/admin/js/custom-404-pro-admin.js' );

		foreach ( self::SCRIPT_DOM_IDS as $id ) {
			$this->assertStringContainsString( '#' . $id, $js, "custom-404-pro-admin.js no longer references #{$id}." );
		}
	}
}
