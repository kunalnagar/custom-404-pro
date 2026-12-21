<?php
/**
 * Tests for the translations bundled in languages/.
 *
 * @package Custom_404_Pro
 */

use PHPUnit\Framework\TestCase;

/**
 * Every bundled translation is well-formed, current, and compiled.
 *
 * WordPress loads the compiled .mo, never the .po, so an edit to a .po that
 * is not recompiled silently changes nothing. A translation whose
 * placeholders differ from the English throws an error in sprintf() on PHP 8,
 * and a msgid that no longer exists in the template is dead weight that
 * hides the string that replaced it.
 */
class TranslationFilesTest extends TestCase {

	/**
	 * Plugin root.
	 *
	 * @var string
	 */
	private static $root;

	/**
	 * Sets the plugin root.
	 */
	public static function setUpBeforeClass(): void {
		self::$root = dirname( __DIR__ );
	}

	/**
	 * Each bundled .po file, keyed by locale.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function po_files(): array {
		$files = array();
		foreach ( glob( dirname( __DIR__ ) . '/languages/custom-404-pro-*.po' ) as $file ) {
			$locale           = substr( basename( $file, '.po' ), strlen( 'custom-404-pro-' ) );
			$files[ $locale ] = array( $file );
		}
		return $files;
	}

	/**
	 * At least one translation is bundled, so the checks below cannot pass empty.
	 */
	public function test_at_least_one_translation_is_bundled() {
		$this->assertNotEmpty( $this->po_files(), 'languages/ holds no custom-404-pro-*.po files.' );
	}

	/**
	 * The file name's locale matches the Language header, and plural forms are declared.
	 *
	 * @dataProvider po_files
	 *
	 * @param string $file Path to the .po file.
	 */
	public function test_headers_match_the_file( string $file ) {
		$locale  = substr( basename( $file, '.po' ), strlen( 'custom-404-pro-' ) );
		$headers = self::parse_po( $file )['']['msgstr'][0] ?? '';

		$this->assertMatchesRegularExpression( '/^Language: ' . preg_quote( $locale, '/' ) . '$/m', $headers, 'The Language header must match the file name.' );
		$this->assertMatchesRegularExpression( '/^Plural-Forms: nplurals=\d+; plural=.+;$/m', $headers, 'Plural-Forms must be declared.' );
	}

	/**
	 * Every entry is a string the plugin still uses, and none is left fuzzy.
	 *
	 * @dataProvider po_files
	 *
	 * @param string $file Path to the .po file.
	 */
	public function test_entries_match_the_template( string $file ) {
		$template = self::parse_po( self::$root . '/languages/custom-404-pro.pot' );
		$problems = array();

		foreach ( self::parse_po( $file ) as $key => $entry ) {
			if ( '' === $key ) {
				continue;
			}
			if ( ! isset( $template[ $key ] ) ) {
				$problems[] = 'not in the template (stale): ' . $entry['msgid'];
			}
			// Fuzzy ("needs work" in Poedit) entries are left out of the .mo, so
			// the string silently stays English. Untranslated entries are fine:
			// they show in English until someone translates them.
			if ( $entry['fuzzy'] ) {
				$problems[] = 'marked fuzzy, so not compiled; finish it or clear it: ' . $entry['msgid'];
			}
		}

		$this->assertSame( array(), $problems );
	}

	/**
	 * Placeholders and HTML tags match the English exactly.
	 *
	 * @dataProvider po_files
	 *
	 * @param string $file Path to the .po file.
	 */
	public function test_placeholders_and_tags_match_the_english( string $file ) {
		$problems = array();
		foreach ( self::parse_po( $file ) as $key => $entry ) {
			if ( '' === $key ) {
				continue;
			}
			foreach ( array_filter( $entry['msgstr'], 'strlen' ) as $translation ) {
				foreach ( array( '/%(?:\d+\$)?[sd]|%%/', '#</?[a-z]+\b[^>]*>#i' ) as $pattern ) {
					if ( self::tokens( $pattern, $entry['msgid'] ) !== self::tokens( $pattern, $translation ) ) {
						$problems[] = $entry['msgid'] . ' => ' . $translation;
					}
				}
			}
		}

		$this->assertSame( array(), $problems, 'Translations must keep the same placeholders and tags as the English.' );
	}

	/**
	 * An integration test loads the bundled .mo in WordPress.
	 *
	 * These unit checks read the files with their own parser. Only an
	 * integration test shows that WordPress loads the file and that the
	 * plugin's screens come out translated: Korean was bundled (#155)
	 * before one existed.
	 *
	 * @dataProvider po_files
	 *
	 * @param string $file Path to the .po file.
	 */
	public function test_an_integration_test_loads_the_mo( string $file ) {
		$mo     = 'languages/' . basename( $file, '.po' ) . '.mo';
		$locale = substr( basename( $file, '.po' ), strlen( 'custom-404-pro-' ) );
		$found  = false;
		foreach ( glob( dirname( __DIR__ ) . '/tests/integration/*TranslationTest.php' ) as $test ) {
			$code  = file_get_contents( $test );
			$found = $found || ( false !== strpos( $code, "'/" . $mo . "'" ) && false !== strpos( $code, "switch_to_locale( '" . $locale . "' )" ) );
		}
		$this->assertTrue( $found, 'Add tests/integration/<Language>TranslationTest.php that switches to ' . $locale . ' and loads ' . $mo . ' (see CONTRIBUTING.md, "Start a new language").' );
	}

	/**
	 * The compiled .mo holds exactly what the .po says.
	 *
	 * @dataProvider po_files
	 *
	 * @param string $file Path to the .po file.
	 */
	public function test_mo_is_compiled_from_the_current_po( string $file ) {
		$mo = substr( $file, 0, -3 ) . '.mo';
		$this->assertFileExists( $mo, 'Compile it: msgfmt -o ' . basename( $mo ) . ' ' . basename( $file ) );

		$expected = array();
		foreach ( self::parse_po( $file ) as $key => $entry ) {
			if ( '' !== $key ) {
				$expected[ $key ] = implode( "\0", $entry['msgstr'] );
			}
		}
		$compiled = self::parse_mo( $mo );
		unset( $compiled[''] );
		ksort( $expected );
		ksort( $compiled );

		$this->assertSame( $expected, $compiled, basename( $mo ) . ' is out of date. Recompile it: msgfmt -o ' . basename( $mo ) . ' ' . basename( $file ) );
	}

	/**
	 * Copies languages/ into a scratch plugin root for the helper script to work on.
	 *
	 * @return string Scratch plugin root.
	 */
	private function scratch_copy(): string {
		foreach ( array( 'msgfmt', 'msgmerge' ) as $tool ) {
			if ( '' === trim( (string) shell_exec( 'command -v ' . $tool . ' 2>/dev/null' ) ) ) {
				// CI installs gettext, so a missing tool there is a broken job, not a reason to skip.
				if ( getenv( 'CI' ) ) {
					$this->fail( "{$tool} (GNU gettext) must be installed in CI." );
				}
				$this->markTestSkipped( "{$tool} (GNU gettext) is not installed." );
			}
		}
		$root = sys_get_temp_dir() . '/c4p-i18n-' . uniqid();
		mkdir( $root . '/languages', 0777, true );
		foreach ( glob( self::$root . '/languages/custom-404-pro*' ) as $file ) {
			copy( $file, $root . '/languages/' . basename( $file ) );
		}
		return $root;
	}

	/**
	 * Runs bin/i18n.sh against a plugin root.
	 *
	 * @param string $command compile or update.
	 * @param string $root    Plugin root.
	 */
	private function run_helper( string $command, string $root ) {
		exec( escapeshellarg( self::$root . '/bin/i18n.sh' ) . ' ' . escapeshellarg( $command ) . ' ' . escapeshellarg( $root ) . ' 2>&1', $output, $status );
		$this->assertSame( 0, $status, implode( "\n", $output ) );
	}

	/**
	 * Composer exposes the helper as i18n:compile and i18n:update.
	 */
	public function test_composer_scripts_call_the_helper() {
		$scripts = json_decode( (string) file_get_contents( self::$root . '/composer.json' ), true )['scripts'] ?? array();

		$this->assertSame( 'bin/i18n.sh compile', $scripts['i18n:compile'] ?? null );
		$this->assertSame( 'bin/i18n.sh update', $scripts['i18n:update'] ?? null );
		$this->assertTrue( is_executable( self::$root . '/bin/i18n.sh' ), 'bin/i18n.sh must be executable.' );
	}

	/**
	 * `composer i18n:compile` rebuilds each .mo from its .po.
	 */
	public function test_compile_rebuilds_every_mo() {
		$root = $this->scratch_copy();
		foreach ( glob( $root . '/languages/*.mo' ) as $mo ) {
			unlink( $mo );
		}

		$this->run_helper( 'compile', $root );

		foreach ( glob( $root . '/languages/custom-404-pro-*.po' ) as $po ) {
			$mo = substr( $po, 0, -3 ) . '.mo';
			$this->assertFileExists( $mo );
			$this->assertSame( self::parse_mo( substr( self::$root . '/languages/' . basename( $po ), 0, -3 ) . '.mo' ), self::parse_mo( $mo ), basename( $mo ) . ' differs from the committed one.' );
		}
	}

	/**
	 * `composer i18n:update` adds a new string untranslated and is otherwise a no-op.
	 */
	public function test_update_adds_new_strings_and_changes_nothing_else() {
		$root   = $this->scratch_copy();
		$before = array();
		foreach ( glob( $root . '/languages/custom-404-pro-*.po' ) as $po ) {
			$before[ $po ] = self::parse_po( $po );
		}

		$this->run_helper( 'update', $root );
		foreach ( $before as $po => $entries ) {
			$this->assertSame( $entries, self::parse_po( $po ), basename( $po ) . ' changed although the template did not.' );
		}

		file_put_contents( $root . '/languages/custom-404-pro.pot', "\n#: admin/new.php:1\nmsgid \"A brand new string\"\nmsgstr \"\"\n", FILE_APPEND );
		$this->run_helper( 'update', $root );
		foreach ( array_keys( $before ) as $po ) {
			$after = self::parse_po( $po );
			$this->assertArrayHasKey( 'A brand new string', $after, basename( $po ) . ' did not receive the new string.' );
			$this->assertSame( array( '' ), $after['A brand new string']['msgstr'] );
		}
	}

	/**
	 * Sorted list of the tokens a pattern finds.
	 *
	 * @param string $pattern Regular expression.
	 * @param string $text    Text to search.
	 * @return string[]
	 */
	private static function tokens( string $pattern, string $text ): array {
		preg_match_all( $pattern, $text, $found );
		$tokens = $found[0];
		sort( $tokens );
		return $tokens;
	}

	/**
	 * Parses a .po or .pot file.
	 *
	 * Keys are msgid, or "msgid\0msgid_plural" for plurals, as in a .mo file.
	 *
	 * @param string $file Path.
	 * @return array<string, array{msgid: string, msgstr: string[], fuzzy: bool}>
	 */
	private static function parse_po( string $file ): array {
		$entries = array();
		foreach ( preg_split( '/\n\s*\n/', str_replace( "\r\n", "\n", (string) file_get_contents( $file ) ) ) as $block ) {
			$fields = array();
			$field  = null;
			$fuzzy  = false;
			foreach ( explode( "\n", $block ) as $line ) {
				if ( preg_match( '/^#,.*\bfuzzy\b/', $line ) ) {
					$fuzzy = true;
				} elseif ( preg_match( '/^(msgid|msgid_plural|msgstr(?:\[\d+\])?) "(.*)"$/', $line, $m ) ) {
					$field            = $m[1];
					$fields[ $field ] = stripcslashes( $m[2] );
				} elseif ( null !== $field && preg_match( '/^"(.*)"$/', $line, $m ) ) {
					$fields[ $field ] .= stripcslashes( $m[1] );
				}
			}
			if ( ! isset( $fields['msgid'] ) ) {
				continue;
			}
			$key    = isset( $fields['msgid_plural'] ) ? $fields['msgid'] . "\0" . $fields['msgid_plural'] : $fields['msgid'];
			$msgstr = array();
			foreach ( $fields as $name => $value ) {
				if ( 0 === strpos( $name, 'msgstr' ) ) {
					$msgstr[] = $value;
				}
			}
			$entries[ $key ] = array(
				'msgid'  => $fields['msgid'],
				'msgstr' => $msgstr,
				'fuzzy'  => $fuzzy,
			);
		}
		return $entries;
	}

	/**
	 * Reads a GNU .mo file into a map of original => translation.
	 *
	 * @param string $file Path.
	 * @return array<string, string>
	 */
	private static function parse_mo( string $file ): array {
		$data  = (string) file_get_contents( $file );
		$magic = unpack( 'V', substr( $data, 0, 4 ) )[1];
		$order = 0x950412de === $magic ? 'V' : 'N';
		list( , $count, $originals, $translations ) = array_values( unpack( "{$order}4", substr( $data, 4, 16 ) ) );

		$map = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$o = unpack( "{$order}2", substr( $data, $originals + 8 * $i, 8 ) );
			$t = unpack( "{$order}2", substr( $data, $translations + 8 * $i, 8 ) );

			$map[ substr( $data, $o[2], $o[1] ) ] = substr( $data, $t[2], $t[1] );
		}
		return $map;
	}
}
