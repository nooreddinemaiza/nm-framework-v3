# Documentation

Bienvenue dans la documentation du projet. Elle rassemble les guides
d’exploitation, les références développeur et les spécifications des domaines
fonctionnels.

## Démarrage

- [Guide de l’application](./application/README.md) — installation, utilisation,
  configuration, maintenance et dépannage.
- [Guide du développeur](./application/developpeur.md) — architecture,
  structure du dépôt, conventions et parcours de développement.
- [Installation sécurisée](./installation-securisee.md) — amorçage console,
  assistant web, maintenance et renouvellement des identifiants.
- [Sécurité et résilience des comptes](./account-security-resilience.md) —
  récupération, TOTP, vérification e-mail et secours administrateur.

## Services indépendants

- [Registre et distribution](./independent-services.md) — catalogue, signatures,
  paquets ZIP, installation, mise à jour, activation et révocation.
- [Implémentation des API de services](./services-api-implementation.md) —
  conventions techniques d’exposition des données et des actions.
- [Gestion des articles](./article-service.md)
- [Gestion de la caisse](./cash-service-architecture.md)
- [Catalogue](./catalog-architecture.md) — architecture et limites actuelles.
- [Utilisation du catalogue](./catalog-usage.md)
- [Inventory](./inventory-architecture.md) — architecture du service.
- [Schéma Inventory](./inventory-schema.md)
- [Utilisation d’Inventory](./inventory-usage.md)
- [Paiements en ligne](./online-payment-service.md)
- [Gestion des pages](./page-management.md)
- [Brief CMS/Page](./page-cms-tache.md) — spécification historique de conception.
- [Devis](./quotes-service.md)
- [Ventes — brief](./sales-service-brief.md)
- [Ventes — audit](./sales-audit.md)
- [Ventes — architecture](./sales-architecture.md)
- [Ventes — schéma](./sales-schema.md)
- [Ventes — contrats](./sales-contracts.md)
- [Ventes — utilisation](./sales-usage.md)
- [Authentification sociale](./social-authentication.md)
- [Tâche d’authentification sociale](./social-authentication-task.md)

## Fonctionnalités transverses

- [Recherche globale](./global-search.md)
- [Traduction](./translation-service.md)
- [Extension Statistiques](./stats.md)
- [SEO et fichiers](./seo-files.md)
- [Style étagère](./style-etagere.md)

## Lecture des documents

Les guides marqués « actuel », « livré » ou « livré à l’interface » décrivent
le comportement du dépôt. Les documents d’audit, de brief ou de spécification
peuvent conserver une partie historique et doivent être lus avec leur section
« statut » ou « limites ». Lorsqu’une documentation diverge du code, privilégier
les routes, modèles, migrations et tests présents dans le dépôt, puis mettre à
jour le guide concerné.
