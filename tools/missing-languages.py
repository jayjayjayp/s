# Lists the headings of content/*/work.txt and site.txt where a language is missing. Run from the repository: python3 tools/missing-languages.py
import os,re,glob
L={'FR','EN','KR'}
SKIP={'TITLE','DURATION','FORMAT','YEAR','BUNNY ID','OLD URL','HIDE','INSTALLATION VIEWS','LINKS','IMPORTANCE'}
for f in sorted(glob.glob('content/*/work.txt'))+['content/_site/site.txt']:
    lines=open(f).read().split('\n'); blocks=[]; cur=None; prevblank=True
    for ln in lines:
        s=ln.strip()
        if prevblank and re.fullmatch(r'[A-Z][A-Z0-9 _-]{2,}',s) and s not in L: cur=[s,[]]; blocks.append(cur)
        elif cur: cur[1].append(ln)
        prevblank=(s=='')
    out=[]
    for h,body in blocks:
        if h in SKIP: continue
        langs=set(m for m in re.findall(r'^(FR|EN|KR)\b',"\n".join(body),re.M))
        if langs and langs!=L: out.append(f"{h}: {sorted(langs)}")
    if out: print(os.path.basename(os.path.dirname(f)),'|',' ; '.join(out))
