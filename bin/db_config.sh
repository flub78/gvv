#!/bin/bash
#
# Paramètres MySQL des scripts bin/, lus dans le groupe 'default' de
# application/config/database.php (fichier non suivi par git), pour ne
# jamais écrire d'identifiants dans un fichier versionné.
# Les variables d'environnement MYSQL_HOST, MYSQL_USER, MYSQL_PASSWORD et
# MYSQL_DATABASE, si elles sont définies, sont prioritaires.
#
# En hébergement commun, avec GVV_TENANT=<club>, les paramètres sont ceux de
# la base du club, lus dans sa déclaration
# (<racine des données>/clubs/<club>/club_plateforme.php), et CLUB_URL reçoit
# son adresse principale. Sans GVV_TENANT, CLUB_URL vaut http://gvv.net/.
#
# Usage : source "$(dirname "$0")/db_config.sh"

DB_CONFIG_FILE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)/application/config/database.php"

db_config_value() {
    sed -n "s/^[[:space:]]*\$db\['default'\]\['$1'\][[:space:]]*=[[:space:]]*'\([^']*\)'[[:space:]]*;.*/\1/p" \
        "$DB_CONFIG_FILE" 2>/dev/null | head -1
}

if [ -n "$GVV_TENANT" ]; then
    # Une valeur par ligne : serveur, utilisateur, mot de passe, base, adresse
    DB_CLUB_PHP="${GVV_PHP:-$(command -v php8.4 || echo php)}"
    mapfile -t DB_CLUB < <("$DB_CLUB_PHP" -r '
        require $argv[1] . "/application/libraries/Registre_clubs.php";
        $paths = Gvv_storage::lire_paths();
        if ($paths === null || isset($paths["club"])) {
            fwrite(STDERR, "GVV_TENANT=$argv[2] : cette installation n est pas en hébergement commun (paths.php).\n");
            exit(1);
        }
        try {
            $d = Plateforme_clubs::lire_declaration($paths["data_root"], $argv[2]);
        } catch (RuntimeException $e) {
            fwrite(STDERR, "GVV_TENANT=$argv[2] : " . $e->getMessage() . "\n");
            exit(1);
        }
        foreach (array("hostname", "username", "password", "database") as $cle) {
            echo $d["base"][$cle], "\n";
        }
        echo $d["adresse_principale"], "\n";
    ' "$(dirname "$DB_CONFIG_FILE")/../.." "$GVV_TENANT") && [ ${#DB_CLUB[@]} -eq 5 ] || {
        echo "Erreur : base du club $GVV_TENANT introuvable." >&2
        exit 1
    }
    DB_HOST="${MYSQL_HOST:-${DB_CLUB[0]}}"
    DB_USER="${MYSQL_USER:-${DB_CLUB[1]}}"
    DB_PASS="${MYSQL_PASSWORD:-${DB_CLUB[2]}}"
    DB_NAME="${MYSQL_DATABASE:-${DB_CLUB[3]}}"
    CLUB_URL="${DB_CLUB[4]}"
    unset DB_CLUB DB_CLUB_PHP
    return 0 2>/dev/null || exit 0
fi

CLUB_URL="http://gvv.net/"

if [ -z "$MYSQL_PASSWORD" ] && [ ! -f "$DB_CONFIG_FILE" ]; then
    echo "Erreur : $DB_CONFIG_FILE introuvable et MYSQL_PASSWORD non défini." >&2
    exit 1
fi

DB_HOST="${MYSQL_HOST:-$(db_config_value hostname)}"
DB_USER="${MYSQL_USER:-$(db_config_value username)}"
DB_PASS="${MYSQL_PASSWORD:-$(db_config_value password)}"
DB_NAME="${MYSQL_DATABASE:-$(db_config_value database)}"
