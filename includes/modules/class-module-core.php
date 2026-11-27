<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sabriel_Module_Core extends Sabriel_Module {

	const CLEANUP_HOOK        = 'sabriel_ai_pulizia_transient';
	const CLEANUP_HOOK_LEGACY = 'sab_pulizia_transient_scaduti';
	const CLEANUP_BATCH_SIZE = 200;

	private $locale_bot_richiesta = '';

	public function get_id() {
		return 'core';
	}

	public function register_hooks() {

		add_action( 'init', [ $this, 'forza_lingua_bot_rest' ], 1 );
		/* «Do not store» headers on every route of the plugin: see rotte_mai_in_cache(). */
		add_filter( 'rest_post_dispatch', [ $this, 'rotte_mai_in_cache' ], 10, 3 );

		add_action( 'admin_init', [ __CLASS__, 'assicura_cron' ] );
		add_action( self::CLEANUP_HOOK, [ $this, 'cleanup_expired_transients' ] );
	}

	/**
	 * THE ANSWERS OF THE PLUGIN ROUTES MUST NEVER BE STORED BY A CACHE.
	 * WordPress sends «no-cache» in REST answers only to logged-in users: for a visitor a cache that also
	 * stores REST answers (LiteSpeed «Cache REST API», proxies, CDNs) could serve the first answer to
	 * everybody. It applies to every /sabriel/v1/ route, so a new route is covered by itself.
	 * Routes that already send a Cache-Control of their own keep it.
	 */
	public function rotte_mai_in_cache( $risposta, $server, $richiesta ) {
		if ( ! ( $risposta instanceof WP_REST_Response ) || ! ( $richiesta instanceof WP_REST_Request ) ) {
			return $risposta;
		}
		if ( 0 !== strpos( (string) $richiesta->get_route(), '/sabriel/v1/' ) ) {
			return $risposta;
		}
		$sab_testate = $risposta->get_headers();
		if ( empty( $sab_testate['Cache-Control'] ) ) {
			$risposta->header( 'Cache-Control', 'no-store, private, max-age=0' );
		}
		$risposta->header( 'X-LiteSpeed-Cache-Control', 'no-cache' );
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- common constant read by caching plugins.
		}
		do_action( 'litespeed_control_set_nocache', 'Sabriel AI REST' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- documented hook of LiteSpeed Cache.
		return $risposta;
	}

	public static function assicura_cron() {
		if ( wp_next_scheduled( self::CLEANUP_HOOK_LEGACY ) ) {
			wp_clear_scheduled_hook( self::CLEANUP_HOOK_LEGACY );
		}
		/*
		 * EVERY DAY, NOT EVERY WEEK. This run also deletes the expired days of the visit
		 * statistics (Sabriel_Module_Traffico::pulisci_vecchi): once a week a day stayed in
		 * the database for up to about 97 days, against the 90 promised on the Dashboard and
		 * in the Documentation. The expired transients cleanup is one indexed query, so
		 * running it daily costs nothing and does not touch visits.
		 * The RECURRENCE is checked, not just whether the event exists, so a site that
		 * already had the weekly event gets the daily one on the first admin page load.
		 */
		if ( 'daily' !== wp_get_schedule( self::CLEANUP_HOOK ) ) {
			wp_clear_scheduled_hook( self::CLEANUP_HOOK );
			wp_schedule_event( time(), 'daily', self::CLEANUP_HOOK );
		}
	}

	public function forza_lingua_bot_rest( $result = null, $server = null, $request = null ) {
		if ( ! $this->e_una_richiesta_del_bot() || ! class_exists( 'Sabriel_Module_Settings' ) ) {
			return $result;
		}
		$locale = Sabriel_Module_Settings::locale_bot();
		if ( $locale ) {
			$this->locale_bot_richiesta = $locale;
			add_filter( 'pre_determine_locale', [ $this, 'lingua_bot_per_i_clienti' ] );
		}
		return $result;
	}

	const ROTTE_DEL_PANNELLO = '#^/sabriel/v1/(?:'
		. 'ai/(?:test-key|remove-key)/'
		. '|chat/unlock$'
		. ')#';

	private function e_una_richiesta_del_bot() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? rawurldecode( (string) wp_unslash( $_SERVER['REQUEST_URI'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the value is only matched against an internal preg_match; sanitize_text_field() would strip the %2F sequences and break route detection. It is never stored or printed.
		if ( '' === $uri ) {
			return false;
		}
		$prefisso = trim( (string) rest_get_url_prefix(), '/' );

		$rotta = '';
		if ( preg_match( '#/' . preg_quote( $prefisso, '#' ) . '(/sabriel/v1[^?&]*)#', $uri, $pezzi ) ) {
			$rotta = $pezzi[1];
		} elseif ( preg_match( '#rest_route=(/sabriel/v1[^&]*)#', $uri, $pezzi ) ) {
			$rotta = $pezzi[1];
		}
		if ( '' === $rotta ) {
			return false;
		}

		return ! preg_match( self::ROTTE_DEL_PANNELLO, rtrim( $rotta, '/' ) );
	}

	public function lingua_bot_per_i_clienti( $locale ) {
		return $this->locale_bot_richiesta ? $this->locale_bot_richiesta : $locale;
	}

	public function cleanup_expired_transients() {
		global $wpdb;
		/* (fix 4, November 2026) the expired rows of the plugin's own memory too (limit counters, proofs): see Sabriel_Memoria */
		if ( class_exists( 'Sabriel_Memoria' ) ) {
			Sabriel_Memoria::pulisci_scaduti();
		}
		$now          = time();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- expired transients are selected by name prefix, which no WordPress function can do; the query is prepared and deletion goes through delete_transient(). No caching: this is a periodic cleanup pass.
		$timeout_keys = $wpdb->get_col( $wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d LIMIT %d",
			$wpdb->esc_like( '_transient_timeout_sab' ) . '%',
			$now,
			self::CLEANUP_BATCH_SIZE
		) );
		foreach ( $timeout_keys as $k ) {
			$name = str_replace( '_transient_timeout_', '', $k );
			delete_transient( $name );
		}

		if ( count( $timeout_keys ) >= self::CLEANUP_BATCH_SIZE && ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CLEANUP_HOOK );
		}
	}
}
