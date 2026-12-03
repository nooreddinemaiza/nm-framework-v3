# Services indépendants distribués par registre

Le framework peut garder son cœur sans dépendance Composer et télécharger des
services PHP autonomes depuis un registre hébergé sur GitHub Pages. Le registre
publie des métadonnées JSON; les paquets ZIP peuvent être publiés dans une
release GitHub. Le serveur du projet synchronise le catalogue, télécharge et
vérifie le paquet, puis l’installe localement.

## Préparer le registre GitHub

Publiez au minimum les fichiers suivants sur GitHub Pages :

```text
catalog/
  index.json
  services/
    mon-service.json
```

`index.json` contient `catalog_version`, `updated_at` au format ISO-8601 UTC
et une liste `services` avec les identifiants et chemins relatifs des
manifestes. Chaque manifeste déclare son identifiant, sa version, sa
compatibilité, son dépôt HTTPS et son paquet ZIP HTTPS hébergé sur un domaine
GitHub autorisé par le téléchargeur (`github.com`, `codeload.github.com`,
`github.io` et les domaines GitHub de distribution de fichiers).

### Générer et publier un service avec Python

Le script `tools/publish_service.py` empaquette et peut publier un service
indépendant existant dans un dépôt GitHub unique qui héberge les sources, les
releases ZIP et le catalogue GitHub Pages. Il n’utilise que la bibliothèque
standard Python et PHP CLI avec OpenSSL (déjà requis pour vérifier les
signatures côté framework).

### Créer et vérifier un service

`tools/create_service.py` génère un squelette réutilisable à partir du dossier
cible et des informations du service. Le nom du dossier devient l’identifiant
par défaut; il doit correspondre à l’identifiant du paquet. Le script refuse
d’écraser un dossier cible non vide.

Pour le contrat de structure détaillé, les règles de conception et une
checklist d’amélioration des paquets existants, consulter le
[guide de conception des paquets](./independent-service-package-guide.md).

```powershell
python tools\create_service.py `
  --path services\inventory-service `
  --name "Inventory Service" `
  --description "Gestion indépendante des stocks." `
  --author "Mon équipe" `
  --components routes,migrations,config `
  --extensions json `
  --dependencies accounts
```

Le script crée `service.json`, le provider PHP, le README et les fichiers des
composants sélectionnés. Par défaut, seul `routes` est activé. Les composants
possibles sont `routes`, `migrations`, `seeders`, `views`, `config` et
`resources`.
Ajoutez `--namespace` ou les contraintes `--framework-min`, `--framework-max`,
`--php-min` et `--php-max` pour personnaliser le manifeste.

Avant de publier, vérifiez le dossier avec l’outil dédié :

```powershell
python tools\verify_service.py --path services\inventory-service
```

Il vérifie le manifeste, le provider, les composants déclarés, les chemins
portables et les limites compatibles avec l’installateur. Il échoue avec un
message explicite si une partie de la structure requise manque.

### Publier un service existant

Le répertoire passé à `--source` doit contenir le `service.json` et les sources
du paquet, notamment `src/` et le fichier du provider qu’il déclare. Les noms,
versions, dépendances, extensions PHP et composants sont lus depuis ce
manifeste; modifiez-le avant de publier une nouvelle version. Le script vérifie
les composants déclarés, les chemins et les limites de taille du framework,
sans modifier les fichiers du service.

```powershell
python tools\publish_service.py `
  --source services\mon-service `
  --owner mon-organisation `
  --repository registre-services `
  --key-id mon-service-release
```

Cette commande prépare le ZIP et le catalogue local dans
`service-publisher-output/` sans contacter GitHub. Ajoutez `--publish` pour
publier le paquet et le catalogue. Le token doit être défini dans
`GH_TOKEN` ou `GITHUB_TOKEN` comme décrit ci-dessous. Le nom du dossier source
peut être différent de l’identifiant déclaré dans `service.json`.

### Générer un scaffold de démonstration

Sans `--source`, le script conserve son mode scaffold et génère `hello-world`
dans `service-publisher-output/` :

```powershell
python tools\publish_service.py
```

En mode scaffold, le script génère les sources dans
`packages/hello-world/`. Dans les deux modes, il produit un ZIP dans `dist/`,
les fichiers `docs/catalog/`, une paire RSA de signature locale dans `keys/`
et un extrait de configuration pour le framework. Le répertoire de sortie est
ignoré par Git. La clé privée ne doit jamais être envoyée à GitHub; gardez une
sauvegarde sécurisée et réutilisez-la pour les versions suivantes. Ne
supprimez pas la clé associée à un `key_id` déjà approuvé par des serveurs.

Pour personnaliser le premier service :

```powershell
python tools\publish_service.py `
  --id hello-world `
  --name "Hello World" `
  --description "Un service de test minimal." `
  --author nooreddinemaiza `
  --version 1.0.0 `
  --owner nooreddinemaiza `
  --repository nm-framework-installable-services
```

Avant le test, examinez les sources générées et exécutez les tests locaux :

```powershell
python -m unittest discover -s tests\tools
```

Pour publier, créez un token GitHub localement, avec les permissions de dépôt
nécessaires, et définissez-le dans l’environnement PowerShell sans l’ajouter
aux fichiers du dépôt :

```powershell
gh auth token
$secureToken = Read-Host "GitHub token" -AsSecureString
$tokenPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secureToken)
try {
    $env:GH_TOKEN = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($tokenPointer)
     python tools/publish_service.py --source service-publisher-sources/services/social-auth --publish
} finally {
    [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($tokenPointer)
    Remove-Item Env:\GH_TOKEN -ErrorAction SilentlyContinue
}
```

Le script cherche le dépôt public `nooreddinemaiza/nm-framework-installable-services`
et le crée s’il est absent. Le token doit autoriser la création de dépôts
publics, l’écriture des fichiers/releases et la configuration de GitHub Pages.
Avec un token fine-grained, accordez les permissions de dépôt **Contents: Read
and write**, **Pages: Read and write** et les droits d’administration du dépôt
nécessaires pour activer Pages. Si votre type de token ne permet pas de créer le
dépôt, créez-le manuellement puis relancez le script. Ne collez jamais le token
dans une commande littérale, un fichier du projet ou un message.
La publication ajoute les sources sous `packages/<id>/`, crée une release
`<id>-v<version>` contenant le ZIP, puis met à jour le manifeste et
`docs/catalog/index.json`. Le nom de release inclut l’identifiant du service,
ce qui permet à plusieurs services du même dépôt d’utiliser la même version.
Ne republiez pas une version déjà publiée pour le même service : créez une
nouvelle version pour chaque paquet.

Le script tente d’activer GitHub Pages sur la branche principale, dossier
`/docs`. Si cette opération échoue, il affiche une alerte explicite et laisse
les fichiers et la release déjà publiés; activez alors Pages manuellement dans
les paramètres du dépôt avant de lancer `service:sync`. Dans ce cas, le script
retourne le code de sortie `2` pour signaler que la publication est partielle;
ne relancez pas la même version, car sa release existe déjà.

Après publication, copiez le contenu de
`service-publisher-output/framework-service-registry.php` dans
`config/service_registry.php` du framework, puis vérifiez que le registre est
accessible à l’adresse GitHub Pages affichée par le script. Définissez un
`--version` différent pour toute republication : une release GitHub existante
ne peut pas être recréée par le script.

Le manifeste du paquet inclut son SHA-256, `key_id` et `signature`. La
signature Ed25519 n’est pas utilisée : le framework vérifie une signature
OpenSSL SHA-256 basée sur les octets UTF-8 suivants, avec des retours à la
ligne LF :

```text
nm-service-package-v1
<service-id>
<version>
<sha256 du ZIP en minuscules>
```

La valeur `signature` est l’encodage Base64 de la signature binaire RSA/ECDSA
produite avec SHA-256. Gardez la clé privée hors du dépôt et du serveur; seule
la clé publique PEM doit être installée sur les serveurs qui font confiance à
ce registre.

## Configurer un serveur

Dans `config/service_registry.php`, définissez l’URL GitHub Pages et épinglez
localement les clés publiques approuvées :

```php
return [
    'enabled' => true,
    'url' => 'https://exemple.github.io/registre/',
    'trusted_keys' => [
        'release-2026' => <<<'PEM'
-----BEGIN PUBLIC KEY-----
... clé publique du signataire ...
-----END PUBLIC KEY-----
PEM,
    ],
    'revoked_key_ids' => [],
    'revoked_package_hashes' => [],
    'cache' => ['path' => 'storage/cache/service-registry'],
    'http' => ['timeout' => 10, 'maxbytes' => 1048576],
];
```

La configuration par défaut laisse le registre désactivé et n’approuve aucune
clé. Il n’est donc pas possible d’installer un paquet tant qu’une clé publique
n’est pas explicitement approuvée. Pour révoquer un signataire, ajoutez son
identifiant à `revoked_key_ids`; pour bloquer un paquet précis, ajoutez son
empreinte à `revoked_package_hashes`.

Le répertoire des services est `services/` par défaut et doit rester hors du
répertoire public. Il peut être redéfini dans la configuration
`independent_services`.

## Cycle d’utilisation

Les mêmes opérations sont disponibles depuis la section « Services
indépendants » du tableau de bord super-administrateur et depuis le CLI :

Dans le tableau de bord, « Gestion des services » affiche uniquement les
services installés, avec pagination, recherche et filtres d’état. La page
« Découvrir des services » affiche le catalogue complet (services installés
compris), également avec pagination, filtres et recherche.

```text
php bin/console service:sync
php bin/console service:list
php bin/console service:install mon-service
php bin/console service:install mon-service --check-newer --migrate --enable
php bin/console service:migrate mon-service
php bin/console service:enable mon-service
php bin/console service:disable mon-service
php bin/console service:update mon-service
php bin/console service:update mon-service --disable
php bin/console service:reinstall mon-service
php bin/console service:reinstall mon-service --disable
php bin/console service:remove mon-service --force
```

`service:install <id>` accepte `--migrate` pour exécuter les migrations et
seeders, puis `--enable` pour activer le service. `--check-newer` synchronise
d’abord le catalogue distant. La commande exige toujours un identifiant de
service.

`service:update <id>` remplace le paquet par la version du catalogue local,
exécute les migrations en attente et les seeders, et conserve l’état activé ou
désactivé du service. Les services activés n’ont donc pas à être désactivés à la
main. `--force` autorise aussi la réinstallation de la même version, mais pas
un retour à une version antérieure; il ne contourne ni la vérification des
paquets ni les contrôles d’intégrité. `--disable` laisse le service désactivé
après l’opération; `--enable` et `--disable` sont mutuellement exclusifs.
`service:reinstall <id>` synchronise le catalogue, réinstalle sa version
actuelle, réexécute les seeders, applique les éventuelles migrations en attente
et conserve également l’état d’activation. Il accepte aussi `--disable`.

`service:remove <id> --force` désactive le service automatiquement avant sa
suppression. `--force` ne permet pas de retirer un service encore requis par
un autre service installé.

Les commandes install/update/reinstall acceptent `--version=1.2.3`, mais le
catalogue local ne conserve que la version publiée la plus récente : la version
demandée doit donc correspondre à cette version. `--check-newer` synchronise le
catalogue avant install/update; reinstall le synchronise toujours, tandis que
les autres commandes utilisent sinon le catalogue déjà synchronisé.

### Configuration du service dans le tableau de bord

Un service peut fournir son propre dialogue de configuration en ajoutant
`Views/partials/dashboard/service-configurations/<id>.view.php` à son package,
où `<id>` est son identifiant de service. Le tableau de bord découvre et rend
automatiquement ces vues pour les services activés. Le dialogue doit être un
élément `<dialog data-service-configuration="<id>">`; le tableau de bord affiche
alors son action générique de configuration. Le formulaire, sa route protégée
par CSRF et autorisation, la persistance et les scripts restent dans le package
du service.

### Installer un service depuis le tableau de bord ou la console

Tous les services indépendants signés du catalogue, y compris ceux dont le nom
correspond à un ancien service App, peuvent être installés depuis la page
« Découvrir des services » ou depuis la console. L’installation, les migrations,
les seeders et l’activation passent par les mêmes gestionnaires et appliquent
les mêmes contrôles de signature, dépendances et état.

Dans le tableau de bord, synchronisez le registre, puis utilisez le menu
« Actions » du service pour l’installer, exécuter ses migrations et seeders,
puis l’activer. En console, utilisez :

```text
php bin/console service:sync
php bin/console service:install articles --check-newer --migrate --enable
```

`--migrate` est à omettre si le paquet ne fournit ni migrations ni seeders;
l’activation exécute tout de même les seeders déclarés. Vérifiez le résultat
avec `php bin/console service:list`. L’activation exécute du code PHP
dans le processus principal : n’installez et n’activez que des paquets et
signataires auxquels vous faites confiance.

Sans `--enable`, l’installation laisse toujours le service désactivé. Les
dépendances actives empêchent la désactivation et la suppression du service
requis.
Au démarrage, les routes d’un paquet indépendant activé prennent priorité sur
les routes hôtes de même spécificité et son dossier `Views/` est recherché avant
les vues hôtes. Une ancienne route ou vue App ne masque donc pas le composant du
service distant; la navigation du framework s’appuie également sur les services
indépendants installés et activés.

## Isolation des anciens services App

Les services historiques déclarés directement sous `App` ne sont plus proposés
dans la liste locale du tableau de bord et leurs anciens providers ont été
retirés du démarrage. Une copie complète de `src/App` avant cette isolation est
conservée sous `storage/backup/legacy-app-services-2026-11-24/src/App`.

La section de liste locale reste dans la vue pour les services personnalisés
ajoutés par un développeur au catalogue local. Les identifiants historiques
restent réservés et ne peuvent plus être réactivés par l'ancien formulaire.
Les données SQLite existantes ne sont ni supprimées ni réinitialisées.

Lors d'une réinitialisation de la base depuis l'assistant d'installation, les
services indépendants sont désactivés pour éviter leur démarrage avant leurs
migrations. L'assistant permet de conserver leurs fichiers (choix par défaut)
ou de supprimer tous les paquets présents dans `services/`, y compris les
paquets ajoutés manuellement. Les migrations des services conservés doivent
être relancées avant leur réactivation.

Pour tester les paquets actuellement publiés, le runner suivant synchronise le
registre, télécharge et vérifie chaque archive signée, exécute ses migrations
et démarre ses providers un par un sur une SQLite temporaire. Il enregistre et
relit aussi les configurations Inventory, Articles, Devis et Social Auth dans
cette base; la configuration Global Search est vérifiée par son test dédié :

```powershell
php tests\services\independent\remote-install\run.php
```

Le test installe dans un répertoire temporaire, n'utilise pas la base SQLite de
l'application et nettoie ses fichiers après réussite.

## Migrations d’un service

Un service qui déclare `components.migrations: true` fournit des fichiers PHP
directement dans `Database/Migrations/`. Chaque fichier porte un nom stable
qui se termine par `.php` et retourne une instance de
`Core\Database\Schema\Migration`, par exemple une classe anonyme :

```php
<?php

return new class extends \Core\Database\Schema\Migration {
    public function up(\Core\Database\Schema\SchemaBuilderInterface $schema): void
    {
        $schema->create('mon_service_records', static function (\Core\Database\Schema\Blueprint $table): void {
            $table->id();
        });
    }

    public function down(\Core\Database\Schema\SchemaBuilderInterface $schema): void
    {
        $schema->dropIfExists('mon_service_records');
    }
};
```

Les classes de migration déclarées dans `src/` et leurs dépendances sont
chargées selon le namespace PSR-4 du service, même lorsque celui-ci est
désactivé pour permettre l’exécution des migrations.

## Seeders propres au service

Le composant `seeders` est optionnel et, s’il est absent d’un ancien manifeste,
est considéré comme désactivé. Lorsqu’il vaut `true`, le paquet doit fournir
`Database/Seeders/`. Chaque fichier PHP directement dans ce dossier retourne
le nom complet d’une classe qui étend `Core\Database\Seeder` et appartient au
namespace déclaré du service. Le framework les exécute par ordre alphabétique,
après les migrations, dans une transaction. Utilisez ce composant pour créer
les permissions et attributions aux rôles dont le service a besoin; gardez les
permissions générales du framework dans ses seeders centraux. Les seeders sont
rejoués à la préparation et à l’activation, et doivent être idempotents.
Supprimer un paquet ne supprime pas automatiquement les permissions ni les
attributions enregistrées en base.

Exécutez d’abord les migrations principales pour créer la table `migrations`,
puis lancez les migrations du service installé et désactivé :

```text
php bin/console service:migrate mon-service
php bin/console service:migrate:rollback mon-service --confirm
```

Le nom enregistré est préfixé par `service_<identifiant>_`, afin de séparer
les migrations des services des migrations principales. L’annulation exécute
uniquement les migrations du service indiqué; `--confirm` est obligatoire,
car les méthodes `down()` peuvent supprimer des données. Supprimer un paquet
ne désinstalle pas automatiquement ses tables ni ses données.

## Limites de confiance

Une signature valide prouve que le paquet a été signé par une clé approuvée;
elle ne rend pas son code sûr. Un service activé exécute du PHP dans le
processus principal, avec les permissions du serveur. N’installez que des
services et des signataires que vous avez examinés. L’isolation/sandbox et le
déploiement en production ne sont pas fournis par ce mécanisme.

## Vérifications

```text
php tests/services/registry/run.php
php tests/services/independent/run.php
php tests/services/run.php
php bin/console service:list
```
