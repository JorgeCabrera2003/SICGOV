<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
require_once $root . '/database/seeders/VenezuelaRichDataSeeder.php';

if (!defined('BASE_PATH')) {
    define('BASE_PATH', $root);
}
if (!defined('DS')) {
    define('DS', DIRECTORY_SEPARATOR);
}

$dotenv = Dotenv\Dotenv::createImmutable(BASE_PATH);
$dotenv->safeLoad();

$host = $_ENV['DB_HOST'] ?? '127.0.0.1';
$port = $_ENV['DB_PORT'] ?? '3306';
$user = $_ENV['DB_USER'] ?? 'root';
$pass = $_ENV['DB_PASS'] ?? '';
$sysDb = $_ENV['DB_NAME_SYSTEM'] ?? 'goobv-sistema-test';
$usrDb = $_ENV['DB_NAME_USER'] ?? 'goobv-usuarios-test';

$biz = new PDO("mysql:host={$host};port={$port};dbname={$sysDb};charset=utf8mb4", $user, $pass);
$sec = new PDO("mysql:host={$host};port={$port};dbname={$usrDb};charset=utf8mb4", $user, $pass);

$seeder = new \App\Database\Seeders\VenezuelaRichDataSeeder($biz, $sec);
$seedStats = $seeder->run();
echo "Seeder VE summary: " . json_encode($seedStats, JSON_UNESCAPED_UNICODE) . "\n";

$dash = (new \App\Models\System\Estadistica())->ObtenerDatosDashboard([]);
$kpis = $dash['kpis'] ?? [];
echo "Dashboard KPIs: " . json_encode($kpis, JSON_UNESCAPED_UNICODE) . "\n";

if (($kpis['totalPedidos'] ?? 0) < 100 || ($kpis['totalReservaciones'] ?? 0) < 50 || ($kpis['totalProductos'] ?? 0) < 25) {
    fwrite(STDERR, "ERROR: Dashboard KPIs below expected rich thresholds.\n");
    exit(1);
}

$checks = [
    'productos' => [
        'titulo' => 'Inventario de Productos (Menú)',
        'columns' => ['ID', 'Nombre', 'Categoría', 'Precio'],
        'fetch' => fn() => (new \App\Models\System\Producto())->ConsultarTodos(),
        'map' => fn($p) => [
            $p['id_producto'],
            $p['nombre_producto'],
            $p['nombre_categoria'] ?? $p['categoria_nombre'] ?? 'Sin categoría',
            'Bs. ' . number_format((float)($p['precio_producto'] ?? $p['precio'] ?? 0), 2),
        ],
    ],
    'reservaciones' => [
        'titulo' => 'Listado de Reservaciones',
        'columns' => ['Fecha', 'Hora Inicio', 'Hora Fin', 'Cliente', 'Estado'],
        'fetch' => fn() => (new \App\Models\System\Reservacion())->Transaccion(['peticion' => 'listar', 'filtros' => []]),
        'map' => fn($r) => [
            date('d/m/Y', strtotime($r['start'])),
            date('h:i A', strtotime($r['start'])),
            date('h:i A', strtotime($r['end'])),
            $r['title'],
            $r['extendedProps']['estado'] ?? 'N/A',
        ],
    ],
    'usuarios' => [
        'titulo' => 'Reporte de Usuarios del Sistema',
        'columns' => ['Cédula', 'Nombre Completo', 'Username', 'Rol', 'Último Acceso'],
        'fetch' => fn() => (new \App\Models\Security\Usuario())->Transaccion(['peticion' => 'consultar']),
        'map' => fn($u) => [
            $u['cedula'],
            ($u['nombre'] ?? '') . ' ' . ($u['apellido'] ?? ''),
            $u['username'],
            $u['rol'] ?? 'N/A',
            $u['ultimo_acceso'] ? date('d/m/Y h:i A', strtotime($u['ultimo_acceso'])) : 'Nunca',
        ],
    ],
    'mesas' => [
        'titulo' => 'Reporte de Distribución de Mesas',
        'columns' => ['Número', 'Área / Ubicación', 'Capacidad', 'Estado Actual'],
        'fetch' => fn() => (new \App\Models\System\Mesas())->Transaccion(['peticion' => 'consultar']),
        'map' => fn($m) => [
            'Mesa #' . $m['numero_mesa'],
            $m['area_nombre'] ?? 'Sin área asignada',
            $m['capacidad'] . ' personas',
            $m['estado'] ?? 'DISPONIBLE',
        ],
    ],
];

foreach ($checks as $tipo => $cfg) {
    $res = $cfg['fetch']();
    $rows = [];
    if (($res['estado'] ?? 0) == 1) {
        foreach (($res['response']['datos'] ?? []) as $row) {
            $rows[] = $cfg['map']($row);
        }
    }
    $rs = new \App\Services\ReportService();
    $rs->setup([
        'usuario' => 'CI Bot',
        'titulo' => $cfg['titulo'],
        'subtitulo' => 'CI/CD Verification',
        'resumen' => '',
        'logo' => '',
    ], $cfg['columns'], $rows);
    $pdf = $rs->getOutput();
    if ($rows === [] || substr($pdf, 0, 5) !== '%PDF-') {
        fwrite(STDERR, "ERROR: PDF verification failed for '{$tipo}'.\n");
        exit(1);
    }
    echo sprintf("PDF OK %-14s rows=%3d bytes=%6d\n", $tipo, count($rows), strlen($pdf));
}
