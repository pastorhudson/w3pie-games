<?php
use W3PIE\Games\Callsign\Callsign;
use W3PIE\Games\Callsign\Daily;
use W3PIE\Games\Crossword\Crossword;
use W3PIE\Games\Crossword\Puzzle_Builder;
use W3PIE\Games\Games_Preview;
use W3PIE\Games\Settings;

function w3pie_test_preview( array $options, array $posts, array $game_rows ) {
	$GLOBALS['w3pie_test']['options'][ Settings::OPTION ] = $options;
	$GLOBALS['w3pie_test']['posts']                       = $posts;
	$GLOBALS['wpdb']                                      = new W3PIE_Test_DB();
	$GLOBALS['wpdb']->rows                                = $game_rows;
	$settings = new Settings();
	return new Games_Preview( new Crossword( w3pie_test_bank(), $settings ), new Callsign( $settings ) );
}

return array(
	'letter squares are counted once where words cross' => function () {
		$puzzle = array(
			'entries' => array(
				array( 'row' => 0, 'col' => 0, 'direction' => 'across', 'length' => 3 ),
				array( 'row' => 0, 'col' => 1, 'direction' => 'down', 'length' => 4 ),
			),
		);
		T::same( 6, Games_Preview::letter_cells( $puzzle ) );
	},

	'cards get links, today\'s member and this week\'s puzzle' => function () {
		$puzzle  = ( new Puzzle_Builder( w3pie_test_bank() ) )->build( 'technician', '2026-W51', '2026-12-14', 20, 5 );
		$members = array( array( 'name' => 'Test Member', 'call' => 'K3TST' ), array( 'name' => 'Other Member', 'call' => 'W3OTH' ) );
		$preview = w3pie_test_preview(
			array( 'callsign_members' => $members ),
			array(
				7 => array( 'post_type' => Crossword::POST_TYPE, 'post_status' => 'publish', 'post_title' => 'Technician Exam Crossword', 'meta' => array( Crossword::META_PUZZLE => json_encode( $puzzle ) ) ),
			),
			array( array( 'ID' => 40, 'post_type' => 'page' ) )
		);
		$now = new DateTimeImmutable( '2026-12-19 10:00:00', wp_timezone() );
		$d   = $preview->data( $now );
		T::same( 'https://example.test/?p=40', $d['callsign']['url'], 'links to the game page' );
		T::same( Daily::pick( $members, '2026-12-19' )['name'], $d['callsign']['name'] );
		T::same( 'callsign:2026-12-19', $d['callsign']['storageKey'], 'same key the game saves under' );
		T::same( 'https://example.test/?p=7', $d['crossword']['url'] );
		T::same( 'crossword:7:' . $puzzle['key'], $d['crossword']['storageKey'], 'same key the crossword saves under' );
		T::same( 20, $d['crossword']['clues'] );
		T::same( Games_Preview::letter_cells( $puzzle ), $d['crossword']['cells'] );
		T::same( $puzzle['rows'] * $puzzle['cols'], strlen( $d['crossword']['shape'] ), 'a shape for every grid position' );
		T::same( $d['crossword']['cells'], substr_count( $d['crossword']['shape'], '1' ) );
		T::ok( 1 === preg_match( '/^[01]+$/', $d['crossword']['shape'] ), 'shape holds no letters' );
		$html = $preview->render( 'Play our games', $now );
		T::ok( false !== strpos( $html, 'Play our games' ), 'heading' );
		T::ok( false !== strpos( $html, 'href="https://example.test/?p=40"' ) && false !== strpos( $html, 'href="https://example.test/?p=7"' ), 'both cards link' );
		T::ok( false === strpos( $html, 'K3TST' ) && false === strpos( $html, 'W3OTH' ), 'no call sign in the page' );
		foreach ( $puzzle['entries'] as $e ) {
			if ( strlen( $e['answer'] ) > 4 ) {
				T::ok( false === strpos( $html, '"' . $e['answer'] . '"' ), 'no crossword answer in the page' );
			}
		}
		T::ok( false !== strpos( $html, '6 tries to name' ), 'tries come from the setting' );
		T::same( $d['crossword']['rows'] * $d['crossword']['cols'], substr_count( $html, 'class="w3pie-preview__sq' ), 'grid drawn' );
		T::same( $d['crossword']['cells'], substr_count( $html, 'w3pie-preview__sq" data-i=' ), 'letter squares drawn' );
		T::ok( in_array( 'w3pie-games-preview', $GLOBALS['w3pie_test']['enqueued'], true ) );
	},

	'the card uses the number of tries set in Settings' => function () {
		$preview = w3pie_test_preview(
			array( 'callsign_members' => array( array( 'name' => 'Test Member', 'call' => 'K3TST' ) ), 'callsign_guesses' => 5 ),
			array(),
			array( array( 'ID' => 40, 'post_type' => 'page' ) )
		);
		$html = $preview->render( '', new DateTimeImmutable( '2026-12-19 10:00:00', wp_timezone() ) );
		T::ok( false !== strpos( $html, '5 tries to name' ) );
	},

	'a card is left out when its game isn\'t set up' => function () {
		$preview = w3pie_test_preview( array( 'callsign_members' => array( array( 'name' => 'Test Member', 'call' => 'K3TST' ) ) ), array(), array() );
		T::same( '', $preview->render(), 'no game page and no puzzle: nothing' );
		$puzzle  = ( new Puzzle_Builder( w3pie_test_bank() ) )->build( 'technician', '2026-W51', '2026-12-14', 20, 5 );
		$preview = w3pie_test_preview(
			array(),
			array( 7 => array( 'post_type' => Crossword::POST_TYPE, 'post_status' => 'publish', 'meta' => array( Crossword::META_PUZZLE => json_encode( $puzzle ) ) ) ),
			array( array( 'ID' => 40, 'post_type' => 'page' ) )
		);
		$html = $preview->render();
		T::ok( false !== strpos( $html, 'w3pie-preview__card--crossword' ) && false === strpos( $html, 'w3pie-preview__card--callsign' ), 'crossword only when there are no members' );
		$GLOBALS['wpdb'] = null;
	},
);
