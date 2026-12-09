#!/bin/bash
# Fonctions communes aux scripts de sauvegarde hors-site
# (rclone_offsite_upload.sh, rclone_safe_retention.sh), chargées par :
#   . "$(dirname "$0")/rclone_common.sh"
# Variable attendue : LOG (fichier journal). Un nom sans « / » désigne un
# fichier du répertoire des sauvegardes du club.
# Variables facultatives : BACKUP_DIR (répertoire des sauvegardes, à la place
# de celui que donne GVV), GVV_PHP (exécutable PHP, défaut : php).

# Ajoute une ligne horodatée au journal.
log() {
    echo "$(date '+%F %T') - $*" >> "$LOG"
}

# Répertoire des sauvegardes du club : BACKUP_DIR, sinon celui que donne GVV
# (php index.php paths backups, selon application/config/paths.php).
# Code retour 1 et message de GVV sur la sortie d'erreur s'il ne peut répondre.
gvv_backups_dir() {
    if [ -n "${BACKUP_DIR:-}" ]; then
        echo "${BACKUP_DIR%/}"
        return 0
    fi
    local dir
    dir=$(cd "$(dirname "$0")/.." && "${GVV_PHP:-php}" index.php paths backups 2>&1)
    case "$dir" in
        /*) echo "$dir" ;;
        *) echo "${GVV_PHP:-php} index.php paths backups : $dir" >&2; return 1 ;;
    esac
}

# Journal désigné par son nom seul : dans le répertoire des sauvegardes. Si
# GVV ne peut pas le situer, le journal va dans le répertoire temporaire, avec
# la raison, pour que l'alerte soit quand même journalisée et signalée.
if [ "${LOG#*/}" = "$LOG" ]; then
    if GVV_BACKUPS=$(gvv_backups_dir 2>&1); then
        LOG="$GVV_BACKUPS/$LOG"
    else
        LOG="${TMPDIR:-/tmp}/$LOG"
        log "ALERTE : répertoire des sauvegardes inconnu ($GVV_BACKUPS), journal écrit dans $LOG"
    fi
fi
