"""The three CVs on one A4 portrait page each, in the manner of the last page of the portfolio: name and one line about him,
then each part with its label in the left column, the year, the work, the place. The works that have a page on the site are links.
docx, to be uploaded as Google Docs (for Georgia and Noto Serif KR) and exported to PDF."""
import re, os
from docx import Document
from docx.shared import Pt, RGBColor
from docx.oxml.ns import qn
from docx.oxml import OxmlElement
from docx.opc.constants import RELATIONSHIP_TYPE as RT

SRC = '/home/claude/s/content/_site/cv.txt'
OUT = os.environ.get('CV_OUT', '/home/claude/work/cvout/')
SITE = 'https://jjpo.us/s/#/'
LATIN, HANGUL = os.environ.get('CV_LATIN', 'Georgia'), os.environ.get('CV_HANGUL', 'Noto Serif KR')
NAME, BODY = 15, 8.5
M = 48
SPACE = {'fr': 1.22, 'en': 1.3, 'kr': 1.22}   # the page filled, never a second one
_C = '\u1100-\u11FF\u3000-\u303F\u3130-\u318F\u4E00-\u9FFF\uAC00-\uD7AF\uFF00-\uFFEF'
CJK = re.compile('[' + _C + ']+(?:[\\s.,·:;!?\'"‘’“”()\\-]+[' + _C + ']+)*')
NAMES = {'fr': 'Jean-Julien Pous', 'en': 'Jean-Julien Pous', 'kr': '장줄리앙 푸스'}
# the works with a page on the site, by their title in the CV
LINK = {
 'Cycle': 'a-room-of-quiet-contemplation', '순환': 'a-room-of-quiet-contemplation',
 'Breath': 'breath', '숨': 'breath', '2030-1500': '2030-1500',
 'Vessels of Light': 'vessels-of-light', '그릇에 빛난다': 'vessels-of-light',
 'Afterimage': 'afterimage', '잔상': 'afterimage',
 'Beneath Breath, Toward Light': 'beneath-breath-toward-light', '숨 아래, 빛 위로': 'beneath-breath-toward-light',
 'Rétablir': 'retablir-la-communication-par-la-confiance', 'Restoring': 'retablir-la-communication-par-la-confiance', '다시 믿음으로': 'retablir-la-communication-par-la-confiance',
 'Voyage': 'voyage-et-rencontre-de-la-delegation-diplomatique', 'Journey': 'voyage-et-rencontre-de-la-delegation-diplomatique', '여정과 만남': 'voyage-et-rencontre-de-la-delegation-diplomatique',
 'Une nuit': 'une-nuit-a-akamagaseki', 'A Night': 'une-nuit-a-akamagaseki', '하룻밤': 'une-nuit-a-akamagaseki',
 'Mouvement': 'mouvement', "A Collector's Mind": 'a-collectors-mind', '수집가의 마음': 'a-collectors-mind',
 'Jardin Stérile': 'barren-garden', 'Barren Garden': 'barren-garden', '불모의 정원': 'barren-garden',
 'Winter Time': 'winter-time', '세한의 시간': 'winter-time',
 'Résonances': 'resonances', '울림': 'resonances', 'Seeking You': 'seeking-you', '找你': 'seeking-you'}
PLAIN = re.compile(r'immersive|expérience|experience|réalité|augmented|몰입형|증강')

def cv():
    lang = None; out = {}
    for l in open(SRC, encoding='utf-8').read().splitlines():
        l = l.strip()
        if not l: continue
        if re.match(r'^(FR|EN|KR)$', l): lang = l.lower(); out[lang] = {'intro': '', 'parts': []}; continue
        if not lang: continue
        c = out[lang]
        if not c['intro']: c['intro'] = l.replace(' (at) ', chr(64)); continue   # never in clear on GitHub
        if '|' not in l: c['parts'].append({'title': l, 'rows': []}); continue
        c['parts'][-1]['rows'].append([x.strip() for x in l.split('|')])
    return out

def run(par, text, size, italic=False, link=None):
    """text in runs, Georgia for latin, Noto Serif KR for hangul; with link, inside a hyperlink"""
    host = par._p
    if link:
        rid = par.part.relate_to(link, RT.HYPERLINK, is_external=True)
        h = OxmlElement('w:hyperlink'); h.set(qn('r:id'), rid); par._p.append(h); host = h
    pos = 0
    for m in list(CJK.finditer(text)) + [None]:
        a, b = (m.start(), m.end()) if m else (len(text), len(text))
        for seg, fnt in ((text[pos:a], LATIN), (text[a:b], HANGUL)):
            if not seg: continue
            r = OxmlElement('w:r'); rp = OxmlElement('w:rPr')
            f = OxmlElement('w:rFonts')
            for k in ('w:ascii', 'w:hAnsi', 'w:eastAsia', 'w:cs'): f.set(qn(k), fnt)
            rp.append(f)
            if italic and fnt == LATIN: rp.append(OxmlElement('w:i'))
            if link:
                u = OxmlElement('w:u'); u.set(qn('w:val'), 'single'); u.set(qn('w:color'), 'A0A0A0'); rp.append(u)
            sz = OxmlElement('w:sz'); sz.set(qn('w:val'), str(int(size * 2))); rp.append(sz)
            c = OxmlElement('w:color'); c.set(qn('w:val'), '000000'); rp.append(c)
            r.append(rp); t = OxmlElement('w:t'); t.set(qn('xml:space'), 'preserve'); t.text = seg; r.append(t); host.append(r)
        pos = b

KEYS = re.compile('(' + '|'.join(re.escape(k) for k in sorted(LINK, key=len, reverse=True)) + ')')
def works(par, cell, size, l):
    """the work column: each title of the cell, a link where the site has its page, in italics (never in Korean)"""
    pieces = [x for x in re.split(r'((?:, | · ))', cell)]
    if cell in LINK: pieces = [cell]
    elif any(k in cell and ', ' in k for k in LINK): pieces = [x for x in KEYS.split(cell) if x]
    for piece in pieces:
        if piece in (', ', ' · '): run(par, piece, size); continue
        it = l != 'kr' and not PLAIN.search(piece)
        run(par, piece, size, italic=it, link=SITE + LINK[piece] if piece in LINK else None)

def nogrid(t):
    tblPr = t._tbl.tblPr; b = OxmlElement('w:tblBorders')
    for e in ('top', 'left', 'bottom', 'right', 'insideH', 'insideV'):
        x = OxmlElement('w:' + e); x.set(qn('w:val'), 'nil'); b.append(x)
    tblPr.append(b)

def pad0(cell):
    tcPr = cell._tc.get_or_add_tcPr(); mar = OxmlElement('w:tcMar')
    for side, v in (('top', 0), ('bottom', 0), ('left', 0), ('right', 80)):
        x = OxmlElement('w:' + side); x.set(qn('w:w'), str(v)); x.set(qn('w:type'), 'dxa'); mar.append(x)
    tcPr.append(mar)

def build(c, l):
    doc = Document(); sec = doc.sections[0]
    sec.page_width = Pt(595.28); sec.page_height = Pt(841.89)
    for side in ('top_margin', 'bottom_margin', 'left_margin', 'right_margin'): setattr(sec, side, Pt(M))
    p = doc.paragraphs[0] if doc.paragraphs else doc.add_paragraph(); run(p, NAMES[l], NAME)
    if l == 'kr': run(p, '  Jean-Julien Pous', BODY)
    p.paragraph_format.space_after = Pt(3)
    p = doc.add_paragraph(); run(p, re.sub(r'^(Jean-Julien Pous|장줄리앙 푸스)\.\s*', '', c['intro']), BODY); p.paragraph_format.space_after = Pt(16)
    rows = []
    for i, pt in enumerate(c['parts']):
        if i: rows.append(None)
        for j, r in enumerate(pt['rows']): rows.append(['' if j else pt['title'], r[0] if r else '', r[1] if len(r) > 1 else '', ' '.join(r[2:])])
    t = doc.add_table(rows=len(rows), cols=4); t.autofit = False; nogrid(t)
    ind = OxmlElement('w:tblInd'); ind.set(qn('w:w'), '0'); ind.set(qn('w:type'), 'dxa'); t._tbl.tblPr.append(ind)
    mar = OxmlElement('w:tblCellMar'); lm = OxmlElement('w:left'); lm.set(qn('w:w'), '0'); lm.set(qn('w:type'), 'dxa'); mar.append(lm); t._tbl.tblPr.append(mar)
    widths = [94, 44, 165, 196]
    lay = OxmlElement('w:tblLayout'); lay.set(qn('w:type'), 'fixed'); t._tbl.tblPr.append(lay)
    for g, w in zip(t._tbl.tblGrid.findall(qn('w:gridCol')), widths): g.set(qn('w:w'), str(int(w * 20)))
    for i, r in enumerate(rows):
        for ci in range(4):
            cell = t.cell(i, ci); cell.width = Pt(widths[ci]); pad0(cell)
            par = cell.paragraphs[0]; pf = par.paragraph_format; pf.space_after = Pt(0); pf.space_before = Pt(0); pf.line_spacing = SPACE[l]
            if r is None:
                if ci == 0: run(par, ' ', 5)
                continue
            if ci == 2: works(par, r[2], BODY, l)
            else: run(par, r[ci] or ' ', BODY)   # an empty cell keeps the size of the text: the lines stay even
    path = OUT + f'cv-{l}.docx'; doc.save(path); return path

if __name__ == '__main__':
    os.makedirs(OUT, exist_ok=True)
    for l, c in cv().items(): print(build(c, l))
