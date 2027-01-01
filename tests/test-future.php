<?php
use W3PIE\Games\Crossword\Crossword;
use W3PIE\Games\Crossword\Puzzle_Builder;
use W3PIE\Games\Crossword\Schedule;
use W3PIE\Games\Settings;

/** Crossword with a clock the test sets. */
class W3PIE_Test_Crossword extends Crossword {
	public $at;
	protected function now() {
		return $this->at;
	}
}

function w3pie_future_setup( array $settings, $at ) {
	$GLOBALS['w3pie_test']['posts']                     = array();
	$GLOBALS['w3pie_test']['options']                   = array();
	$GLOBALS['w3pie_test']['options'][ Settings::OPTION ] = $settings;
	$cw     = new W3PIE_Test_Crossword( w3pie_test_bank(), new Settings() );
	$cw->at = w3pie_ny( $at );
	return $cw;
}

function w3pie_ny( $when ) {
	return new DateTimeImmutable( $when, new DateTimeZone( 'America/New_York' ) );
}

function w3pie_post( $id ) {
	return $GLOBALS['w3pie_test']['posts'][ $id ];
}

return array(
	'only generated crossword embeds switch to the dedicated clue form' => function () {
		$cw   = w3pie_future_setup( array(), '2026-12-17 09:00' );
		$post = get_post( $cw->ensure_week( $cw->at ) );
		$post->post_content = '<!-- wp:w3pie/crossword /-->';
		T::same( false, $cw->use_block_editor( true, $post ) );
		$post->post_content .= '<p>Custom introduction</p>';
		T::same( true, $cw->use_block_editor( true, $post ) );
		T::same( false, $cw->use_block_editor( false, $post ) );
	},
	'clue edits belong only to the authorized puzzle and grid' => function () {
		$cw       = w3pie_future_setup( array(), '2026-12-17 09:00' );
		$id       = $cw->ensure_week( $cw->at );
		$expected = $cw->get_puzzle( $id );
		$other    = $cw->ensure_week( Crossword::week_after( $cw->at, 1 ) );
		$before   = $cw->get_puzzle( $other );
		$post     = $_POST;
		$can      = $GLOBALS['w3pie_test']['can'];
		try {
			$_POST = array(
				'w3pie_clues_nonce' => 'w3pie_clues_' . $id . '_' . $expected['key'],
				'w3pie_clues'       => array( 0 => '<b>Which frequency?</b>', 1 => ' ', 2 => array(), 999 => 'extra' ),
			);
			$GLOBALS['w3pie_test']['can'] = false;
			$cw->save_clues( $id );
			T::same( $expected, $cw->get_puzzle( $id ) );
			$GLOBALS['w3pie_test']['can'] = true;
			$cw->save_clues( $id );
			$expected['entries'][0]['clue'] = 'Which frequency?';
			T::same( $expected, $cw->get_puzzle( $id ) );
			T::same( $before, $cw->get_puzzle( $other ) );

			$cw->ensure_week( $cw->at, true );
			$replacement = $cw->get_puzzle( $id );
			$cw->save_clues( $id );
			T::same( $replacement, $cw->get_puzzle( $id ) );
		} finally {
			$_POST = $post;
			$GLOBALS['w3pie_test']['can'] = $can;
		}
	},

	'weeks ahead setting is kept in range' => function () {
		T::same( 1, Settings::sanitize_values( array() )['crossword_weeks_ahead'], 'next week by default' );
		T::same( 0, Settings::sanitize_values( array( 'crossword_weeks_ahead' => '-3' ) )['crossword_weeks_ahead'] );
		T::same( 8, Settings::sanitize_values( array( 'crossword_weeks_ahead' => '40' ) )['crossword_weeks_ahead'] );
		T::same( 3, Settings::sanitize_values( array( 'crossword_weeks_ahead' => '3' ) )['crossword_weeks_ahead'] );
	},

	'week_after lands in the right week, across a clock change and a new year' => function () {
		$thu = w3pie_ny( '2026-12-17 09:00' );
		T::same( '2026-W51', Schedule::week_key( Crossword::week_after( $thu, 0 ) ) );
		T::same( '2026-W52', Schedule::week_key( Crossword::week_after( $thu, 1 ) ) );
		T::same( '2026-W53', Schedule::week_key( Crossword::week_after( $thu, 2 ) ) );
		T::same( '2027-W01', Schedule::week_key( Crossword::week_after( $thu, 3 ) ) );
		$sun = w3pie_ny( '2026-03-08 23:30' ); // Clocks went forward that morning.
		T::same( '2026-W11', Schedule::week_key( Crossword::week_after( $sun, 1 ) ) );
		T::same( '2026-03-09', Schedule::week_start( Crossword::week_after( $sun, 1 ) )->format( 'Y-m-d' ) );
	},

	'post dates are the week\'s Monday at midnight, site time' => function () {
		$d = Crossword::post_dates( w3pie_ny( '2026-12-21 00:00' ) );
		T::same( '2026-12-21 00:00:00', $d['post_date'] );
		T::same( '2026-12-21 05:00:00', $d['post_date_gmt'] );
		T::same( true, $d['edit_date'] );
		$summer = Crossword::post_dates( w3pie_ny( '2026-06-01 00:00' ) );
		T::same( '2026-06-01 04:00:00', $summer['post_date_gmt'] );
	},

	'status for new and remade puzzles' => function () {
		$now  = w3pie_ny( '2026-12-17 12:00' );
		$this_week = w3pie_ny( '2026-12-14 00:00' );
		$next      = w3pie_ny( '2026-12-21 00:00' );
		T::same( 'draft', Crossword::status_for( false, '', $this_week, $now ) );
		T::same( 'draft', Crossword::status_for( false, '', $next, $now ), 'coming week waits for a check' );
		T::same( 'publish', Crossword::status_for( true, '', $this_week, $now ) );
		T::same( 'future', Crossword::status_for( true, '', $next, $now ), 'auto-publish schedules a coming week' );
		T::same( 'draft', Crossword::status_for( false, 'future', $next, $now ), 'new grid on a scheduled puzzle needs a fresh check' );
		T::same( 'future', Crossword::status_for( true, 'future', $next, $now ) );
		T::same( 'draft', Crossword::status_for( true, 'draft', $next, $now ), 'a draft stays a draft' );
		T::same( 'pending', Crossword::status_for( false, 'pending', $this_week, $now ) );
	},

	'week offset from the settings form' => function () {
		T::same( 0, Crossword::week_offset( '0' ) );
		T::same( 3, Crossword::week_offset( '3' ) );
		T::same( 8, Crossword::week_offset( 8 ) );
		T::same( null, Crossword::week_offset( '9' ) );
		T::same( null, Crossword::week_offset( '-1' ) );
		T::same( null, Crossword::week_offset( '1e1' ) );
		T::same( null, Crossword::week_offset( array( '1' ) ) );
	},

	'status text on the settings page' => function () {
		T::same( 'Not made yet', Crossword::status_text( '', 'December 21, 2026' ) );
		T::same( 'Draft, waiting for your check', Crossword::status_text( 'draft', 'December 21, 2026' ) );
		T::same( 'Scheduled, goes live December 21, 2026', Crossword::status_text( 'future', 'December 21, 2026' ) );
		T::same( 'Live', Crossword::status_text( 'publish', 'December 14, 2026' ) );
	},

	'daily job with review on makes this week and coming weeks as drafts' => function () {
		$cw  = w3pie_future_setup( array( 'crossword_weeks_ahead' => 3 ), '2026-12-17 12:00' );
		$made = $cw->ensure_ahead( $cw->at );
		T::same( array( '2026-W51', '2026-W52', '2026-W53', '2027-W01' ), array_keys( $made ) );
		$levels = array();
		foreach ( $made as $key => $id ) {
			T::ok( is_int( $id ), $key . ' made' );
			$p = w3pie_post( $id );
			T::same( 'draft', $p['post_status'], $key . ' draft' );
			T::same( $p['meta'][ Crossword::META_WEEK_START ] . ' 00:00:00', $p['post_date'], $key . ' dated its Monday' );
			$levels[] = $p['meta'][ Crossword::META_LEVEL ];
			T::same( Schedule::level_for( w3pie_ny( $p['meta'][ Crossword::META_WEEK_START ] ), array( 'technician', 'general', 'extra' ) ), $p['meta'][ Crossword::META_LEVEL ], $key . ' level' );
		}
		T::same( 3, count( array_unique( array_slice( $levels, 0, 3 ) ) ), 'three weeks in a row get three levels' );
		T::same( $levels[0], $levels[3], 'fourth week comes back to the first level' );

		$first = Puzzle_Builder::question_ids( $cw->get_puzzle( $made['2026-W51'] ) );
		$again = Puzzle_Builder::question_ids( $cw->get_puzzle( $made['2027-W01'] ) );
		T::same( array(), array_values( array_intersect( $first, $again ) ), 'same level three weeks later uses new questions' );

		T::same( 0, $cw->latest_published_id(), 'nothing shows on the site yet' );
		$again_run = $cw->ensure_ahead( $cw->at );
		T::same( array_values( $made ), array_values( $again_run ), 'second run makes nothing new' );
		T::same( 4, count( $GLOBALS['w3pie_test']['posts'] ) );
	},

	'scheduling a checked draft' => function () {
		$cw   = w3pie_future_setup( array( 'crossword_weeks_ahead' => 1 ), '2026-12-17 12:00' );
		$made = $cw->ensure_ahead( $cw->at );
		$this_week = $made['2026-W51'];
		$next      = $made['2026-W52'];

		T::same( $next, $cw->schedule_puzzle( $next, $cw->at ) );
		$p = w3pie_post( $next );
		T::same( 'future', $p['post_status'], 'coming week is scheduled' );
		T::same( '2026-12-21 00:00:00', $p['post_date'] );
		T::same( '2026-12-21 05:00:00', $p['post_date_gmt'] );
		T::same( 0, $cw->latest_published_id(), 'scheduled puzzle is not shown early' );

		$cw->schedule_puzzle( $this_week, $cw->at );
		T::same( 'publish', w3pie_post( $this_week )['post_status'], 'this week publishes now' );
		T::same( $this_week, $cw->latest_published_id(), 'the block shows this week, not the scheduled one' );

		T::ok( is_wp_error( $cw->schedule_puzzle( $next, $cw->at ) ), 'only drafts can be scheduled' );
		T::ok( is_wp_error( $cw->schedule_puzzle( 999, $cw->at ) ), 'unknown post refused' );

		T::same( 0, $cw->publish_due( $cw->at ), 'not due before its week' );
		T::same( 1, $cw->publish_due( w3pie_ny( '2026-12-21 06:00' ) ), 'due once its week starts' );
		T::same( 'publish', w3pie_post( $next )['post_status'] );
		T::same( $next, $cw->latest_published_id(), 'next week is now the newest' );
	},

	'auto-publish schedules coming weeks instead of publishing them' => function () {
		$cw   = w3pie_future_setup( array( 'crossword_auto_publish' => true, 'crossword_weeks_ahead' => 2 ), '2026-12-17 12:00' );
		$made = $cw->ensure_ahead( $cw->at );
		T::same( 'publish', w3pie_post( $made['2026-W51'] )['post_status'] );
		T::same( 'future', w3pie_post( $made['2026-W52'] )['post_status'] );
		T::same( 'future', w3pie_post( $made['2026-W53'] )['post_status'] );
		T::same( $made['2026-W51'], $cw->latest_published_id() );
	},

	'new grids and weeks that can\'t be made' => function () {
		$cw   = w3pie_future_setup( array( 'crossword_weeks_ahead' => 1 ), '2026-12-17 12:00' );
		$made = $cw->ensure_ahead( $cw->at );
		$next = $made['2026-W52'];
		$cw->schedule_puzzle( $next, $cw->at );
		$old_level = w3pie_post( $next )['meta'][ Crossword::META_LEVEL ];

		T::same( $next, $cw->ensure_week( Crossword::week_after( $cw->at, 1 ), true, $cw->at ) );
		$p = w3pie_post( $next );
		T::same( 'draft', $p['post_status'], 'a new grid goes back to a draft for checking' );
		T::same( 1, $p['meta'][ Crossword::META_SALT ] );
		T::same( $old_level, $p['meta'][ Crossword::META_LEVEL ], 'level kept' );
		T::same( '2026-12-21 00:00:00', $p['post_date'] );

		$cw->schedule_puzzle( $made['2026-W51'], $cw->at );
		$err = $cw->ensure_week( $cw->at, true, $cw->at );
		T::ok( is_wp_error( $err ) && 'w3pie_published' === $err->get_error_code(), 'published puzzle left alone' );

		$past = $cw->ensure_week( w3pie_ny( '2026-12-09 12:00' ), false, $cw->at );
		T::ok( is_wp_error( $past ) && 'w3pie_past' === $past->get_error_code(), 'past week refused' );
	},

	'archive trimming leaves coming weeks alone' => function () {
		$cw   = w3pie_future_setup( array( 'crossword_weeks_ahead' => 2, 'crossword_archive_weeks' => 1 ), '2026-12-17 12:00' );
		$made = $cw->ensure_ahead( $cw->at );
		T::same( 0, $cw->prune( $cw->at ) );
		foreach ( $made as $id ) {
			T::ok( 'trash' !== w3pie_post( $id )['post_status'] );
		}
	},

	'a scheduled puzzle says so to editors' => function () {
		$cw   = w3pie_future_setup( array( 'crossword_weeks_ahead' => 1 ), '2026-12-17 12:00' );
		$made = $cw->ensure_ahead( $cw->at );
		$cw->schedule_puzzle( $made['2026-W52'], $cw->at );
		$GLOBALS['w3pie_test']['can'] = true;
		$html                         = $cw->render( $made['2026-W52'], $cw->at );
		$GLOBALS['w3pie_test']['can'] = false;
		T::ok( false !== strpos( $html, 'Scheduled to go live' ), 'scheduled label shown' );
		T::ok( false !== strpos( $html, 'data-action="reveal-all" hidden' ), 'reveal buttons hidden' );
		T::ok( false !== strpos( $cw->render( $made['2026-W52'], $cw->at ), 'isn&#039;t ready yet' ), 'visitors can\'t see it' );
	},
);
