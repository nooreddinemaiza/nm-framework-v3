# Gestion des pages

Le paquet distant `page-management` est la version à installer depuis le
catalogue des services indépendants. Les sections ci-dessous décrivent
l'implémentation App historique, conservée dans la sauvegarde et non proposée
dans la liste locale d'installation.

## Utilisation

Les contrôleurs peuvent récupérer `App\Pages\PageManagementService` depuis le conteneur. Le service fournit la gestion des pages, leur publication et prévisualisation, les templates personnalisés et développeurs, la bibliothèque de sections, les menus et le rendu public.

Les routes intégrées sont :

- `/dashboard/pages` : éditeur et bibliothèque de pages.
- `/p/{slug}` : rendu public des pages publiées.
- `/` : rend la page d’accueil CMS publiée lorsqu’elle est définie, sinon conserve la page d’accueil existante de l’application.

L’éditeur **Outils CMS** permet de gérer les templates personnalisés, la bibliothèque de sections et plusieurs menus indépendants. Les templates développeur sont prévisualisables mais restent en lecture seule ; la prévisualisation privée requiert `pages.preview`.

### Exemples pour démarrer

L’éditeur propose trois templates intégrés « Étagère » (accueil, présentation et contact) ainsi que trois sections prêtes à ajouter : enseigne, rangée de cartes et panneau d’information. Ils sont fournis par `PageContentRegistry`, sans insertion automatique en base de données. Ajouter une section d’exemple active le layout « Étagère » ; les exemples peuvent ensuite être enregistrés dans la bibliothèque habituelle.

Le layout applique la palette menthe et orange, les ombres pleines, les enseignes et les rangées sur planche du guide `style-etagere.md`. Les textes indiquent les informations à remplacer : vérifiez et personnalisez tout contenu d’exemple avant de publier.

Le rendu public utilise `ViewFactory` et la vue composable `public.pages.managed`. Les applications peuvent enregistrer un layout correspondant à l’identifiant choisi par une page :

```php
$registry = app(App\Pages\PageContentRegistry::class);
$registry->registerLayout(
    'campaign',
    'Campagne',
    'Layout plein écran de l’application.',
    'public.layouts.campaign',
);
```

Le dernier argument est le layout du moteur de vues du framework. Si aucun layout n’est associé à l’identifiant, le CMS ne force pas de layout HTML supplémentaire.

## Extensions

Les providers d’application peuvent ajouter des layouts, des types de sections et des blocs à `PageContentRegistry`. Un bloc déclare une validation de sa configuration et une fonction de rendu ; les données persistées restent structurées et ne sont jamais exécutées comme du PHP.

```php
$registry->registerBlock(
    'catalog.featured',
    'Produits sélectionnés',
    'Catalogue',
    static function (array $configuration): array {
        $limit = (int) ($configuration['limit'] ?? 4);
        if ($limit < 1 || $limit > 12) {
            throw new InvalidArgumentException('Le nombre de produits doit être entre 1 et 12.');
        }

        return ['limit' => $limit];
    },
    static fn(array $configuration, array $context): string =>
        '<div class="catalog-featured" data-limit="' . $configuration['limit'] . '"></div>',
);
```

Les blocs natifs assainissent Rich Text et HTML personnalisé, valident les URLs et n’acceptent que des fournisseurs vidéo autorisés. Les templates développeurs peuvent être enregistrés avec `registerDeveloperTemplate()` ; les administrateurs peuvent créer leurs propres templates à partir d’une page. La création depuis un template copie sa structure : les pages existantes ne dépendent pas du template.

Les sections de bibliothèque sont ajoutées par référence partagée ou par copie indépendante. Les suppressions de pages, sections et éléments de menu refusent les références qui doivent d’abord être retirées. Les modifications de pages utilisent un numéro de révision pour détecter les sauvegardes concurrentes.

## Permissions

Les permissions `pages.*` sont déclarées par `PermissionSeeder` et attribuées au rôle administrateur par `RolePermissionSeeder`. Les opérations sensibles les vérifient côté serveur ; les aperçus privés ne sont disponibles qu’aux administrateurs possédant `pages.preview`.

## Vérifications

`php tests\pages\run.php` vérifie l’enregistrement du service, les permissions, les extensions et les protections des blocs natifs. Les accès de persistance passent par les modèles et `Core\Database`; le bootstrap de connexion de l’application reste celui de `Core\Bootstrap\DatabaseBootstrapper` et de l’environnement `.env`.
