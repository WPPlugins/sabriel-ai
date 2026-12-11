<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sabriel_Module_Status extends Sabriel_Module {

	const OPT_ERRORE_EMAIL = 'sabriel_ai_ultimo_errore_email';
	const OPT_PROVA_EMAIL  = 'sabriel_ai_ultima_prova_email';

	/* Mark saved with every send failure ('v'): a record without it was saved by an
	   earlier version, and ultimo_errore_email() cleans it once. */
	const VERSIONE_ERRORE_EMAIL = 2;

	public function get_id() {
		return 'status';
	}

	public function register_hooks() {

		add_action( 'admin_menu', [ $this, 'add_submenu' ], 35 );
		add_action( 'admin_menu', [ $this, 'add_warning_badge' ], 99 );

		add_action( 'wp_mail_failed', [ $this, 'registra_errore_email' ] );
		add_action( 'wp_mail_succeeded', [ $this, 'registra_invio_riuscito' ] );
	}

	/**
	 * (audit SG11) An email went out after the last recorded failure: the failure is marked
	 * as followed by a good send, with the time, so the «Last recorded send failure» row
	 * stops being red for good because of one old failure. It writes once per failure, then
	 * never again until the next failure (registra_errore_email() saves a new record
	 * without the mark, and the row turns red again).
	 */
	public function registra_invio_riuscito() {
		$e = get_option( self::OPT_ERRORE_EMAIL );
		if ( ! is_array( $e ) || ! $e || ! empty( $e['risolto'] ) ) {
			return;
		}
		$e['risolto'] = Sabriel_Helpers::now()->format( 'Y-m-d H:i:s' );
		update_option( self::OPT_ERRORE_EMAIL, $e, false );
	}

	/**
	 * The subject to record, instead of the real one, if the email being sent
	 * right now through invia_email_riservata() does not go out. Null when no
	 * such email is on its way.
	 *
	 * @var string|null
	 */
	private static $oggetto_per_il_registro = null;

	/**
	 * wp_mail() for this plugin's emails whose subject carries the visitor's data
	 * (name, email address), such as the owner's copy of a chat summary.
	 * ⚠ The email that goes out is EXACTLY the same: same arguments to wp_mail(),
	 * same result. Only what is written down if it fails changes: while this call
	 * lasts, registra_errore_email() records $oggetto_registro, a subject without
	 * the visitor's data, in place of the real one. Without it the last failure
	 * saved «Chat <business> - <name> <<address>>» in the database, against what
	 * the readme and the Documentation promise. Emails of other plugins keep
	 * their own subject, with the addresses covered.
	 *
	 * @param string       $oggetto_registro Subject to record if sending fails.
	 * @param string|array $a                Recipients, as for wp_mail().
	 * @param string       $oggetto          Real subject of the email.
	 * @param string       $corpo            Body of the email.
	 * @param string|array $intestazioni     Headers, as for wp_mail().
	 * @param string|array $allegati         Attachments, as for wp_mail().
	 * @return bool What wp_mail() returned.
	 */
	public static function invia_email_riservata( $oggetto_registro, $a, $oggetto, $corpo, $intestazioni = '', $allegati = [] ) {
		$sab_prima                     = self::$oggetto_per_il_registro;
		self::$oggetto_per_il_registro = (string) $oggetto_registro;
		try {
			return wp_mail( $a, $oggetto, $corpo, $intestazioni, $allegati );
		} finally {
			self::$oggetto_per_il_registro = $sab_prima;
		}
	}

	public function registra_errore_email( $errore ) {
		if ( ! is_wp_error( $errore ) ) {
			return;
		}
		$dati = $errore->get_error_data();
		$a    = '';
		if ( is_array( $dati ) && ! empty( $dati['to'] ) ) {
			$a = is_array( $dati['to'] ) ? implode( ', ', $dati['to'] ) : (string) $dati['to'];
		}
		/* ⚠ The subject is covered too, BEFORE cutting, like the error text: an email
		   of another plugin can carry an address in its subject. For this plugin's
		   emails with the visitor's data in the subject the subject without those
		   data is recorded instead (see invia_email_riservata()). */
		$sab_oggetto = ( null !== self::$oggetto_per_il_registro )
			? self::$oggetto_per_il_registro
			: ( ( is_array( $dati ) && ! empty( $dati['subject'] ) ) ? (string) $dati['subject'] : '' );
		update_option( self::OPT_ERRORE_EMAIL, [
			'quando'  => Sabriel_Helpers::now()->format( 'Y-m-d H:i:s' ),
			/* ⚠ The error text is saved with the addresses covered, like «a» below.
			   PHPMailer and mail servers almost always write the recipient into the
			   error («The following recipients failed: mario.rossi@...»), that is a
			   customer's email, and this text ends up in the technical summary that is
			   sent to support. It is covered BEFORE cutting: cutting first could leave
			   an address split in half, and uncovered. */
			'errore'  => mb_substr( self::maschera_indirizzi( (string) $errore->get_error_message() ), 0, 500 ),

			'a'       => $a ? preg_replace( '/^.*@/', '…@', $a ) : '',
			'oggetto' => '' !== $sab_oggetto ? mb_substr( self::maschera_indirizzi( $sab_oggetto ), 0, 120 ) : '',
			'v'       => self::VERSIONE_ERRORE_EMAIL,
		], false );
	}

	/**
	 * The last recorded send failure, read in ONE place: the System status page and
	 * the technical summary for support both read it through here.
	 * ⚠ A record saved by an earlier version (without the 'v' mark) may hold a
	 * customer's whole address in the error text, and the visitor's name and
	 * address in the subject («Chat <business> - <name> <<address>>»). It is
	 * cleaned ONCE, the first time it is read, and saved again with the mark: the
	 * error text and «a» are covered the way registra_errore_email() covers them
	 * now, and the subject is removed, because a name in it cannot be recognized.
	 * Everything else in the record stays as it was. Without a subject the
	 * «Message not sent» line simply does not appear, as when it is empty.
	 *
	 * @return mixed The record (an array), or what the option holds when there is none.
	 */
	private static function ultimo_errore_email() {
		$e = get_option( self::OPT_ERRORE_EMAIL );
		if ( ! is_array( $e ) || ! $e || (int) ( $e['v'] ?? 0 ) >= self::VERSIONE_ERRORE_EMAIL ) {
			return $e;
		}
		if ( array_key_exists( 'errore', $e ) ) {
			$e['errore'] = is_scalar( $e['errore'] ) ? mb_substr( self::maschera_indirizzi( (string) $e['errore'] ), 0, 500 ) : '';
		}
		if ( array_key_exists( 'a', $e ) ) {
			$e['a'] = ( is_scalar( $e['a'] ) && $e['a'] ) ? preg_replace( '/^.*@/', '…@', (string) $e['a'] ) : '';
		}
		unset( $e['oggetto'] );
		$e['v'] = self::VERSIONE_ERRORE_EMAIL;
		update_option( self::OPT_ERRORE_EMAIL, $e, false );
		return $e;
	}

	/**
	 * Covers the part before the @ of every email address inside a text, the same
	 * way the recipient is saved («…@domain»): the domain stays, and the domain is
	 * what helps to understand a mail failure.
	 * If the regular expression ever failed, an empty text is returned, not the
	 * original one: better to lose the error message than to hand over the address.
	 */
	private static function maschera_indirizzi( $testo ) {
		$coperto = preg_replace( '/[^\s<>()\[\]",;:@]+@/', '…@', (string) $testo );
		return is_string( $coperto ) ? $coperto : '';
	}

	public function add_submenu() {
		add_submenu_page(
			'sabriel-ai',
			__( 'System status', 'sabriel-ai' ),
			__( 'System status', 'sabriel-ai' ),
			'manage_options',
			'sabriel-ai-status',
			[ $this, 'render_page' ]
		);
	}

	private function testo_diagnostica() {

		$out  = str_repeat( '=', 62 ) . "\n";
		$out .= "SABRIEL AI: RIEPILOGO COMPLETO DELL'INSTALLAZIONE\n";
		$out .= str_repeat( '=', 62 ) . "\n";
		$out .= 'Sito:        ' . home_url( '/' ) . "\n";
		$out .= 'Generato il: ' . Sabriel_Helpers::now()->format( 'Y-m-d H:i' ) . ' (' . wp_timezone_string() . ")\n";

		$out .= $this->sezione_diagnostica( '1. AMBIENTE TECNICO', $this->diagnostica_ambiente() );
		$out .= $this->sezione_diagnostica( '2. MOTORE AI', $this->diagnostica_motore() );
		$out .= $this->sezione_diagnostica( '3. LINGUE', $this->diagnostica_lingue() );
		$out .= $this->sezione_diagnostica( '4. IDENTITÀ E CONTATTI', $this->diagnostica_identita() );
		$out .= $this->sezione_diagnostica( '5. COMPORTAMENTO DEL BOT', $this->diagnostica_comportamento() );
		$out .= $this->sezione_diagnostica( '6. LISTINO SERVIZI', $this->diagnostica_listino() );
		$out .= $this->sezione_diagnostica( '7. PREZZI, IVA E PAGAMENTI', $this->diagnostica_prezzi() );
		$out .= $this->sezione_diagnostica( '8. ORARI DI APERTURA', $this->diagnostica_orari() );
		$out .= $this->sezione_diagnostica( '9. PAGINE COLLEGATE', $this->diagnostica_pagine() );
		$out .= $this->sezione_diagnostica( '10. WIDGET E ASPETTO', $this->diagnostica_widget() );
		$out .= $this->sezione_diagnostica( '11. LIMITI, STATISTICHE E DATI', $this->diagnostica_limiti() );
		$out .= $this->sezione_diagnostica( '12. INVIO EMAIL', $this->diagnostica_email() );

		return $out;
	}

	/**
	 * Lines up the rows of a section.
	 * ⚠ Widths are counted in LETTERS, not bytes. strlen() and str_pad() count
	 * bytes, and an accented letter takes two: with «Modalità lingua bot», «Nome
	 * attività» or «Lunedì» that row came out one column off from the others. For
	 * labels without accents the result is the same as before, space for space.
	 */
	private function sezione_diagnostica( $titolo, $righe ) {
		$out = "\n" . $titolo . "\n" . str_repeat( '-', 62 ) . "\n";
		if ( empty( $righe ) ) {
			return $out . "(niente da mostrare)\n";
		}
		$largh = 0;
		foreach ( $righe as $etichetta => $valore ) {
			if ( ! is_int( $etichetta ) ) {
				$largh = max( $largh, self::lettere_diagnostica( $etichetta ) );
			}
		}
		foreach ( $righe as $etichetta => $valore ) {
			$valore = (string) $valore;
			if ( is_int( $etichetta ) ) {
				$out .= $valore . "\n";
				continue;
			}
			if ( false !== strpos( $valore, "\n" ) || self::lettere_diagnostica( $valore ) > 60 ) {
				$out .= $etichetta . ":\n";
				foreach ( explode( "\n", $valore ) as $riga ) {
					$out .= '    ' . $riga . "\n";
				}
				continue;
			}
			$out .= $etichetta . ':' . str_repeat( ' ', $largh + 1 - self::lettere_diagnostica( $etichetta ) ) . $valore . "\n";
		}
		return $out;
	}

	/* How many letters a text has, not how many bytes. WordPress provides
	   mb_strlen() even when the mbstring extension is missing; the strlen()
	   fallback stays as a precaution, like the other places that cut texts. */
	private static function lettere_diagnostica( $testo ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $testo, 'UTF-8' ) : strlen( (string) $testo );
	}

	private function valore_diagnostica( $valore, $vuoto = '(non impostato)' ) {
		$valore = trim( (string) $valore );
		return '' === $valore ? $vuoto : $valore;
	}

	private function sino_diagnostica( $valore ) {
		return $valore ? 'sì' : 'no';
	}

	private function stato_chiave_diagnostica( $opzione ) {
		$grezza = (string) get_option( $opzione, '' );
		if ( '' === $grezza ) {
			return 'ASSENTE';
		}
		$leggibile = class_exists( 'Sabriel_Crypto' ) ? ( '' !== (string) Sabriel_Crypto::decrypt( $grezza ) ) : true;
		if ( ! $leggibile ) {
			return 'presente ma ILLEGGIBILE';
		}
		return 0 === strpos( $grezza, 'sabc1:' ) ? 'presente e cifrata' : 'presente ma IN CHIARO';
	}

	private function diagnostica_ambiente() {
		$fuori = $this->classi_dichiarate_fuori();
		return [
			'Versione plugin'         => defined( 'SABRIEL_AI_VERSION' ) ? SABRIEL_AI_VERSION : '?',
			'Canale'                  => 'wordpress.org',
			'Versione PHP'            => PHP_VERSION,
			'Versione WordPress'      => get_bloginfo( 'version' ),
			'Tema attivo'             => wp_get_theme()->get( 'Name' ) . ' ' . wp_get_theme()->get( 'Version' ),
			'Fuso orario sito'        => wp_timezone_string(),
			'Multisite'               => $this->sino_diagnostica( is_multisite() ),
			'WooCommerce'             => $this->sino_diagnostica( class_exists( 'WooCommerce' ) ),
			'WP_DEBUG'                => ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ? 'acceso' : 'spento',
			'Cifratura disponibile'   => ( class_exists( 'Sabriel_Crypto' ) && Sabriel_Crypto::cifratura_disponibile() ) ? 'sì' : 'NO (OpenSSL mancante)',
			'Cron pulizia'            => $this->is_cron_scheduled( Sabriel_Module_Core::CLEANUP_HOOK ) ? 'programmato' . ( $this->giro_cron_fermo( Sabriel_Module_Core::CLEANUP_HOOK ) ? ' (IN RITARDO dal ' . wp_date( 'Y-m-d H:i', $this->giro_cron_fermo( Sabriel_Module_Core::CLEANUP_HOOK ) ) . ': WP-Cron fermo?)' : '' ) : 'NON programmato',
			'Codice fuori dal plugin' => $fuori ? 'SÌ: ' . implode( ', ', $fuori ) : 'no',
		];
	}

	private function diagnostica_motore() {
		$provider = Sabriel_Module_AI::provider_attivo();
		$righe    = [
			/* «Selected», not «active», and a missing key is said right here, same
			   reason as on the page: otherwise whoever reads the summary at support
			   thinks the engine works. */
			'Motore scelto'  => ( Sabriel_Module_AI::PROVIDERS[ $provider ][0] ?? $provider ) . ' (' . $provider . ')'
				. ( '' === (string) get_option( Sabriel_Module_AI::PROVIDERS[ $provider ][1], '' ) ? ' (NESSUNA CHIAVE SALVATA)' : '' ),
			'Modello in uso' => $this->valore_diagnostica( Sabriel_Module_AI::modello_provider( $provider ), '(non determinato)' ),
			'Ultimo errore'  => $this->riga_diagnostica_errore_motore(),
		];
		foreach ( Sabriel_Module_AI::PROVIDERS as $sab_slug => $sab_info ) {
			$righe[ 'Chiave ' . $sab_slug ] = $this->stato_chiave_diagnostica( $sab_info[1] )
				. ( $sab_slug === $provider ? ' (in uso)' : '' );
		}
		return $righe;
	}

	/* The last engine error for support: only the fields of the record, that is no
	   provider wording and no keys (see Sabriel_AI_Provider::ultimo_errore()). Dates
	   and times in the site's time zone; in Italian like the rest of this summary. */
	private function riga_diagnostica_errore_motore() {
		$e = Sabriel_AI_Provider::ultimo_errore();
		if ( null === $e ) {
			return 'nessuno registrato';
		}
		$out = wp_date( 'Y-m-d H:i', $e['quando'] ) . ' ' . $e['motore']
			. ' ' . ( '' !== $e['modello'] ? $e['modello'] : '(modello personalizzato)' )
			. ' tipo ' . $e['tipo']
			. ( $e['codice'] > 0 ? ' codice ' . $e['codice'] : '' )
			. ( $e['curl'] > 0 ? ' cURL ' . $e['curl'] : '' )
			. ( $e['dal'] < $e['quando'] ? ', dal ' . wp_date( 'Y-m-d H:i', $e['dal'] ) : '' );
		return $out . ( $e['risolto'] > 0 ? ', risolto ' . wp_date( 'Y-m-d H:i', $e['risolto'] ) : ', ANCORA APERTO' );
	}

	private function diagnostica_lingue() {
		/*
		 * ⚠ determine_locale(), not get_user_locale(): the panel also follows the
		 * language picked in its own selector (pre_determine_locale filter), and this
		 * summary exists so support can see what the customer REALLY sees.
		 */
		$locale_utente = determine_locale();
		return [
			'Locale del sito'     => get_locale(),
			'Locale del pannello' => $locale_utente,
			'Pannello tradotto'   => $this->pannello_tradotto_diagnostica( $locale_utente ),
			'Lingua del bot'      => Sabriel_Module_Settings::bot_lingua_con_rilevamento(),
			'Modalità lingua bot' => Sabriel_Module_Settings::get( 'bot_lingua_fissa' )
				? 'fissa (risponde sempre in quella lingua)'
				: 'adattiva (segue la lingua del cliente)',
		];
	}

	/**
	 * Whether the panel is translated, and with which file, the way WordPress
	 * really decides it.
	 * ⚠ It asks the text domain registry, the same one WordPress uses to load the
	 * translation just in time: wp-content/languages/plugins comes FIRST (that is
	 * where the community translations from translate.wordpress.org are
	 * installed), then this plugin's own /languages folder. Before, only the
	 * plugin's folder was checked, so a panel translated by a community pack was
	 * reported as «stays in English». In each folder WordPress prefers the
	 * .l10n.php file to the .mo one, and so does this check.
	 */
	private function pannello_tradotto_diagnostica( $locale ) {
		global $wp_textdomain_registry;
		$cartella = ( $wp_textdomain_registry instanceof WP_Textdomain_Registry )
			? $wp_textdomain_registry->get( 'sabriel-ai', $locale )
			: SABRIEL_AI_DIR . 'languages';
		if ( ! $cartella ) {
			return 'no (il pannello resta in inglese)';
		}
		foreach ( [ '.l10n.php', '.mo' ] as $estensione ) {
			$file = trailingslashit( $cartella ) . 'sabriel-ai-' . $locale . $estensione;
			if ( ! file_exists( $file ) ) {
				continue;
			}
			if ( 0 === strpos( wp_normalize_path( $file ), trailingslashit( wp_normalize_path( WP_LANG_DIR ) ) ) ) {
				return 'sì (con ' . basename( $file ) . ' della cartella lingue di WordPress, non del plugin)';
			}
			return 'sì';
		}
		return 'no (il pannello resta in inglese)';
	}

	private function diagnostica_identita() {
		return [
			'Nome attività'     => $this->valore_diagnostica( Sabriel_Module_Settings::get( 'business_name' ) ),
			'Motto'             => $this->valore_diagnostica( Sabriel_Module_Settings::get( 'tagline' ) ),
			'Descrizione'       => $this->valore_diagnostica( Sabriel_Module_Settings::get( 'descrizione_attivita' ) ),
			'Titolare'          => $this->valore_diagnostica( Sabriel_Module_Settings::get( 'founder_name' ) ),
			'Attiva dal'        => $this->valore_diagnostica( Sabriel_Module_Settings::get( 'since_year' ) ),
			'Zona servita'      => $this->valore_diagnostica( Sabriel_Module_Settings::get( 'service_area' ) ),
			'Indirizzo'         => $this->valore_diagnostica( Sabriel_Module_Settings::get( 'address' ) ),
			'Partita IVA'       => $this->valore_diagnostica( Sabriel_Module_Settings::get( 'piva' ) ),
			'Sito web'          => $this->valore_diagnostica( Sabriel_Module_Settings::get( 'website_url' ) ),
			'Email supporto'    => $this->valore_diagnostica(
				Sabriel_Module_Settings::get( 'support_email' ),
				'(vuota: si usa quella amministratore)'
			),
			'Telefono mostrato' => $this->valore_diagnostica( Sabriel_Module_Settings::get( 'phone_display' ) ),
			'WhatsApp'          => $this->valore_diagnostica( Sabriel_Module_Settings::get( 'whatsapp_number' ) ),
		];
	}

	private function diagnostica_comportamento() {
		$tono = trim( (string) Sabriel_Module_Settings::get( 'comportamento_tono' ) );
		return [
			'Wizard iniziale'      => Sabriel_Module_Settings::get( 'wizard_completato' ) ? 'completato' : 'NON completato',
			'Argomenti fuori tema' => Sabriel_Module_Settings::get( 'permetti_fuori_tema' )
				? 'PERMESSI (il bot può parlare anche di altro)'
				: 'bloccati (impostazione predefinita)',
			'Tono e comportamento scritti dal cliente' => '' === $tono
				? '(campo vuoto: vale solo il comportamento di base del plugin)'
				: $tono,
		];
	}

	private function diagnostica_listino() {
		$righe = Sabriel_Module_Settings::get( 'listino_servizi' );
		if ( is_string( $righe ) ) {
			return [ 'Listino (vecchio formato testo)' => $this->valore_diagnostica( $righe, '(vuoto)' ) ];
		}
		$voci = [];
		foreach ( (array) $righe as $sab_r ) {
			/* Same guard as the page links below: a field that became a LIST
			   (a restored configuration lets nested lists through) printed «Array»
			   and a PHP warning into this summary. */
			$nome   = self::campo_riga_diag( $sab_r, 'nome' );
			$prezzo = self::campo_riga_diag( $sab_r, 'prezzo' );
			$desc   = self::campo_riga_diag( $sab_r, 'descrizione' );
			if ( '' === $nome && '' === $prezzo && '' === $desc ) {
				continue;
			}
			$voci[] = '- ' . ( '' !== $nome ? $nome : '(senza nome)' )
				. ' = ' . ( '' !== $prezzo ? $prezzo : '(senza prezzo)' )
				. ( '' !== $desc ? "\n    " . $desc : '' );
		}
		if ( ! $voci ) {
			return [ 'Voci nel listino' => '0 (il bot dice che il listino non è disponibile)' ];
		}
		array_unshift( $voci, 'Voci nel listino: ' . count( $voci ) );
		return $voci;
	}

	private function diagnostica_prezzi() {
		$valuta = Sabriel_Module_Settings::valuta();
		$regime = Sabriel_Module_Settings::get( 'prezzi_regime_iva' );
		$paese  = (string) Sabriel_Module_Settings::get( 'aliquota_iva_paese' );
		$paesi  = Sabriel_Module_Settings::IVA_PAESI;
		return [
			'Valuta'               => $valuta['codice'] . ' (' . $valuta['simbolo'] . ', simbolo '
				. ( 'prima' === $valuta['posizione'] ? 'prima' : 'dopo' ) . " dell'importo)",
			'Regime IVA'           => 'inclusa' === $regime ? 'prezzi IVA inclusa' : 'prezzi IVA esclusa',
			'Paese IVA'            => '' === $paese
				? 'nessuno (la riga IVA non viene mostrata)'
				: ( isset( $paesi[ $paese ] ) ? $paesi[ $paese ][0] : $paese ),
			'Aliquota mostrata'    => Sabriel_Module_Settings::get( 'aliquota_iva' )
				? Sabriel_Module_Settings::get( 'aliquota_iva' ) . '%'
				: 'non mostrata',
			'Struttura pagamento'  => $this->valore_diagnostica( Sabriel_Module_Settings::get( 'pagamento_struttura' ), 'non impostata' ),
			'Acconto'              => $this->valore_diagnostica( Sabriel_Module_Settings::get( 'pagamento_acconto_pct' ), 'non impostato' ),
			'Pagamento intermedio' => $this->valore_diagnostica( Sabriel_Module_Settings::get( 'pagamento_meta_pct' ), 'non impostato' ),
			'Pagamento a rate'     => Sabriel_Module_Settings::get( 'rate_abilitate' )
				? 'ATTIVO da ' . $this->valore_diagnostica( Sabriel_Module_Settings::get( 'rate_soglia' ), '(soglia non impostata)' ) . ' in su (soglia inclusa)'
				: 'disattivo',
		];
	}

	private function diagnostica_orari() {
		if ( ! Sabriel_Orari::orari_sono_configurati() ) {
			return [ 'Orari' => 'non configurati (il bot non sa dire se siete aperti)' ];
		}
		$nomi  = [
			1 => 'Lunedì',
			2 => 'Martedì',
			3 => 'Mercoledì',
			4 => 'Giovedì',
			5 => 'Venerdì',
			6 => 'Sabato',
			7 => 'Domenica',
		];
		$righe = [];
		foreach ( $nomi as $sab_dow => $sab_nome ) {
			$g = Sabriel_Orari::orari_del_giorno( $sab_dow );
			if ( empty( $g['aperto'] ) || empty( $g['fasce'] ) ) {
				$righe[ $sab_nome ] = 'chiuso';
				continue;
			}
			$fasce = [];
			foreach ( $g['fasce'] as $sab_f ) {
				$fasce[] = $sab_f['dalle'] . ' - ' . $sab_f['alle'];
			}
			$righe[ $sab_nome ] = implode( ', ', $fasce );
		}
		$righe['Aperto in questo momento'] = $this->sino_diagnostica( Sabriel_Orari::aperto_adesso() );
		return $righe;
	}

	/**
	 * Stessa guardia di campo_riga() in Impostazioni: un campo che e' diventato
	 * un ELENCO, cast a stringa, da' «Array» e un avviso PHP dentro la pagina
	 * Stato: proprio quella che si copia e si manda all'assistenza.
	 */
	private static function campo_riga_diag( $riga, $campo ) {
		if ( ! is_array( $riga ) || ! isset( $riga[ $campo ] ) || ! is_scalar( $riga[ $campo ] ) ) {
			return '';
		}
		return trim( (string) $riga[ $campo ] );
	}

	private function diagnostica_pagine() {
		$righe = Sabriel_Module_Settings::get( 'pagine_link' );
		if ( is_string( $righe ) ) {
			return [ 'Pagine (vecchio formato testo)' => $this->valore_diagnostica( $righe, '(vuoto)' ) ];
		}
		$voci = [];
		foreach ( (array) $righe as $sab_r ) {
			$etichetta = self::campo_riga_diag( $sab_r, 'etichetta' );
			$url       = self::campo_riga_diag( $sab_r, 'url' );
			if ( '' === $etichetta && '' === $url ) {
				continue;
			}
			$voci[] = '- ' . ( '' !== $etichetta ? $etichetta : '(senza etichetta)' )
				. ': ' . ( '' !== $url ? $url : '(senza link)' );
		}
		if ( ! $voci ) {
			return [ 'Pagine collegate' => 'nessuna' ];
		}
		array_unshift( $voci, 'Pagine collegate: ' . count( $voci ) );
		return $voci;
	}

	private function diagnostica_widget() {
		$righe = [
			'Nome del bot' => $this->valore_diagnostica( Sabriel_Module_Branding::get( 'bot_name' ) ),
			'Logo'         => $this->valore_diagnostica( Sabriel_Module_Branding::get( 'logo_url' ), "nessuno (si usa l'iniziale del nome)" ),
		];
		$cambiati = [];
		foreach ( Sabriel_Module_Branding::FIELDS as $sab_campo => $sab_predefinito ) {
			if ( 'bot_name' === $sab_campo || 'logo_url' === $sab_campo ) {
				continue;
			}
			$valore = (string) Sabriel_Module_Branding::get( $sab_campo );
			if ( $valore !== (string) $sab_predefinito ) {
				$cambiati[] = $sab_campo . ' = ' . $valore . ' (predefinito ' . $sab_predefinito . ')';
			}
		}
		/* «Impostazioni», not «Colori»: the list also holds mostra_credito, which is
		   not a color (same label as the complete edition). */
		$righe['Impostazioni cambiate'] = $cambiati
			? implode( "\n", $cambiati )
			: 'nessuna, tutto ai valori predefiniti';
		return $righe;
	}

	private function diagnostica_limiti() {
		$traffico = Sabriel_Module_Traffico::statistiche( 7 );
		$scelto   = (int) Sabriel_Base::get( 'limite_msg_giornalieri' );
		return [
			'Limite messaggi per visitatore / 24h' => Sabriel_Module_Chat::limite_configurato()
				. ( $scelto > 0 ? ' (scelto dal cliente)' : ' (predefinito)' ),
			'PDF in chat per visitatore / 24h'     => (string) Sabriel_Module_Chat::limite_pdf_configurato(),
			'Tetto messaggi di tutto il sito / ora' => ( Sabriel_Module_Chat::tetto_sito_configurato() > 0 ? (string) Sabriel_Module_Chat::tetto_sito_configurato() : 'spento' ),
			'Statistiche di visita'                => Sabriel_Module_Settings::get( 'statistiche_attive' ) ? 'attive' : 'disattivate',
			'Visite ultimi 7 giorni'               => $traffico['ha_dati'] ? (string) $traffico['visite_totali'] : 'nessun dato',
			'Chat aperte ultimi 7 giorni'          => (string) $traffico['chat_aperte'],
			'Blocchi di sicurezza ultimi 7 giorni' => (string) $traffico['blocchi_sicurezza'],
			'Elimina dati alla disinstallazione'   => $this->sino_diagnostica( Sabriel_Base::get( 'elimina_dati_alla_disinstallazione' ) ),
		];
	}

	private function diagnostica_email() {
		return [
			'Email amministratore'  => (string) get_option( 'admin_email' ),
			'Ultimo invio fallito'  => $this->riga_diagnostica_email(),
			'Ultima prova di invio' => $this->riga_diagnostica_prova(),
		];
	}

	private function riga_diagnostica_email() {
		$e = self::ultimo_errore_email();
		if ( empty( $e ) ) {
			return 'nessuno registrato';
		}
		$out = ( $e['quando'] ?? '?' );
		if ( ! empty( $e['errore'] ) ) {
			/* Covered here too: an error saved by an earlier version may hold the
			   customer's whole address, and this line goes to support. */
			$out .= ': ' . self::maschera_indirizzi( $e['errore'] );
		}
		if ( ! empty( $e['risolto'] ) && is_scalar( $e['risolto'] ) ) {
			$out .= ' (poi un invio riuscito il ' . $e['risolto'] . ')';
		}
		return $out;
	}

	private function riga_diagnostica_prova() {
		$p = get_option( self::OPT_PROVA_EMAIL );
		if ( empty( $p ) ) {
			return 'mai fatta';
		}
		$out = ( ! empty( $p['ok'] ) ? 'riuscita' : 'FALLITA' ) . ' il ' . ( $p['quando'] ?? '?' );
		if ( empty( $p['ok'] ) && ! empty( $p['errore'] ) ) {
			/* (audit SG9) Covered here too: a test saved by an earlier version holds the addresses in full. */
			$out .= ': ' . self::maschera_indirizzi( is_scalar( $p['errore'] ) ? (string) $p['errore'] : '' );
		}
		return $out;
	}

	private function gestisci_segnalazione() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return [ 'ok' => false, 'messaggio' => __( 'Permission denied.', 'sabriel-ai' ) ];
		}

		check_admin_referer( 'sab_feedback_action', 'sab_feedback_nonce' );

		$rl_key = 'sabriel_ai_fb_rl_' . get_current_user_id();
		/* (fix 4, November 2026) in the plugin's own memory, not in a transient: see Sabriel_Memoria */
		if ( (int) Sabriel_Memoria::leggi( $rl_key ) >= 5 ) {
			return [
				'ok'        => false,
				'messaggio' => sprintf(
					/* translators: %s: support email address */
					__( 'You\'ve already sent several reports. Try again in an hour, or write to us directly at %s', 'sabriel-ai' ),
					self::email_segnalazioni()
				),
			];
		}

		if ( empty( $_POST['sab_fb_conferma'] ) ) {
			return [ 'ok' => false, 'messaggio' => __( 'Check the confirmation before sending.', 'sabriel-ai' ) ];
		}
		$testo = sanitize_textarea_field( wp_unslash( $_POST['sab_fb_testo'] ?? '' ) );
		$email = Sabriel_Helpers::email_pulita( wp_unslash( $_POST['sab_fb_email'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- email_pulita() applies sanitize_email() to the value.
		if ( '' === trim( $testo ) ) {
			return [ 'ok' => false, 'messaggio' => __( 'Describe what happened before sending.', 'sabriel-ai' ) ];
		}
		if ( ! $email || ! is_email( $email ) ) {
			return [ 'ok' => false, 'messaggio' => __( 'A valid email address is needed so we can reply to you.', 'sabriel-ai' ) ];
		}
		$testo = mb_substr( $testo, 0, 5000 );

		$allegati = [];
		$tmp_da_pulire = '';
		$errore_file = isset( $_FILES['sab_fb_img']['error'] ) ? (int) $_FILES['sab_fb_img']['error'] : UPLOAD_ERR_NO_FILE;
		/*
		 * ⚠ A SCREENSHOT THAT WAS PICKED BUT DID NOT GO MUST BE SAID.
		 * When the file is larger than upload_max_filesize (2 MB by default, below the
		 * 5 MB this form accepts), PHP does not hand it over: only an error code
		 * arrives. Only the good case used to be checked here, so the report went
		 * without the attachment and the page said «Report sent»: the owner believed
		 * it was attached. Same when the file could not be stored. The text is still
		 * sent (typing it again would be worse), and the final message says the
		 * screenshot is missing, and why.
		 */
		$sab_schermata_persa = '';
		if ( UPLOAD_ERR_INI_SIZE === $errore_file || UPLOAD_ERR_FORM_SIZE === $errore_file ) {
			$sab_schermata_persa = 'troppo_grande';
		} elseif ( UPLOAD_ERR_OK !== $errore_file && UPLOAD_ERR_NO_FILE !== $errore_file ) {
			$sab_schermata_persa = 'non_ricevuta';
		}
		if ( UPLOAD_ERR_OK === $errore_file && ! empty( $_FILES['sab_fb_img']['tmp_name'] ) ) {
			/* No wp_unslash() here: WordPress does not add slashes to $_FILES, and
			   taking them away removed the backslashes of Windows paths
			   (C:\Windows\Temp\php1A2B.tmp became C:WindowsTempphp1A2B.tmp), so on
			   XAMPP, IIS or Local every screenshot was «not a valid image». */
			$tmp  = sanitize_text_field( $_FILES['sab_fb_img']['tmp_name'] );
			$size = isset( $_FILES['sab_fb_img']['size'] ) ? (int) $_FILES['sab_fb_img']['size'] : 0;
			if ( $size > 5 * 1024 * 1024 ) {
				return [ 'ok' => false, 'messaggio' => __( 'The screenshot exceeds 5 MB. Crop or shrink it and try again.', 'sabriel-ai' ) ];
			}

			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- getimagesize() warns on a file that is not an image, which is precisely the case handled on the next line with a message to the user; without the silencer that warning would be printed into the JSON response.
			$info    = @getimagesize( $tmp );
			$mime_ok = [ 'image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp' ];
			if ( ! $info || ! isset( $mime_ok[ $info['mime'] ] ) ) {
				return [ 'ok' => false, 'messaggio' => __( 'The screenshot doesn\'t seem to be a valid image (we accept PNG, JPG or WebP).', 'sabriel-ai' ) ];
			}

			if ( ! function_exists( 'wp_handle_upload' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}
			/*
			 * ⚠ THE SCREENSHOT GOES TO THE TEMPORARY FOLDER, NOT TO uploads/.
			 * By default wp_handle_upload() stores the file in the public uploads
			 * folder: if the request died while the email was being sent (a stuck SMTP
			 * plugin, a PHP time limit), the screenshot, which may show customers'
			 * data, stayed reachable at a public address. This upload_dir filter, on
			 * only for this one call, points the upload to the server's temporary
			 * folder, like the complete edition does. The file also gets a neutral
			 * random name (the original one may contain a person's name) and is still
			 * deleted right after sending.
			 */
			$sab_cartella_tmp = static function ( $cartelle ) {
				$tmp                 = untrailingslashit( get_temp_dir() );
				$cartelle['path']    = $tmp;
				$cartelle['basedir'] = $tmp;
				$cartelle['subdir']  = '';
				$cartelle['url']     = '';
				$cartelle['baseurl'] = '';
				$cartelle['error']   = false;
				return $cartelle;
			};
			/* (audit SG8) The name WordPress checks is one of ours, with the extension of the REAL
			   type found above: a JPEG saved as «image.jfif» or «photo.jpe», or a file without an
			   extension, passed the check above and was then refused by wp_handle_upload(), which
			   looks at the extension of the original name. The original name is never used anyway. */
			$sab_file         = $_FILES['sab_fb_img']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- handed to wp_handle_upload(), which validates and sanitizes the uploaded file itself; its name is replaced on the next line.
			$sab_file['name'] = 'screenshot.' . $mime_ok[ $info['mime'] ];
			/* (audit SG3) On a multisite network with the upload space limit switched on,
			   WordPress checks every upload against the site quota and the «Max upload file size»
			   (1500 KB by default) and, outside AJAX, stops the whole page with wp_die(). This file
			   never enters the uploads folder (temporary folder, deleted after sending), so that
			   check does not apply to it: it is taken off for this one call only. */
			$sab_quota_ms = has_filter( 'wp_handle_upload_prefilter', 'check_upload_size' );
			if ( false !== $sab_quota_ms ) {
				remove_filter( 'wp_handle_upload_prefilter', 'check_upload_size', $sab_quota_ms );
			}
			add_filter( 'upload_dir', $sab_cartella_tmp );
			$caricato = wp_handle_upload(
				$sab_file,
				[
					'test_form'                => false,
					'mimes'                    => [ 'png' => 'image/png', 'jpg|jpeg' => 'image/jpeg', 'webp' => 'image/webp' ],
					'unique_filename_callback' => static function ( $cartella, $nome, $estensione ) {
						return 'sabriel-ai-report-' . wp_generate_password( 8, false ) . $estensione;
					},
				]
			);
			remove_filter( 'upload_dir', $sab_cartella_tmp );
			if ( false !== $sab_quota_ms ) {
				add_filter( 'wp_handle_upload_prefilter', 'check_upload_size', $sab_quota_ms );
			}
			if ( is_array( $caricato ) && empty( $caricato['error'] ) && ! empty( $caricato['file'] ) ) {
				$allegati[]    = $caricato['file'];
				$tmp_da_pulire = $caricato['file'];
			} else {
				$sab_schermata_persa = 'non_ricevuta';
			}
		}

		$corpo  = "SEGNALAZIONE DA UN'INSTALLAZIONE DI SABRIEL AI\n";
		$corpo .= str_repeat( '=', 46 ) . "\n\n";
		$corpo .= "Da:   " . $email . "\n";
		$corpo .= "Sito: " . home_url( '/' ) . "\n\n";
		$corpo .= "PROBLEMA SEGNALATO\n" . str_repeat( '-', 46 ) . "\n" . $testo . "\n\n";
		$corpo .= $this->testo_diagnostica();

		$oggetto = 'Sabriel AI: segnalazione da ' . wp_parse_url( home_url(), PHP_URL_HOST );
		$inviata = wp_mail( self::email_segnalazioni(), $oggetto, $corpo, [ 'Reply-To: ' . $email ], $allegati );

		if ( $tmp_da_pulire && file_exists( $tmp_da_pulire ) ) {
			wp_delete_file( $tmp_da_pulire );
		}

		if ( ! $inviata ) {

			return [
				'ok'        => false,
				'messaggio' => sprintf(

					/* translators: %s: error message returned by WordPress */ __( 'This site couldn\'t send the email (often it\'s WordPress\'s SMTP configuration, not the plugin). The report was NOT sent: write to us directly at %s. You can copy the technical summary with the button above.', 'sabriel-ai' ),
					self::email_segnalazioni()
				),
			];
		}
		Sabriel_Memoria::scrivi( $rl_key, (int) Sabriel_Memoria::leggi( $rl_key ) + 1, HOUR_IN_SECONDS );
		$sab_messaggio = __( 'Report sent, thank you. We\'ll reply to the address you provided.', 'sabriel-ai' );
		if ( 'troppo_grande' === $sab_schermata_persa ) {
			$sab_messaggio .= ' ' . sprintf(
				/* translators: %s: largest file size this server accepts, for example «2 MB» */
				__( 'The screenshot did not go, though: this server only accepts files up to %s. If we need it, we will ask for it in our reply.', 'sabriel-ai' ),
				size_format( wp_convert_hr_to_bytes( (string) ini_get( 'upload_max_filesize' ) ) )
			);
		} elseif ( 'non_ricevuta' === $sab_schermata_persa ) {
			$sab_messaggio .= ' ' . __( 'The screenshot did not go, though: the server could not receive it. If we need it, we will ask for it in our reply.', 'sabriel-ai' );
		}
		return [ 'ok' => true, 'messaggio' => $sab_messaggio ];
	}

	private function gestisci_prova_email() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return [ 'ok' => false, 'messaggio' => __( 'Permission denied.', 'sabriel-ai' ) ];
		}

		$rl = 'sabriel_ai_prova_mail_' . get_current_user_id();
		if ( (int) Sabriel_Memoria::leggi( $rl ) >= 5 ) {
			return [ 'ok' => false, 'messaggio' => __( 'You\'ve already run several tests. Try again in an hour.', 'sabriel-ai' ) ];
		}
		Sabriel_Memoria::scrivi( $rl, (int) Sabriel_Memoria::leggi( $rl ) + 1, HOUR_IN_SECONDS );

		$destinatario = get_option( 'admin_email' );
		if ( ! $destinatario || ! is_email( $destinatario ) ) {
			return [ 'ok' => false, 'messaggio' => __( 'This site doesn\'t have a valid administrator email address (Settings → General).', 'sabriel-ai' ) ];
		}

		$errore_vero = '';
		$cattura = function ( $err ) use ( &$errore_vero ) {
			if ( is_wp_error( $err ) ) {
				$errore_vero = (string) $err->get_error_message();
			}
		};
		add_action( 'wp_mail_failed', $cattura, 1 );

		$sito    = wp_parse_url( home_url(), PHP_URL_HOST );
		$oggetto = sprintf(

			/* translators: %s: site domain name */
			__( 'Sabriel AI: send test from %s', 'sabriel-ai' ),
			$sito
		);
		$corpo = __( "This is a test email sent from the Sabriel AI panel.\n\nIf you are reading it, your site can send email: the chat summaries and the messages visitors leave you will reach their destination.\n\nThere is no need to reply to this message.", 'sabriel-ai' );

		$inviata = wp_mail( $destinatario, $oggetto, $corpo );
		remove_action( 'wp_mail_failed', $cattura, 1 );

		$esito = [
			'quando'  => Sabriel_Helpers::now()->format( 'Y-m-d H:i:s' ),
			'ok'      => (bool) $inviata,
			/* (audit SG9) Covered like the «last recorded send failure»: this text goes into the
			   summary for support too, and the readme says addresses are masked there. The message
			   on screen right after the test keeps the whole error: only the administrator sees it. */
			'errore'  => mb_substr( self::maschera_indirizzi( $errore_vero ), 0, 500 ),
		];
		update_option( self::OPT_PROVA_EMAIL, $esito, false );

		if ( ! $inviata ) {
			return [
				'ok'        => false,
				'messaggio' => $errore_vero
					? sprintf(

						/* translators: %1$s: destination email address; %2$s: error message from the mail server */
						__( 'This site CANNOT send email. Test failed to %1$s. The mail server replied: “%2$s”. This isn\'t a plugin problem: it\'s WordPress\'s email sending configuration. The most common fix is to install an SMTP plugin (e.g. WP Mail SMTP) and connect it to your domain\'s mailbox, or ask your host why sending is blocked.', 'sabriel-ai' ),
						$destinatario,
						$errore_vero
					)
					: sprintf(

						/* translators: %s: destination email address */
						__( 'This site CANNOT send email (test failed to %s), and it didn\'t even return a reason. That usually means sending is disabled by the host. The most common fix is to install an SMTP plugin (e.g. WP Mail SMTP) and connect it to your domain\'s mailbox.', 'sabriel-ai' ),
						$destinatario
					),
			];
		}
		return [
			'ok'        => true,

			'messaggio' => sprintf(

				/* translators: %s: destination email address */
				__( 'Test email sent to %s. Check that mailbox (spam too): if it doesn\'t arrive within a few minutes, your site hands off to the mail server but something discards it later. Usually SPF/DKIM are missing, and you need an SMTP plugin connected to your domain\'s mailbox.', 'sabriel-ai' ),
				$destinatario
			),
		];
	}

	public function has_critical_issues() {
		$campo   = Sabriel_Module_AI::PROVIDERS[ Sabriel_Module_AI::provider_attivo() ][1];
		$grezza  = (string) get_option( $campo, '' );
		if ( '' === $grezza ) {
			return true;

		}
		if ( class_exists( 'Sabriel_Crypto' ) && '' === (string) Sabriel_Crypto::decrypt( $grezza ) ) {
			return true;

		}
		/* The engine refused the last request for a reason that does not clear up by
		   itself (key, credit, permission, model) and it concerns the selected engine:
		   the bot does not answer until you fix it. It is shown in the «Last AI engine
		   error» row of this page and at the top of AI Engine. Reads one option only. */
		if ( Sabriel_AI_Provider::errore_fermo( Sabriel_AI_Provider::ultimo_errore() ) ) {
			return true;
		}
		return false;
	}

	public function add_warning_badge() {
		global $submenu;

		if ( ! isset( $submenu['sabriel-ai'] ) || ! $this->has_critical_issues() ) {
			return;
		}
		foreach ( $submenu['sabriel-ai'] as $key => $item ) {
			if ( isset( $item[2] ) && 'sabriel-ai-status' === $item[2] ) {
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the counter bubble is added to this plugin's own menu entry only.
				$submenu['sabriel-ai'][ $key ][0] .= ' <span style="display:inline-flex;align-items:center;justify-content:center;width:16px;height:16px;background:#d63638;color:#fff;border-radius:50%;font-size:11px;font-weight:800;margin-left:4px">!</span>';
			}
		}
	}

	private function is_cron_scheduled( $hook ) {
		return (bool) wp_next_scheduled( $hook );
	}

	/**
	 * (audit SG4) The run of a scheduled job that is more than a day late, or 0 (on time, or
	 * not scheduled). The event is put back on the calendar at every admin page
	 * (Sabriel_Module_Core), so «scheduled» is always true and the row was green by
	 * construction, also on a site where WP-Cron never runs and the visit statistics are
	 * therefore never deleted after 90 days. Threshold of 24 hours, the same in every
	 * edition: WP-Cron starts with the visits, and a site without visits for a few hours
	 * must not see red.
	 *
	 * @param string $hook Name of the scheduled job.
	 * @return int Time of the run left behind, or 0.
	 */
	private function giro_cron_fermo( $hook ) {
		$sab_prossimo = (int) wp_next_scheduled( $hook );
		return ( $sab_prossimo > 0 && time() - $sab_prossimo > DAY_IN_SECONDS ) ? $sab_prossimo : 0;
	}

	private function classi_dichiarate_fuori() {
		$fuori = [];
		$mie   = [ 'Sabriel_Base', 'Sabriel_Helpers', 'Sabriel_Crypto', 'Sabriel_Orari', 'Sabriel_Loader', 'Sabriel_Module' ];
		foreach ( get_declared_classes() as $classe ) {
			if ( 0 !== strpos( $classe, 'Sabriel_' ) && ! in_array( $classe, $mie, true ) ) {
				continue;
			}
			try {
				$rc  = new ReflectionClass( $classe );
				$src = $rc->getFileName();
			} catch ( Exception $e ) {
				continue;
			}
			if ( $src && 0 !== strpos( wp_normalize_path( $src ), wp_normalize_path( SABRIEL_AI_DIR ) ) ) {
				$fuori[] = $classe;
			}
		}
		return $fuori;
	}

	const EMAIL_SEGNALAZIONI = 'supporto@sabrielagency.com';

	const OPT_BACKUP_PRE_IMPORT = 'sabriel_ai_config_prima_import';

	public static function email_segnalazioni() {
		$email = apply_filters( 'sabriel_ai_email_segnalazioni', self::EMAIL_SEGNALAZIONI );
		return is_email( $email ) ? $email : self::EMAIL_SEGNALAZIONI;
	}

	/**
	 * The file's settings, each checked the way this plugin checks it when it is
	 * saved from the panel.
	 *
	 * $scartate receives the keys of this plugin found in the file with a value
	 * that cannot be used: they stay out of the new configuration, where their
	 * default value therefore applies, and the page says so.
	 */
	private static function sanitizza_import( $in, &$scartate = [] ) {
		$scartate = [];
		if ( ! is_array( $in ) ) {
			return [];
		}
		$defaults = Sabriel_Base::get_defaults();
		/*
		 * An import writes only keys this plugin actually has a setting for, which is
		 * what $defaults is. Anything else in the file is ignored, not filtered out
		 * by a special rule, just unknown.
		 */
		$out      = [];
		foreach ( $defaults as $chiave => $def ) {
			if ( ! array_key_exists( $chiave, $in ) ) {
				continue;
			}
			$val = $in[ $chiave ];

			/*
			 * ⚠ COLORS ARE CHECKED AS COLORS, NOT JUST AS TEXT. They are written straight
			 * into a CSS rule, so a value like `red}body{display:none` would close the rule
			 * and apply to the entire site. sanitize_text_field() lets that through
			 * untouched: it only strips tags. A value that is not a color is dropped: the
			 * import replaces the whole configuration, so that color takes its default
			 * value (not the one the site had before), and the page says so.
			 */
			if ( class_exists( 'Sabriel_Module_Branding' )
				&& array_key_exists( $chiave, Sabriel_Module_Branding::FIELDS )
				&& is_string( $def ) && '' !== $def
				&& Sabriel_Module_Branding::colore_valido( $def ) ) {
				if ( Sabriel_Module_Branding::colore_valido( $val ) ) {
					$out[ $chiave ] = trim( (string) $val );
				} else {
					$scartate[] = $chiave;
				}
				continue;
			}

			/*
			 * ⚠ THE OTHER CHECKED FIELDS ARE CHECKED WITH THE RULE OF THEIR OWN SAVE.
			 * They used to come in as any text: a hand-written file, or one from another
			 * site, set «info@studio» as support email (the contact form email then
			 * failed), «english» as bot language (which became Italian, the first item
			 * of the list, at the next Save), a currency, a VAT or a payment structure
			 * the panel does not know, texts far longer than the panel allows, and web
			 * addresses lost their %XX sequences (pages with Cyrillic or Greek names).
			 * See valore_come_al_salvataggio().
			 */
			$sab_regola = self::valore_come_al_salvataggio( $chiave, $val, $in );
			if ( null !== $sab_regola ) {
				if ( array_key_exists( 'valore', $sab_regola ) ) {
					$out[ $chiave ] = $sab_regola['valore'];
				}
				if ( ! empty( $sab_regola['scartata'] ) ) {
					$scartate[] = $chiave;
				}
				continue;
			}

			if ( is_bool( $def ) ) {
				/* (audit SG6) A yes/no written as «false», «no», «off» or as a list is not a yes/no:
				   it does not get in, its default applies, and it is named like every other value
				   that cannot be used. Before, (bool) turned any of them into «yes». */
				if ( null === $val || is_bool( $val ) || in_array( $val, [ 0, 1, '0', '1', '' ], true ) ) {
					$out[ $chiave ] = (bool) $val;
				} else {
					$scartate[] = $chiave;
				}
			} elseif ( is_int( $def ) ) {
				$out[ $chiave ] = (int) $val;
			} elseif ( is_float( $def ) ) {
				$out[ $chiave ] = (float) $val;
			} elseif ( is_array( $def ) ) {
				$out[ $chiave ] = is_array( $val ) ? self::sanitizza_ricorsivo( $val ) : $def;
			} else {
				/* Behavior and description have their own rule above (behavior is the
				   only text on several lines): everything that gets here is one line. */
				$sab_testo = is_scalar( $val ) ? sanitize_text_field( (string) $val ) : $def;
				if ( is_string( $sab_testo ) && class_exists( 'Sabriel_Module_Settings' ) && strlen( $sab_testo ) > 5000 ) {
					$sab_testo = function_exists( 'mb_substr' ) ? mb_substr( $sab_testo, 0, 5000 ) : substr( $sab_testo, 0, 5000 );
				}
				$out[ $chiave ] = $sab_testo;
			}
			/* A value of the wrong type does not get in: the default applies, and it is said. */
			if ( ( is_array( $def ) && ! is_array( $val ) ) || ( is_string( $def ) && ! is_scalar( $val ) ) ) {
				$scartate[] = $chiave;
			}
		}
		return $out;
	}

	/**
	 * The rule with which the panel SAVES a field, applied to the value coming from
	 * an imported file.
	 * Returns null when the field has no rule of its own (the check by type in
	 * sanitizza_import() applies), otherwise an array with:
	 * - 'valore': the value to put in the configuration;
	 * - 'scartata' => true: the file's value cannot be used, the field stays out
	 *   and its default applies.
	 * ⚠ These are the SAME rules, with the same functions, lengths and lists, as
	 * the Settings, Customization, AI Engine and Setup wizard saves: if one of those
	 * changes, change it here too (hours and limits call the very functions of the
	 * Settings save). For values those saves wrote the result is identical to the
	 * file: only what the panel would never have accepted changes. Where the save
	 * would silently put a value of its own in place of one it does not know, here
	 * the file's value is named as unusable, and the default applies.
	 */
	private static function valore_come_al_salvataggio( $chiave, $val, $in ) {
		switch ( $chiave ) {
			case 'listino_servizi':
			case 'pagine_link':
				/* Lists of rows: if something else stands in place of the list, the
				   check by type decides (the default, empty list, applies). */
				return is_array( $val ) ? [ 'valore' => self::righe_come_al_salvataggio( $chiave, $val ) ] : null;
			case 'orari_apertura':
				/*
				 * The hours as the Settings save keeps them, with the SAME function
				 * (Sabriel_Module_Settings::orari_come_al_salvataggio()). If that rule has
				 * to throw away any part of the file's hours (a time not written as HH:MM,
				 * an open day without a valid range, something that is not a day), the
				 * whole value is not applied and the message names it: half a timetable
				 * applied in silence would be worse than none. Empty stays empty (hours
				 * not set), and an old file with the range written on the day itself is
				 * read the way the panel reads it.
				 */
				if ( ! is_array( $val ) ) {
					return null;
				}
				if ( [] === $val ) {
					return [ 'valore' => [] ];
				}
				$sab_orari = Sabriel_Module_Settings::orari_come_al_salvataggio( self::orari_vecchio_formato( $val ) );
				return $sab_orari[3] > 0 ? [ 'scartata' => true ] : [ 'valore' => $sab_orari[0] ];
			case 'aliquota_iva':
				/* Follows the country, as in the save. A rate written in the file that
				   the save would not keep (a rate typed by hand that is not between 0
				   and 100, or a rate without a country) is named; a listed country takes
				   its rate from the list, as in the save, without a word. */
				$sab_iva = self::iva_come_al_salvataggio( $in );
				if ( '' === $sab_iva[1] && ( ! is_scalar( $val ) || '' !== trim( (string) $val, " \t\n\r\0\x0B" ) ) ) {
					return [ 'scartata' => true ];
				}
				return [ 'valore' => $sab_iva[1] ];
			case 'valuta_simbolo':
				/* Follows the currency code, as in the save. */
				return [ 'valore' => self::valuta_come_al_salvataggio( $in )[1] ];
		}

		/* From here on the value is a text, a number or a yes/no: a list in its
		   place cannot be used. */
		$scalare = is_scalar( $val );
		$testo   = $scalare ? sanitize_text_field( (string) $val ) : '';
		$scarta  = [ 'scartata' => true ];
		switch ( $chiave ) {
			case 'business_name':
			case 'founder_name':
			case 'tagline':
			case 'phone_display':
			case 'whatsapp_number':
			case 'address':
			case 'piva':
			case 'since_year':
			case 'service_area':
				return $scalare ? [ 'valore' => Sabriel_Module_Settings::taglia( $testo, Sabriel_Module_Settings::MAX_LUNGHEZZA_CAMPO ) ] : $scarta;
			case 'website_url':
				/* (audit SG14) Checked as an address on the value as the file holds it, like the logo
				   and the page links: sanitize_text_field() removes the %XX sequences, so an address
				   the panel had saved with a space («chi%20siamo») or with a Cyrillic or Greek page
				   name came back from an export as a different address, without a word. */
				$sab_sito = $scalare ? Sabriel_Module_Settings::taglia( trim( (string) $val ), Sabriel_Module_Settings::MAX_LUNGHEZZA_CAMPO ) : '';
				return $scalare ? [ 'valore' => '' !== $sab_sito ? esc_url_raw( $sab_sito ) : '' ] : $scarta;
			case 'support_email':
				$testo = Sabriel_Module_Settings::taglia( $testo, Sabriel_Module_Settings::MAX_LUNGHEZZA_CAMPO );
				return ( $scalare && ( '' === $testo || is_email( $testo ) ) ) ? [ 'valore' => $testo ] : $scarta;
			case 'comportamento_tono':
				return $scalare ? [ 'valore' => Sabriel_Module_Settings::taglia( sanitize_textarea_field( (string) $val ), Sabriel_Module_Settings::MAX_LUNGHEZZA_TONO ) ] : $scarta;
			case 'descrizione_attivita':
				return $scalare ? [ 'valore' => Sabriel_Module_Settings::taglia( $testo, Sabriel_Module_Settings::MAX_LUNGHEZZA_DESCRIZIONE ) ] : $scarta;
			case 'bot_lingua':
				return ( $scalare && in_array( $testo, Sabriel_Module_Settings::lingue_codici(), true ) ) ? [ 'valore' => $testo ] : $scarta;
			case 'rate_soglia':
				/* Same function as the Settings save. */
				return ( $scalare && ! self::senza_cifre( $testo ) ) ? [ 'valore' => Sabriel_Module_Settings::importo_intero_come_al_salvataggio( $testo ) ] : $scarta;
			/*
			 * ⚠ HERE THE SAVE REPLACES A VALUE IT DOES NOT KNOW WITH ITS OWN. For the
			 * import that is a value that cannot be used: it is not applied, its default
			 * (the same value the save would put) takes its place, and the message
			 * NAMES it. Before, «included» became «esclusa» in silence, that is prices
			 * read as without VAT instead of with VAT, and was counted as applied.
			 */
			case 'aliquota_iva_paese':
				$sab_iva = self::iva_come_al_salvataggio( $in );
				return ( $scalare && $sab_iva[0] === $testo ) ? [ 'valore' => $sab_iva[0] ] : $scarta;
			case 'prezzi_regime_iva':
				return ( $scalare && in_array( $testo, [ 'esclusa', 'inclusa' ], true ) ) ? [ 'valore' => $testo ] : $scarta;
			case 'valuta_codice':
				return ( $scalare && '' !== $testo ) ? [ 'valore' => self::valuta_come_al_salvataggio( $in )[0] ] : $scarta;
			case 'valuta_posizione':
				return ( $scalare && in_array( $testo, [ 'prima', 'dopo' ], true ) ) ? [ 'valore' => $testo ] : $scarta;
			case 'pagamento_struttura':
				return ( $scalare && in_array( $testo, [ 'non_applicabile', 'consegna', '50_50', '25_25_50', 'personalizzato' ], true ) ) ? [ 'valore' => $testo ] : $scarta;
			case 'pagamento_acconto_pct':
				return ( $scalare && ! self::senza_cifre( $testo ) ) ? [ 'valore' => self::pagamento_come_al_salvataggio( $in )[0] ] : $scarta;
			case 'pagamento_meta_pct':
				return ( $scalare && ! self::senza_cifre( $testo ) ) ? [ 'valore' => self::pagamento_come_al_salvataggio( $in )[1] ] : $scarta;
			case 'logo_url':
				return $scalare ? [ 'valore' => esc_url_raw( (string) $val ) ] : $scarta;
			case 'ai_provider':
				/* Same check as the AI Engine save and the Setup wizard: one of the
				   engines of the list. */
				return ( $scalare && array_key_exists( $testo, Sabriel_Module_AI::PROVIDERS ) ) ? [ 'valore' => $testo ] : $scarta;
			case 'ai_model_gemini':
			case 'ai_model_openai':
			case 'ai_model_claude':
				/* Same check as the AI Engine save and the Setup wizard, the same one the
				   bot applies before calling the engine (modello_sicuro() of
				   Sabriel_AI_Provider, not reachable from here): a model ID is made only
				   of letters, digits, dot, hyphen and underscore. Before, «gpt 4 turbo»
				   came in and the engine answered with an error. */
				return ( $scalare && preg_match( '/^[A-Za-z0-9._-]+$/', $testo ) ) ? [ 'valore' => $testo ] : $scarta;
			case 'budget_ai_mensile':
				/* (fix 10) The same rule as the AI Engine save: Sabriel_Module_AI::budget_come_al_salvataggio(). */
				$sab_budget = ( $scalare && class_exists( 'Sabriel_Module_AI' ) ) ? Sabriel_Module_AI::budget_come_al_salvataggio( $testo ) : null;
				return null !== $sab_budget ? [ 'valore' => $sab_budget ] : $scarta;
			case 'limite_msg_giornalieri':
			case 'limite_pdf_giornalieri':
			case 'tetto_msg_orari_sito':
				/* Same function as the Settings save. Text without a single digit
				   («thirty») would become «no limit set» in silence: it is named. */
				return ( $scalare && ! self::senza_cifre( $testo ) ) ? [ 'valore' => Sabriel_Module_Settings::limite_come_al_salvataggio( $val, 'tetto_msg_orari_sito' === $chiave ) ] : $scarta;
		}
		return null;
	}

	/* True when a value meant to be a number has something written in it but not a
	   single digit («thirty», «none»): the save would turn it into an empty field,
	   so for the import it is a value that cannot be used. An empty value, or zero,
	   stays what it is for the panel: «use the default». */
	private static function senza_cifre( $testo ) {
		return '' !== trim( (string) $testo, " \t\n\r\0\x0B" ) && ! preg_match( '/[0-9]/', (string) $testo );
	}

	/* An old configuration with the time range written on the day itself
	   («dalle» and «alle», from before a day could have several ranges) is read the
	   way the panel reads it (Sabriel_Orari::normalizza_giorno()): that range becomes
	   the day's list of ranges, then the save rule checks it like any other. */
	private static function orari_vecchio_formato( $orari ) {
		foreach ( $orari as $sab_dow => $sab_giorno ) {
			if ( is_array( $sab_giorno ) && ! isset( $sab_giorno['fasce'] ) && ( isset( $sab_giorno['dalle'] ) || isset( $sab_giorno['alle'] ) ) ) {
				$orari[ $sab_dow ]['fasce'] = [ [ 'dalle' => $sab_giorno['dalle'] ?? '', 'alle' => $sab_giorno['alle'] ?? '' ] ];
			}
		}
		return $orari;
	}

	/* Price list and page link rows as the Settings save keeps them: only that
	   table's fields, one line of text, addresses checked as addresses, and out go
	   the rows the save would not keep. A field written as a list becomes empty,
	   instead of reaching the panel, the summary and the bot's answers as «Array». */
	private static function righe_come_al_salvataggio( $chiave, $righe ) {
		$fuori = [];
		foreach ( $righe as $riga ) {
			if ( ! is_array( $riga ) ) {
				continue;
			}
			if ( 'listino_servizi' === $chiave ) {
				$nome   = sanitize_text_field( $riga['nome'] ?? '' );
				$prezzo = sanitize_text_field( $riga['prezzo'] ?? '' );
				if ( '' === $nome && '' === $prezzo ) {
					continue;
				}
				$fuori[] = [ 'nome' => $nome, 'prezzo' => $prezzo, 'descrizione' => sanitize_text_field( $riga['descrizione'] ?? '' ) ];
			} else {
				$indirizzo = isset( $riga['url'] ) && is_scalar( $riga['url'] ) ? esc_url_raw( (string) $riga['url'] ) : '';
				if ( '' === $indirizzo ) {
					continue;
				}
				$sab_etichetta_riga = sanitize_text_field( $riga['etichetta'] ?? '' );
				$fuori[]            = [ 'etichetta' => '' !== trim( $sab_etichetta_riga ) ? $sab_etichetta_riga : Sabriel_Module_Settings::etichetta_dal_link( $indirizzo ), 'url' => $indirizzo ];
			}
		}
		return $fuori;
	}

	/* VAT as the Settings save keeps it: a country the panel does not know becomes
	   empty (no VAT line), the rate of a listed country comes from the list, a rate
	   typed by hand («altro», other) is valid only between 0 and 100. */
	private static function iva_come_al_salvataggio( $in ) {
		$paese = isset( $in['aliquota_iva_paese'] ) && is_scalar( $in['aliquota_iva_paese'] ) ? sanitize_text_field( (string) $in['aliquota_iva_paese'] ) : '';
		if ( ! array_key_exists( $paese, Sabriel_Module_Settings::IVA_PAESI ) && ! in_array( $paese, [ '', 'nessuna', 'altro' ], true ) ) {
			$paese = '';
		}
		$aliquota = '';
		if ( 'altro' === $paese ) {
			$grezza   = isset( $in['aliquota_iva'] ) && is_scalar( $in['aliquota_iva'] ) ? sanitize_text_field( (string) $in['aliquota_iva'] ) : '';
			$numero   = (float) str_replace( ',', '.', preg_replace( '/[^0-9.,]/', '', $grezza ) );
			$aliquota = ( $numero > 0 && $numero <= 100 ) ? (string) $numero : '';
			if ( '' === $aliquota ) {
				$paese = '';
			}
		} elseif ( array_key_exists( $paese, Sabriel_Module_Settings::IVA_PAESI ) ) {
			$aliquota = (string) Sabriel_Module_Settings::IVA_PAESI[ $paese ][1];
		}
		return [ $paese, $aliquota ];
	}

	/* Currency as the Settings save keeps it: a listed currency takes the symbol
	   from the list, a currency typed by hand keeps its own symbol (or, without
	   one, its code). Without a code the euro applies, as when the field is missing. */
	private static function valuta_come_al_salvataggio( $in ) {
		$codice  = isset( $in['valuta_codice'] ) && is_scalar( $in['valuta_codice'] ) ? strtoupper( sanitize_text_field( (string) $in['valuta_codice'] ) ) : '';
		$simbolo = isset( $in['valuta_simbolo'] ) && is_scalar( $in['valuta_simbolo'] ) ? sanitize_text_field( (string) $in['valuta_simbolo'] ) : '';
		if ( '' === $codice ) {
			$codice = 'EUR';
		}
		if ( array_key_exists( $codice, Sabriel_Module_Settings::VALUTE ) ) {
			$simbolo = Sabriel_Module_Settings::VALUTE[ $codice ][0];
		} elseif ( '' === $simbolo ) {
			$simbolo = $codice;
		}
		return [ $codice, $simbolo ];
	}

	/* Deposit and midpoint payment as the Settings save keeps them: a whole number
	   between 0 and 100 (decimal comma or point understood, then rounded), together
	   no more than 100 (the second one is shortened). Zero means empty. */
	private static function pagamento_come_al_salvataggio( $in ) {
		$cifre   = static function ( $v ) {
			/* Same function as the Settings save. */
			return Sabriel_Module_Settings::percentuale_come_al_salvataggio( $v );
		};
		$acconto = $cifre( $in['pagamento_acconto_pct'] ?? '' );
		$meta    = $cifre( $in['pagamento_meta_pct'] ?? '' );
		if ( $acconto + $meta > 100 ) {
			$meta = 100 - $acconto;
		}
		return [ $acconto > 0 ? (string) $acconto : '', $meta > 0 ? (string) $meta : '' ];
	}

	private static function sanitizza_ricorsivo( $arr ) {
		$out = [];
		foreach ( (array) $arr as $k => $v ) {
			$ck = is_int( $k ) ? $k : sanitize_text_field( (string) $k );
			if ( is_array( $v ) ) {
				$out[ $ck ] = self::sanitizza_ricorsivo( $v );
			} elseif ( is_bool( $v ) ) {
				$out[ $ck ] = $v;
			} elseif ( is_scalar( $v ) ) {
				$out[ $ck ] = sanitize_textarea_field( (string) $v );
			}
		}
		return $out;
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Access denied', 'sabriel-ai' ) );
		}

		/*
		 * ⚠ THE CASE IN WHICH NOTHING REACHES THE SERVER.
		 * When the chosen file (the screenshot or the configuration) is larger than
		 * post_max_size, 8 MB by default, PHP throws away the WHOLE request: no text,
		 * no nonce, no file. None of the forms below recognizes it, and the page used
		 * to reload silently, with the text just typed gone and not a word about it.
		 * Without a nonce nothing is done on the owner's behalf: they are only told.
		 */
		$sab_post_perso = '';
		if ( Sabriel_Helpers::e_una_post() && empty( $_POST ) && empty( $_FILES ) ) {
			$sab_limite_post = wp_convert_hr_to_bytes( (string) ini_get( 'post_max_size' ) );
			$sab_arrivati    = isset( $_SERVER['CONTENT_LENGTH'] ) ? absint( wp_unslash( $_SERVER['CONTENT_LENGTH'] ) ) : 0;
			if ( $sab_limite_post > 0 && $sab_arrivati > $sab_limite_post ) {
				$sab_post_perso = sprintf(
					/* translators: %s: largest request size this server accepts, for example «8 MB» */
					__( 'The file you chose is over this server\'s limit (%s): the server threw away the whole request, so nothing was sent or imported. Try again with a smaller file.', 'sabriel-ai' ),
					size_format( $sab_limite_post )
				);
			}
		}

		$sab_fb_msg = '';
		$sab_fb_err = '';
		/* (audit SG2) What the owner typed, put back into the form when the report did NOT go
		   (screenshot too big or not an image, confirmation missing, email not sent): any of
		   these errors used to reload the page with the description gone. After a report that
		   went, the form is empty as before. */
		$sab_fb_testo_prima = '';
		$sab_fb_email_prima = '';
		if ( Sabriel_Helpers::e_una_post() && isset( $_POST['sab_feedback_nonce'] ) && check_admin_referer( 'sab_feedback_action', 'sab_feedback_nonce' ) ) {
			/* (Giro 7a, double submit) The same report arriving again (double click) does not go out again: the
			   answer is the same as the first time. See Sabriel_Helpers::invio_gia_fatto(). */
			$sab_gia_fatto = Sabriel_Helpers::invio_gia_fatto( 'segnalazione' );
			if ( $sab_gia_fatto ) {
				$sab_fb_msg_res = [ 'ok' => true, 'messaggio' => (string) ( $sab_gia_fatto['msg'] ?? '' ) . ' ' . Sabriel_Helpers::nota_invio_ripetuto() ];
			} else {
				$sab_fb_msg_res = $this->gestisci_segnalazione();
				if ( $sab_fb_msg_res['ok'] ) {
					Sabriel_Helpers::segna_invio_fatto( 'segnalazione', [ 'msg' => $sab_fb_msg_res['messaggio'] ] );
				}
			}
			$sab_fb_msg     = $sab_fb_msg_res['ok'] ? $sab_fb_msg_res['messaggio'] : '';
			$sab_fb_err     = $sab_fb_msg_res['ok'] ? '' : $sab_fb_msg_res['messaggio'];
			if ( ! $sab_fb_msg_res['ok'] ) {
				$sab_fb_testo_prima = mb_substr( sanitize_textarea_field( wp_unslash( $_POST['sab_fb_testo'] ?? '' ) ), 0, 5000 );
				$sab_fb_email_prima = sanitize_text_field( wp_unslash( $_POST['sab_fb_email'] ?? '' ) );
			}
		}

		$sab_mail_msg = '';
		$sab_mail_err = '';
		if ( Sabriel_Helpers::e_una_post() && isset( $_POST['sab_prova_mail_nonce'] ) && check_admin_referer( 'sab_prova_mail_action', 'sab_prova_mail_nonce' ) ) {
			$sab_mail_res = $this->gestisci_prova_email();
			$sab_mail_msg = $sab_mail_res['ok'] ? $sab_mail_res['messaggio'] : '';
			$sab_mail_err = $sab_mail_res['ok'] ? '' : $sab_mail_res['messaggio'];
		}

		$import_msg = '';
		$import_err = '';
		if ( Sabriel_Helpers::e_una_post() && isset( $_POST['sab_import_nonce'] ) && check_admin_referer( 'sab_import_action', 'sab_import_nonce' ) ) {
			$sab_tmp_import = isset( $_FILES['sab_import_file']['tmp_name'] ) ? sanitize_text_field( $_FILES['sab_import_file']['tmp_name'] ) : '';

			$sab_err_import  = isset( $_FILES['sab_import_file']['error'] ) ? (int) $_FILES['sab_import_file']['error'] : UPLOAD_ERR_NO_FILE;
			$sab_size_import = isset( $_FILES['sab_import_file']['size'] ) ? (int) $_FILES['sab_import_file']['size'] : 0;
			/* (Giro 7a, double submit) The same import arriving again (double click): doing it again set aside the
			   configuration just imported as «the previous one», and the real previous one was lost. */
			$sab_gia_fatto = Sabriel_Helpers::invio_gia_fatto( 'importa_configurazione' );
			if ( $sab_gia_fatto ) {
				$import_msg = (string) ( $sab_gia_fatto['msg'] ?? '' ) . ' ' . Sabriel_Helpers::nota_invio_ripetuto();
			} elseif ( '' === $sab_tmp_import || UPLOAD_ERR_OK !== $sab_err_import || ! is_uploaded_file( $sab_tmp_import ) ) {
				$import_err = __( 'No valid file uploaded.', 'sabriel-ai' );
			} elseif ( $sab_size_import > 2 * 1024 * 1024 ) {

				$import_err = __( 'The file is too large to be a configuration for this plugin.', 'sabriel-ai' );
			} else {
				$contenuto = (string) file_get_contents( $sab_tmp_import ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the file has just been uploaded and is checked with is_uploaded_file(); it is a local path, never a URL.
				/* (audit SG7) A file saved again with Windows Notepad may start with the three bytes
				   of the BOM: json_decode() does not accept them. */
				if ( 0 === strncmp( $contenuto, "\xEF\xBB\xBF", 3 ) ) {
					$contenuto = substr( $contenuto, 3 );
				}
				$decodificato = json_decode( $contenuto, true );
				if ( ! is_array( $decodificato ) || json_last_error() !== JSON_ERROR_NONE ) {
					$import_err = __( 'The file isn\'t a valid configuration (unrecognized JSON).', 'sabriel-ai' );
				} else {

					$sab_scartate  = [];
					$pulito        = self::sanitizza_import( $decodificato, $sab_scartate );
					$sab_applicate = count( array_diff( array_keys( $pulito ), $sab_scartate ) );
					/* Imported only when at least one good setting comes from the file: a
					   file with nothing but unusable values would replace the whole
					   configuration with the default values. */
					if ( 0 === $sab_applicate && $sab_scartate ) {
						/* Every setting in the file had a value that cannot be used: the file does belong
						   to Sabriel AI, so the message names the wrong values instead of saying it has
						   no settings. */
						$import_err = sprintf(
							/* translators: 1: how many settings in the file had a value that cannot be used, 2: their names, separated by commas */
							_n( 'None of the settings in this file can be applied: %1$d had a value that cannot be used (%2$s). The file was not imported and your configuration has stayed as it was.', 'None of the settings in this file can be applied: %1$d had values that cannot be used (%2$s). The file was not imported and your configuration has stayed as it was.', count( $sab_scartate ), 'sabriel-ai' ),
							count( $sab_scartate ),
							implode( ', ', $sab_scartate )
						);
					} elseif ( 0 === $sab_applicate ) {
						$import_err = __( 'This file contains no Sabriel AI settings, so it was not imported: your configuration has stayed as it was. Check that you picked the right file (it must be the one created by the «Export configuration» button).', 'sabriel-ai' );
					} else {
						$precedente = get_option( Sabriel_Base::OPTION_KEY, [] );
						update_option( self::OPT_BACKUP_PRE_IMPORT, [
							'quando' => Sabriel_Helpers::now()->format( 'Y-m-d H:i:s' ),
							'dati'   => is_array( $precedente ) ? $precedente : [],
						], false );
						update_option( Sabriel_Base::OPTION_KEY, $pulito );
						Sabriel_Base::svuota_cache();
						$import_msg = sprintf(
							/* translators: %d: number of settings imported from the file */
							_n( 'Configuration imported: %d setting applied. The previous configuration has been set aside, you can restore it with the button below. Check the main pages again to make sure everything is as expected.', 'Configuration imported: %d settings applied. The previous configuration has been set aside, you can restore it with the button below. Check the main pages again to make sure everything is as expected.', $sab_applicate, 'sabriel-ai' ),
							$sab_applicate
						);
						/* What did NOT get in is said too: a value thrown away in silence
						   leaves the owner believing it was imported. */
						if ( $sab_scartate ) {
							$import_msg .= ' ' . sprintf(
								/* translators: %1$d: how many settings in the file had a value that cannot be used; %2$s: their technical names, separated by commas */
								_n( '%1$d setting in the file had a value that cannot be used (%2$s): it was not applied, and its default value applies.', '%1$d settings in the file had values that cannot be used (%2$s): they were not applied, and their default values apply.', count( $sab_scartate ), 'sabriel-ai' ),
								count( $sab_scartate ),
								implode( ', ', $sab_scartate )
							);
						}
						Sabriel_Helpers::segna_invio_fatto( 'importa_configurazione', [ 'msg' => $import_msg ] );
					}
				}
			}
		}

		if ( Sabriel_Helpers::e_una_post() && isset( $_POST['sab_ripristina_nonce'] ) && check_admin_referer( 'sab_ripristina_action', 'sab_ripristina_nonce' ) ) {
			$copia = get_option( self::OPT_BACKUP_PRE_IMPORT );
			/* (Giro 7a, double submit) Arriving again (double click): the copy has already been put back and removed,
			   so the answer is the same as the first time instead of «There is no previous configuration». */
			$sab_gia_fatto = Sabriel_Helpers::invio_gia_fatto( 'ripristina_configurazione' );
			/* (audit SG12) The copy must EXIST, it may be empty: an empty copy means the defaults,
			   which is exactly the state before the import on a site that had no settings yet. */
			if ( $sab_gia_fatto ) {
				$import_msg = (string) ( $sab_gia_fatto['msg'] ?? '' ) . ' ' . Sabriel_Helpers::nota_invio_ripetuto();
			} elseif ( ! is_array( $copia ) || ! isset( $copia['dati'] ) || ! is_array( $copia['dati'] ) ) {
				$import_err = __( 'There is no previous configuration to restore.', 'sabriel-ai' );
			} else {
				update_option( Sabriel_Base::OPTION_KEY, $copia['dati'] );
				Sabriel_Base::svuota_cache();
				delete_option( self::OPT_BACKUP_PRE_IMPORT );
				$import_msg = __( 'Previous configuration restored.', 'sabriel-ai' );
				Sabriel_Helpers::segna_invio_fatto( 'ripristina_configurazione', [ 'msg' => $import_msg ] );
			}
		}

		$cron_pulizia   = $this->is_cron_scheduled( 'sabriel_ai_pulizia_transient' );
		$provider_attivo = Sabriel_Module_AI::provider_attivo();
		$provider_nome   = Sabriel_Module_AI::PROVIDERS[ $provider_attivo ][0];
		$apikey_grezza   = get_option( Sabriel_Module_AI::PROVIDERS[ $provider_attivo ][1], '' );

		$apikey_decifrata = class_exists( 'Sabriel_Crypto' ) ? Sabriel_Crypto::decrypt( $apikey_grezza ) : $apikey_grezza;
		$apikey_presente  = ( '' !== (string) $apikey_grezza );
		$apikey_salvata   = ( '' !== (string) $apikey_decifrata );

		$apikey_cifrata  = ( 0 === strpos( (string) $apikey_grezza, 'sabc1:' ) ) && $apikey_salvata;

		$apikey_illeggibile = $apikey_presente && ! $apikey_salvata;
		$cifratura_disponibile = class_exists( 'Sabriel_Crypto' ) ? Sabriel_Crypto::cifratura_disponibile() : false;
		$business_name  = Sabriel_Module_Settings::get( 'business_name' );
		$bot_name       = Sabriel_Module_Branding::get( 'bot_name' );
		/* The answer comes from Sabriel_Module_Branding::aspetto_personalizzato(). It was
		   written out here by hand and compared get( 'bot_name' ), which with an empty
		   field returns a name worked out from the business or the site, with the empty
		   factory value: «Custom» in green on every installation, even one never touched. */
		$aspetto_personalizzato = Sabriel_Module_Branding::aspetto_personalizzato();

		$sab_listino_utile = ( '' !== trim( (string) Sabriel_Module_Settings::listino_come_testo() ) );
		$identita_bot_personalizzata = ( '' !== trim( (string) Sabriel_Module_Settings::get( 'business_name' ) ) )
			&& $sab_listino_utile;
		$comportamento_impostato = ( '' !== trim( (string) Sabriel_Module_Settings::get( 'comportamento_tono' ) ) );
		$config_essenziale_ok    = $identita_bot_personalizzata && $comportamento_impostato;
		?>
		<div class="wrap">
			<h1 style="display:flex;align-items:center;gap:8px"><?php esc_html_e( 'System status', 'sabriel-ai' ); ?></h1>
			<p style="color:#666;max-width:640px"><?php esc_html_e( 'A quick look at how the plugin is doing: version, environment, and automatic checks on what needs to work for everything else to work.', 'sabriel-ai' ); ?></p>
			<?php if ( $sab_post_perso ) : ?>
				<div class="notice notice-error sab-avviso" style="max-width:760px;margin:12px 0"><p><?php echo esc_html( $sab_post_perso ); ?></p></div>
			<?php endif; ?>

			<h2 style="margin-top:28px;font-size:16px"><?php esc_html_e( 'Information', 'sabriel-ai' ); ?></h2>
			<table class="widefat striped" style="max-width:560px">
				<tbody>
					<tr><td><?php esc_html_e( 'Plugin version', 'sabriel-ai' ); ?></td><td><?php echo esc_html( SABRIEL_AI_VERSION ); ?></td></tr>
					<tr><td><?php esc_html_e( 'PHP version', 'sabriel-ai' ); ?></td><td><?php echo esc_html( PHP_VERSION ); ?></td></tr>
					<tr><td><?php esc_html_e( 'WordPress version', 'sabriel-ai' ); ?></td><td><?php echo esc_html( get_bloginfo( 'version' ) ); ?></td></tr>
					<tr><td><?php esc_html_e( 'Site timezone', 'sabriel-ai' ); ?></td><td><?php echo esc_html( wp_timezone_string() ); ?></td></tr>
					<tr><td><?php esc_html_e( 'WooCommerce detected', 'sabriel-ai' ); ?></td><td><?php echo class_exists( 'WooCommerce' ) ? esc_html__( 'yes', 'sabriel-ai' ) : esc_html__( 'no', 'sabriel-ai' ); ?></td></tr>
					<tr><td><?php esc_html_e( 'Business name set', 'sabriel-ai' ); ?></td><td><?php echo esc_html( $business_name ); ?></td></tr>
					<tr><td><?php esc_html_e( 'Bot name', 'sabriel-ai' ); ?></td><td><?php echo esc_html( $bot_name ); ?></td></tr>
				<?php
				$sab_traffico_stato = Sabriel_Module_Traffico::statistiche( 7 );
				/* With «Collect visit statistics» off the visit log records nothing (same
				   reading it does): this row used to say «active» anyway. */
				if ( ! Sabriel_Module_Settings::get( 'statistiche_attive' ) ) {
					$sab_traffico_testo = __( 'off: visit statistics are turned off in the Settings', 'sabriel-ai' );
				} elseif ( $sab_traffico_stato['ha_dati'] ) {
					$sab_traffico_testo = sprintf(
						/* translators: %d: number of visits */
						_n( 'active, %d visit in the last 7 days', 'active, %d visits in the last 7 days', (int) $sab_traffico_stato['visite_totali'], 'sabriel-ai' ),
						(int) $sab_traffico_stato['visite_totali']
					);
				} else {
					$sab_traffico_testo = __( 'active, no data recorded yet', 'sabriel-ai' );
				}
				?>
				<tr><td><?php esc_html_e( 'Site traffic tracking', 'sabriel-ai' ); ?></td><td><?php echo esc_html( $sab_traffico_testo ); ?></td></tr>
				</tbody>
			</table>

			<h2 style="margin-top:28px;font-size:16px"><?php esc_html_e( 'Automatic checks', 'sabriel-ai' ); ?></h2>
			<table class="widefat striped" style="max-width:560px">
				<tbody>
					<tr>
						<td><?php esc_html_e( 'Automatic cleanup of expired data', 'sabriel-ai' ); ?></td>
						<td>
							<?php
							/* (audit SG4) See giro_cron_fermo(). */
							$sab_cron_fermo = $this->giro_cron_fermo( 'sabriel_ai_pulizia_transient' );
							if ( $sab_cron_fermo ) {
								Sabriel_Base::stampa( $this->badge( false, sprintf(
									/* translators: %s: date and time the scheduled job should have started */
									__( 'The run planned for %s did not start: WordPress scheduled jobs (WP-Cron) are not running on this site. Ask your hosting provider.', 'sabriel-ai' ),
									Sabriel_Helpers::data_ora_locale( $sab_cron_fermo, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) )
								) ) );
							} else {
								Sabriel_Base::stampa( $this->badge( $cron_pulizia, $cron_pulizia ? __( 'Scheduled (default)', 'sabriel-ai' ) : __( 'Not scheduled', 'sabriel-ai' ) ) );
							}
							?>
						</td>
					</tr>
					<tr>
						<?php
						/* ⚠ «selected», not «active». Out of the box an engine is already
						   selected (Gemini) so that the list is not empty, but without a key
						   that engine answers nobody: written «active», whoever opened this
						   page on a fresh installation believed the bot worked. */
						?>
						<td><?php esc_html_e( 'AI engine selected', 'sabriel-ai' ); ?></td>
						<td>
							<?php echo esc_html( $provider_nome ); ?>
							<?php if ( ! $apikey_salvata && ! $apikey_illeggibile ) : ?>
								<span style="color:#b45309;font-size:12px;margin-left:6px"><?php esc_html_e( '(no key: the bot cannot answer yet)', 'sabriel-ai' ); ?></span>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<td><?php echo esc_html( sprintf( /* translators: %s: status of the API key */ __( '%s API key', 'sabriel-ai' ), $provider_nome ) ); ?></td>
						<td>
							<?php Sabriel_Base::stampa( $this->badge( $apikey_salvata, $apikey_salvata ? __( 'Present', 'sabriel-ai' ) : ( $apikey_illeggibile ? __( 'Present but unreadable', 'sabriel-ai' ) : __( 'Missing', 'sabriel-ai' ) ) )); ?>
							<?php if ( $apikey_illeggibile ) : ?>
								<span style="color:#b45309;font-size:12px;margin-left:6px"><?php esc_html_e( '(the key is saved but can no longer be decrypted: this usually happens after changing the security keys in wp-config.php or migrating the site. The bot can\'t work until you re-enter it under AI Engine.)', 'sabriel-ai' ); ?></span>
							<?php endif; ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=sabriel-ai-motore' ) ); ?>" style="margin-left:8px;font-size:12.5px"><?php esc_html_e( 'Go to AI Engine →', 'sabriel-ai' ); ?></a>
						</td>
					</tr>
					<?php
					/* The last engine error (Sabriel_AI_Provider::ultimo_errore()). Red only
					   when the bot is stuck for a reason that does not clear up by itself: the
					   same case that lights the red dot in the menu (has_critical_issues).
					   Yellow when it usually clears up by itself, gray when it is solved or
					   concerns an engine that is not selected now. Details are on AI Engine. */
					$sab_err_motore = Sabriel_AI_Provider::ultimo_errore();
					$sab_err_fermo  = Sabriel_AI_Provider::errore_fermo( $sab_err_motore );
					$sab_err_grigio = false;
					$sab_err_testo  = '';
					if ( null !== $sab_err_motore ) {
						$sab_err_fmt   = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
						$sab_err_nome  = Sabriel_AI_Provider::etichetta_errore( $sab_err_motore['tipo'] );
						if ( $sab_err_fermo ) {
							/* translators: 1: kind of error, e.g. Out of credit; 2: date and time of the first error */
							$sab_err_testo = sprintf( __( '%1$s, since %2$s', 'sabriel-ai' ), $sab_err_nome, Sabriel_Helpers::data_ora_locale( $sab_err_motore['dal'], $sab_err_fmt ) );
						} elseif ( $sab_err_motore['risolto'] > 0 ) {
							$sab_err_grigio = true;
							/* translators: 1: kind of error, e.g. Request limit reached; 2: date and time of the error */
							$sab_err_testo  = sprintf( __( '%1$s on %2$s, then the bot answered again', 'sabriel-ai' ), $sab_err_nome, Sabriel_Helpers::data_ora_locale( $sab_err_motore['quando'], $sab_err_fmt ) );
						} elseif ( $sab_err_motore['motore'] !== $provider_attivo ) {
							$sab_err_grigio = true;
							/* translators: 1: kind of error, e.g. Out of credit; 2: name of the AI engine */
							$sab_err_testo  = sprintf( __( '%1$s on %2$s, which is not the selected engine now', 'sabriel-ai' ), $sab_err_nome, Sabriel_AI_Provider::nome_motore( $sab_err_motore['motore'] ) );
						} else {
							/* translators: 1: kind of error, e.g. Service overloaded; 2: date and time of the last error */
							$sab_err_testo = sprintf( __( '%1$s, last time on %2$s', 'sabriel-ai' ), $sab_err_nome, Sabriel_Helpers::data_ora_locale( $sab_err_motore['quando'], $sab_err_fmt ) );
						}
					}
					?>
					<tr id="sab-riga-errore-motore">
						<td><?php esc_html_e( 'Last AI engine error', 'sabriel-ai' ); ?></td>
						<td>
							<?php if ( null === $sab_err_motore ) : ?>
								<span style="display:inline-block;padding:3px 10px;border-radius:12px;font-weight:600;font-size:12.5px;color:#1a7d3a;background:#eff9f0">✓ <?php esc_html_e( 'None recorded', 'sabriel-ai' ); ?></span>
							<?php elseif ( $sab_err_fermo ) : ?>
								<span style="display:inline-block;padding:3px 10px;border-radius:12px;font-weight:600;font-size:12.5px;color:#b91c1c;background:#fef2f2">✗ <?php echo esc_html( $sab_err_testo ); ?></span>
							<?php elseif ( $sab_err_grigio ) : ?>
								<span style="display:inline-block;padding:3px 10px;border-radius:12px;font-weight:600;font-size:12.5px;color:#475569;background:#f1f5f9"><?php echo esc_html( $sab_err_testo ); ?></span>
							<?php else : ?>
								<span style="display:inline-block;padding:3px 10px;border-radius:12px;font-weight:600;font-size:12.5px;color:#92400e;background:#fffbeb"><?php echo esc_html( $sab_err_testo ); ?></span>
							<?php endif; ?>
							<?php if ( null !== $sab_err_motore ) : ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=sabriel-ai-motore' ) ); ?>" style="margin-left:8px;font-size:12.5px;display:inline-block"><?php esc_html_e( 'Go to AI Engine →', 'sabriel-ai' ); ?></a>
							<?php endif; ?>
						</td>
					</tr>
					<?php if ( $apikey_salvata ) : ?>
					<tr>
						<td><?php esc_html_e( 'Key saved encrypted', 'sabriel-ai' ); ?></td>
						<td>
							<?php Sabriel_Base::stampa( $this->badge( $apikey_cifrata, $apikey_cifrata ? __( 'Yes, encrypted', 'sabriel-ai' ) : __( 'No, still in plain text', 'sabriel-ai' ) )); ?>
							<?php

							if ( ! $apikey_cifrata ) :
								if ( ! $cifratura_disponibile ) :
									?>
									<span style="color:#b91c1c;font-size:12px;margin-left:6px;font-weight:600"><?php esc_html_e( '(this server cannot encrypt: the key stays in plain text in the database and will not encrypt itself. See the «Key encryption available» row below.)', 'sabriel-ai' ); ?></span>
									<?php
								else :
									?>
									<span style="color:#888;font-size:12px;margin-left:6px"><?php esc_html_e( '(it still works: it will encrypt itself on the next save from AI Engine)', 'sabriel-ai' ); ?></span>
									<?php
								endif;
							endif;
							?>
						</td>
					</tr>
					<?php endif; ?>
					<tr>
						<td><?php esc_html_e( 'Key encryption available', 'sabriel-ai' ); ?></td>
						<td>
							<?php Sabriel_Base::stampa( $this->badge( $cifratura_disponibile, $cifratura_disponibile ? __( 'Yes (OpenSSL active)', 'sabriel-ai' ) : __( 'No: the API keys stay in plain text', 'sabriel-ai' ) )); ?>
							<?php if ( ! $cifratura_disponibile ) : ?>
								<p style="background:#fef2f2;border:1px solid #f5a3a3;color:#b91c1c;font-size:12px;padding:8px 11px;border-radius:6px;margin:8px 0 0;max-width:480px">
									<?php esc_html_e( 'This server is missing the PHP OpenSSL extension, so the AI engine keys are saved in the database exactly as they are, unprotected. Anyone able to read the database (a backup left in the wrong place, another plugin, a stolen login) sees them in plain text and can use them at your expense. Ask your host to enable the PHP OpenSSL extension: as soon as it is active, save the key again from AI Engine and it will be protected.', 'sabriel-ai' ); ?>
								</p>
							<?php endif; ?>
						</td>
					</tr>
					<?php

					$sab_email_supporto = trim( (string) Sabriel_Module_Settings::get( 'support_email' ) );
					?>
					<tr>
						<td><?php esc_html_e( 'Support email', 'sabriel-ai' ); ?></td>
						<td>
							<?php Sabriel_Base::stampa( $this->badge( '' !== $sab_email_supporto, '' !== $sab_email_supporto ? $sab_email_supporto : (string) get_option( 'admin_email' ) )); ?>
							<?php if ( '' === $sab_email_supporto ) : ?>
								<p style="background:#fffbeb;border:1px solid #f59e0b;color:#92400e;font-size:12px;padding:8px 11px;border-radius:6px;margin:8px 0 0;max-width:520px">
									<?php esc_html_e( 'You have not set a support email: in its place the plugin uses the WordPress administrator\'s one shown above, and publishes it in the chat, in the emails it sends to customers and in the code of every page of the site. Set one of your own in the Settings.', 'sabriel-ai' ); ?>
								</p>
							<?php endif; ?>
						</td>
					</tr>
					<?php
					$sab_classi_fuori = $this->classi_dichiarate_fuori();
					if ( $sab_classi_fuori ) :
						?>
						<tr>
							<td><?php esc_html_e( 'Duplicate copies of the plugin', 'sabriel-ai' ); ?></td>
							<td>
								<?php Sabriel_Base::stampa( $this->badge( false, __( 'Sabriel AI code found outside the plugin', 'sabriel-ai' ) )); ?>
								<p style="background:#fef2f2;border:1px solid #f5a3a3;color:#b91c1c;font-size:12px;padding:8px 11px;border-radius:6px;margin:8px 0 0;max-width:520px">
									<?php esc_html_e( 'There is still Sabriel AI code on the site that does not come from the plugin: usually old snippets pasted into a plugin such as WPCode or into the theme\'s functions.php file, left switched on after installation. Two copies of the same thing can fight each other and throw the site into an error. Disable the old snippets and keep only the plugin.', 'sabriel-ai' ); ?>
									<br><span style="color:#78350f;font-size:11.5px"><?php echo esc_html( implode( ', ', $sab_classi_fuori ) ); ?></span>
								</p>
							</td>
						</tr>
					<?php endif; ?>
					<tr>
						<td><?php esc_html_e( 'Customized settings', 'sabriel-ai' ); ?></td>
						<td>
							<?php Sabriel_Base::stampa( $this->badge( $config_essenziale_ok, $config_essenziale_ok ? _x( 'Configured', 'essential business information', 'sabriel-ai' ) : __( 'Still to be completed (identity, price list, behavior)', 'sabriel-ai' ) )); ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=sabriel-ai-settings' ) ); ?>" style="margin-left:8px;font-size:12.5px"><?php esc_html_e( 'Go to settings →', 'sabriel-ai' ); ?></a>
						</td>
					</tr>
					<tr>
						<td><?php esc_html_e( 'Customized appearance', 'sabriel-ai' ); ?></td>
						<td>
							<?php Sabriel_Base::stampa( $this->badge( $aspetto_personalizzato, $aspetto_personalizzato ? __( 'Custom', 'sabriel-ai' ) : __( 'Default values', 'sabriel-ai' ) )); ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=sabriel-ai-branding' ) ); ?>" style="margin-left:8px;font-size:12.5px"><?php esc_html_e( 'Go to customization →', 'sabriel-ai' ); ?></a>
						</td>
					</tr>
					<tr>
						<td><?php esc_html_e( 'Identity and price list in the bot\'s prompt', 'sabriel-ai' ); ?></td>
						<td>
							<?php Sabriel_Base::stampa( $this->badge( $identita_bot_personalizzata, $identita_bot_personalizzata ? __( 'Customized', 'sabriel-ai' ) : __( 'Still empty/sample values', 'sabriel-ai' ) )); ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=sabriel-ai-settings' ) ); ?>" style="margin-left:8px;font-size:12.5px"><?php esc_html_e( 'Go to settings →', 'sabriel-ai' ); ?></a>
						</td>
					</tr>
					<tr>
						<td><?php esc_html_e( 'Opening hours', 'sabriel-ai' ); ?></td>
						<td>
							<?php

							$sab_orari_personalizzati = Sabriel_Orari::orari_sono_configurati();
							$sab_orari_desc_stato     = Sabriel_Orari::descrizione_orari_per_prompt();
							Sabriel_Base::stampa( $this->badge( $sab_orari_personalizzati, $sab_orari_personalizzati ? _x( 'Configured', 'opening hours', 'sabriel-ai' ) : __( 'Not set up yet: the bot cannot tell customers whether you are open right now', 'sabriel-ai' ) ));
							?>
							<span style="font-size:11.5px;color:#888;margin-left:6px"><?php echo esc_html( $sab_orari_desc_stato ); ?></span>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=sabriel-ai-settings&tab=comportamento' ) ); ?>" style="margin-left:8px;font-size:12.5px"><?php esc_html_e( 'Go to settings →', 'sabriel-ai' ); ?></a>
						</td>
					</tr>
				</tbody>
			</table>
			<p style="color:#888;font-size:12.5px;max-width:560px;margin-top:6px"><?php esc_html_e( 'Business name, owner, contacts, price list and page links inside the bot\'s prompt all come from here instead of being hardcoded: if this row is still red, the bot doesn\'t have an identity and price list set up yet, and will talk about them generically without knowing which business it is.', 'sabriel-ai' ); ?></p>

			<h2 style="margin-top:28px;font-size:16px"><?php esc_html_e( 'Email sending', 'sabriel-ai' ); ?></h2>
			<p style="max-width:640px;color:#666;font-size:13px"><?php esc_html_e( 'Sabriel AI sends email at two points: the conversation summary, which goes to the visitor and in copy to you, and the messages from the "leave a message" form. If this site cannot send, both fail without warning anyone: the panel keeps working and your customers simply receive nothing. This check exists to find out before that happens.', 'sabriel-ai' ); ?></p>
			<?php
			$sab_ultimo_errore = self::ultimo_errore_email();
			$sab_ultima_prova  = get_option( self::OPT_PROVA_EMAIL );
			?>
			<table class="widefat striped" style="max-width:760px;margin-top:10px">
				<tbody>
					<tr>
						<td style="width:280px"><?php esc_html_e( 'Last recorded send failure', 'sabriel-ai' ); ?></td>
						<td>
							<?php
							if ( empty( $sab_ultimo_errore ) ) {

								Sabriel_Base::stampa( $this->badge( true, __( 'None so far', 'sabriel-ai' ) ));
								echo '<span style="margin-left:8px;color:#888;font-size:12.5px">' . esc_html__( '(no failure seen, this isn\'t proof that sending works yet: use the button below)', 'sabriel-ai' ) . '</span>';
							} elseif ( ! empty( $sab_ultimo_errore['risolto'] ) && is_scalar( $sab_ultimo_errore['risolto'] ) ) {
								/* (audit SG11) A later email went out: gray, not red. The details stay readable below. */
								echo '<span style="display:inline-block;padding:3px 10px;border-radius:12px;font-weight:600;font-size:12.5px;color:#475569;background:#f1f5f9">' . esc_html( sprintf(
									/* translators: 1: date and time of the failed send; 2: date and time of a later email that went out */
									__( '%1$s, then an email went out on %2$s', 'sabriel-ai' ),
									$sab_ultimo_errore['quando'] ?? '',
									(string) $sab_ultimo_errore['risolto']
								) ) . '</span>';
								echo '<div style="margin-top:6px;color:#64748b;font-size:12.5px">';
								if ( ! empty( $sab_ultimo_errore['errore'] ) ) {
									echo '<code style="background:#f1f5f9;padding:2px 5px">' . esc_html( $sab_ultimo_errore['errore'] ) . '</code>';
								}
								if ( ! empty( $sab_ultimo_errore['oggetto'] ) ) {
									/* translators: %s: subject of the email that failed to send */
									echo '<br><span style="color:#888">' . esc_html( sprintf( __( 'Message not sent: “%s”', 'sabriel-ai' ), $sab_ultimo_errore['oggetto'] ) ) . '</span>';
								}
								echo '</div>';
							} else {
								Sabriel_Base::stampa( $this->badge( false, $sab_ultimo_errore['quando'] ?? '' ));
								echo '<div style="margin-top:6px;color:#a33;font-size:12.5px">';
								if ( ! empty( $sab_ultimo_errore['errore'] ) ) {
									echo '<code style="background:#fff3f3;padding:2px 5px">' . esc_html( $sab_ultimo_errore['errore'] ) . '</code>';
								}
								if ( ! empty( $sab_ultimo_errore['oggetto'] ) ) {
									/* translators: %s: subject of the email that failed to send */
									echo '<br><span style="color:#888">' . esc_html( sprintf( __( 'Message not sent: “%s”', 'sabriel-ai' ), $sab_ultimo_errore['oggetto'] ) ) . '</span>';
								}
								echo '</div>';
							}
							?>
						</td>
					</tr>
					<?php if ( ! empty( $sab_ultima_prova ) ) : ?>
					<tr>
						<td><?php esc_html_e( 'Last send test', 'sabriel-ai' ); ?></td>
						<td>
							<?php
							$sab_quando_prova = $sab_ultima_prova['quando'] ?? '';
							$sab_prova_ok     = ! empty( $sab_ultima_prova['ok'] );
							$sab_testo_prova  = $sab_prova_ok
								/* translators: %s: date and time of the test */
								? sprintf( __( 'Sent on %s', 'sabriel-ai' ), $sab_quando_prova )
								/* translators: %s: date and time of the test */
								: sprintf( __( 'Failed on %s', 'sabriel-ai' ), $sab_quando_prova );
							Sabriel_Base::stampa( $this->badge( $sab_prova_ok, $sab_testo_prova ));
							?>
						</td>
					</tr>
					<?php endif; ?>
				</tbody>
			</table>

			<?php if ( $sab_mail_msg ) : ?>
				<div class="notice notice-success sab-avviso" style="max-width:760px;margin:12px 0"><p><?php echo esc_html( $sab_mail_msg ); ?></p></div>
			<?php endif; ?>
			<?php if ( $sab_mail_err ) : ?>
				<div class="notice notice-error sab-avviso" style="max-width:760px;margin:12px 0"><p><?php echo esc_html( $sab_mail_err ); ?></p></div>
			<?php endif; ?>

			<form method="post" style="margin-top:12px">
				<?php wp_nonce_field( 'sab_prova_mail_action', 'sab_prova_mail_nonce' ); ?>
				<button type="submit" class="button"><?php esc_html_e( 'Send a test email', 'sabriel-ai' ); ?></button>
				<span style="margin-left:10px;color:#888;font-size:12.5px">
					<?php
					echo esc_html( sprintf(

						/* translators: %s: administrator email address */
						__( 'It will be sent to %s (the site administrator\'s address).', 'sabriel-ai' ),
						get_option( 'admin_email' )
					) );
					?>
				</span>
			</form>

			<h2 style="margin-top:28px;font-size:16px"><?php esc_html_e( 'Live key test', 'sabriel-ai' ); ?></h2>
			<p style="max-width:560px;color:#666;font-size:13px"><?php esc_html_e( 'The live test of each key (a real, very short call, not just a check that the field isn\'t empty) is now done from the AI Engine page, where you can also switch engine and manage all 3 keys together.', 'sabriel-ai' ); ?></p>
			<p style="max-width:560px"><a href="<?php echo esc_url( admin_url( 'admin.php?page=sabriel-ai-motore' ) ); ?>" class="button button-primary"><?php esc_html_e( 'Go to AI Engine', 'sabriel-ai' ); ?></a></p>

			<h2 style="margin-top:28px;font-size:16px"><?php esc_html_e( 'Support', 'sabriel-ai' ); ?></h2>
			<p style="max-width:560px;color:#666;font-size:13px"><?php esc_html_e( 'If something isn\'t working and you need to contact support, this button copies a complete summary of the installation: the technical data plus the assistant\'s whole configuration. Paste it into your message, so whoever helps you already has all the information without having to ask for it one piece at a time.', 'sabriel-ai' ); ?></p>
			<?php

			$testo_diagnostica = $this->testo_diagnostica();
			?>
			<textarea id="sab-diagnostica-testo" style="position:absolute;left:-9999px" readonly><?php echo esc_textarea( $testo_diagnostica ); ?></textarea>
			<p style="max-width:560px">
				<button type="button" id="sab-copia-diagnostica" class="button"><?php esc_html_e( '📋 Copy technical info for support', 'sabriel-ai' ); ?></button>
				<span id="sab-copia-conferma" style="display:none;margin-left:10px;color:#1a7d3a;font-weight:600;font-size:12.5px"><?php esc_html_e( '✓ Copied', 'sabriel-ai' ); ?></span>
			</p>

			<h3 style="font-size:14px;margin:26px 0 6px"><?php esc_html_e( 'Found a problem? Report it', 'sabriel-ai' ); ?></h3>
			<p style="max-width:560px;color:#666;font-size:13px"><?php esc_html_e( 'Describe what happened and what you expected. The complete summary above is attached automatically, you don\'t need to copy it.', 'sabriel-ai' ); ?></p>
			<p style="max-width:560px;color:#888;font-size:12px;margin-top:-4px">
				<?php
				printf(
					/* translators: %s: email address of the plugin developer */
					esc_html__( 'The report is sent from this site to the plugin\'s developer, at the address %s. Along with your text it carries this site\'s address, the email you write below and the complete summary (technical data and the assistant\'s configuration).', 'sabriel-ai' ),
					esc_html( self::email_segnalazioni() )
				);
				?>
			</p>
			<?php /* (audit SG13) The summary that goes with the report, readable before sending: the confirmation box below asks the owner to have checked what is sent. */ ?>
			<details style="max-width:560px;margin:0 0 10px">
				<summary style="cursor:pointer;font-size:12.5px;color:#1461CC"><?php esc_html_e( 'See the summary that is sent', 'sabriel-ai' ); ?></summary>
				<pre style="max-height:280px;overflow:auto;background:#f6f7f7;border:1px solid #e5e5e5;border-radius:6px;padding:10px 12px;margin:8px 0 0;font-size:11.5px;line-height:1.5;white-space:pre-wrap;word-break:break-word"><?php echo esc_html( $testo_diagnostica ); ?></pre>
			</details>

			<?php if ( $sab_fb_msg ) : ?>
				<div style="background:#eff9f0;border:1.5px solid #86d29a;color:#1a7d3a;padding:12px 18px;border-radius:8px;margin:12px 0;max-width:560px"><?php echo esc_html( $sab_fb_msg ); ?></div>
			<?php endif; ?>
			<?php if ( $sab_fb_err ) : ?>
				<div style="background:#fef2f2;border:1.5px solid #f5a3a3;color:#b91c1c;padding:12px 18px;border-radius:8px;margin:12px 0;max-width:560px"><?php echo esc_html( $sab_fb_err ); ?></div>
			<?php endif; ?>

			<form method="post" enctype="multipart/form-data" style="max-width:560px;background:#fff;border:1px solid #e5e5e5;border-radius:10px;padding:16px 18px">
				<?php wp_nonce_field( 'sab_feedback_action', 'sab_feedback_nonce' ); ?>
				<input type="hidden" name="sab_invio" value="<?php echo esc_attr( wp_generate_uuid4() ); ?>">
				<label style="font-weight:600;font-size:13px;display:block;margin-bottom:5px"><?php esc_html_e( 'What happened?', 'sabriel-ai' ); ?></label>
				<textarea name="sab_fb_testo" rows="5" required style="width:100%;padding:9px 11px;border:1px solid #ccc;border-radius:7px;box-sizing:border-box;font-size:13px" placeholder="<?php esc_attr_e( 'E.g. I set Saturday as an open day, but the assistant keeps telling customers we are closed.', 'sabriel-ai' ); ?>"><?php echo esc_textarea( $sab_fb_testo_prima ); ?></textarea>

				<label style="font-weight:600;font-size:13px;display:block;margin:14px 0 5px"><?php esc_html_e( 'Your email (for the reply)', 'sabriel-ai' ); ?></label>
				<input type="email" name="sab_fb_email" required value="<?php echo esc_attr( '' !== $sab_fb_email_prima ? $sab_fb_email_prima : wp_get_current_user()->user_email ); ?>" style="width:100%;padding:9px 11px;border:1px solid #ccc;border-radius:7px;box-sizing:border-box;font-size:13px">

				<label style="font-weight:600;font-size:13px;display:block;margin:14px 0 5px"><?php esc_html_e( 'Screenshot (optional)', 'sabriel-ai' ); ?></label>
				<input type="file" name="sab_fb_img" accept="image/png,image/jpeg,image/webp" style="font-size:13px">
				<p style="color:#92400e;background:#fffbeb;border:1px solid #f59e0b;border-radius:6px;padding:10px 12px;font-size:11.5px;margin:10px 0 0;line-height:1.6">
					<strong><?php esc_html_e( 'Before attaching: cover your clients\' data.', 'sabriel-ai' ); ?></strong><br>
					<?php esc_html_e( 'Names, emails, phone numbers, the content of conversations: these are personal data of people who have not authorized anyone to share them. We do not need them to understand a bug: the description is usually enough. If a screenshot contains them, black them out first, or do not attach it at all.', 'sabriel-ai' ); ?>
				</p>
				<label style="display:flex;align-items:flex-start;gap:8px;margin:12px 0 0;font-size:11.5px;color:#555;line-height:1.6;cursor:pointer">
					<input type="checkbox" name="sab_fb_conferma" value="1" required style="margin-top:2px;flex-shrink:0">
					<span><?php esc_html_e( 'I confirm that I\'ve checked that what I\'m sending doesn\'t contain third parties\' personal data, and that I\'m sharing it on my own initiative. I take responsibility for the content of the report.', 'sabriel-ai' ); ?></span>
				</label>

				<p style="margin:16px 0 0"><button type="submit" class="button button-primary"><?php esc_html_e( 'Send report', 'sabriel-ai' ); ?></button></p>
			</form>

			<h2 style="font-size:16px;margin:30px 0 6px;border-top:1px solid #e5e5e5;padding-top:22px"><?php esc_html_e( 'Configuration backup', 'sabriel-ai' ); ?></h2>
			<p style="color:#666;max-width:560px;font-size:13px"><?php esc_html_e( 'Download a file with the whole configuration (identity, price list, colors, opening hours, everything except the AI keys: those stay on this site only) to keep it safe or to copy it to another installation.', 'sabriel-ai' ); ?></p>

			<?php if ( $import_msg ) : ?>
				<div style="background:#eff9f0;border:1.5px solid #86d29a;color:#1a7d3a;padding:12px 18px;border-radius:8px;margin:12px 0;max-width:560px"><?php echo esc_html( $import_msg ); ?></div>
			<?php endif; ?>
			<?php if ( $import_err ) : ?>
				<div style="background:#fef2f2;border:1.5px solid #f5a3a3;color:#b91c1c;padding:12px 18px;border-radius:8px;margin:12px 0;max-width:560px"><?php echo esc_html( $import_err ); ?></div>
			<?php endif; ?>

			<p style="max-width:560px">
				<button type="button" id="sab-export-config" class="button"><?php esc_html_e( '⬇ Export configuration (.json)', 'sabriel-ai' ); ?></button>
			</p>
			<form method="post" enctype="multipart/form-data" style="max-width:560px;margin-top:10px">
				<?php wp_nonce_field( 'sab_import_action', 'sab_import_nonce' ); ?>
				<input type="hidden" name="sab_invio" value="<?php echo esc_attr( wp_generate_uuid4() ); ?>">
				<label style="font-weight:600;font-size:13px;display:block;margin-bottom:6px"><?php esc_html_e( 'Import configuration', 'sabriel-ai' ); ?></label>
				<p style="color:#b91c1c;font-size:12px;margin:0 0 8px"><?php esc_html_e( 'Warning: replaces the WHOLE current configuration with the one in the file. The present configuration is set aside, so you can restore it if you pick the wrong file.', 'sabriel-ai' ); ?></p>
				<input type="file" name="sab_import_file" accept="application/json,.json" required style="margin-bottom:10px">
				<br>
				<button type="submit" class="button" id="sab-conferma-import"><?php esc_html_e( 'Import and replace', 'sabriel-ai' ); ?></button>
			</form>

			<?php
			$sab_copia_pre_import = get_option( self::OPT_BACKUP_PRE_IMPORT );
			if ( is_array( $sab_copia_pre_import ) && isset( $sab_copia_pre_import['dati'] ) && is_array( $sab_copia_pre_import['dati'] ) ) : /* (audit SG12) */
				?>
				<form method="post" style="max-width:560px;margin-top:14px;background:#fffbeb;border:1px solid #f59e0b;border-radius:8px;padding:12px 14px">
					<?php wp_nonce_field( 'sab_ripristina_action', 'sab_ripristina_nonce' ); ?>
					<input type="hidden" name="sab_invio" value="<?php echo esc_attr( wp_generate_uuid4() ); ?>">
					<p style="margin:0 0 8px;font-size:12.5px;color:#78350f">
						<?php
						echo esc_html( sprintf(
							/* translators: %s: date and time of the backup */
							__( 'There is a configuration set aside before the last import (%s). If the imported file was not the right one, you can restore the previous one.', 'sabriel-ai' ),
							$sab_copia_pre_import['quando'] ?? ''
						) );
						?>
					</p>
					<button type="submit" class="button"><?php esc_html_e( '↩ Restore the previous configuration', 'sabriel-ai' ); ?></button>
				</form>
			<?php endif; ?>
			<?php Sabriel_Base::script_inline( Sabriel_Helpers::js_un_invio_solo( '.wrap form[method="post"]' ) ); /* (Giro 7a, double submit) */ ?>
			<?php Sabriel_Base::script_inline_da( function () { ?>
			var bottoneImport = document.getElementById('sab-conferma-import');
			if(bottoneImport){
				bottoneImport.addEventListener('click', function(ev){
					if(!confirm(<?php echo wp_json_encode( __( 'Are you sure? This overwrites your entire current configuration.', 'sabriel-ai' ) ); ?>)) ev.preventDefault();
				});
			}
			document.getElementById('sab-export-config').addEventListener('click', function(){
				var dati = <?php echo wp_json_encode( Sabriel_Base::get_all() ); ?>;
				var blob = new Blob([JSON.stringify(dati, null, 2)], {type:'application/json'});
				var url = URL.createObjectURL(blob);
				var a = document.createElement('a');
				a.href = url;
				a.download = 'sabriel-ai-config-<?php echo esc_js( wp_date( 'Y-m-d' ) ); ?>.json';
				document.body.appendChild(a);
				a.click();
				document.body.removeChild(a);
				URL.revokeObjectURL(url);
			});
			<?php } ); ?>
			<?php Sabriel_Base::script_inline_da( function () { ?>
			document.getElementById('sab-copia-diagnostica').addEventListener('click', function(){
				var testo = document.getElementById('sab-diagnostica-testo').value;
				var conferma = document.getElementById('sab-copia-conferma');
				function mostraConferma(){
					conferma.style.display = 'inline';
					setTimeout(function(){ conferma.style.display = 'none'; }, 2500);
				}
				if (navigator.clipboard && navigator.clipboard.writeText) {
					navigator.clipboard.writeText(testo).then(mostraConferma);
				} else {
					var ta = document.getElementById('sab-diagnostica-testo');
					ta.style.left = '0'; ta.select();
					document.execCommand('copy');
					ta.style.left = '-9999px';
					mostraConferma();
				}
			});
			<?php } ); ?>
		</div>
		<?php
	}

	private function badge( $ok, $testo ) {
		$colore = $ok ? '#1a7d3a' : '#b91c1c';
		$sfondo = $ok ? '#eff9f0' : '#fef2f2';
		$simbolo = $ok ? '✓' : '✗';
		return '<span style="display:inline-block;padding:3px 10px;border-radius:12px;font-weight:600;font-size:12.5px;color:' . $colore . ';background:' . $sfondo . '">' . $simbolo . ' ' . esc_html( $testo ) . '</span>';
	}
}
