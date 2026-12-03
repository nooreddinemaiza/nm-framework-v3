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
| `Core\` | Le moteur réutilisable : HTTP et routage, conteneur, configuration, base de données, événements, cache, sécurité, sessions, vues, files d’attente et autres composants transverses. | `src/Core/` |
| `App\` | L’application hôte de ce dépôt. Elle assemble le moteur et contient les contrôleurs, modèles, services, routes et règles métier propres à l’application NM. | `src/App/`, `routes/`, `bootstrap/` |
| `NM\Services\<Nom>\` | Les espaces de noms des services indépendants installables. Chaque service apporte un module métier séparé, décrit par son manifeste `service.json` et chargé par le gestionnaire de services. | `services/<identifiant>/` |

L’autoloader du projet mappe `Core\` vers `src/Core/` et `App\` vers
`src/App/`. Un service déclare son propre préfixe dans son manifeste. Par
exemple, le paquet Newsletter utilise `NM\Services\Newsletter\`.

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

## Capacités du moteur

Le noyau est conçu sans dépendance Composer obligatoire. Il comprend notamment :

- un autoloader PSR-4 et un pont facultatif vers Composer ;
- le cycle de requête HTTP, le routeur, les middlewares et les réponses ;
- un conteneur et un système de providers ;
- des abstractions de configuration, fichiers et journalisation ;
- l’accès aux bases de données, le query builder, les migrations et seeders ;
- les sessions, l’authentification, les contrôles d’accès et la validation ;
- les vues, le cache, les événements, les notifications et les files d’attente ;
- des composants de courrier, de temps réel et de WebSocket.

L’application `App\` de ce dépôt illustre leur assemblage dans un projet
concret. Elle inclut notamment des fonctions de comptes, de groupes,
de conversations et d’administration.

## Utiliser le moteur comme base d’un projet

1. Reprenez `src/Core/` comme couche moteur et gardez-y les fonctionnalités
   génériques.
2. Adaptez la couche application (`App\`) à votre projet : modèle de domaine,
   contrôleurs, routes, configuration, migrations et providers.
3. Isolez les fonctionnalités distribuables dans des services indépendants
   sous `services/<identifiant>/`, avec un namespace déclaré dans
   `service.json`.
4. Configurez le serveur web pour que `public/` soit la racine publique et
   que les routes passent par `public/index.php`.

Pour explorer l’application incluse et son point d’entrée CLI :

```sh
php bin/console list
```

Le framework requiert PHP **8.1 ou supérieur**. Les extensions PHP requises
dépendent des composants utilisés (par exemple le pilote PDO correspondant à
la base choisie).

## Organisation du dépôt

| Chemin | Contenu |
|---|---|
| `src/Core/` | Composants du moteur |
| `src/App/` | Application hôte de référence |
| `services/` | Services installables |
| `bootstrap/` et `routes/` | Initialisation et routes de l’application hôte |
| `config/` | Configuration |
| `public/` | Point d’entrée HTTP et ressources publiques, dont le logo |
| `bin/` | Commandes CLI et serveur WebSocket |
| `storage/` | Vues, données persistantes, cache et journaux |
| `docs/` | Documentation consacrée aux services installables |

## Documentation des services

Le dossier [`docs/`](./docs/README.md) contient les guides et références
concernant les **services installables**. Il ne constitue pas la documentation
complète du moteur ni de toutes les possibilités du framework. Les espaces de
noms, composants et points d’entrée de base sont présentés ci-dessus et dans
le code de `src/Core/` et `src/App/`.
