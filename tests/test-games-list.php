<?php
use W3PIE\Games\Callsign\Callsign;
use W3PIE\Games\Crossword\Crossword;
use W3PIE\Games\Crossword\Puzzle_Builder;
use W3PIE\Games\Games_List;
use W3PIE\Games\Games_Preview;
use W3PIE\Games\Settings;

// Made-up members only.
function w3pie_test_games_list( array $options, array $posts, array $rows_for ) {
	$GLOBALS['w3pie_test']['options'][ Settings::OPTION ] = $options;
	$GLOBALS['w3pie_test']['posts']                       = $posts;
	$GLOBALS['wpdb']                                      = new W3PIE_Test_DB();
	$GLOBALS['wpdb']->rows_for                            = $rows_for;
	$settings  = new Settings();
	$crossword = new Crossword( w3pie_test_bank(), $settings );
	$callsign  = new Callsign( $settings );
	return new Games_List( new Games_Preview( $crossword, $callsign ), $crossword, $callsign );
}

function w3pie_test_games_list_full( array $archive_rows ) {
	$puzzle = ( new Puzzle_Builder( w3pie_test_bank() ) )->build( 'general', '2026-W51', '2026-12-14', 20, 5 );
	return w3pie_test_games_list(
		array( 'callsign_members' => array( array( 'name' => 'Test Member', 'call' => 'K3TST' ) ) ),
		array(
			7 => array( 'post_type' => Crossword::POST_TYPE, 'post_status' => 'publish', 'post_title' => 'General Exam Crossword', 'meta' => array( Crossword::META_PUZZLE => json_encode( $puzzle ) ) ),
		),
		array(
			'w3pie/callsign'          => array( array( 'ID' => 40, 'post_type' => 'page' ) ),
			'w3pie/crossword-archive' => $archive_rows,
		)
	);
}

return array(
	'the games page lists both games with their pictures, what they are and links' => function () {
		$list  = w3pie_test_games_list_full( array( array( 'ID' => 55, 'post_type' => 'page' ) ) );
		$now   = new DateTimeImmutable( '2026-12-19 10:00:00', wp_timezone() );
		$games = $list->games( $now );
		T::same( array( 'callsign', 'crossword' ), array_column( $games, 'key' ) );
		T::same( 'https://example.test/?p=40', $games[0]['url'] );
		T::same( 'https://example.test/?p=7', $games[1]['url'] );
		T::same( 'https://example.test/?p=55', $games[1]['more_url'], 'past puzzles: the page with the archive block' );
		T::ok( false !== strpos( $games[0]['about'], '6 tries' ), 'tries from Settings' );
		T::ok( false !== strpos( $games[0]['today'], 'Test Member' ) );
		T::ok( false !== strpos( $games[1]['today'], 'General exam' ) );

		$html = $list->render( 'Free games from the club.', $now );
		T::ok( false !== strpos( $html, 'Free games from the club.' ) );
		T::same( 2, substr_count( $html, '<article class="w3pie-games-list__card' ) );
		T::ok( false !== strpos( $html, 'assets/share/callsign.png' ) && false !== strpos( $html, 'assets/share/crossword.png' ), 'the game art' );
		T::ok( false !== strpos( $html, 'Play today&#039;s game' ) && false !== strpos( $html, 'Play this week&#039;s puzzle' ) );
		T::ok( false !== strpos( $html, 'Past puzzles' ) );
		T::ok( false === strpos( $html, 'K3TST' ), 'never the answer' );
		T::ok( in_array( 'w3pie-games-list', $GLOBALS['w3pie_test']['enqueued'], true ) );
	},

	'without an archive page, past puzzles go to the crossword archive WordPress makes' => function () {
		$games = w3pie_test_games_list_full( array() )->games( new DateTimeImmutable( '2026-12-19 10:00:00', wp_timezone() ) );
		T::same( 'https://example.test/crosswords/', $games[1]['more_url'] );
	},

	'a game that isn\'t set up is left out, and with none the page says so' => function () {
		$list  = w3pie_test_games_list( array(), array(), array() );
		$now   = new DateTimeImmutable( '2026-12-19 10:00:00', wp_timezone() );
		T::same( array(), $list->games( $now ) );
		T::ok( false !== strpos( $list->render( '', $now ), 'w3pie-games-list__none' ) );

		$only = w3pie_test_games_list( array( 'callsign_members' => array( array( 'name' => 'Test Member', 'call' => 'K3TST' ) ) ), array(), array( 'w3pie/callsign' => array( array( 'ID' => 40, 'post_type' => 'page' ) ) ) );
		T::same( array( 'callsign' ), array_column( $only->games( $now ), 'key' ) );
	},

	'later games can add themselves with a filter' => function () {
		$GLOBALS['w3pie_test']['filters']['w3pie_games_list'] = function ( $games ) {
			$games[] = array( 'key' => 'morse', 'name' => 'Morse Match', 'about' => 'Match the code.', 'url' => 'https://example.test/morse/' );
			$games[] = array( 'key' => 'broken', 'name' => 'No link yet' );
			return $games;
		};
		$list = w3pie_test_games_list( array(), array(), array() );
		$html = $list->render( '', new DateTimeImmutable( '2026-12-19 10:00:00', wp_timezone() ) );
		unset( $GLOBALS['w3pie_test']['filters']['w3pie_games_list'] );
		T::ok( false !== strpos( $html, 'Morse Match' ) && false !== strpos( $html, 'href="https://example.test/morse/"' ) );
		T::ok( false === strpos( $html, 'No link yet' ), 'a game without a link is left out' );
		T::ok( false !== strpos( $html, '>Play<' ), 'a plain Play button by default' );
	},
);
