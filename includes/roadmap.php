<?php
/**
 * Chantiers internes du site et widget du tableau de bord.
 */

defined( 'ABSPATH' ) || exit;

function lfg_editorial_http_url( string $value ): string {
	$url = preg_match( '~^https?://~i', $value ) ? esc_url_raw( $value, array( 'http', 'https' ) ) : '';
	return wp_parse_url( $url, PHP_URL_HOST ) ? $url : '';
}

function lfg_editorial_task_source( string $value ): string {
	$value = trim( $value );
	$url = lfg_editorial_http_url( $value );
	if ( $url ) {
		return $url;
	}
	return preg_match( '~\A[A-Za-z0-9._/-]+\z~', $value ) && ! str_contains( $value, '..' ) && ! str_starts_with( $value, '/' )
		? sanitize_text_field( $value )
		: '';
}

function lfg_editorial_set_roadmap_url( string $value ): bool|WP_Error {
	if ( ! current_user_can( 'manage_options' ) ) {
		return new WP_Error( 'forbidden', __( 'Action réservée aux administrateurs.', 'lfg-editorial-tools' ) );
	}
	$value = trim( $value );
	$url = lfg_editorial_http_url( $value );
	if ( '' !== $value && '' === $url ) {
		return new WP_Error( 'url', __( 'Saisis une URL HTTP ou HTTPS valide.', 'lfg-editorial-tools' ) );
	}
	if ( '' === $url ) {
		delete_option( 'lfg_editorial_roadmap_url' );
	} else {
		update_option( 'lfg_editorial_roadmap_url', $url, false );
	}
	return (string) get_option( 'lfg_editorial_roadmap_url', '' ) === $url
		? true
		: new WP_Error( 'storage', __( 'Impossible d’enregistrer le lien.', 'lfg-editorial-tools' ) );
}

function lfg_editorial_render_roadmap_setting(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$saved = lfg_editorial_request_string( $_GET, 'roadmap_saved' );
	?>
	<h2><?php esc_html_e( 'Lien de la roadmap', 'lfg-editorial-tools' ); ?></h2>
	<?php if ( in_array( $saved, array( 'saved', 'removed' ), true ) ) : ?>
		<div class="notice notice-success inline"><p><?php echo esc_html( 'removed' === $saved ? __( 'Lien retiré.', 'lfg-editorial-tools' ) : __( 'Lien de la roadmap enregistré.', 'lfg-editorial-tools' ) ); ?></p></div>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="lfg_editorial_roadmap">
		<?php wp_nonce_field( 'lfg_editorial_roadmap' ); ?>
		<label for="lfg-editorial-roadmap-url" class="screen-reader-text"><?php esc_html_e( 'Lien de la roadmap', 'lfg-editorial-tools' ); ?></label>
		<input id="lfg-editorial-roadmap-url" class="regular-text" name="roadmap_url" type="url" placeholder="https://github.com/.../ROADMAP.md" value="<?php echo esc_attr( get_option( 'lfg_editorial_roadmap_url', '' ) ); ?>" aria-describedby="lfg-editorial-roadmap-hint">
		<p id="lfg-editorial-roadmap-hint" class="description"><?php esc_html_e( 'Lien visible dans le widget. Un dépôt privé ne s’ouvrira que pour un compte autorisé.', 'lfg-editorial-tools' ); ?></p>
		<?php submit_button( __( 'Enregistrer le lien', 'lfg-editorial-tools' ) ); ?>
	</form>
	<?php
}

add_action( 'admin_post_lfg_editorial_roadmap', static function (): void {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Action réservée aux administrateurs.', 'lfg-editorial-tools' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'lfg_editorial_roadmap' );
	$value = lfg_editorial_request_string( $_POST, 'roadmap_url' );
	$result = lfg_editorial_set_roadmap_url( $value );
	if ( is_wp_error( $result ) ) {
		wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 400, 'back_link' => true ) );
	}
	wp_safe_redirect( lfg_editorial_page_url( array( 'roadmap_saved' => '' === trim( $value ) ? 'removed' : 'saved' ) ) );
	exit;
} );

function lfg_editorial_task_states(): array {
	return array(
		'todo'        => __( 'À faire', 'lfg-editorial-tools' ),
		'in-progress' => __( 'En cours', 'lfg-editorial-tools' ),
		'review'      => __( 'À valider', 'lfg-editorial-tools' ),
		// Chantier arrêté pour l'instant, sans être abandonné : on le reprendra plus tard.
		'paused'      => __( 'En pause', 'lfg-editorial-tools' ),
		'done'        => __( 'Terminé', 'lfg-editorial-tools' ),
	);
}

add_action(
	'init',
	static function (): void {
		register_post_type(
			'lfg_site_task',
			array(
				'labels' => array(
					'name'          => __( 'Chantiers du site', 'lfg-editorial-tools' ),
					'singular_name' => __( 'Chantier du site', 'lfg-editorial-tools' ),
					'add_new_item'  => __( 'Ajouter un chantier', 'lfg-editorial-tools' ),
					'edit_item'     => __( 'Modifier le chantier', 'lfg-editorial-tools' ),
				),
				'public'              => false,
				'show_ui'             => true,
				'show_in_menu'        => 'lfg-editorial-tools',
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_in_rest'        => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title' ),
				'map_meta_cap'        => true,
				'capabilities'        => array_fill_keys(
					array( 'create_posts', 'edit_posts', 'edit_others_posts', 'edit_published_posts', 'edit_private_posts', 'read_private_posts', 'publish_posts' ),
					'edit_others_posts'
				) + array_fill_keys( array( 'delete_posts', 'delete_others_posts', 'delete_published_posts', 'delete_private_posts' ), 'manage_options' ),
			)
		);
	}
);

/**
 * Repère stable d'un chantier dans la roadmap (par exemple « editorial-tools-api ») : l'agent s'en sert pour
 * retrouver et mettre à jour le chantier qu'il a créé, sans doublon.
 */
function lfg_editorial_task_ref( string $value ): string {
	return substr( sanitize_title( $value ), 0, 80 );
}

function lfg_editorial_task_by_ref( string $ref ): int {
	if ( '' === $ref ) {
		return 0;
	}
	$ids = get_posts(
		array(
			'post_type'      => 'lfg_site_task',
			'post_status'    => array( 'publish', 'private', 'draft', 'pending' ),
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => '_lfg_editorial_task_ref', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'     => $ref, // phpcs:ignore WordPress.DB.SlowDBQuery
			'no_found_rows'  => true,
		)
	);
	return $ids ? (int) $ids[0] : 0;
}

/**
 * Met à jour un chantier : seuls les champs fournis changent (state, owner, source, note, ref).
 * Partagé par la fiche du chantier et l'API. Les droits sont vérifiés par l'appelant.
 */
function lfg_editorial_save_task( int $post_id, array $fields ): array|WP_Error {
	$record = lfg_editorial_task( $post_id );
	if ( array_key_exists( 'state', $fields ) ) {
		if ( ! isset( lfg_editorial_task_states()[ (string) $fields['state'] ] ) ) {
			return new WP_Error( 'invalid_state', __( 'État de chantier inconnu.', 'lfg-editorial-tools' ) );
		}
		$record['state'] = (string) $fields['state'];
	}
	if ( array_key_exists( 'owner', $fields ) ) {
		$record['owner'] = wp_html_excerpt( sanitize_text_field( (string) $fields['owner'] ), 120 );
	}
	if ( array_key_exists( 'source', $fields ) ) {
		$input = trim( (string) $fields['source'] );
		$source = lfg_editorial_task_source( $input );
		if ( '' !== $input && '' === $source ) {
			return new WP_Error( 'invalid_source', __( 'Source refusée : une URL HTTP(S) ou un chemin relatif dans le dépôt (sans « .. » ni chemin local).', 'lfg-editorial-tools' ) );
		}
		$record['source'] = $source;
	}
	if ( array_key_exists( 'note', $fields ) ) {
		$record['note'] = wp_html_excerpt( sanitize_textarea_field( (string) $fields['note'] ), 500 );
	}
	if ( array_key_exists( 'ref', $fields ) ) {
		$ref = lfg_editorial_task_ref( (string) $fields['ref'] );
		$other = lfg_editorial_task_by_ref( $ref );
		if ( $other && $other !== $post_id ) {
			return new WP_Error( 'ref_taken', __( 'Ce repère est déjà utilisé par un autre chantier.', 'lfg-editorial-tools' ), array( 'id' => $other ) );
		}
		$record['ref'] = $ref;
		if ( '' === $ref ) {
			delete_post_meta( $post_id, '_lfg_editorial_task_ref' );
		} else {
			update_post_meta( $post_id, '_lfg_editorial_task_ref', $ref );
		}
	}
	$record['actor'] = get_current_user_id();
	$record['time'] = time();
	if ( ! lfg_editorial_store_meta( $post_id, '_lfg_editorial_task', $record ) ) {
		return new WP_Error( 'storage', __( 'Impossible d’enregistrer le chantier.', 'lfg-editorial-tools' ) );
	}
	return $record;
}

function lfg_editorial_task( int $post_id ): array {
	$record = get_post_meta( $post_id, '_lfg_editorial_task', true );
	$record = ( is_array( $record ) ? $record : array() ) + array(
		'state' => 'todo', 'owner' => '', 'source' => '', 'note' => '', 'ref' => '', 'actor' => 0, 'time' => 0,
	);
	if ( ! isset( lfg_editorial_task_states()[ $record['state'] ] ) ) {
		$record['state'] = 'todo';
	}
	return $record;
}

add_action(
	'add_meta_boxes_lfg_site_task',
	static function (): void {
		add_meta_box( 'lfg-editorial-task', __( 'Suivi du chantier', 'lfg-editorial-tools' ), 'lfg_editorial_render_task_box', 'lfg_site_task', 'normal' );
	}
);

function lfg_editorial_render_task_box( WP_Post $post ): void {
	$task = lfg_editorial_task( $post->ID );
	wp_nonce_field( 'lfg_editorial_task_' . $post->ID, 'lfg_editorial_task_nonce' );
	?>
	<p><label for="lfg-task-state"><?php esc_html_e( 'État', 'lfg-editorial-tools' ); ?></label>
		<select id="lfg-task-state" name="lfg_task_state">
			<?php foreach ( lfg_editorial_task_states() as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $task['state'], $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
	</p>
	<p><label for="lfg-task-owner"><?php esc_html_e( 'Responsable', 'lfg-editorial-tools' ); ?></label><br>
		<input id="lfg-task-owner" class="regular-text" type="text" name="lfg_task_owner" value="<?php echo esc_attr( $task['owner'] ); ?>" maxlength="120">
	</p>
	<p><label for="lfg-task-source"><?php esc_html_e( 'Brief, issue ou chemin dans le dépôt', 'lfg-editorial-tools' ); ?></label><br>
		<input id="lfg-task-source" class="regular-text" type="text" name="lfg_task_source" value="<?php echo esc_attr( $task['source'] ); ?>" placeholder="https://… ou work/2026-11-24-brief.md" aria-describedby="lfg-task-source-hint">
	</p>
	<p id="lfg-task-source-hint" class="description"><?php esc_html_e( 'Une URL HTTPS s’ouvre. Un chemin relatif s’affiche en texte. Les chemins locaux (file://, C:\\) sont refusés.', 'lfg-editorial-tools' ); ?></p>
	<p><label for="lfg-task-note"><?php esc_html_e( 'Note d’avancement', 'lfg-editorial-tools' ); ?></label></p>
	<textarea id="lfg-task-note" class="large-text" name="lfg_task_note" rows="3" maxlength="500"><?php echo esc_textarea( $task['note'] ); ?></textarea>
	<?php lfg_editorial_task_update_label( $task ); ?>
	<?php
}

function lfg_editorial_task_update_label( array $task ): void {
	if ( ! $task['actor'] || ! $task['time'] ) {
		return;
	}
	/* translators: 1: WordPress account, 2: Date of last update. */
	$label = sprintf( __( 'Mis à jour par %1$s le %2$s.', 'lfg-editorial-tools' ), lfg_editorial_account_label( $task['actor'] ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $task['time'] ) );
	echo '<p class="description">' . esc_html( $label ) . '</p>';
}

add_action(
	'save_post_lfg_site_task',
	static function ( int $post_id ): void {
		$nonce = lfg_editorial_request_string( $_POST, 'lfg_editorial_task_nonce' );
		if ( ! wp_verify_nonce( $nonce, 'lfg_editorial_task_' . $post_id ) || wp_is_post_autosave( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$state = lfg_editorial_request_string( $_POST, 'lfg_task_state' );
		if ( ! isset( lfg_editorial_task_states()[ $state ] ) ) {
			return;
		}
		$input = lfg_editorial_request_string( $_POST, 'lfg_task_source' );
		$fields = array(
			'state' => $state,
			'owner' => lfg_editorial_request_string( $_POST, 'lfg_task_owner' ),
			'note'  => lfg_editorial_request_string( $_POST, 'lfg_task_note' ),
		);
		// Une source refusée est ignorée dans la fiche (avec un avertissement), sans bloquer le reste.
		$source_ok = '' === trim( $input ) || '' !== lfg_editorial_task_source( $input );
		if ( $source_ok ) {
			$fields['source'] = $input;
		}
		$record = lfg_editorial_save_task( $post_id, $fields );
		if ( ! is_wp_error( $record ) && '' !== trim( $input ) ) {
			add_filter( 'redirect_post_location', static fn( string $url ): string => add_query_arg( 'lfg_task_source_notice', $source_ok ? 'saved' : 'ignored', $url ) );
		}
	}
);

add_action( 'admin_notices', static function (): void {
	if ( 'lfg_site_task' !== get_current_screen()?->id ) {
		return;
	}
	$notice = lfg_editorial_request_string( $_GET, 'lfg_task_source_notice' );
	if ( 'saved' === $notice ) {
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Lien ou chemin enregistré.', 'lfg-editorial-tools' ) . '</p></div>';
	} elseif ( 'ignored' === $notice ) {
		echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'Valeur ignorée : utilise une URL HTTPS ou un chemin relatif.', 'lfg-editorial-tools' ) . '</p></div>';
	}
} );

add_filter(
	'manage_lfg_site_task_posts_columns',
	static function ( array $columns ): array {
		$columns['lfg_task_state'] = __( 'État du chantier', 'lfg-editorial-tools' );
		$columns['lfg_task_owner'] = __( 'Responsable', 'lfg-editorial-tools' );
		return $columns;
	}
);

add_action(
	'manage_lfg_site_task_posts_custom_column',
	static function ( string $column, int $post_id ): void {
		$task = lfg_editorial_task( $post_id );
		if ( 'lfg_task_state' === $column ) {
			echo esc_html( lfg_editorial_task_states()[ $task['state'] ] );
		} elseif ( 'lfg_task_owner' === $column ) {
			echo esc_html( $task['owner'] ?: '—' );
		}
	},
	10,
	2
);

/**
 * Compteurs du widget. Validé compte toutes les fiches validées ; $week reçoit celles des sept derniers jours.
 */
function lfg_editorial_dashboard_counts( ?int &$week = null ): array {
	$counts = array( 'queued' => 0, 'review' => 0, 'incomplete' => 0, 'approved' => 0, 'as_is' => 0 );
	$cutoff = time() - 7 * DAY_IN_SECONDS;
	$week = 0;
	$posts = get_posts(
		array(
			'post_type'      => 'post',
			'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private' ),
			'posts_per_page' => -1,
			'meta_key'       => '_lfg_editorial_state',
		)
	);
	foreach ( $posts as $post ) {
		$record = lfg_editorial_record( $post->ID );
		$state = $record['state'];
		if ( isset( $counts[ $state ] ) && lfg_editorial_can_track( $post ) ) {
			++$counts[ $state ];
			if ( 'approved' === $state && $record['time'] >= $cutoff ) {
				++$week;
			}
		}
	}
	$counts['unprocessed'] = lfg_editorial_count_unprocessed();
	return $counts;
}

/**
 * Fiches publiées sans état, avec la même condition que le filtre « Non traité » de la liste.
 */
function lfg_editorial_count_unprocessed(): int {
	$ids = get_posts(
		array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_query'     => array( array( 'key' => '_lfg_editorial_state', 'compare' => 'NOT EXISTS' ) ),
		)
	);
	return count( array_filter( $ids, static fn( int $id ): bool => current_user_can( 'edit_post', $id ) ) );
}

function lfg_editorial_dashboard_count_url( string $state ): string {
	$args = array( 'lfg_editorial_state' => $state );
	if ( 'unprocessed' === $state ) {
		$args['post_status'] = 'publish';
	}
	return add_query_arg( $args, admin_url( 'edit.php' ) );
}

function lfg_editorial_task_filter_values(): array {
	$state = lfg_editorial_request_string( $_GET, 'lfg_task_state' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Filtre de lecture.
	$owner = lfg_editorial_request_string( $_GET, 'lfg_task_owner' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Filtre de lecture.
	return array( isset( lfg_editorial_task_states()[ $state ] ) ? $state : '', $owner );
}

function lfg_editorial_task_filter_rows(): array {
	static $tasks;
	if ( null === $tasks ) {
		$trash = 'trash' === lfg_editorial_request_string( $_GET, 'post_status' );
		$posts = get_posts(
			array(
				'post_type'      => 'lfg_site_task',
				'post_status'    => $trash ? 'trash' : array_diff( get_post_stati(), array( 'trash', 'inherit', 'auto-draft' ) ),
				'posts_per_page' => -1,
			)
		);
		$tasks = array();
		foreach ( $posts as $post ) {
			$tasks[ $post->ID ] = lfg_editorial_task( $post->ID );
		}
	}
	return $tasks;
}

add_action(
	'restrict_manage_posts',
	static function ( string $post_type, string $which ): void {
		if ( 'lfg_site_task' !== $post_type || 'top' !== $which ) {
			return;
		}
		[ $state, $owner ] = lfg_editorial_task_filter_values();
		$owners = array_unique( array_column( lfg_editorial_task_filter_rows(), 'owner' ) );
		natcasesort( $owners );
		?>
		<label class="screen-reader-text" for="lfg-task-filter-state"><?php esc_html_e( 'Filtrer par état du chantier', 'lfg-editorial-tools' ); ?></label>
		<select id="lfg-task-filter-state" name="lfg_task_state">
			<option value=""><?php esc_html_e( 'Tous les états', 'lfg-editorial-tools' ); ?></option>
			<?php foreach ( lfg_editorial_task_states() as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $state, $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<label class="screen-reader-text" for="lfg-task-filter-owner"><?php esc_html_e( 'Filtrer par responsable', 'lfg-editorial-tools' ); ?></label>
		<select id="lfg-task-filter-owner" name="lfg_task_owner">
			<option value=""><?php esc_html_e( 'Tous les responsables', 'lfg-editorial-tools' ); ?></option>
			<option value="unassigned" <?php selected( $owner, 'unassigned' ); ?>><?php esc_html_e( 'Sans responsable', 'lfg-editorial-tools' ); ?></option>
			<?php foreach ( $owners as $name ) : ?>
				<?php if ( '' === $name ) { continue; } ?>
				<option value="<?php echo esc_attr( 'owner:' . $name ); ?>" <?php selected( $owner, 'owner:' . $name ); ?>><?php echo esc_html( $name ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	},
	10,
	2
);

function lfg_editorial_filter_tasks( WP_Query $query ): void {
	if ( ! $query->is_main_query() || 'lfg_site_task' !== $query->get( 'post_type' ) ) {
		return;
	}
	[ $state, $owner ] = lfg_editorial_task_filter_values();
	if ( '' === $state && '' === $owner ) {
		return;
	}
	$matches = array_filter(
		lfg_editorial_task_filter_rows(),
		static fn( array $task ): bool =>
			( '' === $state || $state === $task['state'] ) &&
			( '' === $owner || $owner === ( '' === $task['owner'] ? 'unassigned' : 'owner:' . $task['owner'] ) )
	);
	$ids = array_keys( $matches );
	if ( $query->get( 'post__in' ) ) {
		$ids = array_values( array_intersect( $ids, (array) $query->get( 'post__in' ) ) );
	}
	$query->set( 'post__in', $ids ?: array( 0 ) );
}

add_action(
	'load-edit.php',
	static function (): void {
		add_action( 'pre_get_posts', 'lfg_editorial_filter_tasks' );
	}
);

function lfg_editorial_render_task_list( array $tasks, int $limit ): void {
	?>
	<ul class="lfg-editorial-task-list">
		<?php foreach ( array_slice( $tasks, 0, $limit ) as [$post, $task] ) : ?>
			<li>
				<?php $edit_url = current_user_can( 'edit_post', $post->ID ) ? get_edit_post_link( $post->ID ) : ''; ?>
				<strong class="lfg-editorial-task-title">
					<?php if ( $edit_url ) : ?>
						<a href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( get_the_title( $post ) ); ?></a>
					<?php else : ?>
						<?php echo esc_html( get_the_title( $post ) ); ?>
					<?php endif; ?>
				</strong>
				<?php if ( $task['note'] ) : ?><p class="lfg-editorial-task-note"><?php echo esc_html( $task['note'] ); ?></p><?php endif; ?>
				<?php if ( $task['owner'] || $task['source'] ) : ?>
					<div class="lfg-editorial-task-meta">
						<?php if ( $task['owner'] ) : ?>
							<span class="lfg-editorial-task-owner"><span class="dashicons dashicons-admin-users" aria-hidden="true"></span><?php echo esc_html( $task['owner'] ); ?></span>
						<?php endif; ?>
						<?php if ( $source_url = lfg_editorial_http_url( $task['source'] ) ) : ?>
							<a class="lfg-editorial-task-source" href="<?php echo esc_url( $source_url, array( 'http', 'https' ) ); ?>"><span class="dashicons dashicons-admin-links" aria-hidden="true"></span><?php esc_html_e( 'Source', 'lfg-editorial-tools' ); ?></a>
						<?php elseif ( $task['source'] ) : ?>
							<code class="lfg-editorial-task-source"><?php echo esc_html( $task['source'] ); ?></code>
						<?php endif; ?>
					</div>
				<?php endif; ?>
				<?php lfg_editorial_task_update_label( $task ); ?>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php
}

function lfg_editorial_render_task_group( string $state, string $label, array $tasks, int $limit ): void {
	$count = count( $tasks );
	?>
	<section class="lfg-editorial-task-group lfg-editorial-task-<?php echo esc_attr( $state ); ?>">
		<h4 class="lfg-editorial-task-heading">
			<span><?php echo esc_html( $label ); ?></span>
			<span class="lfg-editorial-task-count"><?php echo esc_html( number_format_i18n( $count ) ); ?></span>
		</h4>
		<?php lfg_editorial_render_task_list( $tasks, $limit ); ?>
		<?php if ( $count > $limit ) : ?>
			<p class="lfg-editorial-task-more">
				<?php /* translators: %s: Number of site tasks not shown in the widget. */ ?>
				<?php echo esc_html( sprintf( _n( 'Et %s autre chantier', 'Et %s autres chantiers', $count - $limit, 'lfg-editorial-tools' ), number_format_i18n( $count - $limit ) ) ); ?>
			</p>
		<?php endif; ?>
	</section>
	<?php
}

/**
 * Compteurs par état (widget et vue d'ensemble).
 */
function lfg_editorial_render_counts(): void {
	$approved_week = 0;
	$counts = lfg_editorial_dashboard_counts( $approved_week );
	?>
	<ul class="lfg-editorial-counts">
		<?php foreach ( $counts as $state => $count ) : ?>
			<li><a class="lfg-editorial-state-<?php echo esc_attr( $state ); ?><?php echo $count ? '' : ' is-empty'; ?>" href="<?php echo esc_url( lfg_editorial_dashboard_count_url( $state ) ); ?>">
				<strong><?php echo esc_html( number_format_i18n( $count ) ); ?></strong>
				<span><?php echo esc_html( match ( $state ) {
					'unprocessed' => __( 'Non traité (publiés)', 'lfg-editorial-tools' ),
					default       => lfg_editorial_states()[ $state ],
				} ); ?></span>
				<?php if ( 'approved' === $state && $approved_week ) : ?>
					<?php /* translators: %s: number of posts validated during the last seven days. */ ?>
					<small class="lfg-editorial-count-week"><?php echo esc_html( sprintf( __( 'dont %s cette semaine', 'lfg-editorial-tools' ), number_format_i18n( $approved_week ) ) ); ?></small>
				<?php endif; ?>
			</a></li>
		<?php endforeach; ?>
	</ul>
	<?php
}

/**
 * Qui valide : administrateurs, et la délégation générale s'il y en a une.
 */
function lfg_editorial_render_rights(): void {
	?>
	<p class="lfg-editorial-rights">
		<span class="dashicons dashicons-shield" aria-hidden="true"></span>
		<span>
			<?php esc_html_e( 'Validation : administrateurs', 'lfg-editorial-tools' ); ?>
			<?php if ( $global = lfg_editorial_global_delegate() ) : ?>
				<?php /* translators: %s: delegated account. */ ?>
				<?php echo esc_html( ' · ' . sprintf( __( 'Délégation générale : %s', 'lfg-editorial-tools' ), lfg_editorial_account_label( $global ) ) ); ?>
			<?php endif; ?>
			<br><?php esc_html_e( 'Délégations par fiche ou par lot depuis Articles.', 'lfg-editorial-tools' ); ?>
		</span>
	</p>
	<?php
}

/**
 * Chantiers du site, groupés par état, avec les liens de gestion.
 */
function lfg_editorial_render_tasks( int $limit = 3 ): void {
	$posts = get_posts(
		array(
			'post_type'      => 'lfg_site_task',
			'post_status'    => array( 'publish', 'private', 'draft', 'pending' ),
			'posts_per_page' => -1,
			'orderby'        => 'modified',
			'meta_key'       => '_lfg_editorial_task',
		)
	);
	$groups = array();
	foreach ( $posts as $post ) {
		$task = lfg_editorial_task( $post->ID );
		$groups[ $task['state'] ][] = array( $post, $task );
	}
	$completed = $groups['done'] ?? array();
	unset( $groups['done'] );
	$can_manage = current_user_can( 'edit_others_posts' );
	$roadmap_url = lfg_editorial_http_url( (string) get_option( 'lfg_editorial_roadmap_url', '' ) );
	?>
	<?php foreach ( lfg_editorial_task_states() as $state => $label ) : ?>
		<?php if ( empty( $groups[ $state ] ) ) { continue; } ?>
		<?php lfg_editorial_render_task_group( $state, $label, $groups[ $state ], $limit ); ?>
	<?php endforeach; ?>
	<?php if ( ! $groups ) : ?><p class="lfg-editorial-empty"><?php esc_html_e( 'Aucun chantier ouvert.', 'lfg-editorial-tools' ); ?></p><?php endif; ?>
	<?php if ( $completed ) : ?>
		<details class="lfg-editorial-completed lfg-editorial-task-done">
			<summary><?php esc_html_e( 'Derniers chantiers terminés', 'lfg-editorial-tools' ); ?></summary>
			<?php lfg_editorial_render_task_list( $completed, 2 ); ?>
		</details>
	<?php endif; ?>
	<?php if ( $can_manage || $roadmap_url ) : ?>
		<div class="lfg-editorial-dashboard-links">
			<?php if ( $can_manage ) : ?>
				<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=lfg_site_task' ) ); ?>"><?php esc_html_e( 'Gérer les chantiers', 'lfg-editorial-tools' ); ?></a>
			<?php endif; ?>
			<?php if ( $roadmap_url ) : ?>
				<a class="button" href="<?php echo esc_url( $roadmap_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Roadmap du site', 'lfg-editorial-tools' ); ?><span class="dashicons dashicons-external" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e( '(nouvel onglet)', 'lfg-editorial-tools' ); ?></span></a>
			<?php endif; ?>
		</div>
	<?php endif; ?>
	<?php
}

/**
 * Widget du tableau de bord : compteurs, droits de validation, chantiers.
 */
function lfg_editorial_render_dashboard(): void {
	if ( ! current_user_can( 'edit_posts' ) ) {
		return;
	}
	?>
	<div class="lfg-editorial-dashboard">
		<h3 class="lfg-editorial-section"><span class="dashicons dashicons-edit-page" aria-hidden="true"></span><?php esc_html_e( 'Suivi des articles', 'lfg-editorial-tools' ); ?></h3>
		<?php lfg_editorial_render_counts(); ?>
		<?php lfg_editorial_render_rights(); ?>
		<h3 class="lfg-editorial-section"><span class="dashicons dashicons-hammer" aria-hidden="true"></span><?php esc_html_e( 'Chantiers du site', 'lfg-editorial-tools' ); ?></h3>
		<?php lfg_editorial_render_tasks(); ?>
	</div>
	<?php
}

add_action(
	'wp_dashboard_setup',
	static function (): void {
		if ( current_user_can( 'edit_posts' ) ) {
			wp_add_dashboard_widget( 'lfg-editorial-roadmap', __( 'LFG - Editorial Tools', 'lfg-editorial-tools' ), 'lfg_editorial_render_dashboard' );
		}
	}
);
