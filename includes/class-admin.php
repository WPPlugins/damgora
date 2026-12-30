<?php
/**
 * Admin screens and actions.
 *
 * @package Damgora
 */

namespace Damgora;

defined( 'ABSPATH' ) || exit;

class Admin {

	const PAGE = 'damgora';

	/** Form actions; each maps to a method called do_{action}. */
	const ACTIONS = array( 'create', 'rename', 'add_version', 'replace_file', 'stamp', 'publish', 'discard', 'make_current', 'withdraw', 'reinstate', 'delete' );

	public static function register() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_damgora', array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_damgora_file', array( __CLASS__, 'file' ) );
		add_action( 'admin_post_damgora_qr', array( __CLASS__, 'qr' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( DAMGORA_FILE ), array( __CLASS__, 'plugin_links' ) );
	}

	public static function menu() {
		$cap = Settings::capability();
		add_menu_page( 'Damgora', 'Damgora', $cap, self::PAGE, array( __CLASS__, 'screen' ), 'dashicons-yes-alt', 26 );
		add_submenu_page( self::PAGE, __( 'Documents', 'damgora' ), __( 'Documents', 'damgora' ), $cap, self::PAGE, array( __CLASS__, 'screen' ) );
		add_submenu_page( self::PAGE, __( 'Settings', 'damgora' ), __( 'Settings', 'damgora' ), 'manage_options', 'damgora-settings', array( __CLASS__, 'settings_screen' ) );
	}

	public static function plugin_links( $links ) {
		array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( self::url() ), esc_html__( 'Documents', 'damgora' ) ) );
		return $links;
	}

	public static function assets( $hook ) {
		if ( false === strpos( $hook, 'damgora' ) ) {
			return;
		}
		wp_enqueue_style( 'damgora-admin', plugins_url( 'assets/admin.css', DAMGORA_FILE ), array(), DAMGORA_VERSION );
		wp_enqueue_script( 'damgora-admin', plugins_url( 'assets/admin.js', DAMGORA_FILE ), array(), DAMGORA_VERSION, true );
		wp_localize_script(
			'damgora-admin',
			'damgoraText',
			array(
				'copied'   => __( 'Copied', 'damgora' ),
				'choose'   => __( 'Choose a PDF or drop it here', 'damgora' ),
				'notPdf'   => __( 'That file is not a PDF.', 'damgora' ),
				/* translators: %s: size, such as 8 MB. */
				'tooLarge' => sprintf( __( 'This file is larger than %s.', 'damgora' ), size_format( wp_max_upload_size() ) ),
			)
		);
	}

	public static function url( $document_id = 0, $args = array() ) {
		$args = array_merge( array( 'page' => self::PAGE ), $document_id ? array( 'document' => $document_id ) : array(), $args );
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/* ---------- Actions ---------- */

	public static function handle() {
		if ( ! current_user_can( Settings::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'damgora' ), '', array( 'response' => 403 ) );
		}
		// When a file exceeds post_max_size PHP drops the whole form, nonce included. Explain that instead of failing on the nonce.
		if ( empty( $_POST ) && ! empty( $_SERVER['CONTENT_LENGTH'] ) ) {
			self::back( 0, 'too_large' );
		}
		$task = isset( $_POST['task'] ) ? sanitize_key( $_POST['task'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- Only selects which nonce to verify below.
		if ( ! in_array( $task, self::ACTIONS, true ) ) {
			self::back( 0, 'failed' );
		}
		// Every form carries a nonce for its own task. Nothing below runs without it.
		check_admin_referer( 'damgora_' . $task );

		$version  = isset( $_POST['version'] ) ? Store::version( absint( $_POST['version'] ) ) : null;
		$document = $version ? Store::document( $version->document_id ) : ( isset( $_POST['document'] ) ? Store::document( absint( $_POST['document'] ) ) : null );
		if ( 'create' !== $task && ! $document ) {
			self::back( 0, 'failed' );
		}
		if ( in_array( $task, array( 'replace_file', 'stamp', 'publish', 'discard', 'make_current' ), true ) && ! $version ) {
			self::back( $document->id, 'failed' );
		}
		call_user_func( array( __CLASS__, 'do_' . $task ), $document, $version );
	}

	private static function back( $document_id, $notice ) {
		wp_safe_redirect( self::url( $document_id, array( 'notice' => $notice ) ) );
		exit;
	}

	// phpcs:disable WordPress.Security.NonceVerification -- handle() verified the nonce for every method below.
	private static function text( $key, $max = 255 ) {
		return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST[ $key ] ) ), 0, $max ) : '';
	}

	private static function long_text( $key ) {
		return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? mb_substr( sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) ), 0, 1000 ) : '';
	}

	/** Hands the uploaded PDF to WordPress, which stores it in our private folder. Returns [ relative path, notice code ]. */
	private static function receive_file() {
		if ( ! isset( $_FILES['pdf']['error'], $_FILES['pdf']['name'], $_FILES['pdf']['tmp_name'] ) || ! is_int( $_FILES['pdf']['error'] ) || UPLOAD_ERR_NO_FILE === $_FILES['pdf']['error'] ) {
			return array( '', '' );
		}
		if ( in_array( $_FILES['pdf']['error'], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ) {
			return array( '', 'too_large' );
		}
		if ( UPLOAD_ERR_OK !== $_FILES['pdf']['error'] ) {
			return array( '', 'upload_failed' );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		$file  = $_FILES['pdf']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- wp_handle_upload() validates the upload array.
		$mimes = array( 'pdf' => 'application/pdf' );
		$type  = wp_check_filetype_and_ext( $file['tmp_name'], sanitize_file_name( $file['name'] ), $mimes );
		$head  = file_get_contents( $file['tmp_name'], false, null, 0, 1024 ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Local file.
		if ( 'pdf' !== $type['ext'] || false === strpos( (string) $head, '%PDF-' ) ) {
			return array( '', 'not_pdf' );
		}

		$relative = Store::new_file();
		if ( ! $relative ) {
			return array( '', 'upload_failed' );
		}
		$folder = dirname( $relative );
		$base   = Store::base_dir();
		// Drafts must stay private, so the file goes to a folder with an unguessable name instead of the month folder.
		$redirect = static function ( $uploads ) use ( $base, $folder ) {
			$uploads['path']   = $base . '/' . $folder;
			$uploads['subdir'] = '/damgora/' . $folder;
			$uploads['url']    = $uploads['baseurl'] . $uploads['subdir'];
			return $uploads;
		};
		add_filter( 'upload_dir', $redirect );
		try {
			$stored = wp_handle_upload(
				$file,
				array(
					'test_form'                => false, // handle() has verified the nonce and the capability.
					'mimes'                    => $mimes,
					'unique_filename_callback' => static function () use ( $relative ) {
						return basename( $relative );
					},
				)
			);
		} finally {
			remove_filter( 'upload_dir', $redirect );
		}
		if ( ! empty( $stored['error'] ) || empty( $stored['file'] ) || ! is_file( Store::path( $relative ) ) ) {
			Store::delete_folder( $folder );
			return array( '', 'upload_failed' );
		}
		return array( $relative, '' );
	}

	private static function do_create() {
		$title = self::text( 'title' );
		if ( '' === $title ) {
			self::back( 0, 'no_title' );
		}
		list( $file, $error ) = self::receive_file();
		if ( $error ) {
			self::back( 0, $error );
		}
		$id = Store::create_document( $title );
		if ( ! $id ) {
			Store::delete_file( $file );
			self::back( 0, 'failed' );
		}
		self::new_version( $id, $file, Stamper::default_placement() );
	}

	private static function do_add_version( $document ) {
		$versions = Store::versions( $document->id );
		foreach ( $versions as $other ) {
			if ( ! $other->published_at ) {
				self::back( $document->id, 'draft_exists' );
			}
		}
		list( $file, $error ) = self::receive_file();
		if ( $error ) {
			self::back( $document->id, $error );
		}
		// The new edition usually has the same layout, so start from the last placement.
		$last = $versions ? json_decode( (string) $versions[0]->placement, true ) : null;
		self::new_version( $document->id, $file, Stamper::clean_placement( $last ) );
	}

	private static function new_version( $document_id, $file, $placement ) {
		$id = Store::create_version( $document_id, self::text( 'label', 100 ), self::long_text( 'note' ) );
		if ( ! $id ) {
			Store::delete_file( $file );
			self::back( $document_id, 'failed' );
		}
		Store::update_version(
			$id,
			array(
				'original_file' => $file,
				'placement'     => wp_json_encode( $placement ),
			)
		);
		self::apply_stamp( Store::document( $document_id ), Store::version( $id ), $placement );
		self::back( $document_id, 'draft_ready' );
	}

	private static function apply_stamp( $document, $version, $placement ) {
		$data    = array(
			'placement'   => wp_json_encode( $placement ),
			'problem'     => '',
			'public_file' => '',
		);
		$created = '';
		try {
			if ( ! $version->original_file ) {
				throw new \RuntimeException( 'no_file' );
			}
			$created = Store::new_file();
			if ( ! $created ) {
				throw new \RuntimeException( 'not_writable' );
			}
			$name = $version->label ? $version->label : 'v' . $version->number;
			Stamper::stamp(
				Store::path( $version->original_file ),
				Store::path( $created ),
				Settings::check_url( $version->code ),
				$placement,
				array(
					'title'   => $document->title,
					'caption' => Settings::get( 'caption' ),
					'line'    => $name,
					'code'    => $version->code,
				)
			);
			$data['public_file'] = $created;
		} catch ( \Throwable $e ) {
			Store::delete_file( $created );
			$data['problem'] = substr( sanitize_key( $e->getMessage() ), 0, 40 );
		}
		Store::delete_file( $version->public_file );
		Store::update_version( $version->id, $data );
		return '' === $data['problem'];
	}

	private static function do_rename( $document ) {
		$title = self::text( 'title' );
		if ( '' === $title ) {
			self::back( $document->id, 'no_title' );
		}
		Store::update_document( $document->id, array( 'title' => $title ) );
		self::back( $document->id, 'saved' );
	}

	private static function do_stamp( $document, $version ) {
		self::require_draft( $version );
		$input = isset( $_POST['placement'] ) && is_array( $_POST['placement'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['placement'] ) ) : array();
		// An unticked box is not sent at all.
		$input['caption'] = empty( $input['caption'] ) ? 0 : 1;
		$ok               = self::apply_stamp( $document, $version, Stamper::clean_placement( $input ) );
		self::back( $document->id, $ok ? 'stamped' : 'draft_ready' );
	}

	/** The owner placed the QR in the design and uploads the finished file. */
	private static function do_replace_file( $document, $version ) {
		self::require_draft( $version );
		if ( empty( $_POST['confirmed'] ) ) {
			self::back( $document->id, 'not_confirmed' );
		}
		list( $file, $error ) = self::receive_file();
		if ( $error || ! $file ) {
			self::back( $document->id, $error ? $error : 'upload_failed' );
		}
		Store::delete_file( $version->public_file );
		Store::update_version(
			$version->id,
			array(
				'public_file' => $file,
				'problem'     => '',
			)
		);
		self::back( $document->id, 'file_ready' );
	}

	private static function do_publish( $document, $version ) {
		self::require_draft( $version );
		if ( ! $version->public_file || ! is_file( Store::path( $version->public_file ) ) ) {
			self::back( $document->id, 'failed' );
		}
		Store::update_version( $version->id, array( 'published_at' => current_time( 'mysql', true ) ) );
		Store::update_document( $document->id, array( 'current_version' => $version->id ) );
		self::back( $document->id, 'published' );
	}

	private static function do_discard( $document, $version ) {
		self::require_draft( $version );
		Store::delete_version( $version );
		if ( ! Store::versions( $document->id ) ) {
			Store::delete_document( $document->id );
			self::back( 0, 'deleted' );
		}
		self::back( $document->id, 'discarded' );
	}

	private static function require_draft( $version ) {
		if ( $version->published_at ) {
			self::back( $version->document_id, 'already_published' );
		}
	}

	private static function do_make_current( $document, $version ) {
		if ( ! $version->published_at ) {
			self::back( $document->id, 'failed' );
		}
		Store::update_document( $document->id, array( 'current_version' => $version->id ) );
		self::back( $document->id, 'current_changed' );
	}

	private static function do_withdraw( $document ) {
		Store::update_document(
			$document->id,
			array(
				'withdrawn_at'   => current_time( 'mysql', true ),
				'withdrawn_note' => self::long_text( 'withdrawn_note' ),
			)
		);
		self::back( $document->id, 'withdrawn' );
	}

	private static function do_reinstate( $document ) {
		Store::update_document(
			$document->id,
			array(
				'withdrawn_at'   => null,
				'withdrawn_note' => '',
			)
		);
		self::back( $document->id, 'reinstated' );
	}

	private static function do_delete( $document ) {
		if ( empty( $_POST['confirmed'] ) ) {
			self::back( $document->id, 'not_confirmed' );
		}
		Store::delete_document( $document->id );
		self::back( 0, 'deleted' );
	}
	// phpcs:enable WordPress.Security.NonceVerification

	/** Lets staff open any stored file, including drafts and old versions. */
	public static function file() {
		$version = self::requested_version( 'damgora_file' );
		// phpcs:ignore WordPress.Security.NonceVerification -- Checked in requested_version().
		$file = isset( $_GET['original'] ) ? $version->original_file : $version->public_file;
		if ( ! $file || ! is_file( Store::path( $file ) ) ) {
			wp_die( esc_html__( 'Document not found.', 'damgora' ), '', array( 'response' => 404 ) );
		}
		nocache_headers();
		$document = Store::document( $version->document_id );
		Front::send_pdf( $file, $document->title . ' v' . $version->number );
	}

	public static function qr() {
		$version = self::requested_version( 'damgora_qr' );
		// phpcs:ignore WordPress.Security.NonceVerification -- Checked in requested_version().
		$png  = isset( $_GET['format'] ) && 'png' === $_GET['format'];
		$data = $png ? Qr::png( Settings::check_url( $version->code ) ) : Qr::svg( Settings::check_url( $version->code ) );
		if ( ! $data ) {
			wp_die( esc_html__( 'PNG needs the PHP GD extension. Use the SVG file instead.', 'damgora' ) );
		}
		nocache_headers();
		header( 'Content-Type: ' . ( $png ? 'image/png' : 'image/svg+xml' ) );
		header( 'Content-Disposition: attachment; filename="qr-' . $version->code . ( $png ? '.png' : '.svg' ) . '"' );
		echo $data; // phpcs:ignore WordPress.Security.EscapeOutput -- Image built by this plugin.
		exit;
	}

	private static function requested_version( $action ) {
		$id = isset( $_GET['version'] ) ? absint( $_GET['version'] ) : 0;
		if ( ! current_user_can( Settings::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'damgora' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action . '_' . $id );
		$version = Store::version( $id );
		if ( ! $version ) {
			wp_die( esc_html__( 'Document not found.', 'damgora' ), '', array( 'response' => 404 ) );
		}
		return $version;
	}

	public static function asset_url( $action, $version_id, $args = array() ) {
		$args = array_merge(
			array(
				'action'  => $action,
				'version' => $version_id,
			),
			$args
		);
		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), $action . '_' . $version_id );
	}

	/* ---------- Screens ---------- */

	public static function screen() {
		// phpcs:ignore WordPress.Security.NonceVerification -- Read-only.
		$document = isset( $_GET['document'] ) ? Store::document( absint( $_GET['document'] ) ) : null;
		echo '<div class="wrap damgora">';
		if ( $document ) {
			$versions = Store::versions( $document->id );
			require DAMGORA_DIR . 'includes/view-document.php';
		} else {
			$documents = Store::documents();
			require DAMGORA_DIR . 'includes/view-list.php';
		}
		echo '</div>';
	}

	public static function form_start( $task, $fields = array(), $upload = false, $class_name = '' ) {
		printf( '<form method="post" action="%s" class="%s"%s>', esc_url( admin_url( 'admin-post.php' ) ), esc_attr( $class_name ), $upload ? ' enctype="multipart/form-data"' : '' );
		wp_nonce_field( 'damgora_' . $task, '_wpnonce', false );
		$fields = array_merge(
			array(
				'action' => 'damgora',
				'task'   => $task,
			),
			$fields
		);
		foreach ( $fields as $name => $value ) {
			printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $name ), esc_attr( $value ) );
		}
	}

	/** A file field that also takes a dropped PDF. The real input covers the box, so keyboard and screen readers work as usual. */
	public static function dropzone( $id, $required = false ) {
		?>
		<div class="dgr-drop" data-max="<?php echo esc_attr( wp_max_upload_size() ); ?>">
			<input type="file" id="<?php echo esc_attr( $id ); ?>" name="pdf" accept="application/pdf,.pdf"<?php echo $required ? ' required' : ''; ?>>
			<strong data-name><?php esc_html_e( 'Choose a PDF or drop it here', 'damgora' ); ?></strong>
			<span data-info>
			<?php
			/* translators: %s: size, such as 8 MB. */
			echo esc_html( sprintf( __( 'Up to %s', 'damgora' ), size_format( wp_max_upload_size() ) ) );
			?>
			</span>
		</div>
		<?php
	}

	public static function status_label( $status ) {
		$labels = array(
			'current'   => __( 'Current', 'damgora' ),
			'outdated'  => __( 'Out of date', 'damgora' ),
			'withdrawn' => __( 'Withdrawn', 'damgora' ),
			'draft'     => __( 'Draft', 'damgora' ),
		);
		printf( '<span class="dgr-status dgr-%s">%s</span>', esc_attr( $status ), esc_html( $labels[ $status ] ) );
	}

	public static function notice() {
		// phpcs:ignore WordPress.Security.NonceVerification -- Chooses one of the fixed messages below.
		$code = isset( $_GET['notice'] ) ? sanitize_key( $_GET['notice'] ) : '';
		$good = array(
			'draft_ready'     => __( 'Draft saved. Nobody else sees it until you publish it.', 'damgora' ),
			'stamped'         => __( 'QR code placed. Check the preview.', 'damgora' ),
			'file_ready'      => __( 'Your finished PDF is in place. You can publish it now.', 'damgora' ),
			'published'       => __( 'Published. Copies of earlier versions now show as out of date.', 'damgora' ),
			'discarded'       => __( 'Draft deleted.', 'damgora' ),
			'current_changed' => __( 'Current version changed. All other copies now show as out of date.', 'damgora' ),
			'withdrawn'       => __( 'Document withdrawn. Every copy now shows as no longer valid.', 'damgora' ),
			'reinstated'      => __( 'Document is valid again.', 'damgora' ),
			'deleted'         => __( 'Document deleted.', 'damgora' ),
			'saved'           => __( 'Saved.', 'damgora' ),
		);
		$bad  = array(
			/* translators: %s: size, such as 8 MB. */
			'too_large'         => sprintf( __( 'The file is larger than this server accepts (%s). Ask your host to raise the limit, or make the PDF smaller.', 'damgora' ), size_format( wp_max_upload_size() ) ),
			'upload_failed'     => __( 'The file could not be uploaded. Choose it again and retry.', 'damgora' ),
			'not_pdf'           => __( 'That file is not a PDF.', 'damgora' ),
			'no_title'          => __( 'Enter a name for the document.', 'damgora' ),
			'draft_exists'      => __( 'This document already has a draft. Publish or delete it first.', 'damgora' ),
			'already_published' => __( 'A published version cannot be changed, because copies are already out there. Add a new version instead.', 'damgora' ),
			'not_confirmed'     => __( 'Tick the confirmation box first.', 'damgora' ),
			'failed'            => __( 'That did not work. Reload the page and try again.', 'damgora' ),
		);
		if ( isset( $good[ $code ] ) ) {
			printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( $good[ $code ] ) );
		} elseif ( isset( $bad[ $code ] ) ) {
			printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $bad[ $code ] ) );
		}
	}

	/* ---------- Settings ---------- */

	public static function settings() {
		register_setting(
			'damgora',
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Damgora\\Settings', 'sanitize' ),
			)
		);
	}

	public static function settings_screen() {
		$settings = Settings::all();
		require DAMGORA_DIR . 'includes/view-settings.php';
	}
}
