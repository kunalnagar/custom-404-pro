<?php
/**
 * Tests that the contributor documentation matches the repository.
 *
 * @package Custom_404_Pro
 */

use PHPUnit\Framework\TestCase;

/**
 * CONTRIBUTING.md, README.md and readme.txt only point at things that exist.
 *
 * Contributor docs go stale silently: the old README told translators to copy
 * the .pot by hand, which produces a .po without the headers the checks need.
 */
class ContributingDocsTest extends TestCase {

	/**
	 * Plugin root.
	 *
	 * @var string
	 */
	private $root;

	/**
	 * Sets the plugin root.
	 */
	protected function setUp(): void {
		$this->root = dirname( __DIR__ );
	}

	/**
	 * Reads a file from the plugin root.
	 *
	 * @param string $file Relative path.
	 * @return string
	 */
	private function read( string $file ): string {
		$this->assertFileExists( $this->root . '/' . $file );
		return (string) file_get_contents( $this->root . '/' . $file );
	}

	/**
	 * The developer docs.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function docs(): array {
		return array(
			'CONTRIBUTING.md' => array( 'CONTRIBUTING.md' ),
			'README.md'       => array( 'README.md' ),
		);
	}

	/**
	 * Every `composer <script>` the docs mention is defined in composer.json.
	 *
	 * @dataProvider docs
	 *
	 * @param string $doc Document.
	 */
	public function test_composer_commands_exist( string $doc ) {
		$scripts = array_keys( json_decode( $this->read( 'composer.json' ), true )['scripts'] ?? array() );
		preg_match_all( '/\bcomposer ([a-z][a-z0-9:-]*)/', $this->read( $doc ), $found );

		$missing = array_diff( array_unique( $found[1] ), $scripts, array( 'install', 'update', 'require' ) );
		$this->assertSame( array(), array_values( $missing ), "{$doc} mentions composer scripts that do not exist." );
	}

	/**
	 * Every repository path the docs name in backticks exists.
	 *
	 * @dataProvider docs
	 *
	 * @param string $doc Document.
	 */
	public function test_paths_exist( string $doc ) {
		preg_match_all( '#`((?:languages|tests|bin|\.github)/[^`<>*\s]+)`#', $this->read( $doc ), $found );

		$missing = array_filter(
			array_unique( $found[1] ),
			function ( $path ) {
				return ! file_exists( $this->root . '/' . $path );
			}
		);
		$this->assertSame( array(), array_values( $missing ), "{$doc} names paths that do not exist." );
	}

	/**
	 * Links to translate.wordpress.org and the issue form use the real slug and template.
	 */
	public function test_translation_links_point_at_this_plugin() {
		$slug = basename( $this->root . '/custom-404-pro.php', '.php' );
		foreach ( array( 'CONTRIBUTING.md', 'README.md', 'readme.txt' ) as $doc ) {
			$text = $this->read( $doc );

			preg_match_all( '#translate\.wordpress\.org/projects/wp-plugins/([^/)\s]+)#', $text, $projects );
			$this->assertNotEmpty( $projects[1], "{$doc} does not link the translation project." );
			$this->assertSame( array( $slug ), array_values( array_unique( $projects[1] ) ), "{$doc} links another plugin's translation project." );

			preg_match_all( '#issues/new\?template=([^)\s]+)#', $text, $templates );
			foreach ( $templates[1] as $template ) {
				$this->assertFileExists( $this->root . '/.github/ISSUE_TEMPLATE/' . $template, "{$doc} links a missing issue template." );
			}
		}
	}

	/**
	 * CONTRIBUTING.md lists every bundled translation and the right string count.
	 */
	public function test_contributing_lists_bundled_languages_and_string_count() {
		$doc = $this->read( 'CONTRIBUTING.md' );

		foreach ( glob( $this->root . '/languages/custom-404-pro-*.po' ) as $po ) {
			$this->assertStringContainsString( '`languages/' . basename( $po ) . '`', $doc, 'CONTRIBUTING.md must list the bundled ' . basename( $po ) . '.' );
		}

		$strings = preg_match_all( '/^msgid "(?!")/m', $this->read( 'languages/custom-404-pro.pot' ) ) + preg_match_all( '/^msgid ""\n"/m', $this->read( 'languages/custom-404-pro.pot' ) );
		$this->assertStringContainsString( "The plugin has {$strings} strings", $doc, 'Update the string count in CONTRIBUTING.md.' );
	}
}
