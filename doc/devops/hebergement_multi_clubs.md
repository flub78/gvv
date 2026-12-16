# Exploitation d'un hébergement commun à plusieurs clubs

Une seule instance du code GVV peut servir plusieurs clubs. Chaque club a son adresse, sa base de données avec son propre utilisateur MySQL, ses fichiers et sa configuration. GVV reconnaît le club à l'adresse de la requête ou, en ligne de commande, à la variable `GVV_TENANT`.

Conception : [multitenant_design.md](../design_notes/multitenant_design.md) §3 à §5.

Les commandes ci-dessous supposent la racine de données `/var/lib/gvv` et le code dans `/var/www/gvv`. Adaptez-les. En ligne de commande, utilisez le PHP de GVV (8.4).

## L'outil `gvvctl`

Les commandes de la plateforme passent par `bin/gvvctl`, lancé depuis la racine du code. Il concerne la plateforme et non un club : il ignore `GVV_TENANT`. Il choisit le PHP (`$GVV_PHP`, sinon `php8.4`, sinon `php`).

Son aide en ligne liste les commandes et détaille chacune d'elles :

```bash
bin/gvvctl --help          # liste des commandes
bin/gvvctl help club       # détail d'une commande (ou : bin/gvvctl club --help)
```

```
Commandes :
  clubs                                    liste des clubs, statut et adresses
  club <id>                                détail d'un club, sans secret
  club <id> ajouter                        ajoute un club (saisie guidée)
  club <id> desactiver                     désactive un club (ses adresses répondent 503)
  club <id> activer                        réactive un club
  club <id> adresses <principale> [<secondaire> …]
                                           remplace les adresses d'un club
  club <id> admin <identifiant>            accès administrateur pour investiguer
  club <id> reinitialiser                  remet la base du club à neuf (confirmation demandée)
  club <id> retirer                        désactive le club, produit son archive de remise
  club <id> supprimer                      supprime le club retiré (confirmation demandée)
  remises                                  archives de remise des clubs retirés
  remise <archive> supprimer               supprime une archive remise au club
  mot-de-passe                             définit le mot de passe de la console
  index [--dry-run] [--root=<racine>]      régénère l'index des adresses
  fichiers-communs <id> [--dry-run] [--root=<racine>]
                                           range dans le club ses réglages
                                           restés dans les fichiers communs
  info                                     installation, données et état de la plateforme
  help [<commande>]                        aide détaillée d'une commande
```

`bin/gvvctl info` est le point de départ : il résume l'installation (répertoire du code, version, PHP, racine des données) et l'état de la plateforme (console, mot de passe, clubs, index des adresses). Chaque problème y est marqué `[!]` avec la commande qui le corrige ; la commande sort alors en erreur, ce qui permet de l'utiliser comme vérification dans un script.

La console web se protège des essais de mot de passe : après cinq échecs, une adresse est bloquée un temps qui double à chaque nouvel échec, jusqu'à une heure. `bin/gvvctl mot-de-passe` efface les échecs de toutes les adresses : un opérateur bloqué redéfinit son mot de passe sur le serveur et se reconnecte aussitôt.

Une erreur d'usage (commande, action ou option inconnue) est refusée avec un message, sans rien lancer. Chaque modification est inscrite dans `plateforme/logs/console.log`.

## La console web

La console, à son adresse propre (`adresse_console` de `plateforme/plateforme.php`), offre les mêmes opérations que `gvvctl`, avec le même registre et le même journal :

| Écran | Équivalent `gvvctl` |
|---|---|
| Clubs : liste des clubs, statut, adresses ; une déclaration invalide y figure avec sa cause | `clubs` |
| Fiche d'un club : déclaration sans secret, désactivation ou réactivation, changement des adresses | `club <id>`, `club <id> desactiver`, `activer`, `adresses` |
| Ajouter un club : formulaire, refus détaillé sans rien créer | `club <id> ajouter` |
| Informations : code, données, plateforme ; régénération de l'index des adresses | `info`, `index` |
| Fiche d'un club, « Réinitialisation de la base » : base remise à neuf, nouveau premier administrateur | `club <id> reinitialiser` |
| Fiche d'un club, « Retrait du club » : préparation du retrait, suppression ; accueil : archives de remise (téléchargement, suppression) | `club <id> retirer`, `club <id> supprimer`, `remises`, `remise <archive> supprimer` |
| Journal : les 200 dernières entrées de `plateforme/logs/console.log`, à l'heure locale | — |

Deux opérations restent réservées au serveur, pour qu'une session de console volée ne suffise pas à les obtenir : la définition du mot de passe de l'opérateur (`gvvctl mot-de-passe`) et l'accès administrateur à un club (`gvvctl club <id> admin`, §7). La fiche d'un club rappelle cette commande.

Le serveur web écrit les déclarations et l'index qu'il modifie : ils lui appartiennent ensuite, en lecture pour le groupe. `gvvctl` peut toujours les remplacer, puisque le registre écrit par renommage dans des répertoires accessibles au groupe.


### Mettre en place la console

1. **Réglages** : copier `application/config/plateforme.example.php` en
   `plateforme/plateforme.php` (droits `0640`, groupe du serveur web) et y
   indiquer `adresse_console`, une adresse qui n'est celle d'aucun club. Sans
   ce fichier, l'installation n'a pas de console.
2. **Adresse** : l'ajouter au site web des clubs, comme l'adresse d'un club
   (alias du domaine sous Hestia, `ServerAlias` du vhost Apache, `server_name`
   pour nginx), au DNS, et lui obtenir un certificat (Let's Encrypt sous
   Hestia, certbot ailleurs). Un certificat commun à plusieurs alias ne se
   renouvelle pas si le DNS de l'un d'eux est faux.
3. **Mot de passe** : `bin/gvvctl mot-de-passe`, sur le serveur.
4. **Vérification** : `bin/gvvctl info` ne signale plus rien pour la console.

**Restriction facultative par le serveur web.** Le mot de passe de
l'opérateur suffit. Le serveur web peut ajouter une seconde barrière,
indépendante de PHP : une liste d'adresses IP autorisées ou une
authentification basique. L'adresse de la console a alors son propre site,
qui sert le même code, et n'est plus un alias du site des clubs.

Apache :

```apache
<VirtualHost *:443>
    ServerName console.monhebergement.fr
    DocumentRoot /var/www/gvv
    # Même configuration PHP et SSL que le site des clubs
    <Directory /var/www/gvv>
        AllowOverride All
        Require ip 203.0.113.10
        # ou : AuthType Basic, AuthName, AuthUserFile, Require valid-user
    </Directory>
</VirtualHost>
```

nginx (et Hestia, par un modèle nginx personnalisé appliqué à un domaine web
distinct dont la racine est le code de GVV) :

```nginx
server {
    server_name console.monhebergement.fr;
    root /var/www/gvv;
    # Même configuration PHP et SSL que le site des clubs
    allow 203.0.113.10;
    deny all;
    # ou : auth_basic "Console"; auth_basic_user_file /etc/nginx/console.htpasswd;
}
```

---

## 1. Arborescence

```
/var/lib/gvv/
├── plateforme/
│   └── adresses.php              index adresse → club (généré, voir §3)
└── clubs/
    └── <club>/
        ├── club_plateforme.php   déclaration du club (écrite par l'opérateur)
        ├── config/               réglages propres au club, clés du club
        ├── uploads/ backups/ storage/ public/ tmp/ logs/
```

`application/config/paths.php` désigne la racine de données, **sans** `club` :

```php
return array(
    'data_root' => '/var/lib/gvv',
);
```

Avec `'club' => '<club>'`, l'installation redevient une instance à un seul club (§6).

Droits : répertoires `2770` et fichiers `0640` ou `0660`, groupe du serveur web. `club_plateforme.php` contient le mot de passe de la base du club.

## 2. Ajouter un club

1. **Base et utilisateur**, créés vides pour le club, avec des droits sur cette base seulement. GVV ne crée ni ne supprime les bases :
   * sous Hestia : onglet Bases de données du compte d'hébergement ;
   * sur un serveur sans panneau, avec un compte d'administration MySQL / MariaDB :
     ```sql
     CREATE DATABASE gvv_monclub CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
     CREATE USER 'gvv_monclub'@'localhost' IDENTIFIED BY '<mot de passe>';
     GRANT ALL PRIVILEGES ON gvv_monclub.* TO 'gvv_monclub'@'localhost';
     ```
   * avec phpMyAdmin, connecté avec un compte d'administration :
     1. onglet Bases de données : créer la base, interclassement `utf8mb4_general_ci` ;

        ![Création de la base du club dans phpMyAdmin](images/phpmyadmin_create_db.png)

     2. dans la base créée, onglet Privilèges : « Ajouter un compte d'utilisateur » ;

        ![Utilisateurs ayant accès à la base, lien d'ajout d'un compte](images/php_myadmin_privileges.png)

     3. saisir le nom d'utilisateur et son mot de passe, et cocher « Donner tous les privilèges sur la base de données » du club, et seulement celle-là. Pour le nom d'hôte, `localhost` suffit quand la base est sur le même serveur que GVV ;

        ![Création du compte de l'utilisateur de la base](images/phpmyadmin_user_create.png)

     4. phpMyAdmin confirme la création et affiche les privilèges sur la base du club : tous, sauf `GRANT`.

        ![Privilèges de l'utilisateur sur la base du club](images/phpmyadmin_user_privileges.png)

2. **Adresse** : ajouter le nom d'hôte au serveur web (alias du domaine sous Hestia, `ServerAlias` du vhost, ou `server_name` pour nginx) et au DNS, puis recharger le serveur web.
3. **Ajout**, une fois `plateforme/plateforme.php` créé :
   ```bash
   bin/gvvctl club monclub ajouter
   ```

   ![Ajout du club cpta en ligne de commande](images/cli_create_tenant.png)

   La commande demande l'adresse principale, les adresses secondaires, le sigle et le nom du club, l'accès à sa base, puis l'identifiant, l'email et le mot de passe du premier administrateur ; les mots de passe ne s'affichent pas. Elle refuse, sans rien écrire, un identifiant ou une adresse déjà pris, un schéma initial qui n'est pas au niveau du code, et une base inaccessible, non vide ou dont l'utilisateur voit d'autres bases. Elle refuse aussi, avant même de demander la saisie, tant que les fichiers communs contiennent des réglages propres à un club (§2 bis). Sinon elle charge `install/gvv_init.sql`, qui ne contient aucun compte, crée le premier administrateur, écrit dans `clubs/monclub/config/` l'identité du club (sigle, nom, et le nom comme titre de l'application), ses clés de chiffrement (HelloAsso, agenda Google), sa phrase de chiffrement des fichiers et ses secrets de déclenchement des tâches planifiées, tirés au hasard, puis déclare le club et régénère l'index des adresses. Si une étape échoue, tout est défait : la base redevient vide et l'ajout peut être relancé. L'ajout est inscrit dans `plateforme/logs/console.log`.
4. **Premier administrateur** : lui transmettre son identifiant et son mot de passe.
5. **Comptes d'envoi** : l'administrateur du club règle son compte d'envoi d'e-mails (utilisateur et mot de passe SMTP) et de SMS (clé et expéditeur Brevo) dans l'onglet Messagerie de la page Configuration. Ces identifiants ne sont jamais pris dans les fichiers communs : un club qui ne les a pas réglés n'envoie pas. Des clubs d'accord pour partager un compte y saisissent chacun les mêmes identifiants. Le reste des réglages d'envoi (serveur, port…) peut rester commun.

Un club peut encore être déclaré à la main : copier `application/config/club_plateforme.example.php` en `clubs/<club>/club_plateforme.php` (droits `0640`, groupe du serveur web), le remplir, puis régénérer l'index (§3). Le schéma, les comptes et les clés sont alors à préparer soi-même.

L'assistant d'installation web est désactivé dès que `paths.php` existe.

## 2 bis. Réglages de club dans les fichiers communs

En hébergement commun, les fichiers de `application/config/` valent pour tous les clubs. Une installation qui ne servait qu'un club y a laissé son identité et ses secrets : un club ajouté ensuite en hériterait (titre de l'application, nom et adresse, phrase de chiffrement des fichiers…). `gvvctl info` et la page Informations de la console les signalent, ligne « Fichiers communs », et l'ajout d'un club est refusé tant qu'il en reste.

Sont signalés, par leur nom et jamais par leur valeur, les réglages qui diffèrent du modèle livré (`<fichier>.example.php`) parmi :

* tout `club.php`, qui est l'identité du club ;
* le titre de l'application, la phrase de chiffrement des fichiers, l'adresse mise en copie des emails et la section générale, qui désigne une section de la base d'un club (`program.php`) ;
* les comptes d'envoi d'emails et de SMS, les identifiants Google, les secrets de déclenchement des tâches planifiées et les autres secrets de la page Configuration ;
* les clés de chiffrement d'un club (`helloasso_crypto.php`, `agenda_google.php`).

Les autres différences avec le modèle (modules activés, couleurs…) sont des choix communs à tous les clubs de l'installation et ne sont pas signalées.

Pour corriger, sur le serveur, en désignant le club qui possède ces réglages :

```bash
bin/gvvctl fichiers-communs monclub --dry-run   # ce qui serait rangé, sans rien écrire
bin/gvvctl fichiers-communs monclub
```

La commande recopie les réglages signalés dans `clubs/monclub/config/`, sans remplacer ceux que le club y a déjà. Dans chaque fichier commun, seules les affectations de ces réglages changent : elles prennent la valeur du modèle, ou disparaissent si le modèle n'en a pas ; les commentaires, les expressions et les autres réglages restent tels quels. Un fichier de clé commun est mis de côté. Seuls les noms des réglages sont affichés.

Elle nomme les clubs déclarés qui n'ont pas leur propre valeur de ces réglages : ils en héritent aujourd'hui et les perdraient. Un mauvais identifiant retirerait son identité et sa phrase de chiffrement au club qui les utilise. Sans `--dry-run`, elle demande donc de ressaisir l'identifiant du club. Une installation qui ne sert qu'un club (`club` dans `paths.php`) n'accepte que celui-ci : la commande s'utilise avant la bascule comme après.

Un fichier commun illisible par l'utilisateur qui lance la commande est signalé (« illisible ») et rien n'est écrit : relancer la commande sous un utilisateur qui peut le lire. Un rangement interrompu se termine en relançant la commande.

Chaque fichier commun modifié est d'abord copié dans `<racine>/plateforme/copies/`, hors de la racine web, sous un nom horodaté : pour revenir en arrière, remettre ces copies en place. Vérifier ensuite que le site du club n'a pas changé et que `gvvctl info` ne signale plus rien, puis supprimer les copies, qui contiennent les secrets du club.

## 3. Index des adresses

GVV ne lit pas les déclarations à chaque requête : il consulte l'index `plateforme/adresses.php`. Les commandes de la plateforme (§4) le régénèrent d'elles-mêmes. Après une déclaration créée ou modifiée à la main, régénérez-le :

```bash
bin/gvvctl index --dry-run   # vérifier
bin/gvvctl index
```

La racine des données est celle de `paths.php` ; `--root=<racine>` en désigne une autre.

La commande refuse d'écrire si une adresse est déclarée par deux clubs ou si aucun club n'est déclaré.

Un index absent ou en retard sur les déclarations produit une erreur 500 sur toutes les adresses. Une adresse absente de l'index reçoit un 404 sans donnée.

## 4. Désactiver un club, changer ses adresses

Les commandes de la plateforme modifient la déclaration d'un club et régénèrent l'index dans la même opération, sous un verrou. Elles se lancent une fois `plateforme/plateforme.php` créé :

```bash
bin/gvvctl clubs                        # liste, statut et adresses
bin/gvvctl club monclub                 # détail, sans secret
bin/gvvctl club monclub desactiver
bin/gvvctl club monclub activer
bin/gvvctl club monclub adresses https://gestion.monclub.fr/ www.monclub.fr
```

Un club désactivé garde ses adresses, qui répondent 503, sans donnée. Il reste accessible en ligne de commande, pour faire une dernière sauvegarde. Une adresse déjà prise par un autre club, ou celle de la console, est refusée sans rien écrire. Pour une adresse principale donnée comme simple nom d'hôte, le protocole actuel est gardé. Chaque changement est inscrit dans `plateforme/logs/console.log`.

Le serveur web peut voir le changement avec un léger retard, le temps que son cache PHP relise le fichier (2 secondes par défaut).

## 4 bis. Réinitialiser la base d'un club

Remet la base d'un club dans l'état d'un club qui vient d'être ajouté : pour un club de recette, ou une base qu'une restauration a laissée inutilisable. Depuis la fiche du club dans la console, ou :

```bash
bin/gvvctl club monclub reinitialiser
```

La commande demande de ressaisir l'identifiant du club, puis l'identifiant, l'email et le mot de passe du nouveau premier administrateur. La base est vidée, le schéma initial chargé (refusé s'il n'est pas au niveau du code), puis l'administrateur créé : c'est le seul compte. **Aucune sauvegarde n'est faite** : faites-en une avant si les données comptent. L'adresse, le statut, la configuration, les clés et les fichiers du club ne changent pas ; les membres connectés sont déconnectés. En cas d'échec, la base est vide ou incomplète : relancez la commande. Chaque réinitialisation est inscrite dans `plateforme/logs/console.log`.

## 4 ter. Retirer un club

Le retrait se fait en deux temps, depuis la fiche du club dans la console ou en ligne de commande.

1. **Préparer** : `bin/gvvctl club monclub retirer`. Le club est désactivé, puis son archive de remise est écrite dans `/var/lib/gvv/plateforme/remises/monclub_remise_<date>.tar.gz` : dump de la base, `config/` avec les clés de données, `uploads/`, `backups/`, `storage/`, `public/`, un `manifeste.json` et un `LISEZMOI.txt` (versions, réinstallation, déchiffrement). Rien n'est supprimé ; si la préparation échoue, le club reste désactivé et peut être réactivé. Pour un club qui a beaucoup de fichiers, l'archive prend plusieurs minutes.
2. **Remettre l'archive au club** : téléchargement depuis la console, ou copie depuis le serveur. Elle contient toutes ses données en clair, clés comprises.
3. **Supprimer le club** : `bin/gvvctl club monclub supprimer`, qui demande de ressaisir l'identifiant. Refusé si le club est actif, s'il n'a pas d'archive de remise, ou si des fichiers ne peuvent pas être supprimés par l'utilisateur qui lance la commande (les répertoires en cause sont nommés) : lancez alors la suppression depuis la console, ou corrigez les droits. Le club disparaît de l'index, puis son répertoire est supprimé.
4. **Supprimer la base et son utilisateur** indiqués par la commande, avec les outils du serveur (panneau Hestia, ou `DROP DATABASE` et `DROP USER`).
5. **Supprimer l'archive de remise** une fois que le club l'a reçue : `bin/gvvctl remise monclub_remise_<date>.tar.gz supprimer`, ou depuis l'accueil de la console, en cochant « Remise au club ».

Les sauvegardes hors site du club ne sont pas encore dans l'archive : elles s'y ajouteront avec les sauvegardes par club.

Chaque étape est inscrite dans `plateforme/logs/console.log`.

## 5. Ligne de commande et tâches planifiées

Toute commande GVV doit désigner le club. Sans `GVV_TENANT`, ou avec un club inconnu, elle s'arrête :

```bash
GVV_TENANT=monclub php index.php paths backups
```

Dans la crontab, une ligne par club et par tâche :

```
15 2 * * *  GVV_TENANT=monclub GVV_PHP=php8.4 python3 /var/www/gvv/tools/autobackup.py
*/5 * * * * GVV_TENANT=monclub php8.4 /var/www/gvv/index.php reservation_scheduler cron
```

Les scripts de sauvegarde demandent l'emplacement des fichiers à GVV (`php index.php paths <type>`) et transmettent `GVV_TENANT`.

Les tests PHPUnit aussi : `GVV_TENANT=<club> ./run-all-tests.sh`. Sans club, le lanceur refuse de démarrer.

Les opérations serveur (`application/operations/`) concernent l'installation et non un club : elles ne sont pas signalées aux administrateurs des clubs hébergés.

Pour passer une instance existante en hébergement commun, ranger de même ses clés, ses comptes d'envoi et ses autres réglages propres dans `clubs/<club>/config/` (`gvvctl fichiers-communs <club>`, §2 bis) avant de retirer `club` de `paths.php`.

## 6. Retour à une instance à un seul club

Pour qu'une installation commune ne serve plus qu'un club :

1. Ajouter le club à `paths.php` : `'club' => '<club>'`.
2. `application/config/database.php` doit désigner la base de ce club. Les identifiants de `club_plateforme.php` ne sont plus lus.
3. Recopier dans `application/config/` les clés propres au club (`helloasso_crypto.php`, `agenda_google.php`) et ses comptes d'envoi (`smtp_user`, `smtp_pass` d'`email.php` ; `brevo_sms_api_key`, `brevo_sms_sender` de `program.php`) s'ils n'y sont pas. Recopier aussi ses réglages personnalisés (`clubs/<club>/config/*.php`), en les fusionnant avec les fichiers communs : en instance, GVV ne lit plus le répertoire `config/` du club.
4. Retirer `GVV_TENANT` de la crontab, ou lui donner la valeur du club.

Les fichiers du club restent où ils sont (`clubs/<club>/uploads`…). Les autres clubs ne sont plus servis : leurs adresses désignent toujours le vhost, mais GVV sert alors le club de l'instance sous ces adresses. Retirez-les du serveur web.

Pour repasser en hébergement commun : retirer `club` de `paths.php` et régénérer l'index (§3).

## 7. Investiguer dans un club

L'opérateur n'a pas de compte dans les clubs. Pour examiner un problème signalé par un club, il se donne un accès administrateur :

```bash
bin/gvvctl club monclub admin operateur
```

* Si le compte `operateur` n'existe pas dans le club, il est créé administrateur de toutes ses sections ; son email est demandé.
* S'il existe, seul son mot de passe est remplacé et le compte est débloqué. Ses droits et sa fiche de membre ne changent pas ; un avertissement signale un compte qui n'est pas administrateur.
* Le mot de passe est saisi deux fois sans écho. L'accès est inscrit dans `plateforme/logs/console.log`, avec l'identifiant.

Une fois connecté à l'adresse du club, la page **Se connecter en tant que** (`login_as`) donne la session d'un membre sans connaître son mot de passe, pour voir ce qu'il voit. Elle est dans la section **Développement & Tests** du tableau de bord, avec les autres outils de diagnostic (phpinfo, essais d'envoi et de paiement, vérifications de la base), tous ouverts à l'administrateur de chaque club. La session d'un autre administrateur ne peut pas être prise.

**Aucun secret dans l'environnement PHP du serveur.** phpinfo montre à l'administrateur de chaque club toutes les variables d'environnement du serveur, communes à tous les clubs. Les secrets d'un club sont dans son répertoire de configuration, ceux de la plateforme dans `plateforme/`.

La commande ne dépend que de l'accès à la base, inscrit dans la déclaration du club. Elle fonctionne donc aussi après la restauration d'une sauvegarde : une restauration remplace tous les comptes du club, y compris le premier administrateur créé à l'ajout, qui disparaît si la sauvegarde ne le contient pas.

Le compte créé est visible des administrateurs du club. Utilisez un identifiant explicite et supprimez-le après l'investigation (page des utilisateurs du club).

## 8. Comptes de test d'un club de recette

Pour passer les tests de non-régression sur un club hébergé, les comptes de test (`testadmin`, `asterix`, `panoramix`…, mot de passe `password`) se créent et se suppriment dans la base de ce club :

```bash
GVV_TENANT=essai bin/create_test_users.sh
GVV_TENANT=essai bin/delete_test_users.sh
```

Avec `GVV_TENANT`, les scripts lisent l'accès à la base dans la déclaration du club, et la création vérifie les connexions à l'adresse principale du club. Sans `GVV_TENANT`, ils utilisent `application/config/database.php` et http://gvv.net/, comme avant.

La création retrouve par leur nom les sections (Planeur, ULM, Avion, Général) et crée celles qui manquent : un club neuf n'a que la section Planeur. Elle crée aussi un compte de banque dans la section ULM s'il n'y en a pas. Les rôles viennent des migrations : s'il en manque un, le script s'arrête et demande de passer les migrations du club. La suppression retire les comptes, leurs fiches de membre et le solde de départ d'`assurancetourix` ; elle laisse les sections et le compte de banque.

Un club neuf ne contient aucun compte de test : le schéma initial n'a ni compte de connexion ni membre, et les comptes de test n'existent qu'après `create_test_users.sh`. Leurs mots de passe sont publics : ne les créez jamais dans le club d'une association.
