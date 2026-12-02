<?php
/**
 * Comic data and discovery. Keep the XIN-Com novel/chapter + _xin_* contract.
 * Existing text titles are never silently converted or deleted.
 *
 * @package XIN_V2
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

const XV_FORMAT    = '_xin_format';
const XV_PAGES     = '_xin_pages';
const XV_DIRECTION = '_xin_direction';

function xv_comics_on() {
	return (bool) xv_opt( 'comics', true );
}
function xv_comics_only() {
	return xv_comics_on() && (bool) xv_opt( 'comics_only', true );
}
function xv_formats() {
	return array( 'novel' => __( 'Текст', 'xin-v2' ), 'comic' => __( 'Комикс', 'xin-v2' ) );
}
function xv_novel_format( $novel_id ) {
	return 'comic' === get_post_meta( $novel_id, XV_FORMAT, true ) ? 'comic' : 'novel';
}
function xv_is_comic( $novel_id ) {
	return 'comic' === xv_novel_format( $novel_id );
}
function xv_chapter_is_comic( $chapter_id ) {
	$novel = (int) get_post_meta( $chapter_id, '_xin_novel', true );
	return $novel && 'novel' === get_post_type( $novel ) && xv_is_comic( $novel );
}
function xv_comic_directions() {
	return array(
		'vertical' => __( 'Top to bottom (webtoon)', 'xin-v2' ),
		'rtl'      => __( 'Right to left (manga)', 'xin-v2' ),
		'ltr'      => __( 'Left to right (comic)', 'xin-v2' ),
	);
}
function xv_comic_direction( $novel_id ) {
	$dir = get_post_meta( $novel_id, XV_DIRECTION, true );
	return isset( xv_comic_directions()[ $dir ] ) ? $dir : 'vertical';
}
function xv_comic_pages( $chapter_id ) {
	$ids = get_post_meta( $chapter_id, XV_PAGES, true );
	return is_array( $ids ) ? array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) ) : array();
}
function xv_comic_page_count( $chapter_id ) {
	return count( xv_comic_pages( $chapter_id ) );
}
/** Full-resolution images avoid shrinking a long webtoon strip to 1024px high. */
function xv_comic_page_sources( $chapter_id ) {
	$out = array();
	foreach ( xv_comic_pages( $chapter_id ) as $id ) {
		$full = wp_get_attachment_image_src( $id, 'full' );
		if ( ! $full ) { continue; }
		$out[] = array(
			'id' => $id, 'src' => $full[0], 'small' => $full[0],
			'width' => (int) $full[1], 'height' => (int) $full[2],
			'alt' => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
		);
	}
	return apply_filters( 'xv_comic_page_sources', $out, $chapter_id );
}

function xv_comic_type_taxonomy() { return 'comic_type'; }
function xv_comic_type_defaults() {
	return array(
		'manga' => __( 'Manga', 'xin-v2' ), 'manhwa' => __( 'Manhwa', 'xin-v2' ),
		'manhua' => __( 'Manhua', 'xin-v2' ), 'comic' => __( 'Comics', 'xin-v2' ),
		'webtoon' => __( 'Webtoon', 'xin-v2' ),
	);
}
/** The Kit owns this taxonomy when installed; the theme is a standalone fallback. */
function xv_register_comic_data() {
	if ( ! taxonomy_exists( 'comic_type' ) ) {
		register_taxonomy( 'comic_type', array( 'novel' ), array(
			'labels' => array( 'name' => __( 'Comic types', 'xin-v2' ), 'singular_name' => __( 'Comic type', 'xin-v2' ) ),
			'hierarchical' => true, 'public' => true, 'show_in_rest' => true,
			'show_admin_column' => true, 'meta_box_cb' => false,
			'rewrite' => array( 'slug' => 'comic-type', 'with_front' => false ),
		) );
	}
	$auth = static function ( $allowed, $key, $id ) { return current_user_can( 'edit_post', $id ); };
	foreach ( array( 'novel' => array( XV_FORMAT => 'string', XV_DIRECTION => 'string' ), 'chapter' => array( XV_PAGES => 'array' ) ) as $type => $keys ) {
		foreach ( $keys as $key => $value_type ) {
			// Page IDs must not be exposed by REST on a locked chapter.
			register_post_meta( $type, $key, array( 'type' => $value_type, 'single' => true, 'show_in_rest' => false, 'auth_callback' => $auth ) );
		}
	}
}
add_action( 'init', 'xv_register_comic_data', 11 );

function xv_seed_comic_types() {
	if ( get_option( 'xv_comic_types_seeded' ) || ! taxonomy_exists( 'comic_type' ) ) { return; }
	$ok = true;
	foreach ( xv_comic_type_defaults() as $slug => $label ) {
		if ( ! term_exists( $slug, 'comic_type' ) ) {
			$result = wp_insert_term( $label, 'comic_type', array( 'slug' => $slug ) );
			$ok = $ok && ! is_wp_error( $result );
		}
	}
	if ( $ok ) { update_option( 'xv_comic_types_seeded', 1, false ); }
}
add_action( 'admin_init', 'xv_seed_comic_types' );
add_action( 'after_switch_theme', 'xv_seed_comic_types', 30 );

function xv_comic_type_options() {
	$options = xv_comic_type_defaults();
	$terms = get_terms( array( 'taxonomy' => 'comic_type', 'hide_empty' => false ) );
	if ( ! is_wp_error( $terms ) ) {
		foreach ( $terms as $term ) {
			// Translate only standard defaults; leave custom type names untouched.
			if ( ! isset( $options[ $term->slug ] ) ) { $options[ $term->slug ] = $term->name; }
		}
	}
	return $options;
}
function xv_comic_type( $novel_id ) {
	$terms = get_the_terms( $novel_id, 'comic_type' );
	return $terms && ! is_wp_error( $terms ) ? $terms[0] : null;
}
function xv_comic_type_label( $novel_id ) {
	$term = xv_comic_type( $novel_id );
	$defaults = xv_comic_type_defaults();
	return $term ? ( $defaults[ $term->slug ] ?? $term->name ) : '';
}
/** Shared settings UI, posted with the containing form's nonce. */
function xv_comic_settings_fields( $novel_id, $context = 'admin' ) {
	$is_new = ! $novel_id || 'auto-draft' === get_post_status( $novel_id );
	$format = $is_new && xv_comics_on() ? 'comic' : xv_novel_format( $novel_id );
	$type = $novel_id ? xv_comic_type( $novel_id ) : null;
	?>
	<div class="xv-comic-settings">
		<p><label for="xv-format"><?php esc_html_e( 'Формат', 'xin-v2' ); ?></label>
		<select class="widefat xv-select" id="xv-format" name="xv_format">
			<?php foreach ( xv_formats() as $key => $label ) : ?><option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, $format ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
		</select></p>
		<p><label for="xv-comic-type"><?php esc_html_e( 'Comic type', 'xin-v2' ); ?></label>
		<select class="widefat xv-select" id="xv-comic-type" name="xv_comic_type"><option value=""><?php esc_html_e( '— не указан —', 'xin-v2' ); ?></option>
			<?php foreach ( xv_comic_type_options() as $key => $label ) : ?><option value="<?php echo esc_attr( $key ); ?>" <?php selected( $type ? $type->slug : '', $key ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
		</select></p>
		<p><label for="xv-comic-direction"><?php esc_html_e( 'Направление чтения', 'xin-v2' ); ?></label>
		<select class="widefat xv-select" id="xv-comic-direction" name="xv_direction">
			<?php foreach ( xv_comic_directions() as $key => $label ) : ?><option value="<?php echo esc_attr( $key ); ?>" <?php selected( $novel_id ? xv_comic_direction( $novel_id ) : 'vertical', $key ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
		</select></p>
		<p class="description xv-help"><?php esc_html_e( 'Page reading direction is independent of the interface language.', 'xin-v2' ); ?></p>
	</div>
	<?php
}
function xv_save_comic_settings_from_request( $novel_id ) {
	if ( 'novel' !== get_post_type( $novel_id ) || ! current_user_can( 'edit_post', $novel_id ) ) { return; }
	if ( isset( $_POST['xv_format'] ) && is_string( $_POST['xv_format'] ) ) {
		$format = sanitize_key( wp_unslash( $_POST['xv_format'] ) );
		if ( isset( xv_formats()[ $format ] ) ) { update_post_meta( $novel_id, XV_FORMAT, $format ); }
	}
	if ( isset( $_POST['xv_direction'] ) && is_string( $_POST['xv_direction'] ) ) {
		$dir = sanitize_key( wp_unslash( $_POST['xv_direction'] ) );
		if ( isset( xv_comic_directions()[ $dir ] ) ) { update_post_meta( $novel_id, XV_DIRECTION, $dir ); }
	}
	if ( isset( $_POST['xv_comic_type'] ) && is_string( $_POST['xv_comic_type'] ) ) {
		$slug = sanitize_title( wp_unslash( $_POST['xv_comic_type'] ) );
		$term = $slug ? get_term_by( 'slug', $slug, 'comic_type' ) : false;
		if ( '' === $slug || $term ) {
			wp_set_object_terms( $novel_id, $term ? array( (int) $term->term_id ) : array(), 'comic_type' );
		}
	}
}

function xv_comic_template( $template ) {
	if ( ! xv_comics_on() ) { return $template; }
	if ( is_singular( 'novel' ) && xv_is_comic( get_queried_object_id() ) ) { return get_theme_file_path( 'single-comic.php' ); }
	if ( is_singular( 'chapter' ) && xv_chapter_is_comic( get_queried_object_id() ) ) { return get_theme_file_path( 'single-comic-chapter.php' ); }
	return $template;
}
add_filter( 'template_include', 'xv_comic_template', 20 );

function xv_requested_format() {
	if ( ! xv_comics_on() ) { return ''; }
	if ( xv_comics_only() ) { return 'comic'; }
	$format = isset( $_GET['format'] ) && is_string( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : '';
	return isset( xv_formats()[ $format ] ) ? $format : '';
}
/** Kept for integrations that build their own WP_Meta_Query. */
function xv_format_clause( $format ) {
	return 'comic' === $format ? array( array( 'key' => XV_FORMAT, 'value' => 'comic' ) ) : array(
		'relation' => 'OR', array( 'key' => XV_FORMAT, 'value' => 'comic', 'compare' => '!=' ),
		array( 'key' => XV_FORMAT, 'compare' => 'NOT EXISTS' ),
	);
}
/** Explicit opt-in for secondary discovery queries; never filters editors/indexes. */
function xv_apply_format_args( $args, $format = null ) {
	$format = null === $format ? xv_requested_format() : $format;
	if ( in_array( $format, array( 'comic', 'novel' ), true ) ) {
		$args['xv_discovery_format'] = $format;
		$args['suppress_filters'] = false;
	}
	return $args;
}
/** Apply discovery rules to comment/activity feeds without filtering editors. */
function xv_discovery_allows_post( $post_id ) {
	if ( 'publish' !== get_post_status( $post_id ) ) { return false; }
	$type = get_post_type( $post_id );
	if ( ! in_array( $type, array( 'novel', 'chapter' ), true ) ) { return true; }
	$title_id = 'chapter' === $type ? (int) get_post_meta( $post_id, '_xin_novel', true ) : (int) $post_id;
	if ( 'novel' !== get_post_type( $title_id ) || 'publish' !== get_post_status( $title_id ) ) { return false; }
	$format = xv_requested_format();
	return ! $format || ( 'comic' === $format ) === xv_is_comic( $title_id );
}
function xv_comics_filter_catalog( $query ) {
	if ( is_admin() || ! $query->is_main_query() ) { return; }
	if ( $query->is_post_type_archive( array( 'novel', 'chapter' ) ) || $query->is_tax( array( 'genre', 'novel_tag', 'novel_status', 'comic_type' ) ) || $query->is_search() ) {
		$query->set( 'xv_discovery_format', $query->is_tax( 'comic_type' ) ? 'comic' : xv_requested_format() );
	}
}
add_action( 'pre_get_posts', 'xv_comics_filter_catalog', 20 );
/**
 * Resolve chapter format from its parent, including imported chapters with no
 * duplicated _xin_format. EXISTS avoids multiplying rows and breaking pagination.
 * No bulk migration or rewriting every chapter on title edits is necessary.
 */
function xv_comic_discovery_where( $where, $query ) {
	global $wpdb;
	$format = $query->get( 'xv_discovery_format' );
	if ( ! in_array( $format, array( 'comic', 'novel' ), true ) ) { return $where; }
	$not = 'novel' === $format ? 'NOT ' : '';
	$title = "{$not}EXISTS (SELECT 1 FROM {$wpdb->postmeta} xv_fmt WHERE xv_fmt.post_id = {$wpdb->posts}.ID AND xv_fmt.meta_key = '_xin_format' AND xv_fmt.meta_value = 'comic')";
	$parent = "EXISTS (SELECT 1 FROM {$wpdb->postmeta} xv_rel INNER JOIN {$wpdb->posts} xv_parent ON xv_parent.ID = xv_rel.meta_value WHERE xv_rel.post_id = {$wpdb->posts}.ID AND xv_rel.meta_key = '_xin_novel' AND xv_parent.post_type = 'novel' AND xv_parent.post_status = 'publish' AND {$not}EXISTS (SELECT 1 FROM {$wpdb->postmeta} xv_pf WHERE xv_pf.post_id = xv_parent.ID AND xv_pf.meta_key = '_xin_format' AND xv_pf.meta_value = 'comic'))";
	return $where . " AND ( {$wpdb->posts}.post_type NOT IN ('novel','chapter') OR ({$wpdb->posts}.post_type = 'novel' AND {$title}) OR ({$wpdb->posts}.post_type = 'chapter' AND {$parent}) )";
}
add_filter( 'posts_where', 'xv_comic_discovery_where', 20, 2 );
function xv_format_url( $format ) {
	$base = get_post_type_archive_link( 'novel' );
	return 'comic' === $format && ! xv_comics_only() ? add_query_arg( 'format', 'comic', $base ) : $base;
}
/** Public counters are mode-specific; editorial and private library data are not. */
/** Public taxonomy chips/counts must not include text-only or draft titles. */
function xv_discovery_terms( $taxonomy, $limit = 0, $format = null ) {
	global $wpdb;
	$format = null === $format ? xv_requested_format() : $format;
	$args = array( 'taxonomy' => $taxonomy, 'hide_empty' => true, 'orderby' => 'count', 'order' => 'DESC', 'number' => absint( $limit ) );
	if ( ! in_array( $format, array( 'comic', 'novel' ), true ) ) { return get_terms( $args ); }
	$not = 'novel' === $format ? 'NOT ' : '';
	$rows = $wpdb->get_results( $wpdb->prepare(
		"SELECT tt.term_id, COUNT(DISTINCT p.ID) AS total FROM {$wpdb->term_taxonomy} tt INNER JOIN {$wpdb->term_relationships} rel ON rel.term_taxonomy_id = tt.term_taxonomy_id INNER JOIN {$wpdb->posts} p ON p.ID = rel.object_id WHERE tt.taxonomy = %s AND p.post_type = 'novel' AND p.post_status = 'publish' AND {$not}EXISTS (SELECT 1 FROM {$wpdb->postmeta} fmt WHERE fmt.post_id = p.ID AND fmt.meta_key = '_xin_format' AND fmt.meta_value = 'comic') GROUP BY tt.term_id",
		$taxonomy
	) );
	if ( ! $rows ) { return array(); }
	$counts = array();
	foreach ( $rows as $row ) { $counts[ (int) $row->term_id ] = (int) $row->total; }
	$args['include'] = array_keys( $counts ); $args['hide_empty'] = false; $args['number'] = 0;
	$terms = get_terms( $args );
	if ( is_wp_error( $terms ) ) { return $terms; }
	foreach ( $terms as &$term ) { $term = clone $term; $term->count = $counts[ $term->term_id ]; }
	unset( $term );
	usort( $terms, static function ( $a, $b ) { return $b->count <=> $a->count ?: strcasecmp( $a->name, $b->name ); } );
	return $limit > 0 ? array_slice( $terms, 0, (int) $limit ) : $terms;
}
function xv_comic_public_count( $type ) {
	$query = new WP_Query( xv_apply_format_args( array( 'post_type' => $type, 'post_status' => 'publish', 'posts_per_page' => 1, 'fields' => 'ids', 'no_found_rows' => false ), 'comic' ) );
	return (int) $query->found_posts;
}
function xv_comics_forget_discovery() {
	delete_transient( 'xv_site_stats' );
	delete_transient( 'xv_site_stats_comic' );
	if ( function_exists( 'xv_hub_forget' ) ) { xv_hub_forget(); }
}
function xv_comics_changed_meta( $meta_id, $post_id, $key ) {
	if ( in_array( $key, array( XV_FORMAT, '_xin_novel' ), true ) ) { xv_comics_forget_discovery(); }
}
add_action( 'added_post_meta', 'xv_comics_changed_meta', 30, 3 );
add_action( 'updated_post_meta', 'xv_comics_changed_meta', 30, 3 );
add_action( 'deleted_post_meta', 'xv_comics_changed_meta', 30, 3 );
add_action( 'save_post_novel', 'xv_comics_forget_discovery', 40 );
add_action( 'save_post_chapter', 'xv_comics_forget_discovery', 40 );
add_action( 'deleted_post', 'xv_comics_forget_discovery' );

/** Compatibility API for trusted importers. Forms use the nonce-checked manager. */
function xv_save_comic_pages( $chapter_id, $raw ) {
	$pieces = is_array( $raw ) ? $raw : preg_split( '/[\s,]+/', (string) $raw );
	$ids = array_values( array_unique( array_filter( array_map( 'absint', $pieces ), 'wp_attachment_is_image' ) ) );
	if ( $ids ) { update_post_meta( $chapter_id, XV_PAGES, $ids ); }
	else { delete_post_meta( $chapter_id, XV_PAGES ); }
	return $ids;
}
function xv_comics_flush_on_toggle( $old, $new ) {
	if ( $old !== $new ) { flush_rewrite_rules(); }
}
/** Do not rename post types or rewrite slugs; old links/importers keep working. */
add_filter( 'post_type_labels_novel', static function ( $labels ) {
	if ( xv_comics_only() ) {
		$labels->name = $labels->menu_name = $labels->all_items = __( 'Comics', 'xin-v2' );
		$labels->singular_name = __( 'Comic', 'xin-v2' );
		$labels->add_new_item = __( 'Add comic', 'xin-v2' );
		$labels->edit_item = __( 'Edit comic', 'xin-v2' );
		$labels->new_item = __( 'New comic', 'xin-v2' );
		$labels->view_item = __( 'View comic', 'xin-v2' );
		$labels->search_items = __( 'Search comics', 'xin-v2' );
		$labels->not_found = __( 'No comics found', 'xin-v2' );
	}
	return $labels;
} );
/** Keep long strips intact for both the media modal and the multipart fallback. */
add_filter( 'big_image_size_threshold', static function ( $threshold ) {
	return ! empty( $_REQUEST['xv_comic_page_upload'] ) && current_user_can( 'upload_files' ) ? false : $threshold;
} );

add_action( 'set_object_terms', 'xv_comics_forget_discovery', 30 );
