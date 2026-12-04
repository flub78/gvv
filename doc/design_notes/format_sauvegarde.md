# Format des sauvegardes

*Statut : format 1 en vigueur ; format 2 de la sauvegarde de la base à concevoir définitivement avec le lot 5 du [plan multi-clubs](../plans/multitenant_plan.md) — 2026-11-30.*

Ce document est la référence du contenu des fichiers de sauvegarde de GVV et des règles que doit suivre toute restauration. Les documents suivants y renvoient au lieu de décrire le format eux-mêmes :

* [Backup.md](../features/Backup.md) : sauvegardes manuelles et automatiques ;
* [installation.md](../installation.md) : sauvegarde planifiée par script ;
* [17_sauvegarde_hors_site.md](../users/fr/17_sauvegarde_hors_site.md) et [sauvegarde_hors_site_design.md](sauvegarde_hors_site_design.md) : envoi hors site ;
* [multitenant_design.md](multitenant_design.md) : sauvegardes par club, clés, restitution d'un club.

GVV produit deux types de sauvegarde, restaurés séparément : la **base** et les **fichiers** (« médias », contenu de `uploads/`).

## 1. Sauvegarde de la base, format 1 (actuel)

| Élément | Valeur |
|---|---|
| Conteneur | archive zip |
| Contenu | un seul fichier, à la racine : le dump `mysqldump` complet de la base, extension `.sql` |
| Nom de l'archive | `<base>_backup_<club>_<AAAAMMJJ_HHMMSS>_migration_<niveau>.zip` (interface) ; `<base>_backup_<AAAAMMJJ_HHMMSS>_migration_<niveau>.zip` (`tools/autobackup.py`) |
| Nom du dump | celui de l'archive, extension `.sql` |
| Producteurs | `Database::backup2()` (téléchargement), `Database::backup_to_server()`, `tools/autobackup.py`, script d'[installation.md](../installation.md) |

Le niveau de migration figure dans le nom, pas dans l'archive. L'envoi hors site sélectionne les fichiers par le motif `*_backup_*_migration_*.zip`.

Restauration manuelle : `unzip -p <archive>.zip '*.sql' | mysql -u <utilisateur> -p <base>`.

## 2. Sauvegarde des fichiers

| Élément | Valeur |
|---|---|
| Conteneur | archive tar compressée par gzip (`.tar.gz`) |
| Contenu | le **contenu** de `uploads/`, chemins relatifs à `uploads/`, sans préfixe `uploads/` |
| Exclusions | `restore/`, `attachments_backup/`, `*.tmp`, `*.bak` |
| Nom | `gvv_<club>_media_<AAAA_MM_JJ>.tar.gz` (interface) ; `<préfixe>_backup_<AAAAMMJJ_HHMMSS>.tar.gz`, préfixe `media` par défaut (`tools/autobackup_media.py` et script d'[installation.md](../installation.md)). L'envoi hors site sélectionne `media_backup_*.tar.gz` |
| Producteurs | `admin/backup_media`, `tools/autobackup_media.py` |
| Restauration | `admin/restore_media_from_backup`, `admin/do_restore_media`, `bin/restore_media.sh` : extraction dans `uploads/`, en remplacement ou en fusion |

## 3. Chiffrement

Les deux types de sauvegarde peuvent être chiffrés. L'extension `.enc` est insérée avant l'extension du conteneur : `.enc.zip`, `.enc.tar.gz`.

| Élément | Valeur |
|---|---|
| Algorithme | `openssl enc -aes-256-cbc -pbkdf2 -salt` (paramètres par défaut d'OpenSSL pour PBKDF2) |
| Secret | phrase secrète saisie, ou `passphrase` de la configuration |
| Déchiffrement manuel | `openssl enc -d -aes-256-cbc -pbkdf2 -in <fichier>.enc.zip -out <fichier>.zip` (la phrase secrète est demandée) |

Le déchiffrement n'utilise que des outils standard : un club peut toujours relire ses sauvegardes hors de GVV.

Aujourd'hui, seules les sauvegardes faites depuis l'interface peuvent être chiffrées ; les sauvegardes automatiques ne le sont pas. Le chiffrement systématique par une clé propre au club est décrit dans [multitenant_design.md](multitenant_design.md) §10.

## 4. Règles de restauration

Ces règles s'appliquent à tout code qui restaure une sauvegarde, quel que soit le format.

1. **Aucune entrée ne sort du répertoire d'extraction.** Une archive dont une entrée a un chemin absolu, une lettre de lecteur, un segment `..` ou un octet nul est refusée en entier, avant toute écriture. Un répertoire de destination qui, par un lien symbolique, se trouve hors du répertoire d'extraction est refusé. Le refus est affiché à l'utilisateur.
2. **Rien n'est supprimé avant que l'archive soit validée.** La base n'est vidée qu'une fois le dump extrait et lisible.
3. **Le répertoire de travail est vidé après chaque restauration**, en succès comme en échec : archive copiée, archive déchiffrée, fichiers et sous-répertoires extraits. Il ne reste jamais de dump ni de configuration en clair sur le serveur.
4. **Le répertoire de travail n'est pas servi par le web.** Aujourd'hui `uploads/restore/`, protégé par la configuration du serveur web ; à terme le répertoire `tmp/restore/` du club, hors de la racine web ([multitenant_detailed_design.md](multitenant_detailed_design.md) §1.3).
5. **Les formats antérieurs restent restaurables** (EF37 du [PRD multi-clubs](../prds/multitenant_prd.md)).

État actuel :

* règle 1 : appliquée par la bibliothèque `Unzip` pour la base. Pour les fichiers, l'archive est lue avant toute extraction (`Restore_workdir::valider_tar()`) et refusée si elle contient un chemin absolu, une lettre de lecteur, un segment `..` ou un lien ;
* règle 2 : respectée pour la base et pour les fichiers : `uploads/` n'est vidé qu'après validation de l'archive, et sa copie de sécurité va dans le répertoire des sauvegardes ;
* règle 3 : respectée. `Restore_workdir` vide le répertoire de travail (`uploads/restore/` dans le lot 1) au début de chaque restauration, et à la fin de la requête quelle qu'en soit l'issue, y compris quand une erreur affichée la termine.

## 5. Sauvegarde de la base, format 2 (cible)

Le format 2 ajoute à l'archive la configuration du club et ses clés de données, pour qu'une sauvegarde restaurée seule donne un club qui fonctionne ([multitenant_design.md](multitenant_design.md) §5, EF44, EF45).

```
<nom de l'archive>.zip            même nom qu'au format 1
├── <nom de l'archive>.sql        le dump, seul fichier .sql, à la racine
├── manifeste.json                format, version de GVV, niveau de migration, club, date
└── config/                       répertoire de configuration du club
    ├── club.php, program.php, email.php, …
    └── cles_donnees.php          clés HelloAsso et Agenda
```

* **Compatibilité descendante.** Le dump reste le seul `.sql` à la racine. Une version de GVV qui ne connaît que le format 1, et la commande `unzip -p` du §1, restaurent donc la base d'une archive au format 2 ; elles ignorent la configuration.
* **Reconnaissance.** Une archive sans `manifeste.json` est au format 1 : la configuration en place est conservée. Un manifeste d'un format inconnu fait refuser l'archive.
* **Club d'origine.** Le manifeste indique l'identifiant du club sauvegardé, absent pour une instance qui n'en a pas (mode historique). Une archive restaurée l'est toujours dans le club actif, quel que soit ce club d'origine. Si le club d'origine diffère du club actif, ou n'est pas indiqué alors que le club actif a un identifiant, la restauration s'arrête après la validation de l'archive et demande une confirmation explicite qui nomme les deux clubs ; c'est le cas légitime du passage d'une instance indépendante à l'hébergement commun (EF33). Une instance sans identifiant ne fait pas cette vérification. Une archive au format 1 n'a pas de manifeste : son origine ne peut pas être vérifiée (EF46).
* **Liste fermée.** Seules sont extraites les entrées attendues : le dump, le manifeste, et dans `config/` les fichiers de configuration connus de la version de GVV. Toute autre entrée fait refuser l'archive. `club_plateforme.php`, qui définit le club sur la plateforme, n'est jamais restauré.
* **Ordre.** Validation de l'archive, extraction dans le répertoire de travail, restauration de la base, puis remplacement du répertoire de configuration, puis vidage du répertoire de travail.

La sauvegarde des fichiers ne change pas de format.

## 6. Écarts connus

* La sauvegarde des fichiers faite depuis l'interface n'a pas le même nom que celle des scripts (§2) : le motif de l'envoi hors site ne la retient pas.
