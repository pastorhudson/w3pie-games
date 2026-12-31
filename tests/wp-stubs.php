<?php
/**
 * Minimal WordPress stand-ins for tests. Only what the tested code calls.
 */

$GLOBALS['w3pie_test'] = array(
	'options'   => array(),
	'posts'     => array(), // id => ['post_type', 'post_status', 'meta' => []].
	'current'   => 0,
	'enqueued'  => array(),
	'can'       => false,
);

function __( $s ) { return $s; }
function esc_html__( $s ) { return htmlspecialchars( $s, ENT_QUOTES, 'UTF-8' ); }
function esc_html_e( $s ) { echo esc_html__( $s ); }
function esc_attr_e( $s ) { echo esc_attr( $s ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function sanitize_html_class( $s ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $s ); }
function wp_json_encode( $v ) { return json_encode( $v ); }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['w3pie_test']['options'] ) ? $GLOBALS['w3pie_test']['options'][ $k ] : $d; }
function wp_date( $fmt, $ts ) { return gmdate( $fmt, $ts ); }
function wp_timezone() { return new DateTimeZone( 'America/New_York' ); }
function wp_enqueue_style( $h ) { $GLOBALS['w3pie_test']['enqueued'][] = $h; }
function wp_enqueue_script( $h ) { $GLOBALS['w3pie_test']['enqueued'][] = $h; }
function get_the_ID() { return $GLOBALS['w3pie_test']['current']; }
function get_post_type( $id ) { return isset( $GLOBALS['w3pie_test']['posts'][ $id ] ) ? $GLOBALS['w3pie_test']['posts'][ $id ]['post_type'] : false; }
function get_post_status( $id ) { return isset( $GLOBALS['w3pie_test']['posts'][ $id ] ) ? $GLOBALS['w3pie_test']['posts'][ $id ]['post_status'] : false; }
function get_post_meta( $id, $key, $single = false ) {
	$p = isset( $GLOBALS['w3pie_test']['posts'][ $id ] ) ? $GLOBALS['w3pie_test']['posts'][ $id ] : null;
	return $p && isset( $p['meta'][ $key ] ) ? $p['meta'][ $key ] : '';
}
function current_user_can( $cap ) { return $GLOBALS['w3pie_test']['can']; }
function w3pie_test_meta_match( $meta, $clause ) {
	if ( ! isset( $meta[ $clause['key'] ] ) ) {
		return false;
	}
	$have = (string) $meta[ $clause['key'] ];
	$want = (string) $clause['value'];
	switch ( isset( $clause['compare'] ) ? $clause['compare'] : '=' ) {
		case '<':
			return strcmp( $have, $want ) < 0;
		case '<=':
			return strcmp( $have, $want ) <= 0;
		default:
			return $have === $want;
	}
}
function get_posts( $args ) {
	$clauses = array();
	if ( isset( $args['meta_key'], $args['meta_value'] ) ) {
		$clauses['_'] = array( 'key' => $args['meta_key'], 'value' => $args['meta_value'] );
	}
	if ( isset( $args['meta_query'] ) ) {
		foreach ( $args['meta_query'] as $name => $clause ) {
			if ( is_array( $clause ) ) {
				$clauses[ $name ] = $clause;
			}
		}
	}
	$skip = isset( $args['post__not_in'] ) ? $args['post__not_in'] : array();
	$out  = array();
	foreach ( $GLOBALS['w3pie_test']['posts'] as $id => $p ) {
		if ( $p['post_type'] !== $args['post_type'] || ! in_array( $p['post_status'], (array) $args['post_status'], true ) || in_array( $id, $skip, true ) ) {
			continue;
		}
		foreach ( $clauses as $clause ) {
			if ( ! w3pie_test_meta_match( isset( $p['meta'] ) ? $p['meta'] : array(), $clause ) ) {
				continue 2;
			}
		}
		$out[] = $id;
	}
	if ( isset( $args['orderby'] ) && is_array( $args['orderby'] ) ) {
		$by  = $clauses[ key( $args['orderby'] ) ]['key'];
		$all = $GLOBALS['w3pie_test']['posts'];
		usort( $out, function ( $a, $b ) use ( $by, $all ) {
			return strcmp( $all[ $b ]['meta'][ $by ], $all[ $a ]['meta'][ $by ] );
		} );
	} elseif ( isset( $args['orderby'] ) && 'date' === $args['orderby'] ) {
		$all = $GLOBALS['w3pie_test']['posts'];
		usort( $out, function ( $a, $b ) use ( $all ) {
			$da = isset( $all[ $a ]['post_date'] ) ? $all[ $a ]['post_date'] : '';
			$db = isset( $all[ $b ]['post_date'] ) ? $all[ $b ]['post_date'] : '';
			return strcmp( $db, $da ) ?: $b - $a;
		} );
	} else {
		rsort( $out );
	}
	return array_slice( $out, 0, isset( $args['posts_per_page'] ) ? $args['posts_per_page'] : 10 );
}
class WP_Error {
	public $code;
	public $message;
	public function __construct( $code = '', $message = '' ) { $this->code = $code; $this->message = $message; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function wp_slash( $v ) { return $v; }
function wp_unslash( $v ) { return $v; }
function add_option( $k, $v ) {
	if ( array_key_exists( $k, $GLOBALS['w3pie_test']['options'] ) ) {
		return false;
	}
	$GLOBALS['w3pie_test']['options'][ $k ] = $v;
	return true;
}
function delete_option( $k ) { unset( $GLOBALS['w3pie_test']['options'][ $k ] ); return true; }
function do_action() {}
function w3pie_test_save_post( $post ) {
	$id   = isset( $post['ID'] ) ? (int) $post['ID'] : ( $GLOBALS['w3pie_test']['posts'] ? max( array_keys( $GLOBALS['w3pie_test']['posts'] ) ) + 1 : 1 );
	$have = isset( $GLOBALS['w3pie_test']['posts'][ $id ] ) ? $GLOBALS['w3pie_test']['posts'][ $id ] : array( 'meta' => array() );
	foreach ( array( 'post_type', 'post_status', 'post_title', 'post_date', 'post_date_gmt' ) as $k ) {
		if ( isset( $post[ $k ] ) ) {
			$have[ $k ] = $post[ $k ];
		}
	}
	$GLOBALS['w3pie_test']['posts'][ $id ] = $have;
	return $id;
}
function wp_insert_post( $post ) { return w3pie_test_save_post( $post ); }
function wp_update_post( $post ) { return w3pie_test_save_post( $post ); }
function update_post_meta( $id, $key, $value ) { $GLOBALS['w3pie_test']['posts'][ $id ]['meta'][ $key ] = $value; return true; }
function wp_trash_post( $id ) { $GLOBALS['w3pie_test']['posts'][ $id ]['post_status'] = 'trash'; }
function wp_publish_post( $id ) { $GLOBALS['w3pie_test']['posts'][ $id ]['post_status'] = 'publish'; }
function shortcode_atts( $pairs, $atts ) { return array_merge( $pairs, array_intersect_key( (array) $atts, $pairs ) ); }
function home_url( $path = '' ) { return 'https://example.test' . $path; }
function add_query_arg( $key, $value, $url ) { return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . rawurlencode( $key ) . '=' . rawurlencode( (string) $value ); }
function wp_parse_url( $url, $part = -1 ) { return parse_url( $url, $part ); }
function attachment_url_to_postid( $url ) { return isset( $GLOBALS['w3pie_test']['attachments_by_url'][ $url ] ) ? $GLOBALS['w3pie_test']['attachments_by_url'][ $url ] : 0; }
function get_theme_mod( $name ) { return isset( $GLOBALS['w3pie_test']['theme_mods'][ $name ] ) ? $GLOBALS['w3pie_test']['theme_mods'][ $name ] : false; }
function get_attached_file( $id ) { return isset( $GLOBALS['w3pie_test']['files'][ $id ] ) ? $GLOBALS['w3pie_test']['files'][ $id ] : false; }
function plugin_basename( $file ) { return basename( dirname( $file ) ) . '/' . basename( $file ); }
function plugins_url( $path = '', $plugin = '' ) { return 'https://example.test/wp-content/plugins/' . basename( dirname( $plugin ) ) . '/' . ltrim( $path, '/' ); }
function get_site_transient( $k ) { return isset( $GLOBALS['w3pie_test']['transients'][ $k ] ) ? $GLOBALS['w3pie_test']['transients'][ $k ] : false; }
function set_site_transient( $k, $v, $ttl = 0 ) { $GLOBALS['w3pie_test']['transients'][ $k ] = $v; $GLOBALS['w3pie_test']['transient_ttl'][ $k ] = $ttl; return true; }
function delete_site_transient( $k ) { unset( $GLOBALS['w3pie_test']['transients'][ $k ] ); return true; }
/** Records each request and answers from the queue in $GLOBALS['w3pie_test']['http']. */
function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['w3pie_test']['requests'][] = array( 'url' => $url, 'args' => $args );
	$next = array_shift( $GLOBALS['w3pie_test']['http'] );
	return null === $next ? new WP_Error( 'http', 'no answer queued' ) : $next;
}
function wp_remote_retrieve_response_code( $r ) { return is_array( $r ) && isset( $r['response']['code'] ) ? $r['response']['code'] : ''; }
function wp_remote_retrieve_body( $r ) { return is_array( $r ) && isset( $r['body'] ) ? $r['body'] : ''; }
function wp_remote_retrieve_header( $r, $h ) { return is_array( $r ) && isset( $r['headers'][ $h ] ) ? $r['headers'][ $h ] : ''; }
function trailingslashit( $s ) { return rtrim( $s, '/\\' ) . '/'; }
function untrailingslashit( $s ) { return rtrim( $s, '/\\' ); }
function download_url( $url, $timeout = 300 ) { $GLOBALS['w3pie_test']['downloads'][] = $url; return '/tmp/w3pie-test-download.zip'; }
function update_option( $k, $v ) { $GLOBALS['w3pie_test']['options'][ $k ] = $v; return true; }
function wp_timezone_string() { return 'America/New_York'; }
function rest_url( $path = '' ) { return 'https://example.test/wp-json/' . ltrim( $path, '/' ); }
function get_post( $id ) {
	$p = isset( $GLOBALS['w3pie_test']['posts'][ $id ] ) ? $GLOBALS['w3pie_test']['posts'][ $id ] : null;
	return $p ? (object) array_merge( array( 'ID' => $id, 'post_content' => '', 'post_status' => 'publish' ), $p ) : null;
}
function wp_is_post_revision( $id ) { return false; }
function wp_is_post_autosave( $id ) { return false; }
if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}
function add_action( $hook, $cb, $priority = 10, $args = 1 ) { $GLOBALS['w3pie_test']['actions'][] = array( $hook, $cb ); return true; }
function add_submenu_page( $parent, $page_title, $menu_title, $cap, $slug, $cb = '', $position = null ) {
	$GLOBALS['w3pie_test']['submenus'][] = compact( 'parent', 'page_title', 'menu_title', 'cap', 'slug', 'position' );
	return 'w3pie-games_page_' . $slug;
}
function get_post_types( $args = array() ) { return array( 'post' => 'post', 'page' => 'page', 'attachment' => 'attachment', 'w3pie_crossword' => 'w3pie_crossword' ); }
function get_permalink( $id ) { return 'https://example.test/?p=' . (int) $id; }
/** Stand-in for $wpdb: records the query and returns queued rows. */
class W3PIE_Test_DB {
	public $posts = 'wp_posts';
	public $queries = array();
	public $rows = array();
	public function esc_like( $s ) { return addcslashes( $s, '_%\\' ); }
	public function prepare( $sql, $args ) { $this->queries[] = array( $sql, $args ); return $sql; }
	/** @var array Rows by a text the query looks for, e.g. 'w3pie/crossword-archive'. */
	public $rows_for = array();
	public function get_results( $sql, $output ) {
		$last = end( $this->queries );
		foreach ( $this->rows_for as $needle => $rows ) {
			foreach ( (array) $last[1] as $arg ) {
				if ( false !== strpos( stripslashes( (string) $arg ), $needle ) ) {
					return $rows;
				}
			}
		}
		return $this->rows_for ? array() : $this->rows;
	}
}
function apply_filters( $hook, $value ) { return isset( $GLOBALS['w3pie_test']['filters'][ $hook ] ) ? call_user_func_array( $GLOBALS['w3pie_test']['filters'][ $hook ], array_slice( func_get_args(), 1 ) ) : $value; }
function is_post_type_archive( $t = '' ) { return ! empty( $GLOBALS['w3pie_test']['archive'] ); }
function is_singular() { return ! empty( $GLOBALS['w3pie_test']['queried'] ); }
function get_queried_object() { return isset( $GLOBALS['w3pie_test']['queried'] ) ? $GLOBALS['w3pie_test']['queried'] : null; }
function get_queried_object_id() { return isset( $GLOBALS['w3pie_test']['queried'] ) ? $GLOBALS['w3pie_test']['queried']->ID : 0; }
function wp_get_document_title() { return 'Call Sign "Wordle" &#8211; W3PIE'; }
function get_bloginfo( $k ) { return 'W3PIE'; }
function get_post_type_archive_link( $t ) { return 'https://example.test/crosswords/'; }
function get_the_title( $id ) { return isset( $GLOBALS["w3pie_test"]["posts"][ $id ]["post_title"] ) ? $GLOBALS["w3pie_test"]["posts"][ $id ]["post_title"] : ""; }

// Games preview embed.
function wp_print_styles( $handles = array() ) {
	$GLOBALS['w3pie_test']['printed_styles'] = (array) $handles;
	echo '<!-- styles: ' . implode( ' ', (array) $handles ) . ' -->';
}
function wp_print_scripts( $handles = array() ) {
	$GLOBALS['w3pie_test']['printed_scripts'] = (array) $handles;
	echo '<!-- scripts: ' . implode( ' ', (array) $handles ) . ' -->';
}
function sanitize_text_field( $s ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $s ) ) ); }
function esc_attr__( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_textarea( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }

function wp_verify_nonce( $nonce, $action ) { return $nonce === $action; }
