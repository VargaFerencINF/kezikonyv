/*!
 * Flexium Docs front-end script. Source: designs/flexium-kezikonyv-kategoria-v1.html (Claude Design mockup).
 * Copied unchanged.
 */
/* Flexium Kézikönyv kategória-oldal: collapsible subcategory folders, sidebar accordion, current-category tree with scroll-spy
   and anchor scroll, mobile drawer (focus kept inside, Esc closes), theme header offset, full-bleed measurement.
   Vanilla JS, one IIFE, works only inside .fx-docs-cat; everything is readable and usable without it. */
(function(){
"use strict";
/* mark the template as scripted right away (the script follows the markup), so the mobile drawer layout applies before first paint */
[].forEach.call(document.querySelectorAll('.fx-docs-cat'),function(r){if(r.querySelector('.fxc-fab'))r.classList.add('fxc-js')});
var RM=window.matchMedia&&window.matchMedia('(prefers-reduced-motion: reduce)').matches;
var roots=[];
function safe(f){try{f()}catch(e){if(window.console)console.warn('[fx-docs-cat]',e)}}

/* theme header offset: fixed / sticky bars at the top of the viewport (WP admin bar, theme header) */
var TOP=0;
function hdr(){var els=[].slice.call(document.querySelectorAll('#wpadminbar,header,#masthead,.site-header,.elementor-location-header,[data-elementor-type="header"]'));
var bars=[];els.forEach(function(el){if(el.closest('.fx-docs-cat'))return;var p=getComputedStyle(el).position;if(p!=='fixed'&&p!=='sticky')return;var r=el.getBoundingClientRect();if(r.height>0&&r.height<240)bars.push(r)});
bars.sort(function(a,b){return a.top-b.top});var h=0;bars.forEach(function(r){if(r.top<=h+1&&r.bottom>h)h=r.bottom});
TOP=Math.round(h);roots.forEach(function(r){r.style.setProperty('--fxd-top',TOP+'px')})}
function sbw(){var w=window.innerWidth-document.documentElement.clientWidth;roots.forEach(function(r){r.style.setProperty('--fx-sbw',(w>0&&w<40?w:0)+'px')})}

/* long names joined by "/" (e.g. Jogosultságok/Biztonság): allow a line break after the slash instead of mid-word */
function slashBreaks(root,sel){[].forEach.call(root.querySelectorAll(sel),function(el){var w=document.createTreeWalker(el,4,null),n,list=[];while((n=w.nextNode()))if(/\S\/\S/.test(n.nodeValue))list.push(n);
list.forEach(function(t){var parts=t.nodeValue.split('/'),f=document.createDocumentFragment();parts.forEach(function(p,i){f.appendChild(document.createTextNode(p+(i<parts.length-1?'/':'')));if(i<parts.length-1)f.appendChild(document.createElement('wbr'))});t.parentNode.replaceChild(f,t)})})}
function init(root){
if(root.getAttribute('data-fxc-js'))return;root.setAttribute('data-fxc-js','1');if(root.querySelector('.fxc-fab'))root.classList.add('fxc-js');roots.push(root);safe(function(){slashBreaks(root,'h1,h2,h3,a,button,.fxc-pill')});
var side=root.querySelector('.fxc-side'),fab=root.querySelector('.fxc-fab'),scrim=root.querySelector('.fxc-scrim'),close=root.querySelector('.fxc-close');

/* subcategory folders (H2) and sub-subcategories (H3): the heading button collapses its body */
function setGroup(btn,open){btn.setAttribute('aria-expanded',open?'true':'false');var b=document.getElementById(btn.getAttribute('aria-controls'));if(b){if(open)b.removeAttribute('hidden');else b.setAttribute('hidden','')}}
[].forEach.call(root.querySelectorAll('.fxc-tg'),function(btn){btn.addEventListener('click',function(){setGroup(btn,btn.getAttribute('aria-expanded')!=='true')})});

/* sidebar accordion: one category open at a time */
var catBtns=[].slice.call(root.querySelectorAll('.fxc-cat-tg'));
catBtns.forEach(function(btn){btn.addEventListener('click',function(){var li=btn.closest('.fxc-cat'),open=!li.classList.contains('is-open');
catBtns.forEach(function(o){if(o!==btn){o.closest('.fxc-cat').classList.remove('is-open');o.setAttribute('aria-expanded','false')}});
li.classList.toggle('is-open',open);btn.setAttribute('aria-expanded',open?'true':'false')})});

/* current-category tree: anchor scroll (opens a collapsed folder first) + scroll-spy */
var spyLinks=[].slice.call(root.querySelectorAll('.fxc-tree a[data-spy]'));
var spyTargets=spyLinks.map(function(a){return document.getElementById(a.getAttribute('data-spy'))});
spyLinks.forEach(function(a,i){a.addEventListener('click',function(e){var t=spyTargets[i];if(!t)return;e.preventDefault();
var g=t.closest('.fxc-grp');if(g){var gb=g.querySelector('.fxc-grp-tab .fxc-tg');if(gb&&gb.getAttribute('aria-expanded')==='false')setGroup(gb,true)}
var sb=t.classList.contains('fxc-sub')?t.querySelector('.fxc-tg'):null;if(sb&&sb.getAttribute('aria-expanded')==='false')setGroup(sb,true);
if(side&&side.classList.contains('is-open'))closeDrawer(false);
forced=i;var y=t.getBoundingClientRect().top+window.pageYOffset-TOP-24;try{window.scrollTo({top:y,behavior:RM?'auto':'smooth'})}catch(err){window.scrollTo(0,y)}
try{history.replaceState(null,'','#'+t.id)}catch(err){}
var h=t.querySelector('.fxc-tg');if(h){try{h.focus({preventScroll:true})}catch(err){}}
if(!RM){t.classList.remove('is-flash');void t.offsetWidth;t.classList.add('is-flash');setTimeout(function(){t.classList.remove('is-flash')},950)}})});
/* the group being read = the last one whose top has passed the line; side-by-side groups (same top) keep the first,
   and a group picked in the tree stays active until the reader scrolls on their own */
var forced=-1;['wheel','touchstart','keydown'].forEach(function(ev){window.addEventListener(ev,function(e){if(ev==='keydown'&&e.key!=='PageDown'&&e.key!=='PageUp'&&e.key!=='ArrowDown'&&e.key!=='ArrowUp'&&e.key!==' '&&e.key!=='End'&&e.key!=='Home')return;forced=-1},{passive:true})});
function spy(){if(!spyLinks.length)return;var y=TOP+120,cur=-1,best=-1e9;
spyTargets.forEach(function(t,i){if(!t||t.offsetParent===null)return;var tp=t.getBoundingClientRect().top;if(tp<=y&&tp>best+2){best=tp;cur=i}});
if(forced>-1){var ft=spyTargets[forced],fr=ft&&ft.getBoundingClientRect();if(fr&&fr.top<=y+8&&fr.bottom>TOP)cur=forced;else if(fr&&fr.top>y+8&&Math.abs(fr.top-(TOP+24))>8)forced=-1}
spyLinks.forEach(function(a,i){a.classList.toggle('is-active',i===cur)})}

/* mobile drawer */
var lastFocus=null;
function focusables(){return [].slice.call(side.querySelectorAll('a[href],button:not([disabled])')).filter(function(el){return el.offsetParent!==null})}
function openDrawer(){if(!side)return;lastFocus=document.activeElement;side.classList.add('is-open');if(fab)fab.setAttribute('aria-expanded','true');
if(scrim){scrim.hidden=false;requestAnimationFrame(function(){scrim.classList.add('is-on')})}document.documentElement.style.overflow='hidden';
safe(revealCurrent);setTimeout(function(){var c=side.querySelector('.fxc-cat.is-current .fxc-cat-a')||close;if(c)c.focus({preventScroll:true})},RM?0:60)}
function closeDrawer(restore){if(!side||!side.classList.contains('is-open'))return;side.classList.remove('is-open');if(fab)fab.setAttribute('aria-expanded','false');
if(scrim){scrim.classList.remove('is-on');setTimeout(function(){scrim.hidden=true},RM?0:300)}document.documentElement.style.overflow='';
if(restore!==false&&lastFocus&&lastFocus.focus)lastFocus.focus()}
if(fab)fab.addEventListener('click',openDrawer);
if(close)close.addEventListener('click',function(){closeDrawer()});
if(scrim)scrim.addEventListener('click',function(){closeDrawer()});
document.addEventListener('keydown',function(e){if(!side||!side.classList.contains('is-open'))return;
if(e.key==='Escape'){e.preventDefault();closeDrawer();return}
if(e.key==='Tab'){var f=focusables();if(!f.length)return;var first=f[0],last=f[f.length-1];
if(e.shiftKey&&document.activeElement===first){e.preventDefault();last.focus()}else if(!e.shiftKey&&document.activeElement===last){e.preventDefault();first.focus()}}});
window.addEventListener('resize',function(){if(window.innerWidth>767)closeDrawer(false)});

/* keep the current category visible inside the sticky sidebar */
var curRow=root.querySelector('.fxc-cat.is-current'),inner=root.querySelector('.fxc-side-in');
function revealCurrent(){if(!curRow||!inner)return;var g=curRow.closest('.fxc-ngrp'),t=(g&&g.querySelector('.fxc-ngrp-t'))||curRow;
var dh=root.querySelector('.fxc-drawer-head'),off=(dh&&dh.offsetParent!==null)?dh.offsetHeight:0;
/* show the group label of the current category; if the category would still be out of view, start at the category itself */
var y=t.getBoundingClientRect().top-inner.getBoundingClientRect().top+inner.scrollTop-off-4;
var cy=curRow.getBoundingClientRect().top-inner.getBoundingClientRect().top+inner.scrollTop;
if(cy+120-y>inner.clientHeight-off)y=cy-off-8;inner.scrollTop=Math.max(0,y)}
var userSide=false;if(inner){['wheel','touchstart','keydown'].forEach(function(ev){inner.addEventListener(ev,function(){userSide=true},{passive:true})})}
safe(revealCurrent);root._reveal=function(){if(!userSide)safe(revealCurrent)};

root._spy=spy;
}

function all(){safe(sbw);safe(hdr);roots.forEach(function(r){if(r._spy)safe(r._spy)})}
function boot(){[].forEach.call(document.querySelectorAll('.fx-docs-cat'),function(r){safe(function(){init(r)})});all();
var tk=false;window.addEventListener('scroll',function(){if(tk)return;tk=true;requestAnimationFrame(function(){tk=false;all()})},{passive:true});
window.addEventListener('resize',all);window.addEventListener('load',function(){all();roots.forEach(function(r){if(r._reveal)r._reveal()})});setTimeout(all,400);
if(document.fonts&&document.fonts.ready)document.fonts.ready.then(function(){roots.forEach(function(r){if(r._reveal)r._reveal()})})}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',boot);else boot();
})();
