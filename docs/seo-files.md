# Fichiers SEO publics

Le service `App\Seo\SitemapService` génère et publie `sitemap.xml` et
`robots.txt` dans le répertoire public géré par `Core\Filesystem`. Les routes
`/sitemap.xml` et `/robots.txt` génèrent leur contenu à la demande ; les fichiers
enregistrés sont également disponibles dans `public/`.

Le sitemap comprend la page d'accueil ainsi que les pages publiques de Catalog :
index des marques et catégories, références actives et produits actifs dont la
variante principale est active. Il requiert une valeur `APP_URL` HTTP ou HTTPS
valide. Le robots.txt exclut par défaut `/dashboard/` et `/install/` ; cette
liste peut être remplacée avec `seo.robots.disallow`.

## Gestion manuelle

La page super-admin `/dashboard/settings/seo-files`, disponible dans le menu
**Système**, affiche les fichiers dans un tableau avec recherche, filtres,
tri et pagination. Chaque fichier propose une vue tabulaire adaptée à son format :
URLs et métadonnées pour les sitemaps, directives pour robots.txt, champs
normalisés pour ads.txt et security.txt, lignes pour humans.txt et propriétés
JSON pour le manifeste. Les lignes sont ajoutées ou modifiées avec l’API
JavaScript `Form`, et peuvent être supprimées individuellement. Un mode
d’édition directe du texte brut reste disponible pour chaque fichier.

Enregistrer
`sitemap.xml` ou `robots.txt` active un remplacement manuel persistant (le
contenu est conservé dans `public/`). **Restaurer la génération automatique**
supprime ce remplacement et reprend les sources configurées. Les autres fichiers
SEO proposés (`sitemap-index.xml`, `ads.txt`, `security.txt`, `humans.txt` et
`manifest.webmanifest`) peuvent être enregistrés ou supprimés depuis la même
page. La taille est limitée à 256 Ko par fichier.

## Ajouter un service au sitemap

Un service fournit `App\Seo\SitemapProviderInterface` et retourne des entrées
`path` (chemin public commençant par `/`) avec, si disponible, une date `lastmod`.
Il enregistre ensuite une résolution différée dans
`App\Seo\SitemapProviderRegistry` depuis son service provider. La résolution
différée permet de ne charger les dépendances du module qu'à la génération du
sitemap.

```php
$this->get(\App\Seo\SitemapProviderRegistry::class)->register(
    'mon-service',
    fn (): \App\Seo\SitemapProviderInterface => $this->app()->get(MonSitemapProvider::class),
);
```

Le service accepte aussi `publish($filename, $content)` pour publier d'autres
fichiers publics de métadonnées en `.xml`, `.txt`, `.json` ou `.webmanifest`.
