# Sécurité et résilience des comptes

## Constat dans le framework

- La vérification d'adresse e-mail repose sur un code ou un lien envoyé par
  `VerificationService`.
- La réinitialisation de mot de passe peut déjà utiliser TOTP, mais le champ
  n'acceptait que des chiffres : les codes de récupération TOTP à usage unique
  ne pouvaient donc pas être utilisés dans ce parcours.
- La désactivation de compte émet un secret de réactivation à usage unique,
  affiché une seule fois et stocké sous forme hachée. Le parcours de
  réactivation vérifiait le secret mais ne vérifiait pas sa date d'expiration.
- Le tableau de bord permet déjà à un administrateur autorisé de réactiver un
  compte. Cette action est distincte de la vérification de l'adresse e-mail.
- En l'absence de mailing, la réinitialisation bascule sur TOTP et les codes
  de secours si l'utilisateur possède cet authentificateur. Le tableau de bord
  expose aussi une validation manuelle de l'adresse, avec motif d'audit et
  contrôle hiérarchique; elle ne doit être utilisée qu'après preuve par un
  canal indépendant.
- Les codes de récupération TOTP sont générés et consommés à usage unique.

Les deux lacunes de code décrites ci-dessus sont corrigées : les codes de
récupération sont acceptés par la réinitialisation TOTP et un secret de
réactivation expiré est désormais refusé.
Les parcours d'identification et de connexion basculent également vers TOTP
si le courrier est désactivé ou si son envoi échoue. Si aucun facteur hors
ligne n'existe, l'application indique le recours à un administrateur au lieu
de prétendre qu'un courrier a été envoyé.

## Modèle recommandé

### Vérifier une adresse e-mail

La vérification doit prouver le contrôle de l'adresse, et non simplement
autoriser la connexion au compte. Conserver le code/lien temporaire, aléatoire,
à usage unique, haché en base, avec expiration, limitation de tentatives et
messages non révélateurs de l'existence d'un compte.

En cas d'indisponibilité du courrier :

1. Laisser le compte dans un état « adresse non vérifiée » et permettre, si le
   produit le permet, un accès limité qui ne dépend pas de cette preuve.
2. Mettre les courriers en attente avec reprises et signaler clairement que la
   vérification est en attente; ne pas définir `email_verified_at` à tort.
3. Envisager à terme une preuve indépendante de l'adresse, par exemple un
   fournisseur d'identité dont l'assertion d'e-mail vérifié est contrôlée.
   Une passkey prouve la possession d'un authentificateur, pas le contrôle de
   l'adresse e-mail.
4. Réserver la validation humaine à un processus documenté où l'administrateur
   a vérifié l'adresse par un canal indépendant. Enregistrer l'auteur, la
   date, le motif et la méthode; ne pas la confondre avec l'activation du
   compte.

Ne pas distribuer de lien d'activation permanent ou partagé généré à l'avance
par un administrateur. Si un code d'invitation est nécessaire, le générer par
compte, avec une forte entropie, une durée courte, une utilisation unique et
une révocation explicite.

### Mot de passe oublié et perte d'accès

- Prioriser les authentificateurs déjà enrôlés : TOTP, passkeys/WebAuthn et
  codes de récupération hors ligne, à forte entropie, hachés et consommés une
  seule fois.
- Permettre à l'utilisateur d'enrôler au moins deux moyens de récupération
  indépendants avant d'en avoir besoin, et afficher les codes de secours une
  seule fois avec une consigne de stockage sûr.
- Ne pas utiliser les questions secrètes comme facteur de récupération : les
  réponses sont souvent devinables, retrouvables ou réutilisées. Ne jamais
  utiliser de réponses fournies après la perte d'accès comme preuve de
  possession d'un compte.
- Les SMS peuvent être un canal de secours secondaire, mais pas le facteur de
  référence pour les comptes sensibles, en raison notamment du risque de
  détournement de numéro.
- Une réinitialisation réussie doit invalider les jetons de réinitialisation
  en attente et les sessions existantes, puis notifier l'utilisateur par les
  canaux encore sûrs. Ne jamais transmettre un nouveau mot de passe par
  courrier.

### Secours administrateur

Le parcours actuel permet à un administrateur autorisé de réactiver un compte
et de changer son mot de passe. Le changement de mot de passe journalise
l'administrateur, invalide les sessions et notifie l'utilisateur dans
l'application. Pour les utilisateurs ayant perdu tous leurs facteurs,
l'administrateur doit d'abord contrôler l'identité par un canal indépendant;
le mot de passe ou les instructions ne doivent pas être envoyés par le service
de courrier défaillant.

À terme, remplacer le mot de passe choisi par l'administrateur par un jeton de
reprise aléatoire, à durée courte et à usage unique, permettant à l'utilisateur
de choisir lui-même son nouveau mot de passe. Pour les comptes à privilèges,
exiger une approbation par deux personnes ou un délai de sécurité.

La réactivation administrative ne doit ni marquer l'adresse e-mail comme
vérifiée, ni définir un mot de passe connu de l'administrateur. Ces opérations
doivent être séparées et auditables.

### Résilience générale du courrier

Les courriers de vérification, notifications de sécurité et codes par e-mail
doivent passer par une file durable avec tentatives différées, journalisation
des échecs et outil de reprise. Une panne temporaire ne doit pas faire échouer
une opération déjà enregistrée ni provoquer un succès mensonger; les actions
de sécurité restent en attente jusqu'à l'envoi ou à une méthode alternative
explicitement sûre.

## Sources de référence

- [OWASP Forgot Password Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Forgot_Password_Cheat_Sheet.html) :
  réponses uniformes, jetons sûrs à usage unique, limitations et récupération
  après compromission.
- [OWASP Authentication Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Authentication_Cheat_Sheet.html) :
  authentification, réauthentification et contrôle des accès sensibles.
- [NIST SP 800-63B-4, gestion des événements d'authentificateur et récupération](https://pages.nist.gov/800-63-4/sp800-63b/events/#recovery) :
  gestion des authentificateurs, moyens de récupération et notification.
