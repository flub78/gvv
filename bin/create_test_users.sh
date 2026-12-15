#!/bin/bash

# Script to create test users for GVV system
# Users will have password "password" and appropriate roles
#
# ⚠️  SYNC WARNING: This script must remain synchronized with
#     application/controllers/admin.php -> _create_test_gaulois_users()
#     Both must produce IDENTICAL user_roles_per_section entries for each
#     Gaulois test user. Any change to user roles must be applied to BOTH.
#     Run: phpunit application/tests/integration/TestUsersCoherenceTest.php
#     to verify synchronization.
#
# Two categories of test users, both authorized by their roles per section:
# 1. Historical users (testuser, testadmin, etc.)
#    - Have ONE specific role in the default section, plus the 'user' role
#
# 2. Gaulois users (asterix, obelix, etc.)
#    - Have full membres entries
#    - Have comptes (411) per section
#    - Have MULTIPLE user_roles_per_section entries per section

# Base visée : celle de application/config/database.php, ou, avec
# GVV_TENANT=<club>, celle du club en hébergement commun (voir db_config.sh).
# Les sections et les rôles absents de la base (club neuf) sont créés, pour
# préparer un club de recette en une commande.
source "$(dirname "$0")/db_config.sh"
echo "Base : $DB_NAME ($DB_USER@$DB_HOST), adresse : $CLUB_URL"

# Common password hash for "password" (MD5 crypt)
PASSWORD_HASH='$1$wu3.3t2.$Wgk43dHPPi3PTv5atdpnz0'

# Role bits from program.php (for mniveaux field)
BIT_TRESORIER=8          # 2**3
BIT_CA=64                # 2**6
BIT_REMORQUEUR=8192      # 2**13
BIT_IVV=65536            # 2**16
BIT_FI_AVION=131072      # 2**17

mysql_exec() {
    mysql -h"$DB_HOST" -u"$DB_USER" -p"$DB_PASS" "$DB_NAME" "$@"
}

mysql_query() {
    mysql -h"$DB_HOST" -u"$DB_USER" -p"$DB_PASS" "$DB_NAME" -sN -e "$1"
}

# Identifiant d'une section retrouvée par son nom ; créée si elle manque
section_id() {
    local nom=$1 description=$2 acronyme=$3 couleur=$4 ordre=$5
    local id=$(mysql_query "SELECT id FROM sections WHERE nom='$nom' LIMIT 1")
    if [ -z "$id" ]; then
        mysql_exec -e "INSERT INTO sections (nom, description, acronyme, couleur, ordre_affichage)
                       VALUES ('$nom', '$description', '$acronyme', '$couleur', $ordre)" || exit 1
        id=$(mysql_query "SELECT id FROM sections WHERE nom='$nom' LIMIT 1")
        echo "  Section créée : $nom (id $id)" >&2
    fi
    [ -n "$id" ] || { echo "Erreur : section $nom introuvable et non créée." >&2; exit 1; }
    echo "$id"
}

# Identifiant d'un rôle retrouvé par son nom (les rôles viennent des migrations)
role_id() {
    local nom=$1
    local id=$(mysql_query "SELECT id FROM types_roles WHERE nom='$nom' LIMIT 1")
    [ -n "$id" ] || { echo "Erreur : rôle $nom absent de la base : passez les migrations du club." >&2; exit 1; }
    echo "$id"
}

echo ""
echo "========================================="
echo "Sections and roles"
echo "========================================="
# Club qui a ses propres sections, sans celles des tests (club réel restauré,
# comme cpta) : les comptes de test reçoivent leurs rôles dans la section
# principale du club, là où sont ses données, au lieu de sections de test
# vides. Sinon (club de recette, club neuf) : sections Planeur, ULM, Avion et
# Général, créées si elles manquent.
NOMS_TEST="'Planeur', 'ULM', 'Avion', 'Général'"
SECTIONS_TEST=$(mysql_query "SELECT COUNT(*) FROM sections WHERE nom IN ($NOMS_TEST)")
SECTIONS_PROPRES=$(mysql_query "SELECT COUNT(*) FROM sections WHERE id <> 0 AND nom NOT IN ($NOMS_TEST)")
SECTIONS_DU_CLUB=0
if [ "$SECTIONS_TEST" -eq 0 ] && [ "$SECTIONS_PROPRES" -gt 0 ]; then
    SECTIONS_DU_CLUB=1
    PRINCIPALE=$(mysql_query "SELECT id FROM sections WHERE id <> 0
        ORDER BY ordre_affichage IS NULL, ordre_affichage, id LIMIT 1")
    echo "Club avec ses propres sections : rôles de test dans la section $PRINCIPALE"
    PLANEUR_SECTION=$PRINCIPALE
    ULM_SECTION=$PRINCIPALE
    AVION_SECTION=$PRINCIPALE
    GENERAL_SECTION=$PRINCIPALE
else
    PLANEUR_SECTION=$(section_id "Planeur" "Section planeur" "PLA" "#bdd3ff" 2) || exit 1
    ULM_SECTION=$(section_id "ULM" "Section ULM" "ULM" "#f7ca97" 3) || exit 1
    AVION_SECTION=$(section_id "Avion" "Section avion" "AVI" "#d1f4c8" 1) || exit 1
    GENERAL_SECTION=$(section_id "Général" "Compte général" "GEN" "#c9c9c9" 4) || exit 1
fi

TR_USER=$(role_id "user") || exit 1
TR_AUTO_PLANCHISTE=$(role_id "auto_planchiste") || exit 1
TR_PLANCHISTE=$(role_id "planchiste") || exit 1
TR_CA=$(role_id "ca") || exit 1
TR_BUREAU=$(role_id "bureau") || exit 1
TR_TRESORIER=$(role_id "tresorier") || exit 1
TR_CLUB_ADMIN=$(role_id "club-admin") || exit 1
TR_INSTRUCTEUR=$(role_id "instructeur") || exit 1
TR_MECANO=$(role_id "mecano") || exit 1
TR_GESTION_VD=$(role_id "gestion_vd") || exit 1
TR_PILOTE_VD=$(role_id "pilote_vd") || exit 1

# Section par défaut des comptes historiques
SECTION_ID=$PLANEUR_SECTION
echo "Sections : Planeur=$PLANEUR_SECTION ULM=$ULM_SECTION Avion=$AVION_SECTION Général=$GENERAL_SECTION"

# =========================================
# Helper: delete a user and all related data
# =========================================
delete_user() {
    local username=$1
    local count=$(mysql_query "SELECT COUNT(*) FROM users WHERE username='$username'")

    if [ -n "$count" ] && [ "$count" -gt 0 ]; then
        mysql_exec -e "
            DELETE urps FROM user_roles_per_section urps JOIN users u ON urps.user_id=u.id WHERE u.username='$username';
            DELETE e FROM ecritures e JOIN comptes c ON c.id IN (e.compte1, e.compte2)
                WHERE c.pilote='$username' AND c.codec=411 AND e.description='Solde initial test regression solde';
            DELETE FROM comptes WHERE pilote='$username' AND codec=411;
            DELETE FROM membres WHERE username='$username';
            DELETE up FROM user_profile up JOIN users u ON up.user_id=u.id WHERE u.username='$username';
            DELETE FROM users WHERE username='$username';
        "
        echo "  Deleted existing user: $username"
    fi
}

# =========================================
# PART 1: Legacy test users (DX_Auth)
# =========================================
create_legacy_user() {
    local username=$1
    local password_hash=$2
    local email=$3
    local role_id=$4
    local types_roles_id=$5

    echo -n "  $username... "
    delete_user "$username"

    # 1. Create or update user with legacy role_id
    local existing_id=$(mysql_query "SELECT id FROM users WHERE username='$username' LIMIT 1")
    if [ -n "$existing_id" ]; then
        # User could not be deleted (FK constraint) — update in place
        mysql_exec -e "
            UPDATE users SET role_id=$role_id, password='$password_hash', email='$email', banned=0
            WHERE id=$existing_id;
        "
    else
        mysql_exec -e "
            INSERT INTO users (role_id, username, password, email, banned, last_ip, last_login, created)
            VALUES ($role_id, '$username', '$password_hash', '$email', 0, '127.0.0.1', NOW(), NOW());
        "
    fi
    local user_id=$(mysql_query "SELECT id FROM users WHERE username='$username' LIMIT 1")

    # 2. Create membre entry (not for admin)
    if [ "$role_id" -ne 2 ]; then
        local nom=$(echo "$username" | sed 's/.*/\u&/')
        mysql_exec -e "
            INSERT INTO membres (mlogin, mnom, mprenom, memail, madresse, cp, ville, pays, msexe, ext, actif, username, categorie)
            VALUES ('$username', '$nom', 'Test', '$email', '1 rue de Test', 75000, 'Paris', 'France', 'M', 0, 1, '$username', '0');
        "

        # 3. Create 411 account in default section
        mysql_exec -e "
            INSERT INTO comptes (nom, pilote, \`desc\`, codec, actif, debit, credit, club, saisie_par)
            VALUES ('(411) $nom', '$username', 'Compte client 411 $nom', 411, 1, 0.0, 0.0, $SECTION_ID, 'testadmin');
        "
    fi

    # 4. Create user roles per section: specific role + base 'user' role.
    #    A global role (club-admin) has no section: it is valid in every
    #    section, including those created later.
    local role_section=$(mysql_query "SELECT IF(scope='global', 'NULL', '$SECTION_ID') FROM types_roles WHERE id=$types_roles_id")
    mysql_exec -e "
        INSERT INTO user_roles_per_section (user_id, types_roles_id, section_id, granted_at)
        VALUES ($user_id, $types_roles_id, $role_section, NOW());
    "
    # Also grant base 'user' role (id=1) so _check_login_permission() passes.
    # Skip if specific role is already 'user'.
    if [ "$types_roles_id" -ne "$TR_USER" ]; then
        mysql_exec -e "
            INSERT INTO user_roles_per_section (user_id, types_roles_id, section_id, granted_at)
            VALUES ($user_id, $TR_USER, $SECTION_ID, NOW());
        "
    fi

    echo "OK"
}

echo ""
echo "========================================="
echo "Creating legacy test users (DX_Auth)"
echo "========================================="

# Legacy password hashes for "password"
TESTUSER_HASH='$1$RMO5L0Z4$dK0agqu3OImkLjgIfi5BD1'
TESTADMIN_HASH='$1$uM1.f95.$AnUHH1W/xLS9fxDbt8RPo0'
TESTPLANCHISTE_HASH='$1$DT0.QJ1.$yXqRz6gf/jWC4MzY2D05Y.'
TESTCA_HASH='$1$9h..cY3.$NzkeKkCoSa2oxL7bQCq4v1'
TESTBUREAU_HASH='$1$NC0.SN5.$qwnSUxiPbyh6v2JrhA1fH1'
TESTTRESORIER_HASH='$1$8XMCm61f$CS0gO5YjH.xHm2ZyaZNQt/'
IDEFIX_HASH='$1$RMO5L0Z4$dK0agqu3OImkLjgIfi5BD1'
AGECANONIX_HASH='$1$RMO5L0Z4$dK0agqu3OImkLjgIfi5BD1'

# Format: create_legacy_user username password_hash email legacy_role_id types_roles_id
# Legacy role_id: 1=membre, 2=admin, 3=bureau, 7=planchiste, 8=ca, 9=tresorier
create_legacy_user "testuser"       "$TESTUSER_HASH"       "testuser@free.fr"           1 $TR_USER
create_legacy_user "testadmin"      "$TESTADMIN_HASH"      "frederic.peignot@free.fr"   2 $TR_CLUB_ADMIN
create_legacy_user "testplanchiste" "$TESTPLANCHISTE_HASH" "testplanchiste@free.fr"     7 $TR_PLANCHISTE
create_legacy_user "testca"         "$TESTCA_HASH"         "testca@free.fr"             8 $TR_CA
create_legacy_user "testbureau"     "$TESTBUREAU_HASH"     "testbureau@free.fr"         3 $TR_BUREAU
create_legacy_user "testtresorier"  "$TESTTRESORIER_HASH"  "testresorier@free.fr"       9 $TR_TRESORIER
create_legacy_user "idefix"         "$IDEFIX_HASH"         "idefix@village-gaulois.fr"  1 $TR_GESTION_VD
create_legacy_user "agecanonix"     "$AGECANONIX_HASH"     "agecanonix@village-gaulois.fr" 1 $TR_PILOTE_VD
# VD test users need the 'user' role (TR_USER) in their section so _check_login_permission() passes
for vd_user in idefix agecanonix; do
    vd_user_id=$(mysql_query "SELECT id FROM users WHERE username='$vd_user' LIMIT 1")
    existing_user_role=$(mysql_query "SELECT COUNT(*) FROM user_roles_per_section WHERE user_id=$vd_user_id AND types_roles_id=$TR_USER AND section_id=$SECTION_ID")
    if [ "$existing_user_role" -eq 0 ]; then
        mysql_exec -e "INSERT INTO user_roles_per_section (user_id, types_roles_id, section_id, granted_at) VALUES ($vd_user_id, $TR_USER, $SECTION_ID, NOW());"
    fi
done

# =========================================
# PART 2: Gaulois test users (new authorization system)
# =========================================
create_gaulois_user() {
    local username=$1
    local nom=$2
    local prenom=$3
    local email=$4
    local adresse=$5
    local roles_bits=$6
    local is_admin=$7
    # 1 si membre de la section Avion : seuls ceux-là y reçoivent les rôles
    # d'instructeur avion et de remorqueur (dans un club qui a ses propres
    # sections, la section Avion est aussi celle des autres membres)
    local avion=${8:?create_gaulois_user: membre de la section Avion (0/1) manquant}
    # sections and section_roles passed via global arrays:
    #   USER_SECTIONS      - array of section IDs the user belongs to
    #   SECTION_ROLES_MAP  - associative array: section_N => "role_id ..."
    #   CA_SECTIONS        - optional array of section IDs where CA role applies;
    #                        if empty, CA applies to all sections (mirrors admin.php ca_sections)

    echo -n "  $username... "
    delete_user "$username"

    # 1. Create user with role_id=1 (membre)
    mysql_exec -e "
        INSERT INTO users (role_id, username, password, email, banned, last_ip, last_login, created)
        VALUES (1, '$username', '$PASSWORD_HASH', '$email', 0, '127.0.0.1', NOW(), NOW());
    "
    local user_id=$(mysql_query "SELECT id FROM users WHERE username='$username'")

    # 2. Create membre entry (no 'club' column — removed in migration)
    mysql_exec -e "
        INSERT INTO membres (mlogin, mnom, mprenom, memail, madresse, cp, ville, pays, msexe, ext, actif, username, categorie)
        VALUES ('$username', '$nom', '$prenom', '$email', '$adresse', 22000, 'Village gaulois', 'France', 'M', 0, 1, '$username', '0');
    "

    # 3. Create 411 accounts and roles for each section (once per section:
    #    in a club with its own sections, they all are its main section)
    local faites=""
    for section_id in "${USER_SECTIONS[@]}"; do
        [[ " $faites " =~ " $section_id " ]] && continue
        faites="$faites $section_id"
        # Create 411 account
        local existing=$(mysql_query "SELECT COUNT(*) FROM comptes WHERE pilote='$username' AND codec=411 AND club=$section_id")
        if [ "$existing" -eq 0 ]; then
            mysql_exec -e "
                INSERT INTO comptes (nom, pilote, \`desc\`, codec, actif, debit, credit, club, saisie_par)
                VALUES ('(411) $nom $prenom', '$username', 'Compte client 411 $nom $prenom', 411, 1, 0.0, 0.0, $section_id, 'admin');
            "
        fi

        # Build roles list for this section
        # Always add 'user' role
        local roles="$TR_USER"

        # CA role: applies to sections listed in CA_SECTIONS, or all sections if CA_SECTIONS is empty
        if [ $((roles_bits & BIT_CA)) -ne 0 ]; then
            if [ ${#CA_SECTIONS[@]} -eq 0 ] || [[ " ${CA_SECTIONS[*]} " =~ " ${section_id} " ]]; then
                roles="$roles $TR_CA"
            fi
        fi

        # Treasurer role applies to all sections
        if [ $((roles_bits & BIT_TRESORIER)) -ne 0 ]; then
            roles="$roles $TR_TRESORIER"
        fi

        # Instructor roles for avion section
        # (seulement pour un membre de la section Avion : dans un club qui a ses
        # propres sections, la section Avion est aussi celle des autres)
        if [ $((roles_bits & BIT_FI_AVION)) -ne 0 ] && [ "$avion" -eq 1 ] && [ "$section_id" -eq $AVION_SECTION ]; then
            roles="$roles $TR_INSTRUCTEUR"
        fi

        # Remorqueur for avion section
        if [ $((roles_bits & BIT_REMORQUEUR)) -ne 0 ] && [ "$avion" -eq 1 ] && [ "$section_id" -eq $AVION_SECTION ]; then
            roles="$roles $TR_INSTRUCTEUR"
        fi

        # Per-section roles from SECTION_ROLES_MAP
        local key="section_${section_id}"
        local extra_roles="${SECTION_ROLES_MAP[$key]}"
        if [ -n "$extra_roles" ]; then
            roles="$roles $extra_roles"
        fi

        # Insert unique roles
        local seen=""
        for role_id in $roles; do
            if [[ ! " $seen " =~ " $role_id " ]]; then
                mysql_exec -e "
                    INSERT INTO user_roles_per_section (user_id, types_roles_id, section_id, granted_at)
                    VALUES ($user_id, $role_id, $section_id, NOW());
                "
                seen="$seen $role_id"
            fi
        done
    done

    echo "OK"
}

echo ""
echo "========================================="
echo "Creating Gaulois test users (new auth)"
echo "========================================="

# Rôles propres à une section, ajoutés à ceux déjà donnés dans la même section
# (plusieurs sections de test peuvent être la même section du club)
roles_section() {
    local key="section_$1"
    SECTION_ROLES_MAP[$key]="${SECTION_ROLES_MAP[$key]} $2"
}

# --- Asterix ---
# Sections: Planeur, Général — roles: user only
declare -a USER_SECTIONS=($PLANEUR_SECTION $GENERAL_SECTION)
declare -A SECTION_ROLES_MAP=()
declare -a CA_SECTIONS=()
create_gaulois_user "asterix" "Asterix" "Le Gaulois" "asterix@gmail.com" "12 rue de Babaorum" 0 0 0

# --- Obelix ---
# Sections: Planeur, ULM, Général — roles: planchiste + mecano (Planeur), auto_planchiste + mecano (ULM), user (Général)
# Note: BIT_REMORQUEUR is set in mniveaux but does not add a types_role (not in Avion section)
# mecano is also granted on ULM (which has several active aircraft) so the
# Maintenance module's e2e smoke test (playwright/tests/maintenance-smoke.spec.js)
# has a real second aircraft available to exercise the equipment transfer feature —
# Planeur alone only has one active aircraft in the test fixtures.
declare -a USER_SECTIONS=($PLANEUR_SECTION $ULM_SECTION $GENERAL_SECTION)
declare -A SECTION_ROLES_MAP=()
roles_section $PLANEUR_SECTION "$TR_PLANCHISTE $TR_MECANO"
roles_section $ULM_SECTION "$TR_AUTO_PLANCHISTE $TR_MECANO"
declare -a CA_SECTIONS=()
create_gaulois_user "obelix" "Obelix" "Le Gaulois" "obelix@gmail.com" "27 rue du Menhir" $BIT_REMORQUEUR 0 0

# --- Abraracourcix ---
# Sections: Planeur, Avion, ULM, Général
# Roles: user (all) + CA (Avion only) + instructeur (Avion only, from BIT_FI_AVION + BIT_REMORQUEUR)
# CA_SECTIONS restricts CA role to Avion section only — mirrors admin.php 'ca_sections' parameter
declare -a USER_SECTIONS=($PLANEUR_SECTION $AVION_SECTION $ULM_SECTION $GENERAL_SECTION)
declare -A SECTION_ROLES_MAP=()
declare -a CA_SECTIONS=($AVION_SECTION)
create_gaulois_user "abraracourcix" "Abraracourcix" "Le Gaulois" "abraracourcix@gmail.com" "3 rue du Menhir" $((BIT_REMORQUEUR + BIT_FI_AVION + BIT_CA)) 0 1

# --- Goudurix ---
# Sections: Avion, Général — roles: user + trésorier (all) + auto_planchiste (Avion)
declare -a USER_SECTIONS=($AVION_SECTION $GENERAL_SECTION)
declare -A SECTION_ROLES_MAP=()
roles_section $AVION_SECTION "$TR_AUTO_PLANCHISTE"
declare -a CA_SECTIONS=()
create_gaulois_user "goudurix" "Goudurix" "Le Gaulois" "goudurix@gmail.com" "3 rue du Menhir" $BIT_TRESORIER 0 1

# --- Assurancetourix ---
# Sections: ULM, Général — role: auto_planchiste (ULM), user (Général)
# Initial balance: 76.60 € in ULM section (for balance-check regression tests)
#   0.5h F-JTVA (108 €/h) = 54 € ≤ 76.60 € → accepted
#   0.5h F-JHRV (126 €/h) = 63 € ≤ 76.60 € → accepted individually
#   54 + 63 = 117 € > 76.60 € → refused (multi-aircraft cumulative check)
#   1h  F-JTVA = 108 € > 76.60 € → refused
declare -a USER_SECTIONS=($ULM_SECTION $GENERAL_SECTION)
declare -A SECTION_ROLES_MAP=()
roles_section $ULM_SECTION "$TR_AUTO_PLANCHISTE"
declare -a CA_SECTIONS=()
create_gaulois_user "assurancetourix" "Assurancetourix" "Le Gaulois" "assurancetourix@village-gaulois.fr" "5 rue de la potion magique" 0 0 0

# Set opening balance of 76.60 € for the ULM 411 account via an ecritures entry
COMPTE_AT=$(mysql_query "SELECT id FROM comptes WHERE pilote='assurancetourix' AND codec=411 AND club=$ULM_SECTION LIMIT 1")
# Dans un club qui a ses propres sections, jamais l'un de ses comptes de banque
# réels : le compte de banque de test
if [ "$SECTIONS_DU_CLUB" -eq 1 ]; then
    COMPTE_512=$(mysql_query "SELECT id FROM comptes WHERE codec=512 AND club=$ULM_SECTION AND nom='Banque ULM (test)' LIMIT 1")
else
    COMPTE_512=$(mysql_query "SELECT id FROM comptes WHERE codec=512 AND club=$ULM_SECTION LIMIT 1")
fi
if [ -z "$COMPTE_512" ]; then
    # Club neuf : pas encore de compte de banque dans la section ULM
    mysql_exec -e "
        INSERT INTO comptes (nom, pilote, \`desc\`, codec, actif, debit, credit, club, saisie_par)
        VALUES ('Banque ULM (test)', '', 'Compte de banque créé par create_test_users.sh', 512, 1, 0.0, 0.0, $ULM_SECTION, 'testadmin');
    "
    COMPTE_512=$(mysql_query "SELECT id FROM comptes WHERE codec=512 AND club=$ULM_SECTION AND nom='Banque ULM (test)' LIMIT 1")
    echo "  Compte 512 créé dans la section ULM (id $COMPTE_512)"
fi
TODAY=$(date '+%Y-%m-%d')
YEAR=$(date '+%Y')
if [ -n "$COMPTE_AT" ] && [ -n "$COMPTE_512" ]; then
    # L'écriture d'un passage précédent référence un compte 411 supprimé par
    # delete_user : on la retire pour qu'une nouvelle exécution n'en ajoute pas
    mysql_exec -e "
        DELETE FROM ecritures
         WHERE description = 'Solde initial test regression solde' AND club = $ULM_SECTION;
        INSERT INTO ecritures (annee_exercise, date_creation, date_op, compte1, compte2, montant,
                               description, type, saisie_par, gel, club, categorie, created_by, created_at)
        VALUES ($YEAR, '$TODAY', '$TODAY', $COMPTE_512, $COMPTE_AT, 76.60,
                'Solde initial test regression solde', 1, 'testadmin', 0, $ULM_SECTION, 0, 'testadmin', NOW());
    "
    echo "  assurancetourix: balance 76.60 € set in ULM section"
else
    echo "  WARNING: could not set assurancetourix balance (compte_411=$COMPTE_AT, compte_512=$COMPTE_512)"
fi

# Add cotisation for current year (required by auto_planchiste reservation check)
mysql_exec -e "
    INSERT IGNORE INTO licences (pilote, type, year, date, comment)
    VALUES ('assurancetourix', 0, $YEAR, '$TODAY', 'Cotisation test regression solde');
"
echo "  assurancetourix: cotisation $YEAR added"

# --- Panoramix (admin - club-admin in all sections) ---
echo -n "  panoramix... "
delete_user "panoramix"
mysql_exec -e "
    INSERT INTO users (role_id, username, password, email, banned, last_ip, last_login, created)
    VALUES (1, 'panoramix', '$PASSWORD_HASH', 'panoramix@gmail.com', 0, '127.0.0.1', NOW(), NOW());
"
PANORAMIX_USER_ID=$(mysql_query "SELECT id FROM users WHERE username='panoramix'")
mysql_exec -e "
    INSERT INTO membres (mlogin, mnom, mprenom, memail, madresse, cp, ville, pays, msexe, ext, actif, username, categorie)
    VALUES ('panoramix', 'Panoramix', 'Le Gaulois', 'panoramix@gmail.com', '1 rue du Menhir', 22000, 'Village gaulois', 'France', 'M', 0, 1, 'panoramix', '0');
"
# 'user' role in all sections, club-admin once for all sections (global role)
for section_id in $(mysql_query "SELECT id FROM sections ORDER BY id"); do
    mysql_exec -e "
        INSERT INTO user_roles_per_section (user_id, types_roles_id, section_id, granted_at)
        VALUES ($PANORAMIX_USER_ID, $TR_USER, $section_id, NOW());
    "
done
mysql_exec -e "
    INSERT INTO user_roles_per_section (user_id, types_roles_id, section_id, granted_at)
    VALUES ($PANORAMIX_USER_ID, $TR_CLUB_ADMIN, NULL, NOW());
"
echo "OK (admin - club-admin in all sections)"

echo ""
echo "========================================="
echo "Test users creation completed"
echo "========================================="
echo ""
echo "All test users have password: password"
echo ""
echo "Legacy users (DX_Auth authorization):"
echo "  - testuser       (role: membre/user)"
echo "  - testadmin      (role: admin/club-admin)"
echo "  - testplanchiste (role: planchiste)"
echo "  - testca         (role: ca)"
echo "  - testbureau     (role: bureau)"
echo "  - testtresorier  (role: tresorier)"
echo ""
echo "Gaulois users (new authorization system):"
echo "  - asterix          (sections: planeur, general)"
echo "  - obelix           (planeur: planchiste + mecano, ULM: auto_planchiste + mecano, general: user)"
echo "  - abraracourcix    (planeur, avion, ULM, general + CA + instructeur)"
echo "  - goudurix         (avion: auto_planchiste + tresorier, general: user)"
echo "  - panoramix        (admin - club-admin in all sections)"
echo "  - assurancetourix  (ULM + general, user role, balance 76.60 € — regression test)"

echo ""
echo "========================================="
echo "Verifying user logins"
echo "========================================="

# Les échecs de connexion sont comptés par adresse IP : au-delà de
# DX_max_login_attempts, la page de connexion exige un CAPTCHA et toute
# vérification automatique échoue. On repart donc d'un compteur vide pour
# les connexions locales.
mysql_exec -e "DELETE FROM login_attempts WHERE ip_address IN ('127.0.0.1', '::1')"

LOGIN_TMP_DIR=$(mktemp -d)
trap 'rm -rf "$LOGIN_TMP_DIR"' EXIT

# Function to test login
test_login() {
    local username=$1
    local password="password"
    local page="$LOGIN_TMP_DIR/login_${username}.html"

    echo -n "Testing login for $username... "

    local jar="$LOGIN_TMP_DIR/cookies_${username}.txt"

    # Comme un navigateur : la page de connexion dépose le cookie du jeton
    # CSRF, que le formulaire renvoie dans le champ gvv_csrf_token (csrf.js).
    # Sans ce jeton, la connexion est refusée en 403.
    curl -s -o /dev/null -c "$jar" "${CLUB_URL%/}/auth/login"
    local token
    token=$(awk '$6 ~ /gvv_csrf_cookie$/ { print $7 }' "$jar" | tail -1)

    # -d suffit à faire un POST ; -X POST le referait aussi sur la redirection
    response=$(curl -s "${CLUB_URL%/}/auth/login" \
        -b "$jar" \
        --data-urlencode "gvv_csrf_token=$token" \
        -d "username=$username" \
        -d "password=$password" \
        -c "$jar" \
        -L \
        -w "%{http_code}" \
        -o "$page")

    # Check if login was successful
    if grep -q 'name="captcha"' "$page" 2>/dev/null; then
        echo "FAILED - CAPTCHA required (too many failed logins from this IP, see login_attempts)"
        return 1
    elif grep -q "login failed\|incorrect password\|invalid credentials" "$page" 2>/dev/null; then
        echo "FAILED - Invalid credentials"
        return 1
    elif [ "$response" = "200" ] || [ "$response" = "302" ] || [ "$response" = "303" ]; then
        if grep -q 'name="username"' "$page" 2>/dev/null; then
            echo "FAILED - Still on login page"
            return 1
        else
            echo "SUCCESS"
            return 0
        fi
    else
        echo "FAILED - HTTP $response"
        return 1
    fi
}

# Test all created users
test_login "testuser"
test_login "testadmin"
test_login "testplanchiste"
test_login "testca"
test_login "testbureau"
test_login "testtresorier"
test_login "asterix"
test_login "obelix"
test_login "abraracourcix"
test_login "goudurix"
test_login "panoramix"
test_login "assurancetourix"

echo ""
echo "========================================="
echo "Login verification completed"
echo "========================================="
