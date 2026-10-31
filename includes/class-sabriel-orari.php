<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sabriel_Orari {

	public static function orari_configurati() {
		$salvati = Sabriel_Base::get( 'orari_apertura', [] );
		if ( ! is_array( $salvati ) ) {
			return [];
		}
		return $salvati;
	}

	public static function normalizza_giorno( $raw ) {
		$aperto = ! empty( $raw['aperto'] );
		$fasce  = [];
		if ( isset( $raw['fasce'] ) && is_array( $raw['fasce'] ) ) {
			foreach ( $raw['fasce'] as $f ) {
				$d = isset( $f['dalle'] ) ? (string) $f['dalle'] : '';
				$a = isset( $f['alle'] ) ? (string) $f['alle'] : '';

				if ( '' !== $d && '' !== $a && self::minuti_orario( $d ) !== self::minuti_orario( $a ) ) {
					$fasce[] = [ 'dalle' => $d, 'alle' => $a ];
				}
			}
		} elseif ( ! empty( $raw['dalle'] ) && ! empty( $raw['alle'] ) ) {
			$fasce[] = [ 'dalle' => (string) $raw['dalle'], 'alle' => (string) $raw['alle'] ];
		}
		if ( empty( $fasce ) ) {
			$aperto = false;
		}
		return [
			'aperto' => $aperto,
			'fasce'  => $fasce,
			'dalle'  => $fasce[0]['dalle'] ?? '',
			'alle'   => $fasce[0]['alle'] ?? '',
		];
	}

	public static function orari_del_giorno( $dow ) {
		$tutti = self::orari_configurati();
		return self::normalizza_giorno( $tutti[ (int) $dow ] ?? [] );
	}

	private static function minuti_orario( $hm ) {
		$parti  = explode( ':', trim( (string) $hm ) );
		$ore    = isset( $parti[0] ) ? (int) $parti[0] : 0;
		$minuti = isset( $parti[1] ) ? (int) $parti[1] : 0;
		return $ore * 60 + $minuti;
	}

	public static function fascia_minuti( $dalle, $alle ) {
		$apre       = self::minuti_orario( $dalle );
		$chiude_raw = self::minuti_orario( $alle );
		$chiude     = ( $chiude_raw <= $apre ) ? $chiude_raw + 1440 : $chiude_raw;
		return [ $apre, $chiude ];
	}

	public static function orari_sono_configurati() {
		foreach ( self::orari_configurati() as $info ) {
			$g = self::normalizza_giorno( $info );
			if ( ! empty( $g['aperto'] ) && ! empty( $g['fasce'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param DateTimeInterface|null $adesso The time to look at. The chat passes its own, so «now» in the line of the
	 *                                       asked day (Sabriel_Date_Scritte::stato_del_giorno()) is the same check as
	 *                                       STATO_APERTURA_ORA. Without it, the real time: everything as before.
	 * @return bool
	 */
	public static function aperto_adesso( $adesso = null ) {
		$adesso   = ( $adesso instanceof DateTimeInterface ) ? $adesso : Sabriel_Helpers::now();
		$ora_min  = (int) $adesso->format( 'G' ) * 60 + (int) $adesso->format( 'i' );
		$dow_oggi = (int) $adesso->format( 'N' );

		$oggi = self::orari_del_giorno( $dow_oggi );
		if ( ! empty( $oggi['aperto'] ) ) {
			foreach ( $oggi['fasce'] as $f ) {
				list( $apre, $chiude ) = self::fascia_minuti( $f['dalle'], $f['alle'] );
				if ( $ora_min >= $apre && $ora_min < $chiude ) {
					return true;
				}
			}
		}

		$dow_ieri = ( 1 === $dow_oggi ) ? 7 : $dow_oggi - 1;
		$ieri     = self::orari_del_giorno( $dow_ieri );
		if ( ! empty( $ieri['aperto'] ) ) {
			foreach ( $ieri['fasce'] as $f ) {
				list( $apre, $chiude ) = self::fascia_minuti( $f['dalle'], $f['alle'] );
				if ( $chiude > 1440 && ( $ora_min + 1440 ) >= $apre && ( $ora_min + 1440 ) < $chiude ) {
					return true;
				}
			}
		}
		return false;
	}

	public static function descrizione_orari_per_prompt( $per_modello = false ) {
		if ( ! self::orari_sono_configurati() ) {
			return '';
		}
		$gruppi = [];
		foreach ( self::fasce_ricucite() as $dow => $fasce ) {
			if ( $fasce ) {
				if ( $per_modello ) {
					/* For the model the time ranges go in time order: when saving, the tail of
					   a night shift is appended at the end of the next day, and two days with
					   the same hours saved in a different order ended up in two groups. */
					$fasce = self::in_ordine( $fasce );
				}
				$parti = [];
				foreach ( $fasce as $f ) {
					$parti[] = $f['dalle'] . '-' . $f['alle'];
				}
				$chiave = implode( $per_modello ? ' and ' : '/', $parti );
			} else {
				$chiave = 'chiuso';
			}
			$gruppi[ $chiave ][] = $dow;
		}

		$pezzi = [];
		foreach ( $gruppi as $chiave => $giorni ) {
			if ( $per_modello && 'chiuso' === $chiave ) {
				continue;
			}
			sort( $giorni );
			$sab_chiuso = $per_modello ? 'closed' : __( 'closed', 'sabriel-ai' );
			/* 'chiuso' is the internal key given above to a day with no time ranges: comparing
			   it with 'closed' never matched, so the translated word never came out and the
			   panel showed the Italian key («Sat, Sun chiuso») in every language. */
			$pezzi[] = self::etichetta_giorni( $giorni, $per_modello ) . ' ' . ( 'chiuso' === $chiave ? $sab_chiuso : $chiave );
		}
		if ( ! $per_modello ) {
			return implode( ', ', $pezzi );
		}

		/*
		 * ⚠ THE LINE FOR THE MODEL CAN BE READ IN ONE WAY ONLY.
		 * The comma used to separate both the groups and the days inside a group, and the
		 * group of closed days fell in the middle: with «Mon-Wed, Fri 09:00-13:00/15:00-19:00,
		 * Thu, Sun closed, Sat 09:00-13:00» Thursday looked attached to the open Friday.
		 * Now the open groups are separated by «; » and the closed days all go at the end:
		 * «Mon-Wed, Fri 09:00-13:00 and 15:00-19:00; Sat 09:00-13:00; closed: Thu, Sun».
		 * The panel (System status) stays as it was.
		 * Whoever writes more text after this line must start a new sentence: after
		 * «closed: Thu, Sun» a comma would make what follows look like a closed day.
		 */
		if ( isset( $gruppi['chiuso'] ) ) {
			$pezzi[] = 'closed: ' . self::etichetta_giorni( $gruppi['chiuso'], true );
		}
		return implode( '; ', $pezzi );
	}

	/**
	 * The time ranges of every day, from 1 (Monday) to 7 (Sunday), as
	 * descrizione_orari_per_prompt() tells them: a missing day or a day with no ranges is an
	 * empty list and the night shift is already stitched back (see below). The ranges keep the
	 * order they were saved in. Used by descrizione_orari_per_prompt() and giorno_per_il_modello(),
	 * so the hours line and the asked day can never say two different things.
	 *
	 * @return array[]
	 */
	private static function fasce_ricucite() {
		$tutti  = self::orari_configurati();
		$fasce_giorno = [];
		// Si scorrono sempre tutti e 7 i giorni, non solo quelli salvati: un giorno
		// mancante deve risultare "chiuso" nella descrizione data all'AI, altrimenti
		// il bot non sa di essere chiuso e rischia di accettare prenotazioni.
		for ( $dow = 1; $dow <= 7; $dow++ ) {
			$info = $tutti[ $dow ] ?? ( $tutti[ (string) $dow ] ?? [] );
			$g    = self::normalizza_giorno( $info );
			$fasce_giorno[ $dow ] = ( ! empty( $g['aperto'] ) && ! empty( $g['fasce'] ) ) ? $g['fasce'] : [];
		}

		/*
		 * ⚠ IL TURNO DELLA NOTTE SI RIMETTE INSIEME, MA SOLO QUI.
		 * Un turno che passa le 24 viene spezzato al salvataggio in «lunedi 15:00-00:00»
		 * + «martedi 00:00-02:00»: quella divisione e' GIUSTA e non si tocca, perche' e'
		 * su quella che nascono gli slot e le prenotazioni. Il guaio era raccontarla
		 * cosi' com'e': il cliente leggeva «lunedi fino alle 00:00» e credeva che a
		 * mezzanotte fosse chiuso, mentre il locale tira avanti fino alle due.
		 * Qui la coda dopo mezzanotte viene ricucita al giorno prima («lunedi
		 * 15:00-02:00») e tolta dall'elenco del giorno dopo. Nessun dato salvato cambia.
		 */
		$coda   = [];
		$togli  = [];
		for ( $dow = 1; $dow <= 7; $dow++ ) {
			$domani = ( 7 === $dow ) ? 1 : $dow + 1;
			if ( empty( $fasce_giorno[ $dow ] ) || empty( $fasce_giorno[ $domani ] ) ) {
				continue;
			}
			/* ⚠ SI CERCA DOVUNQUE NELL'ELENCO, non in testa e non in coda.
			   Le fasce non sono in ordine di orario: quella dopo mezzanotte viene
			   APPESA IN FONDO al giorno di arrivo quando si salva. */
			$i_notte = null;
			foreach ( $fasce_giorno[ $dow ] as $i => $f ) {
				if ( '00:00' === $f['alle'] ) {
					$i_notte = $i;
					break;
				}
			}
			if ( null === $i_notte ) {
				continue;
			}
			$i_coda = null;
			foreach ( $fasce_giorno[ $domani ] as $j => $f ) {
				if ( '00:00' === $f['dalle'] && '00:00' !== $f['alle'] ) {
					$i_coda = $j;
					break;
				}
			}
			if ( null === $i_coda ) {
				continue;
			}
			/* ⚠ SI RICUCE SOLO IL VERO TURNO DI NOTTE: quello in cui il pezzo dopo
			   mezzanotte finisce PRIMA dell'ora in cui il turno era cominciato
			   (22:00-02:00). Solo cosi' l'orario unito si legge come «fino alla notte
			   dopo». Se invece finisce dopo, scritto unito sembra un orario dello
			   stesso giorno e il giorno dopo sparisce: «24 ore lun-ven + sabato
			   00:00-14:00» diventava «venerdi 00:00-14:00, sabato chiuso». In quel
			   caso i due giorni si raccontano come sono salvati. */
			if ( self::minuti_orario( $fasce_giorno[ $domani ][ $i_coda ]['alle'] ) >= self::minuti_orario( $fasce_giorno[ $dow ][ $i_notte ]['dalle'] ) ) {
				continue;
			}
			$coda[ $dow ]     = [ 'i' => $i_notte, 'alle' => $fasce_giorno[ $domani ][ $i_coda ]['alle'] ];
			$togli[ $domani ] = $i_coda;
		}
		$out = [];
		for ( $dow = 1; $dow <= 7; $dow++ ) {
			$fasce = $fasce_giorno[ $dow ];
			if ( isset( $coda[ $dow ] ) ) {
				$fasce[ $coda[ $dow ]['i'] ]['alle'] = $coda[ $dow ]['alle'];
			}
			if ( isset( $togli[ $dow ] ) ) {
				unset( $fasce[ $togli[ $dow ] ] );
				$fasce = array_values( $fasce );
			}
			$out[ $dow ] = $fasce;
		}
		return $out;
	}

	/* The ranges in time order: the one that opens first first, on a tie the one that closes first. */
	private static function in_ordine( array $fasce ) {
		usort(
			$fasce,
			function ( $a, $b ) {
				list( $a_apre, $a_chiude ) = self::fascia_minuti( $a['dalle'], $a['alle'] );
				list( $b_apre, $b_chiude ) = self::fascia_minuti( $b['dalle'], $b['alle'] );
				return ( $a_apre - $b_apre ) ? ( $a_apre - $b_apre ) : ( $a_chiude - $b_chiude );
			}
		);
		return $fasce;
	}

	/**
	 * ONE DAY ONLY, AS THE MODEL READS IT: used to tell the assistant whether you are open that
	 * day without making it look the day up in the hours line (Sabriel_Date_Scritte::stato_del_giorno()).
	 * ⚠ These are the ranges of descrizione_orari_per_prompt( true ), taken from fasce_ricucite(): the
	 * ORARI_APERTURA line and the asked day cannot say two different hours. The night shift belongs to
	 * the day it starts on («Friday 22:00-02:00»): a day that only has the end of that shift stays
	 * closed, as in the hours line, and 'coda' says until what time the shift started the day
	 * before goes on.
	 *
	 * @param int $dow Day of the week, 1 = Monday ... 7 = Sunday.
	 * @return array|null null when the hours are not set; otherwise 'fasce' (the day's ranges in time
	 *                    order, like «09:00-13:00»; empty when closed) and 'coda' («02:00» or '').
	 */
	public static function giorno_per_il_modello( $dow ) {
		if ( ! self::orari_sono_configurati() ) {
			return null;
		}
		$dow   = (int) $dow;
		$tutte = self::fasce_ricucite();
		$parti = [];
		foreach ( self::in_ordine( $tutte[ $dow ] ?? [] ) as $f ) {
			$parti[] = $f['dalle'] . '-' . $f['alle'];
		}
		$coda = '';
		foreach ( $tutte[ ( 1 === $dow ) ? 7 : $dow - 1 ] ?? [] as $f ) {
			/* a range of the day before that ends after midnight: «22:00-02:00» */
			/* the latest end, if there are several; «10:00-10:00» is read as fascia_minuti() reads it: 24 hours into the next day */
			if ( '00:00' !== $f['alle'] && self::minuti_orario( $f['alle'] ) <= self::minuti_orario( $f['dalle'] )
				&& ( '' === $coda || self::minuti_orario( $f['alle'] ) > self::minuti_orario( $coda ) ) ) {
				$coda = $f['alle'];
			}
		}
		return [
			'fasce' => $parti,
			'coda'  => $coda,
		];
	}

	private static function nome_giorno( $dow, $per_modello = false ) {
		global $wp_locale;
		$dow = (int) $dow;
		if ( $per_modello ) {
			$fissi = [ 1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun' ];
			return $fissi[ $dow ] ?? (string) $dow;
		}
		if ( $wp_locale instanceof WP_Locale ) {
			$indice = ( 7 === $dow ) ? 0 : $dow;
			return $wp_locale->get_weekday_abbrev( $wp_locale->get_weekday( $indice ) );
		}
		$riserva = [ 1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun' ];
		return isset( $riserva[ $dow ] ) ? $riserva[ $dow ] : (string) $dow;
	}

	private static function etichetta_giorni( array $giorni, $per_modello = false ) {
		$blocchi  = [];
		$corrente = [];
		foreach ( $giorni as $g ) {
			if ( empty( $corrente ) || (int) $g === (int) end( $corrente ) + 1 ) {
				$corrente[] = (int) $g;
			} else {
				$blocchi[]  = $corrente;
				$corrente   = [ (int) $g ];
			}
		}
		if ( ! empty( $corrente ) ) {
			$blocchi[] = $corrente;
		}
		$pezzi = [];
		foreach ( $blocchi as $blocco ) {
			if ( count( $blocco ) >= 3 ) {
				$pezzi[] = self::nome_giorno( $blocco[0], $per_modello ) . '-' . self::nome_giorno( end( $blocco ), $per_modello );
			} else {
				foreach ( $blocco as $g ) {
					$pezzi[] = self::nome_giorno( $g, $per_modello );
				}
			}
		}
		return implode( ', ', $pezzi );
	}
}
