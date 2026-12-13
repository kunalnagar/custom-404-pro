<?php
/**
 * Unit tests asserting the text domain is declared consistently.
 *
 * The text domain is written down in several places that WordPress, the
 * translation tooling and the linter each read independently. If any one of
 * them drifts, the failure is silent: strings stop translating, language
 * packs from WordPress.org stop loading, or lint enforces the wrong domain.
 * The plugin header's "Text Domain" is treated as the source of truth.
 *
 * @package Custom_404_Pro
 */

use PHPUnit\Framework\TestCase;

/**
 * Text domain consistency test case.
 */
class TextDomainTest extends TestCase {

	/**
	 * Plugin root directory.
	 *
	 * @var string
	 */
	private $root;

	/**
	 * The text domain declared in the plugin header.
	 *
	 * @var string
	 */
	private $domain;

	/**
	 * Reads the declared text domain from the plugin header.
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->root   = dirname( __DIR__ );
		$this->domain = $this->capture( '/^\s*\*\s*Text Domain:\s*(\S+)\s*$/m', $this->read( 'custom-404-pro.php' ), 'the Text Domain plugin header' );
	}

	/**
	 * Returns the contents of a file relative to the plugin root.
	 *
	 * @param string $path Relative path.
	 * @return string
	 */
	private function read( string $path ): string {
		$this->assertFileExists( $this->root . '/' . $path );
		return file_get_contents( $this->root . '/' . $path );
	}

	/**
	 * Returns the first capture group of a pattern matched against a subject.
	 *
	 * @param string $pattern Regular expression with one capture group.
	 * @param string $subject Text to search.
	 * @param string $label   Human-readable name used in the failure message.
	 * @return string The captured value.
	 */
	private function capture( string $pattern, string $subject, string $label ): string {
		$matched = preg_match( $pattern, $subject, $matches );
		$this->assertSame( 1, $matched, "Could not find {$label}." );
		return trim( $matches[1] );
	}

	/**
	 * The text domain must equal the plugin slug.
	 *
	 * WordPress.org only serves language packs for a plugin whose text domain
	 * matches its slug. The slug is the main plugin file's name.
	 */
	public function test_text_domain_matches_plugin_slug() {
		$this->assertSame( 'custom-404-pro', $this->domain );
		$this->assertFileExists( $this->root . '/' . $this->domain . '.php', 'The main plugin file must be named after the text domain.' );
	}

	/**
	 * The plugin loads translations for its declared domain, from its Domain Path.
	 */
	public function test_load_plugin_textdomain_uses_declared_domain_and_path() {
		$domain_path = $this->capture( '/^\s*\*\s*Domain Path:\s*(\S+)\s*$/m', $this->read( 'custom-404-pro.php' ), 'the Domain Path plugin header' );
		$source      = $this->read( 'includes/class-pluginclass.php' );

		$this->assertMatchesRegularExpression(
			"/load_plugin_textdomain\(\s*'" . preg_quote( $this->domain, '/' ) . "'/",
			$source,
			'load_plugin_textdomain() must load the declared Text Domain.'
		);
		$this->assertStringContainsString(
			"'" . $domain_path . "'",
			$source,
			'load_plugin_textdomain() must load from the declared Domain Path.'
		);
	}

	/**
	 * PHPCS must enforce the declared domain on every translatable string.
	 */
	public function test_phpcs_enforces_declared_domain() {
		$ruleset = $this->read( '.phpcs.xml' );

		$this->assertMatchesRegularExpression(
			'/<property\s+name="text_domain"\s+type="array">\s*<element\s+value="' . preg_quote( $this->domain, '/' ) . '"\s*\/>\s*<\/property>/',
			$ruleset,
			'.phpcs.xml must set WordPress.WP.I18n text_domain to the declared Text Domain, and only that.'
		);
	}

	/**
	 * The translation template is named for, and declares, the domain.
	 */
	public function test_pot_file_matches_declared_domain() {
		$pot = $this->read( 'languages/' . $this->domain . '.pot' );

		$this->assertStringContainsString( '"X-Domain: ' . $this->domain . '\n"', $pot, 'The .pot X-Domain header must match the declared Text Domain.' );
	}

	/**
	 * The makepot script regenerates the template for the declared domain.
	 */
	public function test_makepot_script_uses_declared_domain() {
		$composer = json_decode( $this->read( 'composer.json' ), true );
		$this->assertArrayHasKey( 'makepot', $composer['scripts'] );

		$script = $composer['scripts']['makepot'];
		$this->assertStringContainsString( '--domain=' . $this->domain . ' ', $script . ' ', 'makepot must pass --domain=<Text Domain>.' );
		$this->assertStringContainsString( '/languages/' . $this->domain . '.pot', $script, 'makepot must write languages/<Text Domain>.pot.' );
	}
}
