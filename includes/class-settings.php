<?php
/**
 * Plugin settings, stored in one option.
 *
 * @package W3PIE_Games
 */

namespace W3PIE\Games;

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
					if ( ! isset( $value['crossword_levels'] ) ) {
						$value['crossword_levels'] = array();
					}
					$value['hamstudy_url_template'] = isset( $value['hamstudy_url_template'] ) ? sanitize_text_field( $value['hamstudy_url_template'] ) : '';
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
				<?php submit_button(); ?>
			</form>
			<?php do_action( 'w3pie_games_settings_after' ); ?>
		</div>
		<?php
	}
}
