<?php
/**
 * Tests for the PHPUnit configuration files.
 *
 * @package Custom_404_Pro
 */

use PHPUnit\Framework\TestCase;

/**
 * Both test suites must fail on risky tests.
 *
 * A test that makes no assertion passes without checking anything. PHPUnit
 * only reports it as risky, and a run with risky tests still exits 0, so CI
 * stayed green. AboutPageTest::test_labels_belong_to_a_control did exactly
 * that once its page had no labels left to check.
 */
class PhpunitConfigTest extends TestCase {

	/**
	 * The config file sets failOnRisky="true".
	 *
	 * @dataProvider config_files
	 *
	 * @param string $file Config file, relative to the plugin root.
	 */
	public function test_suite_fails_on_risky_tests( string $file ) {
		$config = simplexml_load_file( dirname( __DIR__ ) . '/' . $file );

		$this->assertNotFalse( $config, "{$file} must be valid XML." );
		$this->assertSame( 'true', (string) $config['failOnRisky'], "{$file} must set failOnRisky=\"true\"." );
	}

	/**
	 * The unit and integration configs.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function config_files(): array {
		return array(
			'unit'        => array( 'phpunit.xml.dist' ),
			'integration' => array( 'phpunit-integration.xml' ),
		);
	}
}
