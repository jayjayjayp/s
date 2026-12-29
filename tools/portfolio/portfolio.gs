/* jjpo.us : the portfolio and the CV, in French, English and Korean, made from the texts of the site.

   Every ten minutes this script reads the site (content.php?portfolio=1). When the portfolio (content/_site/portfolio.txt),
   the CV (content/_site/cv.txt) or a picture changed, it remakes:
     - three Google Slides decks, on the model of Portfolio 2026 KR, the CV landscape on the last page;
     - three CVs in portrait (Google Docs, A4);
   exports them in PDF and puts the PDFs on the site (cms.php), where the About page links them.
   The decks and the CVs are in the Drive folder "jjpo.us portfolio". They are remade at each change:
   change the texts in the CMS, not in the decks.

   Install once: see LISEZMOI.md. */

const SITE = 'https://jjpo.us/s/';
const PAGES = 'https://jjpo.us/';                // the pages of the works, for the links of the PDFs
const KEY = '';                                   // the same word as 'portfolio_key' in config.php, on the server
const MODEL = '1k0FgBDOy3UaXoH2H2MQQLOcEKdmE7MiDfIO_cFhpR_4';   // Portfolio 2026 KR: its size and its theme
const FOLDER = 'jjpo.us portfolio';
const VERSION = 2;                                // a new number remakes everything, after a change in this script
const LANGS = ['fr', 'en', 'kr'];

/* the page, in points, as Portfolio 2026 KR */
const W = 907.09, H = 566.93, M = 56.7, COL = 389.8, COL2 = 461.1;
const SIZE = 10.5, BIG = 18, MID = 15, SMALL = 9;
const LATIN = 'Georgia', HANGUL = 'Noto Serif KR';
/* Hangul and Chinese characters, which take Noto Serif KR */
const range = (a, b) => String.fromCharCode(a) + '-' + String.fromCharCode(b);
const CJK = '[' + range(0x1100, 0x11FF) + range(0x3000, 0x303F) + range(0x3130, 0x318F) + range(0x4E00, 0x9FFF) + range(0xAC00, 0xD7AF) + range(0xFF00, 0xFFEF) + ']+';

const WORDS = {
  fr: { name: 'Jean-Julien Pous', portfolio: 'Portfolio', view: "Voir l'oeuvre", cv: 'CV', contact: 'jjpo.us  ·  jj\u0040jjpo.us' },
  en: { name: 'Jean-Julien Pous', portfolio: 'Portfolio', view: 'View the work', cv: 'CV', contact: '(jj\u0040) jjpo.us' },
  kr: { name: '장줄리앙 푸스', portfolio: '포트폴리오', view: '작품 보기', cv: '약력', contact: '(jj\u0040) jjpo.us' },
};

/* ---------- what runs ---------- */

/* once, by hand: the trigger every ten minutes, and a first update */
function install() {
  ScriptApp.getProjectTriggers().filter(t => t.getHandlerFunction() === 'check').forEach(t => ScriptApp.deleteTrigger(t));
  ScriptApp.newTrigger('check').timeBased().everyMinutes(10).create();
  updateNow();
}

/* by hand: remake everything now */
function updateNow() {
  PropertiesService.getScriptProperties().deleteProperty('digest');
  check();
}

/* every ten minutes: remake what is needed. A run lasts at most six minutes, so the work is cut in six jobs
   (portfolio and CV in three languages); what is left waits for the next run. */
function check() {
  const lock = LockService.getScriptLock(); if (!lock.tryLock(1000)) return;
  const P = PropertiesService.getScriptProperties(), t0 = Date.now();
  try {
    const site = JSON.parse(UrlFetchApp.fetch(SITE + 'content.php?portfolio=1').getContentText()).site;
    const digest = Utilities.base64Encode(Utilities.computeDigest(Utilities.DigestAlgorithm.MD5,
      JSON.stringify([VERSION, site.portfolio, site['cv-fr'], site['cv-en'], site['cv-kr']])));
    let todo = JSON.parse(P.getProperty('todo') || '[]');
    if (P.getProperty('digest') !== digest) { todo = LANGS.flatMap(l => ['portfolio-' + l, 'cv-' + l]); P.setProperty('digest', digest); }
    while (todo.length && Date.now() - t0 < 3.5 * 60000) {
      const job = todo[0], [kind, l] = job.split('-');
      const id = kind === 'portfolio' ? makeDeck(site, l) : makeCV(site, l);
      send(id, job);
      todo.shift(); P.setProperty('todo', JSON.stringify(todo));
    }
  } finally { lock.releaseLock(); }
}

/* ---------- files ---------- */

function folder() {
  const it = DriveApp.getFoldersByName(FOLDER);
  return it.hasNext() ? it.next() : DriveApp.createFolder(FOLDER);
}
/* the file kept for a job, made again if it was deleted */
function fileFor(job, make) {
  const P = PropertiesService.getScriptProperties(), id = P.getProperty('file-' + job);
  if (id) { try { const f = DriveApp.getFileById(id); if (!f.isTrashed()) return id; } catch (e) {} }
  const nid = make(); P.setProperty('file-' + job, nid); return nid;
}
/* the PDF goes to the site in pieces of 2 MB */
function send(id, job) {
  const bytes = DriveApp.getFileById(id).getAs(MimeType.PDF).getBytes(), piece = 2 * 1024 * 1024, n = Math.max(1, Math.ceil(bytes.length / piece));
  for (let i = 0; i < n; i++) {
    const r = UrlFetchApp.fetch(SITE + 'cms.php?pdf=' + job + '&part=' + i + '&of=' + n, {
      method: 'post', contentType: 'application/octet-stream', payload: bytes.slice(i * piece, (i + 1) * piece),
      headers: { 'X-Key': KEY }, muteHttpExceptions: true });
    if (r.getResponseCode() !== 200 || r.getContentText() !== 'ok') throw new Error('Le site a refusé le PDF ' + job + ' : ' + r.getResponseCode() + ' ' + r.getContentText());
  }
}

/* ---------- reading the texts ---------- */

const one = (x, l) => ((x || {})[l] || (x || {}).en || (x || {}).fr || [])[0] || '';
const all = (x, l) => (x || {})[l] || (x || {}).en || (x || {}).fr || [];
const short = t => t.replace(/\s*\(\d{4}\).*$/, '');          /* "Breath (2026), diptych" -> "Breath" */
/* the height a text takes in a box, guessed: a Latin letter is about half its size wide, a Hangul one its size */
function guess(paras, width) {
  let h = 0;
  paras.forEach(p => {
    const size = p.size || SIZE, t = p.t || ' ';
    const cjk = (t.match(new RegExp(CJK, 'g')) || []).join('').length, w = (t.length - cjk) * size * .5 + cjk * size;
    h += Math.max(1, Math.ceil(w / (width - 14))) * size * 1.3 + (p.after || 0);
  });
  return h + 8;
}

/* ---------- the deck ---------- */

/* the pages, in order, before anything is drawn: the table of contents needs their numbers */
function plan(site, l) {
  const pf = site.portfolio || { front: {}, pages: [] }, pages = [{ kind: 'cover' }, { kind: 'about' }];
  pf.pages.forEach(pg => {
    if (pg.kind === 'research') { pages.push({ kind: 'research', pg }); return; }
    if (pg.parts && pg.parts.length) { pages.push({ kind: 'three', pg }); return; }
    const left = leftText(pg, l), right = rightText(pg, l);
    const top = Math.max(M + guess(left, COL), 63.9 + guess(right, COL)) + 18;
    const main = (pg.cut || []).find(c => !c.alone), alone = (pg.cut || []).find(c => c.alone);
    const room = !!main || (pg.img && H - top > 140);            /* no room for the picture: it goes on a page of its own */
    pages.push({ kind: 'work', pg, top, room });
    if (!main && pg.img && !room) pages.push({ kind: 'wide', img: pg.img, of: pg });
    if (alone || pg.wideimg) pages.push({ kind: 'wide', img: alone || pg.wideimg, of: pg });
  });
  pages.push({ kind: 'cv' });
  pages.forEach((p, i) => p.n = i + 1);
  return pages;
}
function leftText(pg, l) {
  const view = one(pg.view, l) || WORDS[l].view;
  return [{ t: one(pg.title, l), title: true, size: BIG }].concat(all(pg.info, l).map(t => ({ t })), [{ t: '' }, { t: view, link: PAGES + pg.works[0] + '/', linkLen: linkLen(view) }]);
}
function rightText(pg, l) { return all(pg.text, l).map(t => ({ t, after: 6 })); }
const linkLen = v => v.replace(/\*/g, '').split(/\s+\(|\s+·/)[0].length;          /* the link is on "View the work", not on what follows */

function makeDeck(site, l) {
  const id = fileFor('portfolio-' + l, () => DriveApp.getFileById(MODEL).makeCopy('Portfolio ' + l.toUpperCase() + ' (jjpo.us)', folder()).getId());
  const pres = SlidesApp.openById(id), old = pres.getSlides(), pages = plan(site, l);
  pages.forEach(p => {
    let s; try { s = pres.appendSlide(SlidesApp.PredefinedLayout.BLANK); } catch (e) { s = pres.appendSlide(); }
    s.getPageElements().forEach(e => e.remove());
    ({ cover, about, work, wide, three, research, cv })[p.kind](s, p, site, l, pages);
  });
  old.forEach(s => s.remove());
  pres.saveAndClose();
  return id;
}

/* a picture of JJ's decks at its place on the page (%); a full width one stands on the bottom of the page, as there */
function placed(s, c) {
  if (c.w < 99) return picture(s, c, c.x * W / 100, c.y * H / 100, c.w * W / 100, c.h * H / 100);
  const pic = picture(s, c, c.x * W / 100, 0, c.w * W / 100);
  if (pic) pic.setTop(H - pic.getHeight());
  return pic;
}

/* a text box: paragraphs {t, size, title, link, linkLen, after}; Georgia, and Noto Serif KR for Hangul */
function box(s, x, y, w, h, paras, l) {
  const marks = [];                                               /* *italic* and **bold**, as written in the texts */
  let at = 0;
  paras = paras.map(p => { let out = '', open = {};
    String(p.t).split(/(\*\*|\*)/).forEach(t => { if (t === '*' || t === '**') { if (open[t] === undefined) open[t] = at + out.length; else { marks.push([t, open[t], at + out.length]); delete open[t]; } } else out += t; });
    at += out.length + 1; return Object.assign({}, p, { t: out }); });
  const sh = s.insertTextBox(paras.map(p => p.t).join('\n') || ' ', x, y, w, h), tr = sh.getText();
  const base = paras.length && paras.every(p => p.size === paras[0].size) && paras[0].size || SIZE;   /* empty lines take it too */
  tr.getTextStyle().setFontFamily(LATIN).setFontSize(base).setForegroundColor('#000000');
  tr.getParagraphStyle().setSpaceAbove(0).setSpaceBelow(0);
  let i = 0;
  paras.forEach(p => {
    const n = p.t.length;
    if (n) {
      const r = tr.getRange(i, i + n);
      if (p.size) r.getTextStyle().setFontSize(p.size);
      if (p.after) r.getParagraphStyle().setSpaceBelow(p.after);
      if (p.title) {                                             /* the title is big, what follows "(2020)" is not */
        const head = p.t.search(/\s*\(\d{4}\)/), end = head < 0 ? n : head;
        tr.getRange(i, i + n).getTextStyle().setFontSize(SIZE);
        let big = end;
        if (l === 'kr') { const m = p.t.match(new RegExp('^(' + CJK + '|\\s)+')); if (m) big = Math.min(end, m[0].trimEnd().length); }
        if (big > 0) tr.getRange(i, i + big).getTextStyle().setFontSize(p.size || BIG);
      }
      if (p.link) tr.getRange(i, i + (p.linkLen || n)).getTextStyle().setLinkUrl(p.link);
    }
    i += n + 1;
  });
  marks.forEach(m => { if (m[2] > m[1]) { const st = tr.getRange(m[1], m[2]).getTextStyle(); if (m[0] === '*') st.setItalic(true); else st.setBold(true); } });
  tr.find(CJK).forEach(r => r.getTextStyle().setFontFamily(HANGUL));
  return sh;
}
/* a picture of the site, width w at x, y; null if the site does not give it */
function picture(s, img, x, y, w, h) {
  if (!img) return null;
  const src = img.src || img;
  let p; try { p = s.insertImage(/^https?:/.test(src) ? src : SITE + src); } catch (e) { return null; }
  const r = p.getWidth() / p.getHeight();
  if (h) { if (w / h > r) { const nw = h * r; x += (w - nw) / 2; w = nw; } else { const nh = w / r; y += (h - nh) / 2; h = nh; } }
  else h = w / r;
  p.setLeft(x).setTop(y).setWidth(w).setHeight(h);
  return p;
}

function cover(s, p, site, l, pages) {
  const f = (site.portfolio || {}).front || {}, wd = WORDS[l];
  const toc = pages.filter(q => q.n > 2).reduce((a, q) => {
    const name = q.kind === 'cv' ? wd.cv : q.kind === 'research' ? short(one(q.pg.title, l)) : q.kind === 'wide' ? null : short(one(q.pg.title, l));
    if (name === null) { a[a.length - 1].last = q.n; return a; }
    a.push({ n: q.n, name: q.kind === 'cv' ? name : '*' + name + '*' }); return a; }, []);
  const paras = [{ t: l === 'kr' ? wd.name + '  Jean-Julien Pous' : wd.name, size: SIZE }, { t: wd.portfolio + ' ' + new Date().getFullYear() }, { t: '' }]
    .concat(all(f.intro, l).map(t => ({ t })), [{ t: '' }], toc.map(e => ({ t: e.n + (e.last ? '-' + e.last : '') + '\t' + e.name })), [{ t: '' }, { t: wd.contact }]);
  box(s, M, M, COL, 454, paras, l).getText().getRange(0, wd.name.length).getTextStyle().setFontSize(BIG);
}

function about(s, p, site, l) {
  const f = (site.portfolio || {}).front || {};
  box(s, M, M, COL, 454, all(f.about, l).map(t => ({ t, after: 6 })), l);
  box(s, COL2, M, COL, 370, all(f.about2, l).map(t => ({ t, after: 6 })), l);
  const q = (f.quote || {})[l];                                   /* a quote only in the languages where there is one */
  if (q && q.length) box(s, COL2, 437, COL, 80, q.map(t => ({ t })), l);
}

function work(s, p, site, l) {
  box(s, M, M, COL, 170, leftText(p.pg, l), l);
  box(s, COL2, 63.9, COL, 170, rightText(p.pg, l), l);
  const main = (p.pg.cut || []).find(c => !c.alone);
  if (main) placed(s, main);
  else if (p.room) {                                              /* the whole width, down to the bottom of the page or beyond */
    const pic = picture(s, p.pg.img, 0, p.top, W);
    if (pic && p.top + pic.getHeight() < H) pic.setTop(H - pic.getHeight());
  }
}

function wide(s, p) {                                             /* the picture alone, the page full */
  const pic = picture(s, p.img, 0, 0, W); if (!pic) return;
  const r = pic.getWidth() / pic.getHeight();
  if (r > W / H) pic.setHeight(H).setWidth(H * r).setLeft((W - H * r) / 2).setTop(0);
  else pic.setTop((H - pic.getHeight()) / 2);
}

function three(s, p, site, l) {                                   /* three works on one page: the triptych */
  const pg = p.pg;
  box(s, M, M, 793.7, 70.9, [{ t: one(pg.title, l), title: true, size: BIG }].concat(all(pg.info, l).map(t => ({ t }))), l);
  pg.parts.slice(0, 3).forEach((pt, i) => {
    const x = M + i * 270.85;
    if (pt.cut) placed(s, pt.cut[0]); else picture(s, pt.img, x, 138, 252, 141.7);
    const view = one(pt.view, l) || WORDS[l].view;
    box(s, x - 7.2, 291.5, 266.4, 207.9, [{ t: one(pt.title, l), size: MID }].concat(all(pt.info, l).map(t => ({ t, after: 6 })),
      all(pt.text, l).map(t => ({ t, after: 6 })), [{ t: view, link: PAGES + pt.slug + '/', linkLen: linkLen(view) }]), l);
  });
}

function research(s, p, site, l) {
  const pg = p.pg, pics = pg.pictures || [];
  box(s, M, M, COL, 150, [{ t: one(pg.title, l), after: 6 }].concat(all(pg.text, l).map(t => ({ t, after: 6 }))), l);
  box(s, 628, M, 222, 200, all(pg.notes, l).map(t => ({ t, after: 6 })), l);
  if (pg.cut) pg.cut.forEach(c => placed(s, c));
  else { if (pics[1]) picture(s, pics[1], COL2, 49, 150, 150); if (pics[0]) picture(s, pics[0], 0, 212, W); }
}

/* the CV, landscape, on the last page: four columns of lines (part, year, work, place) */
function cvRows(site, l) {
  const cv = site['cv-' + l] || site['cv-en'] || { intro: '', parts: [] }, rows = [];
  cv.parts.forEach((pt, i) => {
    if (i) rows.push(['', '', '', '']);
    pt.rows.forEach((r, j) => rows.push([j ? '' : pt.title, r[0] || '', r[1] || '', r.slice(2).join(' ') || '']));
  });
  return { intro: cv.intro.replace(' (at) ', '\u0040'), rows };   // the address is never in clear on GitHub
}
function cv(s, p, site, l) {
  const { intro, rows } = cvRows(site, l), top = 44.6, size = Math.min(SMALL, (H - top - 40) / ((rows.length + 2) * 1.25));
  box(s, 53.2, top, 40, 24, [{ t: WORDS[l].cv, size: SIZE }], l);
  box(s, 92.8, top, 775, 20, [{ t: intro, size }], l);
  const cols = [[92.8, 78], [170.8, 52], [222.8, 236], [458.8, 410]];
  cols.forEach(([x, w], c) => box(s, x, top + size * 2.6, w, H - top - 40, rows.map(r => ({ t: r[c], size })), l));
}

/* ---------- the CV in portrait (Google Docs, A4) ---------- */

function makeCV(site, l) {
  const id = fileFor('cv-' + l, () => { const d = DocumentApp.create('CV ' + l.toUpperCase() + ' (jjpo.us)'), f = DriveApp.getFileById(d.getId()); f.moveTo(folder()); return d.getId(); });
  const doc = DocumentApp.openById(id), body = doc.getBody(), { intro, rows } = cvRows(site, l), wd = WORDS[l];
  body.clear();
  body.setPageWidth(595.28).setPageHeight(841.89).setMarginTop(M).setMarginBottom(M).setMarginLeft(M).setMarginRight(M);
  const name = body.getParagraphs()[0];
  name.setText(l === 'kr' ? wd.name + '  Jean-Julien Pous' : wd.name);
  name.editAsText().setFontFamily(LATIN).setFontSize(SIZE).setFontSize(0, wd.name.length - 1, BIG);
  const p2 = body.appendParagraph(intro); p2.editAsText().setFontFamily(LATIN).setFontSize(SMALL); p2.setSpacingBefore(4).setSpacingAfter(14);
  const t = body.appendTable(rows.map(r => r.map(c => c || '')));
  t.setBorderWidth(0);
  [72, 46, 160, 203].forEach((w, c) => t.setColumnWidth(c, w));
  for (let i = 0; i < t.getNumRows(); i++) {
    const row = t.getRow(i);
    for (let c = 0; c < row.getNumCells(); c++) {
      const cell = row.getCell(c);
      cell.setPaddingTop(1).setPaddingBottom(1).setPaddingLeft(0).setPaddingRight(6);
      cell.editAsText().setFontFamily(LATIN).setFontSize(SMALL);
    }
  }
  let r = body.findText(CJK);
  while (r) { r.getElement().asText().setFontFamily(r.getStartOffset(), r.getEndOffsetInclusive(), HANGUL); r = body.findText(CJK, r); }
  doc.saveAndClose();
  return id;
}
