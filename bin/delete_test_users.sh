#!/bin/bash

# Script to delete test users created by create_test_users.sh
# ⚠️  Keep this list synchronized with create_test_users.sh

# Base visée : celle de application/config/database.php, ou, avec
# GVV_TENANT=<club>, celle du club en hébergement commun (voir db_config.sh).
# Les sections et les rôles créés par create_test_users.sh sont conservés.
source "$(dirname "$0")/db_config.sh"
echo "Base : $DB_NAME ($DB_USER@$DB_HOST)"

mysql_exec() {
    mysql -h"$DB_HOST" -u"$DB_USER" -p"$DB_PASS" "$DB_NAME" "$@"
}

mysql_query() {
    mysql -h"$DB_HOST" -u"$DB_USER" -p"$DB_PASS" "$DB_NAME" -sN -e "$1"
}

delete_user() {
    local username=$1
    local count=$(mysql_query "SELECT COUNT(*) FROM users WHERE username='$username'")

    if [ -n "$count" ] && [ "$count" -gt 0 ]; then
        mysql_exec -e "
            DELETE FROM use_new_authorization WHERE username='$username';
            DELETE urps FROM user_roles_per_section urps JOIN users u ON urps.user_id=u.id WHERE u.username='$username';
            DELETE e FROM ecritures e JOIN comptes c ON c.id IN (e.compte1, e.compte2)
                WHERE c.pilote='$username' AND c.codec=411 AND e.description='Solde initial test regression solde';
            DELETE FROM comptes WHERE pilote='$username' AND codec=411;
            DELETE FROM membres WHERE username='$username';
            DELETE up FROM user_profile up JOIN users u ON up.user_id=u.id WHERE u.username='$username';
            DELETE FROM users WHERE username='$username';
        "
        echo "  Deleted: $username"
    else
        echo "  Not found: $username (skipped)"
    fi
}

echo "========================================="
echo "Deleting legacy test users"
echo "========================================="
for user in testuser testadmin testplanchiste testca testbureau testtresorier idefix agecanonix; do
    delete_user "$user"
done

echo ""
echo "========================================="
echo "Deleting Gaulois test users"
echo "========================================="
for user in asterix obelix abraracourcix goudurix panoramix assurancetourix; do
    delete_user "$user"
done

echo ""
echo "========================================="
echo "Done"
echo "========================================="
