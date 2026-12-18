<?php
use W3PIE\Games\Crossword\Crossword;
use W3PIE\Games\Crossword\Print_Sheet;
use W3PIE\Games\Crossword\Puzzle_Builder;
use W3PIE\Games\Pdf\Pdf_Document;
use W3PIE\Games\Settings;

function w3pie_print_puzzle( $level = 'general', $seed = 777 ) {
	$b = new Puzzle_Builder( w3pie_test_bank() );
	return $b->build( $level, '2026-W52', '2026-12-21', 20, $seed, array() );
}

function w3pie_print_brand( $logo = '' ) {
	return array(
		'club'  => 'Uniontown Amateur Radio Club',
		'call'  => 'W3PIE',
		'place' => 'Uniontown, Pennsylvania',
		'site'  => 'w3pie.org',
		'logo'  => $logo,
		'date'  => 'December 21, 2026',
	);
}

/** Every stream in a PDF, inflated where it was compressed. */
function w3pie_pdf_streams( $pdf ) {
	preg_match_all( '/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $m );
	$out = array();
	foreach ( $m[1] as $raw ) {
		$plain = @gzuncompress( $raw );
		$out[] = false === $plain ? $raw : $plain;
	}
	return $out;
}

function w3pie_pdf_text( $pdf ) {
	return implode( "\n", w3pie_pdf_streams( $pdf ) );
}

/** Checks the cross-reference table points at each object. */
function w3pie_pdf_xref_ok( $pdf ) {
	if ( ! preg_match( '/startxref\s+(\d+)\s+%%EOF\s*$/', $pdf, $m ) ) {
		return false;
	}
	$at = (int) $m[1];
	if ( 'xref' !== substr( $pdf, $at, 4 ) ) {
		return false;
	}
	if ( ! preg_match( '/^xref\s+0 (\d+)\s+/', substr( $pdf, $at ), $h, PREG_OFFSET_CAPTURE ) ) {
		return false;
	}
	$count = (int) $h[1][0];
	$rows  = substr( $pdf, $at + strlen( $h[0][0] ), 20 * $count );
	for ( $i = 1; $i < $count; $i++ ) {
		$offset = (int) substr( $rows, 20 * $i, 10 );
		if ( 0 !== strpos( substr( $pdf, $offset, 20 ), $i . ' 0 obj' ) ) {
			return false;
		}
	}
	return true;
}

function w3pie_print_post( array $puzzle, $status = 'publish' ) {
	$GLOBALS['w3pie_test']['posts'] = array(
		9 => array(
			'post_type'   => Crossword::POST_TYPE,
			'post_status' => $status,
			'meta'        => array(
				Crossword::META_PUZZLE => json_encode( $puzzle ),
				Crossword::META_LEVEL  => $puzzle['level'],
			),
		),
	);
}

return array(
	'text widths come from the standard font metrics' => function () {
		$doc = new Pdf_Document();
		T::ok( abs( 7.22 - $doc->text_width( 'A', 'Times-Roman', 10 ) ) < 0.001, 'Times A at 10pt' );
		T::ok( abs( 6.67 - $doc->text_width( 'A', 'Helvetica', 10 ) ) < 0.001, 'Helvetica A at 10pt' );
		T::ok( $doc->text_width( 'WWW', 'Times-Bold', 10 ) > $doc->text_width( 'iii', 'Times-Bold', 10 ), 'wide letters are wider' );
		$lines = $doc->wrap( 'one two three four five six seven eight nine ten', 60, 'Times-Roman', 10 );
		T::ok( count( $lines ) > 1, 'long text wraps' );
		foreach ( $lines as $line ) {
			T::ok( $doc->text_width( $line, 'Times-Roman', 10 ) <= 60, 'line fits: ' . $line );
		}
		T::same( 'one two three four five six seven eight nine ten', implode( ' ', $lines ), 'no words lost' );
	},

	'curly quotes and dashes print in the PDF character set' => function () {
		T::same( "it\x92s \x93ok\x94 \x96 fine", Pdf_Document::encode( 'it’s “ok” – fine' ) );
		T::same( 'plain', Pdf_Document::encode( 'plain' ) );
	},

	'a PDF is well formed' => function () {
		$doc = new Pdf_Document();
		$doc->set_title( 'Test (one)' );
		$doc->add_page();
		$doc->set_font( 'Times-Roman', 12 );
		$doc->text( 72, 72, 'Hello (world) \\ back' );
		$doc->add_page();
		$doc->rect( 72, 72, 100, 50, 0.5, 1 );
		$pdf = $doc->output();
		T::same( '%PDF-1.4', substr( $pdf, 0, 8 ), 'header' );
		T::ok( w3pie_pdf_xref_ok( $pdf ), 'cross-reference table matches the objects' );
		T::same( 2, $doc->page_count() );
		T::ok( 1 === preg_match( '/\/Count 2\b/', $pdf ), 'page tree counts two pages' );
		T::ok( false !== strpos( w3pie_pdf_text( $pdf ), '(Hello \\(world\\) \\\\ back) Tj' ), 'brackets and backslash escaped' );
	},

	"this week's PDF has no answers" => function () {
		$sheet = new Print_Sheet( w3pie_print_puzzle(), w3pie_print_brand() );
		$pdf   = $sheet->render( false );
		$text  = w3pie_pdf_text( $pdf );
		T::ok( w3pie_pdf_xref_ok( $pdf ), 'well formed' );
		T::ok( 1 === preg_match( '/\/Count 1\b/', $pdf ), 'one page' );
		T::ok( false === strpos( $text, '(Solution)' ), 'no solution page' );
		T::ok( false !== strpos( $text, 'The W3PIE Crossword' ), 'nameplate' );
		T::ok( false !== strpos( $text, 'UNIONTOWN AMATEUR RADIO CLUB' ), 'club under the nameplate' );
		T::ok( false !== strpos( $text, 'Week of December 21, 2026' ), 'dateline' );
		T::ok( false !== strpos( $text, '(ACROSS)' ) && false !== strpos( $text, '(DOWN)' ), 'clue headings' );
		$puzzle = w3pie_print_puzzle();
		foreach ( $puzzle['entries'] as $e ) {
			T::ok( false !== strpos( $text, '(' . $e['questionId'] . ')' ), 'question id ' . $e['questionId'] . ' printed' );
		}
		$letters = Print_Sheet::cells( $puzzle );
		T::ok( count( $letters ) > 40, 'grid has letters' );
	},

	"past weeks' PDFs end with the solution" => function () {
		$puzzle = w3pie_print_puzzle();
		$pdf    = ( new Print_Sheet( $puzzle, w3pie_print_brand() ) )->render( true );
		$text   = w3pie_pdf_text( $pdf );
		T::ok( w3pie_pdf_xref_ok( $pdf ), 'well formed' );
		T::ok( 1 === preg_match( '/\/Count 2\b/', $pdf ), 'two pages' );
		T::ok( false !== strpos( $text, '(Solution)' ), 'solution heading' );
		T::ok( false !== strpos( $text, '(Page 2 of 2)' ), 'page numbers' );
		$e = $puzzle['entries'][0];
		T::ok( false !== strpos( $text, $e['answer'] ), 'first answer listed' );
	},

	'every level prints' => function () {
		foreach ( array( 'technician', 'general', 'extra' ) as $level ) {
			foreach ( array( 1, 2, 3 ) as $seed ) {
				$pdf = ( new Print_Sheet( w3pie_print_puzzle( $level, $seed ), w3pie_print_brand() ) )->render( true );
				T::ok( w3pie_pdf_xref_ok( $pdf ), "$level $seed well formed" );
			}
		}
	},

	'logos in the masthead, or the call sign without one' => function () {
		$dir = __DIR__ . '/fixtures/';
		foreach ( array( 'logo-rgba.png', 'logo.jpg', 'logo-palette.png' ) as $file ) {
			$pdf = ( new Print_Sheet( w3pie_print_puzzle(), w3pie_print_brand( $dir . $file ) ) )->render( false );
			T::ok( false !== strpos( $pdf, '/Subtype /Image' ), "$file embedded" );
			T::ok( w3pie_pdf_xref_ok( $pdf ), "$file well formed" );
		}
		$rgba = ( new Print_Sheet( w3pie_print_puzzle(), w3pie_print_brand( $dir . 'logo-rgba.png' ) ) )->render( false );
		T::ok( false !== strpos( $rgba, '/SMask' ), 'transparency kept' );
		$none = ( new Print_Sheet( w3pie_print_puzzle(), w3pie_print_brand() ) )->render( false );
		T::ok( false === strpos( $none, '/Subtype /Image' ), 'no image without a logo' );
		T::ok( false !== strpos( w3pie_pdf_text( $none ), '(W3PIE)' ), 'call sign in its place' );
		$bad = ( new Print_Sheet( w3pie_print_puzzle(), w3pie_print_brand( __FILE__ ) ) )->render( false );
		T::ok( false === strpos( $bad, '/Subtype /Image' ) && w3pie_pdf_xref_ok( $bad ), 'a file that isn\'t a picture is skipped' );
	},

	'print settings have club defaults and are cleaned' => function () {
		$d = Settings::sanitize_values( array() );
		T::same( 'Uniontown Amateur Radio Club', $d['print_club_name'] );
		T::same( 'W3PIE', $d['print_call_sign'] );
		T::same( 'Uniontown, Pennsylvania', $d['print_place'] );
		T::same( '', $d['print_logo_url'] );
		$s = Settings::sanitize_values(
			array(
				'print_club_name' => "Club <b>One</b>\n",
				'print_call_sign' => '',
				'print_place'     => str_repeat( 'x', 200 ),
				'print_logo_url'  => 'javascript:alert(1)',
			)
		);
		T::ok( false === strpos( $s['print_club_name'], '<' ), 'no tags in the club name' );
		T::same( 'W3PIE', $s['print_call_sign'], 'empty call sign falls back' );
		T::same( 60, strlen( $s['print_place'] ), 'place is limited' );
		T::same( '', $s['print_logo_url'], 'only web addresses for the logo' );
		$ok = Settings::sanitize_values( array( 'print_logo_url' => 'https://w3pie.org/wp-content/uploads/logo.png' ) );
		T::same( 'https://w3pie.org/wp-content/uploads/logo.png', $ok['print_logo_url'] );
	},

	'the puzzle shows a Print (PDF) link' => function () {
		w3pie_print_post( w3pie_print_puzzle() );
		$GLOBALS['w3pie_test']['options'] = array();
		$cw   = new Crossword( w3pie_test_bank(), new Settings() );
		$html = $cw->render( 9 );
		T::same( 'https://example.test/?w3pie_crossword_pdf=9', Crossword::pdf_url( 9 ) );
		T::ok( false !== strpos( $html, 'Print (PDF)' ), 'link text' );
		T::ok( false !== strpos( $html, 'w3pie_crossword_pdf=9' ), 'link address' );
	},

	'the PDF adds answers only after the week ends' => function () {
		w3pie_print_post( w3pie_print_puzzle() );
		$GLOBALS['w3pie_test']['options'] = array();
		$cw     = new Crossword( w3pie_test_bank(), new Settings() );
		$tz     = wp_timezone();
		$during = $cw->pdf( 9, new DateTimeImmutable( '2026-12-23 10:00:00', $tz ) );
		$after  = $cw->pdf( 9, new DateTimeImmutable( '2026-12-28 00:00:00', $tz ) );
		T::ok( 1 === preg_match( '/\/Count 1\b/', $during ), 'one page during the week' );
		T::ok( false === strpos( w3pie_pdf_text( $during ), '(Solution)' ), 'no solution during the week' );
		T::ok( 1 === preg_match( '/\/Count 2\b/', $after ), 'solution page after' );
		T::same( null, $cw->pdf( 404 ), 'no puzzle, no PDF' );
		T::ok( false !== strpos( w3pie_pdf_text( $during ), 'example.test' ), 'site name from the home address' );
	},

	'the printed logo comes from the Media Library' => function () {
		w3pie_print_post( w3pie_print_puzzle() );
		$dir = __DIR__ . '/fixtures/';
		$GLOBALS['w3pie_test']['options']            = array( 'site_icon' => 31 );
		$GLOBALS['w3pie_test']['files']              = array( 31 => $dir . 'logo.jpg', 32 => $dir . 'logo-rgba.png', 33 => __FILE__ );
		$GLOBALS['w3pie_test']['theme_mods']         = array();
		$GLOBALS['w3pie_test']['attachments_by_url'] = array( 'https://example.test/logo.png' => 32 );
		$cw = new Crossword( w3pie_test_bank(), new Settings() );
		$p  = w3pie_print_puzzle();
		T::same( $dir . 'logo.jpg', $cw->print_brand( $p )['logo'], 'site icon when nothing else' );
		$GLOBALS['w3pie_test']['theme_mods']['custom_logo'] = 33;
		T::same( $dir . 'logo.jpg', $cw->print_brand( $p )['logo'], 'a file that isn\'t a picture is passed over' );
		$GLOBALS['w3pie_test']['options'][ Settings::OPTION ] = array( 'print_logo_url' => 'https://example.test/logo.png' );
		T::same( $dir . 'logo-rgba.png', $cw->print_brand( $p )['logo'], 'the logo setting comes first' );
		$GLOBALS['w3pie_test']['options'] = array();
		$GLOBALS['w3pie_test']['files']   = array();
		T::same( '', $cw->print_brand( $p )['logo'], 'none at all' );
		$GLOBALS['w3pie_test']['theme_mods'] = array();
	},
);
