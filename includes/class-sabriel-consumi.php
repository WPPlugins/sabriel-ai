<?php
/**
 * Sabriel AI: usage figures of the AI engine (tokens, estimated cost, errors, visitor limits, monthly budget).
 *
 * @package Sabriel_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * (fix 10, December 2026) HOW MUCH THE AI ENGINE USES, IN A TABLE OF ITS OWN.
 * Before, the tokens every provider reports in its response were thrown away: the owner could not know how much the
 * bot was spending, nor how often the engine refused. Here there is ONE ROW PER DAY (day in the site time zone),
 * source of the call, engine and model, holding counters only: answers, HTTP calls, tokens, estimated cost, errors by
 * type, retries. Plus one «limiti» row per day with the visitor figures of the chat, and the «soglia» rows of the
 * budget alerts.
 * NO PERSONAL DATA: never addresses, emails, texts. The model is stored only when it is in one of the plugin's closed
 * lists (modello_noto()): people paste their key by mistake in the «Custom model» box.
 * THE COST IS AN ESTIMATE at the FULL list price (PREZZI below, same numbers as Sabriel_Module_AI::MODELLI): the real
 * bill is the one in the provider account. It is counted in whole nano-dollars (1 dollar = 1,000,000,000), never in
 * summed decimals: a price of $0.025 per million tokens is exactly 25 nano-dollars per token.
 * EVERY WRITE IS ONE ATOMIC STATEMENT (INSERT ... ON DUPLICATE KEY UPDATE column = column + number): two requests at
 * the same time do not lose each other's figures. A failed write is NOT retried: a lost count is better than a
 * double one. The data is not deleted by itself (it is needed for the total): a few KB a year.
 * IT MUST NEVER STOP NOR SPOIL A RESPONSE: every public function is guarded (Throwable, database errors silenced).
 * When the table is missing and cannot be created everything is skipped and creation is tried again after an hour,
 * like Sabriel_Memoria. The table and its options are removed on uninstall.
 * The AI Engine page reads everything through the public methods at the bottom (somme(), per_giorno(), per_fonte(),
 * per_modello(), limiti(), ultima(), budget(), soglie_avvisate(), formatta_usd()).
 */
class Sabriel_Consumi {

	const TABELLA         = 'sabriel_consumi';
	const DB_VERSIONE     = 1;
	const OPZIONE_VER     = 'sabriel_consumi_db_ver';
	const OPZIONE_RIPROVA = 'sabriel_consumi_riprova';
	/** After how many seconds the creation of a table that could not be created is tried again (one hour). */
	const RIPROVA_DOPO    = 3600;
	/** The details of the last call to the engine (only numbers and words from closed lists): see ultima(). */
	const OPZIONE_ULTIMA  = 'sabriel_consumi_ultima';

	/** The sources of a call to the engine. A source that is not here is counted as «altro». */
	const FONTI = [ 'chat', 'briefing', 'termometro', 'conoscenza', 'portfolio', 'audit', 'avvio', 'prova', 'altro' ];

	/** The engines. */
	const MOTORI = [ 'gemini', 'openai', 'claude' ];

	/** In the «fonte» column: the day's row with the visitor figures and the rows of the budget alerts. */
	const RIGA_LIMITI = 'limiti';
	const RIGA_SOGLIA = 'soglia';

	/** The error types counted, each with its own column e_TYPE. */
	const TIPI_ERRORE = [ 'limite', 'sovraccarico', 'tempo', 'rete', 'credito', 'chiave', 'modello', 'permesso', 'gratuito', 'filtri', 'vuota', 'non_valida', 'altro' ];

	/** The visitor figures of the chat, each with its own column v_NAME (row «limiti»). */
	const VOCI_VISITATORI = [ 'scambi', 'blocchi_visitatore', 'blocchi_sito', 'blocchi_pdf', 'blocchi_budget', 'rifiutate', 'restituiti' ];

	/** The counters of a usage row (without the errors, which have their own columns). */
	const CONTATORI = [ 'risposte', 'chiamate', 'tok_in', 'tok_cache_letti', 'tok_cache_scritti', 'tok_out', 'tok_pensiero', 'senza_prezzo', 'riprove', 'riprove_ok' ];

	/** The thresholds of the monthly budget that send an alert, in percent. */
	const SOGLIE = [ 50, 75, 90, 100 ];

	/** The highest budget accepted, in dollars: above it, it is a typing mistake. */
	const BUDGET_MASSIMO_USD = 1000000;

	/*
	 * PRICES FOR THE ESTIMATED COST, in NANO-DOLLARS PER TOKEN (the price in dollars per million tokens, times 1000:
	 * $0.25 per million = 250). Checked on 11 December 2026 on the official price lists, FULL price (no temporary
	 * discounts, as in Sabriel_Module_AI::MODELLI).
	 * WHEN YOU CHANGE A PRICE IN Sabriel_Module_AI::MODELLI OR MODELLI_ALTRI CHANGE IT HERE TOO: controlla_listino()
	 * compares the two lists and says where they do not match.
	 * Each row: in (input not cached), out (output, reasoning included), letti (input read from the cache), scritti
	 * (input written to the cache; for Claude the 5-minute one, which is the one the plugin uses), scritti_1h (Claude,
	 * one-hour cache), and for the models with a long-prompt tier «lungo»: when the whole prompt is above «oltre» tokens
	 * the WHOLE request is charged at the tier prices.
	 * OpenAI before GPT-5.6 does not charge cache writes: «scritti» equals «in».
	 * A model that is not here (typed by hand) gets its tokens counted and its cost shown as not estimable: never make
	 * up a price.
	 */
	const PREZZI = [
		'gemini' => [
			'gemini-3.1-pro-preview' => [ 'in' => 2000, 'out' => 12000, 'letti' => 200, 'scritti' => 0, 'scritti_1h' => 0, 'lungo' => [ 'oltre' => 200000, 'in' => 4000, 'out' => 18000, 'letti' => 400, 'scritti' => 0, 'scritti_1h' => 0 ] ],
			'gemini-3.8-flash'       => [ 'in' => 1500, 'out' => 7500, 'letti' => 150, 'scritti' => 0, 'scritti_1h' => 0 ],
			'gemini-3.5-flash-lite'  => [ 'in' => 300, 'out' => 2500, 'letti' => 30, 'scritti' => 0, 'scritti_1h' => 0 ],
			'gemini-3.1-flash-lite'  => [ 'in' => 250, 'out' => 1500, 'letti' => 25, 'scritti' => 0, 'scritti_1h' => 0 ],
			'gemini-4-hydrogen'      => [ 'in' => 1500, 'out' => 7500, 'letti' => 75, 'scritti' => 0, 'scritti_1h' => 0 ],
			'gemini-4-neon'          => [ 'in' => 3000, 'out' => 15000, 'letti' => 150, 'scritti' => 0, 'scritti_1h' => 0 ],
			'gemini-3.6-flash'       => [ 'in' => 1500, 'out' => 7500, 'letti' => 150, 'scritti' => 0, 'scritti_1h' => 0 ],
			'gemini-3-flash-preview' => [ 'in' => 500, 'out' => 3000, 'letti' => 50, 'scritti' => 0, 'scritti_1h' => 0 ],
			'gemini-3.7-flash'       => [ 'in' => 1500, 'out' => 7500, 'letti' => 150, 'scritti' => 0, 'scritti_1h' => 0 ],
			'gemini-3.5-flash'       => [ 'in' => 1500, 'out' => 9000, 'letti' => 150, 'scritti' => 0, 'scritti_1h' => 0 ],
		],
		'openai' => [
			'gpt-6.2-astra' => [ 'in' => 8000, 'out' => 40000, 'letti' => 400, 'scritti' => 10000, 'scritti_1h' => 0 ],
			'gpt-6.2-sol'   => [ 'in' => 2000, 'out' => 10000, 'letti' => 100, 'scritti' => 2500, 'scritti_1h' => 0 ],
			'gpt-6.1-terra' => [ 'in' => 1000, 'out' => 5000, 'letti' => 50, 'scritti' => 1250, 'scritti_1h' => 0, 'lungo' => [ 'oltre' => 272000, 'in' => 2000, 'out' => 7500, 'letti' => 100, 'scritti' => 2500, 'scritti_1h' => 0 ] ],
			'gpt-6-luna'    => [ 'in' => 100, 'out' => 500, 'letti' => 10, 'scritti' => 125, 'scritti_1h' => 0 ],
			/* GPT-6 Astra has a long-prompt tier, but its threshold is not published: it is not used. */
			'gpt-6-astra'   => [ 'in' => 10000, 'out' => 50000, 'letti' => 1000, 'scritti' => 12500, 'scritti_1h' => 0 ],
			'gpt-6.1-sol'   => [ 'in' => 2000, 'out' => 10000, 'letti' => 100, 'scritti' => 2500, 'scritti_1h' => 0 ],
			'gpt-6-sol'     => [ 'in' => 2000, 'out' => 10000, 'letti' => 200, 'scritti' => 2500, 'scritti_1h' => 0 ],
			'gpt-5.6-sol'   => [ 'in' => 5000, 'out' => 30000, 'letti' => 500, 'scritti' => 6250, 'scritti_1h' => 0 ],
			'gpt-5.6-terra' => [ 'in' => 2000, 'out' => 12000, 'letti' => 200, 'scritti' => 2500, 'scritti_1h' => 0 ],
			'gpt-5.6-luna'  => [ 'in' => 200, 'out' => 1200, 'letti' => 20, 'scritti' => 250, 'scritti_1h' => 0 ],
			'gpt-5.5'       => [ 'in' => 5000, 'out' => 30000, 'letti' => 500, 'scritti' => 5000, 'scritti_1h' => 0 ],
			'gpt-5.4'       => [ 'in' => 2500, 'out' => 15000, 'letti' => 250, 'scritti' => 2500, 'scritti_1h' => 0 ],
			'gpt-5.4-mini'  => [ 'in' => 750, 'out' => 4500, 'letti' => 75, 'scritti' => 750, 'scritti_1h' => 0 ],
			'gpt-5.2'       => [ 'in' => 1750, 'out' => 14000, 'letti' => 175, 'scritti' => 1750, 'scritti_1h' => 0 ],
		],
		'claude' => [
			'claude-fable-5-2'  => [ 'in' => 8000, 'out' => 40000, 'letti' => 200, 'scritti' => 10000, 'scritti_1h' => 16000 ],
			'claude-opus-5-5'   => [ 'in' => 4000, 'out' => 20000, 'letti' => 200, 'scritti' => 5000, 'scritti_1h' => 8000 ],
			'claude-sonnet-5-5' => [ 'in' => 2000, 'out' => 10000, 'letti' => 100, 'scritti' => 2500, 'scritti_1h' => 4000 ],
			'claude-haiku-5-5'  => [ 'in' => 100, 'out' => 500, 'letti' => 10, 'scritti' => 125, 'scritti_1h' => 200, 'lungo' => [ 'oltre' => 100000, 'in' => 500, 'out' => 2500, 'letti' => 50, 'scritti' => 625, 'scritti_1h' => 1000 ] ],
			'claude-sonnet-5'   => [ 'in' => 2000, 'out' => 10000, 'letti' => 200, 'scritti' => 2500, 'scritti_1h' => 4000 ],
			'claude-opus-5'     => [ 'in' => 5000, 'out' => 25000, 'letti' => 500, 'scritti' => 6250, 'scritti_1h' => 10000 ],
			'claude-fable-5-1'  => [ 'in' => 10000, 'out' => 50000, 'letti' => 250, 'scritti' => 12500, 'scritti_1h' => 20000 ],
			'claude-fable-5'    => [ 'in' => 10000, 'out' => 50000, 'letti' => 1000, 'scritti' => 12500, 'scritti_1h' => 20000 ],
			'claude-opus-4-8'   => [ 'in' => 5000, 'out' => 25000, 'letti' => 500, 'scritti' => 6250, 'scritti_1h' => 10000 ],
			'claude-opus-4-7'   => [ 'in' => 5000, 'out' => 25000, 'letti' => 500, 'scritti' => 6250, 'scritti_1h' => 10000 ],
			'claude-opus-4-6'   => [ 'in' => 5000, 'out' => 25000, 'letti' => 500, 'scritti' => 6250, 'scritti_1h' => 10000 ],
			'claude-sonnet-4-6' => [ 'in' => 3000, 'out' => 15000, 'letti' => 300, 'scritti' => 3750, 'scritti_1h' => 6000 ],
			'claude-haiku-4-5'  => [ 'in' => 1000, 'out' => 5000, 'letti' => 100, 'scritti' => 1250, 'scritti_1h' => 2000 ],
		],
	];

	/** @var bool|null For this request: table ready (true), not available (false), not checked yet (null). */
	private static $pronta = null;

	/** @var array The month's cost already read in this request, month => nano-dollars. */
	private static $spesa_mese = [];

	public static function nome_tabella() {
		global $wpdb;
		return $wpdb->prefix . self::TABELLA;
	}

	/**
	 * Is the table there, and the right one? It costs one option read (already loaded with the others: it is saved with
	 * autoload). When missing it tries to create it, at most once an hour: a plugin update does not go through activation.
	 *
	 * @return bool
	 */
	public static function pronta() {
		if ( null === self::$pronta ) {
			try {
				self::$pronta = ( (int) get_option( self::OPZIONE_VER, 0 ) === self::DB_VERSIONE ) ? true : self::crea_tabella();
			} catch ( Throwable $e ) {
				self::$pronta = false;
			}
		}
		return self::$pronta;
	}

	/**
	 * Creates (or updates) the table. The version number is saved ONLY when the table really exists: dbDelta does not say
	 * when it fails (like Sabriel_Memoria::crea_tabella()). Every column is a counter that starts from zero.
	 *
	 * @param bool $subito True on activation: it does not wait for the hour since the last failed attempt.
	 * @return bool
	 */
	public static function crea_tabella( $subito = false ) {
		if ( ! $subito && (int) get_option( self::OPZIONE_RIPROVA, 0 ) > time() - self::RIPROVA_DOPO ) {
			return false;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$sab_tab  = self::nome_tabella();
		$sab_ce   = false;
		$sab_muto = $wpdb->suppress_errors( true );
		try {
			dbDelta(
				"CREATE TABLE {$sab_tab} (
					giorno date NOT NULL,
					fonte varchar(20) NOT NULL DEFAULT '',
					motore varchar(10) NOT NULL DEFAULT '',
					modello varchar(64) NOT NULL DEFAULT '',
					risposte bigint(20) unsigned NOT NULL DEFAULT 0,
					chiamate bigint(20) unsigned NOT NULL DEFAULT 0,
					tok_in bigint(20) unsigned NOT NULL DEFAULT 0,
					tok_cache_letti bigint(20) unsigned NOT NULL DEFAULT 0,
					tok_cache_scritti bigint(20) unsigned NOT NULL DEFAULT 0,
					tok_out bigint(20) unsigned NOT NULL DEFAULT 0,
					tok_pensiero bigint(20) unsigned NOT NULL DEFAULT 0,
					spesa_nano bigint(20) unsigned NOT NULL DEFAULT 0,
					senza_prezzo bigint(20) unsigned NOT NULL DEFAULT 0,
					e_limite bigint(20) unsigned NOT NULL DEFAULT 0,
					e_sovraccarico bigint(20) unsigned NOT NULL DEFAULT 0,
					e_tempo bigint(20) unsigned NOT NULL DEFAULT 0,
					e_rete bigint(20) unsigned NOT NULL DEFAULT 0,
					e_credito bigint(20) unsigned NOT NULL DEFAULT 0,
					e_chiave bigint(20) unsigned NOT NULL DEFAULT 0,
					e_modello bigint(20) unsigned NOT NULL DEFAULT 0,
					e_permesso bigint(20) unsigned NOT NULL DEFAULT 0,
					e_gratuito bigint(20) unsigned NOT NULL DEFAULT 0,
					e_filtri bigint(20) unsigned NOT NULL DEFAULT 0,
					e_vuota bigint(20) unsigned NOT NULL DEFAULT 0,
					e_non_valida bigint(20) unsigned NOT NULL DEFAULT 0,
					e_altro bigint(20) unsigned NOT NULL DEFAULT 0,
					riprove bigint(20) unsigned NOT NULL DEFAULT 0,
					riprove_ok bigint(20) unsigned NOT NULL DEFAULT 0,
					v_scambi bigint(20) unsigned NOT NULL DEFAULT 0,
					v_blocchi_visitatore bigint(20) unsigned NOT NULL DEFAULT 0,
					v_blocchi_sito bigint(20) unsigned NOT NULL DEFAULT 0,
					v_blocchi_pdf bigint(20) unsigned NOT NULL DEFAULT 0,
					v_blocchi_budget bigint(20) unsigned NOT NULL DEFAULT 0,
					v_rifiutate bigint(20) unsigned NOT NULL DEFAULT 0,
					v_restituiti bigint(20) unsigned NOT NULL DEFAULT 0,
					PRIMARY KEY  (giorno,fonte,motore,modello)
				) {$wpdb->get_charset_collate()};"
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- checks that the plugin's own table really exists after dbDelta, which reports no failure; a cached answer would defeat the check.
			$sab_ce = ( (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $sab_tab ) ) ) === $sab_tab );
		} finally {
			$wpdb->suppress_errors( $sab_muto );
		}
		if ( ! $sab_ce ) {
			update_option( self::OPZIONE_RIPROVA, time(), false );
			self::$pronta = false;
			return false;
		}
		update_option( self::OPZIONE_VER, self::DB_VERSIONE, true );
		delete_option( self::OPZIONE_RIPROVA );
		self::$pronta = true;
		return true;
	}

	/** The table is gone or damaged: writing stops and creation is tried again after an hour (like Sabriel_Memoria). */
	private static function guasto() {
		self::$pronta = false;
		delete_option( self::OPZIONE_VER );
		update_option( self::OPZIONE_RIPROVA, time(), false );
	}

	/**
	 * Does the error say that the table is missing or damaged? The others (deadlock, lock wait timeout) are passing: nothing is touched.
	 *
	 * @param string $errore The last $wpdb error.
	 * @return bool
	 */
	private static function manca_la_tabella( $errore ) {
		return (bool) preg_match( "/doesn't exist|does not exist|no such table|unknown column|crashed|can't find file/i", (string) $errore );
	}

	/** Uninstall: the table and its options go (uninstall.php). */
	public static function disinstalla() {
		global $wpdb;
		$sab_muto = $wpdb->suppress_errors( true );
		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- the plugin is being uninstalled: its own table is removed so nothing is left in the database.
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::nome_tabella() ) );
		} finally {
			$wpdb->suppress_errors( $sab_muto );
		}
		delete_option( self::OPZIONE_VER );
		delete_option( self::OPZIONE_RIPROVA );
		delete_option( self::OPZIONE_ULTIMA );
		self::$pronta     = null;
		self::$spesa_mese = [];
	}

	/*
	 * =====================================================================
	 * TOKENS AND COST OF ONE RESPONSE
	 * =====================================================================
	 */

	/** A token count that came from the provider: an integer, never negative, never absurd. */
	private static function tok( $valore ) {
		if ( ! is_int( $valore ) && ! is_float( $valore ) && ! ( is_string( $valore ) && is_numeric( $valore ) ) ) {
			return 0;
		}
		return (int) max( 0, min( 2000000000, (float) $valore ) );
	}

	/**
	 * The tokens of ONE response of the provider, put in the same shape for the three engines. Each counts its own way:
	 *  - Gemini (usageMetadata): promptTokenCount INCLUDES the part read from the cache (cachedContentTokenCount); the
	 *    visible output is candidatesTokenCount and the reasoning thoughtsTokenCount, charged as output;
	 *  - OpenAI (usage): prompt_tokens INCLUDES read (prompt_tokens_details.cached_tokens) and written cache tokens
	 *    (cache_write_tokens, from GPT-5.6); completion_tokens INCLUDES the reasoning (reasoning_tokens);
	 *  - Claude (usage): input_tokens does NOT include the cache; cache_read_input_tokens read,
	 *    cache_creation_input_tokens written (cache_creation.ephemeral_1h_input_tokens the one-hour part); output_tokens
	 *    INCLUDES the reasoning.
	 * A response with no count (an error, a proxy page) gives all zeros.
	 *
	 * @param string $motore gemini, openai or claude.
	 * @param mixed  $data   Body of the response, already decoded.
	 * @return array in, letti, scritti, scritti_1h (part of scritti), out, pensiero (part of out), prompt (the whole prompt).
	 */
	public static function leggi_token( $motore, $data ) {
		$t = [ 'in' => 0, 'letti' => 0, 'scritti' => 0, 'scritti_1h' => 0, 'out' => 0, 'pensiero' => 0, 'prompt' => 0 ];
		if ( ! is_array( $data ) ) {
			return $t;
		}
		if ( 'gemini' === $motore ) {
			$u = ( isset( $data['usageMetadata'] ) && is_array( $data['usageMetadata'] ) ) ? $data['usageMetadata'] : [];
			$p             = self::tok( $u['promptTokenCount'] ?? 0 );
			$t['letti']    = min( $p, self::tok( $u['cachedContentTokenCount'] ?? 0 ) );
			$t['in']       = $p - $t['letti'];
			$t['pensiero'] = self::tok( $u['thoughtsTokenCount'] ?? 0 );
			$t['out']      = self::tok( $u['candidatesTokenCount'] ?? 0 ) + $t['pensiero'];
			$t['prompt']   = $p;
			return $t;
		}
		$u = ( isset( $data['usage'] ) && is_array( $data['usage'] ) ) ? $data['usage'] : [];
		if ( 'openai' === $motore ) {
			$d = ( isset( $u['prompt_tokens_details'] ) && is_array( $u['prompt_tokens_details'] ) ) ? $u['prompt_tokens_details'] : [];
			if ( ! isset( $d['cache_write_tokens'] ) && isset( $u['input_tokens_details']['cache_write_tokens'] ) ) {
				$d['cache_write_tokens'] = $u['input_tokens_details']['cache_write_tokens'];
			}
			$p             = self::tok( $u['prompt_tokens'] ?? 0 );
			$t['letti']    = min( $p, self::tok( $d['cached_tokens'] ?? 0 ) );
			$t['scritti']  = min( $p - $t['letti'], self::tok( $d['cache_write_tokens'] ?? 0 ) );
			$t['in']       = $p - $t['letti'] - $t['scritti'];
			$t['out']      = self::tok( $u['completion_tokens'] ?? 0 );
			$t['pensiero'] = min( $t['out'], self::tok( $u['completion_tokens_details']['reasoning_tokens'] ?? 0 ) );
			$t['prompt']   = $p;
			return $t;
		}
		if ( 'claude' === $motore ) {
			$t['in']         = self::tok( $u['input_tokens'] ?? 0 );
			$t['letti']      = self::tok( $u['cache_read_input_tokens'] ?? 0 );
			$t['scritti']    = self::tok( $u['cache_creation_input_tokens'] ?? 0 );
			$t['scritti_1h'] = min( $t['scritti'], self::tok( $u['cache_creation']['ephemeral_1h_input_tokens'] ?? 0 ) );
			$t['out']        = self::tok( $u['output_tokens'] ?? 0 );
			$t['prompt']     = $t['in'] + $t['letti'] + $t['scritti'];
		}
		return $t;
	}

	/**
	 * The PREZZI row of a model, or null when the plugin does not know its price. For Claude the id with the date at the
	 * end also counts (claude-haiku-4-5-20251001 is claude-haiku-4-5).
	 *
	 * @param string $motore  gemini, openai or claude.
	 * @param string $modello Id of the model used.
	 * @return array|null
	 */
	public static function prezzo( $motore, $modello ) {
		$id = self::id_di_listino( $motore, $modello );
		return '' !== $id ? self::PREZZI[ $motore ][ $id ] : null;
	}

	/** The id under which the model is in PREZZI, or '' when it is not there. */
	private static function id_di_listino( $motore, $modello ) {
		$motore  = (string) $motore;
		$modello = (string) $modello;
		if ( ! isset( self::PREZZI[ $motore ] ) || '' === $modello ) {
			return '';
		}
		if ( isset( self::PREZZI[ $motore ][ $modello ] ) ) {
			return $modello;
		}
		if ( 'claude' === $motore && preg_match( '/^(claude-[a-z0-9-]+?)-\d{8}$/', $modello, $m ) && isset( self::PREZZI['claude'][ $m[1] ] ) ) {
			return $m[1];
		}
		return '';
	}

	/**
	 * The model as it can be STORED: only when it is in one of the plugin's closed lists (PREZZI, the menu of the AI Engine
	 * page, the removed models and the other suggested ones). One typed by hand stays '': people paste their key in that box.
	 *
	 * @param string $motore  gemini, openai or claude.
	 * @param string $modello Id of the model used.
	 * @return string
	 */
	public static function modello_noto( $motore, $modello ) {
		$motore  = (string) $motore;
		$modello = (string) $modello;
		$id      = self::id_di_listino( $motore, $modello );
		if ( '' !== $id ) {
			return $id;
		}
		if ( '' === $modello || strlen( $modello ) > 64 || ! class_exists( 'Sabriel_Module_AI' ) ) {
			return '';
		}
		$noti = isset( Sabriel_Module_AI::MODELLI[ $motore ] ) ? array_column( Sabriel_Module_AI::MODELLI[ $motore ], 0 ) : [];
		if ( isset( Sabriel_Module_AI::MODELLI_SOSTITUITI[ $motore ] ) ) {
			$noti = array_merge( $noti, array_keys( Sabriel_Module_AI::MODELLI_SOSTITUITI[ $motore ] ) );
		}
		if ( defined( 'Sabriel_Module_AI::MODELLI_ALTRI' ) && isset( Sabriel_Module_AI::MODELLI_ALTRI[ $motore ] ) ) {
			$noti = array_merge( $noti, array_column( Sabriel_Module_AI::MODELLI_ALTRI[ $motore ], 0 ) );
		}
		return in_array( $modello, $noti, true ) ? $modello : '';
	}

	/**
	 * The estimated cost of ONE response, in nano-dollars, or null when the price of the model is not known.
	 * The long-prompt tier applies to the whole request when the whole prompt is above the threshold.
	 *
	 * @param string $motore  gemini, openai or claude.
	 * @param string $modello Id of the model used.
	 * @param array  $token   Result of leggi_token().
	 * @return int|float|null
	 */
	public static function spesa_nano( $motore, $modello, $token ) {
		$p = self::prezzo( $motore, $modello );
		if ( null === $p || ! is_array( $token ) ) {
			return null;
		}
		if ( isset( $p['lungo'] ) && (int) ( $token['prompt'] ?? 0 ) > $p['lungo']['oltre'] ) {
			$p = $p['lungo'];
		}
		$scritti_1h = (int) ( $token['scritti_1h'] ?? 0 );
		$scritti    = max( 0, (int) ( $token['scritti'] ?? 0 ) - $scritti_1h );
		return (int) ( $token['in'] ?? 0 ) * $p['in']
			+ (int) ( $token['letti'] ?? 0 ) * $p['letti']
			+ $scritti * $p['scritti']
			+ $scritti_1h * $p['scritti_1h']
			+ (int) ( $token['out'] ?? 0 ) * $p['out'];
	}

	/**
	 * Compares PREZZI with the «$X / $Y» labels of Sabriel_Module_AI::MODELLI and MODELLI_ALTRI: a list of sentences, one
	 * for each model that is missing or has a different price, empty when everything matches. Whoever updates the prices
	 * can call it to know whether a piece was forgotten.
	 *
	 * @return string[]
	 */
	public static function controlla_listino() {
		$diversi = [];
		if ( ! class_exists( 'Sabriel_Module_AI' ) ) {
			return [ 'Sabriel_Module_AI' ];
		}
		$elenchi = [ Sabriel_Module_AI::MODELLI ];
		if ( defined( 'Sabriel_Module_AI::MODELLI_ALTRI' ) ) {
			$elenchi[] = Sabriel_Module_AI::MODELLI_ALTRI;
		}
		foreach ( $elenchi as $elenco ) {
			foreach ( $elenco as $motore => $modelli ) {
				foreach ( $modelli as $riga ) {
					$id = (string) $riga[0];
					if ( ! isset( self::PREZZI[ $motore ][ $id ] ) ) {
						$diversi[] = $motore . ' ' . $id . ': missing';
						continue;
					}
					if ( ! preg_match( '/^\$([0-9.]+) \/ \$([0-9.]+)$/', (string) $riga[2], $m ) ) {
						$diversi[] = $motore . ' ' . $id . ': price text not read';
						continue;
					}
					$in  = (int) round( (float) $m[1] * 1000 );
					$out = (int) round( (float) $m[2] * 1000 );
					if ( $in !== self::PREZZI[ $motore ][ $id ]['in'] || $out !== self::PREZZI[ $motore ][ $id ]['out'] ) {
						$diversi[] = $motore . ' ' . $id . ': ' . $riga[2] . ' different from ' . self::PREZZI[ $motore ][ $id ]['in'] . ' / ' . self::PREZZI[ $motore ][ $id ]['out'];
					}
				}
			}
		}
		return $diversi;
	}

	/*
	 * =====================================================================
	 * WRITING
	 * =====================================================================
	 */

	/** Today (Y-m-d) in the site time zone. */
	public static function oggi() {
		return wp_date( 'Y-m-d' );
	}

	/** A non-negative whole number written in digits, also above the largest integer of 32-bit PHP. */
	private static function cifre( $numero ) {
		if ( is_string( $numero ) && preg_match( '/^[0-9]{1,19}$/', $numero ) ) {
			return ltrim( $numero, '0' ) === '' ? '0' : ltrim( $numero, '0' );
		}
		if ( ! is_int( $numero ) && ! is_float( $numero ) ) {
			return '0';
		}
		return sprintf( '%.0F', max( 0, min( 9.0e18, (float) $numero ) ) );
	}

	/** A counter to add: an integer between 0 and 2 billion. */
	private static function piu( $valore ) {
		return (int) max( 0, min( 2000000000, (int) $valore ) );
	}

	/**
	 * Records ONE call to the engine (all its attempts together), with a single atomic statement. Called by
	 * Sabriel_AI_Provider::con_registro() when generate() ends. It never lets an error out.
	 *
	 * @param array $c fonte, motore, modello (the one used: kept here only when known), risposta (bool: some text
	 *                 arrived), errore ('' or one of TIPI_ERRORE), chiamate (HTTP calls made, retries included), tok_in,
	 *                 tok_cache_letti, tok_cache_scritti, tok_out, tok_pensiero, spesa_nano, senza_prezzo (bool), riprove,
	 *                 riprove_ok.
	 * @return bool True when the row was written.
	 */
	public static function registra( $c ) {
		try {
			if ( ! is_array( $c ) || ! self::pronta() ) {
				return false;
			}
			$motore = isset( $c['motore'] ) && in_array( $c['motore'], self::MOTORI, true ) ? $c['motore'] : '';
			if ( '' === $motore ) {
				return false;
			}
			$fonte   = isset( $c['fonte'] ) && in_array( $c['fonte'], self::FONTI, true ) ? $c['fonte'] : 'altro';
			$modello = self::modello_noto( $motore, isset( $c['modello'] ) ? $c['modello'] : '' );
			$errore  = isset( $c['errore'] ) ? (string) $c['errore'] : '';
			if ( '' !== $errore && ! in_array( $errore, self::TIPI_ERRORE, true ) ) {
				$errore = 'altro';
			}
			$n = [];
			foreach ( [ 'chiamate', 'tok_in', 'tok_cache_letti', 'tok_cache_scritti', 'tok_out', 'tok_pensiero', 'riprove', 'riprove_ok' ] as $k ) {
				$n[ $k ] = self::piu( isset( $c[ $k ] ) ? $c[ $k ] : 0 );
			}
			$n['risposte']     = ( ! empty( $c['risposta'] ) && '' === $errore ) ? 1 : 0;
			$n['senza_prezzo'] = ! empty( $c['senza_prezzo'] ) ? 1 : 0;
			$spesa             = self::cifre( isset( $c['spesa_nano'] ) ? $c['spesa_nano'] : 0 );
			$e                 = [];
			foreach ( self::TIPI_ERRORE as $tipo ) {
				$e[ $tipo ] = ( $tipo === $errore ) ? 1 : 0;
			}
			$giorno = self::oggi();

			global $wpdb;
			$sab_err  = '';
			$sab_muto = $wpdb->suppress_errors( true );
			try {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- adds to the counters of one row of the plugin's own table in a single atomic statement; nothing to cache.
				$wpdb->query(
					$wpdb->prepare(
						'INSERT INTO %i (giorno, fonte, motore, modello, risposte, chiamate, tok_in, tok_cache_letti, tok_cache_scritti, tok_out, tok_pensiero, spesa_nano, senza_prezzo, e_limite, e_sovraccarico, e_tempo, e_rete, e_credito, e_chiave, e_modello, e_permesso, e_gratuito, e_filtri, e_vuota, e_non_valida, e_altro, riprove, riprove_ok)
						VALUES (%s, %s, %s, %s, %d, %d, %d, %d, %d, %d, %d, CAST(%s AS UNSIGNED), %d, %d, %d, %d, %d, %d, %d, %d, %d, %d, %d, %d, %d, %d, %d, %d)
						ON DUPLICATE KEY UPDATE risposte = risposte + %d, chiamate = chiamate + %d, tok_in = tok_in + %d, tok_cache_letti = tok_cache_letti + %d, tok_cache_scritti = tok_cache_scritti + %d, tok_out = tok_out + %d, tok_pensiero = tok_pensiero + %d, spesa_nano = spesa_nano + CAST(%s AS UNSIGNED), senza_prezzo = senza_prezzo + %d, e_limite = e_limite + %d, e_sovraccarico = e_sovraccarico + %d, e_tempo = e_tempo + %d, e_rete = e_rete + %d, e_credito = e_credito + %d, e_chiave = e_chiave + %d, e_modello = e_modello + %d, e_permesso = e_permesso + %d, e_gratuito = e_gratuito + %d, e_filtri = e_filtri + %d, e_vuota = e_vuota + %d, e_non_valida = e_non_valida + %d, e_altro = e_altro + %d, riprove = riprove + %d, riprove_ok = riprove_ok + %d',
						self::nome_tabella(),
						$giorno,
						$fonte,
						$motore,
						$modello,
						$n['risposte'],
						$n['chiamate'],
						$n['tok_in'],
						$n['tok_cache_letti'],
						$n['tok_cache_scritti'],
						$n['tok_out'],
						$n['tok_pensiero'],
						$spesa,
						$n['senza_prezzo'],
						$e['limite'],
						$e['sovraccarico'],
						$e['tempo'],
						$e['rete'],
						$e['credito'],
						$e['chiave'],
						$e['modello'],
						$e['permesso'],
						$e['gratuito'],
						$e['filtri'],
						$e['vuota'],
						$e['non_valida'],
						$e['altro'],
						$n['riprove'],
						$n['riprove_ok'],
						$n['risposte'],
						$n['chiamate'],
						$n['tok_in'],
						$n['tok_cache_letti'],
						$n['tok_cache_scritti'],
						$n['tok_out'],
						$n['tok_pensiero'],
						$spesa,
						$n['senza_prezzo'],
						$e['limite'],
						$e['sovraccarico'],
						$e['tempo'],
						$e['rete'],
						$e['credito'],
						$e['chiave'],
						$e['modello'],
						$e['permesso'],
						$e['gratuito'],
						$e['filtri'],
						$e['vuota'],
						$e['non_valida'],
						$e['altro'],
						$n['riprove'],
						$n['riprove_ok']
					)
				);
				$sab_err = $wpdb->last_error;
			} finally {
				$wpdb->suppress_errors( $sab_muto );
			}
			if ( '' !== $sab_err ) {
				if ( self::manca_la_tabella( $sab_err ) ) {
					self::guasto();
				}
				return false;
			}
			self::$spesa_mese = [];

			/* The details of the last call, for the AI Engine page: only numbers and words from closed lists. */
			update_option(
				self::OPZIONE_ULTIMA,
				[
					'v'                 => 1,
					'quando'            => time(),
					'fonte'             => $fonte,
					'motore'            => $motore,
					'modello'           => $modello,
					'esito'             => '' === $errore ? 'ok' : $errore,
					'chiamate'          => $n['chiamate'],
					'tok_in'            => $n['tok_in'],
					'tok_cache_letti'   => $n['tok_cache_letti'],
					'tok_cache_scritti' => $n['tok_cache_scritti'],
					'tok_out'           => $n['tok_out'],
					'tok_pensiero'      => $n['tok_pensiero'],
					'spesa_nano'        => $spesa,
					'prezzo_noto'       => 0 === $n['senza_prezzo'] && null !== self::prezzo( $motore, $modello ),
				],
				false
			);

			if ( '0' !== $spesa ) {
				self::controlla_budget();
			}
			return true;
		} catch ( Throwable $e ) {
			return false;
		}
	}

	/**
	 * Adds the visitor figures of the chat to today's «limiti» row, with a single atomic statement. Called by the chat
	 * route. One row per day, updated: no new row per request. It never lets an error out.
	 *
	 * @param array $voci name from VOCI_VISITATORI => how much to add.
	 * @return bool
	 */
	public static function conta_visitatori( $voci ) {
		try {
			if ( ! is_array( $voci ) || ! self::pronta() ) {
				return false;
			}
			$v      = [];
			$totale = 0;
			foreach ( self::VOCI_VISITATORI as $voce ) {
				$v[ $voce ] = self::piu( isset( $voci[ $voce ] ) ? $voci[ $voce ] : 0 );
				$totale    += $v[ $voce ];
			}
			if ( 0 === $totale ) {
				return false;
			}
			global $wpdb;
			$sab_err  = '';
			$sab_muto = $wpdb->suppress_errors( true );
			try {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- adds to the visitor counters of one row of the plugin's own table in a single atomic statement; nothing to cache.
				$wpdb->query(
					$wpdb->prepare(
						'INSERT INTO %i (giorno, fonte, motore, modello, v_scambi, v_blocchi_visitatore, v_blocchi_sito, v_blocchi_pdf, v_blocchi_budget, v_rifiutate, v_restituiti)
						VALUES (%s, %s, %s, %s, %d, %d, %d, %d, %d, %d, %d)
						ON DUPLICATE KEY UPDATE v_scambi = v_scambi + %d, v_blocchi_visitatore = v_blocchi_visitatore + %d, v_blocchi_sito = v_blocchi_sito + %d, v_blocchi_pdf = v_blocchi_pdf + %d, v_blocchi_budget = v_blocchi_budget + %d, v_rifiutate = v_rifiutate + %d, v_restituiti = v_restituiti + %d',
						self::nome_tabella(),
						self::oggi(),
						self::RIGA_LIMITI,
						'',
						'',
						$v['scambi'],
						$v['blocchi_visitatore'],
						$v['blocchi_sito'],
						$v['blocchi_pdf'],
						$v['blocchi_budget'],
						$v['rifiutate'],
						$v['restituiti'],
						$v['scambi'],
						$v['blocchi_visitatore'],
						$v['blocchi_sito'],
						$v['blocchi_pdf'],
						$v['blocchi_budget'],
						$v['rifiutate'],
						$v['restituiti']
					)
				);
				$sab_err = $wpdb->last_error;
			} finally {
				$wpdb->suppress_errors( $sab_muto );
			}
			if ( '' !== $sab_err ) {
				if ( self::manca_la_tabella( $sab_err ) ) {
					self::guasto();
				}
				return false;
			}
			return true;
		} catch ( Throwable $e ) {
			return false;
		}
	}

	/*
	 * =====================================================================
	 * MONTHLY BUDGET
	 * =====================================================================
	 * The owner writes in the AI Engine page how many dollars a month they want to spend at most (setting
	 * «budget_ai_mensile», empty or 0 = off). After every call with a cost the month is checked (site time zone): at 50,
	 * 75, 90 and 100% ONE email is sent, to the same address as the alert of the hourly chat ceiling. Who sends the email
	 * is decided by a «soglia» row of the table, written with INSERT IGNORE: it succeeds for one request only, so two
	 * messages arriving together do not send two emails. The row also carries the budget: when the owner changes it, the
	 * thresholds of the new budget alert again. The alerts only inform: the chat keeps answering.
	 */

	/**
	 * The monthly budget in nano-dollars, 0 when off.
	 *
	 * @return int|float
	 */
	public static function budget_nano() {
		$v = Sabriel_Base::get( 'budget_ai_mensile', '' );
		if ( ! is_scalar( $v ) ) {
			return 0;
		}
		$v = str_replace( ',', '.', trim( (string) $v, " \t\n\r\0\x0B" ) );
		if ( '' === $v || ! is_numeric( $v ) ) {
			return 0;
		}
		$usd = (float) $v;
		if ( ! ( $usd > 0 ) ) {
			return 0;
		}
		$nano = round( min( $usd, self::BUDGET_MASSIMO_USD ) * 1000000000 );
		return PHP_INT_SIZE >= 8 ? (int) $nano : $nano;
	}

	/** The current month (Y-m) in the site time zone. */
	public static function mese() {
		return wp_date( 'Y-m' );
	}

	/** The first and the last day (Y-m-d) of a month written Y-m; null when it is not a month. */
	private static function giorni_del_mese( $mese ) {
		if ( ! is_string( $mese ) || ! preg_match( '/^(\d{4})-(0[1-9]|1[0-2])$/', $mese, $m ) ) {
			return null;
		}
		$ultimo = (int) gmdate( 't', gmmktime( 0, 0, 0, (int) $m[2], 1, (int) $m[1] ) );
		return [ $mese . '-01', $mese . '-' . sprintf( '%02d', $ultimo ) ];
	}

	/**
	 * The estimated cost of a month (all sources), in nano-dollars. One read per request.
	 *
	 * @param string|null $mese Y-m, empty = the current month.
	 * @return int|float
	 */
	public static function spesa_del_mese( $mese = null ) {
		try {
			$mese   = ( null === $mese || '' === $mese ) ? self::mese() : (string) $mese;
			$giorni = self::giorni_del_mese( $mese );
			if ( null === $giorni || ! self::pronta() ) {
				return 0;
			}
			if ( isset( self::$spesa_mese[ $mese ] ) ) {
				return self::$spesa_mese[ $mese ];
			}
			global $wpdb;
			$sab_somma = 0;
			$sab_err   = '';
			$sab_muto  = $wpdb->suppress_errors( true );
			try {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- sums the month's cost from the plugin's own table; the value must be current (budget alerts), and it is read once per request.
				$sab_somma = $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(spesa_nano), 0) FROM %i WHERE giorno BETWEEN %s AND %s AND fonte NOT IN (%s, %s)', self::nome_tabella(), $giorni[0], $giorni[1], self::RIGA_LIMITI, self::RIGA_SOGLIA ) );
				$sab_err   = $wpdb->last_error;
			} finally {
				$wpdb->suppress_errors( $sab_muto );
			}
			if ( '' !== $sab_err ) {
				return 0;
			}
			self::$spesa_mese[ $mese ] = is_numeric( $sab_somma ) ? $sab_somma + 0 : 0;
			return self::$spesa_mese[ $mese ];
		} catch ( Throwable $e ) {
			return 0;
		}
	}

	/**
	 * After a call with a cost: when the month has passed a budget threshold that has not alerted yet, it marks it and
	 * sends ONE email (for the highest threshold just passed). See the comment above.
	 */
	private static function controlla_budget() {
		$budget = self::budget_nano();
		if ( ! ( $budget > 0 ) ) {
			return;
		}
		$mese    = self::mese();
		$spesa   = self::spesa_del_mese( $mese );
		$passate = [];
		foreach ( self::SOGLIE as $soglia ) {
			if ( $spesa * 100 >= $budget * $soglia ) {
				$passate[] = $soglia;
			}
		}
		if ( ! $passate ) {
			return;
		}
		/* (review) The thresholds already notified this month, with this budget, are not written again at every call:
		   one read instead of an empty write per threshold. The write that is left is still INSERT IGNORE, so two
		   requests at the same time still send only one email. */
		$passate = array_values( array_diff( $passate, array_keys( self::soglie_avvisate( $mese ) ) ) );
		if ( ! $passate ) {
			return;
		}
		$giorni = self::giorni_del_mese( $mese );
		if ( null === $giorni ) {
			return;
		}
		global $wpdb;
		$prese    = [];
		$sab_muto = $wpdb->suppress_errors( true );
		try {
			foreach ( $passate as $soglia ) {
				/* INSERT IGNORE: the row is written by one request only. «chiamate» holds the moment of the alert. */
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- writes the alert row in the plugin's own table: it must succeed for one request only, so it has to go to the database.
				$sab_fatte = $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (giorno, fonte, motore, modello, chiamate) VALUES (%s, %s, %s, %s, %d)', self::nome_tabella(), $giorni[0], self::RIGA_SOGLIA, (string) $soglia, self::cifre( $budget ), time() ) );
				if ( 1 === (int) $sab_fatte ) {
					$prese[] = $soglia;
				}
			}
		} finally {
			$wpdb->suppress_errors( $sab_muto );
		}
		if ( $prese ) {
			self::avvisa_budget( max( $prese ), $spesa, $budget );
		}
	}

	/**
	 * The email to the owner for a budget threshold, to the same address as the alert of the hourly chat ceiling.
	 *
	 * @param int       $soglia 50, 75, 90 or 100.
	 * @param int|float $spesa  Estimated cost of the month, in nano-dollars.
	 * @param int|float $budget Monthly budget, in nano-dollars.
	 */
	private static function avvisa_budget( $soglia, $spesa, $budget ) {
		$sab_a = class_exists( 'Sabriel_Module_Settings' ) ? Sabriel_Module_Settings::get( 'support_email' ) : '';
		$sab_a = $sab_a ? $sab_a : get_option( 'admin_email' );
		if ( ! $sab_a || ! is_email( $sab_a ) ) {
			return;
		}
		$sab_testo = sprintf(
			/* translators: 1: site address (domain), 2: percentage reached, a number without the sign; 3: estimated cost of the month, e.g. $7.52; 4: monthly budget, e.g. $10.00 */
			__( 'This month the AI engine of %1$s has reached %2$d%% of the budget you chose: estimated cost %3$s out of %4$s. The estimate uses the tokens reported by the provider and the full list price of the model: the real bill is the one in your provider account. You can change the budget in Sabriel AI, AI Engine.', 'sabriel-ai' ),
			(string) wp_parse_url( home_url(), PHP_URL_HOST ),
			(int) $soglia,
			self::formatta_usd( $spesa ),
			self::formatta_usd( $budget )
		);
		wp_mail(
			$sab_a,
			sprintf(
				/* translators: %d: percentage reached, a number without the sign */
				__( 'Sabriel AI: the AI engine has reached %d%% of the monthly budget', 'sabriel-ai' ),
				(int) $soglia
			),
			$sab_testo
		);
	}

	/*
	 * =====================================================================
	 * READING (for the AI Engine page)
	 * =====================================================================
	 * Dates are days Y-m-d in the site time zone, both ends included; an empty date sets no limit on that side.
	 * Every function returns ready numbers (integers; the cost in nano-dollars, to pass to formatta_usd()) and never
	 * lets an error out: without the table it returns zeros or empty lists.
	 */

	/** Is the table there and readable? */
	public static function disponibile() {
		return self::pronta();
	}

	/** A row of sums all at zero, in the shape returned by somme() and the others. */
	public static function somme_vuote() {
		$s = [];
		foreach ( self::CONTATORI as $k ) {
			$s[ $k ] = 0;
		}
		$s['spesa_nano'] = 0;
		$s['errori']     = [];
		foreach ( self::TIPI_ERRORE as $tipo ) {
			$s['errori'][ $tipo ] = 0;
		}
		$s['errori_totale'] = 0;
		return $s;
	}

	/** From a row read from the database to the shape of somme_vuote(). */
	private static function riga_di_somme( $riga ) {
		$s = self::somme_vuote();
		if ( ! is_array( $riga ) ) {
			return $s;
		}
		foreach ( self::CONTATORI as $k ) {
			$s[ $k ] = isset( $riga[ $k ] ) && is_numeric( $riga[ $k ] ) ? $riga[ $k ] + 0 : 0;
		}
		$s['spesa_nano'] = isset( $riga['spesa_nano'] ) && is_numeric( $riga['spesa_nano'] ) ? $riga['spesa_nano'] + 0 : 0;
		foreach ( self::TIPI_ERRORE as $tipo ) {
			$s['errori'][ $tipo ] = isset( $riga[ 'e_' . $tipo ] ) && is_numeric( $riga[ 'e_' . $tipo ] ) ? $riga[ 'e_' . $tipo ] + 0 : 0;
			$s['errori_totale']  += $s['errori'][ $tipo ];
		}
		return $s;
	}

	/** A valid Y-m-d date, or the fallback. */
	private static function data( $giorno, $ripiego ) {
		return ( is_string( $giorno ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $giorno ) ) ? $giorno : $ripiego;
	}

	/**
	 * The usage rows summed, grouped by day, source or model (or all together).
	 *
	 * @param string $gruppo  '' (one row), 'giorno', 'fonte' or 'modello'.
	 * @param string $dal     First day, '' = from the beginning.
	 * @param string $al      Last day, '' = until today.
	 * @param array  $filtri  fonte, motore, modello (optional; modello '' = only the custom models).
	 * @return array Database rows, each as a list name => value.
	 */
	private static function leggi_somme( $gruppo, $dal, $al, $filtri ) {
		if ( ! self::pronta() ) {
			return [];
		}
		$dal     = self::data( $dal, '1000-01-01' );
		$al      = self::data( $al, '9999-12-31' );
		$filtri  = is_array( $filtri ) ? $filtri : [];
		$fonte   = isset( $filtri['fonte'] ) && is_string( $filtri['fonte'] ) ? $filtri['fonte'] : '';
		$motore  = isset( $filtri['motore'] ) && is_string( $filtri['motore'] ) ? $filtri['motore'] : '';
		$modello = isset( $filtri['modello'] ) && is_string( $filtri['modello'] ) ? $filtri['modello'] : '';
		$con_mod = isset( $filtri['modello'] ) && is_string( $filtri['modello'] ) ? 1 : 0;
		global $wpdb;
		$sab_tab  = self::nome_tabella();
		$righe    = [];
		$sab_muto = $wpdb->suppress_errors( true );
		try {
			if ( 'giorno' === $gruppo ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- sums of the counters of the plugin's own table for the admin page, with a prepared query; no WordPress function can do them.
				$righe = $wpdb->get_results( $wpdb->prepare( 'SELECT giorno, SUM(risposte) AS risposte, SUM(chiamate) AS chiamate, SUM(tok_in) AS tok_in, SUM(tok_cache_letti) AS tok_cache_letti, SUM(tok_cache_scritti) AS tok_cache_scritti, SUM(tok_out) AS tok_out, SUM(tok_pensiero) AS tok_pensiero, SUM(spesa_nano) AS spesa_nano, SUM(senza_prezzo) AS senza_prezzo, SUM(e_limite) AS e_limite, SUM(e_sovraccarico) AS e_sovraccarico, SUM(e_tempo) AS e_tempo, SUM(e_rete) AS e_rete, SUM(e_credito) AS e_credito, SUM(e_chiave) AS e_chiave, SUM(e_modello) AS e_modello, SUM(e_permesso) AS e_permesso, SUM(e_gratuito) AS e_gratuito, SUM(e_filtri) AS e_filtri, SUM(e_vuota) AS e_vuota, SUM(e_non_valida) AS e_non_valida, SUM(e_altro) AS e_altro, SUM(riprove) AS riprove, SUM(riprove_ok) AS riprove_ok FROM %i WHERE giorno BETWEEN %s AND %s AND fonte NOT IN (%s, %s) AND (%s = %s OR fonte = %s) AND (%s = %s OR motore = %s) AND (%d = 0 OR modello = %s) GROUP BY giorno ORDER BY giorno', $sab_tab, $dal, $al, self::RIGA_LIMITI, self::RIGA_SOGLIA, $fonte, '', $fonte, $motore, '', $motore, $con_mod, $modello ), 'ARRAY_A' );
			} elseif ( 'fonte' === $gruppo ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- sums of the counters of the plugin's own table for the admin page, with a prepared query; no WordPress function can do them.
				$righe = $wpdb->get_results( $wpdb->prepare( 'SELECT fonte, SUM(risposte) AS risposte, SUM(chiamate) AS chiamate, SUM(tok_in) AS tok_in, SUM(tok_cache_letti) AS tok_cache_letti, SUM(tok_cache_scritti) AS tok_cache_scritti, SUM(tok_out) AS tok_out, SUM(tok_pensiero) AS tok_pensiero, SUM(spesa_nano) AS spesa_nano, SUM(senza_prezzo) AS senza_prezzo, SUM(e_limite) AS e_limite, SUM(e_sovraccarico) AS e_sovraccarico, SUM(e_tempo) AS e_tempo, SUM(e_rete) AS e_rete, SUM(e_credito) AS e_credito, SUM(e_chiave) AS e_chiave, SUM(e_modello) AS e_modello, SUM(e_permesso) AS e_permesso, SUM(e_gratuito) AS e_gratuito, SUM(e_filtri) AS e_filtri, SUM(e_vuota) AS e_vuota, SUM(e_non_valida) AS e_non_valida, SUM(e_altro) AS e_altro, SUM(riprove) AS riprove, SUM(riprove_ok) AS riprove_ok FROM %i WHERE giorno BETWEEN %s AND %s AND fonte NOT IN (%s, %s) AND (%s = %s OR fonte = %s) AND (%s = %s OR motore = %s) AND (%d = 0 OR modello = %s) GROUP BY fonte ORDER BY fonte', $sab_tab, $dal, $al, self::RIGA_LIMITI, self::RIGA_SOGLIA, $fonte, '', $fonte, $motore, '', $motore, $con_mod, $modello ), 'ARRAY_A' );
			} elseif ( 'modello' === $gruppo ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- sums of the counters of the plugin's own table for the admin page, with a prepared query; no WordPress function can do them.
				$righe = $wpdb->get_results( $wpdb->prepare( 'SELECT motore, modello, SUM(risposte) AS risposte, SUM(chiamate) AS chiamate, SUM(tok_in) AS tok_in, SUM(tok_cache_letti) AS tok_cache_letti, SUM(tok_cache_scritti) AS tok_cache_scritti, SUM(tok_out) AS tok_out, SUM(tok_pensiero) AS tok_pensiero, SUM(spesa_nano) AS spesa_nano, SUM(senza_prezzo) AS senza_prezzo, SUM(e_limite) AS e_limite, SUM(e_sovraccarico) AS e_sovraccarico, SUM(e_tempo) AS e_tempo, SUM(e_rete) AS e_rete, SUM(e_credito) AS e_credito, SUM(e_chiave) AS e_chiave, SUM(e_modello) AS e_modello, SUM(e_permesso) AS e_permesso, SUM(e_gratuito) AS e_gratuito, SUM(e_filtri) AS e_filtri, SUM(e_vuota) AS e_vuota, SUM(e_non_valida) AS e_non_valida, SUM(e_altro) AS e_altro, SUM(riprove) AS riprove, SUM(riprove_ok) AS riprove_ok FROM %i WHERE giorno BETWEEN %s AND %s AND fonte NOT IN (%s, %s) AND (%s = %s OR fonte = %s) AND (%s = %s OR motore = %s) AND (%d = 0 OR modello = %s) GROUP BY motore, modello ORDER BY motore, modello', $sab_tab, $dal, $al, self::RIGA_LIMITI, self::RIGA_SOGLIA, $fonte, '', $fonte, $motore, '', $motore, $con_mod, $modello ), 'ARRAY_A' );
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- sums of the counters of the plugin's own table for the admin page, with a prepared query; no WordPress function can do them.
				$righe = $wpdb->get_results( $wpdb->prepare( 'SELECT SUM(risposte) AS risposte, SUM(chiamate) AS chiamate, SUM(tok_in) AS tok_in, SUM(tok_cache_letti) AS tok_cache_letti, SUM(tok_cache_scritti) AS tok_cache_scritti, SUM(tok_out) AS tok_out, SUM(tok_pensiero) AS tok_pensiero, SUM(spesa_nano) AS spesa_nano, SUM(senza_prezzo) AS senza_prezzo, SUM(e_limite) AS e_limite, SUM(e_sovraccarico) AS e_sovraccarico, SUM(e_tempo) AS e_tempo, SUM(e_rete) AS e_rete, SUM(e_credito) AS e_credito, SUM(e_chiave) AS e_chiave, SUM(e_modello) AS e_modello, SUM(e_permesso) AS e_permesso, SUM(e_gratuito) AS e_gratuito, SUM(e_filtri) AS e_filtri, SUM(e_vuota) AS e_vuota, SUM(e_non_valida) AS e_non_valida, SUM(e_altro) AS e_altro, SUM(riprove) AS riprove, SUM(riprove_ok) AS riprove_ok FROM %i WHERE giorno BETWEEN %s AND %s AND fonte NOT IN (%s, %s) AND (%s = %s OR fonte = %s) AND (%s = %s OR motore = %s) AND (%d = 0 OR modello = %s)', $sab_tab, $dal, $al, self::RIGA_LIMITI, self::RIGA_SOGLIA, $fonte, '', $fonte, $motore, '', $motore, $con_mod, $modello ), 'ARRAY_A' );
			}
		} finally {
			$wpdb->suppress_errors( $sab_muto );
		}
		return is_array( $righe ) ? $righe : [];
	}

	/**
	 * All the usage of a period summed in one row.
	 *
	 * @param string $dal    First day (Y-m-d), '' = from the beginning.
	 * @param string $al     Last day (Y-m-d), '' = until today.
	 * @param array  $filtri Optional: fonte (one of FONTI), motore, modello ('' = only the custom models).
	 * @return array risposte, chiamate, tok_in, tok_cache_letti, tok_cache_scritti, tok_out (reasoning included),
	 *               tok_pensiero, senza_prezzo, riprove, riprove_ok, spesa_nano, errori [ type => how many ], errori_totale.
	 */
	public static function somme( $dal = '', $al = '', $filtri = [] ) {
		try {
			$righe = self::leggi_somme( '', $dal, $al, $filtri );
			return self::riga_di_somme( isset( $righe[0] ) ? $righe[0] : null );
		} catch ( Throwable $e ) {
			return self::somme_vuote();
		}
	}

	/**
	 * The usage day by day (only the days with something), oldest first.
	 *
	 * @param string $dal    First day.
	 * @param string $al     Last day.
	 * @param array  $filtri As in somme().
	 * @return array day Y-m-d => row as in somme().
	 */
	public static function per_giorno( $dal = '', $al = '', $filtri = [] ) {
		try {
			$out = [];
			foreach ( self::leggi_somme( 'giorno', $dal, $al, $filtri ) as $riga ) {
				$out[ (string) $riga['giorno'] ] = self::riga_di_somme( $riga );
			}
			return $out;
		} catch ( Throwable $e ) {
			return [];
		}
	}

	/**
	 * The usage by source of the call.
	 *
	 * @param string $dal    First day.
	 * @param string $al     Last day.
	 * @param array  $filtri As in somme().
	 * @return array fonte (one of FONTI) => row as in somme().
	 */
	public static function per_fonte( $dal = '', $al = '', $filtri = [] ) {
		try {
			$out = [];
			foreach ( self::leggi_somme( 'fonte', $dal, $al, $filtri ) as $riga ) {
				$out[ (string) $riga['fonte'] ] = self::riga_di_somme( $riga );
			}
			return $out;
		} catch ( Throwable $e ) {
			return [];
		}
	}

	/**
	 * The usage by engine and model.
	 *
	 * @param string $dal    First day.
	 * @param string $al     Last day.
	 * @param array  $filtri As in somme().
	 * @return array List of rows as in somme(), each with motore, modello ('' = custom model) and prezzo_noto (bool) added.
	 */
	public static function per_modello( $dal = '', $al = '', $filtri = [] ) {
		try {
			$out = [];
			foreach ( self::leggi_somme( 'modello', $dal, $al, $filtri ) as $riga ) {
				$s                = self::riga_di_somme( $riga );
				$s['motore']      = (string) $riga['motore'];
				$s['modello']     = (string) $riga['modello'];
				$s['prezzo_noto'] = null !== self::prezzo( $s['motore'], $s['modello'] );
				$out[]            = $s;
			}
			return $out;
		} catch ( Throwable $e ) {
			return [];
		}
	}

	/** The visitor figures all at zero. */
	public static function limiti_vuoti() {
		$v = [];
		foreach ( self::VOCI_VISITATORI as $voce ) {
			$v[ $voce ] = 0;
		}
		return $v;
	}

	/**
	 * The visitor figures of the chat in a period: scambi (messages passed to the engine), blocchi_visitatore (the
	 * visitor's message limit), blocchi_sito (hourly ceiling of the site), blocchi_pdf (PDFs of the day), blocchi_budget
	 * (always 0 in this edition), rifiutate (requests that were not a message), restituiti (messages given back to the
	 * visitor because the engine refused without charging). The visitor and site blocks are also counted among the
	 * «blocked attempts» of the Dashboard: do not add them to those.
	 *
	 * @param string $dal        First day.
	 * @param string $al         Last day.
	 * @param bool   $per_giorno True: one row per day (day => figures) instead of the sum.
	 * @return array
	 */
	public static function limiti( $dal = '', $al = '', $per_giorno = false ) {
		try {
			if ( ! self::pronta() ) {
				return $per_giorno ? [] : self::limiti_vuoti();
			}
			global $wpdb;
			$righe    = [];
			$sab_muto = $wpdb->suppress_errors( true );
			try {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- visitor counters from the plugin's own table for the admin page, with a prepared query.
				$righe = $wpdb->get_results( $wpdb->prepare( 'SELECT giorno, v_scambi, v_blocchi_visitatore, v_blocchi_sito, v_blocchi_pdf, v_blocchi_budget, v_rifiutate, v_restituiti FROM %i WHERE giorno BETWEEN %s AND %s AND fonte = %s ORDER BY giorno', self::nome_tabella(), self::data( $dal, '1000-01-01' ), self::data( $al, '9999-12-31' ), self::RIGA_LIMITI ), 'ARRAY_A' );
			} finally {
				$wpdb->suppress_errors( $sab_muto );
			}
			$somma  = self::limiti_vuoti();
			$giorni = [];
			foreach ( is_array( $righe ) ? $righe : [] as $riga ) {
				$g = self::limiti_vuoti();
				foreach ( self::VOCI_VISITATORI as $voce ) {
					$g[ $voce ]      = isset( $riga[ 'v_' . $voce ] ) && is_numeric( $riga[ 'v_' . $voce ] ) ? $riga[ 'v_' . $voce ] + 0 : 0;
					$somma[ $voce ] += $g[ $voce ];
				}
				$giorni[ (string) $riga['giorno'] ] = $g;
			}
			return $per_giorno ? $giorni : $somma;
		} catch ( Throwable $e ) {
			return $per_giorno ? [] : self::limiti_vuoti();
		}
	}

	/**
	 * The details of the last call to the engine, checked again field by field, or null when there is none.
	 *
	 * @return array|null quando (timestamp), fonte, motore, modello ('' = custom), esito ('ok' or an error type),
	 *                    chiamate, tok_in, tok_cache_letti, tok_cache_scritti, tok_out, tok_pensiero, spesa_nano,
	 *                    prezzo_noto (bool: false = cost not estimable).
	 */
	public static function ultima() {
		try {
			$r = get_option( self::OPZIONE_ULTIMA, null );
			if ( ! is_array( $r ) || ! isset( $r['quando'], $r['fonte'], $r['motore'], $r['esito'] )
				|| ! in_array( $r['fonte'], self::FONTI, true ) || ! in_array( $r['motore'], self::MOTORI, true )
				|| ( 'ok' !== $r['esito'] && ! in_array( $r['esito'], self::TIPI_ERRORE, true ) ) ) {
				return null;
			}
			$out = [
				'quando'  => max( 0, (int) $r['quando'] ),
				'fonte'   => $r['fonte'],
				'motore'  => $r['motore'],
				'modello' => self::modello_noto( $r['motore'], isset( $r['modello'] ) && is_string( $r['modello'] ) ? $r['modello'] : '' ),
				'esito'   => $r['esito'],
			];
			foreach ( [ 'chiamate', 'tok_in', 'tok_cache_letti', 'tok_cache_scritti', 'tok_out', 'tok_pensiero' ] as $k ) {
				$out[ $k ] = self::piu( isset( $r[ $k ] ) && is_numeric( $r[ $k ] ) ? $r[ $k ] : 0 );
			}
			$out['spesa_nano']  = self::cifre( isset( $r['spesa_nano'] ) ? $r['spesa_nano'] : 0 ) + 0;
			$out['prezzo_noto'] = ! empty( $r['prezzo_noto'] );
			return $out;
		} catch ( Throwable $e ) {
			return null;
		}
	}

	/**
	 * The budget thresholds that have already alerted in a month, for the current budget.
	 *
	 * @param string|null $mese Y-m, empty = the current month.
	 * @return array threshold (50, 75, 90, 100) => moment of the alert (timestamp).
	 */
	public static function soglie_avvisate( $mese = null ) {
		try {
			$giorni = self::giorni_del_mese( ( null === $mese || '' === $mese ) ? self::mese() : (string) $mese );
			$budget = self::budget_nano();
			if ( null === $giorni || ! ( $budget > 0 ) || ! self::pronta() ) {
				return [];
			}
			global $wpdb;
			$righe    = [];
			$sab_muto = $wpdb->suppress_errors( true );
			try {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- budget alerts already sent, from the plugin's own table, with a prepared query.
				$righe = $wpdb->get_results( $wpdb->prepare( 'SELECT motore, chiamate FROM %i WHERE giorno = %s AND fonte = %s AND modello = %s', self::nome_tabella(), $giorni[0], self::RIGA_SOGLIA, self::cifre( $budget ) ), 'ARRAY_A' );
			} finally {
				$wpdb->suppress_errors( $sab_muto );
			}
			$out = [];
			foreach ( is_array( $righe ) ? $righe : [] as $riga ) {
				if ( in_array( (int) $riga['motore'], self::SOGLIE, true ) ) {
					$out[ (int) $riga['motore'] ] = (int) $riga['chiamate'];
				}
			}
			ksort( $out );
			return $out;
		} catch ( Throwable $e ) {
			return [];
		}
	}

	/**
	 * The state of the budget of the current month, ready for the page.
	 *
	 * @return array attivo (bool), budget_nano, mese (Y-m), spesa_nano, percento (integer, also above 100), soglie (as in
	 *               soglie_avvisate()), soglia (the highest already alerted, 0 when none).
	 */
	public static function budget() {
		$out = [
			'attivo'      => false,
			'budget_nano' => 0,
			'mese'        => '',
			'spesa_nano'  => 0,
			'percento'    => 0,
			'soglie'      => [],
			'soglia'      => 0,
		];
		try {
			$out['mese']        = self::mese();
			$out['spesa_nano']  = self::spesa_del_mese( $out['mese'] );
			$out['budget_nano'] = self::budget_nano();
			$out['attivo']      = $out['budget_nano'] > 0;
			if ( $out['attivo'] ) {
				$out['percento'] = (int) floor( $out['spesa_nano'] * 100 / $out['budget_nano'] );
				$out['soglie']   = self::soglie_avvisate( $out['mese'] );
				$out['soglia']   = $out['soglie'] ? max( array_keys( $out['soglie'] ) ) : 0;
			}
		} catch ( Throwable $e ) {
			return $out;
		}
		return $out;
	}

	/**
	 * From nano-dollars to dollars (a decimal number, only to show it).
	 *
	 * @param int|float|string $nano Nano-dollars.
	 * @return float
	 */
	public static function usd( $nano ) {
		return is_numeric( $nano ) ? max( 0, (float) $nano ) / 1000000000 : 0.0;
	}

	/**
	 * A cost in nano-dollars written for the owner: «$12.34», and under ten cents «$0.0042» (four decimals), with the
	 * separators of the admin language.
	 *
	 * @param int|float|string $nano Nano-dollars.
	 * @return string
	 */
	public static function formatta_usd( $nano ) {
		$usd = self::usd( $nano );
		$dec = ( $usd > 0 && $usd < 0.1 ) ? 4 : 2;
		return '$' . number_format_i18n( $usd, $dec );
	}
}
