# Utiliser Ventes dans la boutique

## Parcours actuellement livré

Le checkout public raccorde la fiche produit au service Ventes : il relit les
produits depuis le catalogue local, vérifie les quantités disponibles, crée un
panier Sales puis convertit ce panier en commande `pending`. Le prix transmis
par le navigateur n'est jamais utilisé pour fixer le prix de la commande.
L'identifiant de commande et les coordonnées saisies sont conservés dans le
snapshot Sales; la page de confirmation n'est accessible que depuis la session
qui a passé la commande.

Le panier affiché dans le navigateur reste un brouillon `localStorage` jusqu'à
la confirmation. Le checkout utilise le client API partagé et affiche le
résultat sans recharger la page. Le serveur revalide les prix, le catalogue et
les stocks avant l'enregistrement. Les réductions Discount actives du produit,
de sa catégorie et de sa marque sont recalculées côté serveur lors de l'ajout
au panier puis à la validation du checkout; le prix remisé devient le prix
unitaire et le total enregistrés dans la commande.
Le panier et le récapitulatif du checkout demandent une prévisualisation
tarifaire au serveur et affichent le prix initial barré, les remises appliquées
et l'économie.
La confirmation et le suivi client reprennent le détail des prix et réductions
enregistré à la commande, même après la fin de la période promotionnelle.
La soumission utilise une clé d'idempotence stable pour éviter une commande en
double lors d'une reprise réseau.

## Préparer la boutique

1. Installer et activer **Produits et stocks** et **Ventes** dans la gestion
   des services.
2. Définir la devise unique de l'application dans `config/config.php` sous
   `APP.APP_CURRENCY`, ou dans l'environnement sous `APP_CURRENCY`. La valeur
   par défaut du dépôt est `MAD`. Les nouveaux produits doivent utiliser cette
   devise. Après une modification de devise, relancer la configuration Sales;
   elle synchronise la devise du consommateur boutique et refuse les produits
   actifs qui n'ont pas encore été harmonisés.
3. Créer/activer les produits et, pour les biens suivis en stock, enregistrer
   des quantités dans un entrepôt/emplacement actif et un lot disponible.
   Les services et les articles explicitement non suivis en stock ne passent
   pas par le contrôle de quantité.
4. En tant que SuperAdmin, ouvrir `/dashboard/sales` puis cliquer
   **Configurer la boutique**. L'action crée (ou réactive) l'application
   consommatrice Sales `storefront` et ses modules panier, catalogue,
   disponibilité, tarification, commandes et checkout. Elle refuse les
   produits actifs dont la devise ne correspond pas à `APP_CURRENCY`.
5. Tester une commande depuis `/products/{slug}`; elle apparaît ensuite dans
   `/dashboard/sales`, où le personnel autorisé peut confirmer ou faire avancer
   son état.

## Gérer les commandes

Le tableau de bord permet de créer une commande manuelle en choisissant les
produits du catalogue pour chacune de ses lignes, modifier les coordonnées
client, modifier les lignes des commandes manuelles, faire évoluer
les statuts selon les transitions autorisées et supprimer une commande ou une
sélection. Les commandes issues du checkout conservent leurs lignes et
snapshots financiers immuables depuis cet écran. La liste propose les filtres
par état, période, montant et nombre total de pièces. Les statistiques sont
calculées sur les mêmes filtres et présentées séparément pour chaque devise.
Le formulaire propose le prix catalogue par défaut, qui peut être ajusté pour
la commande ; il n'ajoute ni taxes ni frais automatiquement.

Lorsqu'une commande issue du checkout passe de « prête » à « terminée », les
articles physiques configurés pour le suivi de stock sont automatiquement
déduits de l'emplacement par défaut en priorité, puis des autres emplacements
actifs. Les quantités réservées ne sont pas consommées. Chaque sortie passe
par le journal Inventory et l'outbox habituels, avec la commande comme document
externe. La transition et toutes les sorties sont atomiques : si le stock est
insuffisant ou si une ligne ne peut pas être débitée, la commande reste « prête ».
Les commandes manuelles utilisent également les produits sélectionnés dans le
catalogue; les services et les articles non suivis ne produisent pas de sortie.
Une ligne manuelle historique créée sans référence produit doit être modifiée et
associée à un produit avant de pouvoir terminer la commande.

Chaque commande peut être exportée en PDF avec un QR de référence généré par
`Core\QrCode`. Si Mailing est activé dans la configuration, le personnel peut
envoyer au client un message et l'état de la commande, avec au choix une pièce
jointe PDF/JPEG/PNG/TXT (5 Mo maximum) ou le PDF de commande.

Chaque nouvelle commande reçoit une référence unique `CMD-...`. Le client peut
la consulter sur `/suivi-commande` avec l'adresse e-mail et le téléphone
associés à la commande. Le dashboard propose une recherche (référence, numéro,
client ou article) et applique filtres, pagination et mutations via le client
API sans navigation complète. Les références déjà créées avant l'installation
de cette migration ne peuvent pas être suivies.
La navigation publique affiche aussi « Suivi de commande » lorsque la boutique
est configurée et que Ventes est actif.

Les mutations sont protégées par CSRF et la permission
`sales.orders.manage`; la consultation/PDF nécessite `sales.orders.view` ou
`sales.orders.manage`. Les opérations restent limitées aux applications actives
sans tenant. La suppression est définitive et publie un événement
`OrderDeleted` dans l'outbox Sales.

Le code consommateur peut être remplacé par
`sales.storefront_code` dans la configuration de l'application. Ce code est
une configuration serveur; il n'est jamais accepté depuis le navigateur.

## Limites à connaître

- Aucun fournisseur de paiement n'est intégré. Le checkout crée une commande
  en attente et ne collecte ni ne stocke de données de carte.
- La tarification initialisée pour cette boutique n'ajoute pas de taxe; les
  prix catalogue sont repris comme montants des articles. Configurez vos règles
  fiscales avant de présenter un total taxes incluses/excluses.
- Le retrait est proposé; une demande de livraison stocke l'adresse, mais les
  frais et la faisabilité sont confirmés ensuite par l'équipe. Aucun coût de
  livraison n'est ajouté au total.
- Le stock est débité à la finalisation, pas au checkout : plusieurs commandes
  peuvent donc être acceptées pour les mêmes dernières unités. Le débit protège
  toutefois le stock au moment du passage à « terminée » et refuse toute
  finalisation qui le rendrait négatif.
- Les articles suivis par numéro de série ne peuvent pas encore être finalisés
  automatiquement; la transition est refusée plutôt que de laisser un journal
  de série incohérent.
- Les reçus transactionnels automatiques, la facturation et les paiements
  restent différés; l'envoi depuis le tableau de bord est manuel et dépend de
  la configuration Mailing.
- Les prix de catalogue avec plus de deux décimales non nulles sont refusés par
  l'adaptateur Sales, car la monnaie Sales est stockée en unités mineures.

## Vérifications

```powershell
php tests/sales/run.php
php bin/check-sales-dependencies.php
```

Les tests de domaine et la vérification des dépendances s'exécutent sans
connexion DB. Le parcours de bout en bout doit aussi être testé sur une base
installée avec un produit actif et du stock disponible.
