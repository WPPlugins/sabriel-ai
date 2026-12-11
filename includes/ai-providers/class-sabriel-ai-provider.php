<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class Sabriel_AI_Provider {

	const CHIAVE_JSON = 'sabriel_ai_json';

	public static function legge_pdf() {
		return true;
	}

	/**
	 * How many seconds the wait for the AI engine may last IN TOTAL, retries included.
	 *
	 * ⚠ The widget gives up after 25 seconds (widget-body.js). Past that moment the
	 * visitor has already read the error: everything the server keeps doing is seen by
	 * nobody, yet it holds a PHP process busy and the call to the engine is billed all
	 * the same on the owner's key.
	 * Without this cap a single message could hold the server for up to 44 seconds with
	 * Gemini (2 attempts of 22) and up to 88 with OpenAI (4 of 22): beyond the execution
	 * limit of almost every shared host, which kills the process halfway through. The
	 * connection then closes with no answer and the browser shows ERR_CONNECTION_CLOSED,
	 * which looks like a network fault and is not.
	 *
	 * ⚠ The value matches the timeout of ONE attempt, and that is not a coincidence: the
	 * first attempt stays exactly as long as it was before, so no answer that arrives
	 * today is lost. Only the retries that would start when nobody is waiting any more
	 * are dropped.
	 */
	const SECONDI_MASSIMI_TOTALI = 22;

	/**
	 * Seconds still spendable before the deadline.
	 *
	 * ⚠ Rounded UP, not down. Between working out the deadline and the call actually
	 * leaving, thousandths of a second go by: rounding down turned that fraction into a
	 * whole second less, and the first attempt started with 21 seconds instead of 22.
	 * This way it stays exactly as long as before the cap, which is the condition for
	 * not losing any answer that arrives today. The possible overrun is under a second.
	 */
	protected static function secondi_rimasti( $scadenza ) {
		return (int) ceil( $scadenza - microtime( true ) );
	}

	/**
	 * The answer to give when the time is up.
	 *
	 * Reuses the busy-service message instead of inventing a new one: for whoever is
	 * looking at the chat the result is identical (the engine did not answer in time),
	 * the sentence already exists in all 9 languages, and `ai_overload` makes the widget
	 * write the busy-service sentence.
	 * (fix 10, December 2026) This comment used to say that the widget puts the message back
	 * in a queue to retry: it does NOT. The widget removes the message from the history and
	 * the customer writes it again; it never sends a second request by itself. The only
	 * automatic retry is made by the server, in chiama(), and only when the provider refused
	 * without charging. After a timeout there is never a retry: the call may have been paid.
	 */
	protected static function errore_tempo_scaduto() {
		return [
			'ok'          => false,
			'ai_overload' => true,
			'error'       => __( 'The AI service is very busy right now.', 'sabriel-ai' ),
			'http_status' => 429,
		];
	}

	/**
	 * (fix 10, December 2026) Two keys of $generation_config that are ONLY for the plugin and never reach the
	 * provider, like CHIAVE_JSON:
	 *  - CHIAVE_FONTE: who is calling the engine (one of Sabriel_Consumi::FONTI), for the usage figures. It travels
	 *    inside the call itself, so it cannot stay attached to the next one;
	 *  - CHIAVE_FISSA: how many bytes, from the start of $system_text, are the part of the prompt that never
	 *    changes (only the chat route passes it). It is used for Claude's prompt cache.
	 * OpenAI and Claude read only `temperature` and `maxOutputTokens` from $generation_config; Gemini removes
	 * them in config_generazione(). Whoever adds an engine must remove them there too.
	 */
	const CHIAVE_FONTE = 'sabriel_ai_fonte';
	const CHIAVE_FISSA = 'sabriel_ai_fissa';

	/**
	 * (fix 10) THE AUTOMATIC RETRY: only one per call, on the server (see chiama()).
	 * RIPROVA_ATTESA_BASE: seconds to wait when the provider suggests none. RIPROVA_ATTESA_MASSIMA: the longest
	 * suggested wait that is honoured; above it, no retry. RIPROVA_SECONDI_MINIMI: how many seconds must be left
	 * for the retry after the wait, inside SECONDI_MASSIMI_TOTALI: with less time the retry may time out, and a
	 * call that times out may be charged anyway.
	 */
	const RIPROVA_ATTESA_BASE    = 1.0;
	const RIPROVA_ATTESA_MASSIMA = 3.0;
	const RIPROVA_SECONDI_MINIMI = 15;

	/** (fix 10) The tally of the call in progress (source, tokens, cost, retries): opened by conto_apri(), closed by con_registro(). */
	private static $conto = null;

	/** (fix 10) See ultima_non_pagata(). */
	private static $ultima_non_pagata = false;

	/**
	 * (fix 10) To be called as the FIRST line of generate() of every engine: opens the tally of the call and reads
	 * the two plugin keys. A tally left open by an earlier call (it cannot happen: every exit after a call to the
	 * provider goes through con_registro()) is dropped, so nothing stays attached to the next call.
	 *
	 * @param mixed $generation_config What generate() received.
	 * @return void
	 */
	protected static function conto_apri( $generation_config ) {
		$sab_cfg   = is_array( $generation_config ) ? $generation_config : [];
		$sab_fonte = ( isset( $sab_cfg[ self::CHIAVE_FONTE ] ) && is_string( $sab_cfg[ self::CHIAVE_FONTE ] ) ) ? $sab_cfg[ self::CHIAVE_FONTE ] : 'altro';
		$sab_fissa = ( isset( $sab_cfg[ self::CHIAVE_FISSA ] ) && is_int( $sab_cfg[ self::CHIAVE_FISSA ] ) ) ? max( 0, $sab_cfg[ self::CHIAVE_FISSA ] ) : 0;
		self::$conto = [
			'fonte'        => $sab_fonte,
			'fissa'        => $sab_fissa,
			'chiamate'     => 0,
			'in'           => 0,
			'letti'        => 0,
			'scritti'      => 0,
			'out'          => 0,
			'pensiero'     => 0,
			'spesa'        => 0,
			'senza_prezzo' => false,
			'riprove'      => 0,
		];
		self::$ultima_non_pagata = true;
	}

	/** (fix 10) The bytes of the fixed part of the prompt declared by the caller (CHIAVE_FISSA), 0 when not given. */
	protected static function conto_fissa() {
		return is_array( self::$conto ) ? (int) self::$conto['fissa'] : 0;
	}

	/**
	 * (fix 10) Did the last generate() of this request end WITHOUT the provider possibly charging anything? True
	 * only when it is certain: no call was sent (missing key, empty conversation), or only refusals by the provider
	 * with its own error (4xx and 5xx codes, except 408 and 504) and connections that never started. A 2xx answer
	 * (even empty, invalid or stopped by the filters), a timeout or a connection dropped half way make it false:
	 * they may have been charged. The chat route uses it to give back to the visitor the message the engine did
	 * not serve. Before any generate() it is false.
	 *
	 * @return bool
	 */
	public static function ultima_non_pagata() {
		return self::$ultima_non_pagata;
	}

	/**
	 * (fix 10) Sends the request to the provider in place of wp_remote_post(): same request, same response.
	 * It also counts the tokens of the response (conto_risposta()) and, ONCE per generate(), retries by itself
	 * after a short wait when the provider refused WITHOUT charging and an immediate retry makes sense. Before,
	 * 429, 503 and 529 were never retried: the customer read «service busy» and had to write again.
	 * WHEN IT RETRIES (official documentation of the three providers, 11 December 2026; see attesa_di_riprova()):
	 *  - 429 for too many requests per minute, only when the provider itself says how long to wait (Retry-After,
	 *    retry-after-ms, Google's RetryInfo) and the wait is at most RIPROVA_ATTESA_MASSIMA seconds;
	 *  - 500, 502, 503 and 529 with the provider's own error in the body (not a proxy page);
	 *  - a connection that never started (cURL 5, 6, 7: name not resolved, connection refused).
	 * WHEN IT NEVER RETRIES: credit finished or spend cap, daily quota, free plan, key, permission, model, filters,
	 * any 2xx answer, timeout, connection dropped half way (these last ones may have been charged), the header
	 * x-should-retry: false, and when fewer than RIPROVA_SECONDI_MINIMI seconds would be left after the wait.
	 * The widget never sends extra requests.
	 *
	 * @param string $motore   gemini, openai or claude.
	 * @param string $modello  Model used (for the price).
	 * @param string $url      Provider address.
	 * @param array  $args     Arguments of wp_remote_post().
	 * @param float  $scadenza The moment (microtime) after which generate() stops waiting.
	 * @return array|WP_Error The response of the last attempt.
	 */
	protected static function chiama( $motore, $modello, $url, $args, $scadenza ) {
		$res        = wp_remote_post( $url, $args );
		$sab_attesa = self::conto_risposta( $motore, $modello, $res );
		if ( null === $sab_attesa || ! is_array( self::$conto ) || self::$conto['riprove'] > 0 ) {
			return $res;
		}
		if ( ( (float) $scadenza - microtime( true ) - $sab_attesa ) < self::RIPROVA_SECONDI_MINIMI ) {
			return $res;
		}
		usleep( (int) round( $sab_attesa * 1000000 ) );
		self::$conto['riprove']++;
		if ( is_array( $args ) && isset( $args['timeout'] ) ) {
			$args['timeout'] = min( (int) $args['timeout'], self::secondi_rimasti( $scadenza ) );
		}
		$res = wp_remote_post( $url, $args );
		self::conto_risposta( $motore, $modello, $res );
		return $res;
	}

	/**
	 * (fix 10) Adds ONE response of the provider to the tally (an error too, a retry too) and says whether an
	 * immediate retry is allowed: the seconds to wait, or null.
	 *
	 * @param string         $motore  gemini, openai or claude.
	 * @param string         $modello Model used.
	 * @param array|WP_Error $res     Result of wp_remote_post().
	 * @return float|null
	 */
	private static function conto_risposta( $motore, $modello, $res ) {
		if ( ! is_array( self::$conto ) ) {
			self::conto_apri( null );
		}
		self::$conto['chiamate']++;
		if ( is_wp_error( $res ) ) {
			$sab_curl = preg_match( '/\bcURL error (\d{1,4})\b/i', (string) $res->get_error_message(), $sab_m ) ? (int) $sab_m[1] : 0;
			if ( in_array( $sab_curl, [ 5, 6, 7 ], true ) ) {
				return self::RIPROVA_ATTESA_BASE;
			}
			self::$ultima_non_pagata = false;
			return null;
		}
		$sab_code   = (int) wp_remote_retrieve_response_code( $res );
		$sab_data   = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$sab_errore = ( is_array( $sab_data ) && isset( $sab_data['error'] ) && is_array( $sab_data['error'] ) ) ? $sab_data['error'] : null;
		$sab_token  = 0;
		if ( class_exists( 'Sabriel_Consumi' ) ) {
			$sab_tok   = Sabriel_Consumi::leggi_token( $motore, $sab_data );
			$sab_token = $sab_tok['prompt'] + $sab_tok['out'];
			if ( $sab_token > 0 ) {
				self::$conto['in']       += $sab_tok['in'];
				self::$conto['letti']    += $sab_tok['letti'];
				self::$conto['scritti']  += $sab_tok['scritti'];
				self::$conto['out']      += $sab_tok['out'];
				self::$conto['pensiero'] += $sab_tok['pensiero'];
				$sab_spesa                = Sabriel_Consumi::spesa_nano( $motore, $modello, $sab_tok );
				if ( null === $sab_spesa ) {
					self::$conto['senza_prezzo'] = true;
				} else {
					self::$conto['spesa'] += $sab_spesa;
				}
			}
		}
		/* A CERTAIN REFUSAL, that is not charged: an error code, the provider's own error in the body (a proxy page does
		   not say whether the request reached the provider), no tokens counted, and not a timeout (408, 504,
		   Anthropic's timeout_error). Anything else may have been charged: see ultima_non_pagata(). */
		$sab_tipo_err = ( null !== $sab_errore && isset( $sab_errore['type'] ) && is_scalar( $sab_errore['type'] ) ) ? (string) $sab_errore['type'] : '';
		$sab_rifiuto  = $sab_code >= 400 && null !== $sab_errore && 0 === $sab_token && 408 !== $sab_code && 504 !== $sab_code && 'timeout_error' !== $sab_tipo_err;
		if ( ! $sab_rifiuto ) {
			self::$ultima_non_pagata = false;
			return null;
		}
		return self::attesa_di_riprova( $motore, $sab_code, $sab_errore, $res );
	}

	/**
	 * (fix 10) How many seconds to wait before the single retry after a certain refusal, or null for no retry.
	 * The rules are in chiama(). How the cases are recognised (official pages, 11 December 2026):
	 *  - credit, key, permission, model, free plan: tipo_errore(), on the structured fields;
	 *  - OpenAI 429: retried only with error.code «rate_limit_exceeded» or «slow_down» (the other 429s are credit,
	 *    spend caps or quotas: waiting does not help);
	 *  - Google 429: never when it is the daily quota (quota_del_giorno());
	 *  - Anthropic: the spend-cap 429 has no Retry-After and tipo_errore() reports it as credit; with the header
	 *    «x-should-retry: false» there is no retry.
	 *
	 * @param string $motore gemini, openai or claude.
	 * @param int    $code   HTTP code.
	 * @param array  $errore The error field of the response.
	 * @param array  $res    The response of wp_remote_post().
	 * @return float|null
	 */
	private static function attesa_di_riprova( $motore, $code, $errore, $res ) {
		if ( ! in_array( $code, [ 429, 500, 502, 503, 529 ], true ) ) {
			return null;
		}
		/* (review) A header sent more than once comes as a list: the last one is read. Before, a list ended up in (string)
		   and PHP raised a notice on the public chat route. */
		$sab_xsr = wp_remote_retrieve_header( $res, 'x-should-retry' );
		if ( is_array( $sab_xsr ) ) {
			$sab_xsr = (string) end( $sab_xsr );
		}
		if ( is_string( $sab_xsr ) && 'false' === strtolower( trim( $sab_xsr, " \t\n\r\0\x0B" ) ) ) {
			return null;
		}
		$sab_tipo  = self::tipo_errore( $code, $errore );
		$sab_detta = self::attesa_suggerita( $errore, $res );
		if ( 429 === $code ) {
			if ( 'limite' !== $sab_tipo || null === $sab_detta || $sab_detta > self::RIPROVA_ATTESA_MASSIMA ) {
				return null;
			}
			$sab_codice = ( isset( $errore['code'] ) && is_scalar( $errore['code'] ) ) ? strtolower( (string) $errore['code'] ) : '';
			if ( 'openai' === $motore && ! in_array( $sab_codice, [ 'rate_limit_exceeded', 'slow_down' ], true ) ) {
				return null;
			}
			if ( 'gemini' === $motore && self::quota_del_giorno( $errore ) ) {
				return null;
			}
			return max( 0.5, $sab_detta + 0.25 );
		}
		if ( 'sovraccarico' !== $sab_tipo && 'altro' !== $sab_tipo ) {
			return null;
		}
		if ( null === $sab_detta ) {
			return self::RIPROVA_ATTESA_BASE;
		}
		if ( $sab_detta > self::RIPROVA_ATTESA_MASSIMA ) {
			return null;
		}
		return max( self::RIPROVA_ATTESA_BASE, $sab_detta );
	}

	/**
	 * (fix 10) The wait suggested by the provider, in seconds: headers retry-after-ms and Retry-After (OpenAI,
	 * Anthropic) and RetryInfo.retryDelay in the error details (Google, «13s»). With more than one the longest
	 * wins; a value that cannot be read (a date, for example) counts as «too long». Null when none is suggested.
	 *
	 * @param array $errore The error field of the response.
	 * @param array $res    The response of wp_remote_post().
	 * @return float|null
	 */
	private static function attesa_suggerita( $errore, $res ) {
		$sab_attese = [];
		$sab_ms     = wp_remote_retrieve_header( $res, 'retry-after-ms' );
		$sab_ms     = is_string( $sab_ms ) ? trim( $sab_ms, " \t\n\r\0\x0B" ) : '';
		if ( '' !== $sab_ms ) {
			$sab_attese[] = is_numeric( $sab_ms ) ? max( 0, (float) $sab_ms / 1000 ) : INF;
		}
		$sab_sec = wp_remote_retrieve_header( $res, 'retry-after' );
		$sab_sec = is_string( $sab_sec ) ? trim( $sab_sec, " \t\n\r\0\x0B" ) : '';
		if ( '' !== $sab_sec ) {
			$sab_attese[] = is_numeric( $sab_sec ) ? max( 0, (float) $sab_sec ) : INF;
		}
		$sab_dettagli = ( is_array( $errore ) && isset( $errore['details'] ) && is_array( $errore['details'] ) ) ? $errore['details'] : [];
		foreach ( $sab_dettagli as $sab_d ) {
			if ( is_array( $sab_d ) && isset( $sab_d['retryDelay'] ) && is_string( $sab_d['retryDelay'] ) ) {
				$sab_attese[] = preg_match( '/^\s*(\d+(?:\.\d+)?)s\s*$/', $sab_d['retryDelay'], $sab_m ) ? (float) $sab_m[1] : INF;
			}
		}
		return $sab_attese ? max( $sab_attese ) : null;
	}

	/**
	 * (fix 10) Is Google's 429 about the DAILY quota (it does not pass in a few seconds)? Read from the code
	 * «quota_exceeded» and from the quota name in the details (for example GenerateRequestsPerDayPerProjectPerModel).
	 *
	 * @param array $errore The error field of the response.
	 * @return bool
	 */
	private static function quota_del_giorno( $errore ) {
		$sab_testi = [];
		foreach ( [ 'code', 'status', 'message' ] as $sab_campo ) {
			if ( isset( $errore[ $sab_campo ] ) && is_scalar( $errore[ $sab_campo ] ) ) {
				$sab_testi[] = (string) $errore[ $sab_campo ];
			}
		}
		$sab_dettagli = ( isset( $errore['details'] ) && is_array( $errore['details'] ) ) ? $errore['details'] : [];
		foreach ( $sab_dettagli as $sab_d ) {
			$sab_violazioni = ( is_array( $sab_d ) && isset( $sab_d['violations'] ) && is_array( $sab_d['violations'] ) ) ? $sab_d['violations'] : [];
			foreach ( $sab_violazioni as $sab_v ) {
				foreach ( [ 'quotaId', 'quotaMetric' ] as $sab_campo ) {
					if ( is_array( $sab_v ) && isset( $sab_v[ $sab_campo ] ) && is_scalar( $sab_v[ $sab_campo ] ) ) {
						$sab_testi[] = (string) $sab_v[ $sab_campo ];
					}
				}
			}
		}
		return (bool) preg_match( '/quota_exceeded|per[ _-]?day|daily/i', implode( ' ', $sab_testi ) );
	}

	/**
	 * (fix 10) Closes the tally of the call and writes it ONCE in the usage figures (Sabriel_Consumi::registra()),
	 * with the final outcome. Called by con_registro(). The key test and the key lent by the Setup wizard are
	 * counted too: they are real calls, paid by the owner.
	 */
	private static function conto_chiudi( $motore, $esito, $modello, $code, $data, $rete ) {
		$sab_c       = self::$conto;
		self::$conto = null;
		if ( ! is_array( $sab_c ) || $sab_c['chiamate'] < 1 || ! class_exists( 'Sabriel_Consumi' ) || ! is_array( $esito ) ) {
			return;
		}
		$sab_tipo = self::tipo_per_consumi( $motore, $esito, $code, $data, $rete );
		Sabriel_Consumi::registra(
			[
				'fonte'             => $sab_c['fonte'],
				'motore'            => $motore,
				'modello'           => $modello,
				'risposta'          => '' === $sab_tipo,
				'errore'            => $sab_tipo,
				'chiamate'          => $sab_c['chiamate'],
				'tok_in'            => $sab_c['in'],
				'tok_cache_letti'   => $sab_c['letti'],
				'tok_cache_scritti' => $sab_c['scritti'],
				'tok_out'           => $sab_c['out'],
				'tok_pensiero'      => $sab_c['pensiero'],
				'spesa_nano'        => $sab_c['spesa'],
				'senza_prezzo'      => $sab_c['senza_prezzo'],
				'riprove'           => $sab_c['riprove'],
				'riprove_ok'        => '' === $sab_tipo ? $sab_c['riprove'] : 0,
			]
		);
	}

	/**
	 * (fix 10) The outcome of a call for the usage figures: '' when some text arrived, otherwise one of
	 * Sabriel_Consumi::TIPI_ERRORE. Like tipo_errore(), plus: «vuota» (a good answer with no text and not stopped
	 * by the filters), «non_valida», «tempo» also for 408 and 504, and the other 5xx counted as «sovraccarico».
	 */
	private static function tipo_per_consumi( $motore, $esito, $code, $data, $rete ) {
		if ( ! empty( $esito['ok'] ) ) {
			if ( '' !== trim( self::extract_text( isset( $esito['data'] ) ? $esito['data'] : null ), " \t\n\r\0\x0B" ) ) {
				return '';
			}
			return self::fermata_dai_filtri( $motore, $data ) ? 'filtri' : 'vuota';
		}
		if ( is_wp_error( $rete ) ) {
			return preg_match( '/\bcURL error 28\b/i', (string) $rete->get_error_message() ) ? 'tempo' : 'rete';
		}
		if ( ! empty( $esito['risposta_non_valida'] ) ) {
			return 'non_valida';
		}
		if ( $code > 0 ) {
			if ( 408 === $code || 504 === $code ) {
				return 'tempo';
			}
			$sab_tipo = self::tipo_errore( $code, ( is_array( $data ) && isset( $data['error'] ) && is_array( $data['error'] ) ) ? $data['error'] : [] );
			return ( 'altro' === $sab_tipo && $code >= 500 ) ? 'sovraccarico' : $sab_tipo;
		}
		return 'tempo';
	}

	abstract public function generate( $system_text, $contents, $generation_config );

	public static function extract_text( $gemini_shaped_data ) {
		$parti = $gemini_shaped_data['candidates'][0]['content']['parts'] ?? null;
		if ( ! is_array( $parti ) ) {
			return '';
		}

		$testo = '';
		foreach ( $parti as $parte ) {
			if ( isset( $parte['text'] ) && is_scalar( $parte['text'] ) ) {
				$testo .= (string) $parte['text'];
			}
		}

		return $testo;
	}

	protected static function modello_sicuro( $valore, $riserva ) {
		$valore = trim( (string) $valore );
		if ( '' === $valore || ! preg_match( '/^[A-Za-z0-9._-]+$/', $valore ) ) {
			return $riserva;
		}
		return $valore;
	}

	protected static function togli_blocchi_vuoti( $blocchi ) {
		$puliti = [];
		foreach ( (array) $blocchi as $b ) {
			if ( ! is_array( $b ) ) {
				continue;
			}
			if ( isset( $b['type'] ) && 'text' === $b['type'] ) {
				if ( ! is_scalar( $b['text'] ?? null ) || '' === trim( (string) $b['text'] ) ) {
					continue;
				}
				$b['text'] = (string) $b['text'];
			}
			$puliti[] = $b;
		}
		return $puliti;
	}

	/**
	 * Turns a provider's own error into a message the site owner can read
	 * in their own language.
	 *
	 * Each engine reports the reason in a structured field, not in prose:
	 * OpenAI in error.code and error.type, Anthropic in error.type, Google in
	 * error.status. Matching those is stable; matching the English sentence is
	 * not, since providers reword it whenever they like. Anything unrecognised
	 * falls back to the provider's own wording, so nothing is ever swallowed.
	 *
	 * The kind of error is decided by tipo_errore() and the sentence by
	 * frase_errore(): the same two functions used by the record of the last
	 * engine error (AI Engine page and System status), so the key test and the
	 * record can never say two different things. The fallback to the provider's
	 * own wording lives ONLY here: that wording can contain pieces of the key or
	 * of the request, and it never goes into the record.
	 *
	 * @param string $nome_motore engine name shown to the user, e.g. OpenAI.
	 * @param int    $code        HTTP response code.
	 * @param mixed  $data        decoded response body.
	 * @param string $modello     model identifier that was requested.
	 * @return string
	 */
	public static function errore_leggibile( $nome_motore, $code, $data, $modello = '' ) {
		$code   = (int) $code;
		$errore = ( is_array( $data ) && isset( $data['error'] ) && is_array( $data['error'] ) ) ? $data['error'] : [];
		$tipo   = self::tipo_errore( $code, $errore );
		if ( 'altro' !== $tipo ) {
			return self::frase_errore( $tipo, $nome_motore, $modello );
		}

		// Nothing recognised: the provider's own wording is more useful than a
		// code, saying at least where it comes from.
		$grezzo = ( isset( $errore['message'] ) && is_scalar( $errore['message'] ) ) ? trim( (string) $errore['message'] ) : '';
		if ( '' !== $grezzo ) {
			return sprintf(
				/* translators: 1: name of the AI engine; 2: the error message returned by that engine, in English */
				__( '%1$s reports: %2$s', 'sabriel-ai' ),
				$nome_motore,
				$grezzo
			);
		}

		return sprintf(
			/* translators: 1: name of the AI engine; 2: HTTP response code */
			__( 'Error %1$s, code %2$d', 'sabriel-ai' ),
			$nome_motore,
			$code
		);
	}

	/**
	 * The kind of error, read from the STRUCTURED fields of the response (see
	 * errore_leggibile()): chiave, modello, credito, permesso, gratuito, limite,
	 * sovraccarico, or altro when it is not recognised.
	 * The order of the checks is the one it always had, and it matters: a 401 is
	 * «chiave» whatever the fields say, running out of credit wins over OpenAI's
	 * 429, a Google limit of zero is «gratuito» and not «limite». Do not reorder.
	 *
	 * @param int   $code   HTTP response code.
	 * @param array $errore The error field of the engine's response.
	 * @return string
	 */
	private static function tipo_errore( $code, $errore ) {
		$code   = (int) $code;
		$errore = is_array( $errore ) ? $errore : [];
		/* The sentence is only searched for «credit balance»: without trim the result is the same. */
		$grezzo = ( isset( $errore['message'] ) && is_scalar( $errore['message'] ) ) ? (string) $errore['message'] : '';

		$segnali = '';
		foreach ( [ 'code', 'type', 'status', 'reason' ] as $sab_campo ) {
			if ( isset( $errore[ $sab_campo ] ) && is_scalar( $errore[ $sab_campo ] ) ) {
				$segnali .= ' ' . strtolower( (string) $errore[ $sab_campo ] );
			}
		}
		/* Google puts the precise reason inside details (API_KEY_INVALID for a wrong
		   key, for example, with code 400): without reading it, the raw English
		   sentence came out instead of «key refused». */
		$sab_dettagli = ( isset( $errore['details'] ) && is_array( $errore['details'] ) ) ? $errore['details'] : [];
		foreach ( $sab_dettagli as $sab_d ) {
			if ( is_array( $sab_d ) && isset( $sab_d['reason'] ) && is_scalar( $sab_d['reason'] ) ) {
				$segnali .= ' ' . strtolower( (string) $sab_d['reason'] );
			}
		}

		/* (fix 10, December 2026) Anthropic puts the reason of the spend cap in details.error_code
		   (enforced_spend_limit_reached), with code 429 and type rate_limit_error: without reading it, it looked
		   like a request limit that passes by itself. */
		if ( isset( $sab_dettagli['error_code'] ) && is_scalar( $sab_dettagli['error_code'] ) ) {
			$segnali .= ' ' . strtolower( (string) $sab_dettagli['error_code'] );
		}

		$ha = function ( $ago ) use ( $segnali ) {
			return false !== strpos( $segnali, $ago );
		};

		// Wrong, revoked or expired key.
		if ( 401 === $code || $ha( 'invalid_api_key' ) || $ha( 'api_key_invalid' ) || $ha( 'authentication_error' ) || $ha( 'unauthenticated' ) ) {
			return 'chiave';
		}

		// Model that does not exist, or that the account cannot use.
		if ( 404 === $code || $ha( 'model_not_found' ) || $ha( 'not_found' ) ) {
			return 'modello';
		}

		/* Out of credit. Anthropic writes it only in the text («Your credit balance is
		   too low»), with type invalid_request_error. */
		/* (fix 10, December 2026) Also code 402 (Anthropic's billing_error, Google's payment_required), the spend
		   caps (spend_limit: OpenAI and Anthropic), OpenAI's organization usage limit (usage_limit) and the cap the
		   owner chose on Anthropic, which arrives as a 400 with the sentence «You have reached your specified API
		   usage limits»: none of them passes by waiting, and they must never be retried. */
		if ( 402 === $code || $ha( 'insufficient_quota' ) || $ha( 'billing' ) || $ha( 'credit' ) || $ha( 'spend_limit' ) || $ha( 'usage_limit' ) || $ha( 'payment_required' ) || false !== stripos( $grezzo, 'credit balance' ) || false !== stripos( $grezzo, 'API usage limits' ) ) {
			return 'credito';
		}

		// Valid key that is not allowed to use this API.
		if ( 403 === $code || $ha( 'permission_denied' ) || $ha( 'permission' ) ) {
			return 'permesso';
		}

		/* Plan limits and overload. A limit of zero (Google) means the model is not
		   in the free plan. */
		if ( 429 === $code || $ha( 'rate_limit' ) || $ha( 'resource_exhausted' ) ) {
			return self::limite_gratuito_zero( $errore ) ? 'gratuito' : 'limite';
		}
		if ( 503 === $code || 529 === $code || $ha( 'overloaded' ) || $ha( 'unavailable' ) ) {
			return 'sovraccarico';
		}

		return 'altro';
	}

	/**
	 * The sentence for the site owner for a kind of error recognised by
	 * tipo_errore(), in the panel's language. Empty string for the other kinds.
	 *
	 * @param string $tipo        Kind of error.
	 * @param string $nome_motore Engine name shown to the user, e.g. OpenAI.
	 * @param string $modello     Model identifier, '' when it is not known.
	 * @return string
	 */
	private static function frase_errore( $tipo, $nome_motore, $modello = '' ) {
		if ( 'chiave' === $tipo ) {
			return sprintf(
				/* translators: %s: name of the AI engine, e.g. OpenAI */
				__( 'The %s key was refused: it is wrong, it has been revoked, or it has expired. Create a new one on the provider\'s site and paste it in again.', 'sabriel-ai' ),
				$nome_motore
			);
		}

		if ( 'modello' === $tipo ) {
			if ( '' !== $modello ) {
				return sprintf(
					/* translators: 1: model identifier that was requested; 2: name of the AI engine */
					__( 'The model "%1$s" does not exist on %2$s, or your account has no access to it. Pick another one from the model list.', 'sabriel-ai' ),
					$modello,
					$nome_motore
				);
			}
			return sprintf(
				/* translators: %s: name of the AI engine, e.g. OpenAI */
				__( 'The chosen model does not exist on %s, or your account has no access to it. Pick another one from the model list.', 'sabriel-ai' ),
				$nome_motore
			);
		}

		if ( 'credito' === $tipo ) {
			return sprintf(
				/* translators: %s: name of the AI engine, e.g. OpenAI */
				__( 'The %s account has run out of credit, or the spending limit set in the account has been reached. Top up the balance, add a payment method or raise the spending limit in your provider account, then try again.', 'sabriel-ai' ),
				$nome_motore
			);
		}

		if ( 'permesso' === $tipo ) {
			return sprintf(
				/* translators: %s: name of the AI engine, e.g. Google Gemini */
				__( '%s refused the request: the key is valid but not allowed to use this service. Check the restrictions on the key in your provider account.', 'sabriel-ai' ),
				$nome_motore
			);
		}

		if ( 'gratuito' === $tipo ) {
			return sprintf(
				/* translators: 1: model id; 2: AI engine name */
				__( 'The model «%1$s» is not included in the free plan of %2$s: choose another one from the list or turn on billing in your provider account.', 'sabriel-ai' ),
				'' !== $modello ? $modello : '?',
				$nome_motore
			);
		}

		if ( 'limite' === $tipo ) {
			return sprintf(
				/* translators: %s: AI engine name */
				__( 'You have reached the request limit of your %s account (per minute or per day). Wait a few minutes and try again; if it happens often, raise the limit or turn on billing in your provider account.', 'sabriel-ai' ),
				$nome_motore
			);
		}

		if ( 'sovraccarico' === $tipo ) {
			return sprintf(
				/* translators: %s: AI engine name */
				__( 'The %s service is overloaded right now: try again in a few minutes.', 'sabriel-ai' ),
				$nome_motore
			);
		}

		return '';
	}

	/**
	 * Google dice «limite a zero» quando il modello non fa parte del piano gratuito:
	 * nei dettagli strutturati (QuotaFailure, quotaValue 0) o nella frase («limit: 0»).
	 *
	 * @param array $errore Il campo error della risposta del motore.
	 * @return bool
	 */
	private static function limite_gratuito_zero( $errore ) {
		$sab_dettagli = ( isset( $errore['details'] ) && is_array( $errore['details'] ) ) ? $errore['details'] : [];
		foreach ( $sab_dettagli as $sab_d ) {
			$sab_violazioni = ( is_array( $sab_d ) && isset( $sab_d['violations'] ) && is_array( $sab_d['violations'] ) ) ? $sab_d['violations'] : [];
			foreach ( $sab_violazioni as $sab_v ) {
				if ( is_array( $sab_v ) && isset( $sab_v['quotaValue'] ) && is_scalar( $sab_v['quotaValue'] ) && '0' === (string) $sab_v['quotaValue'] ) {
					return true;
				}
			}
		}
		$sab_frase = ( isset( $errore['message'] ) && is_scalar( $errore['message'] ) ) ? (string) $errore['message'] : '';
		return (bool) preg_match( '/limit:\s*0\b/i', $sab_frase );
	}

	/*
	 * =====================================================================
	 * LAST ENGINE ERROR (AI Engine page and System status)
	 * =====================================================================
	 * When the engine does not answer, the visitor only reads a generic message,
	 * and the site owner had no way to know WHY: nothing saved it, and «Test this
	 * key» only tells you if the error is still there when you press it. Here the
	 * last error is recorded: when, which engine, which kind of error.
	 *
	 * SECURITY FIRST. Only numbers and words from closed lists go into the record:
	 * engine (MOTORI), kind of error (TIPI_ERRORE), HTTP code, cURL error number,
	 * times, and the model only when it is one from the plugin's list. NEVER the
	 * provider's wording: OpenAI puts the last characters of the key in it
	 * («Incorrect API key provided: sk-...abcd») and a provider can echo parts of
	 * the request, that is the visitors' messages. Never the text of a network
	 * error. Never a model typed by hand: some people paste the key into that box
	 * by mistake. So a key, or a piece of it, cannot get into the record by
	 * construction, not thanks to a filter that might miss something.
	 * When it is read back (ultimo_errore()) every field is checked again with the
	 * same rules. Separate option, not loaded on every page, not part of the
	 * configuration export; uninstalling removes it (uninstall.php).
	 *
	 * It changes NOTHING in what the engines do: same requests, same retries, same
	 * result for whoever calls them. con_registro() records and returns the result
	 * identical, byte for byte.
	 */

	/** Name of the option holding the record. */
	const OPZIONE_ULTIMO_ERRORE = 'sabriel_ai_ultimo_errore_motore';

	/** The engines that can end up in the record. */
	const MOTORI = [ 'gemini', 'openai', 'claude' ];

	/**
	 * Every kind of error: the only list of words that can end up in the record.
	 * (audit November 2026, AD8) «filtri»: the provider answered but stopped the answer with its safety filters (see
	 * fermata_dai_filtri()). It is not one of TIPI_ERRORE_FERMI: it usually concerns a single message and the key works.
	 */
	const TIPI_ERRORE = [ 'chiave', 'modello', 'credito', 'permesso', 'gratuito', 'limite', 'sovraccarico', 'altro', 'tempo', 'rete', 'filtri' ];

	/** The ones that do not clear up by themselves: with the selected engine they light the System status red dot. */
	const TIPI_ERRORE_FERMI = [ 'chiave', 'credito', 'permesso', 'modello', 'gratuito' ];

	/**
	 * During an outage the record is written at most once in this time, not at
	 * every visitor message, even when the error changes. The only exception is
	 * closing it: after «Test this key» the box must update right away.
	 */
	const SECONDI_FRA_SCRITTURE = 60;

	/** For how many days the AI Engine box still shows a solved error. */
	const GIORNI_RISOLTO_VISIBILE = 7;

	/** True while «Test this key» runs: its call is not recorded. */
	private static $prova_chiave = false;

	/** (fix 4, November 2026) True while the Setup wizard uses a key just typed and not saved: see segna_chiave_prestata(). */
	private static $chiave_prestata = false;

	/**
	 * To call around the «Test this key» call (true before, false after): its result
	 * is already shown next to the button. A successful test still closes the open
	 * error, when it concerns that engine or the engine selected now.
	 *
	 * @param bool $attiva True while the test runs.
	 * @return void
	 */
	public static function segna_prova_chiave( $attiva ) {
		self::$prova_chiave = (bool) $attiva;
	}

	/**
	 * (fix 4, November 2026) To call around the Setup wizard call («Read my site with AI») made with the key just typed
	 * and not saved yet (true before, false after). That call says nothing about the key the bot answers with: nothing
	 * is recorded, not even the success. Before, when the saved key had an open error, a successful reading with the new
	 * key closed it and the red dot of AI Engine went off while the bot still did not answer.
	 *
	 * @param bool $attiva True while the call runs.
	 * @return void
	 */
	public static function segna_chiave_prestata( $attiva ) {
		self::$chiave_prestata = (bool) $attiva;
	}

	/**
	 * Returns $esito UNCHANGED, after recording it.
	 * The three engines call it at every point where generate() ends after trying
	 * to talk to the provider. A missing or unreadable key and Claude's empty
	 * conversation do not go through it: nothing was sent there, and the panel
	 * already shows those cases by itself.
	 * The good answer passes $code and $data too (audit November 2026, AD8): they are
	 * needed to recognise one that arrived with no text, see annota_esito().
	 *
	 * @param string        $motore  gemini, openai or claude.
	 * @param mixed         $esito   What generate() is about to return.
	 * @param string        $modello Model used for the call.
	 * @param int           $code    REAL HTTP code of the last response, 0 if there is none.
	 * @param mixed         $data    Body of the last response, already decoded.
	 * @param WP_Error|null $rete    The network error, when no response arrived.
	 * @return mixed $esito, unchanged.
	 */
	protected static function con_registro( $motore, $esito, $modello, $code = 0, $data = null, $rete = null ) {
		/* (fix 10, December 2026) The usage figures of the call, written once: see conto_chiudi(). Guarded: a fault
		   in the usage figures must not change the outcome nor stop the record of the last error below. */
		try {
			self::conto_chiudi( (string) $motore, $esito, (string) $modello, (int) $code, $data, $rete );
		} catch ( Throwable $sab_e ) {
			self::$conto = null;
		}
		self::annota_esito( (string) $motore, $esito, (string) $modello, (int) $code, $data, $rete );
		return $esito;
	}

	/**
	 * The work of con_registro().
	 *
	 * @param string        $motore  gemini, openai or claude.
	 * @param mixed         $esito   Result of generate().
	 * @param string        $modello Model used.
	 * @param int           $code    Real HTTP code, 0 if there is none.
	 * @param mixed         $data    Body of the response, already decoded.
	 * @param WP_Error|null $rete    Network error.
	 * @return void
	 */
	private static function annota_esito( $motore, $esito, $modello, $code, $data, $rete ) {
		/* (fix 4) the key lent by the Setup wizard is not the bot's key: see segna_chiave_prestata() */
		if ( self::$chiave_prestata || ! in_array( $motore, self::MOTORI, true ) || ! is_array( $esito ) ) {
			return;
		}
		$ora      = time();
		$registro = self::ultimo_errore();
		$aperto   = ( null !== $registro && 0 === $registro['risolto'] );
		$filtri   = false;

		if ( ! empty( $esito['ok'] ) && '' === trim( self::extract_text( isset( $esito['data'] ) ? $esito['data'] : null ) ) ) {
			/* (audit November 2026, AD8) A GOOD ANSWER ONLY WHEN THERE IS TEXT. An answer with no text does not say the
			   engine works: the customer only reads a request to rephrase. Before, this closed the open error («the bot
			   answered again») and the System status red dot went off. Now it closes nothing: when the provider's filters
			   stopped it, it is recorded as an error of kind «filtri», below, with the usual rules (brake, nothing during
			   the key test); otherwise nothing is written. The result stays identical. */
			if ( ! self::fermata_dai_filtri( $motore, $data ) ) {
				return;
			}
			$filtri = true;
		} elseif ( ! empty( $esito['ok'] ) ) {
			/* The engine answered: the open error is closed right away, with no brake.
			   A key test closes it only when it concerns the engine of the error or the
			   one selected now: a successful test of a third engine says nothing about the bot. */
			if ( ! $aperto ) {
				return;
			}
			if ( self::$prova_chiave && $motore !== $registro['motore'] && $motore !== self::motore_scelto() ) {
				return;
			}
			$registro['risolto'] = $ora;
			update_option( self::OPZIONE_ULTIMO_ERRORE, $registro, false );
			return;
		}

		/* The result of the test is already shown next to the button. */
		if ( self::$prova_chiave ) {
			return;
		}
		/* Brake: during an outage, at most one write a minute. If the server clock went
		   back (negative elapsed time) it writes: no long blocks. */
		$trascorsi = ( null !== $registro ) ? $ora - max( $registro['quando'], $registro['risolto'] ) : self::SECONDI_FRA_SCRITTURE;
		if ( $trascorsi >= 0 && $trascorsi < self::SECONDI_FRA_SCRITTURE ) {
			return;
		}

		$curl = 0;
		if ( is_wp_error( $rete ) ) {
			/* Of the network error ONLY the cURL number is kept (28 = timed out). */
			if ( preg_match( '/\bcURL error (\d{1,4})\b/i', (string) $rete->get_error_message(), $sab_m ) ) {
				$curl = (int) $sab_m[1];
			}
			$tipo = ( 28 === $curl ) ? 'tempo' : 'rete';
			$code = 0;
		} elseif ( $code > 0 ) {
			$tipo = self::tipo_errore( $code, ( is_array( $data ) && isset( $data['error'] ) && is_array( $data['error'] ) ) ? $data['error'] : [] );
		} else {
			/* No response and no network error: time ran out before a retry. */
			$tipo = 'tempo';
		}
		if ( $filtri ) {
			/* (audit November 2026, AD8) The answer arrived (2xx code) but the provider's filters stopped it. */
			$tipo = 'filtri';
		}

		$nuovo = [
			'v'       => 1,
			'motore'  => $motore,
			'modello' => self::modello_da_registrare( $motore, $modello ),
			'tipo'    => $tipo,
			'codice'  => max( 0, min( 999, $code ) ),
			'curl'    => max( 0, min( 9999, $curl ) ),
		];
		/* Same error as before, still open: the time it started is kept. */
		$stessa_serie = $aperto
			&& $registro['motore'] === $nuovo['motore']
			&& $registro['modello'] === $nuovo['modello']
			&& $registro['tipo'] === $nuovo['tipo']
			&& $registro['codice'] === $nuovo['codice']
			&& $registro['curl'] === $nuovo['curl'];

		$nuovo['dal']     = $stessa_serie ? $registro['dal'] : $ora;
		$nuovo['quando']  = $ora;
		$nuovo['risolto'] = 0;
		update_option( self::OPZIONE_ULTIMO_ERRORE, $nuovo, false );
	}

	/**
	 * (audit November 2026, AD8) The answer arrived (2xx code) but the provider stopped it with its safety filters. It
	 * is read from the STRUCTURED FIELDS of the finish reason, never from sentences (like tipo_errore()): Gemini
	 * promptFeedback.blockReason (the question itself stopped: no candidates) or the finishReason of the candidate;
	 * OpenAI finish_reason «content_filter» or the refusal field of the message; Claude stop_reason «refusal».
	 * The other finish reasons with no text (for example the limit used up while reasoning, which already has its own
	 * retry inside the engines) are not filters.
	 *
	 * @param string $motore gemini, openai or claude.
	 * @param mixed  $data   Body of the response, already decoded.
	 * @return bool
	 */
	private static function fermata_dai_filtri( $motore, $data ) {
		if ( ! is_array( $data ) ) {
			return false;
		}
		if ( 'gemini' === $motore ) {
			$sab_blocco = $data['promptFeedback']['blockReason'] ?? '';
			if ( is_string( $sab_blocco ) && '' !== $sab_blocco && 'BLOCK_REASON_UNSPECIFIED' !== $sab_blocco ) {
				return true;
			}
			$sab_fine = $data['candidates'][0]['finishReason'] ?? '';
			return is_string( $sab_fine ) && in_array( $sab_fine, [ 'SAFETY', 'RECITATION', 'BLOCKLIST', 'PROHIBITED_CONTENT', 'SPII', 'IMAGE_SAFETY', 'IMAGE_PROHIBITED_CONTENT', 'IMAGE_RECITATION' ], true );
		}
		if ( 'openai' === $motore ) {
			$sab_scelta = $data['choices'][0] ?? null;
			if ( ! is_array( $sab_scelta ) ) {
				return false;
			}
			if ( 'content_filter' === ( $sab_scelta['finish_reason'] ?? '' ) ) {
				return true;
			}
			$sab_rifiuto = $sab_scelta['message']['refusal'] ?? '';
			return is_string( $sab_rifiuto ) && '' !== trim( $sab_rifiuto );
		}
		return 'claude' === $motore && 'refusal' === ( $data['stop_reason'] ?? '' );
	}

	/**
	 * (audit November 2026, AD8) The provider answered «all fine» (2xx code) but the body does not have the shape of
	 * one of its answers: an HTML page of a proxy or of a hosting filter, a cut off JSON, «{}». Before, it counted as
	 * a good empty answer: the customer read «I didn't understand», the panel closed the open error and nobody knew
	 * why. Now it is an error: kind «altro» with the real code in the record, the widget error message for the
	 * customer. The engines use it AFTER their retries: the one for the answer emptied by reasoning comes first.
	 * An answer with the right shape but no text (stopped by the filters, limit used up) does NOT go through here: it
	 * stays good for the caller, see annota_esito(). Code 502 like network errors, but with the «risposta_non_valida»
	 * mark: the key test does not write «Connection failed» in front of it.
	 *
	 * @param string $nome_motore Name of the engine shown to the user, e.g. Google Gemini.
	 * @return array
	 */
	protected static function risposta_non_valida( $nome_motore ) {
		return [
			'ok'                  => false,
			'error'               => self::frase_risposta_non_valida( $nome_motore ),
			'http_status'         => 502,
			'risposta_non_valida' => true,
		];
	}

	/**
	 * The sentence of the invalid response: the same in the key test and in the last error box.
	 *
	 * @param string $nome_motore Name of the engine shown to the user.
	 * @return string
	 */
	private static function frase_risposta_non_valida( $nome_motore ) {
		return sprintf(
			/* translators: %s: name of the AI engine, e.g. Google Gemini */
			__( '%s sent an invalid response (empty, cut off or unreadable). It usually clears up by itself: try again in a few minutes. If it keeps happening, ask your hosting provider whether a filter or a proxy changes the responses that reach the site.', 'sabriel-ai' ),
			$nome_motore
		);
	}

	/**
	 * The last recorded error, checked field by field with the rules used when
	 * writing it, or null when there is none. Anything that is not a valid record
	 * (a value put in the database by hand, a different format) is ignored: the
	 * next error replaces it.
	 *
	 * @return array|null [ v, motore, modello, tipo, codice, curl, dal, quando, risolto ].
	 */
	public static function ultimo_errore() {
		$r = get_option( self::OPZIONE_ULTIMO_ERRORE, null );
		if ( ! is_array( $r ) || ! isset( $r['motore'], $r['tipo'] )
			|| ! in_array( $r['motore'], self::MOTORI, true )
			|| ! in_array( $r['tipo'], self::TIPI_ERRORE, true ) ) {
			return null;
		}
		foreach ( [ 'codice', 'curl', 'dal', 'quando', 'risolto' ] as $sab_campo ) {
			if ( ! isset( $r[ $sab_campo ] ) || ! is_int( $r[ $sab_campo ] ) || $r[ $sab_campo ] < 0 ) {
				return null;
			}
		}
		return [
			'v'       => 1,
			'motore'  => $r['motore'],
			'modello' => isset( $r['modello'] ) && is_string( $r['modello'] ) ? self::modello_da_registrare( $r['motore'], $r['modello'] ) : '',
			'tipo'    => $r['tipo'],
			'codice'  => $r['codice'],
			'curl'    => $r['curl'],
			'dal'     => $r['dal'],
			'quando'  => $r['quando'],
			'risolto' => $r['risolto'],
		];
	}

	/**
	 * The error is still open, does not clear up by itself (TIPI_ERRORE_FERMI) and
	 * concerns the engine selected now: the bot does not answer until the owner
	 * fixes it. It is the condition of the System status red dot and of the red box
	 * on the AI Engine page: the two must say the same thing.
	 *
	 * @param array|null $registro Result of ultimo_errore().
	 * @return bool
	 */
	public static function errore_fermo( $registro ) {
		return is_array( $registro )
			&& isset( $registro['risolto'], $registro['tipo'], $registro['motore'] )
			&& 0 === $registro['risolto']
			&& in_array( $registro['tipo'], self::TIPI_ERRORE_FERMI, true )
			&& $registro['motore'] === self::motore_scelto();
	}

	/**
	 * The engine name to show (the same as in the panel), from its code.
	 *
	 * @param string $motore gemini, openai or claude.
	 * @return string
	 */
	public static function nome_motore( $motore ) {
		if ( class_exists( 'Sabriel_Module_AI' ) && isset( Sabriel_Module_AI::PROVIDERS[ $motore ][0] ) ) {
			return Sabriel_Module_AI::PROVIDERS[ $motore ][0];
		}
		return (string) $motore;
	}

	/**
	 * The short name of the kind of error, for the System status row.
	 *
	 * @param string $tipo One of TIPI_ERRORE.
	 * @return string
	 */
	public static function etichetta_errore( $tipo ) {
		$etichette = [
			'chiave'       => __( 'Key refused', 'sabriel-ai' ),
			'modello'      => __( 'Model not available', 'sabriel-ai' ),
			'credito'      => __( 'Out of credit', 'sabriel-ai' ),
			'permesso'     => __( 'Key not allowed to use this service', 'sabriel-ai' ),
			'gratuito'     => __( 'Model not in the free plan', 'sabriel-ai' ),
			'limite'       => __( 'Request limit reached', 'sabriel-ai' ),
			'sovraccarico' => __( 'Service overloaded', 'sabriel-ai' ),
			'altro'        => __( 'Provider error', 'sabriel-ai' ),
			'tempo'        => __( 'No answer in time', 'sabriel-ai' ),
			'rete'         => __( 'Connection failed', 'sabriel-ai' ),
			'filtri'       => __( 'Answer stopped by the provider\'s filters', 'sabriel-ai' ),
		];
		return isset( $etichette[ $tipo ] ) ? $etichette[ $tipo ] : $etichette['altro'];
	}

	/**
	 * The explanation for the owner: for the recognised kinds it is the same
	 * sentence as the key test, for tempo, rete, filtri and «altro» a sentence of its own.
	 * Nothing from the provider, because the record keeps nothing from the provider.
	 *
	 * @param array $registro Result of ultimo_errore().
	 * @return string
	 */
	public static function descrivi_errore( $registro ) {
		$nome = self::nome_motore( $registro['motore'] );
		if ( 'tempo' === $registro['tipo'] ) {
			return sprintf(
				/* translators: %s: name of the AI engine, e.g. Google Gemini */
				__( '%s did not answer in time. This happens when the service is slow or very busy: if it happens often, choose a faster model.', 'sabriel-ai' ),
				$nome
			);
		}
		if ( 'rete' === $registro['tipo'] ) {
			return sprintf(
				/* translators: %s: name of the AI engine, e.g. Google Gemini */
				__( 'The site could not connect to %s. It is usually a temporary problem of the network or of the server hosting the site: if it keeps happening, ask your hosting provider whether it blocks outgoing connections.', 'sabriel-ai' ),
				$nome
			);
		}
		if ( 'gratuito' === $registro['tipo'] && '' === $registro['modello'] ) {
			return sprintf(
				/* translators: %s: name of the AI engine, e.g. Google Gemini */
				__( 'The chosen model is not included in the free plan of %s: choose another one from the list or turn on billing in your provider account.', 'sabriel-ai' ),
				$nome
			);
		}
		if ( 'filtri' === $registro['tipo'] ) {
			return sprintf(
				/* translators: %s: name of the AI engine, e.g. Google Gemini */
				__( '%s stopped an answer with its safety filters, so no text arrived (in the chat the customer is asked to rephrase). It happens with topics the filters consider sensitive: if it happens often, read the bot instructions and the business information again, or try another engine.', 'sabriel-ai' ),
				$nome
			);
		}
		if ( 'altro' === $registro['tipo'] && $registro['codice'] >= 200 && $registro['codice'] < 300 ) {
			/* (audit November 2026, AD8) An error with a 2xx code is the invalid response: see risposta_non_valida(). */
			return self::frase_risposta_non_valida( $nome );
		}
		$frase = self::frase_errore( $registro['tipo'], $nome, $registro['modello'] );
		if ( '' !== $frase ) {
			return $frase;
		}
		return sprintf(
			/* translators: 1: name of the AI engine; 2: HTTP response code */
			__( '%1$s answered with an error (code %2$d). If it keeps happening, press «Test this key» on the AI Engine page: there you can read the exact reason.', 'sabriel-ai' ),
			$nome,
			$registro['codice']
		);
	}

	/**
	 * The model goes into the record ONLY when it is one the plugin knows (the AI
	 * Engine list and the models removed from it). One typed by hand stays empty:
	 * some people paste the key into that box by mistake.
	 *
	 * @param string $motore  gemini, openai or claude.
	 * @param string $modello Model identifier.
	 * @return string The model, or '' when it is not in the list.
	 */
	private static function modello_da_registrare( $motore, $modello ) {
		$modello = (string) $modello;
		if ( '' === $modello || ! class_exists( 'Sabriel_Module_AI' ) ) {
			return '';
		}
		$noti = isset( Sabriel_Module_AI::MODELLI[ $motore ] ) ? array_column( Sabriel_Module_AI::MODELLI[ $motore ], 0 ) : [];
		if ( isset( Sabriel_Module_AI::MODELLI_SOSTITUITI[ $motore ] ) ) {
			$noti = array_merge( $noti, array_keys( Sabriel_Module_AI::MODELLI_SOSTITUITI[ $motore ] ) );
		}
		return in_array( $modello, $noti, true ) ? $modello : '';
	}

	/**
	 * The engine selected now on the AI Engine page.
	 *
	 * @return string
	 */
	private static function motore_scelto() {
		if ( class_exists( 'Sabriel_Module_AI' ) ) {
			return Sabriel_Module_AI::provider_attivo();
		}
		$scelto = (string) Sabriel_Base::get( 'ai_provider', 'gemini' );
		return in_array( $scelto, self::MOTORI, true ) ? $scelto : 'gemini';
	}

	protected static function chiave_o_errore( $opzione, $nome_motore ) {
		$grezza = (string) get_option( $opzione, '' );
		$chiara = class_exists( 'Sabriel_Crypto' ) ? (string) Sabriel_Crypto::decrypt( $grezza ) : $grezza;

		if ( '' !== $chiara ) {
			return [ 'chiave' => $chiara ];
		}

		if ( '' !== $grezza ) {
			return [ 'errore' => [
				'ok'    => false,
				'error' => sprintf(
					/* translators: %s: name of the AI engine, e.g. Gemini */
					__( 'The API key %s is saved but no longer readable: this happens when WordPress security keys change or the site is moved. Go to Sabriel AI → AI Engine and enter it again.', 'sabriel-ai' ),
					$nome_motore
				),

				'http_status' => 503,
			] ];
		}

		return [ 'errore' => [
			'ok'    => false,
			'error' => sprintf(
				/* translators: %s: name of the AI engine, e.g. Gemini */
				__( 'API key %s not configured. Go to Sabriel AI → AI Engine.', 'sabriel-ai' ),
				$nome_motore
			),

			'http_status' => 503,
		] ];
	}
}
