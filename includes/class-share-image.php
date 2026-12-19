<?php
/**
 * Share pictures: the picture and text that show when a game's link is
 * posted to Facebook, Discord, Slack, X or a text message.
 *
 * @package W3PIE_Games
 */

namespace W3PIE\Games;

use W3PIE\Games\Crossword\Crossword;

defined( 'ABSPATH' ) || exit;

/**
 * Adds Open Graph and Twitter card tags on pages that show a game.
 *
 * When an SEO plugin that writes these tags is active (Yoast SEO, Rank Math,
 * All in One SEO, Jetpack), the game's picture goes through that plugin's
 * own filters instead, so the page doesn't get two sets of tags. SEOPress
 * and The SEO Framework have no simple filter for this, so with them the
 * plugin adds nothing and their own settings decide the picture.
 */
class Share_Image {

	const WIDTH  = 1200;
	const HEIGHT = 630;

	/**
	 * Picture file and words for each game.
	 *
	 * @return array
	 */
	public static function games() {
		return array(
			'crossword' => array(
				'file'        => 'crossword.png',
				'alt'         => __( 'W3PIE Games: Weekly Ham Exam Crossword', 'w3pie-games' ),
				'description' => __( 'A weekly crossword from the FCC Technician, General and Extra exam question pools. A new puzzle every week.', 'w3pie-games' ),
			),
			'callsign'  => array(
				'file'        => 'callsign.png',
				'alt'         => __( 'W3PIE Games: Call Sign of the Day', 'w3pie-games' ),
				'description' => __( 'Name the club member\'s call sign in six tries. A new member every day.', 'w3pie-games' ),
			),
		);
	}

	/**
	 * Register hooks.
	 */
	public function hooks() {
		add_action( 'wp', array( $this, 'setup' ) );
	}

	/**
	 * Once WordPress knows which page this is, add the tags the right way.
	 */
	public function setup() {
		if ( is_admin() || is_feed() ) {
			return;
		}
		$game = $this->current_game();
		if ( ! $game ) {
			return;
		}
		$image = self::image_url( $game );
		switch ( self::seo_plugin() ) {
			case 'yoast':
				add_filter( 'wpseo_opengraph_image', function () use ( $image ) {
					return $image;
				}, 20 );
				add_filter( 'wpseo_twitter_image', function () use ( $image ) {
					return $image;
				}, 20 );
				add_action( 'wpseo_add_opengraph_images', function ( $images ) use ( $image ) {
					if ( is_object( $images ) && method_exists( $images, 'add_image' ) ) {
						$images->add_image( array( 'url' => $image, 'width' => self::WIDTH, 'height' => self::HEIGHT ) );
					}
				} );
				break;
			case 'rankmath':
				add_filter( 'rank_math/opengraph/facebook/image', function () use ( $image ) {
					return $image;
				}, 20 );
				add_filter( 'rank_math/opengraph/twitter/image', function () use ( $image ) {
					return $image;
				}, 20 );
				break;
			case 'aioseo':
				add_filter( 'aioseo_facebook_tags', function ( $tags ) use ( $image ) {
					$tags['og:image']        = $image;
					$tags['og:image:width']  = self::WIDTH;
					$tags['og:image:height'] = self::HEIGHT;
					return $tags;
				}, 20 );
				add_filter( 'aioseo_twitter_tags', function ( $tags ) use ( $image ) {
					$tags['twitter:image'] = $image;
					$tags['twitter:card']  = 'summary_large_image';
					return $tags;
				}, 20 );
				break;
			case 'jetpack':
				add_filter( 'jetpack_open_graph_tags', function ( $tags ) use ( $image ) {
					$tags['og:image']        = $image;
					$tags['og:image:width']  = self::WIDTH;
					$tags['og:image:height'] = self::HEIGHT;
					$tags['twitter:image']   = $image;
					$tags['twitter:card']    = 'summary_large_image';
					return $tags;
				}, 20 );
				break;
			case 'other':
				break;
			default:
				add_action( 'wp_head', array( $this, 'print_tags' ), 1 );
		}
	}

	/**
	 * Which SEO plugin writes the share tags, if any.
	 *
	 * @return string yoast, rankmath, aioseo, jetpack, other or ''.
	 */
	public static function seo_plugin() {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return 'yoast';
		}
		if ( class_exists( 'RankMath' ) || defined( 'RANK_MATH_VERSION' ) ) {
			return 'rankmath';
		}
		if ( defined( 'AIOSEO_VERSION' ) ) {
			return 'aioseo';
		}
		if ( defined( 'SEOPRESS_VERSION' ) || defined( 'THE_SEO_FRAMEWORK_VERSION' ) ) {
			return 'other';
		}
		if ( class_exists( 'Jetpack' ) && function_exists( 'apply_filters' ) && apply_filters( 'jetpack_enable_open_graph', false ) ) {
			return 'jetpack';
		}
		return '';
	}

	/**
	 * The game on the page being shown, or ''.
	 *
	 * @return string
	 */
	public function current_game() {
		if ( is_post_type_archive( Crossword::POST_TYPE ) ) {
			return 'crossword';
		}
		if ( ! is_singular() ) {
			return '';
		}
		$post = get_queried_object();
		if ( ! $post || empty( $post->post_type ) ) {
			return '';
		}
		return self::game_in( $post->post_type, (string) $post->post_content );
	}

	/**
	 * The game a post shows. The call sign game wins when a page has both.
	 *
	 * @param string $post_type Post type.
	 * @param string $content   Post content.
	 * @return string crossword, callsign or ''.
	 */
	public static function game_in( $post_type, $content ) {
		if ( false !== strpos( $content, '<!-- wp:w3pie/callsign' ) || false !== strpos( $content, '[w3pie_callsign' ) ) {
			return 'callsign';
		}
		if ( Crossword::POST_TYPE === $post_type ) {
			return 'crossword';
		}
		if ( preg_match( '#<!-- wp:w3pie/crossword(?:-archive)?[\s/]|\[w3pie_crossword(?:_archive)?[\s\]]#', $content ) ) {
			return 'crossword';
		}
		return '';
	}

	/**
	 * Address of a game's share picture. Other code can change it with the
	 * w3pie_games_share_image filter.
	 *
	 * @param string $game crossword or callsign.
	 * @return string
	 */
	public static function image_url( $game ) {
		$games = self::games();
		$url   = W3PIE_GAMES_URL . 'assets/share/' . $games[ $game ]['file'] . '?ver=' . rawurlencode( W3PIE_GAMES_VERSION );
		return (string) apply_filters( 'w3pie_games_share_image', $url, $game );
	}

	/**
	 * The tags for a game's page, as property => content pairs.
	 *
	 * @param string $game  crossword or callsign.
	 * @param string $title Page title.
	 * @param string $url   Page address.
	 * @param string $site  Site name.
	 * @return array
	 */
	public static function tags( $game, $title, $url, $site ) {
		$g     = self::games()[ $game ];
		$image = self::image_url( $game );
		$tags  = array(
			'og:type'             => 'website',
			'og:site_name'        => $site,
			'og:title'            => $title,
			'og:description'      => $g['description'],
			'og:url'              => $url,
			'og:image'            => $image,
			'og:image:width'      => (string) self::WIDTH,
			'og:image:height'     => (string) self::HEIGHT,
			'og:image:type'       => 'image/png',
			'og:image:alt'        => $g['alt'],
			'twitter:card'        => 'summary_large_image',
			'twitter:title'       => $title,
			'twitter:description' => $g['description'],
			'twitter:image'       => $image,
			'twitter:image:alt'   => $g['alt'],
		);
		if ( '' === $url ) {
			unset( $tags['og:url'] );
		}
		return $tags;
	}

	/**
	 * Print the tags in the page head, when no SEO plugin writes them.
	 */
	public function print_tags() {
		$game = $this->current_game();
		if ( ! $game ) {
			return;
		}
		$url = is_post_type_archive( Crossword::POST_TYPE ) ? get_post_type_archive_link( Crossword::POST_TYPE ) : get_permalink( get_queried_object_id() );
		$out = "\n<!-- W3PIE Games share picture -->\n";
		foreach ( self::tags( $game, wp_get_document_title(), (string) $url, get_bloginfo( 'name' ) ) as $property => $content ) {
			$attr = 0 === strpos( $property, 'twitter:' ) ? 'name' : 'property';
			$out .= '<meta ' . $attr . '="' . esc_attr( $property ) . '" content="' . esc_attr( $content ) . "\" />\n";
		}
		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each value escaped above.
	}
}
