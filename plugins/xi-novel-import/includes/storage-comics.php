<?php
/**
 * Theme-independent comic compatibility and bounded storage backfill.
 * The canonical data is novel/chapter + _xin_novel/_xin_format/_xin_pages.
 *
 * @package XI_Novel_Import
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function xni_s3_chapter_pages( $chapter_id ) {
	$pages = get_post_meta( $chapter_id, '_xin_pages', true );
	return is_array( $pages ) ? array_values( array_unique( array_filter( array_map( 'absint', $pages ) ) ) ) : array();
}

/**
 * SQL for a posts table aliased p. Resolve format through the actual parent;
 * the chapter flag is a fallback only for legacy chapters without a valid
 * parent. A title later converted to text must not be offloaded as a comic.
 */
function xni_s3_comic_chapter_where() {
	global $wpdb;
	$relation = "SELECT 1 FROM {$wpdb->postmeta} rel INNER JOIN {$wpdb->posts} title ON title.ID = rel.meta_value WHERE rel.post_id = p.ID AND rel.meta_key = '_xin_novel' AND title.post_type = 'novel'";
	return "p.post_type = 'chapter' AND p.post_status NOT IN ('trash','auto-draft','inherit') AND (EXISTS ({$relation} AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} fmt WHERE fmt.post_id = title.ID AND fmt.meta_key = '_xin_format' AND fmt.meta_value = 'comic')) OR (NOT EXISTS ({$relation}) AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} ownfmt WHERE ownfmt.post_id = p.ID AND ownfmt.meta_key = '_xin_format' AND ownfmt.meta_value = 'comic')))";
}

/**
 * One manual backfill click: at most 20 pending upload attempts / 40 chapters.
 * Already offloaded pages do not consume the upload budget. The cursor also
 * advances past failed files, so an unavailable file cannot starve later pages.
 * At the end, the caller clears the cursor; the next pass retries any failures.
 * No remote requests are made when storage is disabled.
 *
 * @return array{ok:int, failed:int, errors:array, more:bool, cursor:array}
 */
function xni_s3_sync_batch( $cursor = array(), $limit = 20, $chapter_limit = 40 ) {
	global $wpdb;
	$report = array( 'ok' => 0, 'failed' => 0, 'errors' => array(), 'more' => false, 'cursor' => array() );
	if ( ! xni_s3_enabled() ) { return $report; }
	$cursor = is_array( $cursor ) ? $cursor : array();
	$start = max( 1, absint( $cursor['chapter'] ?? 1 ) );
	$offset = absint( $cursor['page'] ?? 0 );
	$limit = max( 1, min( 20, (int) $limit ) );
	$chapter_limit = max( 1, min( 40, (int) $chapter_limit ) );
	$ids = $wpdb->get_col( $wpdb->prepare(
		"SELECT p.ID FROM {$wpdb->posts} p WHERE " . xni_s3_comic_chapter_where() . " AND p.ID >= %d AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} pages WHERE pages.post_id = p.ID AND pages.meta_key = '_xin_pages') ORDER BY p.ID ASC LIMIT %d",
		$start, $chapter_limit + 1
	) );
	$attempted = 0;
	foreach ( array_slice( $ids, 0, $chapter_limit ) as $i => $chapter_id ) {
		$chapter_id = (int) $chapter_id;
		$pages = xni_s3_chapter_pages( $chapter_id );
		for ( $j = $chapter_id === $start ? $offset : 0, $count = count( $pages ); $j < $count; ++$j ) {
			$page_id = $pages[ $j ];
			if ( get_post_meta( $page_id, '_xni_s3_key', true ) ) { continue; }
			$result = xni_s3_offload( $page_id );
			++$attempted;
			if ( is_wp_error( $result ) ) {
				++$report['failed'];
				$report['errors'][] = $result->get_error_message();
			} else { ++$report['ok']; }
			if ( $attempted >= $limit ) {
				$report['more'] = $j + 1 < $count || $i + 1 < count( $ids );
				$report['cursor'] = $j + 1 < $count ? array( 'chapter' => $chapter_id, 'page' => $j + 1 ) : array( 'chapter' => $chapter_id + 1, 'page' => 0 );
				return $report;
			}
		}
		$report['cursor'] = array( 'chapter' => $chapter_id + 1, 'page' => 0 );
	}
	$report['more'] = count( $ids ) > $chapter_limit;
	return $report;
}

/** Only originals are offloaded; never invent remote thumbnail/srcset URLs. */
add_filter( 'image_downsize', static function ( $value, $attachment_id ) {
	$url = get_post_meta( $attachment_id, '_xni_s3_url', true );
	if ( ! $url || ! wp_attachment_is_image( $attachment_id ) ) { return $value; }
	$meta = wp_get_attachment_metadata( $attachment_id );
	return array( $url, (int) ( $meta['width'] ?? 0 ), (int) ( $meta['height'] ?? 0 ), false );
}, 20, 2 );
add_filter( 'wp_calculate_image_srcset', static function ( $sources, $size, $src, $meta, $attachment_id ) {
	return get_post_meta( $attachment_id, '_xni_s3_url', true ) ? false : $sources;
}, 20, 5 );
add_filter( 'wp_prepare_attachment_for_js', static function ( $response, $attachment ) {
	$url = get_post_meta( $attachment->ID, '_xni_s3_url', true );
	if ( $url && 'image' === $response['type'] ) {
		$response['url'] = $url;
		$response['sizes'] = array( 'full' => array( 'url' => $url, 'width' => $response['width'] ?? 0, 'height' => $response['height'] ?? 0, 'orientation' => $response['orientation'] ?? 'portrait' ) );
	}
	return $response;
}, 20, 2 );
