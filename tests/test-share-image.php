<?php
use W3PIE\Games\Share_Image;

return array(
	'pages with a game are found' => function () {
		T::same( 'crossword', Share_Image::game_in( 'w3pie_crossword', '' ), 'a crossword puzzle' );
		T::same( 'callsign', Share_Image::game_in( 'page', '<!-- wp:w3pie/callsign /-->' ), 'call sign block' );
		T::same( 'callsign', Share_Image::game_in( 'page', 'Play: [w3pie_callsign]' ), 'call sign shortcode' );
		T::same( 'crossword', Share_Image::game_in( 'page', '<!-- wp:w3pie/crossword {"puzzleId":3} /-->' ), 'crossword block' );
		T::same( 'crossword', Share_Image::game_in( 'page', '<!-- wp:w3pie/crossword-archive /-->' ), 'archive block' );
		T::same( 'crossword', Share_Image::game_in( 'post', '[w3pie_crossword id="9"]' ), 'crossword shortcode' );
		T::same( 'callsign', Share_Image::game_in( 'page', '[w3pie_crossword] [w3pie_callsign]' ), 'both: the call sign game' );
		T::same( '', Share_Image::game_in( 'page', '<p>Net schedule</p>' ), 'other pages untouched' );
		T::same( '', Share_Image::game_in( 'page', '<!-- wp:w3pie/crosswordish /-->' ), 'look-alike block name' );
	},

	'the pictures ship with the plugin' => function () {
		foreach ( Share_Image::games() as $game => $g ) {
			$file = W3PIE_GAMES_DIR . 'assets/share/' . $g['file'];
			T::ok( is_file( $file ), "$game picture exists" );
			$size = getimagesize( $file );
			T::same( array( 1200, 630 ), array( $size[0], $size[1] ), "$game picture is 1200x630" );
			T::same( 'image/png', $size['mime'] );
			T::ok( filesize( $file ) < 300000, "$game picture is small enough to load fast" );
		}
	},

	'tags for a game page' => function () {
		$t = Share_Image::tags( 'callsign', 'W3PIE Call Sign Wordle &#8211; W3PIE', 'https://example.test/wordle/', 'W3PIE' );
		T::same( 'https://example.test/wp-content/plugins/w3pie-games/assets/share/callsign.png?ver=test', $t['og:image'] );
		T::same( $t['og:image'], $t['twitter:image'] );
		T::same( 'summary_large_image', $t['twitter:card'] );
		T::same( '1200', $t['og:image:width'] );
		T::same( '630', $t['og:image:height'] );
		T::same( 'https://example.test/wordle/', $t['og:url'] );
		T::ok( '' !== $t['og:description'] && '' !== $t['og:image:alt'] );
		$c = Share_Image::tags( 'crossword', 'Crossword', '', 'W3PIE' );
		T::ok( false !== strpos( $c['og:image'], 'crossword.png' ) );
		T::ok( ! isset( $c['og:url'] ), 'no empty address' );
	},

	'the picture can be swapped with a filter' => function () {
		$GLOBALS['w3pie_test']['filters']['w3pie_games_share_image'] = function ( $url, $game ) {
			return 'https://example.test/custom-' . $game . '.png';
		};
		T::same( 'https://example.test/custom-crossword.png', Share_Image::image_url( 'crossword' ) );
		unset( $GLOBALS['w3pie_test']['filters']['w3pie_games_share_image'] );
	},

	'no SEO plugin here, so the plugin writes its own tags' => function () {
		T::same( '', Share_Image::seo_plugin() );
	},

	'the page head gets escaped tags on a game page only' => function () {
		$share = new Share_Image();
		$GLOBALS['w3pie_test']['queried'] = (object) array( 'ID' => 12, 'post_type' => 'page', 'post_content' => '<!-- wp:w3pie/callsign /-->' );
		ob_start();
		$share->print_tags();
		$html = ob_get_clean();
		T::ok( false !== strpos( $html, '<meta property="og:image" content="https://example.test/wp-content/plugins/w3pie-games/assets/share/callsign.png?ver=test" />' ), 'og:image' );
		T::ok( false !== strpos( $html, '<meta name="twitter:card" content="summary_large_image" />' ), 'twitter card uses name=' );
		T::ok( false !== strpos( $html, 'content="Call Sign &quot;Wordle&quot;' ), 'title escaped' );
		T::ok( false !== strpos( $html, '<meta property="og:url" content="https://example.test/?p=12" />' ), 'page address' );
		$GLOBALS['w3pie_test']['queried'] = (object) array( 'ID' => 13, 'post_type' => 'page', 'post_content' => '<p>Repeaters</p>' );
		ob_start();
		$share->print_tags();
		T::same( '', ob_get_clean(), 'nothing on other pages' );
		unset( $GLOBALS['w3pie_test']['queried'] );
		$GLOBALS['w3pie_test']['archive'] = true;
		ob_start();
		$share->print_tags();
		$html = ob_get_clean();
		T::ok( false !== strpos( $html, 'crossword.png' ) && false !== strpos( $html, 'https://example.test/crosswords/' ), 'crossword archive' );
		unset( $GLOBALS['w3pie_test']['archive'] );
	},
);
