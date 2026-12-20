# jjpo.us : le site et ses contenus

Ce dépôt contient le site (`index.html`) et ses textes (`content/`). Le site lit les textes ici ; les images et les clips restent sur le serveur, dans `/files/img`.

## Modifier un texte

Chaque œuvre a son dossier dans `content/`, avec un fichier `work.txt`. Sur github.com ou dans l'application GitHub : ouvrir le fichier, toucher le crayon, modifier, enregistrer (« Commit changes »). Le site est à jour dans la minute.

Le fichier est découpé en rubriques, séparées par une ligne `----` :

```
Title: Winter Time

----

Text-fr:
Un paragraphe.

Un autre paragraphe.
```

### Les rubriques

| Rubrique | Contenu |
|---|---|
| `Title`, `Title-kr` | titre ; titre coréen officiel s'il existe |
| `Category` | `work` ou `commission` |
| `Year` | année |
| `Subtitle-en`, `Subtitle-fr`, `Subtitle-kr` | ligne technique sous le titre |
| `Films` | un film Bunny par ligne : `identifiant` ou `identifiant \| légende` |
| `Images` | nom des images dans `/files/img` : `jean-julien-pous-<Images>-01.jpg`, `-02.jpg`… |
| `Exclude` | numéros d'images à ne pas montrer, séparés par des virgules |
| `Text-fr`, `Text-en`, `Text-kr` | description, paragraphes séparés par une ligne vide |
| `Quote` | citation |
| `Credits` | un crédit par ligne |
| `Awards` | un prix par ligne |
| `Screenings`, `Broadcasting` | une projection ou une diffusion par ligne |
| `Links` | `texte \| adresse`, un par ligne |
| `Views` | anciennes vues d'installation (Indexhibit) |
| `Old-url` | adresse sur l'ancien site |

Une rubrique vide peut être supprimée. Une rubrique inconnue est simplement ignorée.

## Images et clips

- Une nouvelle image : la déposer dans `/files/img` sur le serveur, avec le bon nom (`jean-julien-pous-<Images>-NN.jpg`). Le site la trouve et mesure son format tout seul.
- Un clip pour la planche : même nom, en `.mp4`.
- Cacher une image sans la supprimer : ajouter son numéro dans `Exclude`.

## Le site lui-même

`content/_site/site.txt` : nom, rôle, contact, ordre de l'index, textes de la page À propos.

## Sur le serveur (installé une seule fois)

Le dossier `serveur/s/` contient les fichiers à poser dans `/s/` sur jjpo.us : `index.html` (va chercher le site ici), `content.php` (lit les textes ici, ajoute les images du serveur) et `.htaccess` (garde la page hors des moteurs de recherche).
