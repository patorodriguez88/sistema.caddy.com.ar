<?php
// Bloque "Calidad de servicio" del Tablero de la ficha del cliente: FDR (entregas fallidas) y OTD (entregas a tiempo)
// de los envíos de este cliente, por mes y en los últimos 90 días, con el semáforo del catálogo de indicadores
// (Home → Indicadores). Mismo cálculo que usa el CRM (Inicio/php/kpi_calculo.php).
include_once __DIR__ . '/../../../Conexion/Conexioni.php';
require_once __DIR__ . '/../../../Inicio/php/kpi_calculo.php';
header('Content-Type: application/json; charset=utf-8');

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) { echo json_encode(['ok' => false]); exit; }

try {
    $cat = kpi_catalogo_de($mysqli, ['FDR', 'OTD']);
    $r = kpi_servicio_cliente($mysqli, $id);
    $pintar = function (array $x) use ($cat) {
        foreach (['FDR', 'OTD'] as $s) {
            $x[$s]['color'] = isset($cat[$s]) ? kpi_semaforo($cat[$s], $x[$s]['valor']) : null;
        }
        return $x;
    };
    foreach ($r['meses'] as $k => $m) $r['meses'][$k] = $pintar($m);
    $r['ultimos90'] = $pintar($r['ultimos90']);
    $r['catalogo'] = array_map(fn($k) => ['Nombre' => $k['Nombre'], 'Formula' => $k['Formula'], 'Objetivo' => $k['Objetivo']], $cat);
} catch (Throwable $e) {
    error_log('kpi_cliente: ' . $e->getMessage());
    echo json_encode(['ok' => false]);
    exit;
}
echo json_encode(['ok' => true] + $r, JSON_UNESCAPED_UNICODE);
