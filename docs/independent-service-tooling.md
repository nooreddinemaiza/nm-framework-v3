# Outillage qualité, sécurité et publication des services indépendants

Ce document complète le [registre des services indépendants](./independent-services.md)
et le [guide de conception des paquets](./independent-service-package-guide.md).
Il décrit les commandes qui automatisent les contrôles avant, pendant et après
la publication. Toutes utilisent uniquement la bibliothèque standard Python.

Les commandes `audit`, `graph`, `status`, `diff` et `doctor` sont disponibles
via le CLI unifié `tools/pack.py` (qui fournit aussi `create`, `verify`,
`bump`, `release` et `gui`) ou directement via `tools/service_audit.py`.

| Commande | Rôle | Réseau |
|---|---|---|
| `audit` | Analyse de sécurité statique d’un service | non |
| `graph` | Dépendances manquantes, cycles, ordre de publication | non |
| `status` | État de chaque service local face au catalogue publié | lecture seule |
| `diff` | Différences avec la version publiée et niveau de version conseillé | lecture seule |
| `bump` | Version + README + CHANGELOG mis à jour ensemble | non |
| `doctor` | Diagnostic de l’environnement de publication | non |

## Flux recommandé

```powershell
python tools\pack.py doctor                                   # 1. environnement sain ?
python tools\pack.py status --root service-publisher-sources\services   # 2. quoi publier ?
python tools\pack.py diff --path service-publisher-sources\services\mon-service --apply --notes "Correction du filtre"
python tools\pack.py audit --path service-publisher-sources\services\mon-service --strict
python tools\pack.py release --source service-publisher-sources\services\mon-service
python tools\pack.py release --source service-publisher-sources\services\mon-service --publish
```

## Sécurité : `audit`

L’audit est **heuristique** : il réduit le risque, il ne prouve pas l’innocuité
d’un paquet. Rappelez-vous qu’un service activé exécute du PHP dans le processus
principal. Une revue humaine du code reste obligatoire.

Règles *erreur* (bloquent `verify`, `release` et la CI) :

- `php-eval` : `eval()` et `create_function()`;
- `secret-private-key`, `secret-github-token`, `secret-aws-key` : secrets réels
  détectés dans **tous** les fichiers texte du paquet (pas seulement `.php`);
- `file-key` : fichier `.pem`/`.key` non public (par exemple une clé de signature
  copiée par erreur dans le dossier du service);
- `file-binary` : `.phar`, `.exe`, `.dll`, `.so`, `.dylib`.

Règles *avertissement* (bloquantes avec `--strict`) : commandes système
(`exec`, `shell_exec`, `system`, `proc_open`…), `unserialize()`, SQL construit
par concaténation, URL `http://` non chiffrées, `include`/`require` dynamiques,
charges utiles base64 suspectes, scripts (`.sh`, `.bat`, `.ps1`), fichiers de
plus de 5 Mio, et routes de mutation (`post/put/patch/delete`) sans aucune trace
d’authentification, d’autorisation ou de CSRF.

```powershell
python tools\pack.py audit --path services\mon-service --strict --json
```

L’option `--json` produit une sortie exploitable par la CI. Un avertissement
légitime se justifie dans le README du service (section « Limites connues »).
Le détecteur d’assemblage SQL ne signale que les commandes SQL concaténées
après un mot-clé suivi d’un espace; les appels à des méthodes telles que
`$cache->delete()` ne sont pas des requêtes SQL.

## Archives reproductibles

`deterministic_zip()` produit un ZIP **identique octet pour octet** pour un même
contenu : entrées triées, dates fixées au 1980-01-01, droits et système
d’origine constants. Conséquences :

- le SHA-256 ne change plus à chaque empaquetage; il devient une empreinte de
  contenu que n’importe qui peut recalculer;
- republier un contenu inchangé n’invalide plus les caches ni les signatures;
- une différence de hash signale une vraie modification.

## Versions : `diff` et `bump`

`diff` télécharge le paquet publié, **vérifie son SHA-256 contre le catalogue**
(signal d’intégrité), compare fichier par fichier et propose un niveau SemVer :

| Niveau | Déclencheurs |
|---|---|
| `major` | namespace modifié, composant retiré, PHP/framework minimal relevé, route ou migration supprimée |
| `minor` | composant, dépendance, extension, route, migration, vue ou config ajoutée |
| `patch` | autres modifications internes |
| `none` | contenu identique : rien à publier |

Si le contenu a changé sans incrément de version, la commande échoue (code 1) :
une release existante ne peut pas être remplacée. `--apply` applique le niveau
conseillé.
Un manifeste de registre ancien qui ne contient pas `namespace` ne suffit pas à
conclure à un changement de namespace; le niveau majeur n’est appliqué que si
les deux versions déclarent des namespaces différents.

`bump` (et `diff --apply`) met à jour **en une opération** `service.json`, les
occurrences de l’ancienne version écrites entre accents graves dans le README,
et `CHANGELOG.md` (créé au besoin). Utilisez `--notes "texte"` pour la ligne du
journal.

## Publier seulement ce qui a changé : `status`

```powershell
python tools\pack.py status --root service-publisher-sources\services
python tools\pack.py status --root service-publisher-sources\services --deep
```

États : `nouveau`, `à publier` (version locale supérieure), `à jour`,
`retard local` (le catalogue est plus récent que vos sources) et
`MODIFIÉ SANS BUMP` (avec `--deep` : même version, contenu différent — cas qui
provoquerait un échec de publication). Seuls les services « à publier » ou
« nouveau » consomment du temps, du quota API et un nouvel artefact.

## Dépendances : `graph`

`graph --root <dossier-des-services>` lit tous les `service.json` et indique
l’ordre de publication (les dépendances d’abord), les dépendances absentes du
dossier et les **cycles** (code de sortie 1).

## Publication sûre

- **Contrôle préalable** : avec `--publish`, `release` interroge GitHub avant
  toute écriture et refuse si la release `<id>-v<version>` existe déjà. Cela
  évite l’état partiel (sources poussées, release refusée).
- **Hôtes autorisés** : les commandes réseau n’appellent que `github.com`,
  `api.github.com`, `codeload.github.com` et `*.github.io`; le jeton n’est
  jamais envoyé ailleurs que vers `api.github.com`.
- **Jeton** : uniquement par variable d’environnement; il n’apparaît ni dans
  les journaux ni dans les sous-processus PHP.

## Diagnostic : `doctor`

Vérifie Python, PHP CLI et son extension OpenSSL, la présence (sans l’afficher)
d’un jeton, l’exclusion Git du dossier de sortie qui contient les **clés
privées**, la complétude des paires de clés, les droits du fichier privé
(POSIX : `chmod 600`) et l’âge de la clé (rotation conseillée après 2 ans :
nouveau `key-id`, clé publique approuvée sur les serveurs **avant** de signer).

## Intégration continue (exemple GitHub Actions)

```yaml
name: services
on:
  pull_request:
    paths: ["service-publisher-sources/**", "tools/**"]
jobs:
  verify:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v4
      - uses: actions/setup-python@v5
        with: { python-version: "3.12" }
      - uses: shivammathur/setup-php@v2
        with: { php-version: "8.3", extensions: openssl }
      - run: python tools/pack.py graph --root service-publisher-sources/services
      - run: |
          for d in service-publisher-sources/services/*/; do
            python tools/pack.py verify --path "$d" --strict
            python tools/pack.py audit  --path "$d" --strict
          done
      - run: python -m unittest discover -s tests/tools
```

Ne placez jamais la clé privée de signature dans les secrets d’une CI de pull
request; réservez la publication à un poste ou à un environnement protégé.

## Checklist de release

1. `doctor` sans `✖`.
2. `status` : le service est « à publier » ou « nouveau ».
3. `diff --apply --notes "…"` : version, README et CHANGELOG synchronisés.
4. `audit --strict` sans résultat non justifié; `graph` sans cycle.
5. `release` (préparation locale), relecture du ZIP et de `framework-service-registry.php`.
6. `release --publish`, puis `php tests\services\independent\remote-install\run.php`.