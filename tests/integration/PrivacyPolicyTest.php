<?php
/**
 * Integration tests for the suggested privacy policy text.
 *
 * @package Custom_404_Pro
 */

/**
 * Privacy policy test case.
 */
class C404P_Integration_PrivacyPolicyTest extends WP_UnitTestCase {

	/**
	 * Sets up an admin request after admin_init, where core accepts suggestions.
	 */
	public function setUp(): void {
		parent::setUp();
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-policy-content.php';
		if ( ! function_exists( 'set_current_screen' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
			require_once ABSPATH . 'wp-admin/includes/screen.php';
		}
		set_current_screen( 'dashboard' );
		$GLOBALS['wp_actions']['admin_init'] = 1;
	}

	/**
	 * Restores the front-end context.
	 */
	public function tearDown(): void {
		unset( $GLOBALS['wp_actions']['admin_init'] );
		set_current_screen( 'front' );
		parent::tearDown();
	}

	/**
	 * Returns this plugin's entry from the Policy Guide, or null.
	 *
	 * @return array|null
	 */
	private function suggestion(): ?array {
		foreach ( WP_Privacy_Policy_Content::get_suggested_policy_text() as $entry ) {
			if ( 'Custom 404 Pro' === $entry['plugin_name'] ) {
				return $entry;
			}
		}
		return null;
	}

	/**
	 * The plugin adds a Policy Guide entry describing everything it records.
	 */
	public function test_policy_guide_lists_what_the_log_records() {
		( new AdminClass() )->add_privacy_policy_content();

		$entry = $this->suggestion();
		$this->assertNotNull( $entry, 'Custom 404 Pro has no entry in the Policy Guide.' );

		$text = wp_strip_all_tags( $entry['policy_text'] );
		foreach ( array( 'IP address', 'user agent', 'linked to it', 'address you requested', 'retention period', 'by email' ) as $fact ) {
			$this->assertStringContainsString( $fact, $text, "The suggested policy does not mention: {$fact}." );
		}
	}

	/**
	 * Guidance for the admin is marked so the Policy Guide does not copy it.
	 */
	public function test_admin_guidance_is_marked_as_tutorial() {
		( new AdminClass() )->add_privacy_policy_content();

		$html = $this->suggestion()['policy_text'] ?? '';
		$this->assertMatchesRegularExpression( '#<p class="privacy-policy-tutorial">[^<]*export and erasure tools[^<]*</p>#', $html );
		$this->assertStringContainsString( '<strong class="privacy-policy-tutorial">Suggested text: </strong>', $html );
	}
}
