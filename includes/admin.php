<?php
/**
 * Liste des articles et formulaires de suivi dans wp-admin.
 */

defined( 'ABSPATH' ) || exit;

function lfg_editorial_url( int $post_id, bool $duplicate = false, string $return = '' ): string {
	return lfg_editorial_page_url( array( 'post' => $post_id, 'task' => $duplicate ? 'duplicate' : 'track' ) + ( $return ? array( 'return_to' => rawurlencode( $return ) ) : array() ) );
}

function lfg_editorial_article_list_query( array $filters ): string {
	$keys = array( 'post_status', 'm', 'cat', 'tag', 'author', 's', 'orderby', 'order', 'paged', 'lfg_editorial_state', 'lfg_editorial_brief', 'lfg_panorama', 'lfg_ids' );
	$filters = array_intersect_key( $filters, array_fill_keys( $keys, true ) );
	return http_build_query( array_filter( $filters, 'is_scalar' ), '', '&', PHP_QUERY_RFC3986 );
}

function lfg_editorial_return_query( array $input ): string {
	wp_parse_str( lfg_editorial_request_string( $input, 'return_to' ), $filters );
	return lfg_editorial_article_list_query( $filters );
}

function lfg_editorial_article_list_url( string $query ): string {
	return admin_url( 'edit.php' . ( $query ? '?' . $query : '' ) );
}

function lfg_editorial_can_quick_approve( WP_Post $post, array $record ): bool {
	return current_user_can( 'manage_options' ) && lfg_editorial_can_track( $post ) && in_array( $record['state'], array( 'queued', 'review' ), true );
}

function lfg_editorial_quick_approve( WP_Post $post, string $previous ): bool|WP_Error {
	if ( ! lfg_editorial_can_quick_approve( $post, lfg_editorial_record( $post->ID ) ) ) {
		return new WP_Error( 'forbidden', __( 'Cette fiche ne peut pas être validée depuis la liste.', 'lfg-editorial-tools' ) );
	}
	return lfg_editorial_save( $post, $previous, 'approved', (string) get_post_meta( $post->ID, '_lfg_editorial_note', true ) );
}

function lfg_editorial_row_actions( array $actions, WP_Post $post ): array {
	if ( lfg_editorial_can_track( $post ) ) {
		$actions['lfg_editorial_track'] = '<a href="' . esc_url( lfg_editorial_url( $post->ID, false, lfg_editorial_article_list_query( wp_unslash( $_GET ) ) ) ) . '">' . esc_html__( 'Suivi éditorial', 'lfg-editorial-tools' ) . '</a>';
	}
	if ( lfg_editorial_can_duplicate( $post ) ) {
		$actions['lfg_editorial_duplicate'] = '<a href="' . esc_url( lfg_editorial_url( $post->ID, true ) ) . '">' . esc_html__( 'Dupliquer en brouillon', 'lfg-editorial-tools' ) . '</a>';
	}
	return $actions;
}
add_filter( 'post_row_actions', 'lfg_editorial_row_actions', 10, 2 );
add_filter( 'page_row_actions', 'lfg_editorial_row_actions', 10, 2 );

add_filter(
	'manage_post_posts_columns',
	static function ( array $columns ): array {
		$columns['lfg_editorial_state'] = __( 'Suivi éditorial', 'lfg-editorial-tools' );
		return $columns;
	}
);

add_filter(
	'manage_edit-post_sortable_columns',
	static function ( array $columns ): array {
		$columns['lfg_editorial_state'] = array( 'lfg_editorial_state', false );
		return $columns;
	}
);

add_action(
	'manage_post_posts_custom_column',
	static function ( string $column, int $post_id ): void {
		$post = get_post( $post_id );
		if ( 'lfg_editorial_state' !== $column || ! $post || ! lfg_editorial_can_track( $post ) ) {
			return;
		}
		$record = lfg_editorial_record( $post_id );
		$state = $record['state'];
		printf( '<span class="lfg-editorial-badge lfg-editorial-state-%s">%s</span>', esc_attr( $state ), esc_html( lfg_editorial_states()[ $state ] ) );
		if ( lfg_editorial_pending_brief( $post_id ) ) {
			echo ' <span class="lfg-editorial-brief-flag is-small"><span class="dashicons dashicons-flag" aria-hidden="true"></span>' . esc_html__( 'Consigne à lire', 'lfg-editorial-tools' ) . '</span>';
		}
		// Mémo commencé : son avancement, pour repérer les reprises au mémo incomplet.
		[ $memo_done, $memo_total ] = lfg_editorial_memo_progress( $post_id );
		if ( $memo_done && $memo_total ) {
			/* translators: 1: checked memo items, 2: total memo items. */
			printf( ' <span class="lfg-editorial-memo-badge%3$s">%4$s</span>', $memo_done, $memo_total, $memo_done === $memo_total ? ' is-complete' : '', esc_html( sprintf( __( 'Mémo %1$d/%2$d', 'lfg-editorial-tools' ), $memo_done, $memo_total ) ) );
		}
		$title = get_the_title( $post );
		[ 'url' => $view_url, 'preview' => $preview ] = lfg_editorial_view_link( $post );
		/* translators: %s: post title. */
		$tracking_label = sprintf( __( 'Voir le suivi éditorial de %s', 'lfg-editorial-tools' ), $title );
		/* translators: %s: post title. */
		$edit_label = sprintf( __( 'Modifier %s dans l’éditeur', 'lfg-editorial-tools' ), $title );
		?>
		<div class="lfg-editorial-actions">
			<a href="<?php echo esc_url( lfg_editorial_url( $post_id, false, lfg_editorial_article_list_query( wp_unslash( $_GET ) ) ) ); ?>" aria-label="<?php echo esc_attr( $tracking_label ); ?>"><?php esc_html_e( 'Suivi', 'lfg-editorial-tools' ); ?></a>
			<a href="<?php echo esc_url( get_edit_post_link( $post_id, 'raw' ) ); ?>" aria-label="<?php echo esc_attr( $edit_label ); ?>"><?php esc_html_e( 'Modifier', 'lfg-editorial-tools' ); ?></a>
			<?php if ( $view_url ) : ?>
				<?php
				/* translators: %s: post title. */
				$label = $preview ? __( 'Ouvrir un aperçu de %s dans un nouvel onglet', 'lfg-editorial-tools' ) : __( 'Voir %s sur le site dans un nouvel onglet', 'lfg-editorial-tools' );
				?>
				<a href="<?php echo esc_url( $view_url ); ?>" target="_blank" rel="noopener" aria-label="<?php echo esc_attr( sprintf( $label, $title ) ); ?>"><?php echo esc_html( $preview ? __( 'Aperçu', 'lfg-editorial-tools' ) : __( 'Voir', 'lfg-editorial-tools' ) ); ?></a>
			<?php endif; ?>
		</div>
		<?php if ( lfg_editorial_can_quick_approve( $post, $record ) ) : ?>
			<?php /* translators: %s: post title. */ ?>
			<button type="submit" class="button button-small lfg-editorial-quick-approve" form="lfg-editorial-quick-form" name="record" value="<?php echo esc_attr( $post_id . ':' . $record['raw'] ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Valider %s', 'lfg-editorial-tools' ), $title ) ); ?>"><?php esc_html_e( 'Valider', 'lfg-editorial-tools' ); ?></button>
		<?php endif; ?>
		<?php
	},
	10,
	2
);

add_action( 'admin_footer-edit.php', static function (): void {
	if ( 'edit-post' !== get_current_screen()?->id || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	?>
	<form id="lfg-editorial-quick-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="lfg_editorial_quick_approve">
		<input type="hidden" name="return_to" value="<?php echo esc_attr( lfg_editorial_article_list_query( wp_unslash( $_GET ) ) ); ?>">
		<?php wp_nonce_field( 'lfg_editorial_quick_approve' ); ?>
	</form>
	<?php
} );

add_action( 'admin_post_lfg_editorial_quick_approve', static function (): void {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Action réservée aux administrateurs.', 'lfg-editorial-tools' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'lfg_editorial_quick_approve' );
	[ $post_id, $previous ] = array_pad( explode( ':', lfg_editorial_request_string( $_POST, 'record' ), 2 ), 2, '' );
	$post = ctype_digit( $post_id ) && (int) $post_id ? get_post( (int) $post_id ) : null;
	$result = $post ? lfg_editorial_quick_approve( $post, $previous ) : new WP_Error( 'missing', __( 'Fiche introuvable.', 'lfg-editorial-tools' ) );
	wp_safe_redirect( add_query_arg( 'lfg_quick_approved', is_wp_error( $result ) ? 'no' : 'yes', lfg_editorial_article_list_url( lfg_editorial_return_query( $_POST ) ) ), 303 );
	exit;
} );

add_action( 'admin_notices', static function (): void {
	if ( 'edit-post' !== get_current_screen()?->id || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$result = lfg_editorial_request_string( $_GET, 'lfg_quick_approved' );
	if ( 'yes' === $result ) {
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Fiche validée.', 'lfg-editorial-tools' ) . '</p></div>';
	} elseif ( 'no' === $result ) {
		echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'La fiche n’a pas pu être validée. Ouvre le suivi pour vérifier son état.', 'lfg-editorial-tools' ) . '</p></div>';
	}
} );

function lfg_editorial_filter_value(): string {
	$value = lfg_editorial_request_string( $_GET, 'lfg_editorial_state' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Filtre de lecture.
	return isset( lfg_editorial_states()[ $value ] ) ? $value : '';
}

add_action(
	'restrict_manage_posts',
	static function ( string $post_type, string $which ): void {
		if ( 'post' !== $post_type || 'top' !== $which ) {
			return;
		}
		$value = lfg_editorial_filter_value();
		?>
		<label for="lfg-editorial-state" class="screen-reader-text"><?php esc_html_e( 'Filtrer par état éditorial', 'lfg-editorial-tools' ); ?></label>
		<select id="lfg-editorial-state" name="lfg_editorial_state">
			<option value=""><?php esc_html_e( 'Tous les états éditoriaux', 'lfg-editorial-tools' ); ?></option>
			<?php foreach ( lfg_editorial_states() as $state => $label ) : ?>
				<option value="<?php echo esc_attr( $state ); ?>" <?php selected( $state, $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<label for="lfg-editorial-brief-filter" class="screen-reader-text"><?php esc_html_e( 'Filtrer par consigne', 'lfg-editorial-tools' ); ?></label>
		<select id="lfg-editorial-brief-filter" name="lfg_editorial_brief">
			<option value=""><?php esc_html_e( 'Toutes les consignes', 'lfg-editorial-tools' ); ?></option>
			<option value="pending" <?php selected( lfg_editorial_brief_filter_value(), 'pending' ); ?>><?php esc_html_e( 'Consigne à lire', 'lfg-editorial-tools' ); ?></option>
		</select>
		<label for="lfg-editorial-ids-filter" class="screen-reader-text"><?php esc_html_e( 'Filtrer par identifiants', 'lfg-editorial-tools' ); ?></label>
		<input type="text" id="lfg-editorial-ids-filter" class="lfg-editorial-ids-filter" name="lfg_ids" value="<?php echo esc_attr( implode( ',', lfg_editorial_ids_filter_value() ) ); ?>" placeholder="<?php esc_attr_e( 'Identifiants : 12, 34…', 'lfg-editorial-tools' ); ?>" />
		<?php
	},
	10,
	2
);

function lfg_editorial_brief_filter_value(): string {
	return 'pending' === lfg_editorial_request_string( $_GET, 'lfg_editorial_brief' ) ? 'pending' : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Filtre de lecture.
}

function lfg_editorial_ids_filter_value(): array {
	return lfg_editorial_parse_ids( lfg_editorial_request_string( $_GET, 'lfg_ids' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Filtre de lecture.
}

add_action( 'admin_notices', static function (): void {
	global $pagenow;
	$ids = lfg_editorial_ids_filter_value();
	if ( 'edit.php' !== $pagenow || ! $ids || 'post' !== ( get_current_screen()?->post_type ) ) {
		return;
	}
	$found = get_posts( array(
		'post_type'      => 'post',
		'post_status'    => 'any',
		'post__in'       => $ids,
		'posts_per_page' => count( $ids ),
		'fields'         => 'ids',
		'no_found_rows'  => true,
	) );
	$missing = array_diff( $ids, array_map( 'intval', $found ) );
	$message = sprintf(
		/* translators: 1: nombre d'identifiants demandés, 2: nombre d'articles trouvés. */
		_n( 'Filtre par identifiants : %1$d identifiant demandé, %2$d article trouvé.', 'Filtre par identifiants : %1$d identifiants demandés, %2$d articles trouvés.', count( $ids ), 'lfg-editorial-tools' ),
		count( $ids ),
		count( $found )
	);
	if ( $missing ) {
		/* translators: %s: liste des identifiants introuvables. */
		$message .= ' ' . sprintf( __( 'Introuvables (ou à la corbeille) : %s.', 'lfg-editorial-tools' ), implode( ', ', $missing ) );
	}
	$clear = remove_query_arg( array( 'lfg_ids', 'paged' ) );
	echo '<div class="notice notice-info"><p>' . esc_html( $message ) . ' <a href="' . esc_url( $clear ) . '">' . esc_html__( 'Retirer ce filtre', 'lfg-editorial-tools' ) . '</a></p></div>';
} );

function lfg_editorial_filter_articles( WP_Query $query ): void {
	if ( ! $query->is_main_query() || 'post' !== $query->get( 'post_type' ) ) {
		return;
	}
	$ids = lfg_editorial_ids_filter_value();
	if ( $ids ) {
		// Toute la liste sur une page, pour la cocher d'un coup et lui appliquer une action groupée.
		$query->set( 'post__in', $ids );
		$query->set( 'posts_per_page', count( $ids ) );
	}
	$conditions = array();
	$value = lfg_editorial_filter_value();
	if ( '' !== $value ) {
		$conditions[] = lfg_editorial_state_condition( $value );
	}
	if ( 'pending' === lfg_editorial_brief_filter_value() ) {
		$conditions[] = lfg_editorial_brief_condition();
	}
	if ( ! $conditions ) {
		return;
	}
	$existing = $query->get( 'meta_query' );
	$query->set( 'meta_query', array_merge( array( 'relation' => 'AND' ), $existing ? array( $existing ) : array(), $conditions ) );
}

function lfg_editorial_sort_articles( string $orderby, WP_Query $query ): string {
	if ( ! ( $query->is_main_query() || $query->get( 'lfg_editorial_nav' ) ) || 'post' !== $query->get( 'post_type' ) || 'lfg_editorial_state' !== $query->get( 'orderby' ) ) {
		return $orderby;
	}
	global $wpdb;
	$order = 'DESC' === strtoupper( (string) $query->get( 'order' ) ) ? 'DESC' : 'ASC';
	// Un article sans méta doit rester dans la liste et se trier comme « Non traité ».
	$state = "SELECT SUBSTRING_INDEX(m.meta_value, ':', 1) FROM {$wpdb->postmeta} AS m
		WHERE m.post_id = {$wpdb->posts}.ID AND m.meta_key = '_lfg_editorial_state'
		ORDER BY m.meta_id ASC LIMIT 1";
	return "CASE ($state) WHEN 'incomplete' THEN 1 WHEN 'queued' THEN 2 WHEN 'review' THEN 3 WHEN 'approved' THEN 4 WHEN 'as_is' THEN 5 ELSE 0 END $order,
		{$wpdb->posts}.post_modified DESC, {$wpdb->posts}.ID DESC";
}

add_action(
	'load-edit.php',
	static function (): void {
		add_action( 'pre_get_posts', 'lfg_editorial_filter_articles' );
		add_filter( 'posts_orderby', 'lfg_editorial_sort_articles', 10, 2 );
	}
);

/**
 * Liens du menu vers la liste des articles filtrée par état. Non traité se limite aux articles publiés, comme son compteur.
 */
function lfg_editorial_menu_state_slug( string $state ): string {
	return 'edit.php?lfg_editorial_state=' . $state . ( 'unprocessed' === $state ? '&post_status=publish' : '' );
}

// Menu « Suivi éditorial » sous Articles : vue d'ensemble, un lien par état, puis les chantiers (ajoutés par leur type de contenu).
add_action(
	'admin_menu',
	static function (): void {
		// Pastille du nombre de consignes à lire, comme celle des commentaires en attente.
		$pending = current_user_can( 'edit_posts' ) ? lfg_editorial_pending_count() : 0;
		$bubble = $pending ? sprintf( ' <span class="awaiting-mod count-%1$d"><span class="pending-count" aria-hidden="true">%1$d</span><span class="screen-reader-text">%2$s</span></span>', $pending, esc_html( sprintf( _n( '%d consigne à lire', '%d consignes à lire', $pending, 'lfg-editorial-tools' ), $pending ) ) ) : '';
		add_menu_page( __( 'LFG - Editorial Tools', 'lfg-editorial-tools' ), __( 'Suivi éditorial', 'lfg-editorial-tools' ) . $bubble, 'edit_posts', 'lfg-editorial-tools', 'lfg_editorial_render_screen', 'dashicons-clipboard', 6 );
		add_submenu_page( 'lfg-editorial-tools', __( 'LFG - Editorial Tools', 'lfg-editorial-tools' ), __( 'Vue d’ensemble', 'lfg-editorial-tools' ), 'edit_posts', 'lfg-editorial-tools', 'lfg_editorial_render_screen' );
		add_submenu_page( 'lfg-editorial-tools', __( 'Consignes', 'lfg-editorial-tools' ), __( 'Consignes', 'lfg-editorial-tools' ) . $bubble, 'edit_posts', lfg_editorial_menu_brief_slug() );
		foreach ( lfg_editorial_states() as $state => $label ) {
			add_submenu_page( 'lfg-editorial-tools', $label, $label, 'edit_posts', lfg_editorial_menu_state_slug( $state ) );
		}
	},
	9
);

function lfg_editorial_menu_brief_slug(): string {
	return 'edit.php?lfg_editorial_brief=pending';
}

/**
 * Entrée du menu Suivi éditorial correspondant à la liste ouverte, ou '' si aucune.
 */
function lfg_editorial_current_menu_slug(): string {
	if ( 'edit-post' !== get_current_screen()?->id ) {
		return '';
	}
	$state = lfg_editorial_filter_value();
	if ( '' !== $state ) {
		return lfg_editorial_menu_state_slug( $state );
	}
	return 'pending' === lfg_editorial_brief_filter_value() ? lfg_editorial_menu_brief_slug() : '';
}

/**
 * Liste ouverte depuis le menu Suivi éditorial : titre propre, sans le bouton « Ajouter un article », avec une aide.
 * Le libellé du type Article n'est changé que pour cette page, en mémoire.
 */
add_action(
	'load-edit.php',
	static function (): void {
		$slug = lfg_editorial_current_menu_slug();
		if ( '' === $slug ) {
			return;
		}
		$state = lfg_editorial_filter_value();
		$brief = 'pending' === lfg_editorial_brief_filter_value();
		$labels = get_post_type_object( 'post' )->labels;
		$labels->name = $brief && '' === $state
			? __( 'Consignes', 'lfg-editorial-tools' )
			/* translators: %s: editorial state. */
			: sprintf( __( 'Suivi éditorial : %s', 'lfg-editorial-tools' ), lfg_editorial_states()[ $state ] ?? '' ) . ( $brief ? ' · ' . __( 'consignes à lire', 'lfg-editorial-tools' ) : '' );
		add_action( 'admin_head', static fn() => print( '<style>.edit-php .wrap > .page-title-action{display:none}</style>' ) );
		add_action(
			'admin_notices',
			static function () use ( $brief ): void {
				$text = $brief
					? __( 'Les fiches dont la dernière consigne n’a pas encore été lue par l’agent. Pour ajouter une consigne, ouvre le suivi de l’article (lien « Suivi » de la colonne Suivi éditorial).', 'lfg-editorial-tools' )
					: __( 'Pour ajouter une consigne ou changer l’état, ouvre le suivi de l’article (lien « Suivi » de la colonne Suivi éditorial).', 'lfg-editorial-tools' );
				echo '<div class="notice notice-info inline lfg-editorial-list-hint"><p>' . esc_html( $text ) . '</p></div>';
			}
		);
	}
);

// La liste ouverte depuis le menu reste surlignée dans le menu Suivi éditorial.
add_filter( 'parent_file', static fn( ?string $parent_file ): ?string => lfg_editorial_current_menu_slug() ? 'lfg-editorial-tools' : $parent_file );
add_filter( 'submenu_file', static fn( ?string $submenu_file ): ?string => lfg_editorial_current_menu_slug() ?: $submenu_file );

/**
 * Les anciennes adresses (Articles → LFG - Editorial Tools) mènent à la nouvelle page, avec les mêmes paramètres.
 */
function lfg_editorial_redirect_old_page(): void {
	global $pagenow;
	if ( 'edit.php' !== $pagenow || 'lfg-editorial-tools' !== lfg_editorial_request_string( $_GET, 'page' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Simple redirection.
		return;
	}
	$args = array_diff_key( wp_unslash( $_GET ), array( 'page' => true ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Paramètres transmis tels quels.
	wp_safe_redirect( lfg_editorial_page_url( array_map( 'rawurlencode', array_filter( $args, 'is_string' ) ) ), 301 );
	exit;
}
// admin_init passe avant le chargement des pages d'extension ; access_denied couvre le cas où WordPress refuse plus tôt.
add_action( 'admin_init', 'lfg_editorial_redirect_old_page', 1 );

/**
 * « Fiche suivante » : ouvre la première fiche de la file de travail (consignes à lire, À reprendre, Incomplet, Non traité, Statu quo).
 */
add_action(
	'admin_init',
	static function (): void {
		if ( 'lfg-editorial-tools' !== lfg_editorial_request_string( $_GET, 'page' ) || 'next' !== lfg_editorial_request_string( $_GET, 'task' ) || ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		$next = lfg_editorial_queue_next();
		wp_safe_redirect( $next ? lfg_editorial_url( $next ) : lfg_editorial_page_url( array( 'queue_empty' => 1 ) ) );
		exit;
	}
);
add_action( 'admin_page_access_denied', 'lfg_editorial_redirect_old_page' );

function lfg_editorial_render_changes( WP_Post $post ): void {
	$baseline = get_post_meta( $post->ID, '_lfg_editorial_baseline', true );
	if ( ! is_array( $baseline ) ) {
		echo '<p>' . esc_html__( 'Le point de départ sera enregistré quand la fiche passera à « À reprendre » ou à « Incomplet ».', 'lfg-editorial-tools' ) . '</p>';
		return;
	}
	$now = lfg_editorial_snapshot( $post );
	if ( is_wp_error( $now ) ) {
		echo '<p>' . esc_html__( 'Impossible de charger la comparaison.', 'lfg-editorial-tools' ) . '</p>';
		return;
	}
	$labels = array(
		'title'    => __( 'Titre', 'lfg-editorial-tools' ),
		'category' => __( 'Catégories', 'lfg-editorial-tools' ),
		'post_tag' => __( 'Étiquettes', 'lfg-editorial-tools' ),
		'words'          => __( 'Mots du texte', 'lfg-editorial-tools' ),
		'images'         => __( 'Images', 'lfg-editorial-tools' ),
		'internal_links' => __( 'Liens internes', 'lfg-editorial-tools' ),
	);
	// Les points de départ enregistrés avant la 0.15.0 n'ont pas les compteurs : on ne compare que ce qu'ils contiennent.
	$changes = array_filter( $labels, static fn( $key ) => array_key_exists( $key, $baseline ) && $baseline[ $key ] !== $now[ $key ], ARRAY_FILTER_USE_KEY );
	if ( ! $changes ) {
		echo '<p>' . esc_html__( 'Rien n’a changé depuis le point de départ : titre, catégories, étiquettes et, pour les reprises récentes, nombre de mots, d’images et de liens internes.', 'lfg-editorial-tools' ) . '</p>';
		return;
	}
	$format = static fn( $value ) => is_int( $value ) ? number_format_i18n( $value ) : ( ( is_array( $value ) ? implode( ', ', $value ) : $value ) ?: '—' );
	?>
	<?php // Une liste plutôt qu'un tableau : lisible dans la colonne de droite comme sur un téléphone. ?>
	<ul class="lfg-editorial-changes" aria-label="<?php esc_attr_e( 'Changements depuis le début du travail', 'lfg-editorial-tools' ); ?>">
		<?php foreach ( $changes as $key => $label ) : ?>
			<li>
				<strong><?php echo esc_html( $label ); ?></strong>
				<?php if ( is_int( $baseline[ $key ] ) && is_int( $now[ $key ] ) ) : ?>
					<?php /* translators: 1: value at the start, 2: current value. */ ?>
					<span><?php echo esc_html( sprintf( __( '%1$s → %2$s', 'lfg-editorial-tools' ), $format( $baseline[ $key ] ), $format( $now[ $key ] ) ) ); ?></span>
				<?php else : ?>
					<?php /* translators: %s: value at the start. */ ?>
					<span class="lfg-editorial-change-before"><?php echo esc_html( sprintf( __( 'Avant : %s', 'lfg-editorial-tools' ), $format( $baseline[ $key ] ) ) ); ?></span>
					<?php /* translators: %s: current value. */ ?>
					<span><?php echo esc_html( sprintf( __( 'Maintenant : %s', 'lfg-editorial-tools' ), $format( $now[ $key ] ) ) ); ?></span>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php
}

/**
 * Bouton qui insère la date et l'heure au curseur d'une zone de texte (assets/admin.js).
 */
function lfg_editorial_render_date_button( string $target ): void {
	printf(
		'<button type="button" class="button button-small lfg-editorial-insert-date" data-target="%1$s" aria-controls="%1$s"><span class="dashicons dashicons-clock" aria-hidden="true"></span>%2$s</button>',
		esc_attr( $target ),
		esc_html__( 'Insérer la date', 'lfg-editorial-tools' )
	);
}

/**
 * Fil des consignes, la plus récente en premier. Un administrateur peut cocher celles à retirer.
 */
/**
 * Échanges d'une fiche : les consignes et les Retours, dans l'ordre où ils ont été écrits.
 * Chaque élément : type (brief ou retour), id, user, time, text, et pour un Retour « current » s'il est le Retour actuel.
 */
function lfg_editorial_thread_items( int $post_id, string $note ): array {
	$items = array();
	foreach ( lfg_editorial_briefs( $post_id ) as $entry ) {
		$items[] = array( 'type' => 'brief', 'id' => (string) $entry['id'], 'user' => (int) ( $entry['user'] ?? 0 ), 'time' => (int) ( $entry['time'] ?? 0 ), 'text' => (string) $entry['text'], 'current' => false );
	}
	$history = lfg_editorial_retour_history( $post_id );
	if ( ! $history && lfg_editorial_valid_text( $note ) ) {
		// Retour écrit avant le journal : on le montre avec sa trace.
		$by = get_post_meta( $post_id, '_lfg_editorial_note_by', true );
		$history[] = array( 'id' => '', 'user' => (int) ( $by['user'] ?? 0 ), 'time' => (int) ( $by['time'] ?? 0 ), 'text' => $note );
	}
	foreach ( $history as $index => $entry ) {
		$items[] = array( 'type' => 'retour', 'id' => (string) $entry['id'], 'user' => (int) ( $entry['user'] ?? 0 ), 'time' => (int) ( $entry['time'] ?? 0 ), 'text' => (string) $entry['text'], 'current' => 0 === $index && (string) $entry['text'] === $note );
	}
	// Du plus ancien au plus récent ; à la même seconde, la consigne avant le Retour.
	usort( $items, static fn( array $a, array $b ): int => array( $a['time'], 'retour' === $a['type'] ) <=> array( $b['time'], 'retour' === $b['type'] ) );
	return $items;
}

/**
 * Initiales d'un compte pour la pastille du fil (« JD » pour « Jeanne Dupont »).
 */
function lfg_editorial_initials( string $name ): string {
	$words = preg_split( '/[\s\[\]()_.-]+/u', trim( $name ), -1, PREG_SPLIT_NO_EMPTY ) ?: array( '?' );
	$letters = mb_substr( $words[0], 0, 1 ) . ( isset( $words[1] ) ? mb_substr( $words[1], 0, 1 ) : '' );
	return mb_strtoupper( $letters );
}

function lfg_editorial_render_thread_item( array $item, ?array $pending, bool $can_remove ): void {
	$brief = 'brief' === $item['type'];
	$user = $item['user'] ? get_userdata( $item['user'] ) : false;
	$who = $user ? $user->display_name : __( 'Compte inconnu', 'lfg-editorial-tools' );
	$is_pending = $brief && $pending && (string) $pending['id'] === $item['id'];
	$classes = array( 'lfg-editorial-msg', $brief ? 'is-brief' : 'is-retour' );
	if ( $is_pending ) {
		$classes[] = 'is-pending';
	}
	if ( $item['current'] ) {
		$classes[] = 'is-current';
	}
	?>
	<li class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>">
		<span class="lfg-editorial-msg-avatar" aria-hidden="true"><?php echo esc_html( lfg_editorial_initials( $who ) ); ?></span>
		<div class="lfg-editorial-msg-body">
			<p class="lfg-editorial-msg-meta">
				<strong><?php echo esc_html( $who ); ?></strong>
				<span class="lfg-editorial-msg-kind"><?php echo esc_html( $brief ? __( 'consigne', 'lfg-editorial-tools' ) : __( 'Retour', 'lfg-editorial-tools' ) ); ?></span>
				<?php if ( $item['time'] ) : ?>
					<time datetime="<?php echo esc_attr( wp_date( DATE_ATOM, $item['time'] ) ); ?>" title="<?php echo esc_attr( wp_date( 'j F Y \à H\hi', $item['time'] ) ); ?>"><?php echo esc_html( wp_date( 'H\hi', $item['time'] ) ); ?></time>
				<?php endif; ?>
				<?php if ( $is_pending ) : ?>
					<span class="lfg-editorial-msg-badge is-pending"><?php esc_html_e( 'à lire', 'lfg-editorial-tools' ); ?></span>
				<?php elseif ( $item['current'] ) : ?>
					<span class="lfg-editorial-msg-badge"><?php esc_html_e( 'Retour actuel', 'lfg-editorial-tools' ); ?></span>
				<?php endif; ?>
			</p>
			<div class="lfg-editorial-msg-bubble">
				<div class="lfg-editorial-msg-text"><?php echo esc_html( $item['text'] ); ?></div>
				<?php if ( $can_remove && '' !== $item['id'] && ! $item['current'] ) : ?>
					<?php // Retirer reste possible pour l'administrateur (passage « undefined », doublon), en discret. ?>
					<label class="lfg-editorial-msg-remove" title="<?php esc_attr_e( 'Retirer ce message à l’enregistrement', 'lfg-editorial-tools' ); ?>">
						<input type="checkbox" name="<?php echo esc_attr( $brief ? 'brief_remove[]' : 'history_remove[]' ); ?>" value="<?php echo esc_attr( sanitize_key( $item['id'] ) ); ?>">
						<span class="dashicons dashicons-trash" aria-hidden="true"></span>
						<span class="screen-reader-text"><?php esc_html_e( 'Retirer ce message à l’enregistrement', 'lfg-editorial-tools' ); ?></span>
					</label>
				<?php endif; ?>
			</div>
		</div>
	</li>
	<?php
}

/**
 * Fil des échanges, façon messagerie : défilant dans sa propre zone, ouvert sur le plus récent, un repère par jour.
 */
function lfg_editorial_render_thread( int $post_id, string $note, bool $can_remove ): void {
	$items = lfg_editorial_thread_items( $post_id, $note );
	if ( ! $items ) {
		echo '<p class="lfg-editorial-briefs-empty">' . esc_html__( 'Aucun échange pour l’instant.', 'lfg-editorial-tools' ) . '</p>';
		return;
	}
	$pending = lfg_editorial_pending_brief( $post_id );
	$day = '';
	echo '<div class="lfg-editorial-thread-scroll" tabindex="0" role="region" aria-labelledby="lfg-editorial-thread-label"><ol class="lfg-editorial-thread">';
	foreach ( $items as $item ) {
		$item_day = $item['time'] ? wp_date( 'Y-m-d', $item['time'] ) : '';
		if ( $item_day !== $day ) {
			$day = $item_day;
			echo '<li class="lfg-editorial-day"><span>' . esc_html( $item['time'] ? wp_date( 'l j F Y', $item['time'] ) : __( 'Avant le journal', 'lfg-editorial-tools' ) ) . '</span></li>';
		}
		lfg_editorial_render_thread_item( $item, $pending, $can_remove );
	}
	echo '</ol></div>';
}

/**
 * « Modifié par … le … » sous une zone de texte de la fiche de suivi.
 */
function lfg_editorial_render_text_trace( int $post_id, string $key ): void {
	$trace = get_post_meta( $post_id, $key . '_by', true );
	if ( empty( $trace['user'] ) || empty( $trace['time'] ) ) {
		return;
	}
	/* translators: 1: WordPress account, 2: date and time of the change. */
	$text = sprintf( __( 'Modifié par %1$s le %2$s.', 'lfg-editorial-tools' ), lfg_editorial_account_label( (int) $trace['user'] ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $trace['time'] ) );
	echo '<p class="description lfg-editorial-trace">' . esc_html( $text ) . '</p>';
}

function lfg_editorial_render_approval( WP_Post $post, array $record, string $return = '' ): void {
	$trace = get_post_meta( $post->ID, '_lfg_editorial_delegate_by', true );
	$has_trace = ! empty( $trace['user'] ) && ! empty( $trace['time'] );
	$date_format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
	if ( 'approved' === $record['state'] ) {
		if ( $has_trace && (int) $trace['user'] !== $record['validator'] ) {
			/* translators: 1: account that delegated, 2: date of delegation. */
			echo '<p>' . esc_html( sprintf( __( 'Validation déléguée par %1$s le %2$s.', 'lfg-editorial-tools' ), lfg_editorial_account_label( (int) $trace['user'] ), wp_date( $date_format, (int) $trace['time'] ) ) ) . '</p>';
		}
		if ( $record['validator'] && $record['time'] ) {
			/* translators: 1: validator account, 2: date of validation. */
			$text = sprintf( __( 'Validé par %1$s le %2$s.', 'lfg-editorial-tools' ), lfg_editorial_account_label( $record['validator'] ), wp_date( $date_format, $record['time'] ) );
		} else {
			$text = __( 'Validateur non enregistré pour cette validation.', 'lfg-editorial-tools' );
		}
		echo '<p>' . esc_html( $text ) . '</p>';
		return;
	}

	if ( $record['delegate'] ) {
		$delegate = lfg_editorial_account_label( $record['delegate'] );
		/* translators: 1: delegated account, 2: account that delegated, 3: date. */
		$text = $has_trace ? sprintf( __( 'Validation déléguée à %1$s par %2$s le %3$s.', 'lfg-editorial-tools' ), $delegate, lfg_editorial_account_label( (int) $trace['user'] ), wp_date( $date_format, (int) $trace['time'] ) )
			/* translators: %s: delegated account. */
			: sprintf( __( 'Validation déléguée à %s pour cette fiche.', 'lfg-editorial-tools' ), $delegate );
		echo '<p>' . esc_html( $text ) . '</p>';
	}
	$global = lfg_editorial_global_delegate();
	if ( $global && lfg_editorial_eligible_delegate( $global, $post->ID ) ) {
		/* translators: %s: delegated account. */
		echo '<p>' . esc_html( sprintf( __( 'La délégation générale autorise %s à valider cette fiche.', 'lfg-editorial-tools' ), lfg_editorial_account_label( $global ) ) ) . '</p>';
	}
	if ( ! current_user_can( 'manage_options' ) || ! in_array( $record['state'], array( 'queued', 'review' ), true ) ) {
		return;
	}
	$editors = lfg_editorial_delegation_accounts();
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="lfg_editorial_delegate">
		<input type="hidden" name="post" value="<?php echo esc_attr( (string) $post->ID ); ?>">
		<input type="hidden" name="previous" value="<?php echo esc_attr( $record['raw'] ); ?>">
		<input type="hidden" name="return_to" value="<?php echo esc_attr( $return ); ?>">
		<?php wp_nonce_field( 'lfg_editorial_delegate_' . $post->ID ); ?>
		<p><label for="lfg-editorial-delegate"><?php esc_html_e( 'Autoriser un compte à valider cette fiche', 'lfg-editorial-tools' ); ?></label>
		<select name="delegate" id="lfg-editorial-delegate">
			<option value="0"><?php esc_html_e( 'Aucune délégation', 'lfg-editorial-tools' ); ?></option>
			<?php foreach ( $editors as $editor ) : ?>
				<?php if ( lfg_editorial_eligible_delegate( $editor->ID, $post->ID ) ) : ?>
					<option value="<?php echo esc_attr( (string) $editor->ID ); ?>" <?php selected( $record['delegate'], $editor->ID ); ?>><?php echo esc_html( lfg_editorial_account_label( $editor->ID ) ); ?></option>
				<?php endif; ?>
			<?php endforeach; ?>
		</select>
		<?php submit_button( __( 'Enregistrer la délégation', 'lfg-editorial-tools' ), 'secondary', 'submit', false ); ?></p>
	</form>
	<?php
}

function lfg_editorial_render_screen(): void {
	$post_id = absint( lfg_editorial_request_string( $_GET, 'post' ) );
	$post = $post_id ? get_post( $post_id ) : null;
	$duplicate = 'duplicate' === lfg_editorial_request_string( $_GET, 'task' );
	$return = lfg_editorial_return_query( $_GET );
	$saved = '1' === lfg_editorial_request_string( $_GET, 'saved' );
	if ( $post_id && ( ! $post || ! ( $duplicate ? lfg_editorial_can_duplicate( $post ) : lfg_editorial_can_track( $post ) ) ) ) {
		wp_die( esc_html__( 'Tu ne peux pas accéder à cette fiche.', 'lfg-editorial-tools' ), '', array( 'response' => 403 ) );
	}
	?>
	<div class="wrap<?php echo $post && ! $duplicate ? ' lfg-editorial-followup' : ''; ?>">
		<?php // Sur une fiche, l'en-tête porte déjà le titre : celui de l'extension reste pour les lecteurs d'écran. ?>
		<h1<?php echo $post && ! $duplicate ? ' class="screen-reader-text"' : ''; ?>><?php esc_html_e( 'LFG - Editorial Tools', 'lfg-editorial-tools' ); ?></h1>
		<?php if ( ! $post && '1' === lfg_editorial_request_string( $_GET, 'queue_empty' ) ) : ?>
			<div class="notice notice-success inline"><p><?php esc_html_e( 'La file de travail est vide : rien à reprendre pour l’instant.', 'lfg-editorial-tools' ); ?></p></div>
		<?php endif; ?>
		<?php if ( ! $post ) : ?>
			<?php $has_settings = current_user_can( 'manage_options' ) || lfg_editorial_can_edit_memo_list(); ?>
			<?php // Vue d'ensemble : les compteurs en haut, le travail à gauche, les réglages à droite. ?>
			<div class="lfg-editorial-home">
				<section class="lfg-editorial-panel lfg-editorial-dashboard lfg-editorial-home-counts" aria-labelledby="lfg-editorial-home-counts-title">
					<div class="lfg-editorial-panel-head">
						<h2 id="lfg-editorial-home-counts-title"><span class="dashicons dashicons-edit-page" aria-hidden="true"></span><?php esc_html_e( 'Suivi des articles', 'lfg-editorial-tools' ); ?></h2>
						<span class="lfg-editorial-panel-actions">
							<a class="button button-primary" href="<?php echo esc_url( lfg_editorial_page_url( array( 'task' => 'next' ) ) ); ?>"><span class="dashicons dashicons-controls-forward" aria-hidden="true"></span><?php esc_html_e( 'Fiche suivante', 'lfg-editorial-tools' ); ?></a>
							<a class="button" href="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>"><?php esc_html_e( 'Tous les articles', 'lfg-editorial-tools' ); ?></a>
						</span>
					</div>
					<?php lfg_editorial_render_counts(); ?>
					<?php lfg_editorial_render_rights(); ?>
				</section>
				<div class="lfg-editorial-home-columns<?php echo $has_settings ? '' : ' is-single'; ?>">
					<div class="lfg-editorial-home-main">
						<section class="lfg-editorial-panel" aria-labelledby="lfg-editorial-home-briefs-title">
							<?php $pending_count = lfg_editorial_pending_count(); ?>
							<div class="lfg-editorial-panel-head">
								<h2 id="lfg-editorial-home-briefs-title"><span class="dashicons dashicons-flag" aria-hidden="true"></span><?php esc_html_e( 'Consignes à lire', 'lfg-editorial-tools' ); ?>
									<?php if ( $pending_count ) : ?><span class="lfg-editorial-task-count"><?php echo esc_html( number_format_i18n( $pending_count ) ); ?></span><?php endif; ?>
								</h2>
								<?php if ( $pending_count ) : ?>
									<a class="button" href="<?php echo esc_url( admin_url( lfg_editorial_menu_brief_slug() ) ); ?>"><?php esc_html_e( 'Toute la liste', 'lfg-editorial-tools' ); ?></a>
								<?php endif; ?>
							</div>
							<?php lfg_editorial_render_pending_list( 8 ); ?>
						</section>
						<section class="lfg-editorial-panel lfg-editorial-dashboard" aria-labelledby="lfg-editorial-home-tasks-title">
							<div class="lfg-editorial-panel-head">
								<h2 id="lfg-editorial-home-tasks-title"><span class="dashicons dashicons-hammer" aria-hidden="true"></span><?php esc_html_e( 'Chantiers du site', 'lfg-editorial-tools' ); ?></h2>
							</div>
							<?php lfg_editorial_render_tasks( 5 ); ?>
						</section>
					</div>
					<?php if ( $has_settings ) : ?>
						<div class="lfg-editorial-home-settings">
							<?php if ( current_user_can( 'manage_options' ) ) : ?>
								<section class="lfg-editorial-panel">
									<?php lfg_editorial_render_site_brief_setting(); ?>
								</section>
							<?php endif; ?>
							<section class="lfg-editorial-panel">
								<?php lfg_editorial_render_memo_setting(); ?>
							</section>
							<?php if ( current_user_can( 'manage_options' ) ) : ?>
								<section class="lfg-editorial-panel">
									<?php lfg_editorial_render_global_delegation(); ?>
								</section>
								<section class="lfg-editorial-panel">
									<?php lfg_editorial_render_roadmap_setting(); ?>
								</section>
							<?php endif; ?>
						</div>
					<?php endif; ?>
				</div>
			</div>
		<?php else : ?>
			<?php if ( $duplicate ) : ?>
				<div class="lfg-editorial-followup-header">
					<h2><?php echo esc_html( get_the_title( $post ) ); ?></h2>
				</div>
			<?php else : ?>
				<?php $nav = lfg_editorial_nav( $post, $return ); ?>
				<?php lfg_editorial_render_followup_header( $post, $nav ); ?>
			<?php endif; ?>
			<?php if ( ! $duplicate ) : ?>
				<?php $other_lock = lfg_editorial_touch_lock( $post->ID ); ?>
				<?php if ( $other_lock ) : ?>
					<div class="notice notice-warning inline lfg-editorial-lock"><p><?php echo esc_html( lfg_editorial_lock_text( $other_lock ) . ' ' . __( 'Vérifie avec ce compte avant de modifier la fiche.', 'lfg-editorial-tools' ) ); ?></p></div>
				<?php endif; ?>
			<?php endif; ?>
			<?php if ( ! $duplicate && $saved ) : ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'Suivi enregistré.', 'lfg-editorial-tools' ); ?></p></div>
			<?php endif; ?>
			<?php if ( ! $duplicate && '1' === lfg_editorial_request_string( $_GET, 'brief_newer' ) ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'Retour enregistré. Une consigne plus récente est arrivée pendant que la fiche était ouverte : elle reste à lire.', 'lfg-editorial-tools' ); ?></p></div>
			<?php endif; ?>
			<?php if ( ! $duplicate && '1' === lfg_editorial_request_string( $_GET, 'brief_unread' ) ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'Fiche enregistrée, mais le Retour n’a pas changé : la consigne reste à lire. Elle sera marquée lue quand le Retour dira ce qui a été fait.', 'lfg-editorial-tools' ); ?></p></div>
			<?php endif; ?>
			<?php $saved_prev = absint( lfg_editorial_request_string( $_GET, 'saved_prev' ) ); ?>
			<?php if ( ! $duplicate && $saved_prev && ( $previous_post = get_post( $saved_prev ) ) && lfg_editorial_can_track( $previous_post ) ) : ?>
				<?php /* translators: %s: title of the post saved just before. */ ?>
				<div class="notice notice-success inline"><p><?php echo esc_html( sprintf( __( 'Suivi de « %s » enregistré. Fiche suivante :', 'lfg-editorial-tools' ), get_the_title( $previous_post ) ) ); ?></p></div>
				<?php lfg_editorial_render_memo_warning( $previous_post ); ?>
			<?php elseif ( ! $duplicate && $saved ) : ?>
				<?php lfg_editorial_render_memo_warning( $post, true ); ?>
			<?php endif; ?>
			<?php if ( $duplicate ) : ?>
				<form method="post" class="lfg-editorial-panel lfg-editorial-duplicate" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="lfg_editorial_duplicate">
					<input type="hidden" name="post" value="<?php echo esc_attr( (string) $post->ID ); ?>">
					<?php wp_nonce_field( 'lfg_editorial_duplicate_' . $post->ID ); ?>
					<p><?php esc_html_e( 'La copie ouvre un nouveau brouillon et démarre avec son propre suivi.', 'lfg-editorial-tools' ); ?></p>
					<?php submit_button( __( 'Créer le brouillon', 'lfg-editorial-tools' ) ); ?>
				</form>
			<?php else : ?>
				<?php
				$record = lfg_editorial_record( $post->ID );
				$note = (string) get_post_meta( $post->ID, '_lfg_editorial_note', true );
				$can_brief = current_user_can( 'manage_options' );
				$form = 'lfg-editorial-track-form';
				?>
				<?php // Le travail à gauche (consignes, retour, enregistrement), le pilotage à droite (état, mémo, changements, validation). ?>
				<div class="lfg-editorial-followup-layout">
					<form method="post" id="<?php echo esc_attr( $form ); ?>" class="lfg-editorial-followup-main" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="lfg_editorial_save">
						<input type="hidden" name="post" value="<?php echo esc_attr( (string) $post->ID ); ?>">
						<?php wp_nonce_field( 'lfg_editorial_save_' . $post->ID ); ?>
						<input type="hidden" name="previous" value="<?php echo esc_attr( $record['raw'] ); ?>">
						<input type="hidden" name="previous_note" value="<?php echo esc_attr( hash( 'sha256', $note ) ); ?>">
						<input type="hidden" name="brief_seen" value="<?php echo esc_attr( (string) ( lfg_editorial_briefs( $post->ID )[0]['id'] ?? '' ) ); ?>">
						<input type="hidden" name="return_to" value="<?php echo esc_attr( $return ); ?>">

						<section class="lfg-editorial-panel lfg-editorial-thread-panel" aria-labelledby="lfg-editorial-thread-label">
							<h3 id="lfg-editorial-thread-label" class="screen-reader-text"><?php esc_html_e( 'Échanges : consignes et Retours, le plus récent en bas', 'lfg-editorial-tools' ); ?></h3>
							<?php lfg_editorial_render_thread_actions( $post ); ?>
							<?php lfg_editorial_render_thread( $post->ID, $note, $can_brief ); ?>

						<?php
						// Zone d'écriture, comme une messagerie : le champ et le bouton d'envoi, rien d'autre.
						// Chacun écrit son message : la consigne pour l'administrateur, le Retour pour l'agent.
						$field = $can_brief ? 'lfg-editorial-brief-new' : 'lfg-editorial-note';
						?>
						<div class="lfg-editorial-composer">
							<label for="<?php echo esc_attr( $field ); ?>" class="screen-reader-text"><?php echo esc_html( $can_brief ? __( 'Nouvelle consigne', 'lfg-editorial-tools' ) : __( 'Ton Retour', 'lfg-editorial-tools' ) ); ?></label>
							<?php if ( $can_brief ) : ?>
								<textarea id="lfg-editorial-brief-new" name="brief_new" rows="1" maxlength="<?php echo esc_attr( (string) lfg_editorial_text_limit() ); ?>" placeholder="<?php esc_attr_e( 'Nouvelle consigne…', 'lfg-editorial-tools' ); ?>"></textarea>
							<?php else : ?>
								<textarea id="lfg-editorial-note" name="note" rows="1" maxlength="<?php echo esc_attr( (string) lfg_editorial_text_limit() ); ?>" placeholder="<?php esc_attr_e( 'Ton Retour : ce qui a été fait, ou pas…', 'lfg-editorial-tools' ); ?>" title="<?php esc_attr_e( 'Ton nouveau Retour remplace le précédent, qui reste dans le fil.', 'lfg-editorial-tools' ); ?>"></textarea>
							<?php endif; ?>
							<button type="submit" class="lfg-editorial-send" title="<?php esc_attr_e( 'Envoyer (Ctrl + Entrée)', 'lfg-editorial-tools' ); ?>"><span class="dashicons dashicons-arrow-up-alt" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e( 'Envoyer', 'lfg-editorial-tools' ); ?></span></button>
						</div>
					</section>
				</form>

					<aside id="lfg-editorial-details" class="lfg-editorial-followup-aside lfg-editorial-details" aria-label="<?php esc_attr_e( 'Détails de la fiche', 'lfg-editorial-tools' ); ?>">
						<div class="lfg-editorial-details-head">
							<h3><?php esc_html_e( 'Détails', 'lfg-editorial-tools' ); ?></h3>
							<button type="button" class="lfg-editorial-bar-icon lfg-editorial-details-close" aria-label="<?php esc_attr_e( 'Fermer les détails', 'lfg-editorial-tools' ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
						</div>
						<?php lfg_editorial_render_followup_details( $post, $nav ); ?>
						<?php lfg_editorial_render_memo( $post ); ?>
						<section class="lfg-editorial-panel">
							<h3><?php esc_html_e( 'Voir les changements', 'lfg-editorial-tools' ); ?></h3>
							<?php lfg_editorial_render_changes( $post ); ?>
						</section>
						<?php
						$global = lfg_editorial_global_delegate();
						$show_approval = 'approved' === $record['state'] || $record['delegate'] ||
							( $global && lfg_editorial_eligible_delegate( $global, $post->ID ) ) ||
							( current_user_can( 'manage_options' ) && in_array( $record['state'], array( 'queued', 'review' ), true ) );
						?>
						<?php if ( $show_approval ) : ?>
							<section class="lfg-editorial-panel">
								<h3><?php esc_html_e( 'Validation', 'lfg-editorial-tools' ); ?></h3>
								<?php lfg_editorial_render_approval( $post, $record, $return ); ?>
							</section>
						<?php endif; ?>
					</aside>
					<div class="lfg-editorial-details-backdrop" hidden></div>
				</div>
			<?php endif; ?>
		<?php endif; ?>
		<?php if ( $post && ! $duplicate ) : ?>
			<?php // WordPress range les avis des autres extensions après ce repère : sur la fiche, ils passent sous les échanges. ?>
			<hr class="wp-header-end lfg-editorial-notices-end">
		<?php endif; ?>
	</div>
	<?php
}

function lfg_editorial_submit( string $task ): void {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		wp_die( esc_html__( 'Une confirmation est nécessaire.', 'lfg-editorial-tools' ), '', array( 'response' => 405 ) );
	}
	$post_id = absint( lfg_editorial_request_string( $_POST, 'post' ) );
	check_admin_referer( 'lfg_editorial_' . $task . '_' . $post_id );
	$post = $post_id ? get_post( $post_id ) : null;
	if ( ! $post ) {
		wp_die( esc_html__( 'Fiche introuvable.', 'lfg-editorial-tools' ), '', array( 'response' => 404 ) );
	}
	if ( 'duplicate' === $task ) {
		$result = lfg_editorial_duplicate( $post );
		$url = is_wp_error( $result ) ? '' : get_edit_post_link( $result, 'raw' );
	} else {
		$nav = null;
		$note_changed = false;
		$previous = lfg_editorial_request_string( $_POST, 'previous' );
		if ( 'delegate' === $task ) {
			$delegate = lfg_editorial_request_string( $_POST, 'delegate' );
			$result = ctype_digit( $delegate ) ? lfg_editorial_delegate( $post, $previous, (int) $delegate ) : new WP_Error( 'transition', __( 'Compte de délégation invalide.', 'lfg-editorial-tools' ) );
		} else {
			// La fiche suivante est lue avant l'enregistrement : un changement d'état peut la sortir du filtre.
			$nav = 'next' === lfg_editorial_request_string( $_POST, 'after' ) ? lfg_editorial_nav( $post, lfg_editorial_return_query( $_POST ) ) : null;
			// Le Retour appartient à l'agent : sans champ Retour dans le formulaire (administrateur), il ne change pas.
			// Un champ Retour vide (simple changement d'état) garde aussi le Retour en place.
			$posted_note = lfg_editorial_clean_text( lfg_editorial_request_string( $_POST, 'note' ) );
			$note = '' !== trim( $posted_note ) ? $posted_note : (string) get_post_meta( $post->ID, '_lfg_editorial_note', true );
			// Les consignes ne sont envoyées que par le formulaire d'un administrateur.
			$briefs = null;
			if ( isset( $_POST['brief_new'] ) || isset( $_POST['brief_remove'] ) ) {
				$remove = isset( $_POST['brief_remove'] ) && is_array( $_POST['brief_remove'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['brief_remove'] ) ) : array();
				$briefs = array( 'add' => lfg_editorial_clean_text( lfg_editorial_request_string( $_POST, 'brief_new' ) ), 'remove' => $remove );
			}
			$note_changed = lfg_editorial_text_changed( (string) get_post_meta( $post->ID, '_lfg_editorial_note', true ), $note );
			// Un Retour réduit à « undefined » ou « null » vient d'un script en échec : on ne l'enregistre pas.
			$result = '' !== trim( $note ) && ! lfg_editorial_valid_text( $note )
				? new WP_Error( 'transition', __( 'Le Retour envoyé n’est pas un texte valide. Rien n’a été enregistré : recharge la fiche.', 'lfg-editorial-tools' ) )
				: lfg_editorial_save( $post, $previous, lfg_editorial_request_string( $_POST, 'state_quick' ) ?: ( lfg_editorial_request_string( $_POST, 'state' ) ?: lfg_editorial_record( $post->ID )['state'] ), $note, lfg_editorial_request_string( $_POST, 'previous_note' ), $briefs );
		}
		$url = add_query_arg( 'saved', '1', lfg_editorial_url( $post->ID, false, lfg_editorial_return_query( $_POST ) ) );
		$newer = false;
		$unread = false;
		if ( 'save' === $task && true === $result ) {
			if ( current_user_can( 'manage_options' ) ) {
				$history_remove = isset( $_POST['history_remove'] ) && is_array( $_POST['history_remove'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['history_remove'] ) ) : array();
				lfg_editorial_remove_retours( $post->ID, $history_remove );
			} elseif ( $note_changed ) {
				// L'agent a écrit son Retour en ayant sous les yeux les consignes affichées à l'ouverture ; une consigne arrivée depuis reste à lire.
				$newer = lfg_editorial_acknowledge_briefs( $post->ID, sanitize_key( lfg_editorial_request_string( $_POST, 'brief_seen' ) ) );
			} elseif ( lfg_editorial_pending_brief( $post->ID ) ) {
				// Enregistrement sans Retour modifié (accidentel ou état seul) : la consigne reste à lire.
				$unread = true;
			}
		}
		// La fiche est terminée pour ce compte quand il passe à la suivante : le verrou est levé.
		if ( 'save' === $task && true === $result && ! empty( $nav['in_list'] ) ) {
			lfg_editorial_release_lock( $post->ID );
		}
		if ( $newer ) {
			$url = add_query_arg( 'brief_newer', '1', $url );
		} elseif ( $unread ) {
			$url = add_query_arg( 'brief_unread', '1', $url );
		} elseif ( ! empty( $nav['in_list'] ) ) {
			$url = $nav['next'] ? add_query_arg( 'saved_prev', $post->ID, $nav['next'] ) : $nav['list'];
		}
	}
	if ( is_wp_error( $result ) ) {
		wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 'forbidden' === $result->get_error_code() ? 403 : 400, 'back_link' => true ) );
	}
	wp_safe_redirect( $url ?: admin_url( 'edit.php' ), 303 );
	exit;
}

add_action( 'admin_post_lfg_editorial_save', static fn() => lfg_editorial_submit( 'save' ) );
add_action( 'admin_post_lfg_editorial_delegate', static fn() => lfg_editorial_submit( 'delegate' ) );
add_action( 'admin_post_lfg_editorial_duplicate', static fn() => lfg_editorial_submit( 'duplicate' ) );
