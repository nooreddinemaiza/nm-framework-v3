# Guide du développeur

Ce guide décrit l'organisation du dépôt et le parcours habituel pour modifier
l'application sans mélanger le framework et le code métier.

## Environnement de développement

- PHP 8.1 ou supérieur, avec le pilote PDO correspondant à la base locale.
- Un serveur web configuré sur `public/` et une installation fonctionnelle.
- Node.js/npm si les assets Tailwind doivent être reconstruits.

Après avoir initialisé l’application depuis la console avec
`php bin/console install:init` puis poursuivi via `install:web` ou
`install:continue`, les sources CSS sont dans
`storage/files/global.css` et la sortie générée est
`public/assets/css/tailwind.css`. Utilisez `npm run build` pour une compilation
ponctuelle et `npm run watch` pendant le développement de styles.

Le script `bin/console` est le point d’entrée des commandes d’installation,
de maintenance, de renouvellement des identifiants console et de gestion des
services indépendants. Listez les commandes disponibles avec
`php bin/console list` puis consultez l’aide de la commande ciblée avec
`php bin/console <commande> --help` si elle est prise en charge.

## Structure du dépôt

| Emplacement | Responsabilité |
|---|---|
| `public/index.php` | Point d'entrée HTTP : charge le bootstrap puis exécute l'application. |
| `bootstrap/app.php` | Initialise l'application, ses services et le cache des routes. |
| `routes/` | Déclarations des routes, séparées par domaine fonctionnel. |
| `src/App/` | Code spécifique à l'application : contrôleurs, modèles, services, événements, migrations, seeders. |
| `src/Core/` | Framework : HTTP, routage, conteneur, base de données, sécurité, sessions, vues, courrier et WebSocket. |
| `config/` | Valeurs de configuration par défaut et configuration du service WebSocket. |
| `storage/templates/views/` | Vues applicatives, vues publiques et vues du tableau de bord. |
| `storage/files/` | Fichiers applicatifs, locales et sources de styles. |
| `storage/images/` | Images de profil, de groupe et autres images persistantes. |
| `storage/logs/`, `storage/cache/`, `storage/backup/` | Journaux, cache et sauvegardes générées. |
| `public/assets/` | Assets publics servis par l'application. |
| `bin/` | Points d'entrée des utilitaires CLI et du serveur WebSocket. |
| `docs/` | Guides du projet. |

L'autoloader du projet charge les espaces de noms `Core\\` et `App\\`. Il
utilise Composer comme pont facultatif si `vendor/autoload.php` existe.

### Services indépendants (chargement local)

Le chargeur de Phase 0 découvre les services locaux sous `services/<id>/`,
séparément de `src/App/` et hors du répertoire public. Un service activable
contient un `service.json`, ses classes sous `src/` et un provider principal
qui implémente `Core\Container\ServiceProviderInterface`. Son namespace doit
être propre au service et ne peut pas commencer par `App\\` ou `Core\\`.

Les services découverts sont **désactivés par défaut**. Pour autoriser
explicitement l'exécution d'un service de confiance, ajoutez son identifiant au
fichier local `storage/framework/services.json` (créez le répertoire si
nécessaire) :

```json
{"enabled":["nm-example"]}
```

Le manifeste déclare notamment `package_format: 1`, l'identifiant, la version,
le namespace, le provider, les contraintes `framework` et `php`, les extensions,
les dépendances et les composants `routes`, `migrations`, `views`, `config` et
`resources`. Par exemple :

```json
{
  "package_format": 1,
  "id": "nm-example",
  "name": "Example",
  "description": "Exemple de service indépendant.",
  "version": "1.0.0",
  "author": "NM",
  "namespace": "NM\\Services\\Example",
  "provider": "NM\\Services\\Example\\Providers\\ExampleServiceProvider",
  "framework": {"min_version": "3.0.0", "max_version": null},
  "php": {"min": "8.1", "max": null},
  "extensions": ["json"],
  "dependencies": [],
  "components": {
    "routes": false,
    "migrations": false,
    "views": false,
    "config": false,
    "resources": false
  }
}
```

Le provider est enregistré dans le cycle normal des providers. Les composants
déclarés par le manifeste peuvent fournir `Routes/web.php`, `Views/`,
`Config/config.php`, `Database/Migrations/` et `Resources/`. La configuration
par défaut est exposée sous `services.<id>` et les chemins de migrations sont
consultables via `Core\Services\IndependentServiceRegistry`; l'exécution des
migrations et la publication des ressources ne font pas partie de cette
première phase. Pour cette phase, les dépendances déclarées doivent désigner
d'autres services indépendants locaux; les dépendances aux services intégrés
existants ne sont pas encore résolues par le nouveau chargeur. Les commandes
de distribution et d'activation sont décrites dans les phases suivantes.

Ce mécanisme charge du code PHP dans le processus principal : l'isolation est
organisationnelle, pas une sandbox. N'activez que des services dont l'éditeur
est de confiance. La découverte locale ne télécharge ni ne valide la provenance
d'un paquet GitHub.

### Registre distant et catalogue local (Phase 1)

Le catalogue distant est consultatif : sa synchronisation récupère uniquement
des documents JSON, jamais le code des services. Il est désactivé par défaut.
Configurez l’URL GitHub Pages officielle dans `.env` :

```dotenv
SERVICE_REGISTRY_ENABLED=true
SERVICE_REGISTRY_URL=https://organisation.github.io/nm-service-registry/
```

Le cache se trouve sous `storage/cache/service-registry/` et reste lisible
hors ligne. Son emplacement et les limites HTTP peuvent être ajustés avec
`SERVICE_REGISTRY_CACHE_PATH`, `SERVICE_REGISTRY_HTTP_TIMEOUT` et
`SERVICE_REGISTRY_HTTP_MAXBYTES`.

```php
$catalog = $app->get(\Core\Services\Registry\CatalogManager::class);
$cachedSnapshot = $catalog->current();
$freshSnapshot = $catalog->synchronize();
```

`current()` lit la dernière copie validée; `synchronize()` actualise
explicitement le catalogue et ses manifestes. Le catalogue et ses métadonnées
sont enregistrés ensemble dans un cache JSON atomique. Une erreur réseau ou un
document invalide ne remplace pas le dernier catalogue valide.

### Paquets et installation locale (Phases 2 et 3)

Le format de paquet est une archive ZIP sans dépendance Composer ni extension
PHP ZIP. Elle contient un répertoire racine nommé comme l’identifiant du service,
avec `service.json`, `src/` et les composants déclarés. Le manifeste distant
doit fournir `package.type: "zip"`, une URL HTTPS et `package.sha256`. Le
téléchargement vérifie cette empreinte, les contraintes PHP/framework, le
manifeste local et le contenu du ZIP avant de déplacer le service sous
`services/<id>/`. Les liens symboliques, chemins ambigus, formats de compression
non pris en charge et archives trop volumineuses sont rejetés. Les URL de
paquets et leurs redirections doivent rester en HTTPS sur les hôtes GitHub
autorisés par le téléchargeur; cela évite qu’un manifeste distant transforme
l’installation en requête vers un serveur arbitraire.
Les méthodes ZIP « store » et « deflate » sont prises en charge; l’extension
PHP `zlib` doit être disponible pour les entrées compressées.

L’installation ne télécharge que le service explicitement demandé à partir du
catalogue déjà synchronisé. Elle ne remplace pas un service existant et ne
l’active pas. Les commandes disponibles sont :

```shell
php bin/console service:sync
php bin/console service:list
php bin/console service:install nm-example --check-newer --migrate --enable
php bin/console service:update nm-example
php bin/console service:update nm-example --disable
php bin/console service:reinstall nm-example
php bin/console service:enable nm-example
php bin/console service:disable nm-example
php bin/console service:remove nm-example --force
```

`service:enable` vérifie les dépendances installées et activées avant d’écrire
`storage/framework/services.json`. L’activation ou la désactivation s’applique
aux prochains démarrages de l’application; l’état n’installe ni n’exécute les
migrations du service. `service:install` prend en charge `--migrate` et
`--enable`; `--check-newer` synchronise d’abord le catalogue. `service:update`
applique automatiquement les migrations et seeders et conserve l’état
d’activation. `--force` autorise la réinstallation de la même version sans
contourner les contrôles du paquet ni permettre un retour de version.
`service:reinstall` synchronise le catalogue, réinstalle le paquet et conserve
aussi l’état d’activation; `--disable` permet de le laisser désactivé après
l’opération. `service:remove --force` désactive automatiquement le service
avant sa suppression, mais refuse toujours de retirer une dépendance encore
utilisée. La suppression des fichiers ne désinstalle pas les données
créées en base par d’éventuelles migrations.

**Limite de confiance :** SHA-256 détecte un paquet différent de celui désigné
par le manifeste reçu, mais ne prouve pas l’identité de son éditeur si le
registre ou son compte GitHub est compromis. Les services activés exécutent du
PHP dans le processus principal, sans sandbox. Les manifestes et paquets sont
signés et vérifiés avec les clés publiques approuvées de
`config/service_registry.php`; les identifiants de clés et empreintes révoqués
sont également refusés. Les migrations restent des opérations explicites dans
la CLI ou l’interface d’administration.

## Démarrage d'une requête

1. Le serveur web transmet la requête à `public/index.php`.
2. `public/index.php` charge `bootstrap/app.php`, qui charge l'autoloader puis
   configure `App\Application` et le noyau `Core\Application\Application`.
3. Le bootstrapper de base de données est enregistré. Il reste inactif si
   `DB_ON` est désactivé.
4. Les routes sont chargées depuis les fichiers de `routes/`; les contrôleurs
   et services applicatifs traitent les requêtes.
5. Les contrôleurs rendent des vues depuis `storage/templates/views/` ou
   renvoient une réponse HTTP.

`App\Application` ajoute notamment les providers de session, d'autorisation,
de garde d'authentification et de tickets temps réel. Les providers du noyau
sont enregistrés par la classe Application du framework.

## Où placer une modification

### Ajouter une page ou une action HTTP

1. Créez ou adaptez un contrôleur dans `src/App/Controllers/`.
2. Ajoutez la route au fichier concerné dans `routes/` (installation, public,
   application ou tableau de bord).
3. Appliquez les middlewares nécessaires : authentification, autorisation,
   limitation de débit et protection CSRF pour les mutations selon le contexte.
4. Ajoutez une vue dans `storage/templates/views/` si la réponse est une page.
5. Vérifiez les permissions et le comportement avec et sans session valide.

Les routes sont réparties entre `routes/install.php`, `routes/public.php`,
`routes/application.php` et `routes/dashboard.php`, puis chargées via le service
Core Filesystem et le routeur. La zone du tableau de bord reste protégée par
authentification et contrôle d'accès ; certaines fonctions ajoutent leurs
propres permissions.

La variable d'environnement `APP_CACHE` active le cache des vues et tente
également d'activer le cache de routes dans `storage/cache/routes.php`. Les
actions de routes déclarées par closures ne sont pas exportables par le cache
de routes actuel ; dans ce cas, les routes sont chargées normalement et la
raison est inscrite dans le journal.

### Ajouter une migration ou un seeder

Les migrations applicatives sont déclarées dans
`src/App/Migrations/AddMigrationHere.php`. Pour faire évoluer le schéma :

1. Créez une classe de migration dans `src/App/Migrations/`.
2. Enregistrez-la dans le tableau `$migrations` de `AddMigrationHere.php`,
   en respectant les dépendances de clés étrangères et l'ordre d'exécution.
3. Implémentez aussi le retour arrière si la migration le permet.
4. Ajoutez un seeder dans `src/App/Seeders/` et enregistrez-le dans `$seeders`
   si des données initiales sont nécessaires.
5. Testez le parcours de migration et le retour arrière sur une base locale
   jetable avant toute mise en production.

Les tables principales sont réparties entre migrations d'authentification,
contrôle d'accès, groupes, messagerie, notifications et système.

### Transactions imbriquées

Utilisez `Core\Database\Connection` comme propriétaire des transactions :

- `Connection::transaction()` ouvre une transaction si nécessaire et crée un
  savepoint lorsqu'une transaction est déjà active.
- Pour compatibilité, `Connection::beginTransaction()` conserve son ancien
  comportement idempotent et ne crée pas de savepoint si une transaction est
  déjà ouverte. Utilisez `transaction()` pour une portée imbriquée.
- Une transaction imbriquée réussie ne valide pas la transaction hôte.
- Une exception dans une participation imbriquée annule son savepoint et marque
  la transaction hôte *rollback-only*. Le commit final via `Connection::commit()`
  annule alors toute la transaction et lève
  `TransactionRollbackOnlyException`.
- `Connection::afterCommit()` diffère un callback jusqu'au commit externe.
  Sans transaction active, le callback s'exécute immédiatement. Une erreur de
  callback est signalée par `AfterCommitCallbackException` : la transaction est
  déjà validée.

Les savepoints sont pris en charge pour MySQL, PostgreSQL et SQLite. Une
transaction hôte doit être terminée via `Connection::commit()` ou
`Connection::rollBack()` pour appliquer l'état *rollback-only* et exécuter les
callbacks différés. Ne démarrez/terminez pas une transaction participante via
`PDO` directement : cela contournerait ces garanties.

Le Query Builder ajoute `skipLocked()` et `lockNoWait()` aux verrous `FOR
UPDATE`. Utilisez-les dans une transaction et vérifiez que la version du serveur
les prend en charge ; SQLite les refuse explicitement. Les niveaux
`READ UNCOMMITTED`, `READ COMMITTED`, `REPEATABLE READ` et `SERIALIZABLE` se
passent à `transaction(..., isolationLevel: 'SERIALIZABLE')` (ou à
`Connection::transaction($callback, 'SERIALIZABLE')`). SQLite refuse ces niveaux
configurables, car ils ne correspondent pas à son modèle de transactions.
`QueryBuilder::afterCommit()` délègue à la connexion et conserve la sémantique
du callback après le commit externe.

### DDL avancé dans les migrations

`Blueprint` prend en charge les vérifications (`$table->check(...)` et
`$column->check(...)`), les colonnes générées (`generatedAs(...)`) et les index
partiels PostgreSQL/SQLite (`index(..., where: ...)`,
`uniqueCombo(..., where: ...)`). Une condition d'index partiel doit être une
expression SQL statique écrite par le développeur ; MariaDB/MySQL la refuse
explicitement. PostgreSQL exige une colonne générée `STORED`. La prise en charge
des expressions et contraintes dépend aussi de la version effective du moteur.

Pour les déclencheurs ou le DDL spécifique à un moteur, les implémentations
standard exposent `RawSchemaBuilderInterface::raw()`. Cette voie exécute du SQL
de migration de confiance, sans assainir ses fragments ; ne lui transmettez
jamais de données provenant d'une requête utilisateur. Elle reste une interface
optionnelle afin de ne pas casser les implémentations tierces de
`SchemaBuilderInterface`.

Les modèles peuvent enregistrer des portées nommées avec
`Model::addGlobalScope()` ; elles s'appliquent aux nouvelles requêtes du modèle.
`withoutGlobalScopes()` les contourne pour la requête retournée : réservez ce
contournement aux chemins internes qui ont réellement besoin de lire hors portée.

### Ajouter un événement métier

Les événements de l'application se trouvent dans `src/App/Events/`. Les
abonnements et effets de bord associés sont gérés par des subscribers ; par
exemple, `ActivityLogSubscriber` est abonné au démarrage de l'application.
Conservez les effets de bord hors des contrôleurs lorsqu'ils sont partagés par
plusieurs parcours.

Un événement qui dépend d'une transaction peut être dispatché après validation
avec `Connection::afterCommit(fn () => $dispatcher->dispatch($event))`. Pour
des événements devant survivre à un crash entre commit et dispatch, utilisez
une outbox persistante plutôt qu'un callback seul.

### Ajouter ou modifier une statistique

Les définitions de statistiques sont centralisées dans
`src/App/Database/StatsBootstrapper.php`. Suivez le guide
[Extension Statistiques](../stats.md) pour déclarer une ressource ou un widget,
ses permissions, ses filtres et ses exports.

## Conventions de sécurité

- Validez les entrées au niveau du service ou du contrôleur et utilisez le
  query builder/les paramètres liés pour les requêtes.
- Protégez les opérations qui modifient l'état par CSRF et les contrôles
  d'autorisation adaptés.
- Ne faites jamais confiance à un identifiant ou à un rôle transmis par le
  navigateur ; vérifiez l'accès à la ressource côté serveur.
- Stockez les secrets uniquement dans l'environnement de déploiement ; ne
  copiez pas de valeurs réelles dans les exemples ou la documentation.
- Évitez les traces contenant mots de passe, jetons ou données personnelles.
- Testez les changements de permissions avec un compte autorisé et un compte
  non autorisé.

## Vérification avant livraison

1. Vérifiez le diff afin de ne conserver que les changements attendus.
2. Exécutez le parcours concerné sur une installation locale.
3. Vérifiez les flux de refus d'accès, les entrées invalides et les erreurs
   visibles par l'utilisateur.
4. Si les styles ont changé, exécutez `npm run build` et contrôlez les assets
   générés.
5. Mettez à jour le guide concerné lorsque les routes, réglages ou comportements
   décrits ont changé.

Le dépôt ne déclare pas de script de tests PHP dans `package.json`; indiquez
explicitement dans une livraison les vérifications manuelles ou automatisées
effectivement réalisées.
