<?php
/**
 * Run ONLY on a disposable WordPress install with XI Comics active:
 *   wp eval-file tools/tests/comics-integration.php
 * Repeat with xin-v2-kit enabled and disabled. Fixtures are removed in finally.
 */
if ( ! defined( 'ABSPATH' ) || ! function_exists( 'xv_save_comic_pages_from_request' ) ) {
	throw new RuntimeException( 'Load this file through WordPress with the comic theme active.' );
}
$results = array();
$assert = static function ( $ok, $label ) use ( &$results ) {
	$results[] = array( 'pass' => (bool) $ok, 'test' => $label );
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $label . "\n";
};
$posts = array(); $users = array(); $terms = array();
$old_user = get_current_user_id();
$old_settings = get_option( 'xv_settings', array() );
$old_get = $_GET; $old_post = $_POST; $old_files = $_FILES;
$make_post = static function ( $type, $title, $meta = array(), $status = 'publish', $author = 0 ) use ( &$posts ) {
	$id = wp_insert_post( array( 'post_type' => $type, 'post_title' => $title, 'post_content' => $title, 'post_status' => $status, 'post_author' => $author ?: get_current_user_id(), 'meta_input' => $meta ), true );
	if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
	$posts[] = $id;
	return $id;
};
$prefix = 'comicqa' . wp_rand( 100000, 999999 );
try {
	foreach ( array( 'editor', 'author', 'subscriber' ) as $role ) {
		$id = wp_insert_user( array( 'user_login' => $prefix . $role, 'user_pass' => wp_generate_password( 32 ), 'role' => $role ) );
		if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
		$users[ $role ] = $id;
	}
	wp_set_current_user( $users['editor'] );
	xv_seed_comic_types();
	xv_set_opt( 'comics', true ); xv_set_opt( 'comics_only', true ); $_GET = array();
	$assert( taxonomy_exists( 'comic_type' ), 'comic_type is registered' );
	$assert( count( array_intersect( array_keys( xv_comic_type_options() ), array( 'manga', 'manhwa', 'manhua', 'comic', 'webtoon' ) ) ) === 5, 'all five standard types exist' );
	$registered = get_registered_meta_keys( 'post', 'chapter' );
	$assert( isset( $registered['_xin_pages'] ) && false === $registered['_xin_pages']['show_in_rest'], 'chapter page IDs are not exposed in REST' );
	$comic = $make_post( 'novel', $prefix . ' comic', array( '_xin_format' => 'comic' ), 'publish', $users['author'] );
	$text = $make_post( 'novel', $prefix . ' text (legacy, no format)' );
	$draft_parent = $make_post( 'novel', $prefix . ' private comic', array( '_xin_format' => 'comic' ), 'draft' );
	$chapter = $make_post( 'chapter', $prefix . ' comic chapter', array( '_xin_novel' => $comic, '_xin_number' => 1 ), 'publish', $users['author'] );
	$text_chapter = $make_post( 'chapter', $prefix . ' text chapter', array( '_xin_novel' => $text, '_xin_number' => 1 ) );
	$unlisted_chapter = $make_post( 'chapter', $prefix . ' unpublished parent', array( '_xin_novel' => $draft_parent ) );
	$article = $make_post( 'post', $prefix . ' announcement' );
	$assert( ! metadata_exists( 'post', $text, '_xin_format' ) && 'novel' === xv_novel_format( $text ), 'legacy text title is not silently converted' );
	$assert( ! metadata_exists( 'post', $chapter, '_xin_format' ) && xv_chapter_is_comic( $chapter ), 'imported chapter resolves format from parent without migration' );
	$assert( false === apply_filters( 'use_block_editor_for_post', true, get_post( $chapter ) ), 'comic chapter uses the native multipart editor' );
	$assert( true === apply_filters( 'use_block_editor_for_post', true, get_post( $text_chapter ) ), 'text chapter keeps its existing block editor' );
	$novels = wp_list_pluck( xv_get_novels( 'latest', 1000 ), 'ID' );
	$chapters = wp_list_pluck( xv_get_latest_chapters( 1000 ), 'ID' );
	$assert( in_array( $comic, $novels, true ) && ! in_array( $text, $novels, true ), 'home discovery contains comics, not text titles' );
	$assert( in_array( $chapter, $chapters, true ) && ! in_array( $text_chapter, $chapters, true ), 'updates include imported comic chapters but exclude text chapters' );
	$assert( ! in_array( $unlisted_chapter, $chapters, true ), 'updates do not leak chapters belonging to unpublished titles' );
	$assert( in_array( $text_chapter, xv_chapter_index( $text ), true ), 'public discovery filter does not break legacy chapter indexes' );
	$assert( xv_discovery_allows_post( $chapter ) && xv_discovery_allows_post( $article ) && ! xv_discovery_allows_post( $text_chapter ) && ! xv_discovery_allows_post( $unlisted_chapter ), 'activity feeds apply comic/public-parent rules without hiding announcements' );

	$shared_genre = wp_insert_term( $prefix . ' shared', 'genre' );
	$text_genre = wp_insert_term( $prefix . ' text-only', 'genre' );
	if ( is_wp_error( $shared_genre ) || is_wp_error( $text_genre ) ) { throw new RuntimeException( 'Fixture terms failed.' ); }
	$terms = array( (int) $shared_genre['term_id'], (int) $text_genre['term_id'] );
	wp_set_object_terms( $comic, array( $terms[0] ), 'genre' );
	wp_set_object_terms( $text, $terms, 'genre' );
	$genre_list = xv_discovery_terms( 'genre' );
	$assert( ! in_array( $terms[1], wp_list_pluck( $genre_list, 'term_id' ), true ), 'comic discovery does not advertise text-only genres' );
	$shared = array_values( array_filter( $genre_list, static function ( $term ) use ( $terms ) { return $term->term_id === $terms[0]; } ) );
	$assert( 1 === $shared[0]->count && 2 === get_term( $terms[0], 'genre' )->count, 'comic term counts are accurate without corrupting the shared WordPress term cache' );
	$_POST = array( 'xv_format' => 'comic', 'xv_direction' => 'rtl', 'xv_comic_type' => 'manga' );
	xv_save_comic_settings_from_request( $comic );
	$assert( 'rtl' === xv_comic_direction( $comic ) && 'manga' === xv_comic_type( $comic )->slug, 'comic type and direction save together' );
	$_POST = array( 'xv_format' => 'bad-format', 'xv_direction' => 'javascript', 'xv_comic_type' => 'missing-type' );
	xv_save_comic_settings_from_request( $comic );
	$assert( xv_is_comic( $comic ) && 'rtl' === xv_comic_direction( $comic ) && 'manga' === xv_comic_type( $comic )->slug, 'invalid comic settings cannot overwrite valid values' );

	// Real image attachments exercise WP metadata, CDN source generation and ownership.
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$image_ids = array();
	foreach ( array( 'page-10', 'page-2', 'page-1' ) as $name ) {
		$bitmap = imagecreatetruecolor( 20, 40 ); ob_start(); imagepng( $bitmap ); $bytes = ob_get_clean(); imagedestroy( $bitmap );
		$upload = wp_upload_bits( $prefix . '-' . $name . '.png', null, $bytes );
		if ( $upload['error'] ) { throw new RuntimeException( $upload['error'] ); }
		$id = wp_insert_attachment( array( 'post_title' => $name, 'post_author' => $users['author'], 'post_mime_type' => 'image/png', 'post_status' => 'inherit' ), $upload['file'] );
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
		$image_ids[] = $id; $posts[] = $id;
	}
	$foreign = wp_insert_attachment( array( 'post_title' => 'foreign-private', 'post_author' => $users['editor'], 'post_mime_type' => 'image/png', 'post_status' => 'private' ) ); $posts[] = $foreign;
	$nonimage = wp_insert_attachment( array( 'post_title' => 'not-image', 'post_author' => $users['author'], 'post_mime_type' => 'application/pdf', 'post_status' => 'inherit' ) ); $posts[] = $nonimage;
	update_post_meta( $chapter, XV_PAGES, $image_ids );
	wp_set_current_user( $users['author'] );
	$request = static function ( $ids, $nonce = true ) {
		$_FILES = array();
		$_POST = array( 'xv_comic_pages_present' => 1, 'xv_comic_pages_nonce' => $nonce ? wp_create_nonce( 'xv_save_comic_pages' ) : 'invalid', 'xv_comic_pages_order' => wp_slash( wp_json_encode( $ids ) ) );
	};
	$reversed = array_reverse( $image_ids );
	$request( $reversed ); xv_save_comic_pages_from_request( $chapter );
	$assert( $reversed === xv_comic_pages( $chapter ), 'ordered page IDs persist exactly' );
	$request( array( $image_ids[0] ), false ); xv_save_comic_pages_from_request( $chapter );
	$assert( $reversed === xv_comic_pages( $chapter ), 'invalid nonce leaves page list intact' );
	$_POST = array(); xv_save_comic_pages_from_request( $chapter );
	$assert( $reversed === xv_comic_pages( $chapter ), 'quick edits / requests without manager fields preserve pages' );
	$request( array( $foreign ) ); xv_save_comic_pages_from_request( $chapter );
	$assert( $reversed === xv_comic_pages( $chapter ), 'author cannot attach another user private image by guessing its ID' );
	$request( array( $nonimage ) ); xv_save_comic_pages_from_request( $chapter );
	$assert( $reversed === xv_comic_pages( $chapter ), 'non-image attachment IDs are rejected' );
	$request( array() ); $_POST['xv_comic_pages_order'] = '{broken'; xv_save_comic_pages_from_request( $chapter );
	$assert( $reversed === xv_comic_pages( $chapter ), 'malformed JSON never clears existing pages' );
	$request( array( (string) $image_ids[0] ) ); xv_save_comic_pages_from_request( $chapter );
	$assert( $reversed === xv_comic_pages( $chapter ), 'malformed ID types are rejected atomically' );
	$request( array( 'upload:99' ) ); xv_save_comic_pages_from_request( $chapter );
	$assert( $reversed === xv_comic_pages( $chapter ), 'missing upload tokens do not destroy the old list' );
	$request( array( $image_ids[0] ) );
	$_POST['xv_comic_upload_count'] = 2;
	$_FILES['xv_comic_pages_files'] = array( 'name' => array( 'page.png' ), 'error' => array( UPLOAD_ERR_PARTIAL ) );
	xv_save_comic_pages_from_request( $chapter );
	$assert( $reversed === xv_comic_pages( $chapter ), 'server-truncated uploads leave the old list intact' );
	wp_set_current_user( $users['subscriber'] );
	$request( array() ); xv_save_comic_pages_from_request( $chapter );
	$assert( $reversed === xv_comic_pages( $chapter ), 'subscriber cannot edit pages even with a nonce' );
	wp_set_current_user( $users['author'] );
	$request( array( $image_ids[0], $image_ids[0], $image_ids[1] ) ); xv_save_comic_pages_from_request( $chapter );
	$assert( array( $image_ids[0], $image_ids[1] ) === xv_comic_pages( $chapter ), 'duplicates are removed without changing order' );
	$request( array() ); xv_save_comic_pages_from_request( $chapter );
	$assert( array() === xv_comic_pages( $chapter ), 'intentional removal of every page is saved' );
	$assert( get_post( $image_ids[0] ) && file_exists( get_attached_file( $image_ids[0] ) ), 'removing pages does not delete original attachment or file' );
	update_post_meta( $chapter, XV_PAGES, array( $image_ids[0] ) );
	$sources = xv_comic_page_sources( $chapter );
	$assert( isset( $sources[0]['src'] ) && $sources[0]['width'] === 20 && $sources[0]['height'] === 40, 'reader uses full image dimensions and ordered sources' );
	// Simulate a CDN adapter; no network or paid storage credentials are involved.
	$cdn = static function ( $url, $id ) use ( $image_ids ) { return $id === $image_ids[0] ? 'https://cdn.example.test/comic-page.png' : $url; };
	add_filter( 'wp_get_attachment_url', $cdn, 10, 2 );
	$sources = xv_comic_page_sources( $chapter );
	$assert( 'https://cdn.example.test/comic-page.png' === $sources[0]['src'], 'reader respects the WordPress attachment URL/CDN filter' );
	remove_filter( 'wp_get_attachment_url', $cdn, 10 );

	wp_set_current_user( $users['editor'] ); $_POST = array(); $_FILES = array();
	$main_query = static function ( $args ) {
		$old_main = $GLOBALS['wp_the_query']; $q = new WP_Query(); $GLOBALS['wp_the_query'] = $q;
		$q->query( $args ); $GLOBALS['wp_the_query'] = $old_main;
		return wp_list_pluck( $q->posts, 'ID' );
	};
	$found = $main_query( array( 'post_type' => 'novel', 'posts_per_page' => 1000 ) );
	$assert( in_array( $comic, $found, true ) && ! in_array( $text, $found, true ), 'main catalog query is comic-only by default' );
	$found = $main_query( array( 's' => $prefix, 'post_type' => array( 'novel', 'chapter', 'post', 'page' ), 'posts_per_page' => 1000, 'post_status' => 'publish' ) );
	$assert( in_array( $comic, $found, true ) && in_array( $chapter, $found, true ) && in_array( $article, $found, true ) && ! in_array( $text, $found, true ) && ! in_array( $text_chapter, $found, true ), 'search filters comic titles/chapters while preserving announcements and pages' );
	$_GET['comic_kind'] = array( 'manga' );
	$found = $main_query( array( 'post_type' => 'novel', 'posts_per_page' => 1000 ) );
	$assert( in_array( $comic, $found, true ) && ! in_array( $text, $found, true ), 'comic type filter works with the main catalog query' );
	$_GET = array();
	xv_set_opt( 'comics_only', false );
	$assert( in_array( $terms[1], wp_list_pluck( xv_discovery_terms( 'genre' ), 'term_id' ), true ), 'hybrid mode restores text-only taxonomy choices' );
	$found = wp_list_pluck( xv_get_novels( 'latest', 1000 ), 'ID' );
	$assert( in_array( $comic, $found, true ) && in_array( $text, $found, true ), 'hybrid mode restores text titles without a migration' );
	$_GET['format'] = 'comic';
	$found = wp_list_pluck( xv_get_novels( 'latest', 1000 ), 'ID' );
	$assert( in_array( $comic, $found, true ) && ! in_array( $text, $found, true ), 'hybrid format=comic filter remains supported' );
	$_GET['format'] = 'novel';
	$found = wp_list_pluck( xv_get_novels( 'latest', 1000 ), 'ID' );
	$assert( ! in_array( $comic, $found, true ) && in_array( $text, $found, true ), 'hybrid text filter includes titles without format metadata' );
	$assert( 'novel' === get_post_type( $comic ) && 'chapter' === get_post_type( $chapter ), 'original post type identifiers are unchanged' );
	$_GET = array(); wp_set_current_user( $users['subscriber'] );
	$progress_request = new WP_REST_Request( 'POST', '/xin/v2/progress' );
	$progress_request->set_param( 'chapter', $chapter );
	$progress_response = rest_do_request( $progress_request );
	$assert( 200 === $progress_response->get_status() && $chapter === xv_progress( $comic ), 'authenticated progress saves an open published chapter' );
	$closed = $make_post( 'chapter', $prefix . ' locked', array( '_xin_novel' => $comic, '_xin_locked' => '1' ), 'publish', $users['author'] );
	$progress_request->set_param( 'chapter', $closed );
	$assert( 403 === rest_do_request( $progress_request )->get_status() && $chapter === xv_progress( $comic ), 'locked chapters cannot replace a reader progress record' );
	$progress_request->set_param( 'chapter', $unlisted_chapter );
	$assert( 403 === rest_do_request( $progress_request )->get_status(), 'progress rejects a chapter under an unpublished title' );
	wp_set_current_user( 0 ); $progress_request->set_param( 'chapter', $chapter );
	$assert( 401 === rest_do_request( $progress_request )->get_status(), 'anonymous progress requests are rejected' );

	xv_comic_pages_errors();
} finally {
	$_POST = array(); $_FILES = array(); $_GET = array();
	foreach ( array_reverse( $posts ) as $id ) {
		if ( 'attachment' === get_post_type( $id ) ) { wp_delete_attachment( $id, true ); }
		else { wp_delete_post( $id, true ); }
	}
	foreach ( $terms as $term_id ) { wp_delete_term( $term_id, 'genre' ); }
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $users as $id ) { wp_delete_user( $id ); }
	update_option( 'xv_settings', $old_settings ); wp_set_current_user( $old_user );
	$_GET = $old_get; $_POST = $old_post; $_FILES = $old_files;
	xv_comics_forget_discovery();
}
$failed = count( array_filter( $results, static function ( $row ) { return ! $row['pass']; } ) );
echo count( $results ) . ' checks, ' . $failed . ' failures; Kit ' . ( defined( 'XIN_V2_KIT' ) ? 'enabled' : 'disabled' ) . ".\n";
if ( $failed ) { throw new RuntimeException( 'Comic integration tests failed.' ); }
