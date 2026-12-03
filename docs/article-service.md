# Service d’articles

## Installation

Le paquet indépendant distant `articles` est la version à installer. Après
`php bin/console service:sync`, installez-le avec
`php bin/console service:install articles --check-newer --migrate --enable`.

L'ancienne déclaration App reste uniquement pour préserver l'historique des
migrations et n'apparaît plus dans la liste locale du tableau de bord.

## Interfaces et routes

- Le tableau de bord suit la structure existante du catalogue. Les créations, modifications, filtres et actions de gestion passent par le client API, sans rechargement; les formulaires et confirmations utilisent les modals `Form`.
- Le contenu `richtext` est validé et assaini côté serveur à l’enregistrement; les balises, attributs, styles et URL autorisés sont conservés, puis le HTML assaini est rendu sur les pages publiques.
- Les images intégrées doivent être des images raster valides et ne pas dépasser 500 000 octets chacune; une image refusée produit une erreur de validation explicite. La colonne de contenu utilise une capacité étendue pour les conserver sans erreur SQL. Les URL d’images externes restent des liens et ne sont pas téléchargées par le service.
- Sur une installation existante, appliquer la mise à niveau du service Articles pour exécuter la migration `articles_content_capacity`.
- Les images de l’éditeur sont exclues du zoom automatique de l’API Image Viewer; les images publiées dans le contenu restent éligibles au zoom.
- L’assainissement du HTML nécessite l’extension PHP DOM et la fonction `getimagesizefromstring` pour valider les données d’image intégrées.
- Les routes de données du tableau de bord sont `/dashboard/articles/data` et `/dashboard/articles/{id}/data`.
- Les statistiques et le classement public sont disponibles sur `/dashboard/articles/statistics` avec la permission `articles.stats.view`.
- Les pages publiques sont disponibles sur `/articles` et `/articles/{slug}`. Une sélection « À lire aussi » privilégie les articles publiés de catégories communes, puis complète avec les publications récentes.
- Une prévisualisation privée est accessible depuis les actions de la liste, avec la permission `articles.view`.
- La modification du contenu ne change pas l’état de publication; publication et dépublication sont des actions explicites dans la liste. Un article archivé peut être restauré comme brouillon ou directement publié.

## Données de base

Le service crée les tables suivantes :

- `articles`
- `article_categories`
- `article_article_category`
- `article_views`

## Permissions

Les permissions dédiées sont ajoutées au seeder central de permissions :

- `articles.view`
- `articles.create`
- `articles.update`
- `articles.publish`
- `articles.delete`
- `articles.categories.manage`
- `articles.stats.view`

## Règle de déduplication des vues

La comptabilisation des vues déduplique par empreinte de session et d’article, avec une fenêtre configurable de 3600 secondes par défaut.

## Recherche globale

Lorsque le service est installé et activé, le type `articles` peut être exposé au registre de recherche globale avec les champs `title`, `excerpt`, `content` et `slug`.
