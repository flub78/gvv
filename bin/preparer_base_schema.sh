#!/bin/bash
#
# Prépare la base de travail du schéma initial (doc/plans/schema_initial_plan.md,
# étape 0) : base dédiée, utilisateur MySQL qui n'a de droits que sur elle, et
# fichier de paramètres application/config/schema_db.php (non suivi par git,
# droits 0600).
#
# À lancer une fois par poste, avec un compte d'administration MySQL :
#   bin/preparer_base_schema.sh                     # mysql -u root -p (mot de passe demandé)
#   MYSQL_ADMIN="sudo mysql" bin/preparer_base_schema.sh
#
# Relancer le script est sans danger : la base et l'utilisateur sont gardés,
# le mot de passe de schema_db.php est réutilisé, rien n'est effacé.
#
# Options :
#   --database=<nom>   base de travail (défaut : gvv_schema)
#   --user=<nom>       utilisateur MySQL (défaut : gvv_schema)
#   --host=<hôte>      serveur MySQL (défaut : localhost)
#   --dry-run          affiche ce qui serait fait, mot de passe masqué ;
#                      ni MySQL ni fichier touchés
#
# Le mot de passe ne passe jamais sur une ligne de commande : les ordres SQL
# sont envoyés sur l'entrée standard du client MySQL.

set -euo pipefail

RACINE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FICHIER="$RACINE/application/config/schema_db.php"
DB_NAME=gvv_schema
DB_USER=gvv_schema
DB_HOST=localhost
DRY_RUN=0

for arg in "$@"; do
    case "$arg" in
        --database=*) DB_NAME="${arg#*=}" ;;
        --user=*)     DB_USER="${arg#*=}" ;;
        --host=*)     DB_HOST="${arg#*=}" ;;
        --dry-run)    DRY_RUN=1 ;;
        -h|--help)    sed -n '2,25p' "$0" | sed 's/^# \{0,1\}//'; exit 0 ;;
        *) echo "Option inconnue : $arg" >&2; exit 2 ;;
    esac
done

for valeur in "$DB_NAME" "$DB_USER"; do
    if ! [[ "$valeur" =~ ^[a-z0-9_]+$ ]]; then
        echo "Erreur : nom invalide « $valeur » (lettres minuscules, chiffres, _)." >&2
        exit 2
    fi
done
if ! [[ "$DB_HOST" =~ ^[A-Za-z0-9._-]+$ ]]; then
    echo "Erreur : hôte invalide « $DB_HOST »." >&2
    exit 2
fi

# Jamais la base de développement : la génération vide la base de travail.
DB_DEV=""
if [ -f "$RACINE/application/config/database.php" ]; then
    DB_DEV=$(sed -n "s/^[[:space:]]*\$db\['default'\]\['database'\][[:space:]]*=[[:space:]]*'\([^']*\)'[[:space:]]*;.*/\1/p" \
        "$RACINE/application/config/database.php" | head -1)
fi
if [ -n "$DB_DEV" ] && [ "$DB_NAME" = "$DB_DEV" ]; then
    echo "Erreur : $DB_NAME est la base de développement ; la base de travail doit être distincte." >&2
    exit 1
fi

# Mot de passe : celui de schema_db.php s'il existe, sinon tiré au hasard.
PASSWORD=""
if [ -f "$FICHIER" ]; then
    PASSWORD=$(php -r 'error_reporting(0); $c = include $argv[1]; echo is_array($c) && isset($c["password"]) ? $c["password"] : "";' "$FICHIER")
fi
NOUVEAU=0
if [ -z "$PASSWORD" ]; then
    PASSWORD=$(openssl rand -hex 24)
    NOUVEAU=1
fi
if ! [[ "$PASSWORD" =~ ^[A-Za-z0-9._-]+$ ]]; then
    echo "Erreur : le mot de passe de $FICHIER contient des caractères que ce script ne sait pas transmettre ; videz-le pour en tirer un nouveau." >&2
    exit 1
fi

# Compte vu par MySQL : localhost pour une connexion locale.
HOTE_COMPTE=localhost
if [ "$DB_HOST" != "localhost" ] && [ "$DB_HOST" != "127.0.0.1" ]; then
    HOTE_COMPTE='%'
fi

sql() {
    local mdp="$1"
    cat <<SQL
CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
CREATE USER IF NOT EXISTS '$DB_USER'@'$HOTE_COMPTE' IDENTIFIED BY '$mdp';
ALTER USER '$DB_USER'@'$HOTE_COMPTE' IDENTIFIED BY '$mdp';
GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'$HOTE_COMPTE';
FLUSH PRIVILEGES;
SQL
}

if [ "$DRY_RUN" = 1 ]; then
    echo "Simulation : rien n'est modifié."
    echo "Ordres SQL envoyés au compte d'administration MySQL :"
    sql '********'
    if [ "$NOUVEAU" = 1 ]; then
        echo "Fichier écrit : $FICHIER (droits 0600, nouveau mot de passe tiré au hasard)"
    else
        echo "Fichier gardé : $FICHIER (mot de passe réutilisé)"
    fi
    exit 0
fi

ADMIN="${MYSQL_ADMIN:-mysql -u root -p}"
echo "Création de la base $DB_NAME et de l'utilisateur $DB_USER ($ADMIN)…"
sql "$PASSWORD" | $ADMIN

if [ "$NOUVEAU" = 1 ]; then
    ( umask 077
      cat > "$FICHIER" <<PHP
<?php
// Base de travail du schéma initial : généré par bin/preparer_base_schema.sh.
// Ne pas committer (voir schema_db.example.php).
return array(
    'hostname' => '$DB_HOST',
    'username' => '$DB_USER',
    'password' => '$PASSWORD',
    'database' => '$DB_NAME',
);
PHP
    )
    chmod 0600 "$FICHIER"
    echo "Paramètres écrits dans $FICHIER"
fi

# Vérification avec l'utilisateur créé : il atteint sa base et aucune autre.
OPTIONS=$(mktemp)
trap 'rm -f "$OPTIONS"' EXIT
chmod 0600 "$OPTIONS"
printf '[client]\npassword="%s"\n' "$PASSWORD" > "$OPTIONS"
BASES=$(mysql --defaults-extra-file="$OPTIONS" -h"$DB_HOST" -u"$DB_USER" -N -e 'SHOW DATABASES' \
    | grep -v -x -e information_schema -e "$DB_NAME" || true)
if ! mysql --defaults-extra-file="$OPTIONS" -h"$DB_HOST" -u"$DB_USER" -N -e 'SELECT 1' "$DB_NAME" > /dev/null; then
    echo "Erreur : l'utilisateur $DB_USER n'atteint pas la base $DB_NAME." >&2
    exit 1
fi
if [ -n "$BASES" ]; then
    echo "Attention : l'utilisateur $DB_USER voit aussi d'autres bases : $(echo $BASES)" >&2
    exit 1
fi
echo "Base de travail prête : $DB_USER n'a accès qu'à $DB_NAME."
