# Guide de l'application

Ce guide présente l'application de son installation à son exploitation
quotidienne. L'application est construite sur le framework PHP du dépôt et
regroupe la gestion des comptes, des groupes, des conversations et des outils
d'administration.

## Sommaire

- [Prérequis et installation](#prérequis-et-installation)
- [Première utilisation](#première-utilisation)
- [Fonctionnalités](#fonctionnalités)
- [Configuration](#configuration)
- [Exploitation et maintenance](#exploitation-et-maintenance)
- [Dépannage](#dépannage)
- [Documentation développeur](./developpeur.md)

## Prérequis et installation

### Prérequis

- PHP 8.1 ou supérieur, avec les extensions nécessaires au pilote PDO choisi.
- Un serveur web configuré pour servir le dossier `public/` et transmettre les
  routes à `public/index.php`.
- Une base de données prise en charge par l'installation. MySQL et SQLite
  disposent d'une grammaire de requêtes dans le bootstrap de base de données.
  Bien que PostgreSQL soit proposé par l'assistant, son branchement au
  bootstrapper applicatif doit être vérifié avant de le choisir.
- Node.js et npm uniquement si les feuilles de style Tailwind doivent être
  recompilées.

### Installation initiale

1. Récupérez le projet et configurez le serveur web avec `public/` comme
   racine web. Ne publiez pas la racine du dépôt.
2. Créez une base de données et un utilisateur dédiés si vous utilisez MySQL.
3. Depuis la console du serveur, lancez
   `php bin/console install:init`. Conservez les identifiants console affichés
   une seule fois.
4. Vérifiez l’état avec `php bin/console install:status`, puis lancez
   `php bin/console install:web` pour révoquer les anciennes sessions
   d’installation et obtenir l’URL de reprise.
5. Ouvrez l’URL affichée (`APP_URL/?stat=install`) sur une connexion HTTPS.
   L’étape `/install/login` demande les identifiants console et ouvre ensuite
   l’assistant.
6. Suivez l’assistant : application, base de données, migrations, seeders,
   courrier, WebSocket et compte administrateur. Les migrations et seeders
   peuvent aussi être exécutés avec
   `php bin/console install:continue`; les étapes à formulaire restent dans
   l’assistant Web.
7. Connectez-vous avec le compte administrateur créé. Une fois l’installation
   finalisée, l'assistant n'est plus accessible normalement.

L'assistant enregistre la configuration d'environnement dans
`config/.env`. Elle contient des secrets : limitez son accès au processus
PHP et ne le publiez pas dans un dépôt ou sur le web.

## Première utilisation

- Ouvrez `/connexion` pour vous connecter.
- Le tableau de bord se trouve sous `/dashboard/` et est réservé aux comptes
  autorisés. Certaines pages d'administration nécessitent des permissions
  supplémentaires.
- Les pages de compte et d'adhésion aux groupes se trouvent sous
  `/account/` (notamment `/account/groups/`). La gestion administrative des
  groupes se trouve sous `/dashboard/groups/`.
- Activez la vérification en deux étapes depuis les paramètres de sécurité du
  compte pour renforcer la connexion.

Les écrans et opérations de l'assistant d'installation et du tableau de bord
constituent les sources de référence pour les réglages disponibles dans la
version déployée.

L’activation de l’inscription publique se règle dans la gestion des
utilisateurs et reste réservée au super-admin. Le groupe de destination se
choisit dans la gestion des groupes. Le super-admin peut toujours le modifier ;
un administrateur peut également y accéder si le droit individuel
`public_registration.group.manage` lui est attribué. Ce droit ne peut être
accordé qu’à un seul administrateur à la fois.

Le logo de l’application se téléverse dans les informations générales des
paramètres de l’application. Il est ensuite utilisé dans la navigation du site
et du tableau de bord; le logo propre à la page d’accueil du framework reste
inchangé.

## Fonctionnalités

### Comptes et sécurité

L'application fournit la connexion, la déconnexion, la récupération du compte,
la réinitialisation du mot de passe, la vérification de l'adresse e-mail, la
gestion du profil et des appareils de session, ainsi que l'authentification à
deux facteurs TOTP.

### Groupes et conversations

Les membres peuvent rejoindre ou quitter des groupes, gérer leurs adhésions
selon leurs droits, et participer aux conversations autorisées. Les politiques
de conversation et de groupe contrôlent notamment l'accès aux messages et aux
médias.

### Notifications

Les notifications de compte peuvent être consultées et marquées comme lues.
Les administrateurs disposent d'outils distincts de gestion et de diffusion.

### Administration

Le tableau de bord regroupe la gestion des utilisateurs, des rôles et
permissions, des groupes, des conversations et notifications, ainsi que les
réglages de l'application, de la base de données, du courrier, de la
maintenance et du temps réel.

Les statistiques et exports sont décrits dans la
[documentation de l'extension Statistiques](../stats.md). Les outils CRUD
administratifs sont accessibles depuis les réglages de base de données.

### Temps réel

Le serveur WebSocket est lancé séparément par `bin/ws-server`. Il utilise une
base configurée, un secret de tickets et une liste d'origines autorisées. Le
temps réel ne fonctionne que lorsque `REALTIME_ON` est actif, que sa
configuration est complète et que le serveur a été démarré par l'exploitant.

Les services installables sont vérifiés avant leur résolution ou leur
utilisation : leurs migrations doivent être complètes et l'état
`service.<id>.enabled`, lorsqu'il est défini, ne doit pas les désactiver. Le
courrier est disponible uniquement si `MAIL_ON` est actif et que le pilote
choisi possède sa configuration requise.

## Configuration

Les réglages opérationnels sont conservés dans `.env` et peuvent être modifiés
par l'assistant ou les écrans d'administration prévus à cet effet. Les
principales familles sont :

| Famille | Exemples de réglages |
|---|---|
| Application | `APP_NAME`, `APP_URL`, `APP_CURRENCY`, `APP_ENV`, `APP_DEBUG`, `APP_TIMEZONE` |
| Base de données | `DB_ON`, `DB_DRIVER`, `DB_HOST`, `DB_DATABASE`, `DB_USERNAME` |
| Courrier | `MAIL_ON`, `MAIL_DRIVER` et paramètres du fournisseur |
| Session | `SESSION_LIFETIME`, `SESSION_IDLE_TIMEOUT`, paramètres du cookie |
| Temps réel | `REALTIME_ON`, `REALTIME_BIND`, `REALTIME_ALLOWED_ORIGINS`, `REALTIME_TICKET_SECRET` |

En production, désactivez le mode debug (`APP_DEBUG=false`), définissez
correctement l'URL publique, utilisez HTTPS et conservez les secrets hors du
contrôle de version. Les réglages de `config/` fournissent des valeurs par
défaut ; ils ne remplacent pas les secrets et valeurs propres à l'installation.

## Exploitation et maintenance

- Sauvegardez régulièrement la base et les fichiers persistants de `storage/`.
  Testez également la restauration des sauvegardes.
- Vérifiez les journaux sous `storage/logs/` après une erreur et surveillez
  l'espace disponible dans `storage/`.
- Utilisez les réglages de maintenance du tableau de bord pour les opérations
  prévues dans l'interface.
- Le serveur WebSocket est un processus indépendant : configurez son démarrage
  et son redémarrage avec le gestionnaire de services de l'hôte. Le fichier
  `config/ws-config.service` est un exemple de service systemd ; adaptez ses
  chemins, son utilisateur et son fichier d'environnement au déploiement.
- Pour reconstruire les styles après modification des sources Tailwind,
  exécutez `npm run build`. Pour les compiler à chaque changement, utilisez
  `npm run watch`.

## Dépannage

| Symptôme | Vérifications |
|---|---|
| L'assistant d'installation ne s'ouvre pas | Lancez d'abord `php bin/console install:init`, vérifiez l'état avec `install:status`, puis obtenez l'URL via `install:web`. |
| Erreur de connexion à la base | Vérifiez `DB_ON`, le pilote PDO, les identifiants, l'hôte et l'accès réseau. |
| Erreur après déploiement | Consultez `storage/logs/`, vérifiez les permissions d'écriture sur les emplacements nécessaires et désactivez l'affichage des erreurs en production. |
| Courriels non reçus | Vérifiez `MAIL_ON`, la configuration complète du pilote et les identifiants du fournisseur ; utilisez le test de configuration de courrier du tableau de bord. |
| Temps réel indisponible | Vérifiez que le processus WebSocket est démarré, que le port est joignable, que les origines sont autorisées et que le secret de ticket est défini. |
| Une page d'administration est inaccessible | Vérifiez la session, le rôle et la permission associée à la fonctionnalité. |

Pour ajouter ou modifier du code, consultez le [guide du développeur](./developpeur.md).
