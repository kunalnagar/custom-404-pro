<?php
/**
 * Unit tests for rules WordPress.org's Plugin Check enforces on shipped files.
 *
 * Plugin Check runs in CI as well; these catch the same mistakes locally and
 * name the file at fault.
 *
 * @package Custom_404_Pro
 */

use PHPUnit\Framework\TestCase;

/**
 * Shipped files test case.
 */
class ShippedFilesTest extends TestCase {

	/**
	 * Plugin files that ship, relative to the plugin root, by extension.
	 *
	 * Everything under admin/ and includes/ plus the root PHP files: the parts of
	 * the repository that .distignore does not exclude.
	 *
	 * @param string $extension File extension without the dot.
	 * @return string[]
	 */
	private static function shipped( string $extension ): array {
		$root  = dirname( __DIR__ );
		$files = array();
		foreach ( array( 'admin', 'includes' ) as $dir ) {
			$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/' . $dir, FilesystemIterator::SKIP_DOTS ) );
			foreach ( $iterator as $file ) {
				if ( $file->getExtension() === $extension ) {
					$files[] = substr( $file->getPathname(), strlen( $root ) + 1 );
				}
			}
		}
		if ( 'php' === $extension ) {
			$files[] = 'custom-404-pro.php';
			$files[] = 'index.php';
		}
		sort( $files );
		return $files;
	}

	/**
	 * Discovery finds the files, so the data-driven tests are not vacuous.
	 */
	public function test_shipped_files_are_discovered() {
		$this->assertContains( 'admin/views/about.php', self::shipped( 'php' ) );
		$this->assertContains( 'includes/class-pluginclass.php', self::shipped( 'php' ) );
		$this->assertContains( 'admin/js/custom-404-pro-admin.js', self::shipped( 'js' ) );
		$this->assertContains( 'admin/css/custom-404-pro-admin.css', self::shipped( 'css' ) );
	}

	/**
	 * Shipped PHP files.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function php_files(): array {
		$cases = array();
		foreach ( self::shipped( 'php' ) as $file ) {
			$cases[ $file ] = array( $file );
		}
		return $cases;
	}

	/**
	 * Every PHP file exits when requested directly, before running any code.
	 *
	 * Loaded outside WordPress, a view or class file either errors (revealing
	 * the server path) or runs half-initialised. The guard must be the first
	 * statement after the file docblock. index.php files hold no code.
	 *
	 * @dataProvider php_files
	 *
	 * @param string $file Path relative to the plugin root.
	 */
	public function test_php_file_exits_when_loaded_directly( string $file ) {
		$source = file_get_contents( dirname( __DIR__ ) . '/' . $file );

		if ( 'index.php' === basename( $file ) ) {
			$code = preg_replace( '#/\*.*?\*/#s', '', substr( $source, 5 ) );
			$this->assertSame( '', trim( $code ), "{$file} should contain nothing but a comment." );
			return;
		}

		$this->assertMatchesRegularExpression(
			"#\\A<\\?php\\s*/\\*\\*.*?\\*/\\s*if \\( ! defined\\( '(ABSPATH|WPINC)' \\) \\) \\{\\s*(exit|die)\\s*;\\s*\\}#s",
			$source,
			"{$file} must start with an ABSPATH (or WPINC) guard right after its docblock."
		);
	}

	/**
	 * Shipped files that can reference assets.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function asset_referencing_files(): array {
		$cases = array();
		foreach ( array_merge( self::shipped( 'php' ), self::shipped( 'css' ), self::shipped( 'js' ) ) as $file ) {
			$cases[ $file ] = array( $file );
		}
		return $cases;
	}

	/**
	 * Nothing is loaded from another server.
	 *
	 * WordPress.org forbids loading images, scripts or styles from remote
	 * services the plugin does not need; each one tells that service who is
	 * using wp-admin. Links the admin chooses to follow are fine.
	 *
	 * @dataProvider asset_referencing_files
	 *
	 * @param string $file Path relative to the plugin root.
	 */
	public function test_no_remote_assets( string $file ) {
		$source = file_get_contents( dirname( __DIR__ ) . '/' . $file );

		$this->assertDoesNotMatchRegularExpression( '#\bsrc\s*=\s*["\']?(https?:)?//#i', $source, "{$file} loads something from a remote server (src)." );
		$this->assertDoesNotMatchRegularExpression( '#url\(\s*["\']?(https?:)?//#i', $source, "{$file} loads something from a remote server (CSS url())." );
		$this->assertDoesNotMatchRegularExpression( '#wp_enqueue_(script|style)\([^;]*["\'](https?:)?//#i', $source, "{$file} enqueues a remote asset." );
	}
}
