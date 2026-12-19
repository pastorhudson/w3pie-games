<?php
/**
 * Loads the plugin's pure classes, plus just enough WordPress stand-ins to
 * render the crossword markup without a WordPress install.
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'W3PIE_GAMES_DIR', dirname( __DIR__ ) . '/' );
define( 'W3PIE_GAMES_URL', 'https://example.test/wp-content/plugins/w3pie-games/' );
define( 'W3PIE_GAMES_VERSION', 'test' );

require __DIR__ . '/wp-stubs.php';
require W3PIE_GAMES_DIR . 'includes/class-question-bank.php';
require W3PIE_GAMES_DIR . 'includes/class-settings.php';
require W3PIE_GAMES_DIR . 'includes/class-plugin.php';
require W3PIE_GAMES_DIR . 'includes/class-updater.php';
require W3PIE_GAMES_DIR . 'includes/class-share-image.php';
require W3PIE_GAMES_DIR . 'includes/crossword/class-random.php';
require W3PIE_GAMES_DIR . 'includes/crossword/class-generator.php';
require W3PIE_GAMES_DIR . 'includes/crossword/class-schedule.php';
require W3PIE_GAMES_DIR . 'includes/crossword/class-puzzle-builder.php';
require W3PIE_GAMES_DIR . 'includes/pdf/class-pdf-document.php';
require W3PIE_GAMES_DIR . 'includes/crossword/class-print-sheet.php';
require W3PIE_GAMES_DIR . 'includes/crossword/class-crossword.php';
require W3PIE_GAMES_DIR . 'includes/callsign/class-roster.php';
require W3PIE_GAMES_DIR . 'includes/callsign/class-daily.php';
require W3PIE_GAMES_DIR . 'includes/callsign/class-callsign.php';
require W3PIE_GAMES_DIR . 'includes/class-games-preview.php';
require W3PIE_GAMES_DIR . 'includes/class-games-list.php';

/** Shared helper: the question bank over the shipped pools. */
function w3pie_test_bank() {
	static $bank = null;
	if ( null === $bank ) {
		$bank = new W3PIE\Games\Question_Bank( W3PIE_GAMES_DIR . 'data/pools' );
	}
	return $bank;
}
