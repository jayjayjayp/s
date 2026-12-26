# jjpo.us : le site et ses contenus

Ce dépôt contient le site (`index.html`) et ses textes (`content/`). Le site lit les textes ici ; les images et les clips restent sur le serveur, dans `/s/img`.

## Modifier un texte

Chaque œuvre a son dossier dans `content/`, avec un fichier `work.txt`. Sur github.com ou dans l'application GitHub : ouvrir le fichier, toucher le crayon, modifier, enregistrer (« Commit changes »). Le site est à jour dans la minute. Dans le Bloc-notes : Format > Retour automatique à la ligne.

Une ligne en CAPITALES est une rubrique. Une ligne qui commence par `FR`, `EN` ou `KR` est dans cette langue. Les lignes vides ne comptent pas.

```
TITLE
EN Vessels of Light
KR 그릇에 빛난다

TYPE
EN Immersive video installation
FR Installation vidéo immersive
KR 몰입형 비디오 설치

DURATION
4mn21

FORMAT
2K+1K

YEAR
2025

TEXT
FR Premier paragraphe, sur une seule ligne.
Deuxième paragraphe.

EN First paragraph.

KR 첫 문단.

BUNNY ID
c1acfc09-5617-4491-88ee-502365a35cb4

CREDITS
FR
Tony Hayère - Musique
Commande du Musée national de Gwangju

EN
Tony Hayère - Music
Commissioned by Gwangju National Museum

KR
토니하예르 - 음악
국립광주박물관 제공

IMAGES
vessels-of-light

HIDE
3, 7
```

- `TITLE` : un titre par langue ; une langue absente reprend l'anglais. Plusieurs langues peuvent tenir sur une ligne : `EN Breath KR 숨`.
- `CATEGORY` et `PLACE` (par langue) : les deux lignes juste sous le titre, le genre puis le lieu ou le commanditaire (« Video Installation », « Busan Museum »). Absentes, elles viennent du nom des clips.
- `TYPE`, `DURATION`, `FORMAT`, `YEAR` forment la ligne sous le titre : « Installation vidéo immersive · 4mn21 · 2K+1K · 2025 ». En coréen, la durée s'écrit toute seule « 4분 21초 ».
- `SETUP` (facultatif) : le dispositif, par langue, ajouté à la fin de cette ligne.
- `TEXT` : par langue, un paragraphe par ligne.
- `BUNNY ID` : un film par ligne, `identifiant` ou `identifiant | légende`.
- `CREDITS` : `FR`, `EN`, `KR` sur une ligne seule, puis un crédit par ligne (`Nom - Rôle`).
- `AWARDS`, `SCREENINGS`, `BROADCASTING` : un élément par ligne. `QUOTE`, `LINKS` (`texte | adresse`), `INSTALLATION VIEWS`, `OLD URL` : facultatifs.
- `IMAGES` : le nom des images dans `/s/img` (`jean-julien-pous-<nom>-01.jpg`…). `HIDE` : les numéros à cacher.

## Images

Une œuvre = un dossier dans `/s/img/`, au nom de la rubrique IMAGES de sa fiche : `/s/img/winter-time/`.

- Planche : `jean-julien-pous--winter-time--7.jpg` (ou un petit clip `jean-julien-pous--winter-time--8.mp4`).
- Priorité, facultative, en lettre minuscule après le numéro : `--7a` pleine largeur, `--7b` grande, `--7c` petite. Sans lettre, le site choisit la taille. Le numéro garde l'ordre des images dans le film.
- Une planche montre 16 images et clips au plus (`MAXPIC` dans `index.html`), tirés au hasard à chaque visite. La première image, ou celles marquées `a` et `b`, sont toujours là.
- Vues d'installation : `jean-julien-pous--winter-time--space--11.jpg`, pleine largeur après la description.
- Making of : `jean-julien-pous--winter-time--making--1.jpg` ou `.mp4`, après le film.
