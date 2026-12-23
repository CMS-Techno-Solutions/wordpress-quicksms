<?php
use PHPUnit\Framework\TestCase;

/**
 * The shipped translations (languages/*.mo, what WordPress reads) must have a text for everything the plugin shows, and
 * must keep every {placeholder}, [field] and %s exactly as in English: a lost {first_name} would send customers a broken text.
 */
class TranslationsTest extends TestCase {

	const TOKEN = '/%(?:\d\$)?[sd]|\{[a-z_]+\}|\[field-\d+\]|\[[a-z-]+\]/';

	private static function root() {
		return dirname( __DIR__ );
	}

	/** Every text the plugin's PHP wraps in a translation function. @return string[] */
	private function texts_in_code() {
		$files = array( self::root() . '/quicksms.php' );
		$iter  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( self::root() . '/includes' ) );

		foreach ( $iter as $file ) {
			if ( 'php' === $file->getExtension() ) {
				$files[] = $file->getPathname();
			}
		}

		$texts = array();

		foreach ( $files as $file ) {
			preg_match_all( "/(?:__|_e|esc_html__|esc_html_e|esc_attr__|esc_attr_e)\(\s*'((?:[^'\\\\]|\\\\.)*)'\s*,\s*'quicksms'\s*\)/s", file_get_contents( $file ), $m );

			foreach ( $m[1] as $text ) {
				$texts[] = str_replace( array( "\\'", '\\\\' ), array( "'", '\\' ), $text );
			}
		}

		return array_values( array_unique( $texts ) );
	}

	/** Reads a .mo file. @return array<string,string> */
	private function read_mo( $path ) {
		$data = file_get_contents( $path );
		$head = unpack( 'Vmagic/Vrev/Vcount/Vorig/Vtrans', $data );
		$this->assertSame( 0x950412de, $head['magic'], basename( $path ) . ' is a .mo file' );

		$out = array();

		for ( $i = 0; $i < $head['count']; $i++ ) {
			$o = unpack( 'Vlen/Voff', substr( $data, $head['orig'] + $i * 8, 8 ) );
			$t = unpack( 'Vlen/Voff', substr( $data, $head['trans'] + $i * 8, 8 ) );

			$out[ substr( $data, $o['off'], $o['len'] ) ] = substr( $data, $t['off'], $t['len'] );
		}

		return $out;
	}

	private static function tokens( $text ) {
		preg_match_all( self::TOKEN, $text, $m );
		sort( $m[0] );

		return $m[0];
	}

	public function test_the_template_lists_every_text_in_the_code() {
		$pot = file_get_contents( self::root() . '/languages/quicksms.pot' );

		foreach ( $this->texts_in_code() as $text ) {
			$quoted = '"' . str_replace( array( '\\', '"', "\n" ), array( '\\\\', '\\"', '\\n' ), $text ) . '"';

			$this->assertStringContainsString( 'msgid ' . $quoted, $pot, 'Run bin/i18n.py pot: missing ' . $text );
		}
	}

	/** @return array<string, string> The compiled files by name. */
	private static function languages() {
		$out = array();

		foreach ( glob( dirname( __DIR__ ) . '/languages/quicksms-*.mo' ) as $mo ) {
			$out[ basename( $mo ) ] = $mo;
		}

		return $out;
	}

	public function test_there_is_a_sinhala_and_a_tamil_translation() {
		$names = array_keys( self::languages() );

		$this->assertContains( 'quicksms-si_LK.mo', $names );
		$this->assertContains( 'quicksms-ta_LK.mo', $names );
		$this->assertContains( 'quicksms-ta_IN.mo', $names );
	}

	public function test_every_text_is_translated_and_keeps_its_placeholders() {
		foreach ( self::languages() as $name => $mo ) {
			$strings = $this->read_mo( $mo );

			foreach ( $this->texts_in_code() as $text ) {
				$this->assertArrayHasKey( $text, $strings, $name . ' has no text for: ' . $text . ' (run bin/i18n.py mo)' );
				$this->assertNotSame( '', $strings[ $text ], $name . ' leaves this untranslated: ' . $text );
				$this->assertSame( self::tokens( $text ), self::tokens( $strings[ $text ] ), $name . ' changed a placeholder in: ' . $text );
			}
		}
	}
}
