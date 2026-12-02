<?php
/**
 * Shared chapter-page manager for wp-admin and the front-end studio.
 * Pages are attachment IDs, not HTML. Detaching never deletes media files.
 *
 * @package XIN_V2
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function xv_comic_pages_errors() {
	$key = 'xv_comic_pages_errors_' . get_current_user_id();
	$errors = get_transient( $key );
	delete_transient( $key );
	return is_array( $errors ) ? $errors : array();
}
function xv_comic_pages_add_error( $message ) {
	$key = 'xv_comic_pages_errors_' . get_current_user_id();
	$errors = get_transient( $key );
	$errors = is_array( $errors ) ? $errors : array();
	$errors[] = (string) $message;
	set_transient( $key, array_slice( $errors, -8 ), 5 * MINUTE_IN_SECONDS );
}
function xv_comic_pages_notices() {
	foreach ( xv_comic_pages_errors() as $error ) {
		echo '<div class="notice notice-error xv-notice is-error" role="alert"><p>' . esc_html( $error ) . '</p></div>';
	}
}
add_action( 'admin_notices', 'xv_comic_pages_notices' );

function xv_comic_pages_manager( $chapter_id, $context = 'admin' ) {
	$chapter_id = (int) $chapter_id;
	$pages = $chapter_id ? xv_comic_pages( $chapter_id ) : array();
	?>
	<div class="xv-comic-pages-manager" data-xv-pages-manager>
		<?php wp_nonce_field( 'xv_save_comic_pages', 'xv_comic_pages_nonce', false ); ?>
		<input type="hidden" name="xv_comic_pages_present" value="1">
		<!-- One JSON field avoids PHP max_input_vars truncating a long chapter. -->
		<input type="hidden" name="xv_comic_pages_order" value="<?php echo esc_attr( wp_json_encode( $pages ) ); ?>" data-xv-pages-order>
		<input type="hidden" name="xv_comic_upload_count" value="0" data-xv-pages-upload-count>
		<input type="hidden" name="xv_comic_page_upload" value="1">
		<p class="xv-comic-pages-help"><?php esc_html_e( 'Upload or select images, then drag to reorder. The arrows also work with a keyboard. Save the chapter to apply changes.', 'xin-v2' ); ?></p>
		<div class="xv-comic-pages-toolbar">
			<?php if ( current_user_can( 'upload_files' ) ) : ?>
				<button type="button" class="button xv-btn primary" data-xv-pages-add><?php esc_html_e( 'Media library / bulk upload', 'xin-v2' ); ?></button>
			<?php endif; ?>
			<button type="button" class="button xv-btn" data-xv-pages-sort><?php esc_html_e( 'Sort by filename', 'xin-v2' ); ?></button>
			<button type="button" class="button xv-btn" data-xv-pages-clear><?php esc_html_e( 'Remove all from chapter', 'xin-v2' ); ?></button>
			<span class="xv-comic-pages-total" data-xv-pages-total><?php echo count( $pages ); ?></span>
		</div>
		<p class="xv-comic-pages-status" data-xv-pages-status role="status" aria-live="polite"></p>
		<ol class="xv-comic-pages-list" data-xv-pages-list aria-label="<?php esc_attr_e( 'Chapter pages in reading order', 'xin-v2' ); ?>">
			<?php foreach ( $pages as $index => $page_id ) :
				$full = wp_get_attachment_image_url( $page_id, 'full' );
				// The bundled S3 adapter offloads originals, not generated thumbnails.
				$thumb = get_post_meta( $page_id, '_xni_s3_url', true ) ? $full : wp_get_attachment_image_url( $page_id, 'thumbnail' );
				$name = wp_basename( (string) get_post_meta( $page_id, '_wp_attached_file', true ) );
				$name = $name ?: ( get_the_title( $page_id ) ?: '#' . $page_id );
				?>
				<li class="xv-comic-page-item" data-xv-page-id="<?php echo (int) $page_id; ?>" data-name="<?php echo esc_attr( $name ); ?>" data-src="<?php echo esc_url( $full ?: '' ); ?>" data-thumb="<?php echo esc_url( $thumb ?: $full ?: '' ); ?>">
					<span class="xv-comic-page-number"><?php echo (int) $index + 1; ?></span>
					<?php if ( $thumb ) : ?><img src="<?php echo esc_url( $thumb ); ?>" alt="" loading="lazy" class="xv-comic-page-thumb"><?php endif; ?>
					<span class="xv-comic-page-name"><?php echo esc_html( $name ); ?></span>
				</li>
			<?php endforeach; ?>
		</ol>
		<p class="xv-comic-pages-empty" data-xv-pages-empty <?php echo $pages ? 'hidden' : ''; ?>><?php esc_html_e( 'No pages yet. Add images to start this chapter.', 'xin-v2' ); ?></p>
		<?php if ( current_user_can( 'upload_files' ) ) : ?>
			<details class="xv-comic-pages-fallback"><summary><?php esc_html_e( 'Upload files when saving (classic editor / studio)', 'xin-v2' ); ?></summary>
				<label><?php esc_html_e( 'Add image files', 'xin-v2' ); ?>
					<input type="file" name="xv_comic_pages_files[]" multiple accept="image/jpeg,image/png,image/webp,image/gif" data-xv-pages-files>
				</label>
				<p><?php printf( esc_html__( 'JPG, PNG, WebP or GIF. Up to %1$d files per form submission, %2$s each. For larger batches, use the media library above.', 'xin-v2' ), (int) ini_get( 'max_file_uploads' ), esc_html( size_format( wp_max_upload_size() ) ) ); ?></p>
			</details>
		<?php endif; ?>
		<p class="xv-comic-pages-help"><?php esc_html_e( 'Removing or replacing a page only detaches it from this chapter. The original stays in the media library.', 'xin-v2' ); ?></p>
		<noscript><p><?php esc_html_e( 'Enable JavaScript to reorder, preview, replace, or select media. File uploads are appended in the classic editor and studio.', 'xin-v2' ); ?></p></noscript>
		<dialog class="xv-comic-page-preview" data-xv-pages-preview aria-label="<?php esc_attr_e( 'Page preview', 'xin-v2' ); ?>">
			<button type="button" class="button xv-btn" data-xv-pages-close><?php esc_html_e( 'Close preview', 'xin-v2' ); ?></button>
			<img alt="">
		</dialog>
	</div>
	<?php
}

/**
 * Validate before touching _xin_pages. Missing/invalid nonce, malformed JSON,
 * unauthorized attachments and incomplete uploads leave the old list intact.
 * The containing editor also checks its own nonce and per-post capability.
 */
function xv_save_comic_pages_from_request( $chapter_id ) {
	$chapter_id = absint( $chapter_id );
	$old = xv_comic_pages( $chapter_id );
	if ( empty( $_POST['xv_comic_pages_present'] ) || 'chapter' !== get_post_type( $chapter_id ) || wp_is_post_revision( $chapter_id ) || wp_is_post_autosave( $chapter_id ) ) { return $old; }
	if ( ! current_user_can( 'edit_post', $chapter_id ) ) { return $old; }
	$nonce = isset( $_POST['xv_comic_pages_nonce'] ) && is_string( $_POST['xv_comic_pages_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['xv_comic_pages_nonce'] ) ) : '';
	if ( ! wp_verify_nonce( $nonce, 'xv_save_comic_pages' ) ) { return $old; }
	$raw = isset( $_POST['xv_comic_pages_order'] ) && is_string( $_POST['xv_comic_pages_order'] ) ? wp_unslash( $_POST['xv_comic_pages_order'] ) : '';
	$order = json_decode( $raw, true );
	$max = max( count( $old ), (int) apply_filters( 'xv_comic_pages_limit', 2000 ) );
	if ( ! is_array( $order ) || array_values( $order ) !== $order || count( $order ) > $max ) {
		xv_comic_pages_add_error( __( 'The page list is invalid or too long. Existing pages were not changed.', 'xin-v2' ) );
		return $old;
	}
	$allowed = array_fill_keys( $old, true );
	foreach ( $order as $item ) {
		if ( is_string( $item ) && preg_match( '/^upload:[0-9]+$/D', $item ) ) { continue; }
		if ( ! is_int( $item ) || $item < 1 || ( ! isset( $allowed[ $item ] ) && ( ! current_user_can( 'upload_files' ) || ! wp_attachment_is_image( $item ) || ! current_user_can( 'edit_post', $item ) ) ) ) {
			xv_comic_pages_add_error( __( 'One of the selected images is unavailable or not editable by you. Existing pages were not changed.', 'xin-v2' ) );
			return $old;
		}
	}

	$uploads = array();
	$files = isset( $_FILES['xv_comic_pages_files'] ) && is_array( $_FILES['xv_comic_pages_files'] ) ? $_FILES['xv_comic_pages_files'] : array();
	$names = isset( $files['name'] ) && is_array( $files['name'] ) ? $files['name'] : array();
	$expected = isset( $_POST['xv_comic_upload_count'] ) ? absint( $_POST['xv_comic_upload_count'] ) : 0;
	if ( $expected > 0 && $expected !== count( $names ) ) {
		xv_comic_pages_add_error( __( 'The server did not receive all files. Use the media library for large batches. Existing pages were not changed.', 'xin-v2' ) );
		return $old;
	}
	$failed = false;
	foreach ( $names as $index => $name ) {
		if ( ! is_string( $name ) || '' === $name ) { continue; }
		$error = isset( $files['error'][ $index ] ) ? (int) $files['error'][ $index ] : UPLOAD_ERR_NO_FILE;
		if ( UPLOAD_ERR_NO_FILE === $error ) { continue; }
		if ( ! current_user_can( 'upload_files' ) || UPLOAD_ERR_OK !== $error ) {
			$failed = true;
			xv_comic_pages_add_error( sprintf( __( 'Upload failed: %s. Check file size and your upload permission.', 'xin-v2' ), sanitize_file_name( $name ) ) );
			continue;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$_FILES['xv_comic_page_single'] = array(
			'name' => $name, 'type' => $files['type'][ $index ] ?? '',
			'tmp_name' => $files['tmp_name'][ $index ] ?? '', 'error' => $error,
			'size' => isset( $files['size'][ $index ] ) ? (int) $files['size'][ $index ] : 0,
		);
		add_filter( 'big_image_size_threshold', '__return_false' );
		$id = media_handle_upload( 'xv_comic_page_single', $chapter_id, array(), array(
			'test_form' => false, 'mimes' => array( 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif' ),
		) );
		remove_filter( 'big_image_size_threshold', '__return_false' );
		unset( $_FILES['xv_comic_page_single'] );
		if ( is_wp_error( $id ) || ! wp_attachment_is_image( $id ) ) {
			$failed = true;
			xv_comic_pages_add_error( sprintf( __( 'Upload failed: %s. Only valid JPG, PNG, WebP and GIF images are accepted.', 'xin-v2' ), sanitize_file_name( $name ) ) );
			continue;
		}
		$uploads[ $index ] = (int) $id;
	}
	$ids = array();
	$used_uploads = array();
	foreach ( $order as $item ) {
		if ( is_int( $item ) ) { $ids[] = $item; continue; }
		$index = (int) substr( $item, 7 );
		if ( ! isset( $uploads[ $index ] ) ) { $failed = true; continue; }
		$ids[] = $uploads[ $index ];
		$used_uploads[ $index ] = true;
	}
	// No-JS multipart uploads have no tokens: append them in browser order.
	foreach ( $uploads as $index => $id ) {
		if ( ! isset( $used_uploads[ $index ] ) ) { $ids[] = $id; }
	}
	$ids = array_values( array_unique( $ids ) );
	if ( $failed || count( $ids ) > $max ) {
		xv_comic_pages_add_error( __( 'Page changes were not saved. Existing pages are intact; successful uploads remain in the media library for retry.', 'xin-v2' ) );
		return $old;
	}
	if ( $ids ) { update_post_meta( $chapter_id, XV_PAGES, $ids ); }
	else { delete_post_meta( $chapter_id, XV_PAGES ); }
	return $ids;
}

function xv_comic_pages_enqueue( $post_id = 0 ) {
	$deps = array();
	if ( current_user_can( 'upload_files' ) ) {
		wp_enqueue_media( array( 'post' => (int) $post_id ) );
		$deps[] = 'media-views';
	}
	wp_enqueue_style( 'xv-comic-pages', get_theme_file_uri( 'assets/css/comic-pages.css' ), array(), xv_asset_ver( 'assets/css/comic-pages.css' ) );
	wp_enqueue_script( 'xv-comic-pages', get_theme_file_uri( 'assets/js/comic-pages.js' ), $deps, xv_asset_ver( 'assets/js/comic-pages.js' ), true );
	wp_localize_script( 'xv-comic-pages', 'xvComicPages', array(
		'up' => __( 'Move up', 'xin-v2' ), 'down' => __( 'Move down', 'xin-v2' ),
		'remove' => __( 'Remove from chapter', 'xin-v2' ), 'replace' => __( 'Replace image', 'xin-v2' ),
		'preview' => __( 'Page preview', 'xin-v2' ), 'page' => __( 'Page', 'xin-v2' ),
		'pending' => __( 'Not uploaded yet', 'xin-v2' ), 'mediaTitle' => __( 'Select chapter images', 'xin-v2' ),
		'usePages' => __( 'Use selected images', 'xin-v2' ), 'clearAsk' => __( 'Remove all pages from this chapter? Media files will not be deleted.', 'xin-v2' ),
		'changed' => __( 'Unsaved page changes. Save the chapter to apply.', 'xin-v2' ),
		'filesError' => __( 'Your browser cannot prepare these files. Please use the media library instead.', 'xin-v2' ),
	) );
}
function xv_comic_pages_author_assets() {
	if ( function_exists( 'xv_is_author_area' ) && xv_is_author_area() && xv_can_author() ) {
		$id = isset( $_GET['part'] ) ? absint( $_GET['part'] ) : 0;
		xv_comic_pages_enqueue( $id && 'chapter' === get_post_type( $id ) && current_user_can( 'edit_post', $id ) ? $id : 0 );
	}
}
add_action( 'wp_enqueue_scripts', 'xv_comic_pages_author_assets', 30 );
function xv_comic_pages_admin_assets( $hook ) {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) && $screen && 'chapter' === $screen->post_type ) {
		xv_comic_pages_enqueue( isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0 );
	}
}
add_action( 'admin_enqueue_scripts', 'xv_comic_pages_admin_assets', 20 );
/** Authors may pick their own uploads; editors retain the full media library. */
add_filter( 'ajax_query_attachments_args', static function ( $args ) {
	if ( ! current_user_can( 'edit_others_posts' ) ) { $args['author'] = get_current_user_id(); }
	return $args;
} );
