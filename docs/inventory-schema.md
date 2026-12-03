# Modèle relationnel Catalog et Inventory

## Source de vérité

Catalog possède l'identité des produits, leur nature et statut, leurs
catégories et marques, ainsi que les déclinaisons et références. Inventory ne
duplique plus ces données : chaque article suivi référence exactement une
déclinaison Catalog.

```mermaid
erDiagram
    CATALOG_CATEGORIES ||--o{ CATALOG_PRODUCTS : classe
    CATALOG_BRANDS ||--o{ CATALOG_PRODUCTS : marque
    CATALOG_PRODUCTS ||--|{ CATALOG_VARIANTS : declinaison
    CATALOG_VARIANTS ||--o| INVENTORY_ITEMS : suivi
    INVENTORY_UNITS ||--o{ INVENTORY_ITEMS : unite
    INVENTORY_ITEMS ||--o{ INVENTORY_ITEM_LOTS : lots
    INVENTORY_WAREHOUSES ||--|{ INVENTORY_LOCATIONS : contient
    INVENTORY_ITEMS ||--o{ INVENTORY_STOCK_BALANCES : solde
    INVENTORY_ITEMS ||--o{ INVENTORY_STOCK_LEDGER_ENTRIES : journal
```

Le produit simple reçoit une déclinaison principale dans `catalog_variants`.
Les ventes, l'achat et Inventory peuvent donc partager `variant_id`. Dans
Inventory, les mouvements, lots, soldes, réservations et journaux ciblent
`inventory_items.id`, qui contient une FK `variant_id` unique vers
`catalog_variants.id`.

## Tables Catalog

La migration `catalog` crée :

| Table | Responsabilité | Contraintes principales |
|---|---|---|
| `catalog_products` | Nom, description, nature (`goods`/`service`), statut, catégorie, marque, fabricant et slug | Slug unique ; index de statut, catégorie et marque |
| `catalog_variants` | SKU, prix indicatif, devise, libellé et statut de la déclinaison | SKU unique ; combinaison unique par produit |
| `media` / `catalog_product_media` | Fichiers et liens descriptifs associés aux produits | Média stocké lié à la fiche ; liens externes HTTPS ; légende et ordre |
| `catalog_categories` | Catégories hiérarchiques | FK parent restrictive ; ordre et profondeur vérifiée par Catalog |
| `catalog_brands` | Référentiel des marques | Nom unique |

Le service Catalog crée une déclinaison par défaut et, pour chaque produit
physique (`goods`), l'article Inventory associé dans la même transaction.
L'unité choisie est enregistrée dans `reference_unit_id` ; sans choix explicite,
`PCS` (Pièce) est créée/utilisée. Les services n'ont pas d'article Inventory.

## Tables Inventory d'identité stockable

La nouvelle migration `inventory_catalog` crée les tables suivantes :

```sql
CREATE TABLE inventory_items (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    variant_id BIGINT UNSIGNED NOT NULL UNIQUE,
    reference_unit_id BIGINT UNSIGNED NOT NULL,
    type VARCHAR(20) NOT NULL DEFAULT 'stock',
    status VARCHAR(20) NOT NULL DEFAULT 'active',
    track_inventory BOOLEAN NOT NULL DEFAULT TRUE,
    tracking_mode VARCHAR(20) NOT NULL DEFAULT 'none',
    track_expiration BOOLEAN NOT NULL DEFAULT FALSE,
    allow_decimal_quantity BOOLEAN NOT NULL DEFAULT TRUE,
    quantity_scale TINYINT UNSIGNED NOT NULL DEFAULT 6,
    allow_negative_stock BOOLEAN NOT NULL DEFAULT FALSE,
    min_qty DECIMAL(18,6) NULL,
    max_qty DECIMAL(18,6) NULL,
    picking_strategy VARCHAR(10) NULL,
    archived_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    FOREIGN KEY (variant_id) REFERENCES catalog_variants(id) ON DELETE RESTRICT,
    FOREIGN KEY (reference_unit_id) REFERENCES inventory_units(id) ON DELETE RESTRICT
);
```

`inventory_items` ne possède ni `product_id`, ni `sku`, ni copie de nom :
l'identité et la référence se lisent par la jointure vers
`catalog_variants` puis `catalog_products`. `UNIQUE(variant_id)` garantit
qu'une déclinaison ne reçoit pas plusieurs configurations de stock.

Les autres tables d'identité Inventory restent responsables des unités,
entrepôts, emplacements, lots et numéros de série. Les tables de mouvements,
comptages, ledger, soldes, allocations, réservations et outbox restent dans
`CreateInventoryOperationsTables`; toutes les références d'opération ciblent
`item_id`, jamais une copie de la déclinaison ou du produit.

## Réductions commerciales

La migration `inventory_discounts` crée une table polymorphique autonome :

```sql
CREATE TABLE discounts (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    target_type VARCHAR(100) NOT NULL,
    target_id BIGINT UNSIGNED NOT NULL,
    discount_type VARCHAR(20) NOT NULL,
    value DECIMAL(12,2) NOT NULL,
    currency CHAR(3) NULL,
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX discounts_target_index (target_type, target_id),
    INDEX discounts_period_lookup_index (target_type, target_id, is_active, starts_at, ends_at)
);
```

Il n'y a volontairement aucune FK ni unicité `(target_type, target_id)` :
les gestionnaires enregistrés valident et verrouillent leur cible, tandis que
le service refuse transactionnellement les périodes actives qui se chevauchent.
Les valeurs positives, le plafond de 100 % et la devise des montants fixes sont
validés par l'application. Les anciennes périodes restent consultables par
cible, même après désactivation.

## Règles d'intégrité appliquées par les services

- Un article Inventory n'est créé que pour une déclinaison d'un produit
  Catalog de type `goods`.
- Les produits physiques créés dans Catalog sont reliés automatiquement ;
  les anciens produits encore sans article peuvent être reliés depuis Inventory.
- Les nouveaux mouvements, réservations et comptages sont refusés pour un
  article inactif, une déclinaison inactive ou un produit archivé/inactif.
- Catalog archive les produits sans supprimer les IDs. Les FKs Inventory sont
  `RESTRICT`; une variante référencée ne peut pas être supprimée en cascade.
- Les codes SKU sont lus depuis Catalog et ne sont jamais une clé étrangère.
- Les quantités utilisent `DECIMAL(18,6)` et aucune arithmétique flottante.
- Chaque solde est unique pour `(item_id, location_id, lot_id)`.
- Un lot ou une série ne peut être utilisé que par l'article auquel il
  appartient ; les services vérifient cette cohérence dans la transaction.

Le `Blueprint` n'expose pas de contraintes CHECK génériques ni de clés
étrangères composites ; les validations croisées restent dans les services.
Les opérations SQL directes sur les soldes et le ledger sont exclues.

## Migrations et mise à niveau

Ordre d'installation :

1. migrations système et d'accès ;
2. `catalog` ;
3. `inventory_catalog` (schéma historique nécessaire au chemin de rollback) ;
4. `inventory_operations` ;
5. `inventory_catalog_identity`, qui reconstruit les tables Inventory sur le
   nouveau modèle lié à Catalog.
6. `inventory_reservation_allocation_timestamps`, qui ajoute les colonnes
   `created_at` et `updated_at` aux allocations de réservation si elles
   manquent. Les deux colonnes sont utilisées lors de la création et du
   traitement d'une allocation.

   La migration d'identité marque son exécution dans une table interne présente
   uniquement jusqu'au rollback ; cette table n'est pas utilisée par les
   opérations Inventory.
7. `inventory_discounts`, qui ajoute le sous-service Discount au service parent
   sans modifier les tables de stock existantes.

**Attention :** `inventory_catalog_identity` supprime les anciennes tables
Inventory et recrée leurs structures. Elle supprime donc les anciennes unités,
articles, entrepôts, lots, mouvements, soldes et réservations. Pour cette
installation, l'opérateur a confirmé qu'aucune donnée ne doit être conservée.
Ne rejouez pas cette migration sur une installation contenant des données à
garder. Son rollback rétablit l'ancien schéma, mais ne restaure aucune donnée
supprimée.

La configuration cible MySQL/InnoDB. Vérifiez la migration sur le moteur et la
version déployés avant une mise en production ; aucun pilote PDO n'est actif
dans l'environnement de développement ayant servi à cette livraison.
