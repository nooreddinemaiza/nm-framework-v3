# Service Paiement en ligne

## Installation et disponibilité

Le paquet indépendant `online-payments` dépend de `sales-service`. Synchronisez
le registre, installez et migrez les dépendances avant d'activer les services,
en commençant par Ventes. Une désactivation est bloquée en présence de paiements
ou remboursements à rapprocher.

Les identifiants `online_payments` et `sales` décrivent l'ancienne génération
App; ils ne sont plus proposés dans la liste locale.

Le socle est enregistré dans `/dashboard/online-payments` et la configuration
initiale vise le Maroc (`MA`, `MAD`). **Aucun fournisseur concret n'est livré
ou activé pour le moment.** Sans adaptateur réel enregistré, l'option de
paiement reste absente de la confirmation de commande; aucune confirmation
n'est simulée.

## Propriété des données

- `sales_payments` reste l'unique ledger financier des commandes, détenu par
  Ventes. Le service en ligne passe par `SalesOrderFinancialService` pour
  obtenir un solde et enregistrer paiements/remboursements vérifiés.
- `online_payment_providers` garde l'état et les secrets chiffrés des
  fournisseurs configurés.
- `online_payment_attempts` garde uniquement les références, montants,
  redirections hébergées, états et liens vers la commande et le ledger Ventes.
- `online_payment_events` déduplique les notifications par fournisseur et ID
  externe. Le corps brut et les données de carte ne sont jamais conservés.
- `online_payment_refunds` conserve les demandes et réservations de
  remboursement; chaque remboursement confirmé devient aussi une écriture
  compensatoire dans Ventes.
- `online_payment_status_history` conserve les transitions des tentatives.

Le nouveau service utilise les modèles et le Query Builder; les migrations
utilisent le Schema Builder. Il ne recopie ni commande, ni ligne de vente, ni
solde du ledger.

## Contrat fournisseur

Une extension enregistre un `PaymentProviderPort` dans
`PaymentProviderRegistry`. Elle doit fournir une session hébergée, vérifier la
signature des notifications et les normaliser, et prendre en charge les
remboursements idempotents. Le fournisseur reçoit une référence interne opaque
pour rattacher sa notification à une tentative, même si sa réponse de création
de session arrive en retard.

Les redirections vers le fournisseur doivent être HTTPS (HTTP est toléré
uniquement sur localhost en développement). Les URLs de retour ne prouvent
jamais un paiement. Seule une notification vérifiée peut demander à Ventes
d'enregistrer le montant, la devise et la référence externes. Le service
contrôle le solde avant la création et à nouveau dans Ventes au rapprochement.
Une différence de montant/devise mène à `manual_review`.

États d'une tentative : `creating`, `awaiting`, `unknown`,
`reconciliation_pending`, `confirmed`, `failed`, `cancelled`,
`manual_review`. Un timeout du fournisseur ne devient pas un échec supposé :
la tentative est conservée et peut être relancée avec la même clé
d'idempotence. Une notification vérifiée reste en attente si Ventes est
temporairement indisponible; `retryReconciliation()` permet de reprendre le
rapprochement. Les événements répétés avec un corps différent sont refusés.

Le endpoint webhook `/online-payment/webhook/{providerCode}` n'utilise pas le
CSRF navigateur; il exige en contrepartie la vérification cryptographique du
fournisseur. Une notification non authentifiée ne crée ni événement financier
ni écriture dans Ventes. Les redirections de checkout navigateur restent
protégées par CSRF et la session cliente qui a créé la commande.

## Secrets et configuration

Les secrets sont chiffrés avec AES-256-GCM et ne sont jamais renvoyés dans
l'interface ou les journaux. Avant de configurer un fournisseur, définir
`ONLINE_PAYMENTS_ENCRYPTION_KEY` dans le gestionnaire de secrets du serveur :
32 octets encodés en hexadécimal (64 caractères) ou Base64. Cette clé doit
rester stable et être sauvegardée hors base de données; la perdre rend les
secrets enregistrés irrécupérables. Ne pas la committer.

La configuration générale inclut le pays marchand, la devise et
l'autorisation de paiements partiels. La caisse et les moyens de paiement
physiques restent hors de ce service. Les paiements en ligne ne sont jamais
traités par Caisse.

## Vérification

```powershell
php tests\online-payments\run.php
php tests\sales\run.php
```

Les tests utilisent un fournisseur local de test et couvrent la dépendance
d'installation, le chiffrement, la signature, l'idempotence, les montants
divergents, les paiements partiels, les remboursements et la reprise du
rapprochement Ventes.
