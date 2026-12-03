<?php
/**
 * Plugin Name:       LFG - Editorial Tools
 * Description:       Suivi éditorial des articles façon messagerie : consignes, Retours, états, mémo de passage et API REST pour les agents.
 * Version:           0.17.0
 * Requires at least: 6.9
 * Requires PHP:      8.1
 * Author:            La Ferme Graphique
 * Author URI:        https://www.lafermegraphique.fr/
 * Plugin URI:        https://github.com/JuReyms/lfg-editorial-tools
 * License:           GPL-2.0-or-later
 * Text Domain:       lfg-editorial-tools
 */

defined( 'ABSPATH' ) || exit;

// Une seule version, reprise par les fichiers CSS et JS pour que les navigateurs prennent la nouvelle copie.
const LFG_EDITORIAL_TOOLS_VERSION = '0.17.0';

// Le bouton de la barre d'administration sert aussi sur le site public : il lit l'état de la fiche.
require_once __DIR__ . '/includes/workflow.php';
require_once __DIR__ . '/includes/adminbar.php';
// Fonctions partagées par l'administration et l'API des agents.
require_once __DIR__ . '/includes/followup.php';
require_once __DIR__ . '/includes/memo.php';
require_once __DIR__ . '/includes/site-brief.php';
require_once __DIR__ . '/includes/queue.php';
require_once __DIR__ . '/includes/duplicate.php';
require_once __DIR__ . '/includes/roadmap.php';
require_once __DIR__ . '/includes/api.php';

if ( is_admin() ) {
	require_once __DIR__ . '/includes/admin.php';
	require_once __DIR__ . '/includes/upgrade.php';
	require_once __DIR__ . '/includes/delegation-admin.php';

	add_action( 'admin_enqueue_scripts', static function ( string $hook ): void {
		if ( 'index.php' === $hook || str_ends_with( $hook, '_page_lfg-editorial-tools' ) || ( 'edit.php' === $hook && 'edit-post' === get_current_screen()?->id ) ) {
			wp_enqueue_style( 'lfg-editorial-tools-admin', plugins_url( 'assets/admin.css', __FILE__ ), array(), LFG_EDITORIAL_TOOLS_VERSION );
		}
		// Bouton « Insérer la date » de la fiche de suivi.
		if ( str_ends_with( $hook, '_page_lfg-editorial-tools' ) ) {
			wp_enqueue_script( 'lfg-editorial-tools-admin', plugins_url( 'assets/admin.js', __FILE__ ), array(), LFG_EDITORIAL_TOOLS_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		}
	} );
}
