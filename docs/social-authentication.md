# Authentification sociale

Le service d'authentification sociale est indépendant de la connexion par
mot de passe. Il utilise un adaptateur par fournisseur et ne conserve aucun
jeton après le traitement du callback. Google, Microsoft, GitHub et Facebook
sont fournis ; les boutons ne sont affichés que si le service et le fournisseur
sont installés, activés et configurés.

## Installation et activation

Installez et activez le paquet distant `social-auth` depuis le catalogue des
services indépendants. Exécutez ses migrations avec
`php bin/console service:migrate social-auth`. La désactivation conserve les
associations ; la suppression des fichiers du paquet ne supprime pas les
données SQLite.

La politique de création de compte est `deny` par défaut. Pour permettre la
création via une adresse vérifiée, définissez
`SOCIAL_ACCOUNT_CREATION=verified_email`. Les fournisseurs qui ne garantissent
pas une adresse vérifiée ne peuvent pas créer de compte. Une identité externe
n'est jamais associée automatiquement par correspondance d'adresse e-mail.
L'association et la dissociation se font depuis les paramètres de sécurité
du compte connecté. L'association exige que l'adresse e-mail du compte local
soit vérifiée ; cette vérification est contrôlée au démarrage et au retour du
flux OAuth.

Dans les adaptateurs fournis, seuls Google et GitHub exposent une adresse
vérifiée utilisable pour la création d'un compte ; Microsoft et Facebook ne
peuvent pas en créer. Si un compte local est protégé par la 2FA, l'utilisateur
termine la connexion sociale en validant son second facteur sur la page
`/connexion/2fa`. `SOCIAL_SKIP_TWO_FACTOR=true` désactive explicitement cette
vérification après la connexion sociale.

## Réglages dans le tableau de bord

Dans **Paramètres → Services installables**, installez et activez
**Authentification sociale**, puis utilisez le panneau **Fournisseurs de
connexion sociale** de cette page pour activer chaque fournisseur et saisir son
Client ID et son URL de callback. Ces trois réglages sont conservés dans la
table `settings`; aucun Client secret n'y est enregistré ni réaffiché. Le
formulaire indique si le secret attendu est défini dans l'environnement et
fournit le lien ainsi que les indications de création de l'application OAuth
pour chaque plateforme. Le Client secret peut aussi être saisi dans ce
formulaire : il est écrit dans le fichier `.env` côté serveur, sans être
enregistré en base ni renvoyé à l'écran. Un champ vide conserve le secret
existant. Le compte du serveur Web doit avoir les droits d'écriture nécessaires
sur le fichier `.env`.

Les appels OAuth utilisent l'extension PHP cURL lorsqu'elle est disponible ;
sinon, le framework utilise les flux HTTPS natifs de PHP. Dans ce dernier cas,
`allow_url_fopen` doit être activé.

Les valeurs `SOCIAL_<ID>_ENABLED`, `SOCIAL_<ID>_CLIENT_ID` et
`SOCIAL_<ID>_REDIRECT_URI` de l'environnement servent de valeurs initiales et
de repli tant qu'aucun réglage correspondant n'a été enregistré dans le
tableau de bord. Pour activer un fournisseur, son Client secret doit être
défini dans l'environnement du serveur.

### Obtenir le Client ID et le Client secret

Ces secrets ne sont pas générés par le framework. Ils sont créés par la
plateforme du fournisseur pour une application OAuth enregistrée ; le framework
ne peut donc pas produire une valeur qui serait reconnue par Google, Microsoft,
GitHub ou Meta. Créez une application chez le fournisseur, reportez-y l'URL de
callback indiquée dans le tableau de bord, puis copiez le Client ID et le
secret dans l'environnement du serveur. Les écrans peuvent évoluer selon les
comptes et les interfaces des plateformes.

- **Google** : dans [Google Cloud Console – Identifiants](https://console.cloud.google.com/apis/credentials),
  créez un identifiant client OAuth de type application Web. Le Client ID et le
  Client secret sont fournis avec cet identifiant. Ajoutez l'URL de callback
  comme URI de redirection autorisée.
- **Microsoft** : dans le [Centre d'administration Microsoft Entra](https://entra.microsoft.com/),
  créez une inscription d'application. Configurez son URI de redirection Web,
  puis ouvrez **Certificats et secrets** pour créer un secret client. Copiez sa
  valeur lors de sa création.
- **GitHub** : dans [Developer settings](https://github.com/settings/developers),
  créez une **OAuth App**, saisissez l'URL de callback, puis générez son Client
  secret.
- **Facebook** : dans [Meta for Developers](https://developers.facebook.com/apps/),
  créez une application et configurez **Facebook Login** avec l'URL de callback.
  Le Client ID et le secret sont disponibles dans les paramètres de
  l'application.

Saisissez le secret obtenu dans le champ du tableau de bord, ou définissez-le
manuellement dans la variable correspondante
(`SOCIAL_GOOGLE_CLIENT_SECRET`, `SOCIAL_MICROSOFT_CLIENT_SECRET`,
`SOCIAL_GITHUB_CLIENT_SECRET` ou `SOCIAL_FACEBOOK_CLIENT_SECRET`) de
l'environnement du serveur. Après l'enregistrement dans le tableau de bord, le
framework met à jour son environnement chargé pour que le fournisseur soit
disponible immédiatement. Ne partagez pas ces secrets et ne les ajoutez jamais
au dépôt.

## Configuration d'environnement

Configurez `APP_URL` avec l'URL absolue de l'application, puis définissez les
variables requises pour chaque fournisseur. Aucun secret ne doit être ajouté
aux fichiers du dépôt.

```dotenv
SOCIAL_ACCOUNT_CREATION=deny
SOCIAL_SKIP_TWO_FACTOR=false
SOCIAL_STATE_TTL=600

SOCIAL_GOOGLE_ENABLED=false
SOCIAL_GOOGLE_CLIENT_ID=
SOCIAL_GOOGLE_CLIENT_SECRET=
# SOCIAL_GOOGLE_REDIRECT_URI=   # par défaut : {APP_URL}/connexion/social/google/callback

SOCIAL_MICROSOFT_ENABLED=false
SOCIAL_MICROSOFT_CLIENT_ID=
SOCIAL_MICROSOFT_CLIENT_SECRET=
SOCIAL_MICROSOFT_TENANT=common  # common, organizations, consumers ou un GUID

SOCIAL_GITHUB_ENABLED=false
SOCIAL_GITHUB_CLIENT_ID=
SOCIAL_GITHUB_CLIENT_SECRET=

SOCIAL_FACEBOOK_ENABLED=false
SOCIAL_FACEBOOK_CLIENT_ID=
SOCIAL_FACEBOOK_CLIENT_SECRET=
SOCIAL_FACEBOOK_GRAPH_VERSION=v21.0
```

Chaque fournisseur accepte également `SOCIAL_<ID>_REDIRECT_URI` et
`SOCIAL_<ID>_PKCE`. Les valeurs de l'environnement restent une méthode de
configuration possible; après enregistrement dans le tableau de bord, les
valeurs de celui-ci prennent priorité pour l'activation, le Client ID et le
callback. Le Client secret reste toujours dans l'environnement. Déclarez
l'URL de callback effective chez le fournisseur :

- `https://votre-domaine/connexion/social/google/callback`
- `https://votre-domaine/connexion/social/microsoft/callback`
- `https://votre-domaine/connexion/social/github/callback`
- `https://votre-domaine/connexion/social/facebook/callback`

Les valeurs réelles `APP_URL` et `SOCIAL_<ID>_REDIRECT_URI` doivent correspondre
aux URLs enregistrées chez le fournisseur.

## Ajouter un fournisseur

Créez un adaptateur dans `src/App/Auth/Social/Providers/` qui implémente
`SocialProviderInterface` (ou étend `AbstractOAuthProvider`), puis ajoutez une
entrée à `social.providers` dans la configuration passée à l'application, ou
enregistrez-la dans `ProviderRegistry` depuis `boot()` d'un provider applicatif.
Les valeurs d'environnement des fournisseurs intégrés sont assemblées par
`SocialAuthServiceProvider`; aucun fichier de configuration externe n'est
chargé par chemin absolu.
L'adaptateur normalise l'identité et ne marque l'adresse vérifiée que si le
fournisseur apporte cette garantie. Le service d'orchestration et le cœur du
framework ne nécessitent aucune modification.
