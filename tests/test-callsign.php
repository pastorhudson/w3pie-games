<?php
use W3PIE\Games\Callsign\Callsign;
use W3PIE\Games\Callsign\Daily;
use W3PIE\Games\Callsign\Roster;
use W3PIE\Games\Settings;

/** Made-up members for tests. Not real club members. */
function w3pie_test_members( $n ) {
	$out = array();
	for ( $i = 0; $i < $n; $i++ ) {
		$out[] = array(
			'name' => 'Test Member ' . $i,
			'call' => 'K' . ( $i % 10 ) . 'T' . chr( 65 + intdiv( $i, 10 ) % 26 ) . chr( 65 + $i % 26 ),
		);
	}
	return $out;
}

function w3pie_test_callsign_settings( array $values ) {
	$GLOBALS['w3pie_test']['options'][ Settings::OPTION ] = $values;
	return new Callsign( new Settings() );
}

return array(
	'call signs are cleaned' => function () {
		T::same( 'W3PIE', Roster::clean_call( ' w3pie ' ) );
		T::same( 'KA3ABC', Roster::clean_call( 'KA3ABC' ) );
		T::same( 'K3X', Roster::clean_call( 'K3X' ), '1x1 special event call' );
		T::same( 'VE3ABCD', Roster::clean_call( 've3abcd' ), '7 characters' );
		T::same( '', Roster::clean_call( 'W3PIE/P' ), 'no slash' );
		T::same( '', Roster::clean_call( 'K3' ), 'too short' );
		T::same( '', Roster::clean_call( 'KA3ABCDE' ), 'too long' );
		T::same( '', Roster::clean_call( 'Name' ), 'needs a digit' );
		T::same( '', Roster::clean_call( '12345' ), 'needs a letter' );
	},

	'member lines are read in many shapes' => function () {
		$text = "\xEF\xBB\xBFName,Call sign\n"
			. "Jane Doe, ka3xyz\n"
			. "W3ABC\tJohn Smith\n"
			. "N3QQQ Pat Lee\n"
			. "Sam Roe KB3RRR\n"
			. "\"Roe, Alex\",KC3SSS,General,2019\n"
			. "# a comment\n\n"
			. "Nobody here\n"
			. "KD3TTT\n"
			. "Jane Again, KA3XYZ\n";
		$r = Roster::parse( $text );
		T::same(
			array(
				array( 'name' => 'Jane Doe', 'call' => 'KA3XYZ' ),
				array( 'name' => 'John Smith', 'call' => 'W3ABC' ),
				array( 'name' => 'Pat Lee', 'call' => 'N3QQQ' ),
				array( 'name' => 'Sam Roe', 'call' => 'KB3RRR' ),
				array( 'name' => 'Roe, Alex', 'call' => 'KC3SSS' ),
			),
			$r['members'],
			'members'
		);
		T::same( array( 'Nobody here', 'KD3TTT' ), $r['skipped'], 'lines without a name or call sign' );
	},

	'names are plain text' => function () {
		T::same( 'Bob script x', Roster::clean_name( "  Bob <script>x " ) );
		T::same( 60, strlen( Roster::clean_name( str_repeat( 'a', 100 ) ) ) );
	},

	'list text reads back the same' => function () {
		$members = array(
			array( 'name' => 'Roe, Alex', 'call' => 'KC3SSS' ),
			array( 'name' => 'Jane Doe', 'call' => 'KA3XYZ' ),
		);
		T::same( "\"Roe, Alex\", KC3SSS\nJane Doe, KA3XYZ", Roster::to_text( $members ) );
		T::same( $members, Roster::parse( Roster::to_text( $members ) )['members'] );
	},

	'merge updates by call sign' => function () {
		$a = array( array( 'name' => 'Jane', 'call' => 'KA3XYZ' ), array( 'name' => 'John', 'call' => 'W3ABC' ) );
		$b = array( array( 'name' => 'Jane Doe', 'call' => 'KA3XYZ' ), array( 'name' => 'Pat', 'call' => 'N3QQQ' ) );
		T::same(
			array( array( 'name' => 'Jane Doe', 'call' => 'KA3XYZ' ), array( 'name' => 'John', 'call' => 'W3ABC' ), array( 'name' => 'Pat', 'call' => 'N3QQQ' ) ),
			Roster::merge( $a, $b )
		);
	},

	'settings keep the member list' => function () {
		$s = Settings::sanitize_values( array() );
		T::same( array(), $s['callsign_members'], 'starts empty' );
		T::same( 6, $s['callsign_guesses'] );
		$s = Settings::sanitize_values( array( 'callsign_members_text' => "Jane Doe, KA3XYZ\nbad line", 'callsign_guesses' => 99 ) );
		T::same( array( array( 'name' => 'Jane Doe', 'call' => 'KA3XYZ' ) ), $s['callsign_members'], 'text from the settings box' );
		T::same( 8, $s['callsign_guesses'], 'most tries' );
		$s = Settings::sanitize_values( array( 'callsign_members' => array( array( 'name' => 'Jane', 'call' => 'ka3xyz' ), 'junk' ), 'callsign_guesses' => 1 ) );
		T::same( array( array( 'name' => 'Jane', 'call' => 'KA3XYZ' ) ), $s['callsign_members'], 'stored list cleaned' );
		T::same( 4, $s['callsign_guesses'], 'fewest tries' );
	},

	'copied result link setting' => function () {
		$s = Settings::sanitize_values( array() );
		T::same( false, $s['callsign_share_link'], 'off by default' );
		$s = Settings::sanitize_values( array( 'callsign_share_link' => '1' ) );
		T::same( true, $s['callsign_share_link'], 'ticked' );
		$game = w3pie_test_callsign_settings( array( 'callsign_members' => w3pie_test_members( 3 ) ) );
		T::same( false, $game->client_data( '2026-12-18' )['shareLink'], 'browser told it is off' );
		$game = w3pie_test_callsign_settings( array( 'callsign_members' => w3pie_test_members( 3 ), 'callsign_share_link' => true ) );
		T::same( true, $game->client_data( '2026-12-18' )['shareLink'], 'browser told it is on' );
	},

	'day numbers' => function () {
		T::same( 0, Daily::day_number( '2026-01-01' ) );
		T::same( 351, Daily::day_number( '2026-12-18' ) );
		T::same( 365, Daily::day_number( '2027-01-01' ) );
		T::same( null, Daily::day_number( '2026-02-30' ), 'no such day' );
		T::same( null, Daily::day_number( 'yesterday' ) );
	},

	'every member once a round, never two days running' => function () {
		foreach ( array( 3, 7, 25 ) as $n ) {
			$members = w3pie_test_members( $n );
			$prev    = '';
			$start   = new DateTimeImmutable( '2026-12-01', new DateTimeZone( 'UTC' ) );
			$rounds  = array();
			for ( $i = 0; $i < $n * 8; $i++ ) {
				$date = $start->modify( "+$i days" )->format( 'Y-m-d' );
				$m    = Daily::pick( $members, $date );
				T::ok( $m['call'] !== $prev, "n=$n no repeat on $date" );
				$prev                                                   = $m['call'];
				$rounds[ intdiv( Daily::day_number( $date ), $n ) ][] = $m['call'];
			}
			foreach ( $rounds as $round => $calls ) {
				if ( count( $calls ) === $n ) {
					T::same( $n, count( array_unique( $calls ) ), "n=$n round $round has everyone once" );
				}
			}
		}
	},

	'the pick is the same whatever order the list is in' => function () {
		$members = w3pie_test_members( 12 );
		$a       = Daily::pick( $members, '2026-12-18' );
		$b       = Daily::pick( array_reverse( $members ), '2026-12-18' );
		T::same( $a, $b );
		T::same( null, Daily::pick( array(), '2026-12-18' ), 'no members' );
		$one = array( array( 'name' => 'Only', 'call' => 'W3PIE' ) );
		T::same( 'W3PIE', Daily::pick( $one, '2026-12-18' )['call'], 'one member' );
		$two = w3pie_test_members( 2 );
		T::ok( Daily::pick( $two, '2026-12-18' ) !== Daily::pick( $two, '2026-12-19' ), 'two members take turns' );
	},

	'guesses are scored like the word game' => function () {
		$r = Daily::RIGHT;
		$p = Daily::PLACE;
		$x = Daily::NONE;
		T::same( array( $r, $r, $r, $r, $r ), Daily::score( 'W3PIE', 'W3PIE' ) );
		T::same( array( $x, $r, $x, $x, $p ), Daily::score( 'K3ABW', 'W3PIE' ) );
		T::same( array( $p, $r, $p, $x, $x, $x ), Daily::score( 'AAKZZZ', 'KA3KAB' ) );
		// Repeated characters get only as many marks as the answer has.
		T::same( array( $p, $p, $x, $x, $x, $r ), Daily::score( 'AKKZZZ', 'KA3XYZ' ), 'one K marked, Z only where it is' );
		T::same( array( $r, $x, $x, $x ), Daily::score( 'KKKK', 'K3AB' ), 'extra Ks grey' );
		T::same( array( $p, $r, $r, $x ), Daily::score( 'AK3Z', 'KK3A' ) );
	},

	'the answer is hidden from a quick look and comes back' => function () {
		$code = Daily::encode( 'KA3XYZ', '2026-12-18' );
		T::ok( false === strpos( base64_decode( $code ), 'KA3XYZ' ), 'not plain text' );
		T::same( 'KA3XYZ', Daily::decode( $code, '2026-12-18' ) );
	},

	'the browser gets the day and never a later one' => function () {
		$game = w3pie_test_callsign_settings( array( 'callsign_members' => w3pie_test_members( 9 ), 'callsign_guesses' => 5 ) );
		$now  = new DateTimeImmutable( '2026-12-18 23:30:00', wp_timezone() );
		$d    = $game->client_data( '', $now );
		T::same( '2026-12-18', $d['date'], 'site date, not UTC' );
		T::same( 5, $d['guesses'] );
		T::same( 'callsign:2026-12-18', $d['storageKey'] );
		T::same( 'America/New_York', $d['timezone'] );
		T::same( -18000, $d['offset'] );
		T::same( 'https://example.test/wp-json/w3pie-games/v1/callsign', $d['rest'] );
		$m = Daily::pick( w3pie_test_members( 9 ), '2026-12-18' );
		T::same( $m['name'], $d['name'] );
		T::same( $m['call'], Daily::decode( $d['code'], $d['date'] ) );
		T::same( strlen( $m['call'] ), $d['length'] );
		T::ok( false === strpos( json_encode( $d ), $m['call'] ), 'call sign not in plain text' );
		T::same( '2026-12-18', $game->client_data( '2026-12-25', $now )['date'], 'no looking ahead' );
		T::same( '2026-12-10', $game->client_data( '2026-12-10', $now )['date'], 'an earlier day' );
		T::same( '2026-12-18', $game->client_data( '2026-13-40', $now )['date'], 'bad date' );
		$empty = w3pie_test_callsign_settings( array() );
		T::same( null, $empty->client_data( '', $now ), 'no members' );
	},

	'markup' => function () {
		$now  = new DateTimeImmutable( '2026-12-18 12:00:00', wp_timezone() );
		$html = w3pie_test_callsign_settings( array() )->render( $now );
		T::ok( false !== strpos( $html, 'isn&#039;t ready yet' ), 'empty message' );
		$GLOBALS['w3pie_test']['enqueued'] = array();
		$html = w3pie_test_callsign_settings( array( 'callsign_members' => array( array( 'name' => 'Pat <b>Lee</b>', 'call' => 'N3QQQ' ) ) ) )->render( $now );
		T::ok( false !== strpos( $html, 'data-w3pie-callsign="' ), 'data attribute' );
		T::ok( false === strpos( $html, '<b>' ), 'name escaped' );
		T::ok( false === strpos( $html, 'N3QQQ' ), 'answer not in the page as text' );
		T::ok( in_array( 'w3pie-games-callsign', $GLOBALS['w3pie_test']['enqueued'], true ), 'assets enqueued' );
	},

	'CSV import adds or replaces' => function () {
		$game = w3pie_test_callsign_settings( array( 'callsign_members' => array( array( 'name' => 'Jane', 'call' => 'KA3XYZ' ) ), 'print_club_name' => 'Test Club' ) );
		$r    = $game->import_text( "Name,Call\nJane Doe,KA3XYZ\nPat Lee,N3QQQ\nbroken", 'add' );
		T::same( array( 'added' => 2, 'skipped' => 1, 'total' => 2 ), $r );
		$saved = $GLOBALS['w3pie_test']['options'][ Settings::OPTION ];
		T::same( 'Jane Doe', $saved['callsign_members'][0]['name'], 'same call sign updated' );
		T::same( 'Test Club', $saved['print_club_name'], 'other settings kept' );
		$r = $game->import_text( "W3ABC,John Smith", 'replace' );
		T::same( 1, $r['total'] );
		T::same( 'W3ABC', $GLOBALS['w3pie_test']['options'][ Settings::OPTION ]['callsign_members'][0]['call'] );
	},

	'members are read from a block-editor table' => function () {
		$html = '<!-- wp:paragraph --><p>Our members</p><!-- /wp:paragraph -->'
			. '<!-- wp:table --><figure class="wp-block-table"><table class="has-fixed-layout"><thead><tr>'
			. '<th>First Name</th><th>Last Name</th><th>License</th><th>Call Sign</th></tr></thead><tbody>'
			. '<tr><td>Jane</td><td>Doe</td><td>General</td><td>ka3xyz</td></tr>'
			. '<tr><td>Pat</td><td>O&#8217;Lee</td><td>Extra</td><td><strong>N3QQQ</strong></td></tr>'
			. '<tr><td>No</td><td>Call</td><td>Tech</td><td>pending</td></tr>'
			. '<tr><td></td><td></td><td></td><td></td></tr>'
			. '</tbody></table></figure><!-- /wp:table -->';
		$r = Roster::parse_tables( $html );
		T::same(
			array(
				array( 'name' => 'Jane Doe', 'call' => 'KA3XYZ' ),
				array( 'name' => "Pat O\u{2019}Lee", 'call' => 'N3QQQ' ),
			),
			$r['members'],
			'first and last name joined, other columns ignored'
		);
		T::same( array( 'No | Call | Tech | pending' ), $r['skipped'] );

		$one = Roster::parse_tables( '<table><tr><td>Name</td><td>Callsign</td></tr><tr><td>John Smith</td><td>W3ABC</td></tr></table>' );
		T::same( array( array( 'name' => 'John Smith', 'call' => 'W3ABC' ) ), $one['members'], 'one name column, heading in td cells' );

		$bare = Roster::parse_tables( '<table><tr><td>W3ABC</td><td>John Smith</td></tr><tr><td>Sam Roe</td><td>KB3RRR</td></tr></table>' );
		T::same( 2, count( $bare['members'] ), 'no headings: each row read like a pasted line' );
		T::same( array(), Roster::parse_tables( '<p><img src="roster.jpg"></p>' )['members'], 'a picture has nothing to read' );
	},

	'a roster table headed #, Last, First, Call, GMRS gives first name, last name and the Call column' => function () {
		// Made-up members, in the layout of the club's roster table: the
		// heading row is in td cells, "#" is a row number and GMRS holds
		// call-sign-like licence numbers.
		$html = '<figure class="wp-block-table"><table><tbody>'
			. '<tr><td><em>#</em></td><td>Last</td><td>First</td><td>Call</td><td>GMRS</td><td>Category</td><td>Anniversary</td></tr>'
			. '<tr><td>1</td><td>Doe</td><td>Jane</td><td>KA3XYZ</td><td></td><td>General</td><td></td></tr>'
			. '<tr><td>2</td><td>Roe</td><td>Sam</td><td>KB3RRR</td><td>WRAB123</td><td>Extra</td><td>2/4/2026</td></tr>'
			. '<tr><td>3</td><td>Poe</td><td>Lee</td><td></td><td></td><td>Family member</td><td></td></tr>'
			. '<tr><td>4</td><td>Moe</td><td>&#8220;Tiny&#8221;</td><td>N3TNY</td><td>WRCD456</td><td>Technician</td><td></td></tr>'
			. '</tbody></table></figure>';
		$r = Roster::parse_tables( $html );
		T::same(
			array(
				array( 'name' => 'Jane Doe', 'call' => 'KA3XYZ' ),
				array( 'name' => 'Sam Roe', 'call' => 'KB3RRR' ),
				array( 'name' => "\u{201C}Tiny\u{201D} Moe", 'call' => 'N3TNY' ),
			),
			$r['members']
		);
		T::same( 1, count( $r['skipped'] ), 'a member with no call sign is left out' );
	},

	'other heading spellings for first and last name' => function () {
		foreach ( array( array( 'First Name', 'Last Name' ), array( 'first_name', 'last_name' ), array( 'Given name', 'Surname' ), array( 'First:', 'Last:' ) ) as $h ) {
			$r = Roster::parse_tables( '<table><tr><th>' . $h[1] . '</th><th>' . $h[0] . '</th><th>Call Sign</th></tr><tr><td>Doe</td><td>Jane</td><td>KA3XYZ</td></tr></table>' );
			T::same( array( array( 'name' => 'Jane Doe', 'call' => 'KA3XYZ' ) ), $r['members'], implode( ' / ', $h ) );
		}
	},

	'a pasted row number is not taken for the name' => function () {
		$r = Roster::parse( "4\tJane Doe\tKA3XYZ\n5, Sam Roe, KB3RRR" );
		T::same(
			array(
				array( 'name' => 'Jane Doe', 'call' => 'KA3XYZ' ),
				array( 'name' => 'Sam Roe', 'call' => 'KB3RRR' ),
			),
			$r['members']
		);
	},

	'the roster page replaces the list, and never empties it' => function () {
		$GLOBALS['w3pie_test']['posts'][ 50 ] = array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_content' => '<table><tr><th>Name</th><th>Call</th></tr><tr><td>Jane Doe</td><td>KA3XYZ</td></tr><tr><td>John Smith</td><td>W3ABC</td></tr></table>',
		);
		$GLOBALS['w3pie_test']['posts'][ 51 ] = array( 'post_type' => 'page', 'post_status' => 'publish', 'post_content' => '<p>Roster coming soon</p>' );
		$old  = array( array( 'name' => 'Old Member', 'call' => 'K3OLD' ) );
		$game = w3pie_test_callsign_settings( array( 'callsign_members' => $old, 'callsign_roster_page' => 51, 'callsign_roster_sync' => true ) );
		T::same( null, $game->sync_roster(), 'no table: nothing read' );
		T::same( $old, ( new Settings() )->get( 'callsign_members' ), 'list kept' );
		$game->roster_saved( 51, get_post( 51 ) );
		T::same( $old, ( new Settings() )->get( 'callsign_members' ), 'saving a page without a table keeps the list' );

		$game = w3pie_test_callsign_settings( array( 'callsign_members' => $old, 'callsign_roster_page' => 50, 'callsign_roster_sync' => false ) );
		$game->roster_saved( 50, get_post( 50 ) );
		T::same( $old, ( new Settings() )->get( 'callsign_members' ), 'automatic update off' );
		T::same( array( 'added' => 2, 'skipped' => 0, 'total' => 2 ), $game->sync_roster(), 'button reads the page' );
		T::same( 'W3ABC', ( new Settings() )->get( 'callsign_members' )[1]['call'] );

		$game = w3pie_test_callsign_settings( array( 'callsign_members' => $old, 'callsign_roster_page' => 50, 'callsign_roster_sync' => true ) );
		$game->roster_saved( 7, get_post( 50 ) );
		T::same( $old, ( new Settings() )->get( 'callsign_members' ), 'another page saved' );
		$game->roster_saved( 50, get_post( 50 ) );
		T::same( 2, count( ( new Settings() )->get( 'callsign_members' ) ), 'roster page saved' );
		$s = ( new Settings() )->all();
		T::same( 50, $s['callsign_roster_page'] );
		T::same( true, $s['callsign_roster_sync'], 'settings kept' );
	},

	'Callsign Wordle sits right under Crosswords' => function () {
		$GLOBALS['w3pie_test']['submenus'] = array();
		$GLOBALS['w3pie_test']['actions']  = array();
		$game                              = w3pie_test_callsign_settings( array() );
		$game->menu();
		$item = $GLOBALS['w3pie_test']['submenus'][0];
		T::same( 'edit.php?post_type=w3pie_crossword', $item['parent'], 'under W3PIE Games' );
		T::same( 'Callsign Wordle', $item['menu_title'] );
		T::same( 1, $item['position'], 'first after Crosswords' );
		T::same( 'edit_posts', $item['cap'] );
		T::same( 'load-w3pie-games_page_w3pie-callsign-live', $GLOBALS['w3pie_test']['actions'][0][0], 'redirect runs when the item is opened' );
	},

	'the menu item finds the published page with the game' => function () {
		global $wpdb;
		$game = w3pie_test_callsign_settings( array() );
		$wpdb = new W3PIE_Test_DB();
		T::same( 0, $game->find_game_page_id(), 'no page yet' );
		T::same( '', $game->live_url() );
		list( $sql, $args ) = $wpdb->queries[0];
		T::ok( false !== strpos( $sql, "post_status = 'publish'" ), 'published only' );
		T::same( array( 'post', 'page' ), array_slice( $args, 0, 2 ), 'public types, not crosswords or media' );
		T::same( '%<!-- wp:w3pie/callsign%', $args[2], 'the block' );
		T::same( '%[w3pie\\_callsign%', $args[3], 'the shortcode' );

		$wpdb->rows = array( array( 'ID' => '12', 'post_type' => 'post' ), array( 'ID' => '40', 'post_type' => 'page' ), array( 'ID' => '41', 'post_type' => 'page' ) );
		T::same( 40, $game->find_game_page_id(), 'a page wins over a post, newest first' );
		T::same( 'https://example.test/?p=40', $game->live_url() );
		T::same( 12, Callsign::pick_page( array( array( 'ID' => '12', 'post_type' => 'post' ) ) ), 'a post when no page has it' );
		$wpdb = null;
	},

	'practice has every member but the day\'s' => function () {
		$members = w3pie_test_members( 5 );
		$game    = w3pie_test_callsign_settings( array( 'callsign_members' => $members ) );
		$now     = new DateTimeImmutable( '2026-12-18 12:00:00', wp_timezone() );
		$today   = Daily::pick( $members, '2026-12-18' );
		$p       = $game->practice_data( '', $now );
		T::same( '2026-12-18', $p['date'] );
		T::same( 4, count( $p['members'] ), 'all but today\'s' );
		$calls = array_map(
			function ( $m ) use ( $p ) {
				return Daily::decode( $m['code'], $p['date'] );
			},
			$p['members']
		);
		T::ok( ! in_array( $today['call'], $calls, true ), 'today\'s member left out' );
		T::ok( false === strpos( json_encode( $p ), 'K0TAA' ) && false === strpos( json_encode( $p ), $calls[0] ), 'call signs not in plain text' );
		T::same( strlen( $calls[0] ), $p['members'][0]['length'] );
		T::same( '2026-12-18', $game->practice_data( '2027-05-01', $now )['date'], 'no looking ahead' );
		T::same( 4, $game->client_data( '', $now )['practice'], 'the page knows practice has members' );
		T::ok( false !== strpos( $game->render( $now ), 'data-action="practice"' ), 'Practice button' );
		$one = w3pie_test_callsign_settings( array( 'callsign_members' => w3pie_test_members( 1 ) ) );
		T::ok( false === strpos( $one->render( $now ), 'data-action="practice"' ), 'no Practice button with one member' );
	},
);
