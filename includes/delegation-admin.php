<?php
/**
 * Délégation générale et actions groupées dans Articles.
 */

defined( 'ABSPATH' ) || exit;

function lfg_editorial_delegation_accounts(): array {
	return array_filter(
		get_users( array( 'capability' => 'edit_posts', 'orderby' => 'display_name' ) ),
		static fn( WP_User $user ): bool => lfg_editorial_eligible_account( $user->ID )
	);
}

function lfg_editorial_render_global_delegation(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$selected = lfg_editorial_global_delegate();
	$accounts = lfg_editorial_delegation_accounts();
	?>
	<h2><?php esc_html_e( 'Autorisation de validation', 'lfg-editorial-tools' ); ?></h2>
	<?php if ( '1' === lfg_editorial_request_string( $_GET, 'delegation_saved' ) ) : ?>
		<div class="notice notice-success inline"><p><?php esc_html_e( 'Autorisation enregistrée.', 'lfg-editorial-tools' ); ?></p></div>
	<?php endif; ?>
	<p id="lfg-editorial-global-description"><?php esc_html_e( 'Le compte choisi peut valider les fiches à relire qu’il peut déjà modifier. Ce réglage est indépendant des délégations par fiche ou par lot.', 'lfg-editorial-tools' ); ?></p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="lfg_editorial_global">
		<?php wp_nonce_field( 'lfg_editorial_global' ); ?>
		<label for="lfg-editorial-global"><?php esc_html_e( 'Délégation générale', 'lfg-editorial-tools' ); ?></label>
		<select name="delegate" id="lfg-editorial-global" aria-describedby="lfg-editorial-global-description">
			<option value="0"><?php esc_html_e( 'Désactivée', 'lfg-editorial-tools' ); ?></option>
			<?php foreach ( $accounts as $account ) : ?>
				<option value="<?php echo esc_attr( (string) $account->ID ); ?>" <?php selected( $selected, $account->ID ); ?>><?php echo esc_html( lfg_editorial_account_label( $account->ID ) ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php submit_button( __( 'Enregistrer', 'lfg-editorial-tools' ) ); ?>
	</form>
	<h2><?php esc_html_e( 'Statu quo par l’agent', 'lfg-editorial-tools' ); ?></h2>
	<?php if ( '1' === lfg_editorial_request_string( $_GET, 'as_is_saved' ) ) : ?>
		<div class="notice notice-success inline"><p><?php esc_html_e( 'Réglage du Statu quo enregistré.', 'lfg-editorial-tools' ); ?></p></div>
	<?php endif; ?>
	<p id="lfg-editorial-as-is-description" class="description"><?php esc_html_e( 'Statu quo est ta décision. Allume ce réglage quand tu demandes à l’agent de poser un lot de Statu quo, puis éteins-le. L’agent peut toujours sortir une fiche du Statu quo pour la passe suivante.', 'lfg-editorial-tools' ); ?></p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="lfg_editorial_agent_as_is">
		<?php wp_nonce_field( 'lfg_editorial_agent_as_is' ); ?>
		<label><input type="checkbox" name="agent_as_is" value="1" <?php checked( lfg_editorial_agent_can_set_as_is() ); ?> aria-describedby="lfg-editorial-as-is-description"> <?php esc_html_e( 'L’agent peut poser Statu quo', 'lfg-editorial-tools' ); ?></label>
		<?php submit_button( __( 'Enregistrer', 'lfg-editorial-tools' ), 'secondary' ); ?>
	</form>
	<?php
}

add_action(
	'admin_post_lfg_editorial_agent_as_is',
	static function (): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Action réservée aux administrateurs.', 'lfg-editorial-tools' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'lfg_editorial_agent_as_is' );
		update_option( 'lfg_editorial_agent_as_is', '1' === lfg_editorial_request_string( $_POST, 'agent_as_is' ) ? 1 : 0, false );
		wp_safe_redirect( lfg_editorial_page_url( array( 'as_is_saved' => 1 ) ) );
		exit;
	}
);

add_action(
	'admin_post_lfg_editorial_global',
	static function (): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Action réservée aux administrateurs.', 'lfg-editorial-tools' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'lfg_editorial_global' );
		$value = lfg_editorial_request_string( $_POST, 'delegate' );
		if ( ! ctype_digit( $value ) ) {
			wp_die( esc_html__( 'Compte de délégation invalide.', 'lfg-editorial-tools' ), '', array( 'response' => 400 ) );
		}
		$result = lfg_editorial_set_global_delegate( (int) $value );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 400, 'back_link' => true ) );
		}
		wp_safe_redirect( lfg_editorial_page_url( array( 'delegation_saved' => 1 ) ) );
		exit;
	}
);

add_filter(
	'bulk_actions-edit-post',
	static function ( array $actions ): array {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return $actions;
		}
		$admin = current_user_can( 'manage_options' );
		// Une action par état, comme dans la fiche de suivi. Statu quo reste à l'administrateur ;
		// Validé ne passe que pour l'administrateur et les comptes délégués (contrôlé fiche par fiche).
		foreach ( lfg_editorial_states() as $state => $label ) {
			if ( 'unprocessed' === $state || ( 'as_is' === $state && ! $admin && ! lfg_editorial_agent_can_set_as_is() ) ) {
				continue;
			}
			/* translators: %s: editorial state. */
			$actions[ lfg_editorial_bulk_action_key( $state ) ] = sprintf( __( 'Passer à %s', 'lfg-editorial-tools' ), $label );
		}
		$actions[ lfg_editorial_bulk_action_key( 'unprocessed' ) ] = __( 'Remettre à Non traité', 'lfg-editorial-tools' );
		if ( ! $admin ) {
			return $actions;
		}
		foreach ( lfg_editorial_delegation_accounts() as $account ) {
			/* translators: %s: delegated account name. */
			$actions[ 'lfg_editorial_assign_' . $account->ID ] = sprintf( __( 'Déléguer la validation à %s (sans valider)', 'lfg-editorial-tools' ), lfg_editorial_account_label( $account->ID ) );
		}
		$actions['lfg_editorial_assign_0'] = __( 'Retirer les délégations de la sélection', 'lfg-editorial-tools' );
		return $actions;
	}
);

function lfg_editorial_handle_bulk_delegation( string $url, string $action, array $post_ids ): string {
	if ( ! current_user_can( 'manage_options' ) || ! preg_match( '/\Alfg_editorial_assign_(\d+)\z/', $action, $match ) ) {
		return $url;
	}
	$user_id = (int) $match[1];
	if ( $user_id && ! lfg_editorial_eligible_account( $user_id ) ) {
		return $url;
	}
	$saved = 0;
	$post_ids = array_unique( array_map( 'absint', $post_ids ) );
	foreach ( $post_ids as $post_id ) {
		$post = $post_id ? get_post( $post_id ) : null;
		if ( ! $post ) {
			continue;
		}
		$record = lfg_editorial_record( $post_id );
		if ( true === lfg_editorial_delegate( $post, $record['raw'], $user_id ) ) {
			++$saved;
		}
	}
	return add_query_arg( array( 'lfg_editorial_bulk' => $saved, 'lfg_editorial_skipped' => count( $post_ids ) - $saved ), $url );
}
add_filter( 'handle_bulk_actions-edit-post', 'lfg_editorial_handle_bulk_delegation', 10, 3 );

/**
 * Applique un état à une sélection et note pour chaque fiche ignorée la raison exacte.
 *
 * @param callable $eligible Reçoit la fiche et son suivi ; renvoie '' si elle est concernée, sinon la raison.
 * @return int[] Nombre de fiches enregistrées et ignorées.
 */
function lfg_editorial_bulk_apply( array $post_ids, string $next, callable $eligible ): array {
	$saved = 0;
	$report = array();
	$post_ids = array_unique( array_map( 'absint', $post_ids ) );
	foreach ( $post_ids as $post_id ) {
		$post = $post_id ? get_post( $post_id ) : null;
		if ( ! $post ) {
			/* translators: %d: post ID. */
			$report[] = sprintf( __( 'Fiche %d : introuvable.', 'lfg-editorial-tools' ), $post_id );
			continue;
		}
		$record = lfg_editorial_record( $post_id );
		$reason = $eligible( $post, $record );
		if ( '' === $reason ) {
			$result = lfg_editorial_save( $post, $record['raw'], $next, (string) get_post_meta( $post_id, '_lfg_editorial_note', true ) );
			if ( true === $result ) {
				++$saved;
				continue;
			}
			$reason = is_wp_error( $result ) ? $result->get_error_message() : __( 'enregistrement refusé.', 'lfg-editorial-tools' );
		}
		/* translators: 1: post title, 2: reason the post was skipped. */
		$report[] = sprintf( __( '« %1$s » : %2$s', 'lfg-editorial-tools' ), wp_strip_all_tags( $post->post_title ) ?: '#' . $post_id, $reason );
	}
	// Le détail passe par un transitoire : l'adresse de retour ne garde que les nombres.
	if ( $report ) {
		set_transient( 'lfg_editorial_bulk_report_' . get_current_user_id(), $report, 5 * MINUTE_IN_SECONDS );
	}
	return array( $saved, count( $post_ids ) - $saved );
}

/**
 * Raison commune : la fiche doit être publiée et dans l'un des états acceptés.
 */
function lfg_editorial_bulk_reason( WP_Post $post, array $record, array $states, bool $published = true ): string {
	if ( $published && 'publish' !== $post->post_status ) {
		$status = get_post_status_object( $post->post_status );
		/* translators: %s: WordPress post status, for example Draft. */
		return sprintf( __( 'pas publiée (%s).', 'lfg-editorial-tools' ), $status ? $status->label : $post->post_status );
	}
	if ( ! in_array( $record['state'], $states, true ) ) {
		/* translators: %s: editorial state. */
		return sprintf( __( 'état %s, non concerné.', 'lfg-editorial-tools' ), lfg_editorial_states()[ $record['state'] ] );
	}
	return '';
}

/**
 * Règle des administrateurs : en masse comme fiche par fiche. Une fiche est concernée si sa fiche de suivi accepte l'état visé.
 */
function lfg_editorial_bulk_target_reason( WP_Post $post, array $record, string $next ): string {
	$labels = lfg_editorial_states();
	if ( $next === $record['state'] ) {
		/* translators: %s: editorial state. */
		return sprintf( __( 'déjà %s.', 'lfg-editorial-tools' ), $labels[ $next ] );
	}
	if ( isset( lfg_editorial_available_states( $record, $post )[ $next ] ) ) {
		return '';
	}
	if ( in_array( $next, array( 'incomplete', 'as_is' ), true ) && 'publish' !== $post->post_status ) {
		return lfg_editorial_bulk_reason( $post, $record, array( $record['state'] ) );
	}
	/* translators: 1: current editorial state, 2: target editorial state. */
	return sprintf( __( 'passage de %1$s à %2$s impossible, même depuis la fiche de suivi.', 'lfg-editorial-tools' ), $labels[ $record['state'] ], $labels[ $next ] );
}

/**
 * Applique une action groupée d'état. Les administrateurs suivent la règle de la fiche de suivi ;
 * les autres comptes gardent les garde-fous propres à chaque action.
 */
function lfg_editorial_bulk_state( string $url, array $post_ids, string $next, callable $editor_rule, string $saved_key, string $skipped_key ): string {
	// Même règle pour tous : une fiche passe si sa fiche de suivi accepte l'état visé pour ce compte.
	$rule = static fn( WP_Post $post, array $record ): string => lfg_editorial_bulk_target_reason( $post, $record, $next );
	[ $saved, $skipped ] = lfg_editorial_bulk_apply( $post_ids, $next, $rule );
	return add_query_arg( array( $saved_key => $saved, $skipped_key => $skipped ), $url );
}

function lfg_editorial_handle_bulk_approval( string $url, string $action, array $post_ids ): string {
	if ( 'lfg_editorial_approve' !== $action || ! current_user_can( 'edit_posts' ) ) {
		return $url;
	}
	// Compte délégué : seulement les fiches À relire qu'il peut valider (contrôlé à l'enregistrement).
	return lfg_editorial_bulk_state( $url, $post_ids, 'approved', static fn( WP_Post $post, array $record ): string => lfg_editorial_bulk_reason( $post, $record, array( 'review' ), false ), 'lfg_editorial_approved', 'lfg_editorial_approval_skipped' );
}
add_filter( 'handle_bulk_actions-edit-post', 'lfg_editorial_handle_bulk_approval', 10, 3 );

function lfg_editorial_handle_bulk_incomplete( string $url, string $action, array $post_ids ): string {
	if ( 'lfg_editorial_incomplete' !== $action || ! current_user_can( 'edit_posts' ) ) {
		return $url;
	}
	// Éditeur : seules les fiches Non traité passent en masse, pour ne pas rouvrir par erreur un lot repris, relu ou validé.
	return lfg_editorial_bulk_state( $url, $post_ids, 'incomplete', static fn( WP_Post $post, array $record ): string => lfg_editorial_bulk_reason( $post, $record, array( 'unprocessed' ) ), 'lfg_editorial_incomplete', 'lfg_editorial_incomplete_skipped' );
}
add_filter( 'handle_bulk_actions-edit-post', 'lfg_editorial_handle_bulk_incomplete', 10, 3 );

/**
 * Clé d'action groupée d'un état. Incomplet et Validé gardent leurs clés, partagées avec les éditeurs.
 */
function lfg_editorial_bulk_action_key( string $state ): string {
	return array( 'incomplete' => 'lfg_editorial_incomplete', 'approved' => 'lfg_editorial_approve' )[ $state ] ?? 'lfg_editorial_to_' . $state;
}

function lfg_editorial_handle_bulk_to( string $url, string $action, array $post_ids ): string {
	if ( ! str_starts_with( $action, 'lfg_editorial_to_' ) || ! current_user_can( 'edit_posts' ) ) {
		return $url;
	}
	$state = substr( $action, strlen( 'lfg_editorial_to_' ) );
	// Statu quo reste une décision d'administrateur.
	if ( ! isset( lfg_editorial_states()[ $state ] ) || ( 'as_is' === $state && ! current_user_can( 'manage_options' ) && ! lfg_editorial_agent_can_set_as_is() ) ) {
		return $url;
	}
	$url = lfg_editorial_bulk_state( $url, $post_ids, $state, static fn(): string => '', 'lfg_editorial_to_saved', 'lfg_editorial_to_skipped' );
	return add_query_arg( 'lfg_editorial_to', $state, $url );
}
add_filter( 'handle_bulk_actions-edit-post', 'lfg_editorial_handle_bulk_to', 10, 3 );

/**
 * Message d'une action groupée lancée par un administrateur.
 */
function lfg_editorial_admin_bulk_text( string $state, int $saved, int $skipped ): string {
	/* translators: 1: number of posts changed, 2: editorial state, 3: number of skipped posts. */
	return sprintf( __( '%1$d fiche(s) passée(s) à %2$s, %3$d ignorée(s).', 'lfg-editorial-tools' ), $saved, lfg_editorial_states()[ $state ], $skipped );
}

/**
 * Message de retour d'une action groupée, avec la liste des fiches ignorées et leur raison.
 */
function lfg_editorial_bulk_notice( string $text ): void {
	$key = 'lfg_editorial_bulk_report_' . get_current_user_id();
	$report = get_transient( $key );
	delete_transient( $key );
	echo '<div class="notice notice-info"><p>' . esc_html( $text ) . '</p>';
	if ( is_array( $report ) && $report ) {
		echo '<p>' . esc_html__( 'Fiches ignorées :', 'lfg-editorial-tools' ) . '</p><ul class="ul-disc">';
		foreach ( array_slice( $report, 0, 20 ) as $line ) {
			echo '<li>' . esc_html( (string) $line ) . '</li>';
		}
		echo '</ul>';
		if ( count( $report ) > 20 ) {
			/* translators: %d: number of skipped posts not listed. */
			echo '<p>' . esc_html( sprintf( __( 'Et %d autre(s).', 'lfg-editorial-tools' ), count( $report ) - 20 ) ) . '</p>';
		}
	}
	echo '</div>';
}

add_filter(
	'removable_query_args',
	static fn( array $args ): array => array_merge(
		$args,
		array( 'lfg_editorial_bulk', 'lfg_editorial_skipped', 'lfg_editorial_approved', 'lfg_editorial_approval_skipped', 'lfg_editorial_incomplete', 'lfg_editorial_incomplete_skipped', 'lfg_editorial_to', 'lfg_editorial_to_saved', 'lfg_editorial_to_skipped' )
	)
);

add_action(
	'admin_notices',
	static function (): void {
		if ( 'edit-post' !== get_current_screen()?->id ) {
			return;
		}
		if ( isset( $_GET['lfg_editorial_approved'] ) && current_user_can( 'edit_posts' ) ) {
			$saved = absint( lfg_editorial_request_string( $_GET, 'lfg_editorial_approved' ) );
			$skipped = absint( lfg_editorial_request_string( $_GET, 'lfg_editorial_approval_skipped' ) );
			$text = lfg_editorial_admin_bulk_text( 'approved', $saved, $skipped );
			lfg_editorial_bulk_notice( $text );
		}
		if ( isset( $_GET['lfg_editorial_incomplete'] ) && current_user_can( 'edit_posts' ) ) {
			$saved = absint( lfg_editorial_request_string( $_GET, 'lfg_editorial_incomplete' ) );
			$skipped = absint( lfg_editorial_request_string( $_GET, 'lfg_editorial_incomplete_skipped' ) );
			$text = lfg_editorial_admin_bulk_text( 'incomplete', $saved, $skipped );
			lfg_editorial_bulk_notice( $text );
		}
		$to = lfg_editorial_request_string( $_GET, 'lfg_editorial_to' );
		if ( isset( lfg_editorial_states()[ $to ] ) && current_user_can( 'edit_posts' ) ) {
			lfg_editorial_bulk_notice( lfg_editorial_admin_bulk_text( $to, absint( lfg_editorial_request_string( $_GET, 'lfg_editorial_to_saved' ) ), absint( lfg_editorial_request_string( $_GET, 'lfg_editorial_to_skipped' ) ) ) );
		}
		if ( ! current_user_can( 'manage_options' ) || ! isset( $_GET['lfg_editorial_bulk'] ) ) {
			return;
		}
		$saved = absint( lfg_editorial_request_string( $_GET, 'lfg_editorial_bulk' ) );
		$skipped = absint( lfg_editorial_request_string( $_GET, 'lfg_editorial_skipped' ) );
		/* translators: 1: updated posts, 2: skipped posts. */
		$text = sprintf( __( 'Délégation traitée — %1$d fiche(s) enregistrée(s), %2$d ignorée(s). Seules les fiches à reprendre ou à relire sont éligibles.', 'lfg-editorial-tools' ), $saved, $skipped );
		echo '<div class="notice notice-info"><p>' . esc_html( $text ) . '</p></div>';
	}
);
