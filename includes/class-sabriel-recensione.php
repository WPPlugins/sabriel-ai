<?php
/**
 * THE INVITATION TO LEAVE A REVIEW.
 *
 * A box at the top of the plugin's Dashboard, shown once, asking the owner for a review on WordPress.org if they
 * feel like it. Every rule here is deliberate:
 * - it appears only after SOGLIA real conversations and GIORNI days since the first one: someone who has just
 *   installed has nothing to tell yet, and in the first days almost every conversation is the owner's own test;
 * - only users with manage_options see it, and only on the plugin's Dashboard: never on other WordPress pages;
 * - it closes for good with «No, thanks», with the X or by opening the review, and it does not come back: there is
 *   no «later»;
 * - it offers nothing in return and asks for no particular rating (WordPress.org forbids paid or steered reviews,
 *   and an honest review is worth more);
 * - the count writes to the database only until it reaches SOGLIA, then it writes nothing more. It is one small
 *   option loaded with the others (autoload), so reading it on every message costs no query.
 *
 * It is not one of the modules that can be switched off: it is a box, not a feature of the bot.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sabriel_Recensione {

	/** The one option: conversations counted, when the first one happened, whether the box was closed and how. */
	const OPZIONE = 'sabriel_ai_recensione';

	/** How many conversations before asking. */
	const SOGLIA = 10;

	/** How many days since the first counted conversation before asking. */
	const GIORNI = 7;

	/** The Sabriel AI reviews page on wordpress.org, with the form to write one. */
	const URL = 'https://wordpress.org/support/plugin/sabriel-ai/reviews/#new-post';

	/** The admin-ajax action that closes the box. */
	const AZIONE = 'sabriel_ai_chiudi_recensione';

	public static function registra() {
		add_action( 'wp_ajax_' . self::AZIONE, [ __CLASS__, 'ajax_chiudi' ] );
	}

	/**
	 * The saved state, always in the same shape.
	 *
	 * @return array{conversazioni:int,prima:int,chiuso:string}
	 */
	private static function stato() {
		$sab_v = get_option( self::OPZIONE, [] );
		$sab_v = is_array( $sab_v ) ? $sab_v : [];
		return [
			'conversazioni' => isset( $sab_v['conversazioni'] ) ? max( 0, (int) $sab_v['conversazioni'] ) : 0,
			'prima'         => isset( $sab_v['prima'] ) ? max( 0, (int) $sab_v['prima'] ) : 0,
			'chiuso'        => ( isset( $sab_v['chiuso'] ) && is_string( $sab_v['chiuso'] ) ) ? $sab_v['chiuso'] : '',
		];
	}

	/**
	 * Counts a new conversation: the chat calls it when the bot has answered the customer's FIRST message (a single
	 * customer turn in the history sent by the widget). Resumed or long conversations are not counted twice. Once
	 * SOGLIA is reached, or with the box already closed, it writes nothing more.
	 *
	 * @param mixed $contents The conversation history sent by the widget (the «user» and «model» turns).
	 */
	public static function conta_conversazione( $contents ) {
		$sab_turni_cliente = 0;
		foreach ( is_array( $contents ) ? $contents : [] as $sab_turno ) {
			if ( is_array( $sab_turno ) && isset( $sab_turno['role'] ) && 'user' === $sab_turno['role'] ) {
				$sab_turni_cliente++;
				if ( $sab_turni_cliente > 1 ) {
					return;
				}
			}
		}
		if ( 1 !== $sab_turni_cliente ) {
			return;
		}
		$sab_stato = self::stato();
		if ( '' !== $sab_stato['chiuso'] || $sab_stato['conversazioni'] >= self::SOGLIA ) {
			return;
		}
		$sab_stato['conversazioni']++;
		if ( ! $sab_stato['prima'] ) {
			$sab_stato['prima'] = time();
		}
		update_option( self::OPZIONE, $sab_stato, true );
	}

	/** True when the box must be shown to whoever is looking at the Dashboard now. */
	public static function da_mostrare() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		$sab_stato = self::stato();
		return '' === $sab_stato['chiuso']
			&& $sab_stato['conversazioni'] >= self::SOGLIA
			&& $sab_stato['prima'] > 0
			&& ( time() - $sab_stato['prima'] ) >= self::GIORNI * DAY_IN_SECONDS;
	}

	/** The box, at the top of the plugin's Dashboard (Sabriel_Module_Dashboard::render_admin_page()). */
	public static function riquadro() {
		if ( ! self::da_mostrare() ) {
			return;
		}
		?>
<div id="sab-recensione" style="background:#fff;border:1px solid #e5e5e5;border-left:4px solid #1461CC;border-radius:10px;padding:16px 18px;margin:14px 0 18px;max-width:1150px;display:flex;gap:14px;align-items:flex-start;box-shadow:0 1px 4px rgba(0,0,0,.04);box-sizing:border-box">
	<div style="flex:1;min-width:0">
		<div style="font-weight:700;font-size:14.5px;margin-bottom:4px;color:#111"><?php esc_html_e( 'Is Sabriel AI giving you a hand?', 'sabriel-ai' ); ?></div>
		<div style="font-size:13px;color:#555;line-height:1.55"><?php esc_html_e( 'If you have a minute, tell how it went in a review on WordPress.org: it helps other businesses discover the plugin and helps us understand what to improve. Any opinion is welcome, as long as it is honest.', 'sabriel-ai' ); ?></div>
		<div style="display:flex;gap:10px;margin-top:12px;flex-wrap:wrap">
			<a href="<?php echo esc_url( self::URL ); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary" data-sab-recensione="recensione"><?php esc_html_e( 'Write a review', 'sabriel-ai' ); ?></a>
			<button type="button" class="button" data-sab-recensione="no"><?php esc_html_e( 'No, thanks', 'sabriel-ai' ); ?></button>
		</div>
	</div>
	<button type="button" data-sab-recensione="no" aria-label="<?php echo esc_attr__( 'Close', 'sabriel-ai' ); ?>" style="background:none;border:none;font-size:20px;line-height:1;color:#999;cursor:pointer;padding:0 2px">&times;</button>
</div>
		<?php
		Sabriel_Base::script_inline_da(
			function () {
				?>
(function(){
	var box=document.getElementById('sab-recensione');
	if(!box){return;}
	var url=<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
	var nonce=<?php echo wp_json_encode( wp_create_nonce( self::AZIONE ) ); ?>;
	function chiudi(esito){
		try{
			var dati=new FormData();
			dati.append('action',<?php echo wp_json_encode( self::AZIONE ); ?>);
			dati.append('nonce',nonce);
			dati.append('esito',esito);
			fetch(url,{method:'POST',credentials:'same-origin',body:dati});
		}catch(e){}
		box.style.display='none';
	}
	Array.prototype.forEach.call(box.querySelectorAll('[data-sab-recensione]'),function(el){
		el.addEventListener('click',function(){chiudi(el.getAttribute('data-sab-recensione'));});
	});
})();
				<?php
			}
		);
	}

	/** Closes the box for good (admin-ajax): nonce and manage_options, like every panel action. */
	public static function ajax_chiudi() {
		check_ajax_referer( self::AZIONE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$sab_esito           = ( isset( $_POST['esito'] ) && 'recensione' === sanitize_key( wp_unslash( $_POST['esito'] ) ) ) ? 'recensione' : 'no';
		$sab_stato           = self::stato();
		$sab_stato['chiuso'] = $sab_esito;
		update_option( self::OPZIONE, $sab_stato, true );
		wp_send_json_success();
	}
}

Sabriel_Recensione::registra();
