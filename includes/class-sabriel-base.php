<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sabriel_Base {

	const OPTION_KEY = 'sabriel_ai_settings';

	/**
	 * Handle used for every piece of CSS and JS this plugin adds to its own admin
	 * pages.
	 *
	 * ⚠ WHY A SOURCELESS HANDLE. The plugin's admin pages build their CSS and JS
	 * from live data (translated labels, nonces, the settings being edited), so
	 * there is no static file to point at. Registering a handle with `false` as
	 * its src is the documented way to still go through the enqueue system:
	 * WP_Scripts::do_item() and WP_Styles::do_item() print the attached inline
	 * code even when there is no file to load.
	 */
	const HANDLE_INLINE = 'sabriel-ai-inline';

	/**
	 * Blocks already queued on this request, so the same CSS or JS is never sent
	 * twice.
	 *
	 * Some of these blocks are printed by helpers that a page calls more than
	 * once (the on/off switch styles, for instance, are asked for by every
	 * section that shows a switch). Without this, the page would carry the same
	 * rules several times over.
	 */
	private static $inline_gia_accodati = [];

	private static $predefiniti_in_cache = [];

	private static $tutte_in_cache = null;

	/**
	 * Collect whatever a callback prints and hand it back as a string.
	 *
	 * ⚠ THIS IS THE ONLY OUTPUT BUFFER OPENED IN THE WHOLE PLUGIN, ON PURPOSE. The CSS and
	 * JavaScript blocks of the admin screens are written as plain markup inside
	 * the page templates, because that is where they are readable and where the
	 * translated strings sit; they still have to reach wp_add_inline_style() and
	 * wp_add_inline_script() as strings. Collecting them used to be done with an
	 * the buffer opened in one PHP tag and closed in another, which is
	 * correct but leaves the pairing invisible to anyone: human or static
	 * analyser: reading a single tag.
	 *
	 * Here the buffer is opened and closed three lines apart, and the close sits
	 * in a `finally`, so it also happens if the callback throws. There is no path
	 * through this function that can leave a buffer open.
	 *
	 * @param callable $stampa Callback that prints the markup.
	 * @return string What the callback printed.
	 */
	public static function cattura( callable $stampa ) {
		$contenuto = '';
		ob_start();
		try {
			$stampa();
		} finally {
			$contenuto = ob_get_clean();
		}
		return (string) $contenuto;
	}

	/**
	 * Queue, as inline CSS, whatever the callback prints.
	 *
	 * @param callable $stampa Callback that prints plain CSS, with no style tag around it.
	 */
	public static function stile_inline_da( callable $stampa ) {
		self::stile_inline( self::cattura( $stampa ) );
	}

	/**
	 * Queue, as inline JavaScript, whatever the callback prints.
	 *
	 * @param callable $stampa Callback that prints plain JavaScript, with no script tag around it.
	 */
	public static function script_inline_da( callable $stampa ) {
		self::script_inline( self::cattura( $stampa ) );
	}

	/**
	 * Queue a block of CSS for the current admin page.
	 *
	 * ⚠ THIS IS CALLED WHILE THE PAGE BODY IS BEING RENDERED, which is long after
	 * `admin_enqueue_scripts` has run. It still works, and it is not a trick:
	 * `_wp_footer_scripts()` is hooked to `admin_print_footer_scripts` and calls
	 * `print_late_styles()`, which prints exactly the styles that were enqueued
	 * too late for the head. Verified against WordPress core, not assumed.
	 *
	 * @param string $css Plain CSS, with no style tag around it.
	 */
	public static function stile_inline( $css ) {
		$css = trim( (string) $css );
		if ( '' === $css ) {
			return;
		}
		$impronta = 'css:' . md5( $css );
		if ( isset( self::$inline_gia_accodati[ $impronta ] ) ) {
			return;
		}
		self::$inline_gia_accodati[ $impronta ] = true;
		if ( ! wp_style_is( self::HANDLE_INLINE, 'registered' ) ) {
			wp_register_style( self::HANDLE_INLINE, false, [], SABRIEL_AI_VERSION );
		}
		wp_enqueue_style( self::HANDLE_INLINE );
		wp_add_inline_style( self::HANDLE_INLINE, $css );
	}

	/**
	 * Queue a block of JavaScript for the current admin page.
	 *
	 * The handle is registered for the footer, so code queued while the page body
	 * is rendering is printed by `print_footer_scripts()` at
	 * `admin_print_footer_scripts`. Running in the footer also means the markup
	 * the script talks to already exists: no DOMContentLoaded wrapper needed.
	 *
	 * @param string $js Plain JavaScript, with no script tag around it.
	 */
	public static function script_inline( $js ) {
		$js = trim( (string) $js );
		if ( '' === $js ) {
			return;
		}
		$impronta = 'js:' . md5( $js );
		if ( isset( self::$inline_gia_accodati[ $impronta ] ) ) {
			return;
		}
		self::$inline_gia_accodati[ $impronta ] = true;
		if ( ! wp_script_is( self::HANDLE_INLINE, 'registered' ) ) {
			wp_register_script( self::HANDLE_INLINE, false, [], SABRIEL_AI_VERSION, true );
		}
		wp_enqueue_script( self::HANDLE_INLINE );
		wp_add_inline_script( self::HANDLE_INLINE, $js );
	}

	/**
	 * Print a piece of markup this plugin built itself, filtered by wp_kses().
	 *
	 * ⚠ WHY THIS EXISTS. Several helpers here return small pieces of ready HTML:
	 * the status badges, the menu icons, the flags, the chat examples in the
	 * manual. Every value that goes into them is already run through esc_html()
	 * or esc_attr() where it is put together, so echoing them was safe, but
	 * "safe if you go and read the other function" is not something a reviewer,
	 * or a static analyser, can see. Sending them through wp_kses() with an
	 * explicit allow-list makes the safety visible at the point of output, which
	 * is where it has to be, and removes the need for any phpcs:ignore.
	 *
	 * ⚠ THE ALLOW-LIST MUST INCLUDE THE SVG TAGS. wp_kses_post() does not allow
	 * <svg>, so using it here would silently delete every icon in the panel: the
	 * pages would still work and simply come out blank where the icons were.
	 *
	 * @param string $html Markup built by this plugin.
	 */
	public static function stampa( $html ) {
		add_filter( 'safe_style_css', [ __CLASS__, 'css_consentito' ] );
		echo wp_kses( (string) $html, self::tag_ammessi() );
		remove_filter( 'safe_style_css', [ __CLASS__, 'css_consentito' ] );
	}

	/**
	 * Allow `display` inside the style attribute, for the length of one stampa() call.
	 *
	 * ⚠ WITHOUT THIS THE ICONS COME OUT MISALIGNED, AND NOTHING SAYS SO. WordPress does
	 * not list `display` among the CSS properties wp_kses() keeps, so every icon and flag
	 * in the panel lost its `display:inline-block` and dropped out of line with the text
	 * next to it. Nothing errors, nothing is logged: the pages just look wrong. Caught by
	 * comparing the markup before and after the filter, property by property: a test that
	 * only counted tags saw nothing.
	 *
	 * The filter is added right before the call and removed right after, so no other
	 * plugin's output is affected by it.
	 *
	 * @param string[] $consentite Properties wp_kses() keeps.
	 * @return string[]
	 */
	public static function css_consentito( $consentite ) {
		$consentite[] = 'display';
		return $consentite;
	}

	/**
	 * Tags and attributes allowed in the markup this plugin prints.
	 *
	 * Built from what the helpers actually emit, not from a generic list.
	 */
	public static function tag_ammessi() {
		$svg_comuni = [
			'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true,
			'stroke-linejoin' => true, 'opacity' => true, 'transform' => true, 'class' => true,
			'style' => true, 'aria-hidden' => true,
		];
		return [
			'svg'    => array_merge( $svg_comuni, [ 'width' => true, 'height' => true, 'viewbox' => true, 'xmlns' => true, 'focusable' => true, 'role' => true ] ),
			'g'      => $svg_comuni,
			'path'   => array_merge( $svg_comuni, [ 'd' => true ] ),
			'rect'   => array_merge( $svg_comuni, [ 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true ] ),
			'circle' => array_merge( $svg_comuni, [ 'cx' => true, 'cy' => true, 'r' => true ] ),
			'line'   => array_merge( $svg_comuni, [ 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true ] ),
			'polygon'  => array_merge( $svg_comuni, [ 'points' => true ] ),
			'polyline' => array_merge( $svg_comuni, [ 'points' => true ] ),
			'ellipse'  => array_merge( $svg_comuni, [ 'cx' => true, 'cy' => true, 'rx' => true, 'ry' => true ] ),
			'div'    => [ 'class' => true, 'style' => true, 'id' => true ],
			'span'   => [ 'class' => true, 'style' => true, 'id' => true, 'aria-hidden' => true ],
			'p'      => [ 'class' => true, 'style' => true ],
			'strong' => [], 'em' => [], 'br' => [], 'code' => [ 'class' => true, 'style' => true ],
			'small'  => [ 'class' => true, 'style' => true ],
			'ul'     => [ 'class' => true, 'style' => true ],
			'li'     => [ 'class' => true, 'style' => true ],
			'a'      => [ 'href' => true, 'class' => true, 'style' => true, 'target' => true, 'rel' => true, 'title' => true ],
			// The manual draws a disabled example switch: without these the checkbox
			// would silently disappear from the page.
			'label'  => [ 'class' => true, 'style' => true, 'for' => true ],
			'input'  => [ 'type' => true, 'class' => true, 'style' => true, 'id' => true, 'name' => true, 'value' => true, 'checked' => true, 'disabled' => true, 'readonly' => true ],
		];
	}

	public static function get_defaults() {
		$sab_locale = get_locale();
		if ( isset( self::$predefiniti_in_cache[ $sab_locale ] ) ) {
			return self::$predefiniti_in_cache[ $sab_locale ];
		}
		$chiavi_orfane = [
			'ai_provider'                          => 'gemini',
			'ai_model_gemini'                      => class_exists( 'Sabriel_AI_Provider_Gemini' ) ? Sabriel_AI_Provider_Gemini::DEFAULT_MODEL : 'gemini-3.1-flash-lite',
			'ai_model_openai'                      => class_exists( 'Sabriel_AI_Provider_OpenAI' ) ? Sabriel_AI_Provider_OpenAI::DEFAULT_MODEL : 'gpt-6-luna',
			'ai_model_claude'                      => class_exists( 'Sabriel_AI_Provider_Claude' ) ? Sabriel_AI_Provider_Claude::DEFAULT_MODEL : 'claude-haiku-5-5',
			'elimina_dati_alla_disinstallazione'    => false,
			'limite_msg_giornalieri'                => '',
			/* PDF per visitor per day and hourly ceiling of the whole site: empty = Sabriel_Module_Chat::PDF_GIORNO_MAX and
			   TETTO_SITO_ORA. In the ceiling zero means switched off. */
			'limite_pdf_giornalieri'                => '',
			'tetto_msg_orari_sito'                  => '',
			/* (fix 10) Monthly budget of the AI engine, in dollars (AI Engine page): empty = off. */
			'budget_ai_mensile'                     => '',

			'orari_apertura'                        => [],

		];
		$fields_settings = class_exists( 'Sabriel_Module_Settings' ) ? Sabriel_Module_Settings::FIELDS : [];
		$fields_branding = class_exists( 'Sabriel_Module_Branding' ) ? Sabriel_Module_Branding::FIELDS : [];
		$predefiniti     = array_merge( $chiavi_orfane, $fields_settings, $fields_branding );

		if ( class_exists( 'Sabriel_Module_Settings' ) ) {
			$predefiniti['bot_lingua'] = Sabriel_Module_Settings::lingua_rilevata_da_wp();
		}

		self::$predefiniti_in_cache[ $sab_locale ] = $predefiniti;

		return $predefiniti;
	}

	public static function get( $key, $default = null ) {
		$settings = self::get_all();
		return array_key_exists( $key, $settings ) ? $settings[ $key ] : $default;
	}

	public static function has( $key ) {
		$saved = get_option( self::OPTION_KEY, [] );
		return is_array( $saved ) && array_key_exists( $key, $saved );
	}

	public static function update( $key, $value ) {
		return self::update_many( [ $key => $value ] );
	}

	public static function update_many( $coppie ) {
		if ( ! is_array( $coppie ) || ! $coppie ) {
			return false;
		}
		$settings = self::get_all();
		foreach ( $coppie as $chiave => $valore ) {
			$settings[ $chiave ] = $valore;
		}
		self::$tutte_in_cache = $settings;
		return update_option( self::OPTION_KEY, $settings );
	}

	public static function svuota_cache() {
		self::$tutte_in_cache      = null;
		self::$predefiniti_in_cache = [];
	}

	public static function get_all() {
		if ( is_array( self::$tutte_in_cache ) ) {
			return self::$tutte_in_cache;
		}
		$saved = get_option( self::OPTION_KEY, [] );
		if ( ! is_array( $saved ) ) {
			$saved = [];
		}
		self::$tutte_in_cache = wp_parse_args( $saved, self::get_defaults() );
		return self::$tutte_in_cache;
	}

	public static function icona_libro() {
		return '<svg width="13" height="13" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg" style="display:block;flex-shrink:0" aria-hidden="true"><path d="M3 4.2C3 3.5 3.5 3 4.2 3H9.5V16.5H4.2C3.5 16.5 3 16 3 15.3V4.2Z" fill="currentColor" opacity=".75"/><path d="M17 4.2C17 3.5 16.5 3 15.8 3H10.5V16.5H15.8C16.5 16.5 17 16 17 15.3V4.2Z" fill="currentColor"/></svg>';
	}

	public static function icona( $nome, $px = 17 ) {
		$forme = [
			'lucchetto'  => '<g transform="translate(0.0 0.4)"><path d="M7.6 10.2V7.9a4.4 4.4 0 0 1 8.8 0v2.3" stroke="#64748B" stroke-width="1.9" fill="none" stroke-linecap="round"/><rect x="4.9" y="10.1" width="14.2" height="10.6" rx="2.2" fill="#64748B"/><circle cx="12" cy="15.4" r="1.55" fill="#fff"/></g>',
			'razzo'       => '<g transform="translate(0.0 0.3)"><path d="M12 1.6c2.7 2.3 4.3 5.6 4.3 9.2v4.6H7.7v-4.6c0-3.6 1.6-6.9 4.3-9.2Z" fill="#fff" stroke="#CBD5E1" stroke-width="1.4"/><circle cx="12" cy="8.9" r="2.1" fill="#3B82F6"/><path d="M7.7 11.4 4.5 14.6c-.5.5-.8 1.2-.8 1.9v2.6l4-2.3v-5.4Z" fill="#EF4444"/><path d="m16.3 11.4 3.2 3.2c.5.5.8 1.2.8 1.9v2.6l-4-2.3v-5.4Z" fill="#EF4444"/><path d="M12 17.1c1.3 1.4 2 2.7 2 3.8 0 1.1-.9 1.9-2 1.9s-2-.8-2-1.9c0-1.1.7-2.4 2-3.8Z" fill="#F59E0B"/></g>',
			'robot'       => '<g transform="translate(0.0 1.9)"><rect x="11.1" y="2.6" width="1.8" height="3.2" rx=".9" fill="#94A3B8"/><circle cx="12" cy="2.4" r="1.6" fill="#3B82F6"/><rect x="1.2" y="9.6" width="2.2" height="4.6" rx="1.1" fill="#94A3B8"/><rect x="20.6" y="9.6" width="2.2" height="4.6" rx="1.1" fill="#94A3B8"/><rect x="3.3" y="5.6" width="17.4" height="13" rx="4" fill="#fff" stroke="#CBD5E1" stroke-width="1.4"/><circle cx="8.7" cy="11" r="1.8" fill="#3B82F6"/><circle cx="15.3" cy="11" r="1.8" fill="#3B82F6"/><rect x="8.4" y="14.6" width="7.2" height="1.8" rx=".9" fill="#CBD5E1"/></g>',
			'tavolozza'   => '<g transform="translate(-0.3 1.6)"><path d="M12 3.1c-5.2 0-9.4 3.7-9.4 8.3 0 4.6 4.2 8.3 9.4 8.3 1 0 1.8-.8 1.8-1.8 0-.5-.2-.9-.5-1.2-.3-.3-.5-.7-.5-1.2 0-1 .8-1.8 1.8-1.8h2c3 0 5.4-2.4 5.4-5.4 0-3.9-4.5-7.2-10-7.2Z" fill="#fff" stroke="#CBD5E1" stroke-width="1.4"/><circle cx="7.4" cy="10.6" r="1.5" fill="#EF4444"/><circle cx="11.1" cy="7.4" r="1.5" fill="#F59E0B"/><circle cx="15.4" cy="8.4" r="1.5" fill="#3B82F6"/><circle cx="7.2" cy="15" r="1.5" fill="#10B981"/></g>',
			'etichetta'   => '<path d="M11.5 3.1h7.4c1 0 1.9.8 1.9 1.9v7.4c0 .5-.2 1-.6 1.3l-6.5 6.5c-.7.7-1.9.7-2.6 0l-7.4-7.4c-.7-.7-.7-1.9 0-2.6l6.5-6.5c.3-.4.8-.6 1.3-.6Z" fill="#3B82F6"/><circle cx="16.5" cy="7.5" r="1.8" fill="#fff"/>',
			'lista'       => '<rect x="4" y="3.6" width="16" height="18" rx="2.6" fill="#fff" stroke="#CBD5E1" stroke-width="1.4"/><rect x="8.4" y="1.7" width="7.2" height="3.8" rx="1.6" fill="#94A3B8"/><rect x="7.4" y="9" width="9.2" height="1.6" rx=".8" fill="#94A3B8"/><rect x="7.4" y="12.6" width="9.2" height="1.6" rx=".8" fill="#CBD5E1"/><rect x="7.4" y="16.2" width="5.8" height="1.6" rx=".8" fill="#CBD5E1"/>',
			'cervello'    => '<g transform="translate(0.0 0.3)"><path d="M9.6 2.8A3.3 3.3 0 0 0 6.4 5.2a3.1 3.1 0 0 0-2.6 3.1c0 .5.1 1 .3 1.4a3.3 3.3 0 0 0-1 2.4c0 1 .4 1.9 1.1 2.5-.1.3-.1.5-.1.8a3.1 3.1 0 0 0 3.6 3.1 3.3 3.3 0 0 0 3.1 2.2c.6 0 1.2-.2 1.7-.5V3.6c-.5-.5-1.1-.8-1.9-.8Z" fill="#3B82F6"/><path d="M14.4 2.8a3.3 3.3 0 0 1 3.2 2.4 3.1 3.1 0 0 1 2.6 3.1c0 .5-.1 1-.3 1.4a3.3 3.3 0 0 1 1 2.4c0 1-.4 1.9-1.1 2.5.1.3.1.5.1.8a3.1 3.1 0 0 1-3.6 3.1 3.3 3.3 0 0 1-3.1 2.2c-.6 0-1.2-.2-1.7-.5V3.6c.5-.5 1.1-.8 1.9-.8Z" fill="#60A5FA"/><path d="M12 3.4v16.4" stroke="#fff" stroke-width="1.4" stroke-linecap="round"/><path d="M8.8 7.4c-1.8.9-1.8 2.9 0 3.8" stroke="#fff" stroke-width="1.4" fill="none" stroke-linecap="round"/><path d="M8.6 13c-1.6.8-1.6 2.6 0 3.3" stroke="#fff" stroke-width="1.4" fill="none" stroke-linecap="round"/><path d="M15.2 7.4c1.8.9 1.8 2.9 0 3.8" stroke="#fff" stroke-width="1.4" fill="none" stroke-linecap="round"/><path d="M15.4 13c1.6.8 1.6 2.6 0 3.3" stroke="#fff" stroke-width="1.4" fill="none" stroke-linecap="round"/></g>',
			'catena'      => '<path d="M10.4 13.6a3.7 3.7 0 0 1 0-5.2l2.8-2.8a3.7 3.7 0 0 1 5.2 5.2l-1.4 1.4" stroke="#3B82F6" stroke-width="2.1" fill="none" stroke-linecap="round"/><path d="M13.6 10.4a3.7 3.7 0 0 1 0 5.2l-2.8 2.8a3.7 3.7 0 0 1-5.2-5.2l1.4-1.4" stroke="#64748B" stroke-width="2.1" fill="none" stroke-linecap="round"/>',
			'grafico'     => '<g transform="translate(0.0 -1.9)"><rect x="4.6" y="11" width="3.6" height="8.2" rx="1" fill="#3B82F6"/><rect x="10.2" y="6.4" width="3.6" height="12.8" rx="1" fill="#F59E0B"/><rect x="15.8" y="13.4" width="3.6" height="5.8" rx="1" fill="#EF4444"/><rect x="2.4" y="19.2" width="19.2" height="2.2" rx="1.1" fill="#94A3B8"/></g>',
			'spunta'      => '<circle cx="12" cy="12" r="9.4" fill="#10B981"/><path d="m7.6 12.3 3 3 5.8-6.1" stroke="#fff" stroke-width="2.2" fill="none" stroke-linecap="round" stroke-linejoin="round"/>',
		];
		if ( ! isset( $forme[ $nome ] ) ) {
			return '';
		}
		$px = max( 10, min( 64, (int) $px ) );

		return '<svg width="' . $px . '" height="' . $px . '" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" style="display:inline-block;vertical-align:-0.22em;flex-shrink:0" aria-hidden="true" focusable="false">' . $forme[ $nome ] . '</svg>';
	}

	public static function bandiera_svg( $codice ) {
		$base = strtolower( substr( $codice, 0, 2 ) );
		$svg  = [
			'it' => '<svg viewBox="0 0 3 2"><rect width="1" height="2" fill="#009246"/><rect x="1" width="1" height="2" fill="#fff"/><rect x="2" width="1" height="2" fill="#CE2B37"/></svg>',
			'en' => '<svg viewBox="0 0 3 2"><rect width="3" height="2" fill="#00247d"/><rect y=".8" width="3" height=".4" fill="#fff"/><rect x="1.3" width=".4" height="2" fill="#fff"/><rect y=".9" width="3" height=".2" fill="#cf142b"/><rect x="1.4" width=".2" height="2" fill="#cf142b"/></svg>',
			'es' => '<svg viewBox="0 0 3 2"><rect width="3" height="2" fill="#AA151B"/><rect y=".5" width="3" height="1" fill="#F1BF00"/></svg>',
			'fr' => '<svg viewBox="0 0 3 2"><rect width="1" height="2" fill="#0055A4"/><rect x="1" width="1" height="2" fill="#fff"/><rect x="2" width="1" height="2" fill="#EF4135"/></svg>',
			'de' => '<svg viewBox="0 0 3 2"><rect width="3" height=".667" fill="#000"/><rect y=".667" width="3" height=".667" fill="#DD0000"/><rect y="1.333" width="3" height=".667" fill="#FFCE00"/></svg>',
			'pt' => '<svg viewBox="0 0 3 2"><rect width="1.2" height="2" fill="#046A38"/><rect x="1.2" width="1.8" height="2" fill="#DA291C"/></svg>',
			'nl' => '<svg viewBox="0 0 3 2"><rect width="3" height=".667" fill="#AE1C28"/><rect y=".667" width="3" height=".667" fill="#fff"/><rect y="1.333" width="3" height=".667" fill="#21468B"/></svg>',
			'ru' => '<svg viewBox="0 0 3 2"><rect width="3" height=".667" fill="#fff"/><rect y=".667" width="3" height=".667" fill="#0039A6"/><rect y="1.333" width="3" height=".667" fill="#D52B1E"/></svg>',
			'id' => '<svg viewBox="0 0 3 2"><rect width="3" height="1" fill="#CE1126"/><rect y="1" width="3" height="1" fill="#fff"/></svg>',
		];
		$corpo = $svg[ $base ] ?? '<svg viewBox="0 0 3 2"><rect width="3" height="2" fill="#ccc"/></svg>';

		return str_replace( '<svg viewBox', '<svg width="16" height="11" style="display:block;border-radius:2px;flex-shrink:0" viewBox', $corpo );
	}

	public static function toast_toggle_script() {
		self::stile_inline(
			'#sab-toast-contenitore{position:fixed;bottom:24px;right:24px;z-index:99999;display:flex;flex-direction:column;gap:8px;pointer-events:none}'
			. '.sab-toast{background:#0d0d0d;color:#f2f2f2;font-size:12.5px;font-weight:600;padding:10px 16px;border-radius:8px;box-shadow:0 6px 20px rgba(0,0,0,.25);opacity:0;transform:translateY(8px);transition:opacity .25s ease,transform .25s ease;display:flex;align-items:center;gap:8px;white-space:nowrap}'
			. '.sab-toast.sab-toast-mostra{opacity:1;transform:translateY(0)}'
			. '.sab-toast-pallino{width:7px;height:7px;border-radius:50%;flex-shrink:0}'
		);
		?>
		<div id="sab-toast-contenitore"></div>
		<?php self::script_inline_da( function () { ?>

		(function(){
			var SAB_TXT_ON  = '<?php echo esc_js( __( 'enabled', 'sabriel-ai' ) ); ?>';
			var SAB_TXT_OFF = '<?php echo esc_js( __( 'disabled', 'sabriel-ai' ) ); ?>';
			document.addEventListener('change', function(e){
				var input = e.target;
				if ( ! input.matches || ! input.matches('.sab-toggle input[type="checkbox"]') ) { return; }
				var riga = input.closest('.sab-toggle-row, .sab-toggle-text') ? input.closest('label, div.sab-toggle-row') : null;
				var testoEl = riga ? riga.querySelector('.sab-toggle-text') : null;
				var etichetta = '';
				if ( testoEl && testoEl.childNodes.length && testoEl.childNodes[0].nodeType === 3 ) {
					etichetta = testoEl.childNodes[0].textContent.trim();
				}
				var contenitore = document.getElementById('sab-toast-contenitore');
				if ( ! contenitore ) { return; }
				var toast = document.createElement('div');
				toast.className = 'sab-toast';
				var pallino = document.createElement('span');
				pallino.className = 'sab-toast-pallino';
				pallino.style.background = input.checked ? '#4ade80' : '#888';
				toast.appendChild(pallino);
				var testo = document.createElement('span');
				testo.textContent = ( etichetta ? etichetta + ': ' : '' ) + ( input.checked ? SAB_TXT_ON : SAB_TXT_OFF );
				toast.appendChild(testo);
				contenitore.appendChild(toast);
				requestAnimationFrame(function(){ toast.classList.add('sab-toast-mostra'); });
				setTimeout(function(){
					toast.classList.remove('sab-toast-mostra');
					setTimeout(function(){ toast.remove(); }, 300);
				}, 2000);
			});
		})();
		<?php } ); ?>
		<?php
	}
}
