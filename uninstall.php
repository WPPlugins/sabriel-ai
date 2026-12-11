<?php

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/*
 * Another edition of Sabriel AI on the same site shares these settings and this data.
 * - If a copy is running right now, it cannot be this one (WordPress only uninstalls
 *   plugins that are not active): everything stays in place.
 * - Same if another copy is installed but switched off for a moment: deleting this one
 *   must not wipe the settings that copy is going to need.
 * The clean-up function below is declared inside a condition on purpose: a function
 * declared at the top level of a file is registered when PHP compiles the file, before
 * any check runs, and would clash with the same function of the other edition.
 */
if ( defined( 'SABRIEL_AI_VERSION' ) ) {
	return;
}
if ( ! function_exists( 'get_plugins' ) ) {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
}
foreach ( array_keys( get_plugins() ) as $sabriel_ai_altra_copia ) {
	if ( WP_UNINSTALL_PLUGIN !== $sabriel_ai_altra_copia && 'sabriel-ai-plugin.php' === basename( $sabriel_ai_altra_copia ) ) {
		return;
	}
}

if ( ! function_exists( 'sabriel_ai_disinstalla_sito' ) ) {
	function sabriel_ai_disinstalla_sito() {
		global $wpdb;

		$impostazioni               = get_option( 'sabriel_ai_settings', [] );
		$elimina_anche_dati_clienti = is_array( $impostazioni ) && ! empty( $impostazioni['elimina_dati_alla_disinstallazione'] );

		delete_option( 'sabriel_ai_settings' );
		delete_option( 'sabriel_gemini_api_key' );
		delete_option( 'sabriel_openai_api_key' );
		delete_option( 'sabriel_claude_api_key' );
		delete_option( 'sabriel_mailchimp_api_key' );
		delete_option( 'sab_dash_last_viewed_sabriel_booking' );
		delete_option( 'sab_dash_last_viewed_sabriel_preventivo' );
		delete_option( 'sab_dash_last_viewed_sabriel_audit' );

		/* Site knowledge (a feature of the paid editions): the list of chosen pages and everything the
		   reading left on the pages. A site that used a paid edition and then moved to this one must not
		   keep the read texts in the database after uninstalling. Keys are written out in full because
		   the plugin classes are not loaded during uninstall. */
		delete_option( 'sab_conoscenza_pagine' );
		delete_post_meta_by_key( '_sab_riassunto' );
		delete_post_meta_by_key( '_sab_riassunto_firma' );
		delete_post_meta_by_key( '_sab_riassunto_esito' );
		delete_post_meta_by_key( '_sab_riassunto_metodo' );
		delete_post_meta_by_key( '_sab_riassunto_manuale' );
		delete_post_meta_by_key( '_sab_riassunto_bot' );
		delete_post_meta_by_key( '_sab_riassunto_tentativi' );
		delete_post_meta_by_key( '_sab_riassunto_motivo' );
		delete_post_meta_by_key( '_sab_testo_letto' );
		delete_post_meta_by_key( '_sab_testo_intero' );
		delete_post_meta_by_key( '_sab_testo_cerca' );
		delete_post_meta_by_key( '_sab_parole_cerca' );
		delete_post_meta_by_key( '_sab_parole_manuali' );
		delete_post_meta_by_key( '_sab_parole_bot' );
		wp_clear_scheduled_hook( 'sab_rinfresca_conoscenza' );

		delete_option( 'sabriel_ai_ultimo_errore_email' );
		/* The last AI engine error (AI Engine page and System status). */
		delete_option( 'sabriel_ai_ultimo_errore_motore' );
		delete_option( 'sabriel_ai_ultima_prova_email' );
		delete_option( 'sabriel_ai_freni_attivi' );
		/* The invitation to leave a review: conversations counted and whether it was closed. */
		delete_option( 'sabriel_ai_recensione' );

		$prefissi = [
			'_transient_sab_',
			'_transient_timeout_sab_',
			'_transient_sabriel_',
			'_transient_timeout_sabriel_',
			'sabriel_',
			'sab_dash_',
			'sab_prev_counter_',
		];
		foreach ( $prefissi as $prefisso ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- options are deleted by name prefix, which no WordPress function can do; the query is prepared. The plugin is being uninstalled: there is nothing left to cache.
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
					$wpdb->esc_like( $prefisso ) . '%'
				)
			);
		}

		/* (fix 4, November 2026) The plugin's own memory (limit counters, proofs: Sabriel_Memoria) with its two options.
		   The class is loaded here by hand: during uninstall the plugin is not running. */
		if ( ! class_exists( 'Sabriel_Memoria' ) ) {
			require_once __DIR__ . '/includes/class-sabriel-memoria.php';
		}
		Sabriel_Memoria::disinstalla();

		/* (fix 10, December 2026) The usage figures of the AI engine (Sabriel_Consumi): its table and its options. */
		if ( ! class_exists( 'Sabriel_Consumi' ) ) {
			require_once __DIR__ . '/includes/class-sabriel-consumi.php';
		}
		Sabriel_Consumi::disinstalla();

		wp_cache_flush();

		wp_clear_scheduled_hook( 'sabriel_ai_pulizia_transient' );
		wp_clear_scheduled_hook( 'sab_pulizia_transient_scaduti' );
		wp_clear_scheduled_hook( 'sab_controllo_followup_lead' );
		wp_unschedule_hook( 'sabriel_ai_riepilogo_in_attesa' );
		/* The panel language each administrator picked in Settings is stored on the
		   WordPress user: it must go too. The key is written out in full because the
		   plugin classes are not loaded during uninstall; it must match
		   Sabriel_Module_Settings::META_LINGUA_PANNELLO. */
		delete_metadata( 'user', 0, 'sabriel_ai_locale_pannello', '', true );

		if ( ! $elimina_anche_dati_clienti ) {
			return;
		}

		foreach ( [ 'sabriel_booking', 'sabriel_preventivo', 'sabriel_chatlog', 'sabriel_audit' ] as $tipo_post ) {
			$giri = 0;
			do {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the IDs of this plugin's own content are read in batches; WP_Query would load whole post objects into memory for no reason. Prepared query, uninstall in progress.
				$ids = $wpdb->get_col(
					$wpdb->prepare(
						"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s LIMIT 100",
						$tipo_post
					)
				);
				foreach ( $ids as $id ) {
					$id = (int) $id;
					foreach ( [ '_sabp_attachment_id', '_saba_attachment_id' ] as $sab_chiave_allegato ) {
						$sab_allegato = get_post_meta( $id, $sab_chiave_allegato, true );
						if ( $sab_allegato ) {
							wp_delete_attachment( (int) $sab_allegato, true );
						}
					}
					wp_delete_post( $id, true );
				}
				$giri++;
			} while ( ! empty( $ids ) && $giri < 1000 );
		}

		$sab_upload = wp_upload_dir();
		if ( empty( $sab_upload['error'] ) ) {
			$sab_cartella = trailingslashit( $sab_upload['basedir'] ) . 'sabriel-ai-privati';
			if ( is_dir( $sab_cartella ) ) {
				/*
				 * Look inside FIRST, remove the guard files AFTER.
				 * index.php and .htaccess are what keeps the PDFs out of reach from the
				 * internet. If even one file that is not a guard is still in the folder
				 * (for example a PDF left behind by a deleted quote), both guards and the
				 * folder stay where they are: an extra folder is better than a customer
				 * document anyone could download.
				 */
				$sab_rimasti      = @scandir( $sab_cartella ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- during uninstall an unreadable directory must not stop the cleanup; there is no user to warn at that point.
				$sab_solo_guardie = is_array( $sab_rimasti )
					&& [] === array_diff( $sab_rimasti, [ '.', '..', 'index.php', '.htaccess' ] );
				if ( $sab_solo_guardie ) {
					foreach ( [ 'index.php', '.htaccess' ] as $sab_guardia ) {
						if ( file_exists( $sab_cartella . '/' . $sab_guardia ) ) {
							wp_delete_file( $sab_cartella . '/' . $sab_guardia );
						}
					}
					global $wp_filesystem;
					if ( ! $wp_filesystem ) {
						require_once ABSPATH . 'wp-admin/includes/file.php';
						WP_Filesystem();
					}
					if ( $wp_filesystem ) {
						$wp_filesystem->rmdir( $sab_cartella );
					}
				}
			}
		}
	}
}

if ( is_multisite() ) {
	foreach ( get_sites( [ 'fields' => 'ids', 'number' => 0 ] ) as $sabriel_ai_id_sito ) {
		switch_to_blog( $sabriel_ai_id_sito );
		sabriel_ai_disinstalla_sito();
		restore_current_blog();
	}
} else {
	sabriel_ai_disinstalla_sito();
}
