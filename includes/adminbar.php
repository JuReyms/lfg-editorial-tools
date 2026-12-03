<?php
/**
 * Bouton « Suivi » dans la barre d'administration, sur un article public ou son écran de modification.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Article affiché : la page publique d'un article, ou son écran de modification dans l'administration.
 */
function lfg_editorial_adminbar_post(): ?WP_Post {
	if ( is_admin() ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'post' !== $screen->base || 'post' !== $screen->post_type ) {
			return null;
		}
		$post = get_post();
	} else {
		$post = is_singular( 'post' ) ? get_queried_object() : null;
	}
	return $post instanceof WP_Post ? $post : null;
}

add_action(
	'admin_bar_menu',
	static function ( WP_Admin_Bar $bar ): void {
		$post = lfg_editorial_adminbar_post();
		if ( ! $post || 'auto-draft' === $post->post_status || ! lfg_editorial_can_track( $post ) ) {
			return;
		}
		$label = lfg_editorial_states()[ lfg_editorial_record( $post->ID )['state'] ];
		$bar->add_node(
			array(
				'id'    => 'lfg-editorial-track',
				/* translators: %s: editorial state. */
				'title' => '<span class="ab-icon dashicons dashicons-clipboard" aria-hidden="true"></span><span class="ab-label">' . esc_html( sprintf( __( 'Suivi : %s', 'lfg-editorial-tools' ), $label ) ) . '</span>',
				'href'  => lfg_editorial_page_url( array( 'post' => $post->ID, 'task' => 'track' ) ),
				'meta'  => array(
					/* translators: %s: editorial state. */
					'title' => sprintf( __( 'Ouvrir la fiche de suivi éditorial (état : %s)', 'lfg-editorial-tools' ), $label ),
				),
			)
		);
	},
	80
);

/**
 * Alignement de l'icône, et bouton gardé en icône seule sur un écran étroit, où WordPress masque les ajouts.
 */
function lfg_editorial_adminbar_style(): void {
	if ( ! is_admin_bar_showing() || ! lfg_editorial_adminbar_post() ) {
		return;
	}
	wp_add_inline_style(
		'admin-bar',
		'#wpadminbar #wp-admin-bar-lfg-editorial-track .ab-icon{top:2px}' .
		'#wpadminbar #wp-admin-bar-lfg-editorial-track .ab-icon:before{content:"\f481";top:0}' .
		'@media screen and (max-width:782px){#wpadminbar li#wp-admin-bar-lfg-editorial-track{display:block}' .
		'#wpadminbar #wp-admin-bar-lfg-editorial-track>.ab-item{width:52px;padding:0;text-align:center}' .
		'#wpadminbar #wp-admin-bar-lfg-editorial-track .ab-label{display:none}' .
		'#wpadminbar #wp-admin-bar-lfg-editorial-track .ab-icon{margin:0;padding:0;width:52px;font:normal 32px/1 dashicons!important}' .
		'#wpadminbar #wp-admin-bar-lfg-editorial-track .ab-icon:before{top:3px}}'
	);
}
add_action( 'wp_enqueue_scripts', 'lfg_editorial_adminbar_style' );
add_action( 'admin_enqueue_scripts', 'lfg_editorial_adminbar_style' );
