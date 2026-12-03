<?php
/**
 * API des agents : le suivi éditorial sans passer par les pages d'administration.
 *
 * Spec : docs/api.md. Routes sous /wp-json/lfg-editorial/v1/ :
 * - GET  site                consigne générale, états, mémo, droits du compte ;
 * - GET  queue               file de travail, dans l'ordre où prendre les fiches ;
 * - GET  posts               fiches filtrées (état, consigne à lire, identifiants, recherche) ;
 * - GET  posts/{id}          fiche complète : consignes, Retour et journal, mémo, états permis ;
 * - POST posts/{id}          écrire le Retour et changer l'état ;
 * - POST posts/{id}/memo     cocher ou décocher le mémo de passage ;
 * - POST posts/{id}/lock     prendre ou lever le verrou « en cours par » ;
 * - GET  activity            bilan de passe : ce qui a changé depuis une date ;
 * - POST site/brief          envoyer la consigne générale (administrateur et agent ; l'ancienne version est gardée) ;
 * - POST site/memo           écrire la liste du mémo (administrateur et agent) ;
 * - POST posts/{id}/duplicate copier la fiche dans un nouveau brouillon ;
 * - GET  tasks               chantiers du site (filtres state, ref) ;
 * - POST tasks               créer un chantier, ou le mettre à jour s'il a déjà ce « ref » ;
 * - POST tasks/{id}          modifier un chantier ;
 * - DELETE tasks/{id}        mettre un chantier à la corbeille (administrateur).
 *
 * Droits : ceux de la fiche de suivi. Tout compte qui modifie les articles s'en sert, avec un mot de passe
 * d'application ; chaque écriture passe par les mêmes règles que l'interface (Validé reste réservé).
 */

defined( 'ABSPATH' ) || exit;

const LFG_EDITORIAL_API_NAMESPACE = 'lfg-editorial/v1';

add_action(
	'rest_api_init',
	static function (): void {
		$can_edit = static fn(): bool => current_user_can( 'edit_posts' );
		$can_track = static function ( WP_REST_Request $request ): bool|WP_Error {
			$post = get_post( (int) $request['id'] );
			if ( ! $post || 'post' !== $post->post_type ) {
				return lfg_editorial_api_error( 'not_found', __( 'Fiche introuvable.', 'lfg-editorial-tools' ), 404 );
			}
			return lfg_editorial_can_track( $post ) ? true : lfg_editorial_api_error( 'forbidden', __( 'Ce compte ne peut pas suivre cette fiche.', 'lfg-editorial-tools' ), 403 );
		};
		$id_arg = array( 'id' => array( 'type' => 'integer', 'required' => true ) );

		register_rest_route( LFG_EDITORIAL_API_NAMESPACE, '/site', array( 'methods' => 'GET', 'callback' => 'lfg_editorial_api_site', 'permission_callback' => $can_edit ) );
		register_rest_route(
			LFG_EDITORIAL_API_NAMESPACE,
			'/queue',
			array(
				'methods'             => 'GET',
				'callback'            => 'lfg_editorial_api_queue',
				'permission_callback' => $can_edit,
				'args'                => lfg_editorial_api_paging_args() + array( 'status' => array( 'type' => 'string' ) ),
			)
		);
		register_rest_route(
			LFG_EDITORIAL_API_NAMESPACE,
			'/posts',
			array(
				'methods'             => 'GET',
				'callback'            => 'lfg_editorial_api_posts',
				'permission_callback' => $can_edit,
				'args'                => lfg_editorial_api_paging_args() + array(
					'state'  => array( 'type' => 'string', 'enum' => array_keys( lfg_editorial_states() ) ),
					'brief'  => array( 'type' => 'string', 'enum' => array( 'pending' ) ),
					'ids'    => array( 'type' => 'string' ),
					'search' => array( 'type' => 'string' ),
					'status' => array( 'type' => 'string' ),
				),
			)
		);
		register_rest_route(
			LFG_EDITORIAL_API_NAMESPACE,
			'/posts/(?P<id>\d+)',
			array(
				array( 'methods' => 'GET', 'callback' => 'lfg_editorial_api_post', 'permission_callback' => $can_track, 'args' => $id_arg ),
				array(
					'methods'             => 'POST',
					'callback'            => 'lfg_editorial_api_save',
					'permission_callback' => $can_track,
					'args'                => $id_arg + array(
						'revision'   => array( 'type' => 'string', 'required' => true ),
						'state'      => array( 'type' => 'string' ),
						'retour'     => array( 'type' => 'string' ),
						'brief_seen' => array( 'type' => 'string' ),
					),
				),
			)
		);
		register_rest_route(
			LFG_EDITORIAL_API_NAMESPACE,
			'/posts/(?P<id>\d+)/memo',
			array(
				'methods'             => 'POST',
				'callback'            => 'lfg_editorial_api_memo',
				'permission_callback' => $can_track,
				'args'                => $id_arg + array(
					'checks' => array( 'type' => 'object' ),
					'reset'  => array( 'type' => 'boolean', 'default' => false ),
				),
			)
		);
		register_rest_route(
			LFG_EDITORIAL_API_NAMESPACE,
			'/posts/(?P<id>\d+)/lock',
			array(
				'methods'             => 'POST',
				'callback'            => 'lfg_editorial_api_lock_route',
				'permission_callback' => $can_track,
				'args'                => $id_arg + array( 'release' => array( 'type' => 'boolean', 'default' => false ) ),
			)
		);
		register_rest_route(
			LFG_EDITORIAL_API_NAMESPACE,
			'/site/brief',
			array(
				'methods'             => 'POST',
				'callback'            => 'lfg_editorial_api_site_brief',
				'permission_callback' => static fn(): bool => lfg_editorial_can_send_site_brief(),
				'args'                => array( 'text' => array( 'type' => 'string', 'required' => true ) ),
			)
		);
		register_rest_route(
			LFG_EDITORIAL_API_NAMESPACE,
			'/site/memo',
			array(
				'methods'             => 'POST',
				'callback'            => 'lfg_editorial_api_site_memo',
				'permission_callback' => static fn(): bool => lfg_editorial_can_edit_memo_list(),
				'args'                => array( 'items' => array( 'type' => 'array', 'required' => true ) ),
			)
		);
		register_rest_route(
			LFG_EDITORIAL_API_NAMESPACE,
			'/posts/(?P<id>\d+)/duplicate',
			array(
				'methods'             => 'POST',
				'callback'            => 'lfg_editorial_api_duplicate',
				'permission_callback' => static function ( WP_REST_Request $request ): bool|WP_Error {
					$post = get_post( (int) $request['id'] );
					if ( ! $post ) {
						return lfg_editorial_api_error( 'not_found', __( 'Fiche introuvable.', 'lfg-editorial-tools' ), 404 );
					}
					return lfg_editorial_can_duplicate( $post ) ? true : lfg_editorial_api_error( 'forbidden', __( 'Ce compte ne peut pas dupliquer ce contenu.', 'lfg-editorial-tools' ), 403 );
				},
				'args'                => $id_arg,
			)
		);
		$task_fields = array(
			'title'  => array( 'type' => 'string' ),
			'state'  => array( 'type' => 'string', 'enum' => array_keys( lfg_editorial_task_states() ) ),
			'owner'  => array( 'type' => 'string' ),
			'source' => array( 'type' => 'string' ),
			'note'   => array( 'type' => 'string' ),
			'ref'    => array( 'type' => 'string' ),
		);
		$can_manage_tasks = static fn(): bool => current_user_can( 'edit_others_posts' );
		$task_exists = static function ( WP_REST_Request $request ) use ( $can_manage_tasks ): bool|WP_Error {
			$post = get_post( (int) $request['id'] );
			if ( ! $post || 'lfg_site_task' !== $post->post_type || 'trash' === $post->post_status ) {
				return lfg_editorial_api_error( 'not_found', __( 'Chantier introuvable.', 'lfg-editorial-tools' ), 404 );
			}
			return $can_manage_tasks();
		};
		register_rest_route(
			LFG_EDITORIAL_API_NAMESPACE,
			'/tasks',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => 'lfg_editorial_api_tasks',
					'permission_callback' => $can_edit,
					'args'                => array(
						'state' => array( 'type' => 'string' ),
						'ref'   => array( 'type' => 'string' ),
					),
				),
				array(
					'methods'             => 'POST',
					'callback'            => 'lfg_editorial_api_task_create',
					'permission_callback' => $can_manage_tasks,
					'args'                => $task_fields,
				),
			)
		);
		register_rest_route(
			LFG_EDITORIAL_API_NAMESPACE,
			'/tasks/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => 'lfg_editorial_api_task_update',
					'permission_callback' => $task_exists,
					'args'                => $id_arg + $task_fields,
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => 'lfg_editorial_api_task_delete',
					'permission_callback' => static fn( WP_REST_Request $request ): bool => current_user_can( 'delete_post', (int) $request['id'] ),
					'args'                => $id_arg,
				),
			)
		);
		register_rest_route(
			LFG_EDITORIAL_API_NAMESPACE,
			'/activity',
			array(
				'methods'             => 'GET',
				'callback'            => 'lfg_editorial_api_activity',
				'permission_callback' => $can_edit,
				'args'                => array( 'since' => array( 'type' => 'string' ) ),
			)
		);
	}
);

function lfg_editorial_api_error( string $code, string $message, int $status = 400, array $data = array() ): WP_Error {
	return new WP_Error( 'lfg_editorial_' . $code, $message, array( 'status' => $status ) + $data );
}

function lfg_editorial_api_paging_args(): array {
	return array(
		'page'     => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ),
		'per_page' => array( 'type' => 'integer', 'default' => 20, 'minimum' => 1, 'maximum' => 100 ),
	);
}

/**
 * Statuts WordPress demandés (« publish », « draft »…, séparés par des virgules), ou erreur. Vide : tous les statuts de la liste des articles.
 */
function lfg_editorial_api_statuses( WP_REST_Request $request ): array|WP_Error {
	$allowed = get_post_stati( array( 'show_in_admin_all_list' => true ) );
	$wanted = array_values( array_unique( array_filter( array_map( 'trim', explode( ',', (string) $request['status'] ) ) ) ) );
	$unknown = array_values( array_diff( $wanted, $allowed ) );
	if ( $unknown ) {
		return lfg_editorial_api_error( 'invalid_status', __( 'Statut inconnu.', 'lfg-editorial-tools' ), 400, array( 'unknown' => $unknown, 'statuses' => array_values( $allowed ) ) );
	}
	return $wanted;
}

/**
 * Verrou « en cours par » tel que l'API le montre, ou null.
 */
function lfg_editorial_api_lock( int $post_id ): ?array {
	$lock = lfg_editorial_lock( $post_id );
	if ( ! $lock ) {
		return null;
	}
	return array(
		'by'      => lfg_editorial_api_account( $lock['user'] ),
		'mine'    => get_current_user_id() === $lock['user'],
		'since'   => lfg_editorial_api_time( $lock['since'] ),
		'expires' => lfg_editorial_api_time( $lock['time'] + lfg_editorial_lock_ttl() ),
		'message' => lfg_editorial_lock_text( $lock ),
	);
}

function lfg_editorial_api_time( int $time ): ?string {
	return $time ? wp_date( DATE_ATOM, $time ) : null;
}

function lfg_editorial_api_account( int $user_id ): ?array {
	if ( ! $user_id ) {
		return null;
	}
	$user = get_userdata( $user_id );
	return array( 'id' => $user_id, 'name' => $user ? $user->display_name : '' );
}

/**
 * Version de la fiche que l'agent a lue : état, Retour et dernière consigne.
 * Une écriture avec une autre version est refusée (409) : quelqu'un a modifié la fiche entre-temps.
 */
function lfg_editorial_api_revision( int $post_id ): string {
	$latest = lfg_editorial_briefs( $post_id )[0]['id'] ?? '';
	$seq = (int) get_post_meta( $post_id, '_lfg_editorial_seq', true );
	return substr( hash( 'sha256', lfg_editorial_record( $post_id )['raw'] . '|' . (string) get_post_meta( $post_id, '_lfg_editorial_note', true ) . '|' . $latest . '|' . $seq ), 0, 20 );
}

function lfg_editorial_api_memo_data( int $post_id ): array {
	$checks = lfg_editorial_memo_checks( $post_id );
	[ $done, $total, $missing ] = lfg_editorial_memo_progress( $post_id );
	$items = array();
	foreach ( lfg_editorial_memo_active() as $item ) {
		$check = $checks[ $item['id'] ] ?? null;
		$items[] = array(
			'id'         => (string) $item['id'],
			'label'      => (string) $item['label'],
			'checked'    => null !== $check,
			'checked_by' => $check ? lfg_editorial_api_account( (int) ( $check['user'] ?? 0 ) ) : null,
			'checked_at' => $check ? lfg_editorial_api_time( (int) ( $check['time'] ?? 0 ) ) : null,
		);
	}
	return array( 'done' => $done, 'total' => $total, 'missing' => $missing, 'items' => $items );
}

/**
 * Fiche complète, telle que l'agent la lit avant d'écrire.
 */
function lfg_editorial_api_post_data( WP_Post $post ): array {
	$record = lfg_editorial_record( $post->ID );
	$by = get_post_meta( $post->ID, '_lfg_editorial_note_by', true );
	$pending = lfg_editorial_pending_brief( $post->ID );
	$baseline = get_post_meta( $post->ID, '_lfg_editorial_baseline', true );
	$now = lfg_editorial_snapshot( $post );
	return lfg_editorial_post_summary( $post ) + array(
		'revision'         => lfg_editorial_api_revision( $post->ID ),
		'available_states' => array_map( static fn( string $key, string $label ): array => array( 'key' => $key, 'label' => $label ), array_keys( lfg_editorial_available_states( $record, $post ) ), lfg_editorial_available_states( $record, $post ) ),
		'can_validate'     => isset( lfg_editorial_available_states( $record, $post )['approved'] ),
		'decision'         => $record['time'] ? array( 'state' => $record['state'], 'by' => lfg_editorial_api_account( $record['validator'] ?: $record['decider'] ), 'at' => lfg_editorial_api_time( $record['time'] ) ) : null,
		'pending_brief'    => $pending ? array( 'id' => (string) $pending['id'], 'time' => lfg_editorial_api_time( (int) $pending['time'] ) ) : null,
		'briefs'           => array_map(
			static fn( array $entry ): array => array(
				'id'     => (string) $entry['id'],
				'text'   => (string) $entry['text'],
				'author' => lfg_editorial_api_account( (int) ( $entry['user'] ?? 0 ) ),
				'time'   => lfg_editorial_api_time( (int) ( $entry['time'] ?? 0 ) ),
			),
			lfg_editorial_briefs( $post->ID )
		),
		'retour'           => array(
			'text'   => (string) get_post_meta( $post->ID, '_lfg_editorial_note', true ),
			'author' => is_array( $by ) ? lfg_editorial_api_account( (int) ( $by['user'] ?? 0 ) ) : null,
			'time'   => is_array( $by ) ? lfg_editorial_api_time( (int) ( $by['time'] ?? 0 ) ) : null,
		),
		'retour_history'   => array_map(
			static fn( array $entry ): array => array(
				'text'   => (string) $entry['text'],
				'author' => lfg_editorial_api_account( (int) ( $entry['user'] ?? 0 ) ),
				'time'   => lfg_editorial_api_time( (int) ( $entry['time'] ?? 0 ) ),
			),
			lfg_editorial_retour_history( $post->ID )
		),
		'memo'             => lfg_editorial_api_memo_data( $post->ID ),
		// Titre, catégories et étiquettes au début de la reprise (passage à À reprendre) et maintenant.
		'changes'          => is_array( $baseline ) && ! is_wp_error( $now ) ? array( 'since_queued' => $baseline, 'now' => $now ) : null,
	);
}

/**
 * Consigne générale et ses versions précédentes, telles que l'API les montre.
 */
function lfg_editorial_api_site_brief_data(): array {
	$brief = lfg_editorial_site_brief();
	$entry = static fn( array $item ): array => array(
		'text'   => (string) $item['text'],
		'author' => lfg_editorial_api_account( (int) ( $item['user'] ?? 0 ) ),
		'time'   => lfg_editorial_api_time( (int) ( $item['time'] ?? 0 ) ),
	);
	return $entry( $brief ) + array( 'can_send' => lfg_editorial_can_send_site_brief(), 'history' => array_map( $entry, lfg_editorial_site_brief_history() ) );
}

function lfg_editorial_api_site(): WP_REST_Response {
	$user = wp_get_current_user();
	return rest_ensure_response(
		array(
			'site'       => array( 'name' => html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ), 'url' => home_url( '/' ) ),
			'version'    => LFG_EDITORIAL_TOOLS_VERSION,
			'account'    => array( 'id' => $user->ID, 'name' => $user->display_name, 'is_admin' => current_user_can( 'manage_options' ) ),
			'site_brief' => lfg_editorial_api_site_brief_data(),
			'states'     => lfg_editorial_states(),
			'rules'      => array(
				'queue_order'          => array_keys( lfg_editorial_queue_groups() ),
				'as_is_reserved_to'    => 'administrator',
				'agent_can_set_as_is'  => lfg_editorial_agent_can_set_as_is(),
				'agent_can_leave_as_is' => true,
				'approved_reserved_to' => 'administrator_or_delegate',
				'retour_max_length'    => lfg_editorial_text_limit(),
				'memo_resets_on'       => array( 'queued', 'incomplete' ),
			),
			'memo'       => array_map( static fn( array $item ): array => array( 'id' => (string) $item['id'], 'label' => (string) $item['label'] ), lfg_editorial_memo_active() ),
			'roadmap_url' => (string) get_option( 'lfg_editorial_roadmap_url', '' ),
			'task_states' => lfg_editorial_task_states(),
		)
	);
}

/**
 * Page d'une liste d'identifiants : fiches que le compte peut suivre, avec en-têtes de pagination.
 */
function lfg_editorial_api_page( array $ids, WP_REST_Request $request, array $extra = array(), ?array $reasons = null ): WP_REST_Response {
	$per_page = (int) $request['per_page'];
	$page = (int) $request['page'];
	$items = array();
	foreach ( array_slice( $ids, ( $page - 1 ) * $per_page, $per_page ) as $id ) {
		$post = get_post( $id );
		if ( $post && lfg_editorial_can_track( $post ) ) {
			$item = lfg_editorial_post_summary( $post );
			if ( null !== $reasons ) {
				$item = array( 'queue_group' => $reasons[ $id ] ?? '' ) + $item;
			}
			$items[] = $item;
		}
	}
	$response = rest_ensure_response( $extra + array( 'total' => count( $ids ), 'page' => $page, 'per_page' => $per_page, 'items' => $items ) );
	$response->header( 'X-WP-Total', (string) count( $ids ) );
	$response->header( 'X-WP-TotalPages', (string) max( 1, (int) ceil( count( $ids ) / $per_page ) ) );
	return $response;
}

function lfg_editorial_api_queue( WP_REST_Request $request ): WP_REST_Response|WP_Error {
	$statuses = lfg_editorial_api_statuses( $request );
	if ( is_wp_error( $statuses ) ) {
		return $statuses;
	}
	$queue = lfg_editorial_queue( $statuses );
	return lfg_editorial_api_page( $queue['ids'], $request, array( 'groups' => $queue['groups'] ), $queue['reasons'] );
}

function lfg_editorial_api_posts( WP_REST_Request $request ): WP_REST_Response|WP_Error {
	$statuses = lfg_editorial_api_statuses( $request );
	if ( is_wp_error( $statuses ) ) {
		return $statuses;
	}
	$args = array(
		'post_type'        => 'post',
		'post_status'      => $statuses ?: get_post_stati( array( 'show_in_admin_all_list' => true ) ),
		'posts_per_page'   => -1,
		'fields'           => 'ids',
		'orderby'          => array( 'modified' => 'DESC' ),
		'no_found_rows'    => true,
		'suppress_filters' => false,
	);
	$meta = array();
	if ( $request['state'] ) {
		$meta[] = lfg_editorial_state_condition( (string) $request['state'] );
	}
	if ( 'pending' === $request['brief'] ) {
		$meta[] = lfg_editorial_brief_condition();
	}
	if ( $meta ) {
		$args['meta_query'] = array_merge( array( 'relation' => 'AND' ), $meta );
	}
	if ( $request['ids'] ) {
		$args['post__in'] = lfg_editorial_parse_ids( (string) $request['ids'] ) ?: array( 0 );
		$args['orderby'] = 'post__in';
	}
	if ( $request['search'] ) {
		$args['s'] = (string) $request['search'];
	}
	return lfg_editorial_api_page( array_map( 'intval', get_posts( $args ) ), $request );
}

function lfg_editorial_api_post( WP_REST_Request $request ): WP_REST_Response {
	return rest_ensure_response( lfg_editorial_api_post_data( get_post( (int) $request['id'] ) ) );
}

/**
 * Écrit le Retour et l'état, avec les règles de la fiche de suivi.
 * Le Retour remplace le précédent (le journal garde l'ancien) ; sans « retour », il ne change pas.
 */
function lfg_editorial_api_save( WP_REST_Request $request ): WP_REST_Response|WP_Error {
	$post = get_post( (int) $request['id'] );
	$record = lfg_editorial_record( $post->ID );
	if ( ! hash_equals( lfg_editorial_api_revision( $post->ID ), (string) $request['revision'] ) ) {
		return lfg_editorial_api_error( 'conflict', __( 'La fiche a changé depuis ta lecture (état, Retour ou nouvelle consigne). Relis-la et renvoie avec la nouvelle revision.', 'lfg-editorial-tools' ), 409, array( 'revision' => lfg_editorial_api_revision( $post->ID ) ) );
	}
	$states = lfg_editorial_states();
	$next = null === $request['state'] ? $record['state'] : (string) $request['state'];
	if ( ! isset( $states[ $next ] ) ) {
		return lfg_editorial_api_error( 'invalid_state', __( 'État inconnu.', 'lfg-editorial-tools' ), 400, array( 'states' => array_keys( $states ) ) );
	}
	$available = lfg_editorial_available_states( $record, $post );
	if ( ! isset( $available[ $next ] ) ) {
		$message = 'approved' === $next
			? __( 'Validé est réservé à l’administrateur et aux comptes délégués.', 'lfg-editorial-tools' )
			/* translators: 1: current state, 2: requested state. */
			: sprintf( __( 'Passage de %1$s à %2$s impossible pour ce compte.', 'lfg-editorial-tools' ), $states[ $record['state'] ], $states[ $next ] );
		return lfg_editorial_api_error( 'state_not_allowed', $message, 403, array( 'available_states' => array_keys( $available ) ) );
	}
	$old_note = (string) get_post_meta( $post->ID, '_lfg_editorial_note', true );
	$note = null === $request['retour'] ? $old_note : lfg_editorial_clean_text( (string) $request['retour'] );
	if ( '' !== trim( $note ) && ! lfg_editorial_valid_text( $note ) ) {
		return lfg_editorial_api_error( 'invalid_retour', __( 'Le Retour envoyé n’est pas un texte valide (vide, « undefined » ou « null »). Rien n’a été enregistré.', 'lfg-editorial-tools' ), 400 );
	}
	$latest = lfg_editorial_briefs( $post->ID )[0]['id'] ?? '';
	$other_lock = lfg_editorial_touch_lock( $post->ID );
	$result = lfg_editorial_save( $post, $record['raw'], $next, $note, hash( 'sha256', $old_note ) );
	if ( is_wp_error( $result ) ) {
		return lfg_editorial_api_error( 'not_saved', $result->get_error_message(), 'forbidden' === $result->get_error_code() ? 403 : 409 );
	}
	$retour_changed = lfg_editorial_text_changed( $old_note, $note );
	// Consigne : marquée lue quand un compte non administrateur modifie son Retour, comme dans la fiche.
	$brief = array( 'acknowledged' => false, 'pending' => null !== lfg_editorial_pending_brief( $post->ID ), 'message' => '' );
	if ( ! current_user_can( 'manage_options' ) && $brief['pending'] ) {
		if ( $retour_changed ) {
			$seen = null === $request['brief_seen'] ? (string) $latest : sanitize_key( (string) $request['brief_seen'] );
			$brief['pending'] = lfg_editorial_acknowledge_briefs( $post->ID, $seen );
			$brief['acknowledged'] = ! $brief['pending'];
			$brief['message'] = $brief['pending'] ? __( 'Une consigne plus récente que celle indiquée reste à lire.', 'lfg-editorial-tools' ) : __( 'Consigne marquée lue.', 'lfg-editorial-tools' );
		} else {
			$brief['message'] = __( 'Le Retour n’a pas changé : la consigne reste à lire. Elle sera marquée lue quand le Retour dira ce qui a été fait.', 'lfg-editorial-tools' );
		}
	}
	return rest_ensure_response(
		array(
			'saved'   => true,
			'changed' => array(
				'state'  => $next !== $record['state'] ? array( 'from' => $record['state'], 'to' => $next ) : null,
				'retour' => $retour_changed,
			),
			'brief'   => $brief,
			// Avertissement seulement : l'écriture a eu lieu, mais un autre compte avait la fiche en cours.
			'lock_warning' => $other_lock ? lfg_editorial_lock_text( $other_lock ) : null,
			'post'    => lfg_editorial_api_post_data( get_post( $post->ID ) ),
		)
	);
}

/**
 * Coche ou décoche des points du mémo : checks = { "identifiant du point": true|false }, ou reset = true.
 */
function lfg_editorial_api_memo( WP_REST_Request $request ): WP_REST_Response|WP_Error {
	$post_id = (int) $request['id'];
	$checks = $request['reset'] ? array() : lfg_editorial_memo_checks( $post_id );
	$active = array_column( lfg_editorial_memo_active(), 'id' );
	$wanted = is_array( $request['checks'] ) ? $request['checks'] : array();
	$unknown = array_values( array_diff( array_map( 'strval', array_keys( $wanted ) ), $active ) );
	if ( $unknown ) {
		return lfg_editorial_api_error( 'unknown_memo_item', __( 'Point du mémo inconnu ou inactif. La liste est dans GET site.', 'lfg-editorial-tools' ), 400, array( 'unknown' => $unknown ) );
	}
	foreach ( $wanted as $item => $checked ) {
		if ( rest_sanitize_boolean( $checked ) ) {
			$checks[ (string) $item ] = $checks[ (string) $item ] ?? array( 'user' => get_current_user_id(), 'time' => time() );
		} else {
			unset( $checks[ (string) $item ] );
		}
	}
	if ( $checks ) {
		update_post_meta( $post_id, '_lfg_editorial_memo', $checks );
	} else {
		delete_post_meta( $post_id, '_lfg_editorial_memo' );
	}
	$other_lock = lfg_editorial_touch_lock( $post_id );
	return rest_ensure_response( lfg_editorial_api_memo_data( $post_id ) + array( 'lock_warning' => $other_lock ? lfg_editorial_lock_text( $other_lock ) : null ) );
}

/**
 * Prend le verrou « en cours par » (30 minutes, prolongé à chaque écriture) ou le lève avec release = true.
 */
function lfg_editorial_api_lock_route( WP_REST_Request $request ): WP_REST_Response|WP_Error {
	$post_id = (int) $request['id'];
	if ( $request['release'] ) {
		if ( ! lfg_editorial_release_lock( $post_id ) ) {
			return lfg_editorial_api_error( 'locked', __( 'Ce verrou appartient à un autre compte : il se lève seul après 30 minutes sans activité.', 'lfg-editorial-tools' ), 409, array( 'lock' => lfg_editorial_api_lock( $post_id ) ) );
		}
		return rest_ensure_response( array( 'released' => true, 'lock' => null ) );
	}
	$other = lfg_editorial_touch_lock( $post_id );
	if ( $other ) {
		return lfg_editorial_api_error( 'locked', lfg_editorial_lock_text( $other ), 409, array( 'lock' => lfg_editorial_api_lock( $post_id ) ) );
	}
	return rest_ensure_response( array( 'released' => false, 'lock' => lfg_editorial_api_lock( $post_id ) ) );
}

function lfg_editorial_api_site_brief( WP_REST_Request $request ): WP_REST_Response|WP_Error {
	$text = (string) $request['text'];
	if ( '' !== trim( $text ) && ! lfg_editorial_valid_text( $text ) ) {
		return lfg_editorial_api_error( 'invalid_text', __( 'Le texte envoyé n’est pas valide (« undefined » ou « null »). Rien n’a été enregistré.', 'lfg-editorial-tools' ), 400 );
	}
	$changed = lfg_editorial_set_site_brief( $text );
	return rest_ensure_response( array( 'changed' => $changed ) + lfg_editorial_api_site_brief_data() );
}

/**
 * Remplace la liste du mémo : items = [ { "id" (pour garder les coches d'un point existant), "label", "active" } ], dans l'ordre voulu.
 */
function lfg_editorial_api_site_memo( WP_REST_Request $request ): WP_REST_Response|WP_Error {
	$rows = array();
	foreach ( (array) $request['items'] as $item ) {
		if ( ! is_array( $item ) || '' === trim( (string) ( $item['label'] ?? '' ) ) ) {
			return lfg_editorial_api_error( 'invalid_memo', __( 'Chaque point du mémo doit avoir un libellé (« label »).', 'lfg-editorial-tools' ), 400 );
		}
		$rows[] = array( 'id' => (string) ( $item['id'] ?? '' ), 'label' => (string) $item['label'], 'active' => ! isset( $item['active'] ) || rest_sanitize_boolean( $item['active'] ) );
	}
	$items = lfg_editorial_save_memo_items( $rows );
	return rest_ensure_response( array( 'items' => array_map( static fn( array $item ): array => array( 'id' => (string) $item['id'], 'label' => (string) $item['label'], 'active' => ! empty( $item['active'] ) ), $items ) ) );
}

/**
 * Bilan de passe : fiches qui ont changé d'état ou de Retour depuis « since » (date ISO ou AAAA-MM-JJ ; 24 heures par défaut).
 */
function lfg_editorial_api_activity( WP_REST_Request $request ): WP_REST_Response|WP_Error {
	$since = time() - DAY_IN_SECONDS;
	if ( $request['since'] ) {
		$date = date_create( (string) $request['since'], wp_timezone() );
		if ( ! $date ) {
			return lfg_editorial_api_error( 'invalid_since', __( 'Date « since » illisible. Exemple : 2026-11-29 ou 2026-11-29T08:00:00+01:00.', 'lfg-editorial-tools' ), 400 );
		}
		$since = $date->getTimestamp();
	}
	$ids = get_posts(
		array(
			'post_type'        => 'post',
			'post_status'      => get_post_stati( array( 'show_in_admin_all_list' => true ) ),
			'posts_per_page'   => 500,
			'fields'           => 'ids',
			'meta_key'         => '_lfg_editorial_changed', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'       => $since, // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_compare'     => '>=',
			'meta_type'        => 'NUMERIC',
			'orderby'          => 'meta_value_num',
			'order'            => 'DESC',
			'no_found_rows'    => true,
			'suppress_filters' => false,
		)
	);
	$items = array();
	$totals = array( 'posts' => 0, 'retours' => 0, 'states' => array() );
	foreach ( $ids as $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || ! lfg_editorial_can_track( $post ) ) {
			continue;
		}
		$changes = array();
		foreach ( lfg_editorial_log( $post->ID ) as $entry ) {
			if ( (int) ( $entry['time'] ?? 0 ) < $since ) {
				continue;
			}
			$change = array( 'type' => (string) ( $entry['type'] ?? '' ), 'by' => lfg_editorial_api_account( (int) ( $entry['user'] ?? 0 ) ), 'at' => lfg_editorial_api_time( (int) $entry['time'] ) );
			if ( 'state' === $change['type'] ) {
				$change += array( 'from' => (string) ( $entry['from'] ?? '' ), 'to' => (string) ( $entry['to'] ?? '' ) );
				$totals['states'][ $change['to'] ] = ( $totals['states'][ $change['to'] ] ?? 0 ) + 1;
			} else {
				++$totals['retours'];
			}
			$changes[] = $change;
		}
		if ( $changes ) {
			++$totals['posts'];
			$items[] = lfg_editorial_post_summary( $post ) + array( 'changes' => $changes );
		}
	}
	return rest_ensure_response( array( 'since' => lfg_editorial_api_time( $since ), 'totals' => $totals, 'items' => $items ) );
}

/**
 * Copie la fiche dans un nouveau brouillon (titre, contenu, catégories, étiquettes, image de une).
 */
function lfg_editorial_api_duplicate( WP_REST_Request $request ): WP_REST_Response|WP_Error {
	$result = lfg_editorial_duplicate( get_post( (int) $request['id'] ) );
	if ( is_wp_error( $result ) ) {
		return lfg_editorial_api_error( 'not_duplicated', $result->get_error_message(), 400 );
	}
	return rest_ensure_response( array( 'id' => (int) $result, 'status' => get_post_status( $result ), 'edit_link' => (string) get_edit_post_link( $result, 'raw' ) ) );
}

/**
 * Chantier tel que l'API le montre.
 */
function lfg_editorial_api_task_data( WP_Post $post ): array {
	$task = lfg_editorial_task( $post->ID );
	return array(
		'id'          => $post->ID,
		'title'       => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
		'state'       => $task['state'],
		'state_label' => lfg_editorial_task_states()[ $task['state'] ],
		'owner'       => $task['owner'],
		'source'      => $task['source'],
		'note'        => $task['note'],
		'ref'         => (string) $task['ref'],
		'updated_by'  => lfg_editorial_api_account( (int) $task['actor'] ),
		'updated_at'  => lfg_editorial_api_time( (int) $task['time'] ),
		'edit_link'   => current_user_can( 'edit_post', $post->ID ) ? (string) get_edit_post_link( $post->ID, 'raw' ) : '',
	);
}

function lfg_editorial_api_tasks( WP_REST_Request $request ): WP_REST_Response|WP_Error {
	$state = (string) $request['state'];
	if ( '' !== $state && ! isset( lfg_editorial_task_states()[ $state ] ) ) {
		return lfg_editorial_api_error( 'invalid_state', __( 'État de chantier inconnu.', 'lfg-editorial-tools' ), 400, array( 'states' => array_keys( lfg_editorial_task_states() ) ) );
	}
	$posts = get_posts(
		array(
			'post_type'      => 'lfg_site_task',
			'post_status'    => array( 'publish', 'private', 'draft', 'pending' ),
			'posts_per_page' => -1,
			'orderby'        => 'modified',
		)
	);
	$items = array();
	foreach ( $posts as $post ) {
		$item = lfg_editorial_api_task_data( $post );
		if ( ( '' === $state || $item['state'] === $state ) && ( ! $request['ref'] || $item['ref'] === lfg_editorial_task_ref( (string) $request['ref'] ) ) ) {
			$items[] = $item;
		}
	}
	return rest_ensure_response( array( 'states' => lfg_editorial_task_states(), 'total' => count( $items ), 'items' => $items ) );
}

/**
 * Champs fournis dans la requête, parmi ceux d'un chantier.
 */
function lfg_editorial_api_task_fields( WP_REST_Request $request ): array {
	$fields = array();
	foreach ( array( 'state', 'owner', 'source', 'note', 'ref' ) as $key ) {
		if ( null !== $request[ $key ] ) {
			$fields[ $key ] = (string) $request[ $key ];
		}
	}
	return $fields;
}

function lfg_editorial_api_task_save( int $post_id, WP_REST_Request $request, bool $created ): WP_REST_Response|WP_Error {
	if ( null !== $request['title'] ) {
		$title = sanitize_text_field( (string) $request['title'] );
		if ( '' === $title ) {
			return lfg_editorial_api_error( 'invalid_title', __( 'Le titre du chantier est vide.', 'lfg-editorial-tools' ), 400 );
		}
		if ( get_the_title( $post_id ) !== $title ) {
			$updated = wp_update_post( array( 'ID' => $post_id, 'post_title' => $title ), true );
			if ( is_wp_error( $updated ) ) {
				return lfg_editorial_api_error( 'not_saved', $updated->get_error_message(), 400 );
			}
		}
	}
	$record = lfg_editorial_save_task( $post_id, lfg_editorial_api_task_fields( $request ) );
	if ( is_wp_error( $record ) ) {
		return lfg_editorial_api_error( $record->get_error_code(), $record->get_error_message(), 'ref_taken' === $record->get_error_code() ? 409 : 400, (array) $record->get_error_data() );
	}
	$response = rest_ensure_response( array( 'created' => $created ) + lfg_editorial_api_task_data( get_post( $post_id ) ) );
	$response->set_status( $created ? 201 : 200 );
	return $response;
}

/**
 * Crée un chantier. Avec un « ref » déjà connu, met à jour ce chantier au lieu d'en créer un second :
 * l'agent peut renvoyer toute sa roadmap sans créer de doublon.
 */
function lfg_editorial_api_task_create( WP_REST_Request $request ): WP_REST_Response|WP_Error {
	$existing = $request['ref'] ? lfg_editorial_task_by_ref( lfg_editorial_task_ref( (string) $request['ref'] ) ) : 0;
	if ( $existing ) {
		return lfg_editorial_api_task_save( $existing, $request, false );
	}
	$title = sanitize_text_field( (string) $request['title'] );
	if ( '' === $title ) {
		return lfg_editorial_api_error( 'invalid_title', __( 'Un chantier a besoin d’un titre.', 'lfg-editorial-tools' ), 400 );
	}
	$check = $request['state'] && ! isset( lfg_editorial_task_states()[ (string) $request['state'] ] );
	if ( $check ) {
		return lfg_editorial_api_error( 'invalid_state', __( 'État de chantier inconnu.', 'lfg-editorial-tools' ), 400 );
	}
	$post_id = wp_insert_post( array( 'post_type' => 'lfg_site_task', 'post_status' => 'publish', 'post_title' => $title ), true );
	if ( is_wp_error( $post_id ) ) {
		return lfg_editorial_api_error( 'not_saved', $post_id->get_error_message(), 400 );
	}
	$result = lfg_editorial_api_task_save( (int) $post_id, $request, true );
	if ( is_wp_error( $result ) ) {
		wp_delete_post( (int) $post_id, true );
	}
	return $result;
}

function lfg_editorial_api_task_update( WP_REST_Request $request ): WP_REST_Response|WP_Error {
	return lfg_editorial_api_task_save( (int) $request['id'], $request, false );
}

function lfg_editorial_api_task_delete( WP_REST_Request $request ): WP_REST_Response|WP_Error {
	$post = get_post( (int) $request['id'] );
	if ( ! $post || 'lfg_site_task' !== $post->post_type ) {
		return lfg_editorial_api_error( 'not_found', __( 'Chantier introuvable.', 'lfg-editorial-tools' ), 404 );
	}
	return wp_trash_post( $post->ID ) ? rest_ensure_response( array( 'trashed' => true, 'id' => $post->ID ) ) : lfg_editorial_api_error( 'not_saved', __( 'Impossible de mettre le chantier à la corbeille.', 'lfg-editorial-tools' ), 500 );
}
