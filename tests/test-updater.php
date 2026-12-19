<?php
use W3PIE\Games\Updater;

function w3pie_upd_dir( $git = false ) {
	$dir = sys_get_temp_dir() . '/w3pie-upd-' . ( $git ? 'git' : 'plain' ) . '/w3pie-games';
	if ( ! is_dir( $dir ) ) {
		mkdir( $dir, 0777, true );
	}
	if ( $git && ! is_dir( $dir . '/.git' ) ) {
		mkdir( $dir . '/.git' );
	}
	return $dir . '/w3pie-games.php';
}

function w3pie_upd_reset() {
	$GLOBALS['w3pie_test']['transients'] = array();
	$GLOBALS['w3pie_test']['http']       = array();
	$GLOBALS['w3pie_test']['requests']   = array();
	$GLOBALS['w3pie_test']['downloads']  = array();
}

function w3pie_upd_release( $tag = '2026.12.18.2', array $extra = array() ) {
	return array_merge(
		array(
			'tag_name'     => $tag,
			'html_url'     => 'https://github.com/pastorhudson/w3pie-games/releases/tag/' . $tag,
			'draft'        => false,
			'prerelease'   => false,
			'published_at' => '2026-12-18T17:44:00Z',
			'body'         => "## What's Changed\n* Add a printable PDF",
			'assets'       => array(
				array(
					'name' => 'w3pie-games-' . $tag . '.zip',
					'url'  => 'https://api.github.com/repos/pastorhudson/w3pie-games/releases/assets/12345',
				),
			),
		),
		$extra
	);
}

function w3pie_upd_ok( $body ) {
	return array( 'response' => array( 'code' => 200 ), 'headers' => array(), 'body' => json_encode( $body ) );
}

return array(
	'date versions compare in the right order' => function () {
		T::ok( version_compare( '2026.12.18.2', '2026.12.18', '>' ), 'second release that day is newer' );
		T::ok( version_compare( '2026.12.19', '2026.12.18.9', '>' ), 'next day beats any same-day number' );
		T::ok( version_compare( '2027.1.4', '2026.12.18', '>' ), 'new year' );
		T::ok( version_compare( '2026.12.18', '0.1.0', '>' ), 'first release beats the old 0.1.0' );
		T::ok( version_compare( '2026.12.18-dev-pr7', '2026.12.18', '<' ), 'test zips never look newer' );
		T::same( '2026.12.18.2', Updater::version_from_tag( '2026.12.18.2' ) );
		T::same( '2026.12.18', Updater::version_from_tag( 'v2026.12.18' ) );
		T::same( null, Updater::version_from_tag( 'nightly' ) );
		T::same( null, Updater::version_from_tag( '2026.12.18-dev-pr7' ) );
	},

	'a release record gives version, page and zip' => function () {
		$r = Updater::parse_release( w3pie_upd_release() );
		T::same( '2026.12.18.2', $r['version'] );
		T::same( 'https://api.github.com/repos/pastorhudson/w3pie-games/releases/assets/12345', $r['package'] );
		T::same( 'https://github.com/pastorhudson/w3pie-games/releases/tag/2026.12.18.2', $r['url'] );
		T::same( null, Updater::parse_release( w3pie_upd_release( '2026.12.18', array( 'draft' => true ) ) ), 'drafts ignored' );
		T::same( null, Updater::parse_release( w3pie_upd_release( '2026.12.18', array( 'prerelease' => true ) ) ), 'pre-releases ignored' );
		T::same( null, Updater::parse_release( w3pie_upd_release( '2026.12.18', array( 'assets' => array() ) ) ), 'no zip, no update' );
		$elsewhere = w3pie_upd_release( '2026.12.18', array( 'assets' => array( array( 'name' => 'w3pie-games-2026.12.18.zip', 'url' => 'https://evil.test/a.zip' ) ) ) );
		T::same( null, Updater::parse_release( $elsewhere ), 'only this repository\'s files' );
		$odd_page = Updater::parse_release( w3pie_upd_release( '2026.12.18', array( 'html_url' => 'https://evil.test/' ) ) );
		T::same( 'https://github.com/pastorhudson/w3pie-games/releases', $odd_page['url'], 'odd page address replaced' );
		T::same( null, Updater::parse_release( 'nonsense' ) );
	},

	'WordPress is offered the newest release' => function () {
		w3pie_upd_reset();
		$GLOBALS['w3pie_test']['http'][] = w3pie_upd_ok( w3pie_upd_release() );
		$u     = new Updater( w3pie_upd_dir(), '2026.12.18' );
		$offer = $u->check( false, array( 'RequiresPHP' => '7.4' ), 'w3pie-games/w3pie-games.php' );
		T::same( '2026.12.18.2', $offer['version'] );
		T::same( 'w3pie-games', $offer['slug'] );
		T::same( 'https://api.github.com/repos/pastorhudson/w3pie-games/releases/assets/12345', $offer['package'] );
		$req = $GLOBALS['w3pie_test']['requests'][0];
		T::same( 'https://api.github.com/repos/pastorhudson/w3pie-games/releases/latest', $req['url'] );
		T::ok( ! isset( $req['args']['headers']['Authorization'] ), 'no token unless one is set' );
		T::same( 21600, $GLOBALS['w3pie_test']['transient_ttl'][ Updater::CACHE_KEY ], 'kept for six hours' );
		$again = $u->check( false, array(), 'w3pie-games/w3pie-games.php' );
		T::same( '2026.12.18.2', $again['version'] );
		T::same( 1, count( $GLOBALS['w3pie_test']['requests'] ), 'second check uses the cache' );
		T::same( 'other', $u->check( 'other', array(), 'hello/hello.php' ), 'other plugins left alone' );
		T::same( 'https://example.test/wp-content/plugins/w3pie-games/assets/icon/icon-128x128.png', $offer['icons']['1x'], 'icon for the Updates screen' );
		T::same( 'https://example.test/wp-content/plugins/w3pie-games/assets/icon/icon-256x256.png', $offer['icons']['2x'] );
	},

	'The icon files the updater and admin menu point to exist' => function () {
		$dir = W3PIE_GAMES_DIR . 'assets/icon/';
		foreach ( array( 128, 256 ) as $size ) {
			$info = getimagesize( $dir . "icon-{$size}x{$size}.png" );
			T::same( array( $size, $size ), array( $info[0], $info[1] ), "{$size}px icon" );
		}
		$menu = \W3PIE\Games\Crossword\Crossword::menu_icon();
		T::ok( 0 === strpos( $menu, 'data:image/svg+xml;base64,' ), 'menu icon is an inline SVG' );
		$svg = base64_decode( substr( $menu, strlen( 'data:image/svg+xml;base64,' ) ) );
		T::ok( false !== strpos( $svg, 'viewBox="0 0 20 20"' ), 'sized for the admin menu' );
		T::ok( false === strpos( $svg, 'stroke' ), 'filled shapes only, so WordPress can tint it' );
	},

	'GitHub failures are quiet and retried later' => function () {
		w3pie_upd_reset();
		$GLOBALS['w3pie_test']['http'][] = array( 'response' => array( 'code' => 404 ), 'headers' => array(), 'body' => '{}' );
		$u = new Updater( w3pie_upd_dir(), '2026.12.18' );
		T::same( false, $u->check( false, array(), 'w3pie-games/w3pie-games.php' ), 'no offer' );
		T::same( 3600, $GLOBALS['w3pie_test']['transient_ttl'][ Updater::CACHE_KEY ], 'asks again in an hour' );
		T::same( false, $u->check( false, array(), 'w3pie-games/w3pie-games.php' ) );
		T::same( 1, count( $GLOBALS['w3pie_test']['requests'] ), 'not asked again straight away' );
		w3pie_upd_reset();
		$GLOBALS['w3pie_test']['http'][] = new WP_Error( 'http', 'timed out' );
		T::same( false, $u->check( false, array(), 'w3pie-games/w3pie-games.php' ), 'network error' );
		w3pie_upd_reset();
		$GLOBALS['w3pie_test']['http'][] = array( 'response' => array( 'code' => 200 ), 'headers' => array(), 'body' => 'not json' );
		T::same( false, $u->check( false, array(), 'w3pie-games/w3pie-games.php' ), 'garbled answer' );
	},

	'a git checkout is never updated' => function () {
		w3pie_upd_reset();
		$GLOBALS['w3pie_test']['http'][] = w3pie_upd_ok( w3pie_upd_release() );
		$u = new Updater( w3pie_upd_dir( true ), '0.1.0' );
		T::ok( $u->is_checkout() );
		T::same( false, $u->check( false, array(), 'w3pie-games/w3pie-games.php' ) );
		T::same( 0, count( $GLOBALS['w3pie_test']['requests'] ), 'GitHub not even asked' );
	},

	'View details shows the release' => function () {
		w3pie_upd_reset();
		$GLOBALS['w3pie_test']['http'][] = w3pie_upd_ok( w3pie_upd_release() );
		$u    = new Updater( w3pie_upd_dir(), '2026.12.18' );
		$info = $u->details( false, 'plugin_information', (object) array( 'slug' => 'w3pie-games' ) );
		T::same( '2026.12.18.2', $info->version );
		T::ok( false !== strpos( $info->sections['changelog'], 'Add a printable PDF' ), 'release notes shown' );
		T::same( 'x', $u->details( 'x', 'plugin_information', (object) array( 'slug' => 'akismet' ) ), 'other plugins left alone' );
		T::same( 'x', $u->details( 'x', 'query_plugins', (object) array( 'slug' => 'w3pie-games' ) ) );
	},

	'the zip is fetched from where GitHub points, without the token' => function () {
		w3pie_upd_reset();
		$asset = 'https://api.github.com/repos/pastorhudson/w3pie-games/releases/assets/12345';
		$GLOBALS['w3pie_test']['http'][] = array(
			'response' => array( 'code' => 302 ),
			'headers'  => array( 'location' => 'https://objects.githubusercontent.com/signed?x=1' ),
			'body'     => '',
		);
		$u = new Updater( w3pie_upd_dir(), '2026.12.18' );
		T::same( '/tmp/w3pie-test-download.zip', $u->download( false, $asset ) );
		$req = $GLOBALS['w3pie_test']['requests'][0];
		T::same( $asset, $req['url'] );
		T::same( 0, $req['args']['redirection'], 'redirect looked up, not followed with the token' );
		T::same( 'application/octet-stream', $req['args']['headers']['Accept'] );
		T::same( array( 'https://objects.githubusercontent.com/signed?x=1' ), $GLOBALS['w3pie_test']['downloads'] );
		T::same( false, $u->download( false, 'https://downloads.wordpress.org/plugin/akismet.zip' ), 'other packages left to WordPress' );
		$GLOBALS['w3pie_test']['http'][] = array( 'response' => array( 'code' => 404 ), 'headers' => array(), 'body' => '' );
		T::ok( is_wp_error( $u->download( false, $asset ) ), 'missing file is an error' );
		$GLOBALS['w3pie_test']['http'][] = array( 'response' => array( 'code' => 302 ), 'headers' => array( 'location' => 'http://plain.test/x' ), 'body' => '' );
		T::ok( is_wp_error( $u->download( false, $asset ) ), 'only https' );
	},

	'the plugin keeps its folder name' => function () {
		$moves = array();
		$GLOBALS['wp_filesystem'] = new class( $moves ) {
			public $moves;
			public function __construct( &$moves ) { $this->moves = &$moves; }
			public function move( $from, $to ) { $this->moves[] = array( $from, $to ); return true; }
		};
		$u = new Updater( w3pie_upd_dir(), '2026.12.18' );
		$hook = array( 'plugin' => 'w3pie-games/w3pie-games.php' );
		T::same( '/tmp/up/w3pie-games/', $u->keep_folder( '/tmp/up/w3pie-games/', '/tmp/up', null, $hook ), 'right name kept' );
		T::same( '/tmp/up/w3pie-games/', $u->keep_folder( '/tmp/up/w3pie-games-main/', '/tmp/up', null, $hook ), 'renamed' );
		T::same( array( array( '/tmp/up/w3pie-games-main', '/tmp/up/w3pie-games' ) ), $GLOBALS['wp_filesystem']->moves );
		T::same( '/x/', $u->keep_folder( '/x/', '/tmp/up', null, array( 'plugin' => 'hello/hello.php' ) ), 'other plugins left alone' );
		unset( $GLOBALS['wp_filesystem'] );
	},
);
