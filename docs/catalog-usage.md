# Guide d'utilisation du catalogue

## Mise en route

1. Configurez la base de données et activez `DB_ON=true`.
2. Exécutez les migrations Catalog (`catalog`,
   `catalog_product_description_capacity`, `catalog_reference_slugs`,
   `catalog_seo_tags_variant_cost`, `catalog_trend_metrics`,
   `catalog_public_schema_repair` et
   `catalog_product_media`), puis les seeders de permissions et de rôles.
3. Connectez-vous avec un rôle qui possède les permissions `catalog.*`.
4. Ouvrez **Produits** dans le groupe **Catalogue et stock** du menu.

Les pages de gestion du catalogue sont disponibles sous `/dashboard/catalog`,
avec les référentiels `/dashboard/catalog/categories` et
`/dashboard/catalog/brands`. Les pages de catégories et de marques renvoient
vers la liste des produits déjà filtrée sur l’élément choisi.
Les créations, modifications, changements de statut et suppressions sont
effectués par le store Alpine du catalogue via le client API, dans des fenêtres
modales sans rechargement de page.
Le slug des produits, catégories et marques est éditable. Il est proposé à
partir du nom et se régénère lorsque le nom change, sauf si le slug a été
modifié manuellement.

## Ajouter un produit

1. Saisissez son nom ; c'est le seul champ obligatoire.
2. Facultativement, choisissez une catégorie ou une marque et indiquez un prix.
3. Les options de type et de statut peuvent être laissées à leurs valeurs par
   défaut.
4. Cliquez sur **Ajouter le produit**. Une déclinaison principale est créée
   automatiquement ; une référence lui est attribuée si le champ Référence est
   vide.

Le prix est une information indicative du catalogue, pas une règle de
tarification. Un service peut être enregistré au même titre qu'un produit.
La liste des produits peut être filtrée et les catégories et marques restent
accessibles depuis leurs pages dédiées.

## Catégories et marques

Les catégories et les marques disposent de pages de gestion distinctes dans
le groupe **Catalogue et stock**. Chaque page propose une recherche et un lien
vers la liste des produits filtrée par catégorie ou marque. Les catégories
peuvent être créées sous une catégorie parente. La profondeur maximale vaut
dix niveaux par défaut et peut être réglée.

## Médias et page publique

Depuis la modification d'une fiche, les administrateurs autorisés
(`catalog.media.upload`)
peuvent ajouter une image ou une vidéo MP4/WebM (10 Mo maximum par fichier),
ou un lien HTTPS,
avec une légende descriptive, et supprimer les médias associés. Les images
téléversées sont validées et ré-encodées (l'extension PHP GD doit être activée).
Une fiche au statut **Actif** est
consultable publiquement sur `/products/{slug}` ; les brouillons et produits
retirés du catalogue ne sont pas exposés.
La fiche publique présente les visuels dans une galerie navigable, le prix
indicatif, la référence et les informations de marque/fabricant lorsqu'elles
sont renseignées. Elle s'adapte aux écrans mobiles et propose le partage ou la
copie du lien de la fiche. Son titre, sa description, son URL canonique, ses
aperçus Open Graph/Twitter et ses données structurées Schema.org sont générés
à partir des informations publiques de la fiche.
Les descriptions peuvent être mises en forme avec l’éditeur RichText. Les
images intégrées sont limitées à 500 Ko et leur contenu est assaini avant
l’enregistrement et l’affichage public.
Les tags d’un produit ou service sont visibles sur sa fiche et ouvrent
`/tags/{slug}`. Les tags des catégories et des marques sont également
cliquables depuis leurs pages publiques. `/tags` liste les tags actifs ; chaque
page de tag regroupe les produits/services, catégories et marques qui lui sont
associés.

Les formulaires de gestion permettent aussi de marquer manuellement un produit,
service, une catégorie ou une marque comme tendance. Les pages `/categories` et
`/brands` affichent les éléments tendance et une sélection de produits/services
populaires. Tous les éléments cochés manuellement sont conservés ; la sélection
est complétée par les plus consultés jusqu’à huit éléments. Une consultation
publique d’une fiche produit/service, catégorie ou marque n’est comptée qu’une
fois par session sur une période de 24 heures. Les pages de catégorie et de
marque mettent en avant le produit/service tendance ou le plus consulté associé ;
aucun élément hors de cette référence n’est utilisé en remplacement.
Les listes d’administration affichent l’état de tendance et le nombre de visites
cumulées de chaque élément ; leur menu d’actions permet de modifier directement
cet état. Les statistiques du catalogue présentent la répartition des éléments
tendance et non tendance ainsi que leurs visites cumulées. Comme les compteurs
sont cumulatifs, les périodes statistiques filtrent les fiches par date de
création, et non les visites par date de consultation.

## Retirer ou restaurer un produit

**Retirer du catalogue** archive la fiche sans supprimer son identifiant ni sa
déclinaison. Une fiche archivée peut être restaurée. La suppression définitive
est réservée à l'autorisation dédiée et échoue si un vérificateur d'usage
enregistré indique que le produit est référencé.

## Inventaire

La création d'un produit physique crée automatiquement son article Inventory
sur la déclinaison principale, sans recopier la fiche produit. L'unité `PCS`
(Pièce) est utilisée par défaut ; vous pouvez choisir une unité existante dans
le formulaire. Les services ne créent pas d'article de stock. Le seeder
`InventorySettingsSeeder` fournit un entrepôt et un emplacement par défaut ;
ils sont prêts à être utilisés pour les mouvements. Les utilisateurs autorisés
à réceptionner ou sortir du stock peuvent modifier la quantité d'un produit
actif directement depuis cette liste.

La migration `inventory_catalog_identity` remplace les anciennes tables
produits/variantes propres à Inventory et supprime toutes les données
Inventory antérieures. Exécutez-la uniquement sur une base sans données à
conserver.
