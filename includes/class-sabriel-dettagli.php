<?php
/**
 * Finestra «Visualizza dettagli» nella pagina Plugin installati.
 *
 * WordPress mostra quella finestra da se' soltanto per i plugin che riconosce
 * come ospitati su WordPress.org. Finche' non lo e', al suo posto compare il
 * semplice link «Visita il sito del plugin» e non c'e' nessun modo di leggere
 * descrizione, installazione, domande frequenti e changelog senza uscire dal
 * pannello. Questa classe costruisce quella scheda leggendo readme.txt, che
 * resta l'unica fonte: il changelog non viene ricopiato da nessuna parte.
 *
 * Quando il plugin sara' pubblicato su WordPress.org, WordPress aggiungera' la
 * SUA voce «Visualizza dettagli» (che pesca i dati aggiornati dal repository) e
 * togliera' «Visita il sito del plugin»: in quel caso questa classe si fa da
 * parte e rimette al suo posto il link al sito, cosi' la riga del plugin resta
 * la stessa prima e dopo la pubblicazione.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sabriel_Dettagli {

	/**
	 * Identificativo usato solo per questa scheda.
	 *
	 * ⚠ NON e' lo slug del plugin: se lo fosse, dopo la pubblicazione questo
	 * filtro intercetterebbe anche la richiesta vera a WordPress.org e la
	 * finestra ufficiale mostrerebbe dati vecchi.
	 */
	const SLUG_SCHEDA = 'sabriel-ai-scheda-locale';

	/** Titolo della sezione in readme.txt => chiave attesa da WordPress. */
	const SEZIONI = [
		'description'                => 'description',
		'installation'               => 'installation',
		'frequently asked questions' => 'faq',
		'external services'          => 'external_services',
		'privacy'                    => 'privacy',
		'changelog'                  => 'changelog',
	];

	private static $readme = null;

	public static function init() {
		add_filter( 'plugin_row_meta', [ __CLASS__, 'riga_plugin' ], 10, 3 );
		add_filter( 'plugins_api', [ __CLASS__, 'scheda' ], 10, 3 );
	}

	/**
	 * Aggiunge le voci sotto il nome del plugin nella pagina Plugin installati.
	 */
	public static function riga_plugin( $meta, $file, $dati_plugin ) {
		if ( SABRIEL_AI_BASENAME !== $file ) {
			return $meta;
		}

		$puo_installare = current_user_can( 'install_plugins' );

		// Stessa condizione con cui WordPress decide se mettere la voce da se'.
		$dettagli_di_wordpress = $puo_installare && ! empty( $dati_plugin['slug'] );

		if ( $dettagli_di_wordpress ) {

			// WordPress ha appena tolto «Visita il sito del plugin»: lo rimettiamo.
			if ( ! empty( $dati_plugin['PluginURI'] ) ) {
				$meta[] = '<a href="' . esc_url( $dati_plugin['PluginURI'] ) . '" target="_blank" rel="noopener">'
					. esc_html__( 'Visit plugin site', 'sabriel-ai' ) . '</a>';
			}
		} elseif ( $puo_installare ) {

			$indirizzo = self_admin_url(
				'plugin-install.php?tab=plugin-information&plugin=' . self::SLUG_SCHEDA
				. '&TB_iframe=true&width=600&height=550'
			);
			$nome      = isset( $dati_plugin['Name'] ) ? $dati_plugin['Name'] : 'Sabriel AI';

			$meta[] = '<a href="' . esc_url( $indirizzo ) . '" class="thickbox open-plugin-details-modal"'
				. ' aria-label="' . esc_attr(
					sprintf(
						/* translators: %s: plugin name. */
						__( 'More information about %s', 'sabriel-ai' ),
						$nome
					)
				) . '"'
				. ' data-title="' . esc_attr( $nome ) . '">'
				. esc_html__( 'View details', 'sabriel-ai' ) . '</a>';
		}

		$indirizzo_manuale = admin_url( 'admin.php?page=sabriel-ai-docs' );
		$meta[]            = '<a href="' . esc_url( $indirizzo_manuale ) . '">' . esc_html__( 'Documentation', 'sabriel-ai' ) . '</a>';

		return $meta;
	}

	/**
	 * Risponde alla richiesta di informazioni con i dati presi da readme.txt.
	 */
	public static function scheda( $risultato, $azione, $argomenti ) {
		if ( 'plugin_information' !== $azione ) {
			return $risultato;
		}

		$slug = '';
		if ( is_object( $argomenti ) && isset( $argomenti->slug ) ) {
			$slug = (string) $argomenti->slug;
		} elseif ( is_array( $argomenti ) && isset( $argomenti['slug'] ) ) {
			$slug = (string) $argomenti['slug'];
		}
		if ( self::SLUG_SCHEDA !== $slug ) {
			return $risultato;
		}

		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$intestazione = get_plugin_data( SABRIEL_AI_FILE, false, false );

		$readme  = self::readme();
		$sezioni = [];
		foreach ( self::SEZIONI as $titolo => $chiave ) {
			if ( isset( $readme['sezioni'][ $titolo ] ) && '' !== trim( $readme['sezioni'][ $titolo ] ) ) {
				$sezioni[ $chiave ] = self::html( $readme['sezioni'][ $titolo ] );
			}
		}

		// Se readme.txt non fosse leggibile, resta almeno la descrizione dell'intestazione.
		if ( empty( $sezioni ) ) {
			$sezioni['description'] = '<p>' . esc_html( $intestazione['Description'] ) . '</p>';
		}

		$autore = $intestazione['Author'];
		if ( '' !== $intestazione['AuthorURI'] ) {
			$autore = '<a href="' . esc_url( $intestazione['AuthorURI'] ) . '">' . esc_html( $intestazione['Author'] ) . '</a>';
		}

		return (object) [
			'name'         => $intestazione['Name'],
			'slug'         => self::SLUG_SCHEDA,

			// Senza questo WordPress metterebbe nella colonna un link a una
			// pagina di wordpress.org che potrebbe non esistere ancora.
			'external'     => true,
			'version'      => SABRIEL_AI_VERSION,
			'author'       => $autore,
			'homepage'     => $intestazione['PluginURI'],
			'requires'     => self::campo( $readme, 'requires at least' ),
			'tested'       => self::testato_fino_a( self::campo( $readme, 'tested up to' ) ),
			'requires_php' => self::campo( $readme, 'requires php' ),
			'sections'     => $sezioni,
		];
	}

	private static function campo( $readme, $nome ) {
		return isset( $readme['campi'][ $nome ] ) ? $readme['campi'][ $nome ] : '';
	}

	/**
	 * «Tested up to» counts for the whole major version, as on wordpress.org.
	 * The readme states only the major version (7.1), as wordpress.org asks. Since WordPress 7 the
	 * «View details» window compares the full number (version_compare in plugin-install.php): on a
	 * 7.1.3 site «7.1» looked older and the window said the plugin was not tested with the current
	 * version. For the plugins it hosts wordpress.org writes the latest 7.1.x by itself; this local
	 * card does the same, and ONLY when the site runs the same major version and a final release
	 * (7.1.3, not 7.1.4-beta). On a new major version (7.2) the notice stays, as it should. Same rule
	 * as the paid edition.
	 *
	 * @param string $testato The «Tested up to» value of readme.txt.
	 * @return string
	 */
	private static function testato_fino_a( $testato ) {
		$testato = (string) $testato;
		$sito    = (string) get_bloginfo( 'version' );
		if ( preg_match( '/^\d+\.\d+$/', $testato ) && preg_match( '/^' . preg_quote( $testato, '/' ) . '\.\d+$/', $sito ) ) {
			return $sito;
		}
		return $testato;
	}

	/**
	 * Legge readme.txt e lo divide in intestazione e sezioni.
	 */
	private static function readme() {
		if ( null !== self::$readme ) {
			return self::$readme;
		}
		self::$readme = [
			'campi'   => [],
			'sezioni' => [],
		];

		$percorso = SABRIEL_AI_DIR . 'readme.txt';
		if ( ! is_readable( $percorso ) ) {
			return self::$readme;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a text file inside the plugin folder; no network call is involved.
		$testo = file_get_contents( $percorso );
		if ( ! is_string( $testo ) || '' === $testo ) {
			return self::$readme;
		}
		$testo = str_replace( [ "\r\n", "\r" ], "\n", $testo );

		$sezione   = '';
		$corpo     = [];
		$preambolo = true;

		foreach ( explode( "\n", $testo ) as $riga ) {

			// «== Titolo ==». Il «=== Nome del plugin ===» della prima riga ha
			// tre segni e viene escluso apposta da [^=].
			if ( preg_match( '/^==[^=](.*?)==\s*$/', $riga, $trovato ) ) {
				if ( '' !== $sezione ) {
					self::$readme['sezioni'][ $sezione ] = implode( "\n", $corpo );
				}
				$sezione   = strtolower( trim( $trovato[1] ) );
				$corpo     = [];
				$preambolo = false;
				continue;
			}

			if ( $preambolo ) {
				if ( preg_match( '/^([A-Za-z][A-Za-z ]+):\s*(.+)$/', $riga, $campo ) ) {
					self::$readme['campi'][ strtolower( trim( $campo[1] ) ) ] = trim( $campo[2] );
				}
				continue;
			}

			$corpo[] = $riga;
		}

		if ( '' !== $sezione ) {
			self::$readme['sezioni'][ $sezione ] = implode( "\n", $corpo );
		}

		return self::$readme;
	}

	/**
	 * Trasforma il testo di una sezione di readme.txt in HTML.
	 */
	private static function html( $testo ) {
		$fuori = '';
		$para  = [];
		$lista = '';

		foreach ( explode( "\n", $testo ) as $riga ) {
			$pulita = trim( $riga );

			if ( '' === $pulita ) {
				$fuori .= self::chiudi_paragrafo( $para ) . self::chiudi_lista( $lista );
				continue;
			}

			// «= Sottotitolo =», usato anche per i numeri di versione.
			if ( preg_match( '/^=+\s*(.+?)\s*=+$/', $pulita, $trovato ) ) {
				$fuori .= self::chiudi_paragrafo( $para ) . self::chiudi_lista( $lista );
				$fuori .= '<h4>' . self::in_riga( $trovato[1] ) . '</h4>';
				continue;
			}

			if ( preg_match( '/^[*-]\s+(.+)$/', $pulita, $trovato ) ) {
				$fuori .= self::chiudi_paragrafo( $para );
				if ( 'ul' !== $lista ) {
					$fuori .= self::chiudi_lista( $lista ) . '<ul>';
					$lista  = 'ul';
				}
				$fuori .= '<li>' . self::in_riga( $trovato[1] ) . '</li>';
				continue;
			}

			if ( preg_match( '/^\d+\.\s+(.+)$/', $pulita, $trovato ) ) {
				$fuori .= self::chiudi_paragrafo( $para );
				if ( 'ol' !== $lista ) {
					$fuori .= self::chiudi_lista( $lista ) . '<ol>';
					$lista  = 'ol';
				}
				$fuori .= '<li>' . self::in_riga( $trovato[1] ) . '</li>';
				continue;
			}

			$fuori .= self::chiudi_lista( $lista );
			$para[] = $pulita;
		}

		return $fuori . self::chiudi_paragrafo( $para ) . self::chiudi_lista( $lista );
	}

	private static function chiudi_paragrafo( &$para ) {
		if ( empty( $para ) ) {
			return '';
		}
		$testo = self::in_riga( implode( ' ', $para ) );
		$para  = [];
		return '<p>' . $testo . '</p>';
	}

	private static function chiudi_lista( &$lista ) {
		if ( '' === $lista ) {
			return '';
		}
		$chiusura = '</' . $lista . '>';
		$lista    = '';
		return $chiusura;
	}

	/**
	 * Grassetto, codice e link dentro una riga. Si protegge PRIMA il testo, poi
	 * si aggiungono i tag: cosi' non puo' passare HTML scritto nel readme.
	 */
	private static function in_riga( $testo ) {
		$testo = esc_html( $testo );
		$testo = preg_replace( '/`([^`]+)`/', '<code>$1</code>', $testo );
		$testo = preg_replace( '/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $testo );

		$testo = preg_replace_callback(
			'/\[([^\]]+)\]\(([^)\s]+)\)/',
			static function ( $trovato ) {
				return '<a href="' . esc_url( html_entity_decode( $trovato[2], ENT_QUOTES ) ) . '">' . $trovato[1] . '</a>';
			},
			$testo
		);

		// make_clickable salta gli indirizzi che sono gia' dentro un link.
		return make_clickable( $testo );
	}
}
