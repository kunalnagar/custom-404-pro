<?php
/**
 * Unit tests tying the Composer dev dependencies to the plugin's minimum PHP.
 *
 * CI runs the unit suite on every PHP version from the plugin's "Requires
 * PHP" up, all from one composer.lock. Composer resolves that lock for the
 * PHP in config.platform.php, and that setting also turns off its check of
 * the real PHP version. It was 8.1 while CI ran on 7.4, so the lock carried
 * doctrine/instantiator 2.0.0 (PHP ^8.1) into the 7.4 and 8.0 jobs, where it
 * only went unnoticed because nothing in the suite happened to call it.
 *
 * @package Custom_404_Pro
 */

use PHPUnit\Framework\TestCase;

/**
 * Composer platform test case.
 */
class ComposerPlatformTest extends TestCase {

	/**
	 * The plugin header's "Requires PHP".
	 *
	 * @return string
	 */
	private static function required_php(): string {
		preg_match( '/^\s*\*\s*Requires PHP:\s*([\d.]+)/m', file_get_contents( dirname( __DIR__ ) . '/custom-404-pro.php' ), $match );
		return $match[1] ?? '';
	}

	/**
	 * Composer resolves for the oldest PHP the plugin supports.
	 */
	public function test_platform_php_is_the_plugins_minimum() {
		$composer = json_decode( file_get_contents( dirname( __DIR__ ) . '/composer.json' ), true );

		$this->assertNotSame( '', self::required_php(), 'Could not read Requires PHP from the plugin header.' );
		$this->assertSame( self::required_php(), $composer['config']['platform']['php'] ?? null );
	}

	/**
	 * Every locked package installs on the plugin's minimum PHP.
	 */
	public function test_every_locked_package_supports_the_minimum_php() {
		$lock     = json_decode( file_get_contents( dirname( __DIR__ ) . '/composer.lock' ), true );
		$packages = array_merge( $lock['packages'] ?? array(), $lock['packages-dev'] ?? array() );
		$this->assertNotEmpty( $packages, 'composer.lock lists no packages; the check would pass vacuously.' );

		$floor = self::required_php() . '.0';
		foreach ( $packages as $package ) {
			$constraint = $package['require']['php'] ?? '*';
			$this->assertTrue(
				self::satisfies( $floor, $constraint ),
				"{$package['name']} {$package['version']} requires PHP {$constraint}, which excludes {$floor}."
			);
		}
	}

	/**
	 * The constraint evaluator agrees with Composer on the forms locks use.
	 *
	 * @dataProvider constraints
	 *
	 * @param string $version    Version.
	 * @param string $constraint Composer constraint.
	 * @param bool   $expected   Whether it is satisfied.
	 */
	public function test_constraint_evaluator( string $version, string $constraint, bool $expected ) {
		$this->assertSame( $expected, self::satisfies( $version, $constraint ) );
	}

	/**
	 * Constraint cases.
	 *
	 * @return array<string, array{0: string, 1: string, 2: bool}>
	 */
	public function constraints(): array {
		return array(
			'caret in range'       => array( '7.4.0', '^7.1', true ),
			'caret next major'     => array( '7.4.0', '^8.1', false ),
			'caret alternatives'   => array( '7.4.0', '^7.1 || ^8.0', true ),
			'caret below'          => array( '7.0.0', '^7.1', false ),
			'greater or equal'     => array( '7.4.0', '>=5.4', true ),
			'greater or equal no'  => array( '7.4.0', '>=8.0', false ),
			'range and'            => array( '7.4.0', '>=7.2 <8.0', true ),
			'range comma and'      => array( '8.1.0', '>=7.2, <8.0', false ),
			'tilde minor'          => array( '7.4.0', '~7.1', true ),
			'tilde patch'          => array( '7.4.0', '~7.1.0', false ),
			'wildcard'             => array( '7.4.0', '7.*', true ),
			'any'                  => array( '7.4.0', '*', true ),
			'exact'                => array( '7.4.0', '7.4.0', true ),
		);
	}

	/**
	 * Whether a version satisfies a Composer version constraint.
	 *
	 * Covers the operators that appear in "php" requirements: ||, AND by space
	 * or comma, ^, ~, >=, >, <=, <, !=, exact versions and wildcards.
	 *
	 * @param string $version    Version, e.g. 7.4.0.
	 * @param string $constraint Constraint, e.g. "^7.1 || ^8.0".
	 * @return bool
	 */
	private static function satisfies( string $version, string $constraint ): bool {
		foreach ( preg_split( '/\s*\|\|?\s*/', trim( $constraint ) ) as $alternative ) {
			$all = true;
			foreach ( preg_split( '/[\s,]+/', trim( $alternative ) ) as $part ) {
				if ( ! self::satisfies_one( $version, $part ) ) {
					$all = false;
					break;
				}
			}
			if ( $all ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a version satisfies a single constraint term.
	 *
	 * @param string $version Version.
	 * @param string $term    One term, e.g. ^7.1.
	 * @return bool
	 */
	private static function satisfies_one( string $version, string $term ): bool {
		if ( '' === $term || '*' === $term ) {
			return true;
		}
		if ( preg_match( '/^(>=|<=|>|<|!=|==|=)?v?([\d.]+)$/', $term, $m ) ) {
			return version_compare( $version, $m[2], '' === $m[1] || '=' === $m[1] ? '==' : $m[1] );
		}
		if ( preg_match( '/^\^v?(\d+)((?:\.\d+)*)$/', $term, $m ) ) {
			return version_compare( $version, $m[1] . $m[2], '>=' ) && version_compare( $version, ( (int) $m[1] + 1 ) . '.0.0', '<' );
		}
		if ( preg_match( '/^~v?([\d.]+)$/', $term, $m ) ) {
			$parts = explode( '.', $m[1] );
			array_pop( $parts );
			$parts[ count( $parts ) - 1 ] = (string) ( (int) end( $parts ) + 1 );
			return version_compare( $version, $m[1], '>=' ) && version_compare( $version, implode( '.', $parts ), '<' );
		}
		if ( preg_match( '/^(\d+)\.\*$/', $term, $m ) ) {
			return version_compare( $version, $m[1], '>=' ) && version_compare( $version, ( (int) $m[1] + 1 ) . '.0.0', '<' );
		}
		self::fail( "Unrecognised constraint term: {$term}" );
	}
}
