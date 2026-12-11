<?php
/**
 * Plugin Name:       Sabriel AI - AI Agent & Chatbot for Customer Support
 * Plugin URI:        https://sabrielagency.com/sabriel-ai-en/
 * Description:       AI chat assistant for your site: answers customers using your own price list, opening hours and tone of voice. Bring your own key for Gemini, OpenAI or Claude.
 * Version:           1.0.17
 * Requires at least: 6.8
 * Tested up to:      7.2
 * Requires PHP:      7.4
 * Author:            Sabriel Agency
 * Author URI:        https://sabrielagency.com/en/home-page-english/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sabriel-ai
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Two copies of Sabriel AI on the same site.
 * The complete edition can be installed in a folder of its own and declares the
 * same classes and functions as this one. If it is already running, this copy
 * declares nothing and does nothing: loading both would end in a fatal «Cannot
 * redeclare» error. The two editions share the same settings, so nothing is lost.
 * The rest of this file stays inside the «else» branch on purpose: a function
 * declared at the top level of a PHP file is registered when the file is compiled,
 * before any check runs, so a plain return here would not prevent the clash.
 */
if ( defined( 'SABRIEL_AI_VERSION' ) ) {
	return;
} else {

define( 'SABRIEL_AI_VERSION', '1.0.17' );

define( 'SABRIEL_AI_FILE', __FILE__ );
define( 'SABRIEL_AI_DIR', plugin_dir_path( __FILE__ ) );
define( 'SABRIEL_AI_URL', plugin_dir_url( __FILE__ ) );
define( 'SABRIEL_AI_BASENAME', plugin_basename( __FILE__ ) );

require_once SABRIEL_AI_DIR . 'includes/class-sabriel-base.php';
require_once SABRIEL_AI_DIR . 'includes/class-sabriel-loader.php';
require_once SABRIEL_AI_DIR . 'includes/class-sabriel-helpers.php';
require_once SABRIEL_AI_DIR . 'includes/class-sabriel-memoria.php';
require_once SABRIEL_AI_DIR . 'includes/class-sabriel-consumi.php';
require_once SABRIEL_AI_DIR . 'includes/class-sabriel-crypto.php';
require_once SABRIEL_AI_DIR . 'includes/class-sabriel-dettagli.php';
require_once SABRIEL_AI_DIR . 'includes/class-sabriel-orari.php';
require_once SABRIEL_AI_DIR . 'includes/class-sabriel-date-scritte.php';
require_once SABRIEL_AI_DIR . 'includes/modules/class-sabriel-module.php';
require_once SABRIEL_AI_DIR . 'includes/modules/class-module-dashboard.php';
require_once SABRIEL_AI_DIR . 'includes/modules/class-module-core.php';
require_once SABRIEL_AI_DIR . 'includes/modules/class-module-widget.php';
require_once SABRIEL_AI_DIR . 'includes/modules/class-module-traffico.php';
require_once SABRIEL_AI_DIR . 'includes/modules/class-module-status.php';
require_once SABRIEL_AI_DIR . 'includes/modules/class-module-settings.php';
require_once SABRIEL_AI_DIR . 'includes/modules/class-module-prezzi.php';
require_once SABRIEL_AI_DIR . 'includes/modules/class-module-branding.php';
require_once SABRIEL_AI_DIR . 'includes/ai-providers/class-sabriel-ai-provider.php';
require_once SABRIEL_AI_DIR . 'includes/ai-providers/class-sabriel-ai-provider-gemini.php';
require_once SABRIEL_AI_DIR . 'includes/ai-providers/class-sabriel-ai-provider-openai.php';
require_once SABRIEL_AI_DIR . 'includes/ai-providers/class-sabriel-ai-provider-claude.php';
require_once SABRIEL_AI_DIR . 'includes/modules/class-module-ai.php';
require_once SABRIEL_AI_DIR . 'includes/modules/class-module-contatto.php';
require_once SABRIEL_AI_DIR . 'includes/modules/class-module-chat.php';
require_once SABRIEL_AI_DIR . 'includes/modules/class-module-documentazione.php';

/*
 * ⚠ THERE IS NO load_plugin_textdomain() CALL IN THIS PLUGIN, ON PURPOSE, AND THIS IS WHY
 * "Requires at least" SAYS 6.8.
 *
 * Since WordPress 6.8, wp-settings.php reads the "Domain Path" header of every active
 * plugin and registers that folder with the textdomain registry itself, so the eight
 * translations shipped in /languages are found and loaded just in time with no call from
 * us. Before 6.8 that registration only happened through load_plugin_textdomain(), and
 * without it those translations would have died silently while the plugin still appeared
 * to work: which is exactly why the minimum was raised instead of keeping a discouraged
 * function around.
 *
 * If the minimum is ever lowered below 6.8, the call has to come back, or the site will
 * fall back to English with nothing to explain why.
 */

/*
 * ⚠ THERE IS NO 'change_locale' HANDLER EITHER, AND REMOVING IT WAS NOT OPTIONAL.
 *
 * The manual is exported in nine languages one after the other, so the locale really does
 * change mid-request. WordPress handles that by itself: WP_Locale_Switcher::load_translations()
 * unloads every loaded text domain with the "reloadable" flag set, and the new locale is
 * then loaded just in time.
 *
 * This plugin used to unload its own domain here as well, and that call did NOT pass the
 * reloadable flag: unload_textdomain( $domain ) marks the domain in $l10n_unloaded, which
 * permanently blocks just-in-time reloading. It went unnoticed only because the very next
 * line loaded the domain back by hand. With that line gone, the leftover unload silently
 * pinned every language to English: caught by the locale bench, not by reading the code.
 * If a handler is ever needed here again, it must pass true as the second argument.
 */

register_activation_hook( __FILE__, 'sabriel_ai_activate' );
function sabriel_ai_activate() {

	if ( false === get_option( Sabriel_Base::OPTION_KEY ) ) {
		add_option( Sabriel_Base::OPTION_KEY, Sabriel_Base::get_defaults() );
	}

	/* (fix 4, November 2026) the plugin's own memory (limit counters, proofs): see Sabriel_Memoria. If it fails here,
	   it tries again by itself on first use (an update does not go through this function). */
	Sabriel_Memoria::crea_tabella( true );
	/* (fix 10, December 2026) the table of the AI engine usage figures: see Sabriel_Consumi. As above: if it fails
	   here, it tries again by itself on first use. */
	Sabriel_Consumi::crea_tabella( true );

	set_transient( 'sabriel_ai_activation_redirect', true, DAY_IN_SECONDS );
}

register_deactivation_hook( __FILE__, 'sabriel_ai_deactivate' );
function sabriel_ai_deactivate() {

	wp_clear_scheduled_hook( Sabriel_Module_Core::CLEANUP_HOOK );
	wp_clear_scheduled_hook( Sabriel_Module_Core::CLEANUP_HOOK_LEGACY );

	wp_clear_scheduled_hook( 'sab_controllo_followup_lead' );
	/* (fix 9) the waiting chat summaries (Sabriel_Module_Contatto::consegna_in_attesa()): they leave now, before the plugin
	   goes off, and no conversation stays in the table; then the events are removed */
	Sabriel_Module_Contatto::spedisci_attese_prima_di_spegnere();
	wp_unschedule_hook( 'sabriel_ai_riepilogo_in_attesa' );
	wp_clear_scheduled_hook( 'sab_rinfresca_conoscenza' );
}

add_action( 'admin_init', 'sabriel_ai_maybe_redirect_to_wizard' );
function sabriel_ai_maybe_redirect_to_wizard() {
	if ( ! get_transient( 'sabriel_ai_activation_redirect' ) ) {
		return;
	}

	if ( ! current_user_can( 'manage_options' ) || isset( $_GET['activate-multi'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of which admin screen is being shown; nothing is saved, so there is no form to protect with a nonce.
		return;
	}
	if ( wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}

	delete_transient( 'sabriel_ai_activation_redirect' );

	wp_safe_redirect( admin_url( 'admin.php?page=sabriel-ai-wizard' ) );
	exit;
}

add_action( 'admin_menu', function() {
	global $submenu;
	if ( empty( $submenu['sabriel-ai'] ) ) {
		return;
	}
	$ordine_voluto = [

		'sabriel-ai',
		'sabriel-ai-wizard',
		'sabriel-ai-motore',
		'sabriel-ai-branding',
		'sabriel-ai-settings',
		'sabriel-ai-status',
		'sabriel-ai-docs',
		'sabriel-ai-prezzi',
	];
	$per_slug = [];
	foreach ( $submenu['sabriel-ai'] as $voce ) {
		$per_slug[ $voce[2] ] = $voce;
	}
	$riordinato = [];
	foreach ( $ordine_voluto as $slug ) {
		if ( isset( $per_slug[ $slug ] ) ) {
			$riordinato[] = $per_slug[ $slug ];
			unset( $per_slug[ $slug ] );
		}
	}

	foreach ( $per_slug as $voce ) {
		$riordinato[] = $voce;
	}
	$submenu['sabriel-ai'] = $riordinato; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- only this plugin's own submenu is reordered; no other part of $submenu is touched.
}, 999 );

add_action( 'admin_enqueue_scripts', 'sabriel_ai_stili_admin' );
function sabriel_ai_stili_admin() {
	wp_register_style( 'sabriel-ai-admin', false, [], SABRIEL_AI_VERSION );
	wp_enqueue_style( 'sabriel-ai-admin' );

	/* (November 2026) display:flex only where WordPress shows the submenu: on desktop (where a closed one sits off the
	   screen) and, on phones, when the item is open or tapped (the "selected" class). Before, it always applied, and on
	   phones a closed "Sabriel AI" left an empty black space as tall as all its items. */
	$css = '@media screen and (min-width:783px){#adminmenu #toplevel_page_sabriel-ai ul.wp-submenu{display:flex;flex-direction:column;}}'
		. '#adminmenu #toplevel_page_sabriel-ai.wp-has-current-submenu ul.wp-submenu,#adminmenu #toplevel_page_sabriel-ai.wp-menu-open ul.wp-submenu,'
		. '#adminmenu #toplevel_page_sabriel-ai.opensub ul.wp-submenu,#adminmenu #toplevel_page_sabriel-ai.selected ul.wp-submenu{display:flex;flex-direction:column;}'
		. '#adminmenu #toplevel_page_sabriel-ai ul.wp-submenu>li.wp-submenu-head{order:-2;}'
		. '#adminmenu #toplevel_page_sabriel-ai ul.wp-submenu>li:has(>a[href*="page=sabriel-ai-wizard"]){order:-1;}'
		/*
		 * Effetto passaggio del mouse sul pulsante che toglie una riga (listino,
		 * orari, pagine...). ⚠ Prima stava in onmouseover/onmouseout dentro il tag:
		 * erano JavaScript in linea, la stessa categoria che la revisione di
		 * WordPress.org ci aveva gia' fatto correggere altrove. Qui e' CSS accodato
		 * come si deve. !important perche' i colori di partenza sono nell'attributo
		 * style del pulsante, che di suo batte qualunque foglio di stile.
		 */
		. '.sab-riga-rimuovi:hover{background:#fee2e2!important;color:#b91c1c!important;}';


	wp_add_inline_style( 'sabriel-ai-admin', $css );
}

function sabriel_ai_run() {
	$loader = new Sabriel_Loader();

	$loader->register_module( new Sabriel_Module_Dashboard() );
	$loader->register_module( new Sabriel_Module_AI() );
	$loader->register_module( new Sabriel_Module_Branding() );
	$loader->register_module( new Sabriel_Module_Settings() );
	$loader->register_module( new Sabriel_Module_Prezzi() );
	$loader->register_module( new Sabriel_Module_Status() );
	$loader->register_module( new Sabriel_Module_Core() );
	$loader->register_module( new Sabriel_Module_Widget() );
	$loader->register_module( new Sabriel_Module_Traffico() );
	$loader->register_module( new Sabriel_Module_Contatto() );
	$loader->register_module( new Sabriel_Module_Chat() );
	$loader->register_module( new Sabriel_Module_Documentazione() );

	$loader->run();
}
add_action( 'switch_blog', [ 'Sabriel_Base', 'svuota_cache' ] );

add_action( 'plugins_loaded', 'sabriel_ai_run' );

add_filter( 'plugin_action_links_' . SABRIEL_AI_BASENAME, function ( $links ) {

	$url_premium = admin_url( 'admin.php?page=sabriel-ai-prezzi' );
	$links['sabriel-premium'] = '<a href="' . esc_url( $url_premium ) . '">' . esc_html__( 'Complete edition', 'sabriel-ai' ) . '</a>';
	return $links;
} );

Sabriel_Dettagli::init();

} // End of the «else» branch opened at the top of this file (see «Two copies of Sabriel AI on the same site»).
