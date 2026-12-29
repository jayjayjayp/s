#!/usr/bin/env python3
"""The portfolio and the CV in PDF (FR, EN, KR), drawn by serveur/s/folio.js.
   build.py <content.json | address> <out dir>"""
import json, os, sys, pathlib, urllib.request
from playwright.sync_api import sync_playwright

ROOT = pathlib.Path(__file__).resolve().parents[2]
src, out = sys.argv[1], pathlib.Path(sys.argv[2])
if src.startswith('http'):
    data = json.load(urllib.request.urlopen(urllib.request.Request(src, headers={'User-Agent': 'jjpo.us github'}), timeout=120))
else:
    data = json.load(open(src, encoding='utf-8'))
if not data['site'].get('portfolio', {}).get('pages'):
    sys.exit('no portfolio in the data')
folio = (ROOT / 'serveur/s/folio.js').read_text(encoding='utf-8')
out.mkdir(parents=True, exist_ok=True)
with sync_playwright() as p:
    b = p.chromium.launch()
    pg = b.new_page()
    missing = []
    RAW = 'https://raw.githubusercontent.com/jayjayjayp/s/main/'   # the pictures of the decks: those of this copy of the repository
    pg.route(RAW + '**', lambda r: r.fulfill(path=str(ROOT / r.request.url[len(RAW):])))
    pg.on('requestfailed', lambda r: missing.append(r.url))
    pg.on('response', lambda r: missing.append(r.url) if r.status >= 400 else None)
    for lang in ('fr', 'en', 'kr'):
        for kind in ('Portfolio', 'CV'):
            pg.set_content('<!doctype html><meta charset="utf-8"><body>')
            pg.add_script_tag(content=folio)
            pg.evaluate('''([d, l, k]) => {
              const cv = k === 'CV', css = document.createElement('style');
              css.textContent = Folio.CSS + (cv ? '@page{size:A4;margin:50pt 48pt}body{margin:0}' : `@page{size:${Folio.W}pt ${Folio.H}pt;margin:0}body{margin:0}.pg{break-after:page}`);
              document.head.append(css);
              document.body.innerHTML = cv ? Folio.cv(d, l) : Folio.pages(d, l).map(p => `<div class="pg">${p.html}</div>`).join('');
            }''', [data, lang, kind])
            pg.evaluate('''async () => { await document.fonts.ready;
              await Promise.all([...document.images].map(i => i.complete ? 0 : new Promise(r => { i.onload = i.onerror = r; })));
              Folio.flow(document.body); }''')
            pg.pdf(path=str(out / f'Jean-Julien-Pous-{kind}-{lang.upper()}.pdf'), prefer_css_page_size=True, print_background=True)
    b.close()
if missing and not os.environ.get('ALLOW_MISSING'):
    print('not loaded:', *sorted(set(missing))[:10], sep='\n  ')
    sys.exit(1)   # never publish a PDF with a hole in it
