# Portfolio et CV automatiques

Ce script Google refait ton portfolio et ton CV en français, anglais et coréen à partir des textes du site :

- trois présentations Google Slides sur le modèle de Portfolio 2026 KR, avec le CV en dernière page ;
- trois CV en portrait (Google Docs, A4) ;
- les PDF de tout ça, mis sur le site, avec les liens Portfolio et CV sur la page About.

Il regarde le site toutes les dix minutes. Quand tu changes le portfolio, le CV ou une image dans le CMS, les PDF sont refaits dans les dix minutes (un peu plus la première fois).

Les fichiers Google sont dans le dossier Drive « jjpo.us portfolio ». Ils sont refaits à chaque changement : change les textes dans le CMS (Portfolio, CV), pas dans les présentations. Si tu veux retoucher une présentation à la main pour un envoi, fais-en une copie.

## Installation (une fois)

1. Dans le CMS, bloc « Portfolio, CV » : **Copier le script Google** (le mot de passe du script y est déjà écrit).
2. Va sur https://script.google.com/home/projects/create avec le compte Google qui a tes présentations. Efface le code, colle, Ctrl+S.
3. Dans la liste des fonctions en haut, choisis **install**, puis **Exécuter**. Google demande l'autorisation : « Paramètres avancés », puis « Accéder au projet », puis accepte.

C'est tout. La première fois, il fait un peu de travail à chaque passage de dix minutes, jusqu'à ce que les six PDF soient sur le site.

Pour tout refaire tout de suite : fonction **updateNow**, puis **Exécuter**.
Si quelque chose ne va pas : menu **Exécutions** à gauche, le message d'erreur y est.
