<?php
/**
 * Plugin bootstrap: shared assets, admin menu and the game modules.
 *
 * @package W3PIE_Games
 */

namespace W3PIE\Games;

use W3PIE\Games\Callsign\Callsign;
use W3PIE\Games\Crossword\Crossword;

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin object.
 */
final class Plugin {

	/**
	 * Admin menu parent that every game hangs under. The crossword post type
	 * owns the top-level "W3PIE Games" menu; later games add submenus here.
	 */
	const MENU_SLUG = 'edit.php?post_type=w3pie_crossword';

	/** @var Plugin|null */
	private static $instance = null;

	/** @var Question_Bank */
	private $bank;

	/** @var Settings */
	private $settings;

	/** @var Crossword */
	private $crossword;

	/** @var Callsign */
	private $callsign;

	/** @var Games_Preview */
	private $games_preview;

	/** @var Games_List */
	private $games_list;

	/**
	 * Shared instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}
		return self::$instance;
	}

	/**
	 * Wire up hooks.
	 */
	private function boot() {
		$this->bank      = new Question_Bank( W3PIE_GAMES_DIR . 'data/pools' );
		$this->settings  = new Settings();
		$this->crossword = new Crossword( $this->bank, $this->settings );
		$this->callsign  = new Callsign( $this->settings );
		$this->games_preview = new Games_Preview( $this->crossword, $this->callsign );
		$this->games_list    = new Games_List( $this->games_preview, $this->crossword, $this->callsign );

		add_action( 'init', array( $this, 'register_shared_assets' ), 5 );
		$this->settings->hooks();
		$this->crossword->hooks();
		$this->callsign->hooks();
		$this->games_preview->hooks();
		$this->games_list->hooks();
		( new Updater( W3PIE_GAMES_FILE, W3PIE_GAMES_VERSION ) )->hooks();
		( new Share_Image() )->hooks();
	}

	/** @return Question_Bank */
	public function bank() {
		return $this->bank;
	}

	/** @return Settings */
	public function settings() {
		return $this->settings;
	}

	/** @return Crossword */
	public function crossword() {
		return $this->crossword;
	}

	/** @return Callsign */
	public function callsign() {
		return $this->callsign;
	}

	/** @return Games_Preview */
	public function games_preview() {
		return $this->games_preview;
	}

	/**
	 * Assets every game can depend on: shared styles and the progress store.
	 */
	public function register_shared_assets() {
		wp_register_style( 'w3pie-games', W3PIE_GAMES_URL . 'assets/css/w3pie-games.css', array(), W3PIE_GAMES_VERSION );
		wp_register_script( 'w3pie-games-store', W3PIE_GAMES_URL . 'assets/js/w3pie-games-store.js', array(), W3PIE_GAMES_VERSION, true );
	}

	/**
	 * Activation: register the post type, flush rewrites, start the schedule.
	 */
	public static function activate() {
		$plugin = self::instance();
		$plugin->crossword->register_post_type();
		flush_rewrite_rules();
		Crossword::schedule_cron();
	}

	/**
	 * Deactivation: stop the schedule. Puzzles and settings are kept.
	 */
	public static function deactivate() {
		Crossword::unschedule_cron();
		flush_rewrite_rules();
	}
}
