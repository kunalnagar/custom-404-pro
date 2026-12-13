<?php
/**
 * Integration tests for the About screen.
 *
 * @package Custom_404_Pro
 */

/**
 * About page test case.
 */
class C404P_Integration_AboutPageTest extends WP_UnitTestCase {

	/**
	 * Renders the About page as an administrator.
	 *
	 * @return string
	 */
	private function render(): string {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		ob_start();
		( new AdminClass() )->page_about();
		return (string) ob_get_clean();
	}

	/**
	 * The version shown is read from the plugin header, wherever the plugin lives.
	 *
	 * The page used to build the path from a hard-coded "custom-404-pro"
	 * folder name, so in CI (a checkout named after the repository) and on any
	 * install under another folder name it showed no name or version.
	 */
	public function test_shows_the_plugin_name_and_version() {
		$html = $this->render();

		$this->assertStringContainsString( '<b>Custom 404 Pro</b>', $html );
		$this->assertStringContainsString( '<b>' . CUSTOM_404_PRO_VERSION . '</b>', $html );
	}

	/**
	 * No escaped markup leaks onto the page as visible text.
	 *
	 * get_plugin_data() wraps Title and Author in links unless told not to;
	 * escaping that showed "<a href=...>Custom 404 Pro</a>" as text.
	 */
	public function test_plugin_info_shows_no_escaped_markup() {
		$html = $this->render();

		$this->assertStringNotContainsString( '&lt;a ', $html );
		$this->assertMatchesRegularExpression( '#<a href="https://www\.kunalnagar\.in"[^>]*>Kunal Nagar</a>#', $html );
	}

	/**
	 * The donate button is a link; nothing is fetched from PayPal on page load.
	 */
	public function test_donate_button_loads_nothing_from_paypal() {
		$html = $this->render();

		$this->assertDoesNotMatchRegularExpression( '#src=["\']https?://[^"\']*paypal#i', $html );
		$this->assertMatchesRegularExpression( '#<a [^>]*href="https://www\.paypal\.com/donate/\?business=YEKFFE2HSGHTJ#', $html );
	}
}
