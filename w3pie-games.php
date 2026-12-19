<?php
/**
 * Plugin Name:       W3PIE Games
 * Plugin URI:        https://w3pie.org/
 * Description:       Ham radio games for the W3PIE club site. Games: a weekly crossword built from the FCC Technician, General and Extra exam question pools, and a daily game to guess a club member's call sign.
 * Version:           0.1.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Update URI:        https://github.com/pastorhudson/w3pie-games
 * Author:            W3PIE
 * License:           MIT
 * Text Domain:       w3pie-games
 *
 * @package W3PIE_Games
 */

defined( 'ABSPATH' ) || exit;

define( 'W3PIE_GAMES_VERSION', '0.1.0' );
define( 'W3PIE_GAMES_FILE', __FILE__ );
define( 'W3PIE_GAMES_DIR', plugin_dir_path( __FILE__ ) );
define( 'W3PIE_GAMES_URL', plugin_dir_url( __FILE__ ) );

require_once W3PIE_GAMES_DIR . 'includes/class-question-bank.php';
require_once W3PIE_GAMES_DIR . 'includes/class-settings.php';
require_once W3PIE_GAMES_DIR . 'includes/class-plugin.php';
require_once W3PIE_GAMES_DIR . 'includes/class-updater.php';
require_once W3PIE_GAMES_DIR . 'includes/class-share-image.php';
require_once W3PIE_GAMES_DIR . 'includes/crossword/class-random.php';
require_once W3PIE_GAMES_DIR . 'includes/crossword/class-generator.php';
require_once W3PIE_GAMES_DIR . 'includes/crossword/class-schedule.php';
require_once W3PIE_GAMES_DIR . 'includes/crossword/class-puzzle-builder.php';
require_once W3PIE_GAMES_DIR . 'includes/pdf/class-pdf-document.php';
require_once W3PIE_GAMES_DIR . 'includes/crossword/class-print-sheet.php';
require_once W3PIE_GAMES_DIR . 'includes/crossword/class-crossword.php';
require_once W3PIE_GAMES_DIR . 'includes/callsign/class-roster.php';
require_once W3PIE_GAMES_DIR . 'includes/callsign/class-daily.php';
require_once W3PIE_GAMES_DIR . 'includes/callsign/class-callsign.php';
require_once W3PIE_GAMES_DIR . 'includes/class-games-preview.php';
require_once W3PIE_GAMES_DIR . 'includes/class-games-list.php';

register_activation_hook( __FILE__, array( 'W3PIE\\Games\\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'W3PIE\\Games\\Plugin', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'W3PIE\\Games\\Plugin', 'instance' ) );
