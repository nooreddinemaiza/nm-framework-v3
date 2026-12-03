# Contrats du service Ventes

## Façade PHP

### État livré

`SalesPlatform` expose le registre des applications, la gestion des clés API,
`create`, `get`, `addItem` pour le panier, les commandes, et le contrat de
lecture/paiement/remboursement financier. La création d'une
application exige un utilisateur actif SuperAdmin du framework ; le registre
peut ensuite émettre un contexte administratif lié à cette application.
Les scopes de contexte consommateur appliqués sont
`applications:modules:manage`, `applications:keys:manage`, `carts:read` et
`carts:write`, `checkout:write`, `orders:read` et `orders:manage`. Les ports de
catalogue et disponibilité refusent explicitement les appels tant qu'un
adaptateur n'est pas fourni.
Une clé API est renvoyée seulement à l'émission, stockée sous forme de hash,
expire après 90 jours par défaut et ne peut pas accorder à son tour des scopes
que son émetteur ne possède pas.

La boutique publique installe une application consommatrice par un formulaire
SuperAdmin dans `/dashboard/sales`. Son contexte public est construit à partir
du code fixe configuré côté serveur; aucun identifiant d'application ni scope
ne provient du navigateur. Les bindings locaux de `CatalogPort` et
`AvailabilityPort` relisent le produit/prix et le stock au checkout.

Exemple de configuration PHP après installation du paquet `sales-service` :

```php
$platform = $container->get(\NM\Services\SalesService\Sales\SalesPlatform::class);
$applicationId = $platform->applications()->register(
    $superAdmin,
    code: 'shop',
    name: 'Boutique',
    profile: 'retail',
    currency: 'MAD',
    tenantId: $tenantId,
);
$adminContext = $platform->applications()->administrativeContext($superAdmin, $applicationId);
$platform->applications()->enableModule($adminContext, 'cart');
$platform->applications()->enableModule($adminContext, 'catalog');
$platform->applications()->enableModule($adminContext, 'availability');
$platform->applications()->enableModule($adminContext, 'pricing', [
    'tax_mode' => 'exclusive',
    'tax_basis_points' => 2000,
]);
$platform->applications()->enableModule($adminContext, 'orders');
$platform->applications()->enableModule($adminContext, 'checkout');
$key = $platform->apiKeys()->issue($adminContext, 'Boutique', [
    'carts:read',
    'carts:write',
    'checkout:write',
    'orders:read',
]);
```

Checkout et commandes sont disponibles comme façade PHP : checkout revalide
prix/disponibilité et enregistre la commande idempotemment ; les transitions
ont un graphe limité et une version optimiste. Pricing accepte un mode fiscal
`none` ou `exclusive` avec taux fixe explicite par application. L'adaptateur
local est fourni pour le catalogue et les stocks du framework; tout connecteur
externe doit encore être implémenté/configuré. Le checkout public produit une
commande en attente sans paiement, ajoute une demande facultative de livraison
sans frais estimés et protège la confirmation par la session du client. L'API
HTTP inter-service générique et les autres ports métier ne sont pas encore
implémentés. Les routes du tableau ci-dessous restent une cible, pas des routes
disponibles.

Les autres services obtiennent `SalesPlatform` depuis le conteneur. Chaque
appel reçoit un `SalesContext` construit depuis l'identité authentifiée du
service appelant ; le client HTTP ne peut pas choisir librement le
`application_id` d'une requête.

Le service Caisse utilise `financials()` avec le code de boutique configuré
côté serveur, jamais un code d'application fourni par le navigateur. Ventes
conserve le ledger `sales_payments`, calcule le solde, refuse les
surpaiements, applique l'idempotence et publie `PaymentRecorded` /
`PaymentRefunded` via l'outbox. Les remboursements sont des lignes
compensatoires liées au paiement d'origine. Le compteur de version de commande
est incrémenté pour sérialiser les mutations financières avec les transitions
et mises à jour de commande.

Le Service Caisse reste limité aux espèces. Le service installable
`online_payments` fournit maintenant un noyau d'adaptateurs hébergés et
`recordVerifiedOnlinePayment()` / `recordVerifiedOnlineRefund()` dans le
contrat financier Ventes. Ce contrat n'accepte que des résultats transmis par
le rapprochement d'une notification vérifiée via `PaymentProviderPort`.
Aucun fournisseur réel n'est livré ou activé actuellement : les paiements
carte/en ligne ne peuvent donc pas être marqués payés par un champ de
formulaire, l'URL de retour du navigateur ou une référence non vérifiée.

Contrats visés :

- `SalesPlatform`: accès typé aux sous-services activés ;
- `CartServiceInterface`: créer, lire, ajouter, modifier, retirer, vider,
  expirer et fusionner sous contrôle un panier ;
- `CheckoutServiceInterface`: valider, re-pricer et convertir idempotemment ;
- `PricingServiceInterface`: calcul exact et snapshot des taxes/remises/frais ;
- `OrderServiceInterface`: lecture scoppée, transition permise, annulation ;
- `CatalogPort`, `StockPort`, `PaymentPort`, `ShippingPort`,
  `NotificationPort` : interfaces internes pour adaptateurs ;
- `BusinessProfileInterface`: schémas/validations, transitions et modes de
  service d'un profil.

Les erreurs de domaine sont typées : service désactivé, ressource inaccessible,
version périmée, clé idempotence réutilisée avec un autre payload, changement
de prix/disponibilité, transition invalide et connecteur indisponible. Elles ne
sont pas converties silencieusement en réussite.

## API HTTP

Les routes finales suivent les conventions du Router existant et ne sont
enregistrées que pour le service installé/activé. Elles exigent une identité et
des permissions. Le consommateur authentifié, pas un champ du payload, détermine
le contexte Sales.

| Méthode | Route logique | Usage |
|---|---|---|
| `POST` | `/api/v1/carts` | Créer un panier |
| `GET` | `/api/v1/carts/{id}` | Lire un panier autorisé |
| `POST` | `/api/v1/carts/{id}/items` | Ajouter une ligne, avec clé idempotence |
| `PATCH` | `/api/v1/carts/{id}/items/{itemId}` | Modifier ligne/version |
| `DELETE` | `/api/v1/carts/{id}/items/{itemId}` | Retirer ligne |
| `DELETE` | `/api/v1/carts/{id}` | Vider panier |
| `POST` | `/api/v1/carts/{id}/checkout` | Revalider et créer une commande |
| `GET` | `/api/v1/orders/{id}` | Lire commande et état autorisés |
| `POST` | `/api/v1/orders/{id}/transitions` | Appliquer une transition permise |

Les corps JSON sont allowlistés et validés. Mutations rejouables exigent une
clé idempotence et une version si nécessaire. Les conflits de prix,
disponibilité ou version sont explicites (`409`) et ne modifient pas
silencieusement le total convenu. Les clés API de service ne sont jamais
distribuées au JavaScript navigateur.

## Événements

Événements métier initiaux :

- `CartCreated`, `CartItemAdded`, `CartItemUpdated`, `CartItemRemoved`,
  `CartAbandoned`, `CartConverted` ;
- `OrderPlaced`, `OrderTransitioned`, `PaymentRecorded`, `PaymentRefunded`,
  `InvoiceIssued`, `ReturnResolved`, `FulfillmentUpdated`.

Chaque message durable possède un identifiant opaque, une version de schéma,
application, agrégat, corrélation, horodatage UTC et payload minimum. Le
dispatcher synchronique peut notifier les listeners locaux ; intégrations
externes et jobs différés utilisent l'outbox. Livraison au moins une fois,
déduplication obligatoire.

## Contrat d'extension

Manifeste déclaratif par extension : identifiant, nom, version, compatibilité
SDK, types, capacités, permissions, domaines réseau autorisés, événements,
schéma de configuration et secrets, intégrité/signature. Les signatures
utilisent les primitives natives autorisées. Une permission non approuvée
bloque l'activation.

Cycle d'état visé :
`installed → configured → tested → enabled → suspended → uninstalled`.

L'extension s'attache à un ou plusieurs ports, par application, avec priorité,
mapping et fallback choisi. Test de connexion et dry-run sont explicites. Les
retries sont bornés, corrélés et idempotents. Les erreurs sont redacted dans le
journal. Un connecteur désactivé ne réalise aucune connexion sortante.

## Kit de vues

- **Helper PHP** via le moteur de templates : mini-panier, bouton ajout,
  récapitulatif ;
- **HTML natif** : Custom Elements avec JavaScript ES natif et assets locaux ;
- **Fragment HTTP** : HTML prêt à insérer, avec cache privé/adapté et aucune
  donnée d'authentification exposée.

Chaque formulaire de base marche sans JavaScript. Le script ne fait que
l'amélioration progressive et émet `sales:cart-updated`, `sales:item-added`,
`sales:checkout-completed`, `sales:error`. Sorties échappées, jetons courts,
CSRF pour les flux cookie, CORS allowlist, CSP sans script inline et textes
localisés via l'i18n du framework.

## Tests de contrat attendus

- refus des lectures/mutations inter-applications ;
- refus des scopes manquants et des routes non authentifiées ;
- même clé/payload idempotence : un seul effet ; payload différent : conflit ;
- refus des versions de panier et transitions d'état invalides ;
- revalidation du checkout si le prix ou la disponibilité change ;
- facture/séquence atomique et documents immuables ;
- répétition/reprise outbox après crash sans doublon logique ;
- HTML échappé et parcours essentiel sans JS ;
- manifeste, signature, permissions et hôtes non autorisés refusés ;
- panne d'intégration explicite, sans faux succès.
