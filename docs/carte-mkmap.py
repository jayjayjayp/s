import json, math, sys
g = json.load(open(sys.argv[1], encoding='utf-8'))
A1,A2,A3,A4 = 1.340264,-0.081106,0.000893,0.003796; M = math.sqrt(3)/2
def ee(lon, lat):
    p = math.asin(M*math.sin(math.radians(lat))); p2=p*p; p6=p2*p2*p2
    x = math.radians(lon)*math.cos(p)/(M*(A1+3*A2*p2+p6*(7*A3+9*A4*p2)))
    y = p*(A1+A2*p2+p6*(A3+A4*p2))
    return x, y
X0,Y0 = ee(180,0)[0], ee(0,90)[1]
W = 1000; S = W/(2*X0); H = round(2*Y0*S)
def pt(c):
    x,y = ee(*c); return (round((x+X0)*S,1), round((Y0-y)*S,1))
out = []
for f in g['features']:
    pr = f['properties']; iso = pr.get('ISO_A2_EH') or pr.get('ISO_A2')
    if not iso or iso == '-99': iso = pr.get('ISO_A2')
    if not iso or iso == '-99': iso = 'x' + str(len(out))
    if pr.get('NAME') == 'Antarctica': continue
    geom = f['geometry']; polys = geom['coordinates'] if geom['type']=='MultiPolygon' else [geom['coordinates']]
    d = []
    for poly in polys:
        for ring in poly:
            pts = []; last=None
            for c in ring:
                q = pt(c)
                if q != last: pts.append(q); last=q
            if len(pts) < 3: continue
            d.append('M' + 'L'.join('%g,%g' % q for q in pts) + 'Z')
    out.append('<path id="c-%s" data-n="%s" d="%s"/>' % (iso, pr.get('NAME_EN') or pr.get('NAME'), ''.join(d)))
for iso, nm, lon, lat in [('HK','Hong Kong',114.17,22.3),('SG','Singapore',103.82,1.35),('MO','Macau',113.55,22.2),('LU','Luxembourg',6.13,49.61),('MT','Malta',14.4,35.9),('MC','Monaco',7.42,43.74),('BH','Bahrain',50.55,26.07)]:
    if any('id="c-%s"' % iso in o for o in out): continue
    x,y = pt((lon,lat)); out.append('<circle id="c-%s" data-n="%s" cx="%g" cy="%g" r="2"/>' % (iso, nm, x, y))
svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d"><!-- Countries: Natural Earth 1:110m (public domain), Equal Earth projection --><g>%s</g></svg>\n' % (W, H, ''.join(out))
open(sys.argv[2],'w',encoding='utf-8').write(svg)  # then the viewBox is cropped to the drawn countries; print(len(svg), H, len(out))
