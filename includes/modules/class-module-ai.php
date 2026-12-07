<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sabriel_Module_AI extends Sabriel_Module {

	const PROVIDERS = [
		'gemini' => [ 'Google Gemini', 'sabriel_gemini_api_key', 'https://aistudio.google.com/apikey' ],
		'openai' => [ 'OpenAI (ChatGPT)', 'sabriel_openai_api_key', 'https://platform.openai.com/api-keys' ],
		'claude' => [ 'Claude (Anthropic)', 'sabriel_claude_api_key', 'https://console.anthropic.com/settings/keys' ],
	];

	const MODELLI = [
		'gemini' => [
			/* Verificati il 14/10/2026 sul listino ufficiale di Google, sempre al prezzo
			   PIENO: le promozioni finiscono in giorni o mesi e il pannello resterebbe
			   sbagliato (3.8 Flash costa $0.75 / $3.75 solo fino al 31/12/2026, poi
			   $1.50 / $7.50). 3.1 Flash-Lite resta il consigliato perche' costa meno di
			   tutti (scelta confermata il 14/10/2026); Google lo spegne non prima del
			   7 maggio 2027 e indica 3.5 Flash-Lite come sostituto: prima di quella data il
			   consigliato va spostato INSIEME a DEFAULT_MODEL del provider e al valore di
			   riserva in class-sabriel-base.php.
			   Gemini 4 Argon (uscito il 13/10/2026) NON e' in elenco, ed e' una scelta presa
			   il 14/10/2026 dopo aver sistemato il ragionamento dei Gemini 3 nel provider:
			   non ha piano gratuito, Google consiglia almeno 32.768 token di uscita e attese
			   fino a 20 minuti, e le risposte lunghe arrivano a pezzi da ricucire. Non adatto
			   a una chat dal vivo. I modelli tolti stanno in MODELLI_SOSTITUITI. */
			[ 'gemini-3.1-pro-preview', 'Gemini 3.1 Pro', '$2 / $12', false ],
			[ 'gemini-3.8-flash', 'Gemini 3.8 Flash', '$1.50 / $7.50', false ],
			[ 'gemini-3.5-flash-lite', 'Gemini 3.5 Flash-Lite', '$0.30 / $2.50', false ],
			[ 'gemini-3.1-flash-lite', 'Gemini 3.1 Flash-Lite', '$0.25 / $1.50', true ],
		],
		'openai' => [
			/* Verificati il 20/11/2026 sul listino ufficiale di OpenAI. GPT-6.2 Astra e
			   GPT-6.2 Sol (usciti il 17/11/2026) hanno preso il posto di GPT-6 Astra e di
			   GPT-6.1 Sol; GPT-6.1 Terra (uscito il 26/10/2026) sta in mezzo per prezzo.
			   Tutti funzionano anche con Chat Completions, la strada che usa il plugin
			   (senza strumenti, che il plugin non usa). GPT-6.2 Astra e GPT-6.2 Sol non
			   accettano il livello di ragionamento «none»: non conta, il plugin non lo manda mai.
			   GPT-6 Luna e' il CONSIGLIATO: costa meno di tutti e la bolletta la paga il
			   proprietario con la SUA chiave. E' un modello con ragionamento, come lo era
			   GPT-5.6 Luna: temperatura e max_tokens rifiutati li corregge da solo
			   correggi_parametro_rifiutato (e se lo ricorda per il modello), lo spazio per
			   ragionare lo lascia lascia_spazio_al_ragionamento con RISERVA_RAGIONAMENTO,
			   in class-sabriel-ai-provider-openai.php. Il consigliato va cambiato INSIEME
			   a DEFAULT_MODEL del provider e al valore di riserva in class-sabriel-base.php:
			   separati, farebbero comparire «Modello personalizzato» su un sito mai toccato. */
			[ 'gpt-6.2-astra', 'GPT-6.2 Astra', '$8 / $40', false ],
			[ 'gpt-6.2-sol', 'GPT-6.2 Sol', '$2 / $10', false ],
			[ 'gpt-6.1-terra', 'GPT-6.1 Terra', '$1 / $5', false ],
			[ 'gpt-6-luna', 'GPT-6 Luna', '$0.10 / $0.50', true ],
		],
		'claude' => [
			/* Verificati l'11/11/2026 sulla pagina modelli ufficiale di Anthropic: sono
			   esattamente i quattro modelli attuali. Fable 5.2 (uscito il 09/11/2026) ha preso
			   il posto di Fable 5.1, a $8 / $40 invece di $10 / $50, con le stesse regole di
			   richiesta del 5.1: ragionamento sempre acceso e niente temperatura, quindi
			   regole_modello() del provider lo manda nella strada prudente (effort low). Haiku 5.5 (uscito il 07/10/2026) e' il
			   CONSIGLIATO al posto di Haiku 4.5: $0.10 / $0.50 per un prompt fino a 100.000
			   token, $0.50 / $2.50 oltre (il prompt del plugin resta sotto, salvo una
			   Conoscenza del sito enorme). Il consigliato va cambiato INSIEME a DEFAULT_MODEL
			   del provider e al valore di riserva in class-sabriel-base.php. Le regole su
			   temperatura e ragionamento per ogni modello stanno in regole_modello() del
			   provider. */
			[ 'claude-fable-5-2', 'Fable 5.2', '$8 / $40', false ],
			[ 'claude-opus-5-5', 'Opus 5.5', '$4 / $20', false ],
			[ 'claude-sonnet-5-5', 'Sonnet 5.5', '$2 / $10', false ],
			[ 'claude-haiku-5-5', 'Haiku 5.5', '$0.10 / $0.50', true ],
		],
	];

	/*
	 * ⚠ MODELLI TOLTI DALL'ELENCO E IL LORO SOSTITUTO CONSIGLIATO.
	 * Un modello che esce da MODELLI non sparisce dal sito di chi l'aveva scelto:
	 * il bot continua a usarlo finche' il fornitore lo tiene acceso, il menu lo
	 * mostra ancora selezionato con «non piu' in elenco» e sulle pagine del plugin
	 * compare un avviso col sostituto (avviso_modello_ritirato). L'avviso sparisce
	 * da solo appena si cambia modello; chi non l'aveva scelto non vede niente.
	 * PER IL FUTURO: ogni volta che si toglie un modello da MODELLI, qui va aggiunta
	 * la sua riga, id tolto => [ nome da mostrare, id del sostituto ]. Il sostituto
	 * deve stare in MODELLI, se no l'avviso non compare (vedi modello_ritirato()).
	 */
	const MODELLI_SOSTITUITI = [
		'gemini' => [
			'gemini-3.7-flash'       => [ 'Gemini 3.7 Flash', 'gemini-3.8-flash' ],
			'gemini-3.6-flash'       => [ 'Gemini 3.6 Flash', 'gemini-3.8-flash' ],
			'gemini-3.5-flash'       => [ 'Gemini 3.5 Flash', 'gemini-3.8-flash' ],
			'gemini-3-flash-preview' => [ 'Gemini 3 Flash', 'gemini-3.8-flash' ],
		],
		'openai' => [
			'gpt-6-astra'   => [ 'GPT-6 Astra', 'gpt-6.2-astra' ],
			'gpt-6.1-sol'   => [ 'GPT-6.1 Sol', 'gpt-6.2-sol' ],
			'gpt-6-sol'     => [ 'GPT-6 Sol', 'gpt-6.2-sol' ],
			'gpt-5.6-sol'   => [ 'GPT-5.6 Sol', 'gpt-6.2-sol' ],
			'gpt-5.6-terra' => [ 'GPT-5.6 Terra', 'gpt-6.1-terra' ],
			'gpt-5.5'       => [ 'GPT-5.5', 'gpt-6.2-sol' ],
			'gpt-5.4'       => [ 'GPT-5.4', 'gpt-6.2-sol' ],
			'gpt-5.4-mini'  => [ 'GPT-5.4 mini', 'gpt-6-luna' ],
			'gpt-5.6-luna'  => [ 'GPT-5.6 Luna', 'gpt-6-luna' ],
		],
		'claude' => [
			'claude-haiku-4-5-20251001'  => [ 'Haiku 4.5', 'claude-haiku-5-5' ],
			'claude-haiku-4-5'           => [ 'Haiku 4.5', 'claude-haiku-5-5' ],
			'claude-sonnet-4-5-20250929' => [ 'Sonnet 4.5', 'claude-sonnet-5-5' ],
			'claude-sonnet-4-5'          => [ 'Sonnet 4.5', 'claude-sonnet-5-5' ],
			'claude-fable-5-1'           => [ 'Fable 5.1', 'claude-fable-5-2' ],
			'claude-fable-5'             => [ 'Fable 5', 'claude-fable-5-2' ],
			'claude-opus-5'              => [ 'Opus 5', 'claude-opus-5-5' ],
			'claude-opus-4-8'            => [ 'Opus 4.8', 'claude-opus-5-5' ],
			'claude-sonnet-5'            => [ 'Sonnet 5', 'claude-sonnet-5-5' ],
		],
	];

	/*
	 * ⚠ OTHER MODELS THAT WORK WITH THE PLUGIN (decided with Sara on 27/11/2026).
	 * Shown ONLY when «Custom model…» is chosen in the model menu, in the «Which models can I
	 * write here?» entry under the field (AI Engine page and setup wizard, see
	 * stampa_altri_modelli()): tapping a name puts its id in the field, then you save as usual.
	 * Each row: [ exact id, name, FULL list price as in MODELLI, options ]. Options:
	 *   'nota'   => a sentence of note_altro_modello(): 'veloce', 'potente', 'anteprima';
	 *   'nuovo'  => id of the MENU model that is its newer version (for models already in
	 *               MODELLI_SOSTITUITI it is taken from there: do not repeat it);
	 *   'spegne' => retirement date announced by the provider (YYYY-MM-DD).
	 * IN: the chat models that exist today and surely work on the plugin's route (Gemini
	 * generateContent, OpenAI Chat Completions, Claude Messages) with the rules already written in
	 * the three providers, checked on the official model, pricing and deprecation pages.
	 * OUT: the models of MODELLI_FUORI, which the panel lists under the list with the reason (Sara,
	 * 27/11: «there are always particular users» who want one that is not listed). The reasons:
	 *  - 'spegne': the provider retires them within 3 MONTHS (Sara's rule, checks are periodic);
	 *  - 'approvati': reserved (Claude Mythos only for companies verified by Anthropic; the OpenAI
	 *    cyber models, Rosalind and Astra for Law only with access on request);
	 *  - 'responses': they do not go through the plugin's route (the OpenAI «pro» models and the
	 *    healthcare configurations, Responses API only);
	 *  - 'lenti': they cannot answer in time in a live chat (SECONDI_MASSIMI_TOTALI, 22 seconds):
	 *    Gemini 4 Argon (Google advises waits of up to 20 minutes) and Carbon, which thinks more;
	 *  - 'vecchi_utenti': Gemini 2.5, which Google keeps only for those who already used it;
	 *  - 'girati' and 'alias': ids that Google sends to another model (gemini-3.5-flash and
	 *    3.7-flash) and names that switch model by themselves (gemini-flash-latest, chat-latest);
	 *  - 'spenti': already retired. Voice, image and video models get a separate line.
	 * A model that gets within 3 months of its retirement moves from MODELLI_ALTRI to MODELLI_FUORI.
	 * ⚠ At EVERY «AI engine check» this list is checked again too: prices, retirement dates, new
	 * models. A model that enters MODELLI leaves this list; one that leaves MODELLI goes into
	 * MODELLI_SOSTITUITI and may stay here as a previous version. Before adding one, make sure
	 * its provider knows it: regole_modello() for Claude, ragiona_di_serie() for Gemini,
	 * correggi_parametro_rifiutato() for OpenAI.
	 */
	const MODELLI_ALTRI = [
		'gemini' => [
			[ 'gemini-4-hydrogen', 'Gemini 4 Hydrogen', '$1.50 / $7.50', [ 'nota' => 'veloce' ] ],
			[ 'gemini-4-neon', 'Gemini 4 Neon', '$3 / $15', [ 'nota' => 'potente' ] ],
			[ 'gemini-3.6-flash', 'Gemini 3.6 Flash', '$1.50 / $7.50', [] ],
			[ 'gemini-3-flash-preview', 'Gemini 3 Flash', '$0.50 / $3', [ 'nota' => 'anteprima' ] ],
		],
		'openai' => [
			[ 'gpt-6-astra', 'GPT-6 Astra', '$10 / $50', [] ],
			[ 'gpt-6.1-sol', 'GPT-6.1 Sol', '$2 / $10', [] ],
			[ 'gpt-6-sol', 'GPT-6 Sol', '$2 / $10', [] ],
			[ 'gpt-5.6-sol', 'GPT-5.6 Sol', '$5 / $30', [] ],
			[ 'gpt-5.6-terra', 'GPT-5.6 Terra', '$2 / $12', [] ],
			[ 'gpt-5.6-luna', 'GPT-5.6 Luna', '$0.20 / $1.20', [] ],
			[ 'gpt-5.5', 'GPT-5.5', '$5 / $30', [] ],
			[ 'gpt-5.4', 'GPT-5.4', '$2.50 / $15', [] ],
			[ 'gpt-5.4-mini', 'GPT-5.4 mini', '$0.75 / $4.50', [] ],
			[ 'gpt-5.2', 'GPT-5.2', '$1.75 / $14', [ 'nuovo' => 'gpt-6.2-sol' ] ],
		],
		'claude' => [
			[ 'claude-fable-5-1', 'Fable 5.1', '$10 / $50', [] ],
			[ 'claude-fable-5', 'Fable 5', '$10 / $50', [] ],
			[ 'claude-opus-5', 'Opus 5', '$5 / $25', [] ],
			[ 'claude-opus-4-8', 'Opus 4.8', '$5 / $25', [] ],
			[ 'claude-opus-4-7', 'Opus 4.7', '$5 / $25', [ 'nuovo' => 'claude-opus-5-5' ] ],
			[ 'claude-opus-4-6', 'Opus 4.6', '$5 / $25', [ 'nuovo' => 'claude-opus-5-5' ] ],
			[ 'claude-sonnet-5', 'Sonnet 5', '$2 / $10', [] ],
			[ 'claude-sonnet-4-6', 'Sonnet 4.6', '$3 / $15', [ 'nuovo' => 'claude-sonnet-5-5' ] ],
			[ 'claude-haiku-4-5', 'Haiku 4.5', '$1 / $5', [] ],
		],
	];

	/* The models left OUT of MODELLI_ALTRI, with the reason the panel writes under the list: [ names, reason, retirement
	   date YYYY-MM-DD or empty ]. The reasons are explained above MODELLI_ALTRI and in motivo_fuori(). */
	const MODELLI_FUORI = [
		'gemini' => [
			[ 'Gemini 4 Argon, Gemini 4 Carbon', 'lenti', '' ],
			[ 'Gemini 2.5 Pro, Gemini 2.5 Flash, Gemini 2.5 Flash-Lite', 'vecchi_utenti', '' ],
			[ 'Gemini 3.5 Flash, Gemini 3.7 Flash', 'girati', '' ],
			[ 'gemini-flash-latest, gemini-flash-lite-latest, gemini-pro-latest', 'alias', '' ],
		],
		'openai' => [
			[ 'GPT-5, GPT-5 mini, GPT-5 nano, o3', 'spegne', '2026-12-11' ],
			[ 'GPT-4o, GPT-4o mini, GPT-4.1, GPT-4.1 mini', 'spegne', '2027-01-14' ],
			[ 'GPT-5.1, GPT-5.4 nano', 'spegne', '2027-04-01' ],
			[ 'GPT-5.5 Pro, GPT-5.4 Pro, GPT-5.2 Pro, gpt-6.2-astra-healthcare, gpt-6.2-sol-healthcare', 'responses', '' ],
			[ 'GPT-6 Cyber, GPT-5.6 Cyber, GPT-Rosalind, Astra for Law', 'approvati', '' ],
			[ 'chat-latest', 'alias', '' ],
			[ 'o4-mini, GPT-4.5', 'spenti', '' ],
		],
		'claude' => [
			[ 'Claude Mythos 5.2, Claude Mythos 5.1, Claude Mythos 5', 'approvati', '' ],
			[ 'Opus 4.5', 'spegne', '2027-01-22' ],
			[ 'Sonnet 4.5, Opus 4.1, Opus 4, Sonnet 4', 'spenti', '' ],
		],
	];

	const LISTINI = [
		'gemini' => 'https://ai.google.dev/gemini-api/docs/pricing',
		'openai' => 'https://developers.openai.com/api/docs/pricing',
		'claude' => 'https://platform.claude.com/docs/en/about-claude/pricing',
	];

	/*
	 * Il giorno in cui i modelli e i prezzi di ogni motore sono stati controllati sul listino
	 * ufficiale, motore per motore: si aggiorna solo la data del motore controllato davvero
	 * (il 14/10/2026 tutti e tre; l'11/11/2026 Claude, con Fable 5.2 al posto di Fable 5.1).
	 * Il pannello lo scrive sotto la scelta del modello di ogni motore.
	 */
	const MODELLI_VERIFICATI_IL = [
		/* Checked again on the official price lists on 15 November 2026: models and prices are right. */
		/* Checked again on the official price lists on 20 November 2026: OpenAI gets GPT-6.2 Astra, GPT-6.2 Sol and GPT-6.1 Terra in place of GPT-6 Astra and GPT-6.1 Sol; Gemini and Claude unchanged. */
		/* Checked again on the official price lists on 25 November 2026: models and full prices are right, no new model to add.
		   Claude Sonnet 4.5 is retired on 30 November 2026: it is already among the replaced models (it goes to Sonnet 5.5). */
		/* Checked again on 27 November 2026 to build MODELLI_ALTRI, the list under «Custom model…»: menu prices unchanged
		   (Gemini 3.8 Flash keeps its full price: the discount ends on 31 December 2026). */
		/* General check on 5 December 2026: menu models and prices are right on the official price and retirement pages, no
		   new model. GPT-5.1 and GPT-5.4 nano leave MODELLI_ALTRI for MODELLI_FUORI (OpenAI retires them on 1 April 2027);
		   Sonnet 4.5, retired by Anthropic on 30 November 2026, moves among the retired models. */
		'gemini' => '2026-12-05',
		'openai' => '2026-12-05',
		'claude' => '2026-12-05',
	];

	public static function icona_provider( $slug ) {
		$loghi = [
			'gemini' => '<svg width="30" height="30" viewBox="0 0 32 32" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><rect x="7" y="7" width="18" height="18" rx="4" stroke="#1A73E8" stroke-width="2"/><rect x="12.5" y="12.5" width="7" height="7" rx="1.6" fill="#1A73E8"/><path d="M12 3v4M16 3v4M20 3v4M12 25v4M16 25v4M20 25v4M3 12h4M3 16h4M3 20h4M25 12h4M25 16h4M25 20h4" stroke="#1A73E8" stroke-width="2" stroke-linecap="round"/></svg>',
			'openai' => '<svg width="30" height="30" viewBox="0 0 32 32" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><rect x="7" y="7" width="18" height="18" rx="4" stroke="#0F9D77" stroke-width="2"/><rect x="12.5" y="12.5" width="7" height="7" rx="1.6" fill="#0F9D77"/><path d="M12 3v4M16 3v4M20 3v4M12 25v4M16 25v4M20 25v4M3 12h4M3 16h4M3 20h4M25 12h4M25 16h4M25 20h4" stroke="#0F9D77" stroke-width="2" stroke-linecap="round"/></svg>',
			'claude' => '<svg width="30" height="30" viewBox="0 0 32 32" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><rect x="7" y="7" width="18" height="18" rx="4" stroke="#D97757" stroke-width="2"/><rect x="12.5" y="12.5" width="7" height="7" rx="1.6" fill="#D97757"/><path d="M12 3v4M16 3v4M20 3v4M12 25v4M16 25v4M20 25v4M3 12h4M3 16h4M3 20h4M25 12h4M25 16h4M25 20h4" stroke="#D97757" stroke-width="2" stroke-linecap="round"/></svg>',
		];
		return $loghi[ $slug ] ?? '';
	}

	public static function modello_provider( $chiave ) {
		$map = [ 'gemini' => 'Sabriel_AI_Provider_Gemini', 'openai' => 'Sabriel_AI_Provider_OpenAI', 'claude' => 'Sabriel_AI_Provider_Claude' ];
		$cls = $map[ $chiave ] ?? '';
		return ( '' !== $cls && class_exists( $cls ) ) ? $cls::modello() : '';
	}

	/**
	 * Il modello salvato per questo motore e' uno di quelli tolti dall'elenco?
	 * Restituisce [ nome del modello tolto, id del sostituto, nome del sostituto,
	 * prezzo del sostituto ], oppure null quando il modello e' in elenco, e'
	 * scritto a mano o il sostituto non c'e' piu'. Vedi MODELLI_SOSTITUITI.
	 *
	 * @param string $chiave gemini, openai o claude.
	 * @return array|null
	 */
	public static function modello_ritirato( $chiave ) {
		if ( ! isset( self::MODELLI_SOSTITUITI[ $chiave ] ) ) {
			return null;
		}
		$sab_attuale = self::modello_provider( $chiave );
		if ( ! isset( self::MODELLI_SOSTITUITI[ $chiave ][ $sab_attuale ] ) ) {
			return null;
		}
		list( $sab_nome_vecchio, $sab_id_nuovo ) = self::MODELLI_SOSTITUITI[ $chiave ][ $sab_attuale ];
		foreach ( self::MODELLI[ $chiave ] as $sab_m ) {
			if ( $sab_m[0] === $sab_id_nuovo ) {
				return [ $sab_nome_vecchio, $sab_id_nuovo, $sab_m[1], $sab_m[2] ];
			}
		}
		return null;
	}

	/**
	 * The «Which models can I write here?» entry with the other models of MODELLI_ALTRI, under the
	 * custom model field: AI Engine page and setup wizard (class-module-settings.php). It is shown
	 * ONLY when «Custom model…» is chosen in the menu: the same scripts that show and hide the field
	 * show and hide it. Tapping a name only puts the id in the field: saving still happens only with
	 * the save button, as before. Everything goes through esc_html() and esc_attr(), even though the
	 * texts are ours.
	 *
	 * @param string $chiave   Engine: gemini, openai or claude.
	 * @param bool   $visibile True when the menu is already on «Custom model…».
	 * @return void
	 */
	public static function stampa_altri_modelli( $chiave, $visibile ) {
		$sab_righe = self::MODELLI_ALTRI[ $chiave ] ?? [];
		if ( empty( $sab_righe ) ) {
			return;
		}
		$sab_fornitore = [ 'gemini' => 'Google', 'openai' => 'OpenAI', 'claude' => 'Anthropic' ][ $chiave ] ?? '';
		$sab_nomi      = array_column( self::MODELLI[ $chiave ], 1, 0 );
		$sab_formato   = /* translators: PHP format of the long date in your language (day, month in words, year), as WordPress writes it: in Italian «j F Y», in German «j. F Y». Used only for the price date next to it: before, the site format was used, and a site installed in English wrote «Novembre 11, 2026» in Italian. */ __( 'F j, Y', 'sabriel-ai' );
		?>
		<div class="sab-model-elenco" data-provider="<?php echo esc_attr( $chiave ); ?>" style="margin-top:8px;display:<?php echo esc_attr( $visibile ? 'block' : 'none' ); ?>">
			<details>
				<summary style="cursor:pointer;color:#1461CC;font-size:12px;font-weight:600"><?php esc_html_e( 'Which models can I write here?', 'sabriel-ai' ); ?></summary>
				<p style="color:#555;font-size:11.5px;margin:8px 0 6px;line-height:1.5"><?php echo esc_html( sprintf( /* translators: 1: provider name (Google, OpenAI or Anthropic); 2: date of the check */ __( 'Other %1$s models that work with Sabriel AI, checked on %2$s. Tap a name to put it in the field, then save.', 'sabriel-ai' ), $sab_fornitore, Sabriel_Helpers::data_locale( self::MODELLI_VERIFICATI_IL[ $chiave ], $sab_formato, true ) ) ); ?></p>
				<div style="overflow-x:auto">
					<table style="width:100%;border-collapse:collapse;font-size:11.5px;line-height:1.45">
						<?php
						foreach ( $sab_righe as $sab_riga ) :
							list( $sab_id, $sab_nome, $sab_prezzo, $sab_opz ) = $sab_riga;
							?>
						<tr style="border-top:1px solid #eee">
							<td style="padding:6px 10px 6px 0;vertical-align:top;white-space:nowrap">
								<button type="button" class="sab-usa-modello" data-provider="<?php echo esc_attr( $chiave ); ?>" data-id="<?php echo esc_attr( $sab_id ); ?>" title="<?php esc_attr_e( 'Put this model in the field', 'sabriel-ai' ); ?>" style="background:none;border:0;padding:0;margin:0;color:#1461CC;font-weight:600;font-size:12px;cursor:pointer;text-align:left"><?php echo esc_html( $sab_nome ); ?></button><br>
								<code style="font-size:11px"><?php echo esc_html( $sab_id ); ?></code>
							</td>
							<td style="padding:6px 10px;vertical-align:top;white-space:nowrap"><?php echo esc_html( $sab_prezzo ); ?></td>
							<td style="padding:6px 0;vertical-align:top;color:#666"><?php echo esc_html( self::note_altro_modello( $chiave, $sab_id, $sab_opz, $sab_nomi, $sab_fornitore, $sab_formato ) ); ?></td>
						</tr>
						<?php endforeach; ?>
					</table>
				</div>
				<p style="color:#555;font-size:11.5px;font-weight:600;margin:12px 0 4px"><?php esc_html_e( 'Not in the list, and why:', 'sabriel-ai' ); ?></p>
				<ul style="margin:0 0 0 18px;padding:0;list-style:disc;color:#666;font-size:11.5px;line-height:1.5">
					<?php foreach ( self::MODELLI_FUORI[ $chiave ] ?? [] as $sab_fuori ) : ?>
					<li style="margin:0 0 3px"><strong><?php echo esc_html( $sab_fuori[0] . '.' ); ?></strong> <?php echo esc_html( self::motivo_fuori( $sab_fuori[1], $sab_fuori[2], $sab_formato ) ); ?></li>
					<?php endforeach; ?>
					<li style="margin:0 0 3px"><?php esc_html_e( 'Voice, image and video models are not for the written chat.', 'sabriel-ai' ); ?></li>
				</ul>
				<p style="color:#888;font-size:11px;margin:8px 0 0;line-height:1.5"><?php echo esc_html( sprintf( /* translators: %s: name of the «Test this key» button */ __( 'You can also write a model that is not here: the plugin uses it, but we cannot promise it works well. After saving, try it with «%s».', 'sabriel-ai' ), __( 'Test this key', 'sabriel-ai' ) ) ); ?></p>
			</details>
		</div>
		<?php
	}

	/**
	 * The notes of a MODELLI_ALTRI row, translated and joined into one text. For a model that is in
	 * MODELLI_SOSTITUITI the note says it beforehand: choosing it shows the notice with the newer
	 * model on the plugin pages (avviso_modello_ritirato()), as for whoever already had it.
	 *
	 * @param string $chiave    Engine.
	 * @param string $id        Model id.
	 * @param array  $opz       Row options.
	 * @param array  $nomi      Names of the menu models, by id.
	 * @param string $fornitore Provider name.
	 * @param string $formato   Long date format in the panel language.
	 * @return string
	 */
	private static function note_altro_modello( $chiave, $id, $opz, $nomi, $fornitore, $formato ) {
		$sab_note  = [];
		$sab_frasi = [
			'veloce'    => __( 'New Gemini 4 generation: fast, fine for a live chat.', 'sabriel-ai' ),
			'potente'   => __( 'New Gemini 4 generation: more powerful and a little slower. Paid Google plan only.', 'sabriel-ai' ),
			'anteprima' => __( 'Preview: Google may change or retire it at short notice.', 'sabriel-ai' ),
		];
		if ( isset( $opz['nota'], $sab_frasi[ $opz['nota'] ] ) ) {
			$sab_note[] = $sab_frasi[ $opz['nota'] ];
		}
		$sab_sostituito = self::MODELLI_SOSTITUITI[ $chiave ][ $id ] ?? null;
		$sab_nuovo      = $opz['nuovo'] ?? ( $sab_sostituito ? $sab_sostituito[1] : '' );
		if ( '' !== $sab_nuovo && isset( $nomi[ $sab_nuovo ] ) ) {
			if ( $sab_sostituito ) {
				$sab_note[] = sprintf( /* translators: %s: name of the newer model that is in the menu */ __( 'Previous version: if you choose it, the plugin reminds you that %s is in the menu.', 'sabriel-ai' ), $nomi[ $sab_nuovo ] );
			} else {
				$sab_note[] = sprintf( /* translators: %s: name of the newer model that is in the menu */ __( 'Previous version: %s is in the menu.', 'sabriel-ai' ), $nomi[ $sab_nuovo ] );
			}
		}
		if ( ! empty( $opz['spegne'] ) ) {
			$sab_note[] = sprintf( /* translators: 1: provider name; 2: date the provider retires the model */ __( '%1$s retires it on %2$s.', 'sabriel-ai' ), $fornitore, Sabriel_Helpers::data_locale( $opz['spegne'], $formato, true ) );
		}
		return implode( ' ', $sab_note );
	}

	/**
	 * The reason of a MODELLI_FUORI row, translated. With 'spegne' the date comes out in the long
	 * format of the panel language, like the price list date; an unknown reason writes nothing.
	 *
	 * @param string $motivo  Reason key.
	 * @param string $data    Retirement date (YYYY-MM-DD) or empty.
	 * @param string $formato Long date format in the panel language.
	 * @return string
	 */
	private static function motivo_fuori( $motivo, $data, $formato ) {
		switch ( $motivo ) {
			case 'lenti':
				return __( 'They think for a long time: in a live chat they may not answer in time.', 'sabriel-ai' );
			case 'vecchi_utenti':
				return __( 'Google keeps them only for those who already used them.', 'sabriel-ai' );
			case 'girati':
				return __( 'Google sends them to another model by itself.', 'sabriel-ai' );
			case 'alias':
				return __( 'The model behind the name changes by itself, without notice.', 'sabriel-ai' );
			case 'spegne':
				return sprintf( /* translators: %s: date the provider retires those models */ __( 'Retirement date: %s.', 'sabriel-ai' ), Sabriel_Helpers::data_locale( $data, $formato, true ) );
			case 'responses':
				return __( 'They only work through another OpenAI route (Responses API), which the plugin does not use.', 'sabriel-ai' );
			case 'approvati':
				return __( 'Only with access approved by the provider.', 'sabriel-ai' );
			case 'spenti':
				return __( 'Already retired by the provider.', 'sabriel-ai' );
		}
		return '';
	}

	/**
	 * Avviso quando il bot usa un modello tolto dall'elenco. Solo per chi puo'
	 * cambiare le impostazioni, solo sulle pagine di Sabriel AI e solo per il
	 * motore attivo: sparisce da solo appena si sceglie un altro modello.
	 */
	public function avviso_modello_ritirato() {
		if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'get_current_screen' ) ) {
			return;
		}
		$sab_schermata = get_current_screen();
		if ( ! $sab_schermata || false === strpos( (string) $sab_schermata->id, 'sabriel-ai' ) ) {
			return;
		}
		$sab_motore = (string) Sabriel_Base::get( 'ai_provider', 'gemini' );
		$sab_r      = self::modello_ritirato( $sab_motore );
		if ( null === $sab_r ) {
			return;
		}
		$sab_fornitore = [ 'gemini' => 'Google', 'openai' => 'OpenAI', 'claude' => 'Anthropic' ][ $sab_motore ];
		printf(
			'<div class="notice notice-warning sab-avviso"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
			esc_html(
				sprintf(
					/* translators: 1: model removed from the list; 2: recommended replacement; 3: price of the replacement; 4: provider name */
					__( 'The model «%1$s» your bot is using is no longer in the list of recommended models: we recommend «%2$s» instead (%3$s per 1M tokens, input / output). Your model keeps working as long as %4$s keeps it active.', 'sabriel-ai' ),
					$sab_r[0],
					$sab_r[2],
					$sab_r[3],
					$sab_fornitore
				)
			),
			esc_url( admin_url( 'admin.php?page=sabriel-ai-motore' ) ),
			esc_html(
				sprintf(
					/* translators: %s: name of the AI Engine page in the menu */
					__( 'Change it in «%s»', 'sabriel-ai' ),
					__( 'AI Engine', 'sabriel-ai' )
				)
			)
		);
	}

	public function get_id() {
		return 'ai';
	}

	public function register_hooks() {

		add_action( 'admin_menu', [ $this, 'add_submenu' ], 15 );
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
		add_action( 'admin_notices', [ $this, 'avviso_modello_ritirato' ] );
	}

	public function add_submenu() {
		add_submenu_page(
			'sabriel-ai',
			__( 'AI Engine', 'sabriel-ai' ),
			__( 'AI Engine', 'sabriel-ai' ),
			'manage_options',
			'sabriel-ai-motore',
			[ $this, 'render_page' ]
		);
	}

	/**
	 * Prefixes each service has used for its keys. Only a hint, never a rule:
	 * providers rebrand their key format whenever they like. Google moved from
	 * 'AIza' (standard keys) to 'AQ.' (auth keys) during 2026 and is phasing the
	 * standard keys out (official page, October 2026: no end date announced yet).
	 * Anything not listed here is treated as valid, so a new format can never
	 * lock anyone out.
	 */
	const FIRME_CHIAVI = [
		'gemini' => [ 'AIza', 'AQ.', 'IQ.' ],
		'claude' => [ 'sk-ant-' ],
		'openai' => [ 'sk-' ],
	];

	/**
	 * The key has the shape of an API key: at least 20 characters, only the ones the providers really use
	 * (no spaces, quotes or line breaks).
	 *
	 * @param string $chiave Key to check.
	 * @return bool
	 */
	public static function forma_chiave_valida( $chiave ) {
		$chiave = trim( (string) $chiave );

		if ( strlen( $chiave ) < 20 ) {
			return false;
		}

		return 1 === preg_match( '#^[A-Za-z0-9._~+/=:-]+$#', $chiave );
	}

	/**
	 * Recognises which service a key belongs to from its prefix.
	 * Returns '' when the shape is unknown: an unrecognised key is
	 * accepted rather than blocked.
	 */
	public static function provider_dalla_chiave( $chiave ) {
		$chiave = trim( (string) $chiave );
		if ( '' === $chiave ) {
			return '';
		}

		$sab_trovato = '';
		$sab_lunghezza = 0;
		foreach ( self::FIRME_CHIAVI as $sab_prov => $sab_prefissi ) {
			foreach ( $sab_prefissi as $sab_pre ) {
				// Il prefisso piu' lungo vince: 'sk-ant-' batte 'sk-'.
				if ( 0 === strpos( $chiave, $sab_pre ) && strlen( $sab_pre ) > $sab_lunghezza ) {
					$sab_trovato   = $sab_prov;
					$sab_lunghezza = strlen( $sab_pre );
				}
			}
		}
		return $sab_trovato;
	}

	/**
	 * Says whether this key already belongs to a different engine.
	 * The comparison is on the key itself, not on its shape, so it keeps
	 * working whatever prefix a provider adopts next.
	 *
	 * @param string $chiave    the key being saved.
	 * @param string $provider  the engine whose field it arrived in.
	 * @param array  $inviate   every key submitted in this same save.
	 * @param string $scelto    the engine currently selected in the form.
	 * @return string the other engine's code, or '' when the key is fine.
	 * ⚠ Public because the setup wizard (class-module-settings.php) uses it too:
	 * it has the same three boxes in the same form, so the same problem. A
	 * second hand-written copy in there would drift from this one: do NOT
	 * duplicate it.
	 */
	public static function chiave_di_un_altro( $chiave, $provider, $inviate, $scelto ) {

		/*
		 * 1) La firma della chiave va per prima. Non cambia la decisione (la chiave
		 * viene comunque scartata da uno dei tre controlli), ma cambia il NOME che
		 * finisce nel messaggio, che e' tutto il valore dell'avviso.
		 */
		$sab_firma = self::provider_dalla_chiave( $chiave );
		if ( '' !== $sab_firma && $sab_firma !== $provider ) {
			return $sab_firma;
		}

		// 2) Identica a una chiave gia' salvata su un altro motore.
		foreach ( self::PROVIDERS as $sab_altro => $sab_info ) {
			if ( $sab_altro === $provider ) {
				continue;
			}
			$sab_salvata = (string) Sabriel_Crypto::decrypt( get_option( $sab_info[1], '' ) );
			if ( '' !== $sab_salvata && hash_equals( $sab_salvata, $chiave ) ) {
				return $sab_altro;
			}
		}

		/*
		 * 3) Identica a un'altra casella di questo stesso salvataggio: il motore
		 * SELEZIONATO ha la precedenza, e' quello su cui stava lavorando.
		 */
		if ( $provider !== $scelto && isset( $inviate[ $scelto ] ) && '' !== $inviate[ $scelto ]
			&& hash_equals( $inviate[ $scelto ], $chiave ) ) {
			return $scelto;
		}
		foreach ( self::PROVIDERS as $sab_altro => $sab_info ) {
			if ( $sab_altro === $provider ) {
				continue;
			}
			if ( isset( $inviate[ $sab_altro ] ) && '' !== $inviate[ $sab_altro ]
				&& hash_equals( $inviate[ $sab_altro ], $chiave ) && $provider !== $scelto ) {
				return $sab_altro;
			}
		}

		return '';
	}

	/**
	 * The warning shown when a custom model ID is refused because it contains
	 * characters that model IDs never have.
	 *
	 * ⚠ Public because the setup wizard (class-module-settings.php) refuses the
	 * same IDs in the same way: one sentence in one place, so the two pages cannot
	 * drift apart.
	 *
	 * @param string $provider The engine code (gemini, openai, claude).
	 * @param string $modello  The ID typed by the user, already sanitized.
	 * @return string
	 */
	public static function avviso_modello_scartato( $provider, $modello ) {
		return sprintf(
			/* translators: 1: name of the AI engine; 2: model ID typed by the user */
			__( 'The custom model for %1$s was not saved: «%2$s» contains characters that model IDs never have (only letters, digits, dot, hyphen and underscore are allowed). The previous one is still in place.', 'sabriel-ai' ),
			isset( self::PROVIDERS[ $provider ] ) ? self::PROVIDERS[ $provider ][0] : $provider,
			$modello
		);
	}

	public static function provider_attivo() {
		$scelto = Sabriel_Base::get( 'ai_provider', 'gemini' );
		return array_key_exists( $scelto, self::PROVIDERS ) ? $scelto : 'gemini';
	}

	public static function motore_legge_pdf() {
		$classi = [
			'gemini' => 'Sabriel_AI_Provider_Gemini',
			'openai' => 'Sabriel_AI_Provider_OpenAI',
			'claude' => 'Sabriel_AI_Provider_Claude',
		];
		$classe = $classi[ self::provider_attivo() ] ?? '';

		if ( '' === $classe || ! class_exists( $classe ) ) {
			return true;
		}
		return (bool) call_user_func( [ $classe, 'legge_pdf' ] );
	}

	public function register_routes() {
		register_rest_route( 'sabriel/v1', '/ai/test-key/(?P<provider>gemini|openai|claude)', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'rest_test_key' ],
			'permission_callback' => function () { return current_user_can( 'manage_options' ); },
		] );
		register_rest_route( 'sabriel/v1', '/ai/remove-key/(?P<provider>gemini|openai|claude)', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'rest_remove_key' ],
			'permission_callback' => function () { return current_user_can( 'manage_options' ); },
		] );
	}

	public function rest_remove_key( WP_REST_Request $req ) {
		$provider = $req['provider'];
		delete_option( self::PROVIDERS[ $provider ][1] );
		if ( self::provider_attivo() === $provider && ! get_option( self::PROVIDERS[ $provider ][1] ) ) {

			$fallback = $provider;
			foreach ( self::PROVIDERS as $sab_codice => $sab_info ) {
				/* (audit November 2026, AD5) Only a key that can really be read counts: one left unreadable after moving
				   the site or a change of the WordPress security keys is «something» in the database, but the bot does not
				   answer with it (and the widget disappears: motore_configurato() is false). */
				if ( $sab_codice !== $provider && '' !== Sabriel_Crypto::decrypt( (string) get_option( $sab_info[1], '' ) ) ) {
					$fallback = $sab_codice;
					break;
				}
			}
			Sabriel_Base::update( 'ai_provider', $fallback );
		}
		return new WP_REST_Response( [ 'ok' => true ], 200 );
	}

	public function rest_test_key( WP_REST_Request $req ) {
		$provider = $req['provider'];
		$apikey   = Sabriel_Crypto::decrypt( get_option( self::PROVIDERS[ $provider ][1], '' ) );
		if ( ! $apikey ) {
			return new WP_REST_Response( [ 'ok' => false, 'error' => __( 'No key saved.', 'sabriel-ai' ) ], 200 );
		}

		/*
		 * Tutti e tre i motori si provano sulla STESSA strada della chat: stessa
		 * richiesta, stessi ritocchi per il modello scelto, stesso tempo massimo.
		 * Prima Gemini aveva una richiesta scritta a parte che aspettava 15 secondi
		 * invece di 22: con la chiave gratuita, lenta, il test diceva che non andava
		 * mentre la chat funzionava. Se il motore rifiuta, «dettaglio» porta il motivo
		 * vero (credito, limiti del piano, modello non incluso): lo legge solo
		 * l'amministratore qui, al visitatore della chat resta il messaggio generico.
		 */
		if ( 'gemini' === $provider ) {
			$sab_motore = new Sabriel_AI_Provider_Gemini();
		} elseif ( 'openai' === $provider ) {
			$sab_motore = new Sabriel_AI_Provider_OpenAI();
		} else {
			$sab_motore = new Sabriel_AI_Provider_Claude();
		}
		/* The last error as it was before the test: it tells the page whether the test
		   closed it (see below). */
		$sab_prima = Sabriel_AI_Provider::ultimo_errore();
		/* The test does not go into the record of the last engine error: its result is
		   shown right here, next to the button. When it succeeds, it closes the open error
		   of this engine or of the engine selected now. «finally»: the mark is removed
		   whatever happens to the test. */
		Sabriel_AI_Provider::segna_prova_chiave( true );
		try {
			$sab_prova = $sab_motore->generate(
				'rispondi solo con: ok',
				[ [ 'role' => 'user', 'parts' => [ [ 'text' => 'ok' ] ] ] ],
				[ 'maxOutputTokens' => 16 ]
			);
		} finally {
			Sabriel_AI_Provider::segna_prova_chiave( false );
		}
		/* (audit November 2026, AD8) «✓ Works» only when some text came back. A good answer with no text (empty or
		   stopped by the provider's filters) means the key is there and works, but the bot would not answer like this:
		   it is said in amber next to the button, and the open error is not closed (see annota_esito()). */
		if ( ! empty( $sab_prova['ok'] ) && '' === trim( Sabriel_AI_Provider::extract_text( isset( $sab_prova['data'] ) ? $sab_prova['data'] : null ) ) ) {
			return new WP_REST_Response(
				[
					'ok'     => false,
					'avviso' => true,
					'error'  => sprintf(
						/* translators: %s: name of the AI engine, e.g. Google Gemini */
						__( 'The key works, but %s answered with no text (an empty answer or one stopped by its filters). Try again in a moment; if it happens again, choose another model.', 'sabriel-ai' ),
						Sabriel_AI_Provider::nome_motore( $provider )
					),
				],
				200
			);
		}
		if ( ! empty( $sab_prova['ok'] ) ) {
			/* «chiuso»: this test closed the last error. The page then reloads by itself
			   (see the button script), so the box at the top and the red dot of the menu
			   show the new state right away, written by the server in the panel language. */
			$sab_dopo = Sabriel_AI_Provider::ultimo_errore();
			return new WP_REST_Response(
				[
					'ok'     => true,
					'chiuso' => null !== $sab_prima && 0 === $sab_prima['risolto'] && null !== $sab_dopo && $sab_dopo['risolto'] > 0,
				],
				200
			);
		}
		$sab_errore = '';
		foreach ( [ 'dettaglio', 'error' ] as $sab_campo ) {
			if ( '' === $sab_errore && isset( $sab_prova[ $sab_campo ] ) && is_scalar( $sab_prova[ $sab_campo ] ) ) {
				$sab_errore = (string) $sab_prova[ $sab_campo ];
			}
		}
		/* (audit November 2026, AD8) The invalid response has code 502 too, but the connection worked. */
		if ( '' !== $sab_errore && 502 === ( $sab_prova['http_status'] ?? 0 ) && empty( $sab_prova['risposta_non_valida'] ) ) {
			$sab_errore = sprintf(
				/* translators: %s: connection error message */
				__( 'Connection failed: %s', 'sabriel-ai' ),
				$sab_errore
			);
		}
		return new WP_REST_Response( [
			'ok'    => false,
			'error' => '' !== $sab_errore ? $sab_errore : __( 'Doesn\'t work', 'sabriel-ai' ),
		], 200 );
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Access denied', 'sabriel-ai' ) );
		}
		$msg                 = '';
		$sab_chiavi_scartate = [];

		if ( Sabriel_Helpers::e_una_post() && isset( $_POST['sab_ai_nonce'] ) && check_admin_referer( 'sab_ai_action', 'sab_ai_nonce' ) ) {
			$provider = sanitize_text_field( wp_unslash( $_POST['ai_provider'] ?? 'gemini' ) );
			if ( array_key_exists( $provider, self::PROVIDERS ) ) {
				Sabriel_Base::update( 'ai_provider', $provider );
			}
			/*
			 * I tre campi chiave sono password dentro lo stesso form: il gestore
			 * password del browser puo' riempire quelli nascosti con una chiave
			 * gia' salvata, e cosi' un motore si ritrova la chiave di un altro.
			 * Raccogliamo tutto prima, poi scartiamo quello che non torna.
			 */
			$sab_inviate = [];
			foreach ( self::PROVIDERS as $sab_pk => $sab_pinfo ) {
				$sab_grezzo             = wp_unslash( $_POST[ $sab_pinfo[1] ] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized on the very next line.
				$sab_inviate[ $sab_pk ] = is_scalar( $sab_grezzo ) ? trim( sanitize_text_field( (string) $sab_grezzo ) ) : '';
			}

			foreach ( self::PROVIDERS as $sab_prov_campo => $info ) {
				$valore_nuovo = $sab_inviate[ $sab_prov_campo ];
				if ( '' === $valore_nuovo ) {
					/* (audit SG1) Field left empty: the saved key stays. If it sits in the database in
					   plain text (saved while OpenSSL was missing, or by an old version) and this server
					   can encrypt, it is encrypted now: System status says «it will encrypt itself on the
					   next save from AI Engine», and before nothing did it. A key already encrypted, an
					   unreadable one and a missing one are not touched. */
					$sab_gia_salvata = (string) get_option( $info[1], '' );
					if ( '' !== $sab_gia_salvata && 0 !== strpos( $sab_gia_salvata, 'sabc1:' ) && Sabriel_Crypto::cifratura_disponibile() ) {
						$sab_ora_cifrata = Sabriel_Crypto::encrypt( $sab_gia_salvata );
						if ( Sabriel_Crypto::ultima_cifratura_riuscita() && 0 === strpos( $sab_ora_cifrata, 'sabc1:' ) ) {
							update_option( $info[1], $sab_ora_cifrata, false );
						}
					}
					continue;
				}

				if ( ! self::forma_chiave_valida( $valore_nuovo ) ) {
					$sab_chiavi_scartate[] = sprintf(
						/* translators: %s: name of the engine whose field the key was pasted into */
						__( 'The key in the %s field does not look like an API key: it is too short or contains characters that keys never use, so it was not saved. Check that you copied it in full, with no spaces or line breaks.', 'sabriel-ai' ),
						$info[0]
					);
					continue;
				}

				$sab_altro = self::chiave_di_un_altro( $valore_nuovo, $sab_prov_campo, $sab_inviate, $provider );
				if ( '' !== $sab_altro ) {
					$sab_chiavi_scartate[] = sprintf(
						/* translators: 1: name of the engine whose field was filled in; 2: name of the engine the key actually belongs to */
						__( 'The key in the %1$s field belongs to %2$s, so it was not saved. Each engine needs its own key: check you pasted it into the right box.', 'sabriel-ai' ),
						$info[0],
						self::PROVIDERS[ $sab_altro ][0]
					);
					continue;
				}

				update_option( $info[1], Sabriel_Crypto::encrypt( $valore_nuovo ), false );
				if ( ! Sabriel_Crypto::ultima_cifratura_riuscita() ) {
					$sab_in_chiaro = true;
				}
			}

			foreach ( self::PROVIDERS as $chiave => $info_p ) {
				$scelta = sanitize_text_field( wp_unslash( $_POST[ 'ai_model_' . $chiave ] ?? '' ) );
				if ( '__custom__' === $scelta ) {
					$scelta = sanitize_text_field( wp_unslash( $_POST[ 'ai_model_' . $chiave . '_custom' ] ?? '' ) );
				}
				$scelta = trim( $scelta );
				if ( '' === $scelta ) {
					continue;
				}
				/*
				 * The same filter the bot applies when it calls the engine, brought
				 * forward to saving: an ID with characters that model IDs never have is
				 * refused. It used to be refused in SILENCE, with «AI Engine saved.» on
				 * top and the previous model still there: now the owner is told why.
				 */
				if ( ! preg_match( '/^[A-Za-z0-9._-]+$/', $scelta ) ) {
					$sab_chiavi_scartate[] = self::avviso_modello_scartato( $chiave, $scelta );
					continue;
				}
				Sabriel_Base::update( 'ai_model_' . $chiave, $scelta );
			}
			if ( ! empty( $sab_in_chiaro ) ) {
				$sab_chiavi_scartate[] = Sabriel_Crypto::avviso_chiave_in_chiaro();
			}
			$msg = __( 'AI Engine saved.', 'sabriel-ai' );
		}

		$provider_attivo = self::provider_attivo();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'AI Engine', 'sabriel-ai' ); ?></h1>
			<p style="color:#666;max-width:640px"><?php esc_html_e( 'Choose which AI powers the bot\'s replies and enter its key. You can save several keys at once and switch engine whenever you like: the widget on your site keeps working exactly the same, whichever engine you pick.', 'sabriel-ai' ); ?></p>

			<?php if ( $msg ) : ?>
				<div style="background:#eff9f0;border:1.5px solid #86d29a;color:#1a7d3a;padding:12px 18px;border-radius:8px;margin:16px 0;max-width:640px"><?php echo esc_html( $msg ); ?></div>
			<?php endif; ?>
			<?php foreach ( $sab_chiavi_scartate as $sab_avviso ) : ?>
				<div style="background:#fef2f2;border:1.5px solid #f0a5a5;color:#b91c1c;padding:12px 18px;border-radius:8px;margin:16px 0;max-width:640px"><?php echo esc_html( $sab_avviso ); ?></div>
			<?php endforeach; ?>
			<?php $this->riquadro_ultimo_errore(); ?>

			<form method="post" style="max-width:640px;background:#fff;border:1px solid #e5e5e5;border-radius:10px;padding:24px;margin-top:16px">
				<?php wp_nonce_field( 'sab_ai_action', 'sab_ai_nonce' ); ?>

				<h2 style="font-size:15px;margin:0 0 4px"><?php esc_html_e( 'Choose the engine', 'sabriel-ai' ); ?></h2>
				<p style="color:#888;font-size:12px;margin:0 0 14px"><?php esc_html_e( 'The engine that answers customers in chat. It uses YOUR API key for that service: you pay for and manage it.', 'sabriel-ai' ); ?></p>

				<?php

				$sab_stato = [];
				foreach ( self::PROVIDERS as $pk => $pinfo ) {
					$graw              = get_option( $pinfo[1], '' );
					$gdec              = class_exists( 'Sabriel_Crypto' ) ? Sabriel_Crypto::decrypt( $graw ) : $graw;
					$sab_stato[ $pk ]  = [ 'presente' => ( '' !== (string) $graw ), 'leggibile' => ( '' !== (string) $gdec ) ];
				}
				?>
				<div class="sab-ai-cards" style="display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:6px">
					<?php foreach ( self::PROVIDERS as $chiave => $info ) :
						$card_attiva = ( $provider_attivo === $chiave );
						$card_chiave = $sab_stato[ $chiave ]['leggibile'];
					?>
					<label class="sab-ai-card" data-card="<?php echo esc_attr( $chiave ); ?>" data-haskey="<?php echo esc_attr( $card_chiave ? '1' : '0' ); ?>" style="position:relative;cursor:pointer;border:2px solid <?php echo esc_attr( $card_attiva ? '#1461CC' : '#e5e5e5' ); ?>;border-radius:12px;padding:16px 10px 13px;text-align:center;background:#fff;transition:border-color .15s,box-shadow .15s">
						<input type="radio" name="ai_provider" value="<?php echo esc_attr( $chiave ); ?>" <?php checked( $card_attiva ); ?> class="sab-ai-radio" style="position:absolute;opacity:0;width:0;height:0;pointer-events:none">
						<span style="display:flex;width:38px;height:38px;margin:0 auto 9px;align-items:center;justify-content:center"><?php Sabriel_Base::stampa( self::icona_provider( $chiave ) ); ?></span>
						<span style="display:block;font-size:13px;font-weight:600;color:#222;line-height:1.2"><?php echo esc_html( $info[0] ); ?></span>
						<span class="sab-ai-card-stato" data-card-stato="<?php echo esc_attr( $chiave ); ?>" style="display:block;font-size:10.5px;margin-top:5px;font-weight:600;color:<?php echo esc_attr( $card_attiva ? ( $card_chiave ? '#1461CC' : '#b45309' ) : ( $card_chiave ? '#1a7d3a' : '#9a9a9a' ) ); ?>">
							<?php
							if ( $card_attiva && $card_chiave ) {
								esc_html_e( '● active', 'sabriel-ai' );
							} elseif ( $card_attiva ) {
								esc_html_e( '● selected', 'sabriel-ai' );
							} elseif ( $card_chiave ) {
								esc_html_e( '✓ key saved', 'sabriel-ai' );
							} else {
								esc_html_e( 'tap to choose', 'sabriel-ai' );
							}
							?>
						</span>
					</label>
					<?php endforeach; ?>
				</div>
				<p style="color:#aaa;font-size:11px;margin:0 0 8px"><?php esc_html_e( 'The engine with the blue border is the active one. Tap another card to change it.', 'sabriel-ai' ); ?></p>

				<h2 style="font-size:14px;margin:22px 0 6px;border-top:1px solid #eee;padding-top:18px"><?php esc_html_e( 'Model and key', 'sabriel-ai' ); ?></h2>
				<p style="color:#888;font-size:12px;margin:0 0 14px"><?php esc_html_e( 'Settings for the engine selected above. The key is stored encrypted, never in plain text; leave the field empty to keep the one already saved.', 'sabriel-ai' ); ?></p>

				<?php foreach ( self::PROVIDERS as $chiave => $info ) :
					list( $nome, $campo, $url_chiave ) = $info;
					$presente        = $sab_stato[ $chiave ]['presente'];
					$leggibile       = $sab_stato[ $chiave ]['leggibile'];
					$pannello_attivo = ( $provider_attivo === $chiave );
				?>
				<div class="sab-ai-pannello" data-panel="<?php echo esc_attr( $chiave ); ?>" style="margin-bottom:8px;padding:16px;background:#fafafa;border-radius:10px;border:1px solid #eee;display:<?php echo esc_attr( $pannello_attivo ? 'block' : 'none' ); ?>">
					<label style="font-weight:600;font-size:13px;display:flex;align-items:center;gap:8px;margin-bottom:8px">
						<?php echo esc_html( $nome ); ?>
						<?php

						if ( $leggibile ) {
							$sab_testo_badge = __( 'Key saved', 'sabriel-ai' );
						} elseif ( $presente ) {
							$sab_testo_badge = __( 'Key unreadable', 'sabriel-ai' );
						} else {
							$sab_testo_badge = __( 'No key', 'sabriel-ai' );
						}
						Sabriel_Base::stampa( $this->badge( $leggibile, $sab_testo_badge ));
						?>
					</label>
					<?php if ( $presente && ! $leggibile ) : ?>
						<p style="color:#b45309;font-size:11.5px;margin:0 0 8px"><?php esc_html_e( 'The saved key can no longer be decrypted (usually after changing the security keys in wp-config.php or migrating the site). Re-enter it below to make it work again.', 'sabriel-ai' ); ?></p>
					<?php endif; ?>
					<?php

					$sab_classe_prov = [ 'gemini' => 'Sabriel_AI_Provider_Gemini', 'openai' => 'Sabriel_AI_Provider_OpenAI', 'claude' => 'Sabriel_AI_Provider_Claude' ][ $chiave ] ?? '';
					$sab_prov_pdf    = ( '' === $sab_classe_prov || ! class_exists( $sab_classe_prov ) ) ? true : (bool) call_user_func( [ $sab_classe_prov, 'legge_pdf' ] );
					?>
					<?php if ( ! $sab_prov_pdf ) : ?>
						<p style="background:#fffbeb;border:1px solid #f59e0b;color:#92400e;font-size:11.5px;padding:9px 12px;border-radius:6px;margin:0 0 10px;line-height:1.5">
							<strong><?php esc_html_e( 'Note:', 'sabriel-ai' ); ?></strong>
							<?php esc_html_e( 'this engine can\'t read the PDFs customers attach in chat, only images. If you choose it, the paperclip button stops offering PDFs on its own and the bot no longer promises to read them: if a customer has one, they\'re asked to paste the text instead. The other engines do read PDFs.', 'sabriel-ai' ); ?>
						</p>
					<?php endif; ?>
					<input type="password" class="sab-api-key" id="sab-key-<?php echo esc_attr( $chiave ); ?>" name="<?php echo esc_attr( $campo ); ?>" placeholder="<?php echo $presente ? esc_attr__( '•••••••••••••••••••• (leave empty to keep it unchanged)', 'sabriel-ai' ) : esc_attr__( 'Paste your API key here', 'sabriel-ai' ); ?>" style="width:100%;padding:8px 10px;border:1px solid #ccc;border-radius:6px;box-sizing:border-box;font-family:monospace;font-size:12.5px" autocomplete="new-password" autocorrect="off" autocapitalize="off" spellcheck="false" data-lpignore="true" data-1p-ignore data-form-type="other">
					<div style="display:flex;align-items:center;gap:12px;margin-top:8px;flex-wrap:wrap">
						<a href="<?php echo esc_url( $url_chiave ); ?>" target="_blank" rel="noopener" style="font-size:11.5px;color:#1461CC"><?php esc_html_e( 'Where do I find the key →', 'sabriel-ai' ); ?></a>
						<?php if ( $presente ) : ?>
						<button type="button" class="button sab-test-key-btn" data-provider="<?php echo esc_attr( $chiave ); ?>" style="font-size:11.5px;padding:2px 10px;height:auto"><?php esc_html_e( 'Test this key', 'sabriel-ai' ); ?></button>
						<button type="button" class="button sab-remove-key-btn" data-provider="<?php echo esc_attr( $chiave ); ?>" style="font-size:11.5px;padding:2px 10px;height:auto;color:#b91c1c;border-color:#f0c4c4"><?php esc_html_e( 'Remove key', 'sabriel-ai' ); ?></button>
						<span class="sab-test-key-result" data-provider-result="<?php echo esc_attr( $chiave ); ?>" style="font-size:11.5px;font-weight:600"></span>
						<?php endif; ?>
					</div>
					<?php
					$modello_corr = self::modello_provider( $chiave );
					$lista_mod    = self::MODELLI[ $chiave ];
					$ids_mod      = array_column( $lista_mod, 0 );
					$ritirato     = self::MODELLI_SOSTITUITI[ $chiave ][ $modello_corr ] ?? null;
					$is_custom    = ! $ritirato && ! in_array( $modello_corr, $ids_mod, true );
					?>
					<div style="margin-top:14px;border-top:1px dashed #e3e3e3;padding-top:12px">
						<label style="font-weight:600;font-size:12.5px;display:block;margin-bottom:6px"><?php esc_html_e( 'Model', 'sabriel-ai' ); ?></label>
						<select name="ai_model_<?php echo esc_attr( $chiave ); ?>" class="sab-model-select" data-provider="<?php echo esc_attr( $chiave ); ?>" style="width:100%;padding:8px 10px;border:1px solid #ccc;border-radius:6px;box-sizing:border-box;font-size:12.5px;background:#fff">
							<?php foreach ( $lista_mod as $m ) :
								list( $mid, $mlabel, $mprice, $mreco ) = $m;
								$suffisso = $mreco ? ' · ' . __( 'recommended', 'sabriel-ai' ) : '';
							?>
							<option value="<?php echo esc_attr( $mid ); ?>" <?php selected( ! $is_custom && $modello_corr === $mid ); ?>><?php echo esc_html( $mlabel . ': ' . $mprice . ' ' . __( 'per 1M tokens', 'sabriel-ai' ) . $suffisso ); ?></option>
							<?php endforeach; ?>
							<?php if ( $ritirato ) : ?>
							<option value="<?php echo esc_attr( $modello_corr ); ?>" selected="selected"><?php echo esc_html( sprintf( /* translators: %s: name of the model removed from the list */ __( '%s (no longer in the list)', 'sabriel-ai' ), $ritirato[0] ) ); ?></option>
							<?php endif; ?>
							<option value="__custom__" <?php selected( $is_custom ); ?>><?php esc_html_e( 'Custom model…', 'sabriel-ai' ); ?></option>
						</select>
						<input type="text" name="ai_model_<?php echo esc_attr( $chiave ); ?>_custom" class="sab-model-custom" data-provider="<?php echo esc_attr( $chiave ); ?>" value="<?php echo $is_custom ? esc_attr( $modello_corr ) : ''; ?>" placeholder="<?php echo esc_attr( sprintf( /* translators: %s: example of a model identifier. */ __( 'Exact model ID (e.g. %s)', 'sabriel-ai' ), $ids_mod[0] ) ); ?>" style="width:100%;margin-top:8px;padding:8px 10px;border:1px solid #ccc;border-radius:6px;box-sizing:border-box;font-family:monospace;font-size:12.5px;display:<?php echo esc_attr( $is_custom ? 'block' : 'none' ); ?>" autocomplete="off">
						<?php self::stampa_altri_modelli( $chiave, $is_custom ); ?>
						<p style="color:#888;font-size:11px;margin:8px 0 0;line-height:1.5">
							<?php echo esc_html( sprintf( /* translators: %s: date the prices were checked */ __( 'Prices in USD per 1M tokens (input / output), billed to your API key. Verified on %s. Some models cost more once a request goes past a certain length, and the threshold differs from model to model (you will find it in the official price list): the figure here is the standard rate, and with a very long prompt the bill on those models can be higher.', 'sabriel-ai' ), Sabriel_Helpers::data_locale( self::MODELLI_VERIFICATI_IL[ $chiave ], /* translators: PHP format of the long date in your language (day, month in words, year), as WordPress writes it: in Italian «j F Y», in German «j. F Y». Used only for the price date next to it: before, the site format was used, and a site installed in English wrote «Novembre 11, 2026» in Italian. */ __( 'F j, Y', 'sabriel-ai' ), true ) ) ); ?>
							<?php esc_html_e( 'These are full list prices: temporary discounts from the providers are not shown.', 'sabriel-ai' ); ?>
							<a href="<?php echo esc_url( self::LISTINI[ $chiave ] ); ?>" target="_blank" rel="noopener" style="color:#1461CC"><?php esc_html_e( 'Official pricing', 'sabriel-ai' ); ?></a>
						</p>
					</div>
				</div>
				<?php endforeach; ?>

				<?php

			do_action( 'sabriel_ai_motore_extra' );
			?>

			<button type="submit" style="background:#1461CC;color:#fff;border:none;padding:11px 26px;border-radius:8px;font-weight:700;cursor:pointer"><?php esc_html_e( 'Save AI engine', 'sabriel-ai' ); ?></button>
			</form>
		</div>
		<?php Sabriel_Base::script_inline_da( function () { ?>
		(function(){
			/* Il server disegna sempre i campi chiave vuoti: se al caricamento c'e'
			   dentro qualcosa, l'ha messo il gestore password del browser, non
			   l'utente. Va tolto, altrimenti al salvataggio finisce nel provider
			   sbagliato. Chrome riempie in ritardo, quindi ripassiamo piu' volte. */
			function svuota(){
				document.querySelectorAll('.sab-api-key').forEach(function(c){
					if (c.value && !c.dataset.scritto) c.value = '';
				});
			}
			document.querySelectorAll('.sab-api-key').forEach(function(c){
				c.addEventListener('input', function(){ c.dataset.scritto = '1'; });
			});
			svuota();
			[80, 300, 900].forEach(function(ms){ setTimeout(svuota, ms); });
		})();
		/* (Giro 6c, N1 family) The path is attached to the route, not at the end of the address: with a multilingual
		   plugin the REST address can end with «?lang=en» and the engine ended up inside that value (testing and
		   removing the key failed). Same rule as sabUrl in widget-body.js; with normal addresses and with plain
		   permalinks the result is identical to before. */
		var SAB_AI_REST = <?php echo wp_json_encode( esc_url_raw( rest_url( 'sabriel/v1' ) ) ); ?>;
		function sabRotta(percorso){
			if (/[?&]rest_route=/.test(SAB_AI_REST)) { return SAB_AI_REST.replace(/([?&]rest_route=[^&#]*)/, function(m){ return m + percorso; }); }
			var iq = SAB_AI_REST.indexOf('?');
			return (iq > -1) ? SAB_AI_REST.slice(0, iq) + percorso + SAB_AI_REST.slice(iq) : SAB_AI_REST + percorso;
		}
		/* (audit November 2026, AD7) The response is read together with its code. With the page open for many hours,
		   or the login expired, WordPress refuses the request before the test even starts: «✗ Doesn't work» came out,
		   as if the key were broken, and with «Remove key» people retried for nothing. */
		function sabLeggi(r){
			return r.json().then(function(d){ return { stato: r.status, d: (d && typeof d === 'object') ? d : {} }; }, function(){ return { stato: r.status, d: null }; });
		}
		function sabSessioneScaduta(x){
			var c = (x.d && typeof x.d.code === 'string') ? x.d.code : '';
			return x.stato === 401 || x.stato === 403 || c === 'rest_cookie_invalid_nonce' || c === 'rest_forbidden' || c === 'rest_not_logged_in';
		}
		var SAB_SESSIONE = <?php echo wp_json_encode( __( 'Session expired: reload the page and try again.', 'sabriel-ai' ) ); ?>;
		/* (audit November 2026, AD1) «Test this key» tests the key ALREADY SAVED. With a new key typed in the field and
		   not saved yet, the old one would have been tested: it asks to save first. And the page does not reload by
		   itself while a key field has something typed by hand and not saved: it would be lost. */
		function sabChiaveNonSalvata(campo){
			return !!(campo && campo.dataset.scritto && campo.value.trim() !== '');
		}
		function sabQualcheChiaveNonSalvata(){
			var s = false;
			document.querySelectorAll('.sab-api-key').forEach(function(c){ if (sabChiaveNonSalvata(c)) s = true; });
			return s;
		}
		document.querySelectorAll('.sab-test-key-btn').forEach(function(btn){
			btn.addEventListener('click', function(){
				var provider = this.dataset.provider;
				var out = document.querySelector('[data-provider-result="'+provider+'"]');
				var b = this;
				if (sabChiaveNonSalvata(document.getElementById('sab-key-' + provider))) {
					out.textContent = <?php echo wp_json_encode( sprintf( /* translators: %s: label of the button that saves the AI Engine page, e.g. Save AI engine */ __( 'Save the new key first with «%s», then test it: this button tests the key already saved.', 'sabriel-ai' ), __( 'Save AI engine', 'sabriel-ai' ) ) ); ?>; out.style.color = '#b45309';
					return;
				}
				b.disabled = true; out.textContent = '<?php echo esc_js( __( 'Checking...', 'sabriel-ai' ) ); ?>'; out.style.color = '#888';
				fetch(sabRotta('/ai/test-key/' + provider), {
					method: 'POST',
					headers: { 'X-WP-Nonce': '<?php echo esc_js( wp_create_nonce( 'wp_rest' ) ); ?>' }
				}).then(sabLeggi).then(function(x){
					b.disabled = false;
					if (sabSessioneScaduta(x)) { out.textContent = '✗ ' + SAB_SESSIONE; out.style.color = '#b91c1c'; return; }
					if (x.d === null) { throw new Error('json'); }
					var data = x.d;
					if (data.ok) {
						out.textContent = '<?php echo esc_js( __( '✓ Works', 'sabriel-ai' ) ); ?>'; out.style.color = '#1a7d3a';
						/* The test closed the last error: after a moment, to let the result be read,
						   the page reloads and the box and the menu dot are updated. */
						if (data.chiuso && !sabQualcheChiaveNonSalvata()) { setTimeout(function(){ location.reload(); }, 1200); }
					}
					/* (audit November 2026, AD8) The key works but the answer arrived with no text: in amber. */
					else if (data.avviso && data.error) { out.textContent = '⚠ ' + data.error; out.style.color = '#b45309'; }
					else { out.textContent = '✗ ' + (data.error || '<?php echo esc_js( __( 'Doesn\'t work', 'sabriel-ai' ) ); ?>'); out.style.color = '#b91c1c'; }
				}).catch(function(){ b.disabled = false; out.textContent = '<?php echo esc_js( __( '✗ Connection error', 'sabriel-ai' ) ); ?>'; out.style.color = '#b91c1c'; });
			});
		});
		document.querySelectorAll('.sab-remove-key-btn').forEach(function(btn){
			btn.addEventListener('click', function(){
				var provider = this.dataset.provider;
				if (!confirm(<?php echo wp_json_encode( __( 'Remove this key? If this is the active engine, the bot may stop replying until you choose another one.', 'sabriel-ai' ) ); ?>)) return;
				var b = this;
				b.disabled = true;
				fetch(sabRotta('/ai/remove-key/' + provider), {
					method: 'POST',
					headers: { 'X-WP-Nonce': '<?php echo esc_js( wp_create_nonce( 'wp_rest' ) ); ?>' }
				}).then(sabLeggi).then(function(x){
					if (sabSessioneScaduta(x)) { b.disabled = false; alert(SAB_SESSIONE); return; }
					if (x.d === null) { throw new Error('json'); }
					if (x.d.ok) { location.reload(); }
					else { b.disabled = false; alert('<?php echo esc_js( __( 'I couldn\'t remove it, please try again.', 'sabriel-ai' ) ); ?>'); }
				}).catch(function(){ b.disabled = false; alert('<?php echo esc_js( __( 'Connection error, please try again.', 'sabriel-ai' ) ); ?>'); });
			});
		});
		document.querySelectorAll('.sab-model-select').forEach(function(sel){
			sel.addEventListener('change', function(){
				var box = document.querySelector('.sab-model-custom[data-provider="'+this.dataset.provider+'"]');
				if (box) { box.style.display = (this.value === '__custom__') ? 'block' : 'none'; if (this.value === '__custom__') box.focus(); }
				var elenco = document.querySelector('.sab-model-elenco[data-provider="'+this.dataset.provider+'"]');
				if (elenco) { elenco.style.display = (this.value === '__custom__') ? 'block' : 'none'; }
			});
		});
		/* «Which models can I write here?»: tapping a name puts the id in the field, which is saved with the button as usual. */
		document.querySelectorAll('.sab-usa-modello').forEach(function(b){
			b.addEventListener('click', function(){
				var campo = document.querySelector('.sab-model-custom[data-provider="'+this.dataset.provider+'"]');
				if (campo) { campo.value = this.dataset.id; campo.focus(); }
			});
		});
		(function(){
			var SAB_AI_LBL = {
					attivo: '<?php echo esc_js( __( '● active', 'sabriel-ai' ) ); ?>',
					selezionato: '<?php echo esc_js( __( '● selected', 'sabriel-ai' ) ); ?>',
					chiave: '<?php echo esc_js( __( '✓ key saved', 'sabriel-ai' ) ); ?>',
					tocca: '<?php echo esc_js( __( 'tap to choose', 'sabriel-ai' ) ); ?>'
				};
				var cards = document.querySelectorAll('.sab-ai-card');
			function attiva(prov){
				cards.forEach(function(c){
					var suo = (c.dataset.card === prov);
						var haskey = (c.dataset.haskey === '1');
					c.style.borderColor = suo ? '#1461CC' : '#e5e5e5';
					var r = c.querySelector('.sab-ai-radio');
					if (r) r.checked = suo;
					var st = c.querySelector('.sab-ai-card-stato');
					if (st) {
							if (suo && haskey) { st.textContent = SAB_AI_LBL.attivo; st.style.color = '#1461CC'; }
							else if (suo) { st.textContent = SAB_AI_LBL.selezionato; st.style.color = '#b45309'; }
							else if (haskey) { st.textContent = SAB_AI_LBL.chiave; st.style.color = '#1a7d3a'; }
							else { st.textContent = SAB_AI_LBL.tocca; st.style.color = '#9a9a9a'; }
						}
				});
				document.querySelectorAll('.sab-ai-pannello').forEach(function(p){
					p.style.display = (p.dataset.panel === prov) ? 'block' : 'none';
				});
			}
			cards.forEach(function(c){
				c.addEventListener('click', function(){ attiva(this.dataset.card); });
			});
		})();
		<?php } ); ?>
		<?php
	}

	/**
	 * The box with the last engine error, at the top of the page.
	 * What is saved and what is not: see Sabriel_AI_Provider::ultimo_errore().
	 * Red when the bot is stuck for a reason that does not clear up by itself: the
	 * same case as the System status red dot (Sabriel_AI_Provider::errore_fermo()).
	 * Yellow when it usually clears up by itself. Gray when it concerns an engine
	 * that is not selected now, or when it is already solved: then it stays in view
	 * for GIORNI_RISOLTO_VISIBILE days, after that it is only in System status.
	 * Every text goes through esc_html(): nothing comes from the provider, but it is
	 * escaped all the same.
	 *
	 * @return void
	 */
	private function riquadro_ultimo_errore() {
		$sab_err = Sabriel_AI_Provider::ultimo_errore();
		if ( null === $sab_err ) {
			return;
		}
		$sab_risolto = $sab_err['risolto'] > 0;
		if ( $sab_risolto && time() - $sab_err['risolto'] >= Sabriel_AI_Provider::GIORNI_RISOLTO_VISIBILE * 86400 ) {
			return;
		}
		$sab_scelto  = self::provider_attivo();
		$sab_fermo   = Sabriel_AI_Provider::errore_fermo( $sab_err );
		$sab_altro   = ! $sab_risolto && $sab_err['motore'] !== $sab_scelto;
		$sab_formato = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

		if ( $sab_fermo ) {
			$sab_colori = 'background:#fef2f2;border:1.5px solid #f0a5a5;color:#b91c1c';
		} elseif ( $sab_risolto || $sab_altro ) {
			$sab_colori = 'background:#f8fafc;border:1.5px solid #e2e8f0;color:#475569';
		} else {
			$sab_colori = 'background:#fffbeb;border:1.5px solid #f5d98a;color:#92400e';
		}

		$sab_parti = [
			(string) Sabriel_Helpers::data_ora_locale( $sab_err['quando'], $sab_formato ),
			Sabriel_AI_Provider::nome_motore( $sab_err['motore'] ),
			'' !== $sab_err['modello']
				/* translators: %s: AI model identifier, e.g. gemini-3.1-flash-lite */
				? sprintf( __( 'model %s', 'sabriel-ai' ), $sab_err['modello'] )
				: __( 'custom model', 'sabriel-ai' ),
		];
		if ( $sab_err['codice'] > 0 ) {
			/* translators: %d: HTTP response code, e.g. 429 */
			$sab_parti[] = sprintf( __( 'code %d', 'sabriel-ai' ), $sab_err['codice'] );
		} elseif ( $sab_err['curl'] > 0 ) {
			/* translators: %d: cURL network error number, e.g. 28 */
			$sab_parti[] = sprintf( __( 'cURL network error %d', 'sabriel-ai' ), $sab_err['curl'] );
		}

		if ( $sab_risolto ) {
			$sab_stato = sprintf(
				/* translators: %s: date and time when the bot answered again */
				__( 'Since then the bot has answered again (%s): there is nothing to do.', 'sabriel-ai' ),
				Sabriel_Helpers::data_ora_locale( $sab_err['risolto'], $sab_formato )
			);
		} elseif ( $sab_altro ) {
			$sab_stato = sprintf(
				/* translators: 1: AI engine of the error; 2: AI engine selected now */
				__( 'It concerns %1$s, which is not the selected engine now: the bot uses %2$s.', 'sabriel-ai' ),
				Sabriel_AI_Provider::nome_motore( $sab_err['motore'] ),
				Sabriel_AI_Provider::nome_motore( $sab_scelto )
			);
		} elseif ( $sab_fermo ) {
			$sab_stato = __( 'Once you have fixed it, press «Test this key» below: if the engine answers, the notice closes.', 'sabriel-ai' );
		} elseif ( 'altro' === $sab_err['tipo'] ) {
			$sab_stato = '';
		} else {
			$sab_stato = __( 'It usually clears up by itself: the notice closes at the engine\'s first good answer.', 'sabriel-ai' );
		}
		?>
		<div id="sab-ultimo-errore" style="<?php echo esc_attr( $sab_colori ); ?>;padding:12px 18px;border-radius:8px;margin:16px 0;max-width:640px;font-size:13px;line-height:1.55">
			<strong style="display:block"><?php esc_html_e( 'Last AI engine error', 'sabriel-ai' ); ?></strong>
			<span style="display:block;font-size:12px"><?php echo esc_html( implode( ', ', $sab_parti ) ); ?></span>
			<?php /* «Happening since» only while the error is open: once solved, the box already says when the bot answered again. */ ?>
			<?php if ( ! $sab_risolto && $sab_err['quando'] - $sab_err['dal'] >= Sabriel_AI_Provider::SECONDI_FRA_SCRITTURE ) : ?>
				<span style="display:block;font-size:12px"><?php echo esc_html( sprintf( /* translators: %s: date and time of the first error of the series */ __( 'Happening since %s.', 'sabriel-ai' ), Sabriel_Helpers::data_ora_locale( $sab_err['dal'], $sab_formato ) ) ); ?></span>
			<?php endif; ?>
			<span style="display:block;margin-top:6px"><?php echo esc_html( Sabriel_AI_Provider::descrivi_errore( $sab_err ) ); ?></span>
			<?php if ( '' !== $sab_stato ) : ?>
				<span style="display:block;margin-top:6px;font-weight:600"><?php echo esc_html( $sab_stato ); ?></span>
			<?php endif; ?>
		</div>
		<?php
	}

	private function badge( $ok, $testo ) {
		$colore = $ok ? '#1a7d3a' : '#999';
		$sfondo = $ok ? '#eff9f0' : '#f2f2f2';
		return '<span style="display:inline-block;padding:2px 9px;border-radius:10px;font-weight:600;font-size:10.5px;color:' . $colore . ';background:' . $sfondo . '">' . esc_html( $testo ) . '</span>';
	}
}
