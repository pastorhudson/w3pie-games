<?php
use W3PIE\Games\Crossword\Crossword;
use W3PIE\Games\Crossword\Puzzle_Builder;
use W3PIE\Games\Settings;

function w3pie_test_puzzle( array $recent = array() ) {
	$b = new Puzzle_Builder( w3pie_test_bank() );
	return $b->build( 'technician', '2026-W51', '2026-12-14', 20, 4242, $recent );
}

return array(
	'puzzle data has what the page needs' => function () {
		$p = w3pie_test_puzzle();
		T::same( 1, $p['format'] );
		T::same( 'technician', $p['level'] );
		T::same( 'Technician', $p['levelLabel'] );
		T::same( 'E2_2026', $p['pool']['hamstudyPool'] );
		T::same( 20, count( $p['entries'] ) );
		foreach ( $p['entries'] as $e ) {
			T::ok( '' !== $e['clue'] && '' !== $e['display'] && '' !== $e['enumeration'], $e['questionId'] . ' fields' );
			T::same( strlen( $e['answer'] ), $e['length'], $e['questionId'] . ' length' );
			T::same( substr( $e['questionId'], 0, 3 ), $e['section'] );
		}
	},

	'recent questions are left out' => function () {
		$first  = w3pie_test_puzzle();
		$ids    = Puzzle_Builder::question_ids( $first );
		$second = w3pie_test_puzzle( $ids );
		T::same( array(), array_values( array_intersect( $ids, Puzzle_Builder::question_ids( $second ) ) ), 'no repeats' );
	},

	'block renders badge, clues and explanation links' => function () {
		$puzzle                         = w3pie_test_puzzle();
		$GLOBALS['w3pie_test']['posts'] = array(
			7 => array(
				'post_type'   => Crossword::POST_TYPE,
				'post_status' => 'publish',
				'meta'        => array(
					Crossword::META_PUZZLE => json_encode( $puzzle ),
					Crossword::META_LEVEL  => 'technician',
				),
			),
		);
		$cw   = new Crossword( w3pie_test_bank(), new Settings() );
		$html = $cw->render( 0 );
		T::ok( false !== strpos( $html, 'w3pie-badge--technician' ), 'level badge' );
		T::ok( false !== strpos( $html, '>Technician<' ), 'level name' );
		T::ok( false !== strpos( $html, 'https://hamstudy.org/browse/E2_2026/' ), 'hamstudy link' );
		T::same( 20, substr_count( $html, 'class="w3pie-crossword__clue"' ), 'twenty clues' );
		T::ok( in_array( 'w3pie-games-crossword', $GLOBALS['w3pie_test']['enqueued'], true ), 'assets enqueued' );
		preg_match( '/data-w3pie-crossword="([^"]*)"/', $html, $m );
		$data = json_decode( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ), true );
		T::same( 'crossword:7:' . $puzzle['key'], $data['storageKey'], 'storage key' );
		T::same( 20, count( $data['entries'] ), 'entries in data' );
		T::ok( false === strpos( $html, 'Draft: only editors' ), 'no draft label when published' );
	},

	'drafts stay hidden from visitors' => function () {
		$GLOBALS['w3pie_test']['posts'][7]['post_status'] = 'draft';
		$GLOBALS['w3pie_test']['current']                 = 7;
		$GLOBALS['w3pie_test']['can']                     = false;
		$cw = new Crossword( w3pie_test_bank(), new Settings() );
		T::ok( false !== strpos( $cw->render( 0 ), 'isn&#039;t ready yet' ), 'visitor sees not-ready message' );
		$GLOBALS['w3pie_test']['can'] = true;
		T::ok( false !== strpos( $cw->render( 0 ), 'Draft: only editors' ), 'editor sees the draft' );
		$GLOBALS['w3pie_test']['current'] = 0;
		$GLOBALS['w3pie_test']['can']     = false;
	},

	'reveal buttons wait until the puzzle week is over' => function () {
		$tz = wp_timezone();
		$p  = array( 'weekStart' => '2026-12-14' );
		$at = function ( $t ) use ( $tz ) {
			return new DateTimeImmutable( $t, $tz );
		};
		T::same( 7 * 86400, Crossword::reveal_wait( $p, $at( '2026-12-14 00:00:00' ) ), 'start of the week' );
		T::same( 1, Crossword::reveal_wait( $p, $at( '2026-12-20 23:59:59' ) ), 'last second of Sunday' );
		T::same( 0, Crossword::reveal_wait( $p, $at( '2026-12-21 00:00:00' ) ), 'Monday midnight' );
		T::same( 0, Crossword::reveal_wait( $p, $at( '2027-03-01 09:00:00' ) ), 'months later' );
		T::same( 7 * 86400 + 12 * 3600, Crossword::reveal_wait( $p, $at( '2026-12-13 12:00:00' ) ), 'made ahead of its week' );
		// Clocks go forward on 2026-03-08, so that week is an hour short.
		T::same( 7 * 86400 - 3600, Crossword::reveal_wait( array( 'weekStart' => '2026-03-02' ), $at( '2026-03-02 00:00:00' ) ), 'daylight saving week' );
		// Judged in the site's time zone, not UTC.
		T::same( 0, Crossword::reveal_wait( $p, ( new DateTimeImmutable( '2026-12-21 05:00:00', new DateTimeZone( 'UTC' ) ) )->setTimezone( $tz ) ), 'midnight in New York' );
		T::same( 0, Crossword::reveal_wait( array(), $at( '2026-12-14 00:00:00' ) ), 'no week stored' );
	},

	"this week's puzzle hides reveal buttons, past weeks show them" => function () {
		$GLOBALS['w3pie_test']['posts'][7]['post_status'] = 'publish';
		$cw      = new Crossword( w3pie_test_bank(), new Settings() );
		$tz      = wp_timezone();
		$current = $cw->render( 7, new DateTimeImmutable( '2026-12-18 10:00:00', $tz ) );
		$past    = $cw->render( 7, new DateTimeImmutable( '2026-12-22 10:00:00', $tz ) );
		T::ok( false !== strpos( $current, 'data-action="reveal-word" hidden>' ), 'reveal word hidden this week' );
		T::ok( false !== strpos( $current, 'data-action="reveal-all" hidden>' ), 'reveal puzzle hidden this week' );
		T::ok( false !== strpos( $current, 'data-action="check-word">' ), 'check word still shown' );
		T::ok( false !== strpos( $current, 'data-action="clear">' ), 'clear still shown' );
		T::ok( false !== strpos( $past, 'data-action="reveal-word">' ), 'reveal word shown later' );
		T::ok( false !== strpos( $past, 'data-action="reveal-all">' ), 'reveal puzzle shown later' );
		preg_match( '/data-w3pie-crossword="([^"]*)"/', $current, $m );
		$data = json_decode( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ), true );
		T::same( 2 * 86400 + 14 * 3600, $data['revealIn'], 'seconds left in the data' );
	},

	'new puzzle titles name the date without "week of"' => function () {
		$monday = new DateTimeImmutable( '2026-12-14 00:00:00', wp_timezone() );
		T::same( 'General Exam Crossword: December 14, 2026', Crossword::puzzle_title( 'General', $monday ) );
		$GLOBALS['w3pie_test']['options']['date_format'] = 'Y-m-d';
		T::same( 'Extra Exam Crossword: 2026-12-14', Crossword::puzzle_title( 'Extra', $monday ), 'uses the site date format' );
		unset( $GLOBALS['w3pie_test']['options']['date_format'] );
	},
);
