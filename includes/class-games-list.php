<?php
/**
 * Games page: one card for each W3PIE game, with its picture, what it is,
 * how often it changes and a button to play. For a "Games" page in the
 * site's menu.
 *
 * @package W3PIE_Games
 */

namespace W3PIE\Games;

use W3PIE\Games\Callsign\Callsign;
use W3PIE\Games\Crossword\Crossword;

defined( 'ABSPATH' ) || exit;

/**
 * Block and shortcode.
 */
class Games_List {

	/** @var Games_Preview */
	private $preview;

	/** @var Crossword */
	private $crossword;

	/** @var Callsign */
	private $callsign;

	/**
	 * @param Games_Preview $preview   Today's member and this week's puzzle.
	 * @param Crossword     $crossword Crossword module.
	 * @param Callsign      $callsign  Call sign module.
	 */
	public function __construct( Games_Preview $preview, Crossword $crossword, Callsign $callsign ) {
		$this->preview   = $preview;
		$this->crossword = $crossword;
		$this->callsign  = $callsign;
	}

	/**
	 * Register hooks.
	 */
	public function hooks() {
		add_action( 'init', array( $this, 'register_assets' ), 7 );
		add_action( 'init', array( $this, 'register_block' ), 20 );
		add_shortcode( 'w3pie_games_list', array( $this, 'shortcode' ) );
	}

	/**
	 * Front-end style.
	 */
	public function register_assets() {
		wp_register_style( 'w3pie-games-list', W3PIE_GAMES_URL . 'blocks/games-list/style.css', array( 'w3pie-games' ), W3PIE_GAMES_VERSION );
	}

	/**
	 * The block.
	 */
	public function register_block() {
		register_block_type( W3PIE_GAMES_DIR . 'blocks/games-list', array( 'render_callback' => array( $this, 'render_block' ) ) );
	}

	/**
	 * Block render callback.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public function render_block( $attributes ) {
		return $this->render( isset( $attributes['intro'] ) ? (string) $attributes['intro'] : '' );
	}

	/**
	 * [w3pie_games_list intro="Free games from the club."]
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'intro' => '' ), $atts, 'w3pie_games_list' );
		return $this->render( (string) $atts['intro'] );
	}

	/**
	 * Every game that is set up on the site, in order. A game whose page
	 * doesn't exist yet is left out.
	 *
	 * Each game: key, name, about, when (how often it changes), today (a
	 * line about the current round, or ''), image, url, play (button text),
	 * and optionally more_url and more (a second link, such as past puzzles).
	 * Add-ons and later games can add theirs with the w3pie_games_list filter.
	 *
	 * @param \DateTimeImmutable|null $now Current time; tests pass one.
	 * @return array[]
	 */
	public function games( ?\DateTimeImmutable $now = null ) {
		$data  = $this->preview->data( $now );
		$games = array();

		if ( $data['callsign'] ) {
			$d       = $data['callsign'];
			$games[] = array(
				'key'   => 'callsign',
				'name'  => __( 'Call Sign of the Day', 'w3pie-games' ),
				/* translators: %d: number of tries */
				'about' => sprintf( __( 'We show a club member\'s name, and you have %d tries to type their call sign. Each try colors the letters: green is right, yellow is in the call sign but somewhere else. When the day\'s game is done, practice with the rest of the club.', 'w3pie-games' ), (int) $d['guesses'] ),
				'when'  => __( 'A new member every day', 'w3pie-games' ),
				/* translators: %s: member's name */
				'today' => sprintf( __( 'Today: do you know the call sign of %s?', 'w3pie-games' ), $d['name'] ),
				'image' => W3PIE_GAMES_URL . 'assets/share/callsign.png',
				'url'   => $d['url'],
				'play'  => __( 'Play today\'s game', 'w3pie-games' ),
			);
		}

		if ( $data['crossword'] ) {
			$d       = $data['crossword'];
			$format  = get_option( 'date_format', 'F j, Y' );
			$more    = $this->archive_url();
			$games[] = array(
				'key'      => 'crossword',
				'name'     => __( 'Weekly Ham Exam Crossword', 'w3pie-games' ),
				'about'    => __( 'A crossword made from the amateur radio license exam questions. The level rotates each week between Technician, General and Extra, and every clue links to the question\'s explanation. Your letters are saved in your browser, and you can print a copy.', 'w3pie-games' ),
				'when'     => __( 'A new puzzle every Monday', 'w3pie-games' ),
				/* translators: 1: exam level, 2: date */
				'today'    => sprintf( __( 'This week: %1$s exam, week of %2$s', 'w3pie-games' ), $d['levelLabel'], wp_date( $format, strtotime( $d['weekStart'] . ' 12:00:00' ) ) ),
				'image'    => W3PIE_GAMES_URL . 'assets/share/crossword.png',
				'url'      => $d['url'],
				'play'     => __( 'Play this week\'s puzzle', 'w3pie-games' ),
				'more_url' => $more,
				'more'     => $more ? __( 'Past puzzles', 'w3pie-games' ) : '',
			);
		}

		$games = apply_filters( 'w3pie_games_list', $games, $now );
		return array_values(
			array_filter(
				is_array( $games ) ? $games : array(),
				function ( $g ) {
					return is_array( $g ) && ! empty( $g['name'] ) && ! empty( $g['url'] );
				}
			)
		);
	}

	/**
	 * Where past crosswords are listed: a published page with the archive
	 * block or shortcode, or else the crossword archive WordPress makes.
	 *
	 * @return string
	 */
	public function archive_url() {
		global $wpdb;
		if ( $wpdb ) {
			$like = array(
				'%' . $wpdb->esc_like( '<!-- wp:w3pie/crossword-archive' ) . '%',
				'%' . $wpdb->esc_like( '[w3pie_crossword_archive' ) . '%',
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- small lookup, once per page view.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_type FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('page', 'post') AND (post_content LIKE %s OR post_content LIKE %s) ORDER BY post_modified_gmt DESC LIMIT 20", $like ), ARRAY_A );
			$id   = Callsign::pick_page( is_array( $rows ) ? $rows : array() );
			if ( $id ) {
				return (string) get_permalink( $id );
			}
		}
		$link = get_post_type_archive_link( Crossword::POST_TYPE );
		return $link ? (string) $link : '';
	}

	/**
	 * The cards.
	 *
	 * @param string                  $intro Optional line above the cards.
	 * @param \DateTimeImmutable|null $now   Current time; tests pass one.
	 * @return string
	 */
	public function render( $intro = '', ?\DateTimeImmutable $now = null ) {
		$games = $this->games( $now );
		wp_enqueue_style( 'w3pie-games-list' );
		ob_start();
		?>
		<div class="w3pie-game w3pie-games-list">
			<?php if ( '' !== trim( $intro ) ) : ?>
				<p class="w3pie-games-list__intro"><?php echo esc_html( $intro ); ?></p>
			<?php endif; ?>
			<?php if ( ! $games ) : ?>
				<p class="w3pie-games-list__none"><?php esc_html_e( 'The games aren\'t set up yet. Check back soon.', 'w3pie-games' ); ?></p>
			<?php else : ?>
				<div class="w3pie-games-list__cards">
					<?php foreach ( $games as $g ) : ?>
						<article class="w3pie-games-list__card w3pie-games-list__card--<?php echo esc_attr( sanitize_html_class( isset( $g['key'] ) ? $g['key'] : 'game' ) ); ?>">
							<?php if ( ! empty( $g['image'] ) ) : ?>
								<a class="w3pie-games-list__art" href="<?php echo esc_url( $g['url'] ); ?>" tabindex="-1" aria-hidden="true">
									<img src="<?php echo esc_url( $g['image'] ); ?>" alt="" width="1200" height="630" loading="lazy" decoding="async" />
								</a>
							<?php endif; ?>
							<div class="w3pie-games-list__body">
								<h2 class="w3pie-games-list__name"><a href="<?php echo esc_url( $g['url'] ); ?>"><?php echo esc_html( $g['name'] ); ?></a></h2>
								<?php if ( ! empty( $g['when'] ) ) : ?>
									<p class="w3pie-games-list__when"><?php echo esc_html( $g['when'] ); ?></p>
								<?php endif; ?>
								<?php if ( ! empty( $g['about'] ) ) : ?>
									<p class="w3pie-games-list__about"><?php echo esc_html( $g['about'] ); ?></p>
								<?php endif; ?>
								<?php if ( ! empty( $g['today'] ) ) : ?>
									<p class="w3pie-games-list__today"><?php echo esc_html( $g['today'] ); ?></p>
								<?php endif; ?>
								<p class="w3pie-games-list__links">
									<a class="w3pie-games-list__play" href="<?php echo esc_url( $g['url'] ); ?>"><?php echo esc_html( ! empty( $g['play'] ) ? $g['play'] : __( 'Play', 'w3pie-games' ) ); ?></a>
									<?php if ( ! empty( $g['more_url'] ) && ! empty( $g['more'] ) ) : ?>
										<a class="w3pie-games-list__more" href="<?php echo esc_url( $g['more_url'] ); ?>"><?php echo esc_html( $g['more'] ); ?></a>
									<?php endif; ?>
								</p>
							</div>
						</article>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
