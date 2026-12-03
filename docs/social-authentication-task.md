# Brief de tâche — authentification sociale extensible

## Objectif

Concevoir puis intégrer un service d'authentification sociale, indépendant de
l'authentification classique par identifiant et mot de passe. Une application
construite avec le framework doit pouvoir proposer une connexion avec Google,
Facebook, GitHub ou Microsoft, puis ajouter d'autres fournisseurs sans modifier
le cœur du framework ni le service d'authentification sociale.

Le service ne doit contenir aucune intégration spécifique à un fournisseur.
Chaque fournisseur est un adaptateur interchangeable qui respecte un contrat
commun.

## Architecture attendue

- Séparer les responsabilités entre :
  - un contrat de fournisseur (redirection, échange du code OAuth et
    récupération d'une identité normalisée) ;
  - un registre/factory qui résout un fournisseur activé par son identifiant ;
  - un service d'authentification sociale qui orchestre le flux et ne connaît
    que le contrat commun ;
  - des adaptateurs distincts pour Google, Facebook, GitHub et Microsoft ;
  - la persistance des associations entre identité externe et utilisateur
    local.
- Une identité externe doit être définie par le couple fournisseur + identifiant
  stable du compte fourni par celui-ci (`subject`/ID), et non par l'adresse
  e-mail seule.
- Réutiliser le guard de session et le modèle d'utilisateur existants pour
  ouvrir une session locale. Ne pas introduire un deuxième système de session,
  modifier le guard classique ou rendre les connexions par mot de passe
  dépendantes d'OAuth.
- Ajouter une migration dédiée, réversible, pour les identités sociales. Elle
  doit garantir l'unicité fournisseur + identifiant externe et une relation
  cohérente vers l'utilisateur. Ne pas ajouter de colonnes propres à un
  fournisseur à `users`.
- Conserver les routes et vues de connexion conformes aux conventions du
  dépôt. Présenter uniquement les fournisseurs activés dans la configuration.
- Lire client IDs, secrets, URLs de callback et activation depuis la
  configuration d'environnement. Aucun secret réel ne doit être ajouté au dépôt
  ou aux exemples.

## Flux fonctionnels

1. L'utilisateur choisit un fournisseur activé et est redirigé vers celui-ci.
2. Le callback vérifie la requête OAuth, échange le code côté serveur, puis
   demande au fournisseur une identité vérifiée et normalisée.
3. Si cette identité est déjà associée, retrouver le compte local et appliquer
   les contrôles d'accès et d'état du compte avant de créer une session avec le
   mécanisme existant.
4. Si l'identité est inconnue, créer un compte uniquement selon une politique
   de création configurée et documentée, ou refuser explicitement la connexion.
   Une identité sans adresse e-mail vérifiée ne doit pas servir à créer un
   compte lorsque cette adresse est requise par le modèle local.
5. Ne jamais associer automatiquement un compte existant parce qu'une adresse
   e-mail correspond. L'association d'un nouveau fournisseur à un compte
   existant exige une action explicite alors que l'utilisateur est connecté et
   une vérification CSRF adaptée.
6. Gérer les erreurs utilisateur sans exposer de code d'autorisation, jeton,
   secret ou détail sensible du fournisseur.

## Exigences de sécurité et de fiabilité

- Générer, stocker en session, vérifier en temps constant et consommer une seule
  fois un paramètre `state` imprévisible, lié à la tentative de connexion et
  limité dans le temps. Le callback doit refuser un état absent, expiré ou
  incorrect.
- Utiliser PKCE lorsque le fournisseur le prend en charge ; vérifier le `nonce`
  pour les flux OpenID Connect. Utiliser uniquement le flux de code
  d'autorisation avec échange serveur-à-serveur, jamais le flux implicite.
- Ne pas faire confiance aux données de profil reçues directement du navigateur.
  Valider l'émetteur, l'audience et la signature des jetons OpenID Connect par
  une bibliothèque/validation éprouvée, ou récupérer l'identité par le canal
  serveur documenté du fournisseur.
- Limiter les tentatives de démarrage et de callback selon les conventions du
  projet. Ne pas enregistrer les jetons ou secrets dans les journaux ; ne
  conserver aucun jeton d'accès si le service n'en a pas besoin après la
  connexion.
- Le callback OAuth n'est pas protégé par un jeton CSRF de formulaire :
  `state` est obligatoire pour prévenir la falsification de requête dans ce
  flux. Toute action distincte d'association ou de dissociation de compte doit
  utiliser la protection CSRF habituelle.
- Éviter les redirections ouvertes et les erreurs masquées. Les fournisseurs
  inconnus, désactivés, mal configurés, et les réponses invalides doivent
  produire des erreurs explicites et sûres.

## Hors périmètre

- Remplacer, refactoriser ou modifier le flux classique de connexion, la
  récupération de compte ou le guard de session.
- Ajouter une authentification OAuth pour l'envoi de courriels.
- Stocker ou utiliser les jetons sociaux pour accéder à des API tierces après
  la connexion.
- Modifier le cœur du framework pour chaque fournisseur ajouté.

## Critères d'acceptation

- Un nouveau fournisseur conforme au contrat peut être ajouté et enregistré
  sans changement du service d'orchestration ni du cœur.
- Les quatre fournisseurs visés peuvent être configurés indépendamment et les
  fournisseurs désactivés ne sont ni proposés ni accessibles.
- Une association existante connecte le bon utilisateur local et ouvre une
  session via le guard existant ; l'authentification classique reste inchangée.
- Les états incorrects, expirés ou réutilisés, les identités invalides,
  fournisseurs inconnus/désactivés et comptes locaux non autorisés sont refusés.
- Aucun rattachement de compte n'est effectué par simple correspondance
  d'adresse e-mail.
- La migration passe et son retour arrière est testé sur les bases prises en
  charge par le projet.
- Des tests automatisés couvrent le flux réussi avec un faux fournisseur sans
  appel réseau, les refus de sécurité, la création/association de compte selon
  la politique retenue et la régression du flux classique.
- La documentation décrit la configuration, les URLs de callback, l'activation
  et l'ajout d'un fournisseur sans divulguer de secrets.

## Livrables de l'implémentation

1. Décision d'architecture courte : contrats, registre, persistance, création
   de compte et règles de liaison.
2. Contrats, service d'orchestration, registre et adaptateurs des fournisseurs
   retenus ; aucun code spécifique à un fournisseur dans le service.
3. Routes, vues, configuration d'environnement, migration et tests nécessaires.
4. Documentation de configuration et d'extension, plus les commandes de
   validation exécutées et leurs résultats.

## Constats préalables sur le dépôt

Ces détails ont été vérifiés dans le code afin d'éviter de demander à l'outil IA
de deviner les API ou de chercher des fichiers absents :

- **Schéma et modèles** : `Blueprint` expose `uniqueCombo([...])` pour une
  contrainte composite ; il n'expose ni `unique([...])` ni
  `foreignId()->constrained()`. Pour une relation, utiliser
  `foreignIdFor('user_id', 'users')`, ou `foreignId()` puis
  `foreign('user_id')->references('id')->on('users')`. Le modèle offre
  `create()`, `where()` et l'instance `delete()` ; `first()` et la suppression
  par requête sont des méthodes du query builder.
- **Migrations** : `Migration` déclare `up(SchemaBuilderInterface $schema)` et
  `down(SchemaBuilderInterface $schema)`. `Migrator` appelle `up()` à
  l'exécution et `down()` au rollback. `InstallationService` appelle
  `Migrator::run()` ; l'exécution de migrations est transactionnelle pour
  SQLite et PostgreSQL, mais pas pour MySQL, qui valide implicitement le DDL.
  Le rollback doit donc être testé sur les moteurs visés, pas déduit de la
  transaction MySQL.
- **Session** : l'implémentation active est
  `Core\Http\Session\Session` (pas l'ancienne classe dépréciée
  `Core\Http\Session`). `setTemp()` et `pullTemp()` démarrent la session et
  stockent/consomment la valeur temporaire. `login()` appelle
  `regenerate(true)` avant d'écrire l'identité authentifiée et régénère aussi
  le jeton CSRF. L'état OAuth temporaire doit donc être consommé et validé
  avant d'appeler `login()`.
- **JWT et dépendances** : `Core\Security\Auth\Jwt\JwtManager` est une
  implémentation maison limitée à HS256 ; `JwtServiceProvider` l'initialise
  avec une clé générée. Il ne valide pas les JWT asymétriques des fournisseurs
  OAuth ni leurs JWKS. Le dépôt ne contient pas de `composer.json` : ne pas
  ajouter une dépendance Composer silencieusement. Si la validation d'un
  `id_token` OIDC est requise, proposer d'abord une dépendance éprouvée et
  demander son approbation ; ne jamais annoncer une validation de `nonce`
  quand seul un endpoint `userinfo` a été interrogé.
- **Configuration et tests** : `app()->config($key, $default)` lit la
  configuration applicative ; `env($key, $default)` lit l'environnement.
  `config/config.php` et `config/database.php` existent, mais aucun
  `.env.example` n'a été trouvé. Aucun `tests/run.php`, `phpunit.xml` ou
  `composer.json` n'est présent ; les tests du dépôt sont des scripts PHP
  autonomes sous `tests/`. Favoriser un test ciblé cohérent avec ces scripts,
  sans introduire PHPUnit ou Composer sans approbation.
- **Autres contrats** : le guard utilise `AuthManager::guard('session')` et
  `SessionGuard::login()`. `RateLimiter::consume($key, $maxAttempts,
  $decaySeconds)` retourne un résultat de limite. `AuthMiddleware`,
  `CsrfMiddleware` et `Response` suivent leurs signatures actuelles ; la
  redirection de callback doit réutiliser `Response::redirect()`. Le callback
  OAuth s'appuie sur `state`, et non sur le jeton CSRF de formulaire.
- **Compte par défaut** : `RoleSeeder` déclare le slug `member`. La création
  des comptes d'invitation est dans `GroupInvitationService::registerAccount`;
  elle valide l'e-mail, génère un nom d'utilisateur disponible, hache le mot
  de passe et attribue le rôle d'inscription configuré. Ne pas supposer que
  toute inscription sociale doit automatiquement recevoir ce rôle sans
  politique explicite.

## Fichiers à fournir à l'outil IA

Fournir au plus ces 20 fichiers pour que l'outil puisse adapter sa proposition
aux contrats et conventions existants. Les chemins sont relatifs à la racine du
dépôt. Cette sélection privilégie les points qui bloquaient la conception ;
les constats ci-dessus résument les signatures des composants secondaires qui
ne tiennent pas dans la limite.

1. `docs/application/developpeur.md` — architecture et conventions du projet.
2. `public/index.php` — déclaration des routes et points d'intégration HTTP.
3. `src/App/Application.php` — providers et configuration de l'application.
4. `src/App/Services/Authentication.php` — flux de connexion, contrôles et
   intégration 2FA existants.
5. `src/App/Controllers/ProfileController.php` — points d'entrée des réglages
   de profil et de sécurité.
6. `storage/templates/views/dashboard/profile.view.php` — composition de la
   page profil et de son onglet sécurité.
7. `src/App/Models/User.php` — modèle local et règles d'accès du compte.
8. `src/App/Services/GroupInvitationService.php` — règles existantes de
   création de compte.
9. `src/App/Seeders/RoleSeeder.php` — rôles de base et slug membre.
10. `src/App/Migrations/CreateAuthTables.php` — schéma actuel des comptes.
11. `src/App/Migrations/AddMigrationHere.php` — enregistrement des migrations.
12. `src/Core/Database/Model.php` — API de persistance des modèles.
13. `src/Core/Database/Schema/Blueprint.php` — API des contraintes et clés
    étrangères.
14. `src/Core/Database/Schema/Migration.php` — contrat des migrations.
15. `src/Core/Database/Schema/Migrator.php` — exécution et rollback.
16. `src/App/Services/Installation/InstallationService.php` — intégration des
    migrations à l'installation.
17. `src/Core/Http/Session/Session.php` — implémentation active de session.
18. `src/Core/Security/Auth/AuthManager.php` — résolution des guards.
19. `src/Core/Security/Auth/Guard/SessionGuard.php` — ouverture de session.
20. `src/Core/Security/Auth/UserProviderInterface.php` — récupération des
    utilisateurs locaux.

Ne pas fournir de fichier `.env`, de secrets OAuth, de jetons, de journaux réels
ni de données de production. Avant de partager un fichier de configuration,
vérifier qu'il ne contient pas de secrets réels. Le dépôt ne fournit pas de
fichier `.env.example` à joindre.
