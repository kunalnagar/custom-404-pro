<?php
/**
 * Guards the lint gate itself against silent weakening.
 *
 * A lint dependency upgrade can fail two ways. Loudly: new rules flag existing
 * code and CI goes red. Silently: a standard stops loading, a sniff is renamed
 * or an installer path changes, and PHPCS runs fewer rules while still
 * reporting "clean". The second looks identical to a healthy gate.
 *
 * This test runs the project ruleset over a deliberately broken fixture and
 * fails if any expected violation is no longer reported, so every Renovate or
 * Dependabot bump of PHPCS, WPCS or PHPCSUtils is checked automatically.
 *
 * @package Custom_404_Pro
 */

use PHPUnit\Framework\TestCase;

/**
 * PHPCS canary test case.
 */
class PhpcsCanaryTest extends TestCase {

	/**
	 * Sniffs the fixture must trigger. Losing any of them fails the build.
	 *
	 * @var string[]
	 */
	const EXPECTED_SNIFFS = array(
		'WordPress.Security.EscapeOutput.OutputNotEscaped',
		'WordPress.DB.PreparedSQL.InterpolatedNotPrepared',
		'Squiz.PHP.Eval.Discouraged',
		'WordPress.PHP.RestrictedPHPFunctions.create_function_create_function',
		'WordPress.Security.NonceVerification.Missing',
		'WordPress.Security.NonceVerification.Recommended',
		'PHPCompatibility.FunctionUse.RemovedFunctions.eachDeprecated',
		'PHPCompatibility.Extensions.RemovedExtensions.mysql_DeprecatedRemoved',
		'WordPress.WP.I18n.TextDomainMismatch',
		'WordPress.WP.I18n.MissingArgDomain',
	);

	/**
	 * Temporary directory holding the fixture copy and report.
	 *
	 * @var string
	 */
	private $tmp_dir;

	/**
	 * Creates a scratch directory for the run.
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->tmp_dir = sys_get_temp_dir() . '/c4p-phpcs-canary-' . uniqid();
		mkdir( $this->tmp_dir );
	}

	/**
	 * Removes the scratch directory.
	 */
	protected function tearDown(): void {
		array_map( 'unlink', glob( $this->tmp_dir . '/*' ) );
		rmdir( $this->tmp_dir );
		parent::tearDown();
	}

	/**
	 * Runs the project ruleset over the fixture and returns the JSON report.
	 *
	 * The fixture is copied out of tests/ first: the ruleset excludes tests/*,
	 * and PHPCS applies that exclusion even to a file named on the command
	 * line, exiting 0 without checking anything.
	 *
	 * @return array Decoded PHPCS JSON report.
	 */
	private function run_phpcs(): array {
		$root    = dirname( __DIR__ );
		$fixture = $this->tmp_dir . '/phpcs-canary.php';
		$report  = $this->tmp_dir . '/report.json';
		copy( __DIR__ . '/fixtures/phpcs-canary.php', $fixture );

		$command = implode(
			' ',
			array(
				escapeshellarg( PHP_BINARY ),
				escapeshellarg( $root . '/vendor/squizlabs/php_codesniffer/bin/phpcs' ),
				escapeshellarg( '--standard=' . $root . '/.phpcs.xml' ),
				'--no-colors',
				escapeshellarg( '--report-json=' . $report ),
				escapeshellarg( $fixture ),
			)
		);
		exec( $command . ' 2>&1', $output, $exit_code );

		$this->assertFileExists( $report, "PHPCS wrote no report. Output:\n" . implode( "\n", $output ) );
		$this->assertNotSame( 0, $exit_code, 'PHPCS exited 0 on a file full of violations.' );

		return json_decode( file_get_contents( $report ), true );
	}

	/**
	 * The fixture was actually linted, not silently skipped.
	 */
	public function test_phpcs_checks_the_fixture() {
		$report = $this->run_phpcs();

		$this->assertCount( 1, $report['files'], 'PHPCS did not process the fixture file.' );
		$this->assertGreaterThan( 0, $report['totals']['errors'] );
	}

	/**
	 * Every guarded rule still reports its violation.
	 */
	public function test_every_expected_sniff_still_fires() {
		$report  = $this->run_phpcs();
		$sources = array();
		foreach ( $report['files'] as $file ) {
			foreach ( $file['messages'] as $message ) {
				$sources[] = $message['source'];
			}
		}

		foreach ( self::EXPECTED_SNIFFS as $sniff ) {
			$this->assertContains( $sniff, $sources, "Lint no longer reports {$sniff}. A dependency upgrade or a .phpcs.xml change has weakened the PHPCS gate." );
		}
	}
}
