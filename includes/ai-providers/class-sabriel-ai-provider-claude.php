<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sabriel_AI_Provider_Claude extends Sabriel_AI_Provider {

	const DEFAULT_MODEL = 'claude-haiku-5-5';

	/**
	 * Extra room for the internal reasoning of the models that always reason
	 * (Opus 5, Opus 5.5, Fable, Mythos). That reasoning uses the SAME cap as the
	 * answer: without this room, on a tight cap (the 300 tokens of the setup
	 * wizard, for example) the text came back cut short or empty. The cap is NOT
	 * a cost: only what the model actually uses is billed.
	 */
	const RISERVA_RAGIONAMENTO = 4000;

	/**
	 * Tetto massimo che le regole qui sotto possono raggiungere, riprova compresa.
	 * Resta molto sotto il massimo di ogni modello e sotto la soglia oltre cui
	 * Anthropic consiglia lo streaming.
	 */
	const TETTO_TOKEN = 20000;

	/**
	 * (audit November 2026, AD3) The Anthropic limit for an image, counted on the base64 text (5 MB): above it the
	 * API answers 400 «image exceeds 5 MB maximum». It is about 3.7 MB of file.
	 */
	const MAX_IMMAGINE_BASE64 = 5242880;

	public static function modello() {
		return self::modello_sicuro( Sabriel_Base::get( 'ai_model_claude', '' ), self::DEFAULT_MODEL );
	}

	public function generate( $system_text, $contents, $generation_config ) {
		/* (fix 10) opens the usage tally of this call: see conto_apri() in the abstract class */
		self::conto_apri( $generation_config );

		$sab_chiave = self::chiave_o_errore( 'sabriel_claude_api_key', 'Claude' );
		if ( isset( $sab_chiave['errore'] ) ) {
			return $sab_chiave['errore'];
		}
		$apikey = $sab_chiave['chiave'];

		$sab_turni = [];
		foreach ( ( is_array( $contents ) ? $contents : [] ) as $turno ) {
			if ( ! is_array( $turno ) ) {
				continue;
			}
			$sab_contenuto = self::togli_blocchi_vuoti( self::converti_parti( $turno['parts'] ?? [] ) );

			if ( empty( $sab_contenuto ) ) {
				continue;
			}
			$sab_turni[] = [
				'role'    => ( 'model' === ( $turno['role'] ?? '' ) ) ? 'assistant' : 'user',
				'content' => $sab_contenuto,
			];
		}

		while ( ! empty( $sab_turni ) && 'assistant' === $sab_turni[0]['role'] ) {
			array_shift( $sab_turni );
		}

		$messages = [];
		foreach ( $sab_turni as $t ) {
			$ultimo = count( $messages ) - 1;
			if ( $ultimo >= 0 && $messages[ $ultimo ]['role'] === $t['role'] ) {
				$messages[ $ultimo ]['content'] = array_merge( $messages[ $ultimo ]['content'], $t['content'] );
				continue;
			}
			$messages[] = $t;
		}

		if ( empty( $messages ) ) {
			return [
				'ok'          => false,
				'error'       => __( 'No customer message to send to the AI engine.', 'sabriel-ai' ),
				'http_status' => 400,
			];
		}

		/* (audit November 2026, AD3) An image over the Anthropic limit (5 MB counted on the base64 text, that is about
		   3.7 MB of file) always comes back as error 400: it stops here, without calling, with a clear sentence. The
		   widget already recompresses them over 3.5 MB (sabImmagineAdatta() in widget-body.js): only a request made by
		   hand or a browser that could not recompress it gets here. */
		if ( self::immagine_troppo_pesante( $messages ) ) {
			return [
				'ok'          => false,
				'error'       => __( 'The attached image is too heavy for Claude: the limit is about 3.7 MB. Try again with a lighter image.', 'sabriel-ai' ),
				'http_status' => 400,
			];
		}

		/*
		 * La richiesta di base e' quella di sempre. adatta_al_modello() la cambia SOLO
		 * per i modelli che non la accettano piu' (vedi regole_modello()): per Haiku 4.5,
		 * il modello predefinito fino a ottobre 2026, parte identica a prima, byte per byte.
		 */
		$sab_regole = self::regole_modello( self::modello() );
		$sab_base   = [
			'model'       => self::modello(),
			'system'      => $system_text,
			'messages'    => $messages,
			'temperature' => $generation_config['temperature'] ?? 0.72,
			'max_tokens'  => $generation_config['maxOutputTokens'] ?? 700,
		];
		$payload    = self::adatta_al_modello( $sab_base, $sab_regole );
		/* (fix 10, December 2026) The fixed part of the prompt in the cache: see con_la_cache(). Without CHIAVE_FISSA
		   (every caller except the chat route) the request stays identical to before. */
		$payload    = self::con_la_cache( $payload, self::conto_fissa() );

		$code = 0;
		$data = null;

		/*
		 * Di norma parte UNA chiamata sola, come prima. Se ne fa una seconda soltanto
		 * in due casi, ognuno al massimo una volta:
		 *   1) Anthropic rifiuta un parametro (un modello nuovo non ancora in
		 *      regole_modello(), oppure un modello che cambia regole): lo si toglie e
		 *      si riprova; se era il ragionamento, la correzione resta annotata;
		 *   2) un modello che ragiona ha speso nel ragionamento tutto il tetto e il
		 *      testo e' tornato vuoto: si riprova con piu' spazio.
		 * Il primo tentativo resta lungo come prima (vedi SECONDI_MASSIMI_TOTALI); i
		 * successivi partono solo se resta abbastanza tempo prima che il widget smetta
		 * di aspettare.
		 */
		$sab_scadenza  = microtime( true ) + self::SECONDI_MASSIMI_TOTALI;
		$sab_allargato = false;
		for ( $sab_tentativo = 1; $sab_tentativo <= 3; $sab_tentativo++ ) {
			$sab_rimasti = self::secondi_rimasti( $sab_scadenza );
			if ( $sab_rimasti < 5 ) {
				/* Every exit after a call to the provider goes through con_registro(): it
				   records the result for AI Engine and System status and returns it unchanged. */
				return self::con_registro( 'claude', self::errore_tempo_scaduto(), self::modello() );
			}
			/* (fix 10) chiama() sends the same request, counts the tokens and retries once when it is safe */
			$res = self::chiama( 'claude', self::modello(), 'https://api.anthropic.com/v1/messages', [
				'headers'   => [
					'Content-Type'      => 'application/json',
					'x-api-key'         => $apikey,
					'anthropic-version' => '2023-06-01',
				],
				'body'      => wp_json_encode( $payload ),
				'timeout'   => min( self::SECONDI_MASSIMI_TOTALI, $sab_rimasti ),
				'sslverify' => true,
			], $sab_scadenza );

			if ( is_wp_error( $res ) ) {
				return self::con_registro( 'claude', [ 'ok' => false, 'error' => $res->get_error_message(), 'http_status' => 502 ], self::modello(), 0, null, $res );
			}

			$code = wp_remote_retrieve_response_code( $res );
			$data = json_decode( wp_remote_retrieve_body( $res ), true );

			if ( 3 === $sab_tentativo ) {
				break;
			}
			if ( 400 === $code ) {
				$sab_corretto = self::togli_parametro_rifiutato( $payload, $data );
				if ( null === $sab_corretto ) {
					break;
				}
				$payload = $sab_corretto;
				continue;
			}
			if ( ! $sab_allargato && empty( $sab_regole['temperatura'] ) && $code >= 200 && $code < 300 && self::svuotata_dal_ragionamento( $data ) ) {
				$sab_allargato         = true;
				$payload['max_tokens'] = min( self::TETTO_TOKEN, (int) $payload['max_tokens'] + self::RISERVA_RAGIONAMENTO );
				continue;
			}
			break;
		}

		if ( 429 === $code || 529 === $code ) {
			return self::con_registro( 'claude', [ 'ok' => false, 'ai_overload' => true, 'error' => __( 'The AI service is very busy right now.', 'sabriel-ai' ), 'dettaglio' => self::errore_leggibile( 'Claude (Anthropic)', $code, $data, self::modello() ), 'http_status' => 429 ], self::modello(), $code, $data );
		}
		if ( $code < 200 || $code >= 300 ) {
			$msg = self::errore_leggibile( 'Claude (Anthropic)', $code, $data, self::modello() );
			return self::con_registro( 'claude', [ 'ok' => false, 'error' => $msg, 'http_status' => $code ], self::modello(), $code, $data );
		}

		/* (audit November 2026, AD8) 2xx code but without the shape of an Anthropic answer (the content list is
		   missing): see risposta_non_valida() in the abstract class. With the right shape and no text (stop_reason
		   «refusal») it stays an answer. */
		if ( ! is_array( $data ) || ! isset( $data['content'] ) || ! is_array( $data['content'] ) ) {
			return self::con_registro( 'claude', self::risposta_non_valida( 'Claude (Anthropic)' ), self::modello(), $code, $data );
		}

		$testo = '';
		/* ⚠ `is_array()` e non solo `?? []`: il ripiego copre il campo ASSENTE, non il
		   campo di TIPO SBAGLIATO. Se `content` arriva come testo o numero: un proxy
		   dell'hosting che risponde 200 con un JSON suo, o un cambio di forma della
		   risposta: il ciclo solleva un avviso PHP. Sui server con la stampa degli
		   errori accesa quell'avviso finisce DENTRO la risposta JSON della chat e il
		   widget non riesce piu' a leggerla: il visitatore vede la chat rotta.
		   Gemini e OpenAI questo controllo ce l'hanno gia': qui mancava. */
		$sab_blocchi = ( isset( $data['content'] ) && is_array( $data['content'] ) ) ? $data['content'] : [];
		foreach ( $sab_blocchi as $blocco ) {
			if ( is_array( $blocco ) && 'text' === ( $blocco['type'] ?? '' ) && isset( $blocco['text'] ) && is_scalar( $blocco['text'] ) ) {
				$testo .= (string) $blocco['text'];
			}
		}
		return self::con_registro( 'claude', [ 'ok' => true, 'data' => [ 'candidates' => [ [ 'content' => [ 'parts' => [ [ 'text' => $testo ] ] ] ] ] ], 'http_status' => $code ], self::modello(), $code, $data );
	}

	/**
	 * COME VA SCRITTA LA RICHIESTA PER QUESTO MODELLO.
	 *
	 * Da Claude 4.7 in poi Anthropic ha cambiato le regole, e il plugin non se ne
	 * era accorto (verificato sulla documentazione ufficiale, settembre 2026):
	 *  - la temperatura con un valore diverso dal predefinito da' errore 400 a OGNI
	 *    messaggio: Opus 4.7, Opus 4.8, Opus 5, Opus 5.5, Sonnet 5, Sonnet 5.5, Haiku 5.5,
	 *    Fable, Mythos.
	 *    Toglierla invece non da' mai errore, su nessun modello;
	 *  - Opus 5, Opus 5.5, Sonnet 5, Sonnet 5.5, Fable e Mythos ragionano da soli prima di
	 *    rispondere, e il ragionamento consuma lo stesso tetto della risposta. Su
	 *    Sonnet 5 si spegne con «disabled»; su Sonnet 5.5 «disabled» da' errore 400
	 *    e il ragionamento iniziale si spegne con «between_tools» (documentazione
	 *    ufficiale, verificata il 29/09/2026); su Opus 5.5, Fable e Mythos no.
	 *  - Haiku 5.5 (il predefinito da ottobre 2026) ragiona da solo come Sonnet 5.5, ma
	 *    accetta «disabled» fino all'effort high: il plugin non manda l'effort, quindi
	 *    vale il predefinito medium, e il ragionamento si spegne con «disabled» come su
	 *    Sonnet 5. «between_tools» invece lo accetta solo Sonnet 5.5 (documentazione
	 *    ufficiale, verificata il 14/10/2026).
	 * Haiku 4.5 e i modelli fino alla 4.6 seguono le regole vecchie: per loro la
	 * richiesta resta quella di sempre.
	 *
	 * Tutto quello che non e' riconosciuto qui (un modello nuovo, o uno scritto a
	 * mano in «Modello personalizzato») va nella strada piu' prudente: niente
	 * temperatura e ragionamento al minimo. Se Anthropic dovesse rifiutare anche
	 * questo, togli_parametro_rifiutato() lo toglie e riprova.
	 *
	 * @param string $modello Identificativo del modello.
	 * @return array temperatura (bool), pensiero ('' | 'spento' | 'tra_strumenti' | 'minimo'), margine (bool).
	 */
	private static function regole_modello( $modello ) {
		$sab_m = strtolower( (string) $modello );
		if ( preg_match( '/^claude-(?:haiku-4-5|sonnet-4-5|sonnet-4-6|opus-4-5|opus-4-6)(?:-|$)/', $sab_m ) ) {
			return [ 'temperatura' => true, 'pensiero' => '', 'margine' => false ];
		}
		if ( preg_match( '/^claude-haiku-5-5(?:-\d{8})?$/', $sab_m ) ) {
			return [ 'temperatura' => false, 'pensiero' => 'spento', 'margine' => true ];
		}
		if ( preg_match( '/^claude-sonnet-5-5(?:-\d{8})?$/', $sab_m ) ) {
			return [ 'temperatura' => false, 'pensiero' => 'tra_strumenti', 'margine' => true ];
		}
		/* Solo Sonnet 5 esatto (o con la data in coda): prima la regola prendeva anche
		   «claude-sonnet-5-5», che a «disabled» risponde con un errore 400. */
		if ( preg_match( '/^claude-sonnet-5(?:-\d{8})?$/', $sab_m ) ) {
			return [ 'temperatura' => false, 'pensiero' => 'spento', 'margine' => true ];
		}
		if ( preg_match( '/^claude-opus-4-[78](?:-|$)/', $sab_m ) ) {
			return [ 'temperatura' => false, 'pensiero' => '', 'margine' => true ];
		}
		return [ 'temperatura' => false, 'pensiero' => 'minimo', 'margine' => true ];
	}

	/**
	 * Applica a una richiesta le regole del suo modello.
	 *
	 * Con le regole vecchie (Haiku 4.5 e i modelli fino alla 4.6) la richiesta esce
	 * INTATTA e non si legge niente dal database.
	 * Con le regole nuove:
	 *  - la temperatura si toglie;
	 *  - il tetto si allarga di meta': il tokenizer nuovo conta circa il 30% di token
	 *    in piu' per lo stesso testo, e un tetto tarato sui modelli vecchi taglierebbe
	 *    una risposta che prima ci stava;
	 *  - su Sonnet 5 e Haiku 5.5 il ragionamento si spegne con «disabled», cosi'
	 *    rispondono subito e con tutto il tetto per il testo;
	 *  - su Sonnet 5.5 si spegne il ragionamento iniziale con «between_tools»: senza
	 *    strumenti la risposta e' solo testo, come Sonnet 5 con «disabled»;
	 *  - sui modelli che ragionano sempre si chiede il ragionamento minimo e si
	 *    aggiunge RISERVA_RAGIONAMENTO.
	 *
	 * @param array $payload Richiesta di base.
	 * @param array $regole  Esito di regole_modello().
	 * @return array
	 */
	private static function adatta_al_modello( $payload, $regole ) {
		if ( ! empty( $regole['temperatura'] ) ) {
			return $payload;
		}
		unset( $payload['temperature'] );
		if ( ! empty( $regole['margine'] ) ) {
			$payload['max_tokens'] = (int) ceil( (int) $payload['max_tokens'] * 1.5 );
		}
		if ( 'spento' === $regole['pensiero'] ) {
			$payload['thinking'] = [ 'type' => 'disabled' ];
		} elseif ( 'tra_strumenti' === $regole['pensiero'] ) {
			$payload['thinking'] = [ 'type' => 'between_tools' ];
		} elseif ( 'minimo' === $regole['pensiero'] ) {
			$payload['output_config'] = [ 'effort' => 'low' ];
			$payload['max_tokens']   += self::RISERVA_RAGIONAMENTO;
		}
		$payload['max_tokens'] = min( self::TETTO_TOKEN, $payload['max_tokens'] );

		/* Le correzioni gia' imparate su questo modello (vedi togli_parametro_rifiutato). */
		$sab_profilo = get_transient( self::chiave_profilo( $payload['model'] ) );
		if ( is_array( $sab_profilo ) && ! empty( $sab_profilo['senza_pensiero'] ) ) {
			unset( $payload['thinking'], $payload['output_config'] );
		}
		return $payload;
	}

	/**
	 * Nome della memoria breve dove si annota cosa questo modello ha rifiutato,
	 * cosi' la scoperta si fa una volta sola e non a ogni messaggio.
	 *
	 * @param string $modello Identificativo del modello.
	 * @return string
	 */
	private static function chiave_profilo( $modello ) {
		/* Same sabriel_ai_ prefix as every other option and transient of the plugin (it was
		   sab_cla_par_). Uninstall removes it with the _transient_sabriel_ prefixes and the
		   periodic cleanup finds it with _transient_timeout_sab. */
		return 'sabriel_ai_cla_par_' . md5( (string) $modello );
	}

	/** (fix 10) Below these bytes of fixed part the cache is not requested: it would be under the minimum of every model (512 tokens). */
	const CACHE_BYTE_MINIMI = 2000;

	/**
	 * (fix 10, December 2026) CLAUDE'S PROMPT CACHE.
	 * The chat prompt starts with a part that never changes (the bot instructions, about 40 KB) and goes on with
	 * the part of each message (date, customer memory, useful pages). Before, Anthropic read again and charged
	 * the fixed part in full on every message. Here `system` becomes two blocks: the first is the fixed part
	 * with cache_control «ephemeral» (5 minutes, renewed on every read), the second is the rest. The text is the
	 * same as before, byte for byte, only split in two. The first write costs 1.25 times the input, every later
	 * read a tenth or less: it pays off from the second message within 5 minutes.
	 * It is not added (and the request stays IDENTICAL to before) when the caller does not declare the fixed
	 * part, when it is too short, when the cut would fall in the middle of a character, or when this model has
	 * already refused it once (see togli_parametro_rifiutato()). Under the model's minimum Anthropic gives no
	 * error: it simply does not cache.
	 *
	 * @param array $payload Request ready to send.
	 * @param int   $fissa   Bytes of the fixed part, from the start of system.
	 * @return array
	 */
	private static function con_la_cache( $payload, $fissa ) {
		$sab_testo = ( isset( $payload['system'] ) && is_string( $payload['system'] ) ) ? $payload['system'] : '';
		$fissa     = (int) $fissa;
		$sab_lungo = strlen( $sab_testo );
		if ( $fissa < self::CACHE_BYTE_MINIMI || $fissa > $sab_lungo ) {
			return $payload;
		}
		if ( $fissa < $sab_lungo && 0x80 === ( ord( $sab_testo[ $fissa ] ) & 0xC0 ) ) {
			return $payload;
		}
		$sab_profilo = get_transient( self::chiave_profilo( $payload['model'] ?? '' ) );
		if ( is_array( $sab_profilo ) && ! empty( $sab_profilo['senza_cache'] ) ) {
			return $payload;
		}
		$sab_resto = (string) substr( $sab_testo, $fissa );
		if ( '' === trim( $sab_resto, " \t\n\r\0\x0B" ) ) {
			$payload['system'] = [
				[
					'type'          => 'text',
					'text'          => $sab_testo,
					'cache_control' => [ 'type' => 'ephemeral' ],
				],
			];
			return $payload;
		}
		$payload['system'] = [
			[
				'type'          => 'text',
				'text'          => (string) substr( $sab_testo, 0, $fissa ),
				'cache_control' => [ 'type' => 'ephemeral' ],
			],
			[
				'type' => 'text',
				'text' => $sab_resto,
			],
		];
		return $payload;
	}

	/** (fix 10) Puts `system` back as it was before the cache: one text, the same. */
	private static function senza_la_cache( $payload ) {
		if ( ! isset( $payload['system'] ) || ! is_array( $payload['system'] ) ) {
			return $payload;
		}
		$sab_testo = '';
		foreach ( $payload['system'] as $sab_blocco ) {
			if ( is_array( $sab_blocco ) && isset( $sab_blocco['text'] ) && is_string( $sab_blocco['text'] ) ) {
				$sab_testo .= $sab_blocco['text'];
			}
		}
		$payload['system'] = $sab_testo;
		return $payload;
	}

	/**
	 * Anthropic ha rifiutato la richiesta con un 400: se nel messaggio d'errore nomina
	 * un parametro che abbiamo mandato noi (temperatura, ragionamento o impegno), lo
	 * si toglie e si riprova. Il ragionamento rifiutato si annota anche per i messaggi
	 * successivi; la temperatura no, perche' ai modelli nuovi non parte mai e quelli
	 * vecchi non leggono nessuna annotazione (vedi adatta_al_modello). Qualunque altro 400
	 * (chiave, credito, richiesta malformata) resta com'e' e arriva a errore_leggibile().
	 *
	 * @param array $payload Richiesta appena rifiutata.
	 * @param mixed $data    Corpo della risposta, gia' decodificato.
	 * @return array|null Richiesta corretta, oppure null se non c'e' niente da togliere.
	 */
	private static function togli_parametro_rifiutato( $payload, $data ) {
		$sab_msg = ( is_array( $data ) && isset( $data['error']['message'] ) && is_scalar( $data['error']['message'] ) )
			? strtolower( (string) $data['error']['message'] )
			: '';
		if ( '' === $sab_msg ) {
			return null;
		}
		/* (fix 10, December 2026) The cache was refused (a model that does not know it, or that wants `system` as
		   plain text): it is removed, retried once and remembered for this model. Checked first: the message names
		   cache_control or the system field. */
		if ( isset( $payload['system'] ) && is_array( $payload['system'] ) && ( false !== strpos( $sab_msg, 'cache' ) || 1 === preg_match( '/\bsystem\b/', $sab_msg ) ) ) {
			$payload                    = self::senza_la_cache( $payload );
			$sab_profilo                = get_transient( self::chiave_profilo( $payload['model'] ?? '' ) );
			$sab_profilo                = is_array( $sab_profilo ) ? $sab_profilo : [];
			$sab_profilo['senza_cache'] = true;
			set_transient( self::chiave_profilo( $payload['model'] ?? '' ), $sab_profilo, 604800 ); /* 7 days, like senza_pensiero */
			return $payload;
		}
		if ( isset( $payload['temperature'] ) && false !== strpos( $sab_msg, 'temperature' ) ) {
			unset( $payload['temperature'] );
			return $payload;
		}
		$sab_pensiero = isset( $payload['thinking'] ) || isset( $payload['output_config'] );
		if ( $sab_pensiero && ( false !== strpos( $sab_msg, 'thinking' ) || false !== strpos( $sab_msg, 'effort' ) || false !== strpos( $sab_msg, 'output_config' ) ) ) {
			unset( $payload['thinking'], $payload['output_config'] );
			$sab_profilo                   = get_transient( self::chiave_profilo( $payload['model'] ?? '' ) );
			$sab_profilo                   = is_array( $sab_profilo ) ? $sab_profilo : [];
			$sab_profilo['senza_pensiero'] = true;
			set_transient( self::chiave_profilo( $payload['model'] ?? '' ), $sab_profilo, WEEK_IN_SECONDS );
			return $payload;
		}
		return null;
	}

	/**
	 * Vero se Anthropic ha risposto bene ma SENZA testo perche' il tetto e' finito:
	 * con i modelli che ragionano il ragionamento e' invisibile ma consuma dallo
	 * stesso tetto, e se lo esaurisce il bot resterebbe muto.
	 *
	 * @param mixed $data Corpo della risposta, gia' decodificato.
	 * @return bool
	 */
	private static function svuotata_dal_ragionamento( $data ) {
		if ( ! is_array( $data ) || 'max_tokens' !== ( $data['stop_reason'] ?? '' ) ) {
			return false;
		}
		foreach ( ( isset( $data['content'] ) && is_array( $data['content'] ) ) ? $data['content'] : [] as $sab_blocco ) {
			if ( is_array( $sab_blocco ) && 'text' === ( $sab_blocco['type'] ?? '' ) && isset( $sab_blocco['text'] ) && is_scalar( $sab_blocco['text'] ) && '' !== trim( (string) $sab_blocco['text'] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * (audit November 2026, AD3) Is there an image heavier than what Anthropic accepts (MAX_IMMAGINE_BASE64)?
	 *
	 * @param array $messages The messages ready for Anthropic.
	 * @return bool
	 */
	private static function immagine_troppo_pesante( $messages ) {
		foreach ( $messages as $sab_m ) {
			foreach ( ( is_array( $sab_m ) && isset( $sab_m['content'] ) && is_array( $sab_m['content'] ) ) ? $sab_m['content'] : [] as $sab_b ) {
				if ( is_array( $sab_b ) && 'image' === ( $sab_b['type'] ?? '' ) && isset( $sab_b['source']['data'] ) && is_string( $sab_b['source']['data'] ) && strlen( $sab_b['source']['data'] ) > self::MAX_IMMAGINE_BASE64 ) {
					return true;
				}
			}
		}
		return false;
	}

	private static function converti_parti( $parti ) {
		$out = [];
		foreach ( ( is_array( $parti ) ? $parti : [] ) as $p ) {
			if ( isset( $p['text'] ) ) {
				$out[] = [ 'type' => 'text', 'text' => $p['text'] ];
			} elseif ( isset( $p['inlineData']['mimeType'], $p['inlineData']['data'] ) ) {
				$mime = $p['inlineData']['mimeType'];
				if ( 0 === strpos( $mime, 'image/' ) ) {
					$out[] = [ 'type' => 'image', 'source' => [ 'type' => 'base64', 'media_type' => $mime, 'data' => $p['inlineData']['data'] ] ];
				} elseif ( 'application/pdf' === $mime ) {
					$out[] = [ 'type' => 'document', 'source' => [ 'type' => 'base64', 'media_type' => $mime, 'data' => $p['inlineData']['data'] ] ];
				} else {
					$out[] = [ 'type' => 'text', 'text' => __( '[The customer attached a file that this AI engine cannot read directly: kindly ask them to describe its contents]', 'sabriel-ai' ) ];
				}
			} elseif ( isset( $p['inlineData'] ) ) {
				$out[] = [ 'type' => 'text', 'text' => __( '[The customer attached a file that this AI engine cannot read directly: kindly ask them to describe its contents]', 'sabriel-ai' ) ];
			}
		}

		return $out;
	}
}
