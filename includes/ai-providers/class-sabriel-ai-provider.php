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
	 * @param string $nome_motore engine name shown to the user, e.g. OpenAI.
	 * @param int    $code        HTTP response code.
	 * @param mixed  $data        decoded response body.
	 * @param string $modello     model identifier that was requested.
	 * @return string
	 */
	public static function errore_leggibile( $nome_motore, $code, $data, $modello = '' ) {
		$code    = (int) $code;
		$errore  = ( is_array( $data ) && isset( $data['error'] ) && is_array( $data['error'] ) ) ? $data['error'] : [];
		$grezzo  = ( isset( $errore['message'] ) && is_scalar( $errore['message'] ) ) ? trim( (string) $errore['message'] ) : '';

		$segnali = '';
		foreach ( [ 'code', 'type', 'status', 'reason' ] as $sab_campo ) {
			if ( isset( $errore[ $sab_campo ] ) && is_scalar( $errore[ $sab_campo ] ) ) {
				$segnali .= ' ' . strtolower( (string) $errore[ $sab_campo ] );
			}
		}
		/* Google mette il motivo preciso dentro details (per esempio API_KEY_INVALID
		   per una chiave sbagliata, con codice 400): senza leggerlo usciva la frase
		   inglese grezza invece di «chiave rifiutata». */
		$sab_dettagli = ( isset( $errore['details'] ) && is_array( $errore['details'] ) ) ? $errore['details'] : [];
		foreach ( $sab_dettagli as $sab_d ) {
			if ( is_array( $sab_d ) && isset( $sab_d['reason'] ) && is_scalar( $sab_d['reason'] ) ) {
				$segnali .= ' ' . strtolower( (string) $sab_d['reason'] );
			}
		}

		$ha = function ( $ago ) use ( $segnali ) {
			return false !== strpos( $segnali, $ago );
		};

		// Chiave sbagliata, revocata o scaduta.
		if ( 401 === $code || $ha( 'invalid_api_key' ) || $ha( 'api_key_invalid' ) || $ha( 'authentication_error' ) || $ha( 'unauthenticated' ) ) {
			return sprintf(
				/* translators: %s: name of the AI engine, e.g. OpenAI */
				__( 'The %s key was refused: it is wrong, it has been revoked, or it has expired. Create a new one on the provider\'s site and paste it in again.', 'sabriel-ai' ),
				$nome_motore
			);
		}

		// Modello che non esiste o a cui l'account non ha accesso.
		if ( 404 === $code || $ha( 'model_not_found' ) || $ha( 'not_found' ) ) {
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

		// Credito finito.
		/* Anthropic il credito finito lo scrive solo nel testo («Your credit balance is
		   too low»), con tipo invalid_request_error: senza guardare la frase precisa
		   arrivava all'amministratore la frase inglese grezza. */
		if ( $ha( 'insufficient_quota' ) || $ha( 'billing' ) || $ha( 'credit' ) || false !== stripos( $grezzo, 'credit balance' ) ) {
			return sprintf(
				/* translators: %s: name of the AI engine, e.g. OpenAI */
				__( 'The %s account has run out of credit. Top up the balance or add a payment method in your provider account, then try again.', 'sabriel-ai' ),
				$nome_motore
			);
		}

		// Chiave valida ma non abilitata a questa API.
		if ( 403 === $code || $ha( 'permission_denied' ) || $ha( 'permission' ) ) {
			return sprintf(
				/* translators: %s: name of the AI engine, e.g. Google Gemini */
				__( '%s refused the request: the key is valid but not allowed to use this service. Check the restrictions on the key in your provider account.', 'sabriel-ai' ),
				$nome_motore
			);
		}

		// Niente di riconosciuto: si riporta la frase del fornitore, che e'
		// piu' utile di un codice, dicendo almeno da chi arriva.
		/* Limiti del piano e sovraccarico: nella chat il visitatore vede il messaggio
		   generico, questo lo legge l'amministratore nel test della chiave. Un limite a
		   zero (Google) vuol dire che il modello non e' nel piano gratuito. */
		if ( 429 === $code || $ha( 'rate_limit' ) || $ha( 'resource_exhausted' ) ) {
			if ( self::limite_gratuito_zero( $errore ) ) {
				return sprintf(
					/* translators: 1: model id; 2: AI engine name */
					__( 'The model «%1$s» is not included in the free plan of %2$s: choose another one from the list or turn on billing in your provider account.', 'sabriel-ai' ),
					'' !== $modello ? $modello : '?',
					$nome_motore
				);
			}
			return sprintf(
				/* translators: %s: AI engine name */
				__( 'You have reached the request limit of your %s account (per minute or per day). Wait a few minutes and try again; if it happens often, raise the limit or turn on billing in your provider account.', 'sabriel-ai' ),
				$nome_motore
			);
		}
		if ( 503 === $code || 529 === $code || $ha( 'overloaded' ) || $ha( 'unavailable' ) ) {
			return sprintf(
				/* translators: %s: AI engine name */
				__( 'The %s service is overloaded right now: try again in a few minutes.', 'sabriel-ai' ),
				$nome_motore
			);
		}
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
