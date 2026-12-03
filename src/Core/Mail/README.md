# Core\Mail — Extension SMTP (Gmail, Outlook, autres)

Extension du système de mail existant permettant d'envoyer réellement les emails via un
compte SMTP externe (Gmail, Outlook / Microsoft 365, ou tout autre fournisseur), **sans
aucune dépendance externe** (pas de PHPMailer, pas de Symfony Mailer) — uniquement les
extensions PHP standard (`streams`, `openssl`, `filter`).

## Ce qui a été ajouté

```
src/
├── Mailer.php              (refactoré — corrige la fuite Bcc, utilise MimeMessageBuilder)
├── SmtpMailer.php           NOUVEAU — MailerInterface qui parle SMTP directement
├── RetryingMailer.php       NOUVEAU — décorateur retry/backoff pour tout MailerInterface
└── Transport/
    ├── Encryption.php               enum None|Tls|Ssl
    ├── AuthMethod.php               enum None|Plain|Login|XOAuth2
    ├── SmtpConfig.php               config immuable + presets gmail()/outlook()/custom()
    ├── OAuthTokenProviderInterface.php
    ├── AbstractOAuthTokenProvider.php   cache + appel HTTP form-urlencoded natif
    ├── GoogleOAuthTokenProvider.php     refresh token → access token Gmail
    ├── MicrosoftOAuthTokenProvider.php  refresh token → access token Outlook/M365
    ├── MimeMessageBuilder.php       construction MIME partagée (Mailer + SmtpMailer)
    ├── MimeMessage.php              value object (headers / body / enveloppe SMTP)
    ├── SmtpClient.php               protocole SMTP brut sur socket, TLS, AUTH, DATA
    └── TransientMailException.php   erreurs SMTP temporaires (4xx) → retryables
```

Tout le reste (`Envelope`, `Attachment`, `Mailable`, `MailerInterface`, `MailManager`,
`LogMailer`, `ArrayMailer`, `MailException`) est inchangé — c'est justement parce que
`MailManager` était déjà conçu autour d'un `MailerInterface` unique + `extend()` que
brancher de nouveaux drivers ne demande aucune modification structurelle.

## Pourquoi un client SMTP écrit à la main plutôt qu'une lib

Contrainte du projet : zéro dépendance externe. `SmtpClient` implémente donc le
protocole SMTP (RFC 5321) directement sur un `stream_socket_client`, avec :

- **TLS implicite (SSL, port 465) ou explicite (STARTTLS, port 587)**, TLS 1.2/1.3 uniquement ;
- **AUTH PLAIN, AUTH LOGIN, AUTH XOAUTH2** (obligatoire pour Gmail/Outlook aujourd'hui,
  la plupart des fournisseurs ayant désactivé l'auth par mot de passe simple) ;
- **enveloppe SMTP distincte des en-têtes du message** : `RCPT TO` reçoit to+cc+bcc,
  mais seuls to/cc apparaissent dans le contenu du message — Bcc reste réellement caché ;
- **dot-stuffing** (RFC 5321 §4.5.2) pour éviter qu'une ligne de contenu commençant par
  un `.` ne soit interprétée comme la fin du message ;
- timeouts de connexion/lecture configurables, fermeture systématique du socket (`finally`).

## Pourquoi Gmail/Outlook nécessitent OAuth2

Google et Microsoft ont progressivement désactivé l'authentification SMTP par mot de
passe simple (Google via "less secure apps", Microsoft via la dépréciation de l'auth
basique sur Exchange Online). Les presets `gmail()`/`outlook()` (mot de passe
d'application) restent fournis pour les comptes/tenants qui les autorisent encore, mais
`gmailOAuth2()`/`outlookOAuth2()` sont la voie recommandée et pérenne :

- `GoogleOAuthTokenProvider` / `MicrosoftOAuthTokenProvider` échangent un **refresh
  token** (obtenu une seule fois via le flux OAuth2 classique, hors périmètre de ce
  code) contre un **access token** de courte durée, mis en cache en mémoire avec sa
  date d'expiration ;
- l'appel HTTP se fait via un `stream_context` natif (`postForm()`), donc sans exiger
  l'extension cURL — juste `allow_url_fopen`.

## Sécurité

- **Anti header-injection** : toute valeur placée dans un en-tête (From, To, Cc, Reply-To,
  nom de pièce jointe) est rejetée si elle contient `\r` ou `\n`.
- **Validation des adresses** : `filter_var(..., FILTER_VALIDATE_EMAIL)` sur from/to/cc/bcc/replyTo.
- **Bcc jamais dans les en-têtes** (correction d'un bug de l'implémentation `mail()`
  d'origine, qui plaçait `Bcc:` dans le message envoyé — donc visible par tous les
  destinataires). `SmtpMailer` gère le Bcc correctement via l'enveloppe SMTP ; `Mailer`
  (mail()) ne peut structurellement pas le faire, c'est documenté dans son code.
- **TLS obligatoire par défaut** (`Encryption::Tls`), vérification du certificat
  (`verify_peer`/`verify_peer_name`) activée par défaut — `verifyPeer: false` n'est à
  utiliser qu'en dev contre un relais interne avec certificat auto-signé connu.
- **Secrets jamais loggés** : les exceptions SMTP ne contiennent que la réponse du
  serveur, jamais la commande envoyée (donc jamais un mot de passe/token en clair).
- **Aucun secret en dur** : tous les exemples passent par `env()` — mots de passe,
  client secrets et refresh tokens doivent être stockés chiffrés / dans un secret
  manager, jamais committés.

## Stabilité

- `TransientMailException` distingue les échecs **temporaires** (SMTP 4xx, timeout,
  connexion perdue) des échecs **permanents** (SMTP 5xx, adresse invalide, auth refusée).
- `RetryingMailer` décore n'importe quel `MailerInterface` et ne réessaie **que** les
  erreurs transitoires, avec backoff exponentiel — inutile de marteler un serveur qui
  a définitivement rejeté le message.
- Le socket est toujours fermé (`finally`), même en cas d'exception à n'importe quelle
  étape du dialogue SMTP.

## Envoi asynchrone avec Queue

L’application peut utiliser `Core\Queue` pour envoyer les emails hors de la requête.
Dans l’administration, activez **Queues**, puis démarrez le worker. `App\Services\Mail`
ne met un email en file que si Queue est activé et que le worker est effectivement actif;
sinon, l’envoi reste synchrone. Une erreur de dispatch est propagée au lieu d’être masquée.

Le pilote database s’appuie sur les tables `jobs` et `failed_jobs` créées par la migration
système. L’activation de Queue génère et conserve `QUEUE_SIGNING_KEY` dans l’environnement
pour signer les payloads; ne partagez pas cette clé.

Depuis la racine du projet :

```sh
php bin/console queue:start
php bin/console queue:status
php bin/console queue:stop
php tests/queue-smoke.php
```

Le worker en arrière-plan vise Ubuntu/Linux et nécessite PHP CLI avec `pcntl` et `posix`.
Son journal est écrit dans `storage/logs/queue-worker.log` et consultable depuis
`/dashboard/settings/logs`.

## Évolutivité — ajouter un nouveau fournisseur

Aucune modification de `SmtpClient` n'est nécessaire pour ajouter un fournisseur :

1. **SMTP classique** (Yahoo, SES en mode SMTP, relais interne...) → une simple
   `SmtpConfig::custom(host, port, encryption, authMethod, ...)`.
2. **Nouveau fournisseur OAuth2** → implémenter `OAuthTokenProviderInterface` (ou
   étendre `AbstractOAuthTokenProvider` qui fournit déjà le cache + l'appel HTTP), puis
   ajouter une factory statique sur `SmtpConfig` si on veut un preset nommé.

Le `MailManager` existant (`extend()`/`mailer()`) permet de déclarer autant de drivers
nommés que nécessaire (`smtp-gmail`, `smtp-outlook-oauth2`, `smtp-custom`, `log`,
`array`...) et de changer le driver par défaut sans toucher au code appelant — voir
`config/mail.php`.

## Limites connues / pistes futures

- Le cache d'access token OAuth2 est en mémoire (durée de la requête HTTP). En prod à
  fort volume, décorer `OAuthTokenProviderInterface` avec un cache partagé (Redis,
  fichier) pour éviter de rafraîchir le token à chaque email.
- Pas de pool de connexions SMTP (une connexion par envoi) — suffisant pour un volume
  modéré ; pour de l'envoi en masse, un `SmtpMailer` réutilisant la connexion serait
  l'étape suivante.
- `RetryingMailer` réessaie l'envoi complet (donc rappelle `Mailable::build()`) — s'assurer
  que les `build()` custom restent idempotents (c'est déjà le cas pour un usage classique
  from/to/subject/view).
