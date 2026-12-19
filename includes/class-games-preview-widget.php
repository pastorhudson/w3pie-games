<?php
/**
 * Classic sidebar widget for the games preview. Loaded only when WordPress
 * has its widget classes. Block-based widget areas can use the block instead.
 *
 * @package W3PIE_Games
 */

namespace W3PIE\Games;

defined( 'ABSPATH' ) || exit;

/**
 * "W3PIE Games" widget.
 */
class Games_Preview_Widget extends \WP_Widget {

	public function __construct() {
		parent::__construct(
			'w3pie_games_preview',
			__( 'W3PIE Games', 'w3pie-games' ),
			array( 'description' => __( 'Today\'s call sign game and this week\'s crossword, with links to play.', 'w3pie-games' ) )
		);
	}

	/**
	 * Front end.
	 *
	 * @param array $args     Sidebar markup.
	 * @param array $instance Settings.
	 */
	public function widget( $args, $instance ) {
		$html = Plugin::instance()->games_preview()->render();
		if ( '' === $html ) {
			return;
		}
		$title = isset( $instance['title'] ) ? apply_filters( 'widget_title', $instance['title'], $instance, $this->id_base ) : '';
		echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme markup.
		if ( '' !== (string) $title ) {
			echo $args['before_title'] . esc_html( $title ) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme markup.
		}
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render().
		echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme markup.
	}

	/**
	 * Settings form.
	 *
	 * @param array $instance Settings.
	 */
	public function form( $instance ) {
		$title = isset( $instance['title'] ) ? $instance['title'] : __( 'Play W3PIE Games', 'w3pie-games' );
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title:', 'w3pie-games' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>" />
		</p>
		<?php
	}

	/**
	 * Save settings.
	 *
	 * @param array $new_instance New settings.
	 * @param array $old_instance Old settings.
	 * @return array
	 */
	public function update( $new_instance, $old_instance ) {
		return array( 'title' => isset( $new_instance['title'] ) ? sanitize_text_field( $new_instance['title'] ) : '' );
	}
}
