<?php
/**
 * Prints the games preview for made-up members and a fixed crossword.
 * Used by tests/js. Run from the plugin folder: php tests/render-preview-fixture.php [date]
 */

require __DIR__ . '/bootstrap.php';

use W3PIE\Games\Callsign\Callsign;
use W3PIE\Games\Crossword\Crossword;
use W3PIE\Games\Crossword\Puzzle_Builder;
use W3PIE\Games\Games_Preview;
use W3PIE\Games\Settings;

// Made-up members, not real club members.
$GLOBALS['w3pie_test']['options'][ Settings::OPTION ] = array(
	'callsign_members' => array(
		array( 'name' => 'Test Member One', 'call' => 'KA3XYZ' ),
		array( 'name' => 'Test Member Two', 'call' => 'W3ABC' ),
		array( 'name' => 'Test Member Three', 'call' => 'N3QQ' ),
	),
	'callsign_guesses' => 6,
);
$puzzle = ( new Puzzle_Builder( w3pie_test_bank() ) )->build( 'general', '2099-W24', '2099-06-15', 20, 777 );
$GLOBALS['w3pie_test']['posts'] = array(
	9 => array(
		'post_type'   => Crossword::POST_TYPE,
		'post_status' => 'publish',
		'post_title'  => 'General Exam Crossword: June 15, 2099',
		'meta'        => array( Crossword::META_PUZZLE => json_encode( $puzzle ) ),
	),
);
$GLOBALS['wpdb']       = new W3PIE_Test_DB();
$GLOBALS['wpdb']->rows = array( array( 'ID' => 40, 'post_type' => 'page' ) );

$date     = isset( $argv[1] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $argv[1] ) ? $argv[1] : '2099-06-15';
$now      = new DateTimeImmutable( $date . ' 12:00:00', wp_timezone() );
$settings = new Settings();
$preview  = new Games_Preview( new Crossword( w3pie_test_bank(), $settings ), new Callsign( $settings ) );
if ( isset( $argv[2] ) && 'json' === $argv[2] ) {
	echo json_encode( $preview->data( $now ) );
} else {
	echo $preview->render( 'Play W3PIE Games', $now );
}
