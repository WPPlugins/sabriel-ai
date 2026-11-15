<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * LE DATE SCRITTE DAL CLIENTE, LETTE DAL CODICE E NON DAL MODELLO.
 *
 * «il 29 ottobre», «5 novembre», «October 29», «29. Oktober», «el 29 de octubre», «29 октября»,
 * «il 29/10», «29/10/2026», «2026-10-29»: qui diventano una data vera, con il suo giorno
 * della settimana, prima che il messaggio arrivi al motore AI.
 *
 * ⚠ PERCHE' ESISTE. Misurato col banco Gemini del 24 ottobre 2026: a «Vorrei un appuntamento
 * il 29 ottobre alle 10», con il giovedi chiuso, il bot non ha mai detto che quel giorno era
 * chiuso (0 risposte giuste su 16) e 2 volte su 16 ha chiamato il 29 «mercoledi». Con il nome
 * del giorno («giovedi alle 10») invece 16 giuste su 16: li' il giorno lo controlla il codice
 * (Sabriel_Module_Chat::blocco_orario_chiesto()). La data scritta per intero restava al
 * modello, che non sa fare il conto del giorno della settimana. Qui la si legge in PHP e al
 * modello arriva solo il risultato, come gia' per oggi, domani e «fra tre giorni».
 *
 * ⚠ E SE QUEL GIORNO SIETE APERTI LO DICE IL CODICE (25 ottobre 2026, vedi stato_del_giorno()).
 * Col giorno della settimana gia' scritto ma con gli orari da cercare a mano, il bot sbagliava
 * ancora a dire aperto o chiuso. Ora accanto a ogni giorno riconosciuto c'e' gia' scritto se quel
 * giorno siete aperti, in tutte e tre le build. Per questo qui c'e' anche la lettura dei giorni
 * senza data («oggi», «domani», «fra tre giorni», «giovedi», «stasera»), spostata identica dalla
 * PRO perche' la usi anche la versione gratuita (in fondo alla classe).
 *
 * ⚠ NESSUNA PAROLA DEVE SEMBRARE UNA DATA. Le trappole provate una per una stanno in
 * prove-chat1b/date-scritte-prove.php del banco: taglie («10/12 anni»), misure («3/4 di
 * pollice»), prezzi e decimali («12.10 €», «3.5»), orari («10.30»), telefoni, versioni,
 * nomi di persona («Marco», «June», «Julio»), «may» inglese, «mai» italiano, «3 set di vasi».
 * Quindi:
 * - i mesi solo scritti per intero, mai abbreviati: «set», «mar», «ago», «gen», «dic» sono
 *   anche parole vere («3 set di vasi», «2 days ago»);
 * - i mesi che sono anche un'altra parola o un nome (MESI_DUBBI) contano solo con un segno
 *   di data vicino: il numero d'ordine («5th», «5.», «1°»), il legame («5 de mayo», «5th of
 *   May»), una parola di data davanti («il», «on», «am», «le», «el»...) o l'anno dopo;
 * - le date coi numeri senza anno («il 29/10») contano solo con una parola di data davanti,
 *   senza unita' di misura dopo, e solo se il messaggio parla di orari o di appuntamenti;
 * - NESSUN ORARIO DEVE SEMBRARE UNA DATA: «10.30» col punto e' quasi sempre un orario («verso
 *   le 10.30.», «bis 10.30 Uhr», «tot 11.15», «с 10.30»). Le date col punto senza anno quindi
 *   contano solo dopo le parole di DAVANTI_PUNTO, si leggono solo giorno.mese (mai al contrario
 *   all'americana: «10.30» non diventa il 30 ottobre) e mai con «Uhr», «uur», «h» dopo;
 * - nel dubbio NON si legge niente e resta tutto come prima: decide il modello.
 * Nessun dato salvato, nessuna chiamata esterna: solo testo che entra e date che escono.
 */
class Sabriel_Date_Scritte {

	/*
	 * I mesi scritti per intero nelle 9 lingue, senza accenti (come li lascia pulisci()).
	 * Ogni grafia compare una volta sola: «april», «november», «oktober» valgono per piu' lingue.
	 * In russo il mese di una data si scrive al genitivo («29 октября»).
	 */
	const MESI = [
		'gennaio'   => 1,
		'febbraio'  => 2,
		'marzo'     => 3,
		'aprile'    => 4,
		'maggio'    => 5,
		'giugno'    => 6,
		'luglio'    => 7,
		'agosto'    => 8,
		'settembre' => 9,
		'ottobre'   => 10,
		'novembre'  => 11,
		'dicembre'  => 12,
		'january'   => 1,
		'february'  => 2,
		'march'     => 3,
		'april'     => 4,
		'may'       => 5,
		'june'      => 6,
		'july'      => 7,
		'august'    => 8,
		'september' => 9,
		'october'   => 10,
		'november'  => 11,
		'december'  => 12,
		'januar'    => 1,
		'janner'    => 1,
		'februar'   => 2,
		'marz'      => 3,
		'mai'       => 5,
		'juni'      => 6,
		'juli'      => 7,
		'oktober'   => 10,
		'dezember'  => 12,
		'enero'     => 1,
		'febrero'   => 2,
		'abril'     => 4,
		'mayo'      => 5,
		'junio'     => 6,
		'julio'     => 7,
		'septiembre' => 9,
		'setiembre' => 9,
		'octubre'   => 10,
		'noviembre' => 11,
		'diciembre' => 12,
		'janvier'   => 1,
		'fevrier'   => 2,
		'mars'      => 3,
		'avril'     => 4,
		'juin'      => 6,
		'juillet'   => 7,
		'aout'      => 8,
		'septembre' => 9,
		'octobre'   => 10,
		'decembre'  => 12,
		'janeiro'   => 1,
		'fevereiro' => 2,
		'marco'     => 3,
		'maio'      => 5,
		'junho'     => 6,
		'julho'     => 7,
		'setembro'  => 9,
		'outubro'   => 10,
		'novembro'  => 11,
		'dezembro'  => 12,
		'januari'   => 1,
		'februari'  => 2,
		'maart'     => 3,
		'mei'       => 5,
		'augustus'  => 8,
		'maret'     => 3,
		'agustus'   => 8,
		'desember'  => 12,
		'января'    => 1,
		'февраля'   => 2,
		'марта'     => 3,
		'апреля'    => 4,
		'мая'       => 5,
		'июня'      => 6,
		'июля'      => 7,
		'августа'   => 8,
		'сентября'  => 9,
		'октября'   => 10,
		'ноября'    => 11,
		'декабря'   => 12,
	];

	/* I mesi scritti come in inglese: solo questi si leggono anche col mese prima («October 29»). */
	const MESI_INGLESI = [ 'january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december' ];

	/*
	 * Mesi che sono anche un'altra parola: «may» e «mai» (in italiano «mai» e' «never»),
	 * «march» (marciare), «mars» (il pianeta). Contano solo con un segno di data vicino.
	 */
	const MESI_DUBBI = [ 'may', 'mai', 'march', 'mars' ];

	/*
	 * Mesi che sono anche nomi di persona: «per 2, Marco e io», «somos 2, Julio y yo», «for 2,
	 * June and me». Qui non basta un orario dopo: serve il numero d'ordine, il legame, una
	 * parola di data davanti o l'anno. Il mese prima del giorno («June 5 at 10») vale con
	 * l'orario dopo, perche' un nome seguito da un numero e un orario non e' una frase.
	 */
	const MESI_NOMI = [ 'marco', 'julio', 'mayo', 'june', 'april', 'august' ];

	/* Il giorno 1 scritto a parole. */
	const PRIMO = [ 'primo', 'premier', 'primero', 'primeiro', 'first', 'erste', 'ersten', 'eerste' ];

	/* Fra il giorno e il mese: «29 de octubre», «29 di ottobre», «29th of May», «29-го октября». */
	const LEGAMI = [ 'di', 'de', 'of', 'го' ];

	/*
	 * Le parole che stanno subito davanti a una data. «all» manca apposta (in inglese e'
	 * «tutti»), come «the», «no», «do», «per»: davanti a un numero non dicono «data».
	 */
	const DAVANTI = [
		'il', 'l', 'lo', 'del', 'dell', 'dal', 'dall', 'al', 'nel', 'nell', 'entro', 'giorno', 'data',
		'on', 'by', 'until', 'till', 'from', 'since', 'before', 'after', 'date',
		'am', 'vom', 'zum', 'bis', 'ab', 'seit', 'den', 'datum',
		'le', 'du', 'au', 'depuis', 'avant', 'apres', 'jusqu',
		'el', 'hasta', 'desde', 'antes', 'despues', 'fecha', 'dia', 'ate', 'em',
		'op', 'tot', 'vanaf', 'voor',
		'tanggal', 'tgl', 'pada', 'sejak', 'sampai',
		'на', 'к', 'до', 'с', 'по', 'после', 'перед',
	];

	/*
	 * Le date col punto senza anno («29.10.») si scrivono cosi' in tedesco, olandese, russo e
	 * indonesiano: in italiano, inglese, francese e spagnolo il punto fra due numeri e' un
	 * orario o un decimale («alle 10.30», «il 3.5»). Quindi valgono solo dopo una di queste
	 * parole. ⚠ Non basta il punto finale: «verso le 10.30.», «by 10.30.» sono orari a fine frase.
	 */
	const DAVANTI_PUNTO = [ 'am', 'vom', 'zum', 'bis', 'ab', 'seit', 'den', 'datum', 'op', 'tot', 'vanaf', 'tanggal', 'tgl', 'pada', 'на', 'к', 'до', 'с', 'по' ];

	/*
	 * Dopo un numero col punto queste parole dicono che e' un orario: «ab 10.05 Uhr», «tot
	 * 10.05 uur», «10.05 h», «10.05 pm», «10.05 WIB», «10.05 часов». Si guarda la parola subito dopo.
	 */
	const ORE_DOPO = [ 'uhr', 'uur', 'h', 'am', 'pm', 'wib', 'wita', 'wit', 'час', 'часа', 'часов', 'ч' ];

	/*
	 * Dopo un numero con la barra queste parole dicono misura, taglia, prezzo o quantita':
	 * «10/12 anni», «3/4 di pollice», «12/10 €», «1/2 kg». Si guardano le due parole dopo.
	 */
	const UNITA = [
		'anni', 'anno', 'mesi', 'year', 'years', 'yrs', 'month', 'months', 'jahre', 'jahren', 'jahr', 'monate',
		'ans', 'mois', 'anos', 'ano', 'meses', 'jaar', 'maanden', 'tahun', 'bulan', 'лет', 'года', 'год', 'месяцев',
		'kg', 'g', 'gr', 'mg', 'cm', 'mm', 'mt', 'km', 'lt', 'ml', 'cl', 'dl',
		'pollici', 'pollice', 'inch', 'inches', 'zoll', 'pouce', 'pouces', 'pulgada', 'pulgadas', 'polegada',
		'polegadas', 'duim', 'inci', 'дюйм', 'дюйма', 'дюймов',
		'eur', 'euro', 'usd', 'dollari', 'dollars', '€', '$', '£', '%',
		'pz', 'pezzi', 'pcs', 'pieces', 'stuck', 'stk', 'unidades', 'pecas',
		'taglia', 'size', 'grosse', 'talla', 'taille', 'tamanho', 'maat', 'ukuran', 'размер',
		'volt', 'watt', 'mah', 'gb', 'tb', 'mb', 'hz',
	];

	/*
	 * Le parole che dicono che il messaggio parla di orari o di appuntamenti, come INIZIO di
	 * parola (quelle di meno di 4 lettere solo intere). Servono SOLO alle date coi numeri senza
	 * anno: «avete il 10/12?» puo' essere una taglia, «siete aperti il 10/12?» no.
	 * «come» manca apposta: in italiano vuol dire «in che modo».
	 */
	const PAROLE_APPUNTAMENTO = [
		'appuntament', 'prenot', 'apert', 'aprite', 'chius', 'orari', 'disponib', 'liber', 'posto', 'venire',
		'vengo', 'passare', 'consulenz', 'visita', 'incontr', 'vederci',
		'appointment', 'book', 'reserv', 'open', 'closed', 'hours', 'availab', 'visit', 'meeting', 'slot', 'schedul',
		'termin', 'buch', 'offen', 'geoffnet', 'geschlossen', 'zeit', 'frei', 'kommen', 'besuch',
		'cita', 'abiert', 'cerrad', 'horario', 'disponible', 'hueco', 'venir',
		'rendez', 'ouvert', 'ferme', 'horaire', 'libre', 'passer',
		'consulta', 'marcar', 'agend', 'abert', 'fechad', 'disponivel', 'livre', 'vaga',
		'afspraak', 'gesloten', 'beschikbaar', 'vrij', 'langs',
		'janji', 'pesan', 'reservasi', 'buka', 'tutup', 'tersedia', 'kosong', 'datang',
		'запис', 'встреч', 'прием', 'приём', 'открыт', 'закрыт', 'свобод', 'время', 'прийти', 'приду', 'работа',
	];

	/*
	 * Le parole che introducono un orario subito dopo una data: «alle 10», «at 10», «um 10»,
	 * «a las 10», «à 10h», «às 10», «om 10», «jam 10», «в 10».
	 */
	const PRIMA_DI_UN_ORARIO = [ 'alle', 'all', 'ore', 'at', 'um', 'a', 'las', 'as', 'om', 'jam', 'в', 'klo', 'pukul' ];

	/*
	 * Le stesse, quando si cerca un orario in tutto il messaggio (parla_di_orari()): senza «a» e
	 * «all», che davanti a un numero sono quasi sempre altro («a 10 minuti», «all 10 sizes»).
	 */
	const PRIMA_DI_UN_ORARIO_SICURE = [ 'alle', 'ore', 'at', 'um', 'las', 'as', 'om', 'jam', 'в', 'klo', 'pukul' ];

	/*
	 * Fin dove si guarda avanti una data senza anno (circa otto mesi). «il 20 ottobre» scritto
	 * il 24 ottobre, o «il 15 luglio» scritto a fine ottobre, e' quasi sempre un giorno passato
	 * di cui il cliente racconta («il 15 luglio ho fatto un ordine»), non un appuntamento fra
	 * quasi un anno. Oltre questi giorni non si legge niente e decide il modello, come prima;
	 * con l'anno scritto («il 15 luglio 2027») invece vale sempre.
	 */
	const GIORNI_AVANTI_SENZA_ANNO = 240;

	/*
	 * ⚠ NEL DUBBIO NESSUNA DATA CERTA (audit di novembre 2026, difetti DS1-DS15).
	 * La riga dell'orario della PRO porta gia' scritto il marcatore della prenotazione: una data letta male diventa un
	 * appuntamento nel giorno sbagliato. Quindi la classe restituisce una data solo quando la lettura e' una sola. Quando
	 * nel messaggio ci sono due giorni diversi staccati fra loro («domani non riesco, va bene sabato?»), un numero dopo il
	 * nome del giorno che non e' di sicuro il giorno del mese («sabato 5 pizze»), un giorno e una data che non tornano
	 * («lunedi 15 alle 10» quando il 15 e' domenica), un giorno detto al passato («venerdi scorso») o un conto che il file
	 * non sa fare («a week from tomorrow», «lundi en huit»), restituisce null: decide il modello col calendario dei prossimi
	 * giorni, e nella riga GIORNO_CHIESTO_ADESSO restano tutti i giorni nominati col loro stato.
	 */

	/* Oltre questi caratteri il messaggio non si legge (decide il modello): un cliente che chiede un giorno scrive poche
	   righe, e su un testo enorme la lettura costava decine di secondi (DS15). */
	const MAX_CARATTERI = 2000;

	/*
	 * (DS8) Le parole da indirizzo: «via 25 Aprile», «piazza 24 Maggio», «rue du 8 Mai», «Calle 2 de Mayo», «Rua 25 de
	 * Março», «Straße des 17. Juni», «улица 8 Марта». Dopo una di VIE (anche con una parola di DOPO_UNA_VIA in mezzo) o
	 * subito dopo una di VIE_SOLO_ATTACCATE il numero col mese e' il nome della via, non una data. Le seconde solo
	 * attaccate, perche' con «del», «du» in mezzo sono altro: «il corso del 5 maggio», «il ponte del 2 giugno», «le pont
	 * du 8 mai», «le cours du 5 mai».
	 * (14 novembre 2026, Giro 1 dei fix) In russo anche le forme declinate della via: «на улице 8 Марта», «на улицу 8 Марта»,
	 * «по проспекту 8 Марта» restavano una data (l'8 marzo), perche' qui c'era solo la forma del dizionario. «на улице» vuol
	 * dire anche «all'aperto»: «столик на улице 8 марта» resta senza data certa e decide il modello, come vuole la regola
	 * «nel dubbio nessuna data certa».
	 */
	const VIE = [
		'via', 'viale', 'piazza', 'piazzale', 'piazzetta', 'lungomare', 'rue', 'avenue', 'boulevard', 'bd', 'quai', 'place', 'impasse',
		'calle', 'avenida', 'avda', 'plaza', 'paseo', 'rua', 'praca', 'travessa', 'estrada', 'strasse', 'platz', 'straat', 'plein', 'laan',
		'jalan', 'улица', 'проспект', 'площадь', 'переулок', 'бульвар', 'street', 'road',
		'улицы', 'улице', 'улицу', 'улицей', 'проспекта', 'проспекту', 'проспектом', 'проспекте', 'площади', 'площадью',
		'переулка', 'переулку', 'переулком', 'переулке', 'бульвара', 'бульвару', 'бульваром', 'бульваре',
	];
	const VIE_SOLO_ATTACCATE = [ 'corso', 'largo', 'vicolo', 'ponte', 'pont', 'cours', 'puente', 'alameda', 'allee', 'weg', 'st', 'str', 'av', 'ave', 'rd', 'jl', 'jln', 'ул', 'пл', 'пр', 'square', 'bridge' ];
	const DOPO_UNA_VIA       = [ 'del', 'della', 'dell', 'dello', 'dei', 'degli', 'delle', 'du', 'des', 'de', 'do', 'da', 'dos', 'das', 'di', 'd' ];

	/**
	 * Le date scritte nel testo, nell'ordine in cui compaiono, al massimo tre e senza doppioni.
	 *
	 * @param string            $testo   Il messaggio del cliente.
	 * @param DateTimeImmutable $oggi    Adesso, nel fuso del sito: le date escono con lo stesso fuso.
	 * @param bool              $inglese Vero se il messaggio e' (probabilmente) in inglese: allora
	 *                                   «10/12» puo' essere il 12 ottobre e, nel dubbio, non si legge.
	 * @return array[] Ogni voce: 'data' (DateTimeImmutable), 'frase' (come l'ha scritta, pulita), 'pos',
	 *                 'prima' e 'dopo' (il testo pulito prima e dopo la data: la chat ci guarda
	 *                 se accanto c'e' un «domani» o un giorno della settimana).
	 */
	public static function trova( $testo, DateTimeImmutable $oggi, $inglese = false ) {
		if ( self::troppo_lungo( $testo ) ) {
			return [];
		}
		$t = self::pulisci( $testo );
		if ( '' === $t || ! preg_match( '/\d|primo|premier|primero|primeiro|first|erste|eerste/u', $t ) ) {
			return [];
		}
		$inglese = $inglese || self::sembra_inglese( $t );
		$trovate = array_merge( self::date_coi_numeri( $t, $oggi, $inglese ), self::date_col_mese( $t, $oggi ) );
		usort(
			$trovate,
			function ( $a, $b ) {
				return $a['pos'] - $b['pos'];
			}
		);
		$uniche = [];
		$viste  = [];
		foreach ( $trovate as $x ) {
			$chiave = $x['data']->format( 'Y-m-d' );
			if ( isset( $viste[ $chiave ] ) ) {
				continue;
			}
			$viste[ $chiave ] = true;
			$x['prima']       = substr( $t, 0, $x['pos'] );
			$x['dopo']        = substr( $t, $x['fine'] );
			unset( $x['fine'] );
			$uniche[] = $x;
			if ( count( $uniche ) >= 3 ) {
				break;
			}
		}
		return $uniche;
	}

	/**
	 * La riga per il prompt con le date trovate, uguale nelle tre build.
	 *
	 * @param array[]       $trovate Il risultato di trova(), non vuoto.
	 * @param string        $nota    Una frase in piu' in fondo (la PRO ci mette l'avviso del giorno che non torna).
	 * @param string[]|null $stati   Per ogni data di $trovate, nello stesso ordine, cosa scrivere accanto: la
	 *                               frase di stato_del_giorno() oppure un rimando a un'altra riga (la PRO con
	 *                               le Prenotazioni accese rimanda a ORARIO_CHIESTO_ADESSO). null, o tutte
	 *                               vuote, e la riga resta com'era: il bot guarda da solo ORARI_APERTURA.
	 * @return string
	 */
	public static function riga_per_prompt( array $trovate, $nota = '', $stati = null ) {
		$stati = is_array( $stati ) ? array_values( $stati ) : [];
		$con   = false;
		$righe = [];
		foreach ( array_values( $trovate ) as $i => $x ) {
			$riga  = '«' . $x['frase'] . '» = ' . $x['data']->format( 'Y-m-d' ) . ' = ' . self::per_esteso( $x['data'] );
			$stato = (string) ( $stati[ $i ] ?? '' );
			if ( '' !== $stato ) {
				$riga .= ' = ' . $stato;
				$con   = true;
			}
			$righe[] = $riga;
		}
		$piu = count( $righe ) > 1;
		/* ⚠ Con lo stato scritto accanto alla data il bot NON deve piu' cercare il giorno in ORARI_APERTURA:
		   e' proprio quella ricerca che sbagliava (vedi stato_del_giorno()). Senza, la frase resta quella di prima.
		   ⚠ Ma solo per le date scritte qui: un giorno che il plugin non legge resta al bot, e senza l'ultima frase il
		   bot poteva dargli lo stato di una data scritta qui (misurato con «il 29 o il 30 ottobre», quando il 29 senza
		   mese non si leggeva: ora si legge, vedi giorni_legati()). */
		$aperti = $con
			? 'Se quel giorno siete aperti o chiusi l\'ha gia controllato il sistema con gli orari di apertura ed e scritto qui accanto '
				. ( $piu ? 'a ogni data' : 'alla data' ) . ': usalo com\'e, non cercarlo di nuovo in ORARI_APERTURA e non contraddirlo. '
				. 'Solo per un altro giorno che il cliente nomina ma che non e scritto qui ne in GIORNO_CHIESTO_ADESSO, guarda in '
				. 'ORARI_APERTURA gli orari di QUEL giorno della settimana.'
			: 'Per sapere se quel giorno siete aperti guarda in ORARI_APERTURA gli orari di QUEL giorno della settimana.';
		return "\nDATA_SCRITTA_ADESSO:⚠ Nell'ultimo messaggio il cliente ha scritto " . ( $piu ? 'delle date e il sistema le ha gia lette' : 'una data e il sistema l\'ha gia letta' )
			. ' per te: ' . implode( ' ; ', $righe ) . '. Il giorno della settimana e quello scritto qui: non ricalcolarlo a mente e non '
			. 'spostare la data di un giorno. ' . $aperti . self::chiusi_prima( $stati ) . ' Al cliente la data si scrive nella lingua della conversazione, come dice LINGUA_DELLE_DATE. Se '
			. ( $piu ? 'quelle date non riguardano' : 'quella data non riguarda' ) . ' orari, aperture o appuntamenti, ignora questa riga.' . $nota . "\n";
	}

	/**
	 * SE QUEL GIORNO SIETE APERTI, GIA' CONTROLLATO DAL CODICE: la frase da scrivere accanto al giorno
	 * nelle righe DATA_SCRITTA_ADESSO e GIORNO_CHIESTO_ADESSO.
	 * ⚠ PERCHE'. Misurato col banco Gemini completo del 24 ottobre 2026: col giorno della settimana gia'
	 * scritto ma con gli orari da cercare in ORARI_APERTURA, a «Siete aperti il 29 ottobre?» (giovedi
	 * chiuso) il bot ha detto aperti 4 volte su 8 nella versione gratuita e 1 volta su 8 nella PRO con
	 * le Prenotazioni spente, anche scrivendo giusto «giovedi». Con le Prenotazioni accese, dove lo
	 * stesso controllo lo fa gia' il codice (ORARIO_CHIESTO_ADESSO), 44 giuste su 44.
	 * ⚠ Le fasce sono quelle della riga ORARI_APERTURA (Sabriel_Orari::giorno_per_il_modello()), turno
	 * di notte compreso: le due righe non possono dire due cose diverse.
	 * ⚠ Solo per i giorni che il cliente nomina, mai una tabella di date: quella (provata il 27
	 * settembre 2026) faceva sbagliare le date 6 volte su 8.
	 * ⚠ LE PAROLE (banco Gemini del 25 ottobre 2026, giro 1e). Con piu' fasce c'e' anche la pausa (vedi pausa()).
	 * Se il giorno e' oggi, PRIMA com'e' adesso e POI l'orario di oggi: «ADESSO, alle 19:25, siete chiusi e oggi
	 * non riaprite piu; orario di oggi: 09:00-13:00». Con «quel giorno siete APERTI: 09:00-13:00 (adesso, ...)» il bot
	 * rispondeva «oggi siamo aperti fino alle 13» alle 19:25 (4 volte su 6 con le Prenotazioni accese). «quel giorno
	 * siete CHIUSI» resta solo per i giorni chiusi tutto il giorno: e' quella che cerca chiusi_prima() (con «oggi non
	 * riaprite piu»).
	 *
	 * @param DateTimeImmutable      $d      Il giorno.
	 * @param DateTimeImmutable|null $adesso Adesso, nel fuso del sito: se il giorno e' oggi c'e' anche com'e'
	 *                                       adesso (vedi adesso_del_giorno()).
	 * @return string La frase, oppure '' se gli orari non sono impostati: allora non si scrive niente
	 *                e decide il modello, come prima.
	 */
	public static function stato_del_giorno( DateTimeImmutable $d, $adesso = null ) {
		if ( ! class_exists( 'Sabriel_Orari' ) || ! method_exists( 'Sabriel_Orari', 'giorno_per_il_modello' ) ) {
			return '';
		}
		$g = Sabriel_Orari::giorno_per_il_modello( (int) $d->format( 'N' ) );
		if ( ! is_array( $g ) ) {
			return '';
		}
		$coda  = (string) ( $g['coda'] ?? '' );
		$fasce = (array) ( $g['fasce'] ?? [] );
		$ora   = ( $adesso instanceof DateTimeImmutable && $adesso->format( 'Y-m-d' ) === $d->format( 'Y-m-d' ) ) ? self::adesso_del_giorno( $g, $adesso ) : '';
		$prima = '' !== $coda ? ' (e prima, fino alle ' . $coda . ', la fine del turno di notte cominciato il giorno prima)' : '';
		if ( '' !== $ora ) {
			$testa = 'ADESSO, alle ' . $adesso->format( 'H:i' ) . ', ' . $ora . '; ';
			return empty( $fasce )
				? $testa . 'oggi c\'e solo la fine del turno di notte cominciato il giorno prima, fino alle ' . $coda
				: $testa . 'orario di oggi: ' . implode( ' e ', $fasce ) . self::pausa( $fasce ) . $prima;
		}
		if ( empty( $fasce ) ) {
			return 'quel giorno siete CHIUSI' . ( '' !== $coda ? ' (c\'e solo la fine del turno di notte cominciato il giorno prima, fino alle ' . $coda . ')' : '' );
		}
		return 'quel giorno siete APERTI: ' . implode( ' e ', $fasce ) . self::pausa( $fasce ) . $prima;
	}

	/*
	 * ⚠ LA PAUSA FRA LE FASCE, SCRITTA (banco Gemini del 25 ottobre 2026): con «APERTI: 09:00-13:00 e 15:00-19:00» il
	 * bot scriveva spesso «aperti con orario continuato dalle 9 alle 13 e dalle 15 alle 19» (45 risposte su 309).
	 * Dopo le fasce, le ore di chiusura in mezzo: « (chiusi dalle 13:00 alle 15:00)», minuscolo (CHIUSI maiuscolo e'
	 * solo il giorno chiuso). Fasce attaccate o sovrapposte: nessuna pausa. Le fasce arrivano in ordine
	 * (Sabriel_Orari::giorno_per_il_modello()) e i minuti si contano con Sabriel_Orari::fascia_minuti(), turni di notte
	 * compresi. '' con una fascia sola.
	 */
	private static function pausa( array $fasce ) {
		$buchi = [];
		$fine  = null;
		$alle  = '';
		foreach ( $fasce as $f ) {
			list( $da, $a )        = array_pad( explode( '-', (string) $f, 2 ), 2, '' );
			list( $apre, $chiude ) = Sabriel_Orari::fascia_minuti( $da, $a );
			if ( null !== $fine && $apre > $fine ) {
				$buchi[] = 'dalle ' . $alle . ' alle ' . $da;
			}
			if ( null === $fine || $chiude > $fine ) {
				$fine = $chiude;
				$alle = $a;
			}
		}
		return $buchi ? ' (chiusi ' . implode( ' e ', $buchi ) . ')' : '';
	}

	/*
	 * ⚠ IL GIORNO CHIUSO SI DICE PER PRIMO (banco Gemini del 25 ottobre 2026): a «Domani passo a prendere il terriccio,
	 * va bene?» con domani chiuso il bot cominciava 5 volte su 12 con «Certamente, ti aspettiamo domani» e solo dopo
	 * diceva che quel giorno siete chiusi. La frase c'e' solo se nella riga c'e' un giorno chiuso tutto il giorno, o
	 * oggi dopo l'ultima chiusura («oggi non riaprite piu»: revisione indipendente del 25 ottobre, stesso difetto con
	 * «Stasera passo...» alle 19:25 di sabato). La fine di un turno di notte del giorno prima resta scritta accanto.
	 */
	const CHIUSI_PRIMA = 'Se il cliente vuole venire, passare o prenotare in un giorno che in questa riga ha accanto «quel giorno siete CHIUSI» o «oggi non riaprite piu», comincia la risposta dicendogli che quel giorno siete chiusi.';

	private static function chiusi_prima( $stati ) {
		foreach ( (array) $stati as $s ) {
			if ( false !== strpos( (string) $s, 'quel giorno siete CHIUSI' ) || false !== strpos( (string) $s, 'oggi non riaprite piu' ) ) {
				return ' ' . self::CHIUSI_PRIMA;
			}
		}
		return '';
	}

	/*
	 * ⚠ SE IL GIORNO CHIESTO E' OGGI, ANCHE COM'E' ADESSO (revisione indipendente del 25 ottobre 2026).
	 * «Siete aperti stasera?» alle 21, con oggi aperto 9-13 e 15-19: la riga diceva solo «APERTI: 09:00-13:00 e
	 * 15:00-19:00» con «non contraddirla», e il bot poteva rispondere «si', stasera siamo aperti». Qui si aggiunge:
	 * - aperti adesso: fino a che ora, senza fermarsi alle fasce attaccate («09:00-13:00» e «13:00-19:00») e andando
	 *   avanti dopo mezzanotte con le fasce di domani: «fino alle 19:00», «fino a domani alle 02:00» (turno di notte),
	 *   oppure solo «aperti» se si resta aperti anche tutto domani (24 ore di fila);
	 * - chiusi adesso: a che ora si apre oggi (o si riapre, se oggi si e' gia' chiuso una volta), oppure che oggi non
	 *   si riapre piu.
	 * Aperti o chiusi adesso lo decide Sabriel_Orari::aperto_adesso() con la stessa ora della chat, come
	 * STATO_APERTURA_ORA, e i minuti si contano con Sabriel_Orari::fascia_minuti(), come li': le due righe non
	 * possono dire due cose diverse. Niente per un giorno chiuso tutto il giorno.
	 *
	 * @param array             $g      Il giorno di Sabriel_Orari::giorno_per_il_modello().
	 * @param DateTimeImmutable $adesso Adesso, nel fuso del sito.
	 * @return string «siete aperti fino alle 13:00», «siete chiusi e oggi non riaprite piu»...: l'ora e il posto
	 *                nella riga li mette stato_del_giorno(). '' per un giorno chiuso tutto il giorno.
	 */
	private static function adesso_del_giorno( array $g, DateTimeImmutable $adesso ) {
		$min   = (int) $adesso->format( 'G' ) * 60 + (int) $adesso->format( 'i' );
		$fasce = self::fasce_in_minuti( $g, 0, true );
		if ( ! $fasce ) {
			return '';
		}
		if ( Sabriel_Orari::aperto_adesso( $adesso ) ) {
			/* le fasce di domani contano da mezzanotte in poi; la coda di domani e' il turno di stanotte, gia' qui */
			$domani = Sabriel_Orari::giorno_per_il_modello( (int) $adesso->format( 'N' ) % 7 + 1 );
			$tutte  = array_merge( $fasce, is_array( $domani ) ? self::fasce_in_minuti( $domani, 1440, false ) : [] );
			$fine   = null;
			$alle   = '';
			foreach ( $tutte as $f ) {
				if ( $f[0] <= $min && $min < $f[1] && ( null === $fine || $f[1] > $fine ) ) {
					$fine = $f[1];
					$alle = $f[3];
				}
			}
			$ancora = ( null !== $fine );
			while ( $ancora ) {
				$ancora = false;
				foreach ( $tutte as $f ) {
					if ( $f[0] <= $fine && $f[1] > $fine ) {
						$fine   = $f[1];
						$alle   = $f[3];
						$ancora = true;
					}
				}
			}
			if ( null === $fine || $fine >= 2880 ) {
				return 'siete aperti';
			}
			return 'siete aperti fino ' . ( $fine > 1440 ? 'a domani ' : '' ) . 'alle ' . $alle;
		}
		$dopo   = null;
		$riapre = false;
		foreach ( $fasce as $f ) {
			if ( $f[0] > $min && ( null === $dopo || $f[0] < $dopo[0] ) ) {
				$dopo = $f;
			}
			$riapre = $riapre || $f[1] <= $min;
		}
		if ( null === $dopo ) {
			return 'siete chiusi e oggi non riaprite piu';
		}
		return 'siete chiusi e oggi ' . ( $riapre ? 'riaprite' : 'aprite' ) . ' alle ' . $dopo[2];
	}

	/*
	 * Le fasce di un giorno di Sabriel_Orari::giorno_per_il_modello() in minuti, contati come in
	 * Sabriel_Orari::fascia_minuti() e spostati di $piu (1440 per il giorno dopo): ogni fascia e' [ minuto in cui
	 * apre, minuto in cui chiude, ora di apertura, ora di chiusura ]. Con $con_coda anche la fine del turno di notte
	 * cominciato il giorno prima, da mezzanotte.
	 */
	private static function fasce_in_minuti( array $g, $piu, $con_coda ) {
		$out  = [];
		$coda = (string) ( $g['coda'] ?? '' );
		if ( $con_coda && '' !== $coda ) {
			list( $apre, $chiude ) = Sabriel_Orari::fascia_minuti( '00:00', $coda );
			$out[]                 = [ $apre + $piu, $chiude + $piu, '00:00', $coda ];
		}
		foreach ( (array) ( $g['fasce'] ?? [] ) as $f ) {
			list( $da, $a )        = array_pad( explode( '-', (string) $f, 2 ), 2, '' );
			list( $apre, $chiude ) = Sabriel_Orari::fascia_minuti( $da, $a );
			$out[]                 = [ $apre + $piu, $chiude + $piu, $da, $a ];
		}
		return $out;
	}

	/**
	 * I GIORNI CHIESTI SENZA UNA DATA SCRITTA («domani», «fra tre giorni», «giovedi», «stasera»), con accanto se
	 * quel giorno siete aperti (stato_del_giorno()): la riga GIORNO_CHIESTO_ADESSO. Serve dove nessun'altra riga lo
	 * controlla: nella versione gratuita e nella PRO con le Prenotazioni spente (con le Prenotazioni accese lo fa
	 * ORARIO_CHIESTO_ADESSO). Quali giorni: vedi riga_dei_giorni().
	 *
	 * ⚠ LA CONDIZIONE IN CIMA (banco Gemini del 25 ottobre 2026): con «Domani vi mando le foto, intanto che piante mi
	 * consigliate?» la riga di domani faceva rispondere la .org in modo vago 4 volte su 5 (prima 0 su 5); la frase
	 * «se parla d'altro, ignora questa riga» era in fondo. Ora e' la prima cosa, e vale anche per «domani e
	 * domenica?» (di che giorno e). Dice «riguarda», come la frase vecchia, e non «chiede di»: «Domani passo a
	 * ritirare l'ordine» non e' una domanda ma riguarda una visita (revisione indipendente del 25 ottobre). Le date
	 * scritte (riga_per_prompt()) restano come prima: li' il banco era a posto.
	 *
	 * @param array[] $giorni Ogni voce: [ DateTimeImmutable il giorno, string la frase di stato_del_giorno(), con il
	 *                        rimando a un'altra riga se c'e' ], non vuoto.
	 * @param string  $nota   Una frase in piu' in fondo (il periodo lungo, vedi nota_periodo()).
	 * @return string
	 */
	public static function riga_giorno_chiesto( array $giorni, $nota = '' ) {
		$righe = [];
		foreach ( $giorni as $x ) {
			$righe[] = $x[0]->format( 'Y-m-d' ) . ' = ' . self::per_esteso( $x[0] ) . ' = ' . $x[1];
		}
		$piu = count( $righe ) > 1;
		return "\nGIORNO_CHIESTO_ADESSO:⚠ Vale solo se il messaggio riguarda orari, aperture, visite, appuntamenti o che giorno e: se parla d'altro, ignora questa riga. "
			. "Nell'ultimo messaggio il cliente parla " . ( $piu ? 'di alcuni giorni e il sistema li ha gia trovati' : 'di un giorno e il sistema l\'ha gia trovato' )
			. ' per te: ' . implode( ' ; ', $righe ) . '. Usa questa riga com\'e: non ricalcolare ' . ( $piu ? 'i giorni a mente, non spostarli' : 'il giorno a mente, non spostarlo' )
			. ' di un giorno, non cercare di nuovo in ORARI_APERTURA se siete aperti e non contraddirla. '
			. 'Solo per un altro giorno che il cliente nomina ma che non e scritto qui ne in DATA_SCRITTA_ADESSO, guarda in '
			. 'ORARI_APERTURA gli orari di QUEL giorno della settimana.' . self::chiusi_prima( array_column( $giorni, 1 ) )
			. ' Al cliente la data si scrive nella lingua della conversazione, come dice LINGUA_DELLE_DATE.' . $nota . "\n";
	}

	/**
	 * LA RIGA GIORNO_CHIESTO_ADESSO PER UN MESSAGGIO, in un posto solo per la PRO e per la .org: i giorni che il
	 * cliente nomina senza scrivere la data (giorni_nel_testo()), ognuno con accanto se quel giorno siete aperti.
	 * Le date scritte non ci sono: hanno lo stato nella loro riga (DATA_SCRITTA_ADESSO).
	 * Con le Prenotazioni accese della PRO il giorno che controlla gia' la riga dell'orario ($coperto) ha accanto lo
	 * stato e il rimando a quella riga per gli appuntamenti ($rimando): se e' l'unico giorno la riga non c'e' e il prompt
	 * resta identico a prima. ⚠ Anche lo stato, non solo il rimando (seconda revisione del 25 ottobre 2026): per un
	 * giorno tutto pieno, o per oggi dopo l'ultimo orario prenotabile, ORARI_DEL_GIORNO_CHIESTO dice solo «non e rimasto
	 * libero nessun orario» e il bot poteva rispondere «chiusi» con il negozio aperto.
	 * Un periodo lungo («da oggi a fra due settimane») ha in fondo la frase di nota_periodo(); con le date scritte la
	 * frase va nella loro riga.
	 *
	 * @param string            $testo   Il messaggio del cliente.
	 * @param DateTimeImmutable $oggi    Adesso, nel fuso del sito.
	 * @param array[]           $scritte Le date scritte gia' trovate da trova() sullo stesso messaggio.
	 * @param string            $coperto Y-m-d del giorno gia' controllato da un'altra riga, oppure ''.
	 * @param string            $rimando Cosa scrivere fra parentesi accanto a quel giorno, dopo lo stato.
	 * @return string La riga, oppure '' se non c'e' nessun giorno con lo stato o se gli orari non sono impostati.
	 */
	public static function riga_dei_giorni( $testo, DateTimeImmutable $oggi, array $scritte, $coperto = '', $rimando = '' ) {
		$righe = [];
		$vero  = false;
		foreach ( self::giorni_nel_testo( $testo, $oggi, $scritte ) as $d ) {
			$stato = self::stato_del_giorno( $d, $oggi );
			if ( '' === $stato ) {
				continue;
			}
			if ( '' !== (string) $coperto && $d->format( 'Y-m-d' ) === (string) $coperto ) {
				$righe[] = [ $d, $stato . ( '' !== (string) $rimando ? ' (' . $rimando . ')' : '' ) ];
				continue;
			}
			$righe[] = [ $d, $stato ];
			$vero    = true;
		}
		return $vero ? self::riga_giorno_chiesto( $righe, $scritte ? '' : self::nota_periodo( $testo, $oggi, $scritte ) ) : '';
	}

	/*
	 * Le parole dell'aprire e del chiudere nelle nove lingue, come le scrive normalizza(): servono a riga_aperti_adesso().
	 * «open» e' inglese e olandese insieme.
	 */
	const PAROLE_APERTI = [
		'aperti', 'aperto', 'aperta', 'aperte', 'aprite', 'apre', 'chiusi', 'chiuso', 'chiusa', 'chiudete', 'chiude',
		'open', 'opened', 'closed', 'close', 'closing', 'offen', 'geoffnet', 'geschlossen', 'offnet', 'oeffnet', 'schliesst',
		'abierto', 'abiertos', 'abierta', 'abiertas', 'abris', 'abren', 'cerrado', 'cerrados', 'cerrada', 'cerrais', 'cierran',
		'ouvert', 'ouverts', 'ouverte', 'ouvertes', 'ouvrez', 'ferme', 'fermes', 'fermee', 'fermez',
		'aberto', 'abertos', 'aberta', 'abertas', 'abrem', 'fechado', 'fechados', 'fechada', 'fecham',
		'geopend', 'gesloten', 'dicht', 'открыты', 'открыто', 'открыт', 'работаете', 'работает', 'закрыты', 'закрыто', 'buka', 'tutup',
	];

	/* Le parole di chi chiede in generale QUANDO siete aperti, o in quali giorni: li' risponde ORARI_APERTURA, non adesso. */
	const PAROLE_QUANDO = [ 'quando', 'when', 'wann', 'cuando', 'quand', 'wanneer', 'когда', 'kapan', 'giorni', 'days', 'tage', 'tagen', 'dias', 'jours', 'dagen', 'дни' ];

	/* Le parole della pausa, del pranzo e dell'orario continuato nelle nove lingue, come le scrive normalizza(). */
	const PAROLE_PAUSA = [
		'pranzo', 'pausa', 'continuato', 'continuata', 'continuativo', 'mezzogiorno', 'lunch', 'lunchtime', 'midday', 'noon', 'break', 'nonstop',
		'mittag', 'mittags', 'mittagspause', 'mittagszeit', 'pause', 'durchgehend', 'durchgehende', 'durchgehendes', 'mediodia', 'comer', 'almuerzo',
		'descanso', 'continuado', 'continuo', 'midi', 'dejeuner', 'continu', 'almoco', 'intervalo', 'corrido', 'lunchpauze', 'middag', 'pauze',
		'doorlopend', 'обед', 'обеда', 'обеденный', 'обеденное', 'обеденного', 'перерыв', 'перерыва', 'перерывом', 'перерывов', 'istirahat',
	];

	/* Le stesse cose dette in piu' parole, cercate a parola intera nella frase normalizzata. */
	const FRASI_PAUSA = [ 'tutto il giorno', 'all day', 'den ganzen tag', 'todo el dia', 'toute la journee', 'o dia todo', 'de hele dag', 'tussen de middag', 'весь день', 'sepanjang hari', 'makan siang' ];

	/** Se la frase (gia' divisa da parole_di()) chiede della pausa, del pranzo o dell'orario continuato. */
	private static function chiede_della_pausa( array $parole ) {
		if ( array_intersect( $parole, self::PAROLE_PAUSA ) ) {
			return true;
		}
		$frase = ' ' . implode( ' ', $parole ) . ' ';
		foreach ( self::FRASI_PAUSA as $una ) {
			if ( false !== strpos( $frase, ' ' . $una . ' ' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * ⚠ «SIETE APERTI ADESSO?» (29 ottobre 2026, megatest 2 su Claude Haiku 5.5). Senza nessun giorno nel messaggio
	 * («Siete aperti adesso?», «Zijn jullie nu open?», «Вы сейчас открыты?») il bot aveva solo STATO_APERTURA_ORA
	 * («aperti in questo momento») in mezzo al prompt, e alle 10:15 di lunedi', aperti, rispondeva «adesso siamo
	 * chiusi» 19 volte su 20 in olandese e 6 su 20 in russo, e in italiano «oggi solo 15-19» o «siamo in pausa pranzo».
	 * Qui, solo quando il messaggio parla di aprire o chiudere e non nomina nessun giorno, nessuna data, nessuna pausa
	 * (per quella c'e' riga_della_pausa()) e non chiede in generale QUANDO siete aperti, la riga in fondo dice com'e'
	 * adesso e l'orario di oggi: la stessa frase di stato_del_giorno() per oggi, piu' quando riaprite se oggi non
	 * riaprite piu'. Stesso orologio di STATO_APERTURA_ORA (la chat passa la sua ora): le due righe non possono dire due
	 * cose diverse.
	 *
	 * @param string            $testo   Il messaggio del cliente.
	 * @param DateTimeImmutable $oggi    Adesso, nel fuso del sito.
	 * @param array[]           $scritte Le date scritte gia' trovate da trova() sullo stesso messaggio.
	 * @return string La riga APERTI_ADESSO, oppure ''.
	 */
	public static function riga_aperti_adesso( $testo, DateTimeImmutable $oggi, array $scritte ) {
		if ( $scritte || ! class_exists( 'Sabriel_Orari' ) || ! method_exists( 'Sabriel_Orari', 'giorno_per_il_modello' ) || null === Sabriel_Orari::giorno_per_il_modello( 1 ) ) {
			return '';
		}
		$parole = self::parole_di( $testo );
		if ( ! array_intersect( $parole, self::PAROLE_APERTI ) || array_intersect( $parole, self::PAROLE_QUANDO ) || self::chiede_della_pausa( $parole ) ) {
			return '';
		}
		if ( self::giorni_nel_testo( $testo, $oggi, $scritte ) ) {
			return '';
		}
		$stato = self::stato_del_giorno( $oggi, $oggi );
		if ( '' === $stato ) {
			return '';
		}
		$riapre = '';
		if ( 0 === strpos( $stato, 'quel giorno siete CHIUSI' ) ) {
			$stato  = 'ADESSO, alle ' . $oggi->format( 'H:i' ) . ', siete chiusi: oggi siete CHIUSI tutto il giorno' . substr( $stato, strlen( 'quel giorno siete CHIUSI' ) );
			$riapre = self::quando_riaprite( $oggi );
		} elseif ( false !== strpos( $stato, 'oggi non riaprite piu' ) ) {
			$riapre = self::quando_riaprite( $oggi );
		}
		return "\nAPERTI_ADESSO:⚠ Vale solo se il cliente chiede se adesso siete aperti o chiusi, o fino a che ora: se parla d'altro, ignora questa riga. Il sistema ha gia controllato per te l'orario di apertura dell'attivita: "
			. $stato . $riapre . '. Rispondi guardando questa riga: non ricalcolarlo a mente, non contraddirla e non dire che siete in pausa se qui non c\'e. Se il cliente chiede l\'orario di una cosa che ne ha uno suo (la cucina, un servizio, un reparto), vale quello scritto nelle informazioni dell\'attivita. Al cliente gli orari e la data si scrivono nella lingua della conversazione, come dice LINGUA_DELLE_DATE.' . "\n";
	}

	/** «; riaprite domani (Tuesday 27 October 2026) alle 09:00»: il primo giorno aperto dopo oggi, entro una settimana. */
	private static function quando_riaprite( DateTimeImmutable $oggi ) {
		for ( $k = 1; $k <= 7; $k++ ) {
			$d = $oggi->modify( '+' . $k . ' day' );
			$g = Sabriel_Orari::giorno_per_il_modello( (int) $d->format( 'N' ) );
			$f = is_array( $g ) ? (array) ( $g['fasce'] ?? [] ) : [];
			if ( $f ) {
				list( $da ) = array_pad( explode( '-', (string) $f[0], 2 ), 2, '' );
				return '; riaprite ' . ( 1 === $k ? 'domani (' . self::per_esteso( $d ) . ')' : self::per_esteso( $d ) ) . ' alle ' . $da;
			}
		}
		return '';
	}

	/**
	 * ⚠ LA PAUSA A PRANZO E L'ORARIO CONTINUATO (29 ottobre 2026, megatest 2 su Claude Haiku 5.5). Con le regole scritte
	 * in ORARI_COME_DIRLI il bot rispondeva al contrario: a «Do you close for lunch?» in un negozio aperto 8:30-17:30
	 * senza pausa «yes, we close for an hour» 18 volte su 20; a «Siete aperti all'ora di pranzo?», con la pausa 13-15,
	 * «si', siamo aperti anche a pranzo» 17 volte su 20; lo stesso in tedesco e in spagnolo. Qui, solo quando il messaggio
	 * chiede della pausa, del pranzo o dell'orario continuato, la riga in fondo dice per ogni giorno della settimana
	 * se c'e' la pausa e la risposta a ognuna delle due domande, gia' girata nel verso giusto: «chiudete a pranzo?» e
	 * «siete aperti a pranzo?» hanno risposte opposte. Gli orari sono quelli di ORARI_APERTURA
	 * (Sabriel_Orari::giorno_per_il_modello()), la pausa e' quella di pausa().
	 *
	 * @param string $testo Il messaggio del cliente.
	 * @return string La riga PAUSA_FRA_GLI_ORARI, oppure ''.
	 */
	public static function riga_della_pausa( $testo ) {
		if ( ! class_exists( 'Sabriel_Orari' ) || ! method_exists( 'Sabriel_Orari', 'giorno_per_il_modello' ) || null === Sabriel_Orari::giorno_per_il_modello( 1 ) ) {
			return '';
		}
		if ( ! self::chiede_della_pausa( self::parole_di( $testo ) ) ) {
			return '';
		}
		$nomi   = [ 1 => 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun' ];
		$gruppi = [];
		$con    = false;
		$di_fila = false;
		$parte  = false;
		for ( $dow = 1; $dow <= 7; $dow++ ) {
			$g     = Sabriel_Orari::giorno_per_il_modello( $dow );
			$fasce = is_array( $g ) ? (array) ( $g['fasce'] ?? [] ) : [];
			if ( ! $fasce ) {
				$cosa = 'chiusi tutto il giorno';
			} else {
				$buco = self::pausa( $fasce );
				if ( '' !== $buco ) {
					$cosa = 'aperti ' . implode( ' e ', $fasce ) . ', CON LA PAUSA' . $buco;
					$con  = true;
				} elseif ( self::copre_il_pranzo( $fasce ) ) {
					$cosa    = 'aperti ' . implode( ' e ', $fasce ) . ', DI FILA SENZA PAUSA (anche a pranzo siete aperti)';
					$di_fila = true;
				} else {
					$cosa  = 'aperti solo ' . implode( ' e ', $fasce ) . ' (non e una pausa: fuori da quell\'orario quel giorno siete chiusi)';
					$parte = true;
				}
			}
			$gruppi[ $cosa ][] = $nomi[ $dow ];
		}
		$pezzi = [];
		foreach ( $gruppi as $cosa => $giorni ) {
			$pezzi[] = implode( ', ', $giorni ) . ': ' . $cosa;
		}
		$risposte = [];
		if ( $con ) {
			$risposte[] = 'nei giorni CON LA PAUSA, a «chiudete a pranzo?» o «fate una pausa?» la risposta e SI (con l\'ora della pausa), e a «siete aperti a pranzo?» o «fate orario continuato?» la risposta e NO';
		}
		if ( $di_fila ) {
			$risposte[] = 'nei giorni DI FILA SENZA PAUSA, a «chiudete a pranzo?» o «fate una pausa?» la risposta e NO, e a «siete aperti a pranzo?» o «fate orario continuato?» la risposta e SI';
		}
		if ( $parte ) {
			$risposte[] = 'nei giorni aperti solo una parte della giornata, digli semplicemente l\'orario di quel giorno';
		}
		return "\nPAUSA_FRA_GLI_ORARI:⚠ Vale solo se il messaggio chiede della pausa, del pranzo o dell'orario continuato: se parla d'altro, ignora questa riga. Il sistema ha gia guardato gli orari per te: "
			. implode( '; ', $pezzi ) . '. Quindi ' . implode( '; ', $risposte ) . '. Se chiede di un giorno solo, rispondi per quel giorno. Non dirlo al contrario e non inventare una pausa che qui non c\'e. Al cliente i giorni si scrivono nella lingua della conversazione, come dice LINGUA_DELLE_DATE.' . "\n";
	}

	/* Se le fasce di un giorno senza pausa coprono il pranzo: aperti prima delle 12:00 e ancora dopo le 14:00. */
	private static function copre_il_pranzo( array $fasce ) {
		$primo  = null;
		$ultimo = null;
		foreach ( $fasce as $f ) {
			list( $da, $a )        = array_pad( explode( '-', (string) $f, 2 ), 2, '' );
			list( $apre, $chiude ) = Sabriel_Orari::fascia_minuti( $da, $a );
			$primo  = ( null === $primo || $apre < $primo ) ? $apre : $primo;
			$ultimo = ( null === $ultimo || $chiude > $ultimo ) ? $chiude : $ultimo;
		}
		return null !== $primo && $primo <= 12 * 60 && $ultimo >= 14 * 60;
	}

	/**
	 * ⚠ IL PERIODO LUNGO (seconda revisione del 25 ottobre 2026): «dal 1 dicembre al 6 gennaio», «da oggi a fra due
	 * settimane». Fino a sette giorni i giorni in mezzo ci sono tutti, ognuno col suo stato (giorni_nel_testo()); oltre,
	 * accanto ci sono solo il primo e l'ultimo, e questa frase dice al bot che i giorni in mezzo li deve guardare in
	 * ORARI_APERTURA, cosi' «non contraddirla» non gli fa dimenticare un giorno chiuso nel mezzo. '' se non c'e' un
	 * periodo lungo o se gli orari non sono impostati (allora la riga resta com'era).
	 *
	 * @param string            $testo   Il messaggio del cliente.
	 * @param DateTimeImmutable $oggi    Adesso, nel fuso del sito.
	 * @param array[]           $scritte Le date scritte gia' trovate da trova() sullo stesso messaggio.
	 * @return string
	 */
	public static function nota_periodo( $testo, DateTimeImmutable $oggi, array $scritte ) {
		if ( ! class_exists( 'Sabriel_Orari' ) || ! method_exists( 'Sabriel_Orari', 'giorno_per_il_modello' ) || null === Sabriel_Orari::giorno_per_il_modello( 1 ) ) {
			return '';
		}
		$g = self::troppo_lungo( $testo ) ? [ 'periodo' => [] ] : self::giorni_chiesti( $testo, $oggi, $scritte );
		if ( ! $g['periodo'] ) {
			return '';
		}
		return ' ⚠ Il cliente chiede di tutto il periodo dal ' . $g['periodo'][0]->format( 'Y-m-d' ) . ' al ' . $g['periodo'][1]->format( 'Y-m-d' )
			. ': qui ci sono solo il primo e l\'ultimo giorno, per i giorni in mezzo guarda in ORARI_APERTURA gli orari di ogni giorno della settimana.';
	}

	private static function per_esteso( DateTimeImmutable $d ) {
		$giorni = [ 1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' ];
		$mesi   = [ 1 => 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December' ];
		return $giorni[ (int) $d->format( 'N' ) ] . ' ' . $d->format( 'd' ) . ' ' . $mesi[ (int) $d->format( 'n' ) ] . ' ' . $d->format( 'Y' );
	}

	/*
	 * Minuscole, senza accenti, apostrofi come spazi («l'8 dicembre» = «l 8 dicembre»); restano
	 * lettere, cifre e i segni che servono alle date («/», «.», «-», «,», «°»...) e alle unita'.
	 */
	private static function pulisci( $testo ) {
		$t = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $testo, 'UTF-8' ) : strtolower( (string) $testo ); /* (audit CH4) riserva senza mbstring */
		$t = strtr(
			$t,
			[
				'à' => 'a', 'è' => 'e', 'é' => 'e', 'ì' => 'i', 'ò' => 'o', 'ù' => 'u', 'ü' => 'u', 'ö' => 'o', 'ä' => 'a',
				'ß' => 'ss', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ç' => 'c', 'ê' => 'e', 'â' => 'a', 'î' => 'i', 'ô' => 'o',
				'û' => 'u', 'ã' => 'a', 'õ' => 'o', 'ñ' => 'n', 'á' => 'a', 'ë' => 'e', 'ï' => 'i', 'ÿ' => 'y',
				'œ' => 'oe', 'æ' => 'ae', 'ё' => 'е',
			]
		);
		$t = preg_replace( '/[\'’`´]/u', ' ', $t );
		$t = preg_replace( '/[^\p{L}\p{N}\/\.\-:,!?°€$£%]+/u', ' ', (string) $t );
		return trim( (string) preg_replace( '/\s+/u', ' ', (string) $t ), ' ' );
	}

	/*
	 * Le parole e i segni del testo pulito, con la loro posizione. Un numero si porta dietro
	 * il suo segno d'ordine («5th», «1er», «1°», «1º», «29.»).
	 */
	private static function pezzi( $t ) {
		preg_match_all( '/\d+(?:st|nd|rd|th|er|re|eme|e|°|º|ª)?\.?|\p{L}+|[,!?\/\-:€$£%]/u', $t, $m, PREG_OFFSET_CAPTURE );
		$out = [];
		foreach ( $m[0] as $x ) {
			$out[] = [ 'w' => $x[0], 'pos' => $x[1], 'fine' => $x[1] + strlen( $x[0] ) ];
		}
		return $out;
	}

	/*
	 * Un giorno del mese scritto come pezzo: [ giorno, ha_il_segno_d_ordine ] oppure null.
	 * «29», «29.», «5th», «1er», «1°», «1º», «primo».
	 */
	private static function giorno( $w ) {
		if ( in_array( $w, self::PRIMO, true ) ) {
			return [ 1, true ];
		}
		if ( ! preg_match( '/^(\d{1,2})(st|nd|rd|th|er|re|eme|e|°|º|ª)?(\.)?$/u', $w, $m ) ) {
			return null;
		}
		$g = (int) $m[1];
		if ( $g < 1 || $g > 31 ) {
			return null;
		}
		return [ $g, ( isset( $m[2] ) && '' !== $m[2] ) || ( isset( $m[3] ) && '' !== $m[3] ) ];
	}

	/*
	 * «2026» dopo il mese (anche «, 2026», «de 2026», «2026 года»): l'anno, oppure null.
	 * (DS9) Anche gli anni del Novecento: «nata il 12 maggio 1985» ha il suo anno, la data risulta passata e non si
	 * legge. Prima «1985» non era un anno e «12 maggio» diventava il prossimo 12 maggio.
	 */
	private static function anno_dopo( array $p, $i ) {
		$j = $i + 1;
		if ( isset( $p[ $j ] ) && ',' === $p[ $j ]['w'] ) {
			$j++;
		}
		if ( isset( $p[ $j ] ) && in_array( $p[ $j ]['w'], [ 'de', 'del', 'of' ], true ) ) {
			$j++;
		}
		if ( isset( $p[ $j ] ) && preg_match( '/^((?:19|20)\d\d)\.?$/', $p[ $j ]['w'], $m ) ) {
			return [ (int) $m[1], $j ];
		}
		return null;
	}

	/* (DS8) Il giorno col mese che comincia al pezzo $inizio viene subito dopo una parola da indirizzo? Vedi VIE. */
	private static function dopo_una_via( array $p, $inizio ) {
		$k = $inizio - 1;
		if ( $k < 0 ) {
			return false;
		}
		if ( in_array( $p[ $k ]['w'], self::VIE, true ) || in_array( $p[ $k ]['w'], self::VIE_SOLO_ATTACCATE, true ) ) {
			return true;
		}
		return $k >= 1 && in_array( $p[ $k ]['w'], self::DOPO_UNA_VIA, true ) && in_array( $p[ $k - 1 ]['w'], self::VIE, true );
	}

	/*
	 * Subito dopo la posizione $i c'e' un orario? «alle 10», «at 3», «a las 10», oppure «10:30»
	 * scritto subito. Un numero da solo no: «May 5, 10 people» non ha nessun orario.
	 */
	private static function orario_dopo( array $p, $i ) {
		$j = $i + 1;
		if ( isset( $p[ $j ] ) && ',' === $p[ $j ]['w'] ) {
			$j++;
		}
		$parole = 0;
		while ( $parole < 2 && isset( $p[ $j ] ) && in_array( $p[ $j ]['w'], self::PRIMA_DI_UN_ORARIO, true ) ) {
			$j++;
			$parole++;
		}
		if ( ! isset( $p[ $j ] ) || ! preg_match( '/^\d{1,2}\.?$/', $p[ $j ]['w'] ) ) {
			return false;
		}
		return $parole > 0 || ( isset( $p[ $j + 1 ] ) && ':' === $p[ $j + 1 ]['w'] );
	}

	/*
	 * ⚠ PIU' GIORNI CON UN MESE SOLO (prove del 25 ottobre 2026): «il 29 o il 30 ottobre», «dal 24 al 26 dicembre», «24, 25
	 * e 26 dicembre», «am 24. und 25. Dezember», «du 24 au 26 decembre», «с 24 по 26 декабря», «tanggal 24 dan 25
	 * Desember», «venerdi 30 o sabato 31 ottobre», «December 24 or 25», «il 29 ottobre o il 30?». Prima si leggeva solo il
	 * giorno col mese accanto e l'altro restava al bot, che doveva contarlo da solo (e' il conto che sbagliava). Un numero
	 * senza mese vale solo:
	 * - legato da al massimo tre parole di GIORNI_LEGATI, GIORNI_PERIODO e DAVANTI_AL_NUMERO (o un giorno della settimana),
	 *   con almeno una parola vera (non la sola virgola) fra il giorno col mese e il numero accanto: «10 o 11, il 29 ottobre»,
	 *   «il 29 ottobre, 10 o 11?» restano come prima;
	 * - un periodo («al», «bis», «to») solo accanto al giorno col mese: «de 9 a 13 y el 2 de diciembre» e' un orario;
	 * - all'indietro, la catena comincia dopo una parola che fa del numero un giorno (INIZIO_ELENCO; in un periodo accanto
	 *   alla data anche INIZIO_PERIODO: «dal», «vom», «van», «с», «de»), un giorno della settimana, una parola da orari o
	 *   appuntamenti o di INIZIO_SENZA_ARTICOLI (solo senza articoli nel legame: «aperti 24 e 25 dicembre» si', «prenoto 2
	 *   e il 3 dicembre», «il mio ordine del 15 e il 30 dicembre» no), un segno che non sta fra due numeri o a inizio
	 *   messaggio. Mai dopo una parola che va bene anche
	 *   davanti a un'ora (terza revisione del 25 ottobre 2026: «ab 10 oder am 30. Dezember», «verso le 10 o il 30
	 *   dicembre», «von 9 bis 13 und am 2. Dezember» davano il 10 dicembre, il 10, il 13 novembre): «siamo in 4 e il 30
	 *   dicembre» resta com'era. In un periodo un numero piu' grande del giorno col mese e' del mese prima («dal 28 al 2
	 *   gennaio»); in un elenco solo a cavallo del mese («il 31 e il 1 novembre», «il 30 e il 1 dicembre»), se no non si
	 *   legge («il 26 o il 25 dicembre» non e' il 26 novembre). Col mese in francese anche «le» lega i giorni («le 24 et
	 *   le 25 decembre»: MESI_FRANCESI), in italiano no («verso le 10 o il 30 dicembre»);
	 * - in avanti, solo un numero piu' grande, e dopo l'ultimo c'e' la fine, un segno o un orario: «il 29 ottobre, 3 o 4
	 *   persone», «il 29 ottobre o il 30 novembre» (che si legge da solo), «December 24 until 2» restano com'erano; un
	 *   periodo in avanti con una parola che va bene anche per le ore («until», «bis», «fino», «hasta», «tot», GIORNI_PERIODO
	 *   _DEBOLI) solo con l'articolo o il segno d'ordine: «December 24 until the 26th», non «October 2 until 10».
	 * Le date restano al massimo tre (trova()).
	 */
	const GIORNI_LEGATI          = [ ',', 'e', 'ed', 'o', 'oppure', 'and', 'or', 'und', 'oder', 'y', 'et', 'ou', 'en', 'of', 'и', 'или', 'dan', 'atau' ];
	const GIORNI_PERIODO         = [ 'al', 'a', 'fino', 'to', 'through', 'thru', 'till', 'until', 'bis', 'au', 'jusqu', 'hasta', 'ate', 'ao', 'tot', 'по', 'до', 'sampai', 'hingga', '-' ];
	const GIORNI_PERIODO_DEBOLI  = [ 'a', 'fino', 'till', 'until', 'bis', 'jusqu', 'hasta', 'ate', 'tot', 'до', 'sampai', 'hingga' ];
	const DAVANTI_AL_NUMERO      = [ 'il', 'l', 'el', 'the', 'den', 'dem', 'der', 'zum', 'am', 'dia', 'dias', 'tanggal', 'op', 'les', 'los', 'os', 'met', 'dengan' ];
	const INIZIO_ELENCO          = [ 'il', 'l', 'el', 'the', 'den', 'dem', 'der', 'am', 'dia', 'dias', 'tanggal', 'tgl', 'op', 'on', 'giorno', 'between', 'entre', 'tra', 'fra', 'zwischen', 'tussen', 'между', 'antara' ];
	/*
	 * Queste invece solo senza articoli nel legame, come le parole da orari: «gli orari del 24 e 25 dicembre», «les 24
	 * et 25 decembre» si'; «il mio ordine del 15 e il 30 dicembre», «je prends les 2 et le 30 decembre», «me llevo los 2 y
	 * el 30 de diciembre» no (sono un'altra data o un numero di pezzi). Mai «на»: in russo e' anche «на 10» (per le 10),
	 * «столик на 4» (un tavolo per 4).
	 */
	const INIZIO_SENZA_ARTICOLI  = [ 'del', 'les', 'los', 'os', 'giorni', 'days', 'jours', 'tage', 'dagen', 'em', 'pada', 'zum' ];
	/* I mesi solo francesi: con loro «le» e' l'articolo del giorno («le 24 et le 25 decembre»; in italiano «le 10» e' un'ora) */
	const MESI_FRANCESI          = [ 'janvier', 'fevrier', 'mars', 'avril', 'mai', 'juin', 'juillet', 'aout', 'septembre', 'octobre', 'decembre' ];
	const INIZIO_PERIODO         = [ 'de', 'dal', 'del', 'du', 'vom', 'von', 'van', 'с', 'dari', 'from' ];

	/*
	 * I numeri senza mese legati al giorno $g0 col mese in posizione $k, andando indietro ($passo -1) o avanti ($passo 1):
	 * ogni voce [ 'i' => posizione, 'g' => giorno, 'periodo' => legato da una parola di GIORNI_PERIODO, 'articolo' => con una
	 * parola di DAVANTI_AL_NUMERO nel legame ]. Vedi sopra.
	 */
	private static function giorni_legati( array $p, $k, $passo, $g0, $francese = false ) {
		$out    = [];
		$quante = count( $p );
		$i      = $k + $passo;
		while ( count( $out ) < 2 ) {
			$j        = $i;
			$parola   = false;
			$legame   = false;
			$periodo  = false;
			$debole   = false;
			$articolo = false;
			$n        = 0;
			while ( $j >= 0 && $j < $quante && $n < 3 ) {
				$w = $p[ $j ]['w'];
				if ( in_array( $w, self::GIORNI_PERIODO, true ) ) {
					$periodo = true;
					$parola  = true;
					$legame  = true;
					$debole  = $debole || in_array( $w, self::GIORNI_PERIODO_DEBOLI, true );
				} elseif ( in_array( $w, self::GIORNI_LEGATI, true ) ) {
					$parola = $parola || ',' !== $w;
					$legame = true;
				} elseif ( in_array( $w, self::DAVANTI_AL_NUMERO, true ) || ( $francese && 'le' === $w ) ) {
					$articolo = true;
				} elseif ( ! self::comincia_come_un_giorno( $w ) ) {
					break;
				}
				$j += $passo;
				++$n;
			}
			/* la prima volta ci vuole una parola vera, non la sola virgola; un periodo solo accanto al giorno col mese */
			if ( $n < 1 || $j < 0 || $j >= $quante || ! $legame || ( ! $out && ! $parola ) || ( $out && $periodo ) ) {
				break;
			}
			$g = self::giorno( $p[ $j ]['w'] );
			if ( null === $g ) {
				break;
			}
			if ( $passo > 0 ) {
				/* in avanti solo un numero piu' grande; un periodo con «until», «bis», «fino» solo con l'articolo o il segno d'ordine */
				$prima = $out ? end( $out )['g'] : $g0;
				if ( $g[0] <= $prima || ( $periodo && $debole && ! $articolo && ! $g[1] ) ) {
					break;
				}
			}
			$out[] = [ 'i' => $j, 'g' => $g[0], 'periodo' => $periodo, 'articolo' => $articolo ];
			if ( $periodo ) {
				break;
			}
			$i = $j + $passo;
		}
		if ( $passo < 0 ) {
			/* la catena comincia dopo una parola che fa del numero un giorno, un giorno della settimana, una parola da orari, un
			   segno che non sta fra due numeri o a inizio messaggio; un numero piu' grande del giorno col mese solo in un periodo */
			while ( $out ) {
				$primo  = end( $out )['i'];
				$prima  = ( $primo > 0 ) ? $p[ $primo - 1 ]['w'] : '';
				$segno  = in_array( $prima, [ ',', '?', '!', '.' ], true ) && ( $primo < 2 || null === self::giorno( $p[ $primo - 2 ]['w'] ) );
				/* dopo una parola da orari o di INIZIO_SENZA_ARTICOLI solo senza articoli in mezzo: «aperti 24 e 25 dicembre» si',
				   «prenoto 2 e il 3 dicembre» no */
				$articoli = false;
				foreach ( $out as $x ) {
					$articoli = $articoli || $x['articolo'];
				}
				$inizio = '' === $prima || $segno || in_array( $prima, self::INIZIO_ELENCO, true ) || ( $francese && 'le' === $prima )
					|| self::comincia_come_un_giorno( $prima )
					|| ( ! $articoli && ( in_array( $prima, self::INIZIO_SENZA_ARTICOLI, true ) || self::parla_di_orari( $prima ) ) )
					|| ( 1 === count( $out ) && $out[0]['periodo'] && in_array( $prima, self::INIZIO_PERIODO, true ) );
				$ordine = true;
				foreach ( $out as $x ) {
					$ordine = $ordine && ( $x['periodo'] || $x['g'] < $g0 || self::a_cavallo_del_mese( $x['g'], $g0 ) );
				}
				if ( $inizio && $ordine ) {
					break;
				}
				array_pop( $out );
			}
		} else {
			/* dopo l'ultimo numero: la fine, un segno o un orario */
			while ( $out ) {
				$dopo = $p[ end( $out )['i'] + 1 ]['w'] ?? '';
				if ( '' === $dopo || in_array( $dopo, [ ',', '?', '!', '.' ], true ) || in_array( $dopo, self::PRIMA_DI_UN_ORARIO, true ) ) {
					break;
				}
				array_pop( $out );
			}
		}
		return $out;
	}

	/* «il 29 ottobre», «29th of May», «am 5. Mai», «29 октября», «October 29, 2026». */
	private static function date_col_mese( $t, DateTimeImmutable $oggi ) {
		$p   = self::pezzi( $t );
		$out = [];
		foreach ( $p as $i => $x ) {
			$w = $x['w'];
			if ( ! isset( self::MESI[ $w ] ) ) {
				continue;
			}
			$mese   = self::MESI[ $w ];
			$legame = false;
			$j      = $i - 1;
			if ( $j >= 0 && in_array( $p[ $j ]['w'], self::LEGAMI, true ) ) {
				$legame = true;
				$j--;
				if ( $j >= 0 && '-' === $p[ $j ]['w'] ) {
					$j--;
				}
			}
			$g       = ( $j >= 0 ) ? self::giorno( $p[ $j ]['w'] ) : null;
			$inizio  = $j;
			$fine    = $i;
			$col_mese_prima = false;
			if ( null === $g ) {
				/* «October 29», «May 5th»: il mese prima del giorno, solo con i mesi inglesi. */
				if ( $legame || ! in_array( $w, self::MESI_INGLESI, true ) || ! isset( $p[ $i + 1 ] ) ) {
					continue;
				}
				/* Il punto qui chiude la frase («on October 29.»), non e' un numero d'ordine. */
				$g = self::giorno( rtrim( $p[ $i + 1 ]['w'], '.' ) );
				if ( null === $g ) {
					continue;
				}
				$inizio         = $i;
				$fine           = $i + 1;
				$col_mese_prima = true;
			}
			/* (DS8) «via 25 Aprile», «rue du 8 Mai», «Rua 25 de Março»: e' il nome di una via, non una data */
			if ( self::dopo_una_via( $p, $inizio ) ) {
				continue;
			}
			$anno = self::anno_dopo( $p, $fine );
			if ( $anno ) {
				$fine = $anno[1];
			}
			if ( in_array( $w, self::MESI_DUBBI, true ) || in_array( $w, self::MESI_NOMI, true ) ) {
				$davanti = ( $inizio > 0 ) && in_array( $p[ $inizio - 1 ]['w'], self::DAVANTI, true );
				$segno   = $g[1] || $legame || $davanti || null !== $anno;
				$orario  = self::orario_dopo( $p, $fine );
				$nome    = in_array( $w, self::MESI_NOMI, true );
				if ( ! $segno && ! ( $orario && ( ! $nome || $col_mese_prima ) ) ) {
					continue;
				}
			}
			$data = self::data_valida( $g[0], $mese, $anno ? $anno[0] : null, $oggi );
			if ( null === $data ) {
				continue;
			}
			$out[] = [
				'data'  => $data,
				'frase' => rtrim( substr( $t, $p[ $inizio ]['pos'], $p[ $fine ]['fine'] - $p[ $inizio ]['pos'] ), '.' ),
				'pos'   => $p[ $inizio ]['pos'],
				'fine'  => $p[ $fine ]['fine'],
			];
			/* gli altri giorni dello stesso mese: «il 29 o il 30 ottobre», «December 24 or 25» (vedi giorni_legati()) */
			$francese = in_array( $w, self::MESI_FRANCESI, true );
			$prima    = $col_mese_prima ? [] : self::giorni_legati( $p, $inizio, -1, $g[0], $francese );
			foreach ( array_merge( $prima, self::giorni_legati( $p, $fine, 1, $g[0], $francese ) ) as $x ) {
				$m2 = $mese;
				$a2 = $anno ? $anno[0] : null;
				if ( $x['i'] < $inizio && $x['g'] > $g[0] && ( $x['periodo'] || self::a_cavallo_del_mese( $x['g'], $g[0] ) ) ) {
					$m2 = ( 1 === $mese ) ? 12 : $mese - 1;
					$a2 = ( null !== $a2 && 1 === $mese ) ? $a2 - 1 : $a2;
				}
				$d2 = self::data_valida( $x['g'], $m2, $a2, $oggi );
				if ( $d2 ) {
					$out[] = [
						'data'  => $d2,
						'frase' => rtrim( $p[ $x['i'] ]['w'], '.' ),
						'pos'   => $p[ $x['i'] ]['pos'],
						'fine'  => $p[ $x['i'] ]['fine'],
					];
				}
			}
		}
		return $out;
	}

	/* «il 29/10», «29/10/2026», «29.10.2026», «am 29.10.», «2026-10-29». */
	private static function date_coi_numeri( $t, DateTimeImmutable $oggi, $inglese ) {
		$out = [];
		/* L'anno davanti: «2026-10-29», «2026/10/29». */
		if ( preg_match_all( '/(?<![\d\/\.\-\p{L}])(20\d\d)([\/\.\-])(\d{1,2})\2(\d{1,2})(?![\d\/\-\p{L}]|\.\d)/u', $t, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			foreach ( $m as $x ) {
				$data = self::data_valida( (int) $x[4][0], (int) $x[3][0], (int) $x[1][0], $oggi );
				if ( $data && ! self::unita_dopo( $t, $x[0][1] + strlen( $x[0][0] ) ) ) {
					$out[] = self::voce( $data, $x[0][0], $x[0][1] );
				}
			}
		}
		/* L'anno dopo: «29/10/2026», «29.10.2026», «29-10-2026»; a due cifre solo con la barra («29/10/26»). */
		if ( preg_match_all( '/(?<![\d\/\.\-\p{L}])(\d{1,2})([\/\.\-])(\d{1,2})\2(\d{4}|\d{2})(?![\d\/\-\p{L}]|\.\d)/u', $t, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			foreach ( $m as $x ) {
				$anno = $x[4][0];
				if ( 2 === strlen( $anno ) ) {
					if ( '/' !== $x[2][0] ) {
						continue;
					}
					$anno = '20' . $anno;
				}
				$gm = self::giorno_e_mese( (int) $x[1][0], (int) $x[3][0], $inglese, '.' === $x[2][0] );
				if ( null === $gm || self::unita_dopo( $t, $x[0][1] + strlen( $x[0][0] ) ) ) {
					continue;
				}
				$data = self::data_valida( $gm[0], $gm[1], (int) $anno, $oggi );
				if ( $data ) {
					$out[] = self::voce( $data, $x[0][0], $x[0][1] );
				}
			}
		}
		/* Senza anno: «il 29/10», «am 29.10.». Solo con le cautele scritte in cima alla classe. */
		if ( preg_match_all( '/(?<![\d\/\.\-\p{L}])(\d{1,2})([\/\.])(\d{1,2})(\.)?(?![\d\/\-\p{L}]|\.\d)/u', $t, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			$parla_di_orari = null;
			foreach ( $m as $x ) {
				$a       = (int) $x[1][0];
				$b       = (int) $x[3][0];
				$davanti = self::parola_prima( $t, $x[0][1] );
				/* (DS4) «sabato 21/11», «Samstag, 21.11.», «venerdi prossimo 20/11»: subito dopo il nome di un giorno della
				   settimana e' una data, come dopo «il» o «am», e non serve che il messaggio parli di orari. Prima non si
				   leggeva e restava il sabato piu' vicino. Se giorno e data non tornano lo dice la chat (nota_giorno_diverso()). */
				$nome_giorno = self::giorno_prima_della_data( $t, $x[0][1] );
				if ( '' === $nome_giorno && ! in_array( $davanti, self::DAVANTI, true ) ) {
					continue;
				}
				/* Col punto: solo dopo DAVANTI_PUNTO, o dopo un giorno scritto in una lingua dove la data si scrive col punto
				   (tedesco, olandese, russo, indonesiano: «sabato 9.10» in italiano puo' essere un orario), e mai con «Uhr»,
				   «uur», «h» dopo (vedi in cima). */
				$col_punto = ( '.' === $x[2][0] );
				$punto_ok  = in_array( $davanti, self::DAVANTI_PUNTO, true )
					|| ( '' !== $nome_giorno && preg_match( '/^(?:montag|dienstag|mittwoch|donnerstag|freitag|samstag|sonntag|sonnabend|maandag|dinsdag|woensdag|donderdag|vrijdag|zaterdag|zondag|senin|selasa|rabu|kamis|jumat|sabtu|minggu|\p{Cyrillic})/u', $nome_giorno ) );
				if ( $col_punto && ( ! $punto_ok || self::ora_dopo( $t, $x[0][1] + strlen( $x[0][0] ) ) ) ) {
					continue;
				}
				/* «1/2», «3/4», «5/8»: frazioni prima che date. */
				if ( '/' === $x[2][0] && $a < $b && in_array( $b, [ 2, 4, 8 ], true ) ) {
					continue;
				}
				if ( self::unita_dopo( $t, $x[0][1] + strlen( $x[0][0] ) ) ) {
					continue;
				}
				if ( '' === $nome_giorno ) {
					if ( null === $parla_di_orari ) {
						$parla_di_orari = self::parla_di_orari( $t );
					}
					if ( ! $parla_di_orari ) {
						continue;
					}
				}
				$gm = self::giorno_e_mese( $a, $b, $inglese, $col_punto );
				if ( null === $gm ) {
					continue;
				}
				$data = self::data_valida( $gm[0], $gm[1], null, $oggi );
				if ( $data ) {
					$out[] = self::voce( $data, $x[0][0], $x[0][1] );
				}
			}
		}
		return $out;
	}

	/*
	 * (DS4) Subito prima della posizione $pos del testo pulito c'e' il nome di un giorno della settimana, con le cautele di
	 * e_un_giorno() e saltando al massimo due parole di FRA_GIORNO_E_DATA («venerdi prossimo 20/11», «sexta-feira 20/11»)?
	 * La parola scritta, oppure ''. Si guardano solo gli ultimi 80 byte: costa poco anche con tante date nel messaggio.
	 */
	private static function giorno_prima_della_data( $t, $pos ) {
		$da = max( 0, $pos - 80 );
		while ( $da < $pos && 0x80 === ( ord( $t[ $da ] ) & 0xC0 ) ) {
			++$da;
		}
		$w = self::parole_di( substr( $t, $da, $pos - $da ) );
		$k = count( $w ) - 1;
		$n = 0;
		while ( $k >= 0 && $n < 2 && in_array( $w[ $k ], self::FRA_GIORNO_E_DATA, true ) ) {
			--$k;
			++$n;
		}
		return ( $k >= 0 && null !== self::settimana_in( $w, $k ) ) ? $w[ $k ] : '';
	}

	/* Una data coi numeri trovata alla posizione $pos del testo pulito («29.10.» si scrive «29.10»). */
	private static function voce( DateTimeImmutable $data, $scritta, $pos ) {
		return [
			'data'  => $data,
			'frase' => rtrim( $scritta, '.' ),
			'pos'   => $pos,
			'fine'  => $pos + strlen( $scritta ),
		];
	}

	/*
	 * «a/b» scritto coi numeri: [ giorno, mese ] oppure null.
	 * In Europa e' giorno/mese. «10/29» e' per forza mese/giorno (29 non e' un mese). In un
	 * messaggio inglese «10/12» puo' essere il 12 ottobre all'americana: nel dubbio null.
	 * ⚠ Col punto ($col_punto) mai mese.giorno: all'americana si scrive con la barra, e «10.30»
	 * o «11.15» col punto sono orari, non il 30 ottobre o il 15 novembre.
	 */
	private static function giorno_e_mese( $a, $b, $inglese, $col_punto = false ) {
		$gm = ( $a >= 1 && $a <= 31 && $b >= 1 && $b <= 12 );
		$mg = ( $a >= 1 && $a <= 12 && $b >= 1 && $b <= 31 );
		if ( $gm && $mg && $a !== $b && $inglese ) {
			return null;
		}
		if ( $gm ) {
			return [ $a, $b ];
		}
		if ( $mg && ! $col_punto ) {
			return [ $b, $a ];
		}
		return null;
	}

	/*
	 * Il messaggio sembra scritto in inglese? Due parole di queste bastano. Serve SOLO a non
	 * leggere «10/12» quando puo' essere il 12 ottobre all'americana: nel dubbio si salta la
	 * data e decide il modello, quindi sbagliare per eccesso non fa danni. Mancano apposta le
	 * parole che sono anche di un'altra lingua del plugin: «on» (francese), «me», «i», «do»
	 * (italiano).
	 */
	private static function sembra_inglese( $t ) {
		$spie = [ 'the', 'you', 'are', 'is', 'can', 'could', 'would', 'book', 'please', 'what', 'when', 'my', 'hi', 'hello', 'thanks', 'appointment', 'available', 'does', 'have', 'open' ];
		preg_match_all( '/\p{L}+/u', $t, $m );
		return count( array_intersect( array_unique( $m[0] ), $spie ) ) >= 2;
	}

	/* La parola subito prima della posizione $pos (senza segni), minuscola come nel testo pulito. */
	private static function parola_prima( $t, $pos ) {
		$prima = rtrim( substr( $t, 0, $pos ), ' ' );
		if ( ! preg_match( '/(\p{L}+)$/u', $prima, $m ) ) {
			return '';
		}
		return $m[1];
	}

	/* Nelle due parole dopo la posizione $pos c'e' un'unita' di misura, una taglia, un prezzo? */
	private static function unita_dopo( $t, $pos ) {
		preg_match_all( '/\p{L}+|[€$£%]/u', substr( $t, $pos ), $m );
		foreach ( array_slice( $m[0], 0, 2 ) as $w ) {
			if ( in_array( $w, self::UNITA, true ) ) {
				return true;
			}
		}
		return false;
	}

	/* La parola subito dopo la posizione $pos dice che il numero era un orario (ORE_DOPO)? */
	private static function ora_dopo( $t, $pos ) {
		return (bool) preg_match( '/^\s*(\p{L}+)/u', substr( $t, $pos ), $m ) && in_array( $m[1], self::ORE_DOPO, true );
	}

	/* Il messaggio parla di orari o appuntamenti? Una delle PAROLE_APPUNTAMENTO o un orario. */
	private static function parla_di_orari( $t ) {
		if ( preg_match( '/\b\d{1,2}:\d{2}\b|\b\d{1,2}\s?(?:am|pm|h|uhr|uur)\b/u', $t ) ) {
			return true;
		}
		$parole = preg_split( '/[^\p{L}\p{N}]+/u', $t, -1, PREG_SPLIT_NO_EMPTY );
		$parole = is_array( $parole ) ? $parole : [];
		foreach ( $parole as $i => $w ) {
			if ( in_array( $w, self::PRIMA_DI_UN_ORARIO_SICURE, true ) && isset( $parole[ $i + 1 ] ) && preg_match( '/^\d{1,2}$/', $parole[ $i + 1 ] ) ) {
				return true;
			}
			foreach ( self::PAROLE_APPUNTAMENTO as $k ) {
				if ( $w === $k || ( mb_strlen( $k ) >= 4 && 0 === strpos( $w, $k ) ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/*
	 * La data vera, nello stesso fuso di $oggi, oppure null.
	 * Con l'anno scritto: valida, da oggi in poi, al massimo fra 5 anni.
	 * Senza anno: il prossimo giorno con quel numero e quel mese da oggi in poi, ma solo se e'
	 * entro GIORNI_AVANTI_SENZA_ANNO (vedi sopra): «il 20 ottobre» scritto il 24 ottobre non diventa
	 * il 20 ottobre dell'anno dopo. Una data che non esiste («31 novembre») resta al modello.
	 */
	private static function data_valida( $g, $m, $a, DateTimeImmutable $oggi ) {
		$oggi_ymd = $oggi->format( 'Y-m-d' );
		$anno     = (int) $oggi->format( 'Y' );
		if ( null !== $a ) {
			if ( ! checkdate( $m, $g, $a ) || $a > $anno + 5 || sprintf( '%04d-%02d-%02d', $a, $m, $g ) < $oggi_ymd ) {
				return null;
			}
			return $oggi->setDate( $a, $m, $g );
		}
		foreach ( [ $anno, $anno + 1 ] as $y ) {
			if ( ! checkdate( $m, $g, $y ) || sprintf( '%04d-%02d-%02d', $y, $m, $g ) < $oggi_ymd ) {
				continue;
			}
			$d = $oggi->setDate( $y, $m, $g );
			if ( (int) $oggi->setTime( 0, 0 )->diff( $d->setTime( 0, 0 ) )->format( '%a' ) > self::GIORNI_AVANTI_SENZA_ANNO ) {
				return null;
			}
			return $d;
		}
		return null;
	}

	/*
	 * ⚠ I GIORNI CHIESTI SENZA UNA DATA SCRITTA: «oggi», «domani», «fra tre giorni», «giovedi», «stasera».
	 * Questa lettura c'era solo nella PRO (Sabriel_Module_Chat) ed e' stata spostata qui IDENTICA il 25
	 * ottobre 2026: cosi' la versione gratuita legge i giorni come la PRO e il codice e' uno solo. La PRO
	 * la chiama con le stesse funzioni di prima, che restano li' solo per passare la chiamata. Prova dello
	 * spostamento: le 1018 frasi di corpus-date del banco danno gli stessi risultati prima e dopo.
	 */

	/*
	 * ⚠ IL CONTO LO FA IL PHP, SULLA FRASE VERA DEL CLIENTE.
	 * Storia di come ci siamo arrivati, cosi nessuno la rifa da capo:
	 * il modello non sa contare e non sa nemmeno cercare bene dentro un elenco
	 * lungo. Misurato sul campo: con elenchi corti sbagliava i numeri che non
	 * c'erano; allungando gli elenchi (60 giorni, 24 mesi) ha iniziato a
	 * sbagliare anche quelli che c'erano, perche' con 24 mesi ogni riga N ha una
	 * gemella alla riga N+12 con lo STESSO giorno e mese e solo l'anno diverso
	 * (riga 6 = 5 marzo 2027, riga 18 = 5 marzo 2028), e con «fra sei mesi»
	 * pescava la gemella sbagliata 8 volte su 8.
	 * Quindi qui non gli si chiede piu' ne' di contare ne' di cercare: si legge
	 * la frase del cliente in PHP, si fa il conto in PHP, e gli si consegna UNA
	 * data sola gia' scritta. Gli elenchi restano come rete di sicurezza per
	 * quando questa lettura non riconosce nulla.
	 * NON e' l'idea gia' scartata del marcatore a riferimento: li' era il
	 * modello a scrivere «+3» e il PHP a risolverlo dopo, qui e' il PHP a
	 * risolvere prima, e il modello riceve solo una data finita.
	 */
	const CONTA_NUMERI = [
		'uno' => 1, 'un' => 1, 'una' => 1, 'due' => 2, 'tre' => 3, 'quattro' => 4, 'cinque' => 5,
		'sei' => 6, 'sette' => 7, 'otto' => 8, 'nove' => 9, 'dieci' => 10, 'undici' => 11,
		'dodici' => 12, 'quindici' => 15, 'venti' => 20, 'trenta' => 30,
		'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7,
		'eight' => 8, 'nine' => 9, 'ten' => 10, 'eleven' => 11, 'twelve' => 12, 'fifteen' => 15,
		'twenty' => 20, 'thirty' => 30,
		'ein' => 1, 'eine' => 1, 'einem' => 1, 'einer' => 1, 'zwei' => 2, 'drei' => 3, 'vier' => 4,
		'funf' => 5, 'sechs' => 6, 'sieben' => 7, 'acht' => 8, 'neun' => 9, 'zehn' => 10, 'elf' => 11,
		'zwolf' => 12, 'funfzehn' => 15, 'zwanzig' => 20, 'dreissig' => 30,
		'dos' => 2, 'tres' => 3, 'cuatro' => 4, 'cinco' => 5, 'seis' => 6, 'siete' => 7, 'ocho' => 8,
		'nueve' => 9, 'diez' => 10, 'once' => 11, 'doce' => 12, 'quince' => 15, 'veinte' => 20, 'treinta' => 30,
		'deux' => 2, 'trois' => 3, 'quatre' => 4, 'cinq' => 5, 'sept' => 7, 'huit' => 8, 'neuf' => 9,
		'dix' => 10, 'onze' => 11, 'douze' => 12, 'quinze' => 15, 'vingt' => 20, 'trente' => 30,
		'satu' => 1, 'dua' => 2, 'tiga' => 3, 'empat' => 4, 'lima' => 5, 'enam' => 6, 'tujuh' => 7,
		'delapan' => 8, 'sembilan' => 9, 'sepuluh' => 10,
		'een' => 1, 'twee' => 2, 'drie' => 3, 'vijf' => 5, 'zes' => 6, 'zeven' => 7, 'negen' => 9,
		'tien' => 10, 'twaalf' => 12, 'vijftien' => 15, 'twintig' => 20, 'dertig' => 30,
		'um' => 1, 'uma' => 1, 'dois' => 2, 'duas' => 2, 'oito' => 8, 'dez' => 10, 'doze' => 12,
		'quinze_pt' => 15, 'vinte' => 20, 'trinta' => 30,
		'tredici' => 13, 'quattordici' => 14, 'sedici' => 16, 'diciassette' => 17, 'diciotto' => 18,
		'diciannove' => 19, 'ventuno' => 21, 'ventidue' => 22, 'ventitre' => 23, 'ventiquattro' => 24,
		'venticinque' => 25, 'ventisei' => 26, 'ventisette' => 27, 'ventotto' => 28, 'ventinove' => 29,
		'trentuno' => 31,
		'thirteen' => 13, 'fourteen' => 14, 'sixteen' => 16, 'seventeen' => 17, 'eighteen' => 18,
		'nineteen' => 19,
		'dreizehn' => 13, 'vierzehn' => 14, 'sechzehn' => 16, 'siebzehn' => 17, 'achtzehn' => 18,
		'neunzehn' => 19, 'vierundzwanzig' => 24, 'funfundzwanzig' => 25,
		'trece' => 13, 'catorce' => 14, 'dieciseis' => 16, 'diecisiete' => 17, 'dieciocho' => 18,
		'diecinueve' => 19, 'veinticuatro' => 24, 'veinticinco' => 25, 'veintiocho' => 28,
		'treize' => 13, 'quatorze' => 14, 'seize' => 16, 'dixsept' => 17, 'dixhuit' => 18, 'dixneuf' => 19,
		'dertien' => 13, 'veertien' => 14, 'zestien' => 16, 'zeventien' => 17, 'achttien' => 18, 'negentien' => 19,
		'treze' => 13, 'catorze' => 14, 'dezoito' => 18,
		'odin' => 1, 'dva' => 2, 'tri' => 3, 'chetyre' => 4, 'pyat' => 5,
		'один' => 1, 'одного' => 1, 'одну' => 1, 'два' => 2, 'две' => 2, 'три' => 3, 'четыре' => 4,
		'пять' => 5, 'шесть' => 6, 'семь' => 7, 'восемь' => 8, 'девять' => 9, 'десять' => 10,
		'одиннадцать' => 11, 'двенадцать' => 12, 'пятнадцать' => 15, 'восемнадцать' => 18,
		'двадцать' => 20, 'тридцать' => 30,
		/* (DS6) mancavano: «in a week», «dans une semaine», «daqui a quatro dias», «daqui a sete dias», «sebelas hari lagi» */
		'a' => 1, 'une' => 1, 'quatro' => 4, 'sete' => 7, 'sebelas' => 11,
	];
	const CONTA_UNITA = [
		'giorni' => 'g', 'giorno' => 'g', 'day' => 'g', 'days' => 'g', 'tag' => 'g', 'tage' => 'g',
		'tagen' => 'g', 'dia' => 'g', 'dias' => 'g', 'jour' => 'g', 'jours' => 'g', 'hari' => 'g',
		'dag' => 'g', 'dagen' => 'g', 'den' => 'g', 'dnya' => 'g', 'dney' => 'g',
		'settimana' => 's', 'settimane' => 's', 'week' => 's', 'weeks' => 's', 'weken' => 's',
		'woche' => 's', 'wochen' => 's', 'semana' => 's', 'semanas' => 's', 'semaine' => 's',
		'semaines' => 's', 'minggu' => 's', 'nedeli' => 's', 'nedelyu' => 's',
		'mese' => 'm', 'mesi' => 'm', 'month' => 'm', 'months' => 'm', 'monat' => 'm', 'monate' => 'm',
		'monaten' => 'm', 'mes' => 'm', 'meses' => 'm', 'mois' => 'm', 'bulan' => 'm', 'maand' => 'm',
		'maanden' => 'm', 'mesyats' => 'm', 'mesyatsa' => 'm', 'mesyatsev' => 'm',
		'anno' => 'a', 'anni' => 'a', 'year' => 'a', 'years' => 'a', 'jahr' => 'a', 'jahre' => 'a',
		'jahren' => 'a', 'ano' => 'a', 'anos' => 'a', 'año' => 'a', 'años' => 'a', 'an' => 'a',
		'ans' => 'a', 'annee' => 'a', 'tahun' => 'a', 'jaar' => 'a', 'jaren' => 'a', 'god' => 'a',
		'goda' => 'a', 'let' => 'a',
		'день' => 'g', 'дня' => 'g', 'дней' => 'g', 'неделю' => 's', 'недели' => 's', 'недель' => 's',
		'неделя' => 's', 'месяц' => 'm', 'месяца' => 'm', 'месяцев' => 'm', 'год' => 'a', 'года' => 'a',
		'лет' => 'a',
	];

	public static function conteggi_nel_testo( $testo ) {
		if ( self::troppo_lungo( $testo ) ) {
			return [];
		}
		$t = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $testo, 'UTF-8' ) : strtolower( (string) $testo ); /* (audit CH4) riserva senza mbstring */
		$t = strtr( $t, [ 'à'=>'a','è'=>'e','é'=>'e','ì'=>'i','ò'=>'o','ù'=>'u','ü'=>'u','ö'=>'o','ä'=>'a','ß'=>'ss','í'=>'i','ó'=>'o','ú'=>'u','ç'=>'c','ê'=>'e','â'=>'a','î'=>'i','ô'=>'o','û'=>'u' ] );
		$t = (string) preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $t );
		/* Solo preposizioni che guardano AVANTI: «da tre mesi» (che guarda indietro) non deve entrare. */
		$avanti = 'fra|tra|entro|in|dentro de|dentro|en|dans|d ici|dalam|over|binnen|daqui a|nach|na|через|cherez|apres|after|within';
		$num    = implode( '|', array_map( 'preg_quote', array_keys( self::CONTA_NUMERI ) ) );
		$uni    = implode( '|', array_map( 'preg_quote', array_keys( self::CONTA_UNITA ) ) );
		/* (DS6) «fra 3 giorni da oggi», «in 3 days from now»: «da oggi» fa parte del conto, non e' un altro giorno. */
		$da_oggi = '(?:\s+(?:da|a partire da|from|ab|von|desde|a partir de|a partir d|vanaf|от|dari)\s+(?:oggi|adesso|ora|today|now|heute|jetzt|hoy|ahora|aujourd hui|maintenant|hoje|agora|vandaag|nu|сегодня|сейчас|hari ini|sekarang)\b)?';
		/* Il numero puo essere anche in due parole: «twenty five», «vingt cinq». */
		$rx     = '/\b(?:' . $avanti . ')\s+(?:circa\s+|about\s+|etwa\s+)?(\d{1,3}|(?:' . $num . ')(?:\s+(?:' . $num . '))?)\s+(' . $uni . ')\b' . $da_oggi . '/u';
		preg_match_all( $rx, $t, $m, PREG_SET_ORDER );
		/* Indonesiano: l'unita sta prima e la parola «lagi» chiude, «tiga hari lagi». */
		$rx_id = '/\b(\d{1,3}|' . $num . ')\s+(' . $uni . ')\s+lagi\b/u';
		if ( preg_match_all( $rx_id, $t, $m2, PREG_SET_ORDER ) ) {
			$m = array_merge( $m, $m2 );
		}
		/* (DS6) In inglese il conto si dice anche senza preposizione davanti: «a week from today», «3 days from now». */
		$rx_en = '/\b(\d{1,3}|(?:' . $num . ')(?:\s+(?:' . $num . '))?)\s+(' . $uni . ')\s+from\s+(?:now|today)\b/u';
		if ( preg_match_all( $rx_en, $t, $m3, PREG_SET_ORDER ) ) {
			$m = array_merge( $m, $m3 );
		}
		/* (DS6) In russo e in indonesiano «fra una settimana» si dice senza numero: «через неделю», «seminggu lagi». */
		$senza_numero = [ 'день' => 'день', 'неделю' => 'неделю', 'месяц' => 'месяц', 'год' => 'год', 'sehari' => 'hari', 'seminggu' => 'minggu', 'sebulan' => 'bulan', 'setahun' => 'tahun' ];
		if ( preg_match_all( '/\bчерез\s+(день|неделю|месяц|год)\b|\b(sehari|seminggu|sebulan|setahun)\s+lagi\b/u', $t, $m4, PREG_SET_ORDER ) ) {
			foreach ( $m4 as $x ) {
				$m[] = [ $x[0], '1', $senza_numero[ '' !== (string) $x[1] ? $x[1] : $x[2] ] ];
			}
		}
		if ( empty( $m ) ) {
			return [];
		}
		$out = [];
		foreach ( $m as $x ) {
			if ( ctype_digit( $x[1] ) ) {
				$n = (int) $x[1];
			} else {
				$pezzi = preg_split( '/\s+/', trim( $x[1], ' ' ) );
				if ( count( $pezzi ) === 2 ) {
					$a = self::CONTA_NUMERI[ $pezzi[0] ] ?? 0;
					$b = self::CONTA_NUMERI[ $pezzi[1] ] ?? 0;
					/* somma solo se e davvero «venti + cinque», non «tre tre» */
					$n = ( in_array( $a, [ 20, 30 ], true ) && $b >= 1 && $b <= 9 ) ? $a + $b : $a;
				} else {
					$n = self::CONTA_NUMERI[ $pezzi[0] ] ?? 0;
				}
			}
			if ( $n < 1 || $n > 400 ) {
				continue;
			}
			$chiave = $n . $x[2];
			if ( isset( $out[ $chiave ] ) ) {
				continue;
			}
			$u = self::CONTA_UNITA[ $x[2] ];
			/*
			 * (DS7) «fra otto giorni», «dans huit jours», «en ocho días», «in acht Tagen» vogliono dire fra una settimana, e «fra
			 * quindici giorni», «dans quinze jours», «en quince días» fra due settimane: non il giorno contato alla lettera.
			 * Escono come settimane: la data e' quella che il cliente intende e la chat, che per le settimane fa proporre e
			 * chiedere conferma, non prenota da sola un giorno dopo.
			 */
			if ( 8 === $n && in_array( $x[2], [ 'giorni', 'jours', 'dias', 'tagen', 'tage' ], true ) ) {
				$n = 1;
				$u = 's';
			} elseif ( 15 === $n && in_array( $x[2], [ 'giorni', 'jours', 'dias' ], true ) ) {
				$n = 2;
				$u = 's';
			}
			$out[ $chiave ] = [ 'n' => $n, 'u' => $u, 'frase' => trim( $x[0], ' ' ) ];
			if ( count( $out ) >= 3 ) {
				break;
			}
		}
		return array_values( $out );
	}


	/*
	 * Il conto vero e proprio, in un posto solo: lo usano sia la riga della data
	 * sia quella dell'orario, cosi' non possono mai dire due cose diverse.
	 */
	public static function applica_conteggio( array $c, DateTimeImmutable $oggi ) {
		if ( 'g' === $c['u'] ) {
			return $oggi->modify( '+' . $c['n'] . ' day' );
		}
		if ( 's' === $c['u'] ) {
			return $oggi->modify( '+' . ( $c['n'] * 7 ) . ' day' );
		}
		/* mesi e anni: aggancio al primo del mese e poi giorno ripiegato sull'ultimo
		   disponibile, se no dal 31 gennaio un mese dopo diventa il 3 marzo. */
		$passi = ( 'a' === $c['u'] ) ? $c['n'] * 12 : $c['n'];
		$g     = (int) $oggi->format( 'j' );
		$d     = $oggi->modify( 'first day of +' . $passi . ' month' );
		return $d->setDate( (int) $d->format( 'Y' ), (int) $d->format( 'n' ), min( $g, (int) $d->format( 't' ) ) );
	}

	/*
	 * oggi, domani e dopodomani nelle lingue del plugin, per capire di che giorno parla.
	 * ⚠ VALGONO SOLO A PAROLA INTERA (vedi giorno_nelle_parole()), mai come pezzi di
	 * parola. Misurato su 61 frasi vere nelle 9 lingue (audit di ottobre 2026): cercate
	 * come pezzi, 26 davano il giorno sbagliato. «soggiorno», «alloggio» e «appoggio»
	 * contengono «oggi», «inclusa» ed «esclusa» contengono «lusa» (dopodomani in
	 * indonesiano), «Goedemorgen» (buongiorno) conteneva «morgen», cioe' domani.
	 * Le parole olandesi «morgenochtend» e simili sono domani + parte del giorno in una
	 * parola sola: prima si trovavano come pezzo di «morgen», qui stanno per intero.
	 */
	const PAROLE_GIORNO = [
		'dopodomani' => 2, 'dopo domani' => 2, 'day after tomorrow' => 2, 'ubermorgen' => 2,
		'pasado manana' => 2, 'apres demain' => 2, 'depois de amanha' => 2, 'overmorgen' => 2,
		'послезавтра' => 2, 'lusa' => 2,
		'domani' => 1, 'tomorrow' => 1, 'morgen' => 1, 'manana' => 1, 'demain' => 1,
		'amanha' => 1, 'завтра' => 1, 'besok' => 1,
		'morgenochtend' => 1, 'morgenmiddag' => 1, 'morgenavond' => 1, 'morgenvroeg' => 1,
		'oggi' => 0, 'today' => 0, 'heute' => 0, 'hoy' => 0, 'aujourd hui' => 0, 'aujourdhui' => 0,
		'hoje' => 0, 'vandaag' => 0, 'сегодня' => 0, 'hari ini' => 0,
	];

	/*
	 * «morgen» (tedesco e olandese) e «mañana» (spagnolo) vogliono dire sia domani sia
	 * la MATTINA. Vogliono dire la mattina subito dopo una di queste parole: «Guten
	 * Morgen» e' il buongiorno, «heute Morgen» e' stamattina, «am Morgen», «goede
	 * morgen», «Freitag Morgen» (venerdi mattina); «por la mañana», «esta mañana»,
	 * «cada mañana». Misurato: «Guten Morgen, haben Sie heute um 15 Uhr...» e «hoy por
	 * la mañana» davano domani invece di oggi.
	 */
	const GIORNO_NON_DOPO = [
		'morgen' => [
			'guten', 'gute', 'schonen', 'schoenen', 'heute', 'gestern', 'vorgestern', 'am', 'jeden',
			'diesen', 'den', 'einen', 'ganzen', 'fruhen', 'fruehen', 'montag', 'dienstag', 'mittwoch',
			'donnerstag', 'freitag', 'samstag', 'sonntag', 'sonnabend', 'goede', 'goeie', 'de', 'deze',
			'elke', 'hele', 'maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag', 'zaterdag', 'zondag',
		],
		'manana' => [ 'la', 'las', 'esta', 'esa', 'una', 'cada', 'toda', 'aquella', 'misma', 'media' ],
	];

	/*
	 * La parte del giorno gia' attaccata al giorno: «stamattina», «stasera», «domattina»
	 * e le stesse nelle altre lingue. Prima non si trovavano mai. Contano SOLO se nel
	 * messaggio non c'e' nessuna delle parole di PAROLE_GIORNO e nessun giorno della
	 * settimana: «stamattina ho chiamato, avete posto domani?» chiede domani, come prima.
	 */
	const PARTI_DEL_GIORNO = [
		'domattina' => 1,
		'stamattina' => 0, 'stamani' => 0, 'stamane' => 0, 'stasera' => 0,
		'tonight' => 0, 'this morning' => 0, 'this afternoon' => 0, 'this evening' => 0,
		'esta manana' => 0, 'esta tarde' => 0, 'esta noche' => 0, 'esta manha' => 0, 'esta noite' => 0,
		'ce matin' => 0, 'cet apres midi' => 0, 'ce soir' => 0,
		'vanmorgen' => 0, 'vanochtend' => 0, 'vanmiddag' => 0, 'vanavond' => 0,
		'pagi ini' => 0, 'siang ini' => 0, 'sore ini' => 0, 'malam ini' => 0, 'nanti malam' => 0,
	];

	/*
	 * i nomi dei giorni della settimana nelle 9 lingue, per «prendimi un appuntamento martedi».
	 * Si cercano come INIZIO di parola, cosi' valgono anche «montags», «mondays», «sábados».
	 * In russo «в среду», «в пятницу», «в субботу» (il modo normale di dire «mercoledi»,
	 * «venerdi», «sabato») hanno una forma loro: prima non si trovavano mai. Lo stesso (prove del
	 * 25 ottobre 2026) «по субботам», «по воскресеньям», «до субботы», «в воскресение», il tedesco
	 * «Sonnabend» e l'italiano «i sabati», «le domeniche».
	 */
	const NOMI_SETTIMANA = [
		'lunedi'=>1,'martedi'=>2,'mercoledi'=>3,'giovedi'=>4,'venerdi'=>5,'sabato'=>6,'domenica'=>7,'sabati'=>6,'domeniche'=>7,
		'monday'=>1,'tuesday'=>2,'wednesday'=>3,'thursday'=>4,'friday'=>5,'saturday'=>6,'sunday'=>7,
		'montag'=>1,'dienstag'=>2,'mittwoch'=>3,'donnerstag'=>4,'freitag'=>5,'samstag'=>6,'sonntag'=>7,'sonnabend'=>6,
		'lunes'=>1,'martes'=>2,'miercoles'=>3,'jueves'=>4,'viernes'=>5,'sabado'=>6,'domingo'=>7,
		'lundi'=>1,'mardi'=>2,'mercredi'=>3,'jeudi'=>4,'vendredi'=>5,'samedi'=>6,'dimanche'=>7,
		'segunda'=>1,'terca'=>2,'quarta'=>3,'quinta'=>4,'sexta'=>5,
		'maandag'=>1,'dinsdag'=>2,'woensdag'=>3,'donderdag'=>4,'vrijdag'=>5,'zaterdag'=>6,'zondag'=>7,
		'понедельник'=>1,'вторник'=>2,'среда'=>3,'среду'=>3,'четверг'=>4,'пятница'=>5,'пятницу'=>5,
		'суббота'=>6,'субботу'=>6,'воскресенье'=>7,
		'средам'=>3,'пятницы'=>5,'пятницам'=>5,'субботы'=>6,'субботам'=>6,'воскресенья'=>7,'воскресение'=>7,
		'senin'=>1,'selasa'=>2,'rabu'=>3,'kamis'=>4,'jumat'=>5,'sabtu'=>6,'minggu'=>7,
	];

	/*
	 * «minggu» in indonesiano e' domenica ma anche settimana («minggu ini», «minggu depan», «2 minggu»): e' domenica solo
	 * dopo «hari» («hari Minggu») o dopo una di queste parole con un altro giorno della settimana poco prima («Sabtu atau
	 * Minggu?», «Senin sampai Minggu», «Senin sampai dengan Minggu»). Vedi e_un_giorno().
	 */
	const MINGGU_DOPO = [ 'atau', 'dan', 'sampai', 'hingga', 'dengan', 'ke' ];

	/*
	 * Parole che cominciano come un giorno della settimana ma non lo sono. Misurato:
	 * «Montage» (montaggio in tedesco, inglese e francese) dava lunedi; lo stesso
	 * capitava a «montaggio», «montagna», «montagem», «domenicano», «quintale», e (terza
	 * revisione del 25 ottobre 2026) a «Sabatino», «Sabatini», «Sabatier».
	 */
	const NON_GIORNI = [ 'montage', 'montagg', 'montagn', 'domenican', 'quintal', 'sabatin', 'sabatie' ];

	/*
	 * Le feste che hanno il nome di un giorno e non sono il primo giorno che capita: «Black Friday», «Cyber Monday»,
	 * «Good Friday», «Goede Vrijdag», «Venerdi Santo», «Viernes Santo», «Vendredi saint», «Sexta-feira Santa», «martedi
	 * grasso», «mardi gras», «mercoledi delle ceneri», «Страстная пятница». La parola prima del giorno...
	 */
	const FESTE_PRIMA = [ 'black', 'cyber', 'good', 'holy', 'maundy', 'ash', 'goede', 'witte', 'stille', 'страстная', 'страстную', 'чистый', 'чистую', 'великая', 'великую', 'великий' ];
	/* ...o dopo (anche dopo «feira», «delle», «de», «des»). */
	const FESTE_DOPO = [ 'santo', 'santa', 'saint', 'sainte', 'grasso', 'grassa', 'gras', 'gorda', 'ceneri', 'ceniza', 'cendres', 'cinzas', 'carnevale', 'carnaval' ];
	/*
	 * Fra il giorno della settimana e il numero, le parole che fanno del numero di sicuro il giorno del mese: «Saturday the
	 * 10th», «Samstag, den 10.», «Samstag, am 10.», «sabato il 10», «sabato l'11», «sabado, el 10», «sabado dia 10», «Sabtu
	 * tanggal 10». Lo stesso il numero con la desinenza («10th», «1er», «10e», «1º») o con «-го» («в субботу 10-го»).
	 * Non «le»: in italiano «sabato le 10» e' un'ora, in francese «samedi le 17» e' la data (vedi giorno_dal_nome()).
	 */
	const PRIMA_DEL_NUMERO_DEL_GIORNO = [ 'the', 'den', 'der', 'am', 'il', 'l', 'el', 'dia', 'tanggal' ];
	/* Dopo il numero, «fino a» un'altra ora: «Samstag 10 bis 14 Uhr», «Saturday 10 to 2», «zaterdag 10 tot 14» */
	const FINO_A_UN_ORARIO = [ 'bis', 'to', 'till', 'til', 'until', 'tot', 'до', 'hasta', 'ate', 'sampai', 'hingga' ];
	/* «prossimo» accanto al giorno: detto lo stesso giorno («martedi prossimo» di martedi) e' fra una settimana */
	const PROSSIMO = [ 'prossimo', 'prossima', 'next', 'nachsten', 'nachster', 'nachste', 'nachstes', 'kommenden', 'kommender', 'kommendes', 'proximo', 'proxima', 'prochain', 'prochaine', 'volgende', 'volgend', 'aanstaande', 'следующий', 'следующую', 'следующей', 'следующее', 'следующие', 'следующих', 'depan' ];
	/*
	 * Il fine settimana nelle 9 lingue: sabato e domenica insieme (fine_settimana()). 1 = c'e' gia' «prossimo» dentro.
	 * In russo solo con «в», «на», «эти», «следующие» davanti: «выходные» da solo sono anche i giorni di chiusura
	 * («Какие у вас выходные?»). Niente «finde» (in tedesco e' «trovo»).
	 */
	const FINE_SETTIMANA = [
		'weekend' => 0, 'weekends' => 0, 'week end' => 0, 'week ends' => 0, 'weekenden' => 0, 'fine settimana' => 0, 'finesettimana' => 0,
		'wochenende' => 0, 'wochenenden' => 0, 'fin de semana' => 0, 'fines de semana' => 0, 'fin de semaine' => 0,
		'fim de semana' => 0, 'fins de semana' => 0, 'final de semana' => 0, 'finais de semana' => 0,
		'в выходные' => 0, 'на выходных' => 0, 'эти выходные' => 0, 'этих выходных' => 0, 'следующие выходные' => 1, 'следующих выходных' => 1,
		'akhir pekan' => 0, 'akhir minggu' => 0,
	];
	/*
	 * Le parole che fanno di due giorni un periodo: «da lunedi a venerdi», «Monday to Friday», «von Montag bis Freitag»,
	 * «de lunes a viernes», «du lundi au vendredi», «de segunda a sexta», «van maandag tot en met vrijdag», «с понедельника
	 * по пятницу», «dari Senin sampai Jumat», «dal 29 ottobre al 2 novembre».
	 */
	const CONNETTORI_PERIODO = [ 'a', 'al', 'alla', 'fino a', 'fino al', 'fino alla', 'to', 'to the', 'through', 'thru', 'till', 'till the', 'until', 'until the', 'bis', 'bis zum',
		'bis einschliesslich', 'hasta', 'hasta el', 'au', 'jusqu au', 'jusqu a', 'ate', 'ate a', 'ao', 'tot', 'tot het', 'tot en met', 't m', 'по', 'до',
		'sampai', 'sampai dengan', 'hingga', 's d' ];
	/* «o», «e» nelle 9 lingue: una parte del giorno legata cosi' a un altro giorno conta anche lei («stasera o domani?») */
	const CONGIUNZIONI = [ 'o', 'oppure', 'e', 'ed', 'or', 'and', 'oder', 'und', 'ou', 'et', 'y', 'of', 'en', 'или', 'и', 'atau', 'dan' ];

	/*
	 * In tedesco la parte del giorno si scrive attaccata al giorno: «Montagnachmittag»,
	 * «Freitagabend», «Montagnacht». Cosi' e' sempre quel giorno, anche quando la parola
	 * comincia come una di NON_GIORNI («Montagnachmittag» comincia come «montagna»).
	 */
	const PARTI_ATTACCATE = [
		'morgen', 'morgens', 'vormittag', 'vormittags', 'mittag', 'mittags', 'nachmittag', 'nachmittags',
		'abend', 'abends', 'nacht', 'nachts',
	];

	/*
	 * «segunda», «quarta», «quinta», «sexta» sono i giorni in portoghese ma anche numeri
	 * d'ordine in italiano, spagnolo e portoghese: «la quinta taglia», «la quarta volta»,
	 * «de segunda mano», «a segunda vez». Misurato: davano tutti un giorno. Restano un
	 * giorno con «feira» dopo («quinta-feira») e in tutti gli altri casi, come prima,
	 * tranne dopo queste parole (articolo, preposizione o possessivo da numero d'ordine)...
	 */
	const ORDINALE_PRIMA = [
		'la', 'una', 'uma', 'della', 'alla', 'nella', 'dalla', 'sulla', 'in', 'di', 'de', 'em', 'en',
		'por', 'pela', 'mi', 'mia', 'tu', 'tua', 'su', 'sua', 'minha', 'nossa', 'nuestra',
	];
	/* ...e prima di queste, che vengono dopo un numero d'ordine e mai dopo un giorno. */
	const ORDINALE_DOPO = [
		'vez', 'volta', 'mano', 'mao', 'parte', 'via', 'opcao', 'opcion', 'opzione', 'taglia', 'talla',
		'edicao', 'edicion', 'edizione', 'classe', 'clase', 'elementare', 'serie', 'temporada',
		'stagione', 'fila', 'planta', 'marcia',
	];

	/*
	 * (DS1) Le cose che si contano: «sabato 5 persone», «da venerdi 4 notti», «lunedi 7 biglietti». Dopo una di queste (o dopo
	 * un'unita' di tempo di CONTA_UNITA) il numero scritto dopo il nome del giorno e' una quantita', non il giorno del mese:
	 * resta il giorno piu' vicino (giorno_dal_nome()). Come le scrive normalizza(). Mancano apposta «ore», «ora» e «jam»,
	 * che davanti a un numero introducono l'ora («sabato 21 ore 10»): li' si guarda se dopo c'e' un numero.
	 */
	const COSE_CONTATE = [
		'persona', 'persone', 'adulto', 'adulti', 'bambino', 'bambini', 'bimbi', 'ragazzi', 'ospiti', 'coperti', 'posti', 'posto', 'tavoli',
		'camere', 'camera', 'stanze', 'notte', 'notti', 'biglietti', 'biglietto', 'ingressi', 'minuti', 'pezzi', 'porzioni', 'pizze',
		'appuntamenti', 'incontri', 'consulenze', 'sedute', 'lezioni',
		'person', 'persons', 'people', 'pax', 'adult', 'adults', 'kid', 'kids', 'child', 'children', 'guest', 'guests', 'seat', 'seats',
		'table', 'tables', 'room', 'rooms', 'night', 'nights', 'ticket', 'tickets', 'minutes', 'pieces', 'slot', 'slots', 'visits',
		'visitors', 'meetings', 'appointments', 'sessions', 'lessons',
		'personen', 'erwachsene', 'kinder', 'kind', 'gaste', 'leute', 'platze', 'tische', 'tisch', 'zimmer', 'nachte', 'nacht', 'karten',
		'stunden', 'stunde', 'minuten', 'stuck', 'termine',
		'personne', 'personnes', 'adulte', 'adultes', 'enfant', 'enfants', 'invites', 'couverts', 'places', 'chambres', 'chambre',
		'nuits', 'nuit', 'billets', 'billet', 'seances',
		'personas', 'adultos', 'nino', 'ninos', 'comensales', 'invitados', 'plazas', 'mesas', 'habitaciones', 'habitacion', 'noches',
		'noche', 'entradas', 'boletos', 'minutos', 'piezas', 'citas', 'sesiones',
		'pessoa', 'pessoas', 'criancas', 'convidados', 'lugares', 'quartos', 'noites', 'noite', 'bilhetes', 'ingressos', 'pecas', 'vagas',
		'vaga', 'sessoes',
		'persoon', 'volwassenen', 'kinderen', 'gasten', 'plaatsen', 'tafels', 'kamers', 'kamer', 'nachten', 'kaartjes', 'uren', 'stuks',
		'afspraken',
		'человек', 'человека', 'персон', 'персоны', 'взрослых', 'взрослые', 'детей', 'ребенка', 'гостей', 'мест', 'места', 'номера',
		'номеров', 'ночей', 'ночь', 'билета', 'билетов', 'билет', 'минут', 'встречи',
		'orang', 'dewasa', 'anak', 'tamu', 'kursi', 'meja', 'kamar', 'tiket', 'menit', 'buah',
	];

	/* (DS10) Le parole dell'ora che mancavano in ORE_DOPO: «samedi 10 heures», «sábado 10 horas», «в субботу 10 утра». Poi ci
	   sono «o'clock», «a.m.» e «p.m.», che normalizza() scrive in due parole («o clock», «a m», «p m»): vedi giorno_dal_nome(). */
	const ORE_DETTE = [ 'heure', 'heures', 'hour', 'hours', 'hrs', 'hr', 'hora', 'horas', 'oclock', 'утра', 'вечера', 'ночи', 'дня' ];

	/*
	 * (DS1) Le parole dopo cui «sabato 21» e' di sicuro sabato 21: quelle che introducono un orario o uno scopo («sabato 21
	 * dalle 10», «sabato 21 per 4 persone») e le piu' comuni di una domanda («sabato 21 siete aperti?»). Con ogni altra
	 * parola dopo il numero il giorno non e' sicuro (puo' essere «sabato 5 pizze»): vedi giorno_dal_nome().
	 */
	const DOPO_IL_GIORNO = [
		'dalle', 'dalla', 'dall', 'verso', 'dopo', 'intorno', 'from', 'after', 'around', 'about', 'before', 'ab', 'gegen', 'nach', 'vor',
		'vers', 'des', 'apres', 'avant', 'desde', 'sobre', 'despues', 'antes', 'depois', 'vanaf', 'rond', 'с', 'после', 'около', 'к', 'до',
		'mulai', 'sekitar', 'setelah', 'sebelum',
		'per', 'for', 'fur', 'para', 'pour', 'voor', 'для', 'untuk',
		'siete', 'sei', 'avete', 'posso', 'possiamo', 'vorrei', 'volevo', 'va', 'c', 'ci', 'si', 'mi', 'vi', 'aperti', 'aperto', 'chiusi',
		'chiuso', 'grazie', 'ok', 'sarebbe', 'andrebbe', 'potrei', 'riesco', 'riuscite',
		'are', 'is', 'do', 'does', 'can', 'could', 'would', 'will', 'i', 'we', 'you', 'open', 'closed', 'please', 'thanks', 'thank', 'works',
		'sind', 'haben', 'ist', 'kann', 'konnen', 'konnte', 'geht', 'ginge', 'ich', 'wir', 'sie', 'geoffnet', 'offen', 'geschlossen',
		'bitte', 'danke', 'hatten', 'hatte', 'ware',
		'vous', 'est', 'etes', 'avez', 'je', 'nous', 'on', 'ouvert', 'ouverts', 'ferme', 'fermes', 'merci', 'svp', 'serait', 'ca',
		'estan', 'esta', 'hay', 'tienen', 'puedo', 'podemos', 'abren', 'abierto', 'abiertos', 'cerrado', 'cerrados', 'gracias', 'seria',
		'me', 'nos',
		'estao', 'tem', 'ha', 'abrem', 'aberto', 'abertos', 'fechado', 'fechados', 'obrigado', 'obrigada',
		'zijn', 'kan', 'kunnen', 'jullie', 'ik', 'geopend', 'gesloten', 'dicht', 'alstublieft', 'bedankt', 'graag',
		'вы', 'мы', 'я', 'можно', 'есть', 'открыты', 'закрыты', 'работаете', 'спасибо', 'пожалуйста',
		'apakah', 'ada', 'bisa', 'saya', 'kami', 'buka', 'tutup', 'tolong', 'terima',
	];

	/* Le parti del giorno dette con una parola sola, come le scrive normalizza(): fra due giorni non li staccano («sabato sera
	   o domenica a pranzo») e dopo «sabato 21» lasciano il 21 giorno del mese («sabato 21 sera»). */
	const PARTI_SEMPLICI = [
		'mattina', 'mattino', 'pomeriggio', 'sera', 'serata', 'notte', 'pranzo', 'cena', 'morning', 'afternoon', 'evening', 'night',
		'lunch', 'dinner', 'vormittag', 'vormittags', 'nachmittag', 'nachmittags', 'abend', 'abends', 'morgens', 'mittag', 'mittags',
		'matin', 'soir', 'midi', 'tarde', 'noche', 'manha', 'noite', 'ochtend', 'middag', 'avond', 'утром', 'днем', 'вечером',
		'pagi', 'siang', 'sore', 'malam',
	];

	/* (DS12) Il giorno detto al passato: «venerdi scorso», «lo scorso sabato», «last Friday», «letzten Freitag», «el viernes
	   pasado», «vendredi dernier», «na sexta passada», «vorige vrijdag», «в прошлую пятницу», «Jumat lalu». Non e' un giorno
	   chiesto. «passe» (francese) solo dopo il giorno: prima e' «je passe samedi», passo sabato. */
	const PASSATO = [
		'scorso', 'scorsa', 'scorsi', 'scorse', 'passato', 'passata', 'last', 'past', 'previous', 'letzten', 'letzter', 'letzte',
		'letztes', 'vergangenen', 'vergangene', 'vergangener', 'vorigen', 'voriger', 'pasado', 'pasada', 'anterior', 'dernier',
		'derniere', 'passe', 'passee', 'passado', 'passada', 'vorige', 'vorig', 'afgelopen', 'verleden', 'прошлый', 'прошлую',
		'прошлая', 'прошлое', 'прошлой', 'прошлого', 'прошлом', 'lalu', 'kemarin', 'kemaren',
	];

	/*
	 * (DS2) «la settimana prossima» nelle 9 lingue, come la scrive normalizza(). Attaccata al nome del giorno («venerdi della
	 * prossima settimana», «next week Friday», «Freitag nächste Woche», con in mezzo al massimo due parole di
	 * LEGA_ALLA_SETTIMANA) il giorno e' quello della settimana che comincia il lunedi dopo oggi. Se c'e' ma lontana dal
	 * giorno («la prossima settimana sono via, posso venire venerdi?») non si sa quale venerdi: null.
	 */
	const SETTIMANA_PROSSIMA = [
		'prossima settimana', 'settimana prossima', 'settimana entrante', 'settimana che viene', 'next week', 'nachste woche',
		'nachsten woche', 'nachster woche', 'kommende woche', 'kommenden woche', 'kommender woche', 'semana que viene',
		'proxima semana', 'semana proxima', 'semana entrante', 'semana siguiente', 'semaine prochaine', 'prochaine semaine',
		'semana que vem', 'volgende week', 'komende week', 'aankomende week', 'следующей неделе', 'следующую неделю',
		'следующей недели', 'будущей неделе', 'minggu depan', 'pekan depan',
	];
	const LEGA_ALLA_SETTIMANA = [ 'di', 'della', 'de', 'la', 'da', 'do', 'na', 'in', 'der', 'den', 'of', 'the', 'на', 'в', 'om', 'op', 'am', 'el', 'il', 'le', 'du', 'a', 'al', 'on', 'hari', 'feira' ];

	/*
	 * (DS6) Le code che spostano di una settimana o due il giorno scritto subito prima, e che il file non sa contare: «Friday
	 * week», «tomorrow week», «lundi en huit», «samedi en quinze», «oggi a otto», «de hoy en ocho». Con una di queste dopo,
	 * o con un conto davanti legato da una parola di DA_QUEL_GIORNO («a week from tomorrow», «two weeks from Monday», «a
	 * week on Friday», «una settimana da domani»), quel giorno non e' il giorno chiesto: vedi coda_di_spostamento().
	 */
	const CODE_DOPO      = [ 'week', 'en huit', 'en quinze', 'a otto', 'a quindici', 'en ocho', 'en quince' ];
	const DA_QUEL_GIORNO = [ 'from', 'da', 'dal', 'dall', 'a', 'partire', 'ab', 'von', 'desde', 'de', 'partir', 'vanaf', 'от', 'с', 'dari', 'on', 'di', 'del', 'el', 'the', 'this', 'il', 'l' ];

	/* (DS11) Le parole che presentano una persona o un luogo: dopo una di queste «Domenica», «Domingo», «Domingos», «Sunday»
	   sono un nome («sono Domenica Rossi», «soy Domingo», «Sr. Domingos», «via Santa Domenica»), non la domenica. */
	const PRESENTA_UN_NOME = [
		'sono', 'chiamo', 'signora', 'signor', 'signorina', 'sig', 'sra', 'sr', 'srta', 'soy', 'llamo', 'senor', 'senora', 'don', 'dona',
		'sou', 'chamo', 'nome', 'nombre', 'name', 'mr', 'mrs', 'ms', 'miss', 'santa', 'san', 'via', 'dott', 'dottoressa', 'dra', 'dr',
	];

	/*
	 * ⚠ Gli accenti da togliere coprono tutte le 9 lingue del plugin. Mancava la «á»
	 * (spagnolo e portoghese): «sábado» non diventava mai «sabado» e il sabato non si
	 * trovava, e «¿cuánto?» non contava per lo spagnolo in lingua_rilevata() della PRO. Con lei
	 * le altre lettere accentate di francese e olandese («Noël», «ideeën», «œuvre»).
	 */
	public static function normalizza( $testo ) {
		$t = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $testo, 'UTF-8' ) : strtolower( (string) $testo ); /* (audit CH4) riserva senza mbstring */
		$t = strtr( $t, [ 'à'=>'a','è'=>'e','é'=>'e','ì'=>'i','ò'=>'o','ù'=>'u','ü'=>'u','ö'=>'o','ä'=>'a','ß'=>'ss','í'=>'i','ó'=>'o','ú'=>'u','ç'=>'c','ê'=>'e','â'=>'a','î'=>'i','ô'=>'o','û'=>'u','ã'=>'a','õ'=>'o','ñ'=>'n','á'=>'a','ë'=>'e','ï'=>'i','ÿ'=>'y','œ'=>'oe','æ'=>'ae' ] );
		return preg_replace( '/[^\p{L}\p{N}:]+/u', ' ', $t );
	}

	/*
	 * Cerca nel messaggio (gia' normalizzato e diviso in parole) una delle espressioni di
	 * $lista, sempre a PAROLA INTERA, anche quelle di piu' parole («day after tomorrow»).
	 * Le espressioni piu' lunghe prima, come prima di questo fix: cosi' «dopo domani»
	 * vince su «domani» e «pasado mañana» su «mañana». Un'eccezione sola: in russo
	 * vale anche l'aggettivo del giorno («на сегодняшний вечер», «на завтрашнее утро»),
	 * che prima si trovava come pezzo di parola; «завтрак» (colazione) invece no.
	 *
	 * @param string[] $parole Le parole del messaggio.
	 * @param array    $lista  Espressione => giorni da oggi.
	 * @return int|null Giorni da oggi, oppure null se non c'e'.
	 */
	private static function giorno_nelle_parole( array $parole, array $lista ) {
		$chiavi = array_keys( $lista );
		usort( $chiavi, function ( $a, $b ) {
			return mb_strlen( $b ) - mb_strlen( $a );
		} );
		$quante = count( $parole );
		foreach ( $chiavi as $k ) {
			$pezzi = explode( ' ', $k );
			$lungo = count( $pezzi );
			for ( $i = 0; $i + $lungo <= $quante; $i++ ) {
				if ( $parole[ $i ] === $pezzi[0] ) {
					$uguale = ( 1 === $lungo ) || ( array_slice( $parole, $i, $lungo ) === $pezzi );
				} else {
					$uguale = ( 1 === $lungo && 0 === strpos( $parole[ $i ], $k . 'шн' ) );
				}
				if ( ! $uguale ) {
					continue;
				}
				$prima = ( $i > 0 ) ? $parole[ $i - 1 ] : '';
				if ( isset( self::GIORNO_NON_DOPO[ $k ] ) && in_array( $prima, self::GIORNO_NON_DOPO[ $k ], true ) ) {
					continue;
				}
				return (int) $lista[ $k ];
			}
		}
		return null;
	}

	/*
	 * La parola in posizione $i comincia con il nome di giorno $k: e' davvero quel giorno?
	 * Sempre si' se e' il giorno con la parte del giorno attaccata (PARTI_ATTACCATE).
	 * No se e' una di NON_GIORNI, se e' «Santo Domingo» o, per i quattro giorni portoghesi
	 * che sono anche numeri d'ordine, se il resto della frase dice numero d'ordine.
	 *
	 * @param string[] $parole Le parole del messaggio.
	 * @param int      $i      Posizione della parola.
	 * @param string   $k      Il nome del giorno trovato.
	 * @return bool
	 */
	private static function e_un_giorno( array $parole, $i, $k ) {
		$p     = $parole[ $i ];
		$prima = ( $i > 0 ) ? $parole[ $i - 1 ] : '';
		$dopo  = $parole[ $i + 1 ] ?? '';
		if ( 'minggu' === $k ) {
			if ( 'minggu' !== $p ) {
				return false;
			}
			if ( 'hari' === $prima ) {
				return true;
			}
			/* «Sabtu atau minggu depan?» (sabato o la settimana prossima): con «depan», «lalu», «lagi» dopo e' la settimana
			   («Sabtu dan Minggu ini» e' «questa domenica») */
			if ( ! in_array( $prima, self::MINGGU_DOPO, true ) || in_array( $dopo, [ 'depan', 'lalu', 'lagi', 'kemarin', 'berikutnya', 'yang' ], true ) ) {
				return false;
			}
			foreach ( array_slice( $parole, max( 0, $i - 4 ), min( 3, max( 0, $i - 1 ) ) ) as $w ) {
				if ( in_array( $w, [ 'senin', 'selasa', 'rabu', 'kamis', 'jumat', 'sabtu' ], true ) ) {
					return true;
				}
			}
			return false;
		}
		if ( in_array( (string) substr( $p, strlen( $k ) ), self::PARTI_ATTACCATE, true ) ) {
			return true;
		}
		/* «окружающая среда», «для окружающей среды»: l'ambiente, non il mercoledi */
		if ( 0 === strpos( $k, 'сред' ) && 0 === strpos( $prima, 'окружающ' ) ) {
			return false;
		}
		foreach ( self::NON_GIORNI as $non ) {
			if ( 0 === strpos( $p, $non ) ) {
				return false;
			}
		}
		/* (DS11) «sono Domenica Rossi», «soy Domingo García», «Sr. Domingos», «via Santa Domenica»: un nome, non la domenica */
		if ( in_array( $k, [ 'domenica', 'domingo', 'sunday' ], true ) && in_array( $prima, self::PRESENTA_UN_NOME, true ) ) {
			return false;
		}
		if ( 'domingo' === $k && in_array( $prima, [ 'santo', 'sao' ], true ) ) {
			return false;
		}
		/* le feste col nome di un giorno: «Black Friday», «Venerdi Santo», «quinta-feira santa», «mardi gras» */
		if ( in_array( $prima, self::FESTE_PRIMA, true ) ) {
			return false;
		}
		for ( $j = $i + 1; $j <= $i + 3 && isset( $parole[ $j ] ); $j++ ) {
			if ( in_array( $parole[ $j ], self::FESTE_DOPO, true ) ) {
				return false;
			}
			if ( ! in_array( $parole[ $j ], [ 'feira', 'feiras', 'delle', 'della', 'de', 'des', 'di', 'del' ], true ) ) {
				break;
			}
		}
		if ( in_array( $k, [ 'segunda', 'quarta', 'quinta', 'sexta' ], true ) ) {
			if ( in_array( $dopo, [ 'feira', 'feiras' ], true ) ) {
				return true;
			}
			/* «de segunda a sexta»: un periodo di giorni, non un numero d'ordine */
			if ( in_array( $dopo, [ 'a', 'ate', 'ao' ], true ) && self::comincia_come_un_giorno( $parole[ $i + 2 ] ?? '' ) ) {
				return true;
			}
			if ( in_array( $prima, self::ORDINALE_PRIMA, true ) || in_array( $dopo, self::ORDINALE_DOPO, true ) ) {
				return false;
			}
		}
		return true;
	}

	/*
	 * La DATA di cui sta parlando: prima il conteggio, poi la data scritta («il 29 ottobre»,
	 * «il 29/10»), poi oggi/domani/dopodomani, poi il giorno della settimana, per ultime le
	 * parti del giorno («stasera»).
	 * ⚠ La data scritta sta prima del nome del giorno e di oggi/domani detti PRIMA di lei,
	 * perche' e' la cosa piu' precisa che il cliente possa dire. Misurato: «venerdi 13 novembre
	 * alle 10» faceva controllare il venerdi piu' vicino (il 23 ottobre) e non il 13 novembre;
	 * «domani non riesco, va bene il 5 novembre?» faceva controllare domani.
	 * ⚠ Ma oggi/domani/dopodomani detti DOPO la data vincono: «ho prenotato il 29 ottobre, posso
	 * spostarlo a domani?» chiede domani, il 29 e' quello che ha gia'.
	 * Se la data e il giorno scritto accanto non tornano fra loro («mercoledi 29 ottobre»), il bot
	 * lo fa notare (vedi Sabriel_Module_Chat::nota_giorno_diverso() nella PRO).
	 *
	 * @param string            $testo   Il messaggio del cliente.
	 * @param DateTimeImmutable $oggi    Adesso, nel fuso del sito.
	 * @param array[]           $scritte Le date scritte gia' trovate da trova() (ogni build decide a modo suo se
	 *                                   il messaggio e' in inglese).
	 * @param string            $ora     L'ora chiesta nello stesso messaggio (HH:MM), se chi chiama la sa leggere (la chat
	 *                                   della PRO), oppure ''. Serve solo a giorno_dal_nome(): «lunedi alle 9» scritto di
	 *                                   lunedi sera non e' oggi (DS13).
	 * @return DateTimeImmutable|null
	 */
	public static function data_nel_testo( $testo, DateTimeImmutable $oggi, array $scritte = [], $ora = '' ) {
		/* ⚠ (audit di novembre 2026) Nel dubbio nessuna data certa: vedi piu_letture(). Sotto, l'ordine e' quello di sempre. */
		if ( self::troppo_lungo( $testo ) || self::piu_letture( $testo, $oggi, $scritte, (string) $ora ) ) {
			return null;
		}
		$conteggi = self::conteggi_nel_testo( $testo );
		if ( ! empty( $conteggi ) ) {
			return self::applica_conteggio( $conteggi[0], $oggi );
		}
		if ( $scritte ) {
			$ultima = end( $scritte );
			$fra    = self::giorno_nelle_parole( self::parole_di( $ultima['dopo'] ), self::PAROLE_GIORNO );
			return ( null !== $fra ) ? $oggi->modify( '+' . $fra . ' day' ) : $scritte[0]['data'];
		}
		$parole = preg_split( '/\s+/u', trim( (string) self::normalizza( $testo ), ' ' ), -1, PREG_SPLIT_NO_EMPTY );
		$parole = is_array( $parole ) ? $parole : [];
		$fra    = self::giorno_nelle_parole( $parole, self::PAROLE_GIORNO );
		if ( null !== $fra ) {
			return $oggi->modify( '+' . $fra . ' day' );
		}
		/*
		 * «prendimi un appuntamento martedi»: si prende il primo martedi che capita a
		 * partire da oggi, la stessa regola che il prompt gia dava al modello con il
		 * calendario dei prossimi giorni. Con le eccezioni di giorno_dal_nome() («sabato 31»,
		 * «giovedi 30 febbraio», «martedi prossimo» detto di martedi, «Black Friday»).
		 */
		$sett = self::giorno_della_settimana( $parole, $oggi, (string) $ora );
		if ( null !== $sett ) {
			return $sett;
		}
		/* Per ultime le parti del giorno («stasera», «tonight»): vedi PARTI_DEL_GIORNO. */
		$fra = self::giorno_nelle_parole( $parole, self::PARTI_DEL_GIORNO );
		return ( null === $fra ) ? null : $oggi->modify( '+' . $fra . ' day' );
	}

	/* (DS15) Il messaggio e' troppo lungo per essere letto? Vedi MAX_CARATTERI. mb_strlen() c'e' sempre: senza mbstring la da' WordPress. */
	private static function troppo_lungo( $testo ) {
		return mb_strlen( (string) $testo, 'UTF-8' ) > self::MAX_CARATTERI;
	}

	/*
	 * I nomi dei giorni della settimana, i piu' lunghi prima e, a pari lunghezza, nell'ordine di NOMI_SETTIMANA. Messi in
	 * ordine una volta sola per richiesta (prima a ogni parola del messaggio: DS15) e sempre nello stesso ordine: usort()
	 * di PHP 7.4 non tiene fermi i pari merito, quindi fra «lunedi» e «sabato» il giorno scelto poteva cambiare da PHP 7.4 a
	 * PHP 8. Con PHP 8 l'ordine e' quello di prima.
	 */
	private static function nomi_ordinati() {
		static $nomi = null;
		if ( null === $nomi ) {
			$nomi   = array_keys( self::NOMI_SETTIMANA );
			$ordine = array_flip( $nomi );
			usort(
				$nomi,
				function ( $a, $b ) use ( $ordine ) {
					$l = mb_strlen( $b ) - mb_strlen( $a );
					return 0 !== $l ? $l : $ordine[ $a ] - $ordine[ $b ];
				}
			);
		}
		return $nomi;
	}

	/* (DS12) Il giorno della settimana in posizione $i e' detto al passato? «venerdi scorso», «lo scorso sabato», «last
	   Friday», «na sexta-feira passada»: vedi PASSATO. */
	private static function detto_al_passato( array $parole, $i ) {
		$prima = ( $i > 0 ) ? $parole[ $i - 1 ] : '';
		$dopo  = $parole[ $i + 1 ] ?? '';
		if ( in_array( $dopo, [ 'feira', 'feiras' ], true ) ) {
			$dopo = $parole[ $i + 2 ] ?? '';
		}
		return in_array( $dopo, self::PASSATO, true ) || ( in_array( $prima, self::PASSATO, true ) && ! in_array( $prima, [ 'passe', 'passee' ], true ) );
	}

	/*
	 * Tutti i modi in cui il messaggio (gia' diviso in parole) nomina un giorno senza scriverne la data, in ordine di
	 * posizione: i conteggi («fra 3 giorni»), oggi/domani/dopodomani e i giorni della settimana. Ogni voce e' [ prima
	 * parola, ultima parola, Y-m-d oppure '' se giorno_dal_nome() non sa che giorno e', tipo ('conto', 'parola',
	 * 'settimana'), unita' del conteggio, giorno della settimana 1-7 ]. Le parole di un conteggio non contano come un altro
	 * giorno («a week from today»). Un conteggio che non si ritrova fra le parole ha posizione -1. I giorni detti al passato
	 * («venerdi scorso») non ci sono: non sono giorni chiesti.
	 */
	private static function menzioni( array $parole, $testo, DateTimeImmutable $oggi, $ora = '' ) {
		$out   = [];
		$prese = [];
		foreach ( self::conteggi_nel_testo( $testo ) as $c ) {
			$frase = self::parole_di( $c['frase'] );
			$i     = self::posizione( $parole, $frase );
			$c_e   = $frase && array_slice( $parole, $i, count( $frase ) ) === $frase;
			$fine  = $c_e ? $i + count( $frase ) - 1 : -1;
			$out[] = [ $c_e ? $i : -1, $fine, self::applica_conteggio( $c, $oggi )->format( 'Y-m-d' ), 'conto', $c['u'], 0 ];
			for ( $k = $c_e ? $i : 0; $k <= $fine; $k++ ) {
				$prese[ $k ] = true;
			}
		}
		foreach ( self::tutte_nelle_parole( $parole, self::PAROLE_GIORNO, $prese ) as $x ) {
			$out[] = [ $x[0], $x[0] + $x[2] - 1, $oggi->modify( '+' . $x[1] . ' day' )->format( 'Y-m-d' ), 'parola', '', 0 ];
		}
		foreach ( array_keys( $parole ) as $i ) {
			$dow = isset( $prese[ $i ] ) ? null : self::settimana_in( $parole, $i );
			if ( null === $dow || self::detto_al_passato( $parole, $i ) ) {
				continue;
			}
			$d     = self::giorno_dal_nome( $parole, $i, $dow, $oggi, $ora );
			$out[] = [ $i, $i, $d ? $d->format( 'Y-m-d' ) : '', 'settimana', '', (int) $dow ];
		}
		usort(
			$out,
			function ( $a, $b ) {
				return $a[0] - $b[0];
			}
		);
		return $out;
	}

	/*
	 * Fra la parola in posizione $fine_a e quella in posizione $inizio_b c'e' qualcosa che STACCA i due giorni? No se sono
	 * attaccati, se in mezzo c'e' una di CONNETTORI_PERIODO («da lunedi a venerdi») o, tolte le parole di FRA_GIORNO_E_DATA,
	 * le parti del giorno e il numero del giorno, una sola congiunzione («sabato o domenica», «sabato sera o domenica»,
	 * «sabato 21 o domenica 22»). Con ogni altra cosa in mezzo («domani non riesco, va bene sabato») sono due giorni staccati.
	 */
	private static function staccati( array $parole, $fine_a, $inizio_b ) {
		$da       = max( 0, $fine_a + 1 );
		$in_mezzo = array_slice( $parole, $da, max( 0, $inizio_b - $da ) );
		if ( ! $in_mezzo || in_array( implode( ' ', $in_mezzo ), self::CONNETTORI_PERIODO, true ) ) {
			return false;
		}
		$resto = [];
		foreach ( array_diff( $in_mezzo, self::FRA_GIORNO_E_DATA, self::PARTI_SEMPLICI ) as $w ) {
			/* il numero del giorno scritto dopo il nome non stacca: «sabato 21 o domenica 22» */
			if ( ! preg_match( '/^\d{1,2}(?:st|nd|rd|th|er|re|eme|e|º|ª)?$/u', $w ) ) {
				$resto[] = $w;
			}
		}
		return ! ( ! $resto || ( 1 === count( $resto ) && in_array( $resto[0], self::CONGIUNZIONI, true ) ) );
	}

	/*
	 * (DS6) Il giorno scritto dalla parola $inizio alla parola $fine e' spostato da un conto che il file non sa fare? Dopo:
	 * una di CODE_DOPO («Friday week», «lundi en huit», «oggi a otto»). Prima: numero, unita' e una parola di
	 * DA_QUEL_GIORNO («a week from tomorrow», «two weeks from Monday», «a week on Friday», «3 giorni da domani»), ma non
	 * dopo «per», «for», «für», «pour», «para»: «una prenotazione per 3 giorni da domani» comincia domani.
	 */
	private static function coda_di_spostamento( array $parole, $inizio, $fine ) {
		$dopo = implode( ' ', array_slice( $parole, $fine + 1, 2 ) ) . ' ';
		foreach ( self::CODE_DOPO as $coda ) {
			if ( 0 === strpos( $dopo, $coda . ' ' ) ) {
				return true;
			}
		}
		$k = $inizio - 1;
		$n = 0;
		while ( $k >= 0 && $n < 3 && in_array( $parole[ $k ], self::DA_QUEL_GIORNO, true ) ) {
			--$k;
			++$n;
		}
		if ( $n < 1 || $k < 1 || ! isset( self::CONTA_UNITA[ $parole[ $k ] ] ) || ! ( ctype_digit( $parole[ $k - 1 ] ) || isset( self::CONTA_NUMERI[ $parole[ $k - 1 ] ] ) ) ) {
			return false;
		}
		/* «una prenotazione per 3 giorni da domani», «for 3 days from tomorrow»: una durata che comincia quel giorno, non lo sposta */
		return ! in_array( $parole[ $k - 2 ] ?? '', [ 'per', 'for', 'fur', 'pour', 'para', 'voor', 'для', 'на', 'untuk', 'selama', 'durante', 'during' ], true );
	}

	/*
	 * ⚠ NEL DUBBIO NESSUNA DATA CERTA (audit di novembre 2026, DS5, DS6, DS7). Vero se il messaggio ha piu' di una lettura e
	 * data_nel_testo() non deve scegliere:
	 * - senza date scritte: due giorni diversi staccati fra loro (staccati()): «domani non riesco, va bene sabato alle 10?»,
	 *   «mercoledi non posso, facciamo giovedi», «martedi alle 15 ... riuscite a farlo in 10 giorni?», «Morgen! ... am Montag»;
	 *   un conto in giorni attaccato a un giorno diverso («martedi fra 10 giorni»; con settimane, mesi e anni la chat fa
	 *   gia' chiedere conferma); un giorno con una coda che lo sposta (coda_di_spostamento()); un giorno nominato che non
	 *   si sa datare («lunedi 15 alle 10» quando il 15 e' domenica) con accanto un altro giorno;
	 * - con le date scritte: due date diverse staccate («sono via fino al 20 novembre, posso venire il 22 novembre?»); un
	 *   conteggio che cade in un altro giorno; un giorno della settimana diverso da quello della data, scritto dopo la data
	 *   e staccato da lei («il 20 novembre non posso, va bene lunedi?»).
	 * Restano come prima, perche' sono regole misurate: la data scritta vince sul giorno e su oggi/domani detti PRIMA di lei,
	 * oggi/domani detti DOPO la data vincono, «sabato o domenica», «da lunedi a venerdi», «domani, sabato 14 novembre».
	 * Una negazione accanto all'unico giorno («sabato non posso») non cambia niente: la legge il modello.
	 */
	private static function piu_letture( $testo, DateTimeImmutable $oggi, array $scritte, $ora ) {
		$segnaposti = [];
		$parole     = $scritte ? self::parole_senza_date( $testo, $scritte, $segnaposti ) : self::parole_di( $testo );
		$menzioni   = self::menzioni( $parole, $testo, $oggi, $ora );
		if ( $scritte ) {
			$date = [];
			$dow  = [];
			foreach ( $segnaposti as $pos => $d ) {
				$date[ (int) $pos ]             = $d->format( 'Y-m-d' );
				$dow[ (int) $d->format( 'N' ) ] = true;
			}
			ksort( $date );
			$ultima = null;
			foreach ( $date as $pos => $ymd ) {
				if ( null !== $ultima && $date[ $ultima ] !== $ymd && self::staccati( $parole, $ultima, $pos ) ) {
					return true;
				}
				$ultima = $pos;
			}
			foreach ( $menzioni as $x ) {
				if ( 'conto' === $x[3] && ! in_array( $x[2], $date, true ) ) {
					return true;
				}
				if ( 'settimana' === $x[3] && null !== $ultima && $x[0] > $ultima && ! isset( $dow[ $x[5] ] ) && self::staccati( $parole, $ultima, $x[0] ) ) {
					return true;
				}
			}
			return false;
		}
		$prec       = null;
		$senza_data = false;
		foreach ( $menzioni as $x ) {
			if ( 'conto' !== $x[3] && self::coda_di_spostamento( $parole, $x[0], $x[1] ) ) {
				return true;
			}
			if ( '' === $x[2] ) {
				$senza_data = true;
				continue;
			}
			if ( null !== $prec && $prec[2] !== $x[2] ) {
				if ( self::staccati( $parole, $prec[1], $x[0] ) ) {
					return true;
				}
				if ( ( 'conto' === $prec[3] && 'g' === $prec[4] ) || ( 'conto' === $x[3] && 'g' === $x[4] ) ) {
					return true;
				}
			}
			$prec = $x;
		}
		/* un giorno nominato che giorno_dal_nome() non sa datare («lunedi 15 alle 10», «sabato 5 torte») e accanto un altro
		   giorno o una parte del giorno: non si prende l'altro come se fosse quello chiesto */
		return $senza_data && ( null !== $prec || null !== self::giorno_nelle_parole( $parole, self::PARTI_DEL_GIORNO ) );
	}

	/**
	 * Il messaggio nomina un giorno o una data, anche se data_nel_testo() non restituisce niente perche' la lettura non e'
	 * sicura? Serve alla chat della PRO: quando l'ultimo messaggio nomina un giorno, il giorno NON va preso da un messaggio
	 * di prima (richiesta_completata()), se no «Siete aperti sabato?» seguito da «Vorrei un appuntamento lunedi 15 alle 10»
	 * (il 15 e' domenica: nessuna data certa) diventava sabato alle 10.
	 *
	 * @param string            $testo   Il messaggio del cliente.
	 * @param DateTimeImmutable $oggi    Adesso, nel fuso del sito.
	 * @param array[]           $scritte Le date scritte gia' trovate da trova() sullo stesso messaggio.
	 * @return bool
	 */
	public static function nomina_un_giorno( $testo, DateTimeImmutable $oggi, array $scritte = [] ) {
		if ( $scritte || self::troppo_lungo( $testo ) ) {
			return true;
		}
		$parole = self::parole_di( $testo );
		$prese  = [];
		if ( self::menzioni( $parole, $testo, $oggi ) || null !== self::giorno_nelle_parole( $parole, self::PARTI_DEL_GIORNO )
			|| self::tutte_nelle_parole( $parole, self::FINE_SETTIMANA, $prese ) ) {
			return true;
		}
		foreach ( array_keys( $parole ) as $i ) {
			/* anche un giorno detto al passato («venerdi scorso alle 10 ero li'») nomina un giorno */
			if ( null !== self::settimana_in( $parole, $i ) ) {
				return true;
			}
		}
		$frase = ' ' . implode( ' ', $parole ) . ' ';
		foreach ( self::SETTIMANA_PROSSIMA as $s ) {
			if ( false !== strpos( $frase, ' ' . $s . ' ' ) ) {
				return true;
			}
		}
		/* una data che trova() non ha letto (passata, inesistente, troppo lontana): «il 30 febbraio», «il 10/11» di ieri */
		$t = self::pulisci( $testo );
		if ( preg_match( '/(?<![\d\/\.\-\p{L}])\d{1,2}(?:\/\d{1,2}|[\.\-]\d{1,2}[\.\-]\d{2,4})(?![\d:])/u', $t ) ) {
			return true;
		}
		$p = self::pezzi( $t );
		foreach ( $p as $i => $x ) {
			if ( isset( self::MESI[ $x['w'] ] ) && ! in_array( $x['w'], self::MESI_DUBBI, true ) && ! in_array( $x['w'], self::MESI_NOMI, true )
				&& ( ( $i > 0 && null !== self::giorno( $p[ $i - 1 ]['w'] ) ) || ( isset( $p[ $i + 1 ] ) && null !== self::giorno( rtrim( $p[ $i + 1 ]['w'], '.' ) ) ) ) ) {
				return true;
			}
		}
		return false;
	}

	/*
	 * (DS2) «La settimana prossima» rispetto al giorno della settimana in posizione $i: 0 = nel messaggio non c'e'; 1 = e'
	 * attaccata a quel giorno, prima o dopo, con in mezzo al massimo due parole di LEGA_ALLA_SETTIMANA; 2 = c'e', ma lontana
	 * da quel giorno. Legata al giorno da una congiunzione («sabato o la settimana prossima?») e' un'altra scelta e vale 0.
	 * Vedi SETTIMANA_PROSSIMA.
	 */
	private static function settimana_prossima( array $parole, $i ) {
		$frase  = ' ' . implode( ' ', $parole ) . ' ';
		$c_e    = false;
		$scelta = false;
		foreach ( self::SETTIMANA_PROSSIMA as $s ) {
			if ( false === strpos( $frase, ' ' . $s . ' ' ) ) {
				continue;
			}
			$c_e   = true;
			$pezzi = explode( ' ', $s );
			$n     = count( $pezzi );
			$j     = $i + 1;
			$salti = 0;
			while ( $salti < 2 && isset( $parole[ $j ] ) && in_array( $parole[ $j ], self::LEGA_ALLA_SETTIMANA, true ) ) {
				++$j;
				++$salti;
			}
			if ( array_slice( $parole, $j, $n ) === $pezzi ) {
				return 1;
			}
			$j     = $i - 1;
			$salti = 0;
			while ( $salti < 2 && $j >= 0 && in_array( $parole[ $j ], self::LEGA_ALLA_SETTIMANA, true ) ) {
				--$j;
				++$salti;
			}
			if ( $j - $n + 1 >= 0 && array_slice( $parole, $j - $n + 1, $n ) === $pezzi ) {
				return 1;
			}
			/* «Sabtu atau minggu depan?», «sabato o la settimana prossima?»: un'altra scelta, non sposta il sabato */
			$j = $i + 1;
			if ( in_array( $parole[ $j ] ?? '', self::CONGIUNZIONI, true ) ) {
				++$j;
				$salti = 0;
				while ( $salti < 2 && isset( $parole[ $j ] ) && in_array( $parole[ $j ], self::LEGA_ALLA_SETTIMANA, true ) ) {
					++$j;
					++$salti;
				}
				$scelta = $scelta || array_slice( $parole, $j, $n ) === $pezzi;
			}
			$j = $i - 1;
			if ( $j >= 0 && in_array( $parole[ $j ], self::CONGIUNZIONI, true ) ) {
				--$j;
				$scelta = $scelta || ( $j - $n + 1 >= 0 && array_slice( $parole, $j - $n + 1, $n ) === $pezzi );
			}
		}
		return ( $c_e && ! $scelta ) ? 2 : 0;
	}

	/*
	 * Il giorno della settimana nominato nel messaggio (gia' normalizzato e diviso in parole), come data
	 * (giorno_dal_nome()), oppure null. I nomi piu' lunghi prima, a inizio di parola, con le cautele di
	 * e_un_giorno() («Montage», «la quinta taglia», «Black Friday»); un nome che giorno_dal_nome() lascia al
	 * modello («giovedi 30 febbraio») non conta e si guarda il prossimo.
	 */
	private static function giorno_della_settimana( array $parole, DateTimeImmutable $oggi, $ora = '' ) {
		foreach ( self::nomi_ordinati() as $k ) {
			foreach ( $parole as $pos => $p ) {
				if ( 0 === strpos( $p, $k ) && self::e_un_giorno( $parole, $pos, $k ) ) {
					$d = self::giorno_dal_nome( $parole, $pos, self::NOMI_SETTIMANA[ $k ], $oggi, $ora );
					if ( $d ) {
						return $d;
					}
				}
			}
		}
		return null;
	}

	/* La parola comincia come un giorno della settimana scritto in italiano? («sabato le 10» e' un'ora, «samedi le 17» no) */
	private static function giorno_italiano( $w ) {
		foreach ( [ 'lunedi', 'martedi', 'mercoledi', 'giovedi', 'venerdi', 'sabat', 'domenic' ] as $k ) {
			if ( 0 === strpos( (string) $w, $k ) ) {
				return true;
			}
		}
		return false;
	}

	/* La parola comincia come un giorno della settimana? (solo il nome, senza le cautele di e_un_giorno()) */
	private static function comincia_come_un_giorno( $w ) {
		foreach ( array_keys( self::NOMI_SETTIMANA ) as $k ) {
			if ( '' !== (string) $w && 0 === strpos( (string) $w, $k ) ) {
				return true;
			}
		}
		return false;
	}

	/*
	 * ⚠ CHE GIORNO E' «SABATO» NEL MESSAGGIO (seconda revisione indipendente del 25 ottobre 2026). Di solito il primo che
	 * capita da oggi in poi, come sempre. Ma:
	 * - col numero del giorno subito dopo («sabato 31», «Saturday the 31st», «Samstag, den 31.», «в субботу 31-го»):
	 *   il primo sabato 31 entro cinque settimane. Se non c'e': oltre il 24 il numero non puo' essere un'ora e il cliente
	 *   si e' confuso, decide il modello (null); fino al 24 puo' essere l'ora detta senza «alle» («sabato 10») e resta il
	 *   sabato piu' vicino, come prima. Un'ora vera («sabato 10.30», «Samstag 10 Uhr», «sabato 10 e mezza») non e' un giorno;
	 * - con un mese subito dopo («giovedi 30 febbraio», «venerdi 20 ottobre» gia' passato, «il primo sabato di novembre»):
	 *   e' una data che il plugin non legge e il giorno della settimana la descrive, decide il modello (null);
	 * - «prossimo» detto lo stesso giorno («martedi prossimo» di martedi, «next Saturday» di sabato): fra una settimana;
	 * - il numero scritto di sicuro come giorno del mese (PRIMA_DEL_NUMERO_DEL_GIORNO, «10th», «10-го») senza quel sabato
	 *   entro cinque settimane: decide il modello (null) anche fino al 24, perche' li' non puo' essere un'ora;
	 * - l'inizio di un orario non e' il giorno del mese: «в среду в 10», «sabato le 10» (in italiano; «samedi le 17» e' la
	 *   data), «Samstag 10 bis 14 Uhr», «Saturday 10 to 2», «el sabado de 10 a 14» (FINO_A_UN_ORARIO, o «de» prima e «a»
	 *   dopo): resta il sabato piu' vicino.
	 * Misurato prima: «Siete aperti sabato 31?» di sabato 24 dava oggi, «venerdi 30 febbraio alle 15» faceva controllare
	 * il venerdi piu' vicino come se il cliente l'avesse chiesto, «martedi prossimo» di martedi sera dava oggi; e, con la
	 * prima versione di questa lettura, «¿Abren el sabado de 10 a 14?» del 20 settembre dava sabato 10 ottobre.
	 *
	 * @param string[]          $parole Le parole del messaggio.
	 * @param int               $i      Posizione del nome del giorno.
	 * @param int               $dow    Il giorno della settimana, 1 = lunedi.
	 * @param DateTimeImmutable $oggi   Adesso, nel fuso del sito.
	 * @return DateTimeImmutable|null
	 */
	private static function giorno_dal_nome( array $parole, $i, $dow, DateTimeImmutable $oggi, $ora = '' ) {
		/*
		 * ⚠ (audit di novembre 2026) NEL DUBBIO NESSUNA DATA CERTA. Alle regole scritte qui sopra si aggiungono:
		 * - (DS12) il giorno detto al passato («venerdi scorso», «last Friday»: PASSATO) non e' un giorno chiesto: null;
		 * - (DS1) il numero dopo il nome e' una quantita' se dopo c'e' una cosa che si conta («sabato 5 persone», «sabato 5 o 6
		 *   persone», «da venerdi 4 notti»: COSE_CONTATE, CONTA_UNITA): resta il giorno piu' vicino. Se dopo il numero c'e' una
		 *   parola che il file non conosce («venerdi 4 pizze», «sabato 10 di mattina») e il sabato con quel numero esiste ma
		 *   non e' il piu' vicino, le letture sono due: null. Il numero e' di sicuro il giorno del mese a fine messaggio, con
		 *   l'articolo o la desinenza, e davanti alle parole di PRIMA_DI_UN_ORARIO, DOPO_IL_GIORNO, PARTI_SEMPLICI e alle
		 *   congiunzioni («sabato 21 alle 10», «sabato 21 per 4 persone», «sabato 21 sera», «sabato 21 o domenica 22»);
		 * - (DS10) e' un'ora anche con «heures», «horas», «o'clock», «a.m.», «p.m.», «утра» (ORE_DETTE);
		 * - (DS4) un altro numero da 1 a 12 subito dopo («sabato 21 11», cioe' «21/11», «21.11.», «21-11» che trova() non ha
		 *   letto perche' passata, inesistente, troppo lontana o scritta in un modo che non si legge) e' una data: null. Prima
		 *   quel numero passava per i minuti e restava il sabato piu' vicino. I minuti veri («sabato 10 30») sono 00 o da 13 a 59;
		 * - (DS3) il numero che non combacia con nessun sabato e ha l'ora scritta a parte subito dopo («lunedi 15 alle 10»
		 *   quando il 15 e' domenica) non puo' essere l'ora: null;
		 * - (DS2) con «la settimana prossima» attaccata al giorno, il giorno e' quello della settimana che comincia il lunedi
		 *   dopo oggi; se nel messaggio c'e' ma lontana dal giorno, null (vedi SETTIMANA_PROSSIMA);
		 * - (DS13) il giorno di oggi con un'ora gia' passata ($ora, se la chat la passa) non e' oggi: null.
		 */
		$quante = count( $parole );
		$vicino = $oggi->modify( '+' . ( ( (int) $dow - (int) $oggi->format( 'N' ) + 7 ) % 7 ) . ' day' );
		$prima  = ( $i > 0 ) ? $parole[ $i - 1 ] : '';
		if ( self::detto_al_passato( $parole, $i ) ) {
			return null;
		}
		$j      = $i + 1;
		$giorno = false;
		/* «в среду в 10», «sabato le 10»: «в» e, coi giorni in italiano, «le» davanti al numero sono «alle», il numero e'
		   un'ora: non si saltano («sabato le 31» si': oltre il 24 non e' un'ora; «samedi le 17» si': in francese e' la data) */
		$italiano = self::giorno_italiano( $parole[ $i ] );
		while ( $j < $quante && $j <= $i + 2 && in_array( $parole[ $j ], self::FRA_GIORNO_E_DATA, true ) && ! in_array( $parole[ $j ], self::PRIMA_DI_UN_ORARIO, true )
			&& ! ( $italiano && 'le' === $parole[ $j ] && (int) ( $parole[ $j + 1 ] ?? 0 ) <= 24 ) ) {
			$giorno = $giorno || in_array( $parole[ $j ], self::PRIMA_DEL_NUMERO_DEL_GIORNO, true );
			++$j;
		}
		$numero   = 0;
		$incerto  = false;
		$separata = false;
		if ( $j < $quante && preg_match( '/^(\d{1,2})(st|nd|rd|th|er|re|eme|e|º|ª)?$/u', $parole[ $j ], $m ) ) {
			$dopo   = $parole[ $j + 1 ] ?? '';
			$poi    = $parole[ $j + 2 ] ?? '';
			$giorno = $giorno || '' !== ( $m[2] ?? '' ) || 'го' === $dopo;
			/* la parola dopo il numero dice che e' un'ora: «10 Uhr», «10 heures», «10 o'clock», «10 a.m.» */
			$parola_ora = in_array( $dopo, self::ORE_DOPO, true ) || in_array( $dopo, self::ORE_DETTE, true )
				|| ( 'o' === $dopo && 'clock' === $poi ) || ( in_array( $dopo, [ 'a', 'p' ], true ) && 'm' === $poi );
			/* un altro numero subito dopo: i minuti («10 30»), una data («21 11») o una quantita' («14, 2 persone») */
			$altro      = preg_match( '/^\d{1,2}$/', $dopo ) ? (int) $dopo : -1;
			$altro_cose = $altro >= 0 && ( in_array( $poi, self::COSE_CONTATE, true ) || isset( self::CONTA_UNITA[ $poi ] ) );
			$minuti     = $altro >= 0 && ! $altro_cose && ( preg_match( '/^(?:00|1[3-9]|[2-5]\d)$/', $dopo ) || in_array( $poi, self::ORE_DOPO, true ) || in_array( $poi, self::ORE_DETTE, true ) );
			$orario = ! $giorno && ( $parola_ora || $minuti
				|| ( in_array( $dopo, [ 'e', 'and', 'und', 'y', 'et', 'en' ], true ) && in_array( $poi, [ 'mezza', 'mezzo', 'quarto', 'half', 'halb', 'media', 'demie', 'meia', '15', '30', '45' ], true ) )
				|| ( preg_match( '/^\d{1,2}(?::\d{2})?(?:h|am|pm|uhr)?$/u', $poi ) && ( in_array( $dopo, self::FINO_A_UN_ORARIO, true )
					|| ( $j > $i + 1 && 'de' === $parole[ $j - 1 ] && in_array( $dopo, [ 'a', 'al', 'as', 'ate', 'alle' ], true ) ) ) ) );
			if ( ! $orario && ! $giorno && $altro >= 1 && $altro <= 12 && ! $altro_cose ) {
				return null;
			}
			/* le cose che si contano: «sabato 5 persone», «sabato 5 o 6 persone», «mercoledi 2 ore di lezione», «Sabtu 2 jam» */
			$quantita = ! $giorno && ( in_array( $dopo, self::COSE_CONTATE, true ) || isset( self::CONTA_UNITA[ $dopo ] )
				|| ( in_array( $dopo, [ 'ore', 'ora', 'jam' ], true ) && ! preg_match( '/^\d/', $poi ) )
				|| ( in_array( $dopo, self::CONGIUNZIONI, true ) && preg_match( '/^\d{1,2}$/', $poi )
					&& ( in_array( $parole[ $j + 3 ] ?? '', self::COSE_CONTATE, true ) || isset( self::CONTA_UNITA[ $parole[ $j + 3 ] ?? '' ] ) ) ) );
			if ( ! $orario && ! $quantita ) {
				$numero = (int) $m[1];
				/* l'ora scritta a parte subito dopo il numero: «15 alle 10», «15 a las 10», «15 10:30» */
				$k2 = $j + 1;
				$s  = 0;
				while ( $s < 2 && isset( $parole[ $k2 ] ) && in_array( $parole[ $k2 ], self::PRIMA_DI_UN_ORARIO, true ) ) {
					++$k2;
					++$s;
				}
				$separata = ( $s > 0 && isset( $parole[ $k2 ] ) && preg_match( '/^\d{1,2}(?::\d{2})?(?:h|am|pm|uhr)?$/u', $parole[ $k2 ] ) )
					|| (bool) preg_match( '/^\d{1,2}:\d{2}/', $dopo );
				$sicuro   = $giorno || '' === $dopo || $altro_cose || $separata || isset( self::MESI[ $dopo ] )
					|| ( in_array( $dopo, [ 'di', 'del', 'of', 'im', 'in', 'de', 'du', 'des', 'van', 'bulan' ], true ) && isset( self::MESI[ $poi ] ) )
					|| in_array( $dopo, self::PRIMA_DI_UN_ORARIO, true ) || in_array( $dopo, self::DOPO_IL_GIORNO, true )
					|| in_array( $dopo, self::FINO_A_UN_ORARIO, true ) || in_array( $dopo, self::CONGIUNZIONI, true )
					|| ( in_array( $dopo, self::PARTI_SEMPLICI, true ) && ! in_array( $dopo, [ 'pagi', 'siang', 'sore', 'malam', 'vormittags', 'nachmittags', 'abends', 'morgens', 'mittags' ], true ) );
				$incerto  = ! $sicuro;
				++$j;
			}
		}
		$k = $j;
		while ( $k < $quante && $k <= $j + 1 && in_array( $parole[ $k ], [ 'di', 'del', 'of', 'im', 'in', 'de', 'du', 'des', 'van', 'bulan' ], true ) ) {
			++$k;
		}
		if ( $k < $quante && isset( self::MESI[ $parole[ $k ] ] ) && ( $numero > 0 || $k > $j || ! in_array( $parole[ $k ], self::MESI_DUBBI, true ) ) ) {
			return null;
		}
		if ( $numero >= 1 && $numero <= 31 ) {
			$fine = $oggi->modify( '+35 day' )->format( 'Y-m-d' );
			for ( $c = $vicino; $c->format( 'Y-m-d' ) <= $fine; $c = $c->modify( '+7 day' ) ) {
				if ( (int) $c->format( 'j' ) === $numero ) {
					/* dopo il numero c'e' una parola che il file non conosce e questo non e' il giorno piu' vicino: due letture */
					return ( $incerto && $c->format( 'Y-m-d' ) !== $vicino->format( 'Y-m-d' ) ) ? null : $c;
				}
			}
			if ( $numero > 24 || $giorno || $separata ) {
				return null;
			}
		}
		$settimana = self::settimana_prossima( $parole, $i );
		if ( 2 === $settimana ) {
			return null;
		}
		if ( 1 === $settimana ) {
			/* in inglese la domenica della «next week» puo' essere fra pochi giorni o una settimana dopo (settimana che comincia
			   di domenica o di lunedi): non si sceglie */
			if ( 7 === (int) $dow && in_array( 'next', $parole, true ) ) {
				return null;
			}
			$lunedi = $oggi->modify( '+' . ( 8 - (int) $oggi->format( 'N' ) ) . ' day' );
			return $lunedi->modify( '+' . ( (int) $dow - 1 ) . ' day' );
		}
		if ( $vicino->format( 'Y-m-d' ) === $oggi->format( 'Y-m-d' ) ) {
			if ( in_array( $prima, self::PROSSIMO, true ) || in_array( $parole[ $i + 1 ] ?? '', self::PROSSIMO, true ) ) {
				return $vicino->modify( '+7 day' );
			}
			if ( '' !== (string) $ora && (string) $ora <= $oggi->format( 'H:i' ) ) {
				return null;
			}
		}
		return $vicino;
	}

	/* Le parole di un pezzo di testo, normalizzate come per tutte le altre letture di date. */
	public static function parole_di( $testo ) {
		$parole = preg_split( '/\s+/u', trim( (string) self::normalizza( $testo ), ' ' ), -1, PREG_SPLIT_NO_EMPTY );
		return is_array( $parole ) ? $parole : [];
	}

	/*
	 * Le parole che possono stare fra un giorno e la sua data senza staccarli: «giovedi, il 29»,
	 * «Donnerstag, den 29.», «quinta-feira, 29», «hari Kamis 29», «в пятницу 29». Una parola
	 * qualsiasi in mezzo («domani o il 29», «venerdi non posso, il 29») li stacca.
	 */
	const FRA_GIORNO_E_DATA = [
		'il', 'l', 'lo', 'la', 'le', 'el', 'the', 'on', 'am', 'den', 'der', 'de', 'di', 'dia', 'op', 'hari', 'tanggal',
		'в', 'на', 'feira', 'feiras', 'prossimo', 'prossima', 'next', 'this', 'ce', 'cette', 'este', 'esta', 'diesen', 'deze',
	];

	/*
	 * I giorni scritti SUBITO PRIMA di una data, andando indietro dalla data e saltando solo le
	 * parole di FRA_GIORNO_E_DATA: al massimo due («domani, sabato 24 ottobre»). Ogni voce e'
	 * [ 'dow' => 1-7 ] per un giorno della settimana o [ 'fra' => 0-2 ] per oggi, domani,
	 * dopodomani, piu' la 'parola' scritta. Valgono le stesse cautele di sempre: «Guten Morgen»
	 * non e' domani (GIORNO_NON_DOPO), «Montage» non e' lunedi (e_un_giorno()).
	 *
	 * @param string[] $w      Le parole prima della data.
	 * @param int|null $inizio Se passato, la posizione in $w da cui comincia il pezzo accanto alla data (i giorni e le
	 *                         parole di FRA_GIORNO_E_DATA): count( $w ) se accanto non c'e' niente.
	 * @return array[]
	 */
	public static function giorni_accanto( array $w, &$inizio = null ) {
		$chiavi = array_keys( self::PAROLE_GIORNO );
		usort( $chiavi, function ( $a, $b ) {
			return mb_strlen( $b ) - mb_strlen( $a );
		} );
		$out = [];
		$k   = count( $w ) - 1;
		while ( $k >= 0 && count( $out ) < 2 ) {
			if ( in_array( $w[ $k ], self::FRA_GIORNO_E_DATA, true ) ) {
				--$k;
				continue;
			}
			$trovato = false;
			foreach ( $chiavi as $c ) {
				$pezzi = explode( ' ', $c );
				$n     = count( $pezzi );
				if ( $k - $n + 1 < 0 || array_slice( $w, $k - $n + 1, $n ) !== $pezzi ) {
					continue;
				}
				$prima = $w[ $k - $n ] ?? '';
				if ( 1 === $n && isset( self::GIORNO_NON_DOPO[ $c ] ) && in_array( $prima, self::GIORNO_NON_DOPO[ $c ], true ) ) {
					continue;
				}
				$out[]   = [ 'fra' => (int) self::PAROLE_GIORNO[ $c ], 'parola' => $c ];
				$k      -= $n;
				$trovato = true;
				break;
			}
			if ( $trovato ) {
				continue;
			}
			$dow = self::settimana_in( $w, $k );
			if ( null === $dow ) {
				break;
			}
			$out[] = [ 'dow' => $dow, 'parola' => $w[ $k ] ];
			--$k;
		}
		$inizio = $k + 1;
		return $out;
	}

	/* La parola in posizione $i e' un giorno della settimana? Il suo numero (1-7) oppure null. */
	private static function settimana_in( array $w, $i ) {
		foreach ( self::nomi_ordinati() as $k ) {
			if ( 0 === strpos( $w[ $i ], $k ) && self::e_un_giorno( $w, $i, $k ) ) {
				return self::NOMI_SETTIMANA[ $k ];
			}
		}
		return null;
	}

	/**
	 * ⚠ TUTTI I GIORNI NOMINATI SENZA SCRIVERE LA DATA, non uno solo (revisione indipendente del 25 ottobre 2026):
	 * «sabato o domenica?», «mercoledi o giovedi?», «oggi o domani?», «domani o dopodomani?», «domani o il 29 ottobre?».
	 * data_nel_testo() ne sceglie uno solo (le parole piu' lunghe prima, non la prima scritta) e la riga diceva aperto o
	 * chiuso solo per quello: per l'altro il bot doveva cercare da solo in ORARI_APERTURA, ed e' la ricerca che sbagliava.
	 * Qui ci sono tutti, nell'ordine del messaggio, senza doppioni e al massimo sette, con le stesse parole e le stesse
	 * cautele di data_nel_testo() («Guten Morgen» non e' domani, «Montage» non e' lunedi, «la quinta taglia» non e'
	 * giovedi, «Black Friday» non e' il venerdi piu' vicino): i conteggi («fra 3 giorni»), oggi, domani e dopodomani, i
	 * giorni della settimana (giorno_dal_nome()) e le parti del giorno («stasera») da sole o legate a un altro giorno da
	 * «o», «e» («stasera o domani?»: seconda revisione del 25 ottobre 2026).
	 * ⚠ Un giorno della settimana scritto accanto a un conteggio o a oggi/domani che cade lo stesso giorno della
	 * settimana lo descrive e non conta da solo: «fra una settimana, sabato» e' un giorno solo.
	 * ⚠ I periodi («da lunedi a venerdi», «Monday to Friday», «dal 29 ottobre al 2 novembre», vedi CONNETTORI_PERIODO):
	 * fino a sette giorni ci sono tutti i giorni in mezzo, ognuno col suo stato. Misurato (seconda revisione): con solo il
	 * primo e l'ultimo, «Siete aperti da lunedi a venerdi?» aveva lunedi e venerdi aperti, «non contraddirla», e niente
	 * sul giovedi chiuso nel mezzo. Oltre i sette giorni restano il primo e l'ultimo e c'e' la frase di nota_periodo().
	 * ⚠ Le date scritte non ci sono (hanno lo stato nella loro riga) e nemmeno oggi, domani e dopodomani scritti subito
	 * prima di una data, che la descrivono («domani, sabato 24 ottobre»: vedi parole_senza_date()).
	 * ⚠ Con una data scritta contano solo i conteggi, oggi, domani, dopodomani, le parti del giorno legate con «o», «e», i
	 * giorni in mezzo a un periodo e i giorni della settimana legati alla data da «o», «or», «oder» (legato_a_una_data():
	 * «il 29 ottobre o sabato?», prove del 25 ottobre). Gli altri giorni della settimana no. Misurato sul corpus di 1018
	 * frasi: accanto a una data il nome del giorno la descrive quasi sempre («Vorrei venire il 13 novembre, e un venerdi?»,
	 * «am Freitag Morgen, den 30. Oktober», «il 29 ottobre, e mercoledi giusto?») e contato come il venerdi piu' vicino
	 * dava al bot un giorno che il cliente non ha chiesto; «ho chiamato stamattina, siete aperti il 29 ottobre?» chiede
	 * del 29.
	 * ⚠ Il fine settimana («weekend», «Wochenende», «fin de semana», «в выходные», «akhir pekan»: FINE_SETTIMANA) sono due
	 * giorni, sabato e domenica (fine_settimana()). Misurato (prove del 25 ottobre): «Siete aperti nel weekend?» non aveva
	 * nessun giorno e il bot cercava da solo sabato e domenica in ORARI_APERTURA.
	 * Il giorno di data_nel_testo() c'e' sempre, se non e' una data scritta, anche quando i giorni sono piu' di sette.
	 *
	 * @param string            $testo   Il messaggio del cliente.
	 * @param DateTimeImmutable $oggi    Adesso, nel fuso del sito.
	 * @param array[]           $scritte Le date scritte gia' trovate da trova() sullo stesso messaggio.
	 * @return DateTimeImmutable[]
	 */
	public static function giorni_nel_testo( $testo, DateTimeImmutable $oggi, array $scritte = [] ) {
		if ( self::troppo_lungo( $testo ) ) {
			return [];
		}
		return self::giorni_chiesti( $testo, $oggi, $scritte )['giorni'];
	}

	/*
	 * Il lavoro di giorni_nel_testo(): [ 'giorni' => DateTimeImmutable[], 'periodo' => [ primo, ultimo ] di un periodo
	 * piu' lungo di sette giorni, oppure [] ]. Ogni pezzo trovato e' [ prima parola, ultima parola, data, tipo ].
	 */
	private static function giorni_chiesti( $testo, DateTimeImmutable $oggi, array $scritte ) {
		$segnaposti = [];
		$parole     = $scritte ? self::parole_senza_date( $testo, $scritte, $segnaposti ) : self::parole_di( $testo );
		$pezzi      = [];
		foreach ( $segnaposti as $i => $d ) {
			$pezzi[] = [ $i, $i, $d, 'scritta' ];
		}
		$prese = [];
		foreach ( self::conteggi_nel_testo( $testo ) as $c ) {
			$frase   = self::parole_di( $c['frase'] );
			$i       = self::posizione( $parole, $frase );
			$pezzi[] = [ $i, $i + max( 0, count( $frase ) - 1 ), self::applica_conteggio( $c, $oggi ), 'conto' ];
			/* (DS6) le parole di un conto non sono un altro giorno: in «a week from today» «today» fa parte del conto */
			if ( $frase && array_slice( $parole, $i, count( $frase ) ) === $frase ) {
				for ( $k = $i; $k < $i + count( $frase ); $k++ ) {
					$prese[ $k ] = true;
				}
			}
		}
		foreach ( self::tutte_nelle_parole( $parole, self::PAROLE_GIORNO, $prese ) as $x ) {
			/* (DS6) «a week from tomorrow», «demain en huit»: con un conto che il file non sa fare, quel «domani» non e' il giorno chiesto */
			if ( self::coda_di_spostamento( $parole, $x[0], $x[0] + $x[2] - 1 ) ) {
				continue;
			}
			$pezzi[] = [ $x[0], $x[0] + $x[2] - 1, $oggi->modify( '+' . $x[1] . ' day' ), 'parola' ];
		}
		/* il fine settimana: i due giorni, nella stessa posizione (come i giorni della settimana, non accanto a una data scritta);
		   all'inizio di un periodo («dal weekend a martedi») un giorno solo, il primo (di domenica oggi) */
		foreach ( $scritte ? [] : self::tutte_nelle_parole( $parole, self::FINE_SETTIMANA, $prese ) as $x ) {
			$fine     = $x[0] + $x[2] - 1;
			$prossimo = 1 === $x[1] || in_array( $parole[ $x[0] - 1 ] ?? '', self::PROSSIMO, true ) || in_array( $parole[ $fine + 1 ] ?? '', self::PROSSIMO, true );
			$giorni   = self::fine_settimana( $oggi, $prossimo );
			foreach ( self::inizio_di_un_periodo( $parole, $fine ) ? [ $giorni[0] ] : $giorni as $d ) {
				$pezzi[] = [ $x[0], $fine, $d, 'weekend' ];
			}
		}
		foreach ( array_keys( $parole ) as $i ) {
			/* con una data scritta solo il giorno della settimana legato alla data da «o», «or», «oder»... */
			if ( $scritte && ! self::legato_a_una_data( $parole, $i ) ) {
				continue;
			}
			$dow = isset( $prese[ $i ] ) ? null : self::settimana_in( $parole, $i );
			$d   = ( null === $dow ) ? null : self::giorno_dal_nome( $parole, $i, $dow, $oggi );
			if ( $d && ! self::coda_di_spostamento( $parole, $i, $i ) && ! self::descrive_un_altro( $pezzi, $parole, $i, $d ) ) {
				$pezzi[] = [ $i, $i, $d, 'settimana' ];
			}
		}
		$altri = (bool) $pezzi;
		foreach ( self::tutte_nelle_parole( $parole, self::PARTI_DEL_GIORNO, $prese ) as $x ) {
			$fine = $x[0] + $x[2] - 1;
			$lega = in_array( $parole[ $x[0] - 1 ] ?? '', self::CONGIUNZIONI, true ) || in_array( $parole[ $fine + 1 ] ?? '', self::CONGIUNZIONI, true );
			if ( ! $altri || $lega ) {
				$pezzi[] = [ $x[0], $fine, $oggi->modify( '+' . $x[1] . ' day' ), 'parte' ];
			}
		}
		usort(
			$pezzi,
			function ( $a, $b ) {
				if ( $a[0] !== $b[0] ) {
					return $a[0] - $b[0];
				}
				/* i due giorni del fine settimana stanno nella stessa posizione: in ordine di data (usort di PHP 7.4 non e' stabile) */
				return ( 'weekend' === $a[3] && 'weekend' === $b[3] ) ? strcmp( $a[2]->format( 'Y-m-d' ), $b[2]->format( 'Y-m-d' ) ) : 0;
			}
		);
		$giorni  = [];
		$periodo = [];
		$quanti  = count( $pezzi );
		for ( $n = 0; $n < $quanti; $n++ ) {
			$a = $pezzi[ $n ];
			$b = $pezzi[ $n + 1 ] ?? null;
			$x = $b ? self::giorni_fra( $a[2], $b[2] ) : 0;
			/* «da venerdi al weekend»: il fine settimana dopo il venerdi, fino alla domenica, con i suoi due giorni dentro */
			if ( $b && 'weekend' === $b[3] && 'weekend' !== $a[3] && self::e_un_periodo( $parole, $a[1] + 1, $b[0] - 1 ) ) {
				$b[2] = $a[2]->modify( '+' . ( ( ( 6 - (int) $a[2]->format( 'N' ) + 7 ) % 7 ) + 1 ) . ' day' );
				$x    = self::giorni_fra( $a[2], $b[2] );
				if ( isset( $pezzi[ $n + 2 ] ) && 'weekend' === $pezzi[ $n + 2 ][3] && $pezzi[ $n + 2 ][0] === $b[0] ) {
					array_splice( $pezzi, $n + 2, 1 );
					--$quanti;
				}
			}
			/* «da lunedi a venerdi» detto di martedi: il venerdi e' quello dopo il lunedi, non quello di questa settimana */
			if ( $b && $x <= 0 && 'settimana' === $b[3] && self::e_un_periodo( $parole, $a[1] + 1, $b[0] - 1 ) ) {
				$b[2] = $b[2]->modify( '+' . ( 7 * (int) ceil( ( 1 - $x ) / 7 ) ) . ' day' );
				$x    = self::giorni_fra( $a[2], $b[2] );
			}
			if ( $b && $x > 0 && self::e_un_periodo( $parole, $a[1] + 1, $b[0] - 1 ) ) {
				if ( $x <= 6 ) {
					for ( $g = 0; $g <= $x; $g++ ) {
						$giorni[] = $a[2]->modify( '+' . $g . ' day' );
					}
				} else {
					$giorni[] = $a[2];
					$giorni[] = $b[2];
					$periodo  = $periodo ? $periodo : [ $a[2], $b[2] ];
				}
				++$n;
				continue;
			}
			$giorni[] = $a[2];
		}
		$viste = [];
		foreach ( $scritte as $x ) {
			$viste[ $x['data']->format( 'Y-m-d' ) ] = true;
		}
		$out = [];
		foreach ( $giorni as $d ) {
			$chiave = $d->format( 'Y-m-d' );
			if ( ! isset( $viste[ $chiave ] ) && count( $out ) < 7 ) {
				$viste[ $chiave ] = true;
				$out[]            = $d;
			}
		}
		/* il giorno di data_nel_testo() c'e' sempre, se non e' una data scritta e se non c'e' gia' lo stesso giorno della
		   settimana (in un periodo «da lunedi a venerdi» detto di martedi il venerdi giusto e' quello dopo il lunedi) */
		$d      = self::data_nel_testo( $testo, $oggi, $scritte );
		$stesso = false;
		foreach ( $out as $x ) {
			$stesso = $stesso || ( $d && $x->format( 'N' ) === $d->format( 'N' ) );
		}
		if ( $d && ! $stesso && ! isset( $viste[ $d->format( 'Y-m-d' ) ] ) ) {
			$out = array_merge( array_slice( $out, 0, 6 ), [ $d ] );
		}
		return [ 'giorni' => $out, 'periodo' => $periodo ];
	}

	/*
	 * Il fine settimana di cui parla il cliente: il sabato e la domenica che vengono (di sabato oggi e domani); di domenica
	 * oggi e il sabato dopo; con «prossimo» detto di sabato o di domenica, quelli della settimana dopo.
	 *
	 * @param DateTimeImmutable $oggi     Adesso, nel fuso del sito.
	 * @param bool              $prossimo «il prossimo weekend», «next weekend», «akhir pekan depan».
	 * @return DateTimeImmutable[]
	 */
	private static function fine_settimana( DateTimeImmutable $oggi, $prossimo ) {
		$n = (int) $oggi->format( 'N' );
		if ( $prossimo && $n >= 6 ) {
			$sabato = $oggi->modify( '+' . ( 13 - $n ) . ' day' );
			return [ $sabato, $sabato->modify( '+1 day' ) ];
		}
		if ( 7 === $n ) {
			return [ $oggi, $oggi->modify( '+6 day' ) ];
		}
		$sabato = $oggi->modify( '+' . ( 6 - $n ) . ' day' );
		return [ $sabato, $sabato->modify( '+1 day' ) ];
	}

	/*
	 * Le parole che legano un giorno della settimana a una data scritta come un'altra scelta: «il 29 ottobre o sabato?»,
	 * «October 29 or Saturday?», «am 29. Oktober oder am Samstag?». Mai «e»: senza accento e' anche «e'» in italiano e in
	 * portoghese («il 29 ottobre e giovedi?» chiede se il 29 e' giovedi).
	 */
	const LEGA_DATA_E_GIORNO = [ 'o', 'oppure', 'or', 'oder', 'ou', 'of', 'или', 'atau', 'and', 'und', 'et', 'y', 'en', 'и', 'dan', 'ed' ];

	/*
	 * La parola in posizione $i (fra le parole senza le date, con 'zzdatazz' al posto di ognuna) e' legata a una data da
	 * una di LEGA_DATA_E_GIORNO, prima o dopo, con in mezzo solo parole di FRA_GIORNO_E_DATA?
	 */
	private static function legato_a_una_data( array $parole, $i ) {
		foreach ( [ -1, 1 ] as $verso ) {
			$j = $i + $verso;
			while ( isset( $parole[ $j ] ) && in_array( $parole[ $j ], self::FRA_GIORNO_E_DATA, true ) ) {
				$j += $verso;
			}
			if ( ! isset( $parole[ $j ] ) || ! in_array( $parole[ $j ], self::LEGA_DATA_E_GIORNO, true ) ) {
				continue;
			}
			$j += $verso;
			while ( isset( $parole[ $j ] ) && in_array( $parole[ $j ], self::FRA_GIORNO_E_DATA, true ) ) {
				$j += $verso;
			}
			if ( isset( $parole[ $j ] ) && 'zzdatazz' === $parole[ $j ] ) {
				return true;
			}
		}
		return false;
	}

	/*
	 * Dopo la parola in posizione $fine comincia un periodo verso un giorno? Una di CONNETTORI_PERIODO e, subito dopo (al
	 * massimo una parola di FRA_GIORNO_E_DATA in mezzo), un giorno della settimana (con le cautele di e_un_giorno()) o una
	 * data scritta: «dal weekend a martedi», «weekend bis Dienstag». Non «il weekend a Milano», «a Montagnana».
	 */
	private static function inizio_di_un_periodo( array $parole, $fine ) {
		foreach ( self::CONNETTORI_PERIODO as $c ) {
			$pezzi = explode( ' ', $c );
			if ( array_slice( $parole, $fine + 1, count( $pezzi ) ) !== $pezzi ) {
				continue;
			}
			$j = $fine + 1 + count( $pezzi );
			if ( in_array( $parole[ $j ] ?? '', self::FRA_GIORNO_E_DATA, true ) ) {
				++$j;
			}
			if ( isset( $parole[ $j ] ) && ( 'zzdatazz' === $parole[ $j ] || null !== self::settimana_in( $parole, $j ) ) ) {
				return true;
			}
		}
		return false;
	}

	/* «il 31 e il 1 novembre», «il 30 e il 1 dicembre»: in un elenco il numero grande e' del mese prima solo a cavallo del mese */
	private static function a_cavallo_del_mese( $prima, $dopo ) {
		return $prima >= 25 && $dopo <= 7;
	}

	/* Quanti giorni dal primo al secondo (di calendario, senza guardare l'ora): negativo se il secondo viene prima. */
	private static function giorni_fra( DateTimeImmutable $a, DateTimeImmutable $b ) {
		$utc = new DateTimeZone( 'UTC' );
		$da  = new DateTimeImmutable( $a->format( 'Y-m-d' ), $utc );
		$al  = new DateTimeImmutable( $b->format( 'Y-m-d' ), $utc );
		return (int) $da->diff( $al )->format( '%r%a' );
	}

	/* Le parole da $da ad $a (comprese) sono proprio una di CONNETTORI_PERIODO? («a», «fino a», «tot en met») */
	private static function e_un_periodo( array $parole, $da, $a ) {
		if ( $da > $a ) {
			return false;
		}
		return in_array( implode( ' ', array_slice( $parole, $da, $a - $da + 1 ) ), self::CONNETTORI_PERIODO, true );
	}

	/*
	 * Il giorno della settimana in posizione $i descrive un conteggio o un oggi/domani/dopodomani scritto subito prima o
	 * subito dopo (al massimo una parola di FRA_GIORNO_E_DATA in mezzo) che cade lo stesso giorno della settimana?
	 * «fra una settimana, sabato», «domani, domenica». Allora non conta da solo.
	 */
	private static function descrive_un_altro( array $pezzi, array $parole, $i, DateTimeImmutable $d ) {
		foreach ( $pezzi as $x ) {
			if ( ! in_array( $x[3], [ 'conto', 'parola' ], true ) || $x[2]->format( 'N' ) !== $d->format( 'N' ) ) {
				continue;
			}
			$prima = ( $x[1] === $i - 1 ) || ( $x[1] === $i - 2 && in_array( $parole[ $i - 1 ] ?? '', self::FRA_GIORNO_E_DATA, true ) );
			$dopo  = ( $x[0] === $i + 1 ) || ( $x[0] === $i + 2 && in_array( $parole[ $i + 1 ] ?? '', self::FRA_GIORNO_E_DATA, true ) );
			if ( $prima || $dopo ) {
				return true;
			}
		}
		return false;
	}

	/*
	 * Come giorno_nelle_parole(), ma TUTTE le volte che c'e' un'espressione di $lista e non solo la prima: per ognuna
	 * [ posizione, giorni da oggi, quante parole ]. Le espressioni piu' lunghe prima e mai due volte la stessa parola
	 * («dopo domani» non e' anche «domani»): $prese segna le parole gia' usate.
	 */
	private static function tutte_nelle_parole( array $parole, array $lista, array &$prese ) {
		$chiavi = array_keys( $lista );
		usort(
			$chiavi,
			function ( $a, $b ) {
				return mb_strlen( $b ) - mb_strlen( $a );
			}
		);
		$quante = count( $parole );
		$out    = [];
		foreach ( $chiavi as $k ) {
			$pezzi = explode( ' ', $k );
			$lungo = count( $pezzi );
			for ( $i = 0; $i + $lungo <= $quante; $i++ ) {
				$libere = true;
				for ( $j = $i; $j < $i + $lungo; $j++ ) {
					$libere = $libere && ! isset( $prese[ $j ] );
				}
				if ( ! $libere ) {
					continue;
				}
				if ( $parole[ $i ] === $pezzi[0] ) {
					$uguale = ( 1 === $lungo ) || ( array_slice( $parole, $i, $lungo ) === $pezzi );
				} else {
					$uguale = ( 1 === $lungo && 0 === strpos( $parole[ $i ], $k . 'шн' ) );
				}
				$prima = ( $i > 0 ) ? $parole[ $i - 1 ] : '';
				if ( ! $uguale || ( isset( self::GIORNO_NON_DOPO[ $k ] ) && in_array( $prima, self::GIORNO_NON_DOPO[ $k ], true ) ) ) {
					continue;
				}
				for ( $j = $i; $j < $i + $lungo; $j++ ) {
					$prese[ $j ] = true;
				}
				$out[] = [ $i, (int) $lista[ $k ], $lungo ];
			}
		}
		return $out;
	}

	/*
	 * Le parole del messaggio senza le date scritte e senza i giorni scritti subito prima di una data, che la descrivono
	 * (quelli di giorni_accanto(): «domani, sabato 24 ottobre», «oggi 24 ottobre»). Al posto di ogni data c'e' una parola
	 * che non e' niente, cosi' quello che sta prima e quello che sta dopo non si attaccano; $segnaposti dice in che
	 * posizione sta ognuna e quale data e' (serve ai periodi fra due date: «dal 29 ottobre al 2 novembre»).
	 */
	private static function parole_senza_date( $testo, array $scritte, &$segnaposti = [] ) {
		$t    = self::pulisci( $testo );
		$voci = array_values( $scritte );
		usort(
			$voci,
			function ( $a, $b ) {
				return (int) $a['pos'] - (int) $b['pos'];
			}
		);
		$out        = [];
		$da         = 0;
		$segnaposti = [];
		foreach ( $voci as $x ) {
			$pos    = max( $da, (int) $x['pos'] );
			/* «24-26 dicembre»: il trattino fra due date e' un periodo («a»), come «dal 24 al 26 dicembre» */
			$tra    = trim( (string) substr( $t, $da, $pos - $da ), ' ' );
			$pezzo  = ( '-' === $tra && 'zzdatazz' === end( $out ) ) ? [ 'a' ] : self::parole_di( substr( $t, $da, $pos - $da ) );
			$inizio = count( $pezzo );
			self::giorni_accanto( $pezzo, $inizio );
			$out                        = array_merge( $out, array_slice( $pezzo, 0, $inizio ) );
			$segnaposti[ count( $out ) ] = $x['data'];
			$out[]                      = 'zzdatazz';
			$da                         = max( $pos, strlen( $t ) - strlen( (string) $x['dopo'] ) );
		}
		return array_merge( $out, self::parole_di( (string) substr( $t, $da ) ) );
	}

	/* Dove comincia nel messaggio (in parole) un pezzo di testo gia' diviso in parole: per l'ordine dei giorni. */
	private static function posizione( array $parole, array $pezzi ) {
		$n = count( $pezzi );
		for ( $i = 0; $n > 0 && $i + $n <= count( $parole ); $i++ ) {
			if ( array_slice( $parole, $i, $n ) === $pezzi ) {
				return $i;
			}
		}
		return 0;
	}
}
