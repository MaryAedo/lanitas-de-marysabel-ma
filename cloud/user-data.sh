#!/bin/bash
set -euxo pipefail

# 1. Actualizar sistema e instalar Apache, PHP 8.x, extensión MySQL y Git
dnf update -y
dnf install -y httpd php php-fpm php-mysqlnd php-mbstring git
systemctl enable --now httpd php-fpm

# 2. Configurar variables de entorno de la aplicación (reemplazar en AWS Launch Template)
cat > /etc/httpd/conf.d/lanitas-ma.conf <<'APACHE'
SetEnv DB_HOST "<ENDPOINT_DE_DB_MA>"
SetEnv DB_NAME "lanitas_ma"
SetEnv DB_USER "<USUARIO_RDS_MA>"
SetEnv DB_PASS "<CONTRASENA_RDS_MA>"
SetEnv S3_BASE_URL "https://web-static-ma-421627380147.s3.us-east-1.amazonaws.com"
APACHE
chmod 644 /etc/httpd/conf.d/lanitas-ma.conf

# 3. Desplegar código fuente desde el repositorio público de GitHub
rm -rf /var/www/html/*
git clone https://github.com/MaryAedo/lanitas-de-marysabel-ma.git /var/www/html/
chown -R apache:apache /var/www/html/

# 4. Reiniciar Apache para aplicar variables de entorno y servir el sitio
systemctl restart httpd
