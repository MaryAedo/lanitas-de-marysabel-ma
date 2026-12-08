#!/bin/bash
set -euxo pipefail

dnf update -y
dnf install -y httpd php php-fpm php-mysqlnd php-mbstring git awscli-2
systemctl enable --now httpd php-fpm

# Fetch the SecureString without exposing its value in shell tracing.
set +x
DB_PASS="$(aws ssm get-parameter \
  --name /lanitas-ma/DB_PASS \
  --with-decryption \
  --query Parameter.Value \
  --output text)"
cat > /etc/httpd/conf.d/lanitas-ma.conf <<APACHE
SetEnv DB_HOST "<ENDPOINT_DE_DB_MA>"
SetEnv DB_NAME "lanitas_ma"
SetEnv DB_USER "admin"
SetEnv DB_PASS "${DB_PASS}"
SetEnv S3_BASE_URL "https://web-static-ma-421627380147.s3.us-east-1.amazonaws.com"
APACHE
chmod 600 /etc/httpd/conf.d/lanitas-ma.conf
unset DB_PASS
set -x

rm -rf /var/www/html/*
git clone https://github.com/maryaedo/lanitas-de-marysabel-ma.git /var/www/html/
chown -R apache:apache /var/www/html/

systemctl restart httpd
