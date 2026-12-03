<?php
/**
 * Mémo de passage : une liste de points à cocher, la même pour toutes les fiches, saisie par un administrateur.
 * Vide par défaut, pour que l'extension reste neutre sur un autre site.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Points du mémo, dans l'ordre : ['id', 'label', 'active'].
 */
function lfg_editorial_memo_items(): array {
	$items = get_option( 'lfg_editorial_memo_items', array() );
	return array_values( array_filter( is_array( $items ) ? $items : array(), static fn( $item ): bool => is_array( $item ) && ! empty( $item['id'] ) && '' !== trim( (string) ( $item['label'] ?? '' ) ) ) );
}

function lfg_editorial_memo_active(): array {
	return array_values( array_filter( lfg_editorial_memo_items(), static fn( array $item ): bool => ! empty( $item['active'] ) ) );
}

/**
 * Coches d'une fiche : identifiant du point => ['user', 'time'].
 */
function lfg_editorial_memo_checks( int $post_id ): array {
	$checks = get_post_meta( $post_id, '_lfg_editorial_memo', true );
	return is_array( $checks ) ? $checks : array();
}

/**
 * Avancement sur les points actifs : [cochés, total, libellés restants].
 */
function lfg_editorial_memo_progress( int $post_id ): array {
	$active = lfg_editorial_memo_active();
	$checks = lfg_editorial_memo_checks( $post_id );
	$missing = array();
	foreach ( $active as $item ) {
		if ( ! isset( $checks[ $item['id'] ] ) ) {
			$missing[] = (string) $item['label'];
		}
	}
	return array( count( $active ) - count( $missing ), count( $active ), $missing );
}

/**
 * Tout compte qui suit la fiche coche le mémo, quel que soit son état.
 */
function lfg_editorial_memo_can_edit( WP_Post $post ): bool {
	return lfg_editorial_can_track( $post );
}

function lfg_editorial_memo_mention( array $check ): string {
	if ( empty( $check['time'] ) ) {
		return '';
	}
	/* translators: 1: date and time, 2: WordPress account. */
	return sprintf( __( '%1$s, %2$s', 'lfg-editorial-tools' ), wp_date( 'd/m \à H\hi', (int) $check['time'] ), lfg_editorial_account_label( (int) ( $check['user'] ?? 0 ) ) );
}

/**
 * Bloc « Mémo de passage » de la fiche de suivi. Absent tant qu'aucun point n'est actif.
 */
function lfg_editorial_render_memo( WP_Post $post ): void {
	$active = lfg_editorial_memo_active();
	if ( ! $active ) {
		return;
	}
	$checks = lfg_editorial_memo_checks( $post->ID );
	[ $done, $total ] = lfg_editorial_memo_progress( $post->ID );
	$editable = lfg_editorial_memo_can_edit( $post );
	// Quand tous les points cochés l'ont été par le même compte à la même minute, une seule ligne le dit sous la liste.
	$mentions = array_values( array_unique( array_filter( array_map( 'lfg_editorial_memo_mention', $checks ) ) ) );
	$grouped = 1 === count( $mentions ) && count( $checks ) > 1;
	?>
	<fieldset id="lfg-editorial-memo-panel" class="lfg-editorial-panel lfg-editorial-memo" data-post="<?php echo esc_attr( (string) $post->ID ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'lfg_editorial_memo_' . $post->ID ) ); ?>">
		<legend class="lfg-editorial-text-head">
			<span class="lfg-editorial-text-label"><?php esc_html_e( 'Mémo de passage', 'lfg-editorial-tools' ); ?></span>
			<span class="lfg-editorial-memo-count" aria-live="polite"><?php echo esc_html( $done . '/' . $total ); ?></span>
		</legend>
		<ul class="lfg-editorial-memo-list">
			<?php foreach ( $active as $item ) : ?>
				<?php $check = $checks[ $item['id'] ] ?? null; ?>
				<li>
					<label>
						<input type="checkbox" value="<?php echo esc_attr( (string) $item['id'] ); ?>" <?php checked( null !== $check ); ?> <?php disabled( ! $editable ); ?>>
						<?php echo esc_html( (string) $item['label'] ); ?>
					</label>
					<span class="lfg-editorial-memo-by"><?php echo esc_html( $check && ! $grouped ? lfg_editorial_memo_mention( $check ) : '' ); ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php if ( $grouped ) : ?>
			<?php /* translators: %s: date and account of the checks. */ ?>
			<p class="lfg-editorial-memo-by lfg-editorial-memo-group"><?php echo esc_html( sprintf( __( 'Cochés le %s', 'lfg-editorial-tools' ), $mentions[0] ) ); ?></p>
		<?php endif; ?>
		<p class="description">
			<?php if ( $editable ) : ?>
				<?php esc_html_e( 'Chaque case s’enregistre au clic. Un point qui ne s’applique pas reste vide : le Retour dit pourquoi.', 'lfg-editorial-tools' ); ?>
				<button type="button" class="button-link lfg-editorial-memo-reset"><?php esc_html_e( 'Tout décocher', 'lfg-editorial-tools' ); ?></button>
			<?php else : ?>
				<?php esc_html_e( 'Le mémo est en lecture seule.', 'lfg-editorial-tools' ); ?>
			<?php endif; ?>
		</p>
	</fieldset>
	<?php
}

/**
 * Après un enregistrement : avertissement non bloquant qui nomme les points du mémo restés vides.
 */
function lfg_editorial_render_memo_warning( WP_Post $post, bool $short = false ): void {
	[ , , $missing ] = lfg_editorial_memo_progress( $post->ID );
	if ( ! $missing ) {
		return;
	}
	if ( $short ) {
		/* translators: %d: number of unchecked memo items. */
		$text = sprintf( _n( 'Mémo : %d point reste à cocher.', 'Mémo : %d points restent à cocher.', count( $missing ), 'lfg-editorial-tools' ), count( $missing ) );
		echo '<div class="notice notice-warning inline"><p>' . esc_html( $text ) . ' <button type="button" class="button-link lfg-editorial-details-open" data-target="lfg-editorial-memo-panel">' . esc_html__( 'Voir le mémo', 'lfg-editorial-tools' ) . '</button></p></div>';
		return;
	}
	/* translators: 1: post title, 2: list of unchecked memo items. */
	$text = sprintf( __( 'Mémo de « %1$s » : reste à cocher %2$s. Si un point ne s’applique pas, le Retour dit pourquoi.', 'lfg-editorial-tools' ), get_the_title( $post ), implode( ', ', array_map( static fn( string $label ): string => '« ' . $label . ' »', $missing ) ) );
	echo '<div class="notice notice-warning inline"><p>' . esc_html( $text ) . '</p></div>';
}

// Coche ou décoche au clic, ou remet tout à zéro, sans enregistrer le Retour.
add_action(
	'wp_ajax_lfg_editorial_memo',
	static function (): void {
		$post_id = absint( lfg_editorial_request_string( $_POST, 'post' ) );
		check_ajax_referer( 'lfg_editorial_memo_' . $post_id, 'nonce' );
		$post = $post_id ? get_post( $post_id ) : null;
		if ( ! $post || ! lfg_editorial_memo_can_edit( $post ) ) {
			wp_send_json_error( array( 'message' => __( 'Tu ne peux pas modifier le mémo de cette fiche.', 'lfg-editorial-tools' ) ), 403 );
		}
		$checks = lfg_editorial_memo_checks( $post_id );
		$item = sanitize_key( lfg_editorial_request_string( $_POST, 'item' ) );
		$mention = '';
		if ( 'reset' === lfg_editorial_request_string( $_POST, 'mode' ) ) {
			$checks = array();
		} elseif ( in_array( $item, array_column( lfg_editorial_memo_active(), 'id' ), true ) ) {
			if ( '1' === lfg_editorial_request_string( $_POST, 'checked' ) ) {
				$checks[ $item ] = array( 'user' => get_current_user_id(), 'time' => time() );
				$mention = lfg_editorial_memo_mention( $checks[ $item ] );
			} else {
				unset( $checks[ $item ] );
			}
		} else {
			wp_send_json_error( array( 'message' => __( 'Ce point n’existe plus. Recharge la fiche.', 'lfg-editorial-tools' ) ), 400 );
		}
		if ( $checks ) {
			update_post_meta( $post_id, '_lfg_editorial_memo', $checks );
		} else {
			delete_post_meta( $post_id, '_lfg_editorial_memo' );
		}
		[ $done, $total ] = lfg_editorial_memo_progress( $post_id );
		wp_send_json_success( array( 'count' => $done . '/' . $total, 'mention' => $mention ) );
	}
);

/**
 * Réglage de la liste, dans la vue d'ensemble (administrateurs).
 */
/**
 * La liste du mémo se tient à deux : l'administrateur et l'agent (tout compte qui modifie les articles des autres).
 */
function lfg_editorial_can_edit_memo_list(): bool {
	return current_user_can( 'edit_others_posts' );
}

/**
 * Enregistre la liste du mémo à partir de lignes ['id', 'label', 'active', 'delete', 'order'].
 * Sans « order », l'ordre des lignes est gardé. Renvoie la liste enregistrée.
 */
function lfg_editorial_save_memo_items( array $rows ): array {
	$known = array_column( lfg_editorial_memo_items(), 'id' );
	$items = array();
	foreach ( array_values( $rows ) as $index => $row ) {
		$label = is_array( $row ) ? mb_substr( sanitize_text_field( (string) ( $row['label'] ?? '' ) ), 0, 120 ) : '';
		if ( '' === $label || ! empty( $row['delete'] ) ) {
			continue;
		}
		// Un point garde son identifiant quand son libellé change : ses coches restent valables.
		$id = sanitize_key( (string) ( $row['id'] ?? '' ) );
		$items[] = array(
			'id'     => in_array( $id, $known, true ) ? $id : wp_generate_uuid4(),
			'label'  => $label,
			'active' => ! empty( $row['active'] ),
			'order'  => isset( $row['order'] ) ? (int) $row['order'] : $index + 1,
		);
	}
	usort( $items, static fn( array $a, array $b ): int => $a['order'] <=> $b['order'] );
	$items = array_map( static fn( array $item ): array => array_diff_key( $item, array( 'order' => true ) ), $items );
	if ( $items !== lfg_editorial_memo_items() ) {
		update_option( 'lfg_editorial_memo_items', $items, false );
		update_option( 'lfg_editorial_memo_by', array( 'user' => get_current_user_id(), 'time' => time() ), false );
	}
	return $items;
}

function lfg_editorial_render_memo_setting(): void {
	if ( ! lfg_editorial_can_edit_memo_list() ) {
		return;
	}
	$items = lfg_editorial_memo_items();
	// Une ligne vide pour ajouter un point ; le bouton « Ajouter un point » en ajoute d'autres (assets/admin.js).
	$rows = array_merge( $items, array( array( 'id' => '', 'label' => '', 'active' => true ) ) );
	$trace = get_option( 'lfg_editorial_memo_by', array() );
	?>
	<h2><?php esc_html_e( 'Mémo de passage', 'lfg-editorial-tools' ); ?></h2>
	<?php if ( '1' === lfg_editorial_request_string( $_GET, 'memo_saved' ) ) : ?>
		<div class="notice notice-success inline"><p><?php esc_html_e( 'Mémo enregistré.', 'lfg-editorial-tools' ); ?></p></div>
	<?php endif; ?>
	<p class="description" id="lfg-editorial-memo-hint"><?php esc_html_e( 'Les points à vérifier à chaque passage, les mêmes pour toutes les fiches. L’administrateur et l’agent peuvent les modifier. Exemple : « Étiquettes d’artistes et de lieu », « Fiche technique ». Tant qu’aucun point n’est actif, le mémo n’apparaît pas dans les fiches.', 'lfg-editorial-tools' ); ?></p>
	<?php if ( ! empty( $trace['user'] ) && ! empty( $trace['time'] ) ) : ?>
		<?php /* translators: 1: WordPress account, 2: date and time. */ ?>
		<p class="description lfg-editorial-trace"><?php echo esc_html( sprintf( __( 'Liste modifiée par %1$s le %2$s.', 'lfg-editorial-tools' ), lfg_editorial_account_label( (int) $trace['user'] ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $trace['time'] ) ) ); ?></p>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="lfg_editorial_memo_settings">
		<?php wp_nonce_field( 'lfg_editorial_memo_settings' ); ?>
		<table class="widefat striped lfg-editorial-memo-settings" aria-describedby="lfg-editorial-memo-hint">
			<thead><tr>
				<th scope="col"><?php esc_html_e( 'Ordre', 'lfg-editorial-tools' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Point', 'lfg-editorial-tools' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Actif', 'lfg-editorial-tools' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Supprimer', 'lfg-editorial-tools' ); ?></th>
			</tr></thead>
			<tbody>
				<?php foreach ( $rows as $index => $item ) : ?>
					<?php $new = '' === $item['id']; ?>
					<tr>
						<td><input type="number" name="memo[<?php echo esc_attr( (string) $index ); ?>][order]" value="<?php echo esc_attr( (string) ( $index + 1 ) ); ?>" min="1" class="small-text" aria-label="<?php esc_attr_e( 'Ordre du point', 'lfg-editorial-tools' ); ?>"></td>
						<td>
							<input type="hidden" name="memo[<?php echo esc_attr( (string) $index ); ?>][id]" value="<?php echo esc_attr( (string) $item['id'] ); ?>">
							<input type="text" name="memo[<?php echo esc_attr( (string) $index ); ?>][label]" value="<?php echo esc_attr( (string) $item['label'] ); ?>" maxlength="120" class="regular-text" placeholder="<?php echo esc_attr( $new ? __( 'Nouveau point', 'lfg-editorial-tools' ) : '' ); ?>" aria-label="<?php esc_attr_e( 'Libellé du point', 'lfg-editorial-tools' ); ?>">
						</td>
						<td><input type="checkbox" name="memo[<?php echo esc_attr( (string) $index ); ?>][active]" value="1" <?php checked( ! empty( $item['active'] ) ); ?> aria-label="<?php esc_attr_e( 'Point actif', 'lfg-editorial-tools' ); ?>"></td>
						<td><?php if ( ! $new ) : ?><input type="checkbox" name="memo[<?php echo esc_attr( (string) $index ); ?>][delete]" value="1" aria-label="<?php esc_attr_e( 'Supprimer ce point', 'lfg-editorial-tools' ); ?>"><?php endif; ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<p><button type="button" class="button lfg-editorial-memo-add" data-placeholder="<?php esc_attr_e( 'Nouveau point', 'lfg-editorial-tools' ); ?>"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e( 'Ajouter un point', 'lfg-editorial-tools' ); ?></button></p>
		<?php submit_button( __( 'Enregistrer le mémo', 'lfg-editorial-tools' ) ); ?>
	</form>
	<?php
}

add_action(
	'admin_post_lfg_editorial_memo_settings',
	static function (): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! lfg_editorial_can_edit_memo_list() ) {
			wp_die( esc_html__( 'Tu ne peux pas modifier la liste du mémo.', 'lfg-editorial-tools' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'lfg_editorial_memo_settings' );
		$rows = isset( $_POST['memo'] ) && is_array( $_POST['memo'] ) ? wp_unslash( $_POST['memo'] ) : array();
		lfg_editorial_save_memo_items( $rows );
		wp_safe_redirect( lfg_editorial_page_url( array( 'memo_saved' => 1 ) ) );
		exit;
	}
);
