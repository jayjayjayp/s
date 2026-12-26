# Passage du nouveau site à la racine de jjpo.us

Préparé le 26 décembre 2026. Rien n'est fait tant que JJ n'a pas dit oui.

## Ce qui est déjà prêt dans le code (sans effet tant que la racine n'a pas changé)

- `serveur/s/index.php` reconnaît une adresse de la racine : `jjpo.us/breath/`, `jjpo.us/fr/breath/`, `jjpo.us/kr/`, `jjpo.us/about/`.
- Chaque ancienne adresse d'Indexhibit (`/installations/<œuvre>/`, `/commissions/<œuvre>/`, champ OLD URL de chaque œuvre) répond par une redirection permanente (301) vers la nouvelle. Une adresse inconnue répond 404 et montre le site.
- À la racine : plus de `noindex`, adresses réelles dans la barre du navigateur, `robots.txt` et `sitemap.xml` servis par `index.php`.
- `/s/` reste hors des moteurs de recherche (`noindex` et `Disallow: /s/`), pour éviter un double.

## Les étapes, le jour du passage

1. Sauvegarder la racine actuelle d'Indexhibit par FTP (tout le dossier `www/` sauf `s/`), et sa base de données depuis l'espace client OVH.
2. Renommer le `.htaccess` d'Indexhibit en `.htaccess-indexhibit` et son `index.php` en `index-indexhibit.php`.
3. Poser ce `.htaccess` à la racine :

```
RewriteEngine On
# les fichiers du nouveau site restent dans /s/
RewriteRule ^(img|files|portfolio|cv)/(.*)$ s/$1/$2 [L]
# le reste (les pages, robots.txt, sitemap.xml, les anciennes adresses) : la page du site
RewriteCond %{REQUEST_URI} !^/s/
RewriteCond %{REQUEST_FILENAME} !-f
RewriteRule ^ s/index.php [L,QSA]
```

4. Ouvrir `jjpo.us/`, `jjpo.us/fr/breath/`, `jjpo.us/installations/breath/` (doit mener à `/breath/`), `jjpo.us/sitemap.xml`, `jjpo.us/robots.txt`.
5. Le CMS reste à `jjpo.us/s/cms.php` (son cookie de connexion est pour `/s/`). Les visites de JJ à la racine seraient alors comptées : changer le chemin du cookie du CMS en `/` ce jour-là.

## Retour arrière

Remettre `.htaccess-indexhibit` et `index-indexhibit.php` à leur nom : l'ancien site revient tel quel, rien n'a été effacé.

## Ce que JJ fera lui-même

- Google Search Console : ajouter la propriété `https://jjpo.us/`, choisir la vérification par balise HTML, coller le code dans CMS > Réglages > Moteurs de recherche, valider, puis envoyer `https://jjpo.us/sitemap.xml`.
- Naver Search Advisor : même chose (site `https://jjpo.us`, vérification par balise HTML, code dans les réglages, puis le sitemap).
