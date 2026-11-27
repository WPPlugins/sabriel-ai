<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sabriel_Module_Contatto extends Sabriel_Module {

	const TR_MAX_MESSAGGI  = 200;
	const TR_MAX_CARATTERI = 4000;

	const TR_MAX_PER_DESTINATARIO = 3;

	/* How many summaries the same address can receive in a day: with the hourly cap alone a stranger could send
	   72 a day to the same person. Six cover real use (several chats in a day, the automatic copies sent when the
	   page is left) and take the value out of the abuse. */
	const TR_MAX_AL_GIORNO = 6;

	/* The longest signed reply that gets checked, in bytes. A real reply is far below it. */
	const TR_MAX_GREZZO = 20000;

	/* Tetto per rete: era un 30 scritto a mano, mentre gli altri due tetti avevano
	   gia' un nome. Quello senza nome e' quello che una modifica futura si dimentica. */
	const TR_MAX_PER_RETE = 30;

	/* ⚠ Prefissi dei freni, TUTTI dichiarati qui: sono le chiavi che il pulsante
	   «Sblocca i limiti» passa a Sabriel_Helpers::freno_azzera(). Se se ne aggiunge uno
	   nuovo e non finisce in questo elenco, quel freno diventa impossibile da togliere
	   e chi prova il bot resta bloccato un'ora senza nessun modo di sbloccarsi.
	   'sabriel_ai_tr_dg_' is the one-day cap per recipient. */
	const PREFISSI_FRENI = [ 'sabriel_ai_tr_rl_', 'sabriel_ai_tr_dest_', 'sabriel_ai_qm_rl_', 'sabriel_ai_tr_dg_' ];

	public function get_id() {
		return 'contatto';
	}

	public function register_hooks() {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function register_routes() {
		register_rest_route( 'sabriel/v1', '/transcript', [
			'methods' => 'POST', 'callback' => [ $this, 'rest_send_transcript' ], 'permission_callback' => '__return_true',
		] );
		register_rest_route( 'sabriel/v1', '/quick-message', [
			'methods' => 'POST', 'callback' => [ $this, 'rest_quick_message' ], 'permission_callback' => '__return_true',
		] );
	}

	public function rest_send_transcript( WP_REST_Request $req ) {

		$ip_tr    = Sabriel_Helpers::ip_del_freno(); /* IPv6 counts as its /64 network */
		$rl_tr_k  = 'sabriel_ai_tr_rl_' . md5( $ip_tr );
		/* (fix 4, November 2026) these counters live in the plugin's own memory, not in transients: see Sabriel_Memoria */
		$rl_tr_n  = (int) Sabriel_Memoria::leggi( $rl_tr_k );
		if ( $rl_tr_n >= self::TR_MAX_PER_RETE ) {
			Sabriel_Module_Traffico::registra_blocco_sicurezza( 'transcript_rate_limit' );
			return new WP_REST_Response( [ 'ok' => false, 'error' => __( 'Too many requests, please try again shortly.', 'sabriel-ai' ) ], 429 );
		}
		Sabriel_Memoria::scrivi( $rl_tr_k, $rl_tr_n + 1, HOUR_IN_SECONDS );
		Sabriel_Helpers::freno_ricorda_chiave( $rl_tr_k, HOUR_IN_SECONDS );

		$body     = json_decode( (string) $req->get_body(), true );
		$name     = mb_substr( sanitize_text_field( $body['name'] ?? '' ), 0, 100 );
		$email    = Sabriel_Helpers::email_pulita(  $body['email'] ?? '' );
		$date     = mb_substr( sanitize_text_field( $body['date'] ?? '' ), 0, 60 );
		$messages = is_array( $body['messages'] ?? null ) ? $body['messages'] : [];
		$token_tr = sanitize_text_field( $body['token'] ?? '' );

		if ( $email ) {
			$em_tr     = strtolower( trim( $email ) );
			/*
			 * The proof counts for the summary only if the bot answered that address in the last 24 hours (the
			 * value is the time of the answer, see class-module-chat.php). Before, one message was enough for 30
			 * days of summaries to any address. A real visitor does not notice: every bot answer renews the proof,
			 * and the summary is sent only after new messages. 1 is the value written by earlier versions: it
			 * stays valid until it expires, so chats running during the update do not lose their summary.
			 */
			$prova     = Sabriel_Memoria::leggi( Sabriel_Module_Chat::TRASCRIZIONE_PROVA . md5( $em_tr ) );
			$prova_ok  = false !== $prova && ( 1 === (int) $prova || (int) $prova >= time() - DAY_IN_SECONDS );
			$gettone_ok = $token_tr && Sabriel_Helpers::firma_token_valida( 'transcript|' . $em_tr, $token_tr );

			if ( ! $prova_ok || ! $gettone_ok ) {
				Sabriel_Module_Traffico::registra_blocco_sicurezza( 'transcript_senza_conversazione' );
				return new WP_REST_Response( [ 'ok' => false, 'error' => __( 'Invalid request.', 'sabriel-ai' ) ], 403 );
			}

			$rl_dest_k = 'sabriel_ai_tr_dest_' . md5( $em_tr );
			$rl_dest_n = (int) Sabriel_Memoria::leggi( $rl_dest_k );
			/* The day cap counts 24 hours from the first summary, not from the last one: a visitor who comes back
			   every day is never locked out. */
			$rl_dg_k = 'sabriel_ai_tr_dg_' . md5( $em_tr );
			$rl_dg   = Sabriel_Memoria::leggi( $rl_dg_k );
			$rl_dg   = ( is_array( $rl_dg ) && isset( $rl_dg['n'], $rl_dg['da'] ) && time() - (int) $rl_dg['da'] < DAY_IN_SECONDS ) ? $rl_dg : [ 'n' => 0, 'da' => time() ];
			if ( $rl_dest_n >= self::TR_MAX_PER_DESTINATARIO || (int) $rl_dg['n'] >= self::TR_MAX_AL_GIORNO ) {
				Sabriel_Module_Traffico::registra_blocco_sicurezza( 'transcript_troppe_al_destinatario' );
				return new WP_REST_Response( [ 'ok' => false, 'error' => __( 'Too many requests, please try again shortly.', 'sabriel-ai' ) ], 429 );
			}
			Sabriel_Memoria::scrivi( $rl_dest_k, $rl_dest_n + 1, HOUR_IN_SECONDS );
			Sabriel_Helpers::freno_ricorda_chiave( $rl_dest_k, HOUR_IN_SECONDS );
			$rl_dg['n']  = (int) $rl_dg['n'] + 1;
			$rl_dg_resta = max( 1, (int) $rl_dg['da'] + DAY_IN_SECONDS - time() );
			Sabriel_Memoria::scrivi( $rl_dg_k, $rl_dg, $rl_dg_resta );
			Sabriel_Helpers::freno_ricorda_chiave( $rl_dg_k, $rl_dg_resta );
		}

		if ( count( $messages ) > self::TR_MAX_MESSAGGI ) {
			$messages = array_slice( $messages, - self::TR_MAX_MESSAGGI );
		}

		if ( ! $email || ! is_email( $email ) ) {
			return new WP_REST_Response( [ 'ok' => false, 'error' => __( 'Invalid email', 'sabriel-ai' ) ], 400 );
		}

		if ( Sabriel_Helpers::email_temporanea( $email ) ) {
			return new WP_REST_Response( [ 'ok' => false, 'error' => __( 'Please use a permanent email address, not a temporary one.', 'sabriel-ai' ) ], 400 );
		}

		$support_email = ( Sabriel_Module_Settings::get( 'support_email' ) ?: get_option( 'admin_email' ) );
		/* With an empty business name the subject read «The summary of your chat with » and the
		   sender was «WordPress»: same fallback as the widget (business name, site name, domain). */
		$business_name = class_exists( 'Sabriel_Module_Widget' ) ? Sabriel_Module_Widget::nome_attivita_visibile() : Sabriel_Module_Settings::get( 'business_name' );
		$tagline       = Sabriel_Module_Settings::get( 'tagline' );
		$phone_display = Sabriel_Module_Settings::get( 'phone_display' );
		$whatsapp      = Sabriel_Module_Settings::get( 'whatsapp_number' );

		/* From here on only the checked lines are used (voci_del_riepilogo()): the visitor's
		   copy gets the verified ones, the team summary also the unverified ones, marked, so
		   nothing is lost. The label under the visitor's words is the name sent with the
		   summary, the same one as in the subject, not the one written in each message. */
		$righe_trascrizione = [];

		$bubbles = '';
		foreach ( self::voci_del_riepilogo( $messages, $email, $name ) as $voce ) {
			if ( 'utente' === $voce['tipo'] ) {
				$righe_trascrizione[] = $name . ': ' . $voce['testo'];
				$bubbles .= '<div style="text-align:right;margin:8px 0"><span style="display:inline-block;background:' . esc_attr( Sabriel_Module_Branding::colore_email_sfondo() ) . ';color:' . esc_attr( Sabriel_Module_Branding::colore_email_testo_intestazione() ) . ';padding:10px 15px;border-radius:14px 14px 4px 14px;font-size:14px;max-width:75%;text-align:left;line-height:1.5">' . nl2br( esc_html( $voce['testo'] ) ) . '</span><div style="font-size:11px;color:#999;margin-top:3px">' . esc_html( $name ) . '</div></div>';
			} elseif ( 'bot' === $voce['tipo'] ) {
				$righe_trascrizione[] = $business_name . ': ' . Sabriel_Helpers::testo_bot_semplice( $voce['testo'] );
				$bubbles .= '<div style="text-align:left;margin:8px 0"><span style="display:inline-block;background:#f5f5f5;color:#1a1a1a;border-left:3px solid ' . esc_attr( Sabriel_Module_Branding::colore_email_accento() ) . ';padding:10px 15px;border-radius:4px 14px 14px 14px;font-size:14px;max-width:75%;text-align:left;line-height:1.5">' . Sabriel_Helpers::testo_bot_html( $voce['testo'], Sabriel_Module_Branding::colore_email_accento() ) . '</span><div style="font-size:11px;color:#999;margin-top:3px">' . esc_html( $business_name ) . '</div></div>';
			} else {
				$righe_trascrizione[] = sprintf(
					/* translators: %s: business name. Label of a chat summary line that the site cannot recognize as written by the bot. */
					__( '%s (unverified line)', 'sabriel-ai' ),
					$business_name
				) . ': ' . $voce['testo'];
			}
		}

		if ( $righe_trascrizione ) {
			$team_subj_registro = sprintf(
				/* translators: %s: business name */
				__( 'Chat %s', 'sabriel-ai' ),
				$business_name
			);
			$team_subj = $team_subj_registro . ' - ' . $name . ' <' . $email . '>';
			$team_html = '<pre style="font-family:monospace;font-size:13px;line-height:1.6">' . esc_html( implode( "\n", $righe_trascrizione ) ) . '</pre>';
			$team_head = array_merge( [ 'Content-Type: text/html; charset=UTF-8' ], Sabriel_Helpers::intestazioni_mittente( $business_name, $support_email ) );
			/* Same email as always; if it fails, System status records «Chat <business>»
			   without the visitor's name and address (see invia_email_riservata()). */
			Sabriel_Module_Status::invia_email_riservata( $team_subj_registro, $support_email, $team_subj, $team_html, $team_head );
		}

		$righe_contatto = [];
		if ( $support_email ) {
			$righe_contatto[] = esc_html__( 'Email', 'sabriel-ai' ) . ': <a href="mailto:' . esc_attr( $support_email ) . '" style="color:' . esc_attr( Sabriel_Module_Branding::colore_email_accento() ) . ';text-decoration:none">' . esc_html( $support_email ) . '</a>';
		}
		if ( $phone_display ) {
			$righe_contatto[] = esc_html__( 'Phone', 'sabriel-ai' ) . ': <a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $phone_display ) ) . '" style="color:' . esc_attr( Sabriel_Module_Branding::colore_email_accento() ) . ';text-decoration:none">' . esc_html( $phone_display ) . '</a>';
		}
		if ( $whatsapp ) {
			$righe_contatto[] = 'WhatsApp: <a href="https://wa.me/' . esc_attr( preg_replace( '/[^0-9]/', '', $whatsapp ) ) . '" style="color:#25D366;text-decoration:none">WhatsApp</a>';
		}
		$contatti_html = $righe_contatto
			? '<tr><td style="padding:24px 30px 30px"><div style="border-top:1px solid #ebebeb;padding-top:20px"><p style="margin:0 0 8px;font-size:13px;color:#555;font-weight:600">' . esc_html__( 'Any other questions? We\'re here:', 'sabriel-ai' ) . '</p><p style="margin:0;font-size:13px;color:#777;line-height:1.8">' . implode( '<br>', $righe_contatto ) . '</p></div></td></tr>'
			: '';

		$nota_html = '<tr><td style="padding:0 30px 26px"><p style="margin:0;font-size:11.5px;color:#9a9a9a;line-height:1.6">'
			. sprintf(
				/* translators: %s: website name */
				esc_html__( 'You received this message because this address was given in the chat of %s to receive a copy of the conversation. If it wasn\'t you, you can ignore it: no account was created and you will not receive anything else.', 'sabriel-ai' ),
				esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) )
			)
			. '</p></td></tr>';

		/* The name in the greeting is written by the visitor and nobody checks it: with a phone number or an
		   address in it, the email sent by the site became a message of the business written by a stranger.
		   In that case the greeting goes without the name. */
		/* translators: greeting at the top of the chat summary when the name written by the visitor cannot be shown */
		$sab_saluto = esc_html__( 'Hi,', 'sabriel-ai' );
		if ( self::nome_da_mostrare( $name ) ) {
			/* translators: %s: person's name */
			$sab_saluto = sprintf( esc_html__( 'Hi %s,', 'sabriel-ai' ), esc_html( $name ) );
		}
		$html = '<!DOCTYPE html><html lang="' . esc_attr( Sabriel_Helpers::lingua_html() ) . '"><head><meta charset="UTF-8"></head><body style="margin:0;padding:0;background:#f0f0f0;font-family:-apple-system,BlinkMacSystemFont,Arial,sans-serif"><table width="100%" cellpadding="0" cellspacing="0" style="background:#f0f0f0;padding:30px 0"><tr><td align="center"><table width="600" cellpadding="0" cellspacing="0" style="background:#fff;border-radius:12px;overflow:hidden;max-width:600px"><tr><td style="background:' . esc_attr( Sabriel_Module_Branding::colore_email_sfondo() ) . ';padding:24px 30px;text-align:center"><div style="color:' . esc_attr( Sabriel_Module_Branding::colore_email_testo_intestazione() ) . ';font-size:20px;font-weight:700">' . esc_html( $business_name ) . '</div>' . ( $tagline ? '<div style="color:' . esc_attr( Sabriel_Module_Branding::colore_email_testo_intestazione() ) . ';opacity:0.65;font-size:12px;margin-top:4px">' . esc_html( $tagline ) . '</div>' : '' ) . '</td></tr><tr><td style="padding:30px 30px 10px"><p style="margin:0 0 6px;font-size:16px;font-weight:600;color:#111">' . $sab_saluto . '</p><p style="margin:0 0 24px;font-size:14px;color:#555;line-height:1.6">' . esc_html__( 'here\'s the summary of your conversation with our digital assistant.', 'sabriel-ai' ) . '<br><span style="color:#999;font-size:12px">' . esc_html( $date ) . '</span></p></td></tr><tr><td style="padding:0 30px 10px"><div style="background:#f8f8f8;border-radius:10px;padding:20px">' . $bubbles . '</div></td></tr>' . $contatti_html . $nota_html . '</table></td></tr></table></body></html>';

		$headers = array_merge( [ 'Content-Type: text/html; charset=UTF-8' ], Sabriel_Helpers::intestazioni_mittente( $business_name, $support_email ) );
		$oggetto_v = sprintf( /* translators: %s: business name */ __( 'The summary of your chat with %s', 'sabriel-ai' ), $business_name );

		$sent = wp_mail( $email, $oggetto_v, $html, $headers );
		return new WP_REST_Response( [ 'ok' => $sent ], $sent ? 200 : 500 );
	}

	/*
	 * The summary lines, in the order they arrived.
	 * The summary comes from the browser. The visitor's words stay theirs, as always; a bot
	 * line counts as «bot» only if it really is the bot's:
	 * - a reply with the right signature (Sabriel_Helpers::firma_testo_bot(), made by the
	 *   server when the reply left). The SIGNED text is shown, cleaned here the way the widget
	 *   cleans it, never the one told by the browser;
	 * - one of the widget's own sentences (welcome, notices), recognized among its sentences
	 *   in the bot language (frase_del_widget()).
	 * Everything else is «non_verificato»: it stays out of the visitor's copy; the team
	 * summary keeps it, marked, so nothing is lost from a conversation started before the
	 * update or from an old widget still in the browser cache.
	 * Returns [ 'tipo' => utente|bot|non_verificato, 'testo' => string ].
	 */
	private static function voci_del_riepilogo( array $messages, $email, $nome ) {
		$voci = [];
		$noti = null;
		foreach ( $messages as $msg ) {
			if ( ! is_array( $msg ) ) {
				continue;
			}
			$testo = is_scalar( $msg['text'] ?? null ) ? (string) $msg['text'] : '';
			if ( ! empty( $msg['isUser'] ) ) {
				$voci[] = [ 'tipo' => 'utente', 'testo' => mb_substr( sanitize_textarea_field( $testo ), 0, self::TR_MAX_CARATTERI ) ];
				continue;
			}
			$firma  = is_string( $msg['f'] ?? null ) ? $msg['f'] : '';
			$grezzo = is_string( $msg['g'] ?? null ) ? $msg['g'] : $testo;
			if ( '' !== $firma && strlen( $grezzo ) <= self::TR_MAX_GREZZO && Sabriel_Helpers::testo_bot_firmato( $email, $grezzo, $firma ) ) {
				$pulito = Sabriel_Helpers::pulisci_testo_bot( $grezzo );
				if ( '' !== $pulito ) {
					$voci[] = [ 'tipo' => 'bot', 'testo' => mb_substr( $pulito, 0, self::TR_MAX_CARATTERI ) ];
				}
				continue;
			}
			$senza_marcatori = Sabriel_Helpers::togli_marcatori_bot( mb_substr( $testo, 0, self::TR_MAX_CARATTERI ) );
			if ( '' === $senza_marcatori ) {
				continue;
			}
			if ( null === $noti ) {
				$noti = self::valori_noti_del_widget( $nome );
			}
			$voci[] = [
				'tipo'  => self::frase_del_widget( $senza_marcatori, $noti ) ? 'bot' : 'non_verificato',
				'testo' => sanitize_textarea_field( $senza_marcatori ),
			];
		}
		return $voci;
	}

	/*
	 * The sentences with variable spots that the widget really writes as bot lines (addBot()
	 * in widget-body.js) and, for each one, what goes in its spots, in the order of the values
	 * (%1$s, %2$s; a plain %s takes the next one in line):
	 * - 'sito': a value of the site (business name, support email, phone). A different text
	 *   does not pass: a fake contact inside «write to us at %s» is exactly what this check
	 *   has to stop;
	 * - 'nome': the visitor's name, which comes with the summary.
	 * The other sentences with variable spots (email labels, attachment and history notes) are
	 * never written by the widget as bot lines and don't count: before, a «Name: %s» let almost
	 * any short line through. Sentences without variable spots all count: there is nothing
	 * inside that someone else could write.
	 * A new addBot(sabT('key', ...)) with variable spots must be added HERE, otherwise that
	 * line comes out «unverified» in the summary.
	 */
	const TR_FRASI_BOT = [
		'benvenuto'         => [ 'nome', 'sito' ],
		'servizioErrore'    => [ 'sito' ],
		'prevConnessioneKo' => [ 'sito', 'sito' ],
		'nonHoCapito'       => [ 'sito' ],
	];

	/*
	 * True when the text is one of the widget's sentences (in the bot language): a sentence
	 * without variable spots, or one of TR_FRASI_BOT with only allowed values
	 * (valore_ammesso()) in its variable spots. Sentences that are regular expressions (kw...)
	 * don't count.
	 */
	private static function frase_del_widget( $testo, array $noti ) {
		static $modelli = null;
		if ( null === $modelli ) {
			$modelli = [];
			$frasi   = class_exists( 'Sabriel_Module_Widget' ) ? Sabriel_Module_Widget::stringhe_js_lingua_bot() : [];
			foreach ( (array) $frasi as $chiave => $frase ) {
				$chiave = (string) $chiave;
				if ( ! is_string( $frase ) || '' === trim( $frase ) || 0 === strpos( $chiave, 'kw' ) ) {
					continue;
				}
				$pezzi = preg_split( '/(%\d+\$[sd]|%%|%[sd])/', $frase, -1, PREG_SPLIT_DELIM_CAPTURE );
				$re    = '';
				$tipi  = [];
				$fila  = 0;
				foreach ( (array) $pezzi as $i => $pezzo ) {
					if ( 0 === $i % 2 ) {
						$re .= preg_quote( $pezzo, '/' );
					} elseif ( '%%' === $pezzo ) {
						$re .= '%';
					} else {
						/* like sabT(): %2$s takes the second value, %s the next one in line */
						$posto  = preg_match( '/^%(\d+)\$/', $pezzo, $numero ) ? (int) $numero[1] : ++$fila;
						$tipi[] = self::TR_FRASI_BOT[ $chiave ][ $posto - 1 ] ?? 'sito';
						$re    .= 'd' === substr( $pezzo, -1 ) ? '(\d{1,6})' : '(.{0,200}?)';
					}
				}
				if ( $tipi && ! isset( self::TR_FRASI_BOT[ $chiave ] ) ) {
					continue;
				}
				$modelli[] = [ '/^' . $re . '$/su', $tipi ];
			}
		}
		foreach ( $modelli as $modello ) {
			if ( 1 !== preg_match( $modello[0], $testo, $valori ) ) {
				continue;
			}
			array_shift( $valori );
			$tutti_ok = true;
			foreach ( $valori as $i => $valore ) {
				if ( ! self::valore_ammesso( $valore, $modello[1][ $i ] ?? 'sito', $noti ) ) {
					$tutti_ok = false;
					break;
				}
			}
			if ( $tutti_ok ) {
				return true;
			}
		}
		return false;
	}

	/*
	 * The values the widget puts in its sentences: 'sito' those the site already knows,
	 * 'nome' the visitor's name that came with the summary. Spaces are joined as in
	 * valore_ammesso(), so a double space in the business name doesn't matter.
	 */
	private static function valori_noti_del_widget( $nome ) {
		$sito = [
			class_exists( 'Sabriel_Module_Widget' ) ? Sabriel_Module_Widget::nome_attivita_visibile() : (string) Sabriel_Module_Settings::get( 'business_name' ),
			(string) ( Sabriel_Module_Settings::get( 'support_email' ) ?: get_option( 'admin_email' ) ),
			(string) Sabriel_Module_Settings::get( 'phone_display' ),
		];
		/* the welcome uses the first name only, the summary first and last name */
		$nomi   = [];
		$parole = preg_split( '/\s+/u', trim( (string) $nome ), -1, PREG_SPLIT_NO_EMPTY );
		for ( $i = 1, $n = count( (array) $parole ); $i <= $n; $i++ ) {
			$nomi[] = implode( ' ', array_slice( $parole, 0, $i ) );
		}
		$ripulisci = function ( array $valori ) {
			$valori = array_map( function ( $v ) { return trim( (string) preg_replace( '/\s+/u', ' ', (string) $v ) ); }, $valori );
			return array_values( array_filter( array_unique( $valori ), function ( $v ) { return '' !== $v; } ) );
		};
		return [ 'sito' => $ripulisci( $sito ), 'nome' => $ripulisci( $nomi ) ];
	}

	/*
	 * A variable spot of a widget sentence, by what goes in it (TR_FRASI_BOT):
	 * - 'sito': only a value the site already knows;
	 * - 'nome': the name of the summary, or a short piece of words with no web or email
	 *   address inside (the visitor writes the name, and it is in the summary anyway).
	 * Empty is always fine: there is nothing inside.
	 */
	private static function valore_ammesso( $valore, $tipo, array $noti ) {
		$valore = trim( (string) preg_replace( '/\s+/u', ' ', (string) $valore ) );
		if ( '' === $valore || in_array( $valore, $noti['sito'], true ) ) {
			return true;
		}
		if ( 'nome' !== $tipo ) {
			return false;
		}
		/* The name sent with the summary (noti) is written by the visitor too: neither an address nor a long number
		   may reach the visitor's copy as written by the business. */
		if ( ! self::nome_da_mostrare( $valore ) ) {
			return false;
		}
		if ( in_array( $valore, $noti['nome'], true ) ) {
			return true;
		}
		if ( mb_strlen( $valore ) > 60 || preg_match( '/@|:\/\/|www\.|[\p{L}\p{N}-]\.[a-z]{2,}\b/iu', $valore ) ) {
			return false;
		}
		return 1 === preg_match( '/^[\p{L}\p{M}\p{N}][\p{L}\p{M}\p{N}\s.,:;\'\x{2019}\/()+\-]*$/u', $valore );
	}

	/**
	 * True when a name written by the visitor can go into the business's own lines (the greeting of the summary,
	 * the name slot of the widget's sentences): no web or email address and fewer than four digits. A phone
	 * number, a website or an email in the name slot reached the visitor's copy as written by the business.
	 */
	private static function nome_da_mostrare( $nome ) {
		$nome = trim( (string) $nome );
		return '' !== $nome
			&& ! preg_match( '/@|:\/\/|www\.|[\p{L}\p{N}-]\.[a-z]{2,}\b/iu', $nome )
			&& preg_match_all( '/\p{N}/u', $nome ) < 4;
	}

	public function rest_quick_message( WP_REST_Request $req ) {
		$body    = json_decode( (string) $req->get_body(), true );
		$nome    = mb_substr( sanitize_text_field( $body['nome'] ?? '' ), 0, 100 );
		$email   = Sabriel_Helpers::email_pulita(  $body['email'] ?? '' );
		$tel     = mb_substr( sanitize_text_field( $body['telefono'] ?? '' ), 0, 40 );
		$testo   = mb_substr( sanitize_textarea_field( $body['messaggio'] ?? '' ), 0, self::TR_MAX_CARATTERI );

		if ( ! $testo ) {
			return new WP_REST_Response( [ 'ok' => false, 'error' => __( 'Empty message', 'sabriel-ai' ) ], 400 );
		}

		if ( $email && Sabriel_Helpers::email_temporanea( $email ) ) {
			return new WP_REST_Response( [ 'ok' => false, 'error' => __( 'Please use a permanent email address, not a temporary one.', 'sabriel-ai' ) ], 400 );
		}

		$ip     = Sabriel_Helpers::ip_del_freno(); /* IPv6 counts as its /64 network */
		$rl_key = 'sabriel_ai_qm_rl_' . md5( $ip );
		/* (fix 4, November 2026) Read and count under a short lock per address (Sabriel_Helpers::freno_lucchetto()), as
		   in the other editions: without it a burst of messages sent together read the same number and all went
		   through, and every message is an email to the owner. If the lock is not taken the count goes on as before. */
		$sab_lucchetto = Sabriel_Helpers::freno_lucchetto( $rl_key );
		Sabriel_Helpers::freno_rileggi( $rl_key );
		$count  = (int) Sabriel_Memoria::leggi( $rl_key );
		if ( $count >= 5 ) {
			Sabriel_Helpers::freno_sblocca( $sab_lucchetto );
			/* This block must be counted too: without it, under a wave of spam the owner
			   sees NOTHING in Analytics and thinks nobody writes, while the requests are
			   turned away one after the other. /transcript already did it: it was missing here. */
			Sabriel_Module_Traffico::registra_blocco_sicurezza( 'quick_message_rate_limit' );
			return new WP_REST_Response( [ 'ok' => false, 'error' => __( 'Too many messages, please try again later', 'sabriel-ai' ) ], 429 );
		}
		Sabriel_Memoria::scrivi( $rl_key, $count + 1, HOUR_IN_SECONDS );
		Sabriel_Helpers::freno_sblocca( $sab_lucchetto );
		Sabriel_Helpers::freno_ricorda_chiave( $rl_key, HOUR_IN_SECONDS );

		$support_email = ( Sabriel_Module_Settings::get( 'support_email' ) ?: get_option( 'admin_email' ) );
		$business_name = class_exists( 'Sabriel_Module_Widget' ) ? Sabriel_Module_Widget::nome_attivita_visibile() : Sabriel_Module_Settings::get( 'business_name' );

		/* translators: %s: name of the person who wrote from the chat, or "Visitor". */
		$oggetto = sprintf( __( 'Chat message - %s', 'sabriel-ai' ), $nome ?: __( 'Visitor', 'sabriel-ai' ) );
		$html    = '<p><strong>' . esc_html__( 'Name', 'sabriel-ai' ) . ':</strong> ' . esc_html( $nome ?: '-' ) . '</p>'
			. '<p><strong>' . esc_html__( 'Email', 'sabriel-ai' ) . ':</strong> ' . esc_html( $email ?: '-' ) . '</p>'
			. '<p><strong>' . esc_html__( 'Phone', 'sabriel-ai' ) . ':</strong> ' . esc_html( $tel ?: '-' ) . '</p>'
			. '<p><strong>' . esc_html__( 'Message', 'sabriel-ai' ) . ':</strong><br>' . nl2br( esc_html( $testo ) ) . '</p>';
		/* false: this email for the owner has its own Reply-To (the visitor), added right below. */
		$headers = array_merge( [ 'Content-Type: text/html; charset=UTF-8' ], Sabriel_Helpers::intestazioni_mittente( $business_name, $support_email, false ) );
		if ( $email && is_email( $email ) ) {
			$headers[] = 'Reply-To: ' . $email;
		}

		/* Same email as always; if it fails, System status records the same subject
		   with «Visitor» in place of the name (see invia_email_riservata()). */
		$sent = Sabriel_Module_Status::invia_email_riservata(
			/* translators: %s: name of the person who wrote from the chat, or "Visitor". */
			sprintf( __( 'Chat message - %s', 'sabriel-ai' ), __( 'Visitor', 'sabriel-ai' ) ),
			$support_email,
			$oggetto,
			$html,
			$headers
		);
		return new WP_REST_Response( [ 'ok' => $sent ], $sent ? 200 : 500 );
	}
}
