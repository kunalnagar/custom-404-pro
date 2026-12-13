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
}
