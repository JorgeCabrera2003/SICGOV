<?php

namespace App\Controllers;

use App\Helpers\Helper;
use App\Services\ReportService;
use App\Services\MarIaService;
use App\Models\System\Reservacion;
use App\Models\Security\Usuario;
use App\Models\System\Producto;
use App\Models\System\Cliente;
use App\Models\System\Asistencia;
use App\Models\Security\Bitacora;
use App\Core\Database;
use PDO;

if (!function_exists('App\Controllers\generarReporte')) {
    function generarReporte(string $tipo)
    {
        $isAjax = (
            !empty($_SERVER['HTTP_X_REQUESTED_WITH']) &&
            strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest'
        ) || (($_POST['ajax'] ?? '') === '1');

        $responderError = static function (
            string $codigoError,
            string $titulo,
            string $mensaje,
            string $icono = 'warning'
        ) use ($isAjax): void {
            if (ob_get_length()) {
                ob_clean();
            }

            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'status' => 'error',
                    'code' => $codigoError,
                    'icon' => $icono,
                    'title' => $titulo,
                    'message' => $mensaje
                ]);
                return;
            }

            $redirectBase = rtrim(BASE_URL, '/');
            header("Location: {$redirectBase}/?page=Reporte&type=reportes&error={$codigoError}&msg=" . urlencode($mensaje));
        };

        try {
            $datosUsuario = Helper::getDatosUsuario();

            // Parámetros de configuración
            $paper = $_POST['paper'] ?? 'letter';
            $orientation = $_POST['orientation'] ?? 'portrait';
            $resumen = $_POST['resumen'] ?? '';
            $fecha_inicio = trim($_POST['fecha_inicio'] ?? '') ?: null;
            $fecha_fin = trim($_POST['fecha_fin'] ?? '') ?: null;

            if ($fecha_inicio && $fecha_fin && strtotime($fecha_inicio) > strtotime($fecha_fin)) {
                $responderError(
                    'rango_invalido',
                    'Rango de fechas inválido',
                    'La fecha de inicio no puede ser mayor que la fecha de fin.',
                    'warning'
                );
                return;
            }

            $logoPath = BASE_PATH . '/public/assets/img/logo.png';
            $logoBase64 = '';
            if (extension_loaded('gd') && file_exists($logoPath)) {
                $type_img = pathinfo($logoPath, PATHINFO_EXTENSION);
                $data_img = file_get_contents($logoPath);
                $logoBase64 = 'data:image/' . $type_img . ';base64,' . base64_encode($data_img);
            }

            $info = [
                'usuario' => trim(($datosUsuario['nombre'] ?? '') . ' ' . ($datosUsuario['apellido'] ?? '')),
                'titulo' => 'Reporte del Sistema',
                'subtitulo' => 'Información generada dinámicamente',
                'resumen' => $resumen,
                'logo' => $logoBase64
            ];

            if ($fecha_inicio && $fecha_fin) {
                $info['subtitulo'] .= " | Periodo: " . date('d/m/Y', strtotime($fecha_inicio)) . " al " . date('d/m/Y', strtotime($fecha_fin));
            }

            $filtrosFecha = ($fecha_inicio && $fecha_fin)
                ? ['desde' => $fecha_inicio, 'hasta' => $fecha_fin]
                : [];

            // Definición universal del reporte
            $configReporte = match ($tipo) {
                'reservaciones' => [
                    'titulo' => 'Listado de Reservaciones',
                    'columns' => ['Fecha', 'Hora Inicio', 'Hora Fin', 'Cliente', 'Estado'],
                    'fetch' => fn() => (new Reservacion())->Transaccion([
                        'peticion' => 'listar',
                        'filtros' => $filtrosFecha
                    ]),
                    'map' => fn($r) => [
                        date('d/m/Y', strtotime($r['start'])),
                        date('h:i A', strtotime($r['start'])),
                        date('h:i A', strtotime($r['end'])),
                        $r['title'] ?? '-',
                        $r['extendedProps']['estado'] ?? 'N/A'
                    ]
                ],
                'usuarios' => [
                    'titulo' => 'Reporte de Usuarios del Sistema',
                    'columns' => ['Cédula', 'Nombre Completo', 'Username', 'Rol', 'Último Acceso'],
                    'fetch' => fn() => (new Usuario())->Transaccion(['peticion' => 'consultar']),
                    'map' => fn($u) => [
                        $u['cedula'] ?? '-',
                        trim(($u['nombre'] ?? '') . ' ' . ($u['apellido'] ?? '')),
                        $u['username'] ?? '-',
                        $u['rol'] ?? 'N/A',
                        !empty($u['ultimo_acceso']) ? date('d/m/Y h:i A', strtotime($u['ultimo_acceso'])) : 'Nunca'
                    ]
                ],
                'productos' => [
                    'titulo' => 'Inventario de Productos (Menú)',
                    'columns' => ['ID', 'Nombre', 'Categoría', 'Precio'],
                    'fetch' => fn() => (new Producto())->ConsultarTodos($filtrosFecha),
                    'map' => fn($p) => [
                        $p['id_producto'] ?? '-',
                        $p['nombre_producto'] ?? '-',
                        $p['nombre_categoria'] ?? $p['categoria_nombre'] ?? 'Sin categoría',
                        'Bs. ' . number_format((float)($p['precio'] ?? $p['precio_producto'] ?? 0), 2)
                    ]
                ],
                'mesas' => [
                    'titulo' => 'Reporte de Distribución de Mesas',
                    'columns' => ['Número', 'Área / Ubicación', 'Capacidad', 'Estado Actual'],
                    'fetch' => fn() => (new \App\Models\System\Mesas())->Transaccion(['peticion' => 'consultar']),
                    'map' => fn($m) => [
                        'Mesa #' . ($m['numero_mesa'] ?? '-'),
                        $m['area_nombre'] ?? 'Sin área asignada',
                        ($m['capacidad'] ?? 0) . ' personas',
                        $m['estado'] ?? 'DISPONIBLE'
                    ]
                ],
                default => null
            };

            if (!$configReporte) {
                $responderError(
                    'tipo_invalido',
                    'Tipo de reporte no válido',
                    'El tipo de reporte solicitado no es válido o no se encuentra disponible.',
                    'error'
                );
                return;
            }

            // Ejecución Universal del Reporte (Principio de Eficiencia)
            $res = $configReporte['fetch']();
            $info['titulo'] = $configReporte['titulo'];
            $data_rows = [];

            if (($res['estado'] ?? 0) == 1) {
                $raw_data = $res['response']['datos'] ?? [];
                foreach ($raw_data as $row) {
                    $data_rows[] = $configReporte['map']($row);
                }
            } else {
                $responderError(
                    'error_consulta',
                    'Error al obtener datos',
                    $res['response']['mensaje'] ?? 'No se pudieron consultar los datos solicitados para este reporte.',
                    'error'
                );
                return;
            }

            if (empty($data_rows)) {
                $responderError(
                    'sin_datos',
                    'Sin datos disponibles',
                    'No existen los datos solicitados para generar el reporte PDF.',
                    'warning'
                );
                return;
            }

            $reportService = new ReportService();
            if (ob_get_length()) {
                ob_clean();
            }
            $reportService->setup($info, $configReporte['columns'], $data_rows, ['orientation' => $orientation, 'paper' => $paper])
                          ->render("Reporte_{$tipo}_" . date('Ymd') . ".pdf");
        } catch (\Throwable $e) {
            Helper::ErrorLog("Error al generar reporte ({$tipo}): " . $e->getMessage() . " en " . $e->getFile() . " línea " . $e->getLine());
            $responderError(
                'error_interno',
                'Error al generar el reporte',
                'No existen los datos solicitados o ocurrió un error al procesar el reporte PDF.',
                'error'
            );
        }
    }
}

$type = $_REQUEST['type'] ?? 'reportes';
$peticion = $_POST['peticion'] ?? ($_GET['action'] ?? $_POST['action'] ?? '');

if ($type === 'reportes') {
    Helper::verificarSesion();

    if ($peticion === 'generar') {
        generarReporte($_POST['tipo'] ?? '');
        exit;
    }

    if ($peticion === 'mar_ia') {
        header('Content-Type: application/json');
        try {
            $mensaje = trim($_POST['mensaje'] ?? '');
            if (empty($mensaje)) {
                echo json_encode(['status' => 'error', 'message' => 'El mensaje está vacío.']);
                exit;
            }

            $datosUsuario = Helper::getDatosUsuario();
            $cedula = $datosUsuario['cedula'] ?? 'Sistema';

            $mariaService = new MarIaService();
            $res = $mariaService->consultar($cedula, $mensaje);

            if (isset($res['error']) && !empty($res['error'])) {
                echo json_encode(['status' => 'error', 'message' => $res['error']]);
                exit;
            }

            if (!isset($res['documento_config']['filas']) || empty($res['documento_config']['filas'])) {
                echo json_encode([
                    'status' => 'success',
                    'message' => 'No se encontraron datos para generar el reporte.',
                    'pdf_url' => null
                ]);
                exit;
            }

            // Preparar generación del reporte PDF
            $reportService = new ReportService();
            $metadata = $res['metadata'];
            
            // Añadir logo si existe
            $logoPath = BASE_PATH . '/public/assets/img/logo.png';
            $logoBase64 = '';
            if (extension_loaded('gd') && file_exists($logoPath)) {
                $type_img = pathinfo($logoPath, PATHINFO_EXTENSION);
                $data_img = file_get_contents($logoPath);
                $logoBase64 = 'data:image/' . $type_img . ';base64,' . base64_encode($data_img);
            }

            $info = [
                'usuario' => $metadata['usuario'] ?? $cedula,
                'titulo' => $metadata['titulo'] ?? 'Reporte IA',
                'subtitulo' => 'Generado por MAR-IA | Periodo: ' . ($metadata['periodo'] ?? date('d/m/Y')),
                'resumen' => '',
                'logo' => $logoBase64
            ];

            $reportService->setup(
                $info, 
                $res['documento_config']['columnas'], 
                $res['documento_config']['filas']
            );

            $pdfContent = $reportService->getOutput();
            
            $tmpDir = BASE_PATH . '/public/assets/tmp';
            if (!is_dir($tmpDir)) {
                mkdir($tmpDir, 0777, true);
            }
            
            $filename = 'reporte_maria_' . date('Ymd_His') . '_' . rand(100, 999) . '.pdf';
            $filepath = $tmpDir . '/' . $filename;
            
            file_put_contents($filepath, $pdfContent);
            $pdfUrl = BASE_URL . '/assets/tmp/' . $filename;

            echo json_encode([
                'status' => 'success',
                'message' => '¡Reporte generado con éxito! Haz clic en el botón de abajo para visualizarlo.',
                'pdf_url' => $pdfUrl
            ]);
        } catch (\Exception $e) {
            echo json_encode(['status' => 'error', 'message' => 'Error interno: ' . $e->getMessage()]);
        }
        exit;
    }

        Helper::cargarVista(
            'reports/index',
            'Centro de Reportes - SICGOV',
            [
                'extra_css' => [BASE_URL . '/assets/css/reportes.css'],
                'extra_js_modules' => [BASE_URL . '/assets/js/Controllers/ReporteController.js']
            ]
        );
    }
elseif ($type === 'estadistica') {
    Helper::verificarSesion();

    $action = $peticion;

    if ($action === 'data') {
            header('Content-Type: application/json');
            try {
                $modeloEstadistica = new \App\Models\System\Estadistica();
                $datosDashboard = $modeloEstadistica->ObtenerDatosDashboard($_REQUEST);
                
                echo json_encode(array_merge(['success' => true], $datosDashboard));

            } catch (\Exception $e) {
                echo json_encode([
                    'success' => false,
                    'message' => 'Error al recopilar estadísticas: ' . $e->getMessage()
                ]);
            }
            exit;
        }

        Helper::cargarVista(
            'reports/estadistica',
            'Estadísticas del Sistema - SICGOV',
            [
                'extra_css' => [
                    BASE_URL . '/assets/css/reportes.css',
                    BASE_URL . '/assets/css/estadistica.css'
                ],
                'extra_js' => [
                    BASE_URL . '/assets/js/Controllers/EstadisticaController.js'
                ]
            ]
        );

} // end of estadistica logic

