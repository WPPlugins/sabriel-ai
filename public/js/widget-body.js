(function(){
'use strict';

var SAB_REST=(window.SabrielAI&&window.SabrielAI.restUrl)||'/wp-json/sabriel/v1';
/* On sites in more than one language (Polylang, WPML) the language of this page, sent back with every request:
   without it the server does not know which page the request comes from and answers in the panel language. See
   Sabriel_Module_Settings::lingua_della_pagina(). Empty on single-language sites: there the addresses stay the same. */
var SAB_LINGUA_PAGINA=(window.SabrielAI&&typeof window.SabrielAI.linguaPagina==='string')?window.SabrielAI.linguaPagina.replace(/[^a-z]/g,'').slice(0,5):'';
function sabUrl(percorso,query){
  /* The path goes onto the route, not at the end of the address: when the REST address already has parameters (plain
     permalinks: ?rest_route=/sabriel/v1; a multilingual plugin: .../sabriel/v1?lang=en) the path goes BEFORE them,
     otherwise it ends up inside their value and the call fails. With normal addresses and plain permalinks the result
     is the same as before. */
  var u;
  if(/[?&]rest_route=/.test(SAB_REST)){
    u=SAB_REST.replace(/([?&]rest_route=[^&#]*)/,function(m){return m+(percorso||'');});
  }else{
    var iq=SAB_REST.indexOf('?');
    u=(iq>-1)?SAB_REST.slice(0,iq)+(percorso||'')+SAB_REST.slice(iq):SAB_REST+(percorso||'');
  }
  if(query){ u+=(u.indexOf('?')>-1?'&':'?')+query; }
  if(SAB_LINGUA_PAGINA){ u+=(u.indexOf('?')>-1?'&':'?')+'sab_lang='+encodeURIComponent(SAB_LINGUA_PAGINA); }
  return u;
}
/* GET calls only: a parameter that changes every time, so a cache that also stores the plugin routes
   (LiteSpeed «Cache REST API», proxies, CDNs) cannot serve an old answer. The server ignores it. POST
   requests are not stored. */
function sabUrlGet(percorso,query){
  var u=sabUrl(percorso,query);
  return u+(u.indexOf('?')>-1?'&':'?')+'_='+Date.now();
}

var NOTIFY=(window.SabrielAI&&window.SabrielAI.notifyEmail)||'';
var BUSINESS_NAME=(window.SabrielAI&&window.SabrielAI.businessName)||'';
var PHONE_DISPLAY=(window.SabrielAI&&window.SabrielAI.phoneDisplay)||'';

var BOT_NAME_LIVE=(window.SabrielAI&&window.SabrielAI.botName)||(window.SabrielAI&&window.SabrielAI.businessName)||'';
var LOGO_URL_LIVE=(window.SabrielAI&&window.SabrielAI.logoUrl)||'';

/* SITE TIME ZONE (October 2026). "Today" is the SITE's day, not the visitor's device
   day: visits used to be counted in London days (UTC), so for a site far from London
   the day of the statistics started at the wrong hour.
   The time zone comes from wp_localize_script (fusoSito: a name such as Europe/Rome, or
   an offset such as +02:00) and is worked out here with Intl at every call, so it stays
   right even on a page cached for days and across daylight saving changes. offsetSito
   (seconds) is used only when Intl is missing or does not know that zone. A cached page
   saved before this update has neither: then the device date is used. */
var SAB_FUSO_NOTO=!!(window.SabrielAI&&('fusoSito' in window.SabrielAI));
var SAB_FUSO_SITO=(window.SabrielAI&&window.SabrielAI.fusoSito)||'';
var SAB_OFFSET_SITO=(window.SabrielAI&&Number(window.SabrielAI.offsetSito))||0;
function sabOggiSito(){
  var adesso=new Date();
  if(!SAB_FUSO_NOTO) return {y:adesso.getFullYear(),m:adesso.getMonth(),d:adesso.getDate()};
  if(SAB_FUSO_SITO&&typeof Intl!=='undefined'&&typeof Intl.DateTimeFormat==='function'){
    try{
      var o={};
      new Intl.DateTimeFormat('en-US',{timeZone:SAB_FUSO_SITO,year:'numeric',month:'2-digit',day:'2-digit'}).formatToParts(adesso).forEach(function(p){o[p.type]=p.value;});
      var y=parseInt(o.year,10),m=parseInt(o.month,10),d=parseInt(o.day,10);
      if(y&&m&&d) return {y:y,m:m-1,d:d};
    }catch(e){}
  }
  var t=new Date(adesso.getTime()+SAB_OFFSET_SITO*1000);
  return {y:t.getUTCFullYear(),m:t.getUTCMonth(),d:t.getUTCDate()};
}
function sabOggiSitoIso(){var o=sabOggiSito();return o.y+'-'+String(o.m+1).padStart(2,'0')+'-'+String(o.d).padStart(2,'0');}

var SAB_STAT_ON=!(window.SabrielAI&&('statistiche' in window.SabrielAI)&&!Number(window.SabrielAI.statistiche));
/* (fix 4, November 2026) «STATISTICS» CONSENT. With a cookie banner that uses the WP Consent API, or with Complianz (SabrielAI.consenso_stat, see Sabriel_Module_Traffico::gestore_consenso()) the visit counts start only after the statistics consent: until then they wait here (at most 10) and go if the visitor accepts, also on the same page. If they refuse or withdraw the consent nothing goes. Without a banner everything is as before. The rest of the chat (conversation, abuse limits) does not depend on this consent: it is the service the visitor asks for. */
var SAB_CONSENSO=(window.SabrielAI&&window.SabrielAI.consenso_stat)||'';
var sabTrafficoInAttesa=[];
function sabCookieConsenso(n){var m=document.cookie.match(new RegExp('(?:^|; )'+n+'=([^;]*)'));return m?decodeURIComponent(m[1]):'';}
function sabConsensoStatistiche(){
  if(!SAB_CONSENSO) return true;
  try{
    if(typeof window.wp_has_consent==='function') return !!window.wp_has_consent('statistics');
    if(typeof window.cmplz_has_consent==='function') return !!window.cmplz_has_consent('statistics');
  }catch(e){}
  /* The banner function is not there yet (its script comes after this one): its cookie is read. Without it, wait. */
  if('complianz'===SAB_CONSENSO) return sabCookieConsenso('cmplz_statistics')==='allow';
  return sabCookieConsenso('wp_consent_statistics')==='allow';
}
function sabMandaTraffico(payload){
  fetch(sabUrl('/traffico/log'),{
    method:'POST',
    headers:{'Content-Type':'application/json'},
    body: JSON.stringify(payload)
  }).catch(function(){});
}
function sabTracciaTraffico(datiExtra){
  if(!SAB_STAT_ON) return;
  try{
    var oggi=sabOggiSitoIso();
    var base=getSabFingerprint()+'|'+oggi;
    var h=0;
    for(var i=0;i<base.length;i++){h=((h<<5)-h)+base.charCodeAt(i);h|=0;}
    var visitanteOggi=Math.abs(h).toString(36);
    var payload={v:visitanteOggi};
    for(var k in datiExtra){payload[k]=datiExtra[k];}
    if(sabConsensoStatistiche()){sabMandaTraffico(payload);}
    else if(sabTrafficoInAttesa.length<10){sabTrafficoInAttesa.push(payload);}
  }catch(e){}
}
function sabConsensoCambiato(){
  if(!sabTrafficoInAttesa.length||!sabConsensoStatistiche()) return;
  var lista=sabTrafficoInAttesa;sabTrafficoInAttesa=[];
  for(var i=0;i<lista.length;i++){sabMandaTraffico(lista[i]);}
}
if(SAB_CONSENSO){
  /* Checked again when the banner says the consent changed, and once the page is loaded (for visitors who already accepted on an earlier page when the banner comes after this script). */
  ['wp_listen_for_consent_change','cmplz_status_change','cmplz_enable_category'].forEach(function(ev){
    document.addEventListener(ev,function(){setTimeout(sabConsensoCambiato,50);});
  });
  window.addEventListener('load',function(){[0,1000,3000].forEach(function(ms){setTimeout(sabConsensoCambiato,ms);});});
}
sabTracciaTraffico({percorso:location.pathname});
var sabChatApertaTracciata=false;

var SAB_LOCALE=(window.SabrielAI&&window.SabrielAI.localeJs)||'it-IT';
var SAB_I18N=(window.SabrielAI&&window.SabrielAI.i18n)||{};
function sabT(chiave){
  var s=SAB_I18N[chiave];
  if(typeof s!=='string') return chiave;
  var args=Array.prototype.slice.call(arguments,1);
  s=s.replace(/%(\d+)\$[sd]/g,function(m,n){var v=args[parseInt(n,10)-1];return v===undefined?m:String(v);});
  s=s.replace(/%%/g,'\u0000PCT\u0000');
  var i=0;
  s=s.replace(/%[sd]/g,function(m){var v=args[i++];return v===undefined?m:String(v);});
  return s.replace(/\u0000PCT\u0000/g,'%');
}
var _sabKwCache={};
/* The contact card shows again only when the message asks for it (kwLive). Those words are in the site language: a visitor
   writing in another language («Can you give me your contacts again?» on an Italian site) never got the card again, and
   read «here they are» with nothing under it. This edition has no labels in the conversation language, so for kwLive a
   short list of unmistakable contact words in the nine languages counts too. */
var SAB_RE_CONTATTI=/whatsapp|contatt|contact|contato|kontakt|kontak|\u043a\u043e\u043d\u0442\u0430\u043a\u0442|operator|op\u00e9rateur|operateur|operador|\u043e\u043f\u0435\u0440\u0430\u0442\u043e\u0440|mitarbeiter|medewerker|telefon|t\u00e9l\u00e9phone|telephone|tel\u00e9fono|telepon|telefoon|\u0442\u0435\u043b\u0435\u0444\u043e\u043d|e-?mail|correo|courriel|\u043f\u043e\u0447\u0442/i;
function sabParoleChiave(chiave){
  if(_sabKwCache[chiave]) return _sabKwCache[chiave];
  var grezzo=(typeof SAB_I18N[chiave]==='string'&&SAB_I18N[chiave].trim())?SAB_I18N[chiave]:'';
  var re;
  try{ re=grezzo?new RegExp(grezzo,'i'):/$a/; }
  catch(e){ re=/$a/; }
  _sabKwCache[chiave]=re;
  return re;
}

var MAX_IMG=(window.SabrielAI&&parseInt(window.SabrielAI.maxAllegatoByte,10))||10*1024*1024;
/* The attachment limit as the visitor reads it in the notices: the same text PHP writes in the
   tooltip of the paperclip (Sabriel_Module_Widget::max_allegato_mb_testo(), passed ready as
   allegatoMax with the unit in the bot language, "Mo" in French), in MB rounded DOWN to one
   decimal and never 0. Before, the notices said "Maximum 0MB" below 1 MB and dropped the decimals
   ("5MB" for 5.8 MB), while the tooltip said "1 MB". A page cached before this update does not carry
   the text: it is worked out here the same way. Between number and unit goes a space that does not
   break, so a notice never splits "5.8" from "MB". */
var MAX_IMG_TESTO=((typeof SAB_I18N.allegatoMax==='string'&&SAB_I18N.allegatoMax)?SAB_I18N.allegatoMax:sabMbNumero(MAX_IMG)+' MB').replace(/ /g,'\u00a0');
function sabMbNumero(byte){var d=Math.max(1,Math.floor(byte*10/1048576));return d%10?(d/10).toFixed(1):String(d/10);}

var LEGGE_PDF=!(window.SabrielAI&&('leggePdf' in window.SabrielAI)&&!window.SabrielAI.leggePdf);
var SAB_TEMP_EMAIL_DOMAINS=(window.SabrielAI&&window.SabrielAI.emailTemporanee)||[];
function sabEmailTemporanea(email){
  var pos=email.lastIndexOf('@');
  if(pos===-1)return false;
  var dominio=email.substring(pos+1).toLowerCase().trim();
  return SAB_TEMP_EMAIL_DOMAINS.indexOf(dominio)>-1;
}

var WA_NUM=(window.SabrielAI&&window.SabrielAI.whatsappNumber)||'';
var KS='sa_sess_v3',KU='sa_user_v3';
try{ window.sabTranscriptToken=localStorage.getItem('sab_trtok_v1')||''; }catch(e){ window.sabTranscriptToken=''; }

function lg(k){try{return JSON.parse(localStorage.getItem(k))}catch(e){return null}}
function ls(k,v){try{localStorage.setItem(k,JSON.stringify(v));return true;}catch(e){return false;}}
function getSess(){return lg(KS)||[]}

function sabSenzaAllegati(sessioni){
  return sessioni.map(function(s){
    if(!s||!Array.isArray(s.hist))return s;
    var copia={};
    for(var k in s){if(Object.prototype.hasOwnProperty.call(s,k))copia[k]=s[k];}
    copia.hist=s.hist.map(function(t){
      if(!t||!Array.isArray(t.parts))return t;
      var soloTesto=t.parts.filter(function(p){return p&&typeof p.text!=='undefined';});
      if(soloTesto.length===t.parts.length)return t;
      if(!soloTesto.length)soloTesto=[{text:'[image sent earlier in this conversation]'}];
      return {role:t.role,parts:soloTesto};
    });
    return copia;
  });
}
var MAX_CONVERSAZIONI=30;
function setSess(a){
  var lista=sabSenzaAllegati(a.slice(0,MAX_CONVERSAZIONI));
  if(ls(KS,lista))return true;
  /* ⚠ Memoria del browser piena: si buttano le conversazioni PIU' VECCHIE una
     alla volta e si riprova. Quella in corso e' la prima e non si perde mai.
     Prima non si salvava niente in silenzio e la chat aperta risultava mozzata. */
  while(lista.length>1){
    lista=lista.slice(0,lista.length-1);
    if(ls(KS,lista))return true;
  }
  return false;
}
function getUser(){return lg(KU)}
function setUser(u){ls(KU,u)}

/* (fix 9, December 2026) THE COUNT OF THE SUMMARIES ALREADY HANDED TO THE SITE LIVES IN THE BROWSER, TIED TO THE
   CONVERSATION. It used to be the page variable `emaild`: back to zero on every page loaded, while the conversation goes
   on from page to page (resumeOrStartSess()). On every page change, reopening the chat, the whole transcript left again:
   on the test bench 2 messages and 3 page changes gave 4 identical emails to the owner, and the visitor's copies used up
   the three summaries an hour, after which nothing at all was sent. Now every conversation (its id) has its own count,
   seen by every page and every tab: n = the version already handed to the site (see sabVersioneRiepilogo()), a = 1 if
   the last hand-over is still «waiting» on the site (see sabRiepilogoDiUscita()). The last six conversations are kept.
   If the browser storage is blocked or full the count stays at least in this page (sabInvMem), that is as before. */
var KI='sa_tr_inv_v1';
/* The site keeps the summaries handed over when the page is left and sends them once (rest_send_transcript()). */
var SAB_ATTESA=!!(window.SabrielAI&&Number(window.SabrielAI.riepilogoAttesa));
var sabInvMem=[];
function sabInvTutti(){var r=lg(KI);return Array.isArray(r)?r:sabInvMem;}
function sabInvLeggi(id){var t=sabInvTutti();for(var i=0;i<t.length;i++){var r=t[i];if(r&&r.id===id&&typeof r.n==='number')return r;}return {id:id,n:0,a:0};}
function sabInvScrivi(r){var t=sabInvTutti().filter(function(x){return x&&x.id!==r.id;});t.unshift(r);t=t.slice(0,6);sabInvMem=t;ls(KI,t);}
/* A failed hand-over puts the count back, but only if no other tab moved it on in the meantime. */
function sabInvTorna(id,n,prima){if(sabInvLeggi(id).n===n)sabInvScrivi(prima);}
/* The version of a conversation: the visitor's messages plus the real replies of the bot (the ones signed by the site,
   field f). Lines written by the widget itself (the inactivity notice and the like) do not count: on their own they are
   not a new conversation. Counting the bot's replies too makes the last reply reach the summary also when the visitor
   leaves while the bot is still answering. */
function sabVersioneRiepilogo(lista){var n=0;for(var i=0;i<lista.length;i++){var m=lista[i];if(m&&(m.from==='user'||(typeof m.f==='string'&&m.f)))n++;}return n;}
var isOpen=false,sc='',user=null,sess=null,imgQ=null,busy=false,viewHist=false,scrollY=0,liveShown=false,liveResume=null,inactTimer=null,INACT_MS=5*60*1000,attInfoShown=false;

function q(id){return document.getElementById(id)}
var root=q('sar'),win=q('sar-win'),tog=q('sar-tog'),ndot=q('sar-ndot');

if(root&&document.body&&root.parentNode!==document.body){document.body.appendChild(root);}
/* The logo in the header and on the welcome screen is a CSS background: if the file does not load
   (image deleted from the Media Library, settings imported from another site, domain changed) a
   background cannot tell, and an empty circle was left. It is tried once: if it does not arrive,
   the initial comes back, as the message bubbles already do (mkAvBot), and it is not asked for again. */
(function sabControllaLogo(){
  if(!LOGO_URL_LIVE) return;
  var prova=new Image();
  prova.onerror=function(){
    LOGO_URL_LIVE='';
    var lettera=sabIniziale(BOT_NAME_LIVE);
    var pezzi=[q('sar-av')].concat(Array.prototype.slice.call(document.querySelectorAll('#sar .sar-wlogo')));
    pezzi.forEach(function(el){ if(!el) return; el.style.backgroundImage='none'; el.textContent=lettera; });
  };
  prova.src=LOGO_URL_LIVE;
})();
var hbhist=q('sar-hbhist'),hbback=q('sar-hbback');
var scw=q('sar-sc-w'),scc=q('sar-sc-c'),sch=q('sar-sc-h');
var msgs=q('sar-msgs'),robanner=q('sar-robanner'),rotext=q('sar-rotext'),roback=q('sar-roback');
var ia=q('sar-ia'),ap=q('sar-ap'),aprm=q('sar-aprm'),att=q('sar-att'),fi=q('sar-fi'),mic=q('sar-mic');
var ta=q('sar-ta'),snd=q('sar-snd'),hl=q('sar-hl'),toast=q('sar-toast');
/* The notices go to the end of <body>, AFTER the widget. #sar and #sar-toast have the same
   z-index, so the one that comes later in the page is drawn on top. The markup puts the notice
   first: on phones, where the open chat covers the whole screen, every notice (file too large,
   wrong format, microphone denied, message not sent...) ended up hidden under the messages.
   Measured in Chromium at 390x844: hidden before, visible with this line. */
if(toast&&document.body){document.body.appendChild(toast);}

function isMobile(){return window.innerWidth<=640||window.innerHeight<=500}

var toastT;
function showToast(msg){toast.textContent=msg;toast.classList.add('show');clearTimeout(toastT);toastT=setTimeout(function(){toast.classList.remove('show')},3200);}

var SAR_HDR='#header-wrapper,.fusion-header-wrapper,.fusion-header,.fusion-tb-header,#masthead,.site-header,#wpadminbar';
var sabBodyBloccato=false,sabOverscrollPrima='';
/* Leftover of B28, BRAVE WITH THE BOTTOM TOOLBAR (October 23, 2026): Brave for Android
   with its toolbar at the bottom (the default), when the keyboard opens hides the bar but
   keeps taking its room away from the visible area it reports to the page
   (visualViewport): the chat, which takes that size, ended about 50 px above the keyboard
   with a band below it. It is a Brave bug (reported on October 20, 2026, still open) and
   no browser measure gives the right number, not even navigator.virtualKeyboard.
   Remedy: ONLY in Brave for Android (navigator.brave and Android in the user agent), ONLY
   on phones and ONLY while the chat covers the screen (lockBody), the page's meta
   viewport asks the browser to resize the page with the keyboard
   (interactive-widget=resizes-content, a standard setting): Brave then reports the right
   size and the chat reaches the keyboard. On closing (unlockBody) the meta goes back
   IDENTICAL; if the site changed it in the meantime, the site's one stays. If the site
   already chooses an interactive-widget nothing is touched. In the other browsers
   navigator.brave does not exist and nothing happens. The LAST meta viewport is changed:
   it is the one the browser applies.
   Side effect kept off: with the page resizing, with the keyboard open the chat is less
   than 500 px tall and the sideways compact block would kick in (widget.css,
   @media(max-height:500px), and the B54 line with the same condition): smaller header and
   spacing, changing every time the keyboard opens. That CSS is NOT touched (it applies to
   every browser, the oldest too): while the chat WITHOUT the keyboard is taller than
   500 px (phone held upright) only its condition is changed here to 'not all' through
   the CSSOM, and it is put back identical when no longer needed (sideways, closing). Only
   blocks with the condition (max-height:500px) that contain the widget's compact rules are
   looked for: the phone block has a different condition and is not touched. A style
   sheet served from another domain (CDN) cannot be read: there the chat with the
   keyboard open stays compact, nothing else.
   (December 2026) The search only looked at the first level of the style sheets and
   wanted #sar-hdr or #sar-ta inside the block. Plugins that merge, trim or late-load the
   site's CSS (cache, critical CSS) can serve those rules in another shape: inside another
   block (@media all, @supports, @layer, @import), with "screen and" before the condition,
   split into several blocks (one with only #sar-msgs and .sar-b) or in a sheet that
   arrives after the chat was opened. There the block stayed on and in Brave, opening the
   keyboard, header and message spacing shrank, and grew back on closing it. Now the
   search goes down into nested blocks, recognizes every compact rule of the widget
   (#sar-hdr, #sar-av, #sar-hn, #sar-hs, #sar-ia, #sar-ta, #sar-msgs, .sar-b) and runs again
   when the number of style sheets in the page changes (sabBraveFogli). Blocks already
   found are not taken twice; on closing they all get their own condition back.
   The keyboard only changes the height: the chat counts as "tall" again when the page
   goes above 500 px and stops only if the width changes too (rotation, split screen). The
   starting height is read BEFORE changing the meta, when the keyboard does not count
   yet. */
var sabBraveMeta=null,sabBravePrima='',sabBraveNostro='',sabBraveLargo=0,sabBraveAlta=false,sabBraveCompatte=[],sabBraveFogli=-1;
function sabBraveTrovaCompatte(){
  var out=[],fogli=document.styleSheets,i;
  function gia(r){var n;for(n=0;n<sabBraveCompatte.length;n++){if(sabBraveCompatte[n].r===r)return true;}return false;}
  function giro(rr,fondo){
    var j,k,r,dentro;
    if(!rr||fondo>5)return;
    for(j=0;j<rr.length;j++){
      r=rr[j];
      if(r.styleSheet){try{giro(r.styleSheet.cssRules,fondo+1);}catch(e){}continue;}
      if(!r.cssRules||r.selectorText!==undefined||gia(r))continue;
      if(r.media&&/^((only)?(screen|all)and)?\(max-height:500px\)$/i.test(r.media.mediaText.replace(/\s+/g,''))){
        dentro=false;
        for(k=0;k<r.cssRules.length&&!dentro;k++){dentro=/(#sar-(hdr|av|hn|hs|ia|ta|msgs)|\.sar-b)(?![\w-])/.test(r.cssRules[k].selectorText||'');}
        if(dentro){out.push({r:r,testo:r.media.mediaText});continue;}
      }
      giro(r.cssRules,fondo+1);
    }
  }
  for(i=0;i<fogli.length;i++){try{giro(fogli[i].cssRules,0);}catch(e){}}
  sabBraveFogli=fogli.length;
  return out;
}
function sabBraveCompatta(){
  var i,x,voluto;
  if(window.innerHeight>500){sabBraveAlta=true;}
  else if(window.innerWidth!==sabBraveLargo){sabBraveAlta=false;}
  sabBraveLargo=window.innerWidth;
  if(document.styleSheets.length!==sabBraveFogli){sabBraveCompatte=sabBraveCompatte.concat(sabBraveTrovaCompatte());}
  for(i=0;i<sabBraveCompatte.length;i++){
    x=sabBraveCompatte[i];voluto=sabBraveAlta?'not all':x.testo;
    if(x.r.media.mediaText!==voluto){x.r.media.mediaText=voluto;}
  }
}
function sabBraveAccendi(){
  if(sabBraveMeta||!navigator.brave||!/Android/i.test(navigator.userAgent))return;
  var tutti=document.querySelectorAll('meta[name="viewport" i]'),m=tutti[tutti.length-1],c,base;
  if(!m)return;
  c=m.getAttribute('content')||'';
  if(/interactive-widget/i.test(c))return;
  base=c.replace(/[\s,;]+$/,'');
  sabBraveMeta=m;sabBravePrima=c;sabBraveNostro=(base?base+', ':'')+'interactive-widget=resizes-content';
  sabBraveCompatte=sabBraveTrovaCompatte();sabBraveAlta=false;sabBraveLargo=window.innerWidth;sabBraveCompatta();
  window.addEventListener('resize',sabBraveCompatta);
  m.setAttribute('content',sabBraveNostro);
}
function sabBraveSpegni(){
  var i,x;
  if(!sabBraveMeta)return;
  window.removeEventListener('resize',sabBraveCompatta);
  for(i=0;i<sabBraveCompatte.length;i++){x=sabBraveCompatte[i];if(x.r.media.mediaText!==x.testo){x.r.media.mediaText=x.testo;}}
  sabBraveCompatte=[];
  if(sabBraveMeta.getAttribute('content')===sabBraveNostro){sabBraveMeta.setAttribute('content',sabBravePrima);}
  sabBraveMeta=null;
}
function lockBody(){
  if(!isMobile())return;
  sabBodyBloccato=true;
  scrollY=window.scrollY||window.pageYOffset;
  document.body.style.position='fixed';document.body.style.top='-'+scrollY+'px';
  document.body.style.width='100%';document.body.style.overflow='hidden';
  document.querySelectorAll(SAR_HDR).forEach(function(el){if(el.dataset.sarOldVis===undefined){el.dataset.sarOldVis=el.style.visibility;}el.style.setProperty('visibility','hidden','important');});
  /* B28: while the chat covers the screen the page must neither scroll nor reload
     when dragged down (on Android "pull to refresh" reloaded the site and the
     conversation was lost). The previous value is saved and unlockBody() puts it
     back exactly as it was. */
  sabOverscrollPrima=document.documentElement.style.overscrollBehaviorY;
  document.documentElement.style.overscrollBehaviorY='none';
  sabBraveAccendi();
}
function unlockBody(){

  if(!sabBodyBloccato)return;
  sabBodyBloccato=false;
  sabBraveSpegni();
  document.documentElement.style.overscrollBehaviorY=sabOverscrollPrima||'';
  if(!document.documentElement.getAttribute('style')){document.documentElement.removeAttribute('style');}
  document.body.style.position='';document.body.style.top='';
  document.body.style.width='';document.body.style.overflow='';
  window.scrollTo(0,scrollY);
  document.querySelectorAll(SAR_HDR).forEach(function(el){el.style.visibility=el.dataset.sarOldVis||'';delete el.dataset.sarOldVis;});
}

/* B28 (October 2026), CHAT ON PHONES NO LONGER FULL SCREEN WITH THE KEYBOARD OPEN.
   applyVVP() gives the window the rectangle the browser reports as visible
   (visualViewport), but it used to read it ONLY when an event arrived. With the 2026
   Chrome and Android updates, when the keyboard opens or closes the last event can be
   missing or carry mid-animation numbers: the window kept the wrong size and the site
   showed underneath (old builds too: the browser changed, not the code).
   Root fix of that weak point: the window no longer depends on events. While the
   visible area is moving it is measured again on every frame (requestAnimationFrame)
   and followed, so the window stays attached to the keyboard without waiting. The
   following starts with the browser's events, when focus enters or leaves a field of
   the chat (the keyboard is about to open or close) and when the window is resized;
   it stops by itself once the numbers stay still. Last safety net for a browser that
   sends nothing at all: while the chat is open on a phone it is read every 100 ms
   (reading only: it writes only when the numbers changed).
   It writes ONLY when the numbers changed: when the browser reports correctly the
   window behaves exactly as before.
   The site does not show anyway thanks to the cover in the CSS (#sar-win.open::before).
   Closing does NOT go through here: unlockBody() and ripristinaBolla() must stay
   free of width checks. */
var sabSeguiFino=0,sabSeguiId=0,sabGiroLento=0,sabFondoT=0;
/* Leftover of B28 (October 22, 2026): the window ALWAYS covers the whole visible
   area. Height and top used to be rounded each on its own (Math.round): with the
   fractional numbers the browser gives with the keyboard open, the top or bottom edge
   stayed up to half a pixel inside the screen, showing the cover there (a light line
   above the dark header) or, past the bottom of the page, the site.
   Now the top edge is rounded up the screen (floor) and the bottom edge down (ceil):
   the window can go past the visible area by less than a pixel, never fall short.
   With whole numbers (keyboard closed, almost always) the result is identical. */
function sabRettangolo(vvp){var t=Math.floor(vvp.offsetTop);return{t:t+'px',h:(Math.ceil(vvp.offsetTop+vvp.height)-t)+'px'};}
function sabMisuraFinestra(){
  var vvp=window.visualViewport;
  if(!vvp)return false;
  var r=sabRettangolo(vvp),h=r.h,t=r.t;
  if(win.style.height===h&&win.style.top===t)return false;
  win.style.height=h;win.style.top=t;
  clearTimeout(sabFondoT);sabFondoT=setTimeout(function(){msgs.scrollTop=msgs.scrollHeight;},50);
  return true;
}
function sabSegui(){
  sabSeguiId=0;
  if(!isOpen||!isMobile())return;
  if(sabMisuraFinestra()){sabSeguiFino=Math.max(sabSeguiFino,Date.now()+300);}
  if(Date.now()<sabSeguiFino){sabSeguiId=requestAnimationFrame(sabSegui);}
}
function sabSeguiPer(ms){
  if(!isOpen||!isMobile()||!window.visualViewport||!window.requestAnimationFrame)return;
  sabSeguiFino=Math.max(sabSeguiFino,Date.now()+ms);
  if(!sabSeguiId){sabSeguiId=requestAnimationFrame(sabSegui);}
  if(!sabGiroLento){sabGiroLento=setInterval(function(){
    if(!isOpen||!isMobile()){clearInterval(sabGiroLento);sabGiroLento=0;return;}
    if(sabMisuraFinestra()){sabSeguiPer(300);}
  },100);}
}
function applyVVP(){
  if(!isOpen)return;
  if(!isMobile()){ win.style.height=''; win.style.top=''; return; }
  var vvp=window.visualViewport;
  if(vvp){var r=sabRettangolo(vvp);win.style.height=r.h;win.style.top=r.t;setTimeout(function(){msgs.scrollTop=msgs.scrollHeight;},50);sabSeguiPer(600);}
  else{win.style.height=window.innerHeight+'px';win.style.top='0px';}
}
if(window.visualViewport){window.visualViewport.addEventListener('resize',applyVVP);window.visualViewport.addEventListener('scroll',applyVVP);}
/* B28: focus entering or leaving a field of the chat announces the keyboard, so the
   following starts at once, before the browser says anything. On a computer
   sabSeguiPer() returns on its first line and does nothing. */
win.addEventListener('focusin',function(){sabSeguiPer(1200);});
win.addEventListener('focusout',function(){sabSeguiPer(1200);});
/* Typing, tapping or clicking inside the chat is activity. Before, the 5 minute countdown only
   restarted with messages: someone writing a long message saw the chat close in front of them
   (TESTED with a fake clock). resetInactTimer() only re-arms with the chat open and at least
   one customer message, as before. */
['input','keydown','pointerdown'].forEach(function(t){win.addEventListener(t,function(){resetInactTimer();sabArmaFine();},true);});
/* (fix 9) sabArmaFine(): the five minutes of the summary start again at every activity of the visitor in the window. Not
   from resetInactTimer(): the inactivity notice goes through addBot() -> resetInactTimer() and would put them off again. */
window.addEventListener('resize',function(){sabSeguiPer(600);});
/* Leftover of B28, THE FINGER IN FIREFOX (October 22, 2026): on phones the chat window is a
   trap that scrolls by 1 pixel (see widget.css): it stops the drags that a list with nothing
   to scroll would hand to the screen. Chrome and Safari bring it back to zero by themselves
   at the end of the gesture (scroll-snap), Firefox does not and leaves it at the bottom. On
   the next touch Firefox for Android sees that nothing in the chat can scroll down any more
   and slides its address bar in and out: the chat jumps up and down (the shaking). Here,
   once the gesture is over, the window goes back to zero (tested in a real Firefox with 240
   rapid-fire gestures: at zero on the next touch 239 times; the only one at 1 pixel came
   while the gesture before was still scrolling, and the screen did not move anyway). Where
   scroll-snap already brought it back it does nothing; on a computer the window does not
   scroll and the event never comes. */
win.addEventListener('scrollend',function(){if(win.scrollTop){win.scrollTop=0;}});

function show(name){
  sc=name;[scw,scc,sch].forEach(function(e){e.classList.remove('on')});
  ({welcome:scw,chat:scc,history:sch})[name].classList.add('on');
  hbhist.style.display=(name==='chat'&&!viewHist)?'flex':'none';
  hbback.style.display=(name==='history'||viewHist)?'flex':'none';
}

function openChat(){
  if(!sabChatApertaTracciata){sabChatApertaTracciata=true;sabTracciaTraffico({tipo:'chat'});}
  isOpen=true;win.classList.add('open');tog.classList.add('open');
  /* ⚠ DIFETTO MISURATO SU FLATSOME: alla prima apertura il campo di scrittura
     usciva basso circa la meta', e si sistemava da solo al primo invio. Causa:
     certi temi danno una `height` fissa ai <textarea>, e finche' il campo non ha
     una height PROPRIA scritta nell'attributo style e' quella del tema a valere.
     Al primo invio la riga `ta.style.height='auto'` (piu' sotto) la scavalca, ed
     ecco perche' dopo tornava giusto. Qui si fa la stessa identica cosa subito.
     ⚠ 'auto' e non una misura: l'altezza vera la danno min-height/max-height del
     widget, e il campo deve restare libero di crescere mentre si scrive. */
  if(ta){ta.style.height='auto';}
  tog.setAttribute('aria-expanded','true');ndot.style.opacity='0';
  lockBody();
  if(isMobile()){tog.classList.add('mob-gone');setTimeout(applyVVP,50);}
  /* When the browser forbids or fills its storage the profile is not saved: the one already in hand is kept, instead of
     asking for the form again and restarting the conversation at every reopening. */
  user=getUser()||user;
  if(!user){show('welcome');}
  else{
    if(!sess){resumeOrStartSess();}
    show('chat');
    var blk=checkLocalBlock();
    /* The server is asked also when the block saved in the browser is gone but the box of the
       daily limit is still in the page: its time has run out, another tab lifted it, or the
       browser could not save it (storage full). Only the server knows whether the limit is
       really over, so the box goes away and the field works again only when /chat/status says
       "not blocked" (sabTogliLimite()), as in the complete edition. Before, the box was removed
       without asking: with the block still active on the server the customer could type, the
       message was refused and the box came back. */
    if(blk||document.getElementById('sar-rate-overlay')){
      if(blk){showRateLimit(blk.tomorrow);}
      try{
        var _fpChk=getSabFingerprint();
        var _emChk=user?user.email:'';
        fetch(sabUrlGet('/chat/status','fp='+encodeURIComponent(_fpChk)+'&em='+encodeURIComponent(_emChk)))
          .then(function(r){return r.json();})
          .then(function(d){
            if(d&&d.ok&&!d.blocked){
              try{localStorage.removeItem(getSabBlockKey());}catch(e){}
              sabTogliLimite();
            }
          }).catch(function(){});
      }catch(e){}
    }
    setTimeout(function(){ta.focus()},350);
  }
}

function ripristinaBolla(){
  tog.classList.remove('mob-gone');
  win.style.height='';win.style.top='';
}
function closeChat(){
  stopInactTimer();
  isOpen=false;win.classList.remove('open');tog.classList.remove('open');
  tog.setAttribute('aria-expanded','false');
  ripristinaBolla();
  unlockBody();
}

/* (fix 9) Closing the window is not ending the conversation: no summary leaves from here any more (see sendEmail()). */
tog.addEventListener('click',function(){if(isOpen){closeChat();}else{openChat();}});

q('sar-hbclose').addEventListener('click',showConfirm);
q('sar-hbmin').addEventListener('click',minimizeChat);
q('sar-cyes').addEventListener('click',function(){hideConfirm();closeChat();sendEmail(true);try{localStorage.removeItem('sa_last_act');}catch(e){}sess=null;});
q('sar-cno').addEventListener('click',hideConfirm);
q('sar-hbprofile').addEventListener('click',function(){
  if(!user){showToast(sabT('compilaModulo'));return;}
  q('sar-pnome').value=user.name||'';
  q('sar-pcognome').value=user.surname||'';
  q('sar-pemail').value=user.email||'';
  q('sar-ptel').value=user.tel||'';
  q('sar-profov').classList.add('on');
  var ov=document.getElementById('sar-rate-overlay');if(ov)ov.style.display='none';
});
q('sar-pcancel').addEventListener('click',function(){
  q('sar-profov').classList.remove('on');
  var ov=document.getElementById('sar-rate-overlay');if(ov)ov.style.display='';
});
q('sar-psave').addEventListener('click',function(){
  var nome=q('sar-pnome').value.trim();
  var cognome=q('sar-pcognome').value.trim();
  var email=q('sar-pemail').value.trim();
  if(!nome){showToast(sabT('nomeVuoto'));return;}
  if(!cognome){showToast(sabT('cognomeVuoto'));return;}
  if(!/^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/.test(email)){showToast(sabT('emailNonValida'));return;}
  var btnSave=this;btnSave.disabled=true;
  if(sabEmailTemporanea(email)){showToast(sabT('emailTemporanea'));btnSave.disabled=false;return;}

  user={name:nome,surname:cognome,email:email,tel:q('sar-ptel').value.trim()};
  setUser(user);
  btnSave.disabled=false;
  q('sar-profov').classList.remove('on');
  var ov2=document.getElementById('sar-rate-overlay');if(ov2)ov2.style.display='';
  showToast(sabT('datiAggiornati'));
});
/* (fix 9, dicembre 2026) «I MIEI DATI» SI CHIUDE SOLO CON UN CLIC VERO SULLO SPAZIO SCURO: pressione E rilascio tutti e due
   sul velo. Prima bastava il clic, e il browser conta come clic sul velo anche una selezione partita dentro un campo del
   riquadro e finita fuori (il clic va all'elemento che contiene tutti e due i punti, cioe' il velo): il riquadro si chiudeva
   come per un clic a vuoto, con le modifiche non salvate. Vale anche al contrario: premuto sul velo e rilasciato nel
   riquadro non chiude. Sul telefono il tocco manda anche pressione e rilascio, quindi un tocco sul velo chiude come prima. */
var sabProfovGiu=false,sabProfovSu=false;
q('sar-profov').addEventListener('mousedown',function(e){sabProfovGiu=(e.target===this);sabProfovSu=false;});
q('sar-profov').addEventListener('mouseup',function(e){sabProfovSu=(e.target===this);});
q('sar-profov').addEventListener('click',function(e){
  var sabSulVelo=sabProfovGiu&&sabProfovSu;
  sabProfovGiu=false;sabProfovSu=false;
  if(e.target===this&&sabSulVelo){
    this.classList.remove('on');
    var ov=document.getElementById('sar-rate-overlay');if(ov)ov.style.display='';
  }
});
document.addEventListener('keydown',function(e){if(e.key==='Escape'&&isOpen){closeChat();}});
/* «New conversation» and the saved conversations are divs with role="button" and tabindex="0": the Tab key reaches them,
   and here Enter and Space do what the click does. Real buttons, links and fields do not go through here, and neither does
   a key that an element's own listener has already handled (defaultPrevented): it would run twice. */
root.addEventListener('keydown',function(e){
  if(e.key!=='Enter'&&e.key!==' '&&e.key!=='Spacebar') return;
  if(e.defaultPrevented) return;
  var el=e.target;
  if(!el||!el.getAttribute||el.getAttribute('role')!=='button'||/^(BUTTON|A|INPUT|TEXTAREA|SELECT)$/.test(el.tagName)) return;
  e.preventDefault();
  el.click();
});
var mdInsideWidget=false;
document.addEventListener('mousedown',function(e){mdInsideWidget=root.contains(e.target);});
document.addEventListener('click',function(e){
  var haSelezioneTesto=(window.getSelection && window.getSelection().toString().length>0);
  if(isOpen&&!isMobile()&&!root.contains(e.target)&&e.target!==toast&&document.body.contains(e.target)&&!haSelezioneTesto&&!mdInsideWidget){closeChat();}
});

q('sar-sbtn').addEventListener('click',function(){
  var name=q('sar-fname').value.trim(),surn=q('sar-fsurn').value.trim(),email=q('sar-femail').value.trim();
  var errN=q('sar-ferr-name'),errS=q('sar-ferr-surn'),errE=q('sar-ferr-email'),ok=true;
  errN.classList.remove('on');errS.classList.remove('on');errE.classList.remove('on');
  q('sar-fname').classList.remove('err');q('sar-fsurn').classList.remove('err');q('sar-femail').classList.remove('err');
  if(!name){errN.classList.add('on');q('sar-fname').classList.add('err');q('sar-fname').focus();ok=false;}
  if(!surn){errS.classList.add('on');q('sar-fsurn').classList.add('err');if(ok)q('sar-fsurn').focus();ok=false;}
  if(!email||!/^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/.test(email)){errE.classList.add('on');q('sar-femail').classList.add('err');if(ok)q('sar-femail').focus();ok=false;}
  if(!ok)return;
  var btnIniziale=this;btnIniziale.disabled=true;
  var temp=sabEmailTemporanea(email);
  btnIniziale.disabled=false;
  if(temp){q('sar-femail').classList.add('err');q('sar-femail').focus();showToast(sabT('emailTemporanea'));return;}
  user={name:name,surname:surn,email:email,tel:(q('sar-ftel')?q('sar-ftel').value.trim():'')};
  setUser(user);startSess();show('chat');setTimeout(function(){ta.focus()},350);
});
['sar-fname','sar-fsurn','sar-femail','sar-ftel'].forEach(function(id){
  var elEnter=q(id);
  if(elEnter)elEnter.addEventListener('keydown',function(e){
    if(e.key==='Enter'){e.preventDefault();q('sar-sbtn').click();}
  });
});
['sar-fname','sar-fsurn','sar-femail'].forEach(function(id){
  q(id).addEventListener('input',function(){q(id).classList.remove('err');if(id==='sar-fname')q('sar-ferr-name').classList.remove('on');if(id==='sar-fsurn')q('sar-ferr-surn').classList.remove('on');if(id==='sar-femail')q('sar-ferr-email').classList.remove('on');});
});

function msgsToHist(msgsArr){
  return msgsArr.map(function(m){
    return {role:(m.from==='user'?'user':'model'), parts:[{text:m.text||(m.img?sabT('imgAllegata'):'')}]};
  });
}
function resumeOrStartSess(){
  var all=getSess();
  var ultima=all[0];
  var lastAct=null; try{ lastAct=localStorage.getItem('sa_last_act'); }catch(e){}
  var ancoraFresca=lastAct && (Date.now()-parseInt(lastAct)) < 5*60*1000;
  if(ultima && ultima.user && user && ultima.user.email===user.email && ultima.msgs && ultima.msgs.length>0 && ancoraFresca){
    sess={id:ultima.id,ts:ultima.ts,msgs:ultima.msgs.slice(),hist:msgsToHist(ultima.msgs)};
    /* (8 November 2026) The same conversation, resumed after the inactivity close, keeps its mark on another page too
       (see saveSess() and resetInactTimer()). */
    if(ultima.ripresa===true)sess.ripresa=true;
    clearMsgs();
    sess.msgs.forEach(function(m){
      var row=mkRow(m.from==='user'?'user':'bot');
      var d=document.createElement('div');d.className='sar-b '+(m.from==='user'?'user':'bot');
      d.innerHTML=m.from==='user'?esc(m.text||(m.img?sabT('imgAllegata'):'')):parseMsg(m.text||(m.img?sabT('imgAllegata'):''));
      if(m.from==='user'){row.appendChild(d);row.appendChild(mkAvUser());}else{row.appendChild(mkAvBot());row.appendChild(d);}
      msgs.appendChild(row);
    });
    scroll();
  } else {
    startSess();
  }
}
function startSess(){
  sess={id:Date.now().toString(),ts:Date.now(),msgs:[],hist:[]};
  liveShown=false;liveResume=null;attInfoShown=false;clearMsgs();
  sabWaGiro++;sabWaInCorso=false; /* a summary of the previous conversation, arriving now, no longer counts */
  setTimeout(function(){addBot(sabT('benvenuto',user.name,BUSINESS_NAME))},300);
}
function sabCostruisciMemoria(email){
  if(!email) return '';
  try{
    var all=getSess();
    if(!all||!all.length) return '';
    var prec=all.filter(function(s){
      return s && s.user && s.user.email===email && (!sess || s.id!==sess.id) && s.msgs && s.msgs.length;
    });
    if(!prec.length) return '';
    prec.sort(function(a,b){return (b.ts||0)-(a.ts||0);});
    prec=prec.slice(0,3);
    var righe=prec.map(function(s){
      var when='';
      try{ when=s.ts?new Date(s.ts).toLocaleDateString(SAB_LOCALE):''; }catch(e){}
      var testi=s.msgs.filter(function(m){return m && m.from==='user' && m.text;}).map(function(m){return String(m.text);});
      var estratto=testi.join(' | ');
      if(estratto.length>280) estratto=sabTagliaTesto(estratto,280);
      return (when?('('+when+') '):'')+estratto;
    }).filter(function(x){return x;});
    var out=righe.join(String.fromCharCode(10));
    if(out.length>900) out=sabTagliaTesto(out,900);
    return out;
  }catch(e){ return ''; }
}
function saveSess(){
  if(!sess||sess.msgs.length===0)return;
  if(!sess.msgs.some(function(m){return m.from==='user';}))return;
  var all=getSess(),i=all.findIndex(function(s){return s.id===sess.id});
  var d={id:sess.id,ts:sess.ts,user:Object.assign({},user),msgs:sess.msgs.slice()};
  /* (8 November 2026) The mark of the chat resumed after the pause stays with the conversation: if the customer goes
     on from another page within five minutes, resumeOrStartSess() puts it back (see resetInactTimer()). Conversations
     without a pause have no such field, so they are saved as before. */
  if(sess.ripresa===true)d.ripresa=true;
  if(i>=0)all[i]=d;else all.unshift(d);
  if(!setSess(all)&&!_avvisoMemoriaDato){_avvisoMemoriaDato=true;showToast(sabT('cronNonSalvata'));}
}
var _avvisoMemoriaDato=false;

function clearMsgs(){while(msgs.lastChild&&msgs.lastChild!==robanner)msgs.removeChild(msgs.lastChild);msgs.insertBefore(robanner,msgs.firstChild);robanner.classList.remove('on');}
/* The bot replies in the chat summary carry the server's signature.
   The server signs every real reply (sab_firma_risposta) and /transcript checks it: a bot
   line without the right signature stays out of the visitor's copy. The latest signatures
   are kept here, and addBot() attaches the signature to the bubble that comes from that
   reply: same letters and digits, apart from the square brackets (markers) the widget
   removes. `g` is the signed text, saved only when it differs from the one shown. The
   widget's own sentences (welcome, notices) have no signature: the server recognizes them. */
var sabFirmeBot=[];
var SAB_RE_NON_LETTERE=(function(){try{return new RegExp('[^\\p{L}\\p{N}]+','gu');}catch(e){return /[\s!-\/:-@\[-`{-~\u00A0-\u00BF\u2000-\u206F]+/g;}})();
function sabImprontaBot(t){
  return String(t||'').replace(/\[[^\]]*\]/g,'').replace(SAB_RE_NON_LETTERE,'').toLowerCase();
}
function sabRicordaFirmaBot(grezzo,firma){
  if(typeof grezzo!=='string'||!grezzo||typeof firma!=='string'||!firma)return null;
  var voce={g:grezzo,f:firma,i:sabImprontaBot(grezzo)};
  sabFirmeBot.push(voce);
  if(sabFirmeBot.length>6)sabFirmeBot.shift();
  return voce;
}
function sabFirmaDelTesto(t){
  if(!sabFirmeBot.length)return null;
  var imp=sabImprontaBot(t);
  if(!imp)return null;
  for(var i=sabFirmeBot.length-1;i>=0;i--){if(sabFirmeBot[i].i===imp||sabFirmeBot[i].j===imp)return sabFirmeBot[i];}
  return null;
}
/* The lines for /transcript, the same for the normal send and the one on leaving the page. */
function sabVociRiepilogo(lista,nome){
  return lista.map(function(m){
    var v={from:m.from==='user'?nome:BUSINESS_NAME,text:m.text||(m.img?sabT('imgAllegata'):''),isUser:m.from==='user'};
    if(m.from!=='user'&&typeof m.f==='string'&&m.f){v.f=m.f;if(typeof m.g==='string')v.g=m.g;}
    return v;
  });
}
/* For screen readers: the bot's new reply is also written into the hidden box #sar-live (aria-live). It is emptied
   first and then filled, so a reply equal to the one before is read too. Conversations loaded again (history, page
   change) do not go through addBot() and are not read out again. */
function sabAnnuncia(testo){
  var live=q('sar-live');
  if(!live)return;
  live.textContent='';
  setTimeout(function(){live.textContent=String(testo||'').replace(/\s+/g,' ').trim().slice(0,800);},80);
}
function addBot(text){
  removeTyping();
  var row=mkRow('bot');row.appendChild(mkAvBot());
  var d=document.createElement('div');d.className='sar-b bot';d.innerHTML=parseMsg(text);
  row.appendChild(d);msgs.appendChild(row);scroll();
  sabAnnuncia(d.textContent);
  if(sess){
    var voce={from:'bot',text:text};
    var firmata=sabFirmaDelTesto(text);
    if(firmata){voce.f=firmata.f;if(firmata.g!==text)voce.g=firmata.g;}
    sess.hist.push({role:'model',parts:[{text:text}]});sess.msgs.push(voce);saveSess();
  }
  resetInactTimer();
}
function addUser(text,att){
  var row=mkRow('user');
  var d=document.createElement('div');d.className='sar-b user';
  if(text)d.textContent=text;
  if(att&&att.isPdf){
    var chip=document.createElement('div');
    chip.style.cssText='display:flex;align-items:center;gap:7px;margin-top:'+(text?'8px':'0')+';background:rgba(127,127,127,0.18);border-radius:9px;padding:6px 10px';
    chip.innerHTML='<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>'
      +'<span style="font-size:11.5px;color:inherit;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:180px">'+sabEsc(att.name)+'</span>';
    d.appendChild(chip);
  }else if(att&&att.url){
    var img=document.createElement('img');img.src=att.url;img.alt=sabT('imgAllegata');d.appendChild(img);
  }
  row.appendChild(d);row.appendChild(mkAvUser());msgs.appendChild(row);scroll();
}
function showTyping(){var row=mkRow('bot');row.id='sar-typ-row';row.appendChild(mkAvBot());var d=document.createElement('div');d.className='sar-typ';d.innerHTML='<span></span><span></span><span></span>';row.appendChild(d);msgs.appendChild(row);scroll();}

function removeTyping(){var e=q('sar-typ-row');if(e)e.remove();}
function scroll(){setTimeout(function(){msgs.scrollTop=msgs.scrollHeight},50);}

function sabAlleggerisciStoria(st){
  var ultimo=st.length-1,fuori=[];
  st.forEach(function(t,i){
    if(!t||!t.parts||!t.parts.length){return;}
    if(i===ultimo){fuori.push(t);return;}
    var testo=t.parts.filter(function(p){return p&&typeof p.text!=='undefined';});
    var avevaImg=testo.length!==t.parts.length;
    if(!testo.length&&avevaImg){testo=[{text:'[image sent earlier in this conversation]'}];}
    if(testo.length){fuori.push({role:t.role,parts:testo});}
  });
  return fuori;
}

async function doSend(){
  var txt=ta.value.trim();
  if((!txt&&!imgQ)||busy)return;
  var img=imgQ;imgQ=null;clearAP();
  addUser(txt,img);
  resetInactTimer();
  var parts=[];
  if(txt)parts.push({text:txt});
  if(img)parts.push({inlineData:{mimeType:img.mime,data:img.b64}});
  if(sess){sess.hist.push({role:'user',parts:parts});sess.msgs.push({from:'user',text:txt||'',img:!!img});saveSess();}
  ta.value='';ta.style.height='auto';
  busy=true;snd.disabled=true;showTyping();
  var sabAbortCtrl=new AbortController();
  var sabTimeoutId=setTimeout(function(){sabAbortCtrl.abort();},25000);
  try{
    var _fp=getSabFingerprint();
    var _em=user?user.email:'';
    var r=await fetch(sabUrl('/chat'),{
      method:'POST',headers:{'Content-Type':'application/json','X-Sab-Fp':_fp,'X-Sab-User':_em},
      signal:sabAbortCtrl.signal,
      /* `ripresa` only in a chat reopened after the automatic close (see resetInactTimer()): every other request stays
         exactly as before, without the field. */
      body:JSON.stringify(Object.assign({
        contents:sess?sabAlleggerisciStoria(sess.hist.slice(-60)):parts,
        modo:'chat',
        memoria:sabCostruisciMemoria(_em)
      },(sess&&sess.ripresa)?{ripresa:true}:{}))
    });
    clearTimeout(sabTimeoutId);
    var data=await r.json();
    if(data&&data.rate_limited){
      removeTyping();
      setLocalBlock(data.retry_after||86400, data.tomorrow||null);
      showRateLimit(data.tomorrow||null);
      busy=false;updSnd();
      return;
    }
    /* Safety ceiling of the whole site: it is not a fault and it does not last a few seconds, so it gets its own
       sentence with the business email instead of «try again in a few seconds». */
    if(data&&data.tetto_sito){
      removeTyping();
      if(sess){sess.hist.pop();saveSess();}
      addBot(sabT('chatMoltoRichiesta',NOTIFY));
      if(sess){sess.hist.pop();saveSess();}
      busy=false;updSnd();
      return;
    }
    /* A PDF above the daily limit: the server did not call the engine. Fixed sentence with the business email, as for
       the site ceiling: the message with the PDF and the sentence stay out of the history sent to the engine. Do not let
       the engine write this answer: it can pretend it read the PDF (see pdf_oltre_il_limite() in class-module-chat.php). */
    if(data&&data.pdf_limite){
      removeTyping();
      if(sess){sess.hist.pop();saveSess();}
      addBot(sabT('pdfLimiteGiorno',NOTIFY));
      if(sess){sess.hist.pop();saveSess();}
      busy=false;updSnd();
      return;
    }
    if(data&&data.ai_overload){
      removeTyping();
      if(sess){sess.hist.pop();saveSess();}
      addBot(sabT('servizioOccupato'));
      if(sess){sess.hist.pop();saveSess();}
      busy=false;updSnd();
      return;
    }
    if(data&&data.error){
      if(sess){sess.hist.pop();saveSess();}
      addBot(sabT('servizioErrore',NOTIFY));
      if(sess){sess.hist.pop();saveSess();}
      busy=false;updSnd();
      return;
    }
    var rep=data&&data.candidates&&data.candidates[0]&&data.candidates[0].content&&data.candidates[0].content.parts&&data.candidates[0].content.parts[0]?data.candidates[0].content.parts[0].text:'';
    if(data&&data.sab_transcript_token){ window.sabTranscriptToken=data.sab_transcript_token; try{localStorage.setItem('sab_trtok_v1',data.sab_transcript_token);}catch(e){} }
    /* The signature is for the EXACT text the server sent, before any cleaning. */
    var sabFirmaRisposta=(data&&typeof data.sab_firma_risposta==='string')?sabRicordaFirmaBot(rep,data.sab_firma_risposta):null;
    rep=(rep||'').trim()||sabT('nonHoCapito',NOTIFY);
    rep=rep.replace(/\u2014/g,',').replace(/\u2013/g,'-');
    rep=rep.replace(/^\s*[.\-\u2013\u2014]{1,3}\s*\n+/,'').trim();
    /* The model's internal reasoning, if it wrote it in the reply: see sabTogliRagionamento().
       If it removed something, this reply's signature must also recognize the text without the reasoning, since the
       bubble will show that one (`j` next to `i`): otherwise addBot() finds no signature and in the summary the bot line
       becomes «not verified». The server removes the same reasoning from the signed text (pulisci_testo_bot()). */
    var sabSenzaRagionamento=sabTogliRagionamento(rep);
    if(sabFirmaRisposta&&sabSenzaRagionamento!==rep)sabFirmaRisposta.j=sabImprontaBot(sabSenzaRagionamento);
    rep=sabSenzaRagionamento;
    var hasLive=rep.indexOf('[LIVE]')>-1;

    if(hasLive){
      var userAsksLive=sabParoleChiave('kwLive').test(txt)||SAB_RE_CONTATTI.test(txt);
      if(!liveShown||userAsksLive){
        liveShown=true;generateLiveResume();
      }else{
        rep=rep.replace(/\[LIVE\]\s*[.,;:!?]?/g,'').trim();
        hasLive=false;
      }
    }

    rep=sabPulisciMarcatoriSpenti(rep,{live:hasLive,booking:false,autobook:false,preventivo:false,portfolio:false,audit:false});

    addBot(rep);
  }catch(e){
    clearTimeout(sabTimeoutId);
    if(sess){sess.hist.pop();saveSess();}
    addBot(sabT('prevConnessioneKo',NOTIFY,PHONE_DISPLAY));
    if(sess){sess.hist.pop();saveSess();}
  }
  busy=false;updSnd();

  try{ localStorage.setItem('sa_last_act',Date.now()); }catch(e){}
  sabArmaFine(); /* (fix 9) the five minutes of the summary count from the end of the last exchange, like sa_last_act */
}
snd.addEventListener('click',doSend);
ta.addEventListener('keydown',function(e){
  if(e.isComposing||e.keyCode===229) return;
  if(e.key==='Enter'&&!e.shiftKey){
    if(busy) return;
    e.preventDefault();
    doSend();
  }
});
ta.addEventListener('focus',function(){setTimeout(applyVVP,300);});
/* ⚠⚠ scrollHeight NON comprende il bordo, ma `height` con box-sizing:border-box
     SI'. Scrivendo `height = scrollHeight` si perdevano ogni volta i 3px dei due
     bordi, il testo sbordava di quei 3px e compariva la barra di scorrimento:
     anche con una riga sola, e non se ne andava piu' nemmeno cancellando tutto,
     perche' a ogni battuta si riscriveva la stessa altezza sbagliata.
     A riposo non si vedeva, perche' li' l'altezza e' `auto` e il bordo lo conta
     il browser da se'. Qui i bordi si riaggiungono a mano. */
  function sabAltezzaCampo(){
    ta.style.height='auto';
    var st=getComputedStyle(ta);
    var bordi=st.boxSizing==='border-box'
      ? (parseFloat(st.borderTopWidth)||0)+(parseFloat(st.borderBottomWidth)||0)
      : 0;
    var h=Math.min(ta.scrollHeight+bordi,90);
    ta.style.height=h+'px';
    /* ⚠ scrollHeight e' un INTERO: arrotonda per difetto. Con una riga da 20,3px
       piu' 18 di spaziatura il contenuto e' 38,3 ma scrollHeight risponde 38, e
       quel terzo di pixel perso basta al browser per tirare fuori la barra:
       ecco perche' ricompariva scrivendo e poi cancellando tutto. Qui si
       verifica il risultato e, solo se serve davvero, si aggiunge un pixel. */
    if(h<90&&ta.scrollHeight>ta.clientHeight){ta.style.height=Math.min(h+1,90)+'px';}
  }
  ta.addEventListener('input',function(){sabAltezzaCampo();updSnd();});
function updSnd(){snd.disabled=(ta.value.trim()===''&&!imgQ)||busy;}

(function(){
  var SR=window.SpeechRecognition||window.webkitSpeechRecognition;
  if(!SR||!mic) return;
  mic.style.display='flex';
  var rec=new SR();
  rec.lang=SAB_LOCALE;
  rec.interimResults=true;
  rec.maxAlternatives=1;
  rec.continuous=true;
  var ascolto=false, baseValue='', micTimeoutMax=null, micTimeoutSilenzio=null;
  mic.addEventListener('click',function(){
    if(ascolto){ rec.stop(); return; }
    try{
      baseValue = ta.value.trim() ? ta.value.trim()+' ' : '';
      rec.start();
    }catch(e){}
  });
  function armaTimeoutSilenzio(){
    if(micTimeoutSilenzio) clearTimeout(micTimeoutSilenzio);
    micTimeoutSilenzio=setTimeout(function(){ if(ascolto) rec.stop(); },3200);
  }
  rec.onstart=function(){
    ascolto=true; mic.classList.add('sar-mic-on');
    micTimeoutMax=setTimeout(function(){ if(ascolto) rec.stop(); },60000);
    armaTimeoutSilenzio();
  };
  rec.onresult=function(ev){
    var testo='';
    for(var i=0;i<ev.results.length;i++) testo+=ev.results[i][0].transcript;
    ta.value = baseValue + testo;
    ta.dispatchEvent(new Event('input'));
    armaTimeoutSilenzio();
  };
  rec.onerror=function(ev){
    if(ev.error==='not-allowed'||ev.error==='service-not-allowed') showToast(sabT('micNegato'));
    else if(ev.error!=='no-speech'&&ev.error!=='aborted') showToast(sabT('micNonSentito'));
  };
  rec.onend=function(){
    ascolto=false; mic.classList.remove('sar-mic-on'); ta.focus();
    if(micTimeoutMax){clearTimeout(micTimeoutMax);micTimeoutMax=null;}
    if(micTimeoutSilenzio){clearTimeout(micTimeoutSilenzio);micTimeoutSilenzio=null;}
  };
})();

/* The first time, the notice with the size limit comes first and the file picker opens 900 ms
   later, as in the complete edition: opened together, on phones the picker covered the screen
   and the notice could not be read. 900 ms is short enough for the browser to still treat the
   opening as an answer to the tap. A second tap during the wait opens the picker at once (and only
   once); a chat closed during the wait opens nothing. */
var sabAttesaSelettore=0;
att.addEventListener('click',function(){
  if(sabAttesaSelettore){clearTimeout(sabAttesaSelettore);sabAttesaSelettore=0;fi.click();return;}
  if(!attInfoShown){
    attInfoShown=true;
    showToast(sabT('allegatoLimite',MAX_IMG_TESTO));
    sabAttesaSelettore=setTimeout(function(){sabAttesaSelettore=0;if(isOpen){fi.click();}},900);
    return;
  }
  fi.click();
});
fi.addEventListener('change',function(e){
  var f=e.target.files[0];if(!f)return;
  if(f.size>MAX_IMG){showToast(sabT('allegatoTroppoGr',MAX_IMG_TESTO));e.target.value='';return;}
  var isPdf=f.type==='application/pdf';

  if(isPdf&&!LEGGE_PDF){showToast(sabT('allegatoNientePdf'));e.target.value='';return;}
  if(!isPdf&&!f.type.match(/^image\/(jpeg|png|webp|gif)$/)){showToast(sabT('allegatoFormato'));e.target.value='';return;}
  var rd=new FileReader();
  rd.onload=function(ev){
    var url=ev.target.result;
    if(isPdf){
      imgQ={b64:url.split(',')[1],mime:f.type,url:url,name:f.name,isPdf:isPdf};
      ap.innerHTML='';
      var chip=document.createElement('div');
      chip.style.cssText='display:flex;align-items:center;gap:7px;background:#fff;border:1.5px solid #e5e5e5;border-radius:9px;padding:6px 10px;max-width:100%';
      chip.innerHTML='<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#d92b2b" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>'
        +'<span style="font-size:11.5px;color:#555;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">'+sabEsc(f.name)+'</span>';
      ap.appendChild(chip);
      ap.appendChild(aprm);ap.classList.add('on');updSnd();
    }else{
      var testImg=new Image();
      testImg.onload=function(){
        var pronta=sabImmagineAdatta(testImg,f.type,f.size),pUrl=pronta?pronta.url:url,pMime=pronta?pronta.mime:f.type;
        imgQ={b64:pUrl.split(',')[1],mime:pMime,url:pUrl,name:f.name,isPdf:isPdf};
        ap.innerHTML='';
        var img=document.createElement('img');img.src=pUrl;img.alt=sabT('allegatoAnteprima');
        ap.appendChild(img);
        ap.appendChild(aprm);ap.classList.add('on');updSnd();
      };
      testImg.onerror=function(){
        showToast(sabT('allegatoRotto'));
      };
      testImg.src=url;
    }
  };
  rd.readAsDataURL(f);e.target.value='';
});
/* The image made ready for every AI engine, or null when it is fine as it is.
   Gemini does not accept GIF and OpenAI only still ones: a GIF is sent as PNG (its
   first frame). Claude refuses images over 8000 pixels per side or too heavy: over
   2560 pixels on the long side the photo is scaled down. The original is kept when
   the copy is not needed and not lighter, when it exceeds the widget limit or when
   the browser cannot make it.
   (audit November 2026, AD3) The WEIGHT too: Claude refuses an image over 5 MB counted on the base64 text (about
   3.7 MB of file), and a PNG within 2560 pixels was sent as it was up to the widget limit (5.8-10 MB). Every image
   heavier than 3.5 MB becomes a JPEG of quality 0.85 on a white background (a transparent PNG gets the white
   background), and if it is still too heavy it is scaled down once. Images under 3.5 MB and within 2560 pixels stay
   as before. */
function sabImmagineAdatta(im,tipo,peso){
  var LATO=2560,PESO_MAX=3670016,w=im.naturalWidth||im.width,h=im.naturalHeight||im.height;
  if(!w||!h)return null;
  var gif=(tipo==='image/gif'),lungo=Math.max(w,h);
  if(!gif&&lungo<=LATO&&peso<=PESO_MAX)return null;
  var k=(lungo>LATO)?LATO/lungo:1,jpg=(tipo==='image/jpeg'),r=null;
  function disegna(scala,comeJpg,qualita){
    var cw=Math.max(1,Math.round(w*scala)),ch=Math.max(1,Math.round(h*scala)),mime=comeJpg?'image/jpeg':'image/png';
    var cv=document.createElement('canvas');cv.width=cw;cv.height=ch;
    var cx=cv.getContext('2d');if(!cx)return null;
    if(comeJpg){cx.fillStyle='#fff';cx.fillRect(0,0,cw,ch);}
    cx.drawImage(im,0,0,cw,ch);
    var out=comeJpg?cv.toDataURL(mime,qualita):cv.toDataURL(mime);
    if(!out||out.indexOf('data:'+mime+';base64,')!==0)return null;
    return {url:out,mime:mime,peso:Math.ceil((out.length-out.indexOf(',')-1)*3/4)};
  }
  try{
    if(gif||lungo>LATO)r=disegna(k,jpg,0.9);
    if(!r||r.peso>PESO_MAX)r=disegna(k,true,0.85);
    if(r&&r.peso>PESO_MAX)r=disegna(k*Math.sqrt(PESO_MAX/r.peso)*0.9,true,0.85);
  }catch(e){return null;}
  if(!r)return null;
  if(r.peso>MAX_IMG)return null;
  if(!gif&&lungo<=8000&&r.peso>=peso)return null;
  return {url:r.url,mime:r.mime};
}
aprm.addEventListener('click',clearAP);
function clearAP(){imgQ=null;ap.innerHTML='';ap.appendChild(aprm);ap.classList.remove('on');updSnd();}

hbhist.addEventListener('click',function(){renderHist();show('history');});
hbback.addEventListener('click',function(){if(viewHist)exitViewHist();else show('chat');});
roback.addEventListener('click',exitViewHist);
function renderHist(){
  var all=getSess();hl.innerHTML='';
  var nuova=document.createElement('div');nuova.id='sar-newchat';nuova.setAttribute('role','button');nuova.tabIndex=0;
  nuova.innerHTML='<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg><span>'+sabEsc(sabT('cronNuovaConv'))+'</span>';
  nuova.addEventListener('click',function(){saveSess();sendEmail(true);startSess();show('chat');});
  hl.appendChild(nuova);

  if(all.length===0){
    var vuoto=document.createElement('div');vuoto.id='sar-he';vuoto.textContent=sabT('cronVuota');
    hl.appendChild(vuoto);return;
  }
  all.forEach(function(s){
    var d=document.createElement('div');d.className='sar-hi';d.setAttribute('role','button');d.tabIndex=0;
    var dt=new Date(s.ts).toLocaleDateString(SAB_LOCALE,{day:'2-digit',month:'2-digit',year:'numeric'});
    var tm=new Date(s.ts).toLocaleTimeString(SAB_LOCALE,{hour:'2-digit',minute:'2-digit'});
    var full=(s.user?((s.user.name||'')+' '+(s.user.surname||'')).trim():sabT('utenteAnonimo'));
    var prv=s.msgs.find(function(m){return m.from==='user';});
    prv=prv?(prv.text||sabT('imgBreve')):'';
    /* The number of messages goes through a translated phrase in label form ("Messages: 5"), right
       with any number in every language. A page from an old cache without the phrase keeps the
       previous "5 msg" instead of showing the name of the key. */
    d.innerHTML='<div class="sar-hii"><div class="sar-hin">'+esc(full)+'</div><div class="sar-hid">'+dt+' \u00B7 '+tm+' \u00B7 '+sabEsc(typeof SAB_I18N.cronNumMsg==='string'?sabT('cronNumMsg',s.msgs.length):s.msgs.length+' msg')+'</div><div class="sar-hip">'+esc(prv)+'</div></div><button class="sar-hdel" title="'+sabEscAttr(sabT('cronElimina'))+'">\u2715</button>';
    d.querySelector('.sar-hdel').addEventListener('click',function(ev){ev.stopPropagation();setSess(getSess().filter(function(x){return x.id!==s.id;}));renderHist();});
    d.addEventListener('click',function(){viewSession(s);});
    hl.appendChild(d);
  });
}
function viewSession(s){
  viewHist=true;clearMsgs();
  var dt=new Date(s.ts).toLocaleDateString(SAB_LOCALE,{day:'2-digit',month:'2-digit',year:'numeric'});
  rotext.textContent=sabT('cronSessioneDel',dt);
  robanner.classList.add('on');ia.style.display='none';
  var ov=document.getElementById('sar-rate-overlay');if(ov)ov.style.display='none';
  s.msgs.forEach(function(m){
    var row=mkRow(m.from==='user'?'user':'bot');
    var d=document.createElement('div');d.className='sar-b '+(m.from==='user'?'user':'bot');
    d.innerHTML=m.from==='user'?esc(m.text||(m.img?sabT('imgAllegata'):'')):parseMsg(m.text||(m.img?sabT('imgAllegata'):''));
    if(m.from==='user'){row.appendChild(d);row.appendChild(mkAvUser());}else{row.appendChild(mkAvBot());row.appendChild(d);}
    msgs.appendChild(row);
  });
  show('chat');scroll();
}
function exitViewHist(){
  viewHist=false;ia.style.display='';robanner.classList.remove('on');clearMsgs();
  var ov=document.getElementById('sar-rate-overlay');if(ov)ov.style.display='';
  if(sess){sess.msgs.forEach(function(m){
    var row=mkRow(m.from==='user'?'user':'bot');
    var d=document.createElement('div');d.className='sar-b '+(m.from==='user'?'user':'bot');
    d.innerHTML=m.from==='user'?esc(m.text||(m.img?sabT('imgAllegata'):'')):parseMsg(m.text||(m.img?sabT('imgAllegata'):''));
    if(m.from==='user'){row.appendChild(d);row.appendChild(mkAvUser());}else{row.appendChild(mkAvBot());row.appendChild(d);}
    msgs.appendChild(row);
  });scroll();}
  show('chat');
}
q('sar-hclear').addEventListener('click',function(){if(confirm(sabT('cronEliminaTutto'))){setSess([]);renderHist();}});

async function sendEmail(forza){
  if(!sess||!user)return;
  var msgsSnapshot=sess.msgs.slice();
  var tsSnapshot=sess.ts;
  var um=msgsSnapshot.filter(function(m){return m.from==='user';});
  if(um.length===0)return;
  /* (fix 9, December 2026) THE FINAL SUMMARY: it leaves only when the conversation is really over, that is with the
     confirmed X of the chat, with «Start a new conversation» (forza=true) and after five minutes without activity
     (sabArmaFine()). Closing the window with the button, with Esc or clicking outside does not come here any more: the
     visitor reopens and goes on, and every close sent a piece of the conversation to the owner and used up the three
     summaries an hour of the visitor's address. It is sent only if the conversation grew since the last hand-over (count
     in the browser, see sabInvLeggi()). With forza=true it is sent also when the last version is already «waiting» on the
     site (a=1): the site sends it at once instead of waiting and, if it had already sent it, answers ok without sending it
     again (it remembers how far it got). ⚠ forza===true and not just forza: hooked to an event the function would get the
     event object, and must not force. */
  var _id=sess.id,_n=sabVersioneRiepilogo(msgsSnapshot),_inv=sabInvLeggi(_id);
  /* (review) Forced only when THIS tab has exactly the waiting version: a tab left behind (older version in memory,
     another tab went on and handed over more) must not send its shorter copy; the waiting one leaves by itself. */
  if(_n<_inv.n||(_n===_inv.n&&!(forza===true&&_inv.a)))return;
  sabInvScrivi({id:_id,n:_n,a:0});
  var nome=((user.name+' '+(user.surname||'')).trim());
  var data=new Date(tsSnapshot).toLocaleString(SAB_LOCALE);

  var userMsgs=sabVociRiepilogo(msgsSnapshot,nome);

  /* ⚠ The answer must be read: a 403 or a 429 is not a summary sent. On failure the count goes back and the next attempt
     (the five minutes, leaving the page) starts again. If instead it is the site's mail that fails, the site keeps the
     summary, tries again by itself and answers ok (see consegna_riepilogo()): the widget must not send it again. */
  try{
    var _r=await fetch(sabUrl('/transcript'),{
      method:'POST',headers:{'Content-Type':'application/json'},
      body:JSON.stringify({name:nome,email:user.email,date:data,messages:userMsgs,cid:_id,n:_n,token:(window.sabTranscriptToken||'')})
    });
    if(!_r||!_r.ok)sabInvTorna(_id,_n,_inv);
  }catch(e){sabInvTorna(_id,_n,_inv);console.warn('[Sabriel] transcript:',e);}
}

/* THE WHATSAPP BUTTON WAITS FOR THE SUMMARY WITHOUT BLOCKING THE OPENING. The wait was there so that the message to the
   team carries the summary of the conversation (the engine prepares it while the contact card shows up). Before, the click
   was stopped and the window opened AFTER the wait: on iPhone and Firefox a window opened that late is blocked as a popup
   and WhatsApp never opened; after a page change, with no summary on its way, four seconds were lost for nothing; and every
   tap prepared its own window. Now, while the summary is being prepared (four seconds at most), the button says «Preparing
   your message…» and cannot be pressed; as soon as it is ready the button is normal again, with the summary already in its
   address, and a tap opens WhatsApp right away like any link. No empty window opened first and filled later: on iPhone the
   page behind stops and the window stayed blank. sabWaGiro counts the summaries: one from a conversation closed in the
   meantime, or overtaken by a newer one, is thrown away. */
var sabWaGiro=0,sabWaInCorso=false;
function sabWaPronto(giro){
  if(giro!==sabWaGiro) return;
  sabWaInCorso=false;
  document.querySelectorAll('.sar-lbtn-wa').forEach(function(a){
    a.href=buildWaLink();
    if(a.classList.contains('sar-wa-attesa')){
      a.classList.remove('sar-wa-attesa');
      a.removeAttribute('aria-disabled');
      var t=a.querySelector('.sar-wa-txt');
      if(t) t.textContent=sabT('liveWhatsapp');
    }
  });
}
async function generateLiveResume(){
  if(!sess||sess.msgs.length<2){liveResume=null;return;}
  var sabGiro=++sabWaGiro;
  sabWaInCorso=true;
  var sabTetto=setTimeout(function(){sabWaPronto(sabGiro);},4000);
  try{
    var nome=user?((user.name+' '+(user.surname||'')).trim()):sabT('utenteAnonimo');
    var tuttiMsgs=sess.msgs.map(function(m){return(m.from==='user'?nome:'Bot')+': '+(m.text||sabT('imgBreve'));}).join('\n');

    var sabEtRisposta=sabT('waBriefingEtichettaRisposta');
    var prompt=sabT('waBriefingPrompt',BUSINESS_NAME,nome,sabEtRisposta,tuttiMsgs);
    var _fp=getSabFingerprint();
    var _em=user?user.email:'';
    var r=await fetch(sabUrl('/chat'),{
      method:'POST',headers:{'Content-Type':'application/json','X-Sab-Fp':_fp,'X-Sab-User':_em},
      body:JSON.stringify({contents:[{role:'user',parts:[{text:prompt}]}],modo:'briefing'})
    });
    var d=await r.json();
    var raw=d&&d.candidates&&d.candidates[0]&&d.candidates[0].content&&d.candidates[0].content.parts&&d.candidates[0].content.parts[0]?d.candidates[0].content.parts[0].text:'';
    if(sabGiro===sabWaGiro) liveResume=raw.trim()||null;
  }catch(e){if(sabGiro===sabWaGiro) liveResume=null;}
  clearTimeout(sabTetto);
  sabWaPronto(sabGiro);
}

function buildWaLink(){
  var info=user?((user.name+' '+(user.surname||'')).trim())+' - '+user.email+(user.tel?' - '+user.tel:''):sabT('utenteAnonimo');
  var body='';
  if(liveResume){

    var sabEt=sabT('waBriefingEtichettaRisposta').replace(/[.*+?^${}()|[\]\\]/g,'\\$&');
    var resumeClean=liveResume.replace(new RegExp(sabEt+'[^\n]*','gi'),'').replace(/\n{3,}/g,'\n\n').trim();
    body='\n\n'+resumeClean;
  }else if(sess&&sess.msgs.length>0){
    var um=sess.msgs.filter(function(m){return m.from==='user';}).slice(-3);
    body='\n\n'+sabT('waUltimiMsg')+'\n'+um.map(function(m){return '- '+(m.text||sabT('imgBreve'));}).join('\n');
  }
  var txt='\uD83D\uDD14 '+sabT('waChatDa')+' '+info+body+sabT('rispondiQui');
  return 'https://wa.me/'+WA_NUM.replace(/[^0-9]/g,'')+'?text='+encodeURIComponent(sabTagliaTesto(txt,950));
}
/* While the summary is being prepared a tap does nothing (the button says so); then it is a normal link, opened by the
   browser inside the visitor's gesture, with the address rebuilt now (the summary, or the last messages if there is none). */
document.addEventListener('click', function(e){
  var waBtn = e.target.closest && e.target.closest('.sar-lbtn-wa');
  if(!waBtn) return;
  if(waBtn.classList.contains('sar-wa-attesa')){ e.preventDefault(); return; }
  try{ waBtn.href=buildWaLink(); }catch(_){}
});

document.addEventListener('click',function(e){
  var b=e.target.closest&&e.target.closest('.sar-msg-send');
  if(!b)return;
  e.preventDefault();
  sarSendMsg(b);
});
function buildMailLink(){
  var sub=sabT('emailOggetto',BUSINESS_NAME)+(user?' - '+user.name:'');
  var body=sabT('emailCorpo')+(user?sabT('emailNome',(user.name+' '+(user.surname||'')).trim())+'\n'+sabT('emailEmail',user.email)+'\n':'');
  if(sess&&sess.msgs.length>0){body+='\n'+sabT('mailChatSep')+'\n'+sess.msgs.map(function(m){return(m.from==='user'?(user?user.name:sabT('utenteAnonimo')):BOT_NAME_LIVE)+': '+(m.text||sabT('imgBreve'));}).join('\n');}
  return 'mailto:'+NOTIFY+'?subject='+encodeURIComponent(sub)+'&body='+encodeURIComponent(sabTagliaTesto(body,1800));
}
function buildLiveHTML(){
  var waIcon='<svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>';
  return '<p class="sar-live-txt">'+sabEsc(sabT('liveContattaci'))+'</p>'
    +(WA_NUM?'<a href="'+sabEscAttr(buildWaLink())+'" target="_blank" rel="noopener" class="sar-lbtn sar-lbtn-wa'+(sabWaInCorso?' sar-wa-attesa" aria-disabled="true':'')+'">'+waIcon+' <span class="sar-wa-txt">'+sabEsc(sabT((sabWaInCorso&&typeof SAB_I18N.livePreparo==='string')?'livePreparo':'liveWhatsapp'))+'</span></a>':'')
    +(NOTIFY?'<a href="'+sabEscAttr(buildMailLink())+'" class="sar-lbtn sar-lbtn-em">'+sabEsc(sabT('scriviViaEmail'))+'</a>':'')
    +(PHONE_DISPLAY?'<a href="tel:'+sabEscAttr(PHONE_DISPLAY.replace(/[^0-9+]/g,''))+'" class="sar-lbtn sar-lbtn-em">\uD83D\uDCDE '+sabEsc(PHONE_DISPLAY)+'</a>':'')
    +'<div class="sar-msg-box">'
    +'<textarea class="sar-msg-ta" placeholder="'+sabEscAttr(sabT('oppureScrivi'))+'"></textarea>'
    +'<button type="button" class="sar-msg-send">'+sabEsc(sabT('invioMessaggio'))+'</button>'
    +'</div>';
}

async function sarSendMsg(btn){
  var box=btn.closest('.sar-msg-box');
  if(!box)return;
  var msgTa=box.querySelector('.sar-msg-ta');
  if(!msgTa||!msgTa.value.trim()){showToast(sabT('scriviPrima'));return;}
  var testo=msgTa.value.trim();
  btn.disabled=true;btn.textContent=sabT('invioInCorso');
  var nome=user?((user.name+' '+(user.surname||'')).trim()):sabT('utenteAnonimo');
  var emailU=user?user.email:'-';
  var telU=user&&user.tel?user.tel:'-';
  /* ⚠ M12 (chat 9): if the server says no with a real sentence (for example too many
     messages in an hour), that sentence is shown: before, the visitor always read
     «Sending error. Please try again.» and kept retrying for nothing. Never an
     internal code: only texts with a space inside. */
  var sabMsgServer='';
  try{
    var risposta=await fetch(sabUrl('/quick-message'),{
      method:'POST',
      headers:{'Content-Type':'application/json'},
      body:JSON.stringify({nome:nome,email:emailU,telefono:telU,messaggio:testo})
    });
    var risultato=await risposta.json();
    if(!risultato.ok){
      if(typeof risultato.error==='string'&&/\s/.test(risultato.error)) sabMsgServer=risultato.error;
      throw new Error(risultato.error||sabT('invioKo'));
    }
    box.innerHTML='<div style="text-align:center;padding:12px;background:#f0fdf4;border-radius:10px;'
      +'font-size:13px;color:#15803d;font-weight:600">'
      +''+sabEsc(sabT('invioOk'))+'</div>';
  }catch(e){
    btn.disabled=false;btn.textContent=sabT('invioMessaggio');
    showToast(sabMsgServer||sabT('invioErrore'));
  }
}

(function(){
  if(!LOGO_URL_LIVE) return;
  var avEl=document.getElementById('sar-av');
  if(avEl){ avEl.style.backgroundImage='none'; avEl.innerHTML='<img src="'+sabEscAttr(LOGO_URL_LIVE)+'" alt="" style="width:100%;height:100%;object-fit:contain">'; }
  var wlogoEl=document.querySelector('.sar-wlogo');
  if(wlogoEl){ wlogoEl.style.backgroundImage='none'; wlogoEl.innerHTML='<img src="'+sabEscAttr(LOGO_URL_LIVE)+'" alt="" style="width:100%;height:100%;object-fit:contain;border-radius:9px">'; }
})();

/* The placeholder the field had before the daily limit replaced it, to put it back when the limit
   is over. Saved only the first time: while the limit lasts showRateLimit() runs again at every
   reopening, and by then the field already says "Daily limit reached". */
var sabSegnapostoPrima=null;
function showRateLimit(tomorrow){
  var taEl=document.getElementById('sar-ta');
  var sndEl=document.getElementById('sar-snd');
  if(taEl){if(sabSegnapostoPrima===null){sabSegnapostoPrima=taEl.placeholder;}taEl.disabled=true;taEl.placeholder=sabT('limiteGiornaliero');}
  if(sndEl) sndEl.disabled=true;

  var existing=document.getElementById('sar-rate-overlay');
  if(existing){existing.style.display='';return;}

  var container=document.getElementById('sar-sc-c');
  if(!container)container=document.getElementById('sar-win');
  container.style.position='relative';
  container.style.overflow='hidden';

  var whenText=tomorrow?sabT('limiteDal',tomorrow):sabT('limiteDomani');

  /* Translations and the date go in as TEXT (sabEsc), like oppureScrivi and cronElimina already
     did: a language pack is loaded before the plugin's own files and must not be able to put
     markup into the chat. None of these phrases carries markup of its own. */
  var overlay=document.createElement('div');
  overlay.className='sar-rate-overlay';
  overlay.id='sar-rate-overlay';
  overlay.innerHTML=
    '<div class="sar-rate-icon">\uD83D\uDD12</div>'
    +'<div class="sar-rate-tag">'+sabEsc(BOT_NAME_LIVE)+' &middot; '+sabEsc(sabT('statoOnline'))+'</div>'
    +'<div class="sar-rate-title">'+sabEsc(sabT('limiteTitolo'))+'</div>'
    +'<div class="sar-rate-sub">'+sabEsc(sabT('limiteRaggiunto'))+'</div>'
    +'<div class="sar-rate-when">\uD83D\uDCC5\u00a0'+sabEsc(whenText)+'</div>'
    +'<div class="sar-rate-divider"></div>'
    +'<div class="sar-rate-cta-label">'+sabEsc(sabT('limiteContattaci'))+'</div>'
    +'<div class="sar-rate-btns">'
    +(WA_NUM?'<a class="sar-rate-btn wa" href="https://wa.me/'+sabEscAttr(WA_NUM.replace(/[^0-9]/g,''))+'" target="_blank" rel="noopener">WhatsApp</a>':'')
    +(NOTIFY?'<a class="sar-rate-btn em" href="mailto:'+sabEscAttr(NOTIFY)+'">'+sabEsc(sabT('limiteEmail'))+'</a>':'')
    +'</div>';
  container.appendChild(overlay);
}
/* The daily limit is over: /chat/status says so (after "Unlock the limits", or on another network
   when the count was on the IP), or its time has run out. Hiding the box was not enough: the field
   and the send button stayed disabled with "Daily limit reached" until the page was reloaded, and
   the box came back on closing the profile or an old conversation (they show it again with
   display ''). Now the box is removed and the field gets back its placeholder and works again; the
   send button follows the field as usual (updSnd). */
function sabTogliLimite(){
  var ov=document.getElementById('sar-rate-overlay');
  if(ov&&ov.parentNode){ov.parentNode.removeChild(ov);}
  if(ta){ta.disabled=false;if(sabSegnapostoPrima!==null){ta.placeholder=sabSegnapostoPrima;sabSegnapostoPrima=null;}}
  updSnd();
}
function getSabFingerprint(){
  var d=[
    navigator.userAgent,
    navigator.language||'',
    (screen.width||0)+'x'+(screen.height||0),
    screen.colorDepth||0,
    new Date().getTimezoneOffset(),
    navigator.hardwareConcurrency||0,
    navigator.platform||'',
    navigator.cookieEnabled?'1':'0',
    (navigator.plugins||[]).length
  ].join('|');
  var h=0;
  for(var i=0;i<d.length;i++){h=((h<<5)-h)+d.charCodeAt(i);h|=0;}
  return Math.abs(h).toString(36);
}
function getSabBlockKey(){return 'sab_blk_v1';}
function checkLocalBlock(){
  try{
    var b=JSON.parse(localStorage.getItem(getSabBlockKey())||'null');
    if(b&&b.until&&b.until>Date.now()) return b;
  }catch(e){}
  return null;
}
function setLocalBlock(retryAfterSec,tomorrow){
  try{
    localStorage.setItem(getSabBlockKey(),JSON.stringify({
      until:Date.now()+retryAfterSec*1000,
      tomorrow:tomorrow||null
    }));
  }catch(e){}
}
function minimizeChat(){
  stopInactTimer();
  isOpen=false;win.classList.remove('open');tog.classList.remove('open');
  tog.setAttribute('aria-expanded','false');
  ripristinaBolla();
  unlockBody();
  if(sess&&sess.msgs.filter(function(m){return m.from==='user';}).length>0){ndot.style.opacity='1';}
}
function showConfirm(){q('sar-confirm').classList.add('on');}
function hideConfirm(){q('sar-confirm').classList.remove('on');}

function mkAvBot(){
  var av=document.createElement('div');av.className='sar-av-sm bot';
  if(LOGO_URL_LIVE){
    var img=document.createElement('img');img.src=LOGO_URL_LIVE;img.alt='';
    img.style.width='100%';img.style.height='100%';img.style.objectFit='contain';
    img.onerror=function(){av.innerHTML='<span style="font-size:10px;font-weight:800;color:var(--sab-on-avatar)">'+sabEsc(sabIniziale(BOT_NAME_LIVE))+'</span>';};
    av.appendChild(img);
  } else {
    /* One colour for the bot initial, worked out from the avatar background (--sab-on-avatar), as in the
       header and on the welcome screen: before, it took the bot name colour, dark on dark with a light header. */
    av.innerHTML='<span style="font-size:10px;font-weight:800;color:var(--sab-on-avatar)">'+sabEsc(sabIniziale(BOT_NAME_LIVE))+'</span>';
  }
  return av;
}
function mkAvUser(){var av=document.createElement('div');av.className='sar-av-sm user';av.textContent=(user&&user.name)?sabIniziale(user.name):'U';return av;}
function mkRow(cls){var r=document.createElement('div');r.className='sar-msg-row '+cls;return r;}
function esc(s){return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');}
/*
 * (October 2026) THE MODEL'S REASONING DOES NOT REACH THE VISITOR.
 * Measured on Claude Haiku 5.5: now and then the reply started with the model's internal reasoning, in plain sight in
 * the bubble: «The client is writing in English, so I reply in English.», «Dutch question, so I answer in Dutch.», or a
 * «<reasoning_effort>8</reasoning_effort>» in the middle of the text (about 1 reply in 400). It comes from the model,
 * not from the prompt, so it can happen with any prompt. Only what a visitor must never read is removed:
 *  - the reasoning tags (reasoning_effort, reasoning, thinking, think), with their content;
 *  - at the top, before the first real paragraph, the paragraphs where the bot talks about the marker («then the
 *    [PORTFOLIO] marker»), decides what to do with the customer in the third person («I should show the cheapest product
 *    to the customer»), tells what the system found («The catalog lookup showed...») or starts a sentence by quoting the
 *    rules with a colon («Per the rules:», «Per regel:»). A marker that closes that paragraph stays;
 *  - at the start, the sentence saying which language the bot will answer in, only if it talks about the question or the
 *    customer and names the language right after the verb («Dutch question, so I answer in Dutch.»).
 * Better to leave a piece of reasoning than to remove a piece of a real answer. So upper-case names with underscores are
 * not removed in general (a discount code or a product code, BLACK_FRIDAY, SKU_RED, is written just like that), the word
 * «marker» counts only when it is not inside the bracket too (a shop that sells markers writes [PORTFOLIO:marker copic]),
 * «I should» only with a verb of the plan («show», «reply»...), and the language only right after the verb («Ich antworte
 * Ihnen gern auf Ihre Frage zum Versand nach Italien» stays).
 * If removing it would leave nothing to read, the text stays as it was.
 * Twin copy in Sabriel_Helpers::togli_ragionamento() (class-sabriel-helpers.php): if it changes here, change it there too.
 */
function sabTogliRagionamento(testo){
  var t=String(testo||'');
  var s=t.replace(/<(reasoning_effort|reasoning|thinking|think)\b[^>]*>[\s\S]*?<\/\1\s*>/gi,'').replace(/<\/?(?:reasoning_effort|reasoning|thinking|think)\b[^>]*>/gi,'');
  /* only at the top, before the first real paragraph: the bot deciding what to do with the customer in the third person,
     telling what the system found, or starting a sentence by quoting the rules */
  var testa=[
    /\bI (?:should|need to|must|have to) (?:show|reply|answer|respond|use|put|write|offer|say|give|list|keep|avoid|not)\b[\s\S]*\bthe (?:customer|client)\b|\bthe (?:customer|client)\b[\s\S]*\bI (?:should|need to|must|have to) (?:show|reply|answer|respond|use|put|write|offer|say|give|list|keep|avoid|not)\b/i,
    /\b(?:catalog(?:ue)? lookup|product lookup|the lookup)\b|\bthe rule(?: says)?:|\bthen \[(?:PORTFOLIO|BOOKING|AUTOBOOK|PREVENTIVO|SITEAUDIT|LIVE)\b/i,
    /(?:^\s*|[.!?]\s+)(?:Per (?:the )?rules?|Per de regels|Per regel):/i,
    /* (5 November 2026, round 18) The engine's notes to itself: the customer's words it writes down, the marker it orders
       itself to use («Use [PORTFOLIO:barbecue]», «Use the PORTFOLIO marker»: upper-case names, «use the portfolio page»
       stays) and the bare note on language and tone («Dutch, informal "je/jij".»). Real case: test of 4 November, N72,
       2 engine replies out of 10 on a Dutch shop. */
    /^\s*(?:the )?customer['\u2019]s words\s*:/i,
    /\b[Uu]se (?:the )?(?:\[(?:PORTFOLIO|BOOKING|AUTOBOOK|PREVENTIVO|SITEAUDIT|LIVE)\b|(?:PORTFOLIO|BOOKING|AUTOBOOK|PREVENTIVO|SITEAUDIT|LIVE) marker\b)/,
    /^\s*(?:italian|english|german|spanish|french|portuguese|dutch|russian|indonesian|italiano|inglese|tedesco|spagnolo|francese|portoghese|olandese|russo|indonesiano)\s*[,:;(-]\s*(?:in)?formale?(?:\s+(?:register|tone|tono|registro))?(?:\s*[("\u201c'\u00ab]?\s*(?:je|jij|u|du|sie|tu|vous|вы|ты|kamu|anda|usted|tú|você|voi|lei|you)(?:\s*[\/,]\s*(?:je|jij|u|du|sie|tu|vous|вы|ты|kamu|anda|usted|tú|você|voi|lei|you))*\s*[)"\u201d'\u00bb]?)?\s*[.)]?\s*$/i,
    /* (7 November 2026, round 19) Reasoning spread over several paragraphs before the reply. Final megatest 2 of 6
       November, N72 (Dutch shop, «which is the cheapest barbecue?»): 3 replies out of 10 reached the customer with an
       English paragraph still in front of the real reply, because only the first piece was removed here. Three rules,
       each with TWO signs in the same paragraph (one alone can be in a real reply):
        - the note on the register in quotes («informal "je" form») together with «Keep it short» at the start or with
          the bot giving itself a precise order («I should only mention...», «without inventing»), or «Keep it short»
          together with that order: «we use the informal "tu"» and «Keep it short: cut the grass at 4 cm» stay;
        - the customer in the third person asking or writing («The client is asking...», «the client's language»),
          together with the bot deciding how to reply («so I can answer directly»; not «so I reply in Dutch», which is
          the language sentence and is removed on its own): «the customer service team» stays;
        - the bot forbidding itself something («I shouldn't state the price myself», never «I can't give you» nor «I
          shouldn't say this»), together
          with where it takes its information from (catalog, lookup, the system, the prompt, the rules). */
    /^(?=[\s\S]*\b(?:in)?formal\s+["\u201c'(\u00ab]\s*(?:je|jij|du|tu|vous|u|sie|usted|lei|voi|kamu|anda)(?![A-Za-z]))(?=[\s\S]*(?:^\s*Keep it (?:short|brief)\b|\bwithout inventing\b|\bI (?:should|must|need to|have to) only\b|\bI (?:shouldn['\u2019]t|should not|must not) (?:mention|state|invent|add|say)\b(?!\s+(?:that|you)\b)))/i,
    /^(?=\s*Keep it (?:short|brief)\b)(?=[\s\S]*(?:\bwithout inventing\b|\bI (?:should|must|need to|have to) only\b|\bI (?:shouldn['\u2019]t|should not|must not) (?:mention|state|invent|add|say)\b(?!\s+(?:that|you)\b)))/i,
    /^(?=[\s\S]*\bthe (?:client|customer)(?:['\u2019]s (?:language|words|message|question)\b| (?:is asking|asks|asked|wants|wanted|is writing|writes|wrote|says|said|is looking for|requests|requested)\b))(?=[\s\S]*(?:\bso I(?:['\u2019]ll| will| can)? (?:answer|reply|respond)\b(?!\s+in\b)|\bI(?:['\u2019]ll| will| can| should)? (?:answer|reply|respond) directly\b))/i,
    /^(?=[\s\S]*\bI (?:shouldn['\u2019]t|should not|must not|mustn['\u2019]t) (?:state|mention|say|write|invent|show|give|use|add|quote)\b(?!\s+(?:you|this|that|so|it)\b))(?=[\s\S]*\b(?:catalog(?:ue)?|lookup|surfaced|the system|the prompt|the rules|the instructions)\b)/i
  ];
  /* the bot talking about the marker: «marker» or «marcatore» outside the brackets and in no bracket (a shop that sells
     markers writes [PORTFOLIO:marker copic]), with a bare marker or with the word right next to the bracket */
  function parlaDelMarcatore(p){
    var dentro=p.match(/\[(?:PORTFOLIO|BOOKING|AUTOBOOK|PREVENTIVO|SITEAUDIT|LIVE)\b[^\]]*\]/gi);
    if(!dentro||!/\b(?:marker|marcatore)\b/i.test(p.replace(/\[[^\]]*\]/g,' '))||/\b(?:marker|marcatore)\b/i.test(dentro.join(' ')))return false;
    return /\[(?:PORTFOLIO|BOOKING|AUTOBOOK|PREVENTIVO|SITEAUDIT|LIVE)\]/i.test(p)||/\]\s*(?:marker|marcatore)\b|\b(?:marker|marcatore)\s*\[/i.test(p);
  }
  var marcatoriInFondo=/(?:\[(?:PORTFOLIO|BOOKING|AUTOBOOK|PREVENTIVO|SITEAUDIT|LIVE)\b[^\]]*\]\s*)+$/i;
  /* the sentence saying which language it will answer in (used below and at the end) */
  var lingua=/^([^.!?:\n]{0,160}?(?:\bso (?:I(?:'ll| will)? )?(?:answer|reply|respond)\b|\bI(?:'ll| will)? (?:answer|reply|respond)\b|\bquindi rispondo\b|\brispondo\b|\bantworte ich\b|\bich antworte\b|\bik antwoord\b|\bantwoord ik\b|\brespondo\b|\bje r[ée]ponds\b|отвечу|отвечаю|\bsaya (?:akan )?menjawab\b))([^.!?:\n]*)[.!?:]?\s*/i;
  var chi=/question|domanda|vraag|frage|pregunta|pergunta|вопрос|pertanyaan|client|customer|cliente|kunde|klant|клиент|pelanggan|should I/i;
  var nome=/\b(?:italian|italien|italiaans|ingl[eéê]s|english|englisch|anglais|engels|inggris|german|tedesco|deutsch|alem[aá]n|allemand|alem[aã]o|duits|jerman|spanish|spagnolo|spanisch|espa[ñn]ol|espagnol|espanhol|spaans|spanyol|french|francese|franz[oö]sisch|franc[eéê]s|fran[çc]ais|frans|prancis|portuguese|portoghese|portugiesisch|portugu[eéê]s|portugais|portugees|portugis|dutch|olandese|niederl[aä]ndisch|holl[aä]ndisch|neerland[eé]s|holand[eéê]s|n[ée]erlandais|nederlands|belanda|russian|russo|russisch|ruso|russe|rusia|indonesian|indonesisch|indonesio|indon[ée]sien|indon[eé]sio|indonesia)|английск|немецк|испанск|французск|португальск|нидерландск|голландск|русск|индонезийск/i;
  /* (7 November 2026, round 19e) ENGLISH REASONING IN FRONT OF A REPLY IN ANOTHER LANGUAGE.
     Haiku bench of 7 November, N72 (Dutch shop, «which is the cheapest barbecue?»): 9 replies out of 40 reached the
     customer with pieces of English reasoning in front of the real Dutch reply («Keep the message short.», «Dutch
     informal.», «Marker: [PORTFOLIO:barbecue] (their words, in Dutch).»), different every time: the rules above catch
     them one by one and are not enough. Here the language counts, and three things are needed together: the first
     paragraph is surely reasoning (the rules above would remove it, or it starts with the language sentence), it is in
     English and it names ONE language that is not English («Dutch question, so I answer in Dutch»), and the last
     paragraph with a clear language is in that very language. Then everything before the first paragraph in that
     language goes, but only English paragraphs, paragraphs made only of markers or quoted text («Write: "..."») and
     paragraphs with no clear language that have a reasoning word («Then [PORTFOLIO:...]», «Dutch informal.»). A
     paragraph that is not like that stops the cut there. With an English customer it never applies: reasoning and reply
     have the same language, and the rules above remain. A paragraph's language: the small words typical of English and
     of the named language are counted (outside markers, quotes and links); the one with at least two and at least twice
     the other wins, otherwise the language is not clear. */
  var parti=s.split(/\n[ \t]*\n/);
  var taglia=0;
  (function(){
    var PAROLE={
      en:'the and to that this with for you they their not should shouldn\'t must can can\'t would be at from about if but or only don\'t just which what have has there here then than any it it\'s i\'m i\'ll i\'ve my our your are isn\'t doesn\'t user customer client',
      nl:'de het een en van dat die ik je jij jou jouw wij ons onze voor met op niet maar zijn wat bij zie wil heb hebben hebt kost nog ook zo dan deze dit hem welke laat kunt zal graag geen er kan hier u',
      de:'der die das und ist nicht ich du sie wir ein eine einen mit für auf zu den dem es sind haben wie auch noch gibt ihr ihnen bei oder aber kein keine unsere unser gerne sehr hier dich dir euch',
      it:'il la le lo gli un una e è di che per non sono ho abbiamo ti della del nel questo questa anche più ci con se ma mi',
      fr:'le la les et est pour avec ne pas nous vous du des une un sur dans ce cette mais aussi très je il elle qui que au aux en notre votre nos vos',
      es:'el la los las y es de que un una por para con del al lo le se te muy pero también está este esta puedo hay tenemos nuestro nuestra su sus como',
      pt:'o os e é de que um uma para com não temos do da dos das em se mas também você está isso este esta nosso nossa seu sua por ao à',
      id:'yang dan di untuk dengan ini itu kami anda ada tidak bisa saya akan dari ke juga kamu kita apa sudah harga'
    };
    var NOMI={
      nl:/\b(?:dutch|nederlands|olandese|niederl[aä]ndisch|holl[aä]ndisch|n[ée]erlandais|neerland[eé]s|holand[eéê]s|belanda)\b/i,
      de:/\b(?:german|deutsch|tedesco|allemand|alem[aá]n|alem[aã]o|duits|jerman)\b/i,
      it:/\b(?:italian|italiano|italienisch|italien|italiaans)\b/i,
      fr:/\b(?:french|fran[çc]ais|francese|franz[oö]sisch|franc[eéê]s|frans|prancis)\b/i,
      es:/\b(?:spanish|espa[ñn]ol|spagnolo|spanisch|espagnol|espanhol|spaans|spanyol)\b/i,
      pt:/\b(?:portuguese|portugu[eéê]s|portoghese|portugiesisch|portugais|portugees|portugis)\b/i,
      ru:/\b(?:russian|russo|russisch|ruso|russe|rusia)\b|русск/i,
      id:/\b(?:indonesian|indonesio|indonesisch|indon[ée]sien|indonesiano|indonesia)\b/i
    };
    var segno=/\b(?:then|write|response|answer|marker|keep|short|informal|formal|neutral|line|note|rule|rules|price|prices|user|customer|client|words|actually|wait|tone|register|reply|respond|mention|avoid|draft|final|english|dutch|german|italian|french|spanish|portuguese|russian|indonesian)\b/i;
    function insieme(l){var o=Object.create(null);PAROLE[l].split(' ').forEach(function(w){o[w]=true;});return o;}
    function scritto(p){return p.replace(/\[[^\]]*\]/g,' ').replace(/https?:\/\/\S+/g,' ').replace(/«[^»]*»?|"[^"]*"?|“[^”]*”?|„[^“”]*[“”]?/g,' ').replace(/’/g,'\'');}
    function linguaDi(p,l,en,suo){
      var w=scritto(p).toLowerCase().match(/[a-zß-ÿЀ-ӿ']+/g)||[];
      var a=0,b=0;
      w.forEach(function(x){if(en[x])a++;if(l==='ru'?/[Ѐ-ӿ]/.test(x):suo[x])b++;});
      if(b>=2&&b>=2*a)return 'l';
      if(a>=2&&a>=2*b)return 'en';
      return '';
    }
    var primo=0;
    while(primo<parti.length&&!/\S/.test(parti[primo]))primo++;
    if(primo>=parti.length)return;
    var p0=parti[primo];
    var m0=p0.match(lingua);
    if(!(parlaDelMarcatore(p0)||testa.some(function(r){return r.test(p0);})||(m0&&nome.test(m0[2].slice(0,30)))))return;
    var dette=Object.keys(NOMI).filter(function(l){return NOMI[l].test(p0);});
    if(dette.length!==1)return;
    var l=dette[0],en=insieme('en'),suo=l==='ru'?Object.create(null):insieme(l);
    var classi=parti.map(function(p){return linguaDi(p,l,en,suo);});
    var ultima='';
    for(var i=parti.length-1;i>primo;i--){if(classi[i]){ultima=classi[i];break;}}
    if(ultima!=='l'||classi[primo]!=='en')return;
    for(var k=primo+1;k<parti.length;k++){
      if(classi[k]==='l')break;
      var vuoto=!/[A-Za-zÀ-ɏЀ-ӿ]/.test(scritto(parti[k]));
      if(!(classi[k]==='en'||(classi[k]===''&&(vuoto||segno.test(scritto(parti[k]))))))break;
    }
    taglia=k;
  })();
  var tenute=[];
  var tolto=(s!==t);
  var inTesta=true;
  parti.forEach(function(p,n){
    var via=n<taglia||(inTesta&&(parlaDelMarcatore(p)||testa.some(function(r){return r.test(p);})));
    if(!via){tenute.push(p);if(/\S/.test(p))inTesta=false;return;}
    tolto=true;
    var m=p.trim().match(marcatoriInFondo);
    if(m)tenute.push(m[0].trim());
  });
  /* at the start, the sentence saying which language it will answer in: only if it talks about the question or the customer
     and names a language right after the verb (30 characters at most: «so I answer in Dutch», not «antworte ... nach Italien») */
  var primo=0;
  while(primo<tenute.length&&!/\S/.test(tenute[primo]))primo++;
  if(primo<tenute.length){
    var m2=tenute[primo].match(lingua);
    if(m2&&chi.test(m2[0])&&nome.test(m2[2].slice(0,30))){tenute[primo]=tenute[primo].slice(m2[0].length).trim();if(!tenute[primo])tenute.splice(primo,1);tolto=true;}
  }
  /* nothing to remove: the text stays identical, line breaks included */
  if(!tolto)return t.trim();
  var fuori=tenute.join('\n\n').replace(/\n{3,}/g,'\n\n').trim();
  return /[^\s]/.test(fuori.replace(/\[[^\]]*\]/g,''))?fuori:t.trim();
}

function sabPulisciMarcatoriSpenti(testo,attivi){

  if(!attivi.live)       testo=testo.replace(/\[LIVE\]\s*[.,;:!?]?/gi,'');
  if(!attivi.booking)    testo=testo.replace(/\[BOOKING\]\s*[.,;:!?]?/gi,'');
  if(!attivi.autobook)   testo=testo.replace(/\[AUTOBOOK(?::[^\]]*)?\]\s*[.,;:!?]?/gi,'');
  if(!attivi.preventivo) testo=testo.replace(/\[PREVENTIVO(?::[^\]]*)?\]\s*[.,;:!?]?/gi,'');
  if(!attivi.portfolio)  testo=testo.replace(/\[PORTFOLIO[^\]]*\]\s*[.,;:!?]?/gi,'');
  if(!attivi.audit)      testo=testo.replace(/\[SITEAUDIT(?::[^\]]*)?\]\s*[.,;:!?]?/gi,'');
  return testo.trim();
}

function parseMsg(text){
  var s=text.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
  /*
   * ⚠ OGNI LINK APPENA COSTRUITO SI METTE DA PARTE E SI RIMETTE PIU' AVANTI.
   * I riconoscitori qui sotto (email nuda, telefono nudo, indirizzo nudo) si
   * difendevano dal ricadere dentro un link gia' fatto guardando solo gli 8-12
   * caratteri PRECEDENTI. Con un testo del link un po' lungo quella finestra non
   * ci arriva e nasceva un <a> DENTRO un altro <a>: il browser non lo regge,
   * spezza il link in due tronconi e nella nuvoletta compare la doppia freccia.
   * Mettendoli da parte il problema sparisce alla radice.
   */
  var sabLinkFatti=[];
  function sabDaParte(html){ sabLinkFatti.push(html); return '\u0001'+(sabLinkFatti.length-1)+'\u0001'; }
  /* ⚠ PRIMA di quella sotto: l'etichetta VUOTA o fatta di soli spazi si tratta
     come un link nudo, non si lascia cadere. Senza questa riga in chat compariva
     «Il (https://... ↗) che ti ho preparato», parentesi comprese. */
  s=s.replace(/\[\s*\]\((https?:\/\/[^)"']+)\)/g,function(m,url){
    return sabDaParte('<a href="'+url+'" target="_blank" rel="noopener" class="sar-lk">'+url+' \u2197</a>');
  });
  s=s.replace(/\[([^\]]+)\]\((https?:\/\/[^)"']+)\)/g,function(m,testo,url){
    return sabDaParte('<a href="'+url+'" target="_blank" rel="noopener" class="sar-lk">'+testo+' ↗</a>');
  });
  s=s.replace(/\[([^\]]+)\]\((mailto:[^)"']+)\)/g,function(m,testo,url){
    return sabDaParte('<a href="'+url+'" class="sar-lk">'+testo+'</a>');
  });
  s=s.replace(/([a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,})/g,function(m,_,o,str){var b=str.substring(Math.max(0,o-12),o);if(b.indexOf('mailto:')>-1||b.indexOf('"')>-1)return m;return sabDaParte('<a href="mailto:'+m+'" class="sar-lk">\uD83D\uDCE7 '+m+'</a>');});
  s=s.replace(/(\+\d[\d\s]{6,16}\d)/g,function(m,_,o,str){var b=str.substring(Math.max(0,o-8),o);if(b.indexOf('tel:')>-1||b.indexOf('"')>-1)return m;return sabDaParte('<a href="tel:'+m.replace(/\s/g,'')+'" class="sar-lk">\uD83D\uDCDE '+m.trim()+'</a>');});
  /* The punctuation that ends a sentence stays out of the link: «...menu.pdf.» became a link ending with the dot, that is a
     file that does not exist. . , ; : ! ? at the end are left out, but not the semicolon of an entity (&amp;). */
  s=s.replace(/(https?:\/\/[^\s<>"'\n)]+)/g,function(m,_,o,str){var b=str.substring(Math.max(0,o-8),o);if(b.indexOf('"')>-1)return m;var coda='';while(/[.,;:!?]$/.test(m)&&!/&(?:amp|lt|gt|quot|#0?39);$/.test(m)){coda=m.slice(-1)+coda;m=m.slice(0,-1);}if(/^https?:\/\/$/.test(m))return m+coda;return sabDaParte('<a href="'+m+'" target="_blank" rel="noopener" class="sar-lk">'+m+' ↗</a>')+coda;});
  /* ⚠ I link si rimettono QUI, PRIMA del grassetto: mettendoli dopo si perdeva
     il grassetto scritto DENTRO il testo di un link. */
  s=s.replace(/\u0001(\d+)\u0001/g,function(m,i){return sabLinkFatti[Number(i)]||'';});
  s=s.replace(/\*\*([^*\n]+)\*\*/g,'<strong>$1</strong>');
  if(s.indexOf('[LIVE]')>-1){s=s.replace(/\[LIVE\]\s*[.,;:!?]?/g,function(){return '<div class="sar-live-wrap">'+buildLiveHTML()+'</div>';});}
  var lines=s.split('\n'),out=[],inL=false;
  lines.forEach(function(ln){
    var tr=ln.replace(/^[\s\u00A0]+/,'');
    if(/^[-•]\s/.test(tr)){if(!inL){out.push('<ul class="sar-ul">');inL=true;}out.push('<li>'+tr.replace(/^[-•]\s/,'')+'</li>');}
    else{if(inL){out.push('</ul>');inL=false;}if(tr===''){out.push('<div class="sar-gap"></div>');}else{out.push('<p>'+ln+'</p>');}}
  });
  if(inL)out.push('</ul>');
  return out.join('');
}

/* (fix 9, December 2026) FIVE MINUTES WITHOUT ACTIVITY END THE CONVERSATION AND SEND THE SUMMARY.
   The timer below (resetInactTimer) writes the notice and closes the window, but it only runs with the chat open and it
   sent nothing: whoever stayed on the page without writing made nothing arrive until they left. This timer is separate:
   stopInactTimer() does not stop it (it counts also with the window closed or minimized) and it starts again at every
   activity of the visitor in the window and at the end of every exchange, never because of the inactivity notice. Five minutes is the threshold of resumeOrStartSess(): past it,
   another page opens a new conversation. On a phone in the background timers are frozen: there the site takes care of it
   with the summary handed over as «waiting» (sabRiepilogoDiUscita()). When the phone wakes up the timer fires late, but
   sendEmail() does not send again a version already handed over (the site answers that it was already sent). */
var sabFineTimer=null;
function sabArmaFine(){
  clearTimeout(sabFineTimer);sabFineTimer=null;
  if(!sess||!user)return;
  sabFineTimer=setTimeout(function(){sabFineTimer=null;sendEmail(true);},INACT_MS);
}
/* The close that follows the inactivity notice is remembered, so whoever goes back to using
   the chat in those 3.5 seconds does not see it close (resetInactTimer cancels it). */
var sabInactChiusura=null;
function resetInactTimer(){
  clearTimeout(inactTimer);
  clearTimeout(sabInactChiusura);sabInactChiusura=null;
  if(!isOpen||!sess||sess.msgs.filter(function(m){return m.from==='user';}).length===0)return;
  inactTimer=setTimeout(function(){
    if(!isOpen||!sess)return;
    addBot(sabT('chatInattiva'));
    /* If the customer reopens it on this page it is the same conversation: the chat tells the server with `ripresa`
       (see build_dynamic_context() in class-module-chat.php), otherwise the assistant said it had no memory. The notice
       stays in the history sent to the engine: it needs it to understand what the customer means by «before».
       The mark is saved with the conversation: if after reopening it the customer goes on from another page within
       five minutes, resumeOrStartSess() puts it back (see saveSess()). */
    sess.ripresa=true;
    sabInactChiusura=setTimeout(function(){
      sabInactChiusura=null;
      if(isOpen){
        isOpen=false;win.classList.remove('open');tog.classList.remove('open');
        tog.setAttribute('aria-expanded','false');
        ripristinaBolla();
        unlockBody();
      }
      if(sess&&sess.msgs.filter(function(m){return m.from==='user';}).length>0){ndot.style.opacity='1';}
    },3500);
  },INACT_MS);
}
function stopInactTimer(){clearTimeout(inactTimer);inactTimer=null;clearTimeout(sabInactChiusura);sabInactChiusura=null;}

function sabEsc(s){var d=document.createElement('div');d.textContent=String(s==null?'':s);return d.innerHTML;}
/* A text is shortened ONLY between one character and the next, never in the middle of an
   emoji. In JavaScript an emoji (like any character above U+FFFF) takes TWO positions, and
   cutting between them leaves half a character: encodeURIComponent() then throws «URI
   malformed» (the contact card did not appear and the reopened chat went back to the details
   form), and inside a request the server rejects it as invalid JSON (the bot answered «I did
   not understand» to every message). Both measured on the test bench. */
function sabTagliaTesto(s,n){s=String(s==null?'':s);if(s.length<=n)return s;var c=s.charCodeAt(n-1);return s.substring(0,(c>=0xD800&&c<=0xDBFF)?n-1:n);}
/* The initial (of the bot or of the customer) is the first whole CHARACTER, in capitals: the
   same letter PHP writes in the header and on the welcome screen
   (Sabriel_Module_Branding::iniziale). charAt(0) took half an emoji and drew a broken box.
   The character is the one a reader sees (Intl.Segmenter, like \X in PHP): a flag or an
   emoji made of several pieces stays whole. Where Intl.Segmenter is missing, or breaks,
   the first code point is used. */
var sabSegmenter=null;
function sabIniziale(s){s=String(s==null?'':s);var c='';if(sabSegmenter!==false){try{if(!sabSegmenter)sabSegmenter=(typeof Intl!=='undefined'&&typeof Intl.Segmenter==='function')?new Intl.Segmenter():false;if(sabSegmenter){var g=sabSegmenter.segment(s).containing(0);c=g?g.segment:'';}}catch(e){sabSegmenter=false;}}if(!c)c=Array.from(s)[0]||'';return c.toUpperCase();}
function sabEscAttr(s){return sabEsc(s).replace(/"/g,'&quot;').replace(/'/g,'&#39;');}

/* sarSendMsg() and showRateLimit() stay inside the widget: nothing outside it calls them (the
   send button of the contact card goes through the delegated click above, doSend() calls
   showRateLimit directly). As window.sarSendMsg and window.showRateLimit they were global names
   without a prefix: another script of the page with the same name would replace them, or be
   replaced. */

/* ⚠⚠ TWO HOOKS, NOT ONE. DO NOT remove `visibilitychange`: on a phone the system FREEZES the page instead of closing
   it (switching app, screen off, closing the tab or the app), so `pagehide` often never fires, and the final transcript
   did not arrive. `visibilitychange` (the page is no longer visible) always fires on a phone: it is the good hook.

   (fix 9, December 2026) NO EMAIL LEAVES FROM HERE ANY MORE: THE LAST VERSION IS HANDED TO THE SITE, «WAITING».
   When the page is hidden or closed the browser does not say whether the visitor will come back: switching app, changing
   page, reloading and really closing give the same signal. Before, a summary left at every signal (on a computer with
   three minutes between two): a burst of pieces of the same chat to the owner, and the visitor's three summaries an hour
   used up before the complete one, after which nothing at all was sent. Now the packet leaves with `attesa:1`: the site
   keeps it, every newer version replaces the older one, and it sends ONE email when nothing happens for five minutes (or
   at once, with the final summary of sendEmail()). The count in the browser hands over only a conversation that grew:
   changing page or minimizing without writing sends nothing. With the waiting the hook works on a computer too (laptop
   closed at once, tab left in the background): it costs no email. */
function sabRiepilogoDiUscita(viaPagehide){
  if(!sess||!user||!sess.msgs)return;
  if(!sess.msgs.some(function(m){return m.from==='user';}))return;
  var _id=sess.id,_n=sabVersioneRiepilogo(sess.msgs),_inv=sabInvLeggi(_id);
  if(_n<=_inv.n)return;
  sabInvScrivi({id:_id,n:_n,a:1});
  var nome=user.name+' '+(user.surname||'');
  var beaconMsgs=sabVociRiepilogo(sess.msgs,nome);

  var dataOra=new Date().toLocaleString(SAB_LOCALE);
  function sabPacchettoBeacon(msgs){
    return JSON.stringify({
      name:nome,
      email:user.email,
      date:dataOra,
      messages:msgs,
      cid:_id,
      n:_n,
      attesa:1,
      token:(window.sabTranscriptToken||'')
    });
  }
  var data=sabPacchettoBeacon(beaconMsgs);
  var TETTO_BEACON=60000;
  while(beaconMsgs.length>4 && new Blob([data]).size>TETTO_BEACON){
    beaconMsgs=beaconMsgs.slice(1);
    data=sabPacchettoBeacon(beaconMsgs);
  }
  /* ⚠ The result of sendBeacon must be read: it only says whether the PHONE queued the packet, never whether the SITE
     refused it. It stays the right channel for `pagehide` (a real close, no time guaranteed). */
  function sabProvaBeacon(){
    var ok=false;
    try{ok=!!navigator.sendBeacon(sabUrl('/transcript'),new Blob([data],{type:'application/json'}));}catch(e){ok=false;}
    if(!ok){
      try{
        fetch(sabUrl('/transcript'),{method:'POST',headers:{'Content-Type':'application/json'},body:data,keepalive:true}).catch(function(){});
      }catch(e){sabInvTorna(_id,_n,_inv);}
    }
  }
  if(viaPagehide){
    sabProvaBeacon();
    return;
  }
  /* ⚠ On `visibilitychange` the page stays alive a few more seconds: time enough to use `fetch` and see the REAL answer of
     the site. If the site refuses (403, 429) the count goes back and the next exit tries again. sendBeacon is the fallback
     only when `fetch` cannot even start (network gone, page already frozen): the last resort, not the first attempt. */
  try{
    fetch(sabUrl('/transcript'),{method:'POST',headers:{'Content-Type':'application/json'},body:data,keepalive:true})
      .then(function(r){if(!r||!r.ok)sabInvTorna(_id,_n,_inv);})
      .catch(function(){sabProvaBeacon();});
  }catch(e){
    sabProvaBeacon();
  }
}
document.addEventListener('visibilitychange',function(){if(document.visibilityState==='hidden'&&(SAB_ATTESA||isMobile()))sabRiepilogoDiUscita(false);});
window.addEventListener('pagehide',function(){sabRiepilogoDiUscita(true);});

show('welcome');user=getUser();
})();
