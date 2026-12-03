<?php
/**
 * Copie la structure d’un article ou d’une page dans un nouveau brouillon.
 */

defined( 'ABSPATH' ) || exit;

function lfg_editorial_can_duplicate( WP_Post $post ): bool {
	if ( ! in_array( $post->post_type, array( 'post', 'page' ), true ) || in_array( $post->post_status, array( 'trash', 'auto-draft' ), true ) ) {
		return false;
	}
	$type = get_post_type_object( $post->post_type );
	return $type && current_user_can( 'edit_post', $post->ID ) && current_user_can( $type->cap->create_posts );
}

function lfg_editorial_duplicate( WP_Post $post ): int|WP_Error {
	if ( ! lfg_editorial_can_duplicate( $post ) ) {
		return new WP_Error( 'forbidden', __( 'Tu ne peux pas dupliquer ce contenu.', 'lfg-editorial-tools' ) );
	}
	$taxonomies = array();
	foreach ( array( 'category', 'post_tag' ) as $name ) {
		if ( ! is_object_in_taxonomy( $post->post_type, $name ) || ! current_user_can( get_taxonomy( $name )->cap->assign_terms ) ) {
			continue;
		}
		$ids = wp_get_object_terms( $post->ID, $name, array( 'fields' => 'ids' ) );
		if ( is_wp_error( $ids ) ) {
			return $ids;
		}
		$taxonomies[ $name ] = array_map( 'intval', $ids );
	}
	$meta = array();
	$thumbnail = get_post_thumbnail_id( $post );
	if ( $thumbnail ) {
		$meta['_thumbnail_id'] = $thumbnail;
	}
	return wp_insert_post(
		wp_slash( array(
			'post_type'     => $post->post_type,
			'post_status'   => 'draft',
			/* translators: %s: title of the original post. */
			'post_title'    => sprintf( __( '%s (copie)', 'lfg-editorial-tools' ), $post->post_title ),
			'post_content'  => $post->post_content,
			'post_excerpt'  => $post->post_excerpt,
			'post_password' => $post->post_password,
			'post_parent'   => $post->post_parent,
			'page_template' => get_page_template_slug( $post ) ?: 'default',
			'tax_input'     => $taxonomies,
			'meta_input'    => $meta,
		) ),
		true
	);
}
