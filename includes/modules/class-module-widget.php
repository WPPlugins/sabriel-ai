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
		return self::motore_configurato() || current_user_can( 'manage_options' );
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

		wp_enqueue_style(
			'sabriel-ai-widget',
			SABRIEL_AI_URL . 'public/css/widget.css',
			[],
			$this->versione_asset( 'public/css/widget.css' )
		);

		wp_add_inline_style( 'sabriel-ai-widget', '#sar{' . Sabriel_Module_Branding::css_variables() . '}' );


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
			'liveWhatsapp'       => __( 'WhatsApp - quick reply', 'sabriel-ai' ),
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

	public static function locale_js() {
		return str_replace( '_', '-', self::locale_widget() );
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
