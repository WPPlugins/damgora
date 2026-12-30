<?php
/**
 * Document list. Variables: $documents.
 *
 * @package Damgora
 */

namespace Damgora;

defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.Security.NonceVerification -- Only decides whether the form is open.
$damgora_code   = isset( $_GET['notice'] ) ? sanitize_key( $_GET['notice'] ) : '';
$damgora_reopen = in_array( $damgora_code, array( 'no_title', 'not_pdf', 'too_large', 'upload_failed' ), true );
$damgora_old    = array_sum( wp_list_pluck( $documents, 'scans_outdated' ) );
?>
<header class="dgr-header">
	<div>
		<h1><?php esc_html_e( 'Documents', 'damgora' ); ?></h1>
		<?php if ( $documents ) : ?>
		<p class="dgr-lead">
			<?php
			/* translators: %s: number of documents. */
			echo esc_html( sprintf( _n( '%s document', '%s documents', count( $documents ), 'damgora' ), number_format_i18n( count( $documents ) ) ) );
			if ( $damgora_old ) {
				/* translators: %s: number of scans. */
				echo ' · ' . esc_html( sprintf( _n( 'old copies scanned %s time', 'old copies scanned %s times', $damgora_old, 'damgora' ), number_format_i18n( $damgora_old ) ) );
			}
			?>
		</p>
		<?php endif; ?>
	</div>
	<?php if ( $documents ) : ?>
	<button type="button" class="button button-primary dgr-button" data-open="dgr-add"><?php esc_html_e( 'Add a document', 'damgora' ); ?></button>
	<?php endif; ?>
</header>
<hr class="wp-header-end">
<?php Admin::notice(); ?>

<?php ob_start(); ?>
<?php Admin::form_start( 'create', array(), true, 'dgr-form' ); ?>
	<div class="dgr-field">
		<label for="dgr-pdf"><?php esc_html_e( 'PDF file', 'damgora' ); ?></label>
		<?php Admin::dropzone( 'dgr-pdf' ); ?>
		<p class="dgr-hint"><?php esc_html_e( 'Leave empty if you want to put the QR code into your design yourself.', 'damgora' ); ?></p>
	</div>
	<div class="dgr-field">
		<label for="dgr-title"><?php esc_html_e( 'Name', 'damgora' ); ?></label>
		<input type="text" id="dgr-title" name="title" maxlength="255" required>
		<p class="dgr-hint"><?php esc_html_e( 'People who scan a copy see this name.', 'damgora' ); ?></p>
	</div>
	<div class="dgr-field">
		<label for="dgr-label"><?php esc_html_e( 'Version label (optional)', 'damgora' ); ?></label>
		<input type="text" id="dgr-label" name="label" maxlength="100" placeholder="2026-2027">
	</div>
	<div class="dgr-buttons">
		<button class="button button-primary dgr-button"><?php esc_html_e( 'Save draft and preview', 'damgora' ); ?></button>
		<?php if ( $documents ) : ?>
		<button type="button" class="button dgr-button" data-close><?php esc_html_e( 'Cancel', 'damgora' ); ?></button>
		<?php endif; ?>
	</div>
</form>
<?php $damgora_form = ob_get_clean(); ?>

<?php if ( ! $documents ) : ?>
<section class="dgr-card dgr-start">
	<div>
		<h2><?php esc_html_e( 'Add your first document', 'damgora' ); ?></h2>
		<p><?php esc_html_e( 'Upload a PDF and get it back with a QR code. Anyone who scans a copy sees whether it is still current.', 'damgora' ); ?></p>
		<p><?php esc_html_e( 'Nothing is public until you check the preview and publish.', 'damgora' ); ?></p>
	</div>
	<?php echo $damgora_form; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped where it was built above. ?>
</section>
<?php else : ?>
<dialog id="dgr-add" class="dgr-dialog" aria-labelledby="dgr-add-title"<?php echo $damgora_reopen ? ' data-autoopen' : ''; ?>>
	<h2 id="dgr-add-title"><?php esc_html_e( 'Add a document', 'damgora' ); ?></h2>
	<?php echo $damgora_form; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped where it was built above. ?>
</dialog>

<div class="dgr-card dgr-flush">
	<?php if ( count( $documents ) > 5 ) : ?>
	<div class="dgr-toolbar">
		<label class="screen-reader-text" for="dgr-search"><?php esc_html_e( 'Search documents', 'damgora' ); ?></label>
		<input type="search" id="dgr-search" placeholder="<?php esc_attr_e( 'Search documents', 'damgora' ); ?>">
	</div>
	<?php endif; ?>
	<table class="dgr-table dgr-list">
		<thead><tr>
			<th scope="col"><?php esc_html_e( 'Document', 'damgora' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Status', 'damgora' ); ?></th>
			<th scope="col" class="num"><?php esc_html_e( 'Scans, current copy', 'damgora' ); ?></th>
			<th scope="col" class="num"><?php esc_html_e( 'Scans, old copy', 'damgora' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $documents as $damgora_row ) : ?>
			<tr>
				<td class="dgr-main">
					<a href="<?php echo esc_url( Admin::url( $damgora_row->id ) ); ?>"><?php echo esc_html( $damgora_row->title ); ?></a>
					<span><?php echo $damgora_row->number ? esc_html( Front::version_name( $damgora_row ) . ' · ' . Front::date( $damgora_row->published_at ) ) : esc_html__( 'Not published yet', 'damgora' ); ?></span>
				</td>
				<td data-label="<?php esc_attr_e( 'Status', 'damgora' ); ?>"><div>
					<?php
					if ( $damgora_row->withdrawn_at ) {
						Admin::status_label( 'withdrawn' );
					} elseif ( $damgora_row->current_version ) {
						Admin::status_label( 'current' );
					}
					if ( $damgora_row->drafts ) {
						Admin::status_label( 'draft' );
					}
					?>
				</div></td>
				<td class="num" data-label="<?php esc_attr_e( 'Scans, current copy', 'damgora' ); ?>"><?php echo esc_html( number_format_i18n( $damgora_row->scans_current ) ); ?></td>
				<td class="num<?php echo $damgora_row->scans_outdated ? ' dgr-alert' : ''; ?>" data-label="<?php esc_attr_e( 'Scans, old copy', 'damgora' ); ?>"><?php echo esc_html( number_format_i18n( $damgora_row->scans_outdated ) ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<p class="dgr-none" role="status" hidden><?php esc_html_e( 'No document matches your search.', 'damgora' ); ?></p>
</div>
<?php endif; ?>
