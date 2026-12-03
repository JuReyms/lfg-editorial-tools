<?php
/**
 * File de travail de l'agent : les fiches à traiter, dans l'ordre où les prendre.
 * Partagée par le bouton « Fiche suivante » de la vue d'ensemble et par l'API.
 *
 * Ordre : consignes à lire, puis À reprendre, Incomplet, Non traité, et Statu quo en dernier.
 * À relire attend la validation et Validé est terminé : ces fiches n'entrent pas dans la file.
 */

defined( 'ABSPATH' ) || exit;

const LFG_EDITORIAL_IDS_LIMIT = 500;

/**
 * Liste d'identifiants collée dans le filtre (virgules, espaces ou retours à la ligne).
 * Plafonnée pour garder une requête raisonnable.
 */
function lfg_editorial_parse_ids( string $raw ): array {
	$ids = array_map( 'absint', preg_split( '/[^0-9]+/', $raw, -1, PREG_SPLIT_NO_EMPTY ) ?: array() );
	return array_slice( array_values( array_unique( array_filter( $ids ) ) ), 0, LFG_EDITORIAL_IDS_LIMIT );
}

/**
 * Groupes de la file, dans l'ordre : clé => [libellé, condition de méta, tri].
 */
function lfg_editorial_queue_groups(): array {
	$states = lfg_editorial_states();
	return array(
		'brief'       => array( __( 'Consigne à lire', 'lfg-editorial-tools' ), lfg_editorial_brief_condition(), array( 'modified' => 'ASC' ) ),
		'queued'      => array( $states['queued'], lfg_editorial_state_condition( 'queued' ), array( 'modified' => 'ASC' ) ),
		'incomplete'  => array( $states['incomplete'], lfg_editorial_state_condition( 'incomplete' ), array( 'modified' => 'ASC' ) ),
		'unprocessed' => array( $states['unprocessed'], lfg_editorial_state_condition( 'unprocessed' ), array( 'date' => 'DESC' ) ),
		'as_is'       => array( $states['as_is'], lfg_editorial_state_condition( 'as_is' ), array( 'modified' => 'ASC' ) ),
	);
}

/**
 * Identifiants de la file, groupe par groupe, sans doublon (une fiche avec une consigne à lire n'apparaît qu'une fois).
 *
 * @return array{ids: int[], groups: array<string, array{label: string, total: int}>, reasons: array<int, string>}
 */
function lfg_editorial_queue( array $statuses = array() ): array {
	$ids = array();
	$reasons = array();
	$groups = array();
	foreach ( lfg_editorial_queue_groups() as $key => [ $label, $condition, $order ] ) {
		$found = get_posts(
			array(
				'post_type'        => 'post',
				'post_status'      => $statuses ?: get_post_stati( array( 'show_in_admin_all_list' => true ) ),
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'meta_query'       => array( $condition ),
				'orderby'          => $order,
				'no_found_rows'    => true,
				'suppress_filters' => false,
			)
		);
		$count = 0;
		foreach ( array_map( 'intval', $found ) as $id ) {
			if ( isset( $reasons[ $id ] ) ) {
				continue;
			}
			$ids[] = $id;
			$reasons[ $id ] = $key;
			++$count;
		}
		$groups[ $key ] = array( 'label' => $label, 'total' => $count );
	}
	// Une consigne à lire se trie par l'heure de la consigne (la méta est un tableau : tri en PHP).
	$brief_ids = array_keys( array_filter( $reasons, static fn( string $key ): bool => 'brief' === $key ) );
	usort( $brief_ids, static fn( int $a, int $b ): int => (int) ( lfg_editorial_pending_brief( $a )['time'] ?? 0 ) <=> (int) ( lfg_editorial_pending_brief( $b )['time'] ?? 0 ) );
	$ids = array_merge( $brief_ids, array_values( array_diff( $ids, $brief_ids ) ) );
	return array( 'ids' => $ids, 'groups' => $groups, 'reasons' => $reasons );
}

/**
 * Première fiche de la file que le compte peut suivre, ou 0.
 */
function lfg_editorial_queue_next(): int {
	foreach ( lfg_editorial_queue()['ids'] as $id ) {
		$post = get_post( $id );
		if ( $post && lfg_editorial_can_track( $post ) ) {
			return $id;
		}
	}
	return 0;
}

/**
 * Résumé d'une fiche, pour la file et les listes de l'API.
 */
function lfg_editorial_post_summary( WP_Post $post ): array {
	$record = lfg_editorial_record( $post->ID );
	$pending = lfg_editorial_pending_brief( $post->ID );
	return array(
		'id'            => $post->ID,
		'title'         => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
		'status'        => $post->post_status,
		'state'         => $record['state'],
		'state_label'   => lfg_editorial_states()[ $record['state'] ],
		'brief_pending' => null !== $pending,
		'modified'      => mysql_to_rfc3339( $post->post_modified_gmt ),
		'link'          => lfg_editorial_view_link( $post )['url'],
		'edit_link'     => (string) get_edit_post_link( $post->ID, 'raw' ),
		'followup_link' => lfg_editorial_page_url( array( 'post' => $post->ID, 'task' => 'track' ) ),
		'lock'          => lfg_editorial_api_lock( $post->ID ),
	);
}
