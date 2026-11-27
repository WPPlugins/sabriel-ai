<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sabriel_Helpers {

	const DOMINI_USA_E_GETTA = [
		'10minutemail.com', '10minutemail.net', '20minutemail.com', 'guerrillamail.com',
		'cazlp.com', 'gonrr.net', 'jbsze.com', 'jbsze.net',
		'kjkpc.net', 'onldm.net', 'vtmpj.com', 'vtmpj.net',
		'guerrillamail.info', 'guerrillamail.biz', 'guerrillamail.de', 'guerrillamail.net',
		'guerrillamail.org', 'mailinator.com', 'mailinator.net', 'mailinator2.com',
		'tempmail.com', 'temp-mail.org', 'temp-mail.io', 'tempmail.net',
		'yopmail.com', 'yopmail.fr', 'yopmail.net', 'throwawaymail.com',
		'sharklasers.com', 'trashmail.com', 'trashmail.me', 'trashmail.net',
		'maildrop.cc', 'getnada.com', 'dispostable.com', 'fakeinbox.com',
		'mohmal.com', 'emailondeck.com', 'mintemail.com', 'mailnesia.com',
		'mailcatch.com', 'mailsac.com', 'burnermail.io', 'discard.email',
		'spamgourmet.com', 'moakt.com', 'tempinbox.com', 'fakemailgenerator.com',
		'generator.email', 'emkei.cz', 'mytemp.email', 'tempm.com',
		'33mail.com', 'mailnull.com', 'spam4.me', 'mailexpire.com',
		'tempr.email', 'tmailor.com', 'mailpoof.com', 'byom.de',
		'wegwerfemailadresse.com',
	];

	public static function domini_usa_e_getta() {
		return self::DOMINI_USA_E_GETTA;
	}

	public static function email_temporanea( $email ) {
		$pos = strrpos( (string) $email, '@' );
		if ( false === $pos ) {
			return false;
		}
		$dominio = strtolower( trim( substr( (string) $email, $pos + 1 ) ) );
		return in_array( $dominio, self::DOMINI_USA_E_GETTA, true );
	}

	public static function email_pulita( $valore ) {
		return is_scalar( $valore ) ? sanitize_email( (string) $valore ) : '';
	}

	/*
	 * The site name ready for plain text. WordPress stores it already encoded for HTML
	 * ("L&#039;Officina &amp; Co"), so it is decoded the way WordPress does for its own
	 * emails and any tag is removed; whoever prints it in a page still passes it through
	 * esc_html or esc_attr. A lone < is removed too: the name also goes into the email
	 * sender ("Name <address>") and wp_mail takes the FIRST < as the start of the address.
	 */
	public static function nome_del_sito() {
		$nome = wp_strip_all_tags( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ), true );
		return trim( (string) preg_replace( '/\s+/', ' ', str_replace( '<', ' ', $nome ) ) );
	}

	public static function e_una_post() {
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) ) {
			return false;
		}
		return 'POST' === strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) );
	}

	public static function get_client_ip() {
		$remoto = isset( $_SERVER['REMOTE_ADDR'] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) ) : '';

		if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) && self::proxy_attendibile( $remoto ) ) {
			$vero = trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) );
			if ( filter_var( $vero, FILTER_VALIDATE_IP ) ) {
				return $vero;
			}
		}

		/*
		 * Declared proxies other than Cloudflare (nginx, Varnish, load balancers, Sucuri). The documentation tells
		 * the site owner to add the network of their proxy with the sabriel_ai_range_proxy_attendibili filter, but
		 * only the Cloudflare header was read here, so the filter did nothing and behind those proxies every
		 * visitor stayed «one connection». X-Forwarded-For is read ONLY when the request comes from a network
		 * declared as trusted, and from the RIGHT: the last address was added by the proxy, the first ones can be
		 * written by the visitor and are never believed. Entries that are declared proxies themselves are skipped;
		 * the first address that is not a proxy is the visitor. An unreadable entry stops the reading.
		 * Never read this header (or X-Real-IP) when REMOTE_ADDR is not a declared proxy.
		 */
		if ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) && is_string( $_SERVER['HTTP_X_FORWARDED_FOR'] ) && self::proxy_attendibile( $remoto ) ) {
			$sab_catena = array_reverse( explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) ) );
			foreach ( array_slice( $sab_catena, 0, 10 ) as $sab_anello ) {
				$sab_anello = trim( (string) $sab_anello );
				/* Some proxies also write the port: «1.2.3.4:5678», «[2001:db8::1]:443». */
				if ( preg_match( '/^\[([0-9a-fA-F:.]+)\](?::\d+)?$/', $sab_anello, $sab_m ) || preg_match( '/^(\d{1,3}(?:\.\d{1,3}){3}):\d+$/', $sab_anello, $sab_m ) ) {
					$sab_anello = $sab_m[1];
				}
				if ( ! filter_var( $sab_anello, FILTER_VALIDATE_IP ) ) {
					break;
				}
				if ( ! self::proxy_attendibile( $sab_anello ) ) {
					return $sab_anello;
				}
			}
		}

		return filter_var( $remoto, FILTER_VALIDATE_IP ) ? $remoto : '0.0.0.0';
	}

	/**
	 * The address used as the KEY OF THE RATE LIMITS. On IPv6 a visitor does not have one address but a whole
	 * network (the first 64 bits): by changing address at every request they looked like a new visitor each
	 * time and no limit ever applied. For the limits an IPv6 address counts as its /64 network. IPv4 addresses
	 * stay identical; an IPv4 written in IPv6 form (::ffff:1.2.3.4) counts as IPv4.
	 * Only for building limit keys: where the real address is needed, use get_client_ip().
	 *
	 * @param string|null $ip An address; null = the address of the caller.
	 * @return string IPv4 as is; IPv6 as «network::/64».
	 */
	public static function ip_del_freno( $ip = null ) {
		$ip = ( null === $ip ) ? self::get_client_ip() : trim( (string) $ip );
		if ( false === strpos( $ip, ':' ) || ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			return $ip;
		}
		$sab_bin = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- inet_pton() emits a warning on a malformed address, which is the case handled on the next line; without the silencer that warning would end up inside the chat JSON response.
		if ( false === $sab_bin || 16 !== strlen( $sab_bin ) ) {
			return $ip;
		}
		if ( 0 === strncmp( $sab_bin, "\0\0\0\0\0\0\0\0\0\0\xff\xff", 12 ) ) {
			$sab_v4 = inet_ntop( substr( $sab_bin, 12 ) );
			return ( is_string( $sab_v4 ) && '' !== $sab_v4 ) ? $sab_v4 : $ip;
		}
		$sab_rete = inet_ntop( substr( $sab_bin, 0, 8 ) . str_repeat( "\0", 8 ) );
		return ( is_string( $sab_rete ) && '' !== $sab_rete ) ? $sab_rete . '/64' : $ip;
	}

	/**
	 * True when the caller's address is private or reserved (127.0.0.1, 10.x, 172.16-31.x, 192.168.x, ::1, the
	 * 0.0.0.0 fallback): a proxy in front of the site does not pass the real address, or the site runs locally.
	 * There ALL visitors share the same address. Pass the real address (get_client_ip()), never ip_del_freno().
	 */
	public static function ip_interno( $ip = null ) {
		$ip = ( null === $ip ) ? self::get_client_ip() : trim( (string) $ip );
		return false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}

	private static function proxy_attendibile( $ip ) {
		if ( '' === $ip ) {
			return false;
		}
		$range = [

			'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
			'141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
			'197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
			'104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',

			'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
			'2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
		];

		$range = apply_filters( 'sabriel_ai_range_proxy_attendibili', $range );

		foreach ( (array) $range as $cidr ) {
			if ( self::ip_dentro_cidr( $ip, (string) $cidr ) ) {
				return true;
			}
		}
		return false;
	}

	public static function ip_dentro_cidr( $ip, $cidr ) {

		if ( 0 === stripos( $ip, '::ffff:' ) && filter_var( substr( $ip, 7 ), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			$ip = substr( $ip, 7 );
		}
		if ( false === strpos( $cidr, '/' ) ) {
			return $ip === $cidr;
		}
		list( $rete, $bit ) = explode( '/', $cidr, 2 );
		$bit      = (int) $bit;
		/* @ voluto: inet_pton su un indirizzo storto emette un avviso e torna false, ed
		   e' esattamente il caso che la riga sotto gestisce. Senza il silenziatore
		   l'avviso finirebbe dentro la risposta della chat sui server che li stampano. */
		$ip_bin   = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- inet_pton() emits a warning on a malformed address, which is the case handled on the next line; without the silencer that warning would end up inside the chat JSON response.
		$rete_bin = @inet_pton( $rete ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- same as the line above: a malformed value is an expected input here, not an error to report.

		if ( false === $ip_bin || false === $rete_bin || strlen( $ip_bin ) !== strlen( $rete_bin ) ) {
			return false;
		}
		if ( $bit < 0 || $bit > strlen( $ip_bin ) * 8 ) {
			return false;
		}
		$byte_interi = intdiv( $bit, 8 );
		$bit_avanzo  = $bit % 8;
		if ( $byte_interi > 0 && substr( $ip_bin, 0, $byte_interi ) !== substr( $rete_bin, 0, $byte_interi ) ) {
			return false;
		}
		if ( 0 === $bit_avanzo ) {
			return true;
		}
		$maschera = chr( ( 0xFF << ( 8 - $bit_avanzo ) ) & 0xFF );
		return ( $ip_bin[ $byte_interi ] & $maschera ) === ( $rete_bin[ $byte_interi ] & $maschera );
	}

	public static function now() {
		return new DateTime( 'now', wp_timezone() );
	}

	/**
	 * A calendar day (Y-m-d) written with the site's date format, with the words of the
	 * date in the language of the texts around it (see lingua_dei_testi()).
	 *
	 * The date is written by wp_date() exactly as before, except when the format has
	 * words AND WordPress would write the month in a different language from the
	 * plugin's texts. Only in that mixed case the date is written by IntlDateFormatter
	 * in the texts' language (LONG style).
	 *
	 * $prima_di_un_punto: pass true only where the sentence puts a full stop right
	 * after the date («Verified on %s.»). In Russian the long date already ends with
	 * the full stop of the year abbreviation («14 октября 2026 г.») and the sentence
	 * came out with two, «г..». With true that final full stop of the date is removed,
	 * so only the sentence's own remains. In the other languages the date does not end
	 * with a full stop and nothing changes; with false (the default) nothing changes.
	 *
	 * @param string      $ymd               The day, Y-m-d.
	 * @param string|null $formato           WordPress date format; null = the site's date format.
	 * @param bool        $prima_di_un_punto True when the sentence puts a full stop right after the date.
	 * @return string The date, or an empty string for an empty or unreadable day.
	 */
	public static function data_locale( $ymd, $formato = null, $prima_di_un_punto = false ) {
		$ymd = trim( (string) $ymd, " \t\n\r\0\x0B" );
		if ( '' === $ymd ) {
			return '';
		}
		$dt = date_create_immutable( $ymd, wp_timezone() );
		if ( ! $dt ) {
			return '';
		}
		if ( null === $formato ) {
			$formato = get_option( 'date_format' );
		}
		$sab_nella_lingua = self::data_nella_lingua_in_uso( $dt, (string) $formato );
		$sab_data         = ( null !== $sab_nella_lingua ) ? $sab_nella_lingua : (string) wp_date( (string) $formato, $dt->getTimestamp() );
		if ( $prima_di_un_punto && '.' === substr( $sab_data, -1 ) ) {
			$sab_data = substr( $sab_data, 0, -1 );
		}
		return $sab_data;
	}

	/**
	 * The date in the texts' language, but ONLY when WordPress would write it in another
	 * language; null means "leave it to wp_date()".
	 *
	 * WHY: wp_date() takes the month names from $wp_locale, which WordPress builds at
	 * start-up with the language of the site. The plugin's panel can be in another
	 * language (its own language selector, or English for the languages this plugin has
	 * no translation for), so a Polish site showed «26 lipca 2026» inside English text.
	 *
	 * THE REMEDY IS NARROW ON PURPOSE. It returns null, so nothing changes, when:
	 *  - the date format has no words (d/m/Y): nothing to translate;
	 *  - $wp_locale already writes the month in the texts' language (the common case);
	 *  - the intl extension is missing or the language is not recognised.
	 * The day is formatted at noon UTC: it is a date without a time, so no time zone can
	 * move it to the day before or after.
	 *
	 * @param DateTimeInterface $dt      The day.
	 * @param string            $formato WordPress date format.
	 * @return string|null
	 */
	private static function data_nella_lingua_in_uso( $dt, $formato ) {
		if ( ! class_exists( 'IntlDateFormatter' ) || ! preg_match( '/(?<!\\\\)[FMlD]/', $formato ) ) {
			return null;
		}
		global $wp_locale;
		$locale = self::lingua_dei_testi();
		try {
			$giorno = new DateTimeImmutable( $dt->format( 'Y-m-d' ) . ' 12:00:00', new DateTimeZone( 'UTC' ) );
			$mese   = IntlDateFormatter::formatObject( $giorno, 'LLLL', $locale );
			if ( ! is_string( $mese ) || '' === $mese ) {
				return null;
			}
			if ( $wp_locale instanceof WP_Locale && self::minuscolo( $wp_locale->get_month( $giorno->format( 'm' ) ) ) === self::minuscolo( $mese ) ) {
				return null;
			}
			$testo = IntlDateFormatter::formatObject( $giorno, [ IntlDateFormatter::LONG, IntlDateFormatter::NONE ], $locale );
		} catch ( Exception $e ) {
			return null;
		} catch ( Error $e ) {
			return null;
		}
		return ( is_string( $testo ) && '' !== $testo ) ? $testo : null;
	}

	/**
	 * The language the plugin's texts are really shown in right now.
	 *
	 * WHY NOT JUST determine_locale(): this build ships its sentences in English plus a
	 * translation file per language. WordPress uses a translation only when a file for
	 * that EXACT locale exists (in wp-content/languages/plugins, from translate.wordpress.org,
	 * or in the plugin's own languages folder) or another plugin loads one (Loco Translate);
	 * otherwise the texts stay in English. With
	 * WordPress in Polish and no Polish file, determine_locale() says pl_PL while the panel
	 * reads in English: dates built with pl_PL showed a Polish month inside English text.
	 *
	 * @return string A WordPress locale (en_US, de_DE, it_IT...).
	 */
	public static function lingua_dei_testi() {
		$locale = function_exists( 'determine_locale' ) ? (string) determine_locale() : (string) get_locale();
		/* Only a well-formed locale is used in a file name below. */
		if ( ! preg_match( '/^[A-Za-z]{2,3}(?:_[A-Za-z0-9]+)*$/', $locale ) ) {
			return 'en_US';
		}
		if ( 'en' === strtolower( (string) strstr( $locale . '_', '_', true ) ) ) {
			return $locale;
		}
		$nome     = 'sabriel-ai-' . $locale;
		$cartelle = [ trailingslashit( WP_LANG_DIR ) . 'plugins/', trailingslashit( SABRIEL_AI_DIR ) . 'languages/' ];
		foreach ( $cartelle as $cartella ) {
			if ( file_exists( $cartella . $nome . '.mo' ) || file_exists( $cartella . $nome . '.l10n.php' ) ) {
				return $locale;
			}
		}
		/* A translation loaded from another place (Loco Translate's own folder, a
		   load_textdomain_mofile filter...) means the texts are in this language too.
		   Asked only after «init»: earlier it would load the translations too soon. */
		if ( did_action( 'init' ) && ! ( get_translations_for_domain( 'sabriel-ai' ) instanceof NOOP_Translations ) ) {
			return $locale;
		}
		return 'en_US';
	}

	/**
	 * Same as wp_date( $formato, $timestamp ), but with the WORDS of the date (month,
	 * weekday, am/pm) in the language of the texts around it.
	 *
	 * WHY: wp_date() takes those words from $wp_locale, built by WordPress with the site's
	 * (or the user's) language, while the plugin's pages can be in another language: the
	 * one picked in the panel's language selector, or English when this plugin has no
	 * translation for the site's language. A date came out as «26 lipca 2026» inside an
	 * English sentence.
	 *
	 * THE REMEDY IS NARROW ON PURPOSE. The result is IDENTICAL to wp_date() when:
	 *  - the format has no words (d/m/Y H:i): nothing to translate;
	 *  - $wp_locale already writes in the texts' language, the normal case with site and
	 *    panel in the same language. This is told by comparing the FULL month and weekday
	 *    names of that date (not the abbreviations: WordPress French writes «Oct», ICU
	 *    «oct.», same language);
	 *  - the intl extension is missing, or WordPress has no $wp_locale yet.
	 * Only in the mixed case the WORDS come from IntlDateFormatter in the texts' language;
	 * order, numbers, separators and time format stay the ones the owner picked in
	 * Settings > General. The format is read character by character as wp_date() does
	 * («r» expanded, characters after a backslash left alone, words protected with
	 * addcslashes()), the date is in the site's time zone and the same 'wp_date' filter
	 * runs at the end. The month takes its declined form («17 октября») when the day
	 * comes before it in the format, with the same rule as wp_maybe_decline_date().
	 * The words are asked to ICU for the site's wall-clock time written as UTC, so the
	 * day and month are always those of the date shown, whatever the time zone.
	 *
	 * @param int|string|null $timestamp Unix timestamp, as in wp_date().
	 * @param string          $formato   PHP/WordPress date format.
	 * @param string          $lingua    Optional: the language of the texts around the date, when
	 *                                   the caller knows it (the exported documentation is written
	 *                                   in the language chosen for the file, even when WordPress
	 *                                   could not switch to it). Empty: lingua_dei_testi().
	 * @return string|false As wp_date(): false when the timestamp is not a number.
	 */
	public static function data_ora_locale( $timestamp, $formato, $lingua = '' ) {
		global $wp_locale;
		$formato = (string) $formato;
		if ( null === $timestamp ) {
			$timestamp = time();
		}
		if ( ! is_numeric( $timestamp )
			|| ! class_exists( 'IntlDateFormatter' )
			|| ! ( $wp_locale instanceof WP_Locale )
			|| empty( $wp_locale->month )
			|| empty( $wp_locale->weekday ) ) {
			return wp_date( $formato, $timestamp );
		}
		/* Same expansion as wp_date(): «r» contains the weekday and the month. */
		$sciolto = (string) preg_replace( '/(?<!\\\\)r/', DATE_RFC2822, $formato );
		$lungo   = strlen( $sciolto );
		$parole  = false;
		for ( $i = 0; $i < $lungo; $i++ ) {
			if ( '\\' === $sciolto[ $i ] ) {
				$i++;
				continue;
			}
			if ( false !== strpos( 'DFlMaA', $sciolto[ $i ] ) ) {
				$parole = true;
				break;
			}
		}
		if ( ! $parole ) {
			return wp_date( $formato, $timestamp );
		}

		$fuso   = wp_timezone();
		$quando = date_create( '@' . $timestamp );
		if ( false === $quando ) {
			return wp_date( $formato, $timestamp );
		}
		$quando->setTimezone( $fuso );
		$lingua = ( is_string( $lingua ) && preg_match( '/^[A-Za-z]{2,3}(?:_[A-Za-z0-9]+)*$/', $lingua ) ) ? $lingua : self::lingua_dei_testi();
		/* The site's wall-clock time written as UTC: ICU works in UTC and cannot move the day. */
		$orologio = $quando->getTimestamp() + $quando->getOffset();

		$mese_icu   = self::parola_icu( $lingua, 'LLLL', $orologio );
		$giorno_icu = self::parola_icu( $lingua, 'cccc', $orologio );
		if ( null === $mese_icu || null === $giorno_icu ) {
			return wp_date( $formato, $timestamp );
		}
		$mese_wp   = (string) $wp_locale->get_month( $quando->format( 'm' ) );
		$giorno_wp = (string) $wp_locale->get_weekday( (int) $quando->format( 'w' ) );
		if ( self::stessa_parola( $mese_wp, $mese_icu ) && self::stessa_parola( $giorno_wp, $giorno_icu ) ) {
			/* WordPress already writes in the texts' language: nothing to change. */
			return wp_date( $formato, $timestamp );
		}

		$declina_mese  = (bool) preg_match( '#[dj]\.? F#', $sciolto );
		$declina_breve = (bool) preg_match( '#[dj]\.? M#', $sciolto );
		$nuovo         = '';
		for ( $i = 0; $i < $lungo; $i++ ) {
			$c      = $sciolto[ $i ];
			$parola = null;
			switch ( $c ) {
				case 'D':
					$parola = self::parola_icu( $lingua, 'ccc', $orologio );
					break;
				case 'l':
					$parola = $giorno_icu;
					break;
				case 'F':
					$parola = $declina_mese ? self::parola_icu( $lingua, 'MMMM', $orologio ) : $mese_icu;
					break;
				case 'M':
					$parola = self::parola_icu( $lingua, $declina_breve ? 'MMM' : 'LLL', $orologio );
					break;
				case 'a':
				case 'A':
					$parola = self::parola_icu( $lingua, 'a', $orologio );
					if ( null !== $parola ) {
						$parola = ( 'a' === $c ) ? self::minuscolo( $parola ) : self::maiuscolo( $parola );
					}
					break;
				case '\\':
					$nuovo .= $c;
					/* The character after a backslash goes through unchanged, as in wp_date(). */
					if ( $i < $lungo ) {
						$nuovo .= $sciolto[ ++$i ] ?? '';
					}
					continue 2;
			}
			if ( null === $parola && false !== strpos( 'DFlMaA', $c ) ) {
				/* ICU gave no answer for this word: the whole date goes back to WordPress. */
				return wp_date( $formato, $timestamp );
			}
			$nuovo .= ( null === $parola ) ? $c : addcslashes( $parola, '\\A..Za..z' );
		}
		$data = $quando->format( $nuovo );
		// The WordPress filter that wp_date() applies, with the same arguments.
		return apply_filters( 'wp_date', $data, $sciolto, $timestamp, $fuso ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WordPress filter, applied exactly as wp_date() applies it.
	}

	/**
	 * One word of a date (month, weekday, am/pm) written by ICU in a language.
	 * Gregorian calendar and UTC time zone are fixed: see data_ora_locale().
	 *
	 * @param string $lingua   Locale (de_DE, ru_RU...).
	 * @param string $schema   ICU pattern of the word (LLLL, MMMM, cccc, a...).
	 * @param int    $orologio The site's wall-clock time as a UTC timestamp.
	 * @return string|null The word, or null when ICU gives no answer.
	 */
	private static function parola_icu( $lingua, $schema, $orologio ) {
		static $formatori = [];
		$chiave = $lingua . '|' . $schema;
		try {
			if ( ! isset( $formatori[ $chiave ] ) ) {
				$formatori[ $chiave ] = new IntlDateFormatter( $lingua, IntlDateFormatter::NONE, IntlDateFormatter::NONE, 'UTC', IntlDateFormatter::GREGORIAN, $schema );
			}
			$testo = $formatori[ $chiave ]->format( $orologio );
		} catch ( Exception $e ) {
			return null;
		} catch ( Error $e ) {
			return null;
		}
		return ( is_string( $testo ) && '' !== trim( $testo, " \t\n\r\0\x0B" ) ) ? $testo : null;
	}

	/**
	 * True when two names (from WordPress and from ICU) are the same word, ignoring case,
	 * surrounding spaces and Unicode form (WordPress Russian writes «Октябрь», ICU «октябрь»).
	 *
	 * @param string $a First name.
	 * @param string $b Second name.
	 * @return bool
	 */
	private static function stessa_parola( $a, $b ) {
		$a = trim( (string) $a, " \t\n\r\0\x0B" );
		$b = trim( (string) $b, " \t\n\r\0\x0B" );
		if ( class_exists( 'Normalizer' ) ) {
			$a = (string) Normalizer::normalize( $a, Normalizer::FORM_C );
			$b = (string) Normalizer::normalize( $b, Normalizer::FORM_C );
		}
		return '' !== $a && self::minuscolo( $a ) === self::minuscolo( $b );
	}

	public static function nome_lingua_bot( $codice_scelto = '' ) {
		$nomi = [
			'it' => 'Italian', 'en' => 'English', 'es' => 'Spanish', 'fr' => 'French',
			'de' => 'German', 'pt' => 'Portuguese', 'nl' => 'Dutch', 'ru' => 'Russian',
			'id' => 'Indonesian',
		];
		/* A code handed in by the caller (the setup wizard, before anything is saved) wins. */
		if ( is_string( $codice_scelto ) && isset( $nomi[ $codice_scelto ] ) ) {
			return $nomi[ $codice_scelto ];
		}
		$codice = 'it';
		if ( class_exists( 'Sabriel_Module_Settings' ) && method_exists( 'Sabriel_Module_Settings', 'bot_lingua_con_rilevamento' ) ) {
			$codice = (string) Sabriel_Module_Settings::bot_lingua_con_rilevamento();
		}
		return $nomi[ $codice ] ?? $nomi['it'];
	}

	public static function firma_token( $materiale ) {
		return hash_hmac( 'sha256', (string) $materiale, wp_salt( 'auth' ) );
	}

	public static function firma_token_valida( $materiale, $token ) {
		if ( ! is_string( $token ) || '' === $token ) {
			return false;
		}
		if ( hash_equals( self::firma_token( $materiale ), $token ) ) {
			return true;
		}
		/*
		 * Second door, only for links signed by older versions (signature made with AUTH_KEY).
		 * It holds ONLY when AUTH_KEY is a real key: with the WordPress sample phrase («put your unique
		 * phrase here») or a short key anybody could forge the signature, and wp_salt() itself does not use
		 * it in that case. Do not widen this check.
		 */
		if ( defined( 'AUTH_KEY' ) && is_string( AUTH_KEY ) && strlen( AUTH_KEY ) >= 32
			&& false === strpos( AUTH_KEY, 'put your unique phrase here' )
			&& hash_equals( hash_hmac( 'sha256', (string) $materiale, AUTH_KEY ), $token ) ) {
			return true;
		}
		return false;
	}

	/*
	 * The signature of a bot text, tied to that text and to that address.
	 * The chat summary (/transcript) comes from the browser: the bot lines it carries only
	 * count if the server really sent them to that address. The signature is made when the
	 * reply leaves (class-module-chat.php) and checked in
	 * Sabriel_Module_Contatto::voci_del_riepilogo(). Same key as firma_token(), no expiry: a
	 * summary can be sent days later, from a saved conversation.
	 */
	public static function firma_testo_bot( $email, $testo ) {
		return self::firma_token( 'risposta|' . strtolower( trim( (string) $email ) ) . '|' . (string) $testo );
	}

	public static function testo_bot_firmato( $email, $testo, $firma ) {
		return self::firma_token_valida( 'risposta|' . strtolower( trim( (string) $email ) ) . '|' . (string) $testo, $firma );
	}

	/*
	 * A bot reply as the visitor sees it in the chat, rebuilt here for the summary.
	 * Twin copy of the cleaning in public/js/widget-body.js: the start of the reply in send()
	 * (long dashes, a first line of punctuation only) and sabPulisciMarcatoriSpenti() with
	 * every marker off, since nothing runs inside an email. If the widget cleaning changes,
	 * change this too.
	 */
	public static function pulisci_testo_bot( $testo ) {
		$t = trim( (string) $testo );
		$t = str_replace( [ "\u{2014}", "\u{2013}" ], [ ',', '-' ], $t );
		$t = trim( (string) preg_replace( '/^\s*[.\-\x{2013}\x{2014}]{1,3}\s*\n+/u', '', $t ) );
		$t = self::togli_ragionamento( $t );
		return self::togli_marcatori_bot( $t );
	}

	/*
	 * The model's internal reasoning, if it wrote it in the reply: the reasoning tags and, at the start, the paragraphs
	 * of its plan and the sentence saying which language the bot will answer in. Twin copy of sabTogliRagionamento() in public/js/widget-body.js, where the history is: if it changes
	 * there, change it here too.
	 */
	public static function togli_ragionamento( $testo ) {
		$t = (string) $testo;
		$s = (string) preg_replace( '/<(reasoning_effort|reasoning|thinking|think)\b[^>]*>[\s\S]*?<\/\1\s*>/iu', '', $t );
		$s = (string) preg_replace( '/<\/?(?:reasoning_effort|reasoning|thinking|think)\b[^>]*>/iu', '', $s );
		/* only at the top, before the first real paragraph: the bot deciding what to do with the customer in the third person,
		   telling what the system found, or starting a sentence by quoting the rules */
		$testa = [
			'/\bI (?:should|need to|must|have to) (?:show|reply|answer|respond|use|put|write|offer|say|give|list|keep|avoid|not)\b[\s\S]*\bthe (?:customer|client)\b|\bthe (?:customer|client)\b[\s\S]*\bI (?:should|need to|must|have to) (?:show|reply|answer|respond|use|put|write|offer|say|give|list|keep|avoid|not)\b/iu',
			'/\b(?:catalog(?:ue)? lookup|product lookup|the lookup)\b|\bthe rule(?: says)?:|\bthen \[(?:PORTFOLIO|BOOKING|AUTOBOOK|PREVENTIVO|SITEAUDIT|LIVE)\b/iu',
			'/(?:^\s*|[.!?]\s+)(?:Per (?:the )?rules?|Per de regels|Per regel):/iu',
			/* (5 November 2026, round 18) the engine's notes to itself: see sabTogliRagionamento() in public/js/widget-body.js */
			'/^\s*(?:the )?customer[\'\x{2019}]s words\s*:/iu',
			'/\b[Uu]se (?:the )?(?:\[(?:PORTFOLIO|BOOKING|AUTOBOOK|PREVENTIVO|SITEAUDIT|LIVE)\b|(?:PORTFOLIO|BOOKING|AUTOBOOK|PREVENTIVO|SITEAUDIT|LIVE) marker\b)/u',
			'/^\s*(?:italian|english|german|spanish|french|portuguese|dutch|russian|indonesian|italiano|inglese|tedesco|spagnolo|francese|portoghese|olandese|russo|indonesiano)\s*[,:;(-]\s*(?:in)?formale?(?:\s+(?:register|tone|tono|registro))?(?:\s*[("\x{201c}\'\x{ab}]?\s*(?:je|jij|u|du|sie|tu|vous|вы|ты|kamu|anda|usted|tú|você|voi|lei|you)(?:\s*[\/,]\s*(?:je|jij|u|du|sie|tu|vous|вы|ты|kamu|anda|usted|tú|você|voi|lei|you))*\s*[)"\x{201d}\'\x{bb}]?)?\s*[.)]?\s*$/iu',
			/* (7 November 2026, round 19) reasoning spread over several paragraphs before the reply, three rules with two signs
			   in the same paragraph: see sabTogliRagionamento() in public/js/widget-body.js */
			'/^(?=[\s\S]*\b(?:in)?formal\s+["\x{201c}\'(\x{ab}]\s*(?:je|jij|du|tu|vous|u|sie|usted|lei|voi|kamu|anda)(?![A-Za-z]))(?=[\s\S]*(?:^\s*Keep it (?:short|brief)\b|\bwithout inventing\b|\bI (?:should|must|need to|have to) only\b|\bI (?:shouldn[\'\x{2019}]t|should not|must not) (?:mention|state|invent|add|say)\b(?!\s+(?:that|you)\b)))/iu',
			'/^(?=\s*Keep it (?:short|brief)\b)(?=[\s\S]*(?:\bwithout inventing\b|\bI (?:should|must|need to|have to) only\b|\bI (?:shouldn[\'\x{2019}]t|should not|must not) (?:mention|state|invent|add|say)\b(?!\s+(?:that|you)\b)))/iu',
			'/^(?=[\s\S]*\bthe (?:client|customer)(?:[\'\x{2019}]s (?:language|words|message|question)\b| (?:is asking|asks|asked|wants|wanted|is writing|writes|wrote|says|said|is looking for|requests|requested)\b))(?=[\s\S]*(?:\bso I(?:[\'\x{2019}]ll| will| can)? (?:answer|reply|respond)\b(?!\s+in\b)|\bI(?:[\'\x{2019}]ll| will| can| should)? (?:answer|reply|respond) directly\b))/iu',
			'/^(?=[\s\S]*\bI (?:shouldn[\'\x{2019}]t|should not|must not|mustn[\'\x{2019}]t) (?:state|mention|say|write|invent|show|give|use|add|quote)\b(?!\s+(?:you|this|that|so|it)\b))(?=[\s\S]*\b(?:catalog(?:ue)?|lookup|surfaced|the system|the prompt|the rules|the instructions)\b)/iu',
		];
		/* the sentence saying which language it will answer in (used below and at the end) */
		$lingua = '/^([^.!?:\n]{0,160}?(?:\bso (?:I(?:\'ll| will)? )?(?:answer|reply|respond)\b|\bI(?:\'ll| will)? (?:answer|reply|respond)\b|\bquindi rispondo\b|\brispondo\b|\bantworte ich\b|\bich antworte\b|\bik antwoord\b|\bantwoord ik\b|\brespondo\b|\bje r[ée]ponds\b|отвечу|отвечаю|\bsaya (?:akan )?menjawab\b))([^.!?:\n]*)[.!?:]?\s*/iu';
		$nome   = '/\b(?:italian|italien|italiaans|ingl[eéê]s|english|englisch|anglais|engels|inggris|german|tedesco|deutsch|alem[aá]n|allemand|alem[aã]o|duits|jerman|spanish|spagnolo|spanisch|espa[ñn]ol|espagnol|espanhol|spaans|spanyol|french|francese|franz[oö]sisch|franc[eéê]s|fran[çc]ais|frans|prancis|portuguese|portoghese|portugiesisch|portugu[eéê]s|portugais|portugees|portugis|dutch|olandese|niederl[aä]ndisch|holl[aä]ndisch|neerland[eé]s|holand[eéê]s|n[ée]erlandais|nederlands|belanda|russian|russo|russisch|ruso|russe|rusia|indonesian|indonesisch|indonesio|indon[ée]sien|indon[eé]sio|indonesia)|английск|немецк|испанск|французск|португальск|нидерландск|голландск|русск|индонезийск/iu';
		/* (7 November 2026, round 19e) English reasoning in front of a reply in another language: see
		   testa_in_inglese() and sabTogliRagionamento() in public/js/widget-body.js */
		$parti    = array_map( 'strval', (array) preg_split( '/\n[ \t]*\n/u', $s ) );
		$taglia   = self::testa_in_inglese( $parti, $testa, $lingua, $nome );
		$tenute   = [];
		$tolto    = ( $s !== $t );
		$in_testa = true;
		foreach ( $parti as $n => $p ) {
			$via = $n < $taglia;
			if ( ! $via && $in_testa ) {
				$via = self::parla_del_marcatore( $p );
				foreach ( $testa as $regola ) {
					if ( $via ) {
						break;
					}
					$via = (bool) preg_match( $regola, $p );
				}
			}
			if ( ! $via ) {
				$tenute[] = $p;
				if ( preg_match( '/\S/u', $p ) ) {
					$in_testa = false;
				}
				continue;
			}
			$tolto = true;
			if ( preg_match( '/(?:\[(?:PORTFOLIO|BOOKING|AUTOBOOK|PREVENTIVO|SITEAUDIT|LIVE)\b[^\]]*\]\s*)+$/iu', trim( $p, " \t\n\r\0\x0B" ), $m ) ) {
				$tenute[] = trim( $m[0], " \t\n\r\0\x0B" );
			}
		}
		/* at the start, the sentence saying which language it will answer in: only if it talks about the question or the customer
		   and names a language right after the verb (30 characters at most: «so I answer in Dutch», not «antworte ... nach Italien») */
		$primo = 0;
		while ( $primo < count( $tenute ) && ! preg_match( '/\S/u', $tenute[ $primo ] ) ) {
			++$primo;
		}
		if ( $primo < count( $tenute )
			&& preg_match( $lingua, $tenute[ $primo ], $m2 )
			&& preg_match( '/question|domanda|vraag|frage|pregunta|pergunta|вопрос|pertanyaan|client|customer|cliente|kunde|klant|клиент|pelanggan|should I/iu', $m2[0] )
			&& preg_match( $nome, mb_substr( $m2[2], 0, 30, 'UTF-8' ) ) ) {
			$tenute[ $primo ] = trim( substr( $tenute[ $primo ], strlen( $m2[0] ) ), " \t\n\r\0\x0B" );
			if ( '' === $tenute[ $primo ] ) {
				array_splice( $tenute, $primo, 1 );
			}
			$tolto = true;
		}
		/* nothing to remove: the text stays identical, line breaks included */
		if ( ! $tolto ) {
			return trim( $t, " \t\n\r\0\x0B" );
		}
		$fuori = trim( (string) preg_replace( '/\n{3,}/u', "\n\n", implode( "\n\n", $tenute ) ), " \t\n\r\0\x0B" );
		return preg_match( '/\S/u', (string) preg_replace( '/\[[^\]]*\]/u', '', $fuori ) ) ? $fuori : trim( $t, " \t\n\r\0\x0B" );
	}

	/*
	 * The bot talking about the marker (see togli_ragionamento()): «marker» or «marcatore» outside the brackets and in no
	 * bracket (a shop that sells markers writes [PORTFOLIO:marker copic]), with a bare marker or the word right next to it.
	 * Twin copy of parlaDelMarcatore() inside sabTogliRagionamento() in public/js/widget-body.js.
	 */
	private static function parla_del_marcatore( $p ) {
		if ( ! preg_match_all( '/\[(?:PORTFOLIO|BOOKING|AUTOBOOK|PREVENTIVO|SITEAUDIT|LIVE)\b[^\]]*\]/iu', $p, $dentro ) ) {
			return false;
		}
		if ( ! preg_match( '/\b(?:marker|marcatore)\b/iu', (string) preg_replace( '/\[[^\]]*\]/u', ' ', $p ) ) || preg_match( '/\b(?:marker|marcatore)\b/iu', implode( ' ', $dentro[0] ) ) ) {
			return false;
		}
		return (bool) preg_match( '/\[(?:PORTFOLIO|BOOKING|AUTOBOOK|PREVENTIVO|SITEAUDIT|LIVE)\]/iu', $p ) || (bool) preg_match( '/\]\s*(?:marker|marcatore)\b|\b(?:marker|marcatore)\s*\[/iu', $p );
	}

	/* Only the real markers, with the punctuation mark that follows them (as in the widget). */
	/**
	 * (7 November 2026, round 19e) How many paragraphs at the top are English reasoning in front of a reply in another
	 * language (0 when the rule does not apply). Twin copy of the part of sabTogliRagionamento() in
	 * public/js/widget-body.js that computes «taglia», where the history is: if it changes there, change it here too.
	 *
	 * @param string[] $parti  The reply's paragraphs.
	 * @param string[] $testa  The rules of the reasoning at the top.
	 * @param string   $lingua The sentence saying which language it will answer in.
	 * @param string   $nome   The language names.
	 * @return int
	 */
	private static function testa_in_inglese( $parti, $testa, $lingua, $nome ) {
		$parole = [
			'en' => "the and to that this with for you they their not should shouldn't must can can't would be at from about if but or only don't just which what have has there here then than any it it's i'm i'll i've my our your are isn't doesn't user customer client",
			'nl' => 'de het een en van dat die ik je jij jou jouw wij ons onze voor met op niet maar zijn wat bij zie wil heb hebben hebt kost nog ook zo dan deze dit hem welke laat kunt zal graag geen er kan hier u',
			'de' => 'der die das und ist nicht ich du sie wir ein eine einen mit für auf zu den dem es sind haben wie auch noch gibt ihr ihnen bei oder aber kein keine unsere unser gerne sehr hier dich dir euch',
			'it' => 'il la le lo gli un una e è di che per non sono ho abbiamo ti della del nel questo questa anche più ci con se ma mi',
			'fr' => 'le la les et est pour avec ne pas nous vous du des une un sur dans ce cette mais aussi très je il elle qui que au aux en notre votre nos vos',
			'es' => 'el la los las y es de que un una por para con del al lo le se te muy pero también está este esta puedo hay tenemos nuestro nuestra su sus como',
			'pt' => 'o os e é de que um uma para com não temos do da dos das em se mas também você está isso este esta nosso nossa seu sua por ao à',
			'id' => 'yang dan di untuk dengan ini itu kami anda ada tidak bisa saya akan dari ke juga kamu kita apa sudah harga',
		];
		$nomi  = [
			'nl' => '/\b(?:dutch|nederlands|olandese|niederl[aä]ndisch|holl[aä]ndisch|n[ée]erlandais|neerland[eé]s|holand[eéê]s|belanda)\b/iu',
			'de' => '/\b(?:german|deutsch|tedesco|allemand|alem[aá]n|alem[aã]o|duits|jerman)\b/iu',
			'it' => '/\b(?:italian|italiano|italienisch|italien|italiaans)\b/iu',
			'fr' => '/\b(?:french|fran[çc]ais|francese|franz[oö]sisch|franc[eéê]s|frans|prancis)\b/iu',
			'es' => '/\b(?:spanish|espa[ñn]ol|spagnolo|spanisch|espagnol|espanhol|spaans|spanyol)\b/iu',
			'pt' => '/\b(?:portuguese|portugu[eéê]s|portoghese|portugiesisch|portugais|portugees|portugis)\b/iu',
			'ru' => '/\b(?:russian|russo|russisch|ruso|russe|rusia)\b|русск/iu',
			'id' => '/\b(?:indonesian|indonesio|indonesisch|indon[ée]sien|indonesiano|indonesia)\b/iu',
		];
		$segno = '/\b(?:then|write|response|answer|marker|keep|short|informal|formal|neutral|line|note|rule|rules|price|prices|user|customer|client|words|actually|wait|tone|register|reply|respond|mention|avoid|draft|final|english|dutch|german|italian|french|spanish|portuguese|russian|indonesian)\b/iu';
		$primo = 0;
		while ( $primo < count( $parti ) && ! preg_match( '/\S/u', $parti[ $primo ] ) ) {
			++$primo;
		}
		if ( $primo >= count( $parti ) ) {
			return 0;
		}
		$p0 = $parti[ $primo ];
		$ok = self::parla_del_marcatore( $p0 );
		foreach ( $testa as $regola ) {
			if ( $ok ) {
				break;
			}
			$ok = (bool) preg_match( $regola, $p0 );
		}
		if ( ! $ok && ! ( preg_match( $lingua, $p0, $m0 ) && preg_match( $nome, mb_substr( $m0[2], 0, 30, 'UTF-8' ) ) ) ) {
			return 0;
		}
		$dette = [];
		foreach ( $nomi as $l => $regola ) {
			if ( preg_match( $regola, $p0 ) ) {
				$dette[] = $l;
			}
		}
		if ( 1 !== count( $dette ) ) {
			return 0;
		}
		$l      = $dette[0];
		$en     = array_flip( explode( ' ', $parole['en'] ) );
		$suo    = 'ru' === $l ? [] : array_flip( explode( ' ', $parole[ $l ] ) );
		$classi = [];
		foreach ( $parti as $p ) {
			$classi[] = self::lingua_del_paragrafo( $p, $l, $en, $suo );
		}
		$ultima = '';
		for ( $i = count( $parti ) - 1; $i > $primo; $i-- ) {
			if ( '' !== $classi[ $i ] ) {
				$ultima = $classi[ $i ];
				break;
			}
		}
		if ( 'l' !== $ultima || 'en' !== $classi[ $primo ] ) {
			return 0;
		}
		for ( $k = $primo + 1; $k < count( $parti ); $k++ ) {
			if ( 'l' === $classi[ $k ] ) {
				break;
			}
			$scritto = self::scritto_del_paragrafo( $parti[ $k ] );
			$vuoto   = ! preg_match( '/[A-Za-z\x{c0}-\x{24f}\x{400}-\x{4ff}]/u', $scritto );
			if ( ! ( 'en' === $classi[ $k ] || ( '' === $classi[ $k ] && ( $vuoto || preg_match( $segno, $scritto ) ) ) ) ) {
				break;
			}
		}
		return $k;
	}

	/**
	 * A paragraph's text without markers, links and quoted pieces (see testa_in_inglese()).
	 *
	 * @param string $p The paragraph.
	 * @return string
	 */
	private static function scritto_del_paragrafo( $p ) {
		$p = (string) preg_replace( '/\[[^\]]*\]/u', ' ', (string) $p );
		$p = (string) preg_replace( '/https?:\/\/\S+/u', ' ', $p );
		$p = (string) preg_replace( '/«[^»]*»?|"[^"]*"?|\x{201c}[^\x{201d}]*\x{201d}?|\x{201e}[^\x{201c}\x{201d}]*[\x{201c}\x{201d}]?/u', ' ', $p );
		return str_replace( "\u{2019}", "'", $p );
	}

	/**
	 * A paragraph's language between English and the one named in the reasoning: «l», «en» or nothing when it is not
	 * clear (see testa_in_inglese()).
	 *
	 * @param string $p   The paragraph.
	 * @param string $l   The language named in the reasoning.
	 * @param array  $en  English small words.
	 * @param array  $suo That language's small words.
	 * @return string
	 */
	private static function lingua_del_paragrafo( $p, $l, $en, $suo ) {
		preg_match_all( '/[a-z\x{df}-\x{ff}\x{400}-\x{4ff}\']+/u', self::minuscolo( self::scritto_del_paragrafo( $p ) ), $w ); /* fallback without mbstring */
		$a = 0;
		$b = 0;
		foreach ( $w[0] as $x ) {
			if ( isset( $en[ $x ] ) ) {
				++$a;
			}
			if ( 'ru' === $l ? (bool) preg_match( '/[\x{400}-\x{4ff}]/u', $x ) : isset( $suo[ $x ] ) ) {
				++$b;
			}
		}
		if ( $b >= 2 && $b >= 2 * $a ) {
			return 'l';
		}
		if ( $a >= 2 && $a >= 2 * $b ) {
			return 'en';
		}
		return '';
	}

	public static function togli_marcatori_bot( $testo ) {
		return trim( (string) preg_replace(
			[
				'/\[(?:LIVE|BOOKING)\]\s*[.,;:!?]?/iu',
				'/\[(?:AUTOBOOK|PREVENTIVO|SITEAUDIT)(?::[^\]]*)?\]\s*[.,;:!?]?/iu',
				'/\[PORTFOLIO[^\]]*\]\s*[.,;:!?]?/iu',
			],
			'',
			(string) $testo
		) );
	}

	/*
	 * The VERIFIED text of a bot line, ready for an email: bold and links as in the chat
	 * (parseMsg() in the widget). Before, the summary showed the hand-written asterisks and
	 * links, «**price**» and «[see here](https://...)», and also «[LIVE]».
	 * Only for verified lines (signature or widget sentence): the visitor's words stay plain
	 * text, never clickable links.
	 */
	public static function testo_bot_html( $testo, $colore_link ) {
		$parti = preg_split( '/(\[[^\]\n]*\]\((?:https?:\/\/|mailto:)[^\s)"\']+\))/u', (string) $testo, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $parti ) ) {
			return nl2br( esc_html( (string) $testo ) );
		}
		$html = '';
		foreach ( $parti as $i => $parte ) {
			if ( 1 === $i % 2 && preg_match( '/^\[([^\]\n]*)\]\(([^\s)"\']+)\)$/u', $parte, $link ) ) {
				$url = esc_url( $link[2], [ 'http', 'https', 'mailto' ] );
				if ( '' !== $url ) {
					$etichetta = '' !== trim( $link[1] ) ? $link[1] : (string) preg_replace( '/^mailto:/i', '', $link[2] );
					if ( self::link_del_sito( $link[2] ) ) {
						$html .= '<a href="' . $url . '" style="color:' . esc_attr( $colore_link ) . '">' . self::grassetto_html( esc_html( $etichetta ) ) . '</a>';
					} else {
						/* A link to another site is never hidden behind a label. The summary
						   leaves this site for the address typed in the widget: a clickable link to
						   another domain, with the real address hidden behind its label, would be
						   a perfect lure if someone talked the AI into repeating it. It comes out
						   as text with the full address, like testo_bot_semplice(). */
						$sab_indirizzo = (string) preg_replace( '/^mailto:/i', '', $link[2] );
						$html         .= self::grassetto_html( esc_html( trim( $etichetta ) === $sab_indirizzo ? $sab_indirizzo : $etichetta . ' (' . $sab_indirizzo . ')' ) );
					}
					continue;
				}
			}
			$html .= self::grassetto_html( esc_html( $parte ) );
		}
		return nl2br( (string) preg_replace( '/^[-\x{2022}]\s/mu', "\u{2022} ", $html ) );
	}

	/*
	 * True for a link that may stay clickable in the summary: a page of THIS site (same
	 * domain, with or without «www.») or the business support email. Everything else comes
	 * out as text, with the full address.
	 */
	private static function link_del_sito( $url ) {
		$url = (string) $url;
		if ( 0 === stripos( $url, 'mailto:' ) ) {
			$sab_a        = strtolower( trim( rawurldecode( (string) preg_replace( '/\?.*$/s', '', substr( $url, 7 ) ) ) ) );
			$sab_supporto = class_exists( 'Sabriel_Module_Settings' ) ? (string) Sabriel_Module_Settings::get( 'support_email' ) : '';
			if ( '' === $sab_supporto ) {
				$sab_supporto = (string) get_option( 'admin_email' );
			}
			return '' !== $sab_a && strtolower( trim( $sab_supporto ) ) === $sab_a;
		}
		$sab_host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$sab_sito = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$sab_host = (string) preg_replace( '/^www\./', '', $sab_host );
		$sab_sito = (string) preg_replace( '/^www\./', '', $sab_sito );
		return '' !== $sab_host && $sab_host === $sab_sito;
	}

	/* The same verified line as plain text, for the team summary (no HTML there). */
	public static function testo_bot_semplice( $testo ) {
		$t = (string) preg_replace_callback(
			'/\[([^\]\n]*)\]\(((?:https?:\/\/|mailto:)[^\s)"\']+)\)/u',
			function ( $m ) {
				$url = (string) preg_replace( '/^mailto:/i', '', $m[2] );
				return ( '' === trim( $m[1] ) || trim( $m[1] ) === $url ) ? $url : $m[1] . ' (' . $url . ')';
			},
			(string) $testo
		);
		return (string) preg_replace( '/\*\*([^*\n]+)\*\*/u', '$1', $t );
	}

	private static function grassetto_html( $html ) {
		return (string) preg_replace( '/\*\*([^*\n]+)\*\*/u', '<strong>$1</strong>', (string) $html );
	}

	const FRENO_INDICE      = 'sabriel_ai_freni_attivi';
	const FRENO_INDICE_MAX  = 5000;
	/* On an internal address every visitor shares one network address: the address count of the chat is worth this many times the per-person limit. */
	const FRENO_FATTORE_IP  = 10;

	/**
	 * Writes the key of a limit in the index, for «Unlock limits» (freno_azzera()).
	 * (fix 4, November 2026) Only real transients need it: the counters in the plugin's own memory are found by
	 * Sabriel_Memoria::cancella_prefissi(). Before, every new counter rewrote the whole index (up to 5000 entries)
	 * for nothing. $transient = true for a limit that stays a transient even when the memory is ready (the traffic).
	 *
	 * @param string $chiave    Name of the limit.
	 * @param int    $durata    Seconds.
	 * @param bool   $transient True when the limit is written with set_transient().
	 */
	public static function freno_ricorda_chiave( $chiave, $durata, $transient = false ) {
		if ( ! $transient && class_exists( 'Sabriel_Memoria' ) && Sabriel_Memoria::pronta() ) {
			return;
		}
		$indice = get_option( self::FRENO_INDICE, [] );
		if ( ! is_array( $indice ) ) {
			$indice = [];
		}
		$adesso = time();
		if ( isset( $indice[ $chiave ] ) && $indice[ $chiave ] > $adesso ) {
			return;
		}
		foreach ( $indice as $k => $scade ) {
			if ( (int) $scade <= $adesso ) {
				unset( $indice[ $k ] );
			}
		}
		if ( count( $indice ) >= self::FRENO_INDICE_MAX ) {
			asort( $indice );
			$indice = array_slice( $indice, (int) ( self::FRENO_INDICE_MAX / 2 ), null, true );
		}
		$indice[ $chiave ] = $adesso + max( 1, (int) $durata );
		update_option( self::FRENO_INDICE, $indice, false );
	}

	public static function freno_azzera( $prefissi ) {
		global $wpdb;
		$prefissi = (array) $prefissi;
		$tolti    = 0;
		/* (fix 4, November 2026) the counters that now live in the plugin's own memory (Sabriel_Memoria), one row each */
		if ( class_exists( 'Sabriel_Memoria' ) ) {
			$tolti += Sabriel_Memoria::cancella_prefissi( $prefissi );
		}

		$indice = get_option( self::FRENO_INDICE, [] );
		if ( is_array( $indice ) && $indice ) {
			foreach ( array_keys( $indice ) as $chiave ) {
				foreach ( $prefissi as $p ) {
					if ( 0 === strpos( $chiave, $p ) ) {
						/* only what was really there as a transient is counted: the counters in the plugin's memory
						   were already counted by cancella_prefissi() above */
						if ( delete_transient( $chiave ) ) {
							$tolti++;
						}
						unset( $indice[ $chiave ] );
						break;
					}
				}
			}
			update_option( self::FRENO_INDICE, $indice, false );
		}

		if ( wp_using_ext_object_cache() ) {
			return $tolti;
		}

		$righe = 0;
		foreach ( $prefissi as $p ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- transients are selected by name prefix, which no WordPress function can do; this branch only runs when there is no external object cache, and deletion goes through delete_transient().
			$nomi = $wpdb->get_col( $wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT %d",
				$wpdb->esc_like( '_transient_' . $p ) . '%',
				self::FRENO_INDICE_MAX
			) );
			foreach ( (array) $nomi as $nome ) {
				delete_transient( substr( (string) $nome, strlen( '_transient_' ) ) );
				$righe++;
			}
		}
		return $tolti + $righe;
	}

	/**
	 * A SHORT LOCK FOR THE LIMIT COUNTERS.
	 * The counters are «read the number, then write it back plus one» in two moments: two requests arriving at
	 * the same instant read the same number and counted only one. Whoever sent bursts in parallel got more paid
	 * calls than the limit allows. The lock queues the requests of the same address for the few milliseconds of
	 * the count.
	 * SAFETY EXIT: if the lock cannot be taken (a database without GET_LOCK, the wait runs out, an external cache
	 * that does not answer) it returns null and the count goes on WITHOUT the lock, that is as before this change.
	 * It must never block or break the chat: do not turn it into an error.
	 * With an external object cache (Redis, Memcached) the transients are not in the database: there the lock is
	 * a key added with wp_cache_add(), which succeeds for one caller only. Without it, it is MySQL's GET_LOCK,
	 * which the database releases by itself when the connection closes (no lock left hanging).
	 * Database errors are silenced for a moment: printed inside the JSON answer of a public route they would make
	 * it unreadable for the widget.
	 *
	 * @param string $nome Name of what is protected (the key of the address bucket).
	 * @return array|null The lock, to pass to freno_sblocca(); null if it was not taken.
	 */
	public static function freno_lucchetto( $nome ) {
		global $wpdb;
		$sab_nome = 'sab_' . md5( ( defined( 'DB_NAME' ) ? DB_NAME : '' ) . '|' . $wpdb->prefix . '|' . (string) $nome );
		if ( wp_using_ext_object_cache() ) {
			for ( $sab_giro = 0; $sab_giro < 20; $sab_giro++ ) {
				if ( wp_cache_add( $sab_nome, 1, 'sabriel_ai_lucchetti', 5 ) ) {
					return [ 'cache', $sab_nome ];
				}
				usleep( 25000 );
			}
			return null;
		}
		$sab_muto  = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a named MySQL lock (GET_LOCK) has no WordPress function; it only runs without an external object cache and is released at the end of the count.
		$sab_preso = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $sab_nome, 1 ) );
		$wpdb->suppress_errors( $sab_muto );
		return ( null !== $sab_preso && 1 === (int) $sab_preso ) ? [ 'db', $sab_nome ] : null;
	}

	/** Releases the lock taken with freno_lucchetto(). With null it does nothing. */
	public static function freno_sblocca( $lucchetto ) {
		global $wpdb;
		if ( ! is_array( $lucchetto ) || 2 !== count( $lucchetto ) ) {
			return;
		}
		if ( 'cache' === $lucchetto[0] ) {
			wp_cache_delete( $lucchetto[1], 'sabriel_ai_lucchetti' );
			return;
		}
		$sab_muto = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- releases the named MySQL lock taken in freno_lucchetto(); no WordPress function exists for it.
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lucchetto[1] ) );
		$wpdb->suppress_errors( $sab_muto );
	}

	/**
	 * INSIDE THE LOCK THE COUNT MUST REALLY BE READ.
	 * WordPress keeps in memory, for the whole request, what it already read with get_transient(). The chat route
	 * looks at the buckets a first time without the lock and counts them later under the lock: without this
	 * cleanup the second read returned the in-memory copy of the first one, as old as all the time in between,
	 * and the lock was useless (bench test: 25 requests at once from the same device, 19 counted).
	 * Without an external cache only the in-memory copy is forgotten (the two options of the transient and the
	 * «does not exist» note): the real value is in the database and is not touched. With an external cache
	 * (Redis, Memcached) a forced read refreshes the in-memory copy.
	 * NO wp_cache_delete() with the external cache: there the cache IS the count, deleting it would reset the limit.
	 *
	 * @param string $chiave Name of the transient.
	 */
	public static function freno_rileggi( $chiave ) {
		/* (fix 4, November 2026) With the plugin's memory ready the counters are read from its table, always from the
		   database: there is no copy in memory to forget. Needed only when Sabriel_Memoria falls back to transients. */
		if ( class_exists( 'Sabriel_Memoria' ) && Sabriel_Memoria::pronta() ) {
			return;
		}
		$chiave = (string) $chiave;
		if ( wp_using_ext_object_cache() ) {
			wp_cache_get( $chiave, 'transient', true );
			return;
		}
		$sab_nomi = [ '_transient_' . $chiave, '_transient_timeout_' . $chiave ];
		foreach ( $sab_nomi as $sab_nome ) {
			wp_cache_delete( $sab_nome, 'options' );
		}
		$sab_non = wp_cache_get( 'notoptions', 'options' );
		if ( is_array( $sab_non ) && ( isset( $sab_non[ $sab_nomi[0] ] ) || isset( $sab_non[ $sab_nomi[1] ] ) ) ) {
			unset( $sab_non[ $sab_nomi[0] ], $sab_non[ $sab_nomi[1] ] );
			wp_cache_set( 'notoptions', $sab_non, 'options' );
		}
	}

	public static function lingua_html() {
		$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		return str_replace( '_', '-', (string) $locale );
	}

	public static function minuscolo( $testo ) {
		$testo = (string) $testo;
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $testo, 'UTF-8' ) : strtolower( $testo );
	}

	public static function maiuscolo( $testo ) {
		$testo = (string) $testo;
		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $testo, 'UTF-8' ) : strtoupper( $testo );
	}

	public static function intestazione_mittente( $nome, $indirizzo ) {
		$indirizzo = sanitize_email( (string) $indirizzo );
		if ( ! $indirizzo || ! is_email( $indirizzo ) ) {
			return '';
		}
		$nome = self::testo_una_riga( $nome );
		$nome = str_replace( [ '"', '<', '>', '\\' ], '', $nome );
		$nome = trim( $nome );
		if ( '' === $nome ) {
			return 'From: ' . $indirizzo;
		}
		return 'From: "' . $nome . '" <' . $indirizzo . '>';
	}

	/**
	 * The sender headers for every email of the plugin, in one place.
	 * Every email used to leave with the support email as sender, whatever it was. When that address is not
	 * on the site's own domain (Gmail, Yahoo: the usual case for a small business) the site's server sent
	 * mail claiming to be that address: the anti-forgery checks of mail providers (SPF, DKIM, DMARC) fail and
	 * summaries and messages ended up in spam or were rejected, while wp_mail() answered «sent».
	 * Rule: support email on the site's domain (or a subdomain): sender = support email, as before. Otherwise:
	 * sender = the address WordPress uses by default for this site (wordpress@domain), visible name = the
	 * business, and the support email in Reply-To, so whoever replies writes there.
	 * The WordPress default address is used on purpose, computed the way wp_mail() computes it: SMTP plugins
	 * recognise it as «no preference» and put their own configured sender in its place. Do not change it.
	 * On localhost or on a site reached by IP address the default address is not valid: nothing changes.
	 *
	 * @param string $nome                 Visible sender name (the business).
	 * @param string $supporto             Support email.
	 * @param bool   $rispondi_al_supporto false when the caller adds its own Reply-To (emails for the site owner).
	 * @return string[] The headers to merge with the others: From, and Reply-To when needed.
	 */
	public static function intestazioni_mittente( $nome, $supporto, $rispondi_al_supporto = true ) {
		$supporto = sanitize_email( (string) $supporto );
		if ( ! $supporto || ! is_email( $supporto ) ) {
			return [];
		}
		$sab_serie = self::mittente_di_wordpress();
		$sab_da    = ( '' === $sab_serie || self::email_del_sito( $supporto ) ) ? $supporto : $sab_serie;
		/**
		 * Filters the sender address of the plugin's emails.
		 *
		 * @param string $sab_da   The sender address chosen by the plugin.
		 * @param string $supporto The support email from the settings.
		 */
		$sab_da = sanitize_email( (string) apply_filters( 'sabriel_ai_mittente_email', $sab_da, $supporto ) );
		if ( ! $sab_da || ! is_email( $sab_da ) ) {
			$sab_da = $supporto;
		}
		$sab_testate = [ self::intestazione_mittente( $nome, $sab_da ) ];
		if ( $rispondi_al_supporto && strtolower( $sab_da ) !== strtolower( $supporto ) ) {
			$sab_testate[] = 'Reply-To: ' . $supporto;
		}
		return $sab_testate;
	}

	/**
	 * The sender address WordPress uses by default for this site, computed the way wp_mail() does:
	 * «wordpress@» plus the network domain without «www.». No lowercasing or other cleaning: SMTP plugins
	 * compare it character by character with theirs. Empty when that domain cannot hold an email address
	 * (localhost, a name without a dot, an IP address).
	 */
	public static function mittente_di_wordpress() {
		$sab_host = (string) wp_parse_url( network_home_url(), PHP_URL_HOST );
		if ( 0 === strpos( $sab_host, 'www.' ) ) {
			$sab_host = substr( $sab_host, 4 );
		}
		if ( '' === $sab_host || false === strpos( $sab_host, '.' ) || filter_var( $sab_host, FILTER_VALIDATE_IP ) ) {
			return '';
		}
		$sab_indirizzo = 'wordpress@' . $sab_host;
		return is_email( $sab_indirizzo ) ? $sab_indirizzo : '';
	}

	/** True when the email is on the site's or the network's domain, or a subdomain of it (either way round). */
	private static function email_del_sito( $email ) {
		$sab_dom = strtolower( (string) substr( (string) strrchr( (string) $email, '@' ), 1 ) );
		if ( '' === $sab_dom ) {
			return false;
		}
		foreach ( [ home_url(), network_home_url() ] as $sab_url ) {
			$sab_host = strtolower( (string) wp_parse_url( (string) $sab_url, PHP_URL_HOST ) );
			if ( 0 === strpos( $sab_host, 'www.' ) ) {
				$sab_host = substr( $sab_host, 4 );
			}
			if ( '' === $sab_host ) {
				continue;
			}
			if ( $sab_dom === $sab_host
				|| '.' . $sab_dom === substr( $sab_host, -strlen( '.' . $sab_dom ) )
				|| '.' . $sab_host === substr( $sab_dom, -strlen( '.' . $sab_host ) ) ) {
				return true;
			}
		}
		return false;
	}

	public static function testo_una_riga( $testo ) {
		$testo = (string) $testo;
		$testo = str_replace( [ "\r", "\n", "\t" ], ' ', $testo );
		$testo = trim( (string) preg_replace( '/\s+/u', ' ', $testo ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $testo, 0, 200 ) : substr( $testo, 0, 200 );
	}

	/**
	 * (Round 6, Sara's test of 15 November 2026) THE PAGE CACHE AFTER A SAVE THAT VISITORS SEE.
	 * Colours, logo, texts and the widget switches are written inside the site's pages: with a page cache plugin
	 * (LiteSpeed Cache, WP Rocket...) whoever looked at the site as a visitor kept seeing the old widget until the cache
	 * expired, sometimes for days, and the owner thought the save had not worked. After saving Appearance and Settings
	 * the plugin asks the most used page cache plugins to clear it, only with the functions and hooks those plugins offer
	 * for this, and only if they are there: it is the same as pressing their own button. No remote request from this
	 * plugin. A server cache or a CDN that has no plugin must still be cleared by hand (the documentation says so).
	 *
	 * @return string[] Names of the cache plugins that were asked to clear, for the saved message.
	 */
	public static function svuota_cache_pagine() {
		$fatti = [];
		/* LiteSpeed Cache: the tag «*» = all pages (like its own «Purge All - LSCache»). It purges through a response
		   header: when this page has already sent its headers, its public filter litespeed_delay_purge makes it keep the
		   purge in its queue and send it with the next request, instead of losing it. */
		if ( has_action( 'litespeed_purge' ) ) {
			$rimanda = static function () {
				return true;
			};
			if ( headers_sent() ) {
				add_filter( 'litespeed_delay_purge', $rimanda, 99 );
			}
			do_action( 'litespeed_purge', '*' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook of LiteSpeed Cache
			remove_filter( 'litespeed_delay_purge', $rimanda, 99 );
			$fatti[] = 'LiteSpeed Cache';
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
			$fatti[] = 'WP Rocket';
		}
		if ( function_exists( 'w3tc_flush_posts' ) ) {
			w3tc_flush_posts();
			$fatti[] = 'W3 Total Cache';
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache( is_multisite() ? get_current_blog_id() : 0 );
			$fatti[] = 'WP Super Cache';
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
			$fatti[] = 'SiteGround Optimizer';
		}
		if ( function_exists( 'wpo_cache_flush' ) ) {
			wpo_cache_flush();
			$fatti[] = 'WP-Optimize';
		}
		$azioni = [
			'wpfc_clear_all_cache'      => 'WP Fastest Cache',
			'breeze_clear_all_cache'    => 'Breeze',
			'wphb_clear_page_cache'     => 'Hummingbird',
			'rt_nginx_helper_purge_all' => 'Nginx Helper',
		];
		if ( has_action( 'cache_enabler_clear_site_cache' ) ) {
			$azioni['cache_enabler_clear_site_cache'] = 'Cache Enabler';
		} elseif ( has_action( 'cache_enabler_clear_complete_cache' ) ) {
			$azioni['cache_enabler_clear_complete_cache'] = 'Cache Enabler';
		}
		foreach ( $azioni as $azione => $nome ) {
			if ( has_action( $azione ) ) {
				do_action( $azione ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- hooks of other cache plugins
				$fatti[] = $nome;
			}
		}
		return array_values( array_unique( $fatti ) );
	}

	/**
	 * The sentence for the saved message, or '' when no page cache plugin was found.
	 *
	 * @param string[] $nomi Names returned by svuota_cache_pagine().
	 * @return string
	 */
	public static function frase_cache_svuotata( $nomi ) {
		if ( empty( $nomi ) ) {
			return '';
		}
		/* translators: %s: names of the page cache plugins that were cleared, for example «LiteSpeed Cache» */
		return ' ' . sprintf( __( 'Page cache cleared too (%s): visitors see the changes right away.', 'sabriel-ai' ), implode( ', ', array_map( 'sanitize_text_field', (array) $nomi ) ) );
	}

	/**
	 * (Giro 7a, double submit) A panel form that reaches the server twice does not do the work twice. Clicking the
	 * button several times while the page loads sent the form at every click (TESTED on the test bench with 1.0.13:
	 * 8 clicks, 8 sends): a repeated import set aside the configuration just imported as «the previous one», so the
	 * real one was lost, and «Restore» and the report went out more than once. F5 does not send the form again in the
	 * panel: WordPress rewrites the page address with history.replaceState (wp_admin_canonical_url()). The token is
	 * there for a second send that arrives anyway (browser script not running, a connection the browser retries).
	 * Each form carries a token of its own, new on every page (a hidden sab_invio field); when the work succeeds the
	 * result is kept for one day (segna_invio_fatto()) and the same token coming back finds it (invio_gia_fatto())
	 * instead of doing everything again. In the browser there is also js_un_invio_solo().
	 *
	 * @param string $azione Form name, for example 'importa_configurazione'.
	 * @return array|null The result of the first send of this same form, or null when this is the first one.
	 */
	public static function invio_gia_fatto( $azione ) {
		$sab_chiave = self::chiave_invio( $azione );
		if ( '' === $sab_chiave ) {
			return null;
		}
		$sab_fatto = get_transient( $sab_chiave );
		return is_array( $sab_fatto ) ? $sab_fatto : null;
	}

	/**
	 * (Giro 7a, double submit) Keep for one day the result of a successful send, for the token of the form.
	 *
	 * @param string $azione    Form name, the same as invio_gia_fatto().
	 * @param array  $risultato What is needed to answer again (usually ['msg' => sentence]).
	 */
	public static function segna_invio_fatto( $azione, array $risultato ) {
		$sab_chiave = self::chiave_invio( $azione );
		if ( '' !== $sab_chiave ) {
			set_transient( $sab_chiave, $risultato, DAY_IN_SECONDS );
		}
	}

	/**
	 * (Giro 7a, double submit) The sentence added to the answer when the same form arrived again.
	 *
	 * @return string
	 */
	public static function nota_invio_ripetuto() {
		return __( 'The form arrived more than once (for example with a double click): everything was done only once.', 'sabriel-ai' );
	}

	/**
	 * (Giro 7a, double submit) Transient name: user, form, token and fingerprint of the data. '' when the form has no
	 * usable token.
	 * Called only after the caller has checked the nonce of its own form.
	 *
	 * @param string $azione Form name.
	 * @return string
	 */
	private static function chiave_invio( $azione ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the caller has already checked the nonce of its form.
		$sab_gettone = ( isset( $_POST['sab_invio'] ) && is_string( $_POST['sab_invio'] ) ) ? sanitize_key( wp_unslash( $_POST['sab_invio'] ) ) : '';
		if ( '' === $sab_gettone || strlen( $sab_gettone ) > 64 ) {
			return '';
		}
		return 'sab_inv_' . md5( get_current_user_id() . '|' . (string) $azione . '|' . $sab_gettone . '|' . self::impronta_invio() );
	}

	/**
	 * (Giro 7a, double submit) Fingerprint of what the form carries: the fields, and for files their name, size and
	 * upload result. A second send of the same form (double click, retried connection) carries the very same data, so
	 * the same fingerprint. The same token with
	 * DIFFERENT data is new work instead: it can happen when the browser, going back, puts an old token back into the
	 * form and you change the file. Without the fingerprint the page would have said «done» without doing anything.
	 * The content of the files is left out on purpose: the report screenshot is moved before the work is marked as
	 * done, and the key of the check and the key of the mark must stay the same.
	 *
	 * @return string
	 */
	private static function impronta_invio() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- used only for an md5 fingerprint: never printed, never saved. The caller has checked the nonce.
		$sab_campi = is_array( $_POST ) ? $_POST : [];
		$sab_file  = [];
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- same as above: only name, size and upload result.
		foreach ( (array) $_FILES as $sab_nome => $sab_f ) {
			if ( ! is_array( $sab_f ) || ! isset( $sab_f['name'] ) || ! is_string( $sab_f['name'] ) ) {
				continue;
			}
			$sab_file[ (string) $sab_nome ] = [
				$sab_f['name'],
				isset( $sab_f['size'] ) ? (int) $sab_f['size'] : 0,
				isset( $sab_f['error'] ) ? (int) $sab_f['error'] : 0,
			];
		}
		return md5( (string) wp_json_encode( [ $sab_campi, $sab_file ] ) );
	}

	/**
	 * (Giro 7a, double submit) The JavaScript that lets a form leave only once: a second click (or Enter) while the
	 * page is loading sends nothing, and the button looks busy. The flag is raised at once, inside the submit event, so
	 * even two very fast clicks leave only once; the busy look comes a moment later, because another script may still
	 * stop the send. After 20 seconds it can be pressed again (if the first
	 * send had arrived, the server says so through the token). Coming back with the browser's Back button the form
	 * takes a new token: sending it again on purpose is new work.
	 *
	 * @param string $selettore CSS selector of the forms to protect.
	 * @return string Plain JavaScript, with no script tag around it (queue it with Sabriel_Base::script_inline()).
	 */
	public static function js_un_invio_solo( $selettore ) {
		return '(function(){'
			. 'var moduli=document.querySelectorAll(' . wp_json_encode( (string) $selettore ) . ');'
			. 'function gettone(){try{if(window.crypto&&window.crypto.randomUUID){return window.crypto.randomUUID();}}catch(e){}return Date.now().toString(36)+"-"+Math.random().toString(36).slice(2)+Math.random().toString(36).slice(2);}'
			. 'function occupato(f,si){f.dataset.sabInviato=si?"1":"";f.style.cursor=si?"progress":"";Array.prototype.forEach.call(f.querySelectorAll("button[type=submit],input[type=submit]"),function(b){b.style.opacity=si?".6":"";b.style.cursor=si?"progress":"";if(si){b.setAttribute("aria-disabled","true");}else{b.removeAttribute("aria-disabled");}});}'
			. 'Array.prototype.forEach.call(moduli,function(f){f.addEventListener("submit",function(e){'
			. 'if(f.dataset.sabInviato==="1"){e.preventDefault();e.stopImmediatePropagation();return;}'
			. 'if(e.defaultPrevented){return;}f.dataset.sabInviato="1";'
			. 'setTimeout(function(){if(e.defaultPrevented){f.dataset.sabInviato="";return;}occupato(f,true);setTimeout(function(){occupato(f,false);},20000);},0);'
			. '});});'
			. 'window.addEventListener("pageshow",function(ev){if(!ev.persisted){return;}Array.prototype.forEach.call(moduli,function(f){occupato(f,false);var g=f.querySelector("input[name=sab_invio]");if(g){g.value=gettone();}});});'
			. '})();';
	}
}
