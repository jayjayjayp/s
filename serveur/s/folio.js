/* The portfolio and the CV, laid out as JJ's decks were (measured on their PDFs, in points).
   One drawing for both: the preview of the CMS and the PDFs made by GitHub (tools/portfolio/build.py).
   data = content.php?portfolio=1 ; Folio.pages(data, 'en') -> [{key, kind, html}] ; Folio.cv(data, 'en') -> html (A4) */
(function (root) {
  const W = 907.09, H = 566.93, SITE = 'https://jjpo.us/s/', PAGES = 'https://jjpo.us/';
  const WORDS = {
    fr: { name: 'Jean-Julien Pous', portfolio: 'Portfolio', view: "Voir l'oeuvre", cv: 'CV', contact: '(jj@) jjpo.us' },
    en: { name: 'Jean-Julien Pous', portfolio: 'Portfolio', view: 'View the work', cv: 'CV', contact: '(jj@) jjpo.us' },
    kr: { name: '장줄리앙 푸스', portfolio: '포트폴리오', view: '작품 보기', cv: '약력', contact: '(jj@) jjpo.us' },
  };
  /* where the decks did not follow the common page: the first paragraph under the facts, the link under the right column */
  const LAYOUT = { 'seeking-you': { left: 1, viewRight: 1 } };
  const esc = t => String(t).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  const rich = t => esc(t).replace(/\[([^\]]+)\]\(((?:https?:\/\/|mailto:)[^\s)]+)\)/g, '<a href="$2">$1</a>')
    .replace(/\*\*(.+?)\*\*/g, '<b>$1</b>').replace(/\*([^*]+)\*/g, '<i>$1</i>');
  const one = (x, l) => ((x || {})[l] || (x || {}).en || (x || {}).fr || [])[0] || '';
  const all = (x, l) => (x || {})[l] || (x || {}).en || (x || {}).fr || [];
  const short = t => t.replace(/\*/g, '').replace(/\s*\(\d{4}\).*$/, '');
  /* who said it stands right under the words quoted */
  const lines = (a, cls) => a.map((t, i) => `<p${cls ? ` class="${cls}${i && /^\*.*\*$/.test(a[i - 1]) && t.length < 120 && !/^\*/.test(t) ? ' by' : ''}"` : ''}>${rich(t) || '&nbsp;'}</p>`).join('');
  const at = (x, y, w, inner, cls) => `<div class="bx ${cls || ''}" style="left:${x}pt;top:${y}pt;width:${w}pt">${inner}</div>`;
  /* a piece of text that the CMS lets one rewrite on the page itself: the same drawing, its owner and its name written on it */
  const ed = (owner, name, inner, cls) => `<div class="ed${cls ? ' ' + cls : ''}" data-f="${owner}|${name}">${inner}</div>`;
  /* the name big, the year (and "triptych") small; in Korean the Hangul big, the other title small, as in the decks */
  const title = (t, l) => { const m = t.match(/^(.*?)((?:, (?:triptych|triptyque|diptych|diptyque))?\s*\(\d{4}\).*)$/); let h = m ? m[1] : t, r = m ? m[2] : '';
    if (l === 'kr') { const k = h.match(/^(.*[\u3000-\u9fff\uac00-\ud7af》〉])(\s+[A-Za-z].*)$/); if (k) { h = k[1]; r = k[2] + r; } }
    return `<p class="ti">${rich(h)}${r ? `<span>${rich(r)}</span>` : ''}</p>`; };

  const slugOf = (data, name) => { const n = name.replace(/\*/g, '').trim().toLowerCase();
    for (const [s, w] of Object.entries(data.works || {})) for (const k of ['title', 'title-en', 'title-fr', 'title-kr']) if (w[k] && String(w[k]).toLowerCase() === n) return s;
    return null; };
  /* "View the work · Follow-up: *Drift Away* *(pass…)*": the first words lead to the page, a named work to its own */
  function viewLine(data, t, slug) {
    const m = t.match(/^(.*?)(\s+(?:\*\(|\(|·).*)?$/), head = m[1], rest = m[2] || '';
    return `<p><a href="${PAGES}${slug}/">${esc(head)}</a>${rich(rest).replace(/<i>([^<(]+)<\/i>/g, (x, n) => { const s = slugOf(data, n); return s ? `<i><a href="${PAGES}${s}/">${n}</a></i>` : x; })}</p>`;
  }
  const url = src => root.Folio.res ? root.Folio.res(src) : /^https?:/.test(src) ? src : SITE + src;
  /* a picture: the one chosen in the CMS, else the one of the decks, else the work's own; `set.y` moves it up and down (pt) */
  function picture(cut, img, set, box) {
    const own = set && set.src ? { src: set.src } : null, c = own ? null : cut, p = own || c || img; if (!p) return '';
    const y = (set && set.y) || 0, z = (set && set.z) || 1;
    if (own && !box) {   /* a picture chosen in the CMS: the same band as the deck's, the picture filling it */
      const t = cut ? Math.max(0, cut.y * H / 100) : 198, py = Math.max(0, Math.min(100, 50 - y / 2));
      return `<div class="pc fw" style="left:0;top:${t}pt;width:${W}pt;height:${H - t}pt"><img src="${esc(url(p.src))}" style="width:100%;height:100%;object-fit:cover;object-position:50% ${py}%;transform:scale(${z})"></div>`;
    }
    if (box) return `<div class="pc" style="left:${box[0]}pt;top:${box[1]}pt;width:${box[2]}pt;height:${box[3]}pt"><img src="${esc(url(p.src))}" style="width:100%;height:100%;object-fit:cover;object-position:50% 50%;transform:translateY(${y}pt) scale(${z})"></div>`;
    const x = c ? c.x * W / 100 : 0, w = (c ? c.w * W / 100 : W) * z;
    return `<img class="fw" src="${esc(url(p.src))}" style="left:${x - (w - w / z) / 2}pt;width:${w}pt;bottom:${-y}pt">`;
  }
  const full = (cut, img, set) => { const p = cut || img; return p ? `<img class="bleed" src="${esc(url(p.src))}" style="transform:translateY(${(set && set.y) || 0}pt) scale(${(set && set.z) || 1})">` : ''; };

  /* what a page says before any change made in the CMS: the text of portfolio.txt, else (no text there, or "the text of the work" chosen) the work's own */
  function base(data, pg, l, own) {
    const w = (data.works || {})[(pg.works || [])[0]] || {}, mine = String(w['text-' + l] || w['text-en'] || '').split('\n').filter(x => x.trim()), deck = all(pg.text, l);
    const year = (String(w['subtitle-' + l] || '').match(/\b(19|20)\d\d\b/) || [])[0];
    return { title: one(pg.title, l) || (w['title-' + l] || w['title-en'] || '') + (year ? ` (${year})` : ''), info: all(pg.info, l).join('\n'), text: (own || !deck.length ? mine : deck).join('\n'),
      view: one(pg.view, l) || WORDS[l].view, notes: all(pg.notes, l).join('\n') };
  }
  const partBase = (pt, l) => ({ title: one(pt.title, l), info: all(pt.info, l).join('\n'), text: all(pt.text, l).join('\n') });
  const frontBase = (f, l) => ({ intro: all(f.intro, l).join('\n'), about: all(f.about, l).concat(all(f.about2, l)).filter(x => x.trim()).join('\n'), quote: all(f.quote, l).join('\n') });
  const mine = (F, key, l) => (((F.text || {})[key] || {})[l]) || {};

  /* the pages, in their order, without the works switched off and with the texts rewritten in the CMS */
  function list(data, l) {
    const site = data.site, pf = site.portfolio || { front: {}, pages: [] }, F = site.folio || {}, off = F.off || [];
    let P = pf.pages.map(pg => ({ pg, key: (pg.works || [])[0] || 'research' })).filter(p => !off.includes(p.key));
    const order = F.order || [];
    if (order.length) { const pos = {}; let last = -1; P.forEach((p, i) => { const k = order.indexOf(p.key); if (k >= 0) last = k; pos[p.key] = [k >= 0 ? k : last + .5, i]; });
      P.sort((a, b) => pos[a.key][0] - pos[b.key][0] || pos[a.key][1] - pos[b.key][1]); }
    return P.map(({ pg, key }) => {
      const v = Object.assign(base(data, pg, l, (F.work || []).includes(key)), mine(F, key, l)), split = t => t ? String(t).split('\n') : [];
      const parts = (pg.parts || []).map(pt => { const q = Object.assign(partBase(pt, l), mine(F, pt.slug, l)); return { pt, title: q.title, info: split(q.info), text: split(q.text) }; });
      return { key, pg, parts, title: v.title, info: split(v.info), text: split(v.text).filter(x => x.trim()), view: v.view, notes: split(v.notes), img: (F.img || {})[key] || null };
    });
  }

  function cvRows(data, l) { return data.site['cv-' + l] || data.site['cv-en'] || { intro: '', parts: [] }; }
  const PLAIN_END = /, (immersive experience|augmented reality|expérience immersive|réalité augmentée|몰입형 [^,]+|증강현실[^,]*)$/;
  function cvTitle(data, t) {
    const m = t.match(PLAIN_END), head = m ? t.slice(0, m.index) : t, tail = m ? m[0] : '';
    const link = n => { const s = slugOf(data, n === 'Cycle' ? 'A Room of Quiet Contemplation' : n); return s ? `<a href="${PAGES}${s}/">${esc(n)}</a>` : esc(n); };
    return `<i>${head.split(/(\s·\s|, )/).map((x, i) => i % 2 ? esc(x) : link(x)).join('')}</i>${esc(tail)}`;
  }
  function cvTable(data, l) {
    return cvRows(data, l).parts.map(p => `<div class="cvp">${p.rows.map((r, j) => `<div class="cvr"><span>${j ? '' : esc(p.title)}</span><span>${esc(r[0] || '')}</span><span>${r[1] ? cvTitle(data, r[1]) : ''}</span><span>${rich(r.slice(2).join(' '))}</span></div>`).join('')}</div>`).join('');
  }
  /* "Jean-Julien Pous. Video artist… jj (at) jjpo.us": the name, then the rest */
  const cvIntro = t => { const i = t.indexOf('. '); return i < 0 ? ['', t] : [t.slice(0, i), t.slice(i + 2).replace(/\s*\(at\)\s*/g, '@')]; };

  function pages(data, l) {
    const site = data.site, f = (site.portfolio || {}).front || {}, wd = WORDS[l], P = list(data, l), out = [{ key: 'cover', kind: 'cover' }, { key: 'about', kind: 'about' }];
    const toc = [];
    P.forEach(p => {
      const cuts = p.pg.cut || [], main = cuts.find(c => !c.alone), alone = cuts.find(c => c.alone), first = out.length + 1;
      let html, kind = p.pg.kind === 'research' ? 'research' : p.pg.parts && p.pg.parts.length ? 'three' : 'work';
      if (kind === 'work') {
        const L = LAYOUT[p.key] || {}, n = L.left && !((data.site.folio || {}).work || []).includes(p.key) ? L.left : 0, view = viewLine(data, p.view, p.pg.works[0]);
        html = picture(main, p.pg.img, p.img)
          + at(56.7, 56.9, 389.8, ed(p.key, 'title', title(p.title, l)) + ed(p.key, 'info', lines(p.info)) + (n ? '<p>&nbsp;</p>' + ed(p.key, 'text', lines(p.text.slice(0, n))) : '') + (L.viewRight ? '' : '<p>&nbsp;</p>' + ed(p.key, 'view', view)))
          + at(461.1, 56.8, 392, ed(p.key, 'text', lines(p.text.slice(n), 'gp')) + (L.viewRight ? ed(p.key, 'view', view, 'vr') : ''));
      } else if (kind === 'three') {
        html = at(56.7, 56.9, 793.7, ed(p.key, 'title', title(p.title, l)) + ed(p.key, 'info', lines(p.info)))
          + p.parts.slice(0, 3).map(({ pt, title: name, info, text }, i) => { const x = 56.7 + i * 270.9;
            return picture(null, pt.cut ? pt.cut[0] : pt.img, null, [x, 138, 252, 141.7])
              + at(63.4 + i * 270.9, 286.4, 252, ed(pt.slug, 'title', `<p class="ti">${rich(name)}</p>`) + ed(pt.slug, 'info', lines(info)) + '<p>&nbsp;</p>' + ed(pt.slug, 'text', lines(text)) + '<p>&nbsp;</p>' + viewLine(data, one(pt.view, l) || wd.view, pt.slug)); }).join('');
      } else {
        const pics = (p.pg.pictures || []), cut = p.pg.cut || [];
        html = (cut.length ? cut.map(c => c.w >= 99 ? picture(c, null, p.img) : picture(null, c, null, [c.x * W / 100, c.y * H / 100, c.w * W / 100, c.h * H / 100])).join('')
          : (pics[0] ? picture(null, { src: pics[0] }, p.img) : '') + (pics[1] ? picture(null, { src: pics[1] }, null, [461.1, 49, 150, 150]) : ''))
          + at(56.7, 56.9, 389.8, ed(p.key, 'title', title(p.title, l)) + '<p>&nbsp;</p>' + ed(p.key, 'text', lines(p.text))) + at(634.6, 63.5, 222, ed(p.key, 'notes', lines(p.notes, 'gp')));
      }
      out.push({ key: p.key, kind, html });
      if (alone) out.push({ key: p.key, kind: 'wide', html: full(alone, null, null) });
      else if (p.pg.wideimg) out.push({ key: p.key, kind: 'wide', html: full(null, p.pg.wideimg, null) });
      toc.push({ n: first + (out.length > first ? '-' + out.length : ''), name: short(p.title) });
    });
    toc.push({ n: String(out.length + 1), name: wd.cv, i: false });
    out.push({ key: 'cv', kind: 'cv' });
    const year = new Date().getFullYear(), F = site.folio || {}, fr = Object.assign(frontBase(f, l), mine(F, 'cover', l), mine(F, 'about', l)), sp = t => t ? String(t).split('\n') : [], cv = cvRows(data, l), [name, intro] = cvIntro(cv.intro);
    out[0].html = at(56.7, 56.9, 389.8, `<p class="ti">${esc(wd.name)}${l === 'kr' ? '<span>  Jean-Julien Pous</span>' : ''}</p><p>${esc(wd.portfolio)} ${year}</p><p>&nbsp;</p>`
      + ed('cover', 'intro', lines(sp(fr.intro))) + '<p>&nbsp;</p>' + toc.map(e => `<p class="toc"><span>${e.n}</span>${e.i === false ? esc(e.name) : `<i>${esc(e.name)}</i>`}</p>`).join('') + `<p>&nbsp;</p><p>${esc(wd.contact)}</p>`);
    const q = sp(fr.quote);
    out[1].html = at(56.7, 56.5, 796.4, ed('about', 'about', lines(sp(fr.about).filter(x => x.trim()), 'gp'), 'cols'), 'ab')
      + at(467.9, 443.7, 385, ed('about', 'quote', lines(q)), 'ab qu');
    out[out.length - 1].html = at(53.2, 44.6, 30, `<p>${esc(wd.cv)}</p>`) + at(92.8, 44.6, 110, `<p>${esc(name)}</p>`) + at(205.6, 44.6, 660, `<p>${esc(intro)}</p>`) + at(92.8, 68.8, 780, cvTable(data, l), 'cvl');
    return out;
  }

  function cv(data, l) {
    const [name, intro] = cvIntro(cvRows(data, l).intro);
    return `<div class="cva"><p class="nm">${esc(name)}</p><p class="in">${esc(intro)}</p>${cvTable(data, l)}</div>`;
  }

  const FONT = "Georgia,Gelasio,'Noto Serif KR','Noto Serif CJK KR',serif";
  const CSS = `.pg{position:relative;width:${W}pt;height:${H}pt;overflow:hidden;background:#fff;color:#000;font:10.5pt/12.7pt ${FONT};word-break:keep-all;font-kerning:normal;text-rendering:geometricPrecision}
.pg p,.cva p{margin:0;white-space:pre-wrap}.pg a{color:#0097a7;text-decoration:underline}.pg .bx{position:absolute;z-index:2}.pg .ti{font-size:18pt;line-height:21.6pt}.pg .ti span{font-size:10.5pt}
.pg .gp+.gp{margin-top:12.7pt}.pg .gp+.gp.by{margin-top:0}.pg .ab{font-size:11pt;line-height:15.1pt}.pg .ab .gp+.gp{margin-top:12pt}.pg .cols{height:350pt;column-count:2;column-gap:14.6pt;column-fill:auto}.pg .vr{text-align:center;margin-top:12.7pt}
.pg .fw,.pg .bleed,.pg .pc{position:absolute}.pg .fw{height:auto}.pg .bleed{left:0;top:0;width:100%;height:100%;object-fit:cover}.pg .pc{overflow:hidden}.pg .toc span{display:inline-block;width:36pt}
.pg .cvl{font-size:9.5pt;line-height:11.4pt}.cvl .cvr{display:grid;grid-template-columns:72pt 40.8pt 175.2pt 1fr}.cvl .cvp+.cvp{margin-top:8pt}.pg .cvl a{color:#0097a7;text-decoration:none}
.cva{color:#000;background:#fff;font:8.5pt/14.55pt ${FONT};word-break:keep-all}.cva .nm{font-size:15pt;line-height:18pt}.cva .in{margin:3pt 0 14.5pt}
.cva .cvr{display:grid;grid-template-columns:94pt 44pt 165pt 1fr;break-inside:avoid}.cva .cvr>span{padding-right:4pt}.cva .cvp+.cvp{margin-top:16.7pt}.cva a{color:#000;text-decoration:underline}`;

  root.Folio = { W, H, CSS, pages, cv, list, base, partBase, frontBase };
})(typeof window !== 'undefined' ? window : globalThis);
