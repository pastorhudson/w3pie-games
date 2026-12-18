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

		add_action( 'admin_post_w3pie_crossword_generate', array( $this, 'handle_generate' ) );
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
				'menu_icon'    => 'dashicons-games',
				'supports'     => array( 'title', 'editor', 'excerpt' ),
				// Puzzles come from the schedule or the settings page, not "Add new".
				'capabilities' => array( 'create_posts' => 'do_not_allow' ),
				'map_meta_cap' => true,
			)
		);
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
	 * Daily job: make this week's puzzle and trim the archive.
	 */
	public function run_schedule() {
		$now = $this->now();
		$this->ensure_week( $now );
		$this->prune( $now );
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
	 * Make the puzzle for the week of $now if it doesn't exist.
	 *
	 * @param \DateTimeImmutable $now      Any moment in the week.
	 * @param bool               $new_grid Replace an existing draft with a new grid.
	 * @return int|\WP_Error Post id.
	 */
	public function ensure_week( \DateTimeImmutable $now, $new_grid = false ) {
		$week_key = Schedule::week_key( $now );
		$existing = $this->find_week( $week_key );
		if ( $existing && ! $new_grid ) {
			return $existing;
		}
		if ( $existing && 'publish' === get_post_status( $existing ) ) {
			return new \WP_Error( 'w3pie_published', __( 'This week\'s puzzle is already published, so it was left as it is.', 'w3pie-games' ) );
		}

		if ( ! $this->lock() ) {
			return new \WP_Error( 'w3pie_locked', __( 'A puzzle is being made right now. Try again in a minute.', 'w3pie-games' ) );
		}

		try {
			$s          = $this->settings->all();
			$week_start = Schedule::week_start( $now );
			$level      = $existing ? (string) get_post_meta( $existing, self::META_LEVEL, true ) : Schedule::level_for( $now, $s['crossword_levels'] );
			if ( ! in_array( $level, Question_Bank::LEVELS, true ) ) {
				$level = Schedule::level_for( $now, $s['crossword_levels'] );
			}
			$salt    = $existing ? (int) get_post_meta( $existing, self::META_SALT, true ) + 1 : 0;
			$seed    = Schedule::seed( $week_key, $level, $salt );
			$builder = new Puzzle_Builder( $this->bank );
			$puzzle  = $builder->build( $level, $week_key, $week_start->format( 'Y-m-d' ), $s['crossword_words'], $seed, $this->recent_question_ids( $level, $existing ) );

			if ( empty( $puzzle['entries'] ) ) {
				return new \WP_Error( 'w3pie_empty', __( 'No crossword could be made from the question pool.', 'w3pie-games' ) );
			}

			$post = array(
				'post_type'    => self::POST_TYPE,
				'post_title'   => self::puzzle_title( $puzzle['levelLabel'], $week_start ),
				'post_content' => '<!-- wp:w3pie/crossword /-->',
				'post_status'  => $s['crossword_auto_publish'] ? 'publish' : 'draft',
			);
			if ( $existing ) {
				$post['ID']          = $existing;
				$post['post_status'] = get_post_status( $existing );
				$id                  = wp_update_post( wp_slash( $post ), true );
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
	 * Question ids from the last few puzzles of a level.
	 *
	 * @param string $level   Level slug.
	 * @param int    $exclude Post id to skip.
	 * @return string[]
	 */
	private function recent_question_ids( $level, $exclude = 0 ) {
		$ids  = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'meta_key'         => self::META_LEVEL, // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'       => $level, // phpcs:ignore WordPress.DB.SlowDBQuery
				'post__not_in'     => $exclude ? array( (int) $exclude ) : array(),
				'orderby'          => 'date',
				'order'            => 'DESC',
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
				<?php if ( 'publish' !== get_post_status( $post_id ) ) : ?>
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
	 * Tools on the settings page.
	 */
	public function settings_tools() {
		$now      = $this->now();
		$week_key = Schedule::week_key( $now );
		$id       = $this->find_week( $week_key );
		$level    = Schedule::level_for( $now, $this->settings->get( 'crossword_levels' ) );
		?>
		<h2><?php esc_html_e( 'This week\'s crossword', 'w3pie-games' ); ?></h2>
		<p>
			<?php
			if ( $id ) {
				printf(
					/* translators: 1: week key, 2: post status */
					esc_html__( 'Week %1$s has a puzzle (%2$s).', 'w3pie-games' ),
					esc_html( $week_key ),
					esc_html( get_post_status( $id ) )
				);
				echo ' <a href="' . esc_url( get_edit_post_link( $id ) ) . '">' . esc_html__( 'Edit', 'w3pie-games' ) . '</a> | <a href="' . esc_url( get_preview_post_link( $id ) ) . '">' . esc_html__( 'Preview', 'w3pie-games' ) . '</a>';
			} else {
				printf(
					/* translators: 1: week key, 2: level */
					esc_html__( 'Week %1$s has no puzzle yet. It will be a %2$s puzzle.', 'w3pie-games' ),
					esc_html( $week_key ),
					esc_html( Question_Bank::level_label( $level ) )
				);
			}
			?>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:1em">
			<input type="hidden" name="action" value="w3pie_crossword_generate" />
			<?php wp_nonce_field( 'w3pie_crossword_generate' ); ?>
			<?php if ( ! $id ) : ?>
				<?php submit_button( __( 'Make this week\'s puzzle now', 'w3pie-games' ), 'secondary', 'submit', false ); ?>
			<?php elseif ( 'publish' !== get_post_status( $id ) ) : ?>
				<input type="hidden" name="new_grid" value="1" />
				<?php submit_button( __( 'Replace the draft with a new grid', 'w3pie-games' ), 'secondary', 'submit', false ); ?>
			<?php endif; ?>
		</form>
		<?php
	}

	/**
	 * Settings page button handler.
	 */
	public function handle_generate() {
		if ( ! current_user_can( Settings::CAPABILITY ) ) {
			wp_die( esc_html__( 'You can\'t do that.', 'w3pie-games' ), 403 );
		}
		check_admin_referer( 'w3pie_crossword_generate' );
		$result = $this->ensure_week( $this->now(), ! empty( $_POST['new_grid'] ) );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}
		wp_safe_redirect( get_edit_post_link( $result, 'raw' ) );
		exit;
	}

	/**
	 * Remind editors when this week's puzzle is waiting as a draft.
	 */
	public function draft_notice() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		$id = $this->find_week( Schedule::week_key( $this->now() ) );
		if ( ! $id || ! in_array( get_post_status( $id ), array( 'draft', 'pending' ), true ) ) {
			return;
		}
		printf(
			'<div class="notice notice-info"><p>%s <a href="%s">%s</a></p></div>',
			esc_html__( 'This week\'s W3PIE crossword is a draft waiting for review.', 'w3pie-games' ),
			esc_url( get_edit_post_link( $id ) ),
			esc_html__( 'Review it', 'w3pie-games' )
		);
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
