# Installation sécurisée

L’application ne peut pas être installée en ouvrant directement l’assistant
dans le navigateur. Chaque installation doit être amorcée depuis la console du
serveur :

```text
php bin/console install:init
```

La commande exige un fichier `config/.env` lisible et inscriptible ainsi que le
support Argon2id. Elle écrit l’état d’initialisation, active
`MAINTENANCE_ON` et génère une identité console. Le login et son hash sont
enregistrés dans `config/.env`; le mot de passe en clair n’est affiché qu’une
fois. Le fichier et sa sauvegarde sont écrits atomiquement avec des permissions
privées lorsque le système le permet.

Conservez immédiatement les identifiants affichés. Vérifiez ensuite la reprise
avec :

```text
php bin/console install:status
```

Pour poursuivre dans le navigateur, lancez :

```text
php bin/console install:web
```

Cette commande valide l’état de l’installation, révoque les anciennes sessions
Web d’installation et affiche l’URL construite depuis `APP_URL`, sous la forme
`APP_URL/?stat=install`. Ouvrez cette URL sur une connexion HTTPS, puis
authentifiez-vous sur `/install/login` avec les identifiants console.

Le paramètre `stat=install` est uniquement un déclencheur d’accès au formulaire.
Il ne constitue pas une autorisation. Après la connexion, la session temporaire
est liée à l’époque des identifiants console, régénérée et protégée contre
l’inactivité. Elle devient inutilisable à la finalisation ou après renouvellement
des identifiants.

Les étapes exécutables en CLI sont les migrations et les seeders :

```text
php bin/console install:continue
```

Ajoutez `--skip` pour ignorer explicitement ces deux étapes lors d’une reprise.
Les étapes de formulaire — application, base de données, courrier, WebSocket et
compte administrateur — restent accessibles depuis `/install`.

La maintenance stricte bloque les routes applicatives pendant l'installation, sans exception d'IP, de chemin ou de secret. À la fin, l'assistant demande si la maintenance doit rester active. Si elle est conservée, le compte console peut la désactiver depuis le serveur :

```text
php bin/console app:maintenance --disable
```

La commande `app:maintenance` demande une authentification console. `--enable` l'active, `--disable` la désactive et l'absence d'option demande le choix dans le terminal. Elle refuse toute modification avant la fin de l'installation.

Pour renouveler les identifiants après leur perte, depuis le serveur :

```text
php bin/console console:credentials:reset
```

Le tableau de bord, dans **Gestion de l'application**, permet aussi à un super administrateur autorisé de changer le login ou de renouveler l'identité après confirmation de son propre mot de passe. Le nouveau mot de passe est affiché une seule fois. Tout changement renouvelle l'époque et révoque les sessions d'installation.

L’avancement commun CLI/Web est dérivé des marqueurs d’étapes de
`InstallationService::progress()`. La commande
`php bin/console install:status` affiche l’étape courante et les étapes
terminées ou passées.
