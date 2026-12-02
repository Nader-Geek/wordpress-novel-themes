<?php
/**
 * Image chapters use WordPress's native multipart editor so the chapter metadata
 * and file input are saved together. Text chapters retain their original editor.
 *
 * @package XIN_V2
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
add_filter( 'use_block_editor_for_post', static function ( $enabled, $post ) {
	if ( ! $post instanceof WP_Post || 'chapter' !== $post->post_type || ! xv_comics_on() ) { return $enabled; }
	$parent = (int) get_post_meta( $post->ID, '_xin_novel', true );
	if ( ! $parent || xv_is_comic( $parent ) ) {
		return (bool) apply_filters( 'xv_comic_use_block_editor', false, $post );
	}
	return $enabled;
}, 20, 2 );

/** WordPress's classic form does not set enctype unless a component asks. */
add_action( 'post_edit_form_tag', static function ( $post ) {
	if ( $post instanceof WP_Post && 'chapter' === $post->post_type ) { echo ' enctype="multipart/form-data"'; }
} );

/** Translate the Kit's labels through the active theme's existing catalogs. */
add_filter( 'post_type_labels_chapter', static function ( $labels ) {
	$labels->name = $labels->menu_name = $labels->all_items = __( 'Главы', 'xin-v2' );
	$labels->singular_name = __( 'Глава', 'xin-v2' );
	$labels->add_new_item = __( 'Добавить главу', 'xin-v2' );
	$labels->edit_item = __( 'Редактировать главу', 'xin-v2' );
	$labels->search_items = __( 'Искать главы', 'xin-v2' );
	$labels->not_found = __( 'Глав не найдено', 'xin-v2' );
	return $labels;
} );
add_filter( 'taxonomy_labels_comic_type', static function ( $labels ) {
	$labels->name = $labels->menu_name = __( 'Comic types', 'xin-v2' );
	$labels->singular_name = __( 'Comic type', 'xin-v2' );
	return $labels;
} );
