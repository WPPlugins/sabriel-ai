<?php
/**
 * Sabriel AI: the plugin's own memory in the database, outside the object cache.
 *
 * @package Sabriel_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * (fix 4, November 2026) LIMITS, LOCK-OUTS AND PROOFS IN THE DATABASE, NOT IN THE CACHE.
 * On a site with an external object cache (Memcached or Redis, for example through a caching plugin on shared
 * hosting) WordPress transients do not live in the database: they live ONLY in that cache, which can throw them
 * away whenever it wants (memory full, «Flush all», durations over 30 days that Memcached reads as a date in 1970).
 * For a cache that is fine: it is rebuilt. For a counter it is not: with the object cache on, the chat limit of
 * the visitor could start again from zero at any moment, and every message is a paid call to the AI engine.
 * The things that must last as long as promised live here: the limit counters and the proofs the plugin reads
 * back later. One row per key, with its expiry; reads and writes always go to the database, never to the object
 * cache, so two requests always see the same value.
 * The value is stored as in wp_options (maybe_serialize): readers get what get_transient() gave them on a site
 * without an object cache, that is numbers as text and lists as lists.
 * The table, its name and its two options are the same in every edition of Sabriel AI: a site that moves from one
 * edition to another keeps using the same table.
 * SAFETY EXIT: if the table is missing and cannot be created (hosting that does not allow creating tables) the
 * transients are used, as before this version, and the table is tried again one hour later. It must never stop
 * the chat: do not turn it into an error.
 * Real caches (texts already prepared, engine profiles, lists) stay transients: they do not belong here.
 * The table is removed in uninstall.php (see disinstalla()).
 */
class Sabriel_Memoria {

	const TABELLA         = 'sabriel_memoria';
	const DB_VERSIONE     = 1;
	const OPZIONE_VER     = 'sabriel_memoria_db_ver';
	const OPZIONE_RIPROVA = 'sabriel_memoria_riprova';
	const PULIZIA_LOTTO   = 1000;
	const PULIZIA_GIRI    = 50;

	/** @var bool|null For this request: table ready (true), not available (false), not checked yet (null). */
	private static $pronta = null;

	public static function nome_tabella() {
		global $wpdb;
		return $wpdb->prefix . self::TABELLA;
	}

	/**
	 * Is the table there, in the right version? It costs one option read (already loaded with the others: it is
	 * saved with autoload). When it is missing it tries to create it, at most once an hour: a plugin update does not
	 * go through activation.
	 *
	 * @return bool
	 */
	public static function pronta() {
		if ( null === self::$pronta ) {
			self::$pronta = ( (int) get_option( self::OPZIONE_VER, 0 ) === self::DB_VERSIONE ) ? true : self::crea_tabella();
		}
		return self::$pronta;
	}

	/**
	 * Creates (or updates) the table. The version number is saved ONLY when the table really exists: dbDelta does not
	 * say when it fails.
	 *
	 * @param bool $subito True on activation: it does not wait for the hour since the last failed attempt.
	 * @return bool
	 */
	public static function crea_tabella( $subito = false ) {
		if ( ! $subito && (int) get_option( self::OPZIONE_RIPROVA, 0 ) > time() - HOUR_IN_SECONDS ) {
			return false;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$sab_tab  = self::nome_tabella();
		$sab_muto = $wpdb->suppress_errors( true );
		/* unique key: the name the transient had before (prefix plus a hash), never readable personal data */
		dbDelta(
			"CREATE TABLE {$sab_tab} (
				chiave varchar(191) NOT NULL,
				valore longtext NOT NULL,
				scade bigint(20) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (chiave),
				KEY scade (scade)
			) {$wpdb->get_charset_collate()};"
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- checks that the plugin's own table really exists after dbDelta, which reports no failure; a cached answer would defeat the check.
		$sab_ce = ( (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $sab_tab ) ) ) === $sab_tab );
		$wpdb->suppress_errors( $sab_muto );
		if ( ! $sab_ce ) {
			update_option( self::OPZIONE_RIPROVA, time(), false );
			return false;
		}
		update_option( self::OPZIONE_VER, self::DB_VERSIONE, true );
		delete_option( self::OPZIONE_RIPROVA );
		return true;
	}

	/**
	 * The table is gone (deleted by hand, for example) or damaged: back to transients, and the table is tried again
	 * one hour later, as when it cannot be created (OPZIONE_RIPROVA). Only for manca_la_tabella(): a passing error
	 * must not move the data.
	 */
	private static function guasto() {
		self::$pronta = false;
		delete_option( self::OPZIONE_VER );
		update_option( self::OPZIONE_RIPROVA, time(), false );
	}

	/**
	 * Does the error say that the table is missing or damaged? The others (deadlock, lock wait timeout, a connection
	 * dropped for a moment) are passing: the query is tried once more and the data stays where it is.
	 *
	 * @param string $errore The last $wpdb error.
	 * @return bool
	 */
	private static function manca_la_tabella( $errore ) {
		return (bool) preg_match( "/doesn't exist|does not exist|no such table|unknown column|crashed|can't find file/i", (string) $errore );
	}

	/** The proofs that version 1.0.13 wrote as transients: see leggi(). */
	const DI_PRIMA = [ 'sabriel_ai_trok_' ];

	/**
	 * Like get_transient(): the value, or false when it is missing or expired.
	 *
	 * @param string $chiave Name (the same the transient had).
	 * @return mixed
	 */
	public static function leggi( $chiave ) {
		$chiave = (string) $chiave;
		if ( ! self::pronta() ) {
			return get_transient( $chiave );
		}
		global $wpdb;
		$sab_tab  = self::nome_tabella();
		$sab_muto = $wpdb->suppress_errors( true );
		/* the same query, prepared inside every call (the second attempt too) */
		$sab_leggi = function () use ( $wpdb, $sab_tab, $chiave ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table of limit counters: the value must come from the database every time, a cached copy is exactly what this class exists to avoid.
			return $wpdb->get_row( $wpdb->prepare( 'SELECT valore, scade FROM %i WHERE chiave = %s', $sab_tab, $chiave ) );
		};
		$sab_riga = $sab_leggi();
		$sab_err  = $wpdb->last_error;
		if ( '' !== $sab_err && ! self::manca_la_tabella( $sab_err ) ) {
			/* a passing error: once more */
			$sab_riga = $sab_leggi();
			$sab_err  = $wpdb->last_error;
		}
		$wpdb->suppress_errors( $sab_muto );
		if ( '' !== $sab_err ) {
			if ( self::manca_la_tabella( $sab_err ) ) {
				self::guasto();
				return get_transient( $chiave );
			}
			return false;
		}
		if ( ! $sab_riga ) {
			/* After the update from 1.0.13 the proofs written as transients a little earlier are still read, until they
			   expire (new writes go to the table, and cancella() removes both). */
			foreach ( self::DI_PRIMA as $sab_p ) {
				if ( 0 === strpos( $chiave, $sab_p ) ) {
					return get_transient( $chiave );
				}
			}
			return false;
		}
		$sab_adesso = time();
		if ( (int) $sab_riga->scade > 0 && (int) $sab_riga->scade <= $sab_adesso ) {
			/* Expired: removed as WordPress does with transients, but only if nobody wrote it again in the meantime. */
			$sab_muto = $wpdb->suppress_errors( true );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- removes one expired row of the plugin's own table; nothing to cache.
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE chiave = %s AND scade > 0 AND scade <= %d', $sab_tab, $chiave, $sab_adesso ) );
			$wpdb->suppress_errors( $sab_muto );
			return false;
		}
		return maybe_unserialize( $sab_riga->valore );
	}

	/**
	 * Like set_transient(): $durata in seconds, 0 = no expiry.
	 *
	 * @param string $chiave Name.
	 * @param mixed  $valore Value.
	 * @param int    $durata Seconds.
	 * @return bool
	 */
	public static function scrivi( $chiave, $valore, $durata = 0 ) {
		$chiave = (string) $chiave;
		$durata = (int) $durata;
		if ( ! self::pronta() ) {
			return set_transient( $chiave, $valore, $durata );
		}
		global $wpdb;
		$sab_tab   = self::nome_tabella();
		$sab_scade = $durata > 0 ? time() + $durata : 0;
		$sab_v     = maybe_serialize( $valore );
		$sab_muto  = $wpdb->suppress_errors( true );
		/* the same query, prepared inside every call (the second attempt too) */
		$sab_scrivi = function () use ( $wpdb, $sab_tab, $chiave, $sab_v, $sab_scade ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- writes one row of the plugin's own table of limit counters in a single statement; nothing to cache.
			return $wpdb->query(
				$wpdb->prepare(
					'INSERT INTO %i (chiave, valore, scade) VALUES (%s, %s, %d) ON DUPLICATE KEY UPDATE valore = %s, scade = %d',
					$sab_tab,
					$chiave,
					$sab_v,
					$sab_scade,
					$sab_v,
					$sab_scade
				)
			);
		};
		$sab_ok  = $sab_scrivi();
		$sab_err = $wpdb->last_error;
		if ( '' !== $sab_err && ! self::manca_la_tabella( $sab_err ) ) {
			/* a passing error (deadlock, lock wait timeout): once more, without moving the data */
			$sab_ok  = $sab_scrivi();
			$sab_err = $wpdb->last_error;
		}
		$wpdb->suppress_errors( $sab_muto );
		if ( '' !== $sab_err ) {
			if ( self::manca_la_tabella( $sab_err ) ) {
				self::guasto();
				return set_transient( $chiave, $valore, $durata );
			}
			return false;
		}
		return false !== $sab_ok;
	}

	/**
	 * Like delete_transient(). It also removes a transient left from before this version with the same name.
	 *
	 * @param string $chiave Name.
	 * @return bool
	 */
	public static function cancella( $chiave ) {
		$chiave = (string) $chiave;
		delete_transient( $chiave );
		if ( ! self::pronta() ) {
			return true;
		}
		global $wpdb;
		$sab_muto = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- removes one row of the plugin's own table; nothing to cache.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE chiave = %s', self::nome_tabella(), $chiave ) );
		$wpdb->suppress_errors( $sab_muto );
		return true;
	}

	/**
	 * Removes every row whose name starts with one of the prefixes (the unlock buttons). Returns how many.
	 *
	 * @param string[] $prefissi Prefixes.
	 * @return int
	 */
	public static function cancella_prefissi( $prefissi ) {
		if ( ! self::pronta() ) {
			return 0;
		}
		global $wpdb;
		$sab_tolte = 0;
		$sab_muto  = $wpdb->suppress_errors( true );
		foreach ( (array) $prefissi as $sab_p ) {
			$sab_p = (string) $sab_p;
			if ( '' === $sab_p ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- rows of the plugin's own table are selected by name prefix, which no WordPress function can do; the query is prepared.
			$sab_tolte += (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE chiave LIKE %s', self::nome_tabella(), $wpdb->esc_like( $sab_p ) . '%' ) );
		}
		$wpdb->suppress_errors( $sab_muto );
		return $sab_tolte;
	}

	/**
	 * (fix 9, December 2026) Like cancella(), but tells whether the row was there and THIS call removed it: a delete in the
	 * database succeeds for one request only, so whoever gets true is the only one that may use the value (the waiting chat
	 * summaries: WP-Cron and the recovery never send them twice).
	 *
	 * @param string $chiave Name.
	 * @return bool
	 */
	public static function togli_se_c_e( $chiave ) {
		$chiave = (string) $chiave;
		if ( ! self::pronta() ) {
			return (bool) delete_transient( $chiave );
		}
		global $wpdb;
		$sab_muto = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- removes one row of the plugin's own table and reads how many went; nothing to cache.
		$sab_tolte = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE chiave = %s', self::nome_tabella(), $chiave ) );
		$wpdb->suppress_errors( $sab_muto );
		return 1 === $sab_tolte;
	}

	/**
	 * (fix 9, December 2026) The keys still valid that start with a prefix, at most $quante, the ones written longest ago
	 * first (ordered by expiry): they find the waiting chat summaries without keeping a separate list. Without the table
	 * (fallback on transients) the list is empty: there the scheduled events are enough.
	 *
	 * @param string $prefisso Prefix.
	 * @param int    $quante   How many at most.
	 * @return string[]
	 */
	public static function chiavi_con_prefisso( $prefisso, $quante = 20 ) {
		$prefisso = (string) $prefisso;
		if ( '' === $prefisso || ! self::pronta() ) {
			return [];
		}
		global $wpdb;
		$sab_muto = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- rows of the plugin's own table are selected by name prefix, which no WordPress function can do; the query is prepared.
		$sab_chiavi = $wpdb->get_col( $wpdb->prepare( 'SELECT chiave FROM %i WHERE chiave LIKE %s AND ( scade = 0 OR scade > %d ) ORDER BY scade, chiave LIMIT %d', self::nome_tabella(), $wpdb->esc_like( $prefisso ) . '%', time(), max( 1, (int) $quante ) ) );
		$wpdb->suppress_errors( $sab_muto );
		return array_map( 'strval', (array) $sab_chiavi );
	}

	/**
	 * Removes the expired rows (the daily clean-up, Sabriel_Module_Core::cleanup_expired_transients()). Returns how
	 * many. In batches, because one huge delete keeps the table busy: on a site with many chats thousands of counters
	 * are born every day (three per visitor) and almost none is read again after expiry, so one batch a day would not
	 * keep up. At most PULIZIA_GIRI batches each time; the rest the day after.
	 *
	 * @return int
	 */
	public static function pulisci_scaduti() {
		if ( ! self::pronta() ) {
			return 0;
		}
		global $wpdb;
		$sab_tolte  = 0;
		$sab_adesso = time();
		$sab_muto   = $wpdb->suppress_errors( true );
		for ( $sab_giro = 0; $sab_giro < self::PULIZIA_GIRI; $sab_giro++ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- daily removal of expired rows of the plugin's own table, in batches; nothing to cache.
			$sab_lotto  = (int) $wpdb->query( $wpdb->prepare(
				'DELETE FROM %i WHERE scade > 0 AND scade <= %d LIMIT %d',
				self::nome_tabella(),
				$sab_adesso,
				self::PULIZIA_LOTTO
			) );
			$sab_tolte += $sab_lotto;
			if ( $sab_lotto < self::PULIZIA_LOTTO ) {
				break;
			}
		}
		$wpdb->suppress_errors( $sab_muto );
		return $sab_tolte;
	}

	/** Uninstall: the table and its two options go (uninstall.php). */
	public static function disinstalla() {
		global $wpdb;
		$sab_muto = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- the plugin is being uninstalled: its own table is removed so nothing is left in the database.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::nome_tabella() ) );
		$wpdb->suppress_errors( $sab_muto );
		delete_option( self::OPZIONE_VER );
		delete_option( self::OPZIONE_RIPROVA );
		self::$pronta = null;
	}
}
