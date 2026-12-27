# Le nouveau site à la racine de jjpo.us

Accord de JJ le 26 décembre 2026 (« remplace le site dès maintenant », avec un interrupteur pour revenir à l'ancien).

## Comment ça marche

- La bascule est un bloc de lignes en haut du fichier `.htaccess` de la racine, entre `# BEGIN nouveau site jjpo.us` et `# END nouveau site jjpo.us`. Les lignes d'Indexhibit restent dessous, telles quelles. Aucun fichier d'Indexhibit n'est touché, ni sa base.
- Avant la première écriture, le `.htaccess` d'Indexhibit est copié à la racine sous le nom `.htaccess-avant-nouveau-site-AAAAMMJJ-HHMMSS` (illisible depuis le web), et chaque version précédente dans `s/cache/racine/`.
- Le serveur vérifie chaque changement (`s/index.php?ping`, la page d'accueil, `/ndxzstudio/`) et l'annule si une page ne répond plus. Journal : `s/cache/racine.log`.
- Deux façons de demander : l'interrupteur du CMS (roue dentée > Site affiché), et `racine.txt` dans ce dépôt (`nouveau` ou `ancien`, puis une date). La plus récente des deux gagne. Elle n'est appliquée qu'une fois : un retrait fait à la main par FTP n'est jamais défait.
- `s/index.php?ping` répond `ok new` ou `ok old` (et la dernière erreur s'il y en a une).

## Avec le nouveau site à la racine

- Pages : `/`, `/fr/`, `/kr/`, `/<œuvre>/`, `/fr/<œuvre>/`, `/about/`. Sans `noindex`. `robots.txt` (celui de la racine, réservé aux IA, plus le sitemap) et `sitemap.xml` servis par `s/index.php`.
- Anciennes adresses d'Indexhibit (`/installations/…`, `/commissions/…`, champ OLD URL, `index.php?/…`) : redirection temporaire (302) vers la nouvelle. Une case du CMS les passe en permanentes (301), quand le retour à l'ancien site n'est plus envisagé.
- `/s/`, `/s/<œuvre>/`, `/s/fr/<œuvre>/`, `/s/#/<œuvre>` mènent à la même page à la racine (302).
- Images, textes, statistiques et CMS restent dans `/s/` (`/s/cms.php`). `/portfolio/` et `/cv/` (et `/fr/`, `/kr/`) donnent les PDF.
- L'administration d'Indexhibit : `/ndxzstudio/`, dans les deux positions. Elle ne s'ouvre qu'à un navigateur connecté au CMS (quelques lignes en haut de `ndxzstudio/.htaccess`, écrites par `cms.php`). Pour la rouvrir sans le CMS : enlever par FTP les lignes de `# BEGIN Indexhibit` à `# END Indexhibit`.

## Retour en arrière sans le CMS

Par FTP, enlever les lignes de `# BEGIN nouveau site` à `# END nouveau site` en haut du `.htaccess` de la racine, ou remettre la copie `.htaccess-avant-nouveau-site-…` sous le nom `.htaccess`. Ou pousser `racine.txt` avec `ancien` et une date du jour : le serveur l'applique à la visite suivante, en dix minutes au plus.

## Ce que JJ fera lui-même

- Google Search Console : propriété `https://jjpo.us/`, vérification par balise HTML, code collé dans CMS > Réglages > Moteurs de recherche, puis envoi de `https://jjpo.us/sitemap.xml`.
- Naver Search Advisor : la même chose.
