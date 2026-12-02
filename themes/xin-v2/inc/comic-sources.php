<?php
/** Alternate image servers using the existing XIN-Com source-filter contract. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Page metadata is deliberately separate from alternate servers. No sources
 * are emitted for a locked chapter by the reader template.
 *
 * @return array<int, array{id:string, label:string, urls:array}>
 */
function xv_comic_reader_sources( $chapter_id, $pages = null ) {
	$pages = null === $pages ? xv_comic_page_sources( $chapter_id ) : $pages;
	$urls = wp_list_pluck( $pages, 'src' );
	if ( ! $urls ) { return array(); }
	$default = array( 'id' => 'default', 'label' => __( 'Primary', 'xin-v2' ), 'urls' => $urls );
	// Keep the original importer/CDN extension point, not its old theme dependency.
	$sources = (array) apply_filters( 'xin_comic_page_sources', array( $default ), $chapter_id );
	$sources = (array) apply_filters( 'xv_comic_reader_sources', $sources, $chapter_id );
	$out = array( 'default' => $default );
	foreach ( $sources as $source ) {
		if ( ! is_array( $source ) || ! isset( $source['id'], $source['label'], $source['urls'] ) || ! is_string( $source['id'] ) || ! is_string( $source['label'] ) || ! is_array( $source['urls'] ) || count( $source['urls'] ) !== count( $urls ) ) { continue; }
		$id = sanitize_key( $source['id'] );
		if ( ! $id ) { continue; }
		$clean = array();
		foreach ( $source['urls'] as $url ) {
			if ( ! is_string( $url ) || ! in_array( wp_parse_url( $url, PHP_URL_SCHEME ), array( 'http', 'https' ), true ) || ! wp_parse_url( $url, PHP_URL_HOST ) ) { continue; }
			$clean[] = esc_url_raw( $url, array( 'http', 'https' ) );
		}
		if ( count( $clean ) !== count( $urls ) ) { continue; }
		$out[ $id ] = array( 'id' => $id, 'label' => wp_strip_all_tags( $source['label'] ), 'urls' => $clean );
	}
	return array_values( $out );
}
