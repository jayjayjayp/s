# Règles de la grille d'images (une seule source)

Ces règles valent pour toutes les œuvres. Le code qui les applique : `index.html`, fonction `planche()` et `loadCell()` ; analyse des images : `serveur/s/content.php` (`looks`, `sym_pass`, `poster_marks`).

1. La grille va toujours d'un bord à l'autre. Même nombre de colonnes et même mise en page pour toutes les œuvres, quelle que soit la taille des fichiers (6 colonnes à partir de 1440 px, 5 à 1100, 4 à 760, 3 à 420, 2 en dessous).
2. Une image n'est jamais montrée plus grande que ses pixels, à raison d'un pixel d'image pour un pixel CSS (la densité de l'écran ne compte pas). Si la largeur pleine et ce plafond s'opposent, la largeur pleine gagne, et l'image est signalée.
3. Cases carrées au maximum : aucune case en portrait. Une image en portrait prend un carré, jamais une case horizontale ; une image horizontale ne prend jamais une case en portrait. Aucune case plus haute que l'écran.
3 bis. Une image n'est jamais coupée en bande : une case horizontale va du carré au 16/9, au plus 2:1 si le sujet le permet, et jamais plus de 15 % plus large que l'image elle-même (un 4:3 n'a pas de case 2:1). Seuls les vrais panoramiques (fichier plus large que 2:1) prennent des cases plus larges. Sur grand écran (5 colonnes et plus), une image très large (environ 3:1) prend toute la longueur de la page, 6×2 carrés, jamais une bande de 3×1 sur une moitié de page ; à côté d'un texte, une image moins large, ou une case 3×2 si l'œuvre n'a que des panoramiques. Jamais deux cases l'une sur l'autre (JJ, 30/12).
4. Une image symétrique garde son axe au centre de la case, détails compris (on peut monter ou descendre, jamais se décaler sur le côté). Axes trouvés par le serveur entre 35 et 65 % de la largeur, écran par écran ; quand glisser ne suffit pas, la case se rapproche un peu (sans dépasser un pixel d'image par pixel) ; axes écrits à la main dans `content/_site/axes.txt` quand l'analyse se trompe.
5. Le poster arrive en premier : l'affiche du film ou de l'exposition (fichier nommé `--affiche` ou `--poster`, par exemple `jean-julien-pous--seeking-you--poster-1.jpg`, toujours pris dans la grille), puis l'image de couverture du lecteur ou une capture du même plan (empreinte d'image). Jamais en dernier à côté du lecteur. Puis les séries photo (tag `photo`), puis le reste dans l'ordre du film (JJ, 28/12).
5 bis. Une affiche (fichier `--poster` ou `--affiche`) porte du texte : jamais recadrée, entière dans sa case, sans étirement.
5 ter. Aucune case vide en bout de rangée, dernière rangée comprise : le trou est rempli par une image de plus de l'œuvre, jamais par une image étirée ou coupée en bande. Contrôle `?gridcheck` (cases vides, sur un tirage différent par largeur d'écran).
5 quater. Un écran d'une image découpée qui ne montre rien seul (un coin de toit) est caché par `<œuvre> <n>.<écran> hide` dans `content/_site/axes.txt`.
6. Une case chargée ne réaffiche jamais d'état de chargement. La page n'est reconstruite que si la largeur change.
7. Deux états seulement (JJ, 28/12) : ordinaire, ou étoilée = pleine largeur (les anciennes lettres `a` et `b` valent une étoile). Toutes les étoilées prennent la largeur, même à la suite. Sur un téléphone tenu vertical, elles sont recadrées en carré sur toute la largeur (jamais une affiche ni un clip). Une image en portrait, ou trop haute pour l'écran, reste une grande case.
7 bis. Grand écran avec texte (JJ, 28/12) : les blocs de texte alternent toujours avec les images, à gauche puis à droite, jamais une longue colonne (`zigzag()` dans `planche()`).
8. Les sous-dossiers de `img` ne sont jamais chargés.
9. Une grille vise 8 images (JJ, 28/12) : une par fichier, tirées parmi celles de l'œuvre ; une de plus seulement quand il le faut pour ne laisser aucun vide.
10. Deux fichiers identiques sous deux numéros : un seul reste, les autres sont mis de côté dans `img/_trash/<œuvre>/`.

11. Une case carrée recadre l'image là où le carré a été posé dans le CMS (`content/_site/squares.txt`) ; ce choix passe avant le sujet trouvé par le serveur et avant l'axe. Il ne change ni la mise en page ni les affiches. Il vaut aussi pour les cases carrées du making of (repérées par le nom du fichier).

Avant chaque envoi qui touche la grille : comparer toutes les œuvres avant/après (ordinateur densité 1 et 2, téléphone densité 3). Vide sur un bord, case étirée ou image hors axe : pas d'envoi. Une seule modification de grille par envoi.

28/12 : depuis le CMS, une image supprimée, refaite ou recadrée est effacée pour de bon (plus de copie dans `img/_trash/`), à la demande de JJ. Les clips et les doublons écartés automatiquement y vont encore.

Making of (JJ, 28/12) : replié derrière un « + », rien ne se charge avant. Sur 3 colonnes et plus, rangées pleines d’une marge à l’autre, chaque image dans sa forme.
