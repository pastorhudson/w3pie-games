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

	/** Query argument that asks for the page made to sit in a frame on another site. */
	const EMBED_ARG = 'w3pie-games-embed';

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
		add_action( 'template_redirect', array( $this, 'maybe_embed' ), 0 );
		add_action( 'w3pie_games_settings_after', array( $this, 'settings_embed' ) );
	}

	/**
	 * Front-end assets. The script uses the call sign game's helpers.
	 */
	public function register_assets() {
		wp_register_style( 'w3pie-games-preview', W3PIE_GAMES_URL . 'blocks/games-preview/style.css', array( 'w3pie-games' ), W3PIE_GAMES_VERSION );
		wp_register_script( 'w3pie-games-preview', W3PIE_GAMES_URL . 'blocks/games-preview/view.js', array( 'w3pie-games-store', 'w3pie-games-callsign' ), W3PIE_GAMES_VERSION, true );
		wp_register_script( 'w3pie-games-embed-frame', W3PIE_GAMES_URL . 'assets/js/embed-frame.js', array(), W3PIE_GAMES_VERSION, true );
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
	 * @param string                  $title   Optional heading.
	 * @param \DateTimeImmutable|null $now     Current time; tests pass one.
	 * @param bool                    $new_tab Open the games in a new tab (the embed on other sites).
	 * @param string[]                $games   Which cards: "callsign", "crossword" or both.
	 * @param string                  $credit  Who made the games, shown on each card (the embed on other sites).
	 * @return string
	 */
	public function render( $title = '', ?\DateTimeImmutable $now = null, $new_tab = false, array $games = array( 'callsign', 'crossword' ), $credit = '' ) {
		$data = $this->data( $now );
		foreach ( array( 'callsign', 'crossword' ) as $game ) {
			if ( ! in_array( $game, $games, true ) ) {
				$data[ $game ] = null;
			}
		}
		if ( ! $data['callsign'] && ! $data['crossword'] ) {
			return '';
		}
		wp_enqueue_style( 'w3pie-games-preview' );
		wp_enqueue_script( 'w3pie-games-preview' );
		$format = get_option( 'date_format', 'F j, Y' );

		ob_start();
		?>
		<div class="w3pie-game w3pie-preview<?php echo ( $data['callsign'] && $data['crossword'] ) ? '' : ' w3pie-preview--one'; ?>" data-w3pie-preview="<?php echo esc_attr( wp_json_encode( $data ) ); ?>">
			<?php if ( '' !== trim( $title ) ) : ?>
				<p class="w3pie-preview__heading"><?php echo esc_html( $title ); ?></p>
			<?php endif; ?>
			<div class="w3pie-preview__cards">
				<?php if ( $data['callsign'] ) : $d = $data['callsign']; ?>
					<a class="w3pie-preview__card w3pie-preview__card--callsign" href="<?php echo esc_url( $d['url'] ); ?>" <?php echo $new_tab ? 'target="_blank" rel="noopener"' : ''; ?>>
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
						<?php if ( '' !== $credit ) : ?>
							<span class="w3pie-preview__credit"><img src="<?php echo esc_url( W3PIE_GAMES_URL . 'assets/icon/icon-128x128.png' ); ?>" alt="" width="22" height="22" /><?php echo esc_html( $credit ); ?></span>
						<?php endif; ?>
					</a>
				<?php endif; ?>
				<?php if ( $data['crossword'] ) : $d = $data['crossword']; ?>
					<a class="w3pie-preview__card w3pie-preview__card--crossword" href="<?php echo esc_url( $d['url'] ); ?>" <?php echo $new_tab ? 'target="_blank" rel="noopener"' : ''; ?>>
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
						<?php if ( '' !== $credit ) : ?>
							<span class="w3pie-preview__credit"><img src="<?php echo esc_url( W3PIE_GAMES_URL . 'assets/icon/icon-128x128.png' ); ?>" alt="" width="22" height="22" /><?php echo esc_html( $credit ); ?></span>
						<?php endif; ?>
					</a>
				<?php endif; ?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/* ------------------------------------------------------------------ */
	/* Embed on other websites                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Address of the page that holds the cards for a frame on another site.
	 *
	 * @return string
	 */
	public function embed_url() {
		return add_query_arg( self::EMBED_ARG, '1', home_url( '/' ) );
	}

	/**
	 * Who made the games, for the embed: "A game from W3PIE · Uniontown
	 * Amateur Radio Club", from the club name and call sign in Settings.
	 *
	 * @return string
	 */
	public function credit() {
		$settings = new Settings();
		$call     = trim( (string) $settings->get( 'print_call_sign' ) );
		$club     = trim( (string) $settings->get( 'print_club_name' ) );
		/* translators: %s: club call sign */
		$text = sprintf( __( 'A game from %s', 'w3pie-games' ), '' !== $call ? $call : get_bloginfo( 'name' ) );
		return '' !== $club ? $text . ' · ' . $club : $text;
	}

	/**
	 * The code to paste into another website: a frame with this week's
	 * crossword card, and a small script that sets the frame's height to fit it.
	 *
	 * @return string
	 */
	public function embed_snippet() {
		$src    = $this->embed_url();
		$script = W3PIE_GAMES_URL . 'assets/js/embed.js';
		return '<iframe src="' . esc_url( $src ) . '" title="' . esc_attr__( 'W3PIE Games', 'w3pie-games' ) . '" data-w3pie-games loading="lazy" style="display:block;width:100%;max-width:460px;height:560px;border:0;"></iframe>' . "\n"
			. '<script src="' . esc_url( $script ) . '" async></script>';
	}

	/**
	 * template_redirect: serve the frame page when asked for it.
	 */
	public function maybe_embed() {
		if ( ! isset( $_GET[ self::EMBED_ARG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$title = isset( $_GET['title'] ) ? sanitize_text_field( wp_unslash( $_GET['title'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		// LiteSpeed Cache may still cache the page, but shouldn't rewrite its scripts.
		if ( ! defined( 'LITESPEED_NO_OPTM' ) ) {
			define( 'LITESPEED_NO_OPTM', true );
		}
		if ( ! headers_sent() ) {
			header_remove( 'X-Frame-Options' );
			header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset', 'UTF-8' ) );
			// Any website may show this page in a frame. It holds nothing private.
			header( 'Content-Security-Policy: frame-ancestors *' );
			header( 'X-Robots-Tag: noindex' );
		}
		echo $this->embed_page( substr( $title, 0, 80 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * The frame page: this week's crossword card on a clear background, with
	 * no theme around it. The card opens the puzzle on this site in a new tab.
	 *
	 * @param string                  $title Optional heading.
	 * @param \DateTimeImmutable|null $now   Current time; tests pass one.
	 * @return string
	 */
	public function embed_page( $title = '', ?\DateTimeImmutable $now = null ) {
		$cards = $this->render( $title, $now, true, array( 'crossword' ), $this->credit() );
		if ( '' === $cards ) {
			$cards = '<p class="w3pie-embed__empty"><a href="' . esc_url( home_url( '/' ) ) . '" target="_blank" rel="noopener">' . esc_html( get_bloginfo( 'name' ) ) . '</a></p>';
		}
		wp_enqueue_script( 'w3pie-games-embed-frame' );
		ob_start();
		?>
<!doctype html>
<html <?php echo function_exists( 'get_language_attributes' ) ? get_language_attributes() : 'lang="en"'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
<head>
<meta charset="<?php echo esc_attr( get_option( 'blog_charset', 'UTF-8' ) ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?php esc_html_e( 'W3PIE Games', 'w3pie-games' ); ?></title>
<?php wp_print_styles( array( 'w3pie-games-preview' ) ); ?>
<style>
html, body { margin: 0; padding: 0; background: transparent; }
body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; color: #1d2327; }
.w3pie-embed { padding: 4px 4px 8px; }
.w3pie-embed .w3pie-preview { margin: 0; }
</style>
</head>
<body>
<div class="w3pie-embed"><?php echo $cards; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
<?php wp_print_scripts( array( 'w3pie-games-preview', 'w3pie-games-embed-frame' ) ); ?>
</body>
</html>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Settings page: the code to put the games on another website.
	 */
	public function settings_embed() {
		?>
		<h2 id="w3pie-embed"><?php esc_html_e( 'Put the crossword on another website', 'w3pie-games' ); ?></h2>
		<p><?php esc_html_e( 'Paste this code into any web page to show a preview of this week\'s crossword there. Clicking it opens the puzzle on this site in a new tab. It moves to the new puzzle each week by itself.', 'w3pie-games' ); ?></p>
		<p><textarea class="large-text code" rows="4" readonly onclick="this.select()" id="w3pie-embed-code"><?php echo esc_textarea( $this->embed_snippet() ); ?></textarea></p>
		<p class="description">
			<?php esc_html_e( 'The script sets the frame\'s height to fit the preview; without it the frame stays 560px tall. Add &title=Your heading to the frame\'s address for a heading above it.', 'w3pie-games' ); ?>
			<?php esc_html_e( 'Browsers keep a site\'s saved games apart from frames on other sites, so the preview there invites people to play but usually doesn\'t show their progress.', 'w3pie-games' ); ?>
		</p>
		<p><a class="button" href="<?php echo esc_url( $this->embed_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See what the frame shows', 'w3pie-games' ); ?></a></p>
		<?php
	}
}
