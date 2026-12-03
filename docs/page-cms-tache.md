# Tâche : Implémentation du Page Management Service

## 1. Objectif

Développer un service générique de gestion des pages, installable et configurable comme les autres services du framework.

Ce service doit permettre de créer, modifier, publier, organiser et afficher des pages publiques, tout en offrant une gestion flexible de leur structure et de leur contenu.

Il doit être réutilisable dans différents types d'applications :

- Sites vitrines.
- Boutiques e-commerce.
- Plateformes de services.
- Sites institutionnels.
- Blogs et plateformes éditoriales.
- Applications disposant d'un espace public.

Le service ne doit contenir aucune logique métier propre à un type d'application particulier.

## 2. Principes architecturaux

L'implémentation doit respecter les principes suivants :

1. Le service doit respecter entièrement l'architecture existante du framework.
2. Il doit être installable, configurable et désinstallable selon les mécanismes déjà disponibles.
3. Il doit exploiter les services internes du framework plutôt que réimplémenter leurs fonctionnalités.
4. Aucune requête SQL directe ne doit être introduite dans les contrôleurs, les vues ou les composants.
5. La séparation entre logique métier, persistance, présentation et rendu doit être respectée.
6. Le service doit être extensible afin que les applications puissent enregistrer leurs propres templates et blocs.
7. Les données des pages doivent être indépendantes des templates qui ont servi à leur création.
8. Les vues publiques doivent pouvoir être intégrées dans les templates des différentes applications.
9. Les fonctionnalités doivent respecter les mécanismes de permissions, cache, événements, médias et configuration existants.
10. Éviter les abstractions supplémentaires lorsqu'un mécanisme équivalent existe déjà dans le framework.

## 3. Architecture fonctionnelle

Le service doit regrouper les fonctionnalités suivantes :

- Gestion des pages.
- Gestion des templates.
- Gestion des sections.
- Gestion des blocs de contenu.
- Gestion des menus et de la navigation.
- Gestion des paramètres d'affichage.
- Gestion des métadonnées SEO.
- Prévisualisation des pages.

Ces fonctionnalités constituent des modules internes du Page Management Service et ne doivent pas nécessairement devenir des services installables indépendants.

---

# 4. Gestion des pages

## 4.1. Informations d'une page

Chaque page doit disposer au minimum des propriétés suivantes :

| Propriété | Description |
|---|---|
| Titre | Nom de la page |
| Slug | Identifiant utilisé dans l'URL |
| Description | Description facultative |
| Image principale | Image de couverture facultative |
| Statut | Brouillon, publiée ou archivée |
| Visibilité | Publique ou protégée |
| Page parent | Permet une organisation hiérarchique |
| Layout | Structure de présentation utilisée |
| Date de publication | Date de publication effective |
| Auteur | Administrateur ayant créé la page |
| SEO Title | Titre destiné aux moteurs de recherche |
| SEO Description | Description SEO |
| SEO Image | Image de partage social |
| Indexation | Autorisation ou interdiction d'indexation |

Les propriétés complémentaires peuvent être ajoutées si elles correspondent aux mécanismes déjà disponibles dans le framework.

## 4.2. Opérations CRUD

L'administration doit permettre :

- Création d'une page.
- Consultation des pages.
- Modification d'une page.
- Suppression d'une page.
- Duplication d'une page.
- Prévisualisation.
- Publication et dépublication.
- Archivage.
- Recherche et filtrage.
- Organisation par statut et date.

La suppression d'une page doit être contrôlée lorsqu'elle est utilisée comme destination dans un menu ou référencée par d'autres éléments.

## 4.3. Publication

Les états suivants doivent être prévus :

- Draft : page non accessible publiquement.
- Published : page accessible selon ses règles de visibilité.
- Archived : page retirée de la publication et conservée dans l'administration.

Prévoir la possibilité de programmer une publication si le framework possède déjà un mécanisme de tâches planifiées.

La publication et l'affichage dans la navigation sont deux paramètres indépendants.

Une page publiée peut être accessible par son URL sans apparaître dans un menu.

## 4.4. Gestion de l'URL

Le système doit :

- Générer un slug initial à partir du titre.
- Permettre sa modification.
- Vérifier son unicité.
- Empêcher les conflits avec les routes réservées et les autres pages.
- Prendre en charge les pages parentes si cette fonctionnalité est activée.
- Gérer les modifications de slugs et prévoir des redirections depuis les anciennes URL lorsque cela est possible.

La résolution des URL doit respecter le système de routing existant du framework.

## 4.5. Page d'accueil

Prévoir la possibilité de désigner une page comme page d'accueil.

Une seule page peut être désignée comme page d'accueil active pour un même contexte de site.

La désignation doit être indépendante du slug et de l'affichage dans le navbar.

---

# 5. Gestion des templates

## 5.1. Deux origines de templates

Le service doit prendre en charge deux catégories de templates.

### A. Templates fournis par les développeurs

Les développeurs doivent pouvoir enregistrer des templates via les mécanismes d'extension, de providers ou de registration existants du framework.

Un template développeur doit pouvoir définir :

- Identifiant unique.
- Nom.
- Description.
- Catégorie.
- Structure initiale.
- Sections proposées.
- Blocs disponibles ou recommandés.
- Paramètres configurables.
- Aperçu facultatif.

Les templates doivent pouvoir être ajoutés ou retirés par une application sans modifier le cœur du service.

### B. Templates créés par les administrateurs

L'administrateur doit pouvoir enregistrer un template à partir d'une page existante.

Le template obtenu doit conserver une structure réutilisable comprenant les sections, les blocs et leurs configurations.

Il doit être possible de :

- Créer un template à partir d'une page.
- Modifier un template personnalisé.
- Dupliquer un template.
- Supprimer un template personnalisé.
- Prévisualiser un template.
- Créer une page à partir d'un template personnalisé.

Les templates fournis par les développeurs ne doivent pas être modifiables directement par les administrateurs, sauf mécanisme explicite de personnalisation.

## 5.2. Création d'une page depuis un template

Lorsqu'une page est créée depuis un template :

- Sa structure initiale doit être copiée dans la nouvelle page.
- Les sections et blocs doivent être indépendants, sauf références partagées explicitement prévues.
- Les modifications ultérieures du template ne doivent pas modifier automatiquement les pages déjà créées.
- L'administrateur doit pouvoir modifier librement la structure initiale.

Un template est un modèle de création, pas une dépendance permanente de la page créée.

## 5.3. Page vierge

Il doit également être possible de créer une page sans template.

Dans ce cas, l'administrateur construit sa structure en ajoutant les sections et les blocs disponibles.

---

# 6. Gestion des sections

## 6.1. Principe

Une section est un conteneur de contenu pouvant regrouper plusieurs blocs.

Exemples :

- Header.
- Footer.
- Announcement Bar.
- Hero Section.
- Promotional Banner.
- Sidebar.
- Content Section.
- Custom Section.

Les types de sections doivent être extensibles.

Le service ne doit pas imposer une liste fermée de sections.

## 6.2. Sections indépendantes

Chaque page doit pouvoir posséder ses propres sections.

Une section indépendante appartient à la structure d'une page et peut être modifiée sans affecter les autres pages.

## 6.3. Bibliothèque de sections

Le service doit disposer d'une bibliothèque de sections réutilisables.

L'administrateur doit pouvoir :

- Enregistrer une section existante dans la bibliothèque.
- Créer une section directement dans la bibliothèque.
- Modifier une section enregistrée.
- Consulter les pages qui utilisent une section.
- Supprimer une section de la bibliothèque.
- Réutiliser une section dans une autre page.

## 6.4. Deux modes de réutilisation

Lorsqu'une section de la bibliothèque est ajoutée à une page, l'administrateur doit pouvoir choisir entre deux modes.

### A. Référence partagée

La page utilise la section de la bibliothèque sans en créer une copie indépendante.

Comportement :

- Les pages référencent la même section.
- Une modification de la section est répercutée sur toutes ses utilisations.
- La structure et le contenu de la section restent centralisés.

### B. Copie indépendante

Le système crée une copie de la section dans la page cible.

Comportement :

- La nouvelle section est indépendante.
- Ses modifications n'affectent pas la section d'origine.
- La suppression de la section d'origine n'affecte pas la copie.

## 6.5. Gestion des références

La suppression d'une section ne doit jamais provoquer la suppression silencieuse des contenus qui l'utilisent.

Prévoir :

- L'identification des références existantes.
- Le contrôle des suppressions.
- La possibilité de retirer une section d'une page sans supprimer sa version bibliothèque.
- La gestion des références invalides.
- Une indication des sections partagées dans l'éditeur.

## 6.6. Header et Footer

Le Header et le Footer doivent être considérés comme des sections particulières, et non comme des éléments codés en dur dans le service.

Leur activation doit être configurable page par page.

Une application doit pouvoir enregistrer ses propres variantes de Header ou Footer.

Le service doit permettre de réutiliser un même Header ou Footer sur plusieurs pages en référence partagée ou en copie indépendante.

---

# 7. Gestion des blocs de contenu

## 7.1. Principe

Un bloc représente un élément de contenu pouvant être ajouté dans une section.

Les blocs doivent être configurables à partir de données structurées.

Ils ne doivent pas contenir de code PHP arbitraire à exécuter.

## 7.2. Blocs natifs

Prévoir initialement les types suivants :

| Bloc | Fonction |
|---|---|
| Rich Text | Texte enrichi |
| Heading | Titre ou sous-titre |
| Image | Image avec légende et options d'affichage |
| Gallery | Galerie d'images |
| Video | Vidéo intégrée |
| Button | Bouton ou lien d'action |
| Call to Action | Section d'appel à l'action |
| Columns | Organisation en colonnes |
| Separator | Séparateur |
| Spacer | Espacement |
| Banner | Bannière visuelle |
| HTML | Contenu HTML personnalisé contrôlé |

Les blocs supplémentaires comme FAQ, témoignages, statistiques ou formulaires pourront être ajoutés progressivement.

## 7.3. Enregistrement des blocs

Le framework doit permettre aux applications et aux développeurs d'enregistrer leurs propres types de blocs.

Chaque type de bloc doit déclarer :

- Identifiant unique.
- Nom.
- Description.
- Catégorie.
- Schéma de configuration.
- Validation des données.
- Interface de configuration.
- Mécanisme de rendu.
- Paramètres complémentaires si nécessaire.

Les applications métier doivent pouvoir fournir leurs propres blocs.

Exemples pour une boutique :

- Produits tendance.
- Catégories populaires.
- Marques partenaires.
- Produits en promotion.

Le Page Management Service ne doit pas connaître leur logique métier.

Il doit uniquement assurer leur enregistrement, leur configuration, leur stockage et leur rendu à travers les extensions déclarées.

## 7.4. Organisation des blocs

L'éditeur doit permettre :

- D'ajouter un bloc.
- De modifier sa configuration.
- De supprimer un bloc.
- De dupliquer un bloc.
- De déplacer un bloc.
- De changer son ordre.
- De désactiver temporairement un bloc.
- De prévisualiser son rendu.

L'ordre des blocs doit être conservé.

---

# 8. Éditeur structuré et prévisualisation

## 8.1. Éditeur structuré

L'administration doit proposer un éditeur structuré permettant de gérer les pages sans modifier directement leur code source.

Il doit offrir :

- Une vue hiérarchique des sections et des blocs.
- Des formulaires de configuration adaptés aux types d'éléments.
- L'ajout et la suppression des sections.
- L'ajout et la suppression des blocs.
- La modification de l'ordre.
- La duplication.
- L'activation et la désactivation des éléments.

L'interface doit être intuitive et cohérente avec le système de composants existant dans le framework.

## 8.2. Prévisualisation visuelle

L'éditeur doit proposer une prévisualisation du rendu réel de la page.

Prévoir au minimum :

- Vue Desktop.
- Vue Tablet.
- Vue Mobile.

La prévisualisation doit refléter les modifications en cours sans nécessiter la publication de la page.

Elle doit respecter le moteur de rendu public et les templates utilisés par l'application.

Les pages non publiées doivent pouvoir être prévisualisées de manière sécurisée par les administrateurs autorisés.

La prévisualisation ne doit pas exposer publiquement le contenu des brouillons.

## 8.3. Sauvegarde

La sauvegarde doit être explicite et fiable.

Les modifications non enregistrées doivent être identifiables.

Prévoir une protection contre la perte de données en cas de navigation accidentelle ou de fermeture de l'éditeur, en exploitant les mécanismes disponibles du framework.

---

# 9. Gestion des layouts

Un layout définit la structure générale de présentation d'une page.

Prévoir initialement :

- Default : conteneur de contenu standard.
- Full Width : contenu sur toute la largeur.
- Sidebar Left : barre latérale à gauche.
- Sidebar Right : barre latérale à droite.
- Blank : page sans structure commune imposée.

Les layouts doivent être enregistrés à travers un mécanisme extensible.

Une page doit pouvoir choisir son layout.

Les layouts peuvent définir les emplacements disponibles pour les sections, sans imposer leur contenu.

Une application peut ajouter ses propres layouts.

Le service ne doit pas imposer une présentation unique à toutes les applications.

---

# 10. Gestion de la navigation

## 10.1. Gestion des menus

Le service doit permettre de créer plusieurs menus.

Exemples :

- Navbar principal.
- Menu secondaire.
- Menu du footer.
- Menu mobile.

Chaque menu doit être indépendant.

## 10.2. Éléments de navigation

Un élément de navigation doit pouvoir représenter :

- Une page interne.
- Une URL externe.
- Un lien personnalisé.

Propriétés :

| Propriété | Description |
|---|---|
| Label | Texte affiché |
| Type | Page, URL externe ou lien personnalisé |
| Destination | Page ou URL |
| Parent | Élément parent facultatif |
| Ordre | Position dans le menu |
| Icône | Icône facultative |
| Target | Même onglet ou nouvel onglet |
| Statut | Actif ou inactif |

## 10.3. Paramètres de navigation d'une page

Chaque page doit disposer d'un paramètre permettant de demander son ajout au navbar principal.

Ce paramètre doit être distinct de la publication.

Lorsque l'ajout est activé :

- Le système doit créer ou proposer un élément de navigation.
- L'administrateur doit pouvoir définir le libellé.
- L'administrateur doit pouvoir définir sa position.
- L'élément doit pouvoir être désactivé sans dépublier la page.

La gestion manuelle des menus doit rester possible.

Une page ne doit pas être obligatoirement présente dans un menu.

## 10.4. Sous-menus

Les menus doivent prendre en charge les éléments hiérarchiques.

Prévoir une organisation ordonnée et une protection contre les relations circulaires.

---

# 11. Paramètres d'affichage des pages

Chaque page doit pouvoir configurer :

- Son layout.
- L'affichage du Header.
- L'affichage du Footer.
- L'affichage de l'Announcement Bar.
- Les sections propres à la page.
- La largeur du contenu lorsque le layout le permet.
- Les règles de visibilité.

Les paramètres doivent rester compatibles avec les layouts et les sections enregistrés.

Il ne faut pas introduire des paramètres spécifiques à une application métier.

---

# 12. SEO et métadonnées

Chaque page doit disposer de paramètres SEO indépendants.

Prévoir :

- SEO Title.
- SEO Description.
- SEO Image.
- Canonical URL facultative.
- Indexation autorisée ou interdite.
- Métadonnées Open Graph.

Les valeurs SEO doivent être injectées dans le rendu public par le mécanisme de gestion des métadonnées du framework, s'il existe.

Prévoir également la prise en charge du sitemap XML en utilisant les mécanismes existants.

---

# 13. Rendu public des pages

Le service doit exposer un mécanisme permettant aux applications d'afficher les pages publiées.

Le rendu doit :

1. Résoudre la page à partir de son URL.
2. Vérifier son statut et ses règles de visibilité.
3. Charger son layout.
4. Charger les sections associées.
5. Résoudre les références partagées.
6. Charger les blocs dans leur ordre.
7. Exécuter les mécanismes de rendu enregistrés.
8. Injecter les métadonnées SEO.
9. Produire le rendu final avec le moteur de templates du framework.

Le rendu ne doit pas être implémenté directement dans les contrôleurs.

Les vues publiques doivent pouvoir être intégrées dans les layouts des différentes applications.

Le service ne doit pas imposer un layout HTML complet à une application qui possède déjà son propre système de présentation.

---

# 14. Permissions

Le service doit déclarer ses permissions et les intégrer au Seeder des permissions existant.

Prévoir au minimum les permissions suivantes :

- `pages.view`
- `pages.create`
- `pages.update`
- `pages.delete`
- `pages.publish`
- `pages.archive`
- `pages.preview`
- `pages.manage_templates`
- `pages.manage_sections`
- `pages.manage_blocks`
- `pages.manage_navigation`
- `pages.manage_seo`
- `pages.manage_settings`

Les permissions doivent être adaptées au système de rôles existant.

Il faut vérifier les permissions côté serveur pour toutes les opérations sensibles.

L'accès public aux pages ne doit pas dépendre des permissions administratives.

---

# 15. Intégration avec les services existants

Avant toute implémentation, examiner les services disponibles dans le framework.

Le Page Management Service doit notamment exploiter les fonctionnalités existantes lorsqu'elles sont disponibles :

| Service | Utilisation |
|---|---|
| Media Service | Images, galeries et médias |
| Permission Service | Autorisations |
| Template Engine | Rendu des pages et des blocs |
| Cache Service | Mise en cache |
| Configuration Service | Paramètres du service |
| Event System | Événements de modification |
| Routing Service | Résolution des pages |
| Database/Repository Layer | Persistance |
| Localization Service | Préparation du multilingue |

Ne pas réimplémenter une fonctionnalité déjà fournie par le framework.

Si une fonctionnalité nécessaire n'existe pas, proposer une extension compatible avec l'architecture actuelle plutôt que d'introduire une solution isolée.

---

# 16. Cache et invalidation

Le service doit exploiter le système de cache existant.

Prévoir une invalidation appropriée lors des événements suivants :

- Création d'une page.
- Modification d'une page.
- Publication ou dépublication.
- Suppression.
- Modification d'une section partagée.
- Modification d'un bloc partagé.
- Modification d'un menu.
- Modification d'un template utilisé lors d'une nouvelle création.

Une modification d'une section partagée doit invalider les rendus de toutes les pages qui l'utilisent.

Les brouillons et les prévisualisations ne doivent pas être confondus avec les versions publiques mises en cache.

---

# 17. Événements

Si le système d'événements du framework le permet, prévoir les événements suivants :

- `page.created`
- `page.updated`
- `page.published`
- `page.unpublished`
- `page.archived`
- `page.deleted`
- `section.created`
- `section.updated`
- `section.deleted`
- `navigation.updated`

Les événements doivent transporter les informations nécessaires sans exposer inutilement les données internes.

Ils permettront aux autres services de réagir sans créer de dépendances directes avec le Page Management Service.

---

# 18. Sécurité et validation

Les règles suivantes sont obligatoires :

- Validation des données côté serveur.
- Protection CSRF via le mécanisme du framework.
- Échappement des contenus dynamiques.
- Sanitisation du HTML personnalisé.
- Interdiction de l'exécution de PHP arbitraire dans les blocs.
- Validation des URLs externes.
- Contrôle des permissions.
- Protection des prévisualisations privées.
- Protection contre les références circulaires.
- Contrôle des suppressions d'éléments référencés.
- Validation des données JSON selon les schémas des blocs.
- Protection contre les conflits de modifications lorsque plusieurs administrateurs modifient la même page.

Les contenus HTML personnalisés doivent être traités comme des contenus potentiellement dangereux.

---

# 19. Multilingue et évolutivité

Le service doit être conçu sans empêcher l'ajout ultérieur de fonctionnalités multilingues.

Ne pas développer obligatoirement le multilingue dans cette première implémentation si le framework ne dispose pas encore des mécanismes nécessaires.

L'architecture doit néanmoins éviter de rendre impossible :

- La traduction des titres.
- La traduction des slugs.
- La traduction des contenus.
- Les variantes linguistiques des sections.
- Les métadonnées SEO par langue.

Les identifiants internes des pages et des sections doivent rester stables indépendamment de leurs traductions.

---

# 20. Périmètre de réalisation

## Version initiale

Les fonctionnalités suivantes doivent être opérationnelles :

1. Installation et configuration du service.
2. CRUD des pages.
3. Publication, dépublication et archivage.
4. Gestion des slugs.
5. Désignation de la page d'accueil.
6. Templates développeurs et administrateurs.
7. Création de pages depuis un template ou une page vierge.
8. Gestion des sections indépendantes.
9. Bibliothèque de sections.
10. Réutilisation par référence partagée ou copie indépendante.
11. Enregistrement et gestion des blocs.
12. Blocs natifs initiaux.
13. Enregistrement de blocs personnalisés par les applications.
14. Éditeur structuré.
15. Prévisualisation Desktop, Tablet et Mobile.
16. Gestion des layouts.
17. Gestion des menus et sous-menus.
18. Ajout facultatif des pages dans le navbar.
19. Paramètres Header et Footer.
20. Paramètres SEO de base.
21. Rendu public.
22. Permissions.
23. Cache et invalidation.
24. Intégration avec les services internes du framework.

## Évolutions futures

Ne pas surcharger la première implémentation avec les fonctionnalités suivantes, mais conserver une architecture compatible :

- Historique complet des versions.
- Restauration des versions précédentes.
- Constructeur visuel avec glisser-déposer avancé.
- Publication programmée si le scheduler n'est pas encore disponible.
- Multilingue complet.
- Workflow de validation éditoriale.
- Gestion avancée des redirections.
- Bibliothèque de templates partageables ou importables.
- Statistiques de consultation des pages.

---

# 21. Tests et critères d'acceptation

L'implémentation sera considérée comme terminée lorsque les scénarios suivants seront validés.

### Pages

- Création, modification, consultation et suppression fonctionnelles.
- Gestion correcte des statuts.
- Résolution des pages par URL.
- Détection des conflits de slugs.
- Gestion de la page d'accueil.
- Prévisualisation sécurisée des brouillons.

### Templates

- Enregistrement d'un template développeur.
- Création d'un template administrateur.
- Création d'une page depuis chacun de ces templates.
- Indépendance des pages déjà créées lorsqu'un template est modifié.
- Duplication et suppression des templates personnalisés.

### Sections

- Création d'une section indépendante.
- Enregistrement dans la bibliothèque.
- Réutilisation par référence.
- Réutilisation par copie.
- Vérification de la propagation des modifications pour les références partagées.
- Vérification de l'indépendance des copies.
- Protection des références lors des suppressions.

### Blocs

- Ajout, modification, duplication, suppression et réorganisation.
- Validation des configurations.
- Rendu correct des blocs natifs.
- Enregistrement et rendu d'un bloc fourni par une application externe.
- Protection contre l'exécution de code arbitraire.

### Navigation

- Création de plusieurs menus.
- Ajout de pages.
- Ajout de liens personnalisés et externes.
- Gestion des sous-menus.
- Modification de l'ordre.
- Activation et désactivation des éléments.
- Indépendance entre publication et affichage dans la navigation.

### Rendu et intégration

- Affichage correct des pages publiques.
- Respect du layout.
- Affichage conditionnel du Header et du Footer.
- Rendu des sections et des blocs dans le bon ordre.
- Prévisualisation fidèle.
- Fonctionnement du cache et de son invalidation.
- Intégration avec les services existants.

### Sécurité

- Respect des permissions.
- Validation serveur.
- Protection CSRF.
- Protection des brouillons.
- Validation et assainissement des contenus personnalisés.

### Qualité générale

- Aucune régression dans le framework.
- Respect des conventions existantes.
- Absence de logique métier spécifique à une application.
- Tests des principales opérations et interactions.
- Documentation des points d'extension destinés aux développeurs.

---

# 22. Consignes d'implémentation

Avant de commencer :

1. Examiner l'architecture complète du framework.
2. Identifier les services et mécanismes déjà disponibles.
3. Examiner les conventions d'installation, de configuration et de désinstallation.
4. Examiner le système de permissions et son Seeder.
5. Examiner le système de vues et les composants disponibles.
6. Examiner le système de rendu public.
7. Examiner les mécanismes de persistance, migrations, cache et événements.
8. Identifier les possibilités d'extension par les applications.

Ne pas supposer l'existence d'une API ou d'une abstraction sans l'avoir vérifiée dans le code source.

L'implémentation doit réutiliser les mécanismes existants avant d'introduire de nouvelles abstractions.

Si une décision technique importante n'est pas compatible avec l'architecture existante, analyser les alternatives et retenir la solution la plus cohérente avec le framework.

Il faut également découper le développement en étapes cohérentes, avec validation et tests à chaque étape.

Ne pas considérer une fonctionnalité comme terminée simplement parce que son interface existe : toutes les opérations doivent être réellement fonctionnelles, validées et intégrées.

# 23. Exigences obligatoires de développement et d'intégration

Cette section définit les contraintes techniques et architecturales que l'implémentation doit impérativement respecter.

## 23.1. Persistance et accès aux données

- Aucune requête SQL directe ne doit être écrite dans le code du service.
- Toutes les opérations de lecture, création, modification et suppression doivent utiliser les modèles et le Query Builder interne du framework.
- Exploiter les relations entre modèles et les mécanismes de persistance déjà disponibles.
- Ne pas contourner les abstractions internes avec PDO, des requêtes SQL brutes ou une connexion directe à la base de données.
- Les migrations doivent respecter les conventions du framework.
- Les transactions doivent utiliser le mécanisme interne lorsqu'elles sont nécessaires.
- Les contrôleurs, services métier et vues ne doivent pas contenir de logique de persistance non conforme à l'architecture du framework.

**Exigence :** toute nouvelle opération de persistance doit être réalisée exclusivement à travers les modèles et le Query Builder interne.

## 23.2. Installation et configuration du service

Le Page Management Service doit être installable, configurable et désinstallable exactement selon les conventions utilisées par les autres services de même nature dans le framework.

Avant son développement, examiner les services existants pour identifier :

- Le mécanisme d'enregistrement du service.
- Le processus d'installation.
- Le processus de désinstallation.
- La gestion des migrations.
- La publication des configurations.
- La gestion des dépendances.
- Les mécanismes d'activation et de désactivation.
- Les interfaces ou commandes d'administration associées.

Le nouveau service doit respecter ces mécanismes sans introduire un système d'installation parallèle.

Sa configuration doit exploiter le système de configuration interne du framework.

Les paramètres propres au service doivent être centralisés et extensibles.

## 23.3. Permissions et rôles

Toutes les permissions nécessaires au Page Management Service doivent être déclarées dans les seeders prévus à cet effet.

Il faut obligatoirement intégrer les nouvelles permissions dans :

1. Le Seeder des permissions.
2. Le Seeder des associations entre rôles et permissions (`Role Permissions`).

Les permissions doivent respecter les conventions de nommage et d'organisation déjà utilisées dans le framework.

Prévoir notamment les autorisations relatives à :

- La consultation des pages.
- La création des pages.
- La modification des pages.
- La suppression des pages.
- La publication et la dépublication.
- L'archivage.
- La prévisualisation.
- La gestion des templates.
- La gestion des sections.
- La gestion des blocs.
- La gestion des menus et de la navigation.
- La gestion des paramètres et du SEO.

Les associations initiales entre rôles et permissions doivent respecter la logique des rôles existants.

Ne pas attribuer automatiquement toutes les permissions à tous les rôles.

Les opérations sensibles doivent vérifier les permissions côté serveur, indépendamment de la visibilité des boutons dans l'interface.

## 23.4. Architecture des vues administratives

Les pages d'administration du Page Management Service ne doivent introduire aucune nouvelle architecture de présentation.

Elles doivent obligatoirement réutiliser la même structure, le même layout, les mêmes conventions et les mêmes composants que les autres vues de gestion déjà présentes dans le framework.

Avant de développer les interfaces :

1. Examiner les vues de gestion existantes.
2. Identifier leur structure commune.
3. Identifier les layouts utilisés.
4. Examiner les composants disponibles.
5. Identifier les conventions de formulaires, tableaux, filtres, modales et actions.
6. Réutiliser ces éléments dans les nouvelles interfaces.

Il est interdit de créer une nouvelle structure administrative indépendante simplement pour faciliter l'implémentation du service.

L'éditeur structuré et la prévisualisation doivent également respecter les conventions visuelles et architecturales existantes, tout en proposant les interactions nécessaires à leurs fonctionnalités.

## 23.5. Architecture des vues publiques

Pour la première version, toutes les vues publiques du Page Management Service doivent obligatoirement suivre les conventions de présentation et les règles de conception décrites dans le fichier :

`style-etagere.md`

Ce fichier constitue la référence obligatoire pour la conception des vues publiques.

Avant de développer ces vues :

1. Lire intégralement le fichier `style-etagere.md`.
2. Identifier ses règles de structure, de présentation, de typographie, d'espacement, de composants et de responsive design.
3. Identifier les composants et mécanismes déjà disponibles pour appliquer ces règles.
4. Respecter ces conventions dans toutes les vues publiques produites par le service.

Ne pas créer un style public indépendant ou introduire arbitrairement un nouveau système de design.

Les vues publiques doivent rester compatibles avec les différentes applications utilisant le framework.

Les templates et blocs doivent produire un rendu conforme aux conventions de `style-etagere.md`, sans empêcher les applications d'étendre les fonctionnalités de présentation selon leurs besoins.

## 23.6. Vérification de conformité

Avant de considérer l'implémentation comme terminée, vérifier obligatoirement :

- L'absence de requêtes SQL directes dans le service.
- L'utilisation effective des modèles et du Query Builder interne.
- La conformité du mécanisme d'installation et de configuration.
- La présence des permissions dans les deux seeders.
- La cohérence des associations initiales entre rôles et permissions.
- La réutilisation de l'architecture des vues de gestion existantes.
- La conformité des vues publiques au fichier `style-etagere.md`.
- L'absence de duplication inutile des fonctionnalités déjà disponibles dans le framework.

Toute non-conformité doit être corrigée avant la validation finale de la tâche.

**Règle générale :** avant d'implémenter une fonctionnalité, rechercher systématiquement si le framework dispose déjà d'un modèle, d'un service, d'un composant, d'une abstraction ou d'une convention permettant de la réaliser. La réutilisation de l'existant est prioritaire sur l'introduction de nouveaux mécanismes.
