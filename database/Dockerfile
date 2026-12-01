FROM mysql:8.0
COPY --chmod=0444 schema.sql /docker-entrypoint-initdb.d/01_schema.sql
COPY --chmod=0444 seed.sql /docker-entrypoint-initdb.d/02_seed.sql
COPY --chmod=0444 audit_logs.sql /docker-entrypoint-initdb.d/03_audit_logs.sql
COPY --chmod=0444 migrations/001_auth_session.sql /docker-entrypoint-initdb.d/04_auth_session.sql
COPY --chmod=0444 migrations/002_account_recovery.sql /docker-entrypoint-initdb.d/05_account_recovery.sql
COPY --chmod=0444 migrations/002_checkout.sql /docker-entrypoint-initdb.d/06_checkout.sql
COPY --chmod=0444 migrations/003_final_hardening.sql /docker-entrypoint-initdb.d/07_final_hardening.sql
COPY --chmod=0444 init/06_app_grants.sh /docker-entrypoint-initdb.d/08_app_grants.sh
