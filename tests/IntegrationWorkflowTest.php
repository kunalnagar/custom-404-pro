<?php
/**
 * Unit tests for the integration workflow's matrix.
 *
 * MultisiteLifecycleTest skips itself unless WordPress runs as Multisite, so
 * if the Multisite job disappeared from the matrix those tests would stop
 * running without anything failing.
 *
 * @package Custom_404_Pro
 */

use PHPUnit\Framework\TestCase;

/**
 * Integration workflow test case.
 */
class IntegrationWorkflowTest extends TestCase {

	/**
	 * Contents of integration.yml.
	 *
	 * @return string
	 */
	private function workflow(): string {
		$path = dirname( __DIR__ ) . '/.github/workflows/integration.yml';
		$this->assertFileExists( $path );
		return file_get_contents( $path );
	}

	/**
	 * The matrix includes a job that runs as Multisite.
	 */
	public function test_matrix_has_a_multisite_job() {
		$this->assertMatchesRegularExpression( '/^\s+multisite:\s*true\s*$/m', $this->workflow() );
	}

	/**
	 * The test run turns Multisite on from the matrix.
	 */
	public function test_multisite_flag_reaches_the_test_run() {
		$this->assertMatchesRegularExpression(
			'/^\s+WP_MULTISITE:\s*\$\{\{\s*matrix\.multisite\s*&&\s*\'1\'\s*\|\|\s*\'0\'\s*\}\}\s*$/m',
			$this->workflow()
		);
	}

	/**
	 * The oldest WordPress the matrix tests is the plugin's declared minimum.
	 *
	 * "Requires at least" promises the plugin works on that release. If it is
	 * lower than the oldest version CI runs, nothing checks the promise; if it
	 * is higher, CI spends a job on a release no user can install it on.
	 */
	public function test_oldest_tested_wordpress_is_the_declared_minimum() {
		$header = file_get_contents( dirname( __DIR__ ) . '/custom-404-pro.php' );
		$this->assertSame( 1, preg_match( '/^\s*\*\s*Requires at least:\s*([\d.]+)\s*$/m', $header, $declared ), 'Could not read Requires at least from the plugin header.' );

		preg_match_all( "/^\s+wp:\s*'(\d+(?:\.\d+)+)'\s*$/m", $this->workflow(), $tested );
		$this->assertNotEmpty( $tested[1], 'The matrix pins no numbered WordPress version.' );

		usort( $tested[1], 'version_compare' );
		$this->assertSame( $declared[1], $tested[1][0], 'The oldest WordPress in integration.yml must equal "Requires at least".' );
	}

	/**
	 * One job runs the declared minimum PHP on the declared minimum WordPress.
	 *
	 * The unit tests stub WordPress, so they can pass on a PHP version where
	 * the plugin fails inside the real thing. Until this job was added the
	 * oldest PHP tested against real WordPress was 8.1, while the plugin
	 * header promised 7.4.
	 */
	public function test_matrix_runs_the_minimum_php_on_the_minimum_wordpress() {
		$header = file_get_contents( dirname( __DIR__ ) . '/custom-404-pro.php' );
		$this->assertSame( 1, preg_match( '/^\s*\*\s*Requires at least:\s*([\d.]+)\s*$/m', $header, $wp ), 'Could not read Requires at least from the plugin header.' );
		$this->assertSame( 1, preg_match( '/^\s*\*\s*Requires PHP:\s*([\d.]+)\s*$/m', $header, $php ), 'Could not read Requires PHP from the plugin header.' );

		preg_match_all( "/^\s+- php:\s*'([^']+)'\s*\n\s+wp:\s*'([^']+)'\s*$/m", $this->workflow(), $jobs, PREG_SET_ORDER );
		$pairs = array();
		foreach ( $jobs as $job ) {
			$pairs[] = $job[1] . ' on ' . $job[2];
		}
		$this->assertContains( $php[1] . ' on ' . $wp[1], $pairs, 'integration.yml must run "Requires PHP" on "Requires at least".' );
	}
}
