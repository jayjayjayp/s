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
- `TYPE`, `DURATION`, `FORMAT`, `YEAR` forment la ligne sous le titre : « Installation vidéo immersive · 4mn21 · 2K+1K · 2025 ». En coréen, la durée s'écrit toute seule « 4분 21초 ».
- `SETUP` (facultatif) : le dispositif, par langue, ajouté à la fin de cette ligne.
- `TEXT` : par langue, un paragraphe par ligne.
- `BUNNY ID` : un film par ligne, `identifiant` ou `identifiant | légende`.
- `CREDITS` : `FR`, `EN`, `KR` sur une ligne seule, puis un crédit par ligne (`Nom - Rôle`).
- `AWARDS`, `SCREENINGS`, `BROADCASTING` : un élément par ligne. `QUOTE`, `LINKS` (`texte | adresse`), `INSTALLATION VIEWS`, `OLD URL` : facultatifs.
- `IMAGES` : le nom des images dans `/s/img` (`jean-julien-pous-<nom>-01.jpg`…). `HIDE` : les numéros à cacher.

## Images et clips

- Une nouvelle image : la déposer dans `/s/img` sur le serveur, avec le bon nom (`jean-julien-pous-<Images>-NN.jpg`). Le site la trouve et mesure son format tout seul.
- Un clip pour la planche : même nom, en `.mp4`.
- Une vue d'installation : `jean-julien-pous-<Images>-space-01.jpg`, `-space-02.jpg`… dans `/s/img`. Elles s'affichent en pleine largeur, après la description, dans l'ordre des numéros.
- Un making of : photos `jean-julien-pous-<Images>-making-01.jpg` et petits clips `-making-02.mp4` dans `/s/img`, mélangés dans l'ordre des numéros. Ils s'affichent après le film, avant les crédits.
- Cacher une image sans la supprimer : ajouter son numéro sous `HIDE`.

## Le site lui-même

`content/_site/site.txt` : `INDEX` (l'ordre des œuvres), `COMMISSIONS`, `ABOUT` (FR, EN, KR, un paragraphe par ligne) et `CONTACT`.

## Sur le serveur (installé une seule fois)

Le dossier `serveur/s/` contient les fichiers à poser dans `/s/` sur jjpo.us : `index.html` (va chercher le site ici), `content.php` (lit les textes ici, ajoute les images du serveur) et `.htaccess` (garde la page hors des moteurs de recherche).

## Noms en coréen

Le fichier `content/_site/names.txt` donne l'écriture coréenne des noms des crédits : `Emmanuel Wolfs = 엠마누엘 울프스`. Sur la page coréenne, chaque nom des crédits est remplacé par sa forme en 한글. Si la partie droite est vide, le nom reste en lettres latines.

## Italiques

Dans les textes, un titre entre étoiles s'affiche en italique : `*Seeking You*`.

## Adresse mail

Dans `site.txt`, l'adresse de contact est écrite codée (`mail:…`), pour qu'elle n'apparaisse en clair nulle part. Pour la changer, demande à Claude le code de la nouvelle adresse.

## Images

Une œuvre = un dossier dans `/s/img/`, au nom de la rubrique IMAGES de sa fiche : `/s/img/winter-time/`.

- Planche : `winter-time-07.jpg` (ou un petit clip `winter-time-08.mp4`).
- Priorité, facultative, devant le nom : `1-winter-time-07.jpg` pleine largeur, `2-winter-time-07.jpg` grande, `3-winter-time-07.jpg` petite. Sans chiffre, le site choisit la taille.
- Vues d'installation : `winter-time-space-11.jpg`, pleine largeur après la description.
- Making of : `winter-time-making-01.jpg` ou `.mp4`, après le film.
