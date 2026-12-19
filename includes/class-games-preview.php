<?php
/**
 * Games preview: cards for today's call sign game and this week's
 * crossword, for the home page or a sidebar. Each card links to its game's
 * page; the cards show the visitor's saved progress but can't be played.
 *
 * @package W3PIE_Games
 */

namespace W3PIE\Games;

use W3PIE\Games\Callsign\Callsign;
use W3PIE\Games\Crossword\Crossword;

defined( 'ABSPATH' ) || exit;

/**
 * Block, shortcode and sidebar widget.
 */
class Games_Preview {

	/** @var Crossword */
	private $crossword;

	/** @var Callsign */
	private $callsign;

	/**
	 * @param Crossword $crossword Crossword module.
	 * @param Callsign  $callsign  Call sign module.
	 */
	public function __construct( Crossword $crossword, Callsign $callsign ) {
		$this->crossword = $crossword;
		$this->callsign  = $callsign;
	}

	/**
	 * Register hooks.
	 */
	public function hooks() {
		add_action( 'init', array( $this, 'register_assets' ), 7 );
		add_action( 'init', array( $this, 'register_block' ), 20 );
		add_shortcode( 'w3pie_games', array( $this, 'shortcode' ) );
		add_action( 'widgets_init', array( $this, 'register_widget' ) );
	}

	/**
	 * Front-end assets. The script uses the call sign game's helpers.
	 */
	public function register_assets() {
		wp_register_style( 'w3pie-games-preview', W3PIE_GAMES_URL . 'blocks/games-preview/style.css', array( 'w3pie-games' ), W3PIE_GAMES_VERSION );
		wp_register_script( 'w3pie-games-preview', W3PIE_GAMES_URL . 'blocks/games-preview/view.js', array( 'w3pie-games-store', 'w3pie-games-callsign' ), W3PIE_GAMES_VERSION, true );
	}

	/**
	 * The block.
	 */
	public function register_block() {
		register_block_type( W3PIE_GAMES_DIR . 'blocks/games-preview', array( 'render_callback' => array( $this, 'render_block' ) ) );
	}

	/**
	 * The classic sidebar widget, for themes whose sidebars don't take blocks.
	 */
	public function register_widget() {
		if ( class_exists( 'WP_Widget' ) ) {
			require_once W3PIE_GAMES_DIR . 'includes/class-games-preview-widget.php';
			register_widget( 'W3PIE\\Games\\Games_Preview_Widget' );
		}
	}

	/**
	 * Block render callback.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public function render_block( $attributes ) {
		return $this->render( isset( $attributes['title'] ) ? (string) $attributes['title'] : '' );
	}

	/**
	 * [w3pie_games title="Play our games"]
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'title' => '' ), $atts, 'w3pie_games' );
		return $this->render( (string) $atts['title'] );
	}

	/**
	 * What the cards need: links, today's member (scrambled call sign, as on
	 * the game page), this week's puzzle and the browser storage keys that
	 * hold the visitor's progress. Never an answer in plain text.
	 *
	 * @param \DateTimeImmutable|null $now Current time; tests pass one.
	 * @return array{callsign: array|null, crossword: array|null}
	 */
	public function data( ?\DateTimeImmutable $now = null ) {
		$out = array(
			'callsign'  => null,
			'crossword' => null,
		);

		$url = $this->callsign->live_url();
		$day = $url ? $this->callsign->client_data( '', $now ) : null;
		if ( $day ) {
			$day['url']       = $url;
			$out['callsign'] = $day;
		}

		$id     = $this->crossword->latest_published_id();
		$puzzle = $id ? $this->crossword->get_puzzle( $id ) : null;
		if ( $puzzle && ! empty( $puzzle['entries'] ) ) {
			$out['crossword'] = array(
				'url'        => (string) get_permalink( $id ),
				'title'      => (string) get_the_title( $id ),
				'level'      => (string) $puzzle['level'],
				'levelLabel' => (string) $puzzle['levelLabel'],
				'weekStart'  => (string) $puzzle['weekStart'],
				'clues'      => count( $puzzle['entries'] ),
				'cells'      => self::letter_cells( $puzzle ),
				'rows'       => (int) $puzzle['rows'],
				'cols'       => (int) $puzzle['cols'],
				'shape'      => self::shape( $puzzle ),
				'storageKey' => 'crossword:' . (int) $id . ':' . $puzzle['key'],
			);
		}
		return $out;
	}

	/**
	 * Number of letter squares in a puzzle (crossing squares counted once).
	 *
	 * @param array $puzzle Stored puzzle.
	 * @return int
	 */
	public static function letter_cells( array $puzzle ) {
		$seen = array();
		foreach ( $puzzle['entries'] as $e ) {
			for ( $i = 0; $i < (int) $e['length']; $i++ ) {
				$r                        = (int) $e['row'] + ( 'down' === $e['direction'] ? $i : 0 );
				$c                        = (int) $e['col'] + ( 'across' === $e['direction'] ? $i : 0 );
				$seen[ $r . ':' . $c ] = true;
			}
		}
		return count( $seen );
	}

	/**
	 * Where the letter squares are, row by row: "1" for a letter square, "0"
	 * for an empty one. Only the shape, never the answers.
	 *
	 * @param array $puzzle Stored puzzle.
	 * @return string
	 */
	public static function shape( array $puzzle ) {
		$rows  = (int) $puzzle['rows'];
		$cols  = (int) $puzzle['cols'];
		$shape = str_repeat( '0', max( 0, $rows * $cols ) );
		foreach ( $puzzle['entries'] as $e ) {
			for ( $i = 0; $i < (int) $e['length']; $i++ ) {
				$r = (int) $e['row'] + ( 'down' === $e['direction'] ? $i : 0 );
				$c = (int) $e['col'] + ( 'across' === $e['direction'] ? $i : 0 );
				if ( $r < $rows && $c < $cols ) {
					$shape[ $r * $cols + $c ] = '1';
				}
			}
		}
		return $shape;
	}

	/**
	 * The cards.
	 *
	 * @param string                  $title Optional heading.
	 * @param \DateTimeImmutable|null $now   Current time; tests pass one.
	 * @return string
	 */
	public function render( $title = '', ?\DateTimeImmutable $now = null ) {
		$data = $this->data( $now );
		if ( ! $data['callsign'] && ! $data['crossword'] ) {
			return '';
		}
		wp_enqueue_style( 'w3pie-games-preview' );
		wp_enqueue_script( 'w3pie-games-preview' );
		$format = get_option( 'date_format', 'F j, Y' );

		ob_start();
		?>
		<div class="w3pie-game w3pie-preview" data-w3pie-preview="<?php echo esc_attr( wp_json_encode( $data ) ); ?>">
			<?php if ( '' !== trim( $title ) ) : ?>
				<p class="w3pie-preview__heading"><?php echo esc_html( $title ); ?></p>
			<?php endif; ?>
			<div class="w3pie-preview__cards">
				<?php if ( $data['callsign'] ) : $d = $data['callsign']; ?>
					<a class="w3pie-preview__card w3pie-preview__card--callsign" href="<?php echo esc_url( $d['url'] ); ?>">
						<span class="w3pie-preview__kicker"><?php esc_html_e( 'Call Sign of the Day', 'w3pie-games' ); ?></span>
						<span class="w3pie-preview__title">
							<?php esc_html_e( 'Do you know the call sign of', 'w3pie-games' ); ?>
							<strong class="w3pie-preview__who"><span class="w3pie-preview__name"><?php echo esc_html( $d['name'] ); ?></span>?</strong>
						</span>
						<span class="w3pie-preview__art" aria-hidden="true">
							<?php for ( $r = 0; $r < (int) $d['guesses']; $r++ ) : ?>
								<span class="w3pie-preview__row">
									<?php for ( $i = 0; $i < (int) $d['length']; $i++ ) : ?>
										<span class="w3pie-preview__tile"></span>
									<?php endfor; ?>
								</span>
							<?php endfor; ?>
						</span>
						<span class="w3pie-preview__status">
							<?php
							/* translators: %d: number of tries */
							echo esc_html( sprintf( __( '%d tries to name a club member\'s call sign. A new member every day.', 'w3pie-games' ), (int) $d['guesses'] ) );
							?>
						</span>
						<span class="w3pie-preview__cta"><?php esc_html_e( 'Play today\'s game', 'w3pie-games' ); ?></span>
					</a>
				<?php endif; ?>
				<?php if ( $data['crossword'] ) : $d = $data['crossword']; ?>
					<a class="w3pie-preview__card w3pie-preview__card--crossword" href="<?php echo esc_url( $d['url'] ); ?>">
						<span class="w3pie-preview__kicker"><?php esc_html_e( 'Weekly Crossword', 'w3pie-games' ); ?></span>
						<span class="w3pie-preview__title">
							<span class="w3pie-badge w3pie-badge--<?php echo esc_attr( sanitize_html_class( $d['level'] ) ); ?>"><?php echo esc_html( $d['levelLabel'] ); ?></span>
							<?php
							/* translators: %s: date */
							echo esc_html( sprintf( __( 'Week of %s', 'w3pie-games' ), wp_date( $format, strtotime( $d['weekStart'] . ' 12:00:00' ) ) ) );
							?>
						</span>
						<span class="w3pie-preview__art w3pie-preview__art--grid" aria-hidden="true">
							<span class="w3pie-preview__grid" style="--w3pie-pv-cols:<?php echo (int) $d['cols']; ?>;--w3pie-pv-rows:<?php echo (int) $d['rows']; ?>">
								<?php
								$len = strlen( $d['shape'] );
								for ( $i = 0; $i < $len; $i++ ) {
									echo '1' === $d['shape'][ $i ]
										? '<span class="w3pie-preview__sq" data-i="' . (int) $i . '"></span>'
										: '<span class="w3pie-preview__sq w3pie-preview__sq--empty"></span>';
								}
								?>
							</span>
							<span class="w3pie-preview__bar"><span class="w3pie-preview__fill"></span></span>
						</span>
						<span class="w3pie-preview__status">
							<?php
							/* translators: 1: number of clues, 2: exam level */
							echo esc_html( sprintf( __( '%1$d clues from the %2$s exam questions. A new puzzle every Monday.', 'w3pie-games' ), $d['clues'], $d['levelLabel'] ) );
							?>
						</span>
						<span class="w3pie-preview__cta"><?php esc_html_e( 'Play this week\'s puzzle', 'w3pie-games' ); ?></span>
					</a>
				<?php endif; ?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}
}
