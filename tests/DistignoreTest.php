<?php
/**
 * Unit tests for what ships in the WordPress.org release.
 *
 * The release workflow's deploy action rsyncs the repository into SVN trunk
 * with --exclude-from=.distignore. This test builds the release the same way
 * (tracked files only, as a fresh CI checkout has them, then the same rsync)
 * and checks the result: everything the plugin loads at runtime ships, and
 * nothing else does. Before .distignore existed, every release shipped the
 * test suite, CI configuration and a deliberately insecure PHPCS fixture.
 *
 * @package Custom_404_Pro
 */

use PHPUnit\Framework\TestCase;

/**
 * Release contents test case.
 */
class DistignoreTest extends TestCase {

	/**
	 * Paths allowed in the release, relative to the plugin root.
	 *
	 * Anything else that ships fails the build, so a new development file
	 * added to the repository cannot leak into the release unnoticed.
	 *
	 * @var string[]
	 */
	const ALLOWED = array(
		'#^custom-404-pro\.php$#',
		'#^readme\.txt$#',
		'#^LICENSE\.txt$#',
		'#^index\.php$#',
		'#^admin/.+#',
		'#^includes/.+#',
		'#^languages/[^/]+\.pot$#',
		// Bundled translations: the source .po and the compiled .mo WordPress loads.
		'#^languages/custom-404-pro-[a-z]{2,3}(_[A-Z]{2})?(_[a-z]+)?\.(po|mo)$#',
	);

	/**
	 * Plugin root directory.
	 *
	 * @var string
	 */
	private static $root;

	/**
	 * Built release file list, relative paths, sorted. Built once per class.
	 *
	 * @var string[]
	 */
	private static $shipped;

	/**
	 * Scratch directory holding the source copy and the built release.
	 *
	 * @var string
	 */
	private static $tmp;

	/**
	 * Builds the release once for all tests in this class.
	 */
	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();
		self::$root = dirname( __DIR__ );
		self::$tmp  = sys_get_temp_dir() . '/c4p-distignore-' . uniqid();
		mkdir( self::$tmp . '/src', 0777, true );
		mkdir( self::$tmp . '/release', 0777, true );
	}

	/**
	 * Removes the scratch directory.
	 */
	public static function tearDownAfterClass(): void {
		exec( 'rm -rf ' . escapeshellarg( self::$tmp ) );
		parent::tearDownAfterClass();
	}

	/**
	 * Returns the release file list, building it on first use.
	 *
	 * @return string[]
	 */
	private function shipped(): array {
		if ( null !== self::$shipped ) {
			return self::$shipped;
		}

		// 1. Tracked files only, as actions/checkout produces them. Untracked
		// local files (vendor/, caches) never reach the release workflow.
		exec( 'git -C ' . escapeshellarg( self::$root ) . ' ls-files -z 2>&1', $output, $exit_code );
		$this->assertSame( 0, $exit_code, "git ls-files failed:\n" . implode( "\n", $output ) );
		$tracked = array_filter( explode( "\0", implode( "\n", $output ) ) );
		$this->assertContains( 'custom-404-pro.php', $tracked, 'git ls-files did not list the main plugin file.' );

		foreach ( $tracked as $path ) {
			if ( ! is_file( self::$root . '/' . $path ) ) {
				continue; // Tracked but deleted in the working tree.
			}
			$target = self::$tmp . '/src/' . $path;
			if ( ! is_dir( dirname( $target ) ) ) {
				mkdir( dirname( $target ), 0777, true );
			}
			copy( self::$root . '/' . $path, $target );
		}

		// 2. The same rsync the deploy action runs into SVN trunk.
		$command = sprintf(
			'rsync -rc --exclude-from=%s %s %s 2>&1',
			escapeshellarg( self::$root . '/.distignore' ),
			escapeshellarg( self::$tmp . '/src/' ),
			escapeshellarg( self::$tmp . '/release/' )
		);
		exec( $command, $rsync_output, $rsync_exit );
		$this->assertSame( 0, $rsync_exit, "rsync failed (is it installed?):\n" . implode( "\n", $rsync_output ) );

		$files    = array();
		$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( self::$tmp . '/release', FilesystemIterator::SKIP_DOTS ) );
		foreach ( $iterator as $file ) {
			$files[] = substr( $file->getPathname(), strlen( self::$tmp . '/release/' ) );
		}
		sort( $files );

		self::$shipped = $files;
		return $files;
	}

	/**
	 * Resolves a literal include/require path in a shipped PHP file.
	 *
	 * Handles the forms this plugin uses. Paths built from ABSPATH are
	 * WordPress core and are not resolved (null).
	 *
	 * @param string $file    Shipped file containing the statement, relative to root.
	 * @param string $operand The include/require operand source text.
	 * @return string|null Resolved path relative to root, or null if out of scope.
	 */
	private function resolve_include( string $file, string $operand ) {
		$dir = dirname( $file );
		$dir = '.' === $dir ? '' : $dir;

		if ( false !== strpos( $operand, 'ABSPATH' ) ) {
			return null;
		}
		if ( ! preg_match( "/'([^']+)'\s*$/", $operand, $literal ) ) {
			$this->fail( "{$file}: cannot resolve include operand `{$operand}`; teach DistignoreTest this form." );
		}
		$relative = ltrim( $literal[1], '/' );

		if ( preg_match( '/plugin_dir_path\(\s*__DIR__\s*\)/', $operand ) ) {
			$base = dirname( '/' . $dir );
		} else {
			// plugin_dir_path( __FILE__ ), __DIR__ . '/x' and bare 'x' all
			// resolve against the including file's own directory.
			$base = '/' . $dir;
		}
		return ltrim( rtrim( $base, '/' ) . '/' . $relative, '/' );
	}

	// -------------------------------------------------------------------------
	// Everything the plugin needs ships
	// -------------------------------------------------------------------------

	/**
	 * The core plugin files ship.
	 */
	public function test_core_plugin_files_ship() {
		foreach ( array( 'custom-404-pro.php', 'readme.txt', 'LICENSE.txt', 'index.php', 'languages/custom-404-pro.pot', 'admin/views/me.jpg' ) as $required ) {
			$this->assertContains( $required, $this->shipped(), "{$required} is missing from the release." );
		}
	}

	/**
	 * Every tracked file under admin/ and includes/ ships.
	 */
	public function test_all_runtime_code_ships() {
		exec( 'git -C ' . escapeshellarg( self::$root ) . ' ls-files admin includes', $runtime );
		$this->assertNotEmpty( $runtime );

		foreach ( $runtime as $path ) {
			$this->assertContains( $path, $this->shipped(), "{$path} is runtime code but is missing from the release." );
		}
	}

	/**
	 * Every file a shipped PHP file includes or requires also ships.
	 */
	public function test_every_included_file_ships() {
		$checked = 0;
		foreach ( $this->shipped() as $file ) {
			if ( '.php' !== substr( $file, -4 ) ) {
				continue;
			}
			$source = file_get_contents( self::$tmp . '/release/' . $file );
			preg_match_all( '/^\s*(?:require|include)(?:_once)?\s+(.+?)\s*;/m', $source, $matches );

			foreach ( $matches[1] as $operand ) {
				$target = $this->resolve_include( $file, $operand );
				if ( null === $target ) {
					continue;
				}
				++$checked;
				$this->assertContains( $target, $this->shipped(), "{$file} includes {$target}, which is missing from the release." );
			}
		}
		$this->assertGreaterThan( 10, $checked, 'Too few includes resolved; the include scan is not working.' );
	}

	// -------------------------------------------------------------------------
	// Nothing else ships
	// -------------------------------------------------------------------------

	/**
	 * Every shipped file is on the allowlist.
	 */
	public function test_only_allowed_files_ship() {
		foreach ( $this->shipped() as $file ) {
			$allowed = false;
			foreach ( self::ALLOWED as $pattern ) {
				if ( preg_match( $pattern, $file ) ) {
					$allowed = true;
					break;
				}
			}
			$this->assertTrue( $allowed, "{$file} would ship to WordPress.org. Add it to .distignore, or to DistignoreTest::ALLOWED if the plugin needs it at runtime." );
		}
	}

	/**
	 * The deliberately insecure PHPCS fixture never ships.
	 *
	 * It contains eval(), create_function() and unprepared SQL on purpose.
	 * Releases up to 3.16.1 shipped it, where security scanners flag it.
	 */
	public function test_phpcs_canary_fixture_does_not_ship() {
		foreach ( $this->shipped() as $file ) {
			$this->assertStringNotContainsString( 'phpcs-canary', $file );
		}
	}

	// -------------------------------------------------------------------------
	// Plugin directory assets
	// -------------------------------------------------------------------------

	/**
	 * Every screenshot the readme describes exists in the assets directory.
	 *
	 * WordPress.org serves screenshots from SVN /assets once they are no longer
	 * in trunk, and the deploy action syncs /assets from .wordpress-org with
	 * --delete. A missing file here means a blank screenshot on the plugin page.
	 */
	public function test_readme_screenshots_exist_as_plugin_assets() {
		$readme = file_get_contents( self::$root . '/readme.txt' );
		$this->assertSame( 1, preg_match( '/== Screenshots ==\s*\n(.*?)\n== /s', $readme, $section ), 'readme.txt has no Screenshots section.' );
		preg_match_all( '/^(\d+)\.\s/m', $section[1], $numbers );
		$this->assertNotEmpty( $numbers[1], 'The readme Screenshots section lists no screenshots.' );

		foreach ( $numbers[1] as $n ) {
			$this->assertFileExists( self::$root . "/.wordpress-org/screenshot-{$n}.png", "readme.txt describes screenshot {$n}, but .wordpress-org/screenshot-{$n}.png does not exist." );
		}
	}

	/**
	 * The banner and icon exist in the assets directory.
	 *
	 * The assets sync uses --delete, so anything missing here would be removed
	 * from the plugin page on the next release.
	 */
	public function test_banner_and_icon_exist_as_plugin_assets() {
		$this->assertFileExists( self::$root . '/.wordpress-org/banner-772x250.png' );
		$this->assertFileExists( self::$root . '/.wordpress-org/icon-256x256.png' );
	}
}
