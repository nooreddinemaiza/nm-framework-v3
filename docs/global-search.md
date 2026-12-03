# Recherche globale

Le service installable **Recherche globale** expose une recherche commune au
site public et au tableau de bord. Son activation crée uniquement sa table de
configuration; les données recherchées restent dans les tables des modèles
enregistrés.

## Contenus et accès

`App\Database\GlobalSearchBootstrapper` enregistre les types disponibles selon
les services et tables présents. Les produits, catégories et marques ne sont
enregistrés que si le service d’inventaire est activé et que les colonnes utiles
existent. Les utilisateurs et groupes sont des types réservés au tableau de
bord. Le super-administrateur configure séparément les types de chaque espace
dans **Paramètres → Services installables → Services indépendants → Global
Search → Configurer la recherche**. Le paquet doit être installé et actif pour
afficher sa configuration.
Une sélection vide désactive l’interface et ses assets uniquement dans cet
espace; l’autre espace peut continuer à fonctionner.

Dans le site public, seuls les éléments actifs sont indexés; les produits
archivés sont exclus. La recherche d’utilisateurs du tableau de bord retourne
uniquement les comptes actifs, sans exposer leurs adresses e-mail ni leurs
téléphones. Pour les administrateurs non super-admin, les utilisateurs doivent
partager au moins un groupe avec l’administrateur courant; seuls les groupes
publics, membres ou administrés sont visibles. Le super-admin conserve sa
visibilité système sur les comptes actifs et les groupes privés. Les types du
tableau de bord exigent le niveau et les permissions correspondants; les
contrôles sont appliqués côté serveur et ne reposent pas sur les cases à cocher
de l’interface.

Les recherches utilisent les modèles et `Core\Database\QueryBuilder`. Les
termes entrants sont validés par le validateur interne. Chaque type déclare un
lien local par espace dans `SearchRegistry::register()`; les `{placeholders}`
sont remplacés par des valeurs URL-encodées du modèle. Les boutons sont déclarés
avec `SearchRegistry::button('Message', 'message')` ou
`SearchRegistry::button('Rejoindre', 'join')`. Les identifiants d’action sont
des gestionnaires connus de `search.js` et non du JavaScript arbitraire évalué
depuis la configuration. Les actions « Message » et « Rejoindre » vérifient à
nouveau les permissions, l’état des services et les règles d’adhésion côté
serveur. Dans le tableau de bord, « Voir » ouvre une fiche modale pour les
utilisateurs et groupes; les autres types conservent leur lien vers la page
correspondante. Les résultats sont regroupés par type, avec un titre unique par
groupe, dans la fenêtre de recherche et sur la page paginée.

## Routes

- `GET /api/search` : options de recherche publiques et résultats.
- `GET /search/results` : page publique paginée.
- `GET /dashboard/search/api` : résultats filtrés selon l'administrateur.
- `GET /dashboard/search/results` : page paginée du tableau de bord.
- `POST /dashboard/settings/services/search` : configuration super-admin,
  protégée par CSRF et validation interne.
