<?php
/**
 * Prints the call sign game markup for made-up members on a fixed day.
 * Used by tests/js. Run from the plugin folder: php tests/render-callsign-fixture.php
 */

require __DIR__ . '/bootstrap.php';

use W3PIE\Games\Callsign\Callsign;
use W3PIE\Games\Settings;

// Made-up members, not real club members.
$GLOBALS['w3pie_test']['options'][ Settings::OPTION ] = array(
	'callsign_members' => array(
		array( 'name' => 'Test Member One', 'call' => 'KA3XYZ' ),
		array( 'name' => 'Test Member Two', 'call' => 'W3ABC' ),
		array( 'name' => 'Test Member Three', 'call' => 'N3QQ' ),
	),
	'callsign_guesses' => 6,
	// "link" anywhere after the date turns on the game's link in copied results.
	'callsign_share_link' => in_array( 'link', $argv, true ),
);
$date = isset( $argv[1] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $argv[1] ) ? $argv[1] : '2026-12-18';
$now  = new DateTimeImmutable( $date . ' 12:00:00', wp_timezone() );
$game = new Callsign( new Settings() );
if ( isset( $argv[2] ) && 'json' === $argv[2] ) {
	echo json_encode( $game->client_data( '', $now ) );
} elseif ( isset( $argv[2] ) && 'practice' === $argv[2] ) {
	echo json_encode( $game->practice_data( '', $now ) );
} else {
	echo $game->render( $now );
}
