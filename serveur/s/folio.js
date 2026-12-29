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
  /* the grid: margins of 2 cm, one gutter of 14.4 pt in the middle (the two columns of the decks), each half cut in 7 by 8 near squares that touch */
  const GRID = { m: 56.7, g: 14.4, cols: 14, rows: 8 };
  GRID.cw = (W - 2 * GRID.m - GRID.g) / GRID.cols; GRID.rh = (H - 2 * GRID.m) / GRID.rows;
  /* {c} {r} {j} at the head of a paragraph: centred, ranged right, justified (the last line left) */
  const ALIGN = { c: 'center', r: 'right', j: 'justify' };
  const al = t => { const m = String(t).match(/^\{([crj])\}/); return m ? [` style="text-align:${ALIGN[m[1]]}"`, String(t).slice(3)] : ['', String(t)]; };
  const esc = t => String(t).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  const rich = t => esc(t).replace(/\[([^\]]+)\]\(((?:https?:\/\/|mailto:)[^\s)]+)\)/g, '<a href="$2">$1</a>')
    .replace(/\*\*(.+?)\*\*/g, '<b>$1</b>').replace(/\*([^*]+)\*/g, '<i>$1</i>');
  const one = (x, l) => ((x || {})[l] || (x || {}).en || (x || {}).fr || [])[0] || '';
  const all = (x, l) => (x || {})[l] || (x || {}).en || (x || {}).fr || [];
  const short = t => t.replace(/\*/g, '').replace(/\s*\(\d{4}\).*$/, '');
  /* who said it stands right under the words quoted */
  const lines = (a, cls) => a.map((r, i) => { const [st, t] = al(r); return `<p${cls ? ` class="${cls}${i && /^\*.*\*$/.test(al(a[i - 1])[1]) && t.length < 120 && !/^\*/.test(t) ? ' by' : ''}"` : ''}${st}>${rich(t) || '&nbsp;'}</p>`; }).join('');
  /* a block of the page: where the deck had it, or where it was put in the CMS (set = [x, y, width, height] in pt) */
  let gone = [];   /* the blocks of the page being made that were removed in the CMS */
  const at = (x, y, w, inner, cls, name, set) => { if (name && gone.includes(name)) return ''; if (set) [x, y, w] = set;
    return `<div class="bx ${cls || ''}"${name ? ` data-b="${name}"` : ''} style="left:${x}pt;top:${y}pt;width:${w}pt${set ? `;height:${set[3]}pt` : ''}">${inner}</div>`; };
  /* a piece of text that the CMS lets one rewrite on the page itself: the same drawing, its owner and its name written on it */
  const ed = (owner, name, inner, cls) => `<div class="ed${cls ? ' ' + cls : ''}" data-f="${owner}|${name}">${inner}</div>`;
  /* the name big, the year (and "triptych") small; in Korean the Hangul big, the other title small, as in the decks */
  const title = (r0, l) => { const [st, t] = al(r0); const m = t.match(/^(.*?)((?:, (?:triptych|triptyque|diptych|diptyque))?\s*\(\d{4}\).*)$/); let h = m ? m[1] : t, r = m ? m[2] : '';
    if (l === 'kr') { const k = h.match(/^(.*[\u3000-\u9fff\uac00-\ud7af》〉])(\s+[A-Za-z].*)$/); if (k) { h = k[1]; r = k[2] + r; } }
    return `<p class="ti"${st}>${rich(h)}${r ? `<span>${rich(r)}</span>` : ''}</p>`; };

  const slugOf = (data, name) => { const n = name.replace(/\*/g, '').trim().toLowerCase();
    for (const [s, w] of Object.entries(data.works || {})) for (const k of ['title', 'title-en', 'title-fr', 'title-kr']) if (w[k] && String(w[k]).toLowerCase() === n) return s;
    return null; };
  /* "View the work · Follow-up: *Drift Away*": the first words lead to the page, a named work to its own. Written out as links, so that the CMS
     shows them as they are and they can be changed or taken off like any other words */
  function viewText(data, t0, slug) {
    const t = String(t0); if (!t || /\]\(/.test(t)) return t;
    const m = t.match(/^(.*?)(\s+(?:\*\(|\(|·).*)?$/), rest = (m[2] || '').replace(/(^|[^*])\*([^*(]+)\*(?!\*)/g, (x, a, n) => { const s = slugOf(data, n); return s ? `${a}*[${n}](${PAGES}${s}/)*` : x; });
    return `[${m[1]}](${PAGES}${slug}/)${rest}`;
  }
  const viewLine = t0 => { const [st, t] = al(t0); return `<p${st}>${rich(t)}</p>`; };
  /* two columns (one gutter, the decks) or three (two gutters), each cut into near squares */
  const grid = n => { const w = (W - 2 * GRID.m - (n - 1) * GRID.g) / n, per = n === 3 ? 5 : 7, rows = GRID.rows;
    return { n, w, per, rows, m: GRID.m, g: GRID.g, cw: w / per, rh: (H - 2 * GRID.m) / rows, x: i => GRID.m + i * (w + GRID.g) }; };
  const colsOf = (data, key) => { const pg = (((data.site.portfolio || {}).pages) || []).find(p => ((p.works || [])[0] || 'research') === key);
    return pg && pg.parts && pg.parts.length ? 3 : ((data.site.folio || {}).cols || {})[key] === 3 ? 3 : 2; };
  /* where the blocks were put is kept apart for each number of columns */
  const boxKey = (data, key) => key + (((data.site.folio || {}).cols || {})[key] === 3 ? '--c3' : '');
  const url = src => root.Folio.res ? root.Folio.res(src) : /^https?:/.test(src) ? src : SITE + src;
  /* a picture: the one chosen in the CMS, else the one of the decks, else the work's own. Once cropped in the CMS, set.box is its frame [x, y, width, height],
     set.px / set.py where the picture stands behind the frame (%), set.z how much larger than the frame needs */
  const framed = (src, box, set, key, cls) => { const px = set && set.px != null ? set.px : 50, py = set && set.py != null ? set.py : 50, z = (set && set.z) || 1;
    return `<div class="pc${cls || ''}" data-i="${key}" style="left:${box[0]}pt;top:${box[1]}pt;width:${box[2]}pt;height:${box[3]}pt"><img src="${esc(url(src))}" style="width:100%;height:100%;object-fit:cover;object-position:${px}% ${py}%;transform-origin:${px}% ${py}%;transform:scale(${z})"></div>`; };
  function picture(cut, img, set, box, key) {
    const own = set && set.src ? { src: set.src } : null, c = own ? null : cut, p = own || c || img; if (!p) return '';
    if (set && set.box) return framed(p.src, set.box, set, key, box ? '' : ' fw');
    if (own && !box) { const t = cut ? Math.max(0, cut.y * H / 100) : 198; return framed(p.src, [0, t, W, H - t], set, key, ' fw'); }   /* chosen in the CMS: the same band as the deck's */
    if (box) return framed(p.src, box, set, key, '');
    const x = c ? c.x * W / 100 : 0, w = c ? c.w * W / 100 : W;
    return `<img class="fw" data-i="${key}"${c && c.h ? ` data-ph="${c.h * H / 100}"` : ''} src="${esc(url(p.src))}" style="left:${x}pt;width:${w}pt;bottom:0pt">`;
  }
  const full = (cut, img, set, key) => { const p = set && set.src ? { src: set.src } : cut || img; if (!p) return '';
    return set && (set.box || set.src) ? framed(p.src, set.box || [0, 0, W, H], set, key, '') : `<img class="bleed" data-i="${key}" src="${esc(url(p.src))}">`; };

  /* what a page says before any change made in the CMS: the text of portfolio.txt, else (no text there, or "the text of the work" chosen) the work's own */
  /* the title of a work as the portfolio writes it: in Korean, with the English one after */
  const titleOf = (w, l) => { const t = w['title-' + l] || w['title-en'] || ''; return l === 'kr' && w['title-en'] && w['title-en'] !== t ? t + ' ' + w['title-en'] : t; };
  function base(data, pg, l, own) {
    const w = (data.works || {})[(pg.works || [])[0]] || {}, mine = String(w['text-' + l] || w['text-en'] || '').split('\n').filter(x => x.trim()), deck = all(pg.text, l);
    const year = (String(w['subtitle-' + l] || '').match(/\b(19|20)\d\d\b/) || [])[0];
    return { title: one(pg.title, l) || (pg.kind === 'research' ? w['title-' + l] || w['title-en'] || '' : titleOf(w, l)) + (year ? ` (${year})` : ''), info: all(pg.info, l).join('\n'), text: (own || !deck.length ? mine : deck).join('\n'),
      view: viewText(data, one(pg.view, l) || WORDS[l].view, (pg.works || [])[0]), notes: all(pg.notes, l).join('\n') };
  }
  /* where the words of a zone come from when nothing was written for them here: the work itself, or the biography of the site */
  function from(data, pg, l, own, n) {
    if (!pg) return n === 'about' && bio(data, l).length ? 'bio' : '';
    const w = (data.works || {})[(pg.works || [])[0]]; if (!w) return '';
    if (n === 'title') { const year = (String(w['subtitle-' + l] || '').match(/\b(19|20)\d\d\b/) || [])[0]; return !one(pg.title, l) || one(pg.title, l) === titleOf(w, l) + (year ? ` (${year})` : '') ? 'work' : ''; }
    return n === 'text' && (own || !all(pg.text, l).length) && (w['text-' + l] || w['text-en']) ? 'work' : '';
  }
  const partBase = (pt, l, data) => ({ title: one(pt.title, l), info: all(pt.info, l).join('\n'), text: all(pt.text, l).join('\n'), view: viewText(data, one(pt.view, l) || WORDS[l].view, pt.slug) });
  /* the second page says the biography of the site (Settings), unless rewritten on the page */
  const bio = (data, l) => String((data && data.site && data.site['about-' + l]) || '').split('\n').filter(x => x.trim());
  const frontBase = (f, l, data) => ({ intro: all(f.intro, l).join('\n'), about: (bio(data, l).length ? bio(data, l) : all(f.about, l).concat(all(f.about2, l)).filter(x => x.trim())).join('\n'), quote: all(f.quote, l).join('\n') });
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
      const parts = (pg.parts || []).map(pt => { const q = Object.assign(partBase(pt, l, data), mine(F, pt.slug, l)); return { pt, title: q.title, info: split(q.info), text: split(q.text), view: q.view }; });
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
  /* a row of the CV naming a work is tied to it: in cv.txt its title is "@folder", and "=" stands for the year or the place of the work (content.php puts them back) */
  const cvYear = w => (String((w && (w['subtitle-full-en'] || w['subtitle-en'])) || '').match(/\b(19|20)\d\d\b/) || [''])[0];
  function cvWork(data, l, r) {
    const t = r[1] || '', m = t.match(PLAIN_END), head = m ? t.slice(0, m.index) : t, W = data.works || {};
    const slug = head && Object.keys(W).find(s => (W[s]['title-' + l] || W[s]['title-en']) === head);
    if (!slug) return null;
    return { slug, tail: m ? m[0] : '', year: !!r[0] && r[0] === cvYear(W[slug]), place: !!r[2] && r[2] === W[slug]['place-' + l] };
  }
  const cvPack = (data, l, cv) => ({ intro: cv.intro, parts: cv.parts.map(p => ({ title: p.title, rows: p.rows.map(r => { const k = cvWork(data, l, r);
    return k ? [k.year ? '=' : r[0], '@' + k.slug + k.tail, k.place ? '=' : r[2]] : r; }) })) });
  /* every cell says where it comes from (section, row, column), for the CMS to rewrite it in place */
  /* a row whose year begins with ~ is set aside: kept in cv.txt, printed nowhere; only the CMS asks for it (all) */
  const cvOff = r => /^~/.test((r && r[0]) || '');
  function cvPart(data, p, i, all) {
    const rows = p.rows.length ? p.rows : [['', '', '']], first = rows.findIndex(r => !cvOff(r));
    if (first < 0 && !all) return '';
    return `<div class="cvp${first < 0 ? ' none' : ''}" data-p="${i}">${rows.map((r, j) => { const t = r[1] || ''; if (cvOff(r) && !all) return '';
      /* neither year nor work (the languages): the words take the whole line */
      return `<div class="cvr${cvOff(r) ? ' off' : ''}${!r[0] && !t && r[2] ? ' wide' : ''}" data-r="${j}"><span data-c="t">${j === first ? esc(p.title) : ''}</span><span data-c="0">${esc((r[0] || '').replace(/^~\s*/, ''))}</span><span data-c="1">${/\]\(|\*/.test(t) ? rich(t) : t ? cvTitle(data, t) : ''}</span><span data-c="2">${rich(r.slice(2).join(' '))}</span></div>`; }).join('')}</div>`;
  }
  /* "Jean-Julien Pous. Video artist… jj (at) jjpo.us": the name, then the rest */
  const cvIntro = t => { const i = t.indexOf('. '); return i < 0 ? ['', t] : [t.slice(0, i), t.slice(i + 2).replace(/\s*\(at\)\s*/g, '@')]; };

  function pages(data, l) {
    const boxes = k => ((data.site.folio || {}).box || {})[boxKey(data, k)] || {};
    const site = data.site, f = (site.portfolio || {}).front || {}, wd = WORDS[l], P = list(data, l), out = [{ key: 'cover', kind: 'cover' }, { key: 'about', kind: 'about' }];
    const toc = [];
    P.forEach(p => {
      const cuts = p.pg.cut || [], main = cuts.find(c => !c.alone), alone = cuts.find(c => c.alone), first = out.length + 1;
      let html, kind = p.pg.kind === 'research' ? 'research' : p.pg.parts && p.pg.parts.length ? 'three' : 'work';
      gone = ((data.site.folio || {}).hide || {})[p.key] || [];
      if (kind === 'work') {
        const L = LAYOUT[p.key] || {}, view = viewLine(p.view), G = grid(colsOf(data, p.key)), three = G.n === 3, n = !three && L.left && !((data.site.folio || {}).work || []).includes(p.key) ? L.left : 0, vr = L.viewRight && !three;
        /* three columns: the name and facts in the first, the text running through the two others */
        const B = boxes(p.key);
        html = picture(main, p.pg.img, p.img, null, p.key)
          + at(G.x(0), G.m, G.w, ed(p.key, 'title', title(p.title, l)) + ed(p.key, 'info', lines(p.info)) + (n ? '<p>&nbsp;</p>' + ed(p.key, 'text', lines(p.text.slice(0, n))) : '') + (vr ? '' : '<p>&nbsp;</p>' + ed(p.key, 'view', view)), '', 'left', B.left)
          + at(G.x(1), G.m, three ? 2 * G.w + G.g : G.w, ed(p.key, 'text', lines(p.text.slice(n), 'gp'), three ? 'c2' : '') + (vr ? ed(p.key, 'view', view, 'vr') : ''), '', 'right', B.right);
      } else if (kind === 'three') {
        const G = grid(3), base = G.m + 4 * G.rh, ph = G.w * 9 / 16;
        html = at(G.m, G.m, W - 2 * G.m, ed(p.key, 'title', title(p.title, l)) + ed(p.key, 'info', lines(p.info)), '', 'head', boxes(p.key).head)
          + p.parts.slice(0, 3).map(({ pt, title: name, info, text, view: see }, i) => { const x = G.x(i);
            return picture(null, pt.cut ? pt.cut[0] : pt.img, ((data.site.folio || {}).img || {})[pt.slug], [x, base - G.g - ph, G.w, ph], pt.slug)
              + at(x, base, G.w, ed(pt.slug, 'title', `<p class="ti"${al(name)[0]}>${rich(al(name)[1])}</p>`) + ed(pt.slug, 'info', lines(info)) + '<p>&nbsp;</p>' + ed(pt.slug, 'text', lines(text)) + '<p>&nbsp;</p>' + ed(pt.slug, 'view', viewLine(see)), '', 'part' + (i + 1), boxes(p.key)['part' + (i + 1)]); }).join('');
      } else {
        const G = grid(colsOf(data, p.key)), pics = (p.pg.pictures || []), cut = p.pg.cut || [], B = boxes(p.key), I = (data.site.folio || {}).img || {}, k2 = p.key + '--2';
        html = (cut.length ? cut.map((c, i) => c.w >= 99 ? picture(c, null, p.img, null, p.key) : picture(null, c, I[k2], [c.x * W / 100, c.y * H / 100, c.w * W / 100, c.h * H / 100], k2)).join('')
          : (pics[0] ? picture(null, { src: pics[0] }, p.img, null, p.key) : '') + (pics[1] ? picture(null, { src: pics[1] }, I[k2], [461.1, 49, 150, 150], k2) : ''))
          + at(G.m, G.m, G.n === 3 ? 2 * G.w + G.g : G.w, ed(p.key, 'title', title(p.title, l)) + '<p>&nbsp;</p>' + ed(p.key, 'text', lines(p.text), G.n === 3 ? 'c2' : ''), '', 'left', B.left) + at(G.n === 3 ? G.x(2) : G.x(1) + 3 * G.cw, G.m, G.n === 3 ? G.w : 4 * G.cw, ed(p.key, 'notes', lines(p.notes, 'gp')), '', 'notes', B.notes);
      }
      out.push({ key: p.key, kind, html });
      const wk = p.key + '--wide', ws = ((data.site.folio || {}).img || {})[wk];
      if (alone) out.push({ key: p.key, kind: 'wide', html: full(alone, null, ws, wk) });
      else if (p.pg.wideimg) out.push({ key: p.key, kind: 'wide', html: full(null, p.pg.wideimg, ws, wk) });
      const own = ((((data.site.folio || {}).text || {})[p.key] || {})[l] || {}).title !== undefined;
      toc.push({ n: first + (out.length > first ? '-' + out.length : ''), name: short(p.title), work: !own && from(data, p.pg, l, false, 'title') ? p.key : '' });
    });
    toc.push({ n: String(out.length + 1), name: wd.cv, i: false });
    out.push({ key: 'cv', kind: 'cv' });
    const year = new Date().getFullYear(), F = site.folio || {}, fr = Object.assign(frontBase(f, l, data), mine(F, 'cover', l), mine(F, 'about', l)), sp = t => t ? String(t).split('\n') : [], cv = cvRows(data, l), [name, intro] = cvIntro(cv.intro);
    gone = ((data.site.folio || {}).hide || {}).cover || [];
    out[0].html = at(GRID.m, GRID.m, grid(2).w, `<p class="ti">${esc(wd.name)}${l === 'kr' ? '<span>  Jean-Julien Pous</span>' : ''}</p><p>${esc(wd.portfolio)} ${year}</p><p>&nbsp;</p>`
      + ed('cover', 'intro', lines(sp(fr.intro))) + '<p>&nbsp;</p>' + toc.map(e => `<p class="toc"${e.work ? ` data-w="${e.work}"` : ''}><span>${e.n}</span>${e.i === false ? esc(e.name) : `<i>${esc(e.name)}</i>`}</p>`).join('') + `<p>&nbsp;</p><p>${esc(wd.contact)}</p>`, '', 'left', boxes('cover').left);
    const q = sp(fr.quote);
    /* two linked blocks, one on each column: what does not fit in the left one goes on in the right one (see flow) */
    gone = ((data.site.folio || {}).hide || {}).about || [];
    const A = boxes('about'), G = grid(colsOf(data, 'about')), tall = H - 2 * GRID.m, three = G.n === 3;
    const low = G.m + 6 * G.rh;   /* the line the quote stands on */
    const spots = (three ? [tall, tall, low - G.m] : [tall, low - G.m]).map((h, i) => [i ? 'body' + (i + 1) : 'body', [G.x(i), G.m, G.w, h]]);
    const thread = (box, inner, next) => `<div class="ed flow"${next ? ' data-next' : ''} data-f="about|about" style="height:${box[3]}pt">${inner}</div>`;
    out[1].html = spots.map(([name, d], i) => at(d[0], d[1], d[2], thread(A[name] || d, i ? '' : lines(sp(fr.about).filter(x => x.trim()), 'gp'), i), 'ab', name, A[name] || d)).join('')
      + at(G.x(G.n - 1), low, G.w, ed('about', 'quote', lines(q)), 'ab qu', 'quote', A.quote);
    /* the CV page: two blocks on the margins of the grid, moved in the CMS like the others (their height stays that of the words) */
    const K = boxes('cv'), HB = K.head || [GRID.m, GRID.m, W - 2 * GRID.m], C = K.body || [GRID.m, 84, W - 2 * GRID.m];
    gone = [];
    out[out.length - 1].html = at(HB[0], HB[1], HB[2], `<div class="cvh"><p>${esc(wd.cv)}</p><p data-c="name">${esc(name)}</p><p data-c="intro">${esc(intro)}</p></div>`, '', 'head')
      + at(C[0], C[1], C[2], cv.parts.map((p, i) => cvPart(data, p, i)).join(''), 'cvl', 'body');
    /* the text blocks added in the CMS, each on its own view of a page */
    const seen = {};
    out.forEach(p => { seen[p.key] = (seen[p.key] || 0) + 1; p.vk = seen[p.key] > 1 ? p.key + '--' + seen[p.key] : p.key; gone = [];
      (((data.site.folio || {}).blocks || {})[p.vk] || []).forEach(b => { p.html += at(b.box[0], b.box[1], b.box[2], ed(p.vk, '@' + b.id, lines(sp((b.text || {})[l]))), 'own', b.id, b.box); }); });
    return out;
  }

  /* linked blocks, once on the screen: the lines that pass under the bottom of the first go to the second, cut between two words */
  function flow(root) {
    fit(root);
    sheets(root);
    root.querySelectorAll('.pg').forEach(pg => { const cols = [...pg.querySelectorAll('.flow')], a = cols[0]; if (cols.length < 2 || !a.clientHeight) return;
      cols.slice(1).forEach(c => [...c.children].forEach(p => { const head = a.lastElementChild; if (p.classList.contains('cont') && head) { head.append(' '); while (p.firstChild) head.append(p.firstChild); head.style.textAlignLast = ''; p.remove(); } else a.append(p); }));
      a.normalize();
      cols.slice(1).forEach((b, i) => spill(cols[i], b));
    });
  }
  function spill(a, b) {
      const limit = a.clientHeight + .5, over = [...a.children].find(p => p.offsetTop + p.offsetHeight > limit); if (!over) return;
    const top = a.getBoundingClientRect().top, k = a.getBoundingClientRect().height / a.offsetHeight, spots = [], walk = document.createTreeWalker(over, 4);
    for (let n; (n = walk.nextNode());) for (const m of n.data.matchAll(/\s+/g)) spots.push([n, m.index, m[0].length]);
    /* the last space such that what comes before it still fits */
    const r = document.createRange(); let lo = 0, hi = spots.length - 1, cut = null;
    while (lo <= hi) { const mid = lo + hi >> 1; r.setStart(over, 0); r.setEnd(spots[mid][0], spots[mid][1]); const q = r.getClientRects(), last = q[q.length - 1];
      if (!last || (last.bottom - top) / k <= limit) { cut = spots[mid]; lo = mid + 1; } else hi = mid - 1; }
    let next = over;
    if (cut) { r.setStart(cut[0], cut[1] + cut[2]); r.setEnd(over, over.childNodes.length); next = over.cloneNode(false); next.classList.add('cont'); next.append(r.extractContents());
      cut[0].data = cut[0].data.slice(0, cut[1]); if (over.style.textAlign === 'justify') over.style.textAlignLast = 'justify'; over.after(next); }
    while (next) { const after = next.nextElementSibling; b.append(next); next = after; }
  }

  function cv(data, l, all) {
    const [name, intro] = cvIntro(cvRows(data, l).intro);
    return `<div class="cva"><div class="sheet"><div class="bd"><div class="hd"><p class="nm" data-c="name">${esc(name)}</p><p class="in" data-c="intro">${esc(intro)}</p></div>${cvRows(data, l).parts.map((p, i) => cvPart(data, p, i, all)).join('')}</div></div></div>`;
  }
  /* the CV page of the portfolio is lower than an A4 sheet: when it gets long it is set a little tighter, never under 8pt */
  function fit(root) {
    root.querySelectorAll('.pg .cvl').forEach(c => {
      const pg = c.closest('.pg'), set = s => { c.style.fontSize = s ? s + 'pt' : ''; c.style.lineHeight = s ? s * 1.3 + 'pt' : '';
        c.querySelectorAll('.cvp').forEach(p => { p.style.paddingBottom = s ? Math.max(4, 11 - (10 - s) * 4) + 'pt' : ''; }); };
      set(0);
      for (let s = 9.75; s >= 8 && pg.clientHeight && c.offsetTop + c.offsetHeight > pg.clientHeight - 76; s -= .25) set(s);
    });
  }
  /* A4 sheets: a section that would pass the foot of one goes to the next, whole */
  function sheets(root) {
    const a = root.querySelector('.cva'); if (!a) return;
    const all = [...a.querySelectorAll('.bd > *')], first = a.querySelector('.sheet'), bd = first.firstElementChild;
    all.forEach(x => bd.append(x)); [...a.querySelectorAll('.sheet')].slice(1).forEach(x => x.remove());
    let cur = bd;
    all.forEach(x => { if (x.parentNode !== cur) cur.append(x); if (x.offsetTop + x.offsetHeight > cur.clientHeight + .5 && x.previousElementSibling) {
      const sh = first.cloneNode(false), next = bd.cloneNode(false); sh.append(next); a.append(sh); next.append(x); cur = next; } });
  }

  const FONT = "Georgia,Gelasio,'Noto Serif KR','Noto Serif CJK KR',serif";
  const CSS = `.pg{position:relative;width:${W}pt;height:${H}pt;overflow:hidden;background:#fff;color:#000;font:10.5pt/12.7pt ${FONT};word-break:keep-all;font-kerning:normal;text-rendering:geometricPrecision}
.pg p,.cva p{margin:0;white-space:pre-wrap}.pg a{color:#00f;text-decoration:underline}.pg .bx{position:absolute;z-index:2}.pg .ti{font-size:18pt;line-height:21.6pt}.pg .ti span{font-size:10.5pt}
.pg .gp+.gp{margin-top:12.7pt}.pg .gp+.gp.by{margin-top:0}.pg .ab{font-size:11pt;line-height:15.1pt}.pg .ab .gp+.gp{margin-top:12pt}.pg .flow{position:relative}.pg .flow>.cont{margin-top:0}.pg p[style*=justify]{white-space:normal}.pg .vr{margin-top:12.7pt}.pg .c2{column-count:2;column-gap:14.4pt}
.pg .fw,.pg .bleed,.pg .pc{position:absolute}.pg img.fw{height:auto}.pg .bleed{left:0;top:0;width:100%;height:100%;object-fit:cover}.pg .pc{overflow:hidden}.pg .toc span{display:inline-block;width:36pt}
/* the CV on its landscape page: the sections run in two columns, their name beside them with room left under it, so that the width is used and the lines can breathe */
.pg .cvl{font-size:10pt;line-height:13.5pt;column-count:2;column-gap:36pt}.cvl .cvp{break-inside:avoid;padding-bottom:11pt}.cvl .cvr{display:grid;grid-template-columns:58pt 40pt 146pt 1fr;column-gap:4pt}.cvl .cvr+.cvr{margin-top:1pt}.cvl .cvr>[data-c=t]{height:1.35em}.cvl .cvr.wide>[data-c="2"]{grid-column:2/-1}.cvl .cvr.wide>[data-c="0"],.cvl .cvr.wide>[data-c="1"]{display:none}.pg .cvh{display:grid;grid-template-columns:58pt 112pt 1fr;column-gap:4pt}.pg .cvl a{color:#00f;text-decoration:none}
.cva{color:#000;font:8.7pt/11.8pt ${FONT};word-break:keep-all}.cva .sheet{width:595.28pt;height:841pt;box-sizing:border-box;padding:42pt 40pt;overflow:hidden;background:#fff;break-after:page}.cva .sheet:last-child{break-after:auto}.cva .bd{position:relative;height:100%}.cva .nm{font-size:15pt;line-height:18pt}.cva .in{margin:4pt 0 0}
.cva .cvr{display:grid;grid-template-columns:82pt 35pt 153pt 1fr;column-gap:4pt}.cva .cvr>[data-c=t]{height:11.8pt}.cva .cvr+.cvr{margin-top:2.6pt}.cva .cvr.wide>[data-c="2"]{grid-column:2/-1}.cva .cvr.wide>[data-c="0"],.cva .cvr.wide>[data-c="1"]{display:none}.cva .cvp{padding-top:15pt}.cva a{color:#00f;text-decoration:none}`;

  root.Folio = { W, H, GRID, CSS, pages, cv, list, base, partBase, frontBase, from, flow, cvPart, grid, colsOf, boxKey, viewLine, cvWork, cvPack, fit };
})(typeof window !== 'undefined' ? window : globalThis);
