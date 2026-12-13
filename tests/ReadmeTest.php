<?php
/**
 * Unit tests for readme.txt limits WordPress.org enforces.
 *
 * @package Custom_404_Pro
 */

use PHPUnit\Framework\TestCase;

/**
 * Readme test case.
 */
class ReadmeTest extends TestCase {

	/**
	 * Every upgrade notice fits WordPress.org's 300-character limit.
	 *
	 * Longer notices are cut off on the Plugins screen, mid-sentence.
	 */
	public function test_upgrade_notices_fit_the_300_character_limit() {
		$readme = file_get_contents( dirname( __DIR__ ) . '/readme.txt' );
		$this->assertSame( 1, preg_match( '/== Upgrade Notice ==\s*\n(.*?)(?:\n== |\z)/s', $readme, $section ), 'readme.txt has no Upgrade Notice section.' );

		preg_match_all( '/^= ([^=\n]+) =\n(.*?)(?=\n= |\z)/ms', $section[1], $notices, PREG_SET_ORDER );
		$this->assertNotEmpty( $notices, 'No upgrade notices found; the check would pass vacuously.' );

		foreach ( $notices as $notice ) {
			$length = mb_strlen( trim( $notice[2] ) );
			$this->assertLessThanOrEqual( 300, $length, "The upgrade notice for {$notice[1]} is {$length} characters." );
		}
	}
}
