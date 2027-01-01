<?php
/**
 * Weekly crossword game: post type, schedule, block, shortcodes and admin tools.
 *
 * @package W3PIE_Games
 */

namespace W3PIE\Games\Crossword;

use W3PIE\Games\Plugin;
use W3PIE\Games\Question_Bank;
use W3PIE\Games\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * The crossword module.
 */
class Crossword {

	const POST_TYPE       = 'w3pie_crossword';
	const META_PUZZLE     = '_w3pie_crossword_puzzle';
	const META_WEEK       = '_w3pie_crossword_week';
	const META_WEEK_START = '_w3pie_crossword_week_start';
	const META_LEVEL      = '_w3pie_crossword_level';
	const META_SALT       = '_w3pie_crossword_salt';
	const CRON_HOOK       = 'w3pie_games_crossword_daily';
	const LOCK_OPTION     = 'w3pie_games_crossword_lock';

	/** How many earlier puzzles of the same level to avoid repeating questions from. */
	const AVOID_RECENT = 2;

	/** @var Question_Bank */
	private $bank;

	/** @var Settings */
	private $settings;

	/**
	 * @param Question_Bank $bank     Question bank.
	 * @param Settings      $settings Settings.
	 */
	public function __construct( Question_Bank $bank, Settings $settings ) {
		$this->bank     = $bank;
		$this->settings = $settings;
	}

	/**
	 * Register hooks.
	 */
	public function hooks() {
		add_action( 'init', array( $this, 'register_post_type' ) );
		add_action( 'init', array( $this, 'register_assets' ), 6 );
		add_action( 'init', array( $this, 'register_blocks' ), 20 );
		add_action( 'init', array( __CLASS__, 'schedule_cron' ), 30 );
		add_shortcode( 'w3pie_crossword', array( $this, 'shortcode' ) );
		add_shortcode( 'w3pie_crossword_archive', array( $this, 'archive_shortcode' ) );
		add_action( self::CRON_HOOK, array( $this, 'run_schedule' ) );
		add_action( 'template_redirect', array( $this, 'maybe_send_pdf' ) );

		add_action( 'admin_post_w3pie_crossword_generate', array( $this, 'handle_generate' ) );
		add_action( 'admin_post_w3pie_crossword_schedule', array( $this, 'handle_schedule' ) );
		add_filter( 'use_block_editor_for_post', array( $this, 'use_block_editor' ), 20, 2 );
		add_action( 'edit_form_after_title', array( $this, 'render_clue_editor' ) );
		add_action( 'add_meta_boxes_' . self::POST_TYPE, array( $this, 'register_clue_box' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( $this, 'save_clues' ) );
		add_action( 'admin_notices', array( $this, 'draft_notice' ) );
		add_action( 'w3pie_games_settings_after', array( $this, 'settings_tools' ) );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( $this, 'columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( $this, 'column_value' ), 10, 2 );
	}

	/* ------------------------------------------------------------------ */
	/* Registration                                                        */
	/* ------------------------------------------------------------------ */

	/**
	 * The crossword post type. Each week's puzzle is one post.
	 */
	public function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'       => array(
					'name'          => __( 'Crosswords', 'w3pie-games' ),
					'singular_name' => __( 'Crossword', 'w3pie-games' ),
					'menu_name'     => __( 'W3PIE Games', 'w3pie-games' ),
					'all_items'     => __( 'Crosswords', 'w3pie-games' ),
					'add_new_item'  => __( 'Add crossword', 'w3pie-games' ),
					'edit_item'     => __( 'Edit crossword', 'w3pie-games' ),
					'view_item'     => __( 'View crossword', 'w3pie-games' ),
				),
				'public'       => true,
				'has_archive'  => 'crosswords',
				'rewrite'      => array( 'slug' => 'crossword' ),
				'show_in_rest' => true,
				'menu_icon'    => self::menu_icon(),
				'supports'     => array( 'title', 'editor', 'excerpt' ),
				// Puzzles come from the schedule or the settings page, not "Add new".
				'capabilities' => array( 'create_posts' => 'do_not_allow' ),
				'map_meta_cap' => true,
			)
		);
	}

	/**
	 * The W3PIE Games admin menu icon: a one-color SVG that WordPress tints to
	 * match the admin color scheme. Falls back to the games dashicon.
	 *
	 * @return string
	 */
	public static function menu_icon() {
		$file = W3PIE_GAMES_DIR . 'assets/icon/menu-icon.svg';
		$svg  = is_readable( $file ) ? file_get_contents( $file ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! $svg ) {
			return 'dashicons-games';
		}
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Front-end assets.
	 */
	public function register_assets() {
		wp_register_style( 'w3pie-games-crossword', W3PIE_GAMES_URL . 'blocks/crossword/style.css', array( 'w3pie-games' ), W3PIE_GAMES_VERSION );
		wp_register_script( 'w3pie-games-crossword', W3PIE_GAMES_URL . 'blocks/crossword/view.js', array( 'w3pie-games-store' ), W3PIE_GAMES_VERSION, true );
	}

	/**
	 * Blocks: the puzzle and the archive list.
	 */
	public function register_blocks() {
		register_block_type( W3PIE_GAMES_DIR . 'blocks/crossword', array( 'render_callback' => array( $this, 'render_block' ) ) );
		register_block_type( W3PIE_GAMES_DIR . 'blocks/crossword-archive', array( 'render_callback' => array( $this, 'render_archive_block' ) ) );
	}

	/**
	 * Run the schedule once a day. Each run makes this week's puzzle if it is
	 * missing, so a missed run catches up the next day.
	 */
	public static function schedule_cron() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			// First run a minute from now, then daily.
			wp_schedule_event( time() + 60, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Stop the schedule.
	 */
	public static function unschedule_cron() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/* ------------------------------------------------------------------ */
	/* Schedule                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Current time in the site's time zone.
	 *
	 * @return \DateTimeImmutable
	 */
	protected function now() {
		return new \DateTimeImmutable( 'now', wp_timezone() );
	}

	/**
	 * Daily job: make this week's puzzle and the coming weeks' set in the
	 * settings, put live any scheduled puzzle whose week has started, and trim
	 * the archive.
	 */
	public function run_schedule() {
		$now = $this->now();
		$this->ensure_ahead( $now );
		$this->publish_due( $now );
		$this->prune( $now );
	}

	/**
	 * Make the puzzles for this week and the number of coming weeks in the
	 * settings, skipping any week that already has one.
	 *
	 * @param \DateTimeImmutable $now Current time.
	 * @return array Week key => post id or \WP_Error.
	 */
	public function ensure_ahead( \DateTimeImmutable $now ) {
		$ahead = (int) $this->settings->get( 'crossword_weeks_ahead' );
		$out   = array();
		for ( $i = 0; $i <= $ahead; $i++ ) {
			$week                               = self::week_after( $now, $i );
			$out[ Schedule::week_key( $week ) ] = $this->ensure_week( $week, false, $now );
		}
		return $out;
	}

	/**
	 * Noon on the Wednesday of the week $offset weeks after the week of $now.
	 * Midweek noon keeps clock changes from moving it into another week.
	 *
	 * @param \DateTimeImmutable $now    Any moment.
	 * @param int                $offset Weeks ahead (0 is this week).
	 * @return \DateTimeImmutable
	 */
	public static function week_after( \DateTimeImmutable $now, $offset ) {
		return Schedule::week_start( $now )->modify( '+' . ( (int) $offset * 7 + 2 ) . ' days' )->setTime( 12, 0, 0 );
	}

	/**
	 * Post dates for a puzzle: its week's Monday at midnight, site time, so
	 * WordPress shows puzzles in week order and puts a scheduled one live then.
	 *
	 * @param \DateTimeImmutable $week_start Monday 00:00 of the puzzle's week, site time.
	 * @return array
	 */
	public static function post_dates( \DateTimeImmutable $week_start ) {
		return array(
			'post_date'     => $week_start->format( 'Y-m-d H:i:s' ),
			'post_date_gmt' => $week_start->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
			'edit_date'     => true,
		);
	}

	/**
	 * Status a puzzle should be saved with.
	 *
	 * A new puzzle is published when auto-publish is on and a draft when it
	 * is off. A puzzle for a week that hasn't started is scheduled rather than
	 * published, so it stays hidden until its Monday. A new grid for an already
	 * scheduled puzzle goes back to a draft while auto-publish is off, so
	 * someone checks the new grid first. Other existing puzzles keep their status.
	 *
	 * @param bool               $auto_publish    Auto-publish setting.
	 * @param string             $existing_status Status of the puzzle being remade, or ''.
	 * @param \DateTimeImmutable $week_start      Monday 00:00 of the puzzle's week.
	 * @param \DateTimeImmutable $now             Current time.
	 * @return string
	 */
	public static function status_for( $auto_publish, $existing_status, \DateTimeImmutable $week_start, \DateTimeImmutable $now ) {
		if ( '' === (string) $existing_status || 'future' === $existing_status ) {
			$status = $auto_publish ? 'publish' : 'draft';
		} else {
			$status = $existing_status;
		}
		if ( 'publish' === $status && $week_start > $now ) {
			$status = 'future';
		}
		return $status;
	}

	/**
	 * Post id of the puzzle for a week, or 0.
	 *
	 * @param string $week_key Week key.
	 * @return int
	 */
	public function find_week( $week_key ) {
		$ids = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'meta_key'         => self::META_WEEK, // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'       => $week_key, // phpcs:ignore WordPress.DB.SlowDBQuery
				'fields'           => 'ids',
				'posts_per_page'   => 1,
				'suppress_filters' => true,
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Title for a new puzzle, such as "General Exam Crossword: December 14, 2026".
	 * The date is the Monday the puzzle's week starts, in the site's date format.
	 *
	 * @param string             $level_label Level name, such as General.
	 * @param \DateTimeImmutable $week_start  Monday of the puzzle's week.
	 * @return string
	 */
	public static function puzzle_title( $level_label, \DateTimeImmutable $week_start ) {
		return sprintf(
			/* translators: 1: level, 2: date the puzzle's week starts */
			__( '%1$s Exam Crossword: %2$s', 'w3pie-games' ),
			$level_label,
			wp_date( get_option( 'date_format', 'F j, Y' ), $week_start->getTimestamp() )
		);
	}

	/**
	 * Make the puzzle for the week that holds $week if it doesn't exist.
	 *
	 * @param \DateTimeImmutable      $week     Any moment in the puzzle's week, site time.
	 * @param bool                    $new_grid Replace an unpublished puzzle with a new grid.
	 * @param \DateTimeImmutable|null $now      Current time; defaults to now.
	 * @return int|\WP_Error Post id.
	 */
	public function ensure_week( \DateTimeImmutable $week, $new_grid = false, ?\DateTimeImmutable $now = null ) {
		$now      = $now ? $now : $this->now();
		$week_key = Schedule::week_key( $week );
		$existing = $this->find_week( $week_key );
		if ( $existing && ! $new_grid ) {
			return $existing;
		}
		if ( $existing && 'publish' === get_post_status( $existing ) ) {
			return new \WP_Error( 'w3pie_published', __( 'That week\'s puzzle is already published, so it was left as it is.', 'w3pie-games' ) );
		}
		if ( Schedule::week_start( $week ) < Schedule::week_start( $now ) ) {
			return new \WP_Error( 'w3pie_past', __( 'That week is over, so no puzzle was made for it.', 'w3pie-games' ) );
		}

		if ( ! $this->lock() ) {
			return new \WP_Error( 'w3pie_locked', __( 'A puzzle is being made right now. Try again in a minute.', 'w3pie-games' ) );
		}

		try {
			$s          = $this->settings->all();
			$week_start = Schedule::week_start( $week );
			$level      = $existing ? (string) get_post_meta( $existing, self::META_LEVEL, true ) : Schedule::level_for( $week, $s['crossword_levels'] );
			if ( ! in_array( $level, Question_Bank::LEVELS, true ) ) {
				$level = Schedule::level_for( $week, $s['crossword_levels'] );
			}
			$salt    = $existing ? (int) get_post_meta( $existing, self::META_SALT, true ) + 1 : 0;
			$seed    = Schedule::seed( $week_key, $level, $salt );
			$builder = new Puzzle_Builder( $this->bank );
			$puzzle  = $builder->build( $level, $week_key, $week_start->format( 'Y-m-d' ), $s['crossword_words'], $seed, $this->recent_question_ids( $level, $week_start, $existing ) );

			if ( empty( $puzzle['entries'] ) ) {
				return new \WP_Error( 'w3pie_empty', __( 'No crossword could be made from the question pool.', 'w3pie-games' ) );
			}

			$post = array_merge(
				array(
					'post_type'    => self::POST_TYPE,
					'post_title'   => self::puzzle_title( $puzzle['levelLabel'], $week_start ),
					'post_content' => '<!-- wp:w3pie/crossword /-->',
					'post_status'  => self::status_for( $s['crossword_auto_publish'], $existing ? (string) get_post_status( $existing ) : '', $week_start, $now ),
				),
				self::post_dates( $week_start )
			);
			if ( $existing ) {
				$post['ID'] = $existing;
				$id         = wp_update_post( wp_slash( $post ), true );
			} else {
				$id = wp_insert_post( wp_slash( $post ), true );
			}
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			update_post_meta( $id, self::META_PUZZLE, wp_slash( wp_json_encode( $puzzle ) ) );
			update_post_meta( $id, self::META_WEEK, $week_key );
			update_post_meta( $id, self::META_WEEK_START, $week_start->format( 'Y-m-d' ) );
			update_post_meta( $id, self::META_LEVEL, $level );
			update_post_meta( $id, self::META_SALT, $salt );

			/**
			 * Fires after a weekly crossword is made or remade.
			 *
			 * @param int   $id     Post id.
			 * @param array $puzzle Puzzle data.
			 */
			do_action( 'w3pie_games_crossword_generated', $id, $puzzle );
			return (int) $id;
		} finally {
			$this->unlock();
		}
	}

	/**
	 * Question ids from the last few puzzles of a level in the weeks before
	 * $week_start. Goes by each puzzle's week, not when it was made, so a
	 * puzzle made ahead doesn't count as earlier than the weeks before it.
	 *
	 * @param string             $level      Level slug.
	 * @param \DateTimeImmutable $week_start Monday of the week being made.
	 * @param int                $exclude    Post id to skip.
	 * @return string[]
	 */
	private function recent_question_ids( $level, \DateTimeImmutable $week_start, $exclude = 0 ) {
		$ids  = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					'relation'   => 'AND',
					'level'      => array(
						'key'   => self::META_LEVEL,
						'value' => $level,
					),
					'week_start' => array(
						'key'     => self::META_WEEK_START,
						'value'   => $week_start->format( 'Y-m-d' ),
						'compare' => '<',
						'type'    => 'DATE',
					),
				),
				'post__not_in'     => $exclude ? array( (int) $exclude ) : array(),
				'orderby'          => array( 'week_start' => 'DESC' ),
				'posts_per_page'   => self::AVOID_RECENT,
				'fields'           => 'ids',
				'suppress_filters' => true,
			)
		);
		$used = array();
		foreach ( $ids as $id ) {
			$puzzle = $this->get_puzzle( $id );
			if ( $puzzle ) {
				$used = array_merge( $used, Puzzle_Builder::question_ids( $puzzle ) );
			}
		}
		return $used;
	}

	/**
	 * Move puzzles older than the archive setting to the trash.
	 *
	 * @param \DateTimeImmutable $now Current time.
	 * @return int Number trashed.
	 */
	public function prune( \DateTimeImmutable $now ) {
		$weeks = (int) $this->settings->get( 'crossword_archive_weeks' );
		if ( $weeks <= 0 ) {
			return 0;
		}
		$cutoff = Schedule::week_start( $now )->modify( '-' . $weeks . ' weeks' )->format( 'Y-m-d' );
		$old    = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => array( 'publish', 'draft', 'pending', 'private' ),
				'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'key'     => self::META_WEEK_START,
						'value'   => $cutoff,
						'compare' => '<',
						'type'    => 'DATE',
					),
				),
				'fields'           => 'ids',
				'posts_per_page'   => 50,
				'suppress_filters' => true,
			)
		);
		foreach ( $old as $id ) {
			wp_trash_post( $id );
		}
		return count( $old );
	}

	/**
	 * Put live any scheduled puzzle whose week has started. WordPress normally
	 * does this on its own at the scheduled time; this catches a missed one,
	 * which happens on quiet sites where WP-Cron runs late.
	 *
	 * @param \DateTimeImmutable $now Current time.
	 * @return int Number put live.
	 */
	public function publish_due( \DateTimeImmutable $now ) {
		$due = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => 'future',
				'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'key'     => self::META_WEEK_START,
						'value'   => Schedule::week_start( $now )->format( 'Y-m-d' ),
						'compare' => '<=',
						'type'    => 'DATE',
					),
				),
				'fields'           => 'ids',
				'posts_per_page'   => 20,
				'suppress_filters' => true,
			)
		);
		foreach ( $due as $id ) {
			wp_publish_post( $id );
		}
		return count( $due );
	}

	/**
	 * Simple lock so two cron runs can't make two puzzles at once.
	 *
	 * @return bool
	 */
	private function lock() {
		$held = get_option( self::LOCK_OPTION );
		if ( $held && ( time() - (int) $held ) < 120 ) {
			return false;
		}
		if ( $held ) {
			delete_option( self::LOCK_OPTION );
		}
		return add_option( self::LOCK_OPTION, time(), '', 'no' );
	}

	/**
	 * Release the lock.
	 */
	private function unlock() {
		delete_option( self::LOCK_OPTION );
	}

	/* ------------------------------------------------------------------ */
	/* Reading puzzles                                                     */
	/* ------------------------------------------------------------------ */

	/**
	 * Puzzle data saved on a post.
	 *
	 * @param int $post_id Post id.
	 * @return array|null
	 */
	public function get_puzzle( $post_id ) {
		$raw = get_post_meta( (int) $post_id, self::META_PUZZLE, true );
		if ( ! $raw ) {
			return null;
		}
		$data = json_decode( $raw, true );
		return is_array( $data ) ? $data : null;
	}

	/**
	 * Newest published puzzle, or 0.
	 *
	 * @return int
	 */
	public function latest_published_id() {
		$ids = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'orderby'        => 'date',
				'order'          => 'DESC',
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Which puzzle a block or shortcode should show.
	 *
	 * @param int $requested Puzzle id from the block, or 0.
	 * @return int
	 */
	private function resolve_post_id( $requested ) {
		$requested = (int) $requested;
		if ( $requested > 0 && self::POST_TYPE === get_post_type( $requested ) ) {
			return $requested;
		}
		$current = get_the_ID();
		if ( $current && self::POST_TYPE === get_post_type( $current ) ) {
			return (int) $current;
		}
		return $this->latest_published_id();
	}

	/**
	 * Can the visitor see this puzzle?
	 *
	 * @param int $post_id Post id.
	 * @return bool
	 */
	private function can_view( $post_id ) {
		$status = get_post_status( $post_id );
		if ( 'publish' === $status ) {
			return true;
		}
		return current_user_can( 'edit_post', $post_id );
	}

	/* ------------------------------------------------------------------ */
	/* Front end                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Block render callback.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public function render_block( $attributes ) {
		$id = isset( $attributes['puzzleId'] ) ? (int) $attributes['puzzleId'] : 0;
		return $this->render( $id );
	}

	/**
	 * [w3pie_crossword id="123"]
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0 ), $atts, 'w3pie_crossword' );
		return $this->render( (int) $atts['id'] );
	}

	/**
	 * Puzzle data for the browser, with explanation links added.
	 *
	 * @param array $puzzle  Stored puzzle.
	 * @param int   $post_id Post id.
	 * @return array
	 */
	public function client_data( array $puzzle, $post_id, ?\DateTimeImmutable $now = null ) {
		$template = $this->settings->get( 'hamstudy_url_template' );
		foreach ( $puzzle['entries'] as &$e ) {
			$e['url'] = Question_Bank::explanation_url( $puzzle['pool']['hamstudyPool'], $e['questionId'], $template );
		}
		unset( $e );
		$puzzle['postId']     = (int) $post_id;
		$puzzle['storageKey'] = 'crossword:' . (int) $post_id . ':' . $puzzle['key'];
		$puzzle['revealIn']   = self::reveal_wait( $puzzle, $now ? $now : $this->now() );
		return $puzzle;
	}

	/**
	 * Seconds until the puzzle's week is over and its answers may be revealed.
	 *
	 * Reveal word and Reveal puzzle only show on past weeks' puzzles. A week
	 * ends at midnight on Monday morning in the site's time zone. 0 means the
	 * week is over.
	 *
	 * @param array              $puzzle Stored puzzle.
	 * @param \DateTimeImmutable $now    Current time in the site's time zone.
	 * @return int
	 */
	public static function reveal_wait( array $puzzle, \DateTimeImmutable $now ) {
		if ( empty( $puzzle['weekStart'] ) ) {
			return 0;
		}
		$day = \DateTimeImmutable::createFromFormat( '!Y-m-d', $puzzle['weekStart'], $now->getTimezone() );
		if ( ! $day ) {
			return 0;
		}
		$ends = Schedule::week_start( $day )->modify( '+7 days' );
		return max( 0, $ends->getTimestamp() - $now->getTimestamp() );
	}

	/**
	 * Puzzle markup.
	 *
	 * @param int                     $requested Puzzle id, or 0 for the current or newest one.
	 * @param \DateTimeImmutable|null $now       Time to judge the week by; tests pass one.
	 * @return string
	 */
	public function render( $requested = 0, ?\DateTimeImmutable $now = null ) {
		$post_id = $this->resolve_post_id( $requested );
		$puzzle  = $post_id ? $this->get_puzzle( $post_id ) : null;
		if ( ! $puzzle || ! $this->can_view( $post_id ) ) {
			return '<div class="w3pie-game w3pie-crossword w3pie-crossword--empty"><p>' . esc_html__( 'This week\'s crossword isn\'t ready yet. Check back soon.', 'w3pie-games' ) . '</p></div>';
		}

		wp_enqueue_style( 'w3pie-games-crossword' );
		wp_enqueue_script( 'w3pie-games-crossword' );

		$data   = $this->client_data( $puzzle, $post_id, $now );
		$hidden = $data['revealIn'] > 0 ? ' hidden' : '';
		$level = sanitize_html_class( $puzzle['level'] );
		$week  = wp_date( get_option( 'date_format', 'F j, Y' ), strtotime( $puzzle['weekStart'] . ' 12:00:00' ) );

		ob_start();
		?>
		<div class="w3pie-game w3pie-crossword" data-w3pie-crossword="<?php echo esc_attr( wp_json_encode( $data ) ); ?>">
			<div class="w3pie-crossword__header">
				<span class="w3pie-badge w3pie-badge--<?php echo esc_attr( $level ); ?>"><?php echo esc_html( $puzzle['levelLabel'] ); ?></span>
				<span class="w3pie-crossword__week">
					<?php
					/* translators: %s: date */
					echo esc_html( sprintf( __( 'Week of %s', 'w3pie-games' ), $week ) );
					?>
				</span>
				<?php if ( 'future' === get_post_status( $post_id ) ) : ?>
					<span class="w3pie-crossword__draft">
						<?php
						/* translators: %s: date the puzzle goes live */
						echo esc_html( sprintf( __( 'Scheduled to go live %s: only editors can see this', 'w3pie-games' ), $week ) );
						?>
					</span>
				<?php elseif ( 'publish' !== get_post_status( $post_id ) ) : ?>
					<span class="w3pie-crossword__draft"><?php esc_html_e( 'Draft: only editors can see this', 'w3pie-games' ); ?></span>
				<?php endif; ?>
			</div>
			<div class="w3pie-crossword__current" aria-live="polite"></div>
			<div class="w3pie-crossword__board">
				<div class="w3pie-crossword__grid" role="grid" aria-label="<?php esc_attr_e( 'Crossword grid', 'w3pie-games' ); ?>"></div>
			</div>
			<div class="w3pie-crossword__controls">
				<button type="button" class="w3pie-button" data-action="check-word"><?php esc_html_e( 'Check word', 'w3pie-games' ); ?></button>
				<button type="button" class="w3pie-button" data-action="check-all"><?php esc_html_e( 'Check puzzle', 'w3pie-games' ); ?></button>
				<button type="button" class="w3pie-button" data-action="reveal-word"<?php echo $hidden; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string. ?>><?php esc_html_e( 'Reveal word', 'w3pie-games' ); ?></button>
				<button type="button" class="w3pie-button" data-action="reveal-all"<?php echo $hidden; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string. ?>><?php esc_html_e( 'Reveal puzzle', 'w3pie-games' ); ?></button>
				<button type="button" class="w3pie-button w3pie-button--quiet" data-action="clear"><?php esc_html_e( 'Clear', 'w3pie-games' ); ?></button>
				<a class="w3pie-button w3pie-button--quiet" href="<?php echo esc_url( self::pdf_url( $post_id ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Print (PDF)', 'w3pie-games' ); ?></a>
			</div>
			<div class="w3pie-crossword__status" role="status" aria-live="polite"></div>
			<div class="w3pie-crossword__clues">
				<?php foreach ( array( 'across' => __( 'Across', 'w3pie-games' ), 'down' => __( 'Down', 'w3pie-games' ) ) as $dir => $label ) : ?>
					<section class="w3pie-crossword__clue-list">
						<h3><?php echo esc_html( $label ); ?></h3>
						<ol>
							<?php foreach ( $data['entries'] as $e ) : ?>
								<?php
								if ( $e['direction'] !== $dir ) {
									continue;
								}
								?>
								<li class="w3pie-crossword__clue" data-number="<?php echo esc_attr( $e['number'] ); ?>" data-direction="<?php echo esc_attr( $dir ); ?>">
									<span class="w3pie-crossword__clue-num"><?php echo esc_html( $e['number'] ); ?></span>
									<span class="w3pie-crossword__clue-body">
										<span class="w3pie-crossword__clue-text"><?php echo esc_html( $e['clue'] ); ?></span>
										<span class="w3pie-crossword__clue-enum">(<?php echo esc_html( $e['enumeration'] ); ?>)</span>
										<a class="w3pie-crossword__explain" href="<?php echo esc_url( $e['url'] ); ?>" target="_blank" rel="noopener noreferrer">
											<?php
											/* translators: %s: question id such as T1A01 */
											echo esc_html( sprintf( __( 'Explanation (%s)', 'w3pie-games' ), $e['questionId'] ) );
											?>
										</a>
									</span>
								</li>
							<?php endforeach; ?>
						</ol>
					</section>
				<?php endforeach; ?>
			</div>
			<noscript><p><?php esc_html_e( 'Turn on JavaScript to fill in the grid.', 'w3pie-games' ); ?></p></noscript>
			<p class="w3pie-crossword__source">
				<?php
				/* translators: %s: pool name */
				echo esc_html( sprintf( __( 'Questions from the NCVEC %s question pool (public domain). Explanations open hamstudy.org.', 'w3pie-games' ), $puzzle['pool']['name'] ) );
				?>
			</p>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/* ------------------------------------------------------------------ */
	/* Printing                                                            */
	/* ------------------------------------------------------------------ */

	const PDF_QUERY = 'w3pie_crossword_pdf';

	/**
	 * Address of a puzzle's printable PDF.
	 *
	 * @param int $post_id Puzzle id.
	 * @return string
	 */
	public static function pdf_url( $post_id ) {
		return add_query_arg( self::PDF_QUERY, (int) $post_id, home_url( '/' ) );
	}

	/**
	 * Masthead details for the printed page.
	 *
	 * @param array $puzzle Puzzle data.
	 * @return array
	 */
	public function print_brand( array $puzzle ) {
		$s    = $this->settings->all();
		$host = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		return array(
			'club'  => $s['print_club_name'],
			'call'  => $s['print_call_sign'],
			'place' => $s['print_place'],
			'site'  => preg_replace( '/^www\./i', '', $host ),
			'logo'  => $this->logo_file( $s['print_logo_url'] ),
			'date'  => wp_date( get_option( 'date_format', 'F j, Y' ), strtotime( $puzzle['weekStart'] . ' 12:00:00' ) ),
		);
	}

	/**
	 * File path of the logo to print: the one in the settings, else the
	 * site logo, else the site icon. Only pictures in the Media Library are
	 * used, so nothing is downloaded while the PDF is made.
	 *
	 * @param string $url Logo address from the settings.
	 * @return string Path, or ''.
	 */
	private function logo_file( $url ) {
		$ids = array();
		if ( '' !== $url ) {
			$ids[] = (int) attachment_url_to_postid( $url );
		}
		$ids[] = (int) get_theme_mod( 'custom_logo' );
		$ids[] = (int) get_option( 'site_icon' );
		foreach ( $ids as $id ) {
			if ( $id > 0 ) {
				$file = get_attached_file( $id );
				if ( $file && preg_match( '/\.(jpe?g|png)$/i', $file ) && is_readable( $file ) ) {
					return $file;
				}
			}
		}
		return '';
	}

	/**
	 * The printable PDF for a puzzle. A solution page is added only once the
	 * puzzle's week is over, the same as the reveal buttons.
	 *
	 * @param int                     $post_id Puzzle id.
	 * @param \DateTimeImmutable|null $now     Time to judge the week by.
	 * @return string|null PDF bytes, or null when there's no puzzle.
	 */
	public function pdf( $post_id, ?\DateTimeImmutable $now = null ) {
		$puzzle = $this->get_puzzle( $post_id );
		if ( ! $puzzle ) {
			return null;
		}
		$now   = $now ? $now : $this->now();
		$sheet = new Print_Sheet( $puzzle, $this->print_brand( $puzzle ) );
		return $sheet->render( 0 === self::reveal_wait( $puzzle, $now ) );
	}

	/**
	 * Send the PDF when the address asks for one.
	 */
	public function maybe_send_pdf() {
		if ( ! isset( $_GET[ self::PDF_QUERY ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- read-only.
			return;
		}
		$post_id = absint( $_GET[ self::PDF_QUERY ] ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( self::POST_TYPE !== get_post_type( $post_id ) || ! $this->can_view( $post_id ) ) {
			status_header( 404 );
			nocache_headers();
			wp_die( esc_html__( 'That crossword isn\'t available.', 'w3pie-games' ), '', array( 'response' => 404 ) );
		}
		$puzzle = $this->get_puzzle( $post_id );
		$pdf    = $this->pdf( $post_id );
		if ( null === $pdf ) {
			status_header( 404 );
			wp_die( esc_html__( 'That crossword isn\'t available.', 'w3pie-games' ), '', array( 'response' => 404 ) );
		}
		$name = sanitize_file_name( 'w3pie-crossword-' . $puzzle['weekStart'] . '-' . $puzzle['level'] . '.pdf' );
		if ( 'publish' !== get_post_status( $post_id ) || self::reveal_wait( $puzzle, $this->now() ) > 0 ) {
			// Drafts are private and this week's copy changes on Monday.
			nocache_headers();
		}
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="' . $name . '"' );
		header( 'Content-Length: ' . strlen( $pdf ) );
		header( 'X-Robots-Tag: noindex' );
		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- PDF bytes.
		exit;
	}

	/**
	 * Archive block render callback.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public function render_archive_block( $attributes ) {
		$count = isset( $attributes['count'] ) ? (int) $attributes['count'] : 10;
		return $this->render_archive( $count );
	}

	/**
	 * [w3pie_crossword_archive count="10"]
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public function archive_shortcode( $atts ) {
		$atts = shortcode_atts( array( 'count' => 10 ), $atts, 'w3pie_crossword_archive' );
		return $this->render_archive( (int) $atts['count'] );
	}

	/**
	 * List of published puzzles, newest first.
	 *
	 * @param int $count How many.
	 * @return string
	 */
	public function render_archive( $count = 10 ) {
		wp_enqueue_style( 'w3pie-games' );
		$posts = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'orderby'        => 'date',
				'order'          => 'DESC',
				'posts_per_page' => max( 1, min( 100, (int) $count ) ),
			)
		);
		if ( ! $posts ) {
			return '<p class="w3pie-archive w3pie-archive--empty">' . esc_html__( 'No crosswords yet.', 'w3pie-games' ) . '</p>';
		}
		$out = '<ul class="w3pie-archive">';
		foreach ( $posts as $p ) {
			$level = (string) get_post_meta( $p->ID, self::META_LEVEL, true );
			$out  .= '<li><span class="w3pie-badge w3pie-badge--' . esc_attr( sanitize_html_class( $level ) ) . '">' . esc_html( Question_Bank::level_label( $level ) ) . '</span> ';
			$out  .= '<a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( get_the_title( $p ) ) . '</a></li>';
		}
		return $out . '</ul>';
	}

	/* ------------------------------------------------------------------ */
	/* Admin                                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * How a puzzle's status reads on the settings page.
	 *
	 * @param string $status Post status, or '' when the week has no puzzle.
	 * @param string $date   Date the puzzle's week starts, formatted.
	 * @return string
	 */
	public static function status_text( $status, $date ) {
		switch ( (string) $status ) {
			case '':
				return __( 'Not made yet', 'w3pie-games' );
			case 'draft':
			case 'pending':
				return __( 'Draft, waiting for your check', 'w3pie-games' );
			case 'future':
				/* translators: %s: date */
				return sprintf( __( 'Scheduled, goes live %s', 'w3pie-games' ), $date );
			case 'publish':
				return __( 'Live', 'w3pie-games' );
			default:
				return ucfirst( (string) $status );
		}
	}

	/**
	 * Weeks shown on the settings page: this week and the coming ones.
	 *
	 * @return int Number of coming weeks.
	 */
	private function weeks_shown() {
		return max( 4, (int) $this->settings->get( 'crossword_weeks_ahead' ) );
	}

	/**
	 * One small button form for the settings page.
	 *
	 * @param string $action Admin-post action.
	 * @param array  $fields Hidden fields.
	 * @param string $label  Button text.
	 */
	private function button_form( $action, array $fields, $label ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:0 .5em .25em 0">';
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '" />';
		foreach ( $fields as $key => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '" />';
		}
		wp_nonce_field( $action );
		submit_button( $label, 'secondary small', 'submit', false );
		echo '</form>';
	}

	/**
	 * Tools on the settings page: this week's puzzle and the coming weeks'.
	 */
	public function settings_tools() {
		$now    = $this->now();
		$levels = $this->settings->get( 'crossword_levels' );
		$format = get_option( 'date_format', 'F j, Y' );
		?>
		<h2><?php esc_html_e( 'This week and coming weeks', 'w3pie-games' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Make a coming week\'s puzzle now to check it early. It stays hidden until its week starts. Schedule it once it looks right and it goes live on its own that Monday.', 'w3pie-games' ); ?></p>
		<table class="widefat striped" style="max-width:60em">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Week', 'w3pie-games' ); ?></th>
					<th><?php esc_html_e( 'Level', 'w3pie-games' ); ?></th>
					<th><?php esc_html_e( 'Status', 'w3pie-games' ); ?></th>
					<th><?php esc_html_e( 'Actions', 'w3pie-games' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				for ( $i = 0; $i <= $this->weeks_shown(); $i++ ) :
					$week   = self::week_after( $now, $i );
					$start  = Schedule::week_start( $week );
					$id     = $this->find_week( Schedule::week_key( $week ) );
					$status = $id ? (string) get_post_status( $id ) : '';
					$level  = $id ? (string) get_post_meta( $id, self::META_LEVEL, true ) : Schedule::level_for( $week, $levels );
					$date   = wp_date( $format, $start->getTimestamp() );
					?>
					<tr>
						<td>
							<?php
							echo esc_html( $date );
							if ( 0 === $i ) {
								echo ' <em>' . esc_html__( '(this week)', 'w3pie-games' ) . '</em>';
							}
							?>
						</td>
						<td><?php echo esc_html( Question_Bank::level_label( $level ) ); ?></td>
						<td><?php echo esc_html( self::status_text( $status, $date ) ); ?></td>
						<td>
							<?php
							if ( $id ) {
								echo '<a href="' . esc_url( get_edit_post_link( $id ) ) . '">' . esc_html__( 'Edit', 'w3pie-games' ) . '</a> | <a href="' . esc_url( get_preview_post_link( $id ) ) . '">' . esc_html__( 'Preview', 'w3pie-games' ) . '</a><br />';
							}
							if ( ! $id ) {
								$this->button_form( 'w3pie_crossword_generate', array( 'week' => $i ), __( 'Make it now', 'w3pie-games' ) );
							} elseif ( 'publish' !== $status ) {
								$this->button_form(
									'w3pie_crossword_generate',
									array(
										'week'     => $i,
										'new_grid' => 1,
									),
									__( 'Make a new grid', 'w3pie-games' )
								);
								if ( in_array( $status, array( 'draft', 'pending' ), true ) ) {
									$this->button_form( 'w3pie_crossword_schedule', array( 'post' => $id ), 0 === $i ? __( 'Publish it', 'w3pie-games' ) : __( 'Schedule it', 'w3pie-games' ) );
								}
							}
							?>
						</td>
					</tr>
				<?php endfor; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Week offset from a settings page form: 0 for this week, up to the
	 * most weeks ahead allowed.
	 *
	 * @param mixed $raw Raw value.
	 * @return int|null Null when out of range.
	 */
	public static function week_offset( $raw ) {
		if ( ! is_scalar( $raw ) || ! preg_match( '/^\d+$/', (string) $raw ) ) {
			return null;
		}
		$offset = (int) $raw;
		return $offset <= Settings::MAX_WEEKS_AHEAD ? $offset : null;
	}

	/**
	 * Settings page button: make or remake a week's puzzle.
	 */
	public function handle_generate() {
		if ( ! current_user_can( Settings::CAPABILITY ) ) {
			wp_die( esc_html__( 'You can\'t do that.', 'w3pie-games' ), 403 );
		}
		check_admin_referer( 'w3pie_crossword_generate' );
		$offset = self::week_offset( isset( $_POST['week'] ) ? wp_unslash( $_POST['week'] ) : 0 ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked as digits.
		if ( null === $offset ) {
			wp_die( esc_html__( 'That week is too far ahead.', 'w3pie-games' ) );
		}
		$now    = $this->now();
		$result = $this->ensure_week( self::week_after( $now, $offset ), ! empty( $_POST['new_grid'] ), $now );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}
		wp_safe_redirect( get_edit_post_link( $result, 'raw' ) );
		exit;
	}

	/**
	 * Settings page button: approve a checked draft. A coming week's puzzle
	 * is scheduled for its Monday; this week's is published now.
	 *
	 * @param int                     $post_id Puzzle id.
	 * @param \DateTimeImmutable|null $now     Current time; defaults to now.
	 * @return int|\WP_Error Post id.
	 */
	public function schedule_puzzle( $post_id, ?\DateTimeImmutable $now = null ) {
		$now     = $now ? $now : $this->now();
		$post_id = (int) $post_id;
		if ( self::POST_TYPE !== get_post_type( $post_id ) || ! in_array( get_post_status( $post_id ), array( 'draft', 'pending' ), true ) ) {
			return new \WP_Error( 'w3pie_not_draft', __( 'Only a draft crossword can be scheduled.', 'w3pie-games' ) );
		}
		$start = (string) get_post_meta( $post_id, self::META_WEEK_START, true );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start ) ) {
			return new \WP_Error( 'w3pie_no_week', __( 'This crossword has no week saved.', 'w3pie-games' ) );
		}
		$week_start = new \DateTimeImmutable( $start . ' 00:00:00', $now->getTimezone() );
		if ( $week_start < Schedule::week_start( $now ) ) {
			return new \WP_Error( 'w3pie_past', __( 'That week is over, so it was left as a draft.', 'w3pie-games' ) );
		}
		$post = array_merge(
			array(
				'ID'          => $post_id,
				'post_status' => $week_start > $now ? 'future' : 'publish',
			),
			self::post_dates( $week_start )
		);
		return wp_update_post( $post, true );
	}

	/**
	 * Settings page button handler for schedule_puzzle().
	 */
	public function handle_schedule() {
		if ( ! current_user_can( Settings::CAPABILITY ) ) {
			wp_die( esc_html__( 'You can\'t do that.', 'w3pie-games' ), 403 );
		}
		check_admin_referer( 'w3pie_crossword_schedule' );
		$post_id = isset( $_POST['post'] ) ? absint( $_POST['post'] ) : 0;
		if ( ! current_user_can( 'publish_post', $post_id ) ) {
			wp_die( esc_html__( 'You can\'t do that.', 'w3pie-games' ), 403 );
		}
		$result = $this->schedule_puzzle( $post_id );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}
		wp_safe_redirect( admin_url( Plugin::MENU_SLUG . '&page=' . Settings::PAGE_SLUG ) );
		exit;
	}

	/**
	 * Remind editors when this week's puzzle, or a coming week's, is a draft
	 * waiting for a check.
	 */
	public function draft_notice() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		$now = $this->now();
		$id  = $this->find_week( Schedule::week_key( $now ) );
		if ( $id && in_array( get_post_status( $id ), array( 'draft', 'pending' ), true ) ) {
			printf(
				'<div class="notice notice-info"><p>%s <a href="%s">%s</a></p></div>',
				esc_html__( 'This week\'s W3PIE crossword is a draft waiting for review.', 'w3pie-games' ),
				esc_url( get_edit_post_link( $id ) ),
				esc_html__( 'Review it', 'w3pie-games' )
			);
		}
		$waiting = 0;
		$ahead   = (int) $this->settings->get( 'crossword_weeks_ahead' );
		for ( $i = 1; $i <= $ahead; $i++ ) {
			$next = $this->find_week( Schedule::week_key( self::week_after( $now, $i ) ) );
			if ( $next && in_array( get_post_status( $next ), array( 'draft', 'pending' ), true ) ) {
				++$waiting;
			}
		}
		if ( $waiting ) {
			printf(
				'<div class="notice notice-info"><p>%s <a href="%s">%s</a></p></div>',
				esc_html(
					sprintf(
						/* translators: %d: number of puzzles */
						_n( '%d coming W3PIE crossword is a draft waiting for your check.', '%d coming W3PIE crosswords are drafts waiting for your check.', $waiting, 'w3pie-games' ),
						$waiting
					)
				),
				esc_url( admin_url( Plugin::MENU_SLUG . '&page=' . Settings::PAGE_SLUG ) ),
				esc_html__( 'See them', 'w3pie-games' )
			);
		}
	}

	/** Only replace the editor when the content is the generated embed. */
	private function is_generated_embed( $post ) {
		return self::POST_TYPE === $post->post_type
			&& '<!-- wp:w3pie/crossword /-->' === trim( $post->post_content )
			&& ! empty( $this->get_puzzle( $post->ID )['entries'] );
	}

	public function use_block_editor( $enabled, $post ) {
		return $this->is_generated_embed( $post ) ? false : $enabled;
	}

	/** Keep the embed intact and the clues independent of per-user panel settings. */
	public function render_clue_editor( $post ) {
		if ( ! $this->is_generated_embed( $post ) ) {
			return;
		}
		remove_post_type_support( self::POST_TYPE, 'editor' );
		echo '<h2>' . esc_html__( 'Crossword clues', 'w3pie-games' ) . '</h2>';
		$this->render_clue_box( $post );
	}

	/** Keep the clue panel alongside customized post content. */
	public function register_clue_box( $post ) {
		if ( $this->is_generated_embed( $post ) ) {
			return;
		}
		$puzzle = $this->get_puzzle( $post->ID );
		if ( ! empty( $puzzle['entries'] ) ) {
			add_meta_box( 'w3pie-clues', __( 'Crossword clues', 'w3pie-games' ), array( $this, 'render_clue_box' ), self::POST_TYPE, 'normal', 'high' );
		}
	}

	/** Show the answer for context while editing each clue. */
	public function render_clue_box( $post ) {
		$puzzle = $this->get_puzzle( $post->ID );
		wp_nonce_field( 'w3pie_clues_' . $post->ID . '_' . $puzzle['key'], 'w3pie_clues_nonce', false );
		?>
		<p><?php esc_html_e( 'Edit clues for this puzzle only. Blank fields keep the saved wording. Generating a new grid replaces these edits.', 'w3pie-games' ); ?></p>
		<?php foreach ( array( 'across' => __( 'Across', 'w3pie-games' ), 'down' => __( 'Down', 'w3pie-games' ) ) as $direction => $label ) : ?>
			<h3><?php echo esc_html( $label ); ?></h3>
			<?php foreach ( $puzzle['entries'] as $index => $entry ) : ?>
				<?php
				if ( $entry['direction'] !== $direction ) {
					continue;
				}
				?>
				<p>
					<label for="w3pie-clue-<?php echo esc_attr( $index ); ?>">
						<strong><?php echo esc_html( $entry['number'] . '. ' . $entry['display'] ); ?></strong>
						<code><?php echo esc_html( $entry['questionId'] ); ?></code>
					</label>
					<textarea class="widefat" rows="2" id="w3pie-clue-<?php echo esc_attr( $index ); ?>" name="w3pie_clues[<?php echo esc_attr( $index ); ?>]"><?php echo esc_textarea( $entry['clue'] ); ?></textarea>
				</p>
			<?php endforeach; ?>
		<?php endforeach; ?>
		<?php
	}

	/** Bind the form to this grid so a stale editor cannot change a replacement grid. */
	public function save_clues( $post_id ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE )
			|| ! isset( $_POST['w3pie_clues_nonce'], $_POST['w3pie_clues'] )
			|| ! is_string( $_POST['w3pie_clues_nonce'] ) || ! is_array( $_POST['w3pie_clues'] )
			|| ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$puzzle = $this->get_puzzle( $post_id );
		if ( empty( $puzzle['entries'] ) || ! wp_verify_nonce( wp_unslash( $_POST['w3pie_clues_nonce'] ), 'w3pie_clues_' . $post_id . '_' . $puzzle['key'] ) ) {
			return;
		}

		$changed = false;
		foreach ( $puzzle['entries'] as $index => $entry ) {
			$value = $_POST['w3pie_clues'][ $index ] ?? null;
			if ( ! is_string( $value ) || wp_unslash( $value ) === $entry['clue'] ) {
				continue;
			}
			$clue = sanitize_text_field( wp_unslash( $value ) );
			if ( '' !== $clue ) {
				$puzzle['entries'][ $index ]['clue'] = $clue;
				$changed = true;
			}
		}
		if ( $changed ) {
			update_post_meta( $post_id, self::META_PUZZLE, wp_slash( wp_json_encode( $puzzle ) ) );
		}
	}

	/**
	 * Level and week columns in the crossword list.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public function columns( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'title' === $key ) {
				$new['w3pie_level'] = __( 'Level', 'w3pie-games' );
				$new['w3pie_week']  = __( 'Week', 'w3pie-games' );
			}
		}
		return $new;
	}

	/**
	 * Column values.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post id.
	 */
	public function column_value( $column, $post_id ) {
		if ( 'w3pie_level' === $column ) {
			echo esc_html( Question_Bank::level_label( (string) get_post_meta( $post_id, self::META_LEVEL, true ) ) );
		} elseif ( 'w3pie_week' === $column ) {
			echo esc_html( (string) get_post_meta( $post_id, self::META_WEEK, true ) );
		}
	}
}
