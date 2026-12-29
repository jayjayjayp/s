#!/usr/bin/env python3
"""The portfolio and the CV in PDF (FR, EN, KR), drawn by serveur/s/folio.js.
   Every link they hold is tried before they are written: what does not answer goes in links.json, shown in the CMS.
   build.py <content.json | address> <out dir>"""
import json, os, re, sys, pathlib, urllib.request
from concurrent.futures import ThreadPoolExecutor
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
where = {}   # each address, and where it stands: "FR p. 3", "FR CV"


def code(u):
    """What the address answers; 0 when nothing does. Tried twice."""
    c = 0
    for method in ('HEAD', 'GET'):
        try:
            with urllib.request.urlopen(urllib.request.Request(u, method=method, headers={'User-Agent': 'Mozilla/5.0 (link check, jjpo.us)'}), timeout=20) as r:
                return r.status
        except urllib.error.HTTPError as e:
            c = e.code
        except Exception:
            c = 0
    return c


def broken(u):
    # a page of this site answers even for a work that is not there: the name is checked too
    m = re.match(r'https?://(?:www\.)?jjpo\.us/([a-z0-9-]+)/?$', u)
    if m and m[1] not in ('portfolio', 'cv'):
        w = data['works'].get(m[1])
        if not w or w.get('offline'):
            return 404
    c = code(u)
    # 401, 403, 429, 999: the page is there, it only turns machines away
    return None if 200 <= c < 400 or c in (401, 403, 429, 999) else c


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
              css.textContent = Folio.CSS + (cv ? '@page{size:A4;margin:0}body{margin:0}' : `@page{size:${Folio.W}pt ${Folio.H}pt;margin:0}body{margin:0}.pg{break-after:page}`);
              document.head.append(css);
              document.body.innerHTML = cv ? Folio.cv(d, l) : Folio.pages(d, l).map(p => `<div class="pg">${p.html}</div>`).join('');
            }''', [data, lang, kind])
            pg.evaluate('''async () => { await document.fonts.ready;
              await Promise.all([...document.images].map(i => i.complete ? 0 : new Promise(r => { i.onload = i.onerror = r; })));
              Folio.flow(document.body); }''')
            for u, n in pg.evaluate('''() => [...document.querySelectorAll('a[href^="http"]')].map(a => {
                  const g = a.closest('.pg'); return [a.getAttribute('href'), g ? [...document.querySelectorAll('.pg')].indexOf(g) + 1 : 0]; })'''):
                at = where.setdefault(u, [])
                s = f'{lang.upper()} p. {n}' if n else f'{lang.upper()} CV'
                if s not in at:
                    at.append(s)
            pg.pdf(path=str(out / f'Jean-Julien-Pous-{kind}-{lang.upper()}.pdf'), prefer_css_page_size=True, print_background=True)
    b.close()
with ThreadPoolExecutor(8) as ex:
    bad = [{'u': u, 'c': c, 'at': where[u]} for u, c in zip(where, ex.map(broken, where)) if c is not None]
(out / 'links.json').write_text(json.dumps({'n': len(where), 'bad': bad}, ensure_ascii=False), encoding='utf-8')
print(len(where), 'links,', len(bad), 'broken', *[f"{x['c']} {x['u']}" for x in bad], sep='\n  ')
if missing and not os.environ.get('ALLOW_MISSING'):
    print('not loaded:', *sorted(set(missing))[:10], sep='\n  ')
    sys.exit(1)   # never publish a PDF with a hole in it
