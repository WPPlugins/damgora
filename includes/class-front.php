<?php
/**
 * Everything visitors see: the status page, the permanent link and the shortcode.
 *
 * @package Damgora
 */

namespace Damgora;

defined( 'ABSPATH' ) || exit;

class Front {

	public static function register() {
		add_action( 'template_redirect', array( __CLASS__, 'route' ), 0 );
		add_shortcode( 'damgora', array( __CLASS__, 'shortcode' ) );
	}

	public static function route() {
		// phpcs:disable WordPress.Security.NonceVerification -- Public, read-only addresses.
		if ( isset( $_GET['dgr'] ) && is_string( $_GET['dgr'] ) ) {
			self::status_page( self::clean_code( sanitize_text_field( wp_unslash( $_GET['dgr'] ) ) ) );
		}
		if ( isset( $_GET['dgrd'] ) && is_string( $_GET['dgrd'] ) ) {
			self::latest_file( self::clean_code( sanitize_text_field( wp_unslash( $_GET['dgrd'] ) ) ) );
		}
		// phpcs:enable
	}

	private static function clean_code( $code ) {
		return substr( preg_replace( '/[^A-Z0-9]/', '', strtoupper( $code ) ), 0, 16 );
	}

	/** A cached answer could call an old copy "current", so no layer may store these responses. */
	private static function no_cache() {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Shared convention of cache plugins.
		}
		nocache_headers();
		header( 'X-LiteSpeed-Cache-Control: no-cache' );
		header( 'X-Robots-Tag: noindex, nofollow' );
	}

	private static function status_page( $code ) {
		$version  = $code ? Store::version_by_code( $code ) : null;
		$document = $version ? Store::document( $version->document_id ) : null;
		$status   = $document ? Store::status( $document, $version ) : 'unknown';
		$current  = $document && $document->current_version ? Store::version( $document->current_version ) : null;

		if ( in_array( $status, array( 'current', 'outdated', 'withdrawn' ), true ) && ! current_user_can( Settings::capability() ) ) {
			Store::count_scan( $version->id, 'current' === $status );
		}

		self::no_cache();
		status_header( 'unknown' === $status ? 404 : 200 );
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		$contact = Settings::get( 'contact' );
		require DAMGORA_DIR . 'includes/view-status.php';
		exit;
	}

	private static function latest_file( $key ) {
		$document = $key ? Store::document_by_key( $key ) : null;
		$version  = $document && $document->current_version && ! $document->withdrawn_at ? Store::version( $document->current_version ) : null;
		self::no_cache();
		if ( ! $version || ! is_file( Store::path( $version->public_file ) ) ) {
			wp_die(
				esc_html( $document && $document->withdrawn_at ? __( 'This document has been withdrawn.', 'damgora' ) : __( 'Document not found.', 'damgora' ) ),
				'',
				array( 'response' => $document && $document->withdrawn_at ? 410 : 404 )
			);
		}
		self::send_pdf( $version->public_file, $document->title . ' v' . $version->number );
	}

	/** Streams a stored PDF and ends the request. */
	public static function send_pdf( $relative, $name ) {
		$path = Store::path( $relative );
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		$file  = sanitize_file_name( $name ) . '.pdf';
		$ascii = sanitize_file_name( remove_accents( $name ) );
		$ascii = preg_replace( '/[^A-Za-z0-9._-]/', '', $ascii );
		header( 'Content-Type: application/pdf' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'Content-Disposition: inline; filename="' . ( $ascii ? $ascii : 'document' ) . '.pdf"; filename*=UTF-8\'\'' . rawurlencode( $file ) );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Streaming a local file.
		exit;
	}

	/** [damgora id="3" text="Price list"] prints a link that always opens the current version. */
	public static function shortcode( $atts ) {
		$atts     = shortcode_atts(
			array(
				'id'   => 0,
				'text' => '',
			),
			$atts,
			'damgora'
		);
		$document = Store::document( (int) $atts['id'] );
		if ( ! $document || ! $document->current_version || $document->withdrawn_at ) {
			return '';
		}
		return sprintf( '<a class="damgora-link" href="%s">%s</a>', esc_url( Settings::latest_url( $document->doc_key ) ), esc_html( $atts['text'] ? $atts['text'] : $document->title ) );
	}

	public static function version_name( $version ) {
		/* translators: %d: version number. */
		$name = sprintf( __( 'Version %d', 'damgora' ), $version->number );
		return $version->label ? $name . ' (' . $version->label . ')' : $name;
	}

	public static function date( $gmt, $with_time = false ) {
		return $gmt ? wp_date( get_option( 'date_format' ) . ( $with_time ? ' ' . get_option( 'time_format' ) : '' ), strtotime( $gmt . ' UTC' ) ) : '';
	}
}
