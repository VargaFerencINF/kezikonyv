import re
CSS = r"""
.fxct{--p:#662D91;--pd:#3B1857;--pm:#4e2270;--acc:#F163A3;--bg:#f5f2f8;max-width:1180px;margin:0 auto;padding:80px 20px;box-sizing:border-box}
.fxct *{box-sizing:border-box}
.fxct-grid{display:grid;grid-template-columns:1.35fr 1fr;gap:32px;align-items:stretch}
.fxct-card{background:#fff;border-radius:20px;padding:44px;box-shadow:0 20px 50px rgba(59,24,87,.10);border:1px solid #eee6f3}
.fxct-eyebrow{display:inline-block;font-size:13px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:var(--acc);margin:0 0 10px}
.fxct h2{margin:0 0 12px;font-size:34px;line-height:1.2;color:var(--p);font-weight:700;text-transform:none}
.fxct-lead{margin:0 0 28px;color:#555;font-size:16px;line-height:1.6}
.fxct .wpcf7 form{margin:0}
.fxct .fxct-form{display:grid;grid-template-columns:1fr 1fr;gap:16px}
.fxct .fxct-form p{margin:0}
.fxct .fxct-form br{display:none}
.fxct .fxct-full{grid-column:1/-1}
.fxct .wpcf7-form-control-wrap{display:block}
.fxct input.fxct-input,.fxct textarea.fxct-input{display:block;width:100%!important;height:auto!important;min-height:54px;margin:0!important;padding:15px 18px!important;font:inherit;font-size:15px;color:#222;background:var(--bg)!important;border:1.5px solid transparent!important;border-radius:12px!important;box-shadow:none!important;outline:0;transition:border-color .2s,background .2s}
.fxct textarea.fxct-input{min-height:160px;resize:vertical}
.fxct input.fxct-input:focus,.fxct textarea.fxct-input:focus{background:#fff!important;border-color:var(--p)!important;box-shadow:0 0 0 4px rgba(102,45,145,.12)!important}
.fxct .fxct-input::placeholder{color:#8a8191;opacity:1}
.fxct .fxct-input.wpcf7-not-valid{border-color:#dc3232!important}
.fxct input.fxct-submit{display:inline-block;width:auto;height:auto!important;margin:0!important;padding:15px 38px!important;font:inherit;font-size:16px;font-weight:700;line-height:1.2;color:#fff!important;background:linear-gradient(135deg,var(--p),var(--pd))!important;border:0!important;border-radius:999px!important;cursor:pointer;box-shadow:0 10px 24px rgba(102,45,145,.30);transition:transform .2s,box-shadow .2s}
.fxct input.fxct-submit:hover{transform:translateY(-2px);box-shadow:0 14px 28px rgba(102,45,145,.38)}
.fxct .wpcf7-not-valid-tip{font-size:13px;margin-top:6px}
.fxct .wpcf7 .wpcf7-response-output{margin:18px 0 0!important;padding:12px 16px!important;border-radius:12px;font-size:14px}
.fxct-info{position:relative;overflow:hidden;border-radius:20px;padding:44px;color:#fff;background:linear-gradient(150deg,var(--p) 0%,var(--pm) 55%,var(--pd) 100%);box-shadow:0 20px 50px rgba(59,24,87,.25)}
.fxct-info:before{content:"";position:absolute;width:260px;height:260px;right:-90px;top:-90px;border-radius:50%;background:radial-gradient(circle,rgba(241,99,163,.55),rgba(241,99,163,0) 70%)}
.fxct-info h2{color:#fff;position:relative}
.fxct-info .fxct-lead{color:rgba(255,255,255,.8);position:relative}
.fxct-list{list-style:none;margin:0;padding:0;position:relative}
.fxct-list li{display:flex;gap:16px;align-items:flex-start;margin:0 0 22px;padding:0;list-style:none}
.fxct-list li:before{display:none}
.fxct-ico{flex:0 0 48px;width:48px;height:48px;border-radius:14px;display:flex;align-items:center;justify-content:center;background:rgba(255,255,255,.14);border:1px solid rgba(255,255,255,.18)}
.fxct-ico svg,.fxct-soc svg{width:22px;height:22px;fill:none;stroke:#fff;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.fxct-lbl{display:block;font-size:12px;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:rgba(255,255,255,.65);margin:2px 0 4px}
.fxct-val,.fxct-val a{color:#fff!important;font-size:16px;font-weight:600;line-height:1.5;text-decoration:none}
.fxct-val a:hover{text-decoration:underline}
.fxct-socs{display:flex;gap:10px;margin-top:30px;padding-top:26px;border-top:1px solid rgba(255,255,255,.18);position:relative}
.fxct-soc{width:44px;height:44px;border-radius:50%;display:flex;align-items:center;justify-content:center;background:rgba(255,255,255,.14);transition:background .2s,transform .2s}
.fxct-soc:hover{background:var(--acc);transform:translateY(-2px)}
@media (max-width:900px){.fxct{padding:50px 16px}.fxct-grid{grid-template-columns:1fr}.fxct-card,.fxct-info{padding:30px 24px}.fxct h2{font-size:28px}}
@media (max-width:560px){.fxct .fxct-form{grid-template-columns:1fr}}
@media (prefers-reduced-motion:reduce){.fxct *{transition:none!important}}
"""
I = {
 'b':'<path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z"/><path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2"/><path d="M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2"/><path d="M10 6h4"/><path d="M10 10h4"/><path d="M10 14h4"/><path d="M10 18h4"/>',
 'm':'<path d="m22 7-8.991 5.727a2 2 0 0 1-2.009 0L2 7"/><rect x="2" y="4" width="20" height="16" rx="2"/>',
 'p':'<path d="M13.832 16.568a1 1 0 0 0 1.213-.303l.355-.465A2 2 0 0 1 17 15h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2A18 18 0 0 1 2 4a2 2 0 0 1 2-2h3a2 2 0 0 1 2 2v3a2 2 0 0 1-.8 1.6l-.468.351a1 1 0 0 0-.292 1.233 14 14 0 0 0 6.392 6.384"/>',
 'li':'<path d="M16 8a6 6 0 0 1 6 6v7h-4v-7a2 2 0 0 0-2-2 2 2 0 0 0-2 2v7h-4v-7a6 6 0 0 1 6-6z"/><rect width="4" height="12" x="2" y="9"/><circle cx="4" cy="4" r="2"/>',
 'fb':'<path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/>',
 'yt':'<path d="M2.5 17a24.12 24.12 0 0 1 0-10 2 2 0 0 1 1.4-1.4 49.56 49.56 0 0 1 16.2 0A2 2 0 0 1 21.5 7a24.12 24.12 0 0 1 0 10 2 2 0 0 1-1.4 1.4 49.55 49.55 0 0 1-16.2 0A2 2 0 0 1 2.5 17"/><path d="m10 15 5-3-5-3z"/>',
}
def svg(k): return '<svg viewBox="0 0 24 24" aria-hidden="true">'+I[k]+'</svg>'
T = {
 'en':dict(eye='Contact',h='Contact Us',lead='Fill out the form, and we’ll reply soon!',h2='Contact Information',lead2='Reach us directly by e-mail or phone.',office='Office',addr='7 Kakukk Street, 1121 Budapest, Hungary',mail='E-mail',phone='Phone',fol='Follow us'),
 'hu':dict(eye='Kapcsolat',h='Írjon nekünk',lead='Töltse ki az űrlapot, és hamarosan válaszolunk!',h2='Elérhetőségeink',lead2='Keressen minket közvetlenül e-mailben vagy telefonon.',office='Iroda',addr='1121 Budapest, Kakukk út 7.',mail='E-mail',phone='Telefon',fol='Kövessen minket'),
}
def html(lang, form):
    t=T[lang]
    maps='https://maps.google.com/?q=1121+Budapest,+Kakukk+%C3%BAt+7'
    def item(k,l,v): return f'<li><span class="fxct-ico">{svg(k)}</span><div><span class="fxct-lbl">{l}</span><div class="fxct-val">{v}</div></div></li>'
    soc=''.join(f'<a class="fxct-soc" href="{u}" target="_blank" rel="noopener" aria-label="{n}">{svg(k)}</a>' for k,u,n in [('li','https://linkedin.com/company/ttc-soft-kft-','LinkedIn'),('fb','https://www.facebook.com/flexium.erp','Facebook'),('yt','https://www.youtube.com/@FlexiumERP','YouTube')])
    return ('<style>'+re.sub(r'\s*\n\s*','',CSS)+'</style>'
     f'<section class="fxct"><div class="fxct-grid"><div class="fxct-card"><span class="fxct-eyebrow">{t["eye"]}</span><h2>{t["h"]}</h2><p class="fxct-lead">{t["lead"]}</p>{form}</div>'
     f'<div class="fxct-info"><h2>{t["h2"]}</h2><p class="fxct-lead">{t["lead2"]}</p><ul class="fxct-list">'
     + item('b','TTC-Soft Kft. · '+t['office'],f'<a href="{maps}" target="_blank" rel="noopener">{t["addr"]}</a>')
     + item('m',t['mail'],'<a href="mailto:info@flexium.hu">info@flexium.hu</a>')
     + item('p',t['phone'],'<a href="tel:+36302102385">+36/30 210-2385</a>')
     + f'</ul><div class="fxct-socs">{soc}</div></div></div></section>' + js(lang))
PH={'hu':{'fx-name':'Név','fx-tel':'Telefonszám','fx-email':'E-mail cím','fx-subject':'Tárgy','fx-message':'Üzenet','_send':'Küldés'},
    'en':{'fx-name':'Name','fx-tel':'Phone number','fx-email':'E-mail address','fx-subject':'Subject','fx-message':'Message','_send':'Send'}}
import json
def js(lang):
    return ('<script>(function(){var t='+json.dumps(PH[lang],ensure_ascii=False)+';'
      'document.querySelectorAll(".fxct form").forEach(function(f){for(var n in t){if(n==="_send")continue;'
      'var e=f.querySelector("[name=\\""+n+"\\"]");if(e)e.setAttribute("placeholder",t[n]);}'
      'var s=f.querySelector(".fxct-submit");if(s)s.value=t._send;});})();</script>')
SC='[contact-form-7 id="1ccd976" title="Contact form_NEW_withoutelementor"]'
for l in ('en','hu'): open(f'block-{l}.html','w').write(html(l,SC))
# preview with fake CF7 markup
def fake(ph):
    f=lambda c,el:f'<div class="fxct-f {c}"><p><span class="wpcf7-form-control-wrap">{el}</span></p></div>'
    names=['fx-name','fx-tel','fx-email','fx-subject']
    keys=['{contact_name}','{contact_phone}','{contact_email}','{contact_subject}']
    out=''.join(f('',f'<input name="{n}" class="wpcf7-form-control fxct-input" placeholder="{k}">') for n,k in zip(names,keys))
    out+=f('fxct-full',f'<textarea name="fx-message" class="wpcf7-form-control fxct-input" placeholder="{{contact_message}}"></textarea>')
    out+=f'<div class="fxct-f fxct-full"><p><input class="wpcf7-form-control wpcf7-submit fxct-submit" type="submit" value="{{contact_send}}"></p></div>'
    return out
F={'en':['Name','Phone number','E-mail address','Subject','Message','Send'],'hu':['Név','Telefonszám','E-mail cím','Tárgy','Üzenet','Küldés']}
for l in ('en','hu'):
    form=f'<div class="wpcf7"><form><div class="fxct-form">{fake(F[l])}</div></form></div>'
    open(f'preview-{l}.html','w').write('<!doctype html><meta charset=utf-8><link href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/css/bootstrap.min.css" rel=stylesheet><body style="font-family:Inter,Arial,sans-serif;background:#fff">'+html(l,form))
