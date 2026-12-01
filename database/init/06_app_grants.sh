apply_grants() {
    if [ -z "${MYSQL_DATABASE:-}" ] || [ -z "${MYSQL_USER:-}" ] || [ -z "${MYSQL_ROOT_PASSWORD:-}" ]; then
        echo "[db-hardening] missing database configuration" >&2
        return 1
    fi

    if [ "$MYSQL_USER" = "root" ]; then
        echo "[db-hardening] refusing to alter root grants" >&2
        return 1
    fi

    if ! [[ "$MYSQL_DATABASE" =~ ^[A-Za-z0-9_]+$ ]] || ! [[ "$MYSQL_USER" =~ ^[A-Za-z0-9_]+$ ]]; then
        echo "[db-hardening] invalid database/user identifier" >&2
        return 1
    fi

    local database=$'\x60'$MYSQL_DATABASE$'\x60'
    local grantee="'$MYSQL_USER'@'%'"
    if ! MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql --protocol=socket -uroot <<SQL
REVOKE ALL PRIVILEGES, GRANT OPTION FROM $grantee;
GRANT SELECT, INSERT, UPDATE ON $database.users TO $grantee;
GRANT SELECT, INSERT, UPDATE, DELETE ON $database.categories TO $grantee;
GRANT SELECT, INSERT, UPDATE, DELETE ON $database.products TO $grantee;
GRANT SELECT, INSERT, UPDATE ON $database.orders TO $grantee;
GRANT SELECT, INSERT ON $database.order_items TO $grantee;
GRANT SELECT, INSERT ON $database.checkout_requests TO $grantee;
GRANT SELECT, INSERT, UPDATE, DELETE ON $database.login_attempts TO $grantee;
GRANT SELECT, INSERT, UPDATE, DELETE ON $database.password_resets TO $grantee;
GRANT SELECT, INSERT ON $database.audit_logs TO $grantee;
GRANT SELECT ON $database.app_migrations TO $grantee;
SQL
    then
        echo "[db-hardening] grant update failed" >&2
        return 1
    fi

    echo "[db-hardening] grants applied"
    return 0
}

if [[ "${BASH_SOURCE[0]}" == "$0" ]]; then
    apply_grants
    exit $?
fi

apply_grants
return $?
