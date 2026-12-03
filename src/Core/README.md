# Documentation du Namespace Core

## Vue d'ensemble

Le **namespace Core** (`src/Core`) constitue la couche fondation du framework NM-FRAMEWORK v3. Il fournit les blocs de construction essentiels, les abstractions et les services d'infrastructure que la couche App consomme. Core est conçu pour être agnostique au framework autant que possible, en se concentrant sur les composants réutilisables, les contrats et les utilitaires de bas niveau.

---

## Structure des Répertoires

```
src/Core/
├── Application/           # Cycle de vie de l'application & bootstrapping
├── Autoload/              # Chargement de classes & support PSR-4
├── Bootstrap/             # Bootstrappers d'enregistrement de services
├── Bridge/                # Adaptateurs pour bibliothèques tierces
├── Cache/                 # Abstraction de cache & implémentations
├── Config/                # Gestion de configuration (env, fichiers, secrets)
├── Console/               # Framework CLI & commandes
├── Container/             # Conteneur d'injection de dépendances
├── Database/              # Abstraction BDD, constructeurs de requêtes, CRUD
├── Events/                # Dispatcher d'événements & souscripteurs
├── Exceptions/            # Hiérarchie d'exceptions core
├── Filesystem/            # Abstraction système de fichiers
├── Http/                  # Kernel HTTP, requête/réponse, middleware
├── Mail/                  # Abstraction mail & transports
├── Middleware/            # Infrastructure middleware HTTP
├── Model/                 # Modèle de base & fondations ORM
├── Queue/                 # Abstraction file d'attente & drivers
├── Routing/               # Routeur, routes, génération d'URL
├── Security/              # Chiffrement, hachage, signature, CSRF, rate limiting
├── Session/               # Gestion de session
├── Support/               # Helpers : Arr, Str, Collection, Debug, etc.
├── Translation/           # Traduction & localisation
├── Validation/            # Moteur de validation & règles
├── View/                  # Moteur de vues, composants, layouts, pages
├── WebSocket/             # Serveur WebSocket & protocole
└── [config.php, functions.php]
```

---

## Modules Core

### 1. Application (`Core/Application`)
- **Application.php** — Classe application principale, accès au conteneur de services, bootstrapping
- **ApplicationInterface.php** — Contrat pour les instances d'application
- **config.php** — Configuration par défaut du core
- **functions.php** — Fonctions d'aide globales

### 2. Autoload (`Core/Autoload`)
- **Autoload.php** — Façade d'autoload principal
- **AutoloaderInterface.php** — Contrat pour les autoloaders
- **AutoloaderRegistry.php** — Registre des autoloaders enregistrés
- **ClassMapAutoloader.php** — Autoloading basé sur class map
- **ComposerAutoloaderBridge.php** — Pont vers l'autoloader de Composer
- **Psr4Autoloader.php** — Autoloader conforme PSR-4

### 3. Bootstrap (`Core/Bootstrap`)
- **DatabaseBootstrapper.php** — Enregistrement des connexions BDD
- **ServiceRegistryBootstrapper.php** — Enregistrement des fournisseurs de services

### 4. Bridge (`Core/Bridge`)
Adaptateurs pour bibliothèques tierces :
- **AdapterInterface.php** — Contrat d'adaptateur
- **Adapter.php** — Implémentation de base d'adaptateur
- **BridgeManager.php** — Gestion des bridges enregistrés
- **GuzzleAdapter.php** — Adaptateur client HTTP (Guzzle)
- **MonologAdapter.php** — Adaptateur logging (Monolog)
- **PackageDetector.php** — Détection des packages installés

### 5. Cache (`Core/Cache`)
- **CacheInterface.php** — Contrat de cache (compatible PSR-16)
- **CacheManager.php** — Gestionnaire multi-stockage
- **ArrayCache.php** — Cache en mémoire (array)
- **FileCache.php** — Stockage cache basé sur fichiers

### 6. Config (`Core/Config`)
Système de configuration complet :
- **Config.php** — Dépôt de configuration principal
- **Env.php** — Chargement fichier environnement (.env)
- **Environment.php** — Détection & gestion d'environnement

**Contrats :**
- **BackupManagerInterface.php** — Sauvegarde configuration
- **DefaultVariablesProviderInterface.php** — Fournisseurs valeurs par défaut
- **EnvironmentInterface.php** — Contrat environnement
- **EnvKeyConverterInterface.php** — Transformation clés
- **EnvValueParserInterface.php** — Analyse valeurs
- **EnvValueFormatterInterface.php** — Formatage valeurs
- **SensitiveKeyDetectorInterface.php** — Détection secrets

**Implémentations :**
- **FileBackupManager.php** — Sauvegarde config par fichiers
- **DefaultVariablesProvider.php** / **CompositeDefaultVariablesProvider.php** — Valeurs par défaut
- **DotEnvKeyConverter.php** — Conversion clés .env
- **EnvironmentConfigBridge.php** — Pont environnement
- **EnvValueParser.php** / **EnvValueFormatter.php** — Analyse/formatage
- **DefaultSensitiveKeyDetector.php** — Détection clés secrètes

**Exceptions :**
- **EnvFileNotFoundException.php**
- **EnvFileNotReadableException.php**
- **EnvironmentException.php**
- **InvalidVariableNameException.php**

**Enums :**
- **FileType.php** — Énumération types de fichiers config

### 7. Console (`Core/Console`)
Framework CLI complet :
- **ConsoleApplication.php** — Kernel console
- **Command.php** — Classe de base commande
- **Input.php** / **Output.php** — Abstraction E/S
- **ArgvParser.php** — Analyse arguments
- **Prompt.php** — Prompts interactifs

**Commandes :**
- **ServiceActivationCommand.php** — Activation/désactivation services
- **ServiceCatalogListCommand.php** — Lister catalogue services
- **ServiceCatalogSyncCommand.php** — Synchroniser catalogue
- **ServicePackageInstallCommand.php** — Installer packages services
- **ServicePackageReinstallCommand.php** — Réinstaller packages
- **ServicePackageRemoveCommand.php** — Supprimer packages
- **ServicePackageUpdateCommand.php** — Mettre à jour packages
- **ServicePackageCommandSupport.php** — Logique partagée commandes package

### 8. Container (`Core/Container`)
Conteneur DI compatible PSR-11 :
- **Container.php** — Implémentation conteneur principal
- **ContainerInterface.php** — Contrat conteneur
- **ServiceProvider.php** / **ServiceProviderInterface.php** — Fournisseurs services
- **AbstractServiceProvider.php** — Fournisseur service de base
- **BindingResolutionException.php** — Erreurs résolution
- **EntryNotFoundException.php** — Liaisons manquantes
- **ContainerExceptionInterface.php** / **NotFoundExceptionInterface.php** — Contrats exceptions

### 9. Database (`Core/Database`)
Couche base de données complète :

**Connexions & Gestion :**
- **Connection.php** — Wrapper connexion BDD
- **ConnectionManager.php** — Gestion multi-connexions
- **DatabaseDriver.php** — Abstraction driver

**Constructeurs de Requêtes :**
- **QueryBuilder.php** — Constructeur requêtes fluent
- **AggregateBuilder.php** — Requêtes d'agrégation
- **JoinBuilder.php** / **JoinClause.php** — Construction JOIN
- **WhereBuilder.php** — Constructeur clause WHERE

**Concerns (Traits) :**
- **BuildsQueries.php** — Construction requêtes
- **ExecutesQueries.php** — Exécution requêtes
- **ManagesTransactions.php** — Gestion transactions
- **SearchesQueries.php** — Recherche/scopes

**Grammaire (Dialectes SQL) :**
- **Grammar.php** / **GrammarInterface.php** — Grammaire de base
- **MySqlGrammar.php** — Dialecte MySQL
- **PostgresGrammar.php** — Dialecte PostgreSQL
- **SqliteGrammar.php** — Dialecte SQLite

**Constructeurs Schéma :**
- **SchemaBuilderInterface.php** — Contrat schéma
- **MySqlSchemaBuilder.php** / **PostgresSchemaBuilder.php** / **SqliteSchemaBuilder.php**
- **MySqlAlterations.php** / **PostgresAlterations.php** / **SqliteAlterations.php**

**Système CRUD :**
- **Crud.php** — Façade CRUD principale
- **CrudConfig.php** — Configuration CRUD
- **CrudService.php** — Service opérations CRUD
- **CrudAudit.php** — Piste d'audit
- **CrudExporter.php** / **CrudImporter.php** — Import/export
- **CrudImportReport.php** — Résultats import
- **CrudPurger.php** — Purge données
- **CrudRules.php** — Règles validation CRUD
- **CrudSeeder.php** — Peuplement
- **CrudStatistics.php** — Statistiques

**Admin UI :**
- **AdminService.php** — Service panneau admin
- **AdminRegistry.php** — Registre ressources
- **AdminResource.php** — Définition ressource admin
- **AdminField.php** — Définitions champs
- **AdminException.php** — Erreurs admin

**Migrations :**
- **Migration.php** — Migration de base
- **Migrator.php** — Exécuteur migrations
- **VersionTables.php** — Suivi versions

**Événements :**
- **EventManager.php** — Événements BDD
- **AfterCommitCallbackException.php** — Callbacks post-commit

**Autres :**
- **DatabaseQueue.php** — File d'attente basée BDD
- **DatabaseRuleRepository.php** — Stockage règles
- **DatabaseUserProvider.php** — Fournisseur utilisateur auth
- **ProcedureManager.php** — Procédures stockées
- **SqlValidator.php** — Validation SQL

### 10. Events (`Core/Events`)
- **EventDispatcher.php** — Dispatch d'événements
- **Event.php** — Classe événement de base
- **EventSubscriberInterface.php** — Contrat souscripteur
- **ListenerInterface.php** — Contrat écouteur
- **EventLogInterface.php** / **EventLogBridge.php** — Journalisation événements
- **EventLogSseProducer.php** — Streaming événements SSE
- **EventServiceProvider.php** — Fournisseur service événements

### 11. Exceptions (`Core/Exceptions`)
Hiérarchie d'exceptions core :
- **HttpException.php** — Exception HTTP de base
- **BadHttpRequestException.php** — 400
- **ConflictHttpException.php** — 409
- **ForbiddenHttpException.php** — 403
- **InternalServerException.php** — 500
- **MethodNotAllowedException.php** — 405
- **NotFoundHttpException.php** — 404
- **TooManyRequestsException.php** — 429
- **UnprocessableEntityException.php** — 422
- **UnauthorizedHttpException.php** — 401
- **ExceptionHandler.php** / **ExceptionHandlerInterface.php** — Gestion exceptions
- **ExceptionHandlerServiceProvider.php** — Enregistrement gestionnaire

### 12. Filesystem (`Core/Filesystem`)
- **Filesystem.php** — Opérations système fichiers
- **File.php** — Abstraction fichier
- **FileInterface.php** — Contrat fichier
- **FileReader.php** / **FileReaderInterface.php** — Lecture
- **FileWriter.php** / **FileWriterInterface.php** — Écriture
- **FileBag.php** — Collections fichiers
- **SecureFileManager.php** / **SecureFileManagerInterface.php** — Opérations fichiers sécurisées
- **SecureFileManagerServiceProvider.php** — Fournisseur service

### 13. Http (`Core/Http`)
- **HttpKernel.php** — Kernel HTTP (requête→réponse)
- **Request.php** — Requête HTTP
- **Response.php** — Réponse HTTP
- **JsonResponse.php** — Réponses JSON
- **StreamedResponse.php** — Réponses en streaming
- **RedirectResponse.php** — Redirections
- **SseResponse.php** / **SseStreamInterface.php** / **SapiSseStream.php** — Server-Sent Events
- **Cookie.php** / **CookieBag.php** / **CookieJar.php** — Gestion cookies
- **HeaderBag.php** — Gestion en-têtes
- **ParameterBag.php** — Sac paramètres
- **ServerBag.php** — Paramètres serveur
- **UploadedFile.php** — Fichiers uploadés
- **UrlGenerator.php** — Génération URLs
- **UrlMatcher.php** — Correspondance URLs
- **Route.php** / **RouteCollection.php** / **RouteGroup.php** / **RouteRegistrar.php** / **Router.php** — Routage
- **RouteCache.php** — Cache routes
- **RouteNotFoundException.php** — Routes manquantes
- **MiddlewarePipeline.php** / **MiddlewareResolver.php** / **MiddlewareInterface.php** — Middleware
- **MiddlewareServiceProvider.php** — Enregistrement middleware
- **HttpServiceProvider.php** — Services HTTP
- **CsrfMiddleware.php** / **CsrfTokenManager.php** — Protection CSRF
- **ThrottleMiddleware.php** — Rate limiting
- **MaintenanceModeMiddleware.php** / **MaintenanceMode.php** — Mode maintenance
- **HttpsOnlyMiddleware.php** — Forçage HTTPS
- **CorsMiddleware.php** — CORS
- **TranslationMiddleware.php** — Middleware locale
- **AccessMiddleware.php** — Contrôle accès
- **RestorationMiddleware.php** — Restauration session
- **SecurityHeaders.php** / **SecurityHeadersMiddleware.php** — En-têtes sécurité
- **RequestHandlerInterface.php** — Contrat gestionnaire requête
- **ActionInvokerInterface.php** / **ContainerActionInvoker.php** — Invocation actions
- **JsonException.php** — Erreurs JSON

### 14. Mail (`Core/Mail`)
- **Mailer.php** / **MailerInterface.php** — Contrat mailer
- **MailManager.php** — Gestionnaire multi-transport
- **MailFactory.php** — Création emails
- **Mailable.php** — Abstraction message mail
- **GenericMailable.php** — Mailable générique
- **MimeMessage.php** / **MimeMessageBuilder.php** — Construction MIME
- **SmtpClient.php** / **SmtpConfig.php** / **SmtpMailer.php** — Transport SMTP
- **ArrayMailer.php** — Transport array (tests)
- **LogMailer.php** — Transport log
- **RetryingMailer.php** — Wrapper retry
- **MailChannel.php** — Abstraction canal
- **MailException.php** — Erreurs mail

### 15. Middleware (`Core/Middleware`)
- **ClosureMiddleware.php** — Middleware basé closure
- **MiddlewareInterface.php** — Contrat middleware
- **MiddlewarePipeline.php** — Exécution pipeline
- **MiddlewareResolver.php** — Résolution middleware
- **MiddlewareServiceProvider.php** — Enregistrement

### 16. Model (`Core/Model`)
- **Model.php** — Modèle de base type Eloquent
- **ModelQuery.php** — Constructeur requêtes modèle
- **Aggregate.php** — Support agrégation
- **AltersTables.php** — Trait modification tables

### 17. Queue (`Core/Queue`)
- **QueueInterface.php** — Contrat file d'attente
- **QueueManager.php** — Gestionnaire multi-files
- **QueueDriverInterface.php** — Contrat driver
- **DatabaseQueue.php** — Driver BDD
- **RedisDriver.php** — Driver Redis (Redisdriver.php)
- **SyncDriver.php** — Driver synchrone
- **Worker.php** / **WorkerOptions.php** — Workers queue
- **Job.php** / **JobInterface.php** / **JobEnvelope.php** / **JobPayload.php** — Abstraction job
- **JobRegistry.php** — Enregistrement jobs
- **JobException.php** — Erreurs job
- **FailedProcessingException.php** — Gestion échecs
- **UniqueJobGuard.php** — Prévention doublons
- **QueueException.php** — Erreurs queue

### 18. Routing (`Core/Routing`)
*Voir section Http pour les classes de routage*

### 19. Security (`Core/Security`)

**Chiffrement :**
- **Encryption.php** / **Encrypter.php** — Service chiffrement
- **EncryptionException.php** — Erreurs
- **Secret.php** — Gestion secrets

**Hachage :**
- **Hasher.php** / **HasherInterface.php** — Contrat hachage
- **Base32.php** / **Base64Rule.php** — Encodage
- **HasherServiceProvider.php** — Enregistrement

**Signature :**
- **Signer.php** — Signature messages
- **PayloadSigner.php** — Signature payloads
- **SignerServiceProvider.php** — Enregistrement

**CSRF :**
- **CsrfMiddleware.php** / **CsrfTokenManager.php** — *Voir Http*

**Rate Limiting :**
- **RateLimiter.php** — Limiteur débit
- **RateLimitResult.php** — Objet résultat
- **ThrottleMiddleware.php** — *Voir Http*
- **ThrottlesAuthAttempts.php** — Limitation tentatives auth

**Authentification :**
- **AuthManager.php** — Gestionnaire auth
- **AuthMiddleware.php** — Middleware auth
- **AuthGuardServiceProvider.php** — Enregistrement guards
- **GuardInterface.php** — Contrat guard
- **AuthenticatableInterface.php** — Contrat utilisateur
- **GuardServiceProvider.php** — Fournisseur service
- **UserProviderInterface.php** / **UserRepositoryInterface.php** — Fournisseurs utilisateur
- **InMemoryUserProvider.php** — Fournisseur mémoire
- **DatabaseUserProvider.php** — Fournisseur BDD
- **RepositoryUserProvider.php** — Fournisseur repository
- **UserProviderServiceProvider.php** — Enregistrement

**Tokens/JWT :**
- **Token.php** — Abstraction token
- **TokenGenerator.php** / **TokenGeneratorInterface.php** — Génération tokens
- **TokenGeneratorServiceProvider.php** — Enregistrement
- **TokenGuard.php** — Guard token
- **JwtManager.php** — Gestion JWT
- **JwtGuard.php** — Guard JWT
- **JwtException.php** — Erreurs JWT
- **JwtServiceProvider.php** — Enregistrement
- **OAuthTokenProviderInterface.php** — Tokens OAuth
- **AbstractOAuthTokenProvider.php** — Base OAuth
- **GoogleOAuthTokenProvider.php** — OAuth Google
- **MicrosoftOAuthTokenProvider.php** — OAuth Microsoft

**Double Facteur :**
- **TwoFactorAuthenticator.php** — Core 2FA
- **Totp.php** — Implémentation TOTP
- **TotpVerificationService.php** — Vérification
- **TwoFactorUnavailableException.php** — Erreurs
- **ValidationCodeGenerator.php** / **ValidationCodeGeneratorInterface.php** — Génération codes
- **ValidationCodeFormat.php** — Spécification format

**Permissions/Gates :**
- **Gate.php** — Porte autorisation
- **GateException.php** — Erreurs gate
- **PermissionInterface.php** — Contrat permission
- **RoleInterface.php** — Contrat rôle
- **GroupProviderInterface.php** — Fournisseur groupes
- **TableRoleProvider.php** / **TableMembershipResolver.php** — Rôles basés tables
- **PermissionMiddleware.php** — Middleware permissions

**En-têtes Sécurité :**
- **SecurityHeaders.php** / **SecurityHeadersMiddleware.php** — *Voir Http*

### 20. Session (`Core/Session`)
- **Session.php** — Abstraction session
- **SessionInterface.php** — Contrat session
- **SessionManager.php** — Gestionnaire multi-driver
- **SessionMiddleware.php** — Middleware HTTP
- **SessionServiceProvider.php** — Enregistrement
- **RedisSessionHandler.php** — Handler Redis
- **SessionTempStore.php** — Stockage temporaire
- **RememberMeStoreInterface.php** — Contrat remember me

### 21. Support (`Core/Support`)
Classes utilitaires :
- **Arr.php** / **Arr copy.php** — Helpers tableaux
- **Str.php** — Helpers chaînes
- **Collection.php** — Wrapper collection
- **Data.php** / **DataCollection.php** / **DataExport.php** / **DataManipulation.php** / **DataStatistics.php** / **DataTransformation.php** / **DataEmptiness.php** / **DataAccess.php** — Utilitaires données
- **Json.php** / **JsonExporter.php** — Utilitaires JSON
- **Number.php** — Helpers nombres
- **Debug.php** / **Debugger.php** — Débogage
- **Profiler.php** — Profilage
- **Faker.php** — Génération fausses données
- **Randomizer.php** — Génération aléatoire
- **Encoder.php** — Encodage
- **Utf8.php** — Utilitaires UTF-8
- **TextWrapper.php** — Habillage texte
- **Color.php** — Manipulation couleurs
- **Limits.php** — Utilitaires limites
- **Manager.php** — Classe de base manager
- **Factory.php** — Pattern factory
- **Blueprint.php** — Pattern blueprint
- **Segment.php** — Analyse segments
- **LineFilter.php** — Filtrage lignes

### 22. Translation (`Core/Translation`)
- **Translator.php** — Service traduction
- **TranslatorInterface.php** — Contrat
- **TranslationServiceProvider.php** — Enregistrement
- **TranslationMiddleware.php** — *Voir Http*

### 23. Validation (`Core/Validation`)
Moteur de validation complet :

**Core :**
- **Validator.php** — Validateur principal
- **RuleEngine.php** — Moteur exécution règles
- **RuleFactory.php** — Instanciation règles
- **RuleInterface.php** — Contrat règle
- **RuleRepositoryInterface.php** — Stockage règles
- **DatabaseRuleRepository.php** — Stockage BDD
- **ValidationCodeGenerator.php** — Génération codes

**Règles (100+) :**
- **Règles Type** : `AlphaRule`, `AlphaNumRule`, `AlphaDashRule`, `NumericRule`, `IntegerRule`, `DecimalRule`, `StringRule`, `ArrayRule`, `BooleanRule`, `DateRule`, `DateTimeRule`, `TimeRule`, `JsonRule`
- **Règles Format** : `EmailRule`, `UrlRule`, `IpRule`, `MacRule`, `IbanRule`, `PostalCodeRule`, `PhoneRule`, `HexColorRule`, `UlidRule`, `UuidRule`, `Base64Rule`, `AsciiRule`
- **Règles Comparaison** : `BetweenRule`, `MinRule`, `MaxRule`, `SizeRule`, `DigitsRule`, `DigitsBetweenRule`, `MultipleOfRule`, `NumberComparisonRule`, `DateComparisonRule`
- **Règles Ensemble** : `InRule`, `NotInRule`, `AcceptedRule`, `DeclinedRule`, `DistinctRule`
- **Règles Pattern** : `RegexRule`, `NotRegexRule`, `StartsWithRule`, `EndsWithRule`, `ContainsRule`, `MaskPattern`
- **Règles Conditionnelles** : `RequiredRule`, `SameRule`, `DifferentRule`, `ConfirmRule`, `DefaultRule`
- **Règles Négatives** : `NegativeRule`, `PositiveRule`
- **Règles Sécurité** : `NoHtmlRule`, `NoSpacesRule`, `NoSqlRule`, `StrongPasswordRule`, `LuhnRule`, `CsvRule`
- **Règles Fichier** : `FileRule`, `ImageRule`, `MimesRule`, `MaxSizeRule`
- **Règles Géographiques** : `LatitudeRule`, `LongitudeRule`
- **Fuseau Horaire** : `TimezoneRule`

**Types de Règles :**
- **AbstractFileRule.php** — Base règle fichier
- **AbstractEachRule.php** — Base règle each

### 24. View (`Core/View`)
Couche vue complète avec système de composants :

**Moteurs :**
- **ViewEngineInterface.php** — Contrat moteur
- **PhpEngine.php** — Moteur template PHP
- **TemplateEngine.php** — Moteur haut niveau
- **TemplateCompiler.php** — Compilation templates
- **TemplateCacheInterface.php** — Contrat cache
- **FileTemplateCache.php** — Cache fichiers
- **NullTemplateCache.php** — Cache nul
- **TemplateCacheException.php** — Erreurs cache

**Core :**
- **View.php** — Instance vue
- **ViewFactory.php** — Création vues
- **ViewFinder.php** — Découverte vues
- **ViewException.php** — Erreurs vue
- **ViewDefinition.php** — Métadonnées vue
- **ViewServiceProvider.php** — Enregistrement
- **Escaper.php** — Échappement sortie
- **SupportsIncludes.php** / **SupportsPageState.php** — Traits

**Composants (50+) :**

Base :
- **Component.php** — Composant de base
- **ComponentRegistry.php** — Registre composants
- **Slot.php** / **SlotManager.php** — Slots
- **HasIcon.php** — Support icônes
- **JsPath.php** — Helper chemin JS

Layout :
- **Layout.php** / **LayoutManager.php** — Layouts
- **Container.php** — Composant conteneur
- **Section.php** — Composant section
- **Row.php** / **Col.php** — Système grille

Navigation :
- **Nav.php** / **NavTree.php** / **NavNode.php** / **NavGroup.php** / **NavItem.php** / **NavLink.php** / **NavBadge.php** — Navigation

Formulaires :
- **Form.php** — Composant formulaire
- **Input.php** / **Textarea.php** / **Select.php** / **Checkbox.php** / **Radio.php** / **Switcher.php** — Champs
- **FileUpload.php** — Upload fichier
- **FieldGroup.php** — Groupement champs
- **Button.php** / **ButtonGroup.php** — Boutons
- **Label.php** — Labels

Affichage Données :
- **Table.php** — Tableaux données
- **Lister.php** — Rendu listes
- **Pagination.php** / **Paginator.php** — Pagination
- **Card.php** — Cartes
- **StatCard.php** — Cartes statistiques
- **Badge.php** — Badges
- **Avatar.php** — Avatars
- **Progress.php** — Barres progression
- **Spinner.php** / **Loading.php** / **Skeleton.php** — États chargement

Feedback :
- **Alert.php** — Alertes
- **Toast.php** — Toasts
- **Notification.php** — Notifications
- **Flash.php** — Messages flash
- **Error.php** — Affichage erreurs
- **EmptyState.php** — États vides
- **ConfirmDialog.php** — Confirmations
- **Tooltip.php** — Infobulles
- **Modal.php** / **Drawer.php** / **Dropdown.php** — Overlays

Structure :
- **Accordion.php** — Accordéons
- **Tabs.php** / **TabsContainer.php** — Onglets
- **Stepper.php** — Steppers
- **Breadcrumb.php** — Fils d'Ariane
- **ActionMenu.php** — Menus actions

Média :
- **Svg.php** / **SvgRenderer.php** — SVG
- **PngImage.php** / **PngRenderer.php** — PNG

Autres :
- **UnknownWidget.php** — Composant fallback inconnu

**Pages :**
- **Page.php** — Abstraction page
- **PageFactory.php** — Création pages
- **PageRegistry.php** — Registre pages
- **PageException.php** — Erreurs page
- **PageType.php** — Enum type page
- **AbstractPageType.php** — Type page base
- **SimplePageType.php** / **StaticPageType.php** / **ArticlePageType.php** / **LandingPageType.php** / **ErrorPageType.php** — Types pages
- **ErrorPageRenderer.php** — Rendu erreurs

**Partiels :**
- **Partial.php** — Abstraction partiel
- **PartialRegistry.php** — Registre partiels

**Meta :**
- **MetaManager.php** — Gestion balises meta

**Stack :**
- **StackManager.php** — Gestion pile vues

**Loop :**
- **Loop.php** — Composant boucle

### 25. WebSocket (`Core/WebSocket`)
- **WebSocketServerInterface.php** — Contrat serveur
- **WebSocketHandlerInterface.php** — Contrat gestionnaire
- **WebSocketConfig.php** — Configuration
- **ChannelHub.php** — Gestion canaux
- **ConnectionRegistry.php** — Suivi connexions
- **ConnectionInterface.php** — Contrat connexion
- **StreamConnection.php** — Connexion flux
- **StreamSelectServer.php** — Serveur select-based

**Protocole :**
- **Frame.php** — Trame WebSocket
- **FrameDecoder.php** — Décodage trames
- **Handshake.php** — Handshake
- **HandshakeException.php** — Erreurs handshake
- **ProtocolException.php** — Erreurs protocole

**Temps Réel (Spécifique App) :**
- **RealtimeChannelRule.php** — Règles canaux
- **RealtimeChannelRuleManagementController.php** — Gestion règles
- **RealtimeOrganization.php** — Organisation
- **RealtimeSchema.php** — Schéma
- **RealtimeSeeder.php** — Peuplement
- **RealtimeTicket.php** — Tickets
- **RealtimeUnit.php** / **RealtimeUnitMember.php** — Unités

---

## Principes de Conception Clés

1. **Contrats d'abord** — Les interfaces définissent les contrats avant les implémentations
2. **Pattern Service Provider** — Tous services enregistrés via providers
3. **Conformité PSR** — PSR-4, PSR-11, PSR-16, PSR-7/17 quand applicable
4. **Extensibilité** — Pattern Bridge pour intégrations tierces
5. **Séparation des responsabilités** — Chaque module a une responsabilité unique
6. **Core Agnostique** — Core utilisable indépendamment

---

## Utilisation dans la Couche App

Le namespace App (`src/App`) consomme les services Core via :
- Fournisseurs de services enregistrés dans `bootstrap/app.php`
- Façades / proxies statiques pour services courants
- Injection de dépendances via le conteneur
- Configuration via répertoire `config/`

---

*Généré depuis l'analyse classes/fichiers de src/Core — NM-FRAMEWORK v3*