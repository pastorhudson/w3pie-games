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
);
