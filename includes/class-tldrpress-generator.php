<?php
/**
 * Summary generator service.
 *
 * @package TLDRPress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Coordinates post summary generation.
 */
class TLDRPress_Generator {
	/**
	 * Settings.
	 *
	 * @var TLDRPress_Settings
	 */
	private $settings;

	/**
	 * Provider.
	 *
	 * @var TLDRPress_AI_Provider_Interface
	 */
	private $provider;

	/**
	 * Constructor.
	 *
	 * @param TLDRPress_Settings              $settings Settings.
	 * @param TLDRPress_AI_Provider_Interface $provider Provider.
	 */
	public function __construct( TLDRPress_Settings $settings, TLDRPress_AI_Provider_Interface $provider ) {
		$this->settings = $settings;
		$this->provider = apply_filters( 'tldrpress_ai_provider', $provider, $settings );

		add_action( 'transition_post_status', array( $this, 'maybe_auto_generate' ), 10, 3 );
		add_action( 'tldrpress_generate_post_summary_event', array( $this, 'generate_scheduled_summary' ) );
	}

	/**
	 * Auto-generate when a post is first published.
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public function maybe_auto_generate( $new_status, $old_status, $post ) {
		if ( 'publish' !== $new_status || 'publish' === $old_status || 'post' !== $post->post_type ) {
			return;
		}

		if ( ! $this->settings->get( 'auto_generate' ) || get_post_meta( $post->ID, '_tldrpress_summary', true ) ) {
			return;
		}

		if ( ! wp_next_scheduled( 'tldrpress_generate_post_summary_event', array( $post->ID ) ) ) {
			wp_schedule_single_event( time() + 10, 'tldrpress_generate_post_summary_event', array( $post->ID ) );
		}
	}

	/**
	 * Generate a scheduled summary.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function generate_scheduled_summary( $post_id ) {
		$post_id = absint( $post_id );

		if ( $post_id && ! get_post_meta( $post_id, '_tldrpress_summary', true ) ) {
			$this->generate_for_post( $post_id );
		}
	}

	/**
	 * Generate and store post summary.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $args Generation args.
	 * @return string|WP_Error
	 */
	public function generate_for_post( $post_id, array $args = array() ) {
		$post = get_post( $post_id );

		if ( ! $post || 'post' !== $post->post_type ) {
			return new WP_Error( 'tldrpress_invalid_post', __( 'Invalid post.', 'tldrpress' ) );
		}

		$type   = isset( $args['type'] ) ? sanitize_key( $args['type'] ) : $this->settings->get( 'default_summary_type' );
		$length = isset( $args['length'] ) ? sanitize_key( $args['length'] ) : $this->settings->get( 'default_summary_length' );

		$result = $this->provider->generate_summary(
			$post->post_content,
			apply_filters(
				'tldrpress_generation_args',
				array(
					'post_id' => $post_id,
					'type'    => $type,
					'length'  => $length,
				),
				$post
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		update_post_meta( $post_id, '_tldrpress_summary', $result );
		update_post_meta( $post_id, '_tldrpress_summary_type', $type );
		update_post_meta( $post_id, '_tldrpress_summary_length', $length );
		update_post_meta( $post_id, '_tldrpress_generated_at', current_time( 'mysql' ) );

		do_action( 'tldrpress_summary_generated', $post_id, $result, $type, $length );

		return $result;
	}
}