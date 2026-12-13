<?php
/**
 * Unit tests for the PluginClass class.
 *
 * @package Custom_404_Pro
 */

use PHPUnit\Framework\TestCase;

/**
 * PluginClass test case.
 */
class PluginClassTest extends TestCase {

	/**
	 * Resets action and textdomain stubs before each test.
	 */
	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['_test_actions']                 = array();
		$GLOBALS['_load_plugin_textdomain_calls'] = array();
	}

	/**
	 * Asserts that load_textdomain is a public method.
	 */
	public function test_load_textdomain_is_public_method() {
		$ref    = new ReflectionClass( PluginClass::class );
		$method = $ref->getMethod( 'load_textdomain' );
		$this->assertTrue( $method->isPublic(), 'load_textdomain must be public so the plugins_loaded hook can call it' );
	}

	/**
	 * Asserts that plugins_loaded action is registered with load_textdomain on construction.
	 */
	public function test_plugins_loaded_action_is_registered_on_construction() {
		new PluginClass();

		$this->assertArrayHasKey( 'plugins_loaded', $GLOBALS['_test_actions'], 'plugins_loaded action must be registered' );

		$found = false;
		foreach ( $GLOBALS['_test_actions']['plugins_loaded'] as $entry ) {
			$cb = $entry[0];
			if ( is_array( $cb ) && $cb[0] instanceof PluginClass && 'load_textdomain' === $cb[1] ) {
				$found = true;
				break;
			}
		}
		$this->assertTrue( $found, 'plugins_loaded must be hooked to PluginClass::load_textdomain' );
	}

	/**
	 * Asserts that load_textdomain calls load_plugin_textdomain with the correct text domain.
	 */
	public function test_load_textdomain_uses_correct_text_domain() {
		$plugin = new PluginClass();
		$plugin->load_textdomain();

		$this->assertNotEmpty( $GLOBALS['_load_plugin_textdomain_calls'], 'load_plugin_textdomain must be called' );
		$this->assertSame(
			'custom-404-pro',
			$GLOBALS['_load_plugin_textdomain_calls'][0]['domain'],
			'Text domain must be "custom-404-pro"'
		);
	}

	/**
	 * Asserts that load_textdomain passes a languages path ending in /languages.
	 */
	public function test_load_textdomain_passes_languages_path() {
		$plugin = new PluginClass();
		$plugin->load_textdomain();

		$rel_path = $GLOBALS['_load_plugin_textdomain_calls'][0]['plugin_rel_path'];
		$this->assertStringEndsWith( '/languages', $rel_path, 'plugin_rel_path must end with /languages' );
	}

	/**
	 * Asserts that load_textdomain can be called more than once without error.
	 */
	public function test_load_textdomain_is_idempotent() {
		$plugin = new PluginClass();
		$plugin->load_textdomain();
		$plugin->load_textdomain();

		$this->assertCount( 2, $GLOBALS['_load_plugin_textdomain_calls'] );
	}

	/**
	 * Deleting a Multisite site drops this plugin's tables along with core's.
	 */
	public function test_site_tables_are_dropped_with_a_deleted_site() {
		$GLOBALS['_test_filters'] = array();
		new PluginClass();

		$this->assertContains(
			array( 'Helpers', 'add_site_tables' ),
			$GLOBALS['_test_filters']['wpmu_drop_tables'] ?? array(),
			'wpmu_drop_tables must be hooked to Helpers::add_site_tables'
		);
	}

	/**
	 * WordPress is told it may strip the notice parameters from the URL.
	 */
	public function test_notice_query_args_are_registered_as_removable() {
		$GLOBALS['_test_filters'] = array();
		new PluginClass();

		$found = false;
		foreach ( $GLOBALS['_test_filters']['removable_query_args'] ?? array() as $cb ) {
			if ( is_array( $cb ) && $cb[0] instanceof AdminClass && 'removable_query_args' === $cb[1] ) {
				$found = true;
			}
		}
		$this->assertTrue( $found, 'removable_query_args must be hooked to AdminClass::removable_query_args' );
	}

	/**
	 * The privacy policy suggestion is added on admin_init, where core expects it.
	 */
	public function test_privacy_policy_content_is_added_on_admin_init() {
		$GLOBALS['_test_actions'] = array();
		new PluginClass();

		$found = false;
		foreach ( $GLOBALS['_test_actions']['admin_init'] ?? array() as $entry ) {
			if ( is_array( $entry[0] ) && $entry[0][0] instanceof AdminClass && 'add_privacy_policy_content' === $entry[0][1] ) {
				$found = true;
			}
		}
		$this->assertTrue( $found, 'admin_init must be hooked to AdminClass::add_privacy_policy_content' );
	}
}
