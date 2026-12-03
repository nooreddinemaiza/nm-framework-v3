# Service Caisse

Le paquet indépendant distant `cash-register` est la version à installer. Les
identifiants et le parcours d'installation App décrits ci-dessous sont
historiques; la liste locale ne les propose plus.

Le Service Caisse est un service installable dépendant du Service Vente. Son
installation est refusée tant que Vente n'est pas installé et actif. La
désactivation de Vente désactive également Caisse, après fermeture préalable
des sessions ouvertes. La désactivation conserve les données; la suppression
des tables reste une action distincte et explicite de désinstallation.

## Données et responsabilités

- `cash_registers` porte la configuration propre à chaque caisse et ses
  affectations d'utilisateurs.
- `cash_sessions` porte les ouvertures, comptages et clôtures, avec un
  instantané du nom, de la référence et de la devise de la caisse. Une clé
  nullable unique sur la caisse active interdit deux sessions ouvertes sur le
  même poste sans empêcher l'historique des sessions clôturées.
- `cash_movements` conserve de façon append-only les entrées et sorties
  manuelles et les impacts espèces des ventes/remboursements, leurs motifs,
  auteurs, références vers Ventes et clés d'idempotence.
- `cash_receipts` contient les reçus de paiement/remboursement immuables et
  les snapshots strictement nécessaires à leur impression. Il ne contient pas
  les lignes ni les coordonnées de la commande.
- `sales_payments`, propriété exclusive de Ventes, est le ledger financier
  des encaissements et remboursements. Caisse ne modifie pas `sales_orders` et
  interroge le contrat financier Ventes pour calculer le solde restant.
- La configuration générale du service réutilise la table `settings`.
- Aucune donnée de vente, ligne de vente, commande ou utilisateur n'est
  recopiée dans des tables Caisse. Les relations à une caisse ou un mouvement
  utilisent les identifiants du framework.

Les services applicatifs utilisent les modèles et le query builder; les
migrations utilisent le Schema Builder du framework.

## Paiements et reçus

Depuis `/dashboard/cash`, un caissier affecté à une caisse et doté de la
permission correspondante peut retrouver une commande par sa référence,
encaisser des espèces et imprimer un reçu de traçabilité. Les paiements
partiels sont appliqués par Ventes selon le paramètre général. Le montant
encaissé, le change, l'écriture du mouvement, l'événement outbox Ventes et le
reçu sont créés dans une transaction locale commune et protégés par une clé
d'idempotence. Le solde ne peut être dépassé, même si le navigateur soumet un
montant modifié.

Un remboursement est une nouvelle écriture compensatoire dans Ventes, liée au
paiement d'origine, bornée au montant encore remboursable et accompagnée d'un
motif. Il génère également un mouvement sortant et un justificatif distinct.
Les commandes avec historique financier ne peuvent pas être supprimées ni
modifier leurs lignes. Une commande ne peut être terminée avant paiement
complet ou annulée avant remboursement de son solde encaissé.

Le seul moyen exécutable par Caisse est l'espèce. Carte, chèque et virement ne
sont pas déclarés payés sur la base d'une saisie libre. Le service
`online_payments` est séparé et dépend de Ventes; son noyau extensible n'inclut
pas encore d'adaptateur fournisseur actif. Caisse ne traite donc aucun paiement
en ligne. Les paiements combinés et l'impression automatique restent
explicitement non activés. Les reçus fournis sont des justificatifs de caisse,
pas des factures fiscales.

La page permet aussi de configurer les paramètres généraux, créer et modifier
les caisses, affecter des caissiers, changer leur statut, ouvrir une session,
enregistrer une entrée/sortie avec motif et clé d'idempotence, puis fermer la
session avec comptage et justification des écarts. Une caisse n'est jamais
supprimée depuis son interface de gestion. Les montants sont stockés en
unités monétaires mineures entières.

Les permissions `cash.*` sont créées à l'installation et peuvent être
attribuées dans la gestion des rôles et permissions. Les comptes affectés à
une caisse doivent également disposer des permissions opérationnelles
correspondantes.
