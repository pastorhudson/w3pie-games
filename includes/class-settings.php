<?php
/**
 * Plugin settings, stored in one option.
 *
 * @package W3PIE_Games
 */

namespace W3PIE\Games;

use W3PIE\Games\Callsign\Roster;

defined( 'ABSPATH' ) || exit;

/**
 * Reads, cleans and shows the settings.
 */
class Settings {

	const OPTION     = 'w3pie_games_settings';
	const PAGE_SLUG  = 'w3pie-games-settings';
	const CAPABILITY = 'manage_options';

	/** Most weeks ahead a puzzle can be made. */
	const MAX_WEEKS_AHEAD = 8;

	/** Fewest and most tries in the call sign game. */
	const MIN_GUESSES = 4;
	const MAX_GUESSES = 8;

	/**
	 * Defaults for every setting.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'crossword_auto_publish'  => false,
			'crossword_archive_weeks' => 12,
			'crossword_weeks_ahead'   => 1,
			'crossword_words'         => 20,
			'crossword_levels'        => array( 'technician', 'general', 'extra' ),
			'hamstudy_url_template'   => Question_Bank::DEFAULT_HAMSTUDY_TEMPLATE,
			'print_club_name'         => 'Uniontown Amateur Radio Club',
			'print_call_sign'         => 'W3PIE',
			'print_place'             => 'Uniontown, Pennsylvania',
			'print_logo_url'          => '',
			'callsign_members'        => array(),
			'callsign_guesses'        => 6,
			'callsign_roster_page'    => 0,
			'callsign_roster_sync'    => false,
			'callsign_share_link'     => false,
		);
	}

	/**
	 * All settings, with defaults filled in.
	 *
	 * @return array
	 */
	public function all() {
		$saved = get_option( self::OPTION, array() );
		return self::sanitize_values( is_array( $saved ) ? $saved : array() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting name.
	 * @return mixed
	 */
	public function get( $key ) {
		$all = $this->all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Clean raw input into valid settings. Pure function, used by tests.
	 *
	 * @param array $in Raw values.
	 * @return array
	 */
	public static function sanitize_values( array $in ) {
		$d   = self::defaults();
		$out = array();

		$out['crossword_auto_publish'] = isset( $in['crossword_auto_publish'] ) ? (bool) $in['crossword_auto_publish'] : $d['crossword_auto_publish'];

		$weeks                          = isset( $in['crossword_archive_weeks'] ) ? (int) $in['crossword_archive_weeks'] : $d['crossword_archive_weeks'];
		$out['crossword_archive_weeks'] = max( 0, min( 520, $weeks ) );

		$ahead                        = isset( $in['crossword_weeks_ahead'] ) ? (int) $in['crossword_weeks_ahead'] : $d['crossword_weeks_ahead'];
		$out['crossword_weeks_ahead'] = max( 0, min( self::MAX_WEEKS_AHEAD, $ahead ) );

		$words                   = isset( $in['crossword_words'] ) ? (int) $in['crossword_words'] : $d['crossword_words'];
		$out['crossword_words']  = max( 8, min( 30, $words ) );

		$levels = isset( $in['crossword_levels'] ) && is_array( $in['crossword_levels'] ) ? $in['crossword_levels'] : $d['crossword_levels'];
		// Keep exam order no matter how the boxes were ticked.
		$levels                   = array_values( array_intersect( Question_Bank::LEVELS, $levels ) );
		$out['crossword_levels']  = $levels ? $levels : $d['crossword_levels'];

		$tpl = isset( $in['hamstudy_url_template'] ) ? trim( (string) $in['hamstudy_url_template'] ) : '';
		// Must be an https address once the placeholders are filled in.
		$filled = strtr(
			$tpl,
			array(
				'{pool}'    => 'E2_2026',
				'{section}' => 'T1A',
				'{id}'      => 'T1A01',
			)
		);
		if ( ! preg_match( '#^https://#i', $tpl ) || false === filter_var( $filled, FILTER_VALIDATE_URL ) || preg_match( '/[\s<>"\'{}]/', $filled ) ) {
			$tpl = $d['hamstudy_url_template'];
		}
		$out['hamstudy_url_template'] = $tpl;

		// Printed masthead. Plain one-line text, kept short enough to fit.
		foreach ( array( 'print_club_name' => 80, 'print_call_sign' => 12, 'print_place' => 60 ) as $key => $max ) {
			$text        = isset( $in[ $key ] ) ? (string) $in[ $key ] : $d[ $key ];
			$text        = trim( preg_replace( '/[\x00-\x1F\x7F<>]+/u', ' ', $text ) );
			$out[ $key ] = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
		}
		if ( '' === $out['print_call_sign'] ) {
			$out['print_call_sign'] = $d['print_call_sign'];
		}
		$logo                  = isset( $in['print_logo_url'] ) ? trim( (string) $in['print_logo_url'] ) : '';
		$out['print_logo_url'] = preg_match( '#^https?://[^\s<>"\']+$#i', $logo ) ? $logo : '';

		// Call sign game. The settings box sends text; everything else sends the stored list.
		if ( isset( $in['callsign_members_text'] ) ) {
			$parsed                  = Roster::parse( $in['callsign_members_text'] );
			$out['callsign_members'] = $parsed['members'];
		} else {
			$out['callsign_members'] = Roster::clean_list( isset( $in['callsign_members'] ) ? $in['callsign_members'] : $d['callsign_members'] );
		}
		$guesses                 = isset( $in['callsign_guesses'] ) ? (int) $in['callsign_guesses'] : $d['callsign_guesses'];
		$out['callsign_guesses'] = max( self::MIN_GUESSES, min( self::MAX_GUESSES, $guesses ) );
		$page                        = isset( $in['callsign_roster_page'] ) ? (int) $in['callsign_roster_page'] : $d['callsign_roster_page'];
		$out['callsign_roster_page'] = max( 0, $page );
		$out['callsign_roster_sync'] = isset( $in['callsign_roster_sync'] ) ? (bool) $in['callsign_roster_sync'] : $d['callsign_roster_sync'];
		$out['callsign_share_link']  = isset( $in['callsign_share_link'] ) ? (bool) $in['callsign_share_link'] : $d['callsign_share_link'];

		return $out;
	}

	/**
	 * Register hooks.
	 */
	public function hooks() {
		add_action( 'admin_init', array( $this, 'register' ) );
		add_action( 'admin_menu', array( $this, 'menu' ) );
	}

	/**
	 * Register the option with the Settings API.
	 */
	public function register() {
		register_setting(
			self::PAGE_SLUG,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => function ( $value ) {
					$value = is_array( $value ) ? $value : array();
					// Unticked checkboxes are not sent.
					$value['crossword_auto_publish'] = ! empty( $value['crossword_auto_publish'] );
					$value['callsign_roster_sync']   = ! empty( $value['callsign_roster_sync'] );
					$value['callsign_share_link']    = ! empty( $value['callsign_share_link'] );
					if ( ! isset( $value['crossword_levels'] ) ) {
						$value['crossword_levels'] = array();
					}
					foreach ( array( 'print_club_name', 'print_call_sign', 'print_place' ) as $key ) {
						$value[ $key ] = isset( $value[ $key ] ) ? sanitize_text_field( $value[ $key ] ) : '';
					}
					$value['print_logo_url'] = isset( $value['print_logo_url'] ) ? esc_url_raw( $value['print_logo_url'] ) : '';
					$value['hamstudy_url_template'] = isset( $value['hamstudy_url_template'] ) ? sanitize_text_field( $value['hamstudy_url_template'] ) : '';
					if ( isset( $value['callsign_members_text'] ) ) {
						$value['callsign_members_text'] = sanitize_textarea_field( $value['callsign_members_text'] );
						$skipped                        = Roster::parse( $value['callsign_members_text'] )['skipped'];
						if ( $skipped ) {
							add_settings_error(
								self::OPTION,
								'w3pie-callsign-skipped',
								sprintf(
									/* translators: 1: number of lines, 2: the lines */
									_n( '%1$d member line was left out because it had no name or no call sign: %2$s', '%1$d member lines were left out because they had no name or no call sign: %2$s', count( $skipped ), 'w3pie-games' ),
									count( $skipped ),
									implode( ' | ', array_slice( $skipped, 0, 10 ) )
								),
								'warning'
							);
						}
					}
					return self::sanitize_values( $value );
				},
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Settings submenu under W3PIE Games.
	 */
	public function menu() {
		add_submenu_page(
			Plugin::MENU_SLUG,
			__( 'W3PIE Games settings', 'w3pie-games' ),
			__( 'Settings', 'w3pie-games' ),
			self::CAPABILITY,
			self::PAGE_SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Settings page.
	 */
	public function render() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$s    = $this->all();
		$name = self::OPTION;
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'W3PIE Games settings', 'w3pie-games' ); ?></h1>
			<?php settings_errors(); ?>
			<form method="post" action="options.php">
				<?php settings_fields( self::PAGE_SLUG ); ?>
				<h2><?php esc_html_e( 'Weekly crossword', 'w3pie-games' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Publishing', 'w3pie-games' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[crossword_auto_publish]" value="1" <?php checked( $s['crossword_auto_publish'] ); ?> />
								<?php esc_html_e( 'Publish each new puzzle automatically', 'w3pie-games' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'When this is off, each puzzle is saved as a draft under W3PIE Games for someone to check. A puzzle for a coming week goes live on its own on that week\'s Monday once it is scheduled.', 'w3pie-games' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="w3pie-weeks-ahead"><?php esc_html_e( 'Weeks to make ahead', 'w3pie-games' ); ?></label></th>
						<td>
							<input id="w3pie-weeks-ahead" type="number" min="0" max="<?php echo esc_attr( self::MAX_WEEKS_AHEAD ); ?>" class="small-text" name="<?php echo esc_attr( $name ); ?>[crossword_weeks_ahead]" value="<?php echo esc_attr( $s['crossword_weeks_ahead'] ); ?>" />
							<p class="description"><?php esc_html_e( 'The daily job keeps this many coming weeks\' puzzles ready, so you can check them before they go live. Each one stays hidden until its Monday. 0 makes only the current week\'s puzzle.', 'w3pie-games' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="w3pie-archive-weeks"><?php esc_html_e( 'Weeks to keep', 'w3pie-games' ); ?></label></th>
						<td>
							<input id="w3pie-archive-weeks" type="number" min="0" max="520" class="small-text" name="<?php echo esc_attr( $name ); ?>[crossword_archive_weeks]" value="<?php echo esc_attr( $s['crossword_archive_weeks'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Puzzles older than this many weeks move to the trash. 0 keeps every puzzle.', 'w3pie-games' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="w3pie-words"><?php esc_html_e( 'Words per puzzle', 'w3pie-games' ); ?></label></th>
						<td>
							<input id="w3pie-words" type="number" min="8" max="30" class="small-text" name="<?php echo esc_attr( $name ); ?>[crossword_words]" value="<?php echo esc_attr( $s['crossword_words'] ); ?>" />
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Levels to rotate', 'w3pie-games' ); ?></th>
						<td>
							<?php foreach ( Question_Bank::LEVELS as $level ) : ?>
								<label style="margin-right:1em">
									<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[crossword_levels][]" value="<?php echo esc_attr( $level ); ?>" <?php checked( in_array( $level, $s['crossword_levels'], true ) ); ?> />
									<?php echo esc_html( Question_Bank::level_label( $level ) ); ?>
								</label>
							<?php endforeach; ?>
							<p class="description"><?php esc_html_e( 'Each week moves to the next ticked level, in exam order.', 'w3pie-games' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="w3pie-hamstudy"><?php esc_html_e( 'Explanation link', 'w3pie-games' ); ?></label></th>
						<td>
							<input id="w3pie-hamstudy" type="url" class="large-text code" name="<?php echo esc_attr( $name ); ?>[hamstudy_url_template]" value="<?php echo esc_attr( $s['hamstudy_url_template'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Where each clue links. {pool} is the hamstudy.org pool code (E2_2026, E3_2023, E4_2024), {section} is the pool section (T1A) and {id} is the question (T1A01).', 'w3pie-games' ); ?></p>
						</td>
					</tr>
				</table>
				<h2><?php esc_html_e( 'Printed crossword', 'w3pie-games' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Each crossword has a Print (PDF) button that makes a newspaper-style page. These fill in its masthead.', 'w3pie-games' ); ?></p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="w3pie-print-club"><?php esc_html_e( 'Club name', 'w3pie-games' ); ?></label></th>
						<td><input id="w3pie-print-club" type="text" class="regular-text" maxlength="80" name="<?php echo esc_attr( $name ); ?>[print_club_name]" value="<?php echo esc_attr( $s['print_club_name'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="w3pie-print-call"><?php esc_html_e( 'Call sign', 'w3pie-games' ); ?></label></th>
						<td>
							<input id="w3pie-print-call" type="text" class="small-text" maxlength="12" name="<?php echo esc_attr( $name ); ?>[print_call_sign]" value="<?php echo esc_attr( $s['print_call_sign'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Used in the title, such as "The W3PIE Crossword".', 'w3pie-games' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="w3pie-print-place"><?php esc_html_e( 'Place', 'w3pie-games' ); ?></label></th>
						<td><input id="w3pie-print-place" type="text" class="regular-text" maxlength="60" name="<?php echo esc_attr( $name ); ?>[print_place]" value="<?php echo esc_attr( $s['print_place'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="w3pie-print-logo"><?php esc_html_e( 'Logo', 'w3pie-games' ); ?></label></th>
						<td>
							<input id="w3pie-print-logo" type="url" class="large-text code" name="<?php echo esc_attr( $name ); ?>[print_logo_url]" value="<?php echo esc_attr( $s['print_logo_url'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Address of a JPEG or PNG in the Media Library (copy it from the picture\'s "File URL"). Left empty, the site logo or site icon is used. Without any of these, the call sign is printed in its place.', 'w3pie-games' ); ?></p>
						</td>
					</tr>
				</table>
				<h2 id="w3pie-callsign"><?php esc_html_e( 'Daily call sign game', 'w3pie-games' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Each day the game shows one member\'s name, and players type that member\'s call sign. Everyone gets the same member on the same day, in the site\'s time zone.', 'w3pie-games' ); ?></p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="w3pie-callsign-members"><?php esc_html_e( 'Members', 'w3pie-games' ); ?></label></th>
						<td>
							<textarea id="w3pie-callsign-members" class="large-text code" rows="10" name="<?php echo esc_attr( $name ); ?>[callsign_members_text]" placeholder="<?php echo esc_attr( "Jane Doe, KA3XYZ\nJohn Smith, W3ABC" ); ?>"><?php echo esc_textarea( Roster::to_text( $s['callsign_members'] ) ); ?></textarea>
							<p class="description">
								<?php
								echo esc_html(
									sprintf(
										/* translators: %d: number of members */
										_n( '%d member in the game.', '%d members in the game.', count( $s['callsign_members'] ), 'w3pie-games' ),
										count( $s['callsign_members'] )
									)
								);
								echo ' ';
								esc_html_e( 'One member per line: the name, a comma, then the call sign. Lines pasted from a spreadsheet work too. Call signs are 3 to 7 letters and digits. Adding or removing members changes which member comes up on the days after today.', 'w3pie-games' );
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="w3pie-callsign-guesses"><?php esc_html_e( 'Tries per day', 'w3pie-games' ); ?></label></th>
						<td><input id="w3pie-callsign-guesses" type="number" min="<?php echo esc_attr( self::MIN_GUESSES ); ?>" max="<?php echo esc_attr( self::MAX_GUESSES ); ?>" class="small-text" name="<?php echo esc_attr( $name ); ?>[callsign_guesses]" value="<?php echo esc_attr( $s['callsign_guesses'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Copied result', 'w3pie-games' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[callsign_share_link]" value="1" <?php checked( $s['callsign_share_link'] ); ?> />
								<?php esc_html_e( 'Add the game\'s link to the end of "Copy my result"', 'w3pie-games' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Handy when the result is pasted somewhere people can\'t click through to the site. After changing this, purge the site\'s page cache so players get it.', 'w3pie-games' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="w3pie-callsign-roster"><?php esc_html_e( 'Roster page', 'w3pie-games' ); ?></label></th>
						<td>
							<?php
							wp_dropdown_pages(
								array(
									'name'              => esc_attr( $name ) . '[callsign_roster_page]',
									'id'                => 'w3pie-callsign-roster',
									'selected'          => (int) $s['callsign_roster_page'],
									'show_option_none'  => esc_html__( '(none)', 'w3pie-games' ),
									'option_none_value' => '0',
									'post_status'       => array( 'publish', 'private', 'draft' ),
								)
							);
							?>
							<p>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[callsign_roster_sync]" value="1" <?php checked( $s['callsign_roster_sync'] ); ?> />
									<?php esc_html_e( 'Update the members list each time the roster page is saved', 'w3pie-games' ); ?>
								</label>
							</p>
							<p class="description"><?php esc_html_e( 'The page needs a table (a Table block works) with a heading row: a "Call" or "Call sign" column, and a "Name" column or "First" and "Last" columns. Other columns are ignored. A picture of the roster can\'t be read. Use "Read the roster page now" below for a one-time update.', 'w3pie-games' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<?php do_action( 'w3pie_games_settings_after' ); ?>
		</div>
		<?php
	}
}
