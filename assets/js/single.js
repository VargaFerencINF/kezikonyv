/*!
 * Flexium Docs front-end script. Source: designs/flexium-kezikonyv-cikk-v1.html (Claude Design mockup).
 * Copied unchanged.
 */
/* Flexium Kézikönyv cikk-oldal: category drawer and accordion, table of contents with scroll-spy (folds on narrow screens),
   field rows for "Name:" lists, zoomable screenshots, YouTube play button, heading link copy, BetterDocs help form dialog.
   Vanilla JS, one IIFE, works only inside .fx-docs-doc; the page stays fully readable without it. */
(function(){
"use strict";
var RM=window.matchMedia&&window.matchMedia('(prefers-reduced-motion: reduce)').matches;
var DRAWER_MAX=1279,ONE_COL_MAX=999;
/* mark the template as scripted right away (the script follows the markup), so the drawer layout applies before first paint */
[].forEach.call(document.querySelectorAll('.fx-docs-doc'),function(r){if(r.querySelector('.fxc-fab'))r.classList.add('fxc-js')});
var roots=[],TOP=0;
function safe(f){try{f()}catch(e){if(window.console)console.warn('[fx-docs-doc]',e)}}
function scrollToY(y){try{window.scrollTo({top:y,behavior:RM?'auto':'smooth'})}catch(e){window.scrollTo(0,y)}}

/* theme header offset: fixed / sticky bars at the top of the viewport (WP admin bar, theme header) */
function hdr(){var els=[].slice.call(document.querySelectorAll('#wpadminbar,header,#masthead,.site-header,.elementor-location-header,[data-elementor-type="header"]'));
var bars=[];els.forEach(function(el){if(el.closest('.fx-docs-doc'))return;var p=getComputedStyle(el).position;if(p!=='fixed'&&p!=='sticky')return;var r=el.getBoundingClientRect();if(r.height>0&&r.height<240)bars.push(r)});
bars.sort(function(a,b){return a.top-b.top});var h=0;bars.forEach(function(r){if(r.top<=h+1&&r.bottom>h)h=r.bottom});
TOP=Math.round(h);roots.forEach(function(r){r.style.setProperty('--fxd-top',TOP+'px')})}
function sbw(){var w=window.innerWidth-document.documentElement.clientWidth;roots.forEach(function(r){r.style.setProperty('--fx-sbw',(w>0&&w<40?w:0)+'px')})}

/* ---------- article: "Name: description" lists and paragraph runs become field rows ---------- */
function fieldLabel(el){var n=el.firstChild;while(n&&n.nodeType===3&&!n.textContent.trim())n=n.nextSibling;
if(!n||n.nodeType!==1||!/^(STRONG|B)$/.test(n.tagName))return null;
if(/:\s*$/.test(n.textContent))return n;var s=n.nextSibling;return (s&&s.nodeType===3&&/^\s*:/.test(s.textContent))?n:null}
function makeRow(el,label){var l=document.createElement('span'),d=document.createElement('div');l.className='fxa-f-l';d.className='fxa-f-d';
el.insertBefore(l,label);l.appendChild(label);while(l.nextSibling)d.appendChild(l.nextSibling);
var f=d.firstChild;if(f&&f.nodeType===3){var m=f.textContent.match(/^\s*:/);if(m){label.appendChild(document.createTextNode(':'));f.textContent=f.textContent.slice(m[0].length)}f.textContent=f.textContent.replace(/^\s+/,'')}
if(d.firstChild&&d.firstChild.nodeName==='BR')d.removeChild(d.firstChild);
el.appendChild(d);el.classList.add('fxa-frow')}
function fields(body){
[].slice.call(body.querySelectorAll('ul')).forEach(function(ul){var items=[].filter.call(ul.children,function(c){return c.tagName==='LI'});
var labs=items.map(fieldLabel),n=labs.filter(Boolean).length;if(!n||n*2<items.length)return;
ul.classList.add('fxa-fields');items.forEach(function(li,i){if(labs[i])makeRow(li,labs[i]);else li.classList.add('fxa-frow','fxa-frow--text')})});
var kids=[].slice.call(body.children),run=[];
function flush(){if(run.length>1){var w=document.createElement('div');w.className='fxa-fields';run[0].parentNode.insertBefore(w,run[0]);run.forEach(function(p){w.appendChild(p);makeRow(p,fieldLabel(p))})}run=[]}
kids.forEach(function(k){if(k.tagName==='P'&&fieldLabel(k))run.push(k);else flush()});flush()}

/* ---------- article: zoomable screenshots ---------- */
var ZOOM='<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="8"></circle><line x1="21" x2="16.65" y1="21" y2="16.65"></line><line x1="11" x2="11" y1="8" y2="14"></line><line x1="8" x2="14" y1="11" y2="11"></line></svg>',PLAY='<svg width="28" height="28" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M7 4.5v15l12.5-7.5z"></path></svg>';
function zoom(root,body){var dlg=root.querySelector('.fxa-lb');if(!dlg)return;var big=dlg.querySelector('img'),cls=dlg.querySelector('.fxc-close'),opener=null;if(!dlg.dataset.label)dlg.dataset.label=dlg.getAttribute('aria-label')||'';
/* The big image is made here, not in the HTML: page-cache lazy loaders (W3 Total Cache) turn an <img> of the page into a lazy one and overwrite the
   src set on the first open with their placeholder. A lazy-marked one from an older theme override is replaced the same way. */
if(!big||big.classList.contains('lazy')||big.hasAttribute('data-src')||big.hasAttribute('data-lazy-src')){var n=document.createElement('img');n.alt='';n.setAttribute('data-no-lazy','1');n.className='skip-lazy no-lazy';if(big)big.parentNode.replaceChild(n,big);else dlg.appendChild(n);big=n}
function fit(){var nw=big.naturalWidth,nh=big.naturalHeight;if(!nw||!nh)return;var s=Math.min((window.innerWidth-48)/nw,(window.innerHeight-48)/nh,1.6);big.style.width=Math.round(nw*s)+'px'}
big.addEventListener('load',fit);window.addEventListener('resize',function(){if(dlg.open)fit()});
function open(src,alt,from){opener=from;big.style.width='';big.src=src;big.alt=alt||'';if(alt)dlg.setAttribute('aria-label',alt);else if(dlg.dataset.label)dlg.setAttribute('aria-label',dlg.dataset.label);if(big.complete)fit();
if(typeof dlg.showModal==='function'){dlg.showModal()}else{dlg.setAttribute('open','')}document.documentElement.style.overflow='hidden';cls.focus()}
function shut(){if(dlg.open){if(typeof dlg.close==='function')dlg.close();else dlg.removeAttribute('open')}}
dlg.addEventListener('close',function(){document.documentElement.style.overflow='';if(opener&&opener.focus)opener.focus()});
cls.addEventListener('click',shut);dlg.addEventListener('click',function(e){if(e.target===dlg)shut()});
if(typeof dlg.showModal!=='function')document.addEventListener('keydown',function(e){if(e.key==='Escape')shut()});
[].forEach.call(body.querySelectorAll('img'),function(img){if(img.closest('.fxa-zoom,.wp-block-embed'))return;var a=img.closest('a');
var ic='<span class="fxa-zoom-ic" aria-hidden="true">'+ZOOM+'</span>';
if(a&&body.contains(a)){if(!/\.(png|jpe?g|webp|gif|avif)(\?|$)/i.test(a.getAttribute('href')||''))return;
a.classList.add('fxa-zoom');a.insertAdjacentHTML('beforeend',ic);
a.addEventListener('click',function(e){e.preventDefault();e.stopPropagation();open(a.href,img.alt,a)});return}
var b=document.createElement('button');b.type='button';b.className='fxa-zoom';img.parentNode.insertBefore(b,img);b.appendChild(img);b.insertAdjacentHTML('beforeend',ic);
b.addEventListener('click',function(){open(img.currentSrc||img.src,img.alt,b)})})}

/* ---------- article: YouTube shows a play button first, the player loads on click (also fixes a bare URL left by a failed embed) ---------- */
/* Hungarian name of the play button; pasted embed titles are English ("YouTube video player") or a bare URL. */
function ytLabel(title){var r=document.getElementById('fx-docs-doc'),pat=r&&r.getAttribute('data-fx-docs-video-label'),def=(r&&r.getAttribute('data-fx-docs-video-default'))||'Play video';title=String(title||'').trim();if(!title||/^youtube video player$/i.test(title)||/^https?:\/\//i.test(title))return def;return pat?pat.replace('%s',title):def+': '+title}
function ytId(s){var m=String(s||'').match(/(?:youtu\.be\/|youtube(?:-nocookie)?\.com\/(?:embed\/|watch\?(?:.*&)?v=|shorts\/))([\w-]{11})/);return m?m[1]:null}
function videos(body){
[].forEach.call(body.querySelectorAll('iframe[src*="youtube"]'),function(f){if(f.closest('.wp-block-embed__wrapper,.fxa-video'))return;var w=document.createElement('div');w.className='fxa-video';f.parentNode.insertBefore(w,f);w.appendChild(f)});
[].forEach.call(body.querySelectorAll('.wp-block-embed__wrapper,.fxa-video'),function(w){var f=w.querySelector('iframe'),id,title,src;
if(f){id=ytId(f.getAttribute('src'));title=f.getAttribute('title')||'';src=f.getAttribute('src')}
else{var txt=w.textContent.trim();id=ytId(txt);title=txt;if(!id)return;src='https://www.youtube.com/embed/'+id+'?feature=oembed'}
if(!id)return;
var btn=document.createElement('button');btn.type='button';btn.className='fxa-yt';btn.setAttribute('aria-label',ytLabel(title));
btn.style.backgroundImage='url("https://i.ytimg.com/vi/'+id+'/hqdefault.jpg")';btn.innerHTML='<span class="fxa-yt-btn" aria-hidden="true">'+PLAY+'</span>';
var keep=f;if(f)f.parentNode.removeChild(f);else w.textContent='';w.appendChild(btn);
btn.addEventListener('click',function(){var fr=keep||document.createElement('iframe');if(!keep){fr.setAttribute('title',title);fr.setAttribute('allow','accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share');fr.setAttribute('allowfullscreen','');fr.setAttribute('referrerpolicy','strict-origin-when-cross-origin')}
fr.setAttribute('src',src+(src.indexOf('?')>-1?'&':'?')+'autoplay=1');w.replaceChild(fr,btn);try{fr.focus()}catch(e){}})})}

/* ---------- article: tables scroll sideways on small screens; heading links copy their address ---------- */
function tables(body){[].forEach.call(body.querySelectorAll('table'),function(t){if(t.parentNode.classList.contains('fxa-tbl'))return;var w=document.createElement('div');w.className='fxa-tbl';t.parentNode.insertBefore(w,t);w.appendChild(t)})}
function anchors(body){[].forEach.call(body.querySelectorAll('.batterdocs-anchor'),function(a){var h=a.parentNode;
if(!a.getAttribute('aria-label')&&h){var t=[].filter.call(h.childNodes,function(n){return n!==a}).map(function(n){return n.textContent}).join('').trim();if(t)a.setAttribute('aria-label',t)}
a.addEventListener('click',function(){var url=a.getAttribute('data-clipboard-text')||(location.href.split('#')[0]+a.getAttribute('href'));
if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(url).then(function(){a.classList.add('is-copied');setTimeout(function(){a.classList.remove('is-copied')},1600)},function(){})}})})}

/* ---------- category sidebar: accordion, subcategory toggles, current doc kept in view ---------- */
function sidebar(root){var side=root.querySelector('.fxc-side');if(!side)return;
var catBtns=[].slice.call(side.querySelectorAll('.fxc-cat-tg'));
catBtns.forEach(function(btn){btn.addEventListener('click',function(){var li=btn.closest('.fxc-cat'),open=!li.classList.contains('is-open');
catBtns.forEach(function(o){if(o!==btn){o.closest('.fxc-cat').classList.remove('is-open');o.setAttribute('aria-expanded','false')}});
li.classList.toggle('is-open',open);btn.setAttribute('aria-expanded',open?'true':'false')})});
[].forEach.call(side.querySelectorAll('.fxc-tree-tg'),function(btn){btn.addEventListener('click',function(){var ul=document.getElementById(btn.getAttribute('aria-controls')),open=btn.getAttribute('aria-expanded')!=='true';
btn.setAttribute('aria-expanded',open?'true':'false');if(ul){if(open)ul.removeAttribute('hidden');else ul.setAttribute('hidden','')}})});
/* open the subcategories that hold the current doc */
var cur=side.querySelector('.fxc-tree a[aria-current="page"]'),p=cur&&cur.parentNode;
while(p&&p!==side){if(p.tagName==='UL'&&p.hasAttribute('hidden')){p.removeAttribute('hidden');var b=side.querySelector('[aria-controls="'+p.id+'"]');if(b)b.setAttribute('aria-expanded','true')}p=p.parentNode}
root._reveal=function(){var inner=side.querySelector('.fxc-side-in'),c=side.querySelector('.fxc-cat.is-current');if(!inner||!c||inner.scrollHeight<=inner.clientHeight)return;
var g=c.closest('.fxc-ngrp'),t=(g&&g.querySelector('.fxc-ngrp-t'))||c,dh=side.querySelector('.fxc-drawer-head'),off=(dh&&dh.offsetParent!==null)?dh.offsetHeight:0;
var base=inner.getBoundingClientRect().top-inner.scrollTop,y=t.getBoundingClientRect().top-base-off-4;
var cy=(cur||c).getBoundingClientRect().top-base;if(cy+80-y>inner.clientHeight-off)y=cy-off-80;inner.scrollTop=Math.max(0,y)};
var touched=false;['wheel','touchstart','keydown'].forEach(function(ev){side.addEventListener(ev,function(){touched=true},{passive:true})});
root._revealIfIdle=function(){if(!touched)safe(root._reveal)};safe(root._reveal)}

/* ---------- drawer (category navigation below 1280px) ---------- */
function drawer(root){var side=root.querySelector('.fxc-side'),fab=root.querySelector('.fxc-fab'),scrim=root.querySelector('.fxc-scrim'),close=side&&side.querySelector('.fxc-close');if(!side||!fab)return;
var last=null;function focusables(){return [].slice.call(side.querySelectorAll('a[href],button:not([disabled])')).filter(function(el){return el.offsetParent!==null})}
function isOpen(){return side.classList.contains('is-open')}
function openD(){last=document.activeElement;side.classList.add('is-open');fab.setAttribute('aria-expanded','true');if(scrim){scrim.hidden=false;requestAnimationFrame(function(){scrim.classList.add('is-on')})}
document.documentElement.style.overflow='hidden';if(root._reveal)safe(root._reveal);
setTimeout(function(){var c=side.querySelector('.fxc-tree a[aria-current="page"]')||close;if(c)try{c.focus({preventScroll:true})}catch(e){c.focus()}},RM?0:60)}
function closeD(restore){if(!isOpen())return;side.classList.remove('is-open');fab.setAttribute('aria-expanded','false');if(scrim){scrim.classList.remove('is-on');setTimeout(function(){scrim.hidden=true},RM?0:300)}
document.documentElement.style.overflow='';if(restore!==false&&last&&last.focus)last.focus()}
fab.addEventListener('click',openD);if(close)close.addEventListener('click',function(){closeD()});if(scrim)scrim.addEventListener('click',function(){closeD()});
document.addEventListener('keydown',function(e){if(!isOpen())return;if(e.key==='Escape'){e.preventDefault();closeD();return}
if(e.key==='Tab'){var f=focusables();if(!f.length)return;var a=f[0],z=f[f.length-1];if(e.shiftKey&&document.activeElement===a){e.preventDefault();z.focus()}else if(!e.shiftKey&&document.activeElement===z){e.preventDefault();a.focus()}}});
window.addEventListener('resize',function(){if(window.innerWidth>DRAWER_MAX)closeD(false)})}

/* ---------- table of contents: anchor scroll, scroll-spy, folding box on narrow screens ---------- */
function toc(root){var nav=root.querySelector('.fxa-toc');if(!nav)return;var tg=nav.querySelector('.fxa-toc-tg'),rail=root.querySelector('.fxa-rail');
var links=[].slice.call(nav.querySelectorAll('.toc-list a[href^="#"]')),targets=links.map(function(a){return document.getElementById(decodeURIComponent(a.getAttribute('href').slice(1)))});
function setFold(collapsed){nav.classList.toggle('is-collapsed',collapsed);if(tg)tg.setAttribute('aria-expanded',collapsed?'false':'true')}
if(tg){tg.addEventListener('click',function(){setFold(!nav.classList.contains('is-collapsed'))});if(window.innerWidth<=ONE_COL_MAX)setFold(true)}
var lastW=window.innerWidth;window.addEventListener('resize',function(){var w=window.innerWidth;if((lastW<=ONE_COL_MAX)!==(w<=ONE_COL_MAX))setFold(w<=ONE_COL_MAX);lastW=w});
var forced=-1;['wheel','touchstart'].forEach(function(ev){window.addEventListener(ev,function(){forced=-1},{passive:true})});
links.forEach(function(a,i){a.addEventListener('click',function(e){var t=targets[i];if(!t)return;e.preventDefault();forced=i;
if(window.innerWidth<=ONE_COL_MAX)setFold(true);
scrollToY(t.getBoundingClientRect().top+window.pageYOffset-TOP-24);try{history.replaceState(null,'','#'+t.id)}catch(err){}
if(!t.hasAttribute('tabindex'))t.setAttribute('tabindex','-1');try{t.focus({preventScroll:true})}catch(err){}})});
root._spy=function(){if(!links.length)return;var y=TOP+130,cur=-1;
targets.forEach(function(t,i){if(t&&t.getBoundingClientRect().top<=y)cur=i});
if(window.innerHeight+window.pageYOffset>=document.documentElement.scrollHeight-4&&targets[targets.length-1]&&targets[targets.length-1].getBoundingClientRect().top<window.innerHeight)cur=targets.length-1;
if(forced>-1&&targets[forced]){var r=targets[forced].getBoundingClientRect();if(r.top<=y+8&&r.bottom>TOP)cur=forced}
links.forEach(function(a,i){var on=i===cur;a.classList.toggle('is-active',on);if(on)a.setAttribute('aria-current','location');else a.removeAttribute('aria-current')});
/* keep the active entry visible when the rail itself scrolls */
if(cur>-1&&rail&&getComputedStyle(rail).display!=='contents'&&rail.scrollHeight>rail.clientHeight){var ar=links[cur].getBoundingClientRect(),rr=rail.getBoundingClientRect();if(ar.top<rr.top+8||ar.bottom>rr.bottom-8)rail.scrollTop+=ar.top-rr.top-rr.height/3}}}

/* ---------- help: BetterDocs feedback form in a dialog ---------- */
function feedback(root){var link=root.querySelector('.feedback-form-link'),modal=root.querySelector('.betterdocs-modalwindow');if(!link||!modal)return;
var x=modal.querySelector('.close'),form=modal.querySelector('form'),last=null;
if(x&&!x.getAttribute('aria-label'))x.setAttribute('aria-label','Bezárás');
/* the visible button text must be part of its accessible name */
[].forEach.call(modal.querySelectorAll('input[type="submit"][aria-label]'),function(b){if((b.value||'').toLowerCase().indexOf(b.getAttribute('aria-label').toLowerCase())<0)b.removeAttribute('aria-label')});
function items(){return [].slice.call(modal.querySelectorAll('a[href],button,input:not([type="hidden"]):not([tabindex="-1"]),textarea,select')).filter(function(el){return el.offsetParent!==null})}
function open(e){if(e){e.preventDefault();e.stopPropagation()}last=document.activeElement;modal.hidden=false;modal.classList.add('is-open');document.documentElement.style.overflow='hidden';
var f=modal.querySelector('input[type="text"]:not([tabindex="-1"]),textarea');if(f&&f.offsetParent===null)f=modal.querySelector('.response a,.response button,[class*="close"]');if(f)f.focus()}
function shut(e){if(e){e.preventDefault();e.stopPropagation()}if(!modal.classList.contains('is-open'))return;modal.classList.remove('is-open');modal.hidden=true;document.documentElement.style.overflow='';if(last&&last.focus)last.focus()}
link.addEventListener('click',open);if(x){x.addEventListener('click',shut);x.addEventListener('keydown',function(e){if(e.key===' '){shut(e)}})}
modal.addEventListener('click',function(e){if(e.target===modal)shut()});
document.addEventListener('keydown',function(e){if(!modal.classList.contains('is-open'))return;if(e.key==='Escape'){shut(e);return}
if(e.key==='Tab'){var f=items();if(!f.length)return;var a=f[0],z=f[f.length-1];if(e.shiftKey&&document.activeElement===a){e.preventDefault();z.focus()}else if(!e.shiftKey&&document.activeElement===z){e.preventDefault();a.focus()}}});
/* mockup only: the form is not sent anywhere (in WordPress BetterDocs handles the submit) */
if(form&&form.hasAttribute('data-mockup'))form.addEventListener('submit',function(e){e.preventDefault()})}

/* long names joined by "/" (e.g. Jogosultságok/Biztonság): allow a line break after the slash instead of mid-word */
function slashBreaks(root,sel){[].forEach.call(root.querySelectorAll(sel),function(el){var w=document.createTreeWalker(el,4,null),n,list=[];while((n=w.nextNode()))if(/\S\/\S/.test(n.nodeValue))list.push(n);
list.forEach(function(t){var parts=t.nodeValue.split('/'),f=document.createDocumentFragment();parts.forEach(function(p,i){f.appendChild(document.createTextNode(p+(i<parts.length-1?'/':'')));if(i<parts.length-1)f.appendChild(document.createElement('wbr'))});t.parentNode.replaceChild(f,t)})})}
function init(root){if(root.getAttribute('data-fxa-js'))return;root.setAttribute('data-fxa-js','1');roots.push(root);if(root.querySelector('.fxc-fab'))root.classList.add('fxc-js');
var body=root.querySelector('.fxa-body');
if(body){safe(function(){fields(body)});safe(function(){zoom(root,body)});safe(function(){videos(body)});safe(function(){tables(body)});safe(function(){anchors(body)})}
safe(function(){slashBreaks(root,'h1,h2,h3,h4,a,button,.fxa-f-l')});
safe(function(){sidebar(root)});safe(function(){drawer(root)});safe(function(){toc(root)});safe(function(){feedback(root)})}
function all(){safe(sbw);safe(hdr);roots.forEach(function(r){if(r._spy)safe(r._spy)})}
function boot(){[].forEach.call(document.querySelectorAll('.fx-docs-doc'),function(r){safe(function(){init(r)})});all();
var tk=false;window.addEventListener('scroll',function(){if(tk)return;tk=true;requestAnimationFrame(function(){tk=false;all()})},{passive:true});
window.addEventListener('resize',all);window.addEventListener('load',function(){all();roots.forEach(function(r){if(r._revealIfIdle)r._revealIfIdle()})});setTimeout(all,400);
if(document.fonts&&document.fonts.ready)document.fonts.ready.then(function(){roots.forEach(function(r){if(r._revealIfIdle)r._revealIfIdle()})})}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',boot);else boot();
})();
