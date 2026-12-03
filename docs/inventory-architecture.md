# Architecture du module Inventory

Le paquet indépendant distant `inventory-service` est la version à installer.
Les instructions App ci-dessous décrivent l'ancienne génération conservée
dans la sauvegarde et ne correspondent plus à la liste locale d'installation.

## Statut

Audit du framework réconcilié avec la spécification Inventory 2.1. L'extension
générique transactionnelle M1/M2, les fondations Inventory et le sous-service
Discount (persistance, cibles extensibles, résolution, calcul et intégration à
la façade Inventory) sont implémentés. La validation transactionnelle sur un
vrai serveur MySQL reste nécessaire avant la mise en production. Le schéma
relationnel de référence est décrit dans
`docs/inventory-schema.md`.

## Installation du service

Le catalogue des services installables est défini dans
`App\Services\Installation\InstallableServiceCatalog`. Le service « Gestion des
produits et des stocks » regroupe les migrations du catalogue produits et de
l'inventaire. Les migrations de ce service sont exclues de l'installation
principale et ne sont exécutées qu'à son installation depuis
`/dashboard/settings/services`.

La désactivation conserve les tables et leurs données par défaut. L'écran
demande explicitement de les conserver ou de supprimer le schéma du service ;
la suppression annule uniquement les migrations qui lui appartiennent. Les
futurs services peuvent être ajoutés au catalogue avec leurs propres clés de
migration et bénéficier du même parcours.

## Audit des capacités natives

| Besoin | Composant trouvé | État / décision |
|---|---|---|
| Accès aux données | `Core\Database\Model`, `QueryBuilder`, `Connection` | Les opérations CRUD utilisent les modèles et le QueryBuilder. La connexion est réservée aux frontières transactionnelles ; aucune requête SQL directe ni accès PDO n'est effectué dans le module. |
| Transactions | `Core\Database\Connection` | `transaction()` rejoint via savepoint sur MySQL/PostgreSQL/SQLite ; succès imbriqué ne commit pas l'hôte. `beginTransaction()` conserve son ancien comportement idempotent. Un rollback imbriqué marque rollback-only ; le `commit()` hôte annule puis lève `TransactionRollbackOnlyException`. |
| Verrouillage | `QueryBuilder::lockForUpdate()` | Le QueryBuilder compile le verrouillage de ligne pour les moteurs qui le prennent en charge. SQLite ne garantit pas de verrouillage de ligne équivalent. |
| Schéma et migrations | `Core\Database\Schema\{Migration,Migrator,SchemaBuilderInterface}` et registre applicatif `src/App/Migrations/AddMigrationHere.php` | Disponibles. Ajouter des migrations réversibles et les enregistrer dans le registre existant. Vérifier les contraintes et types portables par moteur. |
| Validation | `Core\Support\Data\Data` et règles de `Core\Validation` | Les entrées sont validées par `Data`; les validations métier croisées restent dans les services du domaine et leurs erreurs HTTP identifient le champ concerné. |
| Configuration | `Core\Config\Config`, `Core\Config\Environment`, `config/` et `.env` | Disponible. Déclarer les options Inventory dans le système existant, sans nouveau chargeur. |
| Injection | `Core\Container\ContainerInterface`, providers et autowiring | Disponible. Enregistrer les services et contrats avec le conteneur natif. |
| Autorisations | `Core\Security\Authorization\Gate`, `PermissionMiddleware`, permissions et rôles applicatifs | Disponible. Contrôler les permissions dans les opérations sensibles, sans rôle codé en dur. |
| Sessions / CSRF | `SessionInterface`, `CsrfTokenManager`, `CsrfMiddleware` | Disponibles pour les parcours HTTP. |
| Fichiers | `Core\Filesystem` et `Core\Security\FileManager` | Disponibles ; aucun stockage local spécifique au module n'est prévu. |
| Journaux | `Core\Logging\LoggerInterface` / `LogManager` | Disponible. |
| Tâches planifiées / files | `Core\Queue` et commandes `Core\Console` | File et commandes disponibles ; aucun ordonnanceur natif identifié. L'expiration périodique restera une intégration à une tâche planifiée externe/applicative, sans planificateur parallèle. |
| Notifications | `App\Models\Notification` et migrations de notifications | Système applicatif présent ; son API devra être auditée avant toute intégration Inventory. |
| Événements | `Core\Events\EventDispatcher`, `Connection::afterCommit()` | Le dispatcher reste synchronique ; la connexion expose désormais un hook après commit externe. L'outbox reste requise pour assurer la livraison après crash et le rattrapage. |
| Cache | `Core\Cache\CacheManager` | Disponible, mais non utilisé pour Discount dans cette version : les lectures directes évitent toute invalidation périmée des cibles et des échéances. |
| Pagination / filtres / export | `Core\Database\Paginator`, QueryBuilder et exports `Core\Database\Stats\Export` | Briques natives disponibles ; à réutiliser après stabilisation du noyau. |
| HTTP / API | `Core\Routing`, `Core\Http\Request`, `JsonResponse` | Disponibles. Une surface API complète n'est pas présumée avant audit de ses conventions. |
| Traductions | `Core\Translation\Translator` | Disponible. |
| Horloge | `Core\Support\Date` | Utilitaire disponible ; aucune abstraction d'horloge injectée identifiée. La testabilité des dates sera réévaluée avant les tests opérationnels. |
| Arithmétique décimale | Colonnes `DECIMAL` dans `Blueprint`, `App\Sales\Domain\Money` | `Money` couvre les unités monétaires mineures; Discount conserve exactement les décimales successives par opérations entières sur chaînes, puis applique l'arrondi monétaire half-up final. Aucun flottant n'est utilisé. |
| Tests | Scripts PHP autonomes du dépôt | `php tests/inventory/discount/run.php` vérifie le calcul, les cibles personnalisées, la validation et la migration ; `php tests/sales/run.php` couvre les régressions Sales. Aucun pilote PDO n'est actif dans le CLI : l'exécution SQL et les tests de concurrence doivent encore être validés sur MySQL réel. |

### Portée des moteurs de base de données

La configuration de développement cible MySQL. Le framework comporte des
grammaires et constructeurs de schéma MySQL, PostgreSQL et SQLite. Pour les
garanties de concurrence du ledger, la première version doit cibler un moteur
transactionnel MySQL ou PostgreSQL ; SQLite ne peut servir que pour les tests
qui ne prétendent pas démontrer le verrouillage concurrent.

## Décisions de conception retenues par défaut

| Décision | Valeur proposée | Justification |
|---|---|---|
| Périmètre Inventory | Stocks et réductions commerciales ; intégrations par contrats | Discount reste dans le service Inventory et fournit un résultat tarifaire réutilisable sans créer de commande ou modifier Catalog. |
| Multi-entrepôts | Pris en charge, désactivé par défaut | Compatible avec le mode simple et les usages logistiques. |
| Variantes | SKU indépendant pour chaque variante | Permet l'identification univoque d'un item stockable. |
| Lots et séries | Activables par item | Le suivi ne doit pas être imposé à tous les domaines. |
| Valorisation | Contrat d'extension seulement ; aucune valorisation simulée | Respecte le périmètre du noyau et évite des coûts incomplets. |
| Unicité SKU / séries | Globale | Aucun mécanisme multi-tenant n'a été identifié dans l'application. |
| Réceptions partielles | Oui pour transferts ; réception ordinaire selon besoin documenté | Le transfert partiel est explicitement requis ; la réception d'achat n'est pas une dépendance du noyau. |
| Antidatage | Désactivé | Aligné sur la configuration recommandée. |
| Mouvements pendant inventaire | `snapshot_adjust` | Cohérent avec le comportement recommandé et évite un gel global. |
| Organisations | Pas de partitionnement tenant dans la première version | À revoir si le framework acquiert un contrat natif de tenancy. |
| SGBD | MySQL comme cible de référence ; PostgreSQL à confirmer ; SQLite hors garantie de concurrence | Les verrous de ligne et l'atomicité doivent être vérifiés sur le moteur effectif. |
| Séries | Numéro unique global ; une unité par ligne | Recommandation du glossaire et choix global d'unicité faute de tenancy. |
| Arrondis de quantités | Précision configurable, calcul décimal sans flottant | L'échelle globale par défaut reste 6 ; les règles d'arrondi seront fixées dans le contrat `Quantity` et couvertes par tests. |
| Transactions imbriquées | `join` par défaut, `own_only` configurable | `Connection::transaction()` participe via savepoint ; un échec imbriqué marque l'hôte rollback-only. Inventory n'appellera pas directement begin/commit/rollback. |
| Événements | Outbox derrière `StockEventEmitterInterface` + `Connection::afterCommit()` | Persistance dans la transaction, relais après commit ; livraison au moins une fois et déduplication consommateur par `event_id`. |
| Relais périodique | Commande CLI de rattrapage si aucun scheduler natif n'existe | Pas de scheduler autonome. Le drain immédiat n'est sûr qu'après connaissance du commit externe ; la commande CLI reste le mécanisme de rattrapage. |

## M1–M3 : manques, décisions et état

| ID | Manque | Impact | Extension générique proposée | Solution transitoire proposée |
|---|---|---|---|---|
| M1 | Transactions imbriquées non sûres | Commit prématuré ou validation partielle | Savepoints et rollback-only natifs dans `Connection` | Implémentation livrée ; `TransactionBoundary` Inventory utilisera uniquement `Connection::transaction()` |
| M2 | Pas d'événements après commit | Événements fantômes/perdus | Hook `Connection::afterCommit()` | Hook livré ; outbox Inventory + relais restent nécessaires à la livraison durable |
| M3 | Scheduler/relais périodique non identifié | Outbox non relayée sans exécution récurrente | Réutiliser un scheduler natif s'il existe | Aucun scheduler trouvé ; fournir une commande CLI native à planifier en exploitation |

### Garanties et compatibilité transactionnelles

- Les transactions de premier niveau conservent leur API. Les appels imbriqués
  à `Connection::transaction()` utilisent des savepoints ; une erreur imbriquée
  annule la participation, marque la transaction hôte *rollback-only* et
  interdit son commit. `beginTransaction()` garde son comportement historique
  idempotent en présence d'une transaction active.
- Les garanties rollback-only et callbacks exigent que le commit/rollback hôte
  passe par `Connection`. Une transaction terminée directement via PDO ne peut
  pas être interceptée ; le nouveau code métier doit utiliser l'abstraction.
- Les callbacks `afterCommit` sont exécutés après le commit externe. Une
  exception de callback est remontée comme `AfterCommitCallbackException` et
  signifie que les données sont déjà commitées.
- Le module conservera l'outbox transactionnelle : un callback mémoire ne
  suffit pas à survivre à un crash après commit.
- Les extensions du cœur restent génériques, optionnelles à l'usage, sans
  nouvelle dépendance, et doivent préserver les appels transactionnels
  autonomes existants.

La stratégie M1/M2 est arbitrée et le modèle relationnel/DDL proposé figure
dans [`inventory-schema.md`](./inventory-schema.md). Les décisions non
bloquantes suivent les recommandations de la spécification 2.1 ; aucune
dépendance externe n'est requise.

## Interface et routes actuelles

La page de travail est disponible sur `GET /inventory` dans le tableau de bord.
Elle affiche les soldes et les dernières écritures du ledger et fournit les
formulaires d'entrée/sortie/ajustement, réservation, libération, comptage,
création d'unité/article/lot et création d'un entrepôt avec son premier
emplacement. Les opérations utilisent les routes `POST /dashboard/inventory/...`.
L'accès HTTP exige une session authentifiée et les permissions Inventory
spécifiques à chaque action ; les formulaires envoient le jeton CSRF.
Le parcours et un exemple de catalogue informatique sont détaillés dans le
[`guide d'utilisation`](./inventory-usage.md).

Cette première interface n'est pas encore un CRUD complet : l'édition et
l'archivage des fiches, la saisie des numéros de série et le workflow complet
des transferts ne sont pas exposés dans l'interface. Les tests de parcours
transactionnels restent à exécuter sur un SGBD configuré avec un pilote PDO.
