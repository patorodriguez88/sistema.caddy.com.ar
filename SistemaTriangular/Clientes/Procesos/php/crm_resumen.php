<?php
// Bloque "CRM" en el Tablero de la ficha del cliente: responsable, salud, último contacto y oportunidades,
// con el botón "Abrir en CRM". La salud se calcula con el MISMO código del CRM (inc/salud.php), que vive en la
// carpeta del CRM al lado de la del sistema en el hosting (repo crm-caddy). Si el CRM no está en este servidor
// o sus tablas todavía no existen, responde crm=false y el bloque no se muestra.
include_once __DIR__ . '/../../../Conexion/Conexioni.php';
header('Content-Type: application/json; charset=utf-8');

function crm_carpeta(): ?string
{
    $docroot = dirname(__DIR__, 4);              // carpeta del sitio del sistema
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    $candidatos = (($_SERVER['SERVER_NAME'] ?? '') === 'localhost')
        ? [$docroot . '/crm']
        : [dirname($docroot) . '/' . (str_contains($host, 'sandbox') ? 'sandbox.crm.caddy.com.ar' : 'crm.caddy.com.ar')];
    foreach ($candidatos as $c) {
        if (is_file($c . '/inc/salud.php')) return $c;
    }
    return null;
}

$id = (int) ($_POST['id'] ?? 0);
$carpeta = crm_carpeta();
if ($id <= 0 || !$carpeta) { echo json_encode(['crm' => false]); exit; }

if (!function_exists('crm_pesos')) {
    function crm_pesos(float $n, int $dec = 0): string { return '$ ' . number_format($n, $dec, ',', '.'); }
}

try {
    require_once __DIR__ . '/../../../Inicio/php/kpi_calculo.php'; // la salud usa el FDR/OTD del cliente
    require_once $carpeta . '/inc/salud.php';
    $m = crm_metricas($mysqli, [$id])[$id] ?? null;

    $responsable = null;
    if (!empty($m['idResponsable'])) {
        $st = $mysqli->prepare("SELECT TRIM(CONCAT(IFNULL(Nombre,''), ' ', IFNULL(Apellido,''))) AS n FROM usuarios WHERE id = ?");
        $st->bind_param('i', $m['idResponsable']);
        $st->execute();
        $responsable = $st->get_result()->fetch_assoc()['n'] ?? null;
        $st->close();
    }

    $st = $mysqli->prepare("SELECT i.Tipo, i.Nota, i.Fecha, TRIM(CONCAT(IFNULL(u.Nombre,''), ' ', IFNULL(u.Apellido,''))) AS quien
                            FROM crm_interacciones i LEFT JOIN usuarios u ON u.id = i.idUsuario
                            WHERE i.idCliente = ? AND i.Eliminado = 0 ORDER BY i.Fecha DESC LIMIT 1");
    $st->bind_param('i', $id);
    $st->execute();
    $ultimo = $st->get_result()->fetch_assoc();
    $st->close();

    $st = $mysqli->prepare("SELECT COUNT(*) AS n, IFNULL(SUM(ValorMensual), 0) AS v FROM crm_oportunidades
                            WHERE idCliente = ? AND Eliminado = 0 AND Etapa NOT IN ('ganada', 'perdida')");
    $st->bind_param('i', $id);
    $st->execute();
    $ops = $st->get_result()->fetch_assoc();
    $st->close();
} catch (Throwable $e) {
    error_log('crm_resumen: ' . $e->getMessage());
    echo json_encode(['crm' => false]);
    exit;
}

echo json_encode([
    'crm' => true,
    'responsable' => $responsable,
    'nivel' => $m['nivel'] ?? null,
    'score' => $m['score'] ?? null,
    'motivo' => $m['motivos'][0] ?? null,
    'ultimo' => $ultimo ? [
        'tipo' => $ultimo['Tipo'], 'quien' => $ultimo['quien'],
        'fecha' => date('d/m/Y', strtotime($ultimo['Fecha'])),
        'nota' => mb_strimwidth((string) $ultimo['Nota'], 0, 140, '…'),
    ] : null,
    'oportunidades' => (int) $ops['n'],
    'oportunidadesValor' => round((float) $ops['v']),
], JSON_UNESCAPED_UNICODE);
