CREATE DATABASE IF NOT EXISTS lanitas_ma
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE lanitas_ma;

CREATE TABLE IF NOT EXISTS proyectos_tejido (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre_proyecto VARCHAR(160) NOT NULL,
    patron_utilizado VARCHAR(200) NOT NULL,
    tipo_lana VARCHAR(160) NOT NULL,
    herramienta VARCHAR(20) NOT NULL,
    tamano_mm VARCHAR(20) NOT NULL,
    estado VARCHAR(40) NOT NULL DEFAULT 'En progreso',
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_proyecto_nombre (nombre_proyecto)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS insumos_tienda (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre_insumo VARCHAR(160) NOT NULL,
    descripcion VARCHAR(255) NOT NULL,
    precio_clp INT UNSIGNED NOT NULL,
    stock INT UNSIGNED NOT NULL DEFAULT 0,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_insumo_nombre (nombre_insumo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO proyectos_tejido
    (nombre_proyecto, patron_utilizado, tipo_lana, herramienta, tamano_mm, estado)
VALUES
    ('Cárdigan negro con rayas moradas', 'Patrón propio top-down con mangas globo', 'Lana de oveja Corriedale 100%', 'Palillos', '5.0 mm', 'En progreso'),
    ('Bufanda trenzada otoño', 'Diagrama de trenzas clásico', 'Merino teñido a mano ombré', 'Palillos', '4.5 mm', 'Bloqueo y terminaciones'),
    ('Bolso granny squares', 'Cuadrados de la abuela unidos en espiral', 'Acrílico Revesderecho Colors', 'Crochet', '8.0 mm', 'En progreso');

INSERT IGNORE INTO insumos_tienda
    (nombre_insumo, descripcion, precio_clp, stock)
VALUES
    ('Ovillo Merino natural 100 g', 'Lana suave de origen merino, tono natural.', 12990, 18),
    ('Ovillo Corriedale teñido 100 g', 'Corriedale chilena en tonos lavanda y terracota.', 10990, 12),
    ('Set de palillos circulares intercambiables', 'Set de 4 mm a 12 mm con cables y estuche.', 42990, 7),
    ('Ganchillo ergonómico 5 mm', 'Mango cómodo para largas sesiones de crochet.', 5990, 15),
    ('Marcadores de puntos (set x 20)', 'Marcadores reutilizables para tejido y crochet.', 2990, 30),
    ('Agujas laneras (set x 3)', 'Agujas de punta roma para unir y esconder hebras.', 2490, 25);
