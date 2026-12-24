<?php
/**
 * Daily call sign game: shows a club member's name, players type the call sign.
 *
 * @package W3PIE_Games
 */

namespace W3PIE\Games\Callsign;

use W3PIE\Games\Plugin;
use W3PIE\Games\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Block, shortcode, the day's puzzle for the browser, and the admin tools.
 */
class Callsign {

	const REST_NAMESPACE = 'w3pie-games/v1';
	const REST_ROUTE     = '/callsign';
	const IMPORT_ACTION  = 'w3pie_callsign_import';
	const ROSTER_ACTION  = 'w3pie_callsign_roster';

	/** Admin menu item that opens the live game. */
	const MENU_SLUG = 'w3pie-callsign-live';

	/** Largest CSV file taken, in bytes. */
	const MAX_IMPORT_BYTES = 524288;

	/** @var Settings */
	private $settings;

	/**
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Register hooks.
	 */
	public function hooks() {
		add_action( 'init', array( $this, 'register_assets' ), 6 );
		add_action( 'init', array( $this, 'register_block' ), 20 );
		add_shortcode( 'w3pie_callsign', array( $this, 'shortcode' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest' ) );
		add_action( 'admin_post_' . self::IMPORT_ACTION, array( $this, 'handle_import' ) );
		add_action( 'admin_post_' . self::ROSTER_ACTION, array( $this, 'handle_roster' ) );
		add_action( 'save_post_page', array( $this, 'roster_saved' ), 20, 2 );
		add_action( 'w3pie_games_settings_after', array( $this, 'settings_tools' ), 20 );
		add_action( 'admin_notices', array( $this, 'import_notice' ) );
		add_action( 'admin_menu', array( $this, 'menu' ) );
	}

	/* ------------------------------------------------------------------ */
	/* "Callsign Wordle" menu item                                         */
	/* ------------------------------------------------------------------ */

	/**
	 * "Callsign Wordle" under W3PIE Games, right after Crosswords. It opens
	 * the published page that has the game on it.
	 */
	public function menu() {
		$hook = add_submenu_page(
			Plugin::MENU_SLUG,
			__( 'Callsign Wordle', 'w3pie-games' ),
			__( 'Callsign Wordle', 'w3pie-games' ),
			'edit_posts',
			self::MENU_SLUG,
			array( $this, 'render_live_help' ),
			1
		);
		if ( $hook ) {
			add_action( 'load-' . $hook, array( $this, 'go_to_live_game' ) );
		}
	}

	/**
	 * Clicking the menu item: go to the live game page when there is one.
	 */
	public function go_to_live_game() {
		$url = $this->live_url();
		if ( '' !== $url ) {
			wp_safe_redirect( $url );
			exit;
		}
	}

	/**
	 * Address of the live game, or '' when no published page has it.
	 *
	 * @return string
	 */
	public function live_url() {
		$id = $this->find_game_page_id();
		return $id ? (string) get_permalink( $id ) : '';
	}

	/**
	 * The published page (or post) that has the game: the block or the
	 * [w3pie_callsign] shortcode in its content. When more than one has it,
	 * a page wins over a post, then the one changed most recently.
	 *
	 * @return int Post id, or 0.
	 */
	public function find_game_page_id() {
		global $wpdb;
		$types = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment', 'w3pie_crossword' ) ) );
		if ( ! $types || ! $wpdb ) {
			return 0;
		}
		$in   = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
		$args = array_merge(
			$types,
			array(
				'%' . $wpdb->esc_like( '<!-- wp:w3pie/callsign' ) . '%',
				'%' . $wpdb->esc_like( '[w3pie_callsign' ) . '%',
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders built above.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_type FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($in) AND (post_content LIKE %s OR post_content LIKE %s) ORDER BY post_modified_gmt DESC LIMIT 20", $args ), ARRAY_A );
		return self::pick_page( is_array( $rows ) ? $rows : array() );
	}

	/**
	 * First page in a list of matches, or else the first match.
	 *
	 * @param array $rows Rows with ID and post_type, newest first.
	 * @return int
	 */
	public static function pick_page( array $rows ) {
		foreach ( $rows as $row ) {
			if ( isset( $row['post_type'] ) && 'page' === $row['post_type'] ) {
				return (int) $row['ID'];
			}
		}
		return $rows ? (int) $rows[0]['ID'] : 0;
	}

	/**
	 * Shown instead when no published page has the game yet.
	 */
	public function render_live_help() {
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Callsign Wordle', 'w3pie-games' ); ?></h1>
			<p><?php esc_html_e( 'No published page has the game on it yet. Once one does, this menu item opens that page.', 'w3pie-games' ); ?></p>
			<p><?php esc_html_e( 'To add it, edit a page and add the "W3PIE Call Sign of the Day" block, or type the shortcode [w3pie_callsign], then publish the page.', 'w3pie-games' ); ?></p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=page' ) ); ?>"><?php esc_html_e( 'Add a page', 'w3pie-games' ); ?></a>
				<a class="button" href="<?php echo esc_url( admin_url( Plugin::MENU_SLUG . '&page=' . Settings::PAGE_SLUG . '#w3pie-callsign' ) ); ?>"><?php esc_html_e( 'Game settings', 'w3pie-games' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Front-end assets.
	 */
	public function register_assets() {
		wp_register_style( 'w3pie-games-callsign', W3PIE_GAMES_URL . 'blocks/callsign/style.css', array( 'w3pie-games' ), W3PIE_GAMES_VERSION );
		wp_register_script( 'w3pie-games-callsign', W3PIE_GAMES_URL . 'blocks/callsign/view.js', array( 'w3pie-games-store' ), W3PIE_GAMES_VERSION, true );
	}

	/**
	 * The block.
	 */
	public function register_block() {
		register_block_type( W3PIE_GAMES_DIR . 'blocks/callsign', array( 'render_callback' => array( $this, 'render_block' ) ) );
	}

	/**
	 * GET /wp-json/w3pie-games/v1/callsign?date=Y-m-d
	 *
	 * Lets a page that a cache kept from an earlier day load today's puzzle.
	 * The date is part of the address, so a cached answer is still right for
	 * that day. A date after today gets today's puzzle, so nobody can look ahead.
	 */
	public function register_rest() {
		register_rest_route(
			self::REST_NAMESPACE,
			self::REST_ROUTE,
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'args'                => array(
					'date' => array(
						'type'     => 'string',
						'required' => false,
						'pattern'  => '^\d{4}-\d{2}-\d{2}$',
					),
				),
				'callback'            => array( $this, 'rest_puzzle' ),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			self::REST_ROUTE . '/practice',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'args'                => array(
					'date' => array(
						'type'     => 'string',
						'required' => false,
						'pattern'  => '^\d{4}-\d{2}-\d{2}$',
					),
				),
				'callback'            => array( $this, 'rest_practice' ),
			)
		);
	}

	/**
	 * Practice REST callback.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	public function rest_practice( $request ) {
		$date = $request->get_param( 'date' );
		return $this->practice_data( is_string( $date ) ? $date : '' );
	}

	/**
	 * Every member except the day's, for practice after the day's game.
	 * The day's member is left out so practice can't give away the day's
	 * answer. Call signs are scrambled the same light way as the day's.
	 *
	 * @param string                  $date Y-m-d, or '' for today.
	 * @param \DateTimeImmutable|null $now  Current time; tests pass one.
	 * @return array{date: string, members: array}
	 */
	public function practice_data( $date = '', ?\DateTimeImmutable $now = null ) {
		$date    = $this->puzzle_date( $date, $now );
		$members = $this->settings->get( 'callsign_members' );
		$today   = Daily::pick( $members, $date );
		$out     = array();
		foreach ( $members as $m ) {
			if ( $today && $m['call'] === $today['call'] ) {
				continue;
			}
			$out[] = array(
				'name'   => $m['name'],
				'code'   => Daily::encode( $m['call'], $date ),
				'length' => strlen( $m['call'] ),
			);
		}
		return array(
			'date'    => $date,
			'members' => $out,
		);
	}

	/**
	 * REST callback.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	public function rest_puzzle( $request ) {
		$date = $request->get_param( 'date' );
		$data = $this->client_data( is_string( $date ) ? $date : '' );
		return $data ? $data : array( 'empty' => true );
	}

	/**
	 * Current time in the site's time zone.
	 *
	 * @return \DateTimeImmutable
	 */
	protected function now() {
		return new \DateTimeImmutable( 'now', wp_timezone() );
	}

	/**
	 * The date to show: the asked-for day, but never after today and never a
	 * bad date.
	 *
	 * @param string                  $asked Y-m-d or ''.
	 * @param \DateTimeImmutable|null $now   Current time; tests pass one.
	 * @return string
	 */
	public function puzzle_date( $asked, ?\DateTimeImmutable $now = null ) {
		$today = ( $now ? $now : $this->now() )->format( 'Y-m-d' );
		if ( null === Daily::day_number( $asked ) || $asked > $today ) {
			return $today;
		}
		return $asked;
	}

	/**
	 * The day's puzzle for the browser, or null with no members.
	 *
	 * @param string                  $date Y-m-d, or '' for today.
	 * @param \DateTimeImmutable|null $now  Current time; tests pass one.
	 * @return array|null
	 */
	public function client_data( $date = '', ?\DateTimeImmutable $now = null ) {
		$now    = $now ? $now : $this->now();
		$date   = $this->puzzle_date( $date, $now );
		$member = Daily::pick( $this->settings->get( 'callsign_members' ), $date );
		if ( ! $member ) {
			return null;
		}
		return array(
			'date'       => $date,
			'day'        => Daily::day_number( $date ),
			'name'       => $member['name'],
			'code'       => Daily::encode( $member['call'], $date ),
			'length'     => strlen( $member['call'] ),
			'guesses'    => (int) $this->settings->get( 'callsign_guesses' ),
			'timezone'   => wp_timezone_string(),
			'offset'     => $now->getOffset(),
			'rest'       => rest_url( self::REST_NAMESPACE . self::REST_ROUTE ),
			'practice'   => count( $this->settings->get( 'callsign_members' ) ) - 1,
			'storageKey' => 'callsign:' . $date,
			'shareLink'  => (bool) $this->settings->get( 'callsign_share_link' ),
		);
	}

	/**
	 * Block render callback.
	 *
	 * @return string
	 */
	public function render_block() {
		return $this->render();
	}

	/**
	 * [w3pie_callsign]
	 *
	 * @return string
	 */
	public function shortcode() {
		return $this->render();
	}

	/**
	 * Game markup. The board and keyboard are drawn by view.js.
	 *
	 * @param \DateTimeImmutable|null $now Current time; tests pass one.
	 * @return string
	 */
	public function render( ?\DateTimeImmutable $now = null ) {
		$data = $this->client_data( '', $now );
		if ( ! $data ) {
			return '<div class="w3pie-game w3pie-callsign w3pie-callsign--empty"><p>' . esc_html__( 'The call sign game isn\'t ready yet. Check back soon.', 'w3pie-games' ) . '</p></div>';
		}

		wp_enqueue_style( 'w3pie-games-callsign' );
		wp_enqueue_script( 'w3pie-games-callsign' );

		ob_start();
		?>
		<div class="w3pie-game w3pie-callsign" style="--w3pie-len:<?php echo (int) $data['length']; ?>;--w3pie-rows:<?php echo (int) $data['guesses']; ?>" data-w3pie-callsign="<?php echo esc_attr( wp_json_encode( $data ) ); ?>">
			<div class="w3pie-callsign__header">
				<span class="w3pie-badge w3pie-callsign__badge"><?php esc_html_e( 'Call sign of the day', 'w3pie-games' ); ?></span>
				<span class="w3pie-callsign__date"><?php echo esc_html( wp_date( get_option( 'date_format', 'F j, Y' ), strtotime( $data['date'] . ' 12:00:00' ) ) ); ?></span>
			</div>
			<p class="w3pie-callsign__prompt">
				<span class="w3pie-callsign__ask"><?php esc_html_e( 'What is the call sign of', 'w3pie-games' ); ?></span>
				<strong class="w3pie-callsign__name"><?php echo esc_html( $data['name'] ); ?></strong><span class="w3pie-callsign__mark">?</span>
			</p>
			<p class="w3pie-callsign__hint">
				<?php
				/* translators: 1: number of characters, 2: number of tries */
				echo esc_html( sprintf( __( '%1$d letters and digits. You have %2$d tries.', 'w3pie-games' ), $data['length'], $data['guesses'] ) );
				?>
			</p>
			<div class="w3pie-callsign__board" role="group" aria-label="<?php esc_attr_e( 'Guesses', 'w3pie-games' ); ?>"></div>
			<p class="w3pie-callsign__status" role="status" aria-live="polite"></p>
			<div class="w3pie-callsign__result" hidden>
				<p class="w3pie-callsign__answer"></p>
				<p class="w3pie-callsign__stats"></p>
				<p class="w3pie-callsign__next"></p>
				<div class="w3pie-callsign__buttons">
					<button type="button" class="w3pie-button" data-action="share"><?php esc_html_e( 'Copy my result', 'w3pie-games' ); ?></button>
					<?php if ( $data['practice'] > 0 ) : ?>
						<button type="button" class="w3pie-button w3pie-button--primary" data-action="practice"><?php esc_html_e( 'Practice', 'w3pie-games' ); ?></button>
					<?php endif; ?>
				</div>
			</div>
			<div class="w3pie-callsign__practice" hidden>
				<p class="w3pie-callsign__tally"></p>
				<div class="w3pie-callsign__buttons">
					<button type="button" class="w3pie-button" data-action="skip"><?php esc_html_e( 'Skip', 'w3pie-games' ); ?></button>
					<button type="button" class="w3pie-button w3pie-button--primary" data-action="next" hidden><?php esc_html_e( 'Next member', 'w3pie-games' ); ?></button>
					<button type="button" class="w3pie-button w3pie-button--quiet" data-action="back"><?php esc_html_e( 'Back to today\'s game', 'w3pie-games' ); ?></button>
				</div>
			</div>
			<div class="w3pie-callsign__keyboard" aria-label="<?php esc_attr_e( 'Keyboard', 'w3pie-games' ); ?>"></div>
			<noscript><p><?php esc_html_e( 'This game needs JavaScript turned on.', 'w3pie-games' ); ?></p></noscript>
		</div>
		<?php
		return ob_get_clean();
	}

	/* ------------------------------------------------------------------ */
	/* Admin                                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * Settings page tools: the coming days and the CSV import.
	 */
	public function settings_tools() {
		$members = $this->settings->get( 'callsign_members' );
		$now     = $this->now();
		$format  = get_option( 'date_format', 'F j, Y' );
		?>
		<h2><?php esc_html_e( 'Call sign game: coming days', 'w3pie-games' ); ?></h2>
		<?php if ( ! $members ) : ?>
			<p><?php esc_html_e( 'Add members above or import a CSV file below, and the game starts the same day.', 'w3pie-games' ); ?></p>
		<?php else : ?>
			<table class="widefat striped" style="max-width:40em">
				<thead><tr><th><?php esc_html_e( 'Day', 'w3pie-games' ); ?></th><th><?php esc_html_e( 'Name', 'w3pie-games' ); ?></th><th><?php esc_html_e( 'Call sign', 'w3pie-games' ); ?></th></tr></thead>
				<tbody>
					<?php
					for ( $i = 0; $i < 7; $i++ ) :
						$day = $now->modify( '+' . $i . ' days' );
						$m   = Daily::pick( $members, $day->format( 'Y-m-d' ) );
						?>
						<tr>
							<td>
								<?php
								echo esc_html( wp_date( $format, strtotime( $day->format( 'Y-m-d' ) . ' 12:00:00' ) ) );
								if ( 0 === $i ) {
									echo ' <em>' . esc_html__( '(today)', 'w3pie-games' ) . '</em>';
								}
								?>
							</td>
							<td><?php echo esc_html( $m['name'] ); ?></td>
							<td><code><?php echo esc_html( $m['call'] ); ?></code></td>
						</tr>
					<?php endfor; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Call sign game: read the roster page', 'w3pie-games' ); ?></h2>
		<?php if ( $this->settings->get( 'callsign_roster_page' ) ) : ?>
			<p class="description"><?php esc_html_e( 'Replaces the members list with the names and call signs in the roster page\'s table. If no table is found, the list stays as it is.', 'w3pie-games' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ROSTER_ACTION ); ?>" />
				<?php wp_nonce_field( self::ROSTER_ACTION ); ?>
				<?php submit_button( __( 'Read the roster page now', 'w3pie-games' ), 'secondary', 'submit', false ); ?>
			</form>
		<?php else : ?>
			<p><?php esc_html_e( 'Pick the roster page in the settings above to read members from its table.', 'w3pie-games' ); ?></p>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Call sign game: import members from a CSV file', 'w3pie-games' ); ?></h2>
		<p class="description"><?php esc_html_e( 'A spreadsheet saved as CSV, with a name column and a call sign column in any order. Other columns are ignored, and so is a header row.', 'w3pie-games' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::IMPORT_ACTION ); ?>" />
			<?php wp_nonce_field( self::IMPORT_ACTION ); ?>
			<p><input type="file" name="w3pie_callsign_csv" accept=".csv,.txt,text/csv,text/plain" required /></p>
			<p>
				<label><input type="radio" name="mode" value="add" checked /> <?php esc_html_e( 'Add to the list (a member with the same call sign is updated)', 'w3pie-games' ); ?></label><br />
				<label><input type="radio" name="mode" value="replace" /> <?php esc_html_e( 'Replace the whole list', 'w3pie-games' ); ?></label>
			</p>
			<?php submit_button( __( 'Import members', 'w3pie-games' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php
	}

	/**
	 * Apply an import to the stored settings. Used by tests.
	 *
	 * @param string $text CSV text.
	 * @param string $mode "add" or "replace".
	 * @return array{added: int, skipped: int, total: int}
	 */
	public function import_text( $text, $mode ) {
		return $this->save_members( Roster::parse( $text ), $mode );
	}

	/**
	 * Read the members from the roster page's tables and replace the list.
	 * Nothing changes when no members are found, so a page edit that loses
	 * the table never empties the game.
	 *
	 * @param int $page_id Page id, or 0 for the one in the settings.
	 * @return array{added: int, skipped: int, total: int}|null Null when the page has no members to read.
	 */
	public function sync_roster( $page_id = 0 ) {
		$page_id = $page_id ? (int) $page_id : (int) $this->settings->get( 'callsign_roster_page' );
		$post    = $page_id ? get_post( $page_id ) : null;
		if ( ! $post ) {
			return null;
		}
		$parsed = Roster::parse_tables( $post->post_content );
		if ( ! $parsed['members'] ) {
			return null;
		}
		return $this->save_members( $parsed, 'replace' );
	}

	/**
	 * When the roster page is saved, read it again if the setting says so.
	 *
	 * @param int      $post_id Page id.
	 * @param \WP_Post $post    Page.
	 */
	public function roster_saved( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! $this->settings->get( 'callsign_roster_sync' ) || (int) $post_id !== (int) $this->settings->get( 'callsign_roster_page' ) ) {
			return;
		}
		if ( 'publish' !== $post->post_status && 'private' !== $post->post_status ) {
			return;
		}
		$this->sync_roster( $post_id );
	}

	/**
	 * Store a new member list.
	 *
	 * @param array  $parsed Result of Roster::parse() or parse_tables().
	 * @param string $mode   "add" or "replace".
	 * @return array{added: int, skipped: int, total: int}
	 */
	private function save_members( array $parsed, $mode ) {
		$current = $this->settings->get( 'callsign_members' );
		$members = 'replace' === $mode ? $parsed['members'] : Roster::merge( $current, $parsed['members'] );
		// Start from every current setting, so saving here never blanks one.
		$saved                     = $this->settings->all();
		$saved['callsign_members'] = $members;
		update_option( Settings::OPTION, $saved );
		return array(
			'added'   => count( $parsed['members'] ),
			'skipped' => count( $parsed['skipped'] ),
			'total'   => count( $members ),
		);
	}

	/**
	 * admin-post handler for "Read the roster page now".
	 */
	public function handle_roster() {
		if ( ! current_user_can( Settings::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'w3pie-games' ), 403 );
		}
		check_admin_referer( self::ROSTER_ACTION );
		$back   = admin_url( Plugin::MENU_SLUG . '&page=' . Settings::PAGE_SLUG );
		$result = $this->sync_roster();
		$flag   = $result ? $result['added'] . '-' . $result['skipped'] . '-' . $result['total'] : 'roster-empty';
		wp_safe_redirect( add_query_arg( 'w3pie_callsign_import', $flag, $back ) . '#w3pie-callsign' );
		exit;
	}

	/**
	 * admin-post handler for the CSV import.
	 */
	public function handle_import() {
		if ( ! current_user_can( Settings::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'w3pie-games' ), 403 );
		}
		check_admin_referer( self::IMPORT_ACTION );

		$back = admin_url( Plugin::MENU_SLUG . '&page=' . Settings::PAGE_SLUG );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- checked below, read as a file.
		$file = isset( $_FILES['w3pie_callsign_csv'] ) ? $_FILES['w3pie_callsign_csv'] : null;
		if ( ! $file || ! empty( $file['error'] ) || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) || $file['size'] > self::MAX_IMPORT_BYTES ) {
			wp_safe_redirect( add_query_arg( 'w3pie_callsign_import', 'failed', $back ) );
			exit;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local upload.
		$text = (string) file_get_contents( $file['tmp_name'] );
		if ( function_exists( 'mb_check_encoding' ) && ! mb_check_encoding( $text, 'UTF-8' ) && function_exists( 'mb_convert_encoding' ) ) {
			$text = mb_convert_encoding( $text, 'UTF-8', 'Windows-1252' ); // Older Excel exports.
		}
		$mode   = isset( $_POST['mode'] ) && 'replace' === $_POST['mode'] ? 'replace' : 'add'; // phpcs:ignore WordPress.Security.NonceVerification -- checked above.
		$result = $this->import_text( $text, $mode );
		$url    = add_query_arg( 'w3pie_callsign_import', $result['added'] . '-' . $result['skipped'] . '-' . $result['total'], $back );
		wp_safe_redirect( $url . '#w3pie-callsign' );
		exit;
	}

	/**
	 * Notice after an import.
	 */
	public function import_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification -- display only.
		$raw = isset( $_GET['w3pie_callsign_import'] ) ? sanitize_text_field( wp_unslash( $_GET['w3pie_callsign_import'] ) ) : '';
		if ( '' === $raw || ! current_user_can( Settings::CAPABILITY ) ) {
			return;
		}
		if ( 'roster-empty' === $raw ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'No members were found on the roster page, so the list was not changed. Pick the roster page in the settings and make sure it has a table with a "Call" column and a "Name" column.', 'w3pie-games' ) . '</p></div>';
			return;
		}
		if ( 'failed' === $raw || ! preg_match( '/^(\d+)-(\d+)-(\d+)$/', $raw, $m ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'The CSV file could not be read. Choose a .csv file under 512 KB and try again.', 'w3pie-games' ) . '</p></div>';
			return;
		}
		$text = sprintf(
			/* translators: 1: members read, 2: lines left out, 3: members in the game */
			__( 'Read %1$d members and left out %2$d lines without a name or call sign. The game now has %3$d members.', 'w3pie-games' ),
			(int) $m[1],
			(int) $m[2],
			(int) $m[3]
		);
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
	}
}
