# Sauvegarde et restaurations

Il est possible de sauvegarder et restaurer la base de données.

Le contenu des fichiers de sauvegarde, leur chiffrement et les règles de restauration sont décrits dans [format_sauvegarde.md](../design_notes/format_sauvegarde.md).

La phrase secrète d'une sauvegarde chiffrée est transmise à `openssl` hors de la ligne de commande : elle n'apparaît pas dans la liste des processus du serveur. Le répertoire de travail d'une restauration est vidé au début et à la fin de chaque restauration, et une archive de fichiers est vérifiée avant que les fichiers en place ne soient remplacés.

Les sauvegardes sont écrites dans `backups/` sous la racine de GVV, ou dans le répertoire des sauvegardes du club quand `application/config/paths.php` existe (voir `paths.example.php`). Les scripts de sauvegarde automatique ci-dessous ne lisent pas `paths.php` : dans ce cas, indiquez-leur les répertoires par les variables d'environnement `BACKUP_DIR` et `UPLOADS_DIR`.

Attention une sauvegarde complète de l'environnement devrait également comprendre les fichiers de configurations, qui doivent être sauvegardés et restaurés à la main en copiant les arborescences sur un support externe. Les fichiers qui ont été chargés dans l'application (photo des pilotes, pièces jointes, etc) peuvent en revanche être sauvegardés automatiquement, voir "Sauvegarde des media" ci-dessous.

## Sauvegarde automatique

En plus des sauvegardes manuelles, il est possible de configurer une sauvegarde automatique de la base de données.

Il y a un script tools/autobackup.py qui fait cela. Il doit être installé dans une tâche cron.

Pour lister les tâches cron :

    crontab -l 


## Sauvegarde des media

Les fichiers déposés sont sous `uploads/` (ou dans le répertoire des fichiers du club quand `paths.php` existe).

Il y a des références dans la base de données sur les fichiers chargés.

Il y a un script tools/autobackup_media.py qui sauvegarde automatiquement le
répertoire uploads/ (hors sous-répertoire restore/) sous forme d'archive
tar.gz. Il fonctionne sur le même principe que tools/autobackup.py : il doit
être installé dans une tâche cron, et applique la même politique de
rétention (sauvegardes quotidiennes gardées 1 semaine, hebdomadaires 1 mois,
mensuelles 1 an). Il partage le répertoire backups/ et le journal
logfile.txt avec les sauvegardes de base de données.

Contrairement à la sauvegarde manuelle depuis l'interface d'administration
(bouton "Sauvegarder les médias"), ce script ne propose pas de chiffrement.

## Emplacements utilisés par les scripts

`tools/autobackup.py`, `tools/autobackup_media.py`, `bin/restore_media.sh` et
les scripts d'envoi hors site ne calculent pas où sont les fichiers : ils le
demandent à GVV, qui répond selon `application/config/paths.php` (fichiers
dans le code, ou sortis de la racine web) :

    php index.php paths backups     # répertoire des sauvegardes
    php index.php paths uploads     # fichiers déposés

Les variables `BACKUP_DIR` et `UPLOADS_DIR` restent prioritaires. La commande
démarre GVV, base comprise : si le `php` d'une tâche cron ne convient pas,
la variable `GVV_PHP` en désigne un autre (par exemple `/usr/bin/php8.4`).

Une tâche cron ne doit plus écrire elle-même dans `backups/` du code (par
exemple `>> /…/gvv/backups/media_backup_cron.log`) : une fois les fichiers
sortis de la racine web, ce répertoire ne doit plus contenir que sa
protection. Rediriger la sortie vers un journal hors du code, ou la
supprimer : les scripts tiennent leur propre journal (`logfile.txt`).

Les archives de fichiers contiennent le répertoire des fichiers déposés sans
son chemin : une archive faite avant le déplacement se restaure après, et
inversement.


## Problèmes liés à la sauvegarde

Les sauvegardes et restaurations peuvent être des opérations lourdes (relativement aux requêtes habituelles sur GVV) à la fois en mémoire, en taille de fichiers chargés et en CPU. Avec une base de données qui grossit on dépasse facilement les valeurs par défaut.




