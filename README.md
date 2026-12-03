# NM Framework v3

Framework PHP et application web modulaire, version **3.0.1**. Le dépôt
regroupe un noyau maison, l'application NM et un système de services
indépendants installables. L'application fournit notamment la gestion des
comptes, des groupes, des conversations et des outils d'administration.

La documentation complète est disponible dans [`docs/`](./docs/README.md).

## Fonctionnalités

- Noyau PHP avec routage HTTP, conteneur de services, vues, sessions,
  authentification, autorisation, validation, journalisation et cache.
- Application d'administration avec comptes, groupes, conversations,
  notifications, paramètres et statistiques.
- Base de données, migrations, seeders et commandes CLI.
- Services indépendants extensibles, avec catalogue, vérification des paquets
  et commandes d'installation et d'activation.
- Fonctions temps réel via un serveur WebSocket distinct.
- Services fonctionnels documentés pour le catalogue, les stocks, les ventes,
  les paiements, les devis, la recherche globale, la traduction et la gestion
  des pages.

Les services optionnels doivent être configurés et activés avant utilisation.
Consultez la [documentation des services indépendants](./docs/independent-services.md)
et le [guide de l'application](./docs/application/README.md) pour connaître
leur état, leurs dépendances et leurs limites.

## Prérequis

- PHP **8.1 ou supérieur**, avec le pilote PDO correspondant à la base choisie.
- Le support **Argon2id** de PHP, requis pour initialiser l'installation.
- Un serveur web configuré avec `public/` comme racine web et
  `public/index.php` comme point d'entrée des routes. Ne publiez pas la racine
  du dépôt.
- Une base de données prise en charge : MySQL et SQLite sont disponibles dans
  le bootstrap actuel. Le support PostgreSQL doit être vérifié avant de le
  choisir.
- Node.js et npm uniquement pour reconstruire les styles Tailwind.

L'autoloader du projet est inclus ; Composer est facultatif. Pour les détails
de l'environnement et de l'architecture, consultez le
[guide du développeur](./docs/application/developpeur.md).

## Installation

1. Récupérez le dépôt et configurez le serveur web pour servir le dossier
   `public/` en HTTPS.
2. Créez une base et un utilisateur dédiés si vous utilisez MySQL.
3. Vérifiez que `config/.env` existe et est accessible en lecture et en
   écriture par PHP. Ce fichier contiendra les secrets et la configuration
   propres à l'installation : ne le publiez pas.
4. Depuis la console du serveur, initialisez l'installation :

   ```sh
   php bin/console install:init
   ```

   La commande active le mode maintenance et affiche les identifiants console
   une seule fois. Conservez-les en lieu sûr.

5. Vérifiez l'état puis préparez la reprise dans le navigateur :

   ```sh
   php bin/console install:status
   php bin/console install:web
   ```

6. Ouvrez l'URL affichée par la commande, connectez-vous avec les identifiants
   console et suivez l'assistant d'installation. Celui-ci configure
   l'application, la base, les migrations, le courrier, le WebSocket et le
   compte administrateur. Les migrations et seeders peuvent aussi être lancés
   depuis la CLI avec `php bin/console install:continue`.

L'assistant est conçu pour une installation sécurisée et ne doit pas être
ouvert avant son initialisation CLI. Consultez le
[guide d'installation sécurisée](./docs/installation-securisee.md) pour les
détails, la reprise et la récupération des identifiants.

## Utilisation

Les commandes disponibles sont affichées avec :

```sh
php bin/console list
```

Le tableau de bord se trouve sous `/dashboard/` et nécessite une session
autorisée. Les routes et droits varient selon les fonctionnalités et les
services activés.

Le serveur temps réel est un processus séparé. Sa configuration et son
exploitation sont décrites dans le
[guide de l'application](./docs/application/README.md).

## Structure du dépôt

| Chemin | Rôle |
|---|---|
| `public/` | Racine web et point d'entrée HTTP |
| `bootstrap/` | Initialisation de l'application |
| `src/Core/` | Noyau du framework |
| `src/App/` | Application NM et logique métier |
| `routes/` | Routes réparties par domaine |
| `config/` | Configuration par défaut et configuration locale |
| `services/` | Emplacement des services indépendants installés |
| `storage/` | Vues, fichiers persistants, cache, journaux et sauvegardes |
| `bin/` | Commandes CLI et serveur WebSocket |
| `docs/` | Guides d'installation, d'exploitation et de développement |

## Développement

Après l'installation, les sources de styles Tailwind se trouvent dans
`storage/files/global.css`. Pour reconstruire les styles :

```sh
npm run build
```

Pour les compiler à chaque modification :

```sh
npm run watch
```

Les scripts de style sont optionnels si vous ne modifiez pas ces sources.
Consultez le [guide du développeur](./docs/application/developpeur.md) pour
la structure du code, les conventions et le cycle des requêtes. Les commandes
de vérification propres à chaque service figurent dans sa documentation.

## Documentation

- [Index de la documentation](./docs/README.md)
- [Guide de l'application](./docs/application/README.md)
- [Guide du développeur](./docs/application/developpeur.md)
- [Installation sécurisée](./docs/installation-securisee.md)
- [Services indépendants](./docs/independent-services.md)
- [Extension Statistiques](./docs/stats.md)

Les documents d'audit, de brief et de spécification peuvent contenir des
éléments historiques. Leur statut et leurs limites sont indiqués dans
[`docs/README.md`](./docs/README.md).
