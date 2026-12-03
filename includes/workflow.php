<?php
/**
 * États du suivi et instantané des champs à relire.
 */

defined( 'ABSPATH' ) || exit;

function lfg_editorial_states(): array {
	return array(
		'unprocessed' => __( 'Non traité', 'lfg-editorial-tools' ),
		'incomplete'  => __( 'Incomplet', 'lfg-editorial-tools' ),
		'queued'      => __( 'À reprendre', 'lfg-editorial-tools' ),
		'review'      => __( 'À relire', 'lfg-editorial-tools' ),
		'approved'    => __( 'Validé', 'lfg-editorial-tools' ),
		'as_is'       => __( 'Statu quo', 'lfg-editorial-tools' ),
	);
}

/**
 * Adresse de la page de l'extension (menu Suivi éditorial), avec ses paramètres.
 */
function lfg_editorial_page_url( array $args = array() ): string {
	return add_query_arg( array( 'page' => 'lfg-editorial-tools' ) + $args, admin_url( 'admin.php' ) );
}

function lfg_editorial_request_string( array $input, string $key ): string {
	return isset( $input[ $key ] ) && is_string( $input[ $key ] ) ? wp_unslash( $input[ $key ] ) : '';
}

function lfg_editorial_account_label( int $user_id ): string {
	$user = get_userdata( $user_id );
	/* translators: %d: WordPress user ID. */
	$account = sprintf( __( 'Compte #%d', 'lfg-editorial-tools' ), $user_id );
	return $user ? $user->display_name . ' (' . $account . ')' : $account;
}

function lfg_editorial_can_track( WP_Post $post ): bool {
	return 'post' === $post->post_type && ! in_array( $post->post_status, array( 'trash', 'auto-draft' ), true ) && current_user_can( 'edit_post', $post->ID );
}

function lfg_editorial_state( int $post_id ): string {
	return lfg_editorial_record( $post_id )['state'];
}

function lfg_editorial_record( int $post_id ): array {
	$raw = (string) get_post_meta( $post_id, '_lfg_editorial_state', true );
	// Les anciens états sont des valeurs simples. Les nouveaux gardent la délégation ou la validation dans la même méta.
	[ $state, $user, $time ] = array_pad( explode( ':', $raw, 3 ), 3, '' );
	$state = isset( lfg_editorial_states()[ $state ] ) ? $state : 'unprocessed';
	return array(
		'raw'       => $raw,
		'state'     => $state,
		'delegate'  => in_array( $state, array( 'queued', 'review' ), true ) ? absint( $user ) : 0,
		'validator' => 'approved' === $state ? absint( $user ) : 0,
		'decider'   => 'as_is' === $state ? absint( $user ) : 0,
		'time'      => in_array( $state, array( 'approved', 'as_is' ), true ) ? absint( $time ) : 0,
	);
}

function lfg_editorial_available_states( array $record, ?WP_Post $post = null ): array {
	$state = $record['state'];
	// L'administrateur décide : il passe une fiche dans n'importe quel état, retour à Non traité compris.
	if ( current_user_can( 'manage_options' ) ) {
		return lfg_editorial_states();
	}
	// Les autres comptes (l'agent) passent la fiche où ils veulent, sauf deux décisions d'administrateur :
	// Validé (ou un compte délégué) et poser Statu quo, sauf quand l'administrateur l'autorise pour un lot.
	// Une fiche en Statu quo peut toujours en sortir, pour la passe suivante.
	$reserved = lfg_editorial_agent_can_set_as_is() ? array() : array( 'as_is' );
	if ( ! lfg_editorial_user_can_validate( $record ) ) {
		$reserved[] = 'approved';
	}
	$available = array_diff( array_keys( lfg_editorial_states() ), array_diff( $reserved, array( $state ) ) );
	return array_intersect_key( lfg_editorial_states(), array_flip( $available ) );
}

/**
 * Interrupteur de l'administrateur : l'agent peut-il poser Statu quo en ce moment ?
 * Éteint par défaut ; on l'allume quand on demande à l'agent un lot de Statu quo, puis on l'éteint.
 */
function lfg_editorial_agent_can_set_as_is(): bool {
	return (bool) get_option( 'lfg_editorial_agent_as_is', false );
}

function lfg_editorial_user_can_validate( array $record ): bool {
	$user_id = get_current_user_id();
	return current_user_can( 'manage_options' ) || ( $user_id && in_array( $user_id, array( $record['delegate'], lfg_editorial_global_delegate() ), true ) );
}

function lfg_editorial_global_delegate(): int {
	return (int) get_option( 'lfg_editorial_global_delegate', 0 );
}

function lfg_editorial_eligible_account( int $user_id ): bool {
	return user_can( $user_id, 'edit_posts' ) && ! user_can( $user_id, 'manage_options' );
}

function lfg_editorial_set_global_delegate( int $user_id ): bool|WP_Error {
	if ( ! current_user_can( 'manage_options' ) || ( $user_id && ! lfg_editorial_eligible_account( $user_id ) ) ) {
		return new WP_Error( 'forbidden', __( 'Ce compte ne peut pas recevoir cette délégation.', 'lfg-editorial-tools' ) );
	}
	return lfg_editorial_global_delegate() === $user_id || update_option( 'lfg_editorial_global_delegate', $user_id, false )
		? true
		: new WP_Error( 'storage', __( 'Impossible d’enregistrer la délégation générale.', 'lfg-editorial-tools' ) );
}

function lfg_editorial_update_record( int $post_id, string $previous, string $next ): bool {
	if ( $previous === $next ) {
		return true;
	}
	$key = '_lfg_editorial_state';
	// Non traité veut dire « pas de méta » : le filtre et le compteur cherchent son absence.
	if ( 'unprocessed' === $next ) {
		return '' === $previous || delete_post_meta( $post_id, $key, $previous );
	}
	return '' === $previous
		? false !== add_post_meta( $post_id, $key, $next, true )
		: false !== update_post_meta( $post_id, $key, $next, $previous );
}

function lfg_editorial_eligible_delegate( int $user_id, int $post_id ): bool {
	return user_can( $user_id, 'edit_post', $post_id ) && ! user_can( $user_id, 'manage_options' );
}

function lfg_editorial_delegate( WP_Post $post, string $previous, int $user_id ): bool|WP_Error {
	if ( ! lfg_editorial_can_track( $post ) || ! current_user_can( 'manage_options' ) ) {
		return new WP_Error( 'forbidden', __( 'Seul un administrateur peut déléguer cette validation.', 'lfg-editorial-tools' ) );
	}
	$record = lfg_editorial_record( $post->ID );
	if ( $previous !== $record['raw'] || ! in_array( $record['state'], array( 'queued', 'review' ), true ) ) {
		return new WP_Error( 'transition', __( 'La délégation concerne la fiche en cours de reprise ou de relecture. Recharge la fiche.', 'lfg-editorial-tools' ) );
	}
	if ( $user_id && ! lfg_editorial_eligible_delegate( $user_id, $post->ID ) ) {
		return new WP_Error( 'forbidden', __( 'Ce compte ne peut pas recevoir la validation de cette fiche.', 'lfg-editorial-tools' ) );
	}
	$next = $record['state'] . ( $user_id ? ':' . $user_id : '' );
	if ( ! lfg_editorial_update_record( $post->ID, $previous, $next ) ) {
		return new WP_Error( 'storage', __( 'La délégation a changé. Recharge la fiche.', 'lfg-editorial-tools' ) );
	}
	if ( $user_id ) {
		update_post_meta( $post->ID, '_lfg_editorial_delegate_by', array( 'user' => get_current_user_id(), 'time' => time() ) );
	} else {
		delete_post_meta( $post->ID, '_lfg_editorial_delegate_by' );
	}
	return true;
}

function lfg_editorial_snapshot( WP_Post $post ): array|WP_Error {
	$snapshot = array( 'title' => $post->post_title );
	foreach ( array( 'category', 'post_tag' ) as $taxonomy ) {
		$terms = wp_get_object_terms( $post->ID, $taxonomy, array( 'orderby' => 'term_id' ) );
		if ( is_wp_error( $terms ) ) {
			return $terms;
		}
		$snapshot[ $taxonomy ] = array_column( $terms, 'name', 'term_id' );
	}
	return $snapshot + lfg_editorial_content_counts( $post );
}

/**
 * Volume du contenu : mots du texte, images et liens internes. Sert à voir si le texte et les photos ont bougé depuis la reprise.
 */
function lfg_editorial_content_counts( WP_Post $post ): array {
	$content = (string) $post->post_content;
	$text = wp_strip_all_tags( strip_shortcodes( preg_replace( '/<!--.*?-->/s', ' ', $content ) ) );
	$words = preg_match_all( "/[\\p{L}\\p{N}]+(?:['’-][\\p{L}\\p{N}]+)*/u", html_entity_decode( $text, ENT_QUOTES, 'UTF-8' ) );
	$images = preg_match_all( '/<img\b/i', $content );
	$home = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
	$internal = 0;
	if ( preg_match_all( '/<a\b[^>]*\bhref=["\']([^"\']+)["\']/i', $content, $links ) ) {
		foreach ( $links[1] as $href ) {
			$host = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $href, PHP_URL_HOST ) ) );
			// Lien relatif (/…) ou vers le même domaine, avec ou sans www.
			if ( ( '' === $host && str_starts_with( $href, '/' ) && ! str_starts_with( $href, '//' ) ) || ( '' !== $host && $host === $home ) ) {
				++$internal;
			}
		}
	}
	return array( 'words' => (int) $words, 'images' => (int) $images, 'internal_links' => $internal );
}

function lfg_editorial_store_meta( int $post_id, string $key, mixed $value ): bool {
	// update_post_meta() renvoie false aussi quand la valeur est déjà enregistrée.
	return get_post_meta( $post_id, $key, true ) === $value || false !== update_post_meta( $post_id, $key, wp_slash( $value ) );
}

/**
 * Longueur maximale des deux zones de texte (Consignes et Retour).
 */
function lfg_editorial_text_limit(): int {
	return 5000;
}

/**
 * Nettoie une zone de texte en gardant les retours à la ligne (wp_html_excerpt() les supprime).
 */
function lfg_editorial_clean_text( string $value ): string {
	return mb_substr( sanitize_textarea_field( lfg_editorial_normalize_eol( $value ) ), 0, lfg_editorial_text_limit() );
}

/**
 * Retours à la ligne unifiés : un formulaire envoie CR LF, l'API LF seul. Sans cela, enregistrer une fiche dont le Retour
 * vient de l'API ferait croire à un Retour modifié (passage en double au journal, consigne marquée lue à tort).
 */
function lfg_editorial_normalize_eol( string $value ): string {
	return str_replace( array( "\r\n", "\r" ), "\n", $value );
}

/**
 * Vrai si deux Retours diffèrent vraiment, au-delà des retours à la ligne.
 */
function lfg_editorial_text_changed( string $old, string $new ): bool {
	return lfg_editorial_normalize_eol( $old ) !== lfg_editorial_normalize_eol( $new );
}

/**
 * Enregistre une zone de texte et, si elle change, le compte et la date de la modification.
 */
function lfg_editorial_store_text( int $post_id, string $key, string $value ): bool {
	if ( (string) get_post_meta( $post_id, $key, true ) === $value ) {
		return true;
	}
	if ( ! lfg_editorial_store_meta( $post_id, $key, $value ) ) {
		return false;
	}
	update_post_meta( $post_id, $key . '_by', array( 'user' => get_current_user_id(), 'time' => time() ) );
	return true;
}

/**
 * Fil des consignes, la plus récente en premier. Chaque entrée : id, user, time, text.
 */
function lfg_editorial_briefs( int $post_id ): array {
	$entries = get_post_meta( $post_id, '_lfg_editorial_briefs', true );
	return array_values( array_filter( is_array( $entries ) ? $entries : array(), static fn( $entry ): bool => is_array( $entry ) && isset( $entry['id'], $entry['text'] ) ) );
}

/**
 * Ajoute une consigne en tête du fil et retire celles demandées. Une consigne n'est jamais réécrite.
 */
function lfg_editorial_update_briefs( int $post_id, string $add, array $remove ): bool {
	$entries = lfg_editorial_briefs( $post_id );
	$kept = array_values( array_filter( $entries, static fn( array $entry ): bool => ! in_array( (string) $entry['id'], $remove, true ) ) );
	if ( '' !== trim( $add ) ) {
		array_unshift( $kept, array( 'id' => wp_generate_uuid4(), 'user' => get_current_user_id(), 'time' => time(), 'text' => $add ) );
	}
	if ( $kept !== $entries && ! lfg_editorial_store_meta( $post_id, '_lfg_editorial_briefs', $kept ) ) {
		return false;
	}
	lfg_editorial_refresh_pending( $post_id );
	return true;
}

/**
 * Consigne à lire : la plus récente, si elle est postérieure à la dernière consigne vue par l'agent à l'enregistrement de son Retour.
 * La méta _lfg_editorial_brief_pending sert au filtre et au compteur ; elle est recalculée à chaque changement du fil.
 */
function lfg_editorial_refresh_pending( int $post_id ): bool {
	$latest = lfg_editorial_briefs( $post_id )[0] ?? null;
	$seen = metadata_exists( 'post', $post_id, '_lfg_editorial_brief_seen' )
		? (int) get_post_meta( $post_id, '_lfg_editorial_brief_seen', true )
		: lfg_editorial_seen_from_retour( $post_id );
	$key = '_lfg_editorial_brief_pending';
	if ( $latest && (int) ( $latest['time'] ?? 0 ) > $seen ) {
		return lfg_editorial_store_meta( $post_id, $key, array( 'id' => (string) $latest['id'], 'time' => (int) $latest['time'] ) );
	}
	return ! metadata_exists( 'post', $post_id, $key ) || delete_post_meta( $post_id, $key );
}

/**
 * Heure du dernier Retour écrit par un compte non administrateur (l'agent), d'après le journal ou la dernière trace.
 */
function lfg_editorial_last_agent_retour_time( int $post_id ): int {
	$times = array();
	foreach ( lfg_editorial_retour_history( $post_id ) as $entry ) {
		$user = (int) ( $entry['user'] ?? 0 );
		if ( $user && ! user_can( $user, 'manage_options' ) ) {
			$times[] = (int) ( $entry['time'] ?? 0 );
		}
	}
	$by = get_post_meta( $post_id, '_lfg_editorial_note_by', true );
	if ( ! empty( $by['user'] ) && ! user_can( (int) $by['user'], 'manage_options' ) ) {
		$times[] = (int) ( $by['time'] ?? 0 );
	}
	return $times ? max( $times ) : 0;
}

/**
 * Fiches suivies avant le repère : on ne sait pas quelle consigne l'agent a vue.
 * Toute consigne plus ancienne que son dernier Retour compte comme lue.
 */
function lfg_editorial_seen_from_retour( int $post_id ): int {
	$retour = lfg_editorial_last_agent_retour_time( $post_id );
	$seen = 0;
	foreach ( lfg_editorial_briefs( $post_id ) as $entry ) {
		$time = (int) ( $entry['time'] ?? 0 );
		if ( $time <= $retour ) {
			$seen = max( $seen, $time );
		}
	}
	return $seen;
}

/**
 * Consigne à lire, ou null : ['id' => …, 'time' => …].
 */
function lfg_editorial_pending_brief( int $post_id ): ?array {
	$pending = get_post_meta( $post_id, '_lfg_editorial_brief_pending', true );
	return is_array( $pending ) && ! empty( $pending['id'] ) ? $pending : null;
}

/**
 * L'agent a enregistré son Retour en ayant sous les yeux la consigne $seen_id. Renvoie true si une consigne plus récente reste à lire.
 */
function lfg_editorial_acknowledge_briefs( int $post_id, string $seen_id ): bool {
	foreach ( lfg_editorial_briefs( $post_id ) as $entry ) {
		if ( (string) $entry['id'] === $seen_id ) {
			$seen = (int) get_post_meta( $post_id, '_lfg_editorial_brief_seen', true );
			update_post_meta( $post_id, '_lfg_editorial_brief_seen', max( $seen, (int) $entry['time'] ) );
			break;
		}
	}
	lfg_editorial_refresh_pending( $post_id );
	return null !== lfg_editorial_pending_brief( $post_id );
}

/**
 * Journal des Retours, le plus récent en premier. Chaque entrée : id, user, time, text.
 */
function lfg_editorial_retour_history( int $post_id ): array {
	$entries = get_post_meta( $post_id, '_lfg_editorial_retour_history', true );
	return array_values( array_filter( is_array( $entries ) ? $entries : array(), static fn( $entry ): bool => is_array( $entry ) && isset( $entry['id'], $entry['text'] ) && lfg_editorial_valid_text( (string) $entry['text'] ) ) );
}

/**
 * Texte de Retour exploitable : ni vide, ni valeur technique laissée par un script (« undefined », « null »).
 */
function lfg_editorial_valid_text( string $text ): bool {
	$text = strtolower( trim( $text ) );
	return '' !== $text && ! in_array( $text, array( 'undefined', 'null', 'nan', '[object object]' ), true );
}

/**
 * Plafond du journal des Retours : les plus anciens passages sortent au-delà.
 */
function lfg_editorial_retour_history_limit(): int {
	return 20;
}

/**
 * Ajoute au journal le Retour qui vient de changer. Au premier changement, le texte d'avant est gardé lui aussi.
 */
function lfg_editorial_push_retour( int $post_id, string $old, string $new ): void {
	// Un Retour vidé ou invalide n'entre pas au journal.
	if ( ! lfg_editorial_valid_text( $new ) ) {
		return;
	}
	$history = lfg_editorial_retour_history( $post_id );
	if ( ! $history && lfg_editorial_valid_text( $old ) ) {
		$by = get_post_meta( $post_id, '_lfg_editorial_note_by', true );
		$history[] = array( 'id' => wp_generate_uuid4(), 'user' => (int) ( $by['user'] ?? 0 ), 'time' => (int) ( $by['time'] ?? 0 ), 'text' => $old );
	}
	array_unshift( $history, array( 'id' => wp_generate_uuid4(), 'user' => get_current_user_id(), 'time' => time(), 'text' => $new ) );
	lfg_editorial_store_meta( $post_id, '_lfg_editorial_retour_history', array_slice( $history, 0, lfg_editorial_retour_history_limit() ) );
}

/**
 * Un administrateur retire des passages du journal.
 */
function lfg_editorial_remove_retours( int $post_id, array $ids ): void {
	if ( ! $ids || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$history = lfg_editorial_retour_history( $post_id );
	$kept = array_values( array_filter( $history, static fn( array $entry ): bool => ! in_array( (string) $entry['id'], $ids, true ) ) );
	if ( $kept !== $history ) {
		lfg_editorial_store_meta( $post_id, '_lfg_editorial_retour_history', $kept );
	}
}

/**
 * Journal des changements d'une fiche, le plus récent en premier, pour le bilan de passe.
 * Chaque entrée : type (state ou retour), user, time, et pour un état from et to.
 */
function lfg_editorial_log( int $post_id ): array {
	$entries = get_post_meta( $post_id, '_lfg_editorial_log', true );
	return array_values( array_filter( is_array( $entries ) ? $entries : array(), 'is_array' ) );
}

function lfg_editorial_log_limit(): int {
	return 30;
}

/**
 * Note un changement et l'heure du dernier changement (méta numérique, pour retrouver les fiches qui ont bougé depuis une date).
 */
function lfg_editorial_log_push( int $post_id, array $entry ): void {
	$time = time();
	$log = lfg_editorial_log( $post_id );
	array_unshift( $log, $entry + array( 'user' => get_current_user_id(), 'time' => $time ) );
	update_post_meta( $post_id, '_lfg_editorial_log', array_slice( $log, 0, lfg_editorial_log_limit() ) );
	update_post_meta( $post_id, '_lfg_editorial_changed', $time );
	// Compteur qui ne fait que monter : la version lue par l'API ne revient jamais à une valeur déjà vue.
	update_post_meta( $post_id, '_lfg_editorial_seq', (int) get_post_meta( $post_id, '_lfg_editorial_seq', true ) + 1 );
}

/**
 * Enregistre l'état, le Retour (méta _lfg_editorial_note) et, pour un administrateur, le fil des consignes.
 *
 * @param array|null $briefs Changements du fil : ['add' => texte, 'remove' => identifiants] ; null pour ne pas y toucher.
 */
function lfg_editorial_save( WP_Post $post, string $previous, string $next, string $note, ?string $previous_note = null, ?array $briefs = null ): bool|WP_Error {
	if ( ! lfg_editorial_can_track( $post ) ) {
		return new WP_Error( 'forbidden', __( 'Tu ne peux pas modifier le suivi de cet article.', 'lfg-editorial-tools' ) );
	}
	if ( null !== $briefs && ! current_user_can( 'manage_options' ) ) {
		return new WP_Error( 'forbidden', __( 'Seul un administrateur peut modifier les consignes.', 'lfg-editorial-tools' ) );
	}
	$record = lfg_editorial_record( $post->ID );
	$current = $record['state'];
	if ( $previous !== $record['raw'] || ! isset( lfg_editorial_available_states( $record, $post )[ $next ] ) ) {
		return new WP_Error( 'transition', __( 'Le suivi a changé ou cette transition est indisponible. Recharge la fiche.', 'lfg-editorial-tools' ) );
	}
	if ( null !== $previous_note && ! hash_equals( hash( 'sha256', (string) get_post_meta( $post->ID, '_lfg_editorial_note', true ) ), $previous_note ) ) {
		return new WP_Error( 'transition', __( 'Le retour a changé depuis l’ouverture de cette page. Recharge la fiche avant de l’enregistrer.', 'lfg-editorial-tools' ) );
	}
	// Point de départ de « Voir les changements » : au début d'une reprise (À reprendre) ou d'un complément (Incomplet).
	if ( ( 'queued' === $next && in_array( $current, array( 'unprocessed', 'incomplete', 'approved', 'as_is' ), true ) ) || ( 'incomplete' === $next && 'incomplete' !== $current ) ) {
		$baseline = lfg_editorial_snapshot( $post );
		if ( is_wp_error( $baseline ) ) {
			return $baseline;
		}
		if ( ! lfg_editorial_store_meta( $post->ID, '_lfg_editorial_baseline', $baseline ) ) {
			return new WP_Error( 'storage', __( 'Impossible d’enregistrer le point de départ.', 'lfg-editorial-tools' ) );
		}
	}
	if ( $next !== $current ) {
		$next_record = $next . ( $record['delegate'] && in_array( $next, array( 'queued', 'review' ), true ) ? ':' . $record['delegate'] : '' );
		if ( in_array( $next, array( 'approved', 'as_is' ), true ) ) {
			// Qui a validé ou décidé le statu quo, et quand.
			$next_record = sprintf( '%s:%d:%d', $next, get_current_user_id(), time() );
		}
		if ( ! lfg_editorial_update_record( $post->ID, $previous, $next_record ) ) {
			return new WP_Error( 'transition', __( 'Le suivi a changé. Recharge la fiche.', 'lfg-editorial-tools' ) );
		}
		lfg_editorial_log_push( $post->ID, array( 'type' => 'state', 'from' => $current, 'to' => $next ) );
		if ( in_array( $next, array( 'unprocessed', 'incomplete', 'as_is' ), true ) || ( 'queued' === $next && ! $record['delegate'] ) ) {
			delete_post_meta( $post->ID, '_lfg_editorial_delegate_by' );
		}
		// Nouveau cycle de travail : le mémo de passage repart de zéro. Une fiche validée garde ses coches.
		if ( in_array( $next, array( 'queued', 'incomplete' ), true ) ) {
			delete_post_meta( $post->ID, '_lfg_editorial_memo' );
		}
	}
	$old_note = (string) get_post_meta( $post->ID, '_lfg_editorial_note', true );
	if ( ! lfg_editorial_text_changed( $old_note, $note ) ) {
		// Même texte aux retours à la ligne près : on garde le Retour enregistré et sa trace (auteur, date).
		$note = $old_note;
	}
	if ( lfg_editorial_text_changed( $old_note, $note ) ) {
		// Le journal lit l'auteur précédent avant que la trace soit remplacée.
		lfg_editorial_push_retour( $post->ID, $old_note, $note );
	}
	if ( ! lfg_editorial_store_text( $post->ID, '_lfg_editorial_note', $note ) ) {
		return new WP_Error( 'storage', __( 'Impossible d’enregistrer le suivi.', 'lfg-editorial-tools' ) );
	}
	if ( lfg_editorial_text_changed( $old_note, $note ) ) {
		lfg_editorial_log_push( $post->ID, array( 'type' => 'retour' ) );
	}
	if ( null !== $briefs && ! lfg_editorial_update_briefs( $post->ID, (string) ( $briefs['add'] ?? '' ), array_map( 'strval', (array) ( $briefs['remove'] ?? array() ) ) ) ) {
		return new WP_Error( 'storage', __( 'Impossible d’enregistrer les consignes.', 'lfg-editorial-tools' ) );
	}
	return true;
}

/**
 * Verrou « en cours par » : simple avertissement, posé quand un compte ouvre la fiche de suivi ou écrit par l'API,
 * et levé seul au bout de 30 minutes sans activité. Il n'empêche aucune écriture.
 */
function lfg_editorial_lock_ttl(): int {
	return 30 * MINUTE_IN_SECONDS;
}

/**
 * Verrou actif : ['user', 'since', 'time'], ou null s'il n'y en a pas ou s'il a expiré.
 */
function lfg_editorial_lock( int $post_id ): ?array {
	$lock = get_post_meta( $post_id, '_lfg_editorial_lock', true );
	if ( ! is_array( $lock ) || empty( $lock['user'] ) || (int) ( $lock['time'] ?? 0 ) + lfg_editorial_lock_ttl() < time() ) {
		return null;
	}
	return array( 'user' => (int) $lock['user'], 'since' => (int) ( $lock['since'] ?? $lock['time'] ), 'time' => (int) $lock['time'] );
}

/**
 * Pose ou prolonge le verrou du compte courant. Si un autre compte le tient encore, il le garde :
 * la fonction renvoie alors son verrou, pour l'avertissement ; sinon null.
 */
function lfg_editorial_touch_lock( int $post_id ): ?array {
	$user = get_current_user_id();
	if ( ! $user ) {
		return null;
	}
	$lock = lfg_editorial_lock( $post_id );
	if ( $lock && $lock['user'] !== $user ) {
		return $lock;
	}
	update_post_meta( $post_id, '_lfg_editorial_lock', array( 'user' => $user, 'since' => $lock ? $lock['since'] : time(), 'time' => time() ) );
	return null;
}

/**
 * Phrase de l'avertissement : « En cours par X depuis N minutes. »
 */
function lfg_editorial_lock_text( array $lock ): string {
	$minutes = max( 1, (int) round( ( time() - $lock['since'] ) / MINUTE_IN_SECONDS ) );
	/* translators: 1: account, 2: number of minutes. */
	return sprintf( _n( 'En cours par %1$s depuis %2$d minute.', 'En cours par %1$s depuis %2$d minutes.', $minutes, 'lfg-editorial-tools' ), lfg_editorial_account_label( $lock['user'] ), $minutes );
}

/**
 * Lève le verrou s'il appartient au compte courant (ou pour un administrateur).
 */
function lfg_editorial_release_lock( int $post_id ): bool {
	$lock = lfg_editorial_lock( $post_id );
	if ( ! $lock ) {
		delete_post_meta( $post_id, '_lfg_editorial_lock' );
		return true;
	}
	if ( $lock['user'] !== get_current_user_id() && ! current_user_can( 'manage_options' ) ) {
		return false;
	}
	return delete_post_meta( $post_id, '_lfg_editorial_lock' );
}
