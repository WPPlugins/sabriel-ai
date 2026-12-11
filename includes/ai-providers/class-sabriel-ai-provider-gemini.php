<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sabriel_AI_Provider_Gemini extends Sabriel_AI_Provider {

	const DEFAULT_MODEL = 'gemini-3.1-flash-lite';

	/**
	 * Extra room for the reasoning of the models that reason by default (see
	 * ragiona_di_serie()). On Gemini the reasoning uses the SAME cap as the answer
	 * (maxOutputTokens): without this room, on the plugin's tight caps the text
	 * came back cut short or empty. The cap is not a cost: only the tokens the
	 * model actually uses are billed.
	 */
	const RISERVA_RAGIONAMENTO = 4000;

	/** Highest cap the extra room can reach, retry included. */
	const TETTO_TOKEN = 20000;

	const ALIAS_MODELLI = [
		'gemini-3.1-pro' => 'gemini-3.1-pro-preview',
		'gemini-3-flash' => 'gemini-3-flash-preview',
	];

	public static function modello() {
		$sab_modello = self::modello_sicuro( Sabriel_Base::get( 'ai_model_gemini', '' ), self::DEFAULT_MODEL );
		return self::ALIAS_MODELLI[ $sab_modello ] ?? $sab_modello;
	}

	public function generate( $system_text, $contents, $generation_config ) {
		/* (fix 10) opens the usage tally of this call: see conto_apri() in the abstract class */
		self::conto_apri( $generation_config );

		$sab_chiave = self::chiave_o_errore( 'sabriel_gemini_api_key', 'Gemini' );
		if ( isset( $sab_chiave['errore'] ) ) {
			return $sab_chiave['errore'];
		}
		$apikey = $sab_chiave['chiave'];

		$chiedi_json = ! empty( $generation_config[ self::CHIAVE_JSON ] )
			&& ! get_transient( self::chiave_profilo() );

		/*
		 * The answer must never come back empty. Gemini 3 Pro and Flash reason by
		 * default at a high or medium level, and that reasoning eats the same cap as
		 * the answer: once the cap is reached Google stops with finishReason
		 * MAX_TOKENS and the text comes back cut short or EMPTY (official docs,
		 * Thinking page). So:
		 *  1) those models are asked for low reasoning (thinkingLevel "low", which
		 *     Google recommends for chat and simple instructions, and which also
		 *     makes them answer sooner) and get RISERVA_RAGIONAMENTO of extra room;
		 *  2) if the answer still comes back empty because of the cap, it is retried
		 *     ONCE with more room, before replying to the visitor;
		 *  3) if Google rejected thinkingConfig (a custom model that does not know
		 *     it), it is retried without it and remembered for a week, like
		 *     responseMimeType.
		 * Flash-Lite models (the default one included) reason at the minimum by
		 * default: their first request stays IDENTICAL to before.
		 */
		$sab_modello   = self::modello();
		$ragiona_basso = self::ragiona_di_serie( $sab_modello ) && ! get_transient( self::chiave_ragionamento() );
		$sab_extra     = self::ragiona_di_serie( $sab_modello ) ? self::RISERVA_RAGIONAMENTO : 0;
		$sab_allargato = false;

		$url  = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $sab_modello ) . ':generateContent';
		$code = 0;
		$data = null;

		/* Same overall time cap as the other engines: the first attempt is as long
		   as before, retries only start if there is still time. Each reason for a
		   retry fires at most once. */
		$sab_scadenza = microtime( true ) + self::SECONDI_MASSIMI_TOTALI;

		for ( $tentativo = 1; $tentativo <= 3; $tentativo++ ) {
			$sab_rimasti = self::secondi_rimasti( $sab_scadenza );
			if ( $sab_rimasti < 5 ) {
				/* Every exit after a call to the provider goes through con_registro(): it
				   records the result for AI Engine and System status and returns it unchanged. */
				return self::con_registro( 'gemini', self::errore_tempo_scaduto(), $sab_modello );
			}
			$payload = [
				'system_instruction' => [ 'parts' => [ [ 'text' => $system_text ] ] ],
				'contents'           => $contents,
				'generationConfig'   => self::config_generazione( $generation_config, $chiedi_json, $ragiona_basso, $sab_extra ),
			];

			/* (fix 10) chiama() sends the same request, counts the tokens and retries once when it is safe */
			$res = self::chiama( 'gemini', $sab_modello, $url, [
				'headers'   => [
					'Content-Type'   => 'application/json',
					'x-goog-api-key' => $apikey,
				],
				'body'      => wp_json_encode( $payload ),
				'timeout'   => min( 22, $sab_rimasti ),
				'sslverify' => true,
			], $sab_scadenza );

			if ( is_wp_error( $res ) ) {
				return self::con_registro( 'gemini', [ 'ok' => false, 'error' => $res->get_error_message(), 'http_status' => 502 ], $sab_modello, 0, null, $res );
			}

			$code = wp_remote_retrieve_response_code( $res );
			$data = json_decode( wp_remote_retrieve_body( $res ), true );

			if ( 3 === $tentativo ) {
				break;
			}
			if ( 400 === $code && $chiedi_json && self::errore_sul_formato( $data ) ) {
				set_transient( self::chiave_profilo(), 1, WEEK_IN_SECONDS );
				$chiedi_json = false;
				continue;
			}
			/* Same fallback for the low reasoning (point 3 above). */
			if ( 400 === $code && $ragiona_basso && self::errore_sul_ragionamento( $data ) ) {
				set_transient( self::chiave_ragionamento(), 1, WEEK_IN_SECONDS );
				$ragiona_basso = false;
				continue;
			}
			/* Empty answer because the reasoning used up the room (point 2). */
			if ( ! $sab_allargato && $code >= 200 && $code < 300 && self::svuotata_dal_ragionamento( $data ) ) {
				$sab_allargato = true;
				$sab_extra    += self::RISERVA_RAGIONAMENTO;
				continue;
			}
			break;
		}

		if ( 429 === $code || 503 === $code ) {
			return self::con_registro( 'gemini', [ 'ok' => false, 'ai_overload' => true, 'error' => __( 'The AI service is very busy right now.', 'sabriel-ai' ), 'dettaglio' => self::errore_leggibile( 'Google Gemini', $code, $data, self::modello() ), 'http_status' => 429 ], $sab_modello, $code, $data );
		}

		if ( $code < 200 || $code >= 300 ) {
			$msg = self::errore_leggibile( 'Google Gemini', $code, $data, self::modello() );
			return self::con_registro( 'gemini', [ 'ok' => false, 'error' => $msg, 'http_status' => $code ], $sab_modello, $code, $data );
		}

		/* (audit November 2026, AD8) 2xx code but without the shape of a Google answer (HTML page of a proxy, cut off
		   JSON, «{}»): it is an error, not an empty answer. With the right shape and no text (filters, question stopped)
		   it stays an answer. See risposta_non_valida() and annota_esito() in the abstract class. */
		if ( ! is_array( $data ) || ( ! ( isset( $data['candidates'][0] ) && is_array( $data['candidates'][0] ) ) && ! ( isset( $data['promptFeedback'] ) && is_array( $data['promptFeedback'] ) ) ) ) {
			return self::con_registro( 'gemini', self::risposta_non_valida( 'Google Gemini' ), $sab_modello, $code, $data );
		}

		return self::con_registro( 'gemini', [ 'ok' => true, 'data' => self::normalizza_risposta( $data ), 'http_status' => $code ?: 200 ], $sab_modello, $code, $data );
	}

	private static function chiave_profilo() {
		return 'sabriel_ai_gem_json_' . md5( self::modello() );
	}

	/** Short memory: did this model reject thinkingConfig? */
	private static function chiave_ragionamento() {
		return 'sabriel_ai_gem_think_' . md5( self::modello() );
	}

	/**
	 * Does the model reason by default at a medium or high level?
	 * True for Gemini 3 and later (3.1 Pro: high; 3.8 Flash: medium; and the
	 * retired Flash models still saved on some sites), except Flash-Lite, which
	 * reasons at the minimum by default and whose 3.1 does not even accept "low".
	 * A model that is not recognised (a 2.5 typed in by hand, for example) stays
	 * as it was: no reasoning level requested, no extra room.
	 */
	private static function ragiona_di_serie( $modello ) {
		$modello = strtolower( (string) $modello );
		return 1 === preg_match( '/^gemini-(?:[3-9]|[1-9][0-9])(?:[.-]|$)/', $modello )
			&& false === strpos( $modello, 'lite' );
	}

	/** True when Google's 400 is about reasoning (thinkingConfig or thinking_level). */
	private static function errore_sul_ragionamento( $data ) {
		$msg = ( is_array( $data ) && isset( $data['error']['message'] ) && is_scalar( $data['error']['message'] ) )
			? (string) $data['error']['message']
			: '';
		return '' !== $msg && false !== stripos( $msg, 'thinking' );
	}

	/**
	 * The answer came back EMPTY because the cap ran out during the reasoning:
	 * finishReason MAX_TOKENS and no real piece of text (reasoning pieces, if any,
	 * do not count). An answer cut short but with some text does NOT trigger a
	 * retry: that cap is the intended length.
	 */
	private static function svuotata_dal_ragionamento( $data ) {
		$candidato = ( is_array( $data ) && isset( $data['candidates'][0] ) && is_array( $data['candidates'][0] ) ) ? $data['candidates'][0] : null;
		if ( null === $candidato || 'MAX_TOKENS' !== ( $candidato['finishReason'] ?? '' ) ) {
			return false;
		}
		$parti = $candidato['content']['parts'] ?? [];
		foreach ( is_array( $parti ) ? $parti : [] as $parte ) {
			if ( is_array( $parte ) && empty( $parte['thought'] ) && isset( $parte['text'] ) && is_scalar( $parte['text'] ) && '' !== trim( (string) $parte['text'], " \n\r\t\v\0" ) ) {
				return false;
			}
		}
		return true;
	}

	private static function errore_sul_formato( $data ) {
		$msg = ( is_array( $data ) && isset( $data['error']['message'] ) && is_scalar( $data['error']['message'] ) )
			? (string) $data['error']['message']
			: '';
		if ( '' === $msg ) {
			return false;
		}
		return false !== stripos( $msg, 'responsemimetype' ) || false !== stripos( $msg, 'response_mime_type' );
	}

	private static function config_generazione( $generation_config, $chiedi_json = false, $ragiona_basso = false, $extra = 0 ) {
		$config = array_merge(
			[ 'maxOutputTokens' => 700 ],
			is_array( $generation_config ) ? $generation_config : []
		);
		unset( $config['temperature'], $config['topP'], $config['topK'], $config[ self::CHIAVE_JSON ] );
		/* (fix 10) The two plugin keys must NEVER reach Google: an unknown field in generationConfig makes every
		   message come back 400. See CHIAVE_FONTE in the abstract class. */
		unset( $config[ self::CHIAVE_FONTE ], $config[ self::CHIAVE_FISSA ] );
		/* See generate(). With $extra at 0 and no low reasoning (Flash-Lite) the
		   configuration stays identical to before. */
		if ( $ragiona_basso ) {
			$config['thinkingConfig'] = [ 'thinkingLevel' => 'low' ];
		}
		if ( $extra > 0 ) {
			$config['maxOutputTokens'] = min( self::TETTO_TOKEN, (int) $config['maxOutputTokens'] + (int) $extra );
		}

		if ( $chiedi_json ) {
			$config['responseMimeType'] = 'application/json';
		}
		return $config;
	}

	private static function normalizza_risposta( $data ) {
		if ( ! is_array( $data ) || ! isset( $data['candidates'][0]['content']['parts'] ) ) {
			return $data;
		}

		$parti = $data['candidates'][0]['content']['parts'];
		if ( ! is_array( $parti ) || count( $parti ) < 2 ) {
			return $data;
		}

		$testo = '';
		foreach ( $parti as $parte ) {
			if ( isset( $parte['text'] ) && is_scalar( $parte['text'] ) ) {
				$testo .= (string) $parte['text'];
			}
		}

		$data['candidates'][0]['content']['parts'] = [ [ 'text' => $testo ] ];

		return $data;
	}
}
