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
function get_posts( $args ) {
	$out = array();
	foreach ( $GLOBALS['w3pie_test']['posts'] as $id => $p ) {
		if ( $p['post_type'] === $args['post_type'] && in_array( $p['post_status'], (array) $args['post_status'], true ) ) {
			$out[] = $id;
		}
	}
	rsort( $out );
	return array_slice( $out, 0, isset( $args['posts_per_page'] ) ? $args['posts_per_page'] : 10 );
}
function shortcode_atts( $pairs, $atts ) { return array_merge( $pairs, array_intersect_key( (array) $atts, $pairs ) ); }
