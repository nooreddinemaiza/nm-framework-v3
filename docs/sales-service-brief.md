# Mission IA — Concevoir et développer le service installable « Ventes »

Document de conception historique. Le service courant est distribué sous forme
du paquet indépendant distant `sales-service`; les providers App référencés
ci-dessous ont été archivés et retirés du démarrage.

## 1. Mission

Ajouter au framework PHP maison existant un nouveau service installable
**Ventes**, sur le modèle des services installables existants, notamment
**Gestion des produits et des stocks**.

Ventes doit fournir un cycle de vente complet, du panier au suivi des commandes,
et pouvoir être utilisé simultanément par plusieurs services du framework
(boutique, restaurant, réservation, etc.). Il doit pouvoir s'intégrer à des
systèmes de produits, de stock, de paiement et de livraison différents au moyen
d'extensions configurables, sans imposer un fournisseur ni modifier le cœur du
framework pour chaque intégration.

**La mission porte sur le service Ventes uniquement.** Le framework existe déjà :
commence par étudier ses conventions et réutilise ses composants. Ne réécris,
ne remplace et ne duplique pas le routeur, le conteneur, la base de données, les
migrations, l'authentification, les templates, la file, la console ou les
autres composants existants.

## 2. Contraintes impératives

- Utiliser PHP et les composants internes déjà présents dans le dépôt.
- N'ajouter aucune dépendance Composer, aucun paquet tiers, SDK externe, CDN,
  bibliothèque JavaScript/CSS externe ni outil de build requis à l'exécution.
- Utiliser les primitives cryptographiques natives déjà disponibles ou permises
  par le projet. Ne jamais inventer un algorithme cryptographique.
- N'introduire aucun secret en dur. Ne contacter aucun service externe au
  démarrage sans activation et configuration explicites.
- Ne modifier aucun fichier du framework (`src/Core`) sans décrire précisément
  le manque, l'impact et l'alternative, puis obtenir une validation explicite.
- Ne pas supprimer ni remplacer les dépendances préexistantes de l'application
  hors périmètre de Ventes. Le contrôle automatique des dépendances doit
  contrôler le code et les assets du service Ventes et signaler séparément les
  dépendances préexistantes hors périmètre.
- Respecter les conventions déjà utilisées par le service installable Produits
  et Stocks, le catalogue de services, les migrations, les providers, les
  contrôleurs, les routes, les permissions et les vues du projet.
- Si un détail métier manque, choisir une option sûre et simple, la documenter
  dans les hypothèses du service et continuer. Ne pas interrompre le travail
  par une série de questions générales.
- Ne déclarer une fonctionnalité terminée qu'après vérification de son
  comportement par les tests appropriés. Distinguer clairement ce qui est
  implémenté, partiel ou différé.

## 3. Première étape obligatoire : auditer l'existant

Avant de concevoir ou modifier du code, inspecter le dépôt et documenter les
points de réutilisation utiles dans un rapport court, à intégrer à la
documentation de Ventes :

- déclaration, installation, activation, désactivation et désinstallation des
  services ; migrations associées ;
- déclaration des providers, routes, middlewares, permissions, événements,
  commandes, tâches et traductions ;
- couche Database : connexions, requêtes paramétrées, transactions, migrations
  et capacités de verrouillage ;
- file de tâches, workers, cache, journalisation, templates, composants de vue
  et mécanismes de sécurité ;
- conventions de tests et de documentation.

Prendre comme référence l'implémentation du service Produits et Stocks,
notamment :

- `src/App/Services/Installation/InstallableServiceCatalog.php` ;
- `src/App/Services/Installation/ServiceInstallationService.php` ;
- `src/App/Migrations/AddMigrationHere.php` ;
- `src/App/Services/Providers/CatalogServiceProvider.php` et
  `src/App/Services/Providers/InventoryServiceProvider.php` ;
- `docs/inventory-architecture.md` et `docs/inventory-usage.md`.

Ces chemins sont des points de départ, pas une liste exhaustive. Confirmer les
conventions par le code courant avant de s'y conformer. Ne pas supposer qu'une
capacité existe uniquement parce qu'elle est souhaitée dans ce brief.

## 4. Intégration comme service installable

Ventes doit suivre le mécanisme de services installables existant :

- être listé dans le catalogue des services installables avec son propre
  identifiant, nom, description et migrations ;
- être installé et désinstallé au moyen du service d'installation existant ;
- posséder des migrations dédiées, ordonnées, réversibles autant que possible
  et nommées selon les conventions du dépôt ;
- être désactivable sans supprimer ses données par défaut ; toute suppression
  de données doit être une action explicite ;
- enregistrer ses services applicatifs via un provider cohérent avec les
  providers existants ;
- ne pas rendre la disponibilité de Ventes dépendante de l'activation du
  service Produits et Stocks ;
- permettre l'activation indépendante de ses sous-services et connecteurs par
  service consommateur, au niveau des tables et contrats propres à Ventes ;
- documenter toute limite du mécanisme d'installation existant sans le modifier
  sans approbation.

## 5. Consommateurs, isolation et configuration

Un **consommateur** est un service du framework qui utilise Ventes, par
exemple la boutique ou le restaurant. Ce n'est pas nécessairement un processus
ou un serveur distinct.

Chaque consommateur configuré dans Ventes doit pouvoir définir :

- son profil métier et les sous-services Ventes activés ;
- sa devise, sa langue, ses règles de taxes et d'arrondis ;
- ses connecteurs, priorités, mappings et stratégie de repli ;
- les permissions/scopes accordés et, pour les interfaces HTTP publiques, les
  origines autorisées ;
- ses limites d'usage et paramètres de conservation.

Toutes les données de Ventes doivent être isolées par consommateur et, si une
identité d'organisation/tenant existe dans le framework, par cette identité
aussi. L'isolation est appliquée dans les dépôts et cas d'usage du service,
jamais laissée à la vigilance de chaque contrôleur. Un service consommateur ne
peut lire ou modifier les données d'un autre, sauf partage explicitement
autorisé, limité et audité.

Ne pas prétendre que le framework fournit déjà une isolation multi-tenant si ce
n'est pas confirmé dans le code. En l'absence de mécanisme correspondant,
implémenter le périmètre d'isolation dans Ventes sans modifier le framework.

## 6. Périmètre fonctionnel

Concevoir Ventes en sous-services cohérents, activables séparément lorsque
leurs dépendances le permettent :

| Sous-service | Responsabilité |
|---|---|
| Catalogue Gateway | Lire et normaliser les produits, variantes, menus ou prestations d'un connecteur |
| Disponibilité Gateway | Consulter, réserver temporairement, décrémenter ou libérer la disponibilité via un connecteur |
| Tarification | Calculer prix, taxes, frais, remises, pourboires et totaux de manière reproductible |
| Promotions | Valider coupons, règles, plafonds et cumul autorisé |
| Clients | Gérer les clients, invités, adresses, préférences et historique nécessaires à la vente |
| Panier | Créer et modifier des paniers persistants, avec lignes, options, prix figés et expiration |
| Checkout | Revalider prix et disponibilité, puis convertir un panier en commande sans doublon |
| Devis | Créer des versions, enregistrer l'acceptation et convertir en commande |
| Commandes | Enregistrer les lignes et snapshots, appliquer les transitions métier, tracer les changements et permettre les annulations autorisées |
| Exécution | Suivre préparation, cuisine, retrait, livraison ou expédition |
| Facturation | Émettre des factures et avoirs immuables avec numérotation atomique |
| Paiements | Enregistrer paiements partiels et remboursements via un connecteur, sans stocker de données de carte |
| Retours / SAV | Suivre les demandes de retour, remboursements/avoirs et éventuelles opérations de stock via les ports |
| Notifications | Produire les événements et demandes de notification sans dépendre d'un fournisseur |
| Reporting | Fournir des agrégats et exports autorisés, limités au consommateur |
| Registre Ventes | Déclarer les sous-services, versions, dépendances et états d'activation par consommateur |

Ne pas créer un monolithe applicatif séparé ni dupliquer le catalogue/stock
existant. Ventes conserve ses documents commerciaux et ses snapshots ; le
système externe reste la source de vérité de ses produits et disponibilités.

### 6.1 Profils métier

Prévoir des contrats de profil extensibles sans ajouter de règles spécifiques
au fournisseur dans le cœur :

- `generic` : vente sans règles verticales particulières ;
- `retail` : produits/variantes, préparation, expédition ou retrait ;
- `restaurant` : options et suppléments, allergènes, tables, ajouts en cours
  de service, partage d'addition, pourboire, tickets de cuisine, emporter et
  livraison ;
- `service` : créneaux, durées, ressources et réservations.

Un profil déclare au minimum les attributs de lignes, règles de validation,
modes d'exécution, transitions d'état permises et événements métier. Toute
transition invalide est refusée et journalisée.

### 6.2 Panier et checkout

Le panier doit prévoir :

- panier lié à un client ou anonyme, fusion contrôlée lors de l'identification,
  et plusieurs paniers par consommateur si nécessaire ;
- stockage durable, durée de vie configurable et mécanisme de nettoyage via
  les tâches disponibles ;
- lignes référencées par identifiants externes opaques, avec quantités,
  unités, modificateurs, options et notes validés par le profil ;
- prix unitaire, devise, source et horodatage figés lors du calcul ;
- recalculs transparents et revalidation de prix/disponibilité au checkout ;
- version optimiste et clé d'idempotence pour empêcher les doublons lors des
  retries ;
- réservation de disponibilité optionnelle et expiration explicite ;
- événements de création, modification, abandon et conversion ;
- retour d'erreur explicite si une version, un prix ou une disponibilité a
  changé.

Le sous-service Panier doit pouvoir être activé sans Paiement ou Facturation.
Checkout et toute chaîne associée vérifient explicitement l'activation de leurs
dépendances.

### 6.3 Règles transversales

- Utiliser des entiers en unités mineures ou une représentation décimale exacte
  pour l'argent ; jamais de `float` pour un montant.
- Fixer et tester les règles d'arrondi ; stocker devise, taux et snapshots
  fiscaux utilisés pour chaque document.
- Stocker les dates en UTC ; convertir seulement à l'affichage.
- Une facture émise est immuable ; une correction passe par un avoir ou un
  document correctif.
- Rendre la numérotation atomique par consommateur/série dans une transaction,
  sans trous ni doublons dans les garanties du moteur retenu.
- Journaliser les changements sensibles avec acteur, action, date et
  corrélation, sans données de paiement ou secrets.

## 7. Extensions d'intégration

Les connecteurs sont des extensions configurables du service. Le cœur ne dépend
pas d'un logiciel tiers précis. Prévoir des contrats internes pour les
capacités suivantes :

- catalogue/produits/menus ;
- disponibilité/stock ;
- paiement ;
- transport/livraison ;
- comptabilité, CRM, notifications et identité, selon le périmètre retenu ;
- profils métier et thèmes UI si nécessaire.

Chaque extension doit décrire, au moyen d'un manifeste déclaratif interne :

- son identifiant, nom, version et compatibilité avec le contrat du SDK Ventes ;
- ses types et capacités ;
- les permissions demandées, destinations réseau éventuelles et événements
  utilisés ;
- son schéma de configuration, validations et champs secrets ;
- son intégrité et sa signature au moyen des primitives natives autorisées.

L'administration doit pouvoir, par consommateur :

- ajouter, configurer, tester, activer, suspendre, mettre à jour et retirer un
  connecteur sans réinstaller Ventes ;
- renseigner et conserver les secrets de façon chiffrée, sans les réafficher ;
- définir un mapping, une priorité et une stratégie de repli explicite ;
- lancer un dry-run avant activation et consulter un journal d'intégration
  expurgé des secrets ;
- refuser une permission excédentaire sans approbation explicite.

Les connecteurs ne doivent pas être exécutés comme du code non fiable dans le
processus web principal. Si le framework n'offre pas d'isolation de processus,
décrire et implémenter l'adaptateur d'exécution isolé dans le périmètre Ventes ;
ne pas prétendre qu'une isolation existe sans vérification. Si l'environnement
ne permet pas cette isolation, garder l'activation de connecteurs tiers
bloquée et documenter la limite.

Toutes les opérations externes sont bornées (timeouts, taille des payloads,
retries configurés, politique de destinations autorisées). Un connecteur
défaillant ne doit ni bloquer indéfiniment une vente ni transformer une erreur
en succès apparent. Le fallback est appliqué uniquement selon la politique du
consommateur.

## 8. API et kit d'intégration des vues

Exposer les mêmes cas d'usage par les moyens déjà prévus par le framework :

1. **Façade PHP** : utilisation en processus par les autres services du
   framework, au moyen de contrats typés et du conteneur existant.
2. **API HTTP versionnée** : routes Ventes déclarées selon les conventions du
   projet, protégées par les mécanismes existants ; aucune route métier n'est
   publique par accident.
3. **Kit de vues** :
   - helpers PHP réutilisant le moteur de templates ;
   - Custom Elements et JavaScript natif, sans bibliothèque ni build
     obligatoire ;
   - fragments HTML rendus côté serveur et intégrables par une page hôte.

Prévoir au minimum mini-panier, bouton d'ajout, page panier, saisie de coupon,
sélection du mode de service, résumé de checkout, suivi de commande et lien de
facture. Les actions de base fonctionnent sans JavaScript au moyen de
formulaires HTTP classiques. Le JavaScript améliore progressivement
l'expérience et expose les événements DOM documentés :
`sales:cart-updated`, `sales:item-added`, `sales:checkout-completed`,
`sales:error`.

Le kit respecte l'échappement HTML, CSRF, les origines configurées, la CSP sans
code en ligne, l'accessibilité clavier et les annonces d'état. Il utilise
l'i18n et les templates existants. Aucun secret serveur n'est placé dans le
HTML ou le JavaScript du navigateur.

Documenter un guide « intégrer en 10 minutes » avec un exemple PHP, un exemple
restaurant et un exemple de consommation HTTP, ainsi qu'une galerie des
composants livrés.

## 9. Sécurité, fiabilité et évolutivité

### Sécurité

- Réutiliser l'authentification, l'autorisation, les permissions, CSRF, les
  en-têtes et les limiteurs du framework lorsqu'ils conviennent ; configurer
  explicitement les politiques spécifiques à Ventes.
- Si des clés API consommateur sont nécessaires, les créer dans Ventes avec
  scopes minimaux, stockage sous forme de hash, expiration, rotation et
  révocation. Ne pas exposer de clé privilégiée au navigateur.
- Scoper systématiquement toutes les lectures et écritures au consommateur
  courant (et à l'organisation si applicable) ; tester l'absence de fuite entre
  deux consommateurs.
- Valider strictement les entrées, utiliser les requêtes paramétrées, échapper
  les sorties et refuser les transitions invalides.
- Prévenir SSRF des connecteurs par allowlist de destinations, résolution
  contrôlée, timeouts et refus des adresses interdites.
- Ne jamais stocker de données de carte. Ne jamais appeler `unserialize` sur
  des données provenant d'un consommateur ou connecteur.
- Chiffrer les secrets de connecteur au repos à l'aide des composants/primitives
  existants. Ne jamais les exposer dans les journaux, URL, réponses ou erreurs.
- Signer les webhooks avec HMAC, horodatage et protection anti-rejeu.
- Ajouter un journal d'audit vérifiable par chaînage de hachages pour les
  opérations sensibles.
- Documenter les menaces principales, les limites résiduelles et les
  procédures de révocation/désactivation.

### Fiabilité et performance

- Persister les événements à transmettre dans une outbox de Ventes au sein de
  la transaction métier ; utiliser un inbox/deduplication pour les événements
  entrants.
- Assumer une livraison au moins une fois, imposer l'idempotence aux effets
  externes et conserver les échecs épuisés dans une dead-letter relisible.
- Utiliser les mécanismes de tâches/console du framework lorsqu'ils conviennent ;
  compléter dans le service si retries, claim atomique ou dead-letter manquent.
- Concevoir les dépôts avec index par consommateur, pagination, transactions
  courtes et verrouillage optimiste ; tester les verrous pessimistes sur le
  moteur réellement configuré.
- Utiliser le cache existant pour les lectures éligibles, jamais comme source
  de vérité de factures, commandes ou disponibilités.
- Rendre les quotas et métriques attribuables au consommateur. Documenter les
  hypothèses mono/multi-instance et ce qui doit être partagé pour évoluer.
- Prévoir état de santé du service, journal de connecteur, retries et métriques
  en réutilisant l'observabilité disponible.

## 10. Phases de travail

Livrer une phase à la fois avec un état vérifiable ; ne commencer aucune
nouvelle phase tant que la précédente n'a pas été présentée et validée.

| Phase | Travail | Livrable de fin de phase |
|---|---|---|
| Audit préalable | Étudier framework et service Produits/Stocks ; relever réutilisations, manques et risques, sans modifier `Core` | Rapport d'audit concis avec chemins et décisions |
| 0 — Conception | Architecture Ventes, modules, profils, modèle de données, contrats PHP/HTTP/événements/SDK/UI, stratégie d'isolation, hypothèses et limites | Documentation de conception validable ; aucune migration métier non validée |
| 1 — Squelette installable | Enregistrement dans le mécanisme de services, provider, configuration, migrations initiales, commandes/tâches nécessaires, tests de base, applications consommatrices et isolation | Service installable/désinstallable, tests d'installation/rollback et de séparation |
| 2 — Ventes cœur | Catalogue/disponibilité par ports, pricing, panier, checkout, commandes, devis, facturation, paiements et retours ; profils generic/retail | Parcours métier testés avec adaptateurs configurables et erreurs explicites |
| 3 — Vues | Helpers, formulaires, fragments, composants et assets natifs ; démonstration de plusieurs consommateurs | Parcours essentiels sans JavaScript et guide d'intégration |
| 4 — Extensions | Manifeste/SDK, configuration par consommateur, secrets, outbox/inbox, retries, isolation connecteur, profils restaurant/service | Extensions testables, désactivables et conformes aux permissions |
| 5 — Connecteurs et charge | Connecteurs de référence utiles (format fichier et/ou REST selon capacités internes), fallback explicite, tests de contrat, panne et charge | Résultats mesurés et limites documentées |
| 6 — Durcissement | Revue de sécurité, audit, observabilité, opérations, sauvegarde/restauration, documentation finale | Contrôles de sécurité/tests et guides de déploiement/exploitation |

Si une phase dépend d'une capacité non présente, résoudre le besoin dans Ventes
en priorité. Si cela nécessite une modification du framework, arrêter ce
changement précis, présenter justification, impact et solution alternative, et
attendre une autorisation explicite.

## 11. Livrables attendus

Créer et maintenir, au fil des phases, une documentation Ventes comprenant :

1. rapport d'audit du framework et des points de réutilisation ;
2. architecture du service, diagrammes de flux et décisions ;
3. modèle de données, index, migrations et règles d'isolation ;
4. contrats des sous-services, API HTTP, scopes et événements ;
5. spécification du manifeste, SDK et exécution des extensions ;
6. kit de vues et guide d'intégration ;
7. profils métier et connecteurs de référence effectivement livrés ;
8. procédure d'installation, activation, mise à niveau, désactivation et
   désinstallation par le mécanisme existant ;
9. documentation sécurité, menaces, exploitation, hypothèses et limites ;
10. tests automatisés internes et résultats de validation.

Ne pas présenter une spécification comme un code déjà livré. Ne pas créer de
fichiers de planification qui ne font pas partie de ces livrables.

## 12. Critères d'acceptation

- [ ] Le nouveau service apparaît et fonctionne avec le mécanisme existant de
  services installables.
- [ ] Installer, désactiver avec conservation des données, réactiver et
  désinstaller avec confirmation de suppression fonctionnent.
- [ ] Le service n'exige ni Composer ni aucune dépendance externe nouvelle ;
  un contrôle automatique ciblé échoue si le code ou les assets de Ventes
  introduisent un paquet externe, CDN ou SDK.
- [ ] Aucun composant `src/Core` n'est modifié sans demande et validation
  explicites.
- [ ] Au moins deux consommateurs configurés simultanément peuvent utiliser
  Ventes avec des profils différents, sans lecture ni mutation croisée.
- [ ] Chaque sous-service peut être activé seul lorsque son contrat le permet ;
  les dépendances désactivées sont refusées explicitement.
- [ ] Ventes ne dépend pas de Produits/Stocks pour s'installer et dialogue avec
  les systèmes produits/stock par ports/adaptateurs configurables.
- [ ] Le parcours panier → revalidation → commande est idempotent et signale
  les changements de prix/disponibilité.
- [ ] Les montants n'utilisent aucun flottant ; documents émis immuables et
  séquences de factures transactionnelles.
- [ ] Les actions de base du kit de vues fonctionnent sans JavaScript, sans
  CDN, avec HTML échappé et sous une CSP stricte.
- [ ] Les secrets ne sont stockés ni exposés en clair ; aucune donnée de carte
  n'est enregistrée.
- [ ] Une panne de connecteur suit un fallback explicite, ne bloque pas
  indéfiniment la vente et ne renvoie pas de succès mensonger.
- [ ] Les messages sortants sont récupérables après crash et les opérations
  rejouées ne sont pas dupliquées.
- [ ] Les tests couvrent permissions, isolation, idempotence, transitions
  d'état, échappement, extensions invalides et échec d'intégration.
- [ ] Toute fonctionnalité différée, limite de moteur ou garantie non mesurée
  est clairement rapportée.

## 13. Format des comptes rendus IA

À la fin de chaque phase, fournir un compte rendu bref et factuel :

- **Fait** : livrables/code modifiés et comportement vérifié ;
- **Tests** : commandes exécutées et résultat réel ;
- **Reste** : éléments non implémentés ou explicitement reportés ;
- **Risques/hypothèses** : limites de base de données, déploiement ou métier ;
- **Fichiers framework modifiés** : liste explicite ou « aucun ».

Ne pas déclarer la mission complète tant que les critères d'acceptation non
différés n'ont pas été vérifiés ou accompagnés d'une limite clairement acceptée.
