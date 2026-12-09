<?php
// API de Home → Indicadores. Acciones (POST 'accion'):
//   datos   (tipo = mes|semana) → catálogo + períodos + valores + semáforo, empresa y por transportista externo
//   hoy     → FDR y salida a tiempo del día, para el Panel de Control
//   guardar (sigla, objetivo, verde, amarillo, duenio) → edita el catálogo; solo quien tiene Datos → Variables
// El cálculo tarda unos segundos (Seguimiento tiene ~1 millón de filas): se guarda 15 minutos en un archivo
// temporal por base y tipo de período; "refrescar=1" lo recalcula.
include_once __DIR__ . '/../../Conexion/Conexioni.php';
require_once __DIR__ . '/../../Menu/php/permisos_menu.php';
require_once __DIR__ . '/kpi_calculo.php';
header('Content-Type: application/json; charset=utf-8');

function kpi_out(array $r, int $http = 200): void
{
    http_response_code($http);
    echo json_encode($r, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!tieneMenuPermiso('Home', 'Indicadores')) kpi_out(['ok' => false, 'error' => 'No tenés permiso para ver los indicadores.'], 403);
$puedeEditar = tieneMenuPermiso('Datos', 'Variables');
$accion = (string) ($_POST['accion'] ?? '');

if ($accion === 'datos') {
    $tipo = ($_POST['tipo'] ?? '') === 'semana' ? 'semana' : 'mes';
    $periodos = kpi_periodos($tipo, $tipo === 'semana' ? 8 : 6);

    $catalogo = $mysqli->query("SELECT Sigla, Nombre, NombreEn, Formula, Unidad, Sentido, Objetivo, Verde, Amarillo, Duenio, Sistema, Grupo, Estado, Nota
                                FROM kpi_catalogo ORDER BY Orden")->fetch_all(MYSQLI_ASSOC);

    $db = (string) ($mysqli->query("SELECT DATABASE() AS d")->fetch_assoc()['d'] ?? '');
    $cache = sys_get_temp_dir() . '/kpi3_' . md5($db . '|' . $tipo . '|' . date('Y-m-d')) . '.json';
    $calc = null;
    if (empty($_POST['refrescar']) && is_file($cache) && time() - filemtime($cache) < 900) {
        $calc = json_decode((string) file_get_contents($cache), true);
    }
    if (!$calc) {
        $calc = kpi_calcular($mysqli, $tipo, $periodos) + ['calculado' => date('H:i')];
        @file_put_contents($cache, json_encode($calc));
    }

    // Semáforo de cada valor según el catálogo
    $porSigla = array_column($catalogo, null, 'Sigla');
    $pintar = function (array $valores) use ($porSigla) {
        foreach ($valores as $sigla => $porP) {
            if (!isset($porSigla[$sigla])) continue;
            foreach ($porP as $p => $v) $valores[$sigla][$p]['color'] = kpi_semaforo($porSigla[$sigla], $v['valor']);
        }
        return $valores;
    };
    $calc['empresa'] = $pintar($calc['empresa']);
    foreach ($calc['externos'] as $id => $x) $calc['externos'][$id]['valores'] = $pintar($x['valores']);
    $calc['repartidores'] = $calc['repartidores'] ?? [];
    $calc['rutas'] = $calc['rutas'] ?? [];
    foreach ($calc['rutas'] as $i => $x) $calc['rutas'][$i]['valores'] = $pintar($x['valores']);
    foreach ($calc['repartidores'] as $i => $x) $calc['repartidores'][$i]['valores'] = $pintar($x['valores']);

    kpi_out(['ok' => true, 'tipo' => $tipo, 'periodos' => array_values($periodos), 'hoy' => date('Y-m-d'),
             'catalogo' => $catalogo, 'puedeEditar' => $puedeEditar] + $calc);
}

// Panel de Control: FDR y salida a tiempo de hoy (sin caché: son dos consultas chicas sobre el día).
if ($accion === 'hoy') {
    $cat = kpi_catalogo_de($mysqli, ['FDR', 'PPC']);
    $h = kpi_hoy($mysqli);
    foreach (['FDR', 'PPC'] as $s) $h[$s]['color'] = isset($cat[$s]) ? kpi_semaforo($cat[$s], $h[$s]['valor']) : null;
    $h['catalogo'] = array_map(fn($k) => ['Nombre' => $k['Nombre'], 'Formula' => $k['Formula'], 'Objetivo' => $k['Objetivo']], $cat);
    kpi_out(['ok' => true, 'hora' => date('H:i')] + $h);
}

if ($accion === 'guardar') {
    if (!$puedeEditar) kpi_out(['ok' => false, 'error' => 'Solo quien administra Datos → Variables puede cambiar objetivos.'], 403);
    $sigla = (string) ($_POST['sigla'] ?? '');
    $num = function ($k) {
        $v = trim(str_replace(',', '.', (string) ($_POST[$k] ?? '')));
        return $v === '' ? null : (is_numeric($v) ? (float) $v : false);
    };
    $verde = $num('verde');
    $amarillo = $num('amarillo');
    if ($verde === false || $amarillo === false) kpi_out(['ok' => false, 'error' => 'Los límites del semáforo tienen que ser números.']);
    if (($verde === null) !== ($amarillo === null)) kpi_out(['ok' => false, 'error' => 'Completá los dos límites del semáforo, o ninguno.']);
    $objetivo = mb_substr(trim((string) ($_POST['objetivo'] ?? '')), 0, 40);
    $duenio = mb_substr(trim((string) ($_POST['duenio'] ?? '')), 0, 80);
    $usuario = mb_substr((string) ($_SESSION['Usuario'] ?? ''), 0, 60);
    $st = $mysqli->prepare("UPDATE kpi_catalogo SET Objetivo = ?, Verde = ?, Amarillo = ?, Duenio = ?, ActualizadoPor = ? WHERE Sigla = ?");
    $st->bind_param('sddsss', $objetivo, $verde, $amarillo, $duenio, $usuario, $sigla);
    $st->execute();
    $ok = $st->affected_rows >= 0;
    $st->close();
    kpi_out(['ok' => $ok]);
}

kpi_out(['ok' => false, 'error' => 'Acción desconocida.'], 400);
