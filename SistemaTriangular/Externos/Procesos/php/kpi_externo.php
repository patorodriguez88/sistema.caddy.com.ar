<?php
// Externos → Envíos → órdenes de un repartidor: indicadores del transportista en el rango elegido (SC, IR, CPS,
// CPO), comparados con el total de externos, con el semáforo del catálogo de Home → Indicadores.
// Mismo cálculo que Indicadores (Inicio/php/kpi_calculo.php).
include_once __DIR__ . '/../../../Conexion/Conexioni.php';
require_once __DIR__ . '/../../../Inicio/php/kpi_calculo.php';
header('Content-Type: application/json; charset=utf-8');

$id = (int) ($_POST['id'] ?? 0);
$desde = (string) ($_POST['Desde'] ?? '');
$hasta = (string) ($_POST['Hasta'] ?? '');
$fecha = '/^\d{4}-\d{2}-\d{2}$/';
if ($id <= 0 || !preg_match($fecha, $desde) || !preg_match($fecha, $hasta)) { echo json_encode(['ok' => false]); exit; }

try {
    $cat = kpi_catalogo_de($mysqli, ['SC', 'IR', 'CPS', 'CPO']);
    $r = kpi_externo_rango($mysqli, $id, $desde, $hasta);
    foreach (['externo', 'todos'] as $q) {
        foreach ($r[$q] as $s => $v) $r[$q][$s]['color'] = isset($cat[$s]) ? kpi_semaforo($cat[$s], $v['valor']) : null;
    }
    $r['catalogo'] = array_map(fn($k) => ['Nombre' => $k['Nombre'], 'Formula' => $k['Formula'], 'Objetivo' => $k['Objetivo'], 'Unidad' => $k['Unidad']], $cat);
} catch (Throwable $e) {
    error_log('kpi_externo: ' . $e->getMessage());
    echo json_encode(['ok' => false]);
    exit;
}
echo json_encode(['ok' => true] + $r, JSON_UNESCAPED_UNICODE);
