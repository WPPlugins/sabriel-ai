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
	 * the sentence already exists in all 9 languages, and `ai_overload` triggers the
	 * gentle path in the widget, which puts the message back in the queue to retry.
	 */
	protected static function errore_tempo_scaduto() {
		return [
			'ok'          => false,
			'ai_overload' => true,
			'error'       => __( 'The AI service is very busy right now.', 'sabriel-ai' ),
			'http_status' => 429,
		];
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
		if ( $ha( 'insufficient_quota' ) || $ha( 'billing' ) || $ha( 'credit' ) || false !== stripos( $grezzo, 'credit balance' ) ) {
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
				__( 'The %s account has run out of credit. Top up the balance or add a payment method in your provider account, then try again.', 'sabriel-ai' ),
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
