# Extension Stats

## Démarrage rapide

`App\Database\StatsBootstrapper` est appelé sur la route admin Statistiques, après l'initialisation de la base. Pour ajouter une statistique, déclarez les widgets sur une ressource dans ce bootstrapper.

```php
Stats::define(User::class, static fn (StatsService $stats) => $stats
    ->dateColumn('created_at')
    ->exclude(['password'])
    ->filterable(['is_active'])
    ->cache(300)
    ->defaultPeriod('last_30_days'));

StatsRegistry::register(
    StatsResource::make('users', User::class)
        ->label('Utilisateur', 'Utilisateurs')
        ->widgets(
            StatsWidget::kpi('total', 'Utilisateurs')->count(),
            StatsWidget::timeSeries('signups', 'Inscriptions')->count()->granularity(Granularity::Day),
            StatsWidget::breakdown('by_status', 'Par statut')->count()->groupBy('is_active'),
        ),
);
```

Le bootstrapper est inerte lorsque `DB_ON` est faux. Les ressources et widgets passent par les mêmes modèles et le même query builder que le CRUD.
Les statistiques comprennent les ressources Catalog `catalog_products`,
`catalog_categories`, `catalog_brands`, `catalog_variants` et
`catalog_product_media` : volumes, créations dans le temps et répartitions
par statut, nature ou type selon la ressource.

## API fluide

- `Stats::define(Model::class, Closure)` définit `dateColumn`, `exclude`, `filterable`, `cache`, `defaultPeriod`, `withTrashed` et `timezone`.
- `StatsResource::make($slug, $model)->label($singular, $plural)->widgets(...)->configure(...)->enable(...)->disable(...)->permissions(...)`.
- Capacités: `view`, `api`, `export`, `refresh`, `compare`.
- `StatsWidget::kpi()`, `::timeSeries()` et `::breakdown()` acceptent `count()`, `countDistinct($column)`, `sum($column)`, `avg($column)`, `min($column)`, `max($column)`.
- Widgets : `where()`, `filter()`, `groupBy()`, `granularity(Granularity::...)`, `compareToPrevious()`, `labels()`, `top()`, `withOthers()`, `nullLabel()`, `custom(Closure)`.
- `Stats::flush()` invalide les résultats en cache; `Stats::flush($slug)` invalide une ressource.

Les fenêtres de date utilisent `from` inclus et `to` inclus jusqu'à la fin du jour. Les filtres dynamiques sont limités aux colonnes `filterable()` et aux opérateurs `eq`, `in`, `between`, `null`, `not_null` et `boolean`. Les valeurs sont liées par le query builder.

## HTTP

Préfixe admin : `/dashboard/settings/database/stats`

- `GET /meta` liste les ressources accessibles.
- `GET /data?resource=users&period=last_30_days&granularity=day` renvoie tous les widgets; les erreurs sont isolées par widget.
- `GET /widget?resource=users&widget=total` calcule un widget.
- `GET /export?resource=users&widget=total&format=csv|json|pdf` exporte un widget; sans `widget`, exporte la ressource (CSV/PDF multi-sections).
- `POST /refresh` invalide le cache, avec CSRF.

Les contrôles de période, granularité, comparaison et filtres sont conservés dans l'URL. Formats de période : `today`, `last_7_days`, `last_30_days`, `this_month`, `last_month`, `this_year`, ou les dates `from` et `to`. Les autorisations par défaut sont `{slug}.view`, `{slug}.api`, `{slug}.export` et `{slug}.refresh`, après `admin.panel`.

## Métriques personnalisées

```php
StatsWidget::kpi('conversion', 'Taux de conversion')
    ->custom(static fn (string $model, Period $period, array $filters): float => 0.0);
```

Le callback reçoit le modèle, la période et les filtres validés. Il est responsable d'utiliser le query builder pour ses calculs.

## Performance et sécurité

Les agrégations simples sont exécutées en SQL; les séries sont plafonnées à 1000 points et les groupes à 500. Déclarez une durée de cache adaptée et indexez la colonne date ainsi que les colonnes groupées/filtrées. Les colonnes exclues ne sont pas filtrables, groupables ou exportables. Les fichiers CSV incluent un BOM et neutralisent les formules de tableur. Le PDF inclut le logo local, la période, le fuseau et l’heure de génération, les filtres et les valeurs des widgets. Il est généré dans `storage/cache/stats-pdf`, chargé en mémoire puis supprimé avant l’envoi.

| CRUD | Stats |
|---|---|
| `Crud::define()` / `CrudService` | `Stats::define()` / `StatsService` |
| `AdminRegistry::register()` | `StatsRegistry::register()` |
| `AdminResource` | `StatsResource` |
| `AdminField` | `StatsWidget` |
