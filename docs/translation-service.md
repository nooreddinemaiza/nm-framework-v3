# Service de traduction

La version distribuée est le paquet indépendant distant `translation`,
disponible dans le catalogue des services. Ses catalogues et ressources sont
livrés dans `Resources/` de son paquet, pas dans les dossiers `resources/` ou
`src/` du framework.

La version 1.2.0 préserve les appels existants (`trans()`, `__()` et `$t()`)
et ajoute les sources de traduction extensibles, la découverte des catalogues
des services installés sous la forme `namespace::fichier.clé`, un cache en
mémoire incluant les clés absentes, les formes plurielles, et le formatage de
dates, nombres et devises. Une source implémente
`NM\Services\Translation\Contracts\TranslationSourceInterface` et s’enregistre
dans `TranslationSourceRegistry` avec une priorité.

Quand le service est actif, un sélecteur de langue est disponible dans les
barres de navigation du site et du tableau de bord. Son dialogue « Langues et
configuration », ouvert depuis « Gestion des services », enregistre la langue
par défaut et la langue de repli dans la configuration partagée du framework.

Les langues fournies restent `fr-FR` et `ar-MA` (RTL). La locale par défaut est
configurée dans `Config/config.php` du paquet; `APP_LOCALE` peut la remplacer.
La préférence choisie par le visiteur est gardée en session et précède
`Accept-Language`.

Les traductions administrables en base, l’interface de gestion, les contenus
dynamiques, l’import/export et la relecture ne font pas partie de cette
version. Le service reste sans migration et sans dépendance de service
installable.
