<?php
/**
 * Unit tests asserting GitHub Actions are pinned to immutable commit SHAs.
 *
 * A tag or branch reference (actions/checkout@v2, some/action@stable) can be
 * moved by whoever controls that repository, silently changing the code that
 * runs in the workflow. The release workflow runs with WordPress.org SVN
 * credentials in its environment, so it must only run code reviewed at a
 * fixed commit. Every workflow in .github/workflows is checked.
 *
 * Also checked across workflows: one action is pinned to one commit
 * everywhere, and no checkout leaves the job token in the git config, where
 * any later step (composer scripts, test installers) could read it.
 *
 * @package Custom_404_Pro
 */

use PHPUnit\Framework\TestCase;

/**
 * Workflow action pinning test case.
 */
class WorkflowPinningTest extends TestCase {

	/**
	 * Returns every workflow file name in .github/workflows.
	 *
	 * Discovered rather than listed, so a workflow added later is checked
	 * without anyone remembering to register it.
	 *
	 * @return string[]
	 */
	private static function workflow_files(): array {
		$files = array_merge(
			glob( dirname( __DIR__ ) . '/.github/workflows/*.yml' ),
			glob( dirname( __DIR__ ) . '/.github/workflows/*.yaml' )
		);
		sort( $files );
		return array_map( 'basename', $files );
	}

	/**
	 * Workflow discovery finds the workflows, so the data-driven tests are not vacuous.
	 *
	 * PHPUnit does not fail a test whose data provider returns nothing.
	 */
	public function test_workflows_are_discovered() {
		$files = self::workflow_files();

		foreach ( array( 'ci.yml', 'integration.yml', 'release.yml' ) as $expected ) {
			$this->assertContains( $expected, $files, "Workflow discovery did not find {$expected}." );
		}
	}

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
		foreach ( self::workflow_files() as $workflow ) {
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

	/**
	 * Each action is pinned to the same commit in every workflow.
	 *
	 * Otherwise an upgrade can land in one workflow and leave another on an
	 * old release, as happened with actions/checkout (v7 in release.yml,
	 * v4 in ci.yml and integration.yml).
	 */
	public function test_each_action_is_pinned_to_one_commit_across_workflows() {
		$pins = array();
		foreach ( self::workflow_files() as $workflow ) {
			foreach ( $this->uses_lines( $workflow ) as $line_number => $line ) {
				if ( preg_match( '/uses:\s*[\'"]?([\w.-]+\/[\w.\/-]+)@([0-9a-f]{40})/', $line, $m ) ) {
					$pins[ $m[1] ][ $m[2] ][] = "{$workflow}:{$line_number}";
				}
			}
		}

		$this->assertArrayHasKey( 'actions/checkout', $pins, 'No pinned actions/checkout found; the comparison would pass vacuously.' );

		foreach ( $pins as $action => $shas ) {
			$where = array();
			foreach ( $shas as $sha => $locations ) {
				$where[] = $sha . ' at ' . implode( ', ', $locations );
			}
			$this->assertCount( 1, $shas, "{$action} is pinned to different commits: " . implode( '; ', $where ) );
		}
	}

	/**
	 * Every actions/checkout step sets persist-credentials: false.
	 *
	 * None of these workflows pushes with git, so the token checkout would
	 * otherwise store has no use and only widens what a compromised step
	 * could reach.
	 */
	public function test_every_checkout_does_not_persist_credentials() {
		$checked = 0;
		foreach ( self::workflow_files() as $workflow ) {
			$lines = file( dirname( __DIR__ ) . '/.github/workflows/' . $workflow );
			foreach ( $this->uses_lines( $workflow ) as $line_number => $line ) {
				if ( false === strpos( $line, 'actions/checkout@' ) ) {
					continue;
				}
				++$checked;
				$this->assertMatchesRegularExpression(
					'/^\s*persist-credentials:\s*false\s*$/m',
					$this->step_block( $lines, $line_number - 1 ),
					"{$workflow}:{$line_number} checks out without persist-credentials: false."
				);
			}
		}
		$this->assertGreaterThan( 0, $checked, 'No checkout steps found; the check would pass vacuously.' );
	}

	/**
	 * Returns the text of the workflow step containing a given line.
	 *
	 * The step starts at the nearest "- " list item at or above the line and
	 * runs until the next line indented no deeper than that item.
	 *
	 * @param string[] $lines Workflow lines.
	 * @param int      $index Zero-based index of a line inside the step.
	 * @return string
	 */
	private function step_block( array $lines, int $index ): string {
		$start = $index;
		while ( $start > 0 && ! preg_match( '/^(\s*)-\s/', $lines[ $start ] ) ) {
			--$start;
		}
		preg_match( '/^(\s*)-\s/', $lines[ $start ], $m );
		$indent = strlen( $m[1] );

		$block = $lines[ $start ];
		$count = count( $lines );
		for ( $i = $start + 1; $i < $count; $i++ ) {
			if ( '' !== trim( $lines[ $i ] ) && strlen( $lines[ $i ] ) - strlen( ltrim( $lines[ $i ] ) ) <= $indent ) {
				break;
			}
			$block .= $lines[ $i ];
		}
		return $block;
	}
}
