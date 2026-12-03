# Schéma logique Ventes

## Statut

Modèle logique et inventaire de l'implémentation partielle. Le tableau distingue
le schéma migré des tables prévues ; ce n'est pas du SQL exécutable. Les
migrations utilisent le Schema Builder interne et restent à valider sur un
moteur réel.

## Règles communes

- Préfixe de table : `sales_`.
- Chaque table métier a `application_id`; `tenant_id` est facultatif uniquement
  pour les consommateurs qui n'appartiennent pas à un tenant.
- Les dépôts prennent un contexte Sales et ajoutent toujours ces critères à
  leurs lectures et écritures.
- `id` est opaque ; les références catalogue/stock externes sont des chaînes,
  jamais des clés étrangères vers un système dont la propriété n'est pas Ventes.
- Temps UTC. Montants entiers en unités mineures et devise explicite ; quantité
  stockée dans un type décimal exact et manipulée en chaîne/décimal, sans float.

## Tables principales

| Table | Rôle et champs majeurs | Unicité/index |
|---|---|---|
| `sales_applications` | Consommateur, tenant optionnel, code, nom, profil, état, devise, locale, configuration JSON non secrète | **Migrée** ; code global unique ; index tenant/état |
| `sales_application_modules` | Module activé, version, statut et configuration propre au consommateur | **Migrée** ; unique `(application_id, module_key)` |
| `sales_api_keys` | Nom, hash de clé, scopes JSON, expiration, révocation, dernière utilisation | **Migrée** ; hash unique ; 90 jours par défaut ; aucun secret brut conservé |
| `sales_connectors` | Type, extension, priorité, état, permissions et champ ciphertext de configuration | **Structure migrée** ; gestion/secrets/exécution non livrés |
| `sales_customers` | Client ou invité, référence externe, coordonnées minimales, consentement/anonymisation | Prévue, non migrée |
| `sales_carts` | Client optionnel, état, devise, mode service, version, expiration, conversion | **Migrée** ; index application/état/expiration |
| `sales_cart_items` | Référence externe, quantité/unité, options JSON, libellé/prix figés, origine/horodatage du prix | **Migrée** ; index application/panier |
| `sales_idempotency` | Application, tenant, opération, clé, hash du payload, réponse enregistrée | **Migrée** ; unique application/opération/clé ; panier conserve les clés sans expiration |
| `sales_orders` | Source panier, profil, état, devise et totaux en unités mineures | **Migrée** ; création par checkout livré, sans checkout HTTP |
| `sales_order_items` | Référence externe, libellé/options figés, quantité, montant unité/ligne et snapshot taxe | **Migrée** ; écritures faites par checkout |
| `sales_order_transitions` | État précédent/nouveau, auteur, raison, date | **Migrée** ; création et transitions de base livrées |
| `sales_quotes` / `sales_quote_items` | Version, validité, statut, snapshots de lignes et montants | Prévue, non migrée |
| `sales_payments` | Ledger append-only de paiements/remboursements, commande, moyen, montant, devise, clé d'idempotence, auteur et lien au paiement d'origine | **Migrée** ; unique application/clé, index commande et lien de remboursement ; aucune donnée carte |
| `sales_fulfillments` | Type, état, créneau, référence externe et données de suivi | Prévue, non migrée |
| `sales_documents` | Facture/avoir, numérotation, état, snapshots et empreinte | **Table migrée**, émission de documents non livrée |
| `sales_invoice_sequences` | Application, tenant, série et prochain numéro | **Migrée** ; atomicité non testée |
| `sales_returns` | Commande, statut, motif, décision et résolution | Prévue, non migrée |
| `sales_outbox` | Event ID, application, agrégat, type, payload JSON, disponibilité, essais, état | **Migrée** ; worker/retry/dead-letter non livrés |
| `sales_inbox` | Application/connecteur, ID message externe, traitement et résultat | **Migrée** ; traitement non livré |
| `sales_audit_log` | Acteur, action, ressource, métadonnées, hash précédent/courant et date | **Migrée** ; écriture/vérification de chaîne non livrées |

Les configurations d'applications/modules rejettent les champs dont le nom
indique un secret, mot de passe ou jeton. La table connecteur ne possède qu'un
champ `config_ciphertext` : le chiffrement, la gestion des secrets et
l'activation des connecteurs ne sont pas encore implémentés. Ne pas y stocker
de secret avant la livraison de ce mécanisme.

## Contraintes de cohérence

1. La version d'un panier est comparée dans la transaction avant modification.
2. La même clé idempotence avec le même hash de requête restitue la réponse
   précédente ; une clé réutilisée avec un payload différent est refusée.
3. Le checkout valide le panier, les prix et la disponibilité, puis écrit
   commande, lignes snapshot, première transition et outbox dans une transaction.
4. Une facture et l'incrément de séquence sont créés dans la même transaction.
   Une ligne de séquence doit être verrouillée par le moteur cible.
5. Toutes les suppressions de documents émis sont refusées ; retour/avoir
   constitue une écriture compensatoire.
6. `sales_outbox` ne contient ni clé, ni secret, ni données carte ; les charges
   utiles sont JSON versionnées et minimales.
7. Tout paiement ou remboursement incrémente la version de commande par
   comparaison optimiste avant écriture du ledger, empêchant deux collectes
   concurrentes de dépasser le solde.
8. Les lignes de commande d'un ordre ayant un historique financier ne sont pas
   modifiables ; un remboursement est une nouvelle écriture, jamais une
   suppression du paiement d'origine.
9. Le service `online_payments` conserve les tentatives et reçus externes dans
   ses propres tables; seules les confirmations authentifiées et rapprochées
   créent une écriture dans `sales_payments`. Aucun état de paiement externe
   n'est dupliqué comme solde dans `sales_orders`.

## Index attendus

- Toutes les listes de documents commencent par `application_id`, puis état,
  date ou identifiant utilisé par le parcours.
- Paniers actifs : `(application_id, status, expires_at)`.
- Commandes client : `(application_id, customer_id, created_at)`.
- Commandes opérables : `(application_id, status, updated_at)`.
- Outbox à traiter : `(status, available_at, id)`.
- Connecteurs : `(application_id, type, status, priority)`.
- Idempotence, séquences, clés d'API et Inbox ont des contraintes uniques.

Le constructeur de schéma existant et ses capacités de clés étrangères doivent
être vérifiés lors de chaque migration. Les contraintes que le moteur ou
builder ne crée pas ne sont pas considérées comme des garanties ; le dépôt
valide alors explicitement les relations dans le périmètre.
