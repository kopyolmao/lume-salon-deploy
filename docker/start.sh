#!/usr/bin/env bash
set -euo pipefail

PORT="${PORT:-10000}"
BASE_URL="${APP_URL:-https://localhost}"

cat > /var/www/html/.env <<EOF
CI_ENVIRONMENT = ${CI_ENV:-production}

app.baseURL = ${BASE_URL%/}/
app.indexPage =
app.forceGlobalSecureRequests = false
app.CSPEnabled = false

database.default.hostname = ${DB_HOST:-127.0.0.1}
database.default.database = ${DB_NAME:-salon_db}
database.default.username = ${DB_USER:-root}
database.default.password = ${DB_PASS:-}
database.default.DBDriver = MySQLi
database.default.DBPrefix =
database.default.port = ${DB_PORT:-3306}

paymongo.secretKey = ${PAYMONGO_SECRET:-}
paymongo.webhookSecret = ${PAYMONGO_WEBHOOK_SECRET:-}

email.protocol = ${MAIL_PROTOCOL:-smtp}
email.SMTPHost = ${SMTP_HOST:-smtp.gmail.com}
email.SMTPUser = ${SMTP_USER:-}
email.SMTPPass = ${SMTP_PASS:-}
email.SMTPPort = ${SMTP_PORT:-587}
email.SMTPCrypto = ${SMTP_CRYPTO:-tls}
email.SMTPTimeout = 10
email.fromEmail = ${SMTP_FROM:-${SMTP_USER:-}}

session.driver = 'CodeIgniter\Session\Handlers\FileHandler'

logger.threshold = 4

staff.inviteToken = ${STAFF_TOKEN:-}
EOF

chown www-data:www-data /var/www/html/.env
chown -R www-data:www-data /var/www/html/writable

sed -ri "s/^Listen 80$/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf
echo "ServerName ${HOSTNAME:-localhost}" >> /etc/apache2/apache2.conf

echo "[deploy] CI_ENV=${CI_ENV:-unset}"
echo "[deploy] envfile: $(grep '^CI_ENVIRONMENT' /var/www/html/.env)"
echo "[deploy] boot: $(ls /var/www/html/app/Config/Boot/ 2>&1 | tr '\n' ' ')"

exec apache2-foreground
