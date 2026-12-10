<?php
// API de Logística → Plan de Salidas (POST 'accion'):
//   datos              → configuración, plan por recorrido (días, hora, localidades), excepciones próximas, listas para elegir
//   cobertura          → localidades del interior con envíos en las últimas 8 semanas y si tienen salida planificada
//   dia                (recorrido, dia 1-7, activo, hora) → prende/apaga un día de un recorrido
//   quitar_recorrido   (recorrido) → lo saca del plan (días y localidades)
//   localidad          (recorrido, idLocalidad, quitar) → agrega o quita una localidad de un recorrido
//   excepcion          (fecha, tipo, recorrido, hora, nota) / excepcion_borrar (id)
//   config             (clave, valor)
//   probar             (alta, flex, localidad) → fecha prometida con la regla que aplicó
//   vincular           (textos[], idLocalidad | nueva + cp, corregir) → nombres mal escritos → una localidad (alias)
//   envios_nombre      (textos[]) → envíos de la ventana con esos nombres, con la localidad sugerida por el domicilio
//   asignar_envios     (asignar[idEnvio] = idLocalidad) → corrige la localidad de esos envíos, uno por uno
//   mapa               (geocodificar) → localidades del interior con coordenadas, envíos y recorridos que las pisan
//   precargar          → arma el plan con las salidas y entregas reales de las últimas 8 semanas (no toca lo cargado a mano)
include_once __DIR__ . '/../../../Conexion/Conexioni.php';
require_once __DIR__ . '/../../../Menu/php/permisos_menu.php';
require_once __DIR__ . '/plan_salidas_lib.php';
header('Content-Type: application/json; charset=utf-8');

function ps_out(array $r, int $http = 200): void
{
    http_response_code($http);
    echo json_encode($r, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!tieneMenuPermiso('Logistica', 'Plan de Salidas')) ps_out(['ok' => false, 'error' => 'No tenés permiso para el Plan de Salidas.'], 403);
$accion = (string) ($_POST['accion'] ?? '');
$usuario = mb_substr((string) ($_SESSION['Usuario'] ?? ''), 0, 60);
$ahora = date('Y-m-d H:i:s');
$hora = function ($v): ?string {
    $v = trim((string) $v);
    return preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $v) ? $v : null;
};

try {
    $mysqli->query("SELECT 1 FROM plan_salidas LIMIT 1");
} catch (Throwable $e) {
    ps_out(['ok' => false, 'error' => 'Falta correr la migración 2026_12_10_plan_salidas.sql en esta base.']);
}

if ($accion === 'datos') {
    $plan = [];
    $q = $mysqli->query("SELECT p.Recorrido, p.DiaSemana, TIME_FORMAT(p.HoraSalida, '%H:%i') AS Hora, p.Activo, p.Origen, p.Semanas
                         FROM plan_salidas p");
    foreach ($q->fetch_all(MYSQLI_ASSOC) as $r) {
        $plan[$r['Recorrido']]['dias'][$r['DiaSemana']] = ['hora' => $r['Hora'], 'activo' => (int) $r['Activo'], 'origen' => $r['Origen'], 'semanas' => $r['Semanas'] === null ? null : (int) $r['Semanas']];
    }
    $q = $mysqli->query("SELECT pl.Recorrido, pl.idLocalidad, l.Localidad, pl.Envios, pl.Origen
                         FROM plan_salidas_localidades pl LEFT JOIN Localidades l ON l.id = pl.idLocalidad ORDER BY l.Localidad");
    foreach ($q->fetch_all(MYSQLI_ASSOC) as $r) {
        $plan[$r['Recorrido']]['localidades'][] = ['id' => (int) $r['idLocalidad'], 'nombre' => $r['Localidad'] ?? ('#' . $r['idLocalidad']), 'envios' => $r['Envios'] === null ? null : (int) $r['Envios'], 'origen' => $r['Origen']];
    }
    $recorridos = $mysqli->query("SELECT Numero, Nombre, Activo FROM Recorridos WHERE Numero IS NOT NULL ORDER BY Numero")->fetch_all(MYSQLI_ASSOC);
    $nombres = array_column($recorridos, null, 'Numero');
    $filas = [];
    foreach ($plan as $num => $p) {
        $filas[] = ['numero' => (int) $num, 'nombre' => $nombres[$num]['Nombre'] ?? '(no existe)', 'activoRecorrido' => (int) ($nombres[$num]['Activo'] ?? 0),
                    'dias' => (object) ($p['dias'] ?? []), 'localidades' => $p['localidades'] ?? []];
    }
    usort($filas, fn($a, $b) => strcmp((string) $a['nombre'], (string) $b['nombre']));
    $exc = $mysqli->query("SELECT e.id, e.Fecha, e.Tipo, e.Recorrido, TIME_FORMAT(e.HoraSalida, '%H:%i') AS Hora, e.Nota, e.Usuario, r.Nombre
                           FROM plan_salidas_excepciones e LEFT JOIN Recorridos r ON r.Numero = e.Recorrido
                           WHERE e.Fecha >= CURDATE() - INTERVAL 7 DAY ORDER BY e.Fecha")->fetch_all(MYSQLI_ASSOC);
    ps_out(['ok' => true, 'config' => ps_config($mysqli), 'plan' => $filas, 'excepciones' => $exc,
            'recorridos' => array_values(array_filter($recorridos, fn($r) => (int) $r['Activo'] === 1)),
            'localidades' => $mysqli->query("SELECT id, Localidad FROM Localidades ORDER BY Localidad")->fetch_all(MYSQLI_ASSOC),
            'dias' => PS_DIAS]);
}

if ($accion === 'dia') {
    $rec = (int) ($_POST['recorrido'] ?? 0);
    $dia = (int) ($_POST['dia'] ?? 0);
    if ($rec <= 0 || $dia < 1 || $dia > 7) ps_out(['ok' => false, 'error' => 'Recorrido o día inválido.']);
    $activo = !empty($_POST['activo']) ? 1 : 0;
    $h = $hora($_POST['hora'] ?? '');
    $st = $mysqli->prepare("INSERT INTO plan_salidas (Recorrido, DiaSemana, HoraSalida, Activo, Origen, ActualizadoPor, Actualizado)
                            VALUES (?, ?, ?, ?, 'manual', ?, ?)
                            ON DUPLICATE KEY UPDATE HoraSalida = VALUES(HoraSalida), Activo = VALUES(Activo), Origen = 'manual',
                                                    ActualizadoPor = VALUES(ActualizadoPor), Actualizado = VALUES(Actualizado)");
    $st->bind_param('iisiss', $rec, $dia, $h, $activo, $usuario, $ahora);
    $st->execute();
    ps_out(['ok' => true]);
}

if ($accion === 'quitar_recorrido') {
    $rec = (int) ($_POST['recorrido'] ?? 0);
    $st = $mysqli->prepare("DELETE FROM plan_salidas WHERE Recorrido = ?");
    $st->bind_param('i', $rec);
    $st->execute();
    $st = $mysqli->prepare("DELETE FROM plan_salidas_localidades WHERE Recorrido = ?");
    $st->bind_param('i', $rec);
    $st->execute();
    ps_out(['ok' => true]);
}

if ($accion === 'localidad') {
    $rec = (int) ($_POST['recorrido'] ?? 0);
    $loc = (int) ($_POST['idLocalidad'] ?? 0);
    if ($rec <= 0 || $loc <= 0) ps_out(['ok' => false, 'error' => 'Elegí el recorrido y la localidad.']);
    if (!empty($_POST['quitar'])) {
        $st = $mysqli->prepare("DELETE FROM plan_salidas_localidades WHERE Recorrido = ? AND idLocalidad = ?");
        $st->bind_param('ii', $rec, $loc);
    } else {
        $st = $mysqli->prepare("INSERT IGNORE INTO plan_salidas_localidades (Recorrido, idLocalidad, Origen, ActualizadoPor, Actualizado) VALUES (?, ?, 'manual', ?, ?)");
        $st->bind_param('iiss', $rec, $loc, $usuario, $ahora);
    }
    $st->execute();
    ps_out(['ok' => true]);
}

if ($accion === 'excepcion') {
    $fecha = (string) ($_POST['fecha'] ?? '');
    $tipo = (string) ($_POST['tipo'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || !in_array($tipo, ['feriado', 'no_sale', 'sale'], true)) ps_out(['ok' => false, 'error' => 'Completá la fecha y el tipo.']);
    $rec = $tipo === 'feriado' ? null : ((int) ($_POST['recorrido'] ?? 0) ?: null);
    if ($tipo !== 'feriado' && !$rec) ps_out(['ok' => false, 'error' => 'Elegí el recorrido.']);
    $h = $tipo === 'sale' ? $hora($_POST['hora'] ?? '') : null;
    $nota = mb_substr(trim((string) ($_POST['nota'] ?? '')), 0, 150);
    $st = $mysqli->prepare("INSERT INTO plan_salidas_excepciones (Fecha, Tipo, Recorrido, HoraSalida, Nota, Usuario, Creado) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $st->bind_param('ssissss', $fecha, $tipo, $rec, $h, $nota, $usuario, $ahora);
    $st->execute();
    ps_out(['ok' => true]);
}

if ($accion === 'excepcion_borrar') {
    $id = (int) ($_POST['id'] ?? 0);
    $st = $mysqli->prepare("DELETE FROM plan_salidas_excepciones WHERE id = ?");
    $st->bind_param('i', $id);
    $st->execute();
    ps_out(['ok' => true]);
}

if ($accion === 'config') {
    $clave = (string) ($_POST['clave'] ?? '');
    $valor = trim((string) ($_POST['valor'] ?? ''));
    $valido = [
        'sabado_habil' => fn($v) => in_array($v, ['0', '1'], true),
        'interior_mismo_dia' => fn($v) => in_array($v, ['0', '1'], true),
        'corte_flex' => fn($v) => $hora($v) !== null,
        'tope_horas' => fn($v) => ctype_digit($v) && (int) $v >= 24 && (int) $v <= 240,
    ];
    if (!isset($valido[$clave]) || !$valido[$clave]($valor)) ps_out(['ok' => false, 'error' => 'Valor inválido.']);
    $st = $mysqli->prepare("UPDATE plan_salidas_config SET Valor = ?, ActualizadoPor = ?, Actualizado = ? WHERE Clave = ?");
    $st->bind_param('ssss', $valor, $usuario, $ahora, $clave);
    $st->execute();
    ps_out(['ok' => true]);
}

if ($accion === 'probar') {
    $alta = str_replace('T', ' ', (string) ($_POST['alta'] ?? ''));
    if (!strtotime($alta)) ps_out(['ok' => false, 'error' => 'Fecha y hora de alta inválida.']);
    $res = ps_fecha_prometida($mysqli, ['alta' => $alta, 'flex' => !empty($_POST['flex']), 'localidad' => (string) ($_POST['localidad'] ?? '')]);
    $res['dia'] = PS_DIAS[(int) date('N', strtotime($res['fecha']))];
    ps_out(['ok' => true] + $res);
}

if ($accion === 'vincular') {
    $textos = array_filter((array) ($_POST['textos'] ?? []), 'is_string');
    if (!$textos) ps_out(['ok' => false, 'error' => 'Elegí al menos un nombre para vincular.']);
    try {
        $id = (int) ($_POST['idLocalidad'] ?? 0);
        if (!$id) $id = ps_crear_localidad($mysqli, (string) ($_POST['nueva'] ?? ''), (string) ($_POST['cp'] ?? ''));
        ps_out(['ok' => true] + ps_vincular($mysqli, $textos, $id, !empty($_POST['corregir']), $usuario));
    } catch (RuntimeException $e) {
        ps_out(['ok' => false, 'error' => $e->getMessage()]);
    }
}

if ($accion === 'envios_nombre') {
    ps_out(['ok' => true, 'envios' => ps_envios_de_nombre($mysqli, array_filter((array) ($_POST['textos'] ?? []), 'is_string'))]);
}

if ($accion === 'asignar_envios') {
    $a = (array) ($_POST['asignar'] ?? []);
    if (!$a) ps_out(['ok' => false, 'error' => 'No elegiste localidad para ningún envío.']);
    ps_out(['ok' => true, 'corregidos' => ps_asignar_envios($mysqli, $a)]);
}

if ($accion === 'mapa') {
    try {
        $mysqli->query("SELECT Lat FROM Localidades LIMIT 1");
    } catch (Throwable $e) {
        ps_out(['ok' => false, 'error' => 'Falta correr la migración 2026_12_10_localidades_alias_mapa.sql en esta base.']);
    }
    $g = ps_geocodificar($mysqli, (int) ($_POST['geocodificar'] ?? 0) > 0 ? 40 : 0);
    ps_out(['ok' => true, 'geo' => $g] + ps_mapa($mysqli));
}

if ($accion === 'precargar') ps_out(['ok' => true] + ps_precargar($mysqli, $usuario));
if ($accion === 'cobertura') ps_out(['ok' => true] + ps_cobertura($mysqli));

ps_out(['ok' => false, 'error' => 'Acción desconocida.'], 400);
