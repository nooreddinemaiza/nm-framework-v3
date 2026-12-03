# Guide de conception d’un paquet de service indépendant

Ce guide définit une structure commune pour créer un nouveau service et
améliorer les paquets existants. Il complète le guide opérationnel du
[registre des services indépendants](./independent-services.md).

L’objectif est qu’un service puisse être découvert, installé, migré, configuré,
activé, mis à jour et retiré sans ajouter son domaine au cœur du framework.
Un paquet activé exécute du PHP dans le processus principal : son origine et
son code doivent donc être examinés avant publication et activation.

## Principes de conception

- **Un domaine par paquet.** Garder ensemble son provider, ses routes, ses
  migrations, ses vues, ses ressources et ses seeders.
- **Dépendances explicites.** Déclarer uniquement les services indispensables
  dans `dependencies`; ne pas supposer qu’un autre service est installé.
- **Composants exacts.** Déclarer dans `components` chaque composant utilisé,
  et ne pas activer les composants inutiles.
- **Namespace propre.** Utiliser `NM\Services\<NomDuService>`; ne pas ajouter
  le code du paquet sous `App\` ou `Core\`.
- **Installation reproductible.** Les migrations doivent avoir un nom stable
  et les seeders doivent pouvoir être relancés sans créer de doublons.
- **Aucun secret dans le paquet.** Les secrets appartiennent à l’environnement
  ou à la configuration sécurisée du serveur, jamais au manifeste, aux vues
  générées ou aux journaux.

## Structure recommandée

Les dossiers des composants sont sensibles à leur casse. Les composants
désactivés peuvent être absents; les composants activés doivent respecter ces
chemins :

```text
mon-service/
├── service.json
├── README.md
├── Routes/
│   └── web.php
├── Database/
│   ├── Migrations/
│   │   └── CreateMonServiceTables.php
│   └── Seeders/
│       └── PermissionsSeeder.php
├── src/
│   ├── Providers/
│   │   └── MonServiceServiceProvider.php
│   ├── Controllers/
│   ├── Models/
│   └── Seeders/
│       └── PermissionsSeeder.php
├── Views/
├── Config/
│   └── config.php
└── Resources/
```

Le manifeste et le `README.md` à la racine sont requis. Le nom du dossier doit
correspondre exactement à l’identifiant déclaré dans `service.json`.
`src/Providers/<Provider>.php` doit correspondre au provider déclaré.

Les composants reconnus sont :

| Composant | Chemin attendu | Utilisation |
|---|---|---|
| `routes` | `Routes/web.php` | Routes HTTP du service |
| `migrations` | `Database/Migrations/` | Migrations propres au service |
| `seeders` | `Database/Seeders/` | Données initiales et permissions du service |
| `views` | `Views/` | Templates du service |
| `config` | `Config/config.php` | Valeurs de configuration par défaut |
| `resources` | `Resources/` | Ressources statiques ou fichiers distribués |

Les fichiers de migrations et de seeders sont lus directement depuis leur
dossier respectif; placez-les à sa racine, pas dans un sous-dossier.

## Manifeste `service.json`

Le manifeste doit être un objet JSON valide. Exemple de départ :

```json
{
  "package_format": 1,
  "id": "mon-service",
  "name": "Mon service",
  "description": "Description courte du domaine pris en charge.",
  "version": "1.0.0",
  "author": "Mon équipe",
  "namespace": "NM\\Services\\MonService",
  "provider": "NM\\Services\\MonService\\Providers\\MonServiceServiceProvider",
  "framework": {
    "min_version": "3.0.1",
    "max_version": null
  },
  "php": {
    "min": "8.3",
    "max": null
  },
  "extensions": [],
  "dependencies": [],
  "components": {
    "routes": true,
    "migrations": true,
    "seeders": true,
    "views": true,
    "config": false,
    "resources": false
  }
}
```

Règles importantes :

- `id` est en minuscules, avec des mots séparés par des tirets, par exemple
  `mon-service`; il doit aussi correspondre au nom du dossier.
- `version` suit le format sémantique `majeur.mineur.correctif`. Publier
  chaque changement sous une nouvelle version; une release existante ne se
  remplace pas.
- `namespace` et `provider` appartiennent au paquet, jamais à `App` ou `Core`.
- Les contraintes PHP et framework reflètent les versions réellement
  nécessaires. Ne déclarez pas une compatibilité plus large que celle testée.
- `extensions` énumère uniquement les extensions PHP obligatoires.
- `dependencies` contient les identifiants des services requis à l’exécution.
  Chaque dépendance doit exister et être activée avant le service qui en dépend.
- Déclarez explicitement tous les booléens de `components`, y compris
  `seeders`. Pour un nouveau paquet, ne comptez pas sur la compatibilité des
  anciens manifestes qui omettent ce champ.

## Rôle du provider et du code source

Le provider principal est chargé par le framework lorsque le service est actif.
Il enregistre les liaisons et services nécessaires dans le conteneur. Gardez
son enregistrement simple : les opérations ayant des effets de bord, les
requêtes à la base et les modifications de données doivent être exécutées au
moment approprié, pas simplement lors de l’enregistrement du provider.

Organisez les classes métier sous `src/` et suivez le namespace PSR-4 déclaré.
Réutilisez les composants publics du framework et documentez tout couplage
nécessaire à l’application hôte. Ne copiez pas des permissions d’un autre
service et n’ajoutez pas un nouveau service comme dépendance sans en avoir
besoin à l’exécution.

Dans `Routes/web.php`, protégez les routes selon leur usage : authentification,
autorisation, validation des données et protection CSRF pour les mutations.
Une action cachée dans l’interface n’est pas une protection d’accès.

## Migrations

Un service qui déclare `migrations: true` place ses migrations PHP directement
dans `Database/Migrations/`. Chaque fichier retourne une instance de
`Core\Database\Schema\Migration`. Donnez un nom stable au fichier et implémentez
`down()` lorsque le retour arrière est sûr et pertinent.

```php
<?php

return new class extends \Core\Database\Schema\Migration {
    public function up(\Core\Database\Schema\SchemaBuilderInterface $schema): void
    {
        $schema->create('mon_service_records', static function (
            \Core\Database\Schema\Blueprint $table
        ): void {
            $table->id();
            $table->string('name');
        });
    }

    public function down(\Core\Database\Schema\SchemaBuilderInterface $schema): void
    {
        $schema->dropIfExists('mon_service_records');
    }
};
```

Ne créez pas dans le service les tables centrales déjà fournies par le
framework, comme celles des utilisateurs, rôles ou permissions. Les détails du
cycle des migrations et de leur rollback sont dans
[independent-services.md](./independent-services.md#migrations-dun-service).

## Seeders et permissions

Le composant `seeders` sert aux données que le service doit établir dans la
base, notamment à **ses propres permissions**. Chaque fichier directement
présent dans `Database/Seeders/` retourne le nom complet d’une classe du
namespace du service, qui étend `Core\Database\Seeder`.

Fichier d’entrée `Database/Seeders/PermissionsSeeder.php` :

```php
<?php

declare(strict_types=1);

return \NM\Services\MonService\Seeders\PermissionsSeeder::class;
```

Cette classe est rangée sous
`src/Seeders/PermissionsSeeder.php`. Elle crée seulement les permissions
nécessaires au domaine du service et attribue les rôles voulus, par exemple
`super-admin` et `admin`. Si le service possède un rôle métier dédié, documentez
son usage et ses attributions.

Les seeders sont exécutés après les migrations et peuvent être rejoués lors de
la préparation ou de l’activation du service. Ils doivent donc être
**idempotents** : vérifier l’existence d’une permission avant de la créer,
éviter les doublons d’attribution et signaler explicitement une erreur si une
opération obligatoire échoue. Utilisez la transaction fournie par le
gestionnaire; un seeder ne doit pas masquer les erreurs.

Ne placez pas les permissions spécifiques au service dans le seeder central
de l’application. Ne déclarez pas une permission appartenant à un autre
service : si elle est indispensable, ajoutez ce service à `dependencies` et
vérifiez que l’absence de la dépendance est traitée explicitement.
La suppression d’un paquet ne supprime pas automatiquement ses permissions ni
ses données; ne supposez pas que le seeder sera appelé pour nettoyer la base.

## README du paquet

Le `README.md` explique comment comprendre et exploiter le service. Incluez au
minimum :

- le domaine et les fonctionnalités livrées;
- l’identifiant, le namespace et la version du paquet;
- ses dépendances et ce que chacune fournit;
- les routes principales et l’emplacement de l’interface d’administration;
- les permissions spécifiques, les rôles qui les reçoivent et leur usage;
- les paramètres requis, en précisant où les configurer sans exposer de secrets;
- les étapes de vérification et les limites fonctionnelles connues.

Gardez ce document synchronisé avec le manifeste et le comportement réel du
paquet. Évitez les instructions qui supposent qu’un ancien service App est
encore installé ou actif.

## Améliorer un service existant

Pour chaque paquet déjà publié :

1. Comparez son contenu avec son manifeste : chaque composant activé doit être
   présent et chaque composant absent doit rester désactivé.
2. Vérifiez le namespace, le provider, la compatibilité PHP/framework et les
   dépendances; retirez les déclarations devenues inutiles.
3. Vérifiez que ses permissions sont bien propres à son domaine et semées par
   le paquet. Ne dupliquez pas les permissions partagées du framework.
4. Vérifiez l’accès aux routes, les validations, les transactions et le
   comportement sans ses dépendances optionnelles.
5. Rendez ses migrations et seeders sûrs à rejouer; documentez explicitement
   les données qui ne sont pas supprimées lors d’un retrait ou rollback.
6. Mettez à jour le README, incrémentez la version, vérifiez l’archive et
   testez le paquet depuis le registre distant.

État de l’audit des 12 services publiés au 29 novembre 2026 :

| Services avec permissions propres et seeder | Services sans permissions propres identifiées |
|---|---|
| `articles`, `cash-register`, `inventory-service`, `messaging`, `online-payments`, `page-management`, `quotes`, `sales-service` | `global-search`, `hello-world`, `social-auth`, `translation` |

Cette liste décrit l’audit actuel, pas une règle permanente. Un service qui
ajoute ultérieurement des permissions propres doit ajouter son seeder et
incrémenter sa version.

## Création et vérification

Générez un squelette avec l’outil du dépôt; le nom du dossier doit correspondre
à l’identifiant. Choisissez seulement les composants utiles :

```powershell
python tools\create_service.py `
  --path service-publisher-sources\services\mon-service `
  --name "Mon service" `
  --description "Description courte du service." `
  --author "Mon équipe" `
  --version 1.0.0 `
  --php-min 8.3 `
  --components routes,migrations,seeders,views
```

Ajoutez `--dependencies id-requis` uniquement si un autre service est
indispensable à l’exécution. Pour un paquet sans migrations ou données à
amorcer, retirez respectivement `migrations` ou `seeders` de `--components`.

Avant publication, exécutez :

```powershell
python tools\verify_service.py --path service-publisher-sources\services\mon-service
python -m unittest discover -s tests\tools
php tests\services\independent\remote-install\run.php
```

Le runner distant vérifie les paquets actuellement publiés; il ne remplace pas
les tests propres au service en cours. Vérifiez aussi le PHP du paquet, ses
migrations et ses seeders avec les commandes de test prévues par le projet.
Préparez ensuite l’archive sans la publier :

```powershell
python tools\publish_service.py `
  --source service-publisher-sources\services\mon-service `
  --owner nooreddinemaiza `
  --repository nm-framework-installable-services `
  --key-id release-approuve
```

Le `key-id` doit correspondre à une clé publique approuvée par les serveurs.
Réutilisez la paire de clés correspondant à cet identifiant; ne créez pas une
nouvelle clé privée pour une mise à jour sans distribuer et approuver sa clé
publique. La clé privée ne doit jamais être publiée.

Pour le processus de publication GitHub, la configuration du registre, les
commandes d’installation et le test d’intégration distant, suivre
[independent-services.md](./independent-services.md).
