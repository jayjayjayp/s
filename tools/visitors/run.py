from make import *
M='macrodetails/'
def mac(eth,g,age,w='averageweight',m='averagemuscle'): return [(f'{M}{eth}-{g}-{age}',1),(f'{M}universal-{g}-{age}-{m}-{w}',1)]
rel=lambda a=0:{'uarmL':(.17,-.98,-.06+a),'larmL':(.07,-.97,.20),'uarmR':(-.17,-.98,-.04),'larmR':(-.06,-.96,.24)}
pock={'uarmL':(.27,-.93,-.22),'larmL':(-.10,-.84,.50),'uarmR':(-.27,-.93,-.22),'larmR':(.10,-.84,.50)}
back={'uarmL':(.20,-.92,-.33),'larmL':(-.62,-.66,-.42),'uarmR':(-.20,-.92,-.33),'larmR':(.60,-.70,-.40)}
def stand(side=1,w=.05):  # weight on one leg, the other knee soft
    a,b=('L','R') if side>0 else ('R','L'); s=side
    return {'pelvis':[('z',2.4*s),('y',3*s)],'spine':[('z',-2.6*s)],'chest':[('z',-1.4*s),('x',2),('y',-3*s)],'neck':[('x',6)],'head':[('x',-6)],
      'uleg'+a:(-.035*s,-1,.0),'lleg'+a:(-.012*s,-1,-.02),'foot'+a:[('y',9*s)],'uleg'+b:(-.085*s,-.985,.13),'lleg'+b:(-.02*s,-.985,-.17),'foot'+b:[('y',-17*s)]}
thin=lambda eth,g,age:[(f'{M}{eth}-{g}-{age}',1),(f'{M}universal-{g}-{age}-averagemuscle-averageweight',.45),(f'{M}universal-{g}-{age}-averagemuscle-minweight',.55)]
PP=[
 dict(name='man',h=1.78,seed=1,t=thin('caucasian','male','young'),pose={**stand(1),**rel(-.05)},trou=(.008,.014,.10),jac=(.013,.11,.012,.011,.03),hem=.82,hair=('short',.015)),
 dict(name='woman',h=1.66,seed=2,t=thin('asian','female','young'),pose={**stand(-1),**rel()},trou=(.006,.010,.14),jac=(.013,.05,.011,.011,.035),hem=.50,hair=('long',.017)),
 dict(name='elder',h=1.70,seed=3,t=thin('asian','male','old'),pose={**stand(-1),**back,'chest':[('x',7)],'neck':[('x',12)],'head':[('x',-16)]},trou=(.011,.018,.07),jac=(.016,.09,.014,.013,.025),hem=.76,hair=('short',.009)),
 dict(name='student',h=1.62,seed=4,t=thin('caucasian','female','young'),pose={**stand(1),**rel(.03)},trou=(.009,.022,.04),jac=(.017,.03,.015,.014,.03),hem=.77,hair=('bun',.012)),
]
if __name__=='__main__':
    import pickle; sel=[p for p in PP if len(sys.argv)<2 or p['name'] in sys.argv[1:]]; R=[person(p) for p in sel]; preview(R,'/tmp/mh/prev.png'); pickle.dump([dict((k,v) for k,v in r.items() if k!='phi') for r in R],open('/tmp/mh/R.pkl','wb'))
