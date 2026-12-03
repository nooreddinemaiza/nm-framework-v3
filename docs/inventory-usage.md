# Guide d'utilisation du module Inventory

Inventory gère les quantités, emplacements, lots, réservations, comptages et
mouvements. L'identité commerciale des produits et déclinaisons est gérée
uniquement dans Catalog.

## 1. Prérequis

1. Configurez la base de données et activez `DB_ON=true`.
2. Exécutez les migrations de l'application, dont `catalog`,
   `inventory_catalog`, `inventory_operations` et
   `inventory_catalog_identity`, puis les seeders de permissions, de rôles et
   de paramètres Inventory.
3. La migration `inventory_catalog_identity` supprime les anciennes tables
   Catalog/Inventory et reconstruit le schéma Inventory en le reliant à Catalog.
   Elle est destructive pour les anciennes données Inventory. Ne l'exécutez
   que sur une base où ces données ne doivent pas être conservées.
4. Connectez-vous avec un rôle de niveau modérateur ou supérieur et les
   permissions Inventory nécessaires.
5. Créez vos produits dans `/dashboard/catalog` ; chaque produit physique est
   relié automatiquement à Inventory. Ouvrez ensuite `/dashboard/inventory`.

Si la base est désactivée, les routes Inventory renvoient 503. Une réponse 403
indique un niveau de rôle ou une permission manquante.

## 2. Préparer l'inventaire d'un produit

Depuis **Inventaire → Configuration → Paramètres du service** ou depuis le
bouton **Configurer** du service Produits et stocks dans **Services
installables**, le même modal regroupe les paramètres Inventory. Il comprend
la gestion multi-entrepôt, la précision des quantités, les modes de
mouvement/transaction, la vue simplifiée et les quantités par défaut. Les
valeurs sont enregistrées dans `settings` et remplacent les valeurs de
`config.php` pour Inventory.

1. À la création d'un produit **Produit** dans `/dashboard/catalog`, choisissez
   éventuellement une unité existante. Sans choix, l'unité `PCS` / `Pièce` est
   utilisée automatiquement. L'article Inventory et son lot technique `DEFAULT`
   sont créés dans la même transaction.
2. Les services ne sont pas reliés au stock.
3. Le seeder `InventorySettingsSeeder` crée des valeurs de départ réutilisables :
   la catégorie `Général`, la marque `Sans marque`, l'unité `PCS` / `Pièce`,
   l'entrepôt `Entrepôt principal` et son emplacement `Stock principal`.
   Vous pouvez les utiliser immédiatement ou les remplacer par vos propres
   valeurs. Pour un produit avec suivi par lot, ajoutez les lots réels avant
   de saisir un mouvement.

Inventory stocke uniquement les paramètres de suivi et relie l'article à
`catalog_variants.id`. Il ne copie ni le nom ni la référence. Les mouvements
restent soumis au statut actif du produit et de sa déclinaison.

## 3. Réceptionner ou sortir du stock

Dans **Enregistrer un mouvement**, choisissez le type, la déclinaison, le lot
et l'emplacement. Saisissez une quantité positive et, si utile, une référence
et un motif. Une sortie saisie positivement est déduite par le service.

Exemple :

| Champ | Valeur |
|---|---|
| Type | Réception |
| Produit | Produit et référence choisis dans Catalog |
| Lot | Lot d'arrivée, ou `DEFAULT` |
| Emplacement | Entrepôt / emplacement de stockage |
| Quantité | `10` |
| Référence | `REC-2026-0042` |
| Motif | `Réception de 10 unités` |

Après validation, les quantités totales visibles par produit sont mises à jour
sans rechargement. Les opérations utilisent le store Alpine de l'inventaire et
le client API ; les formulaires s'ouvrent dans des fenêtres modales.

Pour les opérations courantes, l'onglet **Vue simplifiée** propose **+ Ajouter** et
**− Retirer** avec une quantité préremplie à `1`. Les indicateurs signalent les
articles en rupture et les stocks faibles. Par défaut, le seuil est de `5`
unités ; un seuil minimal défini sur un article (`min_qty`) le remplace.
Le seeder initialise aussi l'affichage simplifié activé et les quantités par
défaut (`inventory.default_min_qty` = `5`,
`inventory.default_movement_quantity` = `1`). Ces paramètres et les données de
départ sont ajoutés uniquement s'ils n'existent pas déjà.

Les utilisateurs autorisés à réceptionner ou sortir du stock peuvent aussi
choisir **Modifier le stock** sur un produit actif dans `/dashboard/catalog`.
La fenêtre modale propose une opération, un entrepôt/emplacement, un lot et une
quantité ; les services n'affichent pas cette action.

## 4. Réserver, consommer ou libérer

Dans **Réserver du stock**, choisissez la déclinaison, l'emplacement et le lot,
puis indiquez une quantité et une clé de réservation unique. Pour consommer ou
libérer la réservation, entrez son identifiant et la quantité à clôturer.
Consommer retire la quantité physique ; libérer la rend disponible sans la
retirer du stock. Les opérations ne peuvent dépasser le reliquat réservé.

## 5. Effectuer un comptage

1. Consultez la quantité physique et notez l'article, l'emplacement et le lot.
2. Ouvrez un comptage avec le snapshot de référence.
3. Comptez physiquement le matériel.
4. Réconciliez le comptage avec son identifiant, la même déclinaison,
   l'emplacement, le lot et la quantité finale.

L'ajustement enregistré correspond à la différence entre le compte final et le
snapshot. Une ligne ne peut être réconciliée qu'une seule fois.

## 6. Permissions principales

| Action | Permission |
|---|---|
| Consulter les quantités et le journal | `inventory.stock.view` |
| Consulter/configurer les articles et unités | `inventory.catalog.view` / `inventory.catalog.manage` |
| Consulter les entrepôts | `inventory.warehouse.view` |
| Gérer les unités, paramètres de suivi et lots | `inventory.catalog.manage` |
| Créer un entrepôt | `inventory.warehouse.manage` |
| Réceptionner / sortir du stock | `inventory.stock.receive` / `inventory.stock.issue` |
| Ajuster le stock | `inventory.stock.adjust` |
| Réserver, consommer ou libérer | `inventory.stock.reserve` |
| Démarrer et réconcilier un comptage | `inventory.stock.count` |

La route exige aussi une session authentifiée et un rôle d'au moins modérateur ;
une permission ne relève pas le niveau du rôle.

## 7. Périmètre et précautions

- `multi_warehouse` est désactivé par défaut ; dans ce mode, la création d'un
  entrepôt supplémentaire est bloquée. Les mouvements restent possibles dans
  les emplacements actifs déjà configurés.
- Le lot `DEFAULT` est réservé au mode sans traçabilité.
- Les quantités utilisent un point décimal (`1.5`) et jusqu'à six décimales.
- Les transferts complets, la gestion des numéros de série et les rapports ne
  sont pas encore proposés par l'interface.
- L'archivage d'un produit Catalog conserve ses identifiants. Inventory refuse
  les nouveaux mouvements pour un produit ou une déclinaison inactifs.
- Validez les migrations et les parcours transactionnels sur le moteur de base
  de données réellement déployé avant la mise en production.

## 8. Réductions commerciales

Le sous-service Discount est inclus dans Inventory et est accessible depuis la
façade `InventoryFacade` avec `discounts()`. Il permet de créer, modifier,
activer, désactiver et consulter les réductions, puis de calculer le tarif d'un
produit Catalog sans modifier son prix enregistré. Dans `/dashboard/inventory`,
l'onglet **Réductions** permet aux personnes autorisées de gérer l'historique et
les périodes, et de calculer le prix d'une déclinaison active tarifée. Le bouton
**Prix remisé** est également disponible depuis les lignes de produits du stock.
Depuis Produits, Catégories ou Marques, **Configurer les réductions** ouvre un
modal sur la vue courante : il liste les réductions de cette cible et permet
d'en créer, modifier ou activer/désactiver une directement. Pour changer le
taux, cliquez sur **Modifier**, changez sa valeur (par exemple `15.00` pour
15 %) et, si nécessaire, sa période, son type ou son état, puis enregistrez.
Une réduction fixe demande également une devise en majuscules (par exemple
`MAD`).
La liste Produits affiche aussi, pour chaque produit actif tarifé, le prix
remisé applicable. Cliquez dessus pour comparer les prix avec et sans
réduction. Cette colonne se met à jour après une modification de réduction.

Sur la fiche publique `/products/{slug}`, les visiteurs voient également le
prix habituel barré, le prix remisé, l'économie et le détail des
promotions applicables, y compris celles héritées de la catégorie ou de la
marque du produit. Les autres pages publiques de navigation par catégorie ou
marque ne sont pas proposées actuellement.
Le résultat affiche le prix initial/final, l'économie, sa proportion et le
nombre de réductions appliquées ; il ne modifie pas le prix Catalog.

Les permissions de lecture et de gestion sont respectivement
`inventory.discount.view` et `inventory.discount.manage`. Les gestionnaires
peuvent aussi consulter les tarifs et les calculer. La création et la
modification prennent en charge les cibles Marque, Catégorie et Produit.
Saisissez les heures de début et de fin en UTC ; l'intervalle de validité est
`starts_at <= instant < ends_at`.

Le calcul programmatique peut cibler un produit ou une déclinaison précise :

```php
$result = $inventory->discounts()->calculateForProduct($productId);
$variantResult = $inventory->discounts()->calculateForVariant($variantId);
$snapshot = $result->toArray();
```

Le point d'entrée expose également `create($data)`, `update($id, $data)`,
`activate($id)`, `deactivate($id)`, `delete($id)`, `find($id)` et
`forTarget($type, $targetId)`. Les données de création comprennent
`target_type`, `target_id`, `discount_type` (`percentage` ou `fixed`), `value`,
`starts_at`, `ends_at` et, pour une remise fixe, `currency`. Les dates doivent
être des date-heures ISO (avec fuseau explicite facultatif) et sont converties
en UTC.

Les périodes sont stockées et comparées en UTC selon l'intervalle
`starts_at <= instant < ends_at`. Une réduction fixe exige une devise identique
à celle de la déclinaison tarifée. `delete($id)` désactive la réduction et
conserve son historique. Les types de cibles sont fournis par des gestionnaires
enregistrés dans `DiscountTargetRegistry`; de nouveaux gestionnaires peuvent
être enregistrés sans changer le résolveur ni le calculateur. Un gestionnaire
fournit le type, sa priorité, la validation et le verrouillage de ses cibles,
ainsi que la liste des identifiants concernés pour un produit.

La migration `inventory_discounts` est installée avec le service parent
**Gestion des produits et des stocks**. Le calcul renvoie un instantané
structuré (prix initial/final, économie, devise, instant et détail des remises)
qui peut être enregistré par le futur parcours de commande.

## Routes exposées

| Méthode | Route | Usage |
|---|---|---|
| `GET` | `/dashboard/inventory` | Tableau de bord Inventory |
| `POST` | `/dashboard/inventory/catalog/units` | Créer une unité |
| `POST` | `/dashboard/inventory/catalog/items` | Relier un ancien produit Catalog non encore associé |
| `POST` | `/dashboard/inventory/catalog/lots` | Créer un lot |
| `POST` | `/dashboard/inventory/warehouses` | Créer un entrepôt et son premier emplacement |
| `POST` | `/dashboard/inventory/movement` | Réception, sortie ou ajustement |
| `POST` | `/dashboard/inventory/reserve` | Réserver du stock |
| `POST` | `/dashboard/inventory/reserve/consume` | Consommer une réservation |
| `POST` | `/dashboard/inventory/reserve/release` | Libérer une réservation |
| `POST` | `/dashboard/inventory/count/start` | Ouvrir un comptage |
| `POST` | `/dashboard/inventory/count/reconcile` | Réconcilier un comptage ouvert |
| `POST` | `/dashboard/inventory/discounts/save` | Créer ou modifier une réduction |
| `POST` | `/dashboard/inventory/discounts/status` | Activer ou désactiver une réduction |
| `POST` | `/dashboard/inventory/discounts/calculate` | Calculer le tarif d'une déclinaison |
| `GET` | `/dashboard/inventory/discounts/target` | Lister l'historique d'une cible |
