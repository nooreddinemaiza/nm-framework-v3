# Architecture du module Catalog

## Portée livrée

Catalog et Inventory partagent la même identité produit. Catalog apporte
une fiche produit, une déclinaison principale stable, une référence unique, un
prix indicatif en `DECIMAL`, des catégories hiérarchiques, des marques, une
recherche filtrée/paginée, ainsi que l'archivage et la restauration.

La migration est enregistrée sous `catalog` et définit l'identité produit ;
la création d'un produit physique s'appuie sur le service Inventory pour
initialiser son suivi de stock dans la même transaction. Les accès aux données
passent par les modèles applicatifs et `Core\Database\QueryBuilder` ; la
connexion est conservée pour délimiter les transactions. Les données de
formulaire passent par `Core\Support\Data\Data` et les erreurs de saisie sont
retournées par champ avec les exceptions HTTP du noyau. Aucun paquet externe
n'est ajouté.

Les descriptions produit sont enregistrées comme contenu RichText assaini.
Les images raster intégrées sont limitées à 500 Ko ; la migration
`catalog_product_description_capacity` étend la colonne afin de stocker leur
encodage sans troncature.

## Décisions

| Sujet | Choix |
|---|---|
| Nature produit | `goods` ou `service` ; un `goods` crée automatiquement un article Inventory lié à sa déclinaison |
| Statut initial | `active` par défaut, surchargeable par `catalog.default_status` (`draft` ou `active`) |
| Identifiant par défaut | SKU généré sous la forme `CAT-00000001`, unique dans Catalog |
| Double envoi | Jetons uniques stockés pour les créations de produit et de catégorie ; un nouvel envoi renvoie l'enregistrement existant |
| Prix | Facultatif, précision de quatre décimales, code devise de trois lettres (MAD par défaut) |
| Déclinaison simple | Créée dans la même transaction que le produit ; son identifiant est conservé pendant les modifications |
| Suppression | Possible uniquement avec `catalog.product.delete` et après vérification des `ProductUsageCheckerInterface` enregistrés ; archivage recommandé |
| Catégories | Profondeur maximale configurable (10 par défaut) ; aucune opération de déplacement n'est encore exposée, donc aucun cycle ne peut être créé par l'interface actuelle |
| Références | Identité dans les tables `catalog_*`, suivi et quantités dans Inventory, clés étrangères restrictives |
| Slugs | Éditables et uniques pour les produits, catégories et marques ; proposés depuis le nom et recalculés tant qu'ils n'ont pas été modifiés manuellement |
| Configuration | `catalog.default_status`, `catalog.sku_prefix`, `catalog.sku_padding`, `catalog.category_max_depth` |

## Contrats pour les autres modules

Injecter `App\Catalog\Contracts\ProductReferenceInterface` pour lire un produit
ou une déclinaison sans coupler le consommateur aux tables. La déclinaison
retourne notamment `id`, `product_id`, `sku`, `price`, `currency`, la nature et
les statuts du produit et de la déclinaison.

Les modules enregistrent un `App\Catalog\Contracts\ProductUsageCheckerInterface`
dans `App\Catalog\ProductUsageRegistry` avant d'autoriser la suppression de
produits qu'ils référencent. Un vérificateur doit retourner `true` dès qu'une
référence métier existe ; l'archivage reste disponible.

```php
$products = app()->get(\App\Catalog\Contracts\ProductReferenceInterface::class);
$variant = $products->variant($variantId);
if ($variant === null || $variant['product_status'] !== 'active') {
    throw new \InvalidArgumentException('Produit indisponible.');
}
```

## Limites fonctionnelles actuelles

Le parcours d'administration expose les fiches produit, les catégories et les
marques. La création d'un produit physique crée dans la même transaction son
article Inventory, son unité par défaut `PCS` si nécessaire et le lot technique
`DEFAULT`. Une unité existante peut être choisie à la création. Un service
n'obtient pas d'article de stock. Les utilisateurs autorisés peuvent associer
des images ré-encodées, des vidéos MP4/WebM téléversées et des liens HTTPS à
une fiche. Les produits actifs disposent d'une page publique `/products/{slug}`.
Les produits, catégories et marques conservent leurs tags SEO (`seo_tags`),
exposés dans les métadonnées publiques. Les fiches produit relient les pages
publiques `/categories/{slug}` et `/brands/{slug}` et présentent des produits
associés par catégorie et par marque. Les index publics `/categories` et
`/brands`, également accessibles depuis la navigation publique, listent les
références actives ; leurs pages détaillées listent les produits actifs avec
pagination. La migration `catalog_trend_metrics` ajoute `is_trending` et
`views_count` aux trois tables de catalogue. Les consultations des pages
publiques incrémentent atomiquement le compteur, avec une déduplication de
24 heures par session. Les index publics conservent tous les éléments marqués
manuellement comme tendance, puis complètent jusqu’à huit avec les éléments
les plus consultés ; un Hero de catégorie ou de marque est toujours choisi dans
les produits/services actifs de cette référence.
Le coût d'achat facultatif des déclinaisons (`cost_price`) alimente le profit
brut estimé des statistiques Sales ; il s'agit d'une estimation au coût actuel,
pas d'une valorisation historique.
Le noyau n'expose pas encore le générateur de déclinaisons, les caractéristiques
personnalisées, codes-barres, étiquettes, import/export, actions groupées, ni
événements Catalog.

Les tables `catalog_products`, `catalog_categories`, `catalog_brands`,
`catalog_variants` et `catalog_product_media` sont aussi déclarées comme
ressources consultables dans les modules CRUD et Statistiques. Les mutations y
sont désactivées afin que les créations et modifications restent traitées par
les services Catalog, qui appliquent les règles métier et les opérations
Inventory transactionnelles.

### Intégration Inventory

Inventory référence `catalog_variants.id` par une clé étrangère unique et
restrictive. Cette relation est créée par Catalog lors de l'enregistrement
d'un produit physique ; elle n'est pas une seconde fiche produit et ne recopie
ni son nom ni son SKU. Les produits historiques non reliés peuvent encore être
associés depuis `/dashboard/inventory`. Les mouvements restent indisponibles tant qu'un
entrepôt et un emplacement n'ont pas été créés.

La migration `inventory_catalog_identity` reconstruit toutes les tables
Inventory après `inventory_operations`, en supprimant l'ancien catalogue
propre à Inventory puis en créant le schéma relié à Catalog. Cette migration
est destructive pour les données Inventory antérieures et doit être exécutée
uniquement sur une base sans données à conserver, comme confirmé pour ce
déploiement. Son rollback rétablit l'ancien schéma Inventory.

## Configuration et migration

`catalog.default_status` accepte `active` ou `draft` ; il vaut `active` si
aucune valeur n'est fournie. La référence automatique utilise le préfixe `CAT`
et huit chiffres par défaut. `catalog.category_max_depth` vaut 10 par défaut.
Enregistrer et exécuter les migrations `catalog` et
`catalog_product_description_capacity` après les migrations système.
Exécuter aussi `catalog_seo_tags_variant_cost` pour ajouter les tags SEO et le
coût d'achat facultatif aux enregistrements existants.
Rejouer les seeders de permissions et de rôles pour attribuer les nouvelles
permissions au rôle administrateur.
Exécuter aussi `catalog_trend_metrics` afin d’ajouter les marqueurs manuels et
les compteurs de consultation aux produits/services, catégories et marques.
