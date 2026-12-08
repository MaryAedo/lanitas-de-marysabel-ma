<?php
declare(strict_types=1);

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function getAvailabilityZone(): string
{
    $context = stream_context_create([
        'http' => [
            'method' => 'PUT',
            'header' => "X-aws-ec2-metadata-token-ttl-seconds: 21600\r\n",
            'timeout' => 1,
        ],
    ]);
    $token = @file_get_contents(
        'http://169.254.169.254/latest/api/token',
        false,
        $context
    );

    if ($token === false || $token === '') {
        return 'No disponible';
    }

    $context = stream_context_create([
        'http' => [
            'header' => 'X-aws-ec2-metadata-token: ' . trim($token) . "\r\n",
            'timeout' => 1,
        ],
    ]);
    $zone = @file_get_contents(
        'http://169.254.169.254/latest/meta-data/placement/availability-zone',
        false,
        $context
    );

    return $zone === false || trim($zone) === '' ? 'No disponible' : trim($zone);
}

function tableExists(PDO $pdo, string $table): bool
{
    $statement = $pdo->prepare(
        'SELECT 1 FROM information_schema.tables
         WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1'
    );
    $statement->execute([$table]);

    return $statement->fetchColumn() !== false;
}

function initializeDatabase(PDO $pdo): void
{
    $projectsExisted = tableExists($pdo, 'proyectos_tejido');
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS proyectos_tejido (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    if (!$projectsExisted) {
        $projects = [
            ['Cárdigan negro con rayas moradas', 'Patrón propio top-down con mangas globo', 'Lana de oveja Corriedale 100%', 'Palillos', '5.0 mm', 'En progreso'],
            ['Bufanda trenzada otoño', 'Diagrama de trenzas clásico', 'Merino teñido a mano ombré', 'Palillos', '4.5 mm', 'Bloqueo y terminaciones'],
            ['Bolso granny squares', 'Cuadrados de la abuela unidos en espiral', 'Acrílico Revesderecho Colors', 'Crochet', '8.0 mm', 'En progreso'],
        ];
        $statement = $pdo->prepare(
            'INSERT IGNORE INTO proyectos_tejido
                (nombre_proyecto, patron_utilizado, tipo_lana, herramienta, tamano_mm, estado)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        foreach ($projects as $project) {
            $statement->execute($project);
        }
    }

    $productsExisted = tableExists($pdo, 'insumos_tienda');
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS insumos_tienda (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            nombre_insumo VARCHAR(160) NOT NULL,
            descripcion VARCHAR(255) NOT NULL,
            precio_clp INT UNSIGNED NOT NULL,
            stock INT UNSIGNED NOT NULL DEFAULT 0,
            creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_insumo_nombre (nombre_insumo)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    if (!$productsExisted) {
        $products = [
            ['Ovillo Merino natural 100 g', 'Lana suave de origen merino, tono natural.', 12990, 18],
            ['Ovillo Corriedale teñido 100 g', 'Corriedale chilena en tonos lavanda y terracota.', 10990, 12],
            ['Set de palillos circulares intercambiables', 'Set de 4 mm a 12 mm con cables y estuche.', 42990, 7],
            ['Ganchillo ergonómico 5 mm', 'Mango cómodo para largas sesiones de crochet.', 5990, 15],
            ['Marcadores de puntos (set x 20)', 'Marcadores reutilizables para tejido y crochet.', 2990, 30],
            ['Agujas laneras (set x 3)', 'Agujas de punta roma para unir y esconder hebras.', 2490, 25],
        ];
        $statement = $pdo->prepare(
            'INSERT IGNORE INTO insumos_tienda
                (nombre_insumo, descripcion, precio_clp, stock)
             VALUES (?, ?, ?, ?)'
        );
        foreach ($products as $product) {
            $statement->execute($product);
        }
    }
}

function projectStatuses(): array
{
    return ['En progreso', 'Bloqueo y terminaciones', 'Completado'];
}

function redirectWithNotice(string $message, bool $isError = false): void
{
    $_SESSION['notice'] = $message;
    $_SESSION['notice_error'] = $isError;
    header('Location: index.php', true, 303);
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$s3BaseUrl = rtrim((string) (getenv('S3_BASE_URL') ?: 'https://web-static-ma-421627380147.s3.us-east-1.amazonaws.com'), '/');
$database = null;
$databaseError = false;

try {
    $dbHost = (string) getenv('DB_HOST');
    $dbName = (string) (getenv('DB_NAME') ?: 'lanitas_ma');
    $dbUser = (string) getenv('DB_USER');
    $dbPass = (string) getenv('DB_PASS');

    if ($dbHost === '' || $dbUser === '') {
        throw new RuntimeException('Falta configuración de conexión.');
    }

    $database = new PDO(
        'mysql:host=' . $dbHost . ';dbname=' . $dbName . ';charset=utf8mb4',
        $dbUser,
        $dbPass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
    initializeDatabase($database);
} catch (Throwable $exception) {
    $database = null;
    $databaseError = true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : '';
    if (!hash_equals((string) $_SESSION['csrf_token'], $submittedToken)) {
        redirectWithNotice('La solicitud expiró. Actualiza la página e inténtalo nuevamente.', true);
    }
    if ($database === null) {
        redirectWithNotice('La base de datos no está disponible por el momento. Inténtalo más tarde.', true);
    }

    try {
        $action = isset($_POST['action']) ? (string) $_POST['action'] : '';
        if ($action === 'create_project') {
            $project = [
                trim((string) ($_POST['nombre_proyecto'] ?? '')),
                trim((string) ($_POST['patron_utilizado'] ?? '')),
                trim((string) ($_POST['tipo_lana'] ?? '')),
                (string) ($_POST['herramienta'] ?? ''),
                (string) ($_POST['tamano_mm'] ?? ''),
                (string) ($_POST['estado'] ?? ''),
            ];
            if (
                in_array('', $project, true)
                || !in_array($project[3], ['Palillos', 'Crochet'], true)
                || !in_array($project[4], ['4.5 mm', '5.0 mm', '8.0 mm', '12.0 mm'], true)
                || !in_array($project[5], projectStatuses(), true)
                || mb_strlen($project[0]) > 160
                || mb_strlen($project[1]) > 200
                || mb_strlen($project[2]) > 160
            ) {
                redirectWithNotice('Revisa los datos del proyecto e inténtalo nuevamente.', true);
            }
            $statement = $database->prepare(
                'INSERT INTO proyectos_tejido
                    (nombre_proyecto, patron_utilizado, tipo_lana, herramienta, tamano_mm, estado)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $statement->execute($project);
            redirectWithNotice('Proyecto registrado correctamente.');
        }

        if ($action === 'update_project') {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            $status = (string) ($_POST['estado'] ?? '');
            if (!$id || !in_array($status, projectStatuses(), true)) {
                redirectWithNotice('No se pudo actualizar el estado del proyecto.', true);
            }
            $statement = $database->prepare('UPDATE proyectos_tejido SET estado = ? WHERE id = ?');
            $statement->execute([$status, $id]);
            redirectWithNotice('Estado del proyecto actualizado.');
        }

        if ($action === 'delete_project') {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            if (!$id) {
                redirectWithNotice('No se pudo eliminar el proyecto.', true);
            }
            $statement = $database->prepare('DELETE FROM proyectos_tejido WHERE id = ?');
            $statement->execute([$id]);
            redirectWithNotice('Proyecto eliminado.');
        }

        if ($action === 'buy_product') {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            if (!$id) {
                redirectWithNotice('No se pudo procesar la compra simulada.', true);
            }
            $database->beginTransaction();
            $statement = $database->prepare(
                'UPDATE insumos_tienda SET stock = stock - 1 WHERE id = ? AND stock > 0'
            );
            $statement->execute([$id]);
            if ($statement->rowCount() !== 1) {
                $database->rollBack();
                redirectWithNotice('Producto sin stock disponible.', true);
            }
            $database->commit();
            redirectWithNotice('¡Pedido simulado confirmado! El stock fue actualizado.');
        }

        redirectWithNotice('Acción no reconocida.', true);
    } catch (Throwable $exception) {
        if ($database !== null && $database->inTransaction()) {
            $database->rollBack();
        }
        redirectWithNotice('No fue posible completar la operación. Revisa los datos e inténtalo nuevamente.', true);
    }
}

$projects = [];
$products = [];
if ($database !== null) {
    try {
        $projects = $database->query(
            'SELECT id, nombre_proyecto, patron_utilizado, tipo_lana, herramienta, tamano_mm, estado
             FROM proyectos_tejido ORDER BY creado_en DESC, id DESC'
        )->fetchAll();
        $products = $database->query(
            'SELECT id, nombre_insumo, descripcion, precio_clp, stock FROM insumos_tienda ORDER BY id'
        )->fetchAll();
    } catch (Throwable $exception) {
        $databaseError = true;
    }
}

$notice = $_SESSION['notice'] ?? '';
$noticeError = $_SESSION['notice_error'] ?? false;
unset($_SESSION['notice'], $_SESSION['notice_error']);
$privateIp = $_SERVER['SERVER_ADDR'] ?? 'No disponible';
$hostname = gethostname() ?: 'No disponible';
$availabilityZone = getAvailabilityZone();
$csrfToken = (string) $_SESSION['csrf_token'];
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f6eee5">
    <link rel="stylesheet" href="<?= h($s3BaseUrl . '/styles.css') ?>">
    <title>Lanitas de Marysabel — Taller de Tejido &amp; Tienda de Insumos</title>
    <style>
        :root {
            color-scheme: light;
            --cream: #fbf7f0;
            --paper: #fffdf9;
            --terracotta: #a95f4d;
            --terracotta-dark: #804335;
            --lavender: #eee8f3;
            --ink: #392f2c;
            --muted: #766b66;
            --line: #e8ddd3;
            --green: #58785e;
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--cream); color: var(--ink); }
        .availability { background: #433a38; color: #f9f2eb; font-size: .79rem; padding: .6rem max(1rem, calc((100% - 1120px) / 2)); display: flex; flex-wrap: wrap; gap: .55rem 1.5rem; }
        .availability strong { color: #e8c1ad; font-weight: 600; }
        .wrap { max-width: 1120px; margin: auto; padding: 1.25rem 1.25rem 4rem; }
        .hero { display: grid; grid-template-columns: 1fr minmax(230px, 360px); gap: 2rem; align-items: center; padding: 2.8rem 0 2.2rem; }
        .brand { display: flex; align-items: center; gap: 1rem; }
        .logo { width: 68px; height: 68px; border-radius: 22px; background: var(--lavender); color: var(--terracotta); display: grid; place-items: center; font-family: Georgia, serif; font-size: 2rem; font-weight: 700; flex: none; }
        .logo img { width: 100%; height: 100%; object-fit: contain; border-radius: inherit; }
        h1 { font-family: Georgia, "Times New Roman", serif; font-size: clamp(2.2rem, 5vw, 3.8rem); line-height: 1.05; margin: 0; color: var(--terracotta-dark); }
        .subtitle { color: var(--muted); line-height: 1.6; margin: .8rem 0 0; max-width: 680px; }
        .banner { min-height: 150px; border-radius: 24px; background: linear-gradient(135deg, #e8dbea, #f3d9cc 55%, #f9eddb); display: grid; place-items: center; overflow: hidden; color: var(--terracotta-dark); text-align: center; padding: 1rem; position: relative; }
        .banner img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
        .banner-fallback { font-family: Georgia, serif; font-size: 1.5rem; }
        .banner-fallback span { display: block; font-family: inherit; font-size: .9rem; margin-top: .35rem; }
        .visually-hidden { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0; }
        .notice { border-radius: 12px; padding: .9rem 1rem; margin: 0 0 1.25rem; background: #e9f1e8; color: #36583d; }
        .notice.error { background: #f8e9e5; color: #843f32; }
        .db-warning { border-left: 4px solid var(--terracotta); padding: .85rem 1rem; background: #fff5ef; margin: 0 0 1.5rem; color: #70473d; }
        .section { margin-top: 1.6rem; }
        .section-heading { display: flex; justify-content: space-between; align-items: end; gap: 1rem; margin-bottom: 1rem; }
        h2 { font-family: Georgia, serif; font-size: 1.75rem; margin: 0; color: var(--terracotta-dark); }
        .section-heading p { color: var(--muted); margin: .3rem 0 0; }
        .panel, .product { background: var(--paper); border: 1px solid var(--line); border-radius: 18px; box-shadow: 0 5px 20px rgb(75 48 36 / 4%); }
        .panel { padding: 1.25rem; }
        form.grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .9rem; }
        label { display: grid; gap: .4rem; font-size: .88rem; font-weight: 600; color: #514541; }
        input, select { font: inherit; color: var(--ink); background: white; border: 1px solid #d9cbc1; border-radius: 9px; padding: .72rem .75rem; min-width: 0; }
        input:focus, select:focus { outline: 2px solid #c98d7d; outline-offset: 1px; }
        .wide { grid-column: span 2; }
        button { border: 0; border-radius: 9px; padding: .68rem .9rem; background: var(--terracotta); color: white; font: inherit; font-weight: 650; cursor: pointer; }
        button:hover { background: var(--terracotta-dark); }
        button.secondary { background: #eee8f3; color: #584660; }
        button.secondary:hover { background: #e2d6e9; }
        button.danger { background: #f7e9e5; color: #883f32; }
        button.danger:hover { background: #f0d7d0; }
        .submit-row { grid-column: 1 / -1; display: flex; justify-content: flex-end; }
        .table-scroll { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; min-width: 760px; }
        th, td { padding: .85rem .75rem; border-bottom: 1px solid var(--line); text-align: left; vertical-align: top; }
        th { color: var(--muted); font-size: .78rem; letter-spacing: .04em; text-transform: uppercase; }
        td { font-size: .9rem; }
        td small { display: block; color: var(--muted); line-height: 1.45; margin-top: .2rem; }
        .inline-form { display: flex; align-items: center; gap: .4rem; }
        .inline-form select { padding: .55rem; }
        .status { display: inline-block; padding: .28rem .55rem; border-radius: 99px; background: #edf2e8; color: #49614b; font-size: .78rem; }
        .empty { color: var(--muted); text-align: center; padding: 1.5rem; }
        .catalog { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 1rem; }
        .product { padding: 1.2rem; display: flex; flex-direction: column; min-height: 220px; }
        .product-icon { width: 44px; height: 44px; border-radius: 14px; background: var(--lavender); display: grid; place-items: center; font-size: 1.45rem; margin-bottom: .85rem; }
        .product h3 { margin: 0; font-size: 1.05rem; }
        .product p { color: var(--muted); line-height: 1.5; margin: .45rem 0 1rem; font-size: .9rem; }
        .product-bottom { display: flex; justify-content: space-between; align-items: center; gap: .6rem; margin-top: auto; }
        .price { color: var(--terracotta-dark); font-weight: 750; }
        .stock { color: var(--muted); font-size: .8rem; }
        .footer { margin-top: 3rem; padding-top: 1rem; border-top: 1px solid var(--line); color: var(--muted); font-size: .82rem; text-align: center; }
        @media (max-width: 760px) {
            .hero { grid-template-columns: 1fr; gap: 1.25rem; padding-top: 2rem; }
            .banner { min-height: 120px; }
            form.grid, .catalog { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .section-heading { align-items: start; flex-direction: column; }
        }
        @media (max-width: 520px) {
            .wrap { padding-inline: 1rem; }
            form.grid, .catalog { grid-template-columns: 1fr; }
            .wide { grid-column: span 1; }
            .brand { align-items: flex-start; }
            .logo { width: 54px; height: 54px; border-radius: 17px; }
        }
    </style>
</head>
<body>
<div class="availability" aria-label="Información de alta disponibilidad">
    <span><strong>IP privada</strong> <?= h($privateIp) ?></span>
    <span><strong>Hostname</strong> <?= h($hostname) ?></span>
    <span><strong>Zona de disponibilidad</strong> <?= h($availabilityZone) ?></span>
</div>
<main class="wrap">
    <header class="hero">
        <div>
            <div class="brand">
                <div class="logo" aria-label="Logotipo de Lanitas de Marysabel">
                    <span aria-hidden="true">M</span>
                    <img src="<?= h($s3BaseUrl . '/logo.jpeg') ?>" alt="Logotipo de Lanitas de Marysabel" onerror="this.remove()">
                </div>
                <h1>Lanitas de Marysabel</h1>
            </div>
            <p class="subtitle">Bitácora de Proyectos en Curso &amp; Tienda de Insumos (Arquitectura 3 Capas AWS - MA)</p>
        </div>
        <div class="banner">
            <div class="banner-fallback">Un ovillo, mil ideas<span>Taller de tejido &amp; tienda de insumos</span></div>
            <img src="<?= h($s3BaseUrl . '/banner.jpeg') ?>" alt="Banner del taller Lanitas de Marysabel" onerror="this.remove()">
        </div>
    </header>

    <?php if ($notice !== ''): ?>
        <div class="notice<?= $noticeError ? ' error' : '' ?>" role="status"><?= h($notice) ?></div>
    <?php endif; ?>
    <?php if ($databaseError): ?>
        <div class="db-warning" role="status">No se pudo conectar con Amazon RDS. La página sigue disponible; verifica la configuración y conectividad de la base de datos.</div>
    <?php endif; ?>

    <section class="section" aria-labelledby="projects-title">
        <div class="section-heading">
            <div>
                <h2 id="projects-title">Proyectos de tejido en curso</h2>
                <p>Tu bitácora creativa, conectada en tiempo real con Amazon RDS.</p>
            </div>
        </div>
        <div class="panel">
            <?php if ($database !== null): ?>
                <form class="grid" method="post">
                    <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                    <input type="hidden" name="action" value="create_project">
                    <label class="wide">Nombre del proyecto
                        <input name="nombre_proyecto" maxlength="160" placeholder="Cárdigan negro con rayas moradas" required>
                    </label>
                    <label>Patrón utilizado
                        <input name="patron_utilizado" maxlength="200" placeholder="Patrón propio top-down" required>
                    </label>
                    <label>Tipo de lana
                        <input name="tipo_lana" maxlength="160" placeholder="Lana de oveja Corriedale 100%" required>
                    </label>
                    <label>Herramienta
                        <select name="herramienta" required><option value="">Selecciona…</option><option>Palillos</option><option>Crochet</option></select>
                    </label>
                    <label>Tamaño de aguja
                        <select name="tamano_mm" required><option value="">Selecciona…</option><option>4.5 mm</option><option>5.0 mm</option><option>8.0 mm</option><option>12.0 mm</option></select>
                    </label>
                    <label>Estado
                        <select name="estado" required><?php foreach (projectStatuses() as $status): ?><option><?= h($status) ?></option><?php endforeach; ?></select>
                    </label>
                    <div class="submit-row"><button type="submit">Registrar proyecto</button></div>
                </form>
            <?php else: ?>
                <p class="empty">El formulario estará disponible cuando se conecte Amazon RDS.</p>
            <?php endif; ?>
        </div>
        <div class="panel table-scroll" style="margin-top: 1rem">
            <?php if ($database !== null && count($projects) > 0): ?>
                <table>
                    <thead><tr><th>Proyecto</th><th>Material &amp; técnica</th><th>Estado</th><th>Acciones</th></tr></thead>
                    <tbody>
                    <?php foreach ($projects as $project): ?>
                        <tr>
                            <td><strong><?= h($project['nombre_proyecto']) ?></strong></td>
                            <td><?= h($project['tipo_lana']) ?><small><?= h($project['patron_utilizado']) ?> · <?= h($project['herramienta']) ?> · <?= h($project['tamano_mm']) ?></small></td>
                            <td><span class="status"><?= h($project['estado']) ?></span></td>
                            <td>
                                <form class="inline-form" method="post">
                                    <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                    <input type="hidden" name="action" value="update_project">
                                    <input type="hidden" name="id" value="<?= h($project['id']) ?>">
                                    <label class="visually-hidden" for="estado-<?= h($project['id']) ?>">Estado de <?= h($project['nombre_proyecto']) ?></label>
                                    <select id="estado-<?= h($project['id']) ?>" name="estado"><?php foreach (projectStatuses() as $status): ?><option<?= $project['estado'] === $status ? ' selected' : '' ?>><?= h($status) ?></option><?php endforeach; ?></select>
                                    <button class="secondary" type="submit">Actualizar</button>
                                </form>
                                <form method="post" style="margin-top: .45rem" onsubmit="return confirm('¿Eliminar este proyecto?')">
                                    <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                    <input type="hidden" name="action" value="delete_project">
                                    <input type="hidden" name="id" value="<?= h($project['id']) ?>">
                                    <button class="danger" type="submit">Eliminar</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php elseif ($database !== null): ?>
                <p class="empty">Aún no hay proyectos. ¡Registra el primero!</p>
            <?php else: ?>
                <p class="empty">Los proyectos aparecerán aquí al restablecerse la conexión con RDS.</p>
            <?php endif; ?>
        </div>
    </section>

    <section class="section" aria-labelledby="shop-title">
        <div class="section-heading">
            <div>
                <h2 id="shop-title">Tienda de insumos</h2>
                <p>Un pequeño catálogo para seguir tejiendo. Las compras son una simulación sin cobro.</p>
            </div>
        </div>
        <?php if ($database !== null && count($products) > 0): ?>
            <div class="catalog">
                <?php foreach ($products as $index => $product): ?>
                    <article class="product">
                        <div class="product-icon" aria-hidden="true"><?= ['🧶', '🧵', '🪡', '🪝', '📍', '🪢'][$index % 6] ?></div>
                        <h3><?= h($product['nombre_insumo']) ?></h3>
                        <p><?= h($product['descripcion']) ?></p>
                        <div class="product-bottom">
                            <div><div class="price">$<?= h(number_format((int) $product['precio_clp'], 0, ',', '.')) ?> CLP</div><div class="stock">Stock: <?= h($product['stock']) ?></div></div>
                            <form method="post">
                                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                <input type="hidden" name="action" value="buy_product">
                                <input type="hidden" name="id" value="<?= h($product['id']) ?>">
                                <button type="submit"<?= (int) $product['stock'] < 1 ? ' disabled' : '' ?>>Simular Compra (Descontar Stock)</button>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php elseif ($database !== null): ?>
            <div class="panel empty">El catálogo estará disponible pronto.</div>
        <?php else: ?>
            <div class="panel empty">El catálogo aparecerá aquí al restablecerse la conexión con RDS.</div>
        <?php endif; ?>
    </section>

    <footer class="footer">Lanitas de Marysabel · Arquitectura de 3 capas en AWS · MA</footer>
</main>
</body>
</html>
