<?php
/**
 * Unit tests for AdminClass::client_ip().
 *
 * The logged IP used to come from the Client-IP or X-Forwarded-For request
 * headers when present. Visitors control those headers, so anyone could
 * record any address, or arbitrary text, in the log and the admin's email.
 *
 * @package Custom_404_Pro
 */

use PHPUnit\Framework\TestCase;

/**
 * Client IP test case.
 */
class ClientIpTest extends TestCase {

	/**
	 * $_SERVER as it was before the test.
	 *
	 * @var array
	 */
	private $server;

	/**
	 * Clears filters and the IP-related $_SERVER keys.
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->server             = $_SERVER;
		$GLOBALS['_test_filters'] = array();
		unset( $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_CLIENT_IP'], $_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_X_REAL_IP'] );
	}

	/**
	 * Restores $_SERVER and filters.
	 */
	protected function tearDown(): void {
		$_SERVER                  = $this->server;
		$GLOBALS['_test_filters'] = array();
		parent::tearDown();
	}

	/**
	 * The connection's address is recorded.
	 *
	 * @dataProvider valid_addresses
	 *
	 * @param string $address IP address.
	 */
	public function test_records_remote_addr( string $address ) {
		$_SERVER['REMOTE_ADDR'] = $address;

		$this->assertSame( $address, AdminClass::client_ip() );
	}

	/**
	 * Valid IPv4 and IPv6 addresses.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function valid_addresses(): array {
		return array(
			'IPv4'          => array( '203.0.113.7' ),
			'IPv6'          => array( '2001:db8::1' ),
			'IPv4-mapped'   => array( '::ffff:203.0.113.7' ),
		);
	}

	/**
	 * Headers the visitor controls are ignored.
	 */
	public function test_ignores_spoofable_headers() {
		$_SERVER['REMOTE_ADDR']          = '203.0.113.7';
		$_SERVER['HTTP_CLIENT_IP']       = '198.51.100.1';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.2, 198.51.100.3';

		$this->assertSame( '203.0.113.7', AdminClass::client_ip() );
	}

	/**
	 * Anything that is not an IP address is recorded as empty.
	 *
	 * @dataProvider invalid_addresses
	 *
	 * @param string $value REMOTE_ADDR value.
	 */
	public function test_rejects_values_that_are_not_ip_addresses( string $value ) {
		$_SERVER['REMOTE_ADDR'] = $value;

		$this->assertSame( '', AdminClass::client_ip() );
	}

	/**
	 * Values that are not a single IP address.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function invalid_addresses(): array {
		return array(
			'empty'          => array( '' ),
			'text'           => array( 'not-an-ip' ),
			'markup'         => array( '<script>alert(1)</script>' ),
			'list'           => array( '203.0.113.7, 198.51.100.2' ),
			'out of range'   => array( '256.1.1.1' ),
			'with port'      => array( '203.0.113.7:8080' ),
		);
	}

	/**
	 * No REMOTE_ADDR (CLI) records empty.
	 */
	public function test_missing_remote_addr_is_empty() {
		$this->assertSame( '', AdminClass::client_ip() );
	}

	/**
	 * A site behind a trusted proxy can supply the address through the filter.
	 */
	public function test_filter_can_supply_the_address() {
		$_SERVER['REMOTE_ADDR']    = '10.0.0.5';
		$_SERVER['HTTP_X_REAL_IP'] = '203.0.113.9';
		add_filter(
			'custom_404_pro_client_ip',
			function ( $ip ) {
				return $_SERVER['HTTP_X_REAL_IP'] ?? $ip;
			}
		);

		$this->assertSame( '203.0.113.9', AdminClass::client_ip() );
	}

	/**
	 * The filter receives REMOTE_ADDR.
	 */
	public function test_filter_receives_remote_addr() {
		$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
		$seen                   = null;
		add_filter(
			'custom_404_pro_client_ip',
			function ( $ip ) use ( &$seen ) {
				$seen = $ip;
				return $ip;
			}
		);

		AdminClass::client_ip();

		$this->assertSame( '203.0.113.7', $seen );
	}

	/**
	 * A filter returning something invalid cannot inject it into the log.
	 *
	 * @dataProvider invalid_filter_results
	 *
	 * @param mixed $result Filter return value.
	 */
	public function test_filter_result_is_validated( $result ) {
		$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
		add_filter(
			'custom_404_pro_client_ip',
			function () use ( $result ) {
				return $result;
			}
		);

		$this->assertSame( '', AdminClass::client_ip() );
	}

	/**
	 * Invalid filter results.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public function invalid_filter_results(): array {
		return array(
			'header list' => array( '203.0.113.9, 10.0.0.5' ),
			'text'        => array( 'unknown' ),
			'null'        => array( null ),
			'array'       => array( array( '203.0.113.9' ) ),
		);
	}

	/**
	 * Surrounding whitespace from a filter is trimmed, not rejected.
	 */
	public function test_filter_result_is_trimmed() {
		add_filter(
			'custom_404_pro_client_ip',
			function () {
				return " 203.0.113.9\n";
			}
		);

		$this->assertSame( '203.0.113.9', AdminClass::client_ip() );
	}
}
