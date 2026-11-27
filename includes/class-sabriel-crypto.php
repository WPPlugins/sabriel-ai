<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sabriel_Crypto {

	/**
	 * Whether the last call to encrypt() actually encrypted anything.
	 *
	 * ⚠ WHY THIS EXISTS. encrypt() falls back to returning the value unchanged
	 * when OpenSSL is missing or refuses to work. That fallback is deliberate:
	 * an API key that cannot be encrypted still has to be usable, otherwise the
	 * bot simply stops working on that server, but doing it in silence was the
	 * real defect: the key ended up in the database in plain text and nobody was
	 * told. Callers can now ask, and warn the person who is saving it.
	 */
	private static $ultima_cifratura_riuscita = true;

	/**
	 * True if the last encrypt() really encrypted; false if it stored plain text.
	 */
	public static function ultima_cifratura_riuscita() {
		return self::$ultima_cifratura_riuscita;
	}

	private static function get_key( $eredita = false ) {
		if ( $eredita ) {
			$materiale = ( defined( 'AUTH_KEY' ) ? AUTH_KEY : '' ) . ( defined( 'AUTH_SALT' ) ? AUTH_SALT : '' );
			if ( ! $materiale ) {
				$materiale = 'sabriel-ai-' . home_url();
			}
		} else {
			$materiale = wp_salt( 'auth' );
		}
		return hash( 'sha256', $materiale, true );
	}

	public static function cifratura_disponibile() {
		return function_exists( 'openssl_encrypt' )
			&& function_exists( 'openssl_decrypt' )
			&& in_array( 'aes-256-cbc', openssl_get_cipher_methods(), true );
	}

	/**
	 * Encrypt a value, or hand it back unchanged if this server cannot encrypt.
	 *
	 * ⚠ EVERY RETURN THAT IS NOT ENCRYPTED SETS THE FLAG. Whoever saves an API key
	 * has to be able to say so out loud: see ultima_cifratura_riuscita() above and
	 * the warning shown on the AI Engine page and in the setup wizard.
	 */
	public static function encrypt( $chiaro ) {
		self::$ultima_cifratura_riuscita = true;

		if ( '' === (string) $chiaro ) {
			return (string) $chiaro;
		}
		if ( ! function_exists( 'openssl_encrypt' ) ) {
			self::$ultima_cifratura_riuscita = false;
			return (string) $chiaro;
		}

		try {
			$iv = random_bytes( 16 );
		} catch ( Exception $e ) {
			self::$ultima_cifratura_riuscita = false;
			return (string) $chiaro;
		} catch ( Error $e ) {
			self::$ultima_cifratura_riuscita = false;
			return (string) $chiaro;
		}
		$cifrato = openssl_encrypt( $chiaro, 'aes-256-cbc', self::get_key(), OPENSSL_RAW_DATA, $iv );
		if ( false === $cifrato ) {
			self::$ultima_cifratura_riuscita = false;
			return (string) $chiaro;
		}

		return 'sabc1:' . base64_encode( $iv . $cifrato );
	}

	/**
	 * The sentence shown to the owner when a key had to be stored in plain text.
	 *
	 * One single wording, used by both pages that save keys, so the two can never
	 * drift apart.
	 */
	public static function avviso_chiave_in_chiaro() {
		return __( 'This server cannot encrypt (the OpenSSL extension is missing or refused), so the API key was saved in the database as plain text. It works, but anyone who can read your database can read the key. Ask your host to enable OpenSSL, then save the key again.', 'sabriel-ai' );
	}

	public static function decrypt( $valore ) {
		$valore = (string) $valore;
		if ( '' === $valore || 0 !== strpos( $valore, 'sabc1:' ) ) {
			return $valore;
		}
		/*
		 * WITHOUT openssl_decrypt() AN ENCRYPTED KEY CANNOT BE READ: EMPTY.
		 * The condition above used to hand it back as it was, «sabc1:...»: the widget
		 * showed up (the key looked present), the AI engine received «sabc1:...» as the
		 * key, answered 401 and the bot stayed silent. It happens when the site is moved
		 * to a server without OpenSSL. Empty means "unreadable", as for the damaged value
		 * below: System Status reports it and the owner saves the key again. Keys without
		 * the 'sabc1:' mark (stored in plain text) still come out unchanged above.
		 */
		if ( ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}
		$raw = base64_decode( substr( $valore, 6 ), true );
		if ( false === $raw || strlen( $raw ) < 17 ) {
			/*
			 * ⚠ VUOTO, NON IL VALORE GREZZO. Qui si torna indietro solo per un
			 * valore che PORTA il marchio 'sabc1:' ma non si riesce a decodificare:
			 * e' un dato rovinato (troncato da un'esportazione del database o da una
			 * migrazione), non una chiave. Restituendolo com'era, chi chiama credeva
			 * di avere una chiave buona: il pannello scriveva «presente e cifrata»,
			 * il pallino rosso restava spento e il bot mandava «sabc1:...» al motore
			 * AI, che rispondeva 401: bot muto e nessuno che dicesse perche'.
			 * ⚠ NON vale per le chiavi salvate in chiaro dalle versioni vecchie:
			 * quelle non hanno il marchio 'sabc1:' e escono intatte dalla riga sopra.
			 */
			return '';
		}
		$iv      = substr( $raw, 0, 16 );
		$cifrato = substr( $raw, 16 );
		/*
		 * A DECRYPTED KEY COUNTS ONLY IF IT IS MADE OF PRINTABLE CHARACTERS.
		 * AES-CBC has no integrity check: with the wrong encryption key (wp-config salts changed by a migration)
		 * openssl_decrypt() almost always fails, but about once in 256 tries the final padding happens to be
		 * right and it returns random bytes. With two tries it was once in 128: the panel said «stored and
		 * encrypted», the widget stayed visible and the AI engine answered «invalid key», exactly the case the
		 * comments above say is closed. The keys stored here are all made of printable characters: a result
		 * that is not is garbage, the other key is tried and, if that fails too, the result is empty, that is
		 * «unreadable», as for the damaged value above. The format stays 'sabc1:'.
		 */
		foreach ( [ false, true ] as $sab_eredita ) {
			$chiaro = openssl_decrypt( $cifrato, 'aes-256-cbc', self::get_key( $sab_eredita ), OPENSSL_RAW_DATA, $iv );
			if ( is_string( $chiaro ) && 1 === preg_match( '/^[\x20-\x7E]+$/', $chiaro ) ) {
				return $chiaro;
			}
		}
		return '';
	}
}
