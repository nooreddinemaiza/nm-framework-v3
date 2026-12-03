# Architecture du service Ventes

Le service distribué est le paquet indépendant `sales-service`. Son provider,
ses contrôleurs, ses routes, ses vues, ses migrations, ses ressources et ses
permissions vivent dans le paquet; les anciens contrôleurs et composants Sales
de `src/App` ont été retirés. Le framework ne fournit que ses contrats et
services partagés.

## Statut

Phase 1 est implémentée côté code : service installable/provider/migrations,
état global activé, applications, scopes, clés API, modules et paniers
persistants. La phase 2 est partielle : tarif explicite par taux fiscal plat,
revalidation de prix/disponibilité au checkout, création idempotente de
commande, snapshots, transitions et événements outbox. Un parcours public de
boutique est maintenant relié à Ventes : adaptateurs locaux catalogue/stock,
checkout invité asynchrone et suivi de commande vérifié par référence et
coordonnées client. Le paiement en ligne, les réservations de stock, l'API HTTP inter-service
générique, les connecteurs externes et le worker outbox restent à implémenter.

L'installation réelle, le rollback DB et les scénarios de concurrence ne
peuvent pas être exercés car PHP n'expose aucun pilote PDO dans cet
environnement. Aucun composant de `src/Core` n'est modifié.

Vérifications locales disponibles :

- `php tests/sales/run.php` — domaine, dépendance Inventory déclarée et
  construction/rollback structurels des migrations du paquet avec un Schema
  Builder de test sans base ;
- `php bin/check-sales-dependencies.php` — contrôle ciblé du code et des assets
  Ventes.

## Positionnement

Ventes est un service consommé par d'autres services PHP de l'application. Il
utilise les providers, le conteneur, le Database, les routes, les permissions,
les vues, le cache et le journal natifs. Son manifeste indépendant déclare la
dépendance obligatoire `inventory-service`, utilisée par ses adaptateurs de
catalogue, de tarification et de stock. Les applications clientes et leurs
modules sont activés dans le stockage Sales.

La boutique web de référence utilise ces adaptateurs locaux pour lire et
revalider les produits, réductions et quantités. Une fonctionnalité externe
non configurée n'est jamais présentée comme une disponibilité ou un paiement
fictif. Le suivi client est disponible sur `/suivi-commande`; la navigation
publique du catalogue affiche son lien lorsque la boutique Sales est active.
La création initiale d'applications est limitée aux comptes SuperAdmin actifs
du framework ; aucun secret de connecteur n'est accepté dans la configuration
JSON publique.

## Schéma de composants

```mermaid
flowchart LR
  SHOP["Service Boutique"] --> FACADE["Façade SalesPlatform"]
  RESTO["Service Restaurant"] --> FACADE
  BOOKING["Service Réservation"] --> FACADE
  CLIENT["Routes / composants de vue"] --> HTTP["Adaptateur HTTP Sales"]
  HTTP --> FACADE
  FACADE --> CONTEXT["Contexte application/tenant"]
  FACADE --> REGISTRY["Registre Sales<br/>modules et connecteurs activés"]
  FACADE --> CART["Panier · checkout"]
  FACADE --> PRICE["Tarification · promotions"]
  FACADE --> ORDERS["Devis · commandes · exécution"]
  FACADE --> DOCS["Facturation · paiements · retours"]
  CART --> PORTS["Ports catalogue / disponibilité / paiement / livraison"]
  ORDERS --> OUTBOX["Outbox / Inbox Sales"]
  OUTBOX --> WORKER["Commandes de traitement Sales"]
  PORTS --> ADAPTERS["Adaptateurs configurés<br/>interne · REST · fichier"]
  ADAPTERS --> SYSTEMS["Systèmes externes facultatifs"]
  FACADE --> DB["Core Database<br/>tables préfixées sales_"]
  WORKER --> DB
  FACADE --> FRAMEWORK["Core DI · sécurité · routes · événements · templates · logs"]
```

## Frontières et règles

- **Domaine** : montants, quantités, états et calculs purs dans des classes
  testables sans base.
- **Application** : cas d'usage qui appliquent contexte, modules activés,
  permissions et transactions.
- **Stockage** : repositories Sales utilisant `Core\Database\Connection` et
  ajoutant systématiquement le scope du contexte. Aucun contrôleur ne compose
  lui-même un filtre d'isolation.
- **Ports** : interfaces Sales pour catalogue, disponibilité, paiement et
  livraison. Les adaptateurs normalisent les systèmes externes sans propager
  leur modèle au domaine.
- **Effets externes** : outbox/inbox Sales transactionnelles, reprise
  idempotente et dead-letter. L'EventDispatcher synchrone ne remplace pas
  l'outbox durable.
- **Extensions** : déclaration/configuration via Sales ; pas de chargement
  automatique de code arbitraire dans le processus web.
- **Vues** : helpers et composants natifs consomment les mêmes cas d'usage ;
  toute sortie HTML est échappée. Le dashboard et le checkout utilisent le
  client API partagé pour éviter les rechargements de page.

## Tableau de bord des commandes

Le tableau de bord `/dashboard/sales` expose les commandes paginées, une
recherche par référence/numéro/client/article, les filtres par état, dates,
montant et quantité totale, ainsi que les statistiques par
devise (chiffre d'affaires, panier moyen, pièces vendues et répartition d'état).
Le personnel autorisé peut créer une commande manuelle, modifier ses
coordonnées (et les lignes des commandes manuelles), appliquer les transitions
d'état permises, supprimer une ou plusieurs commandes, télécharger leur PDF
avec référence QR, et envoyer un e-mail avec l'état, la référence client, une
pièce jointe autorisée ou le PDF. L'envoi n'est proposé que lorsque le service
Mailing est activé.
Les modifications de lignes du checkout restent protégées pour ne pas altérer
les snapshots de prix/taxes d'une commande client.

L'accès est contrôlé par les permissions
`sales.orders.view` et `sales.orders.manage` ; les transitions passent par le
service de commandes existant, vérifient la version attendue, et utilisent le
middleware CSRF. Les deux permissions sont déclarées dans `PermissionSeeder` ;
`RolePermissionSeeder` les accorde au rôle `admin`, tandis que les rôles
personnel peuvent recevoir l'une ou l'autre permission via la gestion des rôles.

En attendant une résolution de tenant liée à l'utilisateur connecté, le
tableau de bord limite explicitement ses lectures et mutations aux commandes
et applications dont `tenant_id` est `NULL`. Les commandes tenant ne sont
donc pas exposées aux membres du personnel sans contexte tenant.

Le PDF utilise `Core\Support\PDF`, le QR de référence utilise `Core\QrCode`,
les courriels utilisent `App\Services\Mail`/`Core\Mail`, et toutes les lectures
et écritures métier restent dans `SalesOrderRepository` via
`Core\Database\Connection`.

Les commandes nouvellement créées reçoivent une référence aléatoire de 64 bits
dont l'empreinte est également stockée. `/suivi-commande` exige la référence,
l'e-mail et le téléphone vérifiés avant de retourner uniquement le statut et
les lignes de la commande.

La page `/dashboard/sales/statistics` présente le classement des produits vendus
et les ruptures de stock ; une fiche produit est accessible depuis son menu
d'actions. Elle détaille les ventes terminées, les mouvements de stock et le
stock disponible, avec export CSV et PDF généré par `Core\Database\Stats` /
`Core\Support\PDF`. Le profit brut est une estimation calculée à partir du coût
d'achat courant de la déclinaison, car les snapshots de vente ne contiennent pas
de coût historique.

## Modules et dépendances

| Module | Dépendances |
|---|---|
| Applications et contexte | Database, authentification fournie par le service appelant ou clé d'application |
| Registre de sous-services | Contexte |
| Clients | Contexte |
| Catalogue Gateway | Contexte, `CatalogPort`, cache facultatif |
| Disponibilité Gateway | Contexte, `StockPort` |
| Pricing/Promotions | Contexte, profil |
| Panier | Contexte, Clients facultatif, catalogue, disponibilité, pricing |
| Checkout | Panier, catalogue, disponibilité, pricing, commandes ; paiement facultatif selon configuration |
| Devis | Contexte, clients/pricing ; conversion vers commandes |
| Commandes | Contexte, profil, outbox |
| Exécution | Commandes, profil, `ShippingPort` facultatif |
| Facturation | Commandes, séquences transactionnelles |
| Paiements | Commandes, `PaymentPort` |
| Retours/SAV | Commandes, paiements et disponibilité facultatifs |
| Notifications | Outbox et `NotificationPort` |
| Reporting | Documents commerciaux scoppés |
| Extensions/SDK | Ports et hôte d'extension configuré |
| Kit de vues | Façade PHP ou adaptateur HTTP |

Le Panier est activable seul et peut être créé/lu sans autre module ; l'ajout
d'une ligne exige aussi `catalog` et `availability`. Checkout exige `cart`,
`catalog`, `availability`, `pricing` et `orders`. Le pricing livré demande une
configuration explicite `tax_mode` (`none` ou `exclusive`) et
`tax_basis_points` ; l'arrondi est half-up par ligne. Les taxes inclusives,
promotions, frais et taux par ligne ne sont pas livrés.

## Profils

`generic`, `retail`, `restaurant`, `service` implémentent le même contrat de
profil : validation des attributs de lignes, modes de service, transitions
d'état permises, règles et événements métier. Les profils ne sont pas des
conditions codées dans les repositories. Un profil tiers sera intégré via le
contrat vertical du service et non par modification de `src/Core`.

## Isolation

Chaque enregistrement métier porte `application_id` et un `tenant_id` lorsque
le consommateur fournit un tenant. Les appels PHP prennent un contexte
explicitement construit par le service consommateur authentifié ; le contrôleur
ne peut pas accepter un `application_id` arbitraire du payload. Les identifiants
externes de produits et stocks restent opaques.

Les clés d'isolation uniques et les filtres SQL suivent ce périmètre. Les tests
doivent créer deux applications, puis vérifier que les identifiants de l'une
ne permettent ni lecture ni mutation des données de l'autre.

## Fiabilité

Les mutations importantes (création de commande, paiement constaté, facture,
événement sortant) sont transactionnelles. `sales_outbox` est écrit dans la
même transaction ; le worker réclame les messages de manière atomique selon le
moteur Database retenu, déduplique avec `event_id`, applique des reprises
bornées et conserve les échecs en état dead-letter. Les callbacks `afterCommit`
peuvent accélérer une livraison, mais le stockage outbox reste la source de
vérité.

La facture réserve un numéro par `(tenant_id, application_id, series)` dans la
transaction de création. La garantie de concurrence sera validée sur le moteur
de production ; SQLite ne sert pas à prouver le verrouillage concurrent.

## Décisions

1. **Service applicatif, pas framework séparé** — suivre le mécanisme des
   services installables Produits/Stocks.
2. **Isolation Ventes** — implémenter contexte et repositories Sales scoppés ;
   ne pas supposer que Catalog/Inventory existants sont isolés par consommateur.
3. **Pas de dépendance obligatoire aux connecteurs** — les ports sont internes ;
   les connecteurs et accès réseau sont inactifs tant que non configurés.
4. **Argent exact** — stockage et calcul en unités mineures entières et ratios
   explicites ; aucun `float` monétaire.
5. **Documents figés** — snapshots de ligne/prix/taxe sur commandes et factures ;
   correction par avoir/document compensatoire.
6. **Au moins une fois, pas « exactement une fois »** — déduplication et
   idempotence sont obligatoires pour les consommateurs de messages.
7. **Pas de code externe in-process** — les limites d'isolation des extensions
   sont décrites et le défaut est désactivé tant que l'hôte isolé n'est pas
   disponible.

## Hypothèses et limites

- PHP minimum 8.3, conformément au brief.
- Le moteur de données est celui configuré dans le service Database existant ;
  aucune dépendance nouvelle ni pilote n'est installée par Ventes.
- Les clés d'application expirent au bout de 90 jours par défaut. Les clés
  d'idempotence de panier sont conservées sans expiration pour ne pas permettre
  qu'un retry ancien recrée un effet métier ; une politique de purge n'est pas
  encore fournie.
- Le port de disponibilité ne réserve pas de stock. Checkout revalide avant la
  transaction, mais ne garantit pas une réservation atomique contre un système
  de stock concurrent ; ne pas assimiler la commande `pending` à une sortie de
  stock confirmée.
- La tarification ne couvre pour l'instant que le taux fiscal plat configuré
  par application. Le déploiement doit fournir une politique fiscale valide
  avant d'activer Checkout ; aucun calcul légal multi-taux n'est revendiqué.
- Le tenant est optionnel pour les services sans organisation ; `application_id`
  reste toujours requis pour les données consommateur.
- Les règles fiscales légales et la numérotation locale sont configurées par
  application ; elles ne sont pas déclarées conformes à une juridiction avant
  validation par le déploiement.
- L'environnement de développement audité ne fournit aucun driver PDO ; les
  tests de DB ne peuvent être déclarés passants avant exécution sur un moteur
  configuré.

## État de livraison

Les phases sont suivies dans le brief. Ce fichier couvre la phase de conception
uniquement ; les migrations, cas d'usage, interfaces HTTP, connecteurs, vues et
tests doivent être indiqués comme livrés uniquement après leur implémentation
et leur validation.
