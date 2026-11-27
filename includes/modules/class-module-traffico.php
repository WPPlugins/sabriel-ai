<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sabriel_Module_Traffico extends Sabriel_Module {

	const PREFISSO_OPZIONE     = 'sabriel_traffico_';
	const GIORNI_CONSERVAZIONE = 90;
	const MAX_PAGINE_TRACCIATE = 300;

	const MAX_VISITATORI_GIORNO = 2000;

	const MAX_LUNGHEZZA_VISITATORE = 32;

	const MAX_EVENTI_ORA_IP = 1000;

	/* Prefisso del freno di questa rotta, dichiarato qui perche' il pulsante di
	   sblocco lo possa togliere insieme agli altri. */
	const PREFISSO_FRENO = 'sabriel_ai_traf_rl_';

	const MAX_BLOCCHI_ORA_IP = 20;

	public function get_id() {
		return 'traffico';
	}

	public function register_hooks() {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
		add_action( Sabriel_Module_Core::CLEANUP_HOOK, [ $this, 'pulisci_vecchi' ] );
		/* (fix 4, November 2026) For the WP Consent API this plugin respects consent: the visit counts start only with the
		   «statistics» consent (see gestore_consenso()). Without this, the WP Consent API flags it in Site Health. */
		add_filter( 'wp_consent_api_registered_' . SABRIEL_AI_BASENAME, '__return_true' );
	}

	/**
	 * (fix 4, November 2026) THE SITE'S COOKIE BANNER, IF THERE IS ONE. The visit counts (rest_log()) use a browser
	 * fingerprint made from device data: in Europe that is a statistic that needs consent. With the WP Consent API (used
	 * by almost every cookie banner) or with Complianz, the widget sends the counts only after the «statistics» consent,
	 * also when the visitor gives it on the same page. Without any banner it stays as before: the counts are switched
	 * off in Settings («Collect visit statistics»). Developers can use the sabriel_ai_gestore_consenso filter
	 * ('wpconsent', 'complianz' or '' for none).
	 *
	 * @return string 'wpconsent', 'complianz' or ''.
	 */
	public static function gestore_consenso() {
		$sab_quale = '';
		if ( function_exists( 'wp_has_consent' ) ) {
			$sab_quale = 'wpconsent';
		} elseif ( defined( 'cmplz_version' ) || class_exists( 'COMPLIANZ' ) ) {
			$sab_quale = 'complianz';
		}
		$sab_quale = (string) apply_filters( 'sabriel_ai_gestore_consenso', $sab_quale );
		return in_array( $sab_quale, [ 'wpconsent', 'complianz' ], true ) ? $sab_quale : '';
	}

	/**
	 * (fix 4) Second check, on the server: did the visitor say no to statistics? Without consent the widget sends
	 * nothing, but a page left in a cache with the old widget must not count whoever refused. With the WP Consent API its
	 * wp_has_consent() decides, and it also knows the countries where prior consent is not needed; with Complianz alone
	 * only the «no» written in its cookie counts, because in those countries the cookie may not be there.
	 *
	 * @return bool
	 */
	public static function statistiche_negate() {
		$sab_quale = self::gestore_consenso();
		if ( 'wpconsent' === $sab_quale && function_exists( 'wp_has_consent' ) ) {
			return ! wp_has_consent( 'statistics' );
		}
		if ( 'complianz' === $sab_quale ) {
			$sab_cookie = isset( $_COOKIE['cmplz_statistics'] ) ? sanitize_key( wp_unslash( $_COOKIE['cmplz_statistics'] ) ) : '';
			return 'deny' === $sab_cookie;
		}
		return false;
	}

	public function register_routes() {
		register_rest_route( 'sabriel/v1', '/traffico/log', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'rest_log' ],
			'permission_callback' => '__return_true',
		] );
	}

	/**
	 * ⚠ IL FRENO PER IP E' STATO TOLTO, ED E' UNA CONSEGUENZA DEL FIX QUI SOTTO.
	 * Serviva a non far riscrivere troppe volte una riga da decine di KB. Adesso
	 * che si scrive un numero solo, quel freno non protegge piu' niente e in
	 * cambio FALSA il conteggio: sotto attacco l'Analitica si fermava a
	 * MAX_BLOCCHI_ORA_IP e mostrava «20» quando i blocchi erano cinquanta o
	 * cinquemila, cioe' mentiva proprio nel giorno in cui quel numero serve.
	 * MISURATO: 50 blocchi -> ne contava 20. Ora ne conta 50.
	 * ⚠ La costante MAX_BLOCCHI_ORA_IP resta dichiarata ma non e' piu' usata:
	 * NON rimuoverla senza controllare, potrebbe servire a un aggiornamento che
	 * arriva da una versione vecchia.
	 */
	/**
	 * The day (Y-m-d) in the SITE's time zone, $giorni_fa days ago.
	 * Traffic used to be counted in UTC days (gmdate): for a site far from London the
	 * day of the statistics started at the wrong hour. The widget mixes the day into the
	 * visitor code and must use the SAME day (see sabOggiSito() in widget-body.js), or
	 * the same person would count twice.
	 * CALENDAR arithmetic, not wp_date( strtotime( '-N days' ) ): subtracting 24 hours
	 * across a daylight saving change skips or repeats a day.
	 *
	 * @param int $giorni_fa How many days back (0 = today).
	 * @return string
	 */
	private static function giorno_del_sito( $giorni_fa = 0 ) {
		$oggi = new DateTimeImmutable( 'today', wp_timezone() );
		return $giorni_fa ? $oggi->modify( '-' . (int) $giorni_fa . ' days' )->format( 'Y-m-d' ) : $oggi->format( 'Y-m-d' );
	}

	public static function registra_blocco_sicurezza( $motivo = '' ) {
		/*
		 * ⚠ IL CONTEGGIO STA IN UNA RIGA A PARTE, ED E' IL PUNTO DI TUTTO.
		 * Prima viveva dentro la riga del giorno, insieme all'elenco dei visitatori
		 * e delle pagine: ai tetti di questo file quella riga arriva a decine di KB e
		 * veniva RILETTA E RISCRITTA PER INTERO a ogni singolo blocco. Ma questa
		 * funzione la chiamano proprio le difese, cioe' i punti che qualcuno colpisce
		 * a raffica: rifiutare costava al sito piu' che accettare.
		 * Qui si scrive un numero solo: ~50 byte invece di decine di KB.
		 */
		$chiave = self::chiave_blocchi( self::giorno_del_sito() );
		update_option( $chiave, (int) get_option( $chiave, 0 ) + 1, false );
	}

	/**
	 * Nome della riga che conta i blocchi di sicurezza di un giorno.
	 *
	 * ⚠ LA DATA VA PRIMA DEL SUFFISSO, E NON E' ESTETICA: pulisci_vecchi()
	 * confronta i nomi come TESTO per capire quali giorni sono scaduti. Con il
	 * suffisso in mezzo (sabriel_traffico_blocchi_2026-01-01) quel confronto non
	 * funzionerebbe piu' e queste righe non verrebbero cancellate MAI, contro i
	 * giorni di conservazione promessi.
	 */
	private static function chiave_blocchi( $data ) {
		return self::PREFISSO_OPZIONE . $data . '_blocchi';
	}

	public function rest_log( WP_REST_Request $req ) {
		if ( ! Sabriel_Module_Settings::get( 'statistiche_attive' ) ) {
			return new WP_REST_Response( [ 'ok' => false ], 200 );
		}
		/* (fix 4, November 2026) whoever said no to statistics in the cookie banner is not counted: see statistiche_negate() */
		if ( self::statistiche_negate() ) {
			return new WP_REST_Response( [ 'ok' => false ], 200 );
		}
		$body      = json_decode( (string) $req->get_body(), true ) ?? [];
		$tipo      = ( 'chat' === ( $body['tipo'] ?? '' ) ) ? 'chat' : 'pagina';

		$visitante = mb_substr( sanitize_text_field( $body['v'] ?? '' ), 0, self::MAX_LUNGHEZZA_VISITATORE );
		if ( '' === $visitante ) {
			return new WP_REST_Response( [ 'ok' => false ], 200 );
		}

		$sab_chiave_freno = self::PREFISSO_FRENO . md5( Sabriel_Helpers::ip_del_freno() ); /* IPv6 counts as its /64 network */
		/*
		 * A FIXED ONE-HOUR WINDOW, starting at the first event and never stretched.
		 * Every visit used to rewrite the counter with a full hour of expiry, so the hour
		 * started again at every page: the cap was not "1000 per hour" but "1000 without
		 * ever an hour's pause". An office or a school behind one address, 100 pages an
		 * hour for 10 hours, stopped being counted for a whole hour from page 1000 on.
		 * The brake now holds the count and the start of the window, and every write
		 * expires at the END of that window. set_transient() without an expiry is not
		 * used to keep the old one: with an external object cache "no expiry" means forever.
		 * An old value (just the number, from earlier versions) is kept as the count and
		 * its window starts now.
		 */
		$sab_adesso = time();
		$sab_freno  = get_transient( $sab_chiave_freno );
		$sab_eventi = 0;
		$sab_inizio = $sab_adesso;
		if ( is_array( $sab_freno ) && isset( $sab_freno[0], $sab_freno[1] )
			&& (int) $sab_freno[1] > $sab_adesso - HOUR_IN_SECONDS
			&& (int) $sab_freno[1] <= $sab_adesso + MINUTE_IN_SECONDS ) {
			$sab_eventi = (int) $sab_freno[0];
			$sab_inizio = (int) $sab_freno[1];
		} elseif ( is_numeric( $sab_freno ) ) {
			$sab_eventi = (int) $sab_freno;
		}
		if ( $sab_eventi >= self::MAX_EVENTI_ORA_IP ) {
			return new WP_REST_Response( [ 'ok' => false ], 200 );
		}
		$sab_resta = max( 1, $sab_inizio + HOUR_IN_SECONDS - $sab_adesso );
		set_transient( $sab_chiave_freno, [ $sab_eventi + 1, $sab_inizio ], $sab_resta );
		/* ⚠ Annotato come tutti gli altri freni, se no il pulsante «Sblocca i limiti»
		   non lo trova e su una cache esterna resta impossibile da togliere.
		   ⚠ MA SOLO QUANDO IL FRENO SCATTA, non a ogni visitatore. Questa rotta la
		   chiama OGNI pagina vista da OGNI visitatore, e ogni chiave nuova riscrive
		   per intero l'indice dei freni (fino a 5000 voci): MISURATO, con 3000
		   visitatori nell'ora l'indice pesa 190 KB e ogni visitatore nuovo costava una
		   scrittura da 190 KB nel database. Sotto il tetto questa chiave non blocca
		   nessuno, quindi non c'e' niente da sbloccare: basta annotarla quando
		   arriva al tetto, e «Sblocca i limiti» la trova lo stesso. */
		/* It stays in the index until the end of the window, i.e. while the brake really blocks. */
		if ( $sab_eventi + 1 >= self::MAX_EVENTI_ORA_IP ) {
			/* (fix 4) true: this limit stays a transient even with the plugin's memory (see freno_ricorda_chiave()) */
			Sabriel_Helpers::freno_ricorda_chiave( $sab_chiave_freno, $sab_resta, true );
		}

		$chiave_oggi = self::PREFISSO_OPZIONE . self::giorno_del_sito();
		$dati        = get_option( $chiave_oggi, [ 'visite' => 0, 'pagine' => [], 'visitatori' => [], 'chat_aperte' => 0 ] );
		if ( ! is_array( $dati ) ) {
			$dati = [ 'visite' => 0, 'pagine' => [], 'visitatori' => [], 'chat_aperte' => 0 ];
		}

		if ( 'chat' === $tipo ) {
			$dati['chat_aperte'] = (int) ( $dati['chat_aperte'] ?? 0 ) + 1;
		} else {
			$percorso = self::percorso_leggibile( $body['percorso'] ?? '' );
			if ( '' === $percorso ) {
				return new WP_REST_Response( [ 'ok' => false ], 200 );
			}
			$percorso       = mb_substr( $percorso, 0, 200 );
			if ( '' === $percorso ) {

				return new WP_REST_Response( [ 'ok' => false ], 200 );
			}
			$dati['visite'] = (int) ( $dati['visite'] ?? 0 ) + 1;
			/* ⚠ `is_array()` e non solo `?? []`: il ripiego copre lo scomparto ASSENTE,
			   non quello di TIPO SBAGLIATO. In PHP 8 `count()` e `in_array()` su una
			   stringa sono un ERRORE FATALE, e questa e' una rotta PUBBLICA: la riga del
			   giorno rovinata da una migrazione o da un'esportazione a meta' spegnerebbe
			   il conteggio delle visite con un 500, senza dire perche'. Il controllo sul
			   contenitore c'era gia' (riga 98): mancava sugli scomparti. */
			if ( ! isset( $dati['pagine'] ) || ! is_array( $dati['pagine'] ) ) {
				$dati['pagine'] = [];
			}
			if ( count( $dati['pagine'] ) < self::MAX_PAGINE_TRACCIATE || isset( $dati['pagine'][ $percorso ] ) ) {
				$dati['pagine'][ $percorso ] = (int) ( $dati['pagine'][ $percorso ] ?? 0 ) + 1;
			}
		}
		if ( ! isset( $dati['visitatori'] ) || ! is_array( $dati['visitatori'] ) ) {
			$dati['visitatori'] = [];
		}
		if ( ! in_array( $visitante, $dati['visitatori'], true ) ) {

			if ( count( $dati['visitatori'] ) < self::MAX_VISITATORI_GIORNO ) {
				$dati['visitatori'][] = $visitante;
			}
		}
		update_option( $chiave_oggi, $dati, false );
		return new WP_REST_Response( [ 'ok' => true ], 200 );
	}

	/**
	 * The page path as it really is, ready to be counted and shown.
	 *
	 * DECODE FIRST, THEN SANITIZE. The widget sends location.pathname, where every letter
	 * outside basic Latin arrives as %XX codes: «/контакты/» arrives as «/%D0%BA%D0%BE...».
	 * sanitize_text_field() removes exactly those %XX sequences, so on a Russian or Greek
	 * site «/контакты/» and «/επικοινωνία/» both became «//», «/blog/статья-1/» became
	 * «/blog/-1/», and "Most visited pages" merged different pages into meaningless rows.
	 * Decoded, the path stays the real one and sanitize_text_field() works on plain text:
	 * it strips tags, line breaks and double spaces as always. The length cap is still the
	 * one from before (200 characters, in rest_log()).
	 * The part after «?» is cut BEFORE decoding, so a «?» written as %3F inside the path
	 * does not cut it. If the decoded text is not valid UTF-8 (addresses in another
	 * encoding) the previous behaviour is kept, and control characters that decoding can
	 * bring in (%00 and the like) are removed. Whoever prints it still passes it through
	 * esc_html() or esc_attr() (Dashboard).
	 *
	 * @param mixed $grezzo The path sent by the widget.
	 * @return string
	 */
	private static function percorso_leggibile( $grezzo ) {
		if ( ! is_scalar( $grezzo ) ) {
			return '';
		}
		$grezzo    = (string) strtok( (string) $grezzo, '?' );
		$leggibile = rawurldecode( $grezzo );
		if ( '' !== $leggibile && '' === wp_check_invalid_utf8( $leggibile ) ) {
			$leggibile = $grezzo;
		}
		$leggibile = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $leggibile );
		return sanitize_text_field( $leggibile );
	}

	public static function statistiche( $giorni = 30 ) {
		static $gia_calcolate = [];
		$giorni = (int) $giorni;
		if ( isset( $gia_calcolate[ $giorni ] ) ) {
			return $gia_calcolate[ $giorni ];
		}
		$visite_totali    = 0;
		$chat_aperte_tot  = 0;
		$blocchi_tot      = 0;
		$visitatori_unici = [];
		$pagine_tally     = [];
		$per_giorno       = [];
		$unici_parziale   = false;
		for ( $i = $giorni - 1; $i >= 0; $i-- ) {
			$data_chiave = self::giorno_del_sito( $i );
			$dati        = get_option( self::PREFISSO_OPZIONE . $data_chiave, null );
			/* La riga a parte dei blocchi si somma SEMPRE, anche per i giorni in cui
			   non c'e' stata nessuna visita: un attacco puo' benissimo essere l'unica
			   cosa successa quel giorno. */
			$blocchi_tot += (int) get_option( self::chiave_blocchi( $data_chiave ), 0 );
			$visite_oggi = 0;
			if ( is_array( $dati ) ) {
				$visite_oggi      = (int) ( $dati['visite'] ?? 0 );
				$visite_totali   += $visite_oggi;
				$chat_aperte_tot += (int) ( $dati['chat_aperte'] ?? 0 );
				/* ⚠ SI SOMMANO DUE POSTI: la riga nuova e il vecchio campo dentro la riga
				   del giorno. Senza il secondo, chi aggiorna il plugin vedrebbe azzerarsi
				   di colpo i numeri dei giorni gia' passati. */
				$blocchi_tot     += (int) ( $dati['blocchi_sicurezza'] ?? 0 );
				$visitatori_giorno = (array) ( $dati['visitatori'] ?? [] );
				if ( count( $visitatori_giorno ) >= self::MAX_VISITATORI_GIORNO ) {
					$unici_parziale = true;
				}
				foreach ( $visitatori_giorno as $v ) {
					$visitatori_unici[ $v ] = true;
				}
				foreach ( (array) ( $dati['pagine'] ?? [] ) as $pagina => $conteggio ) {
					$pagine_tally[ $pagina ] = ( $pagine_tally[ $pagina ] ?? 0 ) + (int) $conteggio;
				}
			}
			$per_giorno[] = [ 'data' => $data_chiave, 'visite' => $visite_oggi ];
		}
		arsort( $pagine_tally );
		$gia_calcolate[ $giorni ] = [
			'visite_totali'     => $visite_totali,
			'chat_aperte'       => $chat_aperte_tot,
			'blocchi_sicurezza' => $blocchi_tot,
			'visitatori_unici'  => count( $visitatori_unici ),
			'visitatori_parziale' => $unici_parziale,
			'pagine_top'        => array_slice( $pagine_tally, 0, 8, true ),
			'per_giorno'        => $per_giorno,
			'ha_dati'           => $visite_totali > 0 || $chat_aperte_tot > 0,
		];
		return $gia_calcolate[ $giorni ];
	}

	public function pulisci_vecchi() {
		global $wpdb;
		$soglia = self::PREFISSO_OPZIONE . self::giorno_del_sito( self::GIORNI_CONSERVAZIONE );
		/*
		 * This runs EVERY DAY (Sabriel_Module_Core schedules it "daily"), not every week:
		 * with the weekly run a day stayed in the database for up to about 97 days, against
		 * the 90 promised on the Dashboard and in the Documentation. It does not run on
		 * every visit: the visits route is called by every page view.
		 */

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- options are selected by name prefix, which no WordPress function can do; the query is prepared and the values are then removed with delete_option(). No caching: this is a periodic cleanup pass, not a read path.
		$nomi = $wpdb->get_col( $wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name < %s LIMIT 500",
			$wpdb->esc_like( self::PREFISSO_OPZIONE ) . '%',
			$soglia
		) );
		foreach ( $nomi as $nome ) {
			delete_option( $nome );
		}
	}
}
