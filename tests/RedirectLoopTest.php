<?php
/**
 * Unit tests for the redirect-loop guards.
 *
 * A 404 redirected to an address that itself 404s comes straight back to the
 * plugin, which redirects it again: the browser gives up after about twenty
 * hops and every hop writes a log row. Two ways in: a page-mode target that
 * visitors cannot see (draft, private, trashed), and a target URL that is the
 * request that just 404'd.
 *
 * @package Custom_404_Pro
 */

use PHPUnit\Framework\TestCase;

/**
 * Redirect loop test case.
 */
class RedirectLoopTest extends TestCase {

	/**
	 * $_SERVER as it was before the test.
	 *
	 * @var array
	 */
	private $server;

	/**
	 * Resets the stubs and simulates a 404 for http://example.org/missing-page/.
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->server                     = $_SERVER;
		$GLOBALS['_test_filters']         = array();
		$GLOBALS['_test_options']         = array();
		$GLOBALS['_test_transients']      = array();
		$GLOBALS['_test_permalinks']      = array();
		$GLOBALS['_test_post_status']     = array();
		$GLOBALS['_test_redirect_url']    = null;
		$GLOBALS['_test_redirect_status'] = null;
		$GLOBALS['_pll_get_post_return']  = false;
		$GLOBALS['_test_is_404']          = true;
		$_SERVER['HTTP_HOST']             = 'example.org';
		$_SERVER['REQUEST_URI']           = '/missing-page/';
	}

	/**
	 * Restores $_SERVER.
	 */
	protected function tearDown(): void {
		$_SERVER = $this->server;
		parent::tearDown();
	}

	/**
	 * Stores page-mode settings pointing at page 42.
	 */
	private function use_page_mode() {
		$GLOBALS['_test_options'][ Helpers::OPTION_KEY ] = array_merge(
			( new Helpers() )->defaults(),
			array(
				'mode'      => 'page',
				'mode_page' => '42',
			)
		);
	}

	/**
	 * A published page is redirected to.
	 */
	public function test_page_mode_redirects_to_a_published_page() {
		$this->use_page_mode();
		$GLOBALS['_test_permalinks'][42] = 'https://example.org/sorry/';

		( new AdminClass() )->custom_404_pro_redirect();

		$this->assertSame( 'https://example.org/sorry/', $GLOBALS['_test_redirect_url'] );
	}

	/**
	 * A page visitors cannot see is never redirected to.
	 *
	 * @dataProvider unviewable_statuses
	 *
	 * @param string|false $status Post status.
	 */
	public function test_page_mode_does_not_redirect_to_a_page_visitors_cannot_see( $status ) {
		$this->use_page_mode();
		$GLOBALS['_test_permalinks'][42]  = 'https://example.org/?page_id=42';
		$GLOBALS['_test_post_status'][42] = $status;

		( new AdminClass() )->custom_404_pro_redirect();

		$this->assertNull( $GLOBALS['_test_redirect_url'], 'Redirected to a page with status ' . var_export( $status, true ) . '.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export
	}

	/**
	 * Statuses that make a page 404 for visitors.
	 *
	 * @return array<string, array{0: string|false}>
	 */
	public function unviewable_statuses(): array {
		return array(
			'draft'   => array( 'draft' ),
			'pending' => array( 'pending' ),
			'private' => array( 'private' ),
			'future'  => array( 'future' ),
			'trash'   => array( 'trash' ),
			'deleted' => array( false ),
		);
	}

	/**
	 * Page mode does not redirect when the page's permalink is the 404'd URL.
	 */
	public function test_page_mode_does_not_redirect_to_the_current_url() {
		$this->use_page_mode();
		$GLOBALS['_test_permalinks'][42] = 'https://example.org/missing-page/';

		( new AdminClass() )->custom_404_pro_redirect();

		$this->assertNull( $GLOBALS['_test_redirect_url'] );
	}

	/**
	 * URLs that address the current request (http://example.org/missing-page/).
	 *
	 * @return array<string, array{0: string}>
	 */
	public function same_urls(): array {
		return array(
			'identical'            => array( 'http://example.org/missing-page/' ),
			'other scheme'         => array( 'https://example.org/missing-page/' ),
			'no trailing slash'    => array( 'https://example.org/missing-page' ),
			'upper-case host'      => array( 'https://EXAMPLE.org/missing-page/' ),
			'with fragment'        => array( 'https://example.org/missing-page/#top' ),
			'host-relative'        => array( '/missing-page/' ),
			'protocol-relative'    => array( '//example.org/missing-page' ),
		);
	}

	/**
	 * URLs that address something else.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function other_urls(): array {
		return array(
			'other path'      => array( 'https://example.org/sorry/' ),
			'other host'      => array( 'https://example.net/missing-page/' ),
			'subdomain'       => array( 'https://www.example.org/missing-page/' ),
			'other port'      => array( 'https://example.org:8443/missing-page/' ),
			'added query'     => array( 'https://example.org/missing-page/?lang=fr' ),
			'parent path'     => array( 'https://example.org/' ),
			'longer path'     => array( 'https://example.org/missing-page/child/' ),
			'relative other'  => array( '/sorry/' ),
		);
	}

	/**
	 * A target addressing the current request is recognised.
	 *
	 * @dataProvider same_urls
	 *
	 * @param string $url Target.
	 */
	public function test_recognises_the_current_url( string $url ) {
		$this->assertTrue( AdminClass::is_current_request_url( $url ) );
	}

	/**
	 * A target addressing anything else is not.
	 *
	 * @dataProvider other_urls
	 *
	 * @param string $url Target.
	 */
	public function test_does_not_mistake_another_url_for_the_current_one( string $url ) {
		$this->assertFalse( AdminClass::is_current_request_url( $url ) );
	}

	/**
	 * The request's own query string takes part in the comparison.
	 */
	public function test_query_string_of_the_request_is_compared() {
		$_SERVER['REQUEST_URI'] = '/missing-page/?lang=fr';

		$this->assertTrue( AdminClass::is_current_request_url( 'https://example.org/missing-page/?lang=fr' ) );
		$this->assertFalse( AdminClass::is_current_request_url( 'https://example.org/missing-page/' ) );
	}

	/**
	 * Without a request to compare against (CLI, cron), nothing is a match.
	 */
	public function test_no_match_without_request_data() {
		unset( $_SERVER['HTTP_HOST'], $_SERVER['REQUEST_URI'] );

		$this->assertFalse( AdminClass::is_current_request_url( '/missing-page/' ) );
	}
}
