<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sabriel_Module_Documentazione extends Sabriel_Module {

	private $in_export = false;

	/* Language of the exported file, for the product page behind the buy buttons (Sabriel_Module_Prezzi::url_pagina_prodotto()). */
	private $lingua_export = '';

	public function get_id() {
		return 'documentazione';
	}

	public function register_hooks() {
		add_action( 'admin_menu', [ $this, 'add_submenu' ], 37 );
		add_action( 'admin_post_sabriel_ai_export_doc', [ $this, 'scarica_export_html' ] );
		add_action( 'admin_init', [ $this, 'testo_privacy_suggerito' ] );
	}

	public function scarica_export_html() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Access denied', 'sabriel-ai' ) );
		}
		check_admin_referer( 'sabriel_ai_export_doc' );

		$validi = array_values( Sabriel_Module_Settings::lingue_locali() );

		/* The language picked in the plugin's panel language selector lives in its own
		   user meta: get_user_locale() alone returns the WordPress profile language. */
		$sab_scelta  = (string) get_user_meta( get_current_user_id(), Sabriel_Module_Settings::META_LINGUA_PANNELLO, true );
		$sab_base    = '' !== $sab_scelta ? $sab_scelta : get_user_locale();
		$predefinito = in_array( $sab_base, $validi, true ) ? $sab_base : 'en_US';
		$loc         = isset( $_GET['loc'] ) ? sanitize_text_field( wp_unslash( $_GET['loc'] ) ) : $predefinito;
		if ( ! in_array( $loc, $validi, true ) ) {
			$loc = $predefinito;
		}

		$html = $this->genera_export_html( $loc );
		$this->in_export     = false;
		$this->lingua_export = '';
		$nome = 'documentation-sabriel-ai-' . strtolower( substr( $loc, 0, 2 ) ) . '-' . SABRIEL_AI_VERSION . '.html';

		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $nome . '"' );
		header( 'Content-Length: ' . strlen( $html ) );
		/*
		 * ⚠ THE ONLY UNESCAPED OUTPUT LEFT IN THE PLUGIN, AND IT CANNOT BE ANYTHING ELSE.
		 * This is not output on a page: it is a complete HTML document being sent as a
		 * file download (see the Content-Disposition header above). Running it through
		 * an escaping function would turn the document into a page of visible tags, and
		 * there is no context-appropriate escaper for "a whole HTML file". Every value
		 * inside it is escaped where the document is assembled, in genera_export_html().
		 */
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- complete HTML document served as a file download; escaped where it is assembled. See the note above.
		exit;
	}

	/**
	 * Suggested text for the site's privacy policy (WordPress: Settings, Privacy, policy guide).
	 * It only offers a text to the owner: nothing is added to any published page by itself.
	 */
	public function testo_privacy_suggerito() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$sab_testo = '<p>' . esc_html__( 'This site uses Sabriel AI to answer questions in the chat window. What you write in the chat, the files you attach and the first name you give are sent to the artificial intelligence service chosen by the site owner (Google Gemini, OpenAI or Anthropic Claude), which processes them to generate the answers under its own terms.', 'sabriel-ai' ) . '</p>'
			. '<p>' . esc_html__( 'Your name, your email address and your past conversations are kept in your own browser, not in the database of this site. When the conversation ends (you close the chat, you stay five minutes without writing or you leave the page), a summary of the conversation is emailed to you and to the site owner. If you leave the page without closing the chat, the summary waits on this site until it is sent, usually about five minutes, and is then deleted.', 'sabriel-ai' ) . '</p>'
			. '<p>' . esc_html__( 'To count visits and to stop abuse, the chat builds a short code from technical characteristics of your browser, such as its language, the screen size and the time zone. No cookie is written and the code does not leave this site.', 'sabriel-ai' ) . '</p>'
			. '<p>' . esc_html__( 'If you use the microphone, your browser turns your voice into text, usually on the servers of the company that makes the browser. If you tap the WhatsApp button, the prepared message reaches WhatsApp only when you send it.', 'sabriel-ai' ) . '</p>';
		wp_add_privacy_policy_content( 'Sabriel AI', wp_kses_post( $sab_testo ) );
	}

	public function add_submenu() {
		add_submenu_page(
			'sabriel-ai',
			__( 'Documentation', 'sabriel-ai' ),
			__( 'Documentation', 'sabriel-ai' ),
			'manage_options',
			'sabriel-ai-docs',
			[ $this, 'render_page' ]
		);
	}

	private function css_condiviso() {
		return '
		.sab-doc-wrap{display:flex;gap:0;align-items:flex-start;max-width:1400px}
		.sab-doc-nav-col{position:sticky;top:48px;width:260px;flex-shrink:0;align-self:flex-start;max-height:calc(100vh - 80px);overflow-y:auto;border-radius:10px 0 0 10px}
		.sab-doc-nav{width:100%;box-sizing:border-box;background:#fff;border:1px solid #e5e5e5;border-radius:10px 0 0 10px;padding:18px 8px}
		.sab-doc-nav a{display:block;padding:7px 14px;font-size:13px;color:#444;text-decoration:none;border-radius:7px;line-height:1.4}
		.sab-doc-nav a:hover{background:#f0f5ff;color:#1461CC}
		.sab-doc-nav a.sab-doc-nav-sezione{font-weight:700;color:#111;margin-top:10px;font-size:13.5px}
		.sab-doc-nav a.sab-doc-nav-sotto{padding-left:26px;font-size:12.5px;color:#666}
		.sab-doc-main{flex:1;min-width:0;padding:0 0 60px 36px}
		.sab-doc-sezione{scroll-margin-top:30px;margin-bottom:56px;padding-bottom:8px;border-bottom:1px solid #eee}
		.sab-doc-sezione:last-child{border-bottom:none}
		.sab-doc-sezione h1{font-size:26px;margin:0 0 6px;color:#111;display:flex;align-items:center;gap:10px}
		.sab-doc-sezione > p.sab-doc-intro{color:#666;font-size:14px;margin:0 0 26px;max-width:680px;line-height:1.6}
		.sab-doc-voce{scroll-margin-top:30px;margin:30px 0}
		.sab-doc-voce h2{font-size:17px;margin:0 0 8px;color:#1461CC}
		.sab-doc-voce .sab-doc-percorso{font-size:12px;color:#999;font-style:italic;margin-bottom:10px}
		.sab-doc-voce p{font-size:13.5px;line-height:1.65;color:#333;max-width:680px;margin:0 0 10px}
		.sab-doc-voce p strong{color:#111}
		.sab-doc-live{background:#fafbfc;border:1px solid #e8e8e8;border-radius:12px;padding:22px;margin:14px 0 18px;max-width:680px}
		.sab-doc-live-label{font-size:10.5px;text-transform:uppercase;letter-spacing:.05em;color:#aaa;font-weight:700;margin-bottom:14px}
		.sab-doc-tip{background:#eff6ff;border:1px solid #bfdbfe;color:#1e3a5f;font-size:13px;padding:12px 16px;border-radius:8px;margin:10px 0;max-width:680px;line-height:1.55}
		.sab-doc-warn{background:#fffbeb;border:1px solid #fde68a;color:#78350f;font-size:13px;padding:12px 16px;border-radius:8px;margin:10px 0;max-width:680px;line-height:1.55}
		.sabdoc-toggle{position:relative;display:inline-block;width:42px;height:24px;flex-shrink:0}
		.sabdoc-toggle input{opacity:0;width:0;height:0;position:absolute}
		.sabdoc-toggle-slider{position:absolute;cursor:pointer;top:0;left:0;right:0;bottom:0;background:#d5d5d5;border-radius:24px;transition:background .2s}
		.sabdoc-toggle-slider:before{position:absolute;content:"";height:18px;width:18px;left:3px;top:3px;background:#fff;border-radius:50%;transition:transform .2s;box-shadow:0 1px 3px rgba(0,0,0,.25)}
		.sabdoc-toggle input:checked + .sabdoc-toggle-slider{background:#1461CC}
		.sabdoc-toggle input:checked + .sabdoc-toggle-slider:before{transform:translateX(18px)}
		.sabdoc-toggle-row{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:14px 16px;background:#fff;border-radius:10px;border:1px solid #eee}
		.sabdoc-chat-frame{background:#f0f2f5;border-radius:14px;padding:16px;max-width:340px}
		.sabdoc-chat-bubble-bot{background:#fff;border-radius:14px 14px 14px 3px;padding:10px 14px;font-size:12.5px;color:#222;margin-bottom:8px;max-width:80%;box-shadow:0 1px 2px rgba(0,0,0,.06)}
		.sabdoc-chat-bubble-user{background:#1461CC;color:#fff;border-radius:14px 14px 3px 14px;padding:10px 14px;font-size:12.5px;margin-bottom:8px;max-width:80%;margin-left:auto}
		.sabdoc-badge-verde{display:inline-flex;align-items:center;gap:5px;background:#e8f8ee;color:#1a7d3a;font-size:12px;font-weight:700;padding:4px 11px;border-radius:20px}
		.sabdoc-badge-rossa{display:inline-flex;align-items:center;gap:5px;background:#fdeeee;color:#b91c1c;font-size:12px;font-weight:700;padding:4px 11px;border-radius:20px}
		.sabdoc-color-swatch{display:inline-block;width:34px;height:34px;border-radius:8px;border:2px solid #fff;box-shadow:0 0 0 1.5px #ddd;vertical-align:middle;margin-right:8px}
		.sabdoc-pill-pro{display:inline-flex;align-items:center;justify-content:center;gap:4px;background:#1461CC;color:#fff;font-size:10px;font-weight:800;padding:5px 11px;border-radius:20px}
		.sab-doc-banner{background:linear-gradient(135deg,#0d0d0d 0%,#1a1a2e 100%);border-radius:14px;padding:36px 40px;margin-bottom:6px;position:relative;overflow:hidden}
		.sab-doc-banner:before{content:"";position:absolute;top:-40px;right:-40px;width:220px;height:220px;border-radius:50%;background:radial-gradient(circle,rgba(20,97,204,.35) 0%,transparent 70%)}
		.sab-doc-banner-badge{display:inline-flex;align-items:center;gap:8px;background:rgba(255,255,255,.1);color:#9CC3F0;font-size:12px;font-weight:700;padding:6px 14px;border-radius:20px;margin-bottom:14px;letter-spacing:.02em;line-height:1}
		.sab-doc-banner h1{color:#fff;font-size:32px;margin:0 0 8px;font-weight:800}
		.sab-doc-banner p{color:#cbd5e1;font-size:14px;margin:0;max-width:560px;line-height:1.6}
		.sab-doc-banner p+p{margin-top:10px}
		.sab-doc-lang-switch{position:absolute;top:32px;right:36px}
		.sab-doc-lang-btn{display:flex;align-items:center;gap:8px;background:rgba(255,255,255,.12);color:#fff;border:1px solid rgba(255,255,255,.2);border-radius:8px;padding:8px 12px;font-size:12.5px;cursor:pointer;font-family:inherit}
		.sab-doc-lang-panel{position:absolute;top:calc(100% + 6px);right:0;background:#fff;border-radius:10px;box-shadow:0 8px 26px rgba(0,0,0,.18);padding:6px;min-width:190px;max-height:280px;overflow-y:auto;z-index:50}
		.sab-doc-lang-panel a{display:flex;align-items:center;gap:9px;padding:8px 10px;border-radius:7px;color:#222;text-decoration:none;font-size:13px}
		.sab-doc-lang-panel a:hover{background:#f0f5ff}
		' . $this->css_telefono();
	}

	/*
	 * ⚠ THE DOCUMENTATION ON A PHONE. Everything here sits inside @media (max-width:860px):
	 * above that width the page stays IDENTICAL to before, pixel for pixel (checked with
	 * before and after screenshots). Do NOT move rules out of the @media blocks.
	 * Why it was needed: the index column is a fixed 260px wide and stayed next to the text
	 * on phones too; on a 390px screen the text was left with 74px, one word per line.
	 * On a phone the index becomes an «Index» bar that stays at the top and opens with a tap
	 * (button and script in render_indice()), and the text takes the full width.
	 * The .wp-admin rules are only for the page in the dashboard, where the black WordPress
	 * bar at the top is fixed between 601 and 860px (32px above 782, 46px below).
	 * Same rules and same 860px limit as the paid edition.
	 * On a phone the plans sit one under the other, so the Monthly / Annual / One-time
	 * choice of the plans table (Sabriel_Module_Prezzi, class sab-piani-cicli) stays stuck
	 * at the top while the plans of that table scroll by, then leaves with the table:
	 * prices can be compared without scrolling back up. It goes UNDER the «Index» bar,
	 * which is already stuck there: bar position + 48px of bar + 8px of space (export
	 * and below 600px 8+48+8 = 64; dashboard 40+56 = 96 between 783 and 860, 54+56 = 110
	 * between 601 and 782). If the bar height changes, these numbers change too. The
	 * holder spans the full width but only the pill in it takes taps (pointer-events),
	 * so the content passing under its empty sides stays clickable.
	 * Sample row of the Opening hours (.sab-doc-orari): on Android phones the time field is
	 * not 53px wide as on a computer but 10em (about 125px, set by the browser). With the
	 * columns 110px auto 1fr 1fr the row could not get narrower than 476px and the page
	 * scrolled sideways, with a lot of empty space. Below 600px it becomes two rows of two
	 * (day and «Open», then the two times) and the time fields shrink into their column.
	 * Desktop Chromium does not show it: test it with the time field 10em wide.
	 */
	private function css_telefono() {
		return '
		@media (max-width:860px){
		.sab-doc-wrap{display:block}
		.sab-doc-nav-col{position:sticky;top:8px;z-index:30;width:auto;max-height:none;overflow:visible;margin:0 0 28px;border-radius:12px}
		.wp-admin .sab-doc-nav-col{top:40px}
		.sab-doc-indice-btn{display:flex !important;align-items:center;gap:10px;width:100%;box-sizing:border-box;margin:0;padding:13px 16px;background:#fff;border:1px solid #e5e5e5;border-radius:12px;box-shadow:0 4px 14px rgba(15,23,42,.08);font-family:inherit;font-size:15px;font-weight:700;line-height:1.3;color:#111;text-align:left;cursor:pointer}
		.sab-doc-indice-btn span{flex:1}
		.sab-doc-indice-btn svg{flex-shrink:0;color:#1461CC}
		.sab-doc-indice-freccia{transition:transform .2s}
		.sab-doc-indice-aperto .sab-doc-indice-freccia{transform:rotate(180deg)}
		.sab-doc-nav{display:none;position:absolute;top:calc(100% + 6px);left:0;right:0;max-height:calc(100vh - 110px);max-height:calc(100dvh - 90px);overflow-y:auto;overscroll-behavior:contain;border-radius:12px;padding:8px 6px 12px;box-shadow:0 14px 36px rgba(15,23,42,.18)}
		.sab-doc-indice-aperto .sab-doc-nav{display:block}
		.sab-doc-nav a{padding:9px 12px;font-size:14px}
		.sab-doc-nav a.sab-doc-nav-sezione{font-size:14.5px;margin-top:6px}
		.sab-doc-nav a.sab-doc-nav-sotto{padding-left:24px;font-size:13.5px}
		.sab-doc-main{padding:0 0 40px;overflow-wrap:break-word}
		.sab-doc-sezione,.sab-doc-voce{scroll-margin-top:76px}
		.wp-admin .sab-doc-sezione,.wp-admin .sab-doc-voce{scroll-margin-top:110px}
		.sab-doc-sezione{margin-bottom:44px}
		.sab-doc-sezione h1{font-size:22px;line-height:1.3}
		.sab-doc-sezione > p.sab-doc-intro{font-size:14.5px;margin-bottom:20px}
		.sab-doc-voce{margin:26px 0}
		.sab-doc-voce h2{line-height:1.35}
		.sab-doc-voce p{font-size:14.5px}
		.sab-doc-live{padding:16px;margin:12px 0 16px}
		.sab-doc-live input{min-width:0}
		.sab-doc-tip,.sab-doc-warn{font-size:13.5px;padding:12px 14px}
		.sab-doc-banner{padding:26px 22px}
		.sab-doc-banner h1{font-size:26px;line-height:1.2}
		.sab-doc-main .sab-piani .sab-piani-cicli{position:sticky;top:64px;z-index:5;pointer-events:none}
		.sab-doc-main .sab-piani .sab-piani-cicli > div{pointer-events:auto;box-shadow:0 4px 14px rgba(15,23,42,.08)}
		.wp-admin .sab-doc-main .sab-piani .sab-piani-cicli{top:96px}
		}
		@media (max-width:782px){.wp-admin .sab-doc-nav-col{top:54px}.wp-admin .sab-doc-main .sab-piani .sab-piani-cicli{top:110px}}
		@media (max-width:600px){.wp-admin .sab-doc-nav-col{top:8px}.wp-admin .sab-doc-sezione,.wp-admin .sab-doc-voce{scroll-margin-top:76px}.wp-admin .sab-doc-main .sab-piani .sab-piani-cicli{top:64px}.sab-doc-orari{grid-template-columns:repeat(2,minmax(0,1fr)) !important}.sab-doc-orari input[type=time]{width:100%;min-width:0;box-sizing:border-box}}
		';
	}

	private function live_motori_ai() {
		if ( ! class_exists( 'Sabriel_Module_AI' ) ) {
			return '';
		}
		$attivo = Sabriel_Module_AI::provider_attivo();
		$html   = '<div style="display:flex;gap:10px;flex-wrap:wrap">';
		foreach ( Sabriel_Module_AI::PROVIDERS as $slug => $info ) {
			/* (DO5) In the exported file (see genera_export_html()) the example is neutral: the file is
			   published outside the site, so it does not say which engine this site runs on
			   or which keys are saved. */
			$e_attivo = ! $this->in_export && ( $slug === $attivo );
			$grezza   = (string) get_option( $info[1], '' );
			$leggibile = '' !== $grezza && class_exists( 'Sabriel_Crypto' ) && '' !== (string) Sabriel_Crypto::decrypt( $grezza );
			if ( $leggibile ) {
				$stato = __( 'Key saved', 'sabriel-ai' );
			} elseif ( '' !== $grezza ) {
				$stato = __( 'Key unreadable', 'sabriel-ai' );
			} else {
				$stato = __( 'No key', 'sabriel-ai' );
			}
			$html .= '<div style="flex:1;min-width:150px;border:' . ( $e_attivo ? '2px solid #1461CC;background:#f0f5ff' : '1.5px solid #e0e0e0' ) . ';border-radius:10px;padding:12px;text-align:center">'
				. '<div style="font-weight:700;font-size:13px;color:' . ( $e_attivo ? '#111' : '#999' ) . '">' . esc_html( $info[0] ) . '</div>'
				. ( $e_attivo ? '<div style="font-size:11px;color:#1461CC;margin-top:4px">&#10003; ' . esc_html__( 'active', 'sabriel-ai' ) . '</div>' : '' )
				. ( $this->in_export ? '' : '<div style="font-size:10.5px;color:#888;margin-top:4px">' . esc_html( $stato ) . '</div>' )
				. '</div>';
		}
		return $html . '</div>';
	}

	private function live_toggle( $etichetta, $acceso = true ) {
		return '<div class="sabdoc-toggle-row"><span style="font-size:13.5px;font-weight:600;color:#111">' . esc_html( $etichetta ) . '</span><span class="sabdoc-toggle"><input type="checkbox" ' . ( $acceso ? 'checked' : '' ) . ' disabled><span class="sabdoc-toggle-slider"></span></span></div>';
	}

	private function live_chat_esempio( $msg_bot, $msg_utente ) {
		return '<div class="sabdoc-chat-frame"><div class="sabdoc-chat-bubble-bot">' . esc_html( $msg_bot ) . '</div><div class="sabdoc-chat-bubble-user">' . esc_html( $msg_utente ) . '</div></div>';
	}

	private function live_colori( $colori ) {
		$html = '<div>';
		foreach ( $colori as $nome => $hex ) {
			$html .= '<div style="display:inline-block;text-align:center;margin-right:18px"><span class="sabdoc-color-swatch" style="background:' . esc_attr( $hex ) . '"></span><div style="font-size:11px;color:#888;margin-top:4px">' . esc_html( $nome ) . '</div></div>';
		}
		return $html . '</div>';
	}

	private function con_lingua( $loc, $render ) {
		global $l10n;
		$originale = isset( $l10n['sabriel-ai'] ) ? $l10n['sabriel-ai'] : null;
		$switched  = ( $loc && $loc !== determine_locale() ) ? switch_to_locale( $loc ) : false;

		if ( ! class_exists( 'MO' ) ) {
			require_once ABSPATH . WPINC . '/pomo/mo.php';
		}
		$mo = new MO();
		if ( 'en_US' !== $loc ) {
			$mofile = SABRIEL_AI_DIR . 'languages/sabriel-ai-' . $loc . '.mo';
			if ( is_readable( $mofile ) ) {
				$mo->import_from_file( $mofile );
			}
		}

		$l10n['sabriel-ai'] = $mo; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- only this plugin's own entry in $l10n is swapped, and it is put back a few lines below.

		$render();

		if ( null !== $originale ) {
			$l10n['sabriel-ai'] = $originale; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restores this plugin's original $l10n entry.
		} else {
			unset( $l10n['sabriel-ai'] );
		}
		if ( $switched ) {
			restore_previous_locale();
		}
	}

	/**
	 * Build the standalone HTML file the owner downloads and publishes elsewhere.
	 *
	 * ⚠ WHAT THIS RETURNS IS NOT A WORDPRESS PAGE. It is a single self-contained
	 * .html file that leaves the site and is opened on its own, so there is no
	 * wp_head() to enqueue into and its styling has to travel inside the file.
	 * The page frame, styling included, therefore lives in the template
	 * templates/documentazione-export.html and not in any PHP file: nothing here
	 * is ever printed on a WordPress screen. Everything this plugin does print on
	 * an actual admin screen goes through Sabriel_Base::stile_inline_da() and
	 * Sabriel_Base::script_inline_da() instead.
	 */
	private function genera_export_html( $loc ) {
		$this->in_export     = true;
		$this->lingua_export = $loc;

		$indice = Sabriel_Base::cattura( function () use ( $loc ) {
			$this->con_lingua( $loc, function () { $this->render_indice(); } );
		} );

		$corpo = Sabriel_Base::cattura( function () use ( $loc ) {
			$this->con_lingua( $loc, function () {
			$this->sezione_avvio_guidato();
			$this->sezione_motore_ai();
			$this->sezione_personalizzazione();
			$this->sezione_generali();
			$this->sezione_listino();
			$this->sezione_comportamento();
			$this->sezione_impostazioni_pagine();

			$this->sezione_dashboard();
			$this->sezione_stato_sistema();
			$this->sezione_privacy();

			$this->sezione_premium();
			} );
		} );

		/*
		 * The four texts of the exported page, read in the chosen language.
		 *
		 * ⚠ THEY USED TO BE PRINTED INTO A BUFFER INSIDE MARKER TAGS AND FISHED BACK
		 * OUT WITH REGULAR EXPRESSIONS. The only reason for that detour was that
		 * con_lingua() takes a callback, and a callback can just as well hand values
		 * back by reference. Going through raw markup meant echoing a translation
		 * with no escaping function on it, which is exactly what a reviewer will
		 * stop on, and what a static analyser cannot tell apart from a real hole.
		 * Escaping now happens where each value is actually printed, below.
		 */
		$titolo = '';
		$sotto  = '';
		$inizio = '';
		$firma  = '';
		$this->con_lingua( $loc, function () use ( &$titolo, &$sotto, &$inizio, &$firma, $loc ) {
			$titolo = __( 'Documentation', 'sabriel-ai' );
			$sotto  = __( 'Every setting of the plugin, explained: what it really does and how to configure it best.', 'sabriel-ai' );
			/* Same line as under the title of the Documentation page: the bot answers by itself, nobody has to stay online. */
			$inizio = __( 'Sabriel AI answers on its own, at any hour: no human agent needs to be online. When a person is needed, it shows WhatsApp, email and phone and sends you a summary of the conversation.', 'sabriel-ai' );
			/* The date goes through Sabriel_Helpers::data_ora_locale() and not wp_date():
			   wp_date() takes the month and weekday from WordPress's own language files, so a
			   file exported in German on a site without the German WordPress pack read
			   «exportiert am October 17, 2026». Same format, words in the file's language.
			   The language is passed as $loc: without that pack switch_to_locale() fails, the
			   site keeps its own language, and only this plugin's sentences are in German. */
			$firma  = sprintf(
				/* translators: 1: plugin version, e.g. 1.0.0. 2: the date this file was exported. */
				__( 'Sabriel AI documentation: version %1$s, exported on %2$s', 'sabriel-ai' ),
				SABRIEL_AI_VERSION,
				Sabriel_Helpers::data_ora_locale( time(), get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $loc )
			);
		} );

		/*
		 * ⚠ THE SKELETON OF THIS FILE LIVES IN templates/documentazione-export.html,
		 * NOT HERE. It is the page frame of a document that is downloaded and opened
		 * outside WordPress, so it has to carry its own styling inline: there is no
		 * wp_head()
		 * in a file that has left the site. Keeping that frame in a template rather
		 * than in PHP is also what tells anyone reading this code, or scanning it:
		 * that it is not markup this plugin prints on a WordPress page.
		 *
		 * Its viewport carries minimum-scale=1: on a phone a pinch cannot shrink the page,
		 * zooming in still works. Do NOT add maximum-scale or user-scalable=no there.
		 *
		 * The footer line with the version and the export date is there on purpose:
		 * without it two exports taken at different moments look identical and the
		 * older one gets published by mistake.
		 */
		$modello = SABRIEL_AI_DIR . 'templates/documentazione-export.html';
		if ( ! is_readable( $modello ) ) {
			return '';
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a template file inside the plugin folder; no network call is involved.
		$html = (string) file_get_contents( $modello );

		return strtr(
			$html,
			[
				'{{LANG}}'   => esc_attr( substr( $loc, 0, 2 ) ),
				'{{TITOLO}}' => esc_html( $titolo ),
				'{{SOTTO}}'  => esc_html( $sotto ),
				'{{INIZIO}}' => esc_html( $inizio ),
				'{{FIRMA}}'  => esc_html( $firma ),
				'{{CSS}}'    => $this->css_condiviso(),
				'{{INDICE}}' => $indice,
				'{{CORPO}}'  => $corpo,
			]
		);
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Access denied', 'sabriel-ai' ) );
		}

		$lingue_disponibili = Sabriel_Module_Settings::lingue_locale_bandiera();
		/* determine_locale(), not get_user_locale(): the language picked in the plugin's
		   panel language selector is applied through the pre_determine_locale filter
		   (Sabriel_Module_Settings) and get_user_locale() does not see it. With
		   get_user_locale() the page title followed the panel language and the whole
		   text did not. */
		$locale_corrente = determine_locale();
		if ( ! isset( $lingue_disponibili[ $locale_corrente ] ) ) {

			$locale_corrente = 'en_US';
		}
		?>
		<div class="wrap">
		<?php Sabriel_Base::stile_inline( $this->css_condiviso() ); ?>
		<div class="sab-doc-banner-wrap" style="position:relative">
		<div class="sab-doc-banner">
			<div class="sab-doc-banner-badge"><?php Sabriel_Base::stampa( Sabriel_Base::icona_libro() ); ?><span>Sabriel AI</span></div>
			<h1><?php esc_html_e( 'Documentation', 'sabriel-ai' ); ?></h1>
			<p><?php esc_html_e( 'Every setting of the plugin, explained: what it really does and how to configure it best.', 'sabriel-ai' ); ?></p>
			<p><?php esc_html_e( 'Sabriel AI answers on its own, at any hour: no human agent needs to be online. When a person is needed, it shows WhatsApp, email and phone and sends you a summary of the conversation.', 'sabriel-ai' ); ?></p>
		</div>
		</div>
		<p style="color:#888;font-size:12.5px;max-width:680px;margin:14px 0 20px">💡 <?php esc_html_e( 'Click an item in the index to jump straight to that point.', 'sabriel-ai' ); ?></p>
		<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;background:#fff;border:1px solid #e5e5e5;border-radius:10px;padding:12px 16px;margin:0 0 22px;max-width:680px">
			<span style="font-size:12.5px;color:#555">📄 <?php esc_html_e( 'Export this documentation as an HTML page (with the pricing table at the bottom) to publish on your own site:', 'sabriel-ai' ); ?></span>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;align-items:center;gap:8px;margin:0">
				<input type="hidden" name="action" value="sabriel_ai_export_doc">
				<?php wp_nonce_field( 'sabriel_ai_export_doc' ); ?>
				<?php

				?>
				<span id="sab-doc-loc-bandiera" style="flex-shrink:0;line-height:0"><?php Sabriel_Base::stampa( Sabriel_Base::bandiera_svg( $locale_corrente ) ); ?></span>
				<select name="loc" id="sab-doc-loc-select" style="padding:7px 10px;border:1px solid #ccc;border-radius:7px;font-size:12.5px">
					<?php foreach ( $lingue_disponibili as $loc => $info ) : ?>
					<option value="<?php echo esc_attr( $loc ); ?>" <?php selected( $loc, $locale_corrente ); ?>><?php echo esc_html( $info[0] ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php Sabriel_Base::script_inline_da( function () use ( $lingue_disponibili ) { ?>
				(function(){
					var mappaDocB = {
						<?php foreach ( array_keys( $lingue_disponibili ) as $sab_doc_cod ) : ?>
						'<?php echo esc_js( $sab_doc_cod ); ?>': <?php echo wp_json_encode( Sabriel_Base::bandiera_svg( $sab_doc_cod ) ); ?>,
						<?php endforeach; ?>
					};
					var b = document.getElementById('sab-doc-loc-bandiera'), s = document.getElementById('sab-doc-loc-select');
					if (b && s) { s.addEventListener('change', function(){ if (mappaDocB[s.value]) b.innerHTML = mappaDocB[s.value]; }); }
				})();
				<?php } ); ?>
				<button type="submit" class="button button-primary" style="font-size:12.5px"><?php esc_html_e( 'Download HTML', 'sabriel-ai' ); ?></button>
			</form>
		</div>
		<div class="sab-doc-wrap">
			<div class="sab-doc-nav-col">
			<?php

			echo '<div data-doc-nav-lang="' . esc_attr( $locale_corrente ) . '">';
			$this->con_lingua( $locale_corrente, function () { $this->render_indice(); } );
			echo '</div>';
			?>
			</div>
			<div class="sab-doc-main">
				<?php
					echo '<div data-doc-lang="' . esc_attr( $locale_corrente ) . '">';
					$this->con_lingua( $locale_corrente, function () {
						$this->sezione_avvio_guidato();
						$this->sezione_motore_ai();
						$this->sezione_personalizzazione();
						$this->sezione_generali();
			$this->sezione_listino();
			$this->sezione_comportamento();
						$this->sezione_impostazioni_pagine();

						$this->sezione_dashboard();
						$this->sezione_stato_sistema();
						$this->sezione_privacy();
						$this->sezione_premium();
					} );
					echo '</div>';
				?>
			</div>
		</div>
		</div>
		<?php Sabriel_Base::script_inline_da( function () { ?>
		(function(){
			document.querySelectorAll('[data-doc-target]').forEach(function(link){
				link.addEventListener('click', function(e){
					e.preventDefault();
					var id = link.getAttribute('data-doc-target');
					var contenitore = document.querySelector('[data-doc-lang]');
					if (!contenitore) return;
					var bersaglio = contenitore.querySelector('[id="' + id + '"]');
					if (bersaglio) bersaglio.scrollIntoView({ behavior: 'smooth', block: 'start' });
				});
			});
		})();
		<?php } ); ?>
		<?php
	}

	private function render_indice() {
		$voci = [
			'avvio-guidato'   => [ __( 'Setup wizard', 'sabriel-ai' ), [] ],
			'motore-ai'       => [ __( 'AI Engine', 'sabriel-ai' ), [ 'motore-modello' => __( 'Model', 'sabriel-ai' ), 'motore-errori' => __( 'When the engine does not answer', 'sabriel-ai' ), 'motore-consumi' => __( 'Usage and budget', 'sabriel-ai' ), 'motore-gemini' => 'Google Gemini', 'motore-openai' => 'ChatGPT (OpenAI)', 'motore-claude' => 'Claude (Anthropic)' ] ],
			'personalizzazione' => [ __( 'Customization', 'sabriel-ai' ), [ 'pers-identita' => __( 'Identity', 'sabriel-ai' ), 'pers-credito' => __( 'Credit in the chat', 'sabriel-ai' ), 'pers-colori' => __( 'Colors', 'sabriel-ai' ) ] ],
			'generali'        => [ __( 'Settings → General', 'sabriel-ai' ), [] ],
			'listino'         => [ __( 'Settings → Service price list', 'sabriel-ai' ), [] ],
			'comportamento'   => [ __( 'Behavior', 'sabriel-ai' ), [ 'comp-tono' => __( 'Tone and behavior', 'sabriel-ai' ), 'comp-riepilogo' => __( 'When the chat summary is sent', 'sabriel-ai' ), 'comp-cronologia' => __( 'Conversation history', 'sabriel-ai' ), 'comp-telefono' => __( 'The chat on phones', 'sabriel-ai' ), 'comp-lingua' => __( 'Bot language', 'sabriel-ai' ), 'comp-orari' => __( 'Opening hours', 'sabriel-ai' ), 'comp-pagamento' => __( 'Payment structure', 'sabriel-ai' ), 'comp-valuta' => __( 'Currency', 'sabriel-ai' ) ] ],
			'pagine'          => [ __( 'Settings → Page links', 'sabriel-ai' ), [ 'pagine-link' => __( 'Page links', 'sabriel-ai' ) ] ],
			'dashboard'       => [ __( 'Dashboard', 'sabriel-ai' ), [] ],
			'stato-sistema'   => [ __( 'System status', 'sabriel-ai' ), [ 'stato-dettagli' => __( 'Plugin details and changelog', 'sabriel-ai' ) ] ],
			'privacy'         => [ __( 'Privacy and data', 'sabriel-ai' ), [ 'privacy-uscita' => __( 'What leaves your site', 'sabriel-ai' ), 'privacy-conservazione' => __( 'What stays saved', 'sabriel-ai' ), 'priv-statistiche' => __( 'Collect visit statistics', 'sabriel-ai' ), 'privacy-limiti' => __( 'Limits worth knowing', 'sabriel-ai' ) ] ],
		];

		$voci['premium'] = [ __( 'Complete edition', 'sabriel-ai' ), [] ];

		/*
		 * The «Index» bar for PHONES (see css_telefono()). On a computer it is not shown:
		 * display:none is written inline, so it stays hidden even where the CSS is missing.
		 */
		echo '<button type="button" class="sab-doc-indice-btn" aria-expanded="false" style="display:none">'
			. '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h10"/></svg>'
			/* translators: title of the Documentation index, the list of its sections (on a phone it is the button that opens it) */
			. '<span>' . esc_html__( 'Index', 'sabriel-ai' ) . '</span>'
			. '<svg class="sab-doc-indice-freccia" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>'
			. '</button>';
		echo '<div class="sab-doc-nav">';
		foreach ( $voci as $id => $dati ) {
			echo '<a href="#' . esc_attr( $id ) . '" data-doc-target="' . esc_attr( $id ) . '" class="sab-doc-nav-sezione">' . esc_html( $dati[0] ) . '</a>';
			foreach ( $dati[1] as $sub_id => $sub_nome ) {
				echo '<a href="#' . esc_attr( $sub_id ) . '" data-doc-target="' . esc_attr( $sub_id ) . '" class="sab-doc-nav-sotto">' . esc_html( $sub_nome ) . '</a>';
			}
		}
		echo '</div>';
		/*
		 * Opens and closes the index on a phone. Tapping an item closes it: the list sits
		 * ABOVE the text (position:absolute), so closing it does not move the text and the
		 * jump lands in the right place. It also closes on a tap outside or with Esc.
		 * On a computer the class does nothing: the index is always open.
		 * Printed like every other script of this plugin: in the exported file, which has
		 * left WordPress, with wp_print_inline_script_tag(); on the dashboard page, queued.
		 */
		$sab_js = Sabriel_Base::cattura( function () { ?>
		(function(){
			var btn = document.querySelector('.sab-doc-indice-btn');
			var col = btn && btn.closest ? btn.closest('.sab-doc-nav-col') : null;
			if (!col) return;
			function chiudi(){ col.classList.remove('sab-doc-indice-aperto'); btn.setAttribute('aria-expanded', 'false'); }
			btn.addEventListener('click', function(){
				var apri = !col.classList.contains('sab-doc-indice-aperto');
				col.classList.toggle('sab-doc-indice-aperto', apri);
				btn.setAttribute('aria-expanded', apri ? 'true' : 'false');
			});
			col.querySelectorAll('.sab-doc-nav a').forEach(function(a){ a.addEventListener('click', chiudi); });
			document.addEventListener('click', function(e){ if (col.classList.contains('sab-doc-indice-aperto') && !col.contains(e.target)) { chiudi(); } });
			document.addEventListener('keydown', function(e){ if ('Escape' === e.key) { chiudi(); } });
		})();
		<?php } );
		if ( $this->in_export ) {
			wp_print_inline_script_tag( $sab_js );
		} else {
			Sabriel_Base::script_inline( $sab_js );
		}
	}

	private function sezione_avvio_guidato() {
		?>
		<div class="sab-doc-sezione" id="avvio-guidato">
			<h1><?php Sabriel_Base::stampa( Sabriel_Base::icona( 'razzo', 26 ) ); ?> <?php esc_html_e( 'Setup wizard', 'sabriel-ai' ); ?></h1>
			<p class="sab-doc-intro"><?php esc_html_e( 'The first screen you see after activating the plugin. It exists for a specific reason: the most important fields (AI engine, language, basic identity) are scattered across different pages of the panel. Without a guide, a first-time administrator would have to discover on their own where each one is. The wizard lines them up, one after another, in the order they\'re really needed. Finishing it isn\'t mandatory: you can skip it at any time with the "Skip" link at the top and configure everything later from the normal pages, where exactly the same fields live: the wizard isn\'t a "special" place, it\'s just the same configuration presented in a more convenient order the first time. One thing to know: the wizard saves only when you press «Finish: save everything» on the last step. "Skip" leaves what was already saved untouched, but what you typed in the wizard and did not save is not kept: that is why, if you have already typed something, the browser asks for confirmation before leaving.', 'sabriel-ai' ); ?></p>
			<div class="sab-doc-tip">💡 <?php esc_html_e( 'Pressing Enter in a field no longer closes the wizard halfway: it ends only when you press «Finish: save everything» on the last step, or when you choose to skip it. In the text boxes Enter still starts a new line.', 'sabriel-ai' ); ?></div>
				<p><strong><?php esc_html_e( 'A field written wrong:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'when a value is not valid, the setup wizard and the Settings open the step or tab of that field and point to it. For the website, if https:// is missing at the start, the message says how to write it.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Read my site with AI:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'the button reads your homepage and suggests a motto and a starting tone for the bot. It writes them in the language chosen for the bot, even when the homepage is written in another language. They are only a suggestion: check and correct them before saving.', 'sabriel-ai' ); ?> <?php esc_html_e( 'It works on a fresh install too, before saving: for this reading it uses the key you pasted in the previous step, without saving it. If the key is missing, does not look like a key or belongs to another engine, it tells you.', 'sabriel-ai' ); ?></p>
			<div class="sab-doc-voce">
				<h2><?php esc_html_e( 'Bot language', 'sabriel-ai' ); ?></h2>
				<p class="sab-doc-percorso"><?php echo esc_html( 'Sabriel AI' . ' → ' . __( 'Setup wizard', 'sabriel-ai' ) ); ?></p>
				<p><strong><?php esc_html_e( 'What it does:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'Which language the bot replies in to clients in the chat. This is not the language of the panel you are looking at: they are two separate things and they never affect one another. You choose the panel\'s language in the dropdown provided (under Settings, General tab): as long as «Same as the site» is set there, the panel follows the WordPress language; if instead you pick a language of your own, from that moment the panel stays on it even when the site language changes, until you set «Same as the site» again.', 'sabriel-ai' ); ?> <?php esc_html_e( 'If your WordPress profile has a language of its own (Users → Profile), that is the one that counts for you: «Same as the site» follows your profile language. The flag and the line under the menu tell you which language is in use.', 'sabriel-ai' ); ?> <?php esc_html_e( 'While you are on this plugin\'s pages, the WordPress menus around them switch to the language you chose only if WordPress has that language installed; otherwise they show in English. As soon as you leave, WordPress is back in your language.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Why this distinction exists:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'Whoever installs the plugin and whoever uses it to talk to the bot are almost always different people: you configure the site in Italian, but the customers writing in chat could be Spanish, English, any nationality. If the panel and the bot shared the same language, changing one would change the other without you wanting it: that\'s why they\'re two completely separate settings, even though they resemble each other.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'How to configure it best:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'Choose your customers\' main language. If your audience writes in multiple languages, don\'t worry: by default the bot always replies in the language the customer uses to write, whatever it is. This choice only serves as a starting point for the first greeting, even before the customer has written anything the bot can use to understand the right language.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Dates and numbers:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'month and weekday names follow the language of the text around them: the panel\'s language in the panel, the bot\'s language in the chat, and the chosen language in the exported documentation, even when WordPress itself is in another language. Sentences that count something agree with the number (1 day, 2 days), also in languages with more plural forms, such as Russian.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Multilingual sites:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'with Polylang or WPML the language of each page counts: the details are in Settings → Behavior → Bot language.', 'sabriel-ai' ); ?></p>
			</div>
		</div>
		<?php
	}

	private function sezione_motore_ai() {
		?>
		<div class="sab-doc-sezione" id="motore-ai">
			<h1><?php Sabriel_Base::stampa( Sabriel_Base::icona( 'robot', 26 ) ); ?> <?php esc_html_e( 'AI Engine', 'sabriel-ai' ); ?></h1>
			<p class="sab-doc-intro"><?php esc_html_e( 'Here you choose which artificial intelligence the bot will use to understand and reply to customers, and enter the key that connects it to your account. This is probably the first page to actually configure: without a valid key, the bot can\'t respond to anyone.', 'sabriel-ai' ); ?></p>
			<div class="sab-doc-tip">💡 <?php esc_html_e( 'Why you need YOUR OWN key and not one already included in the plugin: every conversation the bot processes has a real cost, paid to the chosen AI service (Google, OpenAI or Anthropic), based on how much is written and read. If the plugin included a shared key, that cost would fall on whoever created it, for every site using it: unsustainable. With your own key, the cost stays yours and under your direct control: you see the invoices, set spending limits, change engine whenever you want, never going through any intermediary.', 'sabriel-ai' ); ?></div>
			<div class="sab-doc-voce">
				<h2><?php esc_html_e( 'Engine choice', 'sabriel-ai' ); ?></h2>
				<p class="sab-doc-percorso"><?php echo esc_html( 'Sabriel AI' . ' → ' . __( 'AI Engine', 'sabriel-ai' ) ); ?></p>
				<p><strong><?php esc_html_e( 'What it does:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'Determines which AI service processes every customer message. You can change it at any time, even with conversations already in progress.', 'sabriel-ai' ); ?></p>
				<div class="sab-doc-live">
					<div class="sab-doc-live-label"><?php esc_html_e( 'How you see it in the panel', 'sabriel-ai' ); ?></div>
					<?php Sabriel_Base::stampa( $this->live_motori_ai() ); ?>
				</div>
				<p><strong><?php esc_html_e( 'Why changing engine doesn\'t break anything:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'The chosen engine affects ONLY how the bot processes the NEXT message: your configuration, texts and already recorded data stay exactly where they were. You can try an engine for a week, switch it, and no customer data is touched: it is a switch on "who thinks", not on "what has already been saved".', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'How to configure it best:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'Google Gemini is the cheapest choice. It also has a free tier you can use for testing, but for a public website with visitors in the European Economic Area, Switzerland or the UK, Google requires the paid tier. ChatGPT and Claude are excellent alternatives if you already use their services or have a personal preference: the quality of responses for the type of conversations this bot handles (commercial chat, not complex creative tasks) is comparable across all three.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Your engine stays private:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'the visitor\'s browser receives only the text of each reply. The name of the engine and of the model never reach it, not even in the technical data a curious visitor can read in the browser, so a site you deliver under your own brand does not reveal which engine it runs on.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Photos the customer attaches in the chat:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'the three engines do not accept the same images: Gemini does not read GIFs, ChatGPT only still ones, and Claude refuses photos larger than 8000 pixels per side. So before sending it, the widget turns a GIF into a still image (its first frame) and shrinks photos larger than 2560 pixels on the long side, which is already more than the engines actually look at: this way the same photo works with any engine, and it is also sent faster. Smaller photos are sent as they are, except those heavier than 3.5 MB: they become JPEG, with a white background instead of transparency, and are shrunk if needed, because Claude refuses images heavier than about 3.7 MB. PDFs are sent as they are.', 'sabriel-ai' ); ?> <?php esc_html_e( 'The tooltip of the attachment button gives the largest file your server accepts, to one decimal place written the way the bot language writes it (for example 5.8 MB in English, 5,8 MB in Italian), and the notices about a file that is too big use the same number.', 'sabriel-ai' ); ?> <?php esc_html_e( 'That number also takes the server\'s PHP memory into account: with 128 MB it is about 6.8 MB, because with a bigger file the request could stop for lack of memory; with 256 MB it stays 10 MB.', 'sabriel-ai' ); ?></p>
			</div>
			<div class="sab-doc-voce" id="motore-modello">
				<h2><?php esc_html_e( 'Model choice', 'sabriel-ai' ); ?></h2>
				<p class="sab-doc-percorso"><?php echo esc_html( 'Sabriel AI' . ' → ' . __( 'AI Engine', 'sabriel-ai' ) ); ?></p>
				<p><strong><?php esc_html_e( 'What it does:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'Each engine (Gemini, ChatGPT, Claude) offers several models, from the cheapest and fastest to the most powerful. Here you choose which model the active engine uses. Each option shows the indicative price per million tokens, that is how much processing the messages costs, so you can decide by budget, and the recommended one is already selected by default.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Which to choose:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'For a commercial chat like this one, the recommended, already preselected model is almost always the best choice: it is the cheapest one that handles this kind of conversation well. Move up to a more powerful model only if you notice weak replies; moving down is pointless, since the recommended one is already the most sensible, cost-effective tier.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Custom:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'If the AI service releases a new model not yet in the list, you can type its exact name by hand using the custom option. The prices shown are verified as of the date indicated in the panel and may change over time: the official price list of the AI service, linked next to it, always prevails.', 'sabriel-ai' ); ?> <?php esc_html_e( 'If the name you type contains characters that model names never have (spaces, for example), it is not saved: a red notice tells you so and the previous model stays in use.', 'sabriel-ai' ); ?> <?php esc_html_e( 'Choosing custom also shows the «Which models can I write here?» entry, both in AI Engine and in the Setup wizard: it opens the list of the other models that work with Sabriel AI, with price and notes (for example whether it is a previous version or the day the provider retires it), and tapping a name puts it in the field; then you save as usual. Previous versions work, but if you choose one that the plugin has removed from the menu, the notice with the recommended model appears. Under the list a note says which models were left out and why: they are being retired soon, they are reserved for approved companies, they are too slow for a live chat or they go through another route of the provider. You can still write them, but without guarantees: after saving, try them with «Test this key».', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Models removed from the list:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'when a model leaves the list because a better one has arrived, whoever had chosen it is not left without one: the bot keeps using it as long as the provider keeps it active, the menu still shows it as selected with the words «no longer in the list», and a notice on the plugin pages suggests the recommended replacement and its price. The notice disappears by itself as soon as you choose another model. The prices in the list are full list prices: the providers\' temporary promotions are not shown, because they can end from one day to the next.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'If the key test fails:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'the message gives the real reason, in the panel\'s language: key refused, credit used up, request limit reached, model not included in Google\'s free plan, or service overloaded. With all three engines the «Test this key» button uses the same request as the chat and waits as long as the chat does, so if the test passes, the chat works too.', 'sabriel-ai' ); ?> <?php esc_html_e( 'The button tests the key already saved: if you have just pasted a new key, save it first with «Save AI engine» and then test it. If the field holds a key you typed and have not saved yet, the button does not start and reminds you.', 'sabriel-ai' ); ?> <?php esc_html_e( '«✓ Works» appears only when the engine answers with some text. If it answers with no text, empty or stopped by its filters, next to the button you read in yellow that the key works but the answer arrived empty.', 'sabriel-ai' ); ?> <?php esc_html_e( 'If the page stayed open for many hours and your WordPress login has expired, the button says «Session expired: reload the page and try again» instead of a key error. The same goes for «Remove key».', 'sabriel-ai' ); ?> <?php esc_html_e( 'If you remove the key of the active engine with «Remove key», the bot moves by itself to another engine that has a saved, readable key: a key left unreadable, for example after moving the site, does not count.', 'sabriel-ai' ); ?> <?php esc_html_e( 'A key that does not look like an API key (too short, or with spaces, line breaks or characters that keys never use) is not saved: a notice tells you, so a badly copied key does not end up in the engine.', 'sabriel-ai' ); ?></p>
			</div>
			<div class="sab-doc-voce" id="motore-errori">
				<h2><?php esc_html_e( 'When the engine does not answer', 'sabriel-ai' ); ?></h2>
				<p class="sab-doc-percorso"><?php echo esc_html( 'Sabriel AI' . ' → ' . __( 'AI Engine', 'sabriel-ai' ) ); ?></p>
				<p><strong><?php esc_html_e( 'What you see:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'when Google Gemini, OpenAI or Claude refuse a request, the visitor in the chat only reads a generic message. You find the real reason at the top of the AI Engine page, in the «Last AI engine error» box: when it happened, with which engine and model, the error code and what to do. It covers everything that uses the engine: the chat, the WhatsApp briefing and the Setup wizard.', 'sabriel-ai' ); ?> <?php esc_html_e( 'If something that is not an engine answer arrives instead of the answer, for example a page from a filter or a proxy of your hosting, the customer reads the chat error message instead of «I didn\'t understand», and in the box you find that the engine sent an invalid response. If the provider stops an answer with its safety filters, the customer is asked to rephrase and in the box you find the reason.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'The colors:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'red when the bot is stuck for a reason that does not clear up by itself (key refused, out of credit, key not allowed, model not available or not in the free plan): in that case System status also shows the red dot in the menu. Yellow for problems that usually clear up by themselves, such as the per-minute request limit or an overloaded service. Gray when the error is already solved, or concerns an engine that is not the selected one now.', 'sabriel-ai' ); ?> <?php esc_html_e( 'Yellow also for an answer stopped by the provider\'s filters and for an invalid response.', 'sabriel-ai' ); ?> <?php esc_html_e( 'For «Request limit reached» and «Service overloaded» the plugin already retries once by itself, before answering the visitor: see «AI engine usage and budget».', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'When it closes:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'as soon as the engine answers again, the box says so by itself and turns gray: you do not have to delete anything. If you fixed it yourself, for example by topping up the credit, press «Test this key»: if the test succeeds, the notice closes right away. A solved error stays in view for 7 days, then you only find it in System status and in the technical summary for support.', 'sabriel-ai' ); ?> <?php esc_html_e( 'An answer that arrives with no text does not close the notice: only a real answer closes it.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'The Setup wizard:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( '«Read my site with AI», done with a key just pasted and not saved yet, does not change this box: an error of the saved key stays open until the bot really answers.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'What is saved, and what is not:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'only the date and time, the engine, the model (only if it is one from the list), the code and the type of error. The text sent by the provider is never saved, because it can contain a piece of your key, and nothing that visitors write is saved. During an outage this information is updated at most once a minute, not at every message. The «Test this key» check is not recorded: you already read its result next to the button.', 'sabriel-ai' ); ?> <?php esc_html_e( 'This is about the last error box: in the engine usage the check is counted, as «Key test», because it is a real call the provider charges for.', 'sabriel-ai' ); ?></p>
			</div>
			<div class="sab-doc-voce" id="motore-consumi">
				<h2><?php esc_html_e( 'AI engine usage and budget', 'sabriel-ai' ); ?></h2>
				<p class="sab-doc-percorso"><?php echo esc_html( 'Sabriel AI' . ' → ' . __( 'AI Engine', 'sabriel-ai' ) ); ?></p>
				<p><strong><?php esc_html_e( 'What you see:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'below the form of the AI Engine page there is the «AI engine usage» box: the estimated spend of today, of the month and in total, how many answers the engine gave and how much an answer costs on average. In the details, which open with a click, you find the last call to the engine, the tokens of the month, the errors and retries of the last 30 days, the visitor limits and the spend split by feature (chat, team summary and the others) and by model. Every call to the engine is counted, also those of the Setup wizard and of «Test this key».', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'How the spend is worked out:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'the plugin takes the tokens the provider declares in each of its answers and multiplies them by the full list price of the model, cache included. It is an estimate: the real bill is the one of your provider account, which may have promotions, discounts or the Gemini free tier, and in that case the real spend is zero. With a custom model the tokens are counted but the spend cannot be estimated, and the box says so: in that case the budget sends no emails. The day and the month are those of the site\'s time zone.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'The tokens:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'the input ones are what the plugin sends to the engine: the bot instructions, what it knows about your site and the conversation. The output ones are the answer. Reasoning tokens are those some models use to think before answering, and they are paid like the output ones; Claude does not report them separately, because they are included in the output ones.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'The prompt cache:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'the part of the bot instructions that does not change from one message to the next stays for a few minutes in the provider\'s cache, which makes it cost much less. Gemini and ChatGPT use it by themselves; with Claude the plugin turns it on: the first time that part costs a quarter more, then the messages of the following minutes pay a tenth of it or less. If a Claude model does not accept it, the plugin removes it by itself for that model and the chat goes on.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'The automatic retry:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'when the provider refuses just for a moment and without charging, because of too many requests in a short time, because it is overloaded or because the connection did not even start, the plugin waits a moment, at most a little over three seconds, and retries once, before answering the visitor, and only if enough time is left. It never retries with the credit used up, a wrong key or a model not available, nor after a time out or an answer already received: there a retry would only mean paying twice. In the box you find how many retries there were and how many worked.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'The visitor limit given back:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'if the engine refuses a message without charging for it, for example with the credit used up, a wrong key or the service overloaded, that message does not use up the visitor message limit, the hourly limit of the site and the PDF of the day, if one was attached. It stays counted when the provider may have charged for it: time out, invalid answer or answer stopped by the filters. So as not to open a way for abuse, the messages given back never go beyond the limit itself.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Monthly budget:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'in «Monthly budget», on the AI Engine page, write the most you want to spend each month, in dollars like the providers\' price lists (a comma is fine too). When the estimated spend of the month reaches 50, 75, 90 and 100% you get an email, at most one per threshold and per month (if one spend goes past more than one at once, you get the one for the highest), at the support email written in Settings or at the site administrator\'s one. If you change the budget, the thresholds are counted on the new budget. With the field empty, or with 0, the budget is off.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'What is saved, and what is not:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'only numbers, day by day, in a table of the plugin in the site database: answers, tokens, estimated spend, errors by type, retries and the counts of the limits, split by feature, engine and model (the name of the model only if it is one from the list). Nothing that visitors write, no address, no text from the providers. If the hosting does not allow creating the table, the usage is not counted, the box says so and the plugin tries again after an hour: the chat works anyway.', 'sabriel-ai' ); ?></p>
			</div>
			<div class="sab-doc-voce" id="motore-gemini">
				<h2><?php esc_html_e( 'How to get a Google Gemini key', 'sabriel-ai' ); ?></h2>
				<p>1. <?php esc_html_e( 'Go to aistudio.google.com and sign in with a Google account.', 'sabriel-ai' ); ?></p>
				<p>2. <?php esc_html_e( 'Click "Get API key", then "Create API key".', 'sabriel-ai' ); ?></p>
				<p>3. <?php esc_html_e( 'Copy the generated key and paste it into the panel field. New keys begin with "AQ."; older ones begin with "AIza" and Google is phasing them out, so if yours is an old one, create a new key now.', 'sabriel-ai' ); ?></p>
				<p>4. <?php esc_html_e( 'For a public website, switch to the paid tier: on the same page click «Set up billing» next to the key\'s project and follow the steps. The key stays the same.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Good to know:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'without billing the key uses Google\'s free tier: fine for testing, but it has a limit on requests per minute and per day, and Google asks you not to send it personal information, which a chat with customers always contains. For a public website with visitors in the European Economic Area, Switzerland or the UK, Google requires the paid tier. Credit is usually loaded in advance and, when it runs out, the key stops: on the billing page you can turn on automatic top-up. Google always shows current usage on the same page where you created the key.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Gemini 3.1 Pro and 3.8 Flash:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'by default these models reason at length before answering, and on Gemini that reasoning uses the same room as the answer. The plugin asks them for brief reasoning, which Google recommends for chats and which also makes them answer sooner, and leaves extra room: this way the answer never comes back cut short or empty. If it happened anyway, it retries once by itself with more room before replying to the visitor. With the Flash-Lite models, the recommended one included, nothing changes.', 'sabriel-ai' ); ?></p>
			</div>
			<div class="sab-doc-voce" id="motore-openai">
				<h2><?php esc_html_e( 'How to get an OpenAI (ChatGPT) key', 'sabriel-ai' ); ?></h2>
				<p>1. <?php esc_html_e( 'Go to platform.openai.com and create an account (different from the normal ChatGPT account: this is for developers, requires a payment method).', 'sabriel-ai' ); ?></p>
				<p>2. <?php esc_html_e( 'Go to "API keys", click "Create new secret key".', 'sabriel-ai' ); ?></p>
				<p>3. <?php esc_html_e( 'Copy the key right away (starts with "sk-..."): it won\'t be visible anymore after closing that window.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Good to know:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'unlike Gemini, there\'s no free tier here: every conversation has a cost, charged to the linked payment method. OpenAI lets you set a maximum monthly spending cap in your account\'s billing settings, useful as a safety net.', 'sabriel-ai' ); ?></p>
			</div>
			<div class="sab-doc-voce" id="motore-claude">
				<h2><?php esc_html_e( 'How to get an Anthropic (Claude) key', 'sabriel-ai' ); ?></h2>
				<p>1. <?php esc_html_e( 'Go to console.anthropic.com and create an account (requires a payment method).', 'sabriel-ai' ); ?></p>
				<p>2. <?php esc_html_e( 'Go to "API Keys", click "Create Key".', 'sabriel-ai' ); ?></p>
				<p>3. <?php esc_html_e( 'Copy the key (starts with "sk-ant-...") and paste it into the panel.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Good to know:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'like OpenAI, requires a payment method and doesn\'t have a permanent free tier (they sometimes offer trial credits for new accounts). Here too you can set spending limits from the console.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Newest models:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'Starting with the newest models (Opus 5.5, Fable 5.2, Sonnet 5.5, Haiku 5.5 and later), Anthropic no longer accepts the temperature setting, and some models reason on their own before answering. The plugin takes care of this by itself: it does not send the temperature to these models, it turns reasoning off on Sonnet 5.5 and Haiku 5.5 and keeps it to a minimum on the others, leaving the room needed so that the reply is not cut short. Haiku 5.5 is the recommended model; if you still use Haiku 4.5, it receives the same request as always. The «Test this key» button checks the chosen model with the same request the chat uses, not a simplified one.', 'sabriel-ai' ); ?></p>
				<div class="sab-doc-warn">⚠️ <?php esc_html_e( 'When the server allows it (almost always) every key is encrypted before being saved in the database, and not even by looking inside WordPress or the database can it be read in clear. If your server is missing the PHP OpenSSL extension, encryption is not possible: you are told right away, in a warning above the form, the moment you save the key, and the System status page keeps saying so in the «Key encryption available» row. In any case, do not share the key with anyone: it is tied to your account and to your usage costs, exactly like a password.', 'sabriel-ai' ); ?></div>
			</div>
		</div>
		<?php
	}

	private function sezione_personalizzazione() {
		?>
		<div class="sab-doc-sezione" id="personalizzazione">
			<h1><?php Sabriel_Base::stampa( Sabriel_Base::icona( 'tavolozza', 26 ) ); ?> <?php esc_html_e( 'Customization', 'sabriel-ai' ); ?></h1>
			<p class="sab-doc-intro"><?php esc_html_e( 'The look of the chat widget: everything the customer sees visually, unlike Behavior (a few sections further on), which is about what the bot SAYS, not how it looks.', 'sabriel-ai' ); ?></p>
			<div class="sab-doc-voce" id="pers-identita">
				<h2><?php esc_html_e( 'Identity: Bot name and Logo', 'sabriel-ai' ); ?></h2>
				<p class="sab-doc-percorso"><?php echo esc_html( 'Sabriel AI' . ' → ' . __( 'Customization', 'sabriel-ai' ) ); ?></p>
				<p><strong><?php esc_html_e( 'What it does:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'The name the bot uses to introduce itself and the logo shown in the chat header, on the welcome screen and next to every message from the bot.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'If you leave the bot name empty:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'the bot introduces itself with your business name (or, if that is empty too, with the site name), the preview on the Customization page shows that name and its initial, and the name follows the business name by itself whenever you change it in Settings.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'The initial instead of the logo:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'if you do not choose a logo, the initial of the bot name appears in its place, always in capitals: it is the same letter in the header, on the welcome screen, next to every message and in the preview on this page. If the name starts with an emoji, the whole emoji appears.', 'sabriel-ai' ); ?> <?php esc_html_e( 'The letter takes a light or a dark color by itself, whichever reads better on the «Background behind the logo/initial». If the logo file does not load (for example because it was deleted from the Media Library), the initial comes back in its place.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'The logo in the circle:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'the logo is shown inside a circle, with a small margin around it in the «Background behind the logo/initial» color: the circle does not cut the artwork, as long as it does not reach right into the corners of the image. A PNG with a transparent background works perfectly. If your logo has a solid background, white or colored, pick the same color as the background: this way the circle and the logo blend with no visible edge.', 'sabriel-ai' ); ?></p>
				<div class="sab-doc-live">
					<div class="sab-doc-live-label"><?php esc_html_e( 'How your customers see it', 'sabriel-ai' ); ?></div>
					<?php

					$sab_doc_bot   = trim( (string) Sabriel_Module_Branding::get( 'bot_name' ) );
					$sab_doc_ditta = trim( (string) Sabriel_Module_Settings::get( 'business_name' ) );
					if ( '' !== $sab_doc_bot && '' !== $sab_doc_ditta ) {
						$sab_doc_saluto = sprintf(
							/* translators: 1: bot name; 2: business name */
							__( 'Hi! I\'m %1$s, the digital assistant of %2$s. How can I help you?', 'sabriel-ai' ),
							$sab_doc_bot,
							$sab_doc_ditta
						);
					} else {
						$sab_doc_saluto = __( 'Hi! I\'m Luna, the digital assistant for Fiori & Co. How can I help you?', 'sabriel-ai' );
					}
					Sabriel_Base::stampa( $this->live_chat_esempio( $sab_doc_saluto, __( 'I\'d like some information', 'sabriel-ai' ) ) );
					?>
				</div>
				<p><strong><?php esc_html_e( 'Why a proper name instead of "Virtual assistant":', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'A name gives the customer something to address ("Hi Luna, I have a question") instead of talking to an anonymous entity: a small difference, but in the writer\'s experience it changes the tone of the whole conversation, making it feel more like writing to a person at the company than filling out a form.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'How to configure it best:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'A short, easy-to-say name. A square, simple logo that stays readable even very small: in the chat it sits inside a small circle, in the header and next to every message, and a logo with too much detail or small text gets completely lost at that size.', 'sabriel-ai' ); ?></p>
			</div>
			<div class="sab-doc-voce" id="pers-credito">
				<h2><?php esc_html_e( 'The "Powered by Sabriel AI" credit', 'sabriel-ai' ); ?></h2>
				<p class="sab-doc-percorso"><?php echo esc_html( 'Sabriel AI' . ' → ' . __( 'Customization', 'sabriel-ai' ) ); ?></p>
				<p><strong><?php esc_html_e( 'What it does:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'Adds one small line under the chat window, linking to the plugin author. It is off when you install the plugin and stays off until you turn it on yourself: nothing of ours appears on your site by default.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Why it is off and not on:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'The WordPress.org rules require every credit and every author link inside a plugin to be optional and hidden by default on the public site. So this is your decision, not ours, and the plugin works exactly the same either way.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'When it makes sense to turn it on:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'On your own site, if the plugin is doing its job and the line does not bother you: it is the simplest way to support something that is given away for free. On a site you built for a client, leave it off: there the chat should carry their name, not ours.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Good to know:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'Resetting the appearance does not touch this switch: it is a choice you made, not a color.', 'sabriel-ai' ); ?></p>
			</div>
			<div class="sab-doc-voce" id="pers-colori">
				<h2><?php esc_html_e( 'Colors', 'sabriel-ai' ); ?></h2>
				<p class="sab-doc-percorso"><?php echo esc_html( 'Sabriel AI' . ' → ' . __( 'Customization', 'sabriel-ai' ) ); ?></p>
				<p><strong><?php esc_html_e( 'What it does:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'The primary color tints the chat header, the links and the words in bold inside the messages, and the button that starts the conversation. The secondary colors the line beside the bot\'s messages and a few details. The bot\'s messages themselves are always dark text on a white background, and the round chat button in the corner keeps its own dark color.', 'sabriel-ai' ); ?></p>
				<div class="sab-doc-live">
					<div class="sab-doc-live-label"><?php esc_html_e( 'How you see it in the panel', 'sabriel-ai' ); ?></div>
					<?php

					$sab_colori_doc = [
						__( 'Primary', 'sabriel-ai' )  => Sabriel_Module_Branding::get( 'primary_color' ),
						__( 'Secondary', 'sabriel-ai' ) => Sabriel_Module_Branding::get( 'secondary_color' ),
					];
					Sabriel_Base::stampa( $this->live_colori( $sab_colori_doc ) );
					?>
				</div>
				<p><strong><?php esc_html_e( 'How to configure it best:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'Use your brand colors: it\'s the first thing a visitor notices about the widget. The preview updates live as you change them, so try different combinations before saving. Avoid colors that are too light for the main one: the bot\'s name in the header and the label of the button on the welcome screen sit on top of it, and their default colors are light.', 'sabriel-ai' ); ?> <?php esc_html_e( 'The «Default» button next to a color puts back that field\'s starting color.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Email and phone buttons:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'the text of the email and phone buttons in the chat takes your primary color, the same pair you already keep readable on the primary buttons, so they stay readable whatever contrast color you pick.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'The visitor\'s initial and the attachment\'s x:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'they sit on the primary color and use the light contrast color, the same pair as the main buttons, and in the preview on the Customization page the visitor\'s initial follows your colors live. If you choose a light primary color, set the light contrast color to a dark shade and they stay readable together with the buttons.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Keyboard:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'whoever moves through the chat with the Tab key sees a ring in your secondary color around the button they are on: the chat button, the header buttons, the attachment, the microphone and send.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Saved conversations and screen readers:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'the Tab key also reaches «Start a new conversation» and the saved conversations in the history: a ring shows where you are, and Enter or Space opens them like a click. Whoever uses a screen reader hears every new reply of the bot read out as soon as it arrives, as well as the chat notices and the errors of the details form, for example an email typed wrong.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Page cache:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'colors, logo and the widget texts are written inside your site\'s pages. When you save Customization or Settings, the plugin clears the page cache of LiteSpeed Cache, WP Rocket, W3 Total Cache, WP Super Cache, SiteGround Optimizer, WP-Optimize, WP Fastest Cache, Breeze, Hummingbird, Nginx Helper and Cache Enabler, and the saved message says so. A server cache or a CDN without its own plugin (for example Cloudflare on its own) must be cleared by hand after a change.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Where the widget does not show:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'on AMP pages, where the chat could not open, and inside the editor of page builders (Elementor, Divi, Beaver Builder, Bricks, Oxygen, WPBakery, Avada Live, Thrive, Breakdance, Brizy, SiteOrigin): this way it does not cover your work area and does not count fake visits. In the Appearance → Customize preview it does show, so you can see how it looks. When a visitor prints a page of your site, the chat and its button are not printed. Developers can remove the widget from other pages with the sabriel_ai_pagina_senza_widget filter.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Your site\'s speed:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'the chat style sheet loads at the bottom of the page, together with the chat, and no longer in the head: your site\'s page is drawn without waiting for it, and tools like PageSpeed no longer list it among the resources that block loading. The chat looks the same as before and its button already appears with its own look. If your theme\'s CSS had rules for the chat (for example to move the button), write body in front of them, for example body #sar-tog instead of #sar-tog: that way they still apply.', 'sabriel-ai' ); ?> <?php esc_html_e( 'The chat colors and font apply only inside the chat: they do not change your site\'s colors, even if your theme uses variables with the same name, and the theme does not change the chat\'s. If you change a chat color variable with your own CSS (those starting with --sab-), write it on #sar, not on :root.', 'sabriel-ai' ); ?></p>
			</div>
		</div>
		<?php
	}

	private function sezione_generali() {
		?>
		<div class="sab-doc-sezione" id="generali">
			<h1><?php Sabriel_Base::stampa( Sabriel_Base::icona( 'etichetta', 26 ) ); ?> <?php esc_html_e( 'Settings → General', 'sabriel-ai' ); ?></h1>
			<p class="sab-doc-intro"><?php esc_html_e( 'Your business details. These are not decoration: the bot reads them on every reply and uses them to introduce itself and to say how you can be reached.', 'sabriel-ai' ); ?></p>
			<div class="sab-doc-voce">
				<h2><?php esc_html_e( 'Who you are and how to reach you', 'sabriel-ai' ); ?></h2>
				<p class="sab-doc-percorso"><?php echo esc_html( 'Sabriel AI' . ' → ' . __( 'Settings', 'sabriel-ai' ) . ' → ' . __( 'General', 'sabriel-ai' ) ); ?></p>
				<p><strong><?php esc_html_e( 'What it does:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'Business name, owner\'s name, tagline, support email, phone, WhatsApp number and website. The bot uses them to introduce itself and to tell the customer how to reach you: email and phone when someone asks for a contact, the WhatsApp number in the button the visitor sees when the bot hands over to a person.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Good to know:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'The WhatsApp number must include the international prefix: that is the format WhatsApp expects, and without the prefix WhatsApp cannot tell which country the number belongs to. A plus sign or spaces do no harm, because the plugin keeps only the digits. The phone, instead, can be written out in full, as on a business card: it is shown as you wrote it, and to place a call the plugin uses only its digits and the plus sign.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'When a customer asks how to reach you:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'the bot knows the phone, the email and the WhatsApp number you write here, so to anyone who asks «do you have WhatsApp?» it gives that number, written with the plus sign in front. If the WhatsApp field is empty, the bot has no WhatsApp number to give.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'The WhatsApp button:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'when your contact details appear, the AI engine prepares a summary of the conversation for whoever will answer on WhatsApp. For a moment, four seconds at most, the button says «Preparing your message…» and cannot be pressed; as soon as the summary is ready it goes back to normal, and a tap opens WhatsApp with the message already written, summary included. If the summary does not arrive in time, or if the contact details show again after a page change, the button works right away and the message carries the customer\'s last messages instead of the summary.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'How to set it up best:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'Fill in at least the business name, the support email and the website: those three end up everywhere. If you leave the support email empty the plugin uses the WordPress administrator\'s one, which is often not the address you want customers to write to.', 'sabriel-ai' ); ?> <?php esc_html_e( 'If you type a support email that WordPress does not recognize as valid (for example without the full domain after the @ sign), it is not saved: a notice tells you so and the field keeps its previous value.', 'sabriel-ai' ); ?> <?php esc_html_e( 'If the support email is not on the site\'s own domain (a Gmail address, for example), the plugin\'s emails leave from the site\'s address, with your business name as the sender and your support email as the reply address: this way they are not mistaken for forged mail, and whoever replies still writes to you. If you use an SMTP plugin, the sender you set there applies.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'If you leave the business name empty:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'in the chat and in the emails the site name appears in its place, and if that is missing too, the site address: no message goes out with an empty name or with «WordPress» as the sender.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'After saving:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'the Settings page reopens on the tab you saved from, even if you had opened it from a link that pointed to another tab.', 'sabriel-ai' ); ?></p>
			</div>
			<div class="sab-doc-voce">
				<h2><?php esc_html_e( 'Address, VAT number, year founded, service area', 'sabriel-ai' ); ?></h2>
				<p class="sab-doc-percorso"><?php echo esc_html( 'Sabriel AI' . ' → ' . __( 'Settings', 'sabriel-ai' ) . ' → ' . __( 'General', 'sabriel-ai' ) ); ?></p>
				<p><strong><?php esc_html_e( 'What it does:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'All optional. Address and VAT number let the bot answer when someone asks where you are or who they are dealing with. Founding year and service area let the bot answer questions like "how long have you been working?" or "do you work outside the area?" without making anything up.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'How to set it up best:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'If you only work remotely, write it in the service area instead of leaving it empty: the bot stops answering vaguely about the area and says it plainly. If you have no VAT number, just leave the field empty.', 'sabriel-ai' ); ?></p>
			</div>
		</div>
		<?php
	}

	private function sezione_listino() {
		?>
		<div class="sab-doc-sezione" id="listino">
			<h1><?php Sabriel_Base::stampa( Sabriel_Base::icona( 'lista', 26 ) ); ?> <?php esc_html_e( 'Settings → Service price list', 'sabriel-ai' ); ?></h1>
			<p class="sab-doc-intro"><?php esc_html_e( 'The list of what you sell, with prices. This is the tab that decides the quality of the answers about cost: the bot does not invent figures, it takes these.', 'sabriel-ai' ); ?></p>
			<div class="sab-doc-voce">
				<h2><?php esc_html_e( 'The price list rows', 'sabriel-ai' ); ?></h2>
				<p class="sab-doc-percorso"><?php echo esc_html( 'Sabriel AI' . ' → ' . __( 'Settings', 'sabriel-ai' ) . ' → ' . __( 'Price list', 'sabriel-ai' ) ); ?></p>
				<p><strong><?php esc_html_e( 'What it does:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'Each row has a name, a price and a short description. The bot reads them all in every conversation and uses them to answer "how much does it cost?" with your real figures.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Good to know:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'The price is a text field, not a number: you can write "from 900", "1,200 - 1,800", "on request". The bot repeats it exactly as you wrote it. Writing a range is perfectly fine; writing two figures without explaining which is which is not.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Fixed price or price range:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'a price written as a single figure, for example «1,200», is a fixed price for the bot: it states it as it is, without «starting from», without saying it may vary and without asking questions before giving it. With a range («1,200 - 1,800») or a starting price («from 900») it gives that figure, and only afterwards may it add that the price depends on the details. When it explains what a service includes, it uses only what you wrote in the description of that row.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'VAT next to the prices in the chat:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'if in Settings → Behavior, under «VAT on prices», the prices in your list are VAT excluded and you chose a country or a rate, the bot writes next to every price that VAT is excluded, with the words of the language it is answering in and only those: «IVA esclusa» in Italian, «VAT excluded» in English, «zzgl. MwSt.» in German, «IVA no incluido» in Spanish, «HT» in French, «IVA não incluído» in Portuguese, «excl. btw» in Dutch, «без НДС» in Russian and «belum termasuk PPN» in Indonesian. With VAT included it never writes that and, if the customer asks, it answers that VAT is already included. Without a rate it writes nothing about VAT.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'How to set it up best:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'A few clear rows beat twenty rows that look alike: the bot has to be able to tell one service from another. In the description write what is included, not adjectives: that is the part the bot repeats to the customer when asked the difference between two items. If you would rather not show prices in the chat, leave the list empty: the bot says so instead of improvising.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Very long price lists:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'every hosting accepts only a limited number of fields per save (the PHP setting max_input_vars). If the Settings page sends more, for example because of a very long price list, nothing is saved and a notice tells you what to ask your hosting provider, instead of saving half the page and emptying the settings further down.', 'sabriel-ai' ); ?> <?php esc_html_e( 'The same notice also appears when the page was opened before an update of the plugin and saved after it, and the notice names that cause first: the page it shows is already the new one, so it is enough to make your changes again there and save.', 'sabriel-ai' ); ?></p>
			</div>
		</div>
		<?php
	}

	private function sezione_comportamento() {
		?>
		<div class="sab-doc-sezione" id="comportamento">
			<h1><?php Sabriel_Base::stampa( Sabriel_Base::icona( 'cervello', 26 ) ); ?> <?php esc_html_e( 'Behavior', 'sabriel-ai' ); ?></h1>
			<p class="sab-doc-intro"><?php esc_html_e( 'The most important section for the bot\'s "education": here you write how it should talk, not what it sells. Every field in here ends up in the instructions the bot reads with every single response it gives: it\'s the part closest to "how one of your employees would behave on their first day if you yourself explained how to talk to customers".', 'sabriel-ai' ); ?></p>
			<div class="sab-doc-tip">💡 <?php esc_html_e( 'The average customer writes fast and imprecisely. The bot stays impeccable even with the fields below left at their default values: the most delicate behaviors (when to hand over to a human, how to handle awkward questions about prices) are already solidly written into the bot\'s basic operation, BEFORE you write anything here. These fields fine-tune the tone: you are not building safe behavior from scratch, that already exists; you are adjusting the personality on top of a base that holds anyway.', 'sabriel-ai' ); ?></div>
			<div class="sab-doc-voce" id="comp-riepilogo">
				<h2><?php esc_html_e( 'When the chat summary is sent', 'sabriel-ai' ); ?></h2>
				<p><strong><?php esc_html_e( 'How it works:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'the conversation summary is emailed once, when the conversation is over: when the visitor closes the chat with the X, starts a new conversation, stays five minutes without writing, or leaves without closing anything (closes the tab or the browser, or the app on a phone). Closing only the chat window, changing page on the site, minimizing or switching to another app for a moment sends nothing: the conversation goes on and the summary arrives at the end, complete. If the visitor writes again after the summary was sent, a second one arrives, again with the whole conversation from the beginning.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Why it sometimes arrives a few minutes later:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'when the visitor leaves without closing the chat, the browser does not say whether they will come back. So the site keeps the last version of the conversation aside and waits a little over five minutes: if the visitor comes back and goes on, the summary is updated; if not, it is sent, and the copy kept aside is deleted. Sending uses WordPress scheduled tasks, which run when the site gets a visit: on a site with very few visits the summary can arrive later, but it is not lost (it leaves at the first visit or when you open the dashboard) and, if the email fails, the site tries again by itself. There is nothing to set up: it works on its own.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'What to expect while testing:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'the copy sent to the CUSTOMER is capped at three emails per hour per address, and that cap is deliberate: the address is typed by the visitor and nobody verifies it, so without the cap someone could bombard a person with emails sent from your domain. If you are testing the bot with your own address and nothing arrives on the fourth try within the same hour, it is not a fault: it is that cap. The copy that reaches YOU as the owner needs no switching on: every time a summary is sent, a copy goes to your support email (or, if that is empty, to the WordPress administrator\'s address). It travels together with the customer\'s copy, though: when a cap stops the customer\'s copy, yours is not sent either.', 'sabriel-ai' ); ?> <?php esc_html_e( 'Each address also receives at most six summaries a day, and a summary is sent only if, in the last 24 hours, the bot replied in a chat with that address.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'In short, who follows which language:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'everything follows the language you picked for the bot: what the bot says in the chat, the WhatsApp briefing, the copy that reaches you and the summary that reaches the customer. Set the bot to English and every one of them arrives in English; set it to German and they all arrive in German. It is one single setting. Multilingual sites with Polylang or WPML are the exception: there the language of the page the customer writes from counts, for the chat and for both emails (see «Bot language»). ⚠ Two things are separate and do not change with it: the language of the panel you are looking at now, which you choose in Settings, General tab, and the conversation itself: with «the bot speaks every language» on, the bot answers each customer in the language they wrote in, so the messages inside the summary can be in a different language from the text around them.', 'sabriel-ai' ); ?></p>
			</div>
			<div class="sab-doc-voce" id="comp-cronologia">
				<h2><?php esc_html_e( 'Conversation history', 'sabriel-ai' ); ?></h2>
				<p><strong><?php esc_html_e( 'The text of a conversation is never shortened:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'whatever was written stays there, from the first message to the last. What does have a limit is something else, and there are three separate things that are easy to mistake for a cut.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( '1. After five minutes of silence the chat closes by itself.', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'If the visitor reopens it on the same page, the conversation carries on where it stopped: the bot has all the messages in front of it, including those from before the pause, and if the customer asks whether you remember them or picks up what they were saying, it answers from there instead of saying it has no memory. If instead they come back more than five minutes after the last message from another page, or by reloading that one, a new conversation begins and the history shows two entries instead of one. Nothing has been lost: they are two conversations.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'The chat does not close while the customer is using it:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'if nothing happens for five minutes the chat closes by itself, but typing, tapping or clicking inside the window counts as activity: someone writing a long message does not see it close in front of them.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( '2. The last thirty conversations are kept.', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'When the thirty-first arrives, the oldest one drops out. The cap exists because the history lives in the visitor\'s browser storage, which is small and shared with everything else on the site: without a limit it would fill up and stop saving the very conversation in progress. Thirty conversations are far more than a real visitor ever has.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( '3. The bot remembers the last sixty messages, the customer\'s and its own together.', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'In a very long conversation it may forget how things started, but the text stays written and readable: it is its memory that stops there, not the history.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'If browser storage is full:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'the plugin makes room on its own by discarding the oldest conversations and keeping the one in progress, which is the only one that cannot be recovered. If even that is not enough, the visitor gets a notice in the chat instead of carrying on believing everything is being saved.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'If the browser does not let anything be saved:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'this happens when all cookies and site data are blocked in the browser settings, with some old browsers in private mode (for example Safari from before 2017) or when the browser storage is completely full. The normal incognito mode of today\'s browsers does save, until the window is closed. As long as the visitor stays on the same page, reopening the chat does not ask for name and email again and the conversation carries on where it was; on another page the browser remembers nothing, and the chat starts again from the details form.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Emoji and shortened texts:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'when the widget shortens a long text (the summary of previous conversations that helps the bot remember the customer, the message already prepared for WhatsApp and for email) it always cuts between one character and the next, never in the middle of an emoji. A broken emoji made the message unreadable for the site: the bot could no longer reply to that customer and the buttons to contact you did not appear.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'The customer who asks if you remember them:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'when a customer comes back and asks whether you remember them or what you talked about, the bot tells them in its own words, taking it from the summary of previous conversations that the customer\'s browser keeps, instead of replying that it has no details. A price or a discount written in that summary is never confirmed on its own: only those in your price list and your instructions count.', 'sabriel-ai' ); ?></p>
			</div>
			<div class="sab-doc-voce" id="comp-telefono">
				<h2><?php esc_html_e( 'The chat on phones', 'sabriel-ai' ); ?></h2>
				<p><strong><?php esc_html_e( 'How it works:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'on a phone the chat opens full screen and stays that way when the keyboard comes up: the window follows the keyboard as it opens and closes and always fills all the free space, so the page of the site cannot be seen or tapped by mistake.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Good to know:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'while the chat is open the page underneath stays still: it does not scroll and does not reload when dragged down. When the chat closes, with the X, with the «Minimize» button or by itself after a few minutes of silence, the page goes back exactly to where it was. On computers and large tablets the chat stays a window in the corner, as always.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Notices on phones:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'the short notices of the chat (a file that is too big or in a format it does not take, the microphone being blocked) appear above the chat window, also when it fills the whole screen.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Larger text in the message box on phones:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'on a phone the box where the visitor writes you a message has slightly larger text, like the rest of the chat fields: this way Safari on iPhone does not zoom the page in when it is tapped, and the chat stays whole on the screen.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Phone held sideways:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'when the phone is turned, the chat tightens its margins to leave more room for the messages, and the field where you type stays above the system bar at the bottom of the screen.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Laptops with a short screen:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'on a computer the chat window always fits inside the screen, bot name and buttons included: if there is not enough height it gets a little shorter instead of going past the top edge.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Scrolling with a finger:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'with the chat open on a phone only the messages and the other lists of the chat scroll: dragging a finger anywhere else (on the header, on the typing field or on the space below) moves nothing, also with the keyboard open and also when insisting, and a finger on the chat does not make the browser bars show up or disappear; two-finger zoom stays free. Some browsers hide or show their bars, or leave a little extra screen below the chat: the chat stretches as far as the free screen goes and any space left below has the color of the chat, darkened like the rest while «Your details» is open. The site underneath never shows, not even as a thin line. In Brave for Android the chat reaches the keyboard also when the Brave toolbar is at the bottom: while the chat is open on a phone the page underneath, covered by the chat, resizes together with the keyboard and, when the chat closes, it goes back exactly as before. The bot name stays right below the typing field in every browser, Firefox included: there is room below the name only where it is really needed, for example above the line at the bottom of the iPhone screen.', 'sabriel-ai' ); ?></p>
			</div>
			<div class="sab-doc-voce" id="comp-tono">
				<h2><?php esc_html_e( 'Bot behavior and tone', 'sabriel-ai' ); ?></h2>
				<p class="sab-doc-percorso"><?php echo esc_html( 'Sabriel AI' . ' → ' . __( 'Settings', 'sabriel-ai' ) . ' → ' . __( 'Behavior', 'sabriel-ai' ) ); ?></p>
				<p><strong><?php esc_html_e( 'What it does:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'The description, written in your own words, of how the bot should talk: how formal it is, what to emphasize, phrases to avoid or use, how to handle specific requests from your industry.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Why the quality of this text matters more than any other field:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'A vague instruction ("be professional") gives the bot nothing specific to YOUR field to base itself on: it stays generic, and sounds like any other virtual assistant. A concrete instruction ("never use the word \'cheap\', let\'s say \'affordable\'; if they ask for a discount, reply that our prices are already calculated to the minimum to guarantee work quality") gives the bot a real distinctive character, that sounds like YOUR business and not like any old chatbot.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'How to configure it best:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'Write it as you\'d explain it to a new colleague on their first day of work: simple sentences, no need for technical language. Think of the 3-4 questions you get most often and how you\'d want them handled, write them here explicitly instead of hoping the bot will "figure it out on its own". The presets for business type fill the field with an already-written starting point: start with one close to your field and edit it with your business\'s real details, instead of writing everything from scratch or leaving it generic.', 'sabriel-ai' ); ?></p>
				<div class="sab-doc-tip">💡 <?php esc_html_e( 'The bot works out on its own when a request is not your trade. It tells from what you write here and from your price list: if you run a restaurant and someone asks for a website, it says so kindly and does not treat it as a custom job. You do not have to write «we don\'t do this» yourself.', 'sabriel-ai' ); ?></div>
				<p><strong><?php esc_html_e( 'When you allow off-topic conversations:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'if in Settings → Behavior you turn on «Allow off-topic conversations», to an off-topic question, for example «Can you recommend a good film for tonight?» or «How do you make pesto?», the bot really answers, briefly and with a concrete suggestion, in the customer\'s language, as a kind member of your staff would. It does not make up titles, names or facts, and afterwards, if it comes naturally, it reminds them in one line what you do.', 'sabriel-ai' ); ?></p>
			</div>
			<div class="sab-doc-voce" id="comp-lingua">
				<h2><?php esc_html_e( 'Bot language', 'sabriel-ai' ); ?></h2>
				<p class="sab-doc-percorso"><?php echo esc_html( 'Sabriel AI' . ' → ' . __( 'Settings', 'sabriel-ai' ) . ' → ' . __( 'Behavior', 'sabriel-ai' ) ); ?></p>
				<p><strong><?php esc_html_e( 'What it does:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'The language your bot speaks to your customers in: the wording of the widget and the first greeting, and, depending on the switch below, the language it replies in during the chat.', 'sabriel-ai' ); ?></p>
				<div class="sab-doc-live">
					<div class="sab-doc-live-label"><?php esc_html_e( 'How you see it in the panel', 'sabriel-ai' ); ?></div>
					<?php

					Sabriel_Base::stampa( $this->live_toggle( Sabriel_Module_Settings::etichetta_lingua_bot(), true ) );
					?>
				</div>
				<p><strong><?php esc_html_e( 'Why "on" is almost always the right advice:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'Imagine a German tourist writing in German to your Italian bot: with this on, the bot replies in German, which is the natural and welcoming experience. If you turn it off, the bot always replies only in the language you chose above, even to those writing in another one.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'How to set it up best:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'Leave it on (it is the default): the bot adapts by itself to the customer\'s language, whatever it is, even one that is not among the nine in the list. Turn it off only if you have a specific reason to want replies always in the same language.', 'sabriel-ai' ); ?></p>
				<div class="sab-doc-tip">💡 <?php esc_html_e( 'The language chosen above still counts in both cases: it always decides the language of the buttons and of the widget\'s wording, and the language the assistant greets in first. The switch only concerns which language the assistant replies in.', 'sabriel-ai' ); ?></div>
				<div class="sab-doc-tip">💡 <?php esc_html_e( 'With the switch on, the bot follows the customer\'s language from their very first message, even if it is just a «hello». The language chosen above stays as the fallback and is used only when the message makes it impossible to tell which language it is written in (digits only, emoji only, or mixed languages): never a random one. With the switch off there is no way round it: the assistant answers in the language chosen above and in that one only. A customer who writes in another language, and even one who asks it outright to switch, gets a polite line back in the chosen language saying that here it only answers in this one, and then the conversation carries on. Asked which languages it speaks, it says what is true of this site: at the moment, only that one.', 'sabriel-ai' ); ?></div>
				<div class="sab-doc-tip">💡 <?php esc_html_e( 'With the switch on, if a customer who wrote in another language goes back to the language chosen above, even with a short message such as «do you have bigger pots?» after writing in German, the plugin tells the bot that the customer has switched language.', 'sabriel-ai' ); ?></div>
				<div class="sab-doc-tip">💡 <?php esc_html_e( 'A customer who writes in another language can ask for your contacts again with words of their own language, for example «show me your contacts again» on a site in Italian: the card with WhatsApp, email and phone comes back.', 'sabriel-ai' ); ?></div>
				<div class="sab-doc-tip">💡 <?php esc_html_e( 'The contact card shows your contacts and the customer chooses how to write to you: the bot never says that someone will join the chat, and never asks them to wait.', 'sabriel-ai' ); ?> <?php esc_html_e( 'If you have not filled in any contact, the sentence next to the card is written by the plugin, always the same and in the customer\'s language: it tells them they can write to you from there and that nobody joins the chat.', 'sabriel-ai' ); ?> <?php esc_html_e( 'The plugin also adds the card and that sentence when the customer only writes «Operator» or asks for a person and the bot does not open the card.', 'sabriel-ai' ); ?> <?php esc_html_e( 'On any site, when the customer asks to talk to a person and the bot\'s answer gives no contact details, the plugin opens the card.', 'sabriel-ai' ); ?></div>
				<div class="sab-doc-tip">💡 <?php esc_html_e( 'Dates and amounts are written the way they are in your site\'s country. When the WordPress language, or the page language with Polylang and WPML, is the same language as the bot, the widget also takes its country: on a site in British English the short date of November 12 reads 12/11/2026 and not 11/12/2026, on a site in Mexican Spanish an amount reads 12,345.50. When the site language is another one, for example a site in Italian and the bot in English, dates and amounts follow the bot language.', 'sabriel-ai' ); ?></div>
				<div class="sab-doc-tip">💡 <?php esc_html_e( 'Multilingual sites: if the site uses Polylang or WPML with at least two languages, for whoever writes from a page the language of that page counts. On the English pages the widget opens in English and the bot greets and replies in English even if you chose Italian above, and the chat emails (to the customer and to you) follow the page too. The language chosen above stays for pages in a language the plugin does not have.', 'sabriel-ai' ); ?></div>
				<div class="sab-doc-tip">💡 <?php esc_html_e( 'The widget also works when WPML writes the language into the address as a parameter, for example ?lang=en, even with plain permalinks.', 'sabriel-ai' ); ?></div>
			</div>
			<div class="sab-doc-voce" id="comp-orari">
				<h2><?php esc_html_e( 'Opening hours', 'sabriel-ai' ); ?></h2>
				<p class="sab-doc-percorso"><?php echo esc_html( 'Sabriel AI' . ' → ' . __( 'Settings', 'sabriel-ai' ) . ' → ' . __( 'Behavior', 'sabriel-ai' ) ); ?></p>
				<p><strong><?php esc_html_e( 'What it does:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'They let the bot know, in ANY conversation, whether the business is open or closed right now, and when it reopens. If you say you are closed on Tuesdays and a customer writes on a Tuesday, the bot says so and offers the first available day instead of letting them believe someone will reply straight away.', 'sabriel-ai' ); ?></p>
				<div class="sab-doc-live">
					<div class="sab-doc-live-label"><?php esc_html_e( 'How you see it in the panel', 'sabriel-ai' ); ?></div>
					<div class="sab-doc-orari" style="display:grid;grid-template-columns:110px auto 1fr 1fr;gap:8px;align-items:center;padding:8px 10px;background:#fff;border-radius:8px;border:1px solid #eee;font-size:13px">
						<span style="font-weight:600"><?php esc_html_e( 'Monday', 'sabriel-ai' ); ?></span>
						<label style="display:flex;align-items:center;gap:6px;font-size:12px;color:#666"><input type="checkbox" checked disabled> <?php esc_html_e( 'Open', 'sabriel-ai' ); ?></label>
						<input type="time" value="09:00" disabled style="padding:6px 8px;border:1px solid #ccc;border-radius:6px;font-size:12.5px">
						<input type="time" value="18:30" disabled style="padding:6px 8px;border:1px solid #ccc;border-radius:6px;font-size:12.5px">
					</div>
				</div>
				<p><strong><?php esc_html_e( 'Why it matters:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'A customer writing at 11pm asking "can I come now?" deserves an answer that takes reality into account: if the bot didn\'t know the hours, it might answer ambiguously or assume you\'re always open. With hours configured, the bot can naturally say "we\'re closed right now, we reopen tomorrow at 9" instead of leaving the customer confused.', 'sabriel-ai' ); ?></p>
				<div class="sab-doc-warn">⚠️ <?php esc_html_e( 'On first installation the opening hours are deliberately EMPTY: any preset schedule would be wrong for most businesses, and the bot would tell your customers as if it were true. Until you set your own, the bot never says whether you are open or closed and points to direct contact, and System status keeps a red light on this item. Set them as soon as you install the plugin, especially if you work evenings, weekends, or have a mid-week closing day.', 'sabriel-ai' ); ?></div>
				<p><strong><?php esc_html_e( 'If you work past midnight:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'feel free to write a shift that crosses midnight, for example from 22:00 to 02:00. On saving, the plugin splits it by itself into two pieces (that day\'s evening and the next day\'s night) and tells you so. It is needed because one in the morning already belongs to the next day: without the split the assistant would tell customers you are closed while you are in fact open.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'If the next day is closed, we open it just for the tail:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'a shift like Friday 22:00 → 02:00 ends on Saturday. If Saturday is switched off, the plugin now opens it with that tail alone (00:00 → 02:00) and tells you so with a note. Before, the tail was discarded: between midnight and two the bot answered "we are closed" while the place was still full. ⚠ Saturday does not become an opening day: in the chat the bot keeps saying Saturday is closed and shows the shift on Friday. The only thing that changes is the answer to "are you open right now?", and, in the complete edition, which hours can be booked.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'To remove a night shift:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'remove both time ranges: the evening one (for example Friday 22:00 → 00:00) and the next day\'s tail (Saturday 00:00 → 02:00). If Saturday was open only for that tail, switch it off again. If a time range starting at midnight is left without the shift of the evening before, the plugin tells you with a note when you save: for the assistant that time range belongs to the next day, not to the evening before.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'How to configure it best:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'Switch closing days off completely (use the "Open" checkbox, do not just leave the times at zero): a day left "open" by mistake with random times makes the assistant say you are open when you are not.', 'sabriel-ai' ); ?> <?php esc_html_e( 'A time range with only one time written, or with the same time twice, is not saved: when you save, a notice tells you which day to write again. If it was the only time range of an open day, that day stays closed until you write it again.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'The days customers ask about:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'if a customer asks about a day, for example «are you open on 29 October?», «on 29/10?», «tomorrow?», «in 5 days?» or «on Thursday?», the plugin works out by itself, in the 9 languages («il 29 ottobre», «am 29. Oktober», «el 29 de octubre», «domani»), which day it is and checks against your opening hours whether you are open that day. If the customer names more than one («Saturday or Sunday?», «from Monday to Friday», «from 24 to 26 December», «this weekend?») it checks them all, and if the day is today the assistant also knows whether you are open right now and until when, or at what time you open again. The assistant receives the answer already worked out, «closed» or «open» with that day\'s hours, so it does not have to look it up in the hours table. Dates written with numbers and no year («29/10») only count when the message talks about opening hours or appointments, so a size like «10/12», a measure like «3/4», a price or a time like «10.30» never becomes a date. If the opening hours are not set, there is no such check.', 'sabriel-ai' ); ?> <?php esc_html_e( 'A day already gone («last Friday»), a street named after a date («via 25 Aprile») or a date of birth does not count as a day asked about: the assistant reads the whole message.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'When the customer asks if you are open now:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'when the customer asks if you are open now without naming a day, for example «Siete aperti adesso?», «Are you open now?» or «Вы сейчас открыты?», the plugin checks your hours by itself and gives the bot the answer already worked out: open and until what time, or closed and when you open again. If your business information gives different hours for one thing only, for example the kitchen, what you wrote applies to that.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Closed days and breaks:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'if the customer wants to come or drop by on a day you are closed, or today after closing time, the assistant is told to say so first, at the start of its answer. If you take a break, for example from 13:00 to 15:00, the assistant receives the break written out next to the day asked about, so it knows you are closed during those hours.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Open all day without a break:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'for the bot, a day with a single time range that covers lunch, for example from 09:00 to 19:00, is a day without a break: to «are you open all day?» it answers yes, and to «do you close for lunch?» it answers that there is no break that day. For days with two time ranges, instead, it gives the ranges one by one and never says you are open without a break, because you are closed in between. A day open only in the morning or only in the afternoon, for example from 15:00 to 19:00, has no break: the bot gives the hours of that day. When the customer asks about a break, lunch or being open all day, in any language, the plugin looks at your hours and gives the bot the answer already worked out day by day, so it cannot answer the other way round.', 'sabriel-ai' ); ?></p>
				<div class="sab-doc-tip">💡 <?php esc_html_e( 'The split is only how the plugin stores it: the bot does not read it out split. It says «Monday 15:00-02:00», not «Monday until 00:00» and «Tuesday from 00:00», which made customers think you close at midnight.', 'sabriel-ai' ); ?> <?php esc_html_e( 'The bot receives your hours written so that they cannot be misread: first the open days, with their time ranges in time order and separated by a semicolon, then all the closing days together, at the end. This way a closed day can never look attached to the open day written just before it.', 'sabriel-ai' ); ?></div>
			</div>
			<div class="sab-doc-voce" id="comp-pagamento">
				<h2><?php esc_html_e( 'Payment structure and installments', 'sabriel-ai' ); ?></h2>
				<p class="sab-doc-percorso"><?php echo esc_html( 'Sabriel AI' . ' → ' . __( 'Settings', 'sabriel-ai' ) . ' → ' . __( 'Behavior', 'sabriel-ai' ) ); ?></p>
				<p><strong><?php esc_html_e( 'What it does:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'How the payment for a project is split (deposit, halfway through the work, on final delivery) and whether to offer installments from a threshold amount of your choosing upwards. The bot uses this structure when a customer asks how payment works.', 'sabriel-ai' ); ?></p>
				<div class="sab-doc-live">
					<div class="sab-doc-live-label"><?php esc_html_e( 'How you see it in the panel', 'sabriel-ai' ); ?></div>
					<?php

					$sab_doc_str = Sabriel_Module_Settings::get( 'pagamento_struttura' ) ?: '25_25_50';
					if ( 'personalizzato' === $sab_doc_str ) {
						$sab_doc_acc  = (int) Sabriel_Module_Settings::get( 'pagamento_acconto_pct' );
						$sab_doc_meta = (int) Sabriel_Module_Settings::get( 'pagamento_meta_pct' );
					} elseif ( 'consegna' === $sab_doc_str ) {
						$sab_doc_acc  = 0;
						$sab_doc_meta = 0;
					} elseif ( '50_50' === $sab_doc_str ) {
						$sab_doc_acc  = 50;
						$sab_doc_meta = 0;
					} elseif ( 'non_applicabile' === $sab_doc_str ) {
						/* "Doesn't apply" splits nothing, so no bar is drawn. It used to fall
						   into the branch below and show a 25/25/50 split nobody had chosen,
						   on a fresh install too, since it is the default value. */
						$sab_doc_acc  = 0;
						$sab_doc_meta = 0;
					} else {
						$sab_doc_acc  = 25;
						$sab_doc_meta = 25;
					}
					$sab_doc_fine = max( 0, 100 - $sab_doc_acc - $sab_doc_meta );
					$sab_doc_fasi = [
						[ $sab_doc_acc,  '#1461CC', __( 'Deposit', 'sabriel-ai' ) ],
						[ $sab_doc_meta, '#3b82c4', __( 'Halfway', 'sabriel-ai' ) ],
						[ $sab_doc_fine, '#10B981', __( 'On delivery', 'sabriel-ai' ) ],
					];
					$sab_doc_fasi = array_values( array_filter( $sab_doc_fasi, static function ( $f ) { return $f[0] > 0; } ) );
					if ( 'non_applicabile' === $sab_doc_str ) {
						$sab_doc_fasi = [];
					}
					?>
					<?php if ( empty( $sab_doc_fasi ) ) : ?>
					<div style="padding:10px 12px;background:#fff;border:1px solid #eee;border-radius:8px;font-size:12.5px;color:#555"><?php esc_html_e( 'No payment split: the bot never offers deposits and, if the customer asks how to pay, points them to the normal purchase process of your site.', 'sabriel-ai' ); ?></div>
					<?php else : ?>
					<div style="display:flex;height:34px;border-radius:8px;overflow:hidden;font-size:11px;color:#fff;font-weight:700">
						<?php foreach ( $sab_doc_fasi as $f ) : ?>
						<div style="width:<?php echo (int) $f[0]; ?>%;background:<?php echo esc_attr( $f[1] ); ?>;display:flex;align-items:center;justify-content:center"><?php echo (int) $f[0]; ?>%</div>
						<?php endforeach; ?>
					</div>
					<div style="display:flex;font-size:10.5px;color:#888;margin-top:6px">
						<?php foreach ( $sab_doc_fasi as $f ) : ?>
						<div style="width:<?php echo (int) $f[0]; ?>%;text-align:center"><?php echo esc_html( $f[2] ); ?></div>
						<?php endforeach; ?>
					</div>
					<?php endif; ?>
				</div>
				<p><strong><?php esc_html_e( 'Why the percentages must add up to exactly 100:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'The bot repeats these percentages to the customer as if they were your terms: if they added up to, say, 90 instead of 100, you would be telling whoever writes to you that a tenth of the price does not have to be paid.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'How the bot explains it in the chat:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'for each share the bot says when it is paid: at the start as a non-refundable deposit, halfway through the work, on delivery. Without a deposit it says so plainly, for example «no deposit, 50% halfway through the work and 50% on delivery», and does not turn it into a payment before the work starts. When there is a share on delivery, it adds that it must be paid before the finished work is handed over.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Why installments are off by default and should be turned on carefully:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'When this feature is on, the bot promises the customer the possibility of paying in installments: it\'s a real commercial promise, not a decorative option. If you don\'t actually handle installment payments, a customer expecting this possibility after the bot proposed it might end up disappointed or confused when they find out it\'s not really available.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'What the bot actually says about installments:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'The threshold is a minimum and it counts as included: a project priced at exactly that figure already qualifies. At or above it the bot puts the two routes on the table together, the standard split or the installment plan, as equal choices for the customer to pick from rather than one of them as a fallback. Below it the bot says plainly that the threshold is not reached and the standard split stands. It never invents how many installments there are, of what size, or over how long, because the plugin never asks you for those: if the customer asks, the bot says the plan is agreed with you directly and points them to contact.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'How to configure it best:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'The percentages together must add up to 100%. If you never work with a halfway intermediate payment, leave that field empty or at zero: it\'s not mandatory to split it into three parts, you can use just deposit and final balance. Turn on installments only if you actually offer them in practice.', 'sabriel-ai' ); ?> <?php esc_html_e( 'You can write the percentages and the installment threshold with a comma or a point too, the way you usually write numbers: «30,5» becomes 31 and «1.500,00» becomes 1500. The page, System status and the bot use the same number.', 'sabriel-ai' ); ?></p>
			</div>
			<div class="sab-doc-voce" id="comp-valuta">
				<h2><?php esc_html_e( 'Currency', 'sabriel-ai' ); ?></h2>
				<p class="sab-doc-percorso"><?php echo esc_html( 'Sabriel AI' . ' → ' . __( 'Settings', 'sabriel-ai' ) . ' → ' . __( 'Behavior', 'sabriel-ai' ) ); ?></p>
				<p><strong><?php esc_html_e( 'What it does:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'Sets the currency used in the prices the customer sees when the bot writes an amount in chat. Choose one of the most common currencies or enter a custom one, and decide whether the symbol goes after the amount (1,200 €) or before ($1,200). The default is Euro.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'How to configure it best:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'Choose the currency you actually work in and write the price list in that same currency: the bot will use the symbol you set here, but the figures stay the ones you write in the price list. If your currency is not in the list, use custom and enter code and symbol by hand.', 'sabriel-ai' ); ?></p>
			</div>
		</div>
		<?php
	}

	private function sezione_impostazioni_pagine() {
		?>
		<div class="sab-doc-sezione" id="pagine">
			<h1><?php Sabriel_Base::stampa( Sabriel_Base::icona( 'catena', 26 ) ); ?> <?php esc_html_e( 'Settings → Page links', 'sabriel-ai' ); ?></h1>
			<p class="sab-doc-intro"><?php esc_html_e( 'Where the bot finds the links it can share: the list of pages of your site that it is allowed to cite in the chat, so it sends customers to content that already exists instead of rewriting it by hand.', 'sabriel-ai' ); ?></p>
			<div class="sab-doc-voce" id="pagine-link">
				<h2><?php esc_html_e( 'Links to site pages', 'sabriel-ai' ); ?></h2>
				<p class="sab-doc-percorso"><?php echo esc_html( 'Sabriel AI' . ' → ' . __( 'Settings', 'sabriel-ai' ) . ' → ' . __( 'Page links', 'sabriel-ai' ) ); ?></p>
				<p><strong><?php esc_html_e( 'What it does:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'A label + link list the bot can share in chat when useful to the conversation. The customer always sees a normal clickable link, never the label: the label says what the page is about, you recognize the row by it and the bot reads it to pick the right link. If you leave it empty, when you save the plugin takes the page title (for an address on another site, the last part of the address).', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Why the bot doesn\'t find these pages on its own:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'The bot doesn\'t "browse" your site like a visitor would: it doesn\'t know a "Who we are" page exists unless you explicitly point it out here. This list is literally its map of pages it can cite.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'How to configure it best:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'Add the most important pages a customer might want to explore during a conversation: services, about us, contact, FAQ. If you add a row labeled exactly "privacy", the bot knows it is your privacy notice and offers it when someone asks how you handle data: check that it really points to the right page.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Multilingual sites:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'With Polylang or WPML these links follow the language of the page. When an address you wrote here, or the WordPress privacy page, is a page of this site with a published translation, the bot in its answers and the privacy link under the welcome form open the translated page. With no translation, a password-protected translation, or an address on another site, the link stays as you wrote it.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Safety net:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'If the assistant ever writes a link to a page of your site that does not exist, that link is removed before the visitor sees it: the words stay, the broken link goes, so nobody lands on a 404 page. A link stays when it leads to a real page, post, product or category of your site, or to one of the pages listed here. Links to other websites are never touched.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Files and other real pages of the site:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'real links of your site that are not pages stay in the reply too: a file uploaded to the Media library, for example the PDF menu or price list you write in the instructions, the archive of a content type and the pages of categories, brands and tags. Only a link to a page that does not exist on the site is removed.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Addresses written out in full:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'when the bot writes a full address at the end of a sentence, the full stop or the comma that closes the sentence stays out of the link, so the link takes the customer to the right page.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Long dashes:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'the bot doesn\'t use them, and if a model writes one anyway, the plugin changes it before the reply reaches the customer: between two numbers or two prices, and between two days, two months or two sizes («Monday - Friday», «S-XL»), it becomes a short hyphen, so a price range or an interval stays readable; when it is attached to two words with no spaces, as in «Milan-Rome», it usually becomes a short hyphen too; in every other case it becomes a comma, and the commas the bot already wrote stay where they are. The widget\'s internal signals and links are never touched.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'The engine\'s reasoning:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'now and then an AI engine also writes its internal reasoning in the reply, for example «The customer is writing in English, so I reply in English.», a note on the language and tone to use, or a piece of technical text between angle brackets. The plugin removes it before the reply reaches the customer, and also removes it from the conversation summary sent by email. The rest of the reply, the widget\'s internal signals and the links stay as they are, and if removing it would leave nothing to read, the reply stays as it was.', 'sabriel-ai' ); ?></p>
			</div>
		</div>
		<?php
	}

	private function sezione_dashboard() {
		?>
		<div class="sab-doc-sezione" id="dashboard">
			<h1><?php Sabriel_Base::stampa( Sabriel_Base::icona( 'grafico', 26 ) ); ?> <?php esc_html_e( 'Dashboard', 'sabriel-ai' ); ?></h1>
			<p class="sab-doc-intro"><?php esc_html_e( 'The first page of the menu. It shows how the site is doing and how the bot is being used, and it holds the tool you need while you are still testing.', 'sabriel-ai' ); ?></p>
			<div class="sab-doc-voce">
				<h2><?php esc_html_e( 'General site analytics', 'sabriel-ai' ); ?></h2>
				<p class="sab-doc-percorso"><?php echo esc_html( 'Sabriel AI' . ' → ' . __( 'Dashboard', 'sabriel-ai' ) ); ?></p>
				<p><strong><?php esc_html_e( 'What it does:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'Total visits, distinct visitors, chats opened, daily average, attempts stopped by the anti-abuse limits and a ranking of the most visited pages over the last 30 days. Counting is anonymous and cookie-free: each visitor is recognized only for that same day, never tracked over time, and the data stays on your site.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'What it is for:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'To see whether the bot is opened or ignored, and which pages get the most visits. If there are visits but few chats opened, look at the bottom right corner of your pages, where the chat button sits: another chat, a cookie banner or a «back to top» button in the same corner draws attention away from it.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'With the statistics off:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'the Dashboard says so. With no data yet it tells you where to turn them back on; above older data a notice reminds you that new visits are not being counted, while those already collected stay visible for the 30 days the Dashboard shows and are deleted after 90 days. System status says so too, on the «Site traffic tracking» line, and security blocks are counted anyway.', 'sabriel-ai' ); ?> <?php esc_html_e( 'The numbers show even when security blocks are the only thing to count: with the statistics off, or on a new site with no visits yet.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'How long visits are kept:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'visit data is kept for 90 days and then deleted on its own: the cleanup runs every day, so no day stays longer.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Pages with non-Latin addresses:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'pages whose address is in Cyrillic, in Greek or with accented letters appear in «Most visited pages» with their real address, each on its own line.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Shared connections:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'visits coming from one single connection (an office, a school) are counted up to an hourly cap, so that a single source cannot inflate the numbers; when the hour is over, counting starts again on its own.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Review invitation:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'after at least ten conversations and a week since the first one, a box appears once at the top of the Dashboard asking you, if you like, for a review on WordPress.org. It offers nothing in return and does not ask for a particular rating. It closes for good with «No, thanks», with the X or by opening the review, and only administrators see it.', 'sabriel-ai' ); ?></p>
			</div>
			<div class="sab-doc-voce">
				<h2><?php esc_html_e( 'Unlock the limits', 'sabriel-ai' ); ?></h2>
				<p class="sab-doc-percorso"><?php echo esc_html( 'Sabriel AI' . ' → ' . __( 'Dashboard', 'sabriel-ai' ) . ' → ' . __( 'Tools', 'sabriel-ai' ) ); ?></p>
				<p><strong><?php esc_html_e( 'What it does:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'Removes for everyone the block on the daily message count, on chat summaries (three per hour per address) and on direct messages. Useful when you are the one who hit a limit while testing the bot: real customers, if they are not blocked, will not even notice.', 'sabriel-ai' ); ?> <?php esc_html_e( 'It also resets the count of PDF attachments and the hourly ceiling for the whole site.', 'sabriel-ai' ); ?> <?php esc_html_e( 'Whoever had hit the limit can write again as soon as they reopen the chat, without reloading the page.', 'sabriel-ai' ); ?> <?php esc_html_e( 'It also removes the cap of six summaries a day for the same address.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Why the summary limit exists:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'the address a visitor types in the chat is never verified. Without a cap, someone could have emails sent from your domain to a person over and over. Three per hour per address covers real use with room to spare, and takes the value out of the abuse. If you are testing with your own address and the fourth try in the same hour brings nothing, that is this cap and not a fault: this button clears it straight away.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'PDF attachments in the chat, every 24 hours:', 'sabriel-ai' ); ?></strong> <?php echo esc_html( sprintf( /* translators: %d: how many PDFs per visitor in 24 hours when the field is left empty (5) */ __( 'how many PDFs each visitor can attach in the chat in 24 hours, %d by default (Settings, Limits tab). The AI engine bills a PDF page by page, and a long one costs as much as many messages: above the number you choose the file does not reach the engine and the chat answers the customer by itself that they can send it to your email or try again the next day. This answer costs nothing. Pictures do not count.', 'sabriel-ai' ), (int) Sabriel_Module_Chat::PDF_GIORNO_MAX ) ); ?>
				</p>
				<p><strong><?php esc_html_e( 'Chat messages for the whole site, per hour:', 'sabriel-ai' ); ?></strong> <?php echo esc_html( sprintf( /* translators: %d: how many messages per hour for the whole site when the field is left empty (300) */ __( 'a safety ceiling for all visitors together, %d messages an hour by default (Settings, Limits tab). It stops abuse coming from many different connections, which the per-visitor limits cannot see, and keeps the spending on your AI key under control. Above the ceiling, until the end of the hour, the chat does not call the AI engine and visitors read a polite message: the chat has reached this hour\'s message limit, they can try again later or write to your email address. You get an email, at most one a day, telling you where to raise it. If your site really has many conversations, raise it; 0 switches it off.', 'sabriel-ai' ), (int) Sabriel_Module_Chat::TETTO_SITO_ORA ) ); ?>
				<p><strong><?php esc_html_e( 'Where the counts are saved:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'the limit counts and the proofs the chat needs are saved in a table of the plugin, in your site\'s database, not in the cache. So they hold also on sites with an object cache (Memcached or Redis, for example through a caching plugin), where before a limit could never trigger. Expired entries are removed by the daily clean-up. If your hosting does not allow creating the table, the plugin uses the previous system and tries again after an hour.', 'sabriel-ai' ); ?></p>
				</p>
			</div>
		</div>
		<?php
	}

	private function sezione_stato_sistema() {
		?>
		<div class="sab-doc-sezione" id="stato-sistema">
			<h1><?php Sabriel_Base::stampa( Sabriel_Base::icona( 'spunta', 26 ) ); ?> <?php esc_html_e( 'System status', 'sabriel-ai' ); ?></h1>
			<p class="sab-doc-intro"><?php esc_html_e( 'A snapshot of how the bot is configured right now: green means correctly set, red indicates something still missing, almost always with a direct link to fix it right away without having to look for it yourself in the menu.', 'sabriel-ai' ); ?></p>
			<div class="sab-doc-voce">
				<div class="sab-doc-live">
					<div class="sab-doc-live-label"><?php esc_html_e( 'How you see it in the panel', 'sabriel-ai' ); ?></div>
					<div style="display:flex;gap:10px;flex-wrap:wrap">
						<span class="sabdoc-badge-verde">✓ <?php echo esc_html( _x( 'Configured', 'status badge example', 'sabriel-ai' ) ); ?></span>
						<span class="sabdoc-badge-rossa">✗ <?php esc_html_e( 'Still empty', 'sabriel-ai' ); ?></span>
					</div>
				</div>
				<p><strong><?php esc_html_e( 'Why there\'s a page dedicated just to "checking":', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'The bot\'s settings are scattered across many different pages: without a summary, it would be easy to forget you left an important field empty on a page you don\'t visit often (the AI key, for example, is configured once and then it\'s easy to forget it exists). This page gathers everything in one place, so a single glance is enough to know if something\'s missing.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Last AI engine error:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'the row tells you whether the engine refused a request and how it ended: green if it never happened, red if the bot is stuck for a reason that does not clear up by itself (then the red dot also appears in the menu), yellow if it usually clears up by itself, gray if it is already solved or concerns an engine that is not selected now. The link takes you to AI Engine, where you find the reason and what to do. The same information goes into the technical summary for support, without provider texts and without keys.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Automatic cleanup of expired data:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'the row turns red if the planned run is more than a day late: it means WordPress scheduled jobs (WP-Cron) are not running on this site, and without them old visit data is never deleted. Usually it is enough to ask your hosting provider to fix it. A site without visits for a few hours does not trigger the warning.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Live key test:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'it is done from the AI Engine page, with the «Test this key» button: System status has a button that takes you there. It sends a real test message to the chosen AI engine and confirms everything really works, from the key through to the response, not just that the field was filled with something that looks like a valid key.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'If you import the wrong file you can go back:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'importing replaces the whole configuration, so before doing it the plugin sets the current one aside and shows you a button to put it back as it was. If the file you pick contains no Sabriel AI setting at all, it is rejected without touching anything, and when it does go through, the plugin tells you how many settings it applied: if you read one where you expected a hundred, you notice straight away.', 'sabriel-ai' ); ?> <?php esc_html_e( 'Every value in the file is checked with the same rules as the panel: one that cannot be used (an invalid email, a language that does not exist, a badly written color) is not applied, its default value takes its place, and the message names it. A file made only of unusable values is not imported, and the message names the wrong values.', 'sabriel-ai' ); ?> <?php esc_html_e( 'A file saved again with Windows Notepad imports all the same. Yes/no boxes written as words, such as «false» or «no», are not applied and the message names them. A website address with a space or with Cyrillic or Greek letters comes back from the file exactly as it was saved. The button to go back is there even if you had no settings before: in that case you go back to the defaults.', 'sabriel-ai' ); ?> <?php esc_html_e( 'If you click the import button more than once while the page is loading, the import is done only once: the configuration set aside stays the previous one, not the one just imported. The same goes for the button that puts it back and for the report, which goes out only once.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Are the keys really encrypted?', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'One line on the page answers this question by checking the server, not by guessing. On some very old hosting the component needed for encryption is missing: in that case a red box appears explaining what to ask your host\'s support team, instead of letting you believe your keys are safe when they are not.', 'sabriel-ai' ); ?> <?php esc_html_e( 'If a key was left in plain text because it was saved when the server could not encrypt, just press «Save AI engine» on the AI Engine page: it is encrypted right away, without pasting it again.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Support email', 'sabriel-ai' ); ?>:</strong> <?php esc_html_e( 'if you do not give one of your own, the WordPress administrator\'s address is published in its place: in the chat and in the code of every page of the site. This line tells you right away, instead of letting you find out from the spam that starts arriving.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Duplicate copies of the plugin:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'If old Sabriel AI code pasted in by hand is still active on the site (for example from before it became a plugin), the panel detects it and names it. This is the situation that throws sites into error during a migration, and without this indicator it would be extremely hard to work out.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Export / Import configuration:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'downloads a file with all your current settings: handy as a backup before major changes, or to copy the same configuration onto another site with similar characteristics. The AI engine keys are not included in the export (they stay encrypted and separate for safety): after an import they will have to be entered again by hand.', 'sabriel-ai' ); ?> <?php esc_html_e( 'One thing worth knowing: a file exported from the complete edition also carries appearance values that this edition has no control for. Those are skipped on import, and whatever your site already had is left as it was. Everything this edition does manage comes across normally, so a configuration moved between two sites running this edition arrives complete.', 'sabriel-ai' ); ?> <?php esc_html_e( 'A color that is not written as a proper color is not applied either, whatever file it came from, and the default color takes its place: colors end up inside the stylesheet of the chat window, so only real color values are accepted there.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Copy technical info and report a problem:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'the «Copy technical info for support» button copies a complete summary of the installation to paste into a message, and the «Found a problem? Report it» form on the same page sends that same summary to the plugin author together with what you write. Email addresses that appear in the last sending error are masked, only the domain stays, so your customers\' addresses do not end up in a report. If the screenshot you attach is larger than your server accepts, the report goes anyway and the page tells you the screenshot did not arrive; if the file is so large that the server throws away the whole request, a notice at the top of the page tells you and nothing is sent. The screenshot is kept only in the server\'s temporary folder, and deleted once the report has been sent.', 'sabriel-ai' ); ?> <?php esc_html_e( 'The «Last recorded send failure» line also shows the subject of the email that did not go out, with the addresses masked the same way. For this plugin\'s emails that carry the visitor\'s details in the subject, such as your copy of a chat summary, it keeps a subject without the visitor\'s name and address, so not even a failed email leaves them in your database.', 'sabriel-ai' ); ?> <?php esc_html_e( 'Addresses are masked in the error of the last send test too. Above the report form, «See the summary that is sent» opens it in full, so you can read it before sending. If the report does not go, what you wrote stays in the form. A screenshot saved as .jfif or .jpe, or without an extension, is accepted like any other JPEG, and on a multisite network the network\'s upload limit does not stop the report: the screenshot never enters the media library.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Last recorded send failure:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'after a failed send the row is red; as soon as another email from the site goes out, it turns gray and says when email started going out again, so an old failure does not stay red for months. A new failed send turns it red again.', 'sabriel-ai' ); ?></p>
				<div class="sab-doc-tip">💡 <?php esc_html_e( 'Check this page as soon as you finish configuring a new site, and every time the bot seems to behave strangely: often the cause of unexpected behavior is exactly a red line left here, not a real error in how the bot works.', 'sabriel-ai' ); ?></div>
			</div>
			<div class="sab-doc-voce" id="stato-dettagli">
				<h2><?php esc_html_e( 'Plugin details and changelog', 'sabriel-ai' ); ?></h2>
				<p class="sab-doc-percorso"><?php esc_html_e( 'Plugins → Installed plugins', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'What it does:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'In the row of the plugin, under its description and next to the version number, there is a «View details» link. It opens the window WordPress uses for plugins from the official directory: description, installation, frequently asked questions and the complete list of changes, version by version, without leaving the panel. The version you have installed is also written on this System status page.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Where that text comes from:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'From the plugin page on WordPress.org, which is built from the readme.txt file of the latest published version: if an update is waiting, that window already shows its changes. If your site cannot reach WordPress.org, the same window is built from the readme.txt file inside the plugin folder, and then it describes exactly the version installed on this site.', 'sabriel-ai' ); ?></p>
			</div>
		</div>

		<?php
	}

	private function sezione_privacy() {
		$motore = class_exists( 'Sabriel_Module_AI' ) ? Sabriel_Module_AI::PROVIDERS[ Sabriel_Module_AI::provider_attivo() ][0] : '';
		?>
		<div class="sab-doc-sezione" id="privacy">
			<h1><?php Sabriel_Base::stampa( Sabriel_Base::icona( 'lucchetto', 22 ) ); ?> <?php esc_html_e( 'Privacy and data', 'sabriel-ai' ); ?></h1>
			<p class="sab-doc-intro"><?php esc_html_e( 'This page lists, without beating about the bush, which data leaves your site, which is kept and for how long, and which limits are worth knowing about. It is there to help you write your site\'s privacy policy: nobody can do that for you, because it depends on how you use the plugin and where you are based.', 'sabriel-ai' ); ?> <?php esc_html_e( 'WordPress also offers this summary ready to paste: Settings, Privacy, policy guide.', 'sabriel-ai' ); ?></p>
			<div class="sab-doc-warn">⚠️ <?php esc_html_e( 'This page describes how the plugin works, it is not legal advice. If you collect customer data in the European Union, have it read by whoever looks after your privacy compliance.', 'sabriel-ai' ); ?></div>

			<div class="sab-doc-voce" id="privacy-uscita">
				<h2><?php esc_html_e( 'What leaves your site', 'sabriel-ai' ); ?></h2>
				<p><strong><?php esc_html_e( 'The AI service.', 'sabriel-ai' ); ?></strong>
				<?php
				if ( $this->in_export ) {
					/* (DO5) Same sentence without the engine name: the exported file is published outside the site. */
					esc_html_e( 'Every message the visitor writes in the chat, together with the attachments they upload and your business information (price list, opening hours, contact details), is sent to the AI service you have chosen. That is how the bot works: without sending it, there would be no reply. How that data is handled and for how long is decided by the AI service, not by this plugin: its terms are what apply.', 'sabriel-ai' );
				} else {
					printf(
						/* translators: %s: name of the active AI engine, e.g. Google Gemini */
						esc_html__( 'Every message the visitor writes in the chat, together with the attachments they upload and your business information (price list, opening hours, contact details), is sent to the AI service you have chosen, currently %s. That is how the bot works: without sending it, there would be no reply. How that data is handled and for how long is decided by the AI service, not by this plugin: its terms are what apply.', 'sabriel-ai' ),
						esc_html( $motore )
					);
				}
				?>
				</p>
				<div class="sab-doc-warn">⚠️ <?php esc_html_e( 'One special case to be aware of: Anthropic\'s Fable 5.2 model requires data to be kept for 30 days and is not available with the no-retention mode. If that is a problem for your clients, pick a different model on the AI Engine page.', 'sabriel-ai' ); ?></div>
				<p><strong><?php esc_html_e( 'The visitor\'s name.', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'The first name the visitor gives can reach the AI service too: it is in the greeting that opens the chat, which is part of the conversation, and the briefing prepared for WhatsApp is written by the AI service with their full name.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'The line under the welcome form.', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'Before starting, the visitor reads what their details are used for and that the conversation is processed by an artificial intelligence service, followed by a link to your privacy policy: the page of the «privacy» row in Settings, Page links or, if there is none, the page set and published in WordPress (Settings, Privacy). The link takes the color of the line and is underlined, so it stays visible even with themes that color links white.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Voice messages.', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'If a visitor uses the microphone button, the speech is turned into text by their own browser, which usually does it on its maker\'s servers: Chrome sends the audio to Google, Edge to Microsoft, and Safari may send it to Apple, under that company\'s own terms. Your site never receives the audio and the plugin stores none of it: only the resulting text arrives, like a typed message.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'The emails.', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'When the conversation ends (the visitor closes the chat, stays five minutes without writing or leaves the page), the summary of the conversation is emailed to you, at your support email, and to the address the visitor gave in the chat. If the visitor leaves without closing the chat, the summary waits on your site until it is sent, usually about five minutes, and is then deleted. The messages a visitor writes to you from the box inside the chat reach you by email too. They leave through your site\'s own mail system, so they also pass through whatever email service your site uses to send mail.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Nothing else.', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'Outside these cases the plugin sends data to no one else: not to whoever created it (unless you yourself send a problem report from the System status page), not to analytics services, not to advertising networks.', 'sabriel-ai' ); ?></p>
			</div>

			<div class="sab-doc-voce" id="privacy-conservazione">
				<h2><?php esc_html_e( 'What stays saved, and where', 'sabriel-ai' ); ?></h2>
				<p><strong><?php esc_html_e( 'Visits to the site.', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'The plugin counts page visits and how many chats are opened. To avoid counting the same person twice, it builds a short code out of the browser, which changes every day, without saving anything on the visitor\'s device. There is no name, no email, no IP address: just that code and the paths visited, kept for 90 days and then deleted automatically.', 'sabriel-ai' ); ?></p>
				<div class="sab-doc-warn">⚠️ <?php esc_html_e( 'Worth knowing: with a cookie banner that uses the WP Consent API (almost all of them do) or with Complianz, this count starts only after the visitor accepts statistics, also when they accept on the same page, and whoever refuses is not counted. Without a banner it does not ask the visitor for consent, so remember to mention it in your privacy notice alongside your other analytics tools. It can be switched off: Settings, Limits tab. Turn it off and no visit is counted at all.', 'sabriel-ai' ); ?> <strong>&laquo;<?php echo esc_html( __( 'Collect visit statistics', 'sabriel-ai' ) ); ?>&raquo;</strong></div>
			</div>
			<div class="sab-doc-voce" id="priv-statistiche">
				<h2><?php esc_html_e( 'Collect visit statistics', 'sabriel-ai' ); ?></h2>
				<p><strong><?php esc_html_e( 'What it counts:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'page views, how many different visitors and how many chats were opened. It is stored on your own site, day by day, and nothing is sent anywhere.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Why it matters in the EU:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'to tell one visitor from another the widget builds a short code out of nine characteristics of the browser: the way the browser identifies itself, its language, the screen size and color depth, the time zone, the number of processor cores, the platform, whether cookies are enabled and how many plugins it reports. No cookie is written and the code never leaves your site, but under European rules reading those characteristics still counts as accessing the visitor\'s device, so it has to be declared, or consented to, like any other analytics. If you would rather not collect statistics, switch them off: the chat keeps working, only the counters go quiet.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'With a cookie banner:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'if your site has a cookie banner that uses the WP Consent API (almost all of them do) or Complianz, the widget sends the counts only after the visitor accepts statistics, also when they accept on the same page, and whoever refuses or withdraws consent is not counted. Without a banner it works as before. The chat itself and its abuse limits do not depend on this consent. For developers: the sabriel_ai_gestore_consenso filter picks the banner to follow (\'wpconsent\', \'complianz\' or empty for none).', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'The same code also protects the chat:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'the widget sends it to your site with every chat message and with each check on the daily limit, because that limit is counted per device as well as per connection and per email address. This does not depend on the statistics switch: it happens even with the statistics off, so mention it in your privacy notice too. On your site the code is kept only in scrambled form, inside counters that disappear after 24 hours.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'Where the switch is:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'Settings, Limits tab. System status also shows whether it is on or off, so you can check it in one glance.', 'sabriel-ai' ); ?> <strong>&laquo;<?php echo esc_html( __( 'Collect visit statistics', 'sabriel-ai' ) ); ?>&raquo;</strong></p>
				<p><strong><?php esc_html_e( 'The conversations and the contacts.', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'The traffic counts and the whole configuration stay inside your WordPress, in your database: they are not copied anywhere. Conversations and the visitor\'s contact details are not saved in your database: the visitor\'s own browser keeps them for the chat history, the messages go to the AI engine to get the replies, and the summary reaches you and the visitor by email, as described in «What leaves your site».', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'The AI service keys.', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'They are saved encrypted, so not even by looking inside the database can they be read in clear. For that to be possible the PHP OpenSSL extension is needed: it is there almost always, and the System status page tells you whether it really is on your server. If it is missing, the key stays written in clear and there you see it stated plainly. If one day the WordPress security keys change or you move the site, the encrypted keys may become unreadable: the panel tells you and you just enter them again.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'When you uninstall.', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'Deleting the plugin from the Plugins screen always removes its whole configuration, the AI keys, the visit counters, the limit counts and its scheduled tasks. The switch «Also delete customer data left over from a previous version» (Settings, Limits tab) is off by default and only concerns that: customer data left on the site by an earlier version, such as appointments, quotes and saved conversations of the complete edition. Switch it on before uninstalling if you want those deleted too.', 'sabriel-ai' ); ?> <?php esc_html_e( 'The only exception: if the complete edition of Sabriel AI is also installed on this site, even switched off, deleting this edition removes nothing, because the two share the same settings and keys.', 'sabriel-ai' ); ?> <?php esc_html_e( 'The usage figures of the AI engine are always deleted too, with the same exception.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'The day of the statistics:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'visits are counted in the days of your site\'s time zone (WordPress Settings, General), not in London days: the day starts at your site\'s midnight. On the day of the update a few hours of visits may land on the neighboring day, once only.', 'sabriel-ai' ); ?></p>
			</div>

			<div class="sab-doc-voce" id="privacy-limiti">
				<h2><?php esc_html_e( 'Limits worth knowing', 'sabriel-ai' ); ?></h2>
				<p><?php esc_html_e( 'These are three deliberate behaviors, not defects. We write them here because in some businesses they matter.', 'sabriel-ai' ); ?></p>
				<p><strong>1. <?php esc_html_e( 'The chat summary goes to the address written in the widget.', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'Anyone chatting can have a copy of the conversation sent to them by email. That address is not verified with a second confirmation message: it works like the "send me a copy" forms found on many sites. It means someone could enter another person\'s address and have that copy delivered to them. To limit this, each address can receive at most three summaries per hour, and at the bottom of the email there is always a line explaining where it comes from and that it can be ignored.', 'sabriel-ai' ); ?> <?php esc_html_e( 'Each address also receives at most six summaries a day, and a summary is sent only if, in the last 24 hours, the bot replied in a chat with that address.', 'sabriel-ai' ); ?> <?php esc_html_e( 'If the name written in the chat contains a web address, an email or four or more digits, the greeting at the top of the email stays without a name and the welcome sentence with that name is left out of the visitor\'s copy.', 'sabriel-ai' ); ?> <?php esc_html_e( 'In that copy, the bot\'s replies are only the ones the bot really wrote in that chat. In the summary that reaches you, a line the site cannot recognize as written by the bot (for example in a conversation started before a plugin update) is marked «unverified line», and it is left out of the visitor\'s copy.', 'sabriel-ai' ); ?> <?php esc_html_e( 'Links to the pages of your own site and to your support email stay clickable; links to other sites are shown with their full address, so the reader always sees where they lead.', 'sabriel-ai' ); ?></p>
				<p><strong>2. <?php esc_html_e( 'Behind certain protection services all visitors look like a single one.', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'The anti-abuse brakes count requests per connection. The plugin already recognizes Cloudflare and works out who the real visitor is. If your site sits behind a different system instead (nginx, Varnish, AWS or Sucuri, for example), every visitor may look like the same connection: in that case the limits run out far sooner than expected. It is fixed by telling the plugin which system to trust.', 'sabriel-ai' ); ?> <?php esc_html_e( 'Meanwhile the plugin notices it on its own: when every visitor arrives from an internal network address, the per-connection message limit is ten times higher, so the chat does not stop for everyone after a few messages. The limits per device and per email stay as you set them.', 'sabriel-ai' ); ?></p>
				<p><strong>3. <?php esc_html_e( 'The daily message cap is counted three ways at once.', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'A visitor is stopped when any one of three counts is full: their network address, their device, or the email address they gave. That is why on a shared connection (an office, a cafe, a hotel) one heavy user can stop the others for the rest of the day. A message that gets refused is not counted against anyone: only messages that actually reach the assistant do.', 'sabriel-ai' ); ?></p>
				<div class="sab-doc-tip">💡 <?php esc_html_e( 'For developers: the systems to be treated as trusted are added with the sabriel_ai_range_proxy_attendibili filter.', 'sabriel-ai' ); ?></div>
			</div>
		</div>
		<?php
	}

	private function sezione_premium() {
		?>
		<div class="sab-doc-sezione" id="premium">
			<h1><?php Sabriel_Base::stampa( Sabriel_Base::icona( 'lucchetto', 22 ) ); ?> <?php esc_html_e( 'Complete edition', 'sabriel-ai' ); ?></h1>
			<p class="sab-doc-intro"><?php esc_html_e( 'This edition is free and complete in itself: chat with three AI engines to choose from, a customizable widget, nine languages, anti-abuse limits, traffic analysis and direct contact by email. There are no locked features to unlock and no licenses to activate: what you see in the panel is all there is.', 'sabriel-ai' ); ?></p>
			<p><?php esc_html_e( 'There is also a paid full edition, sold separately, which adds things not included here: appointments in chat, PDF quotes, lead scoring, a site check on a prospective customer, portfolio, recoverable conversation history, reading of your site\'s pages, a Mailchimp connection and a protection pack for WordPress. The "Complete edition" page in the menu lists them one by one and leads to the purchase.', 'sabriel-ai' ); ?></p>
			<?php if ( class_exists( 'Sabriel_Module_Prezzi' ) ) { Sabriel_Module_Prezzi::render_tabella_piani( [ 'id' => 'sabdoc', 'pubblico' => $this->in_export, 'lingua' => $this->lingua_export ] ); } ?>
			<div class="sab-doc-voce">
				<p><strong><?php esc_html_e( 'Why the boundary is "how many sites" and not "which functions":', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'An agency managing 10 sites for different clients does not need different features from someone with a single site: it needs to install the same plugin several times. That is why the three paid plans contain the same things and differ only in the number of sites.', 'sabriel-ai' ); ?></p>
				<p><strong><?php esc_html_e( 'The buy buttons in the exported documentation:', 'sabriel-ai' ); ?></strong> <?php esc_html_e( 'in the HTML page you download from the Documentation they lead to the checkout like the ones in the panel. If a reader cancels the payment, they go back to the product page, the Italian one for a file in Italian and the English one for every other language, and not to the site you exported from.', 'sabriel-ai' ); ?></p>
			</div>
		</div>
		<?php
	}

}
