# Conception : hébergement multi-clubs

*Statut : brouillon — 2026-11-28.*

PRD : [multitenant_prd.md](../prds/multitenant_prd.md). Les termes « instance indépendante », « instance historique », « club hébergé » et « opération serveur » sont définis dans son glossaire.

## 1. Principes

1. **Un seul chemin de code.** Chaque requête s'exécute avec un *contexte de club*, résolu avant le démarrage de CodeIgniter. Une instance indépendante est un contexte comme un autre, construit à partir des emplacements historiques. Le code de l'application ne sait pas s'il tourne en hébergement commun.
2. **Ce qui définit un club n'est pas dans ses données.** Adresses, accès à la base, statut, chemins et clé de session sont dans un fichier propre au club, hors de sa base et de ses sauvegardes. Ni une restauration ni un administrateur de club ne peut les modifier (EF13, EF14).
3. **L'isolation des bases repose sur MySQL.** Chaque club a son propre utilisateur MySQL, qui n'a de droits que sur sa base. Une sauvegarde piégée restaurée avec ces identifiants ne peut rien atteindre d'autre (EF13).
4. **Aucun fichier de club n'est servi directement par le web.** Les données sont hors de l'arborescence du code, et tout accès à un fichier passe par GVV (EF10).
5. **La plateforme de gestion des tenants n'est pas un club.** La console opérateur s'exécute dans un contexte « plateforme », sans base de club ni compte de club (EF16, EF18).
6. **Les clés appartiennent au club et voyagent avec ses données.** Les clés qui chiffrent des données du club sont incluses dans sa sauvegarde, de sorte qu'une sauvegarde restaurée seule donne un club qui fonctionne. Seule la clé de sauvegarde reste hors des sauvegardes, et l'administrateur du club peut la récupérer (§5, EF36, EF44).

Limite assumée : tous les clubs tournent sous un même utilisateur système, ce qu'impose un compte d'hébergement unique (PRD §8). Les clubs ne sont pas isolés au niveau du système, mais par GVV et par MySQL. Les principes 3 et 4 protègent contre une sauvegarde ou une URL piégée, pas contre une exécution de code : une exécution de code arbitraire dans un seul club permet de lire les fichiers de tous les clubs et de la plateforme, donc d'accéder à toutes les bases et à toutes les clés.

## 2. Vue d'ensemble

![Composants](diagrams/multitenant_composants.png)

*Conventions des diagrammes : [PlantUML dans GVV](../development/plantuml_conventions.md#composants).*

| Composant | Responsabilité |
|---|---|
| **Résolveur de club** | Avant CodeIgniter : trouve le club à partir de l'adresse (web) ou de `GVV_TENANT` (ligne de commande), redirige les adresses secondaires, refuse les adresses inconnues. |
| **Contexte de club** | Valeur immuable pour la requête : identifiant, adresse principale, accès à la base, clé de session, clé de sauvegarde, chemins de stockage et de configuration, type de contexte (club, plateforme, instance indépendante). Seule source de ces informations pour le reste du code. |
| **Registre des clubs** | Lecture et écriture des fichiers qui décrivent les clubs. Seuls la console et la ligne de commande y écrivent. |
| **Console opérateur** | Gestion des clubs et carte des migrations. Elle n'est disponible que dans le contexte plateforme. |
| **Orchestrateur multi-clubs** | Exécute une opération (migration, tâche planifiée, sauvegarde) pour un club ou pour tous, à raison d'un processus par club, et produit un compte rendu par club. |
| **Vérification de la base** | Contrôle la base fournie par l'opérateur pour un nouveau club : accessible, vide et réservée à ce club (§8). |

## 3. Organisation des données

```
<code GVV>/                     dépôt git, racine web
<racine de données>/            hors racine web
├── plateforme/
│   ├── plateforme.php          authentification opérateur, adresse de la console,
│   │                           destination des sauvegardes
│   ├── adresses.php            index adresse → club, régénéré par le registre
│   ├── historique/<club>/      comptes rendus des migrations
│   ├── sessions/               sessions de la console
│   ├── securite/               compteurs d'échecs de connexion
│   └── logs/                   dont le journal des connexions et actions de l'opérateur
└── clubs/<club>/
    ├── club_plateforme.php     adresses, adresse principale, statut, accès à la base,
    │                           clé de session, clé de sauvegarde, destination des sauvegardes
    ├── config/                 fichiers de configuration propres au club,
    │                           dont cles_donnees.php (§5)
    ├── uploads/
    ├── backups/
    ├── storage/
    ├── public/
    ├── tmp/
    └── logs/
```

L'emplacement de la racine de données est indiqué par un fichier non suivi par git, dans le code (`application/config/paths.php`, [conception détaillée](multitenant_detailed_design.md) §1.4). Si ce fichier est absent, GVV fonctionne en instance indépendante, avec les emplacements historiques (EF32). Le détail des répertoires d'un club est donné en conception détaillée §1.3.

Sur Hestia, la racine de données doit se trouver dans un chemin autorisé par l'`open_basedir` du pool PHP, par exemple `/home/<compte>/web/<domaine>/private/`.

## 4. Résolution d'une requête

![Résolution](diagrams/multitenant_resolution.png)

*Conventions des diagrammes : [PlantUML dans GVV](../development/plantuml_conventions.md#activité).*

* **Liste blanche.** L'en-tête `Host` n'est utilisé que pour être cherché dans l'index des adresses, et n'est jamais recopié dans une URL (EF8). L'index est un tableau PHP lu par `include`, ce qui n'ajoute aucune requête à la base (ENF1).
* **Adresse principale.** `base_url` est l'adresse principale du club, prise dans le contexte, y compris en ligne de commande (EF2). Toute adresse secondaire est redirigée par une 301 avant le démarrage de CodeIgniter (EF5).
* **Jamais de repli.** Un index des adresses absent ou en retard sur la déclaration du club est une erreur de configuration : la requête n'est jamais servie pour un autre club.
* **Club désactivé.** Son adresse affiche une page d'indisponibilité, sans donnée du club. Les commandes restent possibles pour l'opérateur, qui doit pouvoir faire la dernière sauvegarde avant le retrait (§8).
* **Ligne de commande.** `GVV_TENANT` est validé contre les déclarations de la plateforme. Sur une instance indépendante, il ne peut désigner que le club de l'instance.
* **Session.** Les cookies sont limités à l'adresse exacte, sans `cookie_domain` partagé. La clé de session est propre au club, et les sessions sont stockées dans la base du club (EF11).
* **Adresses qui ne viennent pas de `base_url`.** Elles sont à remplacer par l'adresse principale du contexte : la valeur de repli sur `HTTP_HOST` de `compta.php`, et `DX_website_name` de `dx_auth.php`, une adresse écrite en dur reprise dans les emails d'activation de compte.

## 5. Configuration propre au club

Les fichiers de configuration d'un club (`club.php`, `program.php`, `email.php`, `google.php`, `helloasso*.php`, `agenda_google.php`, `gvv_config.php`, `dx_auth.php`, `newsletter.php`, `cles_donnees.php`) sont lus dans `application/config/`, puis dans `clubs/<club>/config/`, dont chaque valeur remplace celle du fichier commun : un club n'a dans son répertoire que ce qu'il a personnalisé, et une valeur ajoutée au fichier commun par une nouvelle version vaut pour tous les clubs qui ne l'ont pas changée. Toute écriture se fait dans le répertoire du club (EF12). `config.php` et `database.php`, lus par CodeIgniter avant tout le reste, prennent leurs valeurs propres au club dans le contexte. Les fichiers suivis par git ne gardent que des valeurs communes.

Tout accès à un fichier de configuration passe par le répertoire de configuration du contexte, y compris quand le code lit ou écrit le fichier directement au lieu de passer par le chargement de CodeIgniter (`Secret_box` et sa clé, clé HelloAsso de `paiements_en_ligne_model`). Une clé de chiffrement n'est lue que dans le répertoire du club, jamais dans le fichier commun, qui la donnerait à tous les clubs. Il en va de même des identifiants d'envoi d'emails et de SMS (compte SMTP, clé et expéditeur SMS) : un club qui ne les a pas réglés n'envoie pas, au lieu d'envoyer avec le compte d'un autre ; des clubs qui partagent un compte y reportent chacun les mêmes identifiants. Chaque club décide aussi de coupler ou non son agenda à Google : les identifiants Google (`google.php`, et ceux de la synchronisation de l'agenda dans `program.php`) et les secrets de déclenchement des tâches planifiées sont propres au club. Cette liste des réglages propres au club vaut pour toutes les lectures : chargement de CodeIgniter, configuration des bibliothèques (`email`), page Configuration. L'administrateur du club règle ses comptes d'envoi dans l'onglet Messagerie. Une variable d'environnement est commune à tous les clubs d'un serveur : aucune n'est lue en hébergement commun pour un réglage propre au club. Le paiement en ligne HelloAsso n'en a pas besoin : ses identifiants sont dans la base du club, ses adresses de retour dérivent de l'adresse principale, et sa clé de chiffrement est dans le répertoire de configuration du club ; `GVV_HELLOASSO_CRYPTO_KEY` et les variables de `helloasso.php`, qui ne servent qu'à l'essai d'intégration, restent propres aux instances indépendantes. L'administrateur de chaque club voit phpinfo, donc tout l'environnement PHP du serveur : aucun secret ne doit y figurer en hébergement commun.

La configuration unifiée ([configuration_unifiee_design.md](configuration_unifiee_design.md)) écrit ses paramètres stockés dans des fichiers dans le répertoire de configuration du contexte, ce qui ne demande aucun changement de son modèle.

**La configuration fait partie des sauvegardes.** La sauvegarde de la base est une archive qui contient le dump et tout le répertoire de configuration du club, et la restauration remet les deux ensemble (EF45). `club_plateforme.php`, qui définit le club sur la plateforme, n'en fait pas partie (EF14). Une sauvegarde plus ancienne, sans configuration, est restaurée en laissant la configuration en place. Le contenu de l'archive (format 2) et les règles de restauration sont décrits dans [format_sauvegarde.md](format_sauvegarde.md) §4 et §5 : liste fermée d'entrées, manifeste, confirmation explicite avant de restaurer la sauvegarde d'un autre club (EF46), extraction dans le répertoire `tmp/` du club, hors de la racine web, et vidage de ce répertoire après chaque restauration, y compris en cas d'échec.

### Clés du club

Un club a quatre clés. Il est propriétaire de toutes celles qui protègent ses données, quel que soit son nombre de sections.

| Clé | Protège | Rangement | Dans les sauvegardes | Accès de l'administrateur du club |
|---|---|---|---|---|
| Clé HelloAsso | secrets de paiement en ligne de toutes les sections, chiffrés en base | `cles_donnees.php` | oui | par la sauvegarde |
| Clé Agenda (`Secret_box`) | jetons Google chiffrés en base | `cles_donnees.php` | oui | par la sauvegarde |
| Clé de sauvegarde | sauvegardes de base et de fichiers | `club_plateforme.php` ; instance indépendante : `application/config/backup_key.php` | non, elle les chiffre | consultation et téléchargement |
| Clé de session | sessions et cookies | `club_plateforme.php` ; instance indépendante : `config.php` | non, aucune donnée n'en dépend | aucun |

* **Clés de données.** Elles sont dans un fichier du club et jamais dans une table : une fuite de la base seule ne livre pas les clés des secrets qu'elle contient. `cles_donnees.php` est dans le répertoire de configuration, donc dans l'archive de sauvegarde de la base : les données restaurées sont lisibles sur n'importe quel serveur (EF44). Une sauvegarde plus ancienne, sans ce fichier, est restaurée avec les clés déjà en place (EF37). Restaurer ces clés ne change pas ce qui définit le club sur la plateforme (EF14) : une sauvegarde piégée ne remplace que les clés de ce même club.
* **Clé de sauvegarde.** Un écran réservé à l'administrateur du club l'affiche et la télécharge, après nouvelle saisie de son mot de passe ; chaque accès est journalisé. Ni cet écran ni une restauration ne peut la modifier. Son renouvellement se fait en ligne de commande, par l'opérateur (EF36).

## 6. Répertoires de travail hors de l'arborescence web

Les répertoires dans lesquels GVV écrit (fichiers déposés, sauvegardes, journaux, fichiers de travail, temporaires, images propres au club) sortent de la racine web vers `clubs/<club>/` (§3). Une classe de stockage, seule à connaître l'arborescence, construit tous les chemins à partir du contexte. Sans `paths.php`, elle produit les emplacements historiques. Les références enregistrées en base deviennent relatives au type de fichier, et tout fichier est servi par un contrôleur qui vérifie les droits (EF10). La migration se fait en cinq phases, dont seule la quatrième déplace des fichiers ; elle s'applique aussi aux instances indépendantes (EF38).

Situation actuelle, gains de sécurité, arborescence cible, mécanisme, exemples, phases de migration et tests : [conception détaillée, §1](multitenant_detailed_design.md#1-répertoires-de-travail-hors-de-larborescence-web).

## 7. Console opérateur et contexte plateforme

* La console est servie sur une adresse dédiée déclarée dans `plateforme.php`. Cette adresse n'est celle d'aucun club. Elle s'ajoute au même site web que les clubs, comme une adresse de club : c'est le résolveur, et non un site distinct, qui la reconnaît et donne le contexte plateforme.
* La liste des chargements automatiques dépend du type de contexte. Dans le contexte plateforme, ceux qui sont propres aux clubs (base, session de club, DX_Auth, modèle des membres) ne sont pas faits. La console a sa propre authentification et sa propre session, stockée dans `plateforme/sessions/`.
* La console ne dépend donc d'aucune table de club. Si elle reposait sur les sessions ou les utilisateurs d'un club, un administrateur de ce club pourrait s'en ouvrir l'accès en restaurant une base modifiée (EF18).
* Il n'y a pas de statut de développeur : l'administrateur du club, qui pourrait l'obtenir en prenant la session d'un développeur, a les outils de diagnostic (phpinfo, essais d'envoi et de paiement, prise de session d'un membre, vérifications de la base) et les corrections des données du club, en instance comme en hébergement commun (EF16).
* Les outils qui écrivent hors de la base du club (génération et extraction de la base de test, anonymisation de toute la base, couverture et tableau de bord des tests, import OpenFlyers) sont absents des contextes club en hébergement commun. C'est le type de contexte qui les retire, quelle que soit la configuration du club. En instance indépendante, ils sont réservés à l'administrateur du club.
* **Intervention dans un club (EF47).** La commande `plateforme club <id> admin <identifiant>` se connecte à la base du club avec les accès de sa déclaration et y écrit directement l'empreinte DX_Auth du mot de passe. Elle ne dépend donc d'aucun compte du club, et reste utilisable après une restauration. Un compte existant garde ses droits : seuls son mot de passe et son blocage changent. L'opérateur passe ensuite par la prise de session d'un membre, réservée aux administrateurs du club.
* L'installeur web (`install/`) est servi sans passer par `index.php`, donc sans résolution du club, et il écrit dans `application/config/`. Il refuse de fonctionner dès qu'une racine de données existe ; la création d'un club passe par la console ou la ligne de commande.

**Accès à la console (EF18).** Le contexte plateforme n'a ni base d'utilisateurs, ni messagerie, ni système d'authentification de club. Tout ce qui protège la console est donc dans le répertoire de la plateforme, et deux barrières indépendantes s'empilent :

| Barrière | Portée | Mécanisme |
|---|---|---|
| Serveur web | facultative | Un site web distinct pour l'adresse de la console, seulement s'il est utile au serveur, restreint l'accès : liste d'adresses IP autorisées ou authentification basique (§12). Elle ne dépend pas de PHP. |
| Console | obligatoire | Mot de passe de l'opérateur, vérifié par GVV. |

* **Compte.** Un seul opérateur. L'empreinte du mot de passe (`password_hash`) est dans `plateforme.php`. Des comptes nommés pourront être ajoutés avec l'auto-inscription, quand plusieurs personnes administreront la plateforme.
* **Mot de passe.** Il se définit, se change et se réinitialise uniquement par `php index.php plateforme mot_de_passe`, exécutée sur le serveur. La console n'offre aucun écran de récupération : l'accès au serveur est la preuve d'identité.
* **Essais répétés.** Les échecs sont comptés par adresse IP dans `plateforme/securite/`. Au-delà d'un seuil, les tentatives sont refusées pendant un délai croissant, et l'écran de connexion indique que l'accès est temporairement bloqué. Le décompte n'est pas en base, une restauration ne peut donc pas le remettre à zéro.
* **Session.** Cookie au nom distinct de celui des clubs, sans attribut `Domain` (il n'est envoyé qu'à l'adresse de la console), avec `Secure`, `HttpOnly` et `SameSite=Strict`. Identifiant régénéré à la connexion. Expiration après inactivité et durée maximale. Un cookie posé par un club sur un domaine parent n'est jamais pris pour une session de console.
* **Requêtes forgées.** Toute action qui modifie un état (ajout, réinitialisation, retrait, migration, changement d'adresse) est faite en POST, avec un jeton lié à la session. Les actions irréversibles demandent en plus une confirmation explicite (EF20).
* **Journal.** Les connexions, les échecs et chaque action de l'opérateur (date, adresse IP, action, club concerné, résultat) sont écrits dans `plateforme/logs/`. La console les affiche.

Limite : tous les clubs tournent sous le même utilisateur PHP (§1). Une exécution de code arbitraire dans un club permettrait de lire `plateforme.php`, donc l'empreinte du mot de passe. La barrière du serveur web, qui ne dépend pas de PHP, garde alors son effet sur l'accès à la console. Un second facteur (TOTP) n'apporterait rien contre ce scénario, puisque son secret serait dans le même fichier. Il est reporté à l'auto-inscription.

## 8. Ajout, réinitialisation et retrait d'un club

GVV ne crée ni ne supprime les bases de données. L'opérateur crée la base d'un club et son utilisateur avec les outils de son serveur : le panneau d'hébergement (Hestia, la référence), ou MySQL / MariaDB à la main. Il indique leurs accès à l'ajout du club. La plateforme ne détient ainsi aucun secret capable de créer ou de supprimer des bases, et le panneau reste maître de ce qui existe sur le serveur (quotas, sauvegardes, suppression).

**Base fournie.** Avant tout usage, la base est vérifiée, quelle que soit la façon dont elle a été créée :

* la connexion fonctionne avec les accès indiqués ;
* son utilisateur ne voit aucune autre base : une base partagée avec un autre club, ou un compte trop puissant, romprait l'isolation (§5) ;
* elle est vide : le schéma initial n'écrase rien.

**Ajout d'un club (EF19).**

![Ajout d'un club](diagrams/multitenant_ajout_club.png)

*Conventions des diagrammes : [PlantUML dans GVV](../development/plantuml_conventions.md#séquence).*

* **Base initiale.** Comme l'installeur, la création charge le schéma initial (`install/gvv_init.sql`), tenu au niveau des migrations du code par un test. Si son niveau n'est pas celui que le code attend, la création est refusée : un club ne démarre jamais sur une base à migrer.
* **Premier administrateur.** Comme dans l'installeur, l'opérateur saisit son identifiant, son email et son mot de passe, et les lui transmet. Aucun compte n'est attribué à la première personne qui se connecte : entre l'ouverture de l'adresse et cette connexion, n'importe qui pourrait prendre le club.
* **Configuration et clés.** Le répertoire de configuration du club ne reçoit que ce qui lui est propre : son identité (sigle, nom, et le nom comme titre de l'application), ses clés et ses secrets (phrase de chiffrement des fichiers, secrets de déclenchement des tâches planifiées), générés (§5). L'ajout est refusé tant que les fichiers communs contiennent des réglages propres à un club, dont le nouveau club hériterait (§11). Le reste vient des fichiers communs, comme pour tout club hébergé : une copie complète des modèles figerait chaque club sur les valeurs du jour de sa création. La clé de sauvegarde est affichée une fois à l'opérateur (§10).
* **Échec en cours d'ajout.** Ce qui a été créé est défait : tables chargées dans la base fournie, qui redevient vide, et répertoire du club. Rien n'est déclaré ; l'opérateur peut recommencer avec la même base.

**Réinitialisation de la base d'un club (EF48).** La base du club repart de l'état qu'elle avait juste après l'ajout, sans rien changer d'autre : la déclaration (statut, adresses, accès à la base), la configuration propre, les clés et les fichiers du club restent en place. L'opérateur confirme en ressaisissant l'identifiant du club et saisit le nouveau premier administrateur. La séquence est celle de l'ajout pour sa partie base : connexion avec les accès de la déclaration, base vidée, schéma initial chargé (refusé s'il n'est pas au niveau du code), comptes du schéma initial retirés, premier administrateur créé. Les sessions des membres, rangées en base, disparaissent avec elle.

Aucune sauvegarde n'est faite : l'opération sert surtout aux clubs de recette et aux bases qu'une restauration a laissées inutilisables, où il n'y a rien à garder. L'opérateur qui veut garder les données fait une sauvegarde avant. Les fichiers du club (documents, photos, pièces jointes) restent, sans les lignes de la base qui les décrivaient. Un échec après le vidage laisse une base vide ou incomplète, ce qui est annoncé ; relancer la réinitialisation la remet en état, puisqu'elle commence par vider la base.

**Retrait d'un club (EF20, EF31).** En deux temps, depuis la console ou en ligne de commande.

1. **Préparation.** Le club est désactivé : son adresse ne répond plus. Puis son archive de remise est produite dans `plateforme/remises/`, hors de la racine web, lisible du seul serveur et de ses administrateurs. Elle contient ce qui permet au club de réinstaller une instance indépendante ailleurs, ou de reprendre ses données dans un autre système :
   * un dump complet de sa base, fait avec les accès de sa déclaration ;
   * ses répertoires `config/` (dont ses clés de données), `uploads/`, `backups/` (ses sauvegardes conservées sur le serveur), `storage/` et `public/` ; ni ses journaux, ni ses fichiers temporaires, ni sa déclaration sur la plateforme ;
   * un manifeste et une notice : version de GVV et niveau de sa base, pour installer une version compatible ; réinstallation ; déchiffrement des sauvegardes chiffrées avec `openssl`, et des secrets chiffrés en base avec PHP seul, hors de GVV. `openssl enc` ne connaît ni AES-GCM (secrets HelloAsso) ni sodium (jetons de l'agenda) : la notice donne pour chacun une commande `php -r` qui n'utilise que les extensions standard.

   L'archive contient les données du club en clair. Les archives de remise sont un type de fichiers propre à la plateforme (`remises`), qu'aucun club n'atteint ; la console les envoie par le service commun d'envoi de fichiers. L'opérateur supprime une archive une fois remise, en le confirmant.
2. **Suppression**, sur confirmation explicite de l'opérateur, qui ressaisit l'identifiant du club. Elle n'est possible que pour un club désactivé dont une archive de remise existe, et seulement si tous ses fichiers peuvent être supprimés par le serveur : sinon elle est refusée en nommant les répertoires en cause, sans rien toucher. La déclaration est retirée et l'index réécrit sous le verrou du registre, avant la suppression du répertoire : si l'index ne peut pas être écrit, rien n'est supprimé. Les archives de remise sont gardées. GVV indique à l'opérateur la base et l'utilisateur à supprimer avec les outils de son serveur.

La remise des sauvegardes hors site et de la clé de sauvegarde du club s'ajoute à l'archive avec les sauvegardes par club (§10, lot 5 du plan) ; la suppression du dossier hors site, sur confirmation, aussi.

## 9. Migrations multi-clubs

* **Un processus par club.** L'orchestrateur lance la migration de chaque club dans un processus séparé (`GVV_TENANT=<club>`). Une erreur fatale, ou une base dans un état inattendu, n'arrête donc que ce club (EF23).
* **État initial.** Il est lu avant toute action : le niveau de chaque base (table `migrations`) comparé au niveau attendu par le code (EF22).
* **Détection d'erreur à chaque requête.** Aujourd'hui, `MY_Migration` ne contrôle l'erreur SQL qu'après la dernière requête d'une migration. La détection doit porter sur chaque requête. Une migration qui échoue après avoir modifié la base est marquée « appliquée en partie », car MySQL n'annule pas les changements de structure (EF24).
* **Compte rendu par club** : niveau initial, migrations appliquées, migration et requête en échec, code et message MySQL, niveau final. Il est écrit dans `plateforme/historique/<club>/`, hors de la base du club (EF25). La console et la ligne de commande affichent le même compte rendu. Le code de retour est non nul si un club n'a pas atteint le niveau attendu (EF26).

## 10. Tâches planifiées et sauvegardes

* Chaque tâche planifiée a une seule entrée cron, qui passe par l'orchestrateur pour tous les clubs actifs. Chaque club est traité dans son propre processus avec `GVV_TENANT` (EF3).
* Les sauvegardes de base et de fichiers sont produites par club, avec les identifiants et les chemins du club. L'envoi hors site prend la destination dans `club_plateforme.php`. Par défaut, c'est le compte distant rclone commun et le dossier `<racine distante>/<club>/{database,media}` (EF29). La rétention et la surveillance (deux contrôles Healthchecks par club) s'appliquent par dossier (EF30).

**Chiffrement par club (EF35 à EF37).** Aujourd'hui, seule la sauvegarde manuelle depuis l'interface peut être chiffrée, avec une phrase secrète saisie ou la `passphrase` de la configuration. Les sauvegardes automatiques (`tools/autobackup.py`, `tools/autobackup_media.py`) et leur envoi hors site par rclone ne le sont pas.

* Chaque club a une clé de sauvegarde, rangée comme indiqué au §5. Pour une instance indépendante, `application/config/backup_key.php` n'est pas suivi par git, il est en lecture seule pour le serveur web et ignoré par les écrans de configuration. La clé n'est donc ni dans la base, ni dans les sauvegardes, ni modifiable depuis GVV ; l'administrateur du club peut la consulter et la télécharger (EF36).
* La sauvegarde de la base contient la configuration du club, dont ses clés de données (§5, EF44, EF45).
* Les sauvegardes automatiques de base et de fichiers sont chiffrées avant d'être écrites dans `backups/`. L'envoi hors site ne transporte donc que des fichiers chiffrés.
* Le chiffrement réutilise `encrypt_file()` (AES-256-CBC, PBKDF2) en passant la clé par un descripteur ou une variable d'environnement, et non plus sur la ligne de commande d'`openssl`, où elle est visible dans la liste des processus.
* La restauration suit les règles de [format_sauvegarde.md](format_sauvegarde.md) §4 : aucune entrée d'archive ne sort du répertoire d'extraction, et il ne reste ni dump ni configuration en clair après la restauration. Une archive piégée ne peut donc rien écrire hors du club (EF13).
* La restauration déchiffre avec la clé du club. Elle accepte toujours les sauvegardes non chiffrées et celles chiffrées avec une phrase secrète saisie (EF37). Pour une sauvegarde venant d'un autre serveur (EF33), l'opérateur ou l'administrateur du club fournit la clé de sauvegarde d'origine ; les clés de données viennent de l'archive.
* La création d'un club génère sa clé et l'affiche une fois à l'opérateur, qui la conserve hors du serveur. La console signale les clubs dont la clé n'a pas été confirmée comme conservée.

## 11. Conversion d'une instance indépendante (CU8)

Elle se fait par un script, sans toucher à la base :

1. créer la racine de données et `plateforme.php` ;
2. si l'instance utilise encore les emplacements historiques, déplacer ses fichiers par le script de la conception détaillée §1.6 ; sinon, ils sont déjà dans `clubs/<club>/` ;
3. écrire `club_plateforme.php` à partir de `database.php`, de `config.php` et de `backup_key.php` actuels (l'adresse actuelle devient l'adresse principale), reprendre les clés HelloAsso et Agenda existantes dans `cles_donnees.php`, de sorte que les données déjà chiffrées restent lisibles, ranger dans le répertoire du club les réglages qui lui sont propres restés dans les fichiers communs (identité, titre, phrase de chiffrement, comptes d'envoi, secrets), signalés par `gvvctl info`, puis retirer la clé `club` de `paths.php` ;
4. déclarer les nouvelles adresses dans le registre et sur le serveur web ;
5. déplacer à la main les sauvegardes hors site existantes dans le dossier du club (pour Abbeville : de `gdrive:GVV_backups/{database,media}/` vers `gdrive:GVV_backups/abbeville/{database,media}/`), puis vérifier que la rétention et la surveillance portent sur ce dossier (EF34).

Le club d'origine n'a ensuite aucun statut particulier : c'est un club hébergé comme les autres.

## 12. Déploiement

| Besoin | Hestia (référence) | Serveur Linux sans panneau |
|---|---|---|
| Plusieurs adresses vers le même code | Alias du domaine web de la plateforme | `server_name` multiples du vhost |
| Certificats | Let's Encrypt par adresse, via Hestia | certbot par adresse |
| Restriction facultative de l'adresse de la console (§7) | Domaine web distinct avec modèle nginx personnalisé (`allow`/`deny` ou `auth_basic`) | Bloc `server` dédié avec `allow`/`deny` ou `auth_basic` |
| Base et utilisateur de chaque club | Créés et supprimés dans le panneau (Bases de données) | Créés et supprimés à la main, avec un compte d'administration MySQL / MariaDB |
| Tâches planifiées | Cron du compte Hestia | Cron de l'utilisateur du service |

Un certificat commun à plusieurs alias ne se renouvelle pas si le DNS de l'un d'eux est faux. Cette contrainte est acceptable tant que l'opérateur maîtrise tous les DNS. Un certificat wildcard, validé par DNS-01, deviendra nécessaire avec l'auto-inscription.

## 13. Préparation de l'auto-inscription

L'auto-inscription demandera de créer les bases sans l'opérateur : un provisionneur (API Hestia, ou compte MySQL limité) s'ajoutera alors avant la vérification de la base, dans la même séquence que l'ajout par l'opérateur. Le formulaire public d'inscription n'y aura jamais accès. Il déposera une demande dans le répertoire de la plateforme. Un traitement en ligne de commande, seul détenteur du secret de provisionnement, l'exécutera après confirmation du paiement.

## 14. Opérations serveur

Une opération serveur (EF39 à EF43) est une action sur le serveur qu'une version de GVV propose sans l'imposer. La première est le déplacement des fichiers hors de la racine web (conception détaillée §1.6, phase 4).

**Pourquoi pas une migration de base sans changement de schéma.** Une migration de ce type pourrait annoncer l'opération, mais elle ne convient pas pour en suivre l'état :

* l'état appartient au serveur, pas à la base. Une base restaurée sur un autre serveur, ou transférée vers un club hébergé (CU7), indiquerait « faite » à tort (EF42) ;
* en hébergement commun, certaines opérations portent sur la plateforme entière et non sur la base d'un club ;
* les migrations s'appliquent automatiquement, alors qu'une opération serveur demande un shell, des droits sur les répertoires et souvent une fenêtre de maintenance. GVV ne l'exécute jamais depuis le web.

Les opérations serveur sont donc un registre parallèle aux migrations. Elles s'affichent au même endroit que l'état des migrations, mais leur état est **constaté** sur le serveur et jamais enregistré.

**Description d'une opération.** Un fichier par opération dans `application/operations/`, numéroté comme les migrations (`001_stockage_hors_racine_web.php`). Il fournit :

| Élément | Exemple pour `001_stockage_hors_racine_web` |
|---|---|
| Titre et explication | « Sortir les fichiers de la racine web » ; ce qui change ; lien vers la documentation |
| Nature | sécurité |
| Portée | instance (indépendante) ou plateforme |
| Proposée à partir du niveau de migration | le niveau de la phase 3 (conception détaillée §1.6), qui la rend possible |
| Commande exacte, complétée avec les valeurs de l'instance | `php bin/gvv_storage_move.php --root=/var/lib/gvv --club=abbeville` |
| Commande d'annulation (EF43) | la même avec `--rollback` |
| Contrôle « faite ? » | `paths.php` existe, sa racine existe hors du code et de la racine web, et `uploads/` et `backups/` du code ne contiennent plus que leurs fichiers de protection (`.htaccess`, suivis par git) |

Le contrôle ne lit que l'état réel du serveur. Une opération faite à la main est donc reconnue comme faite, et une restauration de base ne change rien à son état (EF42).

**Signalement (EF41).**

* Instance indépendante : une alerte Bootstrap refermable sur les pages d'administration liste les opérations à faire, avec leur commande. Une opération de sécurité est marquée comme telle. Refermer l'alerte la masque pour la session seulement : elle revient tant que l'opération n'est pas faite.
* Hébergement commun : la console de l'opérateur affiche les opérations à côté de la carte des migrations.
* Ligne de commande : `php index.php operations` liste les opérations à faire. Son code de retour est non nul s'il en reste une de sécurité, ce qui permet à `update_gvv.sh` et au déploiement Ansible de l'afficher après chaque mise à jour.

**Fonctionnement sans l'opération (EF40).** Tout le code fonctionne dans les deux états. Pour le stockage, le mode historique de `Gvv_storage` donne les chemins actuels (conception détaillée §1.4). Une opération dont l'absence empêcherait GVV de fonctionner ne serait pas une opération serveur mais un prérequis d'installation.

**Tests.** Pour chaque opération : le contrôle répond « non faite » puis « faite » sur une arborescence de test temporaire, avant et après l'exécution de la commande, puis de nouveau « non faite » après l'annulation. Un test vérifie aussi que l'application fonctionne dans les deux états (conception détaillée §1.7).
