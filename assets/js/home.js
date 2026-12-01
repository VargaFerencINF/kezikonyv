/*!
 * Flexium Docs front-end script. Source: designs/flexium-kezikonyv-fooldal-v2.html (Claude Design mockup).
 * Plugin change: the search shortcut and the nav search button focus the real search input instead of clicking a BetterDocs modal trigger.
 * Plugin change: aria-expanded only on the toggle link (role=button), not on its title span (axe aria-allowed-attr).
 */
/* Flexium Kézikönyv főoldal v2: nested subcategory toggles, floating group nav (theme header offset, scroll-spy with sliding
   indicator, reading progress, anchor scroll), "/" search shortcut, hero load moment, full-bleed measurement.
   Vanilla JS, one IIFE, works only inside #fx-docs-home; the page is fully usable without it. */
(function(){
"use strict";
/* long names joined by "/" (e.g. Jogosultságok/Biztonság): allow a line break after the slash instead of mid-word */
function slashBreaks(root,sel){[].forEach.call(root.querySelectorAll(sel),function(el){var w=document.createTreeWalker(el,4,null),n,list=[];while((n=w.nextNode()))if(/\S\/\S/.test(n.nodeValue))list.push(n);
list.forEach(function(t){var parts=t.nodeValue.split('/'),f=document.createDocumentFragment();parts.forEach(function(p,i){f.appendChild(document.createTextNode(p+(i<parts.length-1?'/':'')));if(i<parts.length-1)f.appendChild(document.createElement('wbr'))});t.parentNode.replaceChild(f,t)})})}
function init(){
var root=document.getElementById('fx-docs-home');if(!root||root.getAttribute('data-fxd-js'))return;root.setAttribute('data-fxd-js','1');
try{slashBreaks(root,'.betterdocs-category-title,.betterdocs-articles-list a,.fxd-h1,.fxd-h2')}catch(e){}
var RM=window.matchMedia&&window.matchMedia('(prefers-reduced-motion: reduce)').matches;
var nav=root.querySelector('.fxd-nav'),pill=root.querySelector('.fxd-nav-pill'),list=root.querySelector('.fxd-nav-list'),ind=root.querySelector('.fxd-nav-ind');
var chips=[].slice.call(root.querySelectorAll('.fxd-chip'));
var secs=chips.map(function(a){return document.getElementById((a.getAttribute('href')||'').slice(1))});
function safe(f){try{f()}catch(e){if(window.console)console.warn('[fx-docs]',e)}}

/* full-bleed: scrollbar width */
function sbw(){var w=window.innerWidth-document.documentElement.clientWidth;root.style.setProperty('--fx-sbw',(w>0&&w<40?w:0)+'px')}

/* theme header offset: fixed / sticky bars at the top of the viewport (WP admin bar, theme header) */
var TOP=0;
function hdr(){var els=[].slice.call(document.querySelectorAll('#wpadminbar,header,#masthead,.site-header,.elementor-location-header,[data-elementor-type="header"]'));
var bars=[];els.forEach(function(el){if(root.contains(el))return;var p=getComputedStyle(el).position;if(p!=='fixed'&&p!=='sticky')return;var r=el.getBoundingClientRect();if(r.height>0&&r.height<240)bars.push(r)});
bars.sort(function(a,b){return a.top-b.top});var h=0;bars.forEach(function(r){if(r.top<=h+1&&r.bottom>h)h=r.bottom});
TOP=Math.round(h);root.style.setProperty('--fxd-top',TOP+'px');if(pill)root.style.setProperty('--fxd-nav-h',(pill.offsetHeight+12)+'px')}

/* nested subcategories: toggle li.is-open + aria-expanded (BetterDocs' own script may toggle the inline display too; both react to the same click) */
function setOpen(li,open){li.classList.toggle('is-open',open);var t=li.querySelector(':scope>.betterdocs-nested-category-title');if(!t)return;
var a=t.querySelector('a');if(a)a.setAttribute('aria-expanded',open?'true':'false')}
[].forEach.call(root.querySelectorAll('.betterdocs-nested-category-wrapper'),function(li){var t=li.querySelector(':scope>.betterdocs-nested-category-title');if(!t)return;
var a=t.querySelector('a');if(a&&a.getAttribute('href')==='#')a.setAttribute('role','button');
var l=li.querySelector(':scope>.betterdocs-nested-category-list');setOpen(li,!!(l&&l.style.display&&l.style.display!=='none'))});
root.addEventListener('click',function(e){var t=e.target.closest&&e.target.closest('.betterdocs-nested-category-title');if(!t||!root.contains(t))return;
var a=e.target.closest('a');if(a&&a.getAttribute('href')==='#')e.preventDefault();var li=t.parentElement;setOpen(li,!li.classList.contains('is-open'))});
root.addEventListener('keydown',function(e){if(e.key!==' '&&e.key!=='Spacebar')return;var a=e.target.closest&&e.target.closest('.betterdocs-nested-category-title a[role="button"]');if(!a)return;e.preventDefault();a.click()});

/* floating nav: sliding indicator + scroll-spy + reading progress */
var cur=-1;
function placeInd(){if(!ind||!list)return;var c=chips[cur];if(!c){list.classList.remove('is-ready');return}
ind.style.width=c.offsetWidth+'px';ind.style.transform='translateX('+c.offsetLeft+'px)';list.classList.add('is-ready')}
function centerChip(smooth){var c=chips[cur];if(c&&list&&list.scrollWidth>list.clientWidth+2){var x=c.offsetLeft-(list.clientWidth-c.offsetWidth)/2;try{list.scrollTo({left:x,behavior:(smooth&&!RM)?'smooth':'auto'})}catch(err){list.scrollLeft=x}}}
function setActive(i){if(i===cur)return;cur=i;chips.forEach(function(c,j){if(j===i)c.setAttribute('aria-current','true');else c.removeAttribute('aria-current')});placeInd();centerChip(true)}
function spy(){if(!pill)return;var pb=pill.getBoundingClientRect().bottom,y=pb+28,i=-1;
secs.forEach(function(s,j){if(s&&s.getBoundingClientRect().top+(parseFloat(getComputedStyle(s).paddingTop)||0)<=y)i=j});
var last=secs[secs.length-1];if(last&&last.getBoundingClientRect().bottom<=window.innerHeight&&i>=0)i=secs.length-1;
setActive(i);
var st=nav.getBoundingClientRect().top<=TOP+12.5&&window.pageYOffset>0;if(st!==nav.classList.contains('is-stuck')){nav.classList.toggle('is-stuck',st);if(RM)centerChip(false);setTimeout(function(){placeInd();centerChip(true)},380)}
}
chips.forEach(function(c,j){c.addEventListener('click',function(e){var s=secs[j];if(!s)return;e.preventDefault();
var off=TOP+12+(pill?pill.offsetHeight:0)+18,pt=parseFloat(getComputedStyle(s).paddingTop)||0;
var y=s.getBoundingClientRect().top+window.pageYOffset+pt-off;
try{window.scrollTo({top:y,behavior:RM?'auto':'smooth'})}catch(err){window.scrollTo(0,y)}
setActive(j);try{history.replaceState(null,'','#'+s.id)}catch(err){}
var h=s.querySelector('h2');if(h){h.setAttribute('tabindex','-1');try{h.focus({preventScroll:true})}catch(err){}}
var f=s.querySelector('.fxd-folder');if(f&&!RM){f.classList.remove('is-flash');void f.offsetWidth;f.classList.add('is-flash');setTimeout(function(){f.classList.remove('is-flash')},950)}})});

/* "/" (or Ctrl/Cmd+K) opens the search: clicks BetterDocs' trigger bar, which opens its own search modal */
document.addEventListener('keydown',function(e){var t=e.target,tag=t&&t.tagName;if(tag==='INPUT'||tag==='TEXTAREA'||tag==='SELECT'||(t&&t.isContentEditable))return;
var k=(e.key==='/'&&!e.ctrlKey&&!e.metaKey&&!e.altKey)||((e.ctrlKey||e.metaKey)&&(e.key==='k'||e.key==='K'));if(!k)return;
var bar=root.querySelector('.betterdocs-search-layout-1 .search-bar');if(!bar)return;e.preventDefault();var inp=bar.querySelector('input');
var wrap=root.querySelector('.fxd-search');if(wrap){wrap.classList.add('is-pulse');setTimeout(function(){wrap.classList.remove('is-pulse')},700)}if(inp){inp.focus()}else{bar.click()}});


/* nav search button (shown while the nav is stuck): opens BetterDocs' search like the hero bar */
var ns=root.querySelector('.fxd-nav-search');if(ns)ns.addEventListener('click',function(){var bar=root.querySelector('.betterdocs-search-layout-1 .search-bar');if(!bar)return;var inp=bar.querySelector('input');if(inp){var y=bar.getBoundingClientRect().top+window.pageYOffset-TOP-120;try{window.scrollTo({top:y,behavior:RM?'auto':'smooth'})}catch(err){window.scrollTo(0,y)}inp.focus({preventScroll:true})}else{bar.click()}});

/* one load moment (CSS), only when motion is allowed */
if(!RM)root.classList.add('fxd-anim');

var tk=false;function onScroll(){if(tk)return;tk=true;requestAnimationFrame(function(){tk=false;safe(hdr);safe(spy)})}
function all(){safe(sbw);safe(hdr);safe(spy);safe(placeInd);safe(function(){centerChip(false)})}
all();window.addEventListener('scroll',onScroll,{passive:true});window.addEventListener('resize',all);window.addEventListener('load',all);setTimeout(all,400);
if(document.fonts&&document.fonts.ready)document.fonts.ready.then(function(){safe(placeInd)});
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
})();
