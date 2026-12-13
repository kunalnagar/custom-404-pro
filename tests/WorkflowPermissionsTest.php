<?php
/**
 * Unit tests for the token permissions of every workflow job.
 *
 * Without a permissions block a job gets the repository's default token,
 * which here can write to everything: contents, releases, pull requests,
 * issues. A compromised dependency or action in a test job could push code
 * or publish a release, and publishing a release deploys to WordPress.org.
 *
 * @package Custom_404_Pro
 */

use PHPUnit\Framework\TestCase;

/**
 * Workflow permissions test case.
 */
class WorkflowPermissionsTest extends TestCase {

	/**
	 * Jobs allowed write scopes, and exactly which.
	 *
	 * The release job attaches the built zip to the GitHub release.
	 *
	 * @var array<string, array<string, string>>
	 */
	const WRITE_ALLOWED = array(
		'release.yml:tag' => array( 'contents' => 'write' ),
	);

	/**
	 * Every job in every workflow: "file:job" => job block.
	 *
	 * @return array<string, string>
	 */
	private static function jobs(): array {
		$jobs = array();
		foreach ( glob( dirname( __DIR__ ) . '/.github/workflows/*.y*ml' ) as $path ) {
			$yaml = file_get_contents( $path );
			if ( ! preg_match( '/^jobs:\s*\n(.*)\z/ms', $yaml, $section ) ) {
				continue;
			}
			preg_match_all( '/^  ([\w-]+):\s*\n(.*?)(?=^  [\w-]+:\s*$|\z)/ms', $section[1], $matches, PREG_SET_ORDER );
			foreach ( $matches as $match ) {
				$jobs[ basename( $path ) . ':' . $match[1] ] = $match[2];
			}
		}
		ksort( $jobs );
		return $jobs;
	}

	/**
	 * Job discovery finds the jobs, so the data-driven test is not vacuous.
	 */
	public function test_jobs_are_discovered() {
		$jobs = array_keys( self::jobs() );
		foreach ( array( 'ci.yml:phpunit', 'ci.yml:plugin-check', 'integration.yml:integration', 'release.yml:tag' ) as $expected ) {
			$this->assertContains( $expected, $jobs );
		}
	}

	/**
	 * Every job.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function job_cases(): array {
		$cases = array();
		foreach ( self::jobs() as $id => $block ) {
			$cases[ $id ] = array( $id, $block );
		}
		return $cases;
	}

	/**
	 * Every job declares its permissions, and only allowlisted jobs can write.
	 *
	 * @dataProvider job_cases
	 *
	 * @param string $id    "file:job".
	 * @param string $block Job definition.
	 */
	public function test_job_declares_least_privilege_permissions( string $id, string $block ) {
		$this->assertSame(
			1,
			preg_match( '/^    permissions:[ \t]*(\{\})?[ \t]*\n((?:      [\w-]+:[ \t]*[\w-]+[ \t]*\n)*)/m', $block, $matches ),
			"{$id} has no job-level permissions block; it would get the repository's read/write default token."
		);

		preg_match_all( '/^\s*([\w-]+):\s*([\w-]+)\s*$/m', $matches[2], $scopes, PREG_SET_ORDER );
		$granted = array();
		foreach ( $scopes as $scope ) {
			$granted[ $scope[1] ] = $scope[2];
		}

		$writes = array_filter(
			$granted,
			function ( $level ) {
				return 'read' !== $level;
			}
		);
		$this->assertSame( self::WRITE_ALLOWED[ $id ] ?? array(), $writes, "{$id} grants write scopes it is not allowed." );
	}
}
