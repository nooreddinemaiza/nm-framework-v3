# Audit du framework — préparation du service Ventes

Document historique rédigé avant la migration vers le paquet indépendant
`sales-service`. Les références à l'installation et aux providers App ci-dessous
ne décrivent plus le parcours courant.

## Portée

Audit préalable du framework et du service installable Produits/Stocks pour
concevoir Ventes comme un autre service applicatif installable. Aucun composant
de `src/Core` n'est modifié. Ce rapport décrit les points d'intégration et les
limites à prendre en compte, pas un service Ventes déjà implémenté.

## Cartographie et réutilisation

| Besoin | Existant et convention observés | Réutilisation pour Ventes |
|---|---|---|
| Installation d'un service | `App\Services\Installation\InstallableServiceCatalog` déclare services et listes ordonnées de migrations. `ServiceInstallationService` installe/active en appliquant les migrations, désactive sans suppression ou annule les seules migrations du service avec suppression explicite des données. | Réutiliser tel quel ; ajouter une entrée `sales` et ses migrations au registre applicatif. |
| Activation/versionnement | L'installation est déduite des migrations exécutées ; l'état d'activation est sauvegardé dans `settings` sous `service.<id>.enabled`. Les noms de migrations fournissent un ordre séquentiel. | Réutiliser pour l'activation du service. L'activation des sous-services par consommateur est à ajouter dans les tables Ventes. |
| Migrations | `App\Migrations\AddMigrationHere.php` est le registre ordonné ; `Core\Database\Schema\Migration`, `Migrator` et les builders fournissent `up`/`down`, exécution et rollback. | Réutiliser ; migrations Ventes préfixées et réversibles autant que possible. |
| Providers/DI | `App\Application` ajoute les providers applicatifs ; `Core\Container`/`AbstractServiceProvider` permettent les bindings. Exemples : `CatalogServiceProvider`, `InventoryServiceProvider`. | Réutiliser ; créer `SalesServiceProvider` dans `src/App/Services/Providers/` et l'enregistrer selon le patron existant. |
| Routes/controllers | Les routes sont déclarées dans `routes/application.php` et `routes/dashboard.php` avec `Core\Routing\Router`/`RouteRegistrar`, groupes et middlewares. Contrôleurs dans `src/App/Controllers/`. | Réutiliser le routeur et ses conventions. Ventes doit ajouter ses routes avec authentification, autorisation, CSRF/CORS nécessaires. |
| DB/requêtes | `ConnectionManager`, `Connection`, `QueryBuilder`; `Connection::select/insert/update/delete` exécutent des statements préparés avec bindings. PDO direct dans les services métier est évitable. | Réutiliser le service Database et ses requêtes paramétrées. |
| Transactions/concurrence | `Connection::transaction()` gère les scopes imbriqués/savepoints et rollback-only ; `afterCommit()` est un callback mémoire après commit. SQL `FOR UPDATE` est utilisable via `Connection::select()` sur moteurs compatibles ; SQLite n'offre pas les mêmes garanties de verrouillage de ligne. | Réutiliser pour les opérations atomiques. Tester la séquence des factures sur le moteur de production. Ne pas s'appuyer sur `afterCommit()` seul pour garantir la livraison après crash. |
| Auth/permissions/CSRF | Guards session/token/JWT, `AuthMiddleware`, `Gate`, `PermissionMiddleware`, `CsrfMiddleware`, sessions et RBAC applicatif existants. | Réutiliser. Les credentials d'un consommateur Ventes et ses scopes métier ne sont pas un utilisateur connecté : ajouter des credentials/scopes propres à Sales si API inter-service requise. |
| CORS/limitation de débit | `CorsMiddleware`, `RateLimiter`, `ThrottleMiddleware` existent. CORS est permissif par défaut (`*`) et le throttle peut échouer ouvert selon sa configuration. | Réutiliser avec configuration stricte explicite par application ; ne pas reprendre les défauts permissifs pour l'API Ventes. |
| Événements/queue | `Core\Events\EventDispatcher` est synchrone. `Core\Queue` inclut `DatabaseQueue` et `QueueWorker`. `DatabaseQueue::pop()` effectue un `SELECT` puis un `DELETE` séparés et la queue ne fournit pas, à elle seule, retry/dead-letter. | Dispatcher pour les abonnés locaux ; implémenter une outbox/inbox Ventes durable et ses reprises si un message doit survivre à un crash. |
| Planification | Aucun scheduler applicatif portable n'a été identifié. Les événements DB MySQL sont spécifiques au serveur et ne remplacent pas un scheduler générique. | Fournir commandes Ventes exécutables par le mécanisme de planification de l'environnement et documenter leur fréquence. |
| Templates/i18n | `ViewFactory`, `TemplateEngine`, `Escaper`, composants/partials et cache de templates existent. `Translator` charge les locales PHP avec repli. | Réutiliser pour fragments et pages du service ; ajouter les clés de traduction Ventes. |
| Cache/logging | Interfaces Cache et Logger natives et adaptateurs fichier disponibles. | Réutiliser pour cache non autoritatif, logs corrélés et expurgés ; intégrer l'audit commercial append-only dans Ventes. |
| Console/tests | `Core\Console` et `Command` existent ; `bin/console` n'enregistre actuellement que la commande d'exemple selon `docs/application/developpeur.md`. Aucun runner de tests PHP applicatif n'a été trouvé dans le dépôt. | Ajouter commandes propres à Ventes selon le point d'entrée ; suivre les conventions de tests disponibles ou introduire uniquement un runner interne au service si nécessaire. |
| Configuration | `Core\Config\Config`, configuration `config/` et variables d'environnement existent. | Ajouter les réglages non secrets du service dans les conventions actuelles ; secrets de connecteurs chiffrés et non placés dans les valeurs par défaut. |
| Dépendances front | Le dépôt comporte déjà `package.json`, Tailwind local, `node_modules` et des assets existants. | Ventes ne doit importer, référencer ni nécessiter ces outils ; livrer ses propres JS/CSS natifs sans build requis. Ne pas nettoyer ou modifier les dépendances hors périmètre. |
| Isolation consommateur | Aucun mécanisme global `tenant_id`/`application_id` ni filtrage automatique des dépôts n'a été identifié dans le code métier consulté. Le service Produits/Stocks n'est pas la source de vérité d'isolation de Ventes. | Imposer le contexte consommateur et les filtres dans tous les dépôts Ventes. Éviter les accès directs aux tables Produits/Stocks sans adaptateur qui préserve l'isolation. |

## Décisions de conception à appliquer

1. **Ventes est indépendant de Produits/Stocks.** Il utilise des ports de
   catalogue et disponibilité. Tout adaptateur vers ces services est optionnel
   et ne doit pas rendre l'installation de Ventes dépendante de leur activation.
2. **Consommateur signifie service du framework.** Le cloisonnement est
   applicatif, par `application_id`, et peut inclure un `tenant_id` lorsque
   l'identité est fournie par l'intégration. Aucun service externe séparé n'est
   requis.
3. **Aucun changement `src/Core`.** Les lacunes de file, activation par
   consommateur, outbox, inbox et connecteurs sont traitées dans le périmètre
   Ventes. Toute éventuelle demande de changement du framework sera présentée
   séparément avec justification et alternative.
4. **Pas d'exécution silencieuse d'extensions.** Les connecteurs ne sont pas
   des inclusions PHP automatiques. Leur protocole, permissions, secrets,
   destinations et isolation doivent être spécifiés avant activation.
5. **La queue existante n'est pas la garantie transactionnelle.** L'outbox
   Ventes utilise des payloads JSON contrôlés, idempotence et reprises ; elle
   ne passe pas de données non fiables à la désérialisation d'objets PHP de la
   queue générale.
6. **Les actifs du service sont autonomes.** Le JS/CSS de Ventes est natif et
   sans CDN, dépendance de build ou import de bibliothèques d'assets existantes.

## Phases proposées

| Phase | Résultat |
|---|---|
| 0 — Conception | Architecture, schéma logique, contrats API/PHP/événements/extension/vues, profils, hypothèses et limites |
| 1 — Squelette installable | Enregistrement du service, provider, configuration, migrations initiales, applications et isolation |
| 2 — Ventes cœur | Tarification, panier idempotent, checkout, commandes, devis, factures, paiements et retours ; profils générique et retail |
| 3 — Vues | Helpers, formulaires, fragments, éléments natifs, i18n et exemples d'intégration |
| 4 — Extensions | Manifeste/SDK, connecteurs configurables, secrets, outbox/inbox, reprise et profils restaurant/service |
| 5 — Connecteurs/tests | Connecteurs de référence, tests de contrats, panne et charge |
| 6 — Durcissement | Revue de sécurité, audit, exploitation, métriques, restauration et documentation |

Conformément au brief, chaque phase est présentée avec son état et ses tests
avant de démarrer la suivante.

## Limites d'environnement observées

- Le CLI disponible pendant l'audit est PHP 8.5.8.
- `PDO::getAvailableDrivers()` ne rapporte aucun driver dans cet environnement ;
  les migrations et tests d'intégration DB doivent être validés ailleurs avec
  un driver configuré.
- Le moteur de production n'est pas déduit de l'audit. Les migrations devront
  suivre le service Database existant et préciser les garanties concurrentes
  démontrées pour le moteur effectivement déployé.
