<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* The invitation to leave a review lives in its own small file; it is loaded here, together with the Dashboard that
   shows it, so the main plugin file stays as it is. */
require_once SABRIEL_AI_DIR . 'includes/class-sabriel-recensione.php';

class Sabriel_Module_Dashboard extends Sabriel_Module {

	public function get_id() {
		return 'dashboard';
	}

	public function register_hooks() {

		add_action( 'admin_menu', [ $this, 'add_admin_page' ], 1 );
	}

	const LOGO_ICON_BASE64 = 'PD94bWwgdmVyc2lvbj0iMS4wIiBlbmNvZGluZz0iVVRGLTgiPz4KPHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9Ii0xMjYuNCAtMTI2LjQgODA4LjQyMDAwMDAwMDAwMDEgODg0LjgiPgogIDxkZWZzPgogICAgPHN0eWxlPgogICAgICAuY2xzLTEsIC5jbHMtMiB7CiAgICAgICAgZmlsbDogI2ZmZjsKICAgICAgfQoKICAgICAgLmNscy0yIHsKICAgICAgICBmaWxsLXJ1bGU6IGV2ZW5vZGQ7CiAgICAgIH0KICAgIDwvc3R5bGU+CiAgPC9kZWZzPgogIDxwYXRoIGNsYXNzPSJjbHMtMiIgZD0iTTQ4Ni4zNiwyMzUuMjhsLTE1NC45LTk0LjY1Yy0xNy4xMi0xMC40Ni0xNi41Mi0zNS41MywxLjA5LTQ1LjE2TDUwMS4xMiwzLjI1YzE4LjE0LTkuOTIsNDAuMDYsNC4xOCwzOC41NSwyNC44bC0xMy42OCwxODYuODdjLTEuNDIsMTkuNDgtMjIuOTYsMzAuNTUtMzkuNjMsMjAuMzYiLz4KICA8cGF0aCBjbGFzcz0iY2xzLTIiIGQ9Ik03NC41NywzOTYuNzJsMTU0LjksOTQuNjVjMTcuMTIsMTAuNDYsMTYuNTIsMzUuNTMtMS4wOSw0NS4xNmwtMTY4LjU4LDkyLjIyYy0xOC4xNCw5LjkyLTQwLjA2LTQuMTgtMzguNTUtMjQuOGwxMy42OC0xODYuODdjMS40Mi0xOS40OCwyMi45Ni0zMC41NSwzOS42My0yMC4zNiIvPgogIDxwYXRoIGNsYXNzPSJjbHMtMiIgZD0iTTI5My43MywyMjguNDRjLTUzLjczLTI5LjI4LTEwNi45LTU5LjU5LTE1OS40Ni05MC45NC0yNy40NS0xNi4zNy01NC44MS0zMC42Ny03OC4xNy01Mi43LTYuMDMtNS42OS0xMS40NC0xMS40NC0xNy4xNi0xNy4xNi0zLjUtMy40OS01LjcyLTUuNzItMTEuNDQtMTEuNDQtNC41Mi00LjUyLTguNjktMTMuOTEtMTEuNDQtMTEuNDQtLjkyLjgyLTUsMTkuOTktNS43MiwyMi44OCwwLDAtMS40Miw3LjY5LTIuODYsMTcuMTYtMi4zOSwxNS43OC00LjIzLDI0LjYyLTUuNzIsMzguNjEtNS4zOCw1MC43MiwwLDEwNy4yNiwzOC41MywxNDQuOTksMjcuNTksMjcuMDEsNjMuMDksNDUuMTMsOTYuNzUsNjQuMDQsMjUuMTMsMTQuMTIsNTAuMjQsMjguMzEsNzUuMzQsNDIuNSw4LjI3LTI0LjI2LDY4LjQ5LTEyMC4xNSw4MS4zNi0xNDYuNTEiLz4KICA8cGF0aCBjbGFzcz0iY2xzLTIiIGQ9Ik0yNjEuODksNDAzLjM5YzUzLjczLDI5LjI4LDEwNi45LDU5LjU5LDE1OS40Niw5MC45NCwyNy40NSwxNi4zNyw1NC44MSwzMC42Nyw3OC4xNyw1Mi43LDYuMDMsNS42OSwxMS40NCwxMS40NCwxNy4xNiwxNy4xNiwzLjUsMy41LDUuNzIsNS43MiwxMS40NCwxMS40NCw0LjUyLDQuNTIsOC42OSwxMy45MSwxMS40NCwxMS40NC45Mi0uODIsNS0xOS45OSw1LjcyLTIyLjg4LDAsMCwxLjQyLTcuNjksMi44Ni0xNy4xNiwyLjM5LTE1Ljc4LDQuMjMtMjQuNjIsNS43Mi0zOC42MSw1LjM4LTUwLjcxLDAtMTA3LjI1LTM4LjUzLTE0NC45OS0yNy41OS0yNy4wMi02My4wOS00NS4xNC05Ni43NS02NC4wNS0yNS4xMy0xNC4xMi01MC4yNC0yOC4zLTc1LjM0LTQyLjQ5LTguMjcsMjQuMjUtNjguNDksMTIwLjE1LTgxLjM2LDE0Ni41Ii8+CiAgPHBvbHlnb24gY2xhc3M9ImNscy0yIiBwb2ludHM9IjI2MS44OSA0MDMuMzkgMjEyLjM3IDM3NC45NSAyOTMuNzMgMjI4LjQ0IDM0My4yNSAyNTYuODkgMjYxLjg5IDQwMy4zOSIvPgogIDxyZWN0IGNsYXNzPSJjbHMtMSIgeD0iMTk0LjAzIiB5PSIyMjUuNTYiIHdpZHRoPSIxMjguOTciIGhlaWdodD0iMTQwLjE0IiB0cmFuc2Zvcm09InRyYW5zbGF0ZSgtMTI5LjQzIDM1Ni42OSkgcm90YXRlKC01Ny43OCkiLz4KICA8cmVjdCBjbGFzcz0iY2xzLTEiIHg9IjE5NS4zIiB5PSIyNzMuNjQiIHdpZHRoPSI1MS40NyIgaGVpZ2h0PSIxNDAuMTQiIHRyYW5zZm9ybT0idHJhbnNsYXRlKC0xODcuNiAzNDcuNDMpIHJvdGF0ZSgtNTcuNzgpIi8+CiAgPHJlY3QgY2xhc3M9ImNscy0xIiB4PSIzMjQuNzEiIHk9IjI2NC4yNiIgd2lkdGg9IjIzLjAyIiBoZWlnaHQ9IjkuOTIiIHRyYW5zZm9ybT0idHJhbnNsYXRlKC02My45OCA0MjguNDgpIHJvdGF0ZSgtNjAuMzkpIi8+CiAgPHJlY3QgY2xhc3M9ImNscy0xIiB4PSIyNzUuMTgiIHk9IjIzNy4zMSIgd2lkdGg9IjIzLjAyIiBoZWlnaHQ9IjYuNTEiIHRyYW5zZm9ybT0idHJhbnNsYXRlKC02My40IDM3Mi44NSkgcm90YXRlKC02MC43KSIvPgogIDxyZWN0IGNsYXNzPSJjbHMtMSIgeD0iMjA3LjQ4IiB5PSIzNTcuNjgiIHdpZHRoPSIyMy4wMiIgaGVpZ2h0PSI5Ljg2IiB0cmFuc2Zvcm09InRyYW5zbGF0ZSgtMjA0LjQ4IDM3My4yMikgcm90YXRlKC02MC4zMSkiLz4KICA8cmVjdCBjbGFzcz0iY2xzLTEiIHg9IjI1Ni40IiB5PSIzODYuNzIiIHdpZHRoPSIyMy4wMiIgaGVpZ2h0PSI3LjkzIiB0cmFuc2Zvcm09InRyYW5zbGF0ZSgtMjAzLjk4IDQzMi4zOCkgcm90YXRlKC02MC42MSkiLz4KICA8cmVjdCBjbGFzcz0iY2xzLTEiIHg9IjIxNC4wMiIgeT0iMzYxLjkxIiB3aWR0aD0iMjMuMDIiIGhlaWdodD0iNy40NCIgdHJhbnNmb3JtPSJ0cmFuc2xhdGUoLTIwMy43OSAzODEuMDMpIHJvdGF0ZSgtNjAuMzkpIi8+Cjwvc3ZnPg==';

	const GIORNI_TRAFFICO = 30;

	public function add_admin_page() {
		add_menu_page(
			__( 'Sabriel AI', 'sabriel-ai' ),
			__( 'Sabriel AI', 'sabriel-ai' ),
			'manage_options',
			'sabriel-ai',
			[ $this, 'render_admin_page' ],
			'data:image/svg+xml;base64,' . self::LOGO_ICON_BASE64,
			30
		);

		add_submenu_page(
			'sabriel-ai',
			__( 'Dashboard', 'sabriel-ai' ),
			__( 'Dashboard', 'sabriel-ai' ),
			'manage_options',
			'sabriel-ai',
			[ $this, 'render_admin_page' ]
		);
	}

	public function render_admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Access denied', 'sabriel-ai' ) );
		}

		$business_name = Sabriel_Module_Settings::get( 'business_name' );
		$sab_traffico  = Sabriel_Module_Traffico::statistiche( self::GIORNI_TRAFFICO );
		?>
<div class="wrap">

<?php Sabriel_Base::stile_inline_da( function () { ?>
.sab-card{background:#fff;border:1px solid #e5e5e5;border-radius:10px;padding:16px 18px;margin-bottom:10px;display:flex;align-items:flex-start;gap:14px;box-shadow:0 1px 4px rgba(0,0,0,.04)}
.sab-btn{padding:8px 0;border-radius:7px;border:none;cursor:pointer;font-size:13px;font-weight:700;font-family:inherit;width:100%;text-align:center}
.sab-empty{text-align:center;padding:40px;color:#aaa;font-size:14px}
@keyframes sabFadeUp{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:translateY(0)}}
.sab-fadeup{opacity:0;animation:sabFadeUp .55s cubic-bezier(.16,1,.3,1) forwards}
<?php } ); ?>

<?php /* The title uses the same translated string as the menu item (add_submenu_page above): it used to be hard-coded and stayed «Dashboard» in a French or Russian panel. */ ?>
<h1 style="display:flex;align-items:center;gap:8px">&#128197; <?php esc_html_e( 'Dashboard', 'sabriel-ai' ); ?> <?php echo esc_html( $business_name ); ?></h1>

<?php /* The invitation to leave a review, shown once: see Sabriel_Recensione. */ ?>
<?php if ( class_exists( 'Sabriel_Recensione' ) ) { Sabriel_Recensione::riquadro(); } ?>

<div class="sab-fadeup" style="font-weight:700;font-size:16px;margin:26px 0 12px;animation-delay:60ms">&#127760; <?php esc_html_e( 'General site analytics', 'sabriel-ai' ); ?> <span style="font-weight:400;font-size:12.5px;color:#888"><?php
/* (audit SG10) The period the numbers cover: without it «Total visits» seemed to lose data from day 31 on. */
/* translators: %d: number of days the Dashboard numbers cover, for example 30 */
echo esc_html( sprintf( __( '(last %d days)', 'sabriel-ai' ), self::GIORNI_TRAFFICO ) );
?></span></div>
<?php
/*
 * With visit statistics turned off the usual sentences became false: «fills in on its own»
 * never happens (the visits route counts nothing), and data collected earlier was shown as
 * if collection were still running. Security blocks are counted even with statistics off
 * (registra_blocco_sicurezza), so the sentence says that too.
 */
$sab_statistiche_spente = ! Sabriel_Module_Settings::get( 'statistiche_attive' );
/* (audit SG5) Security blocks are counted on their own, also with no visit at all (statistics
   off, or requests sent straight to the chat routes): with blocks to show, the numbers are
   shown even when visits and chats are at zero. Before, they stayed hidden behind «no data». */
$sab_ci_sono_numeri = $sab_traffico['ha_dati'] || (int) $sab_traffico['blocchi_sicurezza'] > 0;
?>
<?php if ( ! $sab_ci_sono_numeri ) : ?>
  <?php if ( $sab_statistiche_spente ) : ?>
  <div class="sab-empty"><?php esc_html_e( 'Visit statistics are turned off: you can turn them on in Settings → Limits. While they stay off, this section stays empty.', 'sabriel-ai' ); ?></div>
  <?php else : ?>
  <div class="sab-empty"><?php esc_html_e( 'No data yet: as soon as the site gets its first visits (even just your own, by opening any page to try it), this section fills in on its own.', 'sabriel-ai' ); ?></div>
  <?php endif; ?>
<?php else : ?>
<?php if ( $sab_statistiche_spente ) : ?>
<div style="background:#fffbeb;border:1px solid #fcd34d;color:#92400e;font-size:12px;line-height:1.5;padding:9px 12px;border-radius:8px;margin:0 0 14px;max-width:1150px"><?php
/* The Dashboard shows the last GIORNI_TRAFFICO days (30), the data are deleted after
   90: with the statistics off, older visits leave this page after 30 days, not when
   they expire. */
esc_html_e( 'Visit statistics are turned off (Settings → Limits): visits, visitors and opened chats are no longer counted. Below you see the ones collected before, for the 30 days this Dashboard shows; they are deleted after 90 days. Security blocks are always counted.', 'sabriel-ai' );
?></div>
<?php endif; ?>
<div style="display:flex;gap:14px;flex-wrap:wrap;margin-bottom:18px">
  <div class="sab-card sab-fadeup" style="flex-direction:column;align-items:flex-start;gap:4px;flex:1;min-width:150px;animation-delay:90ms">
    <div style="font-size:11.5px;color:#888;font-weight:700;text-transform:uppercase;letter-spacing:.04em"><?php esc_html_e( 'Total visits', 'sabriel-ai' ); ?></div>
    <div style="font-size:28px;font-weight:800;color:#111"><span class="sab-countup" data-target="<?php echo (int) $sab_traffico['visite_totali']; ?>" data-decimals="0">0</span></div>
  </div>
  <div class="sab-card sab-fadeup" style="flex-direction:column;align-items:flex-start;gap:4px;flex:1;min-width:150px;animation-delay:120ms">
    <div style="font-size:11.5px;color:#888;font-weight:700;text-transform:uppercase;letter-spacing:.04em"><?php esc_html_e( 'Unique visitors', 'sabriel-ai' ); ?></div>
    <div style="font-size:28px;font-weight:800;color:#111"><span class="sab-countup" data-target="<?php echo (int) $sab_traffico['visitatori_unici']; ?>" data-decimals="0">0</span><?php echo esc_attr( ! empty( $sab_traffico['visitatori_parziale'] ) ? '+' : '' ); ?></div>
  </div>
  <div class="sab-card sab-fadeup" style="flex-direction:column;align-items:flex-start;gap:4px;flex:1;min-width:150px;animation-delay:150ms">
    <div style="font-size:11.5px;color:#888;font-weight:700;text-transform:uppercase;letter-spacing:.04em"><?php esc_html_e( 'Chats opened', 'sabriel-ai' ); ?></div>
    <div style="font-size:28px;font-weight:800;color:#111"><span class="sab-countup" data-target="<?php echo (int) $sab_traffico['chat_aperte']; ?>" data-decimals="0">0</span></div>
  </div>
  <div class="sab-card sab-fadeup" style="flex-direction:column;align-items:flex-start;gap:4px;flex:1;min-width:150px;animation-delay:180ms">
    <div style="font-size:11.5px;color:#888;font-weight:700;text-transform:uppercase;letter-spacing:.04em"><?php esc_html_e( 'Average visits/day', 'sabriel-ai' ); ?></div>
    <div style="font-size:28px;font-weight:800;color:#111"><span class="sab-countup" data-target="<?php echo esc_attr( round( $sab_traffico['visite_totali'] / max( 1, count( $sab_traffico['per_giorno'] ) ), 1 ) ); ?>" data-decimals="1">0</span></div>
  </div>
  <div class="sab-card sab-fadeup" style="flex-direction:column;align-items:flex-start;gap:4px;flex:1;min-width:150px;animation-delay:210ms">
    <div style="font-size:11.5px;color:#888;font-weight:700;text-transform:uppercase;letter-spacing:.04em">&#128274; <?php esc_html_e( 'Security blocks', 'sabriel-ai' ); ?></div>
    <div style="font-size:28px;font-weight:800;color:<?php echo esc_attr( $sab_traffico['blocchi_sicurezza'] > 0 ? '#b45309' : '#111' ); ?>"><span class="sab-countup" data-target="<?php echo (int) $sab_traffico['blocchi_sicurezza']; ?>" data-decimals="0">0</span></div>
  </div>
</div>
<?php if ( ! empty( $sab_traffico['pagine_top'] ) ) : $sab_max_pagina = max( $sab_traffico['pagine_top'] ); ?>
<div class="sab-card sab-fadeup" style="flex-direction:column;align-items:stretch;gap:12px;max-width:1150px;margin-bottom:22px;animation-delay:240ms;padding:22px">
  <div style="font-weight:700;font-size:15px">&#128200; <?php esc_html_e( 'Most visited pages', 'sabriel-ai' ); ?></div>
  <?php foreach ( $sab_traffico['pagine_top'] as $sab_pagina => $sab_n ) : $sab_pct = $sab_max_pagina ? round( $sab_n / $sab_max_pagina * 100 ) : 0; $sab_pagina_etichetta = ( '/' === $sab_pagina ) ? __( 'Homepage (/)', 'sabriel-ai' ) : $sab_pagina; ?>
  <div style="display:flex;align-items:center;gap:12px;font-size:13px">
    <div style="width:180px;flex-shrink:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-family:monospace;font-size:12px" title="<?php echo esc_attr( $sab_pagina ); ?>"><?php echo esc_html( $sab_pagina_etichetta ); ?></div>
    <div style="flex:1;background:#f0f0f0;border-radius:5px;height:16px;overflow:hidden">
      <div class="sab-bar-fill" data-width="<?php echo esc_attr( $sab_pct ); ?>" style="background:linear-gradient(90deg,#1461CC,#4b8ee8);height:100%;width:0;border-radius:5px;transition:width 1.1s cubic-bezier(.16,1,.3,1)"></div>
    </div>
    <div style="width:38px;text-align:right;color:#888;font-weight:700"><?php echo (int) $sab_n; ?></div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<p style="background:#eff6ff;border:1px solid #bfdbfe;color:#1e3a5f;font-size:11.5px;padding:9px 12px;border-radius:8px;margin:-4px 0 22px;max-width:1150px"><?php esc_html_e( 'Anonymous counting, without cookies: each visitor is recognized only for that same day, never tracked over time. "Security blocks" are attempts stopped automatically because they came too often (see Settings → Limits): a few are normal, many at once can mean an abuse attempt. Data kept for 90 days.', 'sabriel-ai' ); ?></p>
<?php endif; ?>

<div class="sab-fadeup" style="font-weight:700;font-size:16px;margin:30px 0 12px;animation-delay:270ms">&#128295; <?php esc_html_e( 'Tools', 'sabriel-ai' ); ?></div>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:14px;max-width:1100px">
  <div class="sab-card sab-fadeup" style="flex-direction:column;align-items:flex-start;gap:10px;animation-delay:300ms">
    <div style="font-weight:700;font-size:14.5px">&#128275; <?php esc_html_e( 'Unlock the limits', 'sabriel-ai' ); ?></div>
    <div style="font-size:12.5px;color:#777;line-height:1.5"><?php echo esc_html( sprintf( /* translators: %d: how many messages per day the current configuration allows */ _n( 'Removes the block on the %d daily message, and the limits on chat summaries and direct messages, for anyone who hit them while you were testing.', 'Removes the block on the %d daily messages, and the limits on chat summaries and direct messages, for anyone who hit them while you were testing.', Sabriel_Module_Chat::limite_configurato(), 'sabriel-ai' ), Sabriel_Module_Chat::limite_configurato() ) ); ?></div>
    <a href="#" id="sab-unlock-limiti" class="sab-btn" style="background:#f5f5f5;color:#333;text-decoration:none;display:block;width:100%;box-sizing:border-box;text-align:center;margin-top:auto"><?php esc_html_e( 'Unlock', 'sabriel-ai' ); ?></a>
  </div>
</div>

<?php Sabriel_Base::script_inline_da( function () { ?>
var SABBASE = <?php echo wp_json_encode( esc_url_raw( rest_url( 'sabriel/v1' ) ) ); ?>;
/* (Giro 6c, N1 family) The path is attached to the route, not at the end of the address: with a multilingual plugin
   the REST address can end with «?lang=en» and the path ended up inside that value. Same rule as sabUrl in
   widget-body.js; with normal addresses and with plain permalinks the result is identical to before. */
function sabRotta(percorso){
  if(/[?&]rest_route=/.test(SABBASE)){ return SABBASE.replace(/([?&]rest_route=[^&#]*)/,function(m){return m+percorso;}); }
  var iq=SABBASE.indexOf('?');
  return (iq>-1)?SABBASE.slice(0,iq)+percorso+SABBASE.slice(iq):SABBASE+percorso;
}
var SABNONCE = <?php echo wp_json_encode( wp_create_nonce( 'wp_rest' ) ); ?>;
var SAB_DEC = <?php echo wp_json_encode( $GLOBALS['wp_locale']->number_format['decimal_point'] ); ?>;
var SAB_ERRORE = <?php echo wp_json_encode( __( 'Error: ', 'sabriel-ai' ) ); ?>;
(function(){
  function animaIngresso(){
    document.querySelectorAll('.sab-bar-fill').forEach(function(b){ b.style.width = (b.getAttribute('data-width')||0) + '%'; });
    document.querySelectorAll('.sab-countup').forEach(function(el, i){
      var target = parseFloat(el.getAttribute('data-target')) || 0;
      var decimali = parseInt(el.getAttribute('data-decimals')||'0', 10);
      var t0 = null, durata = 900;
      function passo(ts){
        if(!t0) t0 = ts;
        var p = Math.min((ts - t0) / durata, 1);
        var eas = 1 - Math.pow(1 - p, 3);
        el.textContent = (eas * target).toFixed(decimali).replace('.', SAB_DEC);
        if(p < 1) requestAnimationFrame(passo);
      }
      setTimeout(function(){ requestAnimationFrame(passo); }, i * 55);
    });
  }
  requestAnimationFrame(function(){ requestAnimationFrame(animaIngresso); });
})();

function sabUnlockLimits(){
  if(!confirm(<?php echo wp_json_encode( __( 'Unlock every anti-abuse limit for everyone: chat messages, chat summaries and direct messages? Only useful for testing, real customers aren\'t affected unless they\'re blocked.', 'sabriel-ai' ) ); ?>))return;
  fetch(sabRotta('/chat/unlock'),{method:'POST',credentials:'same-origin',headers:{'X-WP-Nonce':SABNONCE}})
    .then(function(r){return r.json();})
    .then(function(d){
      /* ⚠ Non basta che il server abbia risposto: se la rotta non esiste piu' o il
         gettone e' scaduto, WordPress risponde comunque un JSON, `d.deleted` e'
         indefinito e il messaggio diceva lo stesso «sbloccati 0 limiti» come se
         l'operazione fosse riuscita. Qui si guarda se la risposta ha davvero la
         forma attesa, e se non ce l'ha si dice che NON e' riuscita. */
      if(!d || typeof d!=='object' || typeof d.deleted==='undefined'){
        alert(SAB_ERRORE+((d&&(d.message||d.code))||'?'));
        return;
      }
      try{localStorage.removeItem('sab_blk_v1');}catch(e){}
      alert(<?php echo wp_json_encode( /* translators: %d: how many chat limits were unlocked; label form, the number goes after the colon */ __( 'Limits unlocked on the server: %d. I\'ve also cleared the memory of the browser you\'re using now, so if you ran your tests from here the block disappears straight away. If you tested from another phone or browser, open the chat there and reload the page.', 'sabriel-ai' ) ); ?>.replace('%d',(d.deleted||0)));
    }).catch(function(e){alert(SAB_ERRORE+e.message);});
}
(function(){
  var bottoneSblocco = document.getElementById('sab-unlock-limiti');
  if(bottoneSblocco){
    bottoneSblocco.addEventListener('click', function(e){ e.preventDefault(); sabUnlockLimits(); });
  }
})();
<?php } ); ?>
</div>
		<?php
	}
}
