<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sabriel_Module_Widget extends Sabriel_Module {

	public function get_id() {
		return 'widget';
	}

	public function register_hooks() {
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_assets' ] );

		add_action( 'wp_footer', [ $this, 'render_markup' ], 5 );
	}

	public static function motore_configurato() {
		if ( ! class_exists( 'Sabriel_Module_AI' ) ) {
			return true;

		}
		$sab_provider = Sabriel_Module_AI::provider_attivo();
		$sab_opzione  = Sabriel_Module_AI::PROVIDERS[ $sab_provider ][1] ?? '';
		if ( '' === $sab_opzione ) {
			return true;
		}
		$sab_grezza = (string) get_option( $sab_opzione, '' );
		if ( '' === $sab_grezza ) {
			return false;
		}
		return class_exists( 'Sabriel_Crypto' )
			? '' !== (string) Sabriel_Crypto::decrypt( $sab_grezza )
			: true;
	}

	private static function widget_da_mostrare() {
		if ( self::pagina_senza_widget() ) {
			return false;
		}
		return self::motore_configurato() || current_user_can( 'manage_options' );
	}

	/**
	 * True on the pages where the widget must not load at all.
	 *
	 * - AMP pages: the widget JavaScript is removed there while markup and CSS stay, so the round chat button showed
	 *   and did not open.
	 * - A page loaded INSIDE the editor of a page builder (Elementor, Avada Live, Divi, Beaver Builder, Bricks, Oxygen,
	 *   WPBakery, Thrive, Breakdance, Brizy, SiteOrigin): the widget covered the work area and every load counted as
	 *   a visit.
	 * The Customizer preview is left out on purpose: the owner wants to see the widget there.
	 * Call it from wp_enqueue_scripts onwards only (amp_is_request() cannot answer earlier).
	 * The filter is for special cases: return true to remove the widget from a page.
	 */
	private static function pagina_senza_widget() {
		$sab_senza = false;
		if ( ( function_exists( 'amp_is_request' ) && amp_is_request() )
			|| ( function_exists( 'ampforwp_is_amp_endpoint' ) && ampforwp_is_amp_endpoint() ) ) {
			$sab_senza = true;
		}
		foreach ( [ 'elementor-preview', 'fb-edit', 'et_fb', 'fl_builder', 'bricks', 'ct_builder', 'vc_editable', 'tve', 'breakdance', 'breakdance_iframe', 'brizy-edit-iframe', 'siteorigin_panels_live_editor' ] as $sab_parametro ) {
			if ( isset( $_GET[ $sab_parametro ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only checks IF the parameter is there, the value is not used.
				$sab_senza = true;
				break;
			}
		}
		/* Avada Live: the page inside the editor comes with builder and builder_id together. */
		if ( isset( $_GET['builder'], $_GET['builder_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- as above.
			$sab_senza = true;
		}
		return (bool) apply_filters( 'sabriel_ai_pagina_senza_widget', $sab_senza );
	}

	/**
	 * The version appended to the URL of the widget CSS and JS.
	 *
	 * The plugin version alone is not enough: when the files change under the same number (an
	 * updated package installed over the same version, or a release where only the plugin
	 * header was bumped) the URL stays identical, and browsers, caching plugins and CDNs keep
	 * serving the old copy. What comes out does not look like a cache problem: the new markup
	 * arrives with the old CSS and JS, so part of the widget looks right and part does not.
	 * With the time the file was last changed in the URL, every real change of the file loads
	 * it again. Same approach as the complete edition.
	 *
	 * @param string $relativo Path inside the plugin folder.
	 * @return string
	 */
	private function versione_asset( $relativo ) {
		$percorso = SABRIEL_AI_DIR . $relativo;
		$quando   = is_readable( $percorso ) ? filemtime( $percorso ) : false;
		return $quando ? SABRIEL_AI_VERSION . '.' . $quando : SABRIEL_AI_VERSION;
	}

	public function enqueue_assets() {

		if ( ! self::widget_da_mostrare() ) {
			return;
		}

		/*
		 * (Mega test, 25 November 2026, PageSpeed) The widget stylesheet is only REGISTERED here: render_markup() prints
		 * it in the footer, right before the widget markup. In the <head> it blocked the rendering of the whole page
		 * (PageSpeed: "render-blocking requests") for a widget that sits at the bottom. Printed there, the page renders
		 * without waiting for it and the widget, which comes after it, appears already styled. The inline styles below
		 * (colors) stay attached to the stylesheet and go with it. No media="print" with onload: that is inline
		 * JavaScript, and with plugins that combine CSS the stylesheet could stay "print only".
		 */
		wp_register_style(
			'sabriel-ai-widget',
			SABRIEL_AI_URL . 'public/css/widget.css',
			[],
			$this->versione_asset( 'public/css/widget.css' )
		);

		/* (fix 5, November 2026) Same selector as the starting variables in widget.css (#sar and #sar-toast, no longer
		   :root): with equal selectors the later rule wins, so the colours chosen in the settings still win. */
		wp_add_inline_style( 'sabriel-ai-widget', '#sar,#sar-toast{' . Sabriel_Module_Branding::css_variables() . '}' );


		wp_enqueue_script(
			'sabriel-ai-widget',
			SABRIEL_AI_URL . 'public/js/widget-body.js',
			[],
			$this->versione_asset( 'public/js/widget-body.js' ),
			true
		);

		$sab_lingua_cambiata = self::apri_lingua_bot();

		$sab_i18n = self::stringhe_js();

		self::chiudi_lingua_bot( $sab_lingua_cambiata );

		wp_localize_script( 'sabriel-ai-widget', 'SabrielAI', [

			'i18n'            => $sab_i18n,

			'maxAllegatoByte' => self::max_allegato_byte(),

			'leggePdf'        => class_exists( 'Sabriel_Module_AI' ) ? Sabriel_Module_AI::motore_legge_pdf() : true,
			'notifyEmail'     => ( Sabriel_Module_Settings::get( 'support_email' ) ?: get_option( 'admin_email' ) ),
			'whatsappNumber'  => Sabriel_Module_Settings::get( 'whatsapp_number' ),
			'businessName'    => self::nome_attivita_visibile(),

			'localeJs'           => self::locale_js(),
			/* On sites in more than one language the language of this page, which the widget sends back with every
			   request (sab_lang): see Sabriel_Module_Settings::lingua_della_pagina(). Empty on other sites. */
			'linguaPagina'       => Sabriel_Module_Settings::lingua_della_pagina(),
			/* Site time zone for the widget (visits; calendar where present): see sabOggiSito() in widget-body.js. */
			'fusoSito'           => wp_timezone_string(),
			'offsetSito'         => (int) wp_timezone()->getOffset( new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ) ),

			'phoneDisplay'    => Sabriel_Module_Settings::get( 'phone_display' ),

			'emailTemporanee' => Sabriel_Helpers::domini_usa_e_getta(),
			'restUrl'         => esc_url_raw( rest_url( 'sabriel/v1' ) ),
			'statistiche'     => Sabriel_Module_Settings::get( 'statistiche_attive' ) ? 1 : 0,
			/* (fix 9, December 2026) the site keeps the summary handed over when the page is left and sends it once
			   (widget-body.js, SAB_ATTESA) */
			'riepilogoAttesa' => 1,
			/* (fix 4, November 2026) the cookie banner, if there is one: the counts wait for the «statistics» consent (widget-body.js) */
			'consenso_stat'   => class_exists( 'Sabriel_Module_Traffico' ) ? Sabriel_Module_Traffico::gestore_consenso() : '',
			'botName'         => Sabriel_Module_Branding::get( 'bot_name' ),
			'logoUrl'         => esc_url_raw( Sabriel_Module_Branding::get( 'logo_url' ) ),
		] );
	}

	public static function nome_attivita_visibile() {
		$nome = trim( (string) Sabriel_Module_Settings::get( 'business_name' ) );
		if ( '' !== $nome ) {
			return $nome;
		}
		return class_exists( 'Sabriel_Module_Branding' ) ? Sabriel_Module_Branding::nome_bot_predefinito() : '';
	}

	public function render_markup() {
		if ( ! self::widget_da_mostrare() ) {
			return;
		}
		$partial = SABRIEL_AI_DIR . 'public/partials/widget-markup.php';
		if ( ! file_exists( $partial ) ) {
			return;
		}
		/* (Mega test, 25 November 2026, PageSpeed) The widget stylesheet, with its inline styles, here and not in the
		   <head>: see enqueue_assets(). Before the markup, so the widget appears already styled. */
		wp_print_styles( [ 'sabriel-ai-widget' ] );

		$sab_lingua_cambiata = self::apri_lingua_bot();

		$bot_name      = Sabriel_Module_Branding::get( 'bot_name' );
		$business_name = self::nome_attivita_visibile();
		$logo_url      = Sabriel_Module_Branding::get( 'logo_url' );
		$iniziale      = Sabriel_Module_Branding::iniziale( $bot_name );

		/* The number in the bot language (comma or point), see max_allegato_mb_testo(). */
		$sab_max_allegato_mb = self::max_allegato_mb_testo( null, self::locale_widget() );

		$sab_legge_pdf = class_exists( 'Sabriel_Module_AI' ) ? Sabriel_Module_AI::motore_legge_pdf() : true;

		include $partial;

		self::chiudi_lingua_bot( $sab_lingua_cambiata );
	}

	private static function stringhe_js() {

		$sab_i18n_legge_pdf = class_exists( 'Sabriel_Module_AI' ) ? Sabriel_Module_AI::motore_legge_pdf() : true;

		return [
			/* translators: %1$s: customer name; %2$s: business name */
			'benvenuto'          => __( 'Hi %1$s! I\'m the assistant at %2$s. How can I help you today?', 'sabriel-ai' ),

			/* translators: %s: business contact email */
			'nonHoCapito'        => __( 'I didn\'t quite get that. Could you rephrase, or write to us at %s', 'sabriel-ai' ),

			/* translators: %s: support contact */
			'emailOggetto'       => __( 'Support %s', 'sabriel-ai' ),

			/* translators: %s: business VAT number */

			/* translators: %s: business contact email */
			'prevConnessioneKo'  => __( 'Connection error. Contact us at %s', 'sabriel-ai' ),

			'scriviPrima'        => __( 'Please write a message before sending.', 'sabriel-ai' ),

			'kwLive'             => __( 'whatsapp|contact|operator|human|person|someone|call|speak.*you|talk.*you|support|email.*you|write.*you|show|let me see|see it|again|where\\s*(is|are|can i find)|(can\'t|cannot|don\'t) (see|find)', 'sabriel-ai' ),

			'datiAggiornati'     => __( 'Details updated.', 'sabriel-ai' ),

			'imgAllegata'        => __( '[image attached]', 'sabriel-ai' ),
			'imgBreve'           => __( '[image]', 'sabriel-ai' ),
			'waUltimiMsg'        => __( 'Latest messages:', 'sabriel-ai' ),
			'mailChatSep'        => __( '--- Chat ---', 'sabriel-ai' ),
			'utenteAnonimo'      => __( 'Anonymous user', 'sabriel-ai' ),
			'limiteGiornaliero'  => __( 'Daily limit reached', 'sabriel-ai' ),
			'compilaModulo'      => __( 'Please fill in the initial form first.', 'sabriel-ai' ),
			'nomeVuoto'          => __( 'First name cannot be empty.', 'sabriel-ai' ),
			'cognomeVuoto'       => __( 'Last name cannot be empty.', 'sabriel-ai' ),
			'emailNonValida'     => __( 'Invalid email address.', 'sabriel-ai' ),
			'emailTemporanea'    => __( 'We don\'t accept temporary or disposable email addresses. Please use an address you check regularly.', 'sabriel-ai' ),
			'servizioOccupato'   => __( 'The service is very busy right now. Please try again in a few seconds.', 'sabriel-ai' ),
			/* The hourly ceiling of the whole site (see tetto_sito_superato() in class-module-chat.php). */
			/* translators: %s: contact email of the business */
			'chatMoltoRichiesta' => __( 'The chat has reached the message limit set for this hour. Please try again later, or write to us at %s and we will get back to you.', 'sabriel-ai' ),
			/* A PDF above the daily limit: fixed sentence, the engine is not called (see pdf_oltre_il_limite() in class-module-chat.php). */
			/* translators: %s: contact email of the business */
			'pdfLimiteGiorno'    => __( 'Today you have already sent the maximum number of PDFs the chat reads in a day, so this one was not read. You can email it to %s or try again tomorrow.', 'sabriel-ai' ),
			/* translators: %s: business contact email */
			'servizioErrore'     => __( 'The service isn\'t responding correctly right now (technical error on the server side). Try again shortly or write to us at %s', 'sabriel-ai' ),
			'chatInattiva'       => __( 'There\'s been no reply for a while. The chat will close automatically. Just reopen it whenever you want to continue.', 'sabriel-ai' ),
			'allegatoAnteprima'  => __( 'Attachment preview', 'sabriel-ai' ),
			'waChatDa'           => __( 'Chat from:', 'sabriel-ai' ),

			'waBriefingEtichettaRisposta' => __( 'HOW TO REPLY:', 'sabriel-ai' ),
			/* translators: %1$s: business name; %2$s: customer name; %3$s: label of the advice line; %4$s: conversation text */
			'waBriefingPrompt'   => __( "Analyze this conversation and write a briefing in the THIRD PERSON for the team at %1\$s who will reply on WhatsApp. Readable at a glance.\n\nReply ONLY in this format:\n\nThe customer %2\$s got in touch via chat.\n\nWHAT THEY WANT: [what they are looking for]\nWHAT THEY ASKED: [main questions]\nSITUATION: [the customer's sector or type of business, budget, urgency, other relevant details]\nMAIN CONCERN: [their uncertainty or objection]\n%3\$s [tone advice in 1 sentence]\n\nCONVERSATION:\n%4\$s", 'sabriel-ai' ),
			'liveWhatsapp'       => __( 'WhatsApp', 'sabriel-ai' ),
			/* The WhatsApp button while the summary for the team is being prepared (four seconds at most). */
			'livePreparo'        => __( 'Preparing your message…', 'sabriel-ai' ),
			'limiteContattaci'   => __( 'Contact us now', 'sabriel-ai' ),
			'statoOnline'        => __( 'Online', 'sabriel-ai' ),
			'rispondiQui'        => __( "\n\n→ Reply here to continue.", 'sabriel-ai' ),
			'limiteRaggiunto'    => __( 'You\'ve used all the messages available for today. For immediate assistance, contact us directly.', 'sabriel-ai' ),

			'micNegato'          => __( 'Microphone permission denied: check it in your browser settings.', 'sabriel-ai' ),
			'micNonSentito'      => __( 'I didn\'t catch that, please try again.', 'sabriel-ai' ),

			'allegatoLimite'     => $sab_i18n_legge_pdf
				/* translators: %s: maximum attachment size, e.g. "5 MB" */
				? __( 'You can attach 1 image or PDF, up to %s.', 'sabriel-ai' )
				/* translators: %s: maximum attachment size, e.g. "5 MB" */
				: __( 'You can attach 1 image, up to %s.', 'sabriel-ai' ),
			/* translators: %s: maximum attachment size */
			'allegatoTroppoGr'   => __( 'File too large. Maximum %s.', 'sabriel-ai' ),
			/* The size that goes into the two notices above, already written: the same number as
			   the tooltip of the paperclip (max_allegato_mb_testo()), worked out here in the bot
			   language, and the unit in that language too, as in the tooltip ("Mo" in French). */
			/* translators: %s: number of megabytes, already written with the decimal separator of the language (e.g. 5, 5.8 or 0.6). Only the unit needs translating, e.g. "Mo" in French, "МБ" in Russian. */
			'allegatoMax'        => sprintf( __( '%s MB', 'sabriel-ai' ), self::max_allegato_mb_testo( null, self::locale_widget() ) ),
			'allegatoFormato'    => $sab_i18n_legge_pdf
				? __( 'Unsupported format. Please use JPG, PNG, WebP or PDF.', 'sabriel-ai' )
				: __( 'Unsupported format. Please use JPG, PNG or WebP.', 'sabriel-ai' ),

			'allegatoNientePdf'  => __( 'I can\'t read PDFs. Attach an image instead, or paste the text of the document here and we\'ll go through it together.', 'sabriel-ai' ),
			'allegatoRotto'      => __( 'This image seems damaged or unreadable: please try another one.', 'sabriel-ai' ),

			'cronVuota'          => __( 'No saved conversations', 'sabriel-ai' ),
			'cronNonSalvata'     => __( 'Your browser storage is full: this conversation may not be saved.', 'sabriel-ai' ),
			/* translators: %s: date of the conversation */
			'cronSessioneDel'    => __( 'Session from %s - read only', 'sabriel-ai' ),
			/* The number of messages of a saved conversation, in the history list. Before it was
			   "5 msg" written in the JavaScript, the same in every language. The label form is right
			   with any number in every language (JavaScript has no _n()). */
			/* translators: %d: number of messages in the saved conversation. The number comes after the label and the colon, so the label does not change with the number (this form is right for 1 too). */
			'cronNumMsg'         => __( 'Messages: %d', 'sabriel-ai' ),
			'cronEliminaTutto'   => __( 'Delete the entire history?', 'sabriel-ai' ),
			'cronElimina'        => __( 'Delete', 'sabriel-ai' ),
			'cronNuovaConv'      => __( 'Start a new conversation', 'sabriel-ai' ),
			'invioKo'            => __( 'sending failed', 'sabriel-ai' ),
			'invioOk'            => __( '✓ Message sent! We\'ll get back to you as soon as possible.', 'sabriel-ai' ),
			'invioMessaggio'     => __( '✉ Send message', 'sabriel-ai' ),
			'invioInCorso'       => __( 'Sending...', 'sabriel-ai' ),
			'invioErrore'        => __( 'Sending error. Please try again.', 'sabriel-ai' ),
			'scriviViaEmail'     => __( '📧 Write by email', 'sabriel-ai' ),
			'liveContattaci'     => __( 'Contact us directly:', 'sabriel-ai' ),
			'limiteTitolo'       => __( 'Daily limit reached', 'sabriel-ai' ),
			'limiteEmail'        => __( 'Email', 'sabriel-ai' ),
			'oppureScrivi'       => __( 'Or write your message here...', 'sabriel-ai' ),
			'emailCorpo'         => __( "Hello,\n\nI need some help.\n", 'sabriel-ai' ),
			/* translators: %s: customer name */
			'emailNome'          => __( 'Name: %s', 'sabriel-ai' ),
			/* translators: %s: email address (same msgid used for the customer email and for the business contact email) */
			'emailEmail'         => __( 'Email: %s', 'sabriel-ai' ),

			/* translators: %d: deposit percentage */
			/* translators: %d: percentage due at the midpoint of the work */
			/* translators: %d: percentage due on delivery */
			/* translators: %s: date from which the service is available */
			'limiteDal'          => __( 'Available from %s', 'sabriel-ai' ),
			'limiteDomani'       => __( 'Available tomorrow', 'sabriel-ai' ),
			/* translators: %d: deposit percentage */

		];
	}

	public static function max_allegato_byte() {
		$post_max = wp_convert_hr_to_bytes( ini_get( 'post_max_size' ) );
		$tetto    = 10 * 1024 * 1024;
		/* (audit November 2026, AD4) The PHP memory counts too. For an attachment the request keeps in memory at the
		   same time the body that arrived, the JSON readings of WordPress and of the route and the body prepared for the
		   engine: about 7 times the file (measured: 67 MB more for a 10 MB file with OpenAI). With memory_limit at 128M
		   and a heavy site, an 8-10 MB attachment could end in «Allowed memory size exhausted». 80 MB are left to
		   WordPress, theme and plugins and the rest divided by 7 is the limit, never below 1 MB: with 128M the limit is
		   about 6.8 MB. With no memory limit (-1) or from about 150M up nothing changes. It stays a single function: the
		   button, the widget notices and the server-side check read this number. */
		$memoria = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
		if ( $memoria > 0 ) {
			$tetto = min( $tetto, max( 1024 * 1024, (int) floor( max( 0, $memoria - 80 * 1024 * 1024 ) / 7 ) ) );
		}
		if ( $post_max <= 0 ) {
			return $tetto;
		}

		$utile = $post_max - ( 200 * 1024 );
		if ( $utile <= 0 ) {
			return 256 * 1024;
		}
		$max = (int) floor( $utile * 3 / 4 );
		return min( $max, $tetto );
	}

	/**
	 * The attachment limit as the visitor reads it, in MB: the real limit rounded DOWN to one
	 * decimal (0.5, 1, 1.5, 5.8...), never 0, with the decimal separator of the language in use.
	 *
	 * The tooltip of the paperclip and the notices of the widget (allegatoMax in stringhe_js())
	 * use this same text, so they always agree. Before, the tooltip said "1 MB" when the limit
	 * was below 1 MB while the notices said "0MB", and both dropped the decimals (5.8 MB, the
	 * limit with PHP's default post_max_size of 8M, read "5"). Rounding down never promises more
	 * than the widget accepts. The only exception is a limit below 0.1 MB, possible only with a
	 * post_max_size under about 340 KB: it reads 0.1 rather than 0.
	 *
	 * The decimal separator. In the widget the number is written in the BOT language, which
	 * the caller passes as $locale (locale_widget()). number_format_i18n() alone was not
	 * enough: it follows the WordPress language, and apri_lingua_bot() switches that only
	 * when the WordPress language pack for the bot language is installed. Otherwise the site
	 * language stayed: an English site with a German bot read "Maximal 5.8 MB" instead of
	 * "5,8 MB". With $locale the number is written by PHP's intl extension, which knows the
	 * languages by itself, like toLocaleString() in the browser. Without intl it falls back
	 * to number_format_i18n(), which is right whenever WordPress has the bot language.
	 * Without $locale it is number_format_i18n(), as before.
	 *
	 * @param int|null $byte   Limit in bytes; null for the limit of this server.
	 * @param string   $locale Language to write the number in (e.g. 'de_DE'); empty for the
	 *                         language WordPress is using.
	 * @return string The number only, without the unit.
	 */
	public static function max_allegato_mb_testo( $byte = null, $locale = '' ) {
		$byte   = ( null === $byte ) ? self::max_allegato_byte() : (int) $byte;
		$decimi = max( 1, (int) floor( $byte * 10 / 1048576 ) );
		$cifre  = ( 0 === $decimi % 10 ) ? 0 : 1;
		$testo  = ( '' !== (string) $locale ) ? self::numero_nella_lingua( $decimi / 10, $cifre, (string) $locale ) : null;
		return ( null !== $testo ) ? $testo : number_format_i18n( $decimi / 10, $cifre );
	}

	/**
	 * A number written the way $locale writes it, with $cifre decimals, even when WordPress
	 * does not have that language installed. Null when PHP's intl extension is missing or
	 * cannot write it: the caller then uses number_format_i18n(). Same approach as
	 * Sabriel_Helpers::data_nella_lingua_in_uso() for dates.
	 *
	 * @param float  $numero The number.
	 * @param int    $cifre  How many decimals.
	 * @param string $locale Language (e.g. 'de_DE').
	 * @return string|null
	 */
	private static function numero_nella_lingua( $numero, $cifre, $locale ) {
		if ( ! class_exists( 'NumberFormatter' ) ) {
			return null;
		}
		try {
			$formato = NumberFormatter::create( $locale, NumberFormatter::DECIMAL );
			if ( ! $formato ) {
				return null;
			}
			$formato->setAttribute( NumberFormatter::MIN_FRACTION_DIGITS, $cifre );
			$formato->setAttribute( NumberFormatter::MAX_FRACTION_DIGITS, $cifre );
			$testo = $formato->format( $numero );
		} catch ( Exception $e ) {
			return null;
		} catch ( Error $e ) {
			return null;
		}
		return ( is_string( $testo ) && '' !== $testo ) ? $testo : null;
	}

	private static function carica_traduzioni( $locale ) {
		unload_textdomain( 'sabriel-ai' );

		if ( class_exists( 'WP_Translation_Controller' ) ) {
			WP_Translation_Controller::get_instance()->set_locale( $locale );
		}
		$candidati = [
			WP_LANG_DIR . '/plugins/sabriel-ai-' . $locale . '.mo',

			SABRIEL_AI_DIR . 'languages/sabriel-ai-' . $locale . '.mo',

		];
		foreach ( $candidati as $file ) {
			if ( file_exists( $file ) && load_textdomain( 'sabriel-ai', $file, $locale ) ) {
				return;
			}
		}
	}

	private static function apri_lingua_bot() {
		$locale = self::locale_widget();
		if ( $locale === get_locale() ) {
			return '';
		}
		/*
		 * (Fix 4, November 2026) NO switch_to_locale() ON SITES WITH MORE LANGUAGES. There Polylang or WPML decide the page
		 * language, sometimes after setup_theme (Polylang «language from the content»), while restore_previous_locale()
		 * always goes back to the language WordPress had at setup_theme: on an en_GB page with an en_US bot the page went
		 * back to the site language, Polylang reloaded its translations in that language, and the greeting bubble and the
		 * rest of the page came out in the wrong language. The widget texts are all the plugin's own: its dictionary is
		 * enough («solo-plugin», as when the WordPress language pack is missing), WordPress keeps the page language.
		 */
		if ( class_exists( 'Sabriel_Module_Settings' ) && Sabriel_Module_Settings::sito_multilingue() ) {
			self::carica_traduzioni( $locale );
			return 'solo-plugin';
		}
		$cambio_wp = switch_to_locale( $locale );
		self::carica_traduzioni( $locale );
		return $cambio_wp ? 'wp' : 'solo-plugin';
	}

	private static function chiudi_lingua_bot( $cambiata ) {
		if ( ! $cambiata ) {
			return;
		}
		if ( 'wp' === $cambiata ) {
			restore_previous_locale();
		}
		self::carica_traduzioni( get_locale() );
	}

	private static function locale_widget() {

		$mappa = class_exists( 'Sabriel_Module_Settings' ) ? Sabriel_Module_Settings::lingue_locali() : [];
		$lingua_bot = class_exists( 'Sabriel_Module_Settings' ) ? Sabriel_Module_Settings::bot_lingua_con_rilevamento() : 'en';
		return $mappa[ $lingua_bot ] ?? 'en_US';
	}

	/**
	 * The language the browser writes dates and numbers in, in WordPress form (e.g. en_GB).
	 *
	 * The plugin has ONE dictionary per language (en_US, es_ES, de_DE, pt_PT...), and locale_widget() returns that
	 * one. Dates and amounts depend on the COUNTRY though: on an en_GB site the short date of November 12 must read
	 * 12/11/2026, not 11/12/2026. So when the WordPress language (or the page language, with Polylang and WPML) is the
	 * SAME language as the bot, it wins with its country; when it is another language the dictionary one stays.
	 * Call locale_js() outside apri_lingua_bot()/chiudi_lingua_bot(): inside, get_locale() may already be the
	 * dictionary language.
	 *
	 * @return string
	 */
	private static function locale_formati() {
		$sab_bot  = self::locale_widget();
		$sab_sito = (string) get_locale();
		if ( 1 === preg_match( '/^([a-z]{2})_([A-Z]{2})(?:_|$)/', $sab_sito, $sab_pezzi )
			&& strtolower( substr( $sab_bot, 0, 2 ) ) === $sab_pezzi[1] ) {
			return $sab_pezzi[1] . '_' . $sab_pezzi[2];
		}
		return $sab_bot;
	}

	public static function locale_js() {
		return str_replace( '_', '-', self::locale_formati() );
	}

	/* The widget sentences in the bot language, the same ones the page hands to the widget:
	   the chat summary uses them to recognize the widget's own lines
	   (Sabriel_Module_Contatto::frase_del_widget()). */
	public static function stringhe_js_lingua_bot() {
		/* The visitor routes already run in the bot language (Sabriel_Module_Core::
		   forza_lingua_bot_rest()). Switching here and back would reload the SITE language
		   for the rest of that request: the summary email would come out in the site
		   language instead of the bot language. */
		if ( self::locale_widget() === determine_locale() ) {
			return self::stringhe_js();
		}
		$sab_lingua_cambiata = self::apri_lingua_bot();
		$sab_frasi           = self::stringhe_js();
		self::chiudi_lingua_bot( $sab_lingua_cambiata );
		return $sab_frasi;
	}
}
