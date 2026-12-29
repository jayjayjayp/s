# Portfolio et CV

Tout se règle dans le CMS, onglet Portfolio. Après chaque changement, GitHub refait les six PDF
(.github/workflows/site.yml, tâche « pdf ») et les range sur la branche `pdf` ; le site les sert à
jjpo.us/portfolio et jjpo.us/cv.

- `serveur/s/folio.js` : la mise en page (aperçu du CMS et PDF).
- `build.py` : fabrique les PDF.
- `content/_site/portfolio.txt`, `cv.txt` : les textes de départ.
- `content/_site/folio.txt` : ce qui a été changé dans le CMS.
