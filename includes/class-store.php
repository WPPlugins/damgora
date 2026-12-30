<?php
/**
 * Database and file storage.
 *
 * @package Damgora
 */

namespace Damgora;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The plugin keeps its records in its own tables.
class Store {

	const DB_VERSION = '1';

	/** Letters and digits that cannot be confused when typed from paper. */
	const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

	public static function documents_table() {
		global $wpdb;
		return $wpdb->prefix . 'damgora_documents';
	}

	public static function versions_table() {
		global $wpdb;
		return $wpdb->prefix . 'damgora_versions';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$documents = self::documents_table();
		$versions  = self::versions_table();
		$charset   = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE $documents (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			doc_key varchar(16) NOT NULL,
			title varchar(255) NOT NULL,
			current_version bigint(20) unsigned NOT NULL DEFAULT 0,
			withdrawn_at datetime DEFAULT NULL,
			withdrawn_note text,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY doc_key (doc_key)
			) $charset;"
		);
		dbDelta(
			"CREATE TABLE $versions (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			document_id bigint(20) unsigned NOT NULL,
			number int(10) unsigned NOT NULL,
			code varchar(16) NOT NULL,
			label varchar(100) NOT NULL DEFAULT '',
			note text,
			original_file varchar(255) NOT NULL DEFAULT '',
			public_file varchar(255) NOT NULL DEFAULT '',
			placement text,
			problem varchar(40) NOT NULL DEFAULT '',
			published_at datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			scans_current bigint(20) unsigned NOT NULL DEFAULT 0,
			scans_outdated bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY code (code),
			UNIQUE KEY document_number (document_id,number)
			) $charset;"
		);
		update_option( 'damgora_db_version', self::DB_VERSION );
	}

	public static function maybe_upgrade() {
		if ( get_option( 'damgora_db_version' ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	public static function remove_everything() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::versions_table() ) );
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::documents_table() ) );
		delete_option( 'damgora_db_version' );
		delete_option( 'damgora_settings' );
		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( WP_Filesystem() ) {
			global $wp_filesystem;
			$wp_filesystem->delete( self::base_dir(), true );
		}
	}

	/* ---------- Documents ---------- */

	public static function documents() {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT d.*, c.number, c.label, c.published_at,
					( SELECT COUNT(*) FROM %i p WHERE p.document_id = d.id AND p.published_at IS NULL ) AS drafts,
					( SELECT COALESCE( SUM( s.scans_current ), 0 ) FROM %i s WHERE s.document_id = d.id ) AS scans_current,
					( SELECT COALESCE( SUM( s.scans_outdated ), 0 ) FROM %i s WHERE s.document_id = d.id ) AS scans_outdated
				FROM %i d LEFT JOIN %i c ON c.id = d.current_version
				ORDER BY d.id DESC',
				self::versions_table(),
				self::versions_table(),
				self::versions_table(),
				self::documents_table(),
				self::versions_table()
			)
		);
	}

	public static function document( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::documents_table(), $id ) );
	}

	public static function document_by_key( $key ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE doc_key = %s', self::documents_table(), $key ) );
	}

	public static function create_document( $title ) {
		global $wpdb;
		$ok = $wpdb->insert(
			self::documents_table(),
			array(
				'doc_key'    => self::random_code(),
				'title'      => $title,
				'created_at' => current_time( 'mysql', true ),
			)
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	public static function update_document( $id, $data ) {
		global $wpdb;
		return false !== $wpdb->update( self::documents_table(), $data, array( 'id' => $id ) );
	}

	public static function delete_document( $id ) {
		global $wpdb;
		foreach ( self::versions( $id ) as $version ) {
			self::delete_version( $version );
		}
		$wpdb->delete( self::documents_table(), array( 'id' => $id ) );
	}

	/* ---------- Versions ---------- */

	public static function versions( $document_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE document_id = %d ORDER BY number DESC', self::versions_table(), $document_id ) );
	}

	public static function version( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::versions_table(), $id ) );
	}

	public static function version_by_code( $code ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE code = %s', self::versions_table(), $code ) );
	}

	public static function create_version( $document_id, $label, $note ) {
		global $wpdb;
		$number = 1 + (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(number) FROM %i WHERE document_id = %d', self::versions_table(), $document_id ) );
		$ok     = $wpdb->insert(
			self::versions_table(),
			array(
				'document_id' => $document_id,
				'number'      => $number,
				'code'        => self::random_code(),
				'label'       => $label,
				'note'        => $note,
				'created_at'  => current_time( 'mysql', true ),
				'created_by'  => get_current_user_id(),
			)
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	public static function update_version( $id, $data ) {
		global $wpdb;
		return false !== $wpdb->update( self::versions_table(), $data, array( 'id' => $id ) );
	}

	public static function delete_version( $version ) {
		global $wpdb;
		self::delete_file( $version->original_file );
		self::delete_file( $version->public_file );
		$wpdb->delete( self::versions_table(), array( 'id' => $version->id ) );
	}

	/** Adds one to a scan counter. Nothing about the visitor is stored. */
	public static function count_scan( $version_id, $is_current ) {
		global $wpdb;
		$column = $is_current ? 'scans_current' : 'scans_outdated';
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET %i = %i + 1 WHERE id = %d', self::versions_table(), $column, $column, $version_id ) );
	}

	/**
	 * What a printed copy of this version should say.
	 *
	 * @return string current|outdated|withdrawn|draft
	 */
	public static function status( $document, $version ) {
		if ( ! $version->published_at ) {
			return 'draft';
		}
		if ( $document->withdrawn_at ) {
			return 'withdrawn';
		}
		return (int) $document->current_version === (int) $version->id ? 'current' : 'outdated';
	}

	/* ---------- Files ---------- */

	public static function base_dir() {
		$uploads = wp_upload_dir( null, false );
		return $uploads['basedir'] . '/damgora';
	}

	/** Creates an unguessable path and the folder for it. */
	public static function new_file() {
		$relative = bin2hex( random_bytes( 16 ) ) . '/' . bin2hex( random_bytes( 8 ) ) . '.pdf';
		$base     = self::base_dir();
		if ( ! wp_mkdir_p( dirname( $base . '/' . $relative ) ) ) {
			return '';
		}
		// Apache honours this; on nginx the random folder name does the hiding.
		if ( ! is_file( $base . '/.htaccess' ) ) {
			file_put_contents( $base . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			file_put_contents( $base . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		return $relative;
	}

	public static function path( $relative ) {
		return $relative ? self::base_dir() . '/' . $relative : '';
	}

	/** Removes a storage folder that stayed empty after a failed upload. */
	public static function delete_folder( $folder ) {
		@rmdir( self::base_dir() . '/' . $folder ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions -- Fails harmlessly when not empty.
	}

	public static function delete_file( $relative ) {
		$path = self::path( $relative );
		if ( $path && is_file( $path ) ) {
			wp_delete_file( $path );
			@rmdir( dirname( $path ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions -- Fails harmlessly when not empty.
		}
	}

	private static function random_code() {
		$code = '';
		for ( $i = 0; $i < 10; $i++ ) {
			$code .= self::ALPHABET[ random_int( 0, strlen( self::ALPHABET ) - 1 ) ];
		}
		return $code;
	}
}
