# Documentation du Namespace App

## Vue d'ensemble

Le **namespace App** (`src/App`) représente la couche application du NM-FRAMEWORK v3. Il contient toute la logique métier, les modèles de domaine, les contrôleurs, les services et les fonctionnalités spécifiques à l'application construites sur le framework Core. C'est ici que les fonctionnalités réelles de l'application sont implémentées.

---

## Structure des Répertoires

```
src/App/
├── Application.php              # Point d'entrée application & configuration
├── Console/                     # Commandes CLI & authentification
├── Controllers/                 # Contrôleurs HTTP (web & API)
├── Database/                    # Bootstrapping BDD, procédures, migrations
├── Events/                      # Événements application & souscripteurs
├── Exceptions/                  # Exceptions spécifiques application
├── Helpers/                     # Factories vues/helpers
├── Middleware/                  # Middleware application
├── Migrations/                  # Migrations BDD (100+)
├── Models/                      # Modèles type Eloquent (50+)
├── Providers/                   # Fournisseurs services (auth, queue, realtime, etc.)
├── Queue/                       # Jobs queue
├── Realtime/                    # Gestionnaires WebSocket
├── Seeders/                     # Seeders base de données
├── Seo/                         # Fournisseurs sitemap
├── Services/                    # Services logique métier (30+)
├── Support/                     # Support auth/session
└── View/                        # Contexte vue & résolveurs
```

---

## Modules Application

### 1. Bootstrap Application (`App/Application.php`)
Classe application principale étendant Core Application :
- Enregistrement fournisseurs services
- Configuration services core
- Chargement routes
- Enregistrement middleware
- Liaison gestionnaire exceptions

### 2. Console (`App/Console`)

**Commandes :**
- **HelloCommand.php** — Commande hello world basique
- **AppMaintenanceCommand.php** — Basculement mode maintenance
- **ConsoleCredentialsResetCommand.php** — Réinitialisation identifiants console
- **InstallationInitCommand.php** — Initialisation installation
- **InstallationWebCommand.php** — Installation web
- **InstallationContinueCommand.php** — Continuer installation
- **InstallationStatusCommand.php** — Statut installation
- **MigrateCommand.php** — Exécuter migrations
- **MigrateRollbackCommand.php** — Annuler migrations
- **IndependentServiceMigrateCommand.php** — Migrer services indépendants
- **IndependentServiceRollbackCommand.php** — Annuler services indépendants
- **QueueLifecycleCommand.php** — Gestion queue

**Authentification :**
- **ConsoleAuthenticator.php** — Authentification accès console

### 3. Contrôleurs (`App/Controllers`)

**Base :**
- **Controller.php** — Contrôleur base avec fonctionnalités communes

**Concerns (Traits) :**
- **RequiresSuperAdmin.php** — Autorisation super admin
- **RespondsWithSettingsErrors.php** — Réponses erreurs settings

**API :**
- **Api/ServicesController.php** — API gestion services

**Contrôleurs Web :**
- **ArticleController.php** — Gestion articles
- **CatalogController.php** — Catalogue produits
- **CashRegisterController.php** — Caisse/POS
- **ConversationController.php** — Messagerie/conversations
- **DashboardController.php** — Tableau de bord principal
- **DevicesController.php** — Gestion appareils
- **GroupInvitationController.php** — Invitations groupes
- **GroupManagementController.php** — CRUD groupes
- **GroupMembershipController.php** — Membres groupes
- **InventoryController.php** — Gestion stock
- **LocaleController.php** — Langue/locale
- **NotificationManagementController.php** — Notifications
- **NotificationsController.php** — Notifications utilisateur
- **OnlinePaymentController.php** — Traitement paiements
- **PageManagementController.php** — Pages CMS
- **PermissionManagementController.php** — Permissions
- **ProfileController.php** — Profil utilisateur
- **PublicRegistrationController.php** — Inscription publique
- **RoleManagementController.php** — Rôles
- **TestController.php** — Endpoints test
- **TwoFactorSetupController.php** — Configuration 2FA
- **UserController.php** — Gestion utilisateurs

**Contrôleurs Dashboard :**
- **Dashboard/AdminPanelController.php** — Panneau admin
- **Dashboard/ApplicationSettingsController.php** — Settings application
- **Dashboard/DatabaseSettingsController.php** — Settings BDD
- **Dashboard/LogManagementController.php** — Logs
- **Dashboard/MailSettingsController.php** — Settings mail
- **Dashboard/MaintenanceController.php** — Maintenance
- **Dashboard/ProgrammabilityController.php** — Programmabilité
- **Dashboard/QueueSettingsController.php** — Config queue
- **Dashboard/SeoFilesController.php** — Fichiers SEO
- **Dashboard/ServicesController.php** — Services
- **Dashboard/StatsController.php** — Statistiques
- **Dashboard/WebsocketController.php** — Dashboard WebSocket

**Contrôleurs Installation :**
- **InstallationAuthController.php** — Auth installation
- **InstallationController.php** — Flux installation
- **InstallationCompletionController.php** — Finalisation

**Contrôleurs Temps Réel :**
- **Realtime/ChannelRuleManagementController.php** — Règles canaux
- **Realtime/OrganisationController.php** — Organisations
- **Realtime/QueueController.php** — Files temps réel
- **Realtime/TicketManager.php** — Gestion tickets
- **RealtimeChannelRuleManagementController.php** — Doublon ? (voir ci-dessus)

### 4. Base de Données (`App/Database`)

**Bootstrapping :**
- **CrudBootstrapper.php** — Enregistrement CRUD
- **StatsBootstrapper.php** — Enregistrement statistiques

**Maintenance :**
- **DatabaseMaintenance.php** — Opérations maintenance
- **Events/RunDatabaseCleanup.php** — Événement nettoyage

**Procédures (Procédures Stockées) :**
- **CleanupActivityLogs.php** — Nettoyage logs activité
- **CleanupExpiredPasswordResets.php** — Nettoyage reset mots de passe expirés
- **CleanupExpiredVerifications.php** — Nettoyage vérifications expirées
- **CleanupFailedLoginLogs.php** — Nettoyage logs connexions échouées

### 5. Événements (`App/Events`)

- **ActivityLogSubscriber.php** — Souscripteur journal activité
- **GroupInvitationCreated.php** — Événement invitation groupe
- **UserCreated.php** — Événement création utilisateur
- **UserUpdated.php** — Événement mise à jour utilisateur
- **UserDeleted.php** — Événement suppression utilisateur

### 6. Exceptions (`App/Exceptions`)

- **InvitationException.php** — Erreurs liées invitations

### 7. Helpers (`App/Helpers`)

- **NavbarFactory.php** — Génération barre navigation

### 8. Middleware (`App/Middleware`)

- **DbOnMiddleware.php** — Middleware connexion BDD
- **InstallationMiddleware.php** — Garde installation
- **MessagingServiceMiddleware.php** — Injection service messagerie
- **SocialAuthServiceMiddleware.php** — Injection auth sociale

### 9. Migrations (`App/Migrations`) — 100+ migrations

**Tables Core :**
- **CreateSystemTables.php** — Tables système
- **CreateAuthTables.php** — Tables authentification
- **CreateAccessControlTables.php** — Tables RBAC
- **CreateGroupTables.php** — Groupes
- **CreateNotificationTables.php** — Notifications
- **CreateMessagingTables.php** — Messagerie
- **CreateArticleTables.php** — Articles
- **CreateCatalogTables.php** — Catalogue produits
- **CreateInventoryCatalogTables.php** — Catalogue stock
- **CreateInventoryOperationsTables.php** — Opérations stock
- **CreateInventoryDiscountsTable.php** — Remises
- **CreateSalesCoreTables.php** — Ventes core
- **CreateSalesCartOrderTables.php** — Panier/commandes
- **CreateSalesPaymentLedger.php** — Grand livre paiements
- **CreateCashRegisterTables.php** — Caisse
- **CreateCashReceipts.php** — Reçus
- **CreateOnlinePaymentsTables.php** — Paiements en ligne
- **CreatePageManagementTables.php** — Pages CMS
- **CreatePublicRegistrationAttemptsTable.php** — Tentatives inscription
- **CreateSocialIdentitiesTable.php** — Auth sociale

**Altérations/Ajouts :**
- **AddCatalogReferenceSlugs.php** — Slugs catalogue
- **AddCatalogSeoTagsAndVariantCost.php** — Tags SEO & coût variante
- **AddCatalogTrendMetrics.php** — Métriques tendances
- **AddInventoryReservationAllocationTimestamps.php** — Timestamps réservation
- **AddRegistrationRoleToGroupInvitations.php** — Rôles inscription
- **AddSalesOrderPublicReference.php** — Références publiques commandes
- **AddCashPaymentReferences.php** — Références paiement espèces
- **AddMigrationHere.php** — Placeholder migration
- **CatalogMigration.php** — Migration catalogue
- **IncreaseArticleContentCapacity.php** — Capacité contenu article
- **IncreaseCatalogProductDescriptionCapacity.php** — Capacité description produit
- **InventoryMigration.php** — Migration stock
- **LegacyInventoryCatalogTables.php** — Tables legacy
- **RebuildInventoryCatalogForCatalog.php** — Reconstruction catalogue
- **RepairCatalogPublicSchema.php** — Réparation schéma public

### 10. Modèles (`App/Models`) — 50+ modèles type Eloquent

**Authentification & Utilisateurs :**
- **User.php** — Modèle utilisateur
- **UserSession.php** — Sessions
- **UserStats.php** — Statistiques utilisateur
- **UserTwoFactorAuth.php** — 2FA
- **PasswordReset.php** — Reset mots de passe
- **Verification.php** — Vérification email/téléphone
- **LoginLog.php** — Historique connexions
- **SocialIdentity.php** — Identités OAuth
- **PublicRegistrationAttempt.php** — Tentatives inscription

**Autorisation (RBAC) :**
- **Role.php** — Rôles
- **RoleUser.php** — Pivot rôle-utilisateur
- **Permission.php** — Permissions
- **PermissionRole.php** — Pivot permission-rôle
- **PermissionUser.php** — Pivot permission-utilisateur
- **Group.php** — Groupes
- **GroupUser.php** — Pivot groupe-utilisateur
- **GroupPermission.php** — Permissions groupe
- **GroupInvitation.php** — Invitations groupe
- **GroupInvitationEmail.php** — Emails invitation
- **GroupInvitationUse.php** — Utilisation invitation
- **GroupJoinRequest.php** — Demandes adhésion

**Contenu (Articles) :**
- **Article.php** — Articles
- **ArticleCategory.php** — Catégories
- **ArticleCategoryAssignment.php** — Assignations catégorie
- **ArticleView.php** — Suivi vues

**Catalogue (Produits) :**
- **CatalogProduct.php** — Produits
- **CatalogVariant.php** — Variantes
- **CatalogBrand.php** — Marques
- **CatalogCategory.php** — Catégories
- **CatalogProductMedia.php** — Médias produits

**Messagerie :**
- **Conversation.php** — Conversations
- **ConversationMessage.php** — Messages
- **ConversationMessageReceipt.php** — Accusés lecture
- **ConversationUser.php** — Participants
- **ConversationPolicy.php** — Politiques
- **ConversationGroupPolicy.php** — Politiques groupe

**Notifications :**
- **Notification.php** — Notifications
- **NotificationAudience.php** — Audiences
- **NotificationReceiver.php** — Destinataires

**Temps Réel :**
- **RealtimeChannelRule.php** — Règles canaux

**Settings :**
- **Setting.php** — Paramètres application
- **Audience.php** — Audiences

### 11. Fournisseurs (`App/Providers`)

- **GateServiceProvider.php** — Gates autorisation
- **QueueServiceProvider.php** — Configuration queue
- **RealtimeTicketServiceProvider.php** — Tickets temps réel
- **SessionServiceProvider.php** — Configuration session
- **SitemapServiceProvider.php** — Enregistrement sitemap
- **AuthByCredentials.php** — Authentification par identifiants

### 12. Queue (`App/Queue`)

**Jobs :**
- **Jobs/SendMailJob.php** — Job envoi email

### 13. Temps Réel (`App/Realtime`)

- **AppWebSocketHandler.php** — Gestionnaire WebSocket application
  *Étend le gestionnaire WebSocket Core avec logique app-spécifique*

### 14. Seeders (`App/Seeders`)

- **DefaultGroupSeeder.php** — Groupes par défaut
- **GroupPermissionSeeder.php** — Permissions groupes
- **InventorySettingsSeeder.php** — Settings stock
- **PermissionSeeder.php** — Permissions
- **RealtimeChannelRuleSeeder.php** — Règles canaux
- **RolePermissionSeeder.php** — Permissions rôles
- **RoleSeeder.php** — Rôles

### 15. SEO (`App/Seo`)

- **SitemapProviderInterface.php** — Contrat sitemap
- **SitemapProviderRegistry.php** — Registre fournisseurs
- **SitemapService.php** — Génération sitemap
- **CatalogSitemapProvider.php** — Sitemap catalogue
- **PageManagementSitemapProvider.php** — Sitemap CMS

### 16. Services (`App/Services`) — 30+ services métier

**Services Core :**
- **ArticleService.php** — Gestion articles
- **ArticleConfigurationStore.php** — Config articles
- **ArticleContentSanitizer.php** — Sanitisation contenu
- **Authentication.php** — Service authentification
- **DashboardService.php** — Données dashboard
- **GroupInvitationService.php** — Invitations
- **LogManagementService.php** — Gestion logs
- **Mail.php** — Service mail
- **Password.php** — Gestion mots de passe
- **VerificationService.php** — Codes vérification
- **QueueProcessManager.php** — Traitement queue
- **QueueSettingsService.php** — Settings queue
- **RealtimeTicketManager.php** — Tickets temps réel
- **RichTextSanitizer.php** — Sanitisation rich text

**Services Installation :**
- **InstallationService.php** — Installation principale
- **Installation/AdminAccountService.php** — Comptes admin
- **Installation/AttemptsGuard.php** — Limitation tentatives
- **Installation/ConsoleCredentialsManager.php** — Identifiants console
- **Installation/InstallableServiceCatalog.php** — Catalogue services
- **Installation/InstallationAccessManager.php** — Contrôle accès
- **Installation/InstallationInitializationManager.php** — Initialisation
- **Installation/InstallationLock.php** — Verrou installation
- **Installation/InstallationThrottle.php** — Limitation débit
- **Installation/MailVerificationService.php** — Vérification mail
- **Installation/ServiceInstallationService.php** — Installation services

**Services Settings :**
- **Settings/ApplicationSettingsService.php** — Settings app
- **Settings/DatabaseSettingsService.php** — Settings BDD
- **Settings/DatabaseTransferService.php** — Transfert BDD
- **Settings/MailSettingsService.php** — Settings mail
- **Settings/MaintenanceService.php** — Maintenance
- **Settings/PublicRegistrationGroupSettingsService.php** — Groups inscription
- **WebsocketSettingsService.php** — Settings WebSocket

**Fournisseurs :**
- **Providers/GateServiceProvider.php** — Gates
- **Providers/QueueServiceProvider.php** — Queue
- **Providers/RealtimeTicketServiceProvider.php** — Temps réel
- **Providers/SessionServiceProvider.php** — Session
- **Providers/SitemapServiceProvider.php** — Sitemap

### 17. Support (`App/Support`)

**Auth :**
- **Auth/UserSessionRememberMeStore.php** — Stockage remember me

### 18. Vue (`App/View`)

- **PublicViewContext.php** — Contexte données vue publique
- **PublicViewResolver.php** — Résolution vue publique

---

## Domaines Métier

### 1. Authentification & Autorisation
Système auth complet avec :
- Multi-guard authentification (web, API, console)
- Double facteur (TOTP)
- Connexion sociale (OAuth : Google, Microsoft)
- Reset mot de passe & vérification email
- Contrôle accès basé rôles (RBAC)
- Permissions basées groupes
- Inscription publique avec invitations

### 2. Gestion Contenu (Articles)
- CRUD articles avec catégories
- Contenu rich text avec sanitisation
- Suivi vues & statistiques
- URLs SEO-friendly

### 3. Catalogue Produits & Stock
- Produits, variantes, marques, catégories
- Gestion médias produits
- Suivi stock (mouvements, réservations)
- Moteur remises (catalogue, catégorie, marque, produit)
- Tags SEO & sitemaps
- Métriques tendances

### 4. Ventes & E-Commerce
- Panier & commandes
- Traitement paiements (en ligne + espèces)
- Grand livre paiements & reçus
- Caisse / POS
- Suivi commandes

### 5. Messagerie & Temps Réel
- Conversations (1:1 & groupes)
- Accusés lecture & statut lu
- Temps réel par canaux (WebSocket)
- Serveur WebSocket avec système tickets
- Notifications (in-app, email, push)

### 6. Administration & Settings
- Panneau admin avec dashboard
- Settings application (mail, BDD, queue, WebSocket)
- Mode maintenance
- Gestion logs
- Gestion fichiers SEO
- Installation & gestion services

### 7. Installation & Configuration
- Installateur web
- Installateur console
- Catalogue services & services indépendants
- Gestion migrations
- Peuplement (seeding)

---

## Patterns de Conception Clés

1. **Couche Service** — Logique métier dans Services, contrôleurs maigres
2. **Pattern Repository** — Modèles gèrent accès données
3. **Event-Driven** — Événements pour concerns transversaux (log activité, notifications)
4. **Pipeline Middleware** — Traitement requête/réponse
5. **Pattern Provider** — Enregistrement services via providers
6. **Schema par Migrations** — BDD versionnée
7. **Vues Basées Composants** — Composants réutilisables depuis Core

---

## Relation avec Core

App consomme Core via :
- **Service Providers** — Enregistrent services Core (Auth, Cache, Queue, etc.)
- **Façades/Proxies Statiques** — `Core\Facade\Cache`, `Core\Facade\Auth`, etc.
- **Injection Dépendances** — Injection constructeur dans contrôleurs/services
- **Configuration** — Fichiers `config/` mappent vers config Core
- **Extension Classes Core** — Contrôleurs étendent `Core\Http\Controller`, Modèles étendent `Core\Model\Model`

---

## Points d'Entrée

1. **Web** — `public/index.php` → `App\Application` → Router → Contrôleurs
2. **Console** — `console` → `Core\Console\ConsoleApplication` → Commandes App
3. **WebSocket** — `App\Realtime\AppWebSocketHandler` → Serveur WebSocket Core
4. **Queue Worker** — `Core\Queue\Worker` → Jobs App

---

*Généré depuis l'analyse classes/fichiers de src/App — NM-FRAMEWORK v3*