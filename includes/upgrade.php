<?php
/**
 * Rattrape les consignes présentes avant la création du repère « Consigne à lire ».
 */

defined( 'ABSPATH' ) || exit;

function lfg_editorial_backfill_pending_briefs(): void {
	// Deuxième passage (0.12.0) : la clé change pour recalculer avec le dernier Retour de l'agent (faux positif constaté en 0.11.1).
	$option = 'lfg_editorial_brief_pending_backfilled_2';
	if ( get_option( $option ) || ! current_user_can( 'edit_posts' ) ) {
		return;
	}

	// Inclut les fiches en corbeille qui pourraient être restaurées par la suite.
	$post_ids = get_posts(
		array(
			'post_type'      => 'post',
			'post_status'    => get_post_stati(),
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_query'     => array(
				'relation' => 'OR',
				array( 'key' => '_lfg_editorial_briefs', 'compare' => 'EXISTS' ),
				lfg_editorial_brief_condition(),
			),
		)
	);

	global $wpdb;
	if ( $wpdb->last_error ) {
		return;
	}
	if ( $post_ids ) {
		update_meta_cache( 'post', $post_ids );
	}
	foreach ( $post_ids as $post_id ) {
		if ( ! lfg_editorial_refresh_pending( $post_id ) ) {
			return;
		}
	}
	add_option( $option, 1, '', true );
}

// Le menu compte les consignes avant admin_init.
add_action( 'init', 'lfg_editorial_backfill_pending_briefs', 20 );
