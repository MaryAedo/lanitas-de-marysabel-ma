# Lanitas de Marysabel — Taller de Tejido & Tienda de Insumos

Aplicación web en PHP para registrar proyectos de tejido y simular compras de insumos. El caso se despliega en una arquitectura AWS de tres capas con alta disponibilidad en la capa web y persistencia relacional administrada.

## Arquitectura de 3 capas

| Capa | Servicio AWS | Nomenclatura MA | Función |
|---|---|---|---|
| Presentación | Application Load Balancer (ALB) | `alb-ma` | Recibe tráfico HTTP/HTTPS y lo distribuye entre instancias EC2. El Target Group utiliza `/health.php` como health check. |
| Aplicación | Amazon EC2, Auto Scaling Group y Launch Template | `asg-ma`, `lt-ma` | Ejecuta Apache y PHP en instancias distribuidas en dos zonas de disponibilidad. |
| Datos | Amazon RDS for MySQL Multi-AZ | `db-ma` | Almacena proyectos, inventario y stock. El grupo de seguridad de RDS solo permite conexiones MySQL desde la capa EC2. |
| Red y contenido estático | Amazon VPC y Amazon S3 | `vpc-ma`, `web-static-ma` | La VPC contiene subredes públicas/privadas; S3 sirve el logotipo y banner opcionales. |

### Flujo

```text
Navegador
   │ HTTP/HTTPS
   ▼
alb-ma (ALB público, Target Group /health.php)
   │ Round-Robin / instancias saludables
   ├─────────────┐
   ▼             ▼
EC2 us-east-1a   EC2 us-east-1b  ← asg-ma / lt-ma (Apache + PHP)
   └──────┬──────┘
          │ MySQL 3306, subredes privadas
          ▼
      db-ma (RDS MySQL Multi-AZ)

EC2 ── HTTPS ──► web-static-ma (imágenes opcionales)
```

La barra superior de la aplicación muestra la IP privada, hostname y zona de disponibilidad obtenida de IMDSv2 para facilitar la comprobación de distribución entre instancias. La aplicación inicia las tablas y datos de ejemplo cuando se conecta a una base RDS ya creada. El usuario de aplicación necesita permisos para crear y modificar tablas en `lanitas_ma`; no necesita permisos de administración de instancia.

## Esquema relacional

`schema.sql` crea la base `lanitas_ma`, las dos tablas y registros de ejemplo. Puede ejecutarse más de una vez sin duplicar registros iniciales:

- **`proyectos_tejido`**: `id` (PK), `nombre_proyecto` (único), `patron_utilizado`, `tipo_lana`, `herramienta`, `tamano_mm`, `estado`, `creado_en`.
- **`insumos_tienda`**: `id` (PK), `nombre_insumo` (único), `descripcion`, `precio_clp`, `stock`, `creado_en`.

El catálogo simula una venta con un `UPDATE` transaccional que descuenta una unidad solo si hay stock disponible. No se procesan pagos.

## Configuración

Defina estas variables en el entorno de Apache/PHP o en el User Data de la instancia:

| Variable | Descripción |
|---|---|
| `DB_HOST` | Endpoint de RDS (`db-ma`). |
| `DB_NAME` | Nombre de la base de datos; por defecto `lanitas_ma`. |
| `DB_USER` | Usuario MySQL de la aplicación. |
| `DB_PASS` | Contraseña MySQL de la aplicación. |
| `S3_BASE_URL` | URL base de los recursos estáticos; por defecto `https://web-static-ma-421627380147.s3.us-east-1.amazonaws.com`. La app carga `logo.jpeg`, `banner.jpeg` y `styles.css`; usa un fallback si las imágenes no están disponibles. |

No guardes credenciales en el repositorio. En producción, usa AWS Secrets Manager o Parameter Store y limita el acceso a la instancia mediante un perfil IAM. Permite tráfico entrante al puerto MySQL de `db-ma` únicamente desde el grupo de seguridad de `asg-ma`.

## Artefactos Cloud y Recursos Estáticos (`cloud/`)

- `cloud/user-data.sh`: instala Apache, PHP y las dependencias, configura el sitio y descarga el código desde la rama principal. Antes de usarlo, sustituye `<ENDPOINT_DE_DB_MA>` por el endpoint de RDS. El script obtiene la contraseña como SecureString de Parameter Store en `/lanitas-ma/DB_PASS`; asigna al perfil IAM de EC2 el permiso `ssm:GetParameter` para ese parámetro y `kms:Decrypt` si usa una clave KMS administrada por el cliente.
- `cloud/s3-assets/`: archivos para publicar en el bucket `web-static-ma-421627380147`: `logo.jpeg`, `banner.jpeg`, `styles.css` y `bucket-policy.json`. La política permite lectura pública de objetos del bucket, así que no almacenes allí contenido privado.

## Despliegue en Amazon Linux 2023

1. Crea `vpc-ma` con subredes en al menos dos zonas; coloca EC2 en subredes privadas y el ALB en subredes públicas.
2. Crea `db-ma` como RDS MySQL Multi-AZ en subredes privadas. Crea la base `lanitas_ma` y el usuario de aplicación, o ejecuta `schema.sql` con una cuenta autorizada.
3. Configura el Security Group de EC2 para recibir tráfico web solo desde `alb-ma`; permite salida TCP 3306 desde EC2 hacia el Security Group de RDS.
4. Crea un Launch Template `lt-ma`, el Auto Scaling Group `asg-ma` distribuido en dos zonas y el ALB `alb-ma`. Configura el Target Group con protocolo HTTP, puerto 80 y ruta de health check `/health.php`.
5. Guarda la contraseña como SecureString en Parameter Store con el nombre `/lanitas-ma/DB_PASS`, añade el permiso IAM necesario al perfil de EC2 y usa `cloud/user-data.sh` como User Data del Launch Template, tras reemplazar el endpoint de ejemplo. Publica los estáticos indicados en `cloud/s3-assets/` en el bucket S3.

El User Data instala PHP-FPM, `mbstring`, la extensión MySQL y AWS CLI; el driver PDO MySQL suele formar parte de los paquetes PHP de Amazon Linux 2023. Verifica que `PDO` y `pdo_mysql` estén habilitados en la imagen. El clon usa el repositorio público y la rama por defecto `main`.

Para crear las tablas manualmente desde una estación autorizada:

```bash
mysql --host="$DB_HOST" --user="$DB_USER" --password "$DB_NAME" < schema.sql
```

`health.php` no depende de RDS y responde HTTP 200 con `OK - Lanitas de Marysabel (MA)`, por lo que un problema transitorio de base de datos no retira instancias saludables del Target Group. `index.php` muestra una alerta clara si RDS aún no está accesible, sin filtrar errores internos ni interrumpir la respuesta web.
