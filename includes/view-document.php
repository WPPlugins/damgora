<?php
/**
 * One document with its versions. Variables: $document, $versions.
 *
 * @package Damgora
 */

namespace Damgora;

defined( 'ABSPATH' ) || exit;

$damgora_draft = null;
foreach ( $versions as $damgora_v ) {
	if ( ! $damgora_v->published_at ) {
		$damgora_draft = $damgora_v;
	}
}
?>
<p class="dgr-back"><a href="<?php echo esc_url( Admin::url() ); ?>">&larr; <?php esc_html_e( 'All documents', 'damgora' ); ?></a></p>
<header class="dgr-header"><h1><?php echo esc_html( $document->title ); ?></h1></header>
<hr class="wp-header-end">
<?php Admin::notice(); ?>

<?php if ( $document->withdrawn_at ) : ?>
	<div class="notice notice-warning inline"><p>
	<?php
	/* translators: %s: date. */
	echo esc_html( sprintf( __( 'Withdrawn on %s. Every copy shows as no longer valid.', 'damgora' ), Front::date( $document->withdrawn_at ) ) );
	?>
	</p></div>
<?php endif; ?>

<?php
if ( $damgora_draft ) :
	$damgora_place = Stamper::clean_placement( json_decode( (string) $damgora_draft->placement, true ) );
	$damgora_ids   = array( 'version' => $damgora_draft->id );
	?>
<section class="dgr-card">
	<h2>
	<?php
	/* translators: %s: version name. */
	echo esc_html( sprintf( __( 'Draft: %s', 'damgora' ), Front::version_name( $damgora_draft ) ) );
	?>
	</h2>
	<div class="dgr-draft">
		<div class="dgr-preview">
		<?php if ( $damgora_draft->public_file ) : ?>
			<iframe title="<?php esc_attr_e( 'Preview', 'damgora' ); ?>" src="<?php echo esc_url( Admin::asset_url( 'damgora_file', $damgora_draft->id ) ); ?>"></iframe>
			<p><a href="<?php echo esc_url( Admin::asset_url( 'damgora_file', $damgora_draft->id ) ); ?>" target="_blank"><?php esc_html_e( 'Open the preview in a new tab', 'damgora' ); ?></a></p>
		<?php else : ?>
			<div class="dgr-problem">
				<p><strong><?php echo esc_html( Stamper::problem_message( $damgora_draft->problem ) ); ?></strong></p>
				<p><?php esc_html_e( 'Put the QR code into the document yourself, export the PDF and upload it here.', 'damgora' ); ?></p>
			</div>
		<?php endif; ?>
		</div>

		<div class="dgr-controls">
		<?php if ( $damgora_draft->original_file && in_array( $damgora_draft->problem, array( '', 'not_writable' ), true ) ) : ?>
			<h3><?php esc_html_e( 'QR position', 'damgora' ); ?></h3>
			<?php Admin::form_start( 'stamp', $damgora_ids ); ?>
				<fieldset>
					<legend class="screen-reader-text"><?php esc_html_e( 'QR position', 'damgora' ); ?></legend>
					<label class="dgr-choice"><input type="radio" name="placement[mode]" value="band" <?php checked( $damgora_place['mode'], 'band' ); ?>> <span><?php esc_html_e( 'In a strip below the page (shrinks the page slightly, covers nothing)', 'damgora' ); ?></span></label>
					<label class="dgr-choice"><input type="radio" name="placement[mode]" value="corner" <?php checked( $damgora_place['mode'], 'corner' ); ?>> <span><?php esc_html_e( 'On top of the page, in a corner (can cover content, check the preview)', 'damgora' ); ?></span></label>
				</fieldset>
				<p data-mode="corner"><label for="dgr-corner"><?php esc_html_e( 'Corner', 'damgora' ); ?></label>
				<select id="dgr-corner" name="placement[corner]">
					<option value="bl" <?php selected( $damgora_place['corner'], 'bl' ); ?>><?php esc_html_e( 'Bottom left', 'damgora' ); ?></option>
					<option value="br" <?php selected( $damgora_place['corner'], 'br' ); ?>><?php esc_html_e( 'Bottom right', 'damgora' ); ?></option>
					<option value="tl" <?php selected( $damgora_place['corner'], 'tl' ); ?>><?php esc_html_e( 'Top left', 'damgora' ); ?></option>
					<option value="tr" <?php selected( $damgora_place['corner'], 'tr' ); ?>><?php esc_html_e( 'Top right', 'damgora' ); ?></option>
				</select></p>
				<p><label for="dgr-pages"><?php esc_html_e( 'Pages', 'damgora' ); ?></label>
				<select id="dgr-pages" name="placement[pages]">
					<option value="first" <?php selected( $damgora_place['pages'], 'first' ); ?>><?php esc_html_e( 'First page', 'damgora' ); ?></option>
					<option value="last" <?php selected( $damgora_place['pages'], 'last' ); ?>><?php esc_html_e( 'Last page', 'damgora' ); ?></option>
					<option value="all" <?php selected( $damgora_place['pages'], 'all' ); ?>><?php esc_html_e( 'Every page', 'damgora' ); ?></option>
				</select></p>
				<p class="dgr-pair">
					<span><label for="dgr-size"><?php esc_html_e( 'Size (mm)', 'damgora' ); ?></label>
					<input type="number" id="dgr-size" name="placement[size]" min="12" max="40" value="<?php echo esc_attr( $damgora_place['size'] ); ?>"></span>
					<span><label for="dgr-margin"><?php esc_html_e( 'Margin (mm)', 'damgora' ); ?></label>
					<input type="number" id="dgr-margin" name="placement[margin]" min="0" max="40" value="<?php echo esc_attr( $damgora_place['margin'] ); ?>"></span>
				</p>
				<p class="description"><?php esc_html_e( 'For paper, 18 mm or more scans reliably. Most printers cannot print the outer 5 mm.', 'damgora' ); ?></p>
				<p><label class="dgr-choice"><input type="checkbox" name="placement[caption]" value="1" <?php checked( $damgora_place['caption'], 1 ); ?>> <span><?php esc_html_e( 'Show text and code next to the QR', 'damgora' ); ?></span></label></p>
				<p><button class="button"><?php esc_html_e( 'Update preview', 'damgora' ); ?></button></p>
			</form>
		<?php endif; ?>

			<details <?php echo $damgora_draft->problem ? 'open' : ''; ?>>
				<summary><?php esc_html_e( 'Place the QR yourself', 'damgora' ); ?></summary>
				<ol>
					<li><?php esc_html_e( 'Download the code:', 'damgora' ); ?>
						<a href="<?php echo esc_url( Admin::asset_url( 'damgora_qr', $damgora_draft->id ) ); ?>">SVG</a>,
						<a href="<?php echo esc_url( Admin::asset_url( 'damgora_qr', $damgora_draft->id, array( 'format' => 'png' ) ) ); ?>">PNG</a></li>
					<li><?php esc_html_e( 'Put it into your design and export the PDF. Sign it afterwards if it needs a signature.', 'damgora' ); ?></li>
					<li><?php esc_html_e( 'Upload the finished PDF:', 'damgora' ); ?>
						<?php Admin::form_start( 'replace_file', $damgora_ids, true ); ?>
							<label class="screen-reader-text" for="dgr-final"><?php esc_html_e( 'Finished PDF', 'damgora' ); ?></label>
							<?php Admin::dropzone( 'dgr-final', true ); ?>
							<p><label class="dgr-choice"><input type="checkbox" name="confirmed" value="1" required> <span><?php esc_html_e( 'I scanned the QR in this file and it opened this site', 'damgora' ); ?></span></label></p>
							<p><button class="button"><?php esc_html_e( 'Upload finished PDF', 'damgora' ); ?></button></p>
						</form>
					</li>
				</ol>
			</details>

			<div class="dgr-final">
			<?php if ( $damgora_draft->public_file ) : ?>
				<p class="description"><?php esc_html_e( 'After publishing, this version becomes current and its file can no longer be changed.', 'damgora' ); ?></p>
				<?php Admin::form_start( 'publish', $damgora_ids, false, 'dgr-inline' ); ?>
					<button class="button button-primary dgr-button"><?php esc_html_e( 'Publish this version', 'damgora' ); ?></button>
				</form>
			<?php endif; ?>
			<?php Admin::form_start( 'discard', $damgora_ids, false, 'dgr-inline' ); ?>
				<button class="button-link button-link-delete"><?php esc_html_e( 'Delete draft', 'damgora' ); ?></button>
			</form>
			</div>
		</div>
	</div>
</section>
<?php endif; ?>

<?php if ( $document->current_version && ! $document->withdrawn_at ) : ?>
<section class="dgr-card">
	<h2><?php esc_html_e( 'Share this link', 'damgora' ); ?></h2>
	<p><?php esc_html_e( 'It always opens the current version, so you never need to update it.', 'damgora' ); ?></p>
	<p class="dgr-copy"><input type="text" readonly aria-label="<?php esc_attr_e( 'Permanent link', 'damgora' ); ?>" value="<?php echo esc_url( Settings::latest_url( $document->doc_key ) ); ?>"> <button type="button" class="button" data-copy><?php esc_html_e( 'Copy', 'damgora' ); ?></button></p>
	<p class="dgr-copy"><input type="text" readonly aria-label="<?php esc_attr_e( 'Shortcode', 'damgora' ); ?>" value="<?php echo esc_attr( '[damgora id="' . $document->id . '"]' ); ?>"> <button type="button" class="button" data-copy><?php esc_html_e( 'Copy', 'damgora' ); ?></button></p>
</section>
<?php endif; ?>

<?php if ( ! $damgora_draft && ! $document->withdrawn_at ) : ?>
<section class="dgr-card">
	<h2><?php esc_html_e( 'Add a new version', 'damgora' ); ?></h2>
	<?php Admin::form_start( 'add_version', array( 'document' => $document->id ), true ); ?>
		<p><label for="dgr-pdf"><?php esc_html_e( 'PDF file', 'damgora' ); ?></label>
		</p><?php Admin::dropzone( 'dgr-pdf' ); ?>
		<p><label for="dgr-label"><?php esc_html_e( 'Version label (optional)', 'damgora' ); ?></label>
		<input type="text" id="dgr-label" name="label" maxlength="100"></p>
		<p><label for="dgr-note"><?php esc_html_e( 'What changed (optional)', 'damgora' ); ?></label>
		<textarea id="dgr-note" name="note" rows="3" maxlength="1000"></textarea>
		<span class="description"><?php esc_html_e( 'Shown to people who scan an old copy.', 'damgora' ); ?></span></p>
		<p><button class="button button-primary"><?php esc_html_e( 'Save draft and preview', 'damgora' ); ?></button></p>
	</form>
</section>
<?php endif; ?>

<section class="dgr-card dgr-flush">
<h2><?php esc_html_e( 'Versions', 'damgora' ); ?></h2>
<table class="dgr-table">
	<thead><tr>
		<th scope="col"><?php esc_html_e( 'Version', 'damgora' ); ?></th>
		<th scope="col"><?php esc_html_e( 'Status', 'damgora' ); ?></th>
		<th scope="col"><?php esc_html_e( 'Published', 'damgora' ); ?></th>
		<th scope="col"><?php esc_html_e( 'Code', 'damgora' ); ?></th>
		<th scope="col" class="num"><?php esc_html_e( 'Scans while current', 'damgora' ); ?></th>
		<th scope="col" class="num"><?php esc_html_e( 'Scans after that', 'damgora' ); ?></th>
		<th scope="col"><?php esc_html_e( 'Actions', 'damgora' ); ?></th>
	</tr></thead>
	<tbody>
	<?php
	foreach ( $versions as $damgora_v ) :
		$damgora_status = Store::status( $document, $damgora_v );
		?>
		<tr>
			<td data-label="<?php esc_attr_e( 'Version', 'damgora' ); ?>"><strong><?php echo esc_html( Front::version_name( $damgora_v ) ); ?></strong></td>
			<td data-label="<?php esc_attr_e( 'Status', 'damgora' ); ?>"><?php Admin::status_label( $damgora_status ); ?></td>
			<td data-label="<?php esc_attr_e( 'Published', 'damgora' ); ?>"><?php echo $damgora_v->published_at ? esc_html( Front::date( $damgora_v->published_at, true ) ) : '–'; ?></td>
			<td data-label="<?php esc_attr_e( 'Code', 'damgora' ); ?>"><a href="<?php echo esc_url( Settings::check_url( $damgora_v->code ) ); ?>" target="_blank"><code><?php echo esc_html( $damgora_v->code ); ?></code></a></td>
			<td class="num" data-label="<?php esc_attr_e( 'Scans while current', 'damgora' ); ?>"><?php echo esc_html( number_format_i18n( $damgora_v->scans_current ) ); ?></td>
			<td class="num" data-label="<?php esc_attr_e( 'Scans after that', 'damgora' ); ?>"><?php echo esc_html( number_format_i18n( $damgora_v->scans_outdated ) ); ?></td>
			<td data-label="<?php esc_attr_e( 'Actions', 'damgora' ); ?>">
			<?php if ( $damgora_v->public_file ) : ?>
				<a href="<?php echo esc_url( Admin::asset_url( 'damgora_file', $damgora_v->id ) ); ?>" target="_blank"><?php esc_html_e( 'Open PDF', 'damgora' ); ?></a>
			<?php endif; ?>
			<?php if ( 'outdated' === $damgora_status ) : ?>
				<?php Admin::form_start( 'make_current', array( 'version' => $damgora_v->id ), false, 'dgr-inline' ); ?>
					<button class="button-link"><?php esc_html_e( 'Make current again', 'damgora' ); ?></button>
				</form>
			<?php endif; ?>
			</td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
</section>

<div class="dgr-card dgr-manage">
	<details>
		<summary><?php esc_html_e( 'Rename', 'damgora' ); ?></summary>
		<?php Admin::form_start( 'rename', array( 'document' => $document->id ) ); ?>
			<p><label for="dgr-rename"><?php esc_html_e( 'Name', 'damgora' ); ?></label>
			<input type="text" id="dgr-rename" name="title" maxlength="255" required value="<?php echo esc_attr( $document->title ); ?>"></p>
			<p><button class="button"><?php esc_html_e( 'Save name', 'damgora' ); ?></button></p>
		</form>
	</details>
	<?php if ( $document->withdrawn_at ) : ?>
		<?php Admin::form_start( 'reinstate', array( 'document' => $document->id ) ); ?>
			<p><button class="button"><?php esc_html_e( 'Make valid again', 'damgora' ); ?></button></p>
		</form>
	<?php elseif ( $document->current_version ) : ?>
	<details>
		<summary><?php esc_html_e( 'Withdraw', 'damgora' ); ?></summary>
		<?php Admin::form_start( 'withdraw', array( 'document' => $document->id ) ); ?>
			<p><?php esc_html_e( 'Use this when the document no longer applies and nothing replaces it. You can undo it.', 'damgora' ); ?></p>
			<p><label for="dgr-wnote"><?php esc_html_e( 'Message for people who scan a copy (optional)', 'damgora' ); ?></label>
			<textarea id="dgr-wnote" name="withdrawn_note" rows="2" maxlength="1000"></textarea></p>
			<p><button class="button"><?php esc_html_e( 'Withdraw document', 'damgora' ); ?></button></p>
		</form>
	</details>
	<?php endif; ?>
	<details>
		<summary><?php esc_html_e( 'Delete permanently', 'damgora' ); ?></summary>
		<?php Admin::form_start( 'delete', array( 'document' => $document->id ) ); ?>
			<p><?php esc_html_e( 'All versions and files are deleted. QR codes on printed copies will no longer be recognised. To retire a document, withdraw it instead.', 'damgora' ); ?></p>
			<p><label class="dgr-choice"><input type="checkbox" name="confirmed" value="1" required> <span><?php esc_html_e( 'I understand this cannot be undone', 'damgora' ); ?></span></label></p>
			<p><button class="button button-link-delete"><?php esc_html_e( 'Delete document', 'damgora' ); ?></button></p>
		</form>
	</details>
</div>
