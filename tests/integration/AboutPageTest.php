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
	 * Renders the About page and returns it as an XPath over the DOM.
	 *
	 * @return DOMXPath
	 */
	private function render_dom(): DOMXPath {
		$doc = new DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><div>' . $this->render() . '</div>' );
		libxml_clear_errors();
		return new DOMXPath( $doc );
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
		$this->assertMatchesRegularExpression( '#<a href="https://www\.kunalnagar\.in"[^>]*>Kunal Nagar<span class="screen-reader-text">#', $html );
	}

	/**
	 * The donate button is a link; nothing is fetched from PayPal on page load.
	 */
	public function test_donate_button_loads_nothing_from_paypal() {
		$html = $this->render();

		$this->assertDoesNotMatchRegularExpression( '#src=["\']https?://[^"\']*paypal#i', $html );
		$this->assertMatchesRegularExpression( '#<a [^>]*href="https://www\.paypal\.com/donate/\?business=YEKFFE2HSGHTJ#', $html );
	}

	/**
	 * Every image has an alt attribute; screen readers read out the file name otherwise.
	 */
	public function test_every_image_has_alt_text() {
		$xpath = $this->render_dom();

		$this->assertGreaterThan( 0, $xpath->query( '//img' )->length );
		$this->assertSame( 0, $xpath->query( '//img[not(@alt)]' )->length, 'An image on the About page has no alt attribute.' );
	}

	/**
	 * Headings go down one level at a time, so the page outline has no holes.
	 *
	 * The boxes used h3 straight under the page's h1.
	 */
	public function test_headings_do_not_skip_levels() {
		$levels = array();
		foreach ( $this->render_dom()->query( '//h1|//h2|//h3|//h4|//h5|//h6' ) as $heading ) {
			$levels[] = (int) substr( $heading->nodeName, 1 );
		}

		$this->assertSame( 1, $levels[0] ?? null, 'The page starts with its h1.' );
		for ( $i = 1, $n = count( $levels ); $i < $n; $i++ ) {
			$this->assertLessThanOrEqual( $levels[ $i - 1 ] + 1, $levels[ $i ], 'Heading levels jump from h' . $levels[ $i - 1 ] . ' to h' . $levels[ $i ] . '.' );
		}
	}

	/**
	 * Every label belongs to a form control; the page has no form, so it has no labels.
	 */
	public function test_labels_belong_to_a_control() {
		$xpath   = $this->render_dom();
		$orphans = array();

		// Collected first and asserted once: an assertion inside the loop made
		// no assertion at all on a page with no labels, and PHPUnit flagged
		// the test as risky while it passed.
		foreach ( $xpath->query( '//label' ) as $label ) {
			$for      = $label->getAttribute( 'for' );
			$attached = ( '' !== $for && $xpath->query( '//*[@id="' . $for . '"]' )->length > 0 ) || $xpath->query( './/input|.//select|.//textarea', $label )->length > 0;
			if ( ! $attached ) {
				$orphans[] = trim( $label->textContent );
			}
		}

		$this->assertSame( array(), $orphans, 'Labels attached to no control.' );
	}

	/**
	 * Every link that opens a new tab says so to screen readers.
	 */
	public function test_new_tab_links_are_announced() {
		$xpath = $this->render_dom();
		$links = $xpath->query( '//a[@target="_blank"]' );

		$this->assertGreaterThan( 0, $links->length );
		foreach ( $links as $link ) {
			$this->assertSame( 1, $xpath->query( './/*[contains(@class, "screen-reader-text")]', $link )->length, 'Link to ' . $link->getAttribute( 'href' ) . ' opens a new tab without saying so.' );
		}
	}

	/**
	 * The author bio goes through translation like the rest of the screen.
	 */
	public function test_bio_is_translatable() {
		// Marks every string the plugin translates. A prefix, not a case change,
		// so sprintf() placeholders such as %1$s stay intact.
		$mark = function ( $translation, $text, $domain ) {
			return 'custom-404-pro' === $domain ? '[t]' . $translation : $translation;
		};
		add_filter( 'gettext', $mark, 10, 3 );
		$html = $this->render();
		remove_filter( 'gettext', $mark, 10 );

		$this->assertStringContainsString( '[t]Hi.', $html );
		$this->assertStringContainsString( '[t]My name is <b>Kunal Nagar</b>', $html );
		$this->assertStringContainsString( '[t]For more info and résumé', $html );
	}
}
