<?php
/**
 * Unit tests for .github/dependabot.yml.
 *
 * Every action is pinned to a commit SHA, which never moves on its own: without
 * version updates the pins only change when someone remembers to bump them.
 *
 * @package Custom_404_Pro
 */

use PHPUnit\Framework\TestCase;

/**
 * Dependabot config test case.
 */
class DependabotConfigTest extends TestCase {

	/**
	 * Parses the update entries: ecosystem => its block of text.
	 *
	 * @return array<string, string>
	 */
	private function updates(): array {
		$path = dirname( __DIR__ ) . '/.github/dependabot.yml';
		$this->assertFileExists( $path );
		$yaml = file_get_contents( $path );

		$this->assertMatchesRegularExpression( '/^version:\s*2\s*$/m', $yaml );
		preg_match_all( '/^  - package-ecosystem:\s*([\w-]+)\s*\n(.*?)(?=^  - |\z)/ms', $yaml, $matches, PREG_SET_ORDER );

		$updates = array();
		foreach ( $matches as $match ) {
			$updates[ $match[1] ] = $match[2];
		}
		return $updates;
	}

	/**
	 * Ecosystems the repository uses, and the evidence for each.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function ecosystems(): array {
		return array(
			'github-actions' => array( 'github-actions', '.github/workflows/ci.yml' ),
			'composer'       => array( 'composer', 'composer.json' ),
		);
	}

	/**
	 * Each ecosystem the repository uses gets weekly, directory-root updates.
	 *
	 * @dataProvider ecosystems
	 *
	 * @param string $ecosystem Dependabot ecosystem.
	 * @param string $evidence  File proving the repository uses it.
	 */
	public function test_ecosystem_is_updated_weekly( string $ecosystem, string $evidence ) {
		$this->assertFileExists( dirname( __DIR__ ) . '/' . $evidence );

		$updates = $this->updates();
		$this->assertArrayHasKey( $ecosystem, $updates, "dependabot.yml does not update {$ecosystem}." );
		$this->assertMatchesRegularExpression( '#^\s+directory:\s*/\s*$#m', $updates[ $ecosystem ] );
		$this->assertMatchesRegularExpression( '/^\s+interval:\s*weekly\s*$/m', $updates[ $ecosystem ] );
	}
}
