<?php
/**
 * Plugin settings with their defaults.
 *
 * @package Damgora
 */

namespace Damgora;

defined( 'ABSPATH' ) || exit;

class Settings {

	const OPTION = 'damgora_settings';

	public static function all() {
		$defaults = array(
			'base_url'    => '',
			'caption'     => __( 'Is this current? Scan', 'damgora' ),
			'contact'     => '',
			'delete_data' => 0,
		);
		return array_merge( $defaults, (array) get_option( self::OPTION, array() ) );
	}

	public static function get( $key ) {
		$all = self::all();
		return $all[ $key ];
	}

	/** Address that goes on paper. It must keep answering for as long as the paper exists. */
	public static function base_url() {
		$url = self::get( 'base_url' );
		return trailingslashit( $url ? $url : home_url( '/' ) );
	}

	/** A query argument works with every permalink structure, so changing that setting cannot break printed codes. */
	public static function check_url( $code ) {
		return self::base_url() . '?dgr=' . $code;
	}

	public static function latest_url( $key ) {
		return home_url( '/?dgrd=' . $key );
	}

	public static function sanitize( $input ) {
		$input = (array) $input;
		$url   = isset( $input['base_url'] ) ? esc_url_raw( trim( $input['base_url'] ), array( 'http', 'https' ) ) : '';
		return array(
			'base_url'    => $url,
			'caption'     => isset( $input['caption'] ) ? mb_substr( sanitize_text_field( $input['caption'] ), 0, 40 ) : '',
			'contact'     => isset( $input['contact'] ) ? sanitize_text_field( $input['contact'] ) : '',
			'delete_data' => empty( $input['delete_data'] ) ? 0 : 1,
		);
	}

	public static function capability() {
		/**
		 * Who may manage documents. Editors and administrators by default.
		 *
		 * @param string $capability WordPress capability.
		 */
		return apply_filters( 'damgora_capability', 'edit_others_pages' );
	}
}
