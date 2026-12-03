# Service Gestion des devis

Le paquet indépendant distant `quotes` est la version à installer. Les
instructions qui suivent décrivent l'ancienne intégration App; elle est
conservée comme historique et masquée dans la liste locale.

## Installation

Le service `quotes` est enregistré dans le catalogue des services installables.
Il possède sa migration dédiée `CreateQuotesTables`, ses permissions et sa
configuration dans les paramètres du framework. L'installation ne dépend
pas obligatoirement du service Ventes.

Les tables `quotes`, `quote_items` et `quote_histories` sont propriétaires du
service. Les lignes gardent le nom, la référence, la description, le prix,
les remises et les taxes au moment de leur ajout. Elles ne sont pas
recalculées lorsque le catalogue change.

## Sécurité

- Les montants sont recalculés côté serveur.
- Pour une ligne liée à un produit actif, le nom, la référence et le prix sont
  relus dans le catalogue; les valeurs envoyées par le navigateur ne sont pas
  utilisées.
- Les demandes publiques utilisent l'API JavaScript et le jeton CSRF.
- Les visiteurs anonymes peuvent être désactivés globalement ou par page.
- Les transitions de statut sont contrôlées côté serveur.
- Les détails sensibles restent soumis aux permissions `quotes.*`.
- Les exports CSV neutralisent les valeurs pouvant initier une formule.

## Gestion

La navigation et les vues administratives utilisent `/dashboard/quotes`.
L’interface paginée permet la recherche, le filtrage, le détail complet des
demandes, la modification des coordonnées et des lignes, le suivi des statuts,
l’historique et les exports PDF/CSV. Les modifications d’en-tête, de lignes,
de totaux et d’historique sont persistées dans une seule transaction. Les
instantanés des lignes existantes sont conservés; les nouveaux produits sont
relus dans le catalogue et les montants sont recalculés côté serveur. Les
permissions `quotes.update`, `quotes.manage_items`, `quotes.manage_status` et
`quotes.manage_internal_notes` protègent ces actions et les données internes.
Les options `pdf_enabled` et `csv_enabled` de la configuration du service
contrôlent également l'affichage des actions et l'accès direct aux routes
d'export.

L’action de contact du client apparaît uniquement quand la messagerie de
l’application est activée et configurée. Le serveur vérifie à nouveau sa
disponibilité, valide l’adresse destinataire et enregistre le résultat de
l’envoi dans l’historique. La configuration du service et le formulaire public
sont présentés dans des dialogues accessibles; le formulaire public conserve
une confirmation visible après l’envoi.

## Conversion

La conversion vers Ventes reste explicite et n'est pas réalisée
automatiquement lors de l'acceptation d'un devis. Elle doit utiliser
`SalesPlatform` et une opération transactionnelle/idempotente. Le champ
`converted_order_id` empêche une seconde conversion.
