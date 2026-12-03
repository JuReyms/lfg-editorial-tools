<?php
/**
 * En-tête de la fiche de suivi : page publique, vignette et fiches voisines du filtre.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Lien public d'une fiche : permalien si elle est publiée ou privée, aperçu sinon.
 *
 * @return array{url: string, preview: bool}
 */
function lfg_editorial_view_link( WP_Post $post ): array {
	$preview = ! in_array( $post->post_status, array( 'publish', 'private' ), true );
	$url = $preview ? get_preview_post_link( $post ) : get_permalink( $post );
	return array( 'url' => (string) $url, 'preview' => $preview );
}

/**
 * Condition de méta du filtre d'état, partagée par la liste et la navigation.
 */
function lfg_editorial_state_condition( string $value ): array {
	return 'unprocessed' === $value
		? array( 'key' => '_lfg_editorial_state', 'compare' => 'NOT EXISTS' )
		: array(
			'relation' => 'OR',
			array( 'key' => '_lfg_editorial_state', 'value' => $value ),
			array( 'key' => '_lfg_editorial_state', 'value' => $value . ':', 'compare' => 'LIKE' ),
		);
}

/**
 * Condition de méta du filtre « Consigne à lire ».
 */
function lfg_editorial_brief_condition(): array {
	return array( 'key' => '_lfg_editorial_brief_pending', 'compare' => 'EXISTS' );
}

/**
 * Nombre de fiches avec une consigne à lire, parmi celles que le compte peut suivre (pastille du menu).
 */
function lfg_editorial_pending_count(): int {
	static $count;
	if ( null === $count ) {
		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => get_post_stati( array( 'show_in_admin_all_list' => true ) ),
				'posts_per_page' => -1,
				'meta_query'     => array( lfg_editorial_brief_condition() ),
			)
		);
		$count = count( array_filter( $posts, 'lfg_editorial_can_track' ) );
	}
	return $count;
}

/**
 * Fiches avec une consigne à lire, la plus récente en premier : titre, état, date et début de la consigne.
 */
function lfg_editorial_render_pending_list( int $limit ): void {
	$posts = array_filter(
		get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => get_post_stati( array( 'show_in_admin_all_list' => true ) ),
				'posts_per_page' => -1,
				'meta_query'     => array( lfg_editorial_brief_condition() ),
			)
		),
		'lfg_editorial_can_track'
	);
	if ( ! $posts ) {
		echo '<p class="lfg-editorial-empty">' . esc_html__( 'Aucune consigne en attente : l’agent a tout lu.', 'lfg-editorial-tools' ) . '</p>';
		return;
	}
	$rows = array();
	foreach ( $posts as $post ) {
		$pending = lfg_editorial_pending_brief( $post->ID );
		$brief = lfg_editorial_briefs( $post->ID )[0] ?? null;
		$rows[] = array( $post, (int) ( $pending['time'] ?? 0 ), (string) ( $brief['text'] ?? '' ) );
	}
	usort( $rows, static fn( array $a, array $b ): int => $b[1] <=> $a[1] );
	?>
	<ul class="lfg-editorial-pending-list">
		<?php foreach ( array_slice( $rows, 0, $limit ) as [ $post, $time, $text ] ) : ?>
			<?php $state = lfg_editorial_record( $post->ID )['state']; ?>
			<li>
				<a class="lfg-editorial-pending-title" href="<?php echo esc_url( lfg_editorial_url( $post->ID, false, 'lfg_editorial_brief=pending' ) ); ?>"><?php echo esc_html( get_the_title( $post ) ); ?></a>
				<span class="lfg-editorial-badge lfg-editorial-state-<?php echo esc_attr( $state ); ?>"><?php echo esc_html( lfg_editorial_states()[ $state ] ); ?></span>
				<?php if ( $time ) : ?>
					<span class="lfg-editorial-pending-date"><?php echo esc_html( wp_date( 'd/m \à H\hi', $time ) ); ?></span>
				<?php endif; ?>
				<?php if ( '' !== $text ) : ?>
					<span class="lfg-editorial-pending-text"><?php echo esc_html( wp_html_excerpt( $text, 140, '…' ) ); ?></span>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php if ( count( $rows ) > $limit ) : ?>
		<?php /* translators: %s: number of other posts with an instruction to read. */ ?>
		<p class="lfg-editorial-task-more"><?php echo esc_html( sprintf( _n( 'Et %s autre fiche', 'Et %s autres fiches', count( $rows ) - $limit, 'lfg-editorial-tools' ), number_format_i18n( count( $rows ) - $limit ) ) ); ?></p>
	<?php endif; ?>
	<?php
}

/**
 * Image de une, sinon première image de la médiathèque trouvée dans le contenu. Aucune méta n'est écrite.
 */
function lfg_editorial_cover_id( WP_Post $post ): int {
	$candidates = array( (int) get_post_thumbnail_id( $post ) );
	$walk = static function ( array $blocks ) use ( &$walk, &$candidates ): void {
		foreach ( $blocks as $block ) {
			if ( 'core/image' === $block['blockName'] && ! empty( $block['attrs']['id'] ) ) {
				$candidates[] = (int) $block['attrs']['id'];
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$walk( $block['innerBlocks'] );
			}
		}
	};
	$walk( parse_blocks( $post->post_content ) );
	// Anciens contenus en HTML classique : la classe wp-image-N donne l'identifiant.
	if ( preg_match( '/wp-image-(\d+)/', $post->post_content, $match ) ) {
		$candidates[] = (int) $match[1];
	}
	foreach ( $candidates as $id ) {
		if ( $id && wp_attachment_is_image( $id ) ) {
			return $id;
		}
	}
	return 0;
}

function lfg_editorial_render_cover( WP_Post $post ): void {
	$link = lfg_editorial_view_link( $post );
	$title = get_the_title( $post );
	$id = lfg_editorial_cover_id( $post );
	// Taille intermédiaire seulement : jamais l'original ni un srcset qui pourrait le charger.
	$image = $id ? wp_get_attachment_image_src( $id, 'medium' ) : false;
	if ( ! $image ) {
		echo '<div class="lfg-editorial-cover is-empty"><span class="dashicons dashicons-format-image" aria-hidden="true"></span><span>' . esc_html__( 'Pas d’image', 'lfg-editorial-tools' ) . '</span></div>';
		return;
	}
	$img = sprintf(
		'<img src="%1$s" width="%2$d" height="%3$d" alt="%4$s" loading="lazy" decoding="async">',
		esc_url( $image[0] ),
		(int) $image[1],
		(int) $image[2],
		// Titre seul, sans le préfixe « Privé : » que get_the_title() ajoute.
		esc_attr( wp_strip_all_tags( $post->post_title ) ?: $title )
	);
	if ( ! $link['url'] ) {
		echo '<div class="lfg-editorial-cover">' . $img . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Échappé ci-dessus.
		return;
	}
	/* translators: %s: post title. */
	$label = $link['preview'] ? __( 'Ouvrir un aperçu de %s dans un nouvel onglet', 'lfg-editorial-tools' ) : __( 'Ouvrir %s sur le site dans un nouvel onglet', 'lfg-editorial-tools' );
	printf(
		'<a class="lfg-editorial-cover" href="%1$s" target="_blank" rel="noopener" aria-label="%2$s">%3$s</a>',
		esc_url( $link['url'] ),
		esc_attr( sprintf( $label, $title ) ),
		$img // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Échappé ci-dessus.
	);
}

/**
 * Fiches de la liste filtrée, dans l'ordre de l'écran Articles, que le compte peut suivre.
 *
 * @return int[]
 */
function lfg_editorial_nav_ids( string $return ): array {
	wp_parse_str( $return, $filters );
	$filters = array_map( 'strval', array_filter( $filters, 'is_scalar' ) );
	$status = $filters['post_status'] ?? '';
	$args = array(
		'post_type'              => 'post',
		'post_status'            => $status && 'all' !== $status && in_array( $status, get_post_stati(), true ) ? $status : get_post_stati( array( 'show_in_admin_all_list' => true ) ),
		'posts_per_page'         => -1,
		'ignore_sticky_posts'    => true,
		'no_found_rows'          => true,
		'update_post_term_cache' => false,
		'suppress_filters'       => false,
		'lfg_editorial_nav'      => true,
	);
	foreach ( array( 'm', 'cat', 'tag', 'author', 's' ) as $key ) {
		if ( '' !== ( $filters[ $key ] ?? '' ) ) {
			$args[ $key ] = $filters[ $key ];
		}
	}
	// Mêmes règles que wp_edit_posts_query() pour le tri par défaut.
	if ( '' !== ( $filters['orderby'] ?? '' ) ) {
		$args['orderby'] = $filters['orderby'];
	} elseif ( in_array( $status, array( 'pending', 'draft' ), true ) ) {
		$args['orderby'] = 'modified';
	}
	if ( '' !== ( $filters['order'] ?? '' ) ) {
		$args['order'] = $filters['order'];
	} elseif ( 'pending' === $status ) {
		$args['order'] = 'ASC';
	}
	$ids = lfg_editorial_parse_ids( is_string( $filters['lfg_ids'] ?? null ) ? $filters['lfg_ids'] : '' );
	if ( $ids ) {
		$args['post__in'] = $ids;
	}
	$state = $filters['lfg_editorial_state'] ?? '';
	$meta = array();
	if ( isset( lfg_editorial_states()[ $state ] ) ) {
		$meta[] = lfg_editorial_state_condition( $state );
	}
	if ( 'pending' === ( $filters['lfg_editorial_brief'] ?? '' ) ) {
		$meta[] = lfg_editorial_brief_condition();
	}
	if ( $meta ) {
		$args['meta_query'] = array_merge( array( 'relation' => 'AND' ), $meta );
	}
	add_filter( 'posts_orderby', 'lfg_editorial_sort_articles', 10, 2 );
	$posts = get_posts( $args );
	remove_filter( 'posts_orderby', 'lfg_editorial_sort_articles', 10 );

	// Filtre de Panorama Gallery, reproduit avec le même délimiteur de bloc.
	$panorama = $filters['lfg_panorama'] ?? '';
	if ( in_array( $panorama, array( 'with', 'without' ), true ) && function_exists( 'panorama_gallery_block_folders' ) ) {
		$names = array_keys( panorama_gallery_block_folders() );
		$posts = array_filter(
			$posts,
			static function ( WP_Post $post ) use ( $names, $panorama ): bool {
				$found = false;
				foreach ( $names as $name ) {
					$found = $found || str_contains( $post->post_content, '<!-- wp:' . $name . ' ' );
				}
				return 'with' === $panorama ? $found : ! $found;
			}
		);
	}
	return array_values( array_map( static fn( WP_Post $post ): int => $post->ID, array_filter( $posts, 'lfg_editorial_can_track' ) ) );
}

/**
 * Adresse de retour vers la page de la liste qui contient la fiche à la position donnée.
 */
function lfg_editorial_return_at( string $return, int $index ): string {
	wp_parse_str( $return, $filters );
	$per_page = (int) get_user_option( 'edit_post_per_page' );
	$per_page = (int) apply_filters( 'edit_posts_per_page', (int) apply_filters( 'edit_post_per_page', $per_page > 0 ? $per_page : 20 ), 'post' );
	$page = intdiv( $index, max( 1, $per_page ) ) + 1;
	if ( $page > 1 ) {
		$filters['paged'] = $page;
	} else {
		unset( $filters['paged'] );
	}
	return lfg_editorial_article_list_query( $filters );
}

/**
 * Fiches voisines de la fiche dans la liste filtrée.
 *
 * @return array{in_list: bool, position: int, total: int, prev: string, next: string, list: string}
 */
function lfg_editorial_nav( WP_Post $post, string $return ): array {
	$ids = lfg_editorial_nav_ids( $return );
	$index = array_search( $post->ID, $ids, true );
	$nav = array( 'in_list' => false !== $index, 'position' => 0, 'total' => count( $ids ), 'prev' => '', 'next' => '', 'list' => lfg_editorial_article_list_url( $return ) );
	if ( false === $index ) {
		return $nav;
	}
	$nav['position'] = $index + 1;
	if ( $index > 0 ) {
		$nav['prev'] = lfg_editorial_url( $ids[ $index - 1 ], false, lfg_editorial_return_at( $return, $index - 1 ) );
	}
	if ( isset( $ids[ $index + 1 ] ) ) {
		$nav['next'] = lfg_editorial_url( $ids[ $index + 1 ], false, lfg_editorial_return_at( $return, $index + 1 ) );
	} else {
		$nav['list'] = lfg_editorial_article_list_url( lfg_editorial_return_at( $return, $index ) );
	}
	return $nav;
}

/**
 * En-tête de la fiche, sur une ligne comme une messagerie : retour à la liste, vignette, titre et ouverture du panneau des détails.
 * La pastille d'état et l'aperçu de la page sont sur la ligne du fil (lfg_editorial_render_thread_actions()).
 */
function lfg_editorial_render_followup_header( WP_Post $post, array $nav ): void {
	$title = get_the_title( $post );
	$status = get_post_status_object( $post->post_status );
	$meta = array();
	if ( $status ) {
		$meta[] = $status->label;
	}
	if ( $nav['in_list'] ) {
		/* translators: 1: position of the post, 2: number of posts in the filtered list. */
		$meta[] = sprintf( __( 'Fiche %1$s sur %2$s', 'lfg-editorial-tools' ), number_format_i18n( $nav['position'] ), number_format_i18n( $nav['total'] ) );
	}
	?>
	<header class="lfg-editorial-bar">
		<a class="lfg-editorial-bar-icon" href="<?php echo esc_url( $nav['list'] ); ?>" aria-label="<?php esc_attr_e( 'Retour à la liste', 'lfg-editorial-tools' ); ?>" title="<?php esc_attr_e( 'Retour à la liste', 'lfg-editorial-tools' ); ?>"><span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span></a>
		<?php lfg_editorial_render_cover( $post ); ?>
		<div class="lfg-editorial-bar-title">
			<h2 class="lfg-editorial-followup-title"><?php echo esc_html( $title ); ?></h2>
			<?php if ( $meta ) : ?>
				<p class="lfg-editorial-bar-meta"><?php echo esc_html( implode( ' · ', $meta ) ); ?></p>
			<?php endif; ?>
		</div>
		<button type="button" class="lfg-editorial-bar-icon lfg-editorial-details-toggle" aria-controls="lfg-editorial-details" aria-expanded="false" title="<?php esc_attr_e( 'Détails de la fiche', 'lfg-editorial-tools' ); ?>">
			<span class="dashicons dashicons-align-pull-right" aria-hidden="true"></span>
			<span class="screen-reader-text"><?php esc_html_e( 'Détails de la fiche', 'lfg-editorial-tools' ); ?></span>
		</button>
	</header>
	<?php
}

/**
 * Ligne au-dessus du fil : la consigne générale, l'aperçu de la page et la pastille d'état.
 * La consigne à lire est signalée dans le fil, sur sa bulle.
 */
function lfg_editorial_render_thread_actions( WP_Post $post ): void {
	$link = lfg_editorial_view_link( $post );
	?>
	<div class="lfg-editorial-thread-head">
		<?php lfg_editorial_render_site_brief_button(); ?>
		<span class="lfg-editorial-thread-tools">
			<?php if ( $link['url'] ) : ?>
				<?php /* translators: %s: post title. */ ?>
				<a class="lfg-editorial-chip" href="<?php echo esc_url( $link['url'] ); ?>" target="_blank" rel="noopener" aria-label="<?php echo esc_attr( sprintf( $link['preview'] ? __( 'Ouvrir un aperçu de %s dans un nouvel onglet', 'lfg-editorial-tools' ) : __( 'Voir %s sur le site dans un nouvel onglet', 'lfg-editorial-tools' ), get_the_title( $post ) ) ); ?>"><span class="dashicons dashicons-external" aria-hidden="true"></span><span class="lfg-editorial-chip-label"><?php echo esc_html( $link['preview'] ? __( 'Aperçu', 'lfg-editorial-tools' ) : __( 'Voir la page', 'lfg-editorial-tools' ) ); ?></span></a>
			<?php endif; ?>
			<?php lfg_editorial_render_state_menu( $post, lfg_editorial_record( $post->ID ) ); ?>
		</span>
	</div>
	<?php
}

/**
 * Pastille d'état et son menu : un choix enregistre tout de suite l'état (et le message en cours, s'il y en a un).
 * Validé n'apparaît que pour l'administrateur et les comptes délégués, Statu quo selon les droits du compte.
 */
function lfg_editorial_render_state_menu( WP_Post $post, array $record ): void {
	$states = lfg_editorial_states();
	$available = lfg_editorial_available_states( $record, $post );
	$order = array( 'approved', 'review', 'queued', 'incomplete', 'as_is', 'unprocessed' );
	$labels = array( 'approved' => __( 'Valider', 'lfg-editorial-tools' ), 'review' => __( 'Passer à À relire', 'lfg-editorial-tools' ), 'queued' => __( 'Renvoyer à À reprendre', 'lfg-editorial-tools' ) );
	?>
	<details class="lfg-editorial-state-menu">
		<summary class="lfg-editorial-badge lfg-editorial-state-<?php echo esc_attr( $record['state'] ); ?>" title="<?php esc_attr_e( 'Changer l’état', 'lfg-editorial-tools' ); ?>">
			<?php echo esc_html( $states[ $record['state'] ] ); ?><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
			<span class="screen-reader-text"><?php esc_html_e( 'Changer l’état', 'lfg-editorial-tools' ); ?></span>
		</summary>
		<div class="lfg-editorial-state-options">
			<?php foreach ( $order as $state ) : ?>
				<?php if ( ! isset( $available[ $state ] ) ) { continue; } ?>
				<?php if ( $state === $record['state'] ) : ?>
					<span class="lfg-editorial-state-option is-current" aria-current="true"><span class="dashicons dashicons-yes" aria-hidden="true"></span><?php echo esc_html( $states[ $state ] ); ?><span class="lfg-editorial-state-now"><?php esc_html_e( 'état actuel', 'lfg-editorial-tools' ); ?></span></span>
				<?php else : ?>
					<button type="submit" form="lfg-editorial-track-form" name="state_quick" value="<?php echo esc_attr( $state ); ?>" class="lfg-editorial-state-option<?php echo 'approved' === $state ? ' is-approve' : ''; ?>"><?php echo esc_html( $labels[ $state ] ?? $states[ $state ] ); ?></button>
				<?php endif; ?>
			<?php endforeach; ?>
		</div>
	</details>
	<?php
}

/**
 * Première section du panneau des détails : la fiche dans l'éditeur et sur le site, et ses voisines de la liste.
 */
function lfg_editorial_render_followup_details( WP_Post $post, array $nav ): void {
	$link = lfg_editorial_view_link( $post );
	?>
	<section class="lfg-editorial-panel lfg-editorial-details-fiche">
		<a class="lfg-editorial-details-link" href="<?php echo esc_url( get_edit_post_link( $post->ID, 'raw' ) ); ?>"><span class="dashicons dashicons-edit" aria-hidden="true"></span><?php esc_html_e( 'Modifier dans l’éditeur', 'lfg-editorial-tools' ); ?></a>
		<?php if ( $link['url'] ) : ?>
			<a class="lfg-editorial-details-link" href="<?php echo esc_url( $link['url'] ); ?>" target="_blank" rel="noopener"><span class="dashicons dashicons-external" aria-hidden="true"></span><?php echo esc_html( $link['preview'] ? __( 'Aperçu dans un nouvel onglet', 'lfg-editorial-tools' ) : __( 'Voir la page dans un nouvel onglet', 'lfg-editorial-tools' ) ); ?></a>
		<?php endif; ?>
		<nav class="lfg-editorial-details-nav" aria-label="<?php esc_attr_e( 'Fiches de la liste', 'lfg-editorial-tools' ); ?>">
			<?php if ( $nav['in_list'] ) : ?>
				<?php if ( $nav['prev'] ) : ?>
					<a class="button" href="<?php echo esc_url( $nav['prev'] ); ?>"><span aria-hidden="true">← </span><?php esc_html_e( 'Précédente', 'lfg-editorial-tools' ); ?></a>
				<?php endif; ?>
				<?php if ( $nav['next'] ) : ?>
					<a class="button" href="<?php echo esc_url( $nav['next'] ); ?>"><?php esc_html_e( 'Suivante', 'lfg-editorial-tools' ); ?><span aria-hidden="true"> →</span></a>
				<?php else : ?>
					<a class="button" href="<?php echo esc_url( $nav['list'] ); ?>"><?php esc_html_e( 'Dernière fiche : retour à la liste', 'lfg-editorial-tools' ); ?></a>
				<?php endif; ?>
			<?php else : ?>
				<span class="description"><?php esc_html_e( 'Cette fiche ne correspond plus au filtre de la liste.', 'lfg-editorial-tools' ); ?></span>
			<?php endif; ?>
		</nav>
	</section>
	<?php
}
