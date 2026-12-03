<p align="center">
  <img src="public/assets/images/logo.png" alt="Logo NM Framework" width="220">
</p>

<h1 align="center">NM Framework v3</h1>

<p align="center">
  Un moteur PHP modulaire pour construire des applications et des projets métier.
</p>

NM Framework est une base applicative PHP organisée pour séparer le moteur,
l’application hôte et les modules installables. Le code du moteur peut servir
de fondation à d’autres projets : leur logique métier doit vivre dans leur
application, sans transformer le noyau en application spécifique.

## Les trois espaces de noms

| Espace de noms | Rôle | Emplacement principal |
|---|---|---|
| `Core\` | Le moteur réutilisable : cycle de vie, autoload PSR-4, conteneur, providers, HTTP, routage, base de données, sécurité, vues, cache, files d’attente et autres composants transverses. | `src/Core/` |
| `App\` | L’application hôte de référence. Elle assemble le moteur et contient les contrôleurs, modèles, services, migrations, routes et règles métier propres à l’application NM. | `src/App/`, `routes/`, `bootstrap/` |
| `NM\Services\<Nom>\` | Les namespaces des services indépendants installables. Chaque service apporte un module métier séparé, décrit par son manifeste `service.json` et chargé par le gestionnaire de services. | `services/<identifiant>/` |

L’autoloader du projet mappe `Core\` vers `src/Core/` et `App\` vers
`src/App/`. Un service déclare son propre préfixe dans son manifeste. Par
exemple, le paquet Newsletter utilise `NM\Services\Newsletter\`.
Consultez la [présentation de Core](./src/Core/README.md) et la
[présentation de App](./src/App/README.md) pour le détail de leurs modules.

### Séparation des responsabilités

- **Core** fournit les mécanismes génériques nécessaires à une application
  PHP. Il ne devrait pas contenir les règles métier d’un projet particulier.
- **App** est l’application de référence et le point d’extension principal
  pour créer un projet : on y définit son domaine, sa configuration, ses
  routes et l’assemblage de ses composants.
- **NM Services** permet de distribuer des fonctionnalités métier séparément
  de l’application hôte. Un service indépendant possède son manifeste, son
  provider et ses composants déclarés; il peut ensuite être installé et activé
  via l’interface ou la console.

Dans cette architecture, `App\Application` étend
`Core\Application\Application`. Le bootstrap construit l’application,
enregistre ses providers et charge ses routes. Un nouveau projet peut ainsi
reprendre les composants de `Core\`, fournir sa propre application hôte et
n’ajouter des services installables que lorsque cela est utile.

## Core : les composants du moteur

Le noyau fournit des contrats et des implémentations réutilisables, sans
dépendance Composer obligatoire. Ses principaux blocs comprennent :

- **Exécution et extension** : cycle de vie de l’application, autoload PSR-4
  (pont Composer facultatif), conteneur d’injection de dépendances, providers,
  bootstrap et console.
- **Web et sécurité** : requêtes/réponses HTTP, routeur, génération d’URL,
  middlewares, sessions, authentification, autorisation, CSRF, chiffrement,
  signatures et validation.
- **Données** : connexions et pilotes de base de données, query builder,
  transactions, migrations, seeders et fondations de modèles.
- **Services transverses** : configuration et environnement, système de
  fichiers, journalisation, cache, événements, courrier, notifications et
  files d’attente.
- **Présentation et communication** : moteur de vues PHP avec composants et
  layouts, traduction, Server-Sent Events et infrastructure WebSocket.

Les dépendances externes sont facultatives : les bridges de `Core\Bridge`
permettent d’adapter certaines bibliothèques tierces sans rendre Composer
obligatoire pour démarrer le moteur.

## App : une application construite sur le moteur

`App\Application` étend `Core\Application\Application`. La couche App configure
le moteur, enregistre les providers propres au projet et relie ses routes,
middlewares, contrôleurs et services métier.

L’application de référence illustre notamment :

- l’authentification, les comptes, les rôles et les permissions ;
- les groupes, les invitations, les conversations et les notifications ;
- les commandes console, l’installation, les migrations et les seeders ;
- l’administration, les paramètres, les événements et les tâches asynchrones ;
- des domaines métier comme les articles, le catalogue, les stocks et les
  ventes, dont certaines fonctionnalités peuvent être distribuées comme
  services indépendants.

Les éléments de l’application hôte sont organisés par responsabilité :
`Controllers/` pour HTTP, `Models/` et `Database/` pour les données,
`Services/` pour la logique métier, `Providers/` pour l’intégration au
conteneur, `Events/` et `Queue/` pour les traitements transverses, et
`Realtime/` pour les handlers WebSocket. La référence détaillée se trouve dans
[`src/App/README.md`](./src/App/README.md).

### Points d’entrée

| Exécution | Point d’entrée | Rôle |
|---|---|---|
| Web | `public/index.php` → `bootstrap/app.php` → `App\Application` | Initialise l’application puis transmet la requête au routeur et aux contrôleurs. |
| Console | `bin/console` | Exécute les commandes du framework et de l’application. |
| WebSocket | `bin/ws-server` | Démarre le serveur temps réel séparément du serveur HTTP. |
| Queue | `php bin/console queue:worker` | Traite les tâches asynchrones avec le worker. |

## Installation du framework

### Prérequis

- PHP **8.3 ou supérieur**, avec le support Argon2id.
- Git pour cloner le dépôt (ou téléchargez l’archive ZIP depuis GitHub).
- Un serveur web configuré pour servir `public/` et transmettre les routes à
  `public/index.php`. Utilisez HTTPS pour l’installation sur un serveur.
- Un pilote PDO correspondant à la base de données choisie. MySQL et SQLite
  sont pris en charge par le bootstrap actuel.

### Apache et Nginx

La configuration fournie pour cette version s’appuie sur Apache et les fichiers
`.htaccess` à la racine et dans `public/` (réécriture des URL et règles
d’accès). Apache doit avoir `mod_rewrite` activé et autoriser les règles
`.htaccess`.

Nginx ne lit pas les fichiers `.htaccess`. Pour l’utiliser, configurez le
document root sur `public/` et ajoutez les règles équivalentes ci-dessous dans
votre bloc `server` HTTPS. Adaptez le chemin du projet et le socket PHP-FPM :

```nginx
root /var/www/nm-framework-v3/public;
index index.php;

location / {
    try_files $uri $uri/ /index.php?$query_string;
}

# N'autoriser l'exécution PHP que pour le front controller.
location = /index.php {
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    fastcgi_pass unix:/run/php/php8.3-fpm.sock;
}

location ~ \.php$ {
    return 404;
}

# Bloquer les fichiers cachés, sauf les chemins ACME utilisés par TLS.
location ~ /\.(?!well-known).* {
    deny all;
}

location ~* \.(css|js|png|jpe?g|gif|ico|svg|webp|woff2?|ttf|eot)$ {
    try_files $uri =404;
    expires 1y;
    add_header Cache-Control "public, max-age=31536000, immutable";
}

gzip on;
gzip_types text/css application/javascript application/json text/javascript
           text/xml application/xml image/svg+xml;
```

### Étapes

1. Téléchargez le code source et placez-vous dans le dossier du projet :

   ```sh
   git clone https://github.com/nooreddinemaiza/nm-framework-v3.git
   cd nm-framework-v3
   ```

2. Configurez votre serveur web avec `public/` comme racine publique. Ne
   publiez pas directement la racine du dépôt. Assurez-vous que PHP peut
   écrire dans `config/` et dans les emplacements nécessaires sous `storage/`.

3. Créez une base de données et un utilisateur dédiés si vous utilisez MySQL.
   Vérifiez que le fichier `config/.env` existe et qu’il est lisible et
   inscriptible par PHP. Ce fichier est ignoré par Git; créez-le s’il est
   absent. Il recevra la configuration et les secrets propres à l’installation.

4. Depuis la racine du projet, amorcez l’installation en ligne de commande :

   ```sh
   php bin/console install:init
   ```

   Conservez les identifiants console affichés : le mot de passe n’est montré
   qu’une seule fois.

5. Vérifiez l’état de l’installation et préparez l’accès à l’assistant web :

   ```sh
   php bin/console install:status
   php bin/console install:web
   ```

6. Ouvrez l’URL affichée par la commande, connectez-vous avec les identifiants
   console et suivez l’assistant pour configurer l’application, la base de
   données, les migrations et le compte administrateur.

Les étapes CLI des migrations et seeders peuvent être reprises avec
`php bin/console install:continue`. Les paramètres saisis pendant
l’installation sont enregistrés dans `config/.env`; ne partagez pas ce fichier.
Pour les détails de sécurité et de reprise, consultez le
[guide d’installation sécurisée](./docs/installation-securisee.md).

## Utiliser le moteur comme base d’un projet

1. Reprenez `src/Core/` comme couche moteur et gardez-y les fonctionnalités
   génériques ; consultez la [documentation du namespace Core](./src/Core/README.md).
2. Adaptez la couche application (`App\`) à votre projet : modèle de domaine,
   contrôleurs, services, routes, configuration, migrations et providers.
   La [documentation du namespace App](./src/App/README.md) décrit les patterns
   et les points d’intégration utilisés ici.
3. Isolez les fonctionnalités distribuables dans des services indépendants
   sous `services/<identifiant>/`, avec un namespace déclaré dans
   `service.json`.
4. Configurez le serveur web pour que `public/` soit la racine publique et
   que les routes passent par `public/index.php`.

Pour explorer l’application incluse et son point d’entrée CLI :

```sh
php bin/console list
```

Les extensions PHP requises dépendent des composants utilisés (par exemple le
pilote PDO correspondant à la base choisie).

## Organisation du dépôt

| Chemin | Contenu |
|---|---|
| `src/Core/` | Composants génériques du moteur (`Core\`) |
| `src/App/` | Application hôte de référence (`App\`) : contrôleurs, services, modèles, migrations, providers et seeders |
| `services/` | Paquets installables, avec leur namespace déclaré dans `service.json` |
| `bootstrap/` et `routes/` | Initialisation de l’application et routes réparties par domaine |
| `config/` | Configuration par défaut et configuration locale |
| `public/` | Point d’entrée HTTP et ressources publiques, dont le logo |
| `bin/` | Commandes CLI et serveur WebSocket |
| `storage/` | Vues, fichiers persistants, cache, journaux et sauvegardes |
| `src/Core/README.md` et `src/App/README.md` | Présentations des deux namespaces et de leurs modules |
| `docs/` | Documentation consacrée aux services installables |

## Documentation des services

Les fichiers [`src/Core/README.md`](./src/Core/README.md) et
[`src/App/README.md`](./src/App/README.md) présentent respectivement les
composants du moteur et l’application qui les assemble. Le dossier
[`docs/`](./docs/README.md) est consacré aux guides et références des
**services installables** ; il ne constitue pas la documentation complète du
framework.
