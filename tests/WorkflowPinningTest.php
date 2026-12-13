<?php
/**
 * Unit tests asserting GitHub Actions are pinned to immutable commit SHAs.
 *
 * A tag or branch reference (actions/checkout@v2, some/action@stable) can be
 * moved by whoever controls that repository, silently changing the code that
 * runs in the workflow. The release workflow runs with WordPress.org SVN
 * credentials in its environment, so it must only run code reviewed at a
 * fixed commit.
 *
 * @package Custom_404_Pro
 */

use PHPUnit\Framework\TestCase;

/**
 * Workflow action pinning test case.
 */
class WorkflowPinningTest extends TestCase {

	/**
	 * Workflows that must pin every action to a commit SHA.
	 *
	 * Add a workflow here once its actions have been pinned.
	 *
	 * @var string[]
	 */
	const PINNED_WORKFLOWS = array( 'release.yml' );

	/**
	 * Returns every `uses:` reference in a workflow, keyed by line number.
	 *
	 * @param string $workflow Workflow file name in .github/workflows.
	 * @return array<int, string> Line number => full line.
	 */
	private function uses_lines( string $workflow ): array {
		$path = dirname( __DIR__ ) . '/.github/workflows/' . $workflow;
		$this->assertFileExists( $path );

		$uses = array();
		foreach ( file( $path ) as $index => $line ) {
			if ( preg_match( '/^\s*-?\s*uses:\s*/', $line ) ) {
				$uses[ $index + 1 ] = rtrim( $line );
			}
		}
		return $uses;
	}

	/**
	 * Workflows under test.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function pinned_workflows(): array {
		$cases = array();
		foreach ( self::PINNED_WORKFLOWS as $workflow ) {
			$cases[ $workflow ] = array( $workflow );
		}
		return $cases;
	}

	/**
	 * The workflow uses at least one action, so the pinning check is not vacuous.
	 *
	 * @dataProvider pinned_workflows
	 *
	 * @param string $workflow Workflow file name.
	 */
	public function test_workflow_has_actions_to_check( string $workflow ) {
		$this->assertNotEmpty( $this->uses_lines( $workflow ), "{$workflow} has no uses: lines; the pinning check would pass vacuously." );
	}

	/**
	 * Every remote action is pinned to a full 40-character commit SHA.
	 *
	 * Local actions (./path) and Docker images are out of scope.
	 *
	 * @dataProvider pinned_workflows
	 *
	 * @param string $workflow Workflow file name.
	 */
	public function test_every_action_is_pinned_to_a_commit_sha( string $workflow ) {
		foreach ( $this->uses_lines( $workflow ) as $line_number => $line ) {
			if ( preg_match( '/uses:\s*[\'"]?(\.\/|docker:\/\/)/', $line ) ) {
				continue;
			}
			$this->assertMatchesRegularExpression(
				'/uses:\s*[\'"]?[\w.-]+\/[\w.\/-]+@[0-9a-f]{40}[\'"]?(\s|$)/',
				$line,
				"{$workflow}:{$line_number} must pin the action to a full commit SHA, not a tag or branch."
			);
		}
	}

	/**
	 * Every pinned SHA carries a comment naming the version it corresponds to.
	 *
	 * Without it, nobody can tell which release a SHA is, or whether it is
	 * out of date, and update tooling cannot bump it.
	 *
	 * @dataProvider pinned_workflows
	 *
	 * @param string $workflow Workflow file name.
	 */
	public function test_every_pinned_sha_names_its_version( string $workflow ) {
		foreach ( $this->uses_lines( $workflow ) as $line_number => $line ) {
			if ( ! preg_match( '/@[0-9a-f]{40}/', $line ) ) {
				continue;
			}
			$this->assertMatchesRegularExpression(
				'/@[0-9a-f]{40}[\'"]?\s+#\s*v?\d+\.\d+\.\d+\s*$/',
				$line,
				"{$workflow}:{$line_number} must end with a '# <version>' comment naming the release the SHA corresponds to."
			);
		}
	}
}
