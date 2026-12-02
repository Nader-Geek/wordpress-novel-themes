<?php
/**
 * Disposable WordPress only; active comic theme + patched xi-novel-import.
 *   wp eval-file tools/tests/comics-storage.php
 * All HTTP is intercepted. This is NOT a live S3-provider certification.
 */
if ( ! defined( 'ABSPATH' ) || ! function_exists( 'xni_s3_sync_batch' ) || ! function_exists( 'xv_comic_reader_sources' ) ) {
	throw new RuntimeException( 'Activate XI Comics and xi-novel-import first.' );
}
if ( defined( 'XNI_S3_KEY' ) || defined( 'XNI_S3_SECRET' ) ) { throw new RuntimeException( 'Use a disposable install without real storage constants.' ); }
$results = array(); $posts = array(); $requests = array(); $fail_id = 0;
$old_settings = get_option( XNI_S3_OPTION, null );
$assert = static function ( $ok, $label ) use ( &$results ) {
	$results[] = (bool) $ok; echo ( $ok ? 'PASS ' : 'FAIL ' ) . $label . "\n";
};
$mock = static function ( $pre, $args, $url ) use ( &$requests, &$fail_id ) {
	$requests[] = array( 'url' => $url, 'args' => $args );
	$fail = $fail_id && false !== strpos( $url, '/' . $fail_id . '/' ) && 'PUT' === $args['method'];
	return array( 'headers' => array(), 'body' => '', 'response' => array( 'code' => $fail ? 503 : 200, 'message' => $fail ? 'Simulated outage' : 'OK' ) );
};
add_filter( 'pre_http_request', $mock, 10, 3 );
$make_post = static function ( $type, $meta = array(), $status = 'publish' ) use ( &$posts ) {
	$id = wp_insert_post( array( 'post_type' => $type, 'post_title' => 'Storage QA ' . wp_generate_password( 8, false ), 'post_status' => $status, 'meta_input' => $meta ), true );
	if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
	$posts[] = $id; return $id;
};
$make_image = static function () use ( &$posts ) {
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$gd = imagecreatetruecolor( 30, 60 ); ob_start(); imagepng( $gd ); $bytes = ob_get_clean(); imagedestroy( $gd );
	$upload = wp_upload_bits( 'storageqa-' . wp_generate_password( 8, false ) . '.png', null, $bytes );
	if ( $upload['error'] ) { throw new RuntimeException( $upload['error'] ); }
	$id = wp_insert_attachment( array( 'post_title' => 'Storage QA image', 'post_mime_type' => 'image/png', 'post_status' => 'inherit' ), $upload['file'] );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
	$posts[] = $id; return $id;
};
$config = array( 'enabled' => 1, 'endpoint' => 'https://storage.example.invalid', 'bucket' => 'comics-qa', 'region' => 'us-east-1', 'key' => 'FAKE-QA-ACCESS', 'secret' => 'not-a-real-storage-secret', 'base_url' => 'https://cdn.example.invalid', 'keep_local' => 1, 'public_acl' => 0, 'path_style' => 1, 'mirrors' => "Mirror QA|https://mirror.example.invalid\ninvalid|javascript:bad" );
try {
	update_option( XNI_S3_OPTION, array( 'enabled' => 0 ) );
	$assert( 0 === xni_s3_sync_batch()['ok'] && ! $requests, 'disabled storage performs no HTTP requests' );
	$comic = $make_post( 'novel', array( '_xin_format' => 'comic' ) );
	$text = $make_post( 'novel' );
	$chapter = $make_post( 'chapter', array( '_xin_novel' => $comic ) );
	$legacy = $make_post( 'chapter', array( '_xin_format' => 'comic' ) );
	$stale = $make_post( 'chapter', array( '_xin_novel' => $text, '_xin_format' => 'comic' ) );
	$trash = $make_post( 'chapter', array( '_xin_novel' => $comic ), 'trash' );
	$ids = array_map( 'intval', $GLOBALS['wpdb']->get_col( "SELECT p.ID FROM {$GLOBALS['wpdb']->posts} p WHERE " . xni_s3_comic_chapter_where() ) );
	$assert( in_array( $chapter, $ids, true ) && ! metadata_exists( 'post', $chapter, '_xin_format' ), 'storage discovery includes imported chapters through the parent format' );
	$assert( in_array( $legacy, $ids, true ), 'legacy standalone comic flag remains compatible' );
	$assert( ! in_array( $stale, $ids, true ) && ! in_array( $trash, $ids, true ), 'a real text parent overrides stale chapter metadata; trashed chapters are excluded' );
	$assert( xni_s3_stats()['chapters'] === count( $ids ), 'storage-screen count and synchronization use the same parent-resolved definition' );
	$image1 = $make_image(); $image2 = $make_image();
	update_post_meta( $chapter, '_xin_pages', array( $image2, $image1 ) );
	update_option( XNI_S3_OPTION, $config );
	$report = xni_s3_offload_chapter( $chapter );
	$assert( 2 === $report['ok'] && 0 === $report['failed'], 'the actual offload path handles an ordered image chapter with mocked HTTP' );
	$assert( file_exists( get_attached_file( $image1 ) ) && get_post_meta( $image1, '_xni_s3_key', true ), 'successful offload keeps local files by default and records the object key' );
	$last = $requests[ count( $requests ) - 1 ];
	$assert( 'PUT' === $last['args']['method'] && 0 === strpos( $last['args']['headers']['Authorization'], 'AWS4-HMAC-SHA256 ' ) && hash( 'sha256', $last['args']['body'] ) === $last['args']['headers']['x-amz-content-sha256'], 'offload uses signed PUT requests and a matching payload checksum' );
	$remote = get_post_meta( $image1, '_xni_s3_url', true );
	$assert( $remote === wp_get_attachment_url( $image1 ) && $remote === wp_get_attachment_image_url( $image1, 'thumbnail' ), 'reader and previews use an existing remote original, not a nonexistent thumbnail' );
	$js = wp_prepare_attachment_for_js( $image1 );
	$assert( array( 'full' ) === array_keys( $js['sizes'] ) && $remote === $js['sizes']['full']['url'], 'WordPress media dialog also uses the offloaded original' );
	$meta = wp_get_attachment_metadata( $image1 );
	$assert( false === apply_filters( 'wp_calculate_image_srcset', array( 150 => array( 'url' => 'bad-thumb.png' ) ), array( 30, 60 ), $remote, $meta, $image1 ), 'srcset never points at derivatives that were not offloaded' );
	$sources = xv_comic_reader_sources( $chapter );
	$key2 = get_post_meta( $image2, '_xni_s3_key', true );
	$assert( count( $sources ) === 2 && 'https://mirror.example.invalid/' . $key2 === $sources[1]['urls'][0], 'XIN-V2 exposes the original importer mirror hook and preserves page order' );
	delete_post_meta( $image1, '_xni_s3_key' );
	$assert( count( xv_comic_reader_sources( $chapter ) ) === 1, 'a partial chapter is never offered as a complete mirror' );
	update_post_meta( $image1, '_xni_s3_key', xni_s3_key_for( $image1 ) );
	$malformed = static function ( $sources ) { $sources[] = array( 'id' => 'bad', 'label' => 'Bad', 'urls' => array( 'javascript:alert(1)', 'https://ok.example.invalid/2' ) ); return $sources; };
	add_filter( 'xv_comic_reader_sources', $malformed );
	$assert( count( xv_comic_reader_sources( $chapter ) ) === 2, 'invalid alternate-source URL schemes are rejected before emitting JSON' );
	remove_filter( 'xv_comic_reader_sources', $malformed );
	$before = count( $requests );
	update_post_meta( $chapter, '_xin_pages', array( $image1 ) );
	$assert( count( $requests ) === $before && get_post( $image2 ), 'removing a page neither deletes nor reuploads an existing remote attachment' );
	$image3 = $make_image(); $fail_id = $image3;
	update_post_meta( $chapter, '_xin_pages', array( $image1, $image3 ) );
	$assert( ! get_post_meta( $image3, '_xni_s3_key', true ) && file_exists( get_attached_file( $image3 ) ), 'a failed automatic offload leaves the local image readable and unmarked' );
	$fail_id = 0;
	$before = count( $requests ); update_post_meta( $comic, '_xin_pages', array( $image3 ) );
	$assert( count( $requests ) === $before, 'the page-save offload hook ignores unrelated post types' );

	// Prove progress beyond the old first-40-chapters bottleneck and within a chapter.
	update_option( XNI_S3_OPTION, array( 'enabled' => 0 ) );
	$batch = array();
	for ( $i = 0; $i < 40; ++$i ) { $batch[] = $make_post( 'chapter', array( '_xin_novel' => $comic, '_xin_pages' => array( $image1 ) ) ); }
	$a = $make_image(); $b = $make_image(); $c = $make_image();
	$batch[] = $make_post( 'chapter', array( '_xin_novel' => $comic, '_xin_pages' => array( $a, $b ) ) );
	$batch[] = $make_post( 'chapter', array( '_xin_novel' => $comic, '_xin_pages' => array( $c ) ) );
	update_option( XNI_S3_OPTION, $config );
	$one = xni_s3_sync_batch( array( 'chapter' => $batch[0] ), 1 );
	$assert( $one['more'] && 0 === $one['ok'], 'backfill skips already uploaded pages and advances past 40 completed chapters' );
	$two = xni_s3_sync_batch( $one['cursor'], 1 );
	$assert( $two['more'] && 1 === $two['ok'] && 1 === $two['cursor']['page'] && get_post_meta( $a, '_xni_s3_key', true ), 'backfill uploads only its budget and resumes at the next page' );
	$fail_id = $b; $three = xni_s3_sync_batch( $two['cursor'], 1 );
	$four = xni_s3_sync_batch( $three['cursor'], 1 );
	$assert( 1 === $three['failed'] && 1 === $four['ok'] && ! $four['more'] && get_post_meta( $c, '_xni_s3_key', true ), 'one failed upload cannot starve later pages or chapters' );
	$fail_id = 0; $retry = xni_s3_sync_batch( array( 'chapter' => $batch[40] ) );
	$assert( 1 === $retry['ok'] && get_post_meta( $b, '_xni_s3_key', true ), 'a new pass retries the failed page without resending successful pages' );
	$candidate = xni_s3_settings_from_post( array( 'secret' => '', 'mirrors' => array( 'malformed' ) ) );
	$assert( $config['secret'] === $candidate['secret'] && '' === $candidate['mirrors'], 'blank saved secrets are retained while malformed setting fields are safely rejected' );
	define( 'XNI_S3_KEY', 'FAKE-CONSTANT-KEY' ); define( 'XNI_S3_SECRET', 'FAKE-CONSTANT-SECRET' );
	$candidate = xni_s3_settings_from_post( $config );
	$assert( '' === $candidate['key'] && '' === $candidate['secret'] && 'FAKE-CONSTANT-SECRET' === xni_s3_settings()['secret'], 'wp-config credentials remain usable but can never be copied into saved options' );

} finally {
	// Retain the HTTP interceptor until attachment cleanup is complete.
	foreach ( array_reverse( $posts ) as $id ) {
		if ( 'attachment' === get_post_type( $id ) ) { wp_delete_attachment( $id, true ); }
		else { wp_delete_post( $id, true ); }
	}
	if ( null === $old_settings ) { delete_option( XNI_S3_OPTION ); }
	else { update_option( XNI_S3_OPTION, $old_settings ); }
	remove_filter( 'pre_http_request', $mock, 10 );
}
$failed = count( array_filter( $results, static function ( $pass ) { return ! $pass; } ) );
echo count( $results ) . ' storage checks, ' . $failed . " failures (HTTP mocked).\n";
if ( $failed ) { throw new RuntimeException( 'Comic storage checks failed.' ); }
