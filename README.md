# jjpo.us : le site et ses contenus

Ce dépôt contient le site (`index.html`) et ses textes (`content/`). Le site lit les textes ici ; les images et les clips restent sur le serveur, dans `/files/img`.

## Modifier un texte

Chaque œuvre a son dossier dans `content/`, avec un fichier `work.txt`. Sur github.com ou dans l'application GitHub : ouvrir le fichier, toucher le crayon, modifier, enregistrer (« Commit changes »). Le site est à jour dans la minute. Dans le Bloc-notes, activer Format > Retour automatique à la ligne.

```
[en]
Winter Time
Immersive video installation — 7mn — 8K — 2020
First paragraph, on a single line.
Second paragraph.
[fr]
Winter Time
Installation vidéo immersive · 7mn · 8K · 2020
Premier paragraphe, sur une seule ligne.
[kr]
세한의 시간
몰입형 비디오 설치 · 7분 · 8K · 2020
첫 문단.
[credits-en]
Music: Tony Hayère
[credits-fr]
Musique : Tony Hayère
[credits-kr]
음악: Tony Hayère
[images]
winter-time
hide: 19, 25
```

- `[en]`, `[fr]`, `[kr]` : le titre dans cette langue, puis le sous-titre (un tiret `-` s'il n'y en a pas), puis un paragraphe par ligne.
- `[credits-en]`, `[credits-fr]`, `[credits-kr]` : les crédits dans chaque langue, un par ligne.
- `[films]` : un film Bunny par ligne, `identifiant` ou `identifiant | légende`.
- `[awards]`, `[screenings]`, `[broadcasting]` : un élément par ligne (noms de festivals et de lieux, non traduits).
- `[quote]` : une citation, `[links]` : `texte | adresse`, `[views]` : anciennes vues d'installation, `[old]` : adresse sur l'ancien site.
- `[images]` : le nom des images dans `/files/img` (`jean-julien-pous-<nom>-01.jpg`…), et `hide:` pour cacher des numéros.

Une ligne vide avant et après chaque `[rubrique]` aère la lecture ; les lignes vides ne comptent pas pour le site. Une rubrique absente ou vide est simplement ignorée.

## Images et clips

- Une nouvelle image : la déposer dans `/files/img` sur le serveur, avec le bon nom (`jean-julien-pous-<Images>-NN.jpg`). Le site la trouve et mesure son format tout seul.
- Un clip pour la planche : même nom, en `.mp4`.
- Cacher une image sans la supprimer : ajouter son numéro après `hide:` dans `[images]`.

## Le site lui-même

`content/_site/site.txt` : `[index]` (l'ordre des œuvres), `[commissions]`, `[about-fr]`, `[about-en]`, `[about-kr]` (un paragraphe par ligne) et `[contact]`.

## Sur le serveur (installé une seule fois)

Le dossier `serveur/s/` contient les fichiers à poser dans `/s/` sur jjpo.us : `index.html` (va chercher le site ici), `content.php` (lit les textes ici, ajoute les images du serveur) et `.htaccess` (garde la page hors des moteurs de recherche).
