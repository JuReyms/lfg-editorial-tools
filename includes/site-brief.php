<?php
/**
 * Consigne générale du site : les règles propres à ce site, valables pour toutes les fiches.
 * L'administrateur l'écrit dans la vue d'ensemble ; l'agent peut l'envoyer par l'API (POST site/brief).
 * Chaque version remplacée est gardée (10 au plus) et l'administrateur peut la restaurer.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Consigne générale : ['text' => …, 'user' => …, 'time' => …]. Texte vide tant qu'aucune n'est écrite.
 */
function lfg_editorial_site_brief(): array {
	$brief = get_option( 'lfg_editorial_site_brief', array() );
	return array(
		'text' => is_array( $brief ) ? (string) ( $brief['text'] ?? '' ) : '',
		'user' => is_array( $brief ) ? (int) ( $brief['user'] ?? 0 ) : 0,
		'time' => is_array( $brief ) ? (int) ( $brief['time'] ?? 0 ) : 0,
	);
}

/**
 * Versions précédentes, la plus récente en premier : ['id', 'text', 'user', 'time'].
 */
function lfg_editorial_site_brief_history(): array {
	$history = get_option( 'lfg_editorial_site_brief_history', array() );
	return array_values( array_filter( is_array( $history ) ? $history : array(), static fn( $entry ): bool => is_array( $entry ) && isset( $entry['id'], $entry['text'] ) ) );
}

function lfg_editorial_site_brief_history_limit(): int {
	return 10;
}

/**
 * Qui peut envoyer la consigne générale par l'API : l'administrateur et l'agent (les comptes qui tiennent aussi la liste du mémo).
 * Dans l'interface, le champ reste réservé à l'administrateur.
 */
function lfg_editorial_can_send_site_brief(): bool {
	return current_user_can( 'manage_options' ) || lfg_editorial_can_edit_memo_list();
}

/**
 * Remplace la consigne générale ; l'ancienne version passe à l'historique. Les droits sont vérifiés par l'appelant.
 */
function lfg_editorial_set_site_brief( string $text ): bool {
	$text = lfg_editorial_clean_text( $text );
	$current = lfg_editorial_site_brief();
	if ( $current['text'] === $text ) {
		return false;
	}
	if ( '' !== trim( $current['text'] ) ) {
		$history = lfg_editorial_site_brief_history();
		array_unshift( $history, array( 'id' => wp_generate_uuid4() ) + $current );
		update_option( 'lfg_editorial_site_brief_history', array_slice( $history, 0, lfg_editorial_site_brief_history_limit() ), false );
	}
	update_option( 'lfg_editorial_site_brief', array( 'text' => $text, 'user' => get_current_user_id(), 'time' => time() ), false );
	return true;
}

/**
 * Réglage de la vue d'ensemble (administrateurs) : la consigne, sa trace et ses versions précédentes.
 */
function lfg_editorial_render_site_brief_setting(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$brief = lfg_editorial_site_brief();
	$history = lfg_editorial_site_brief_history();
	$date = static fn( int $time ): string => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
	?>
	<h2><?php esc_html_e( 'Consigne générale du site', 'lfg-editorial-tools' ); ?></h2>
	<?php if ( '1' === lfg_editorial_request_string( $_GET, 'site_brief_saved' ) ) : ?>
		<div class="notice notice-success inline"><p><?php esc_html_e( 'Consigne générale enregistrée.', 'lfg-editorial-tools' ); ?></p></div>
	<?php elseif ( '1' === lfg_editorial_request_string( $_GET, 'site_brief_restored' ) ) : ?>
		<div class="notice notice-success inline"><p><?php esc_html_e( 'Version restaurée. La consigne remplacée est gardée dans les versions précédentes.', 'lfg-editorial-tools' ); ?></p></div>
	<?php endif; ?>
	<p class="description" id="lfg-editorial-site-brief-hint"><?php esc_html_e( 'Les règles propres à ce site, valables pour toutes les fiches : ton, ce qu’on ne touche pas, priorités. Elles s’affichent en haut de chaque fiche de suivi. L’agent les lit et peut les envoyer par l’API ; chaque version remplacée reste ci-dessous.', 'lfg-editorial-tools' ); ?></p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="lfg_editorial_site_brief">
		<?php wp_nonce_field( 'lfg_editorial_site_brief' ); ?>
		<label for="lfg-editorial-site-brief" class="screen-reader-text"><?php esc_html_e( 'Consigne générale du site', 'lfg-editorial-tools' ); ?></label>
		<textarea id="lfg-editorial-site-brief" name="site_brief" rows="8" class="large-text" maxlength="<?php echo esc_attr( (string) lfg_editorial_text_limit() ); ?>" aria-describedby="lfg-editorial-site-brief-hint"><?php echo esc_textarea( $brief['text'] ); ?></textarea>
		<?php if ( $brief['user'] && $brief['time'] ) : ?>
			<?php /* translators: 1: WordPress account, 2: date and time. */ ?>
			<p class="description lfg-editorial-trace"><?php echo esc_html( sprintf( __( 'Modifiée par %1$s le %2$s.', 'lfg-editorial-tools' ), lfg_editorial_account_label( $brief['user'] ), $date( $brief['time'] ) ) ); ?></p>
		<?php endif; ?>
		<?php submit_button( __( 'Enregistrer la consigne générale', 'lfg-editorial-tools' ) ); ?>
	</form>
	<?php if ( $history ) : ?>
		<details class="lfg-editorial-site-brief-history">
			<?php /* translators: %d: number of previous versions. */ ?>
			<summary><?php echo esc_html( sprintf( _n( '%d version précédente', '%d versions précédentes', count( $history ), 'lfg-editorial-tools' ), count( $history ) ) ); ?></summary>
			<ol>
				<?php foreach ( $history as $entry ) : ?>
					<li>
						<p class="lfg-editorial-trace">
							<?php /* translators: 1: WordPress account, 2: date and time. */ ?>
							<?php echo esc_html( sprintf( __( '%1$s, le %2$s', 'lfg-editorial-tools' ), lfg_editorial_account_label( (int) ( $entry['user'] ?? 0 ) ), $date( (int) ( $entry['time'] ?? 0 ) ) ) ); ?>
						</p>
						<div class="lfg-editorial-site-brief-version"><?php echo wp_kses_post( wpautop( esc_html( (string) $entry['text'] ) ) ); ?></div>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="lfg_editorial_site_brief_restore">
							<input type="hidden" name="version" value="<?php echo esc_attr( (string) $entry['id'] ); ?>">
							<?php wp_nonce_field( 'lfg_editorial_site_brief_restore' ); ?>
							<button type="submit" class="button button-small"><?php esc_html_e( 'Restaurer cette version', 'lfg-editorial-tools' ); ?></button>
						</form>
					</li>
				<?php endforeach; ?>
			</ol>
		</details>
	<?php endif; ?>
	<?php
}

add_action(
	'admin_post_lfg_editorial_site_brief',
	static function (): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Seul un administrateur peut modifier la consigne générale depuis le site.', 'lfg-editorial-tools' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'lfg_editorial_site_brief' );
		lfg_editorial_set_site_brief( lfg_editorial_request_string( $_POST, 'site_brief' ) );
		wp_safe_redirect( lfg_editorial_page_url( array( 'site_brief_saved' => 1 ) ) );
		exit;
	}
);

add_action(
	'admin_post_lfg_editorial_site_brief_restore',
	static function (): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Seul un administrateur peut restaurer une version de la consigne générale.', 'lfg-editorial-tools' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'lfg_editorial_site_brief_restore' );
		$id = sanitize_key( lfg_editorial_request_string( $_POST, 'version' ) );
		foreach ( lfg_editorial_site_brief_history() as $entry ) {
			if ( (string) $entry['id'] === $id ) {
				lfg_editorial_set_site_brief( (string) $entry['text'] );
				wp_safe_redirect( lfg_editorial_page_url( array( 'site_brief_restored' => 1 ) ) );
				exit;
			}
		}
		wp_die( esc_html__( 'Cette version n’existe plus.', 'lfg-editorial-tools' ), '', array( 'response' => 404, 'back_link' => true ) );
	}
);

/**
 * Vrai si la consigne générale a changé depuis la dernière fois que ce compte l'a vue.
 */
function lfg_editorial_site_brief_is_new(): bool {
	$brief = lfg_editorial_site_brief();
	return '' !== trim( $brief['text'] ) && $brief['time'] > (int) get_user_meta( get_current_user_id(), 'lfg_editorial_site_brief_seen', true );
}

/**
 * Bouton « Consigne générale » de la ligne du fil : il ouvre une fenêtre avec la consigne seule.
 * Un point rouge le signale quand la consigne a changé depuis la dernière fois que ce compte l'a ouverte.
 */
function lfg_editorial_render_site_brief_button(): void {
	$brief = lfg_editorial_site_brief();
	if ( '' === trim( $brief['text'] ) ) {
		return;
	}
	$new = lfg_editorial_site_brief_is_new();
	?>
	<details class="lfg-editorial-brief-pop<?php echo $new ? ' is-new' : ''; ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'lfg_editorial_brief_seen' ) ); ?>">
		<summary class="lfg-editorial-chip" title="<?php esc_attr_e( 'Consigne générale du site', 'lfg-editorial-tools' ); ?>">
			<span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
			<span class="lfg-editorial-chip-label lfg-editorial-chip-long"><?php esc_html_e( 'Consigne générale', 'lfg-editorial-tools' ); ?></span>
			<span class="lfg-editorial-chip-label lfg-editorial-chip-short" aria-hidden="true"><?php esc_html_e( 'Consigne', 'lfg-editorial-tools' ); ?></span>
			<?php if ( $new ) : ?>
				<span class="lfg-editorial-dot"><span class="screen-reader-text"><?php esc_html_e( 'Nouvelle version', 'lfg-editorial-tools' ); ?></span></span>
			<?php endif; ?>
		</summary>
		<div class="lfg-editorial-brief-pop-panel" role="dialog" aria-label="<?php esc_attr_e( 'Consigne générale du site', 'lfg-editorial-tools' ); ?>">
			<div class="lfg-editorial-brief-pop-head">
				<strong><?php esc_html_e( 'Consigne générale du site', 'lfg-editorial-tools' ); ?></strong>
				<?php if ( $brief['time'] ) : ?>
					<?php /* translators: %s: date of the last change. */ ?>
					<span class="lfg-editorial-site-brief-date"><?php echo esc_html( sprintf( __( 'mise à jour le %s', 'lfg-editorial-tools' ), wp_date( 'j M Y', $brief['time'] ) ) ); ?></span>
				<?php endif; ?>
				<button type="button" class="lfg-editorial-bar-icon lfg-editorial-pop-close" aria-label="<?php esc_attr_e( 'Fermer', 'lfg-editorial-tools' ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
			</div>
			<div class="lfg-editorial-site-brief-text"><?php echo wp_kses_post( wpautop( esc_html( $brief['text'] ) ) ); ?></div>
		</div>
	</details>
	<?php
}

// La consigne ouverte compte comme lue : le point rouge disparaît aux visites suivantes.
add_action(
	'wp_ajax_lfg_editorial_brief_seen',
	static function (): void {
		check_ajax_referer( 'lfg_editorial_brief_seen', 'nonce' );
		update_user_meta( get_current_user_id(), 'lfg_editorial_site_brief_seen', lfg_editorial_site_brief()['time'] );
		wp_send_json_success();
	}
);
