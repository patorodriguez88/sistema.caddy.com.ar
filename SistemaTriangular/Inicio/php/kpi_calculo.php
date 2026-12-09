<?php
// Cálculo de los indicadores (KPI) del catálogo kpi_catalogo, por mes o por semana, con los datos del TMS.
// Lo usa Home → Indicadores (Inicio/Indicadores.php + Inicio/php/kpi_api.php). Fórmulas y decisiones: doc
// "Indicadores Caddy TMS y WePoint WMS" y tarea de Asana 1217080387846384 (7/12/2026).
//
// De dónde sale cada uno:
//  - FDR  = Seguimiento "No se pudo entregar" / (eso + "Entregado al Cliente"), por fecha de la visita.
//  - OTD  = entregas hasta TransClientes.FechaPrometida / entregas con fecha prometida (la cobertura se informa).
//  - PPC  = órdenes (Logistica) que salieron hasta las 15:30 / órdenes con hora de salida registrada.
//           Logistica.Hora NO es la hora programada (en muchas órdenes es anterior a la salida real), así que el
//           horario propio de Dinter (decisión del 7/12) espera a la Etapa 2, que registra la hora programada de
//           cada recorrido y suma "entregó todo lo asignado sin reasignar".
//  - RP   = entregas de las órdenes / órdenes con entregas, por fecha de la orden.
//  - KPE  = km recorridos / entregas, solo órdenes con km cargados entre 1 y 600 (más es un error de carga).
//  - DPH  = entregas / horas entre la salida real y el regreso, solo órdenes con 0,5 a 16 h en ruta.
//  - SC, IR, CPS, CPO = servicios de transportistas externos (Externos_rendicion de sus órdenes):
//           SC = entregados / con resultado; IR = no entregados o devueltos / servicios; CPS = pagado / servicios;
//           CPO = pagado / envíos distintos.
//  - FDR por repartidor = el mismo FDR, de las visitas de las órdenes, por Seguimiento.Usuario (titular de la visita).

/** Períodos hacia atrás desde hoy. @return array<string,array{clave:string,etiqueta:string,desde:string,hasta:string}> */
function kpi_periodos(string $tipo, int $n): array
{
    $out = [];
    $meses = ['', 'Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
    for ($i = $n - 1; $i >= 0; $i--) {
        if ($tipo === 'semana') {
            $lunes = strtotime('monday this week -' . $i . ' week');
            $clave = date('oW', $lunes); // igual que YEARWEEK(fecha, 3)
            $out[$clave] = ['clave' => $clave, 'etiqueta' => 'Sem ' . date('d/m', $lunes),
                            'desde' => date('Y-m-d', $lunes), 'hasta' => date('Y-m-d', strtotime('+6 day', $lunes))];
        } else {
            $ini = strtotime(date('Y-m-01') . " -$i month");
            $clave = date('Y-m', $ini);
            $out[$clave] = ['clave' => $clave, 'etiqueta' => $meses[(int) date('n', $ini)] . ' ' . date('y', $ini),
                            'desde' => date('Y-m-01', $ini), 'hasta' => date('Y-m-t', $ini)];
        }
    }
    return $out;
}

function kpi_expr_periodo(string $tipo, string $col): string
{
    return $tipo === 'semana' ? "YEARWEEK($col, 3)" : "DATE_FORMAT($col, '%Y-%m')";
}

/**
 * @return array{empresa: array<string,array<string,array{valor:?float,num:float,den:float,extra?:string}>>,
 *               externos: array<int,array{nombre:string,valores:array}>}
 */
function kpi_calcular(mysqli $db, string $tipo, array $periodos): array
{
    $desde = reset($periodos)['desde'];
    $hasta = end($periodos)['hasta'];
    $e = [];
    $set = function (string $sigla, string $p, float $num, float $den, ?string $extra = null) use (&$e) {
        $e[$sigla][$p] = ['valor' => $den > 0 ? $num / $den : null, 'num' => $num, 'den' => $den] + ($extra !== null ? ['extra' => $extra] : []);
    };
    $pS = kpi_expr_periodo($tipo, 'Fecha');

    // FDR (y entregas totales, para la cobertura del OTD)
    $entregas = [];
    $st = $db->prepare("SELECT $pS AS p, SUM(Estado = 'No se pudo entregar') AS f, COUNT(*) AS v, SUM(Estado = 'Entregado al Cliente') AS ent
                        FROM Seguimiento WHERE Eliminado = 0 AND Fecha BETWEEN ? AND ?
                          AND Estado IN ('No se pudo entregar', 'Entregado al Cliente') GROUP BY p");
    $st->bind_param('ss', $desde, $hasta);
    $st->execute();
    foreach ($st->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        $set('FDR', (string) $r['p'], (float) $r['f'] * 100, (float) $r['v']);
        $entregas[(string) $r['p']] = (float) $r['ent'];
    }
    $st->close();

    // OTD (solo envíos con fecha prometida; se informa qué parte de las entregas la tiene)
    $pS2 = kpi_expr_periodo($tipo, 's.Fecha');
    $st = $db->prepare("SELECT $pS2 AS p, COUNT(*) AS n, SUM(s.Fecha <= t.FechaPrometida) AS ok
                        FROM Seguimiento s JOIN TransClientes t ON t.CodigoSeguimiento = s.CodigoSeguimiento AND t.Eliminado = 0
                        WHERE s.Eliminado = 0 AND s.Estado = 'Entregado al Cliente' AND s.Fecha BETWEEN ? AND ?
                          AND t.FechaPrometida > '2000-01-01' GROUP BY p");
    $st->bind_param('ss', $desde, $hasta);
    $st->execute();
    foreach ($st->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        $p = (string) $r['p'];
        $cob = !empty($entregas[$p]) ? round((float) $r['n'] / $entregas[$p] * 100) : null;
        $set('OTD', $p, (float) $r['ok'] * 100, (float) $r['n'], $cob !== null ? "Con fecha prometida: $cob% de las entregas" : null);
    }
    $st->close();

    // PPC (salida hasta la hora programada de la orden)
    $pL = kpi_expr_periodo($tipo, 'Fecha');
    $st = $db->prepare("SELECT $pL AS p, COUNT(*) AS n,
                               SUM(TIME(HoraSalidaReal) <= '15:30:00') AS ok
                        FROM Logistica WHERE Eliminado = 0 AND Fecha BETWEEN ? AND ? AND HoraSalidaReal IS NOT NULL GROUP BY p");
    $st->bind_param('ss', $desde, $hasta);
    $st->execute();
    foreach ($st->get_result()->fetch_all(MYSQLI_ASSOC) as $r) $set('PPC', (string) $r['p'], (float) $r['ok'] * 100, (float) $r['n']);
    $st->close();

    // RP, KPE, DPH (por orden: sus entregas, km y horas en ruta)
    $pL2 = kpi_expr_periodo($tipo, 'l.Fecha');
    $st = $db->prepare("SELECT $pL2 AS p, COUNT(*) AS rutas, SUM(x.e) AS ent,
                               SUM(IF(l.KilometrosRecorridos BETWEEN 1 AND 600, l.KilometrosRecorridos, 0)) AS km,
                               SUM(IF(l.KilometrosRecorridos BETWEEN 1 AND 600, x.e, 0)) AS ent_km,
                               SUM(IF(h.horas BETWEEN 0.5 AND 16, h.horas, 0)) AS horas,
                               SUM(IF(h.horas BETWEEN 0.5 AND 16, x.e, 0)) AS ent_h
                        FROM Logistica l
                        JOIN (SELECT NumerodeOrden, COUNT(DISTINCT CodigoSeguimiento) AS e FROM Seguimiento
                              WHERE Eliminado = 0 AND Estado = 'Entregado al Cliente' AND Fecha BETWEEN ? AND ? + INTERVAL 2 DAY
                                AND NumerodeOrden > 0 GROUP BY NumerodeOrden) x ON x.NumerodeOrden = l.NumerodeOrden
                        JOIN (SELECT id, TIMESTAMPDIFF(MINUTE, HoraSalidaReal, TIMESTAMP(FechaRetorno, HoraRetorno)) / 60 AS horas
                              FROM Logistica WHERE Eliminado = 0 AND Fecha BETWEEN ? AND ?) h ON h.id = l.id
                        WHERE l.Eliminado = 0 AND l.Fecha BETWEEN ? AND ? GROUP BY p");
    $st->bind_param('ssssss', $desde, $hasta, $desde, $hasta, $desde, $hasta);
    $st->execute();
    foreach ($st->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        $p = (string) $r['p'];
        $set('RP', $p, (float) $r['ent'], (float) $r['rutas']);
        $set('KPE', $p, (float) $r['km'], (float) $r['ent_km']);
        $set('DPH', $p, (float) $r['ent_h'], (float) $r['horas']);
    }
    $st->close();

    // Transportistas externos: por servicio (fila de Externos_rendicion de una orden), su resultado y su costo
    $pX = kpi_expr_periodo($tipo, 'x.Fecha');
    $st = $db->prepare("SELECT $pX AS p, x.IdEmpleado, COUNT(*) AS serv, COUNT(DISTINCT x.CodigoSeguimiento) AS envios,
                               SUM(x.PrecioPagado) AS costo, SUM(x.ok) AS ok, SUM(x.inc) AS inc, SUM(x.ok OR x.inc) AS con_res
                        FROM (SELECT er.id, er.IdEmpleado, er.CodigoSeguimiento, er.PrecioPagado, l.Fecha,
                                     MAX(s.Estado = 'Entregado al Cliente') AS ok,
                                     MAX(s.Estado IN ('No se pudo entregar', 'Devuelto al Cliente')) AS inc
                              FROM Externos_rendicion er
                              JOIN Logistica l ON l.NumerodeOrden = er.idRendicion AND l.Eliminado = 0
                              LEFT JOIN Seguimiento s ON s.CodigoSeguimiento = er.CodigoSeguimiento AND s.NumerodeOrden = er.idRendicion
                                                     AND s.Eliminado = 0 AND s.Estado IN ('Entregado al Cliente', 'No se pudo entregar', 'Devuelto al Cliente')
                              WHERE l.Fecha BETWEEN ? AND ?
                              GROUP BY er.id) x
                        GROUP BY p, x.IdEmpleado");
    $st->bind_param('ss', $desde, $hasta);
    $st->execute();
    $filas = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();

    $ext = [];
    $tot = [];
    foreach ($filas as $r) {
        $p = (string) $r['p'];
        $id = (int) $r['IdEmpleado'];
        foreach (['serv', 'envios', 'costo', 'ok', 'inc', 'con_res'] as $k) {
            $ext[$id][$p][$k] = (float) $r[$k];
            $tot[$p][$k] = ($tot[$p][$k] ?? 0) + (float) $r[$k];
        }
    }
    $valoresExt = function (array $porPeriodo): array {
        $v = [];
        foreach ($porPeriodo as $p => $x) foreach (kpi_valores_externo($x) as $sigla => $d) $v[$sigla][$p] = $d;
        return $v;
    };
    foreach ($valoresExt($tot) as $sigla => $porP) $e[$sigla] = $porP;

    $nombres = [];
    if ($ext) {
        $res = $db->query("SELECT id, TRIM(CONCAT(IFNULL(Nombre, ''), ' ', IFNULL(Apellido, ''))) AS n FROM usuarios WHERE id IN (" . implode(',', array_map('intval', array_keys($ext))) . ")");
        while ($r = $res->fetch_assoc()) $nombres[(int) $r['id']] = $r['n'] ?: ('Transportista #' . $r['id']);
    }
    $externos = [];
    foreach ($ext as $id => $porP) {
        $externos[$id] = ['nombre' => $nombres[$id] ?? ('Transportista #' . $id), 'valores' => $valoresExt($porP),
                          'servicios' => array_sum(array_column($porP, 'serv'))];
    }
    uasort($externos, fn($a, $b) => $b['servicios'] <=> $a['servicios']);

    // OTD por ruta (decisión del 7/12: OTD por ruta y por cliente; OTIF es el de la empresa). Recorrido de la entrega.
    $pS3 = kpi_expr_periodo($tipo, 's.Fecha');
    $st = $db->prepare("SELECT $pS3 AS p, s.Recorrido, COUNT(*) AS n, SUM(s.Fecha <= t.FechaPrometida) AS ok
                        FROM Seguimiento s JOIN TransClientes t ON t.CodigoSeguimiento = s.CodigoSeguimiento AND t.Eliminado = 0
                        WHERE s.Eliminado = 0 AND s.Estado = 'Entregado al Cliente' AND s.Fecha BETWEEN ? AND ?
                          AND t.FechaPrometida > '2000-01-01' AND s.Recorrido > 0 GROUP BY p, s.Recorrido");
    $st->bind_param('ss', $desde, $hasta);
    $st->execute();
    $rutas = [];
    foreach ($st->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        $k = (string) $r['Recorrido'];
        $rutas[$k]['valores']['OTD'][(string) $r['p']] = ['valor' => $r['n'] > 0 ? $r['ok'] / $r['n'] * 100 : null, 'num' => (float) $r['ok'] * 100, 'den' => (float) $r['n']];
        $rutas[$k]['entregas'] = ($rutas[$k]['entregas'] ?? 0) + (int) $r['n'];
    }
    $st->close();
    $rutas = array_filter($rutas, fn($x) => $x['entregas'] >= 20);
    if ($rutas) {
        $res = $db->query("SELECT Numero, Nombre FROM Recorridos WHERE Numero IN (" . implode(',', array_map('intval', array_keys($rutas))) . ")");
        while ($r = $res->fetch_assoc()) if (isset($rutas[(string) $r['Numero']])) $rutas[(string) $r['Numero']]['nombre'] = $r['Nombre'];
    }
    foreach ($rutas as $k => $x) $rutas[$k] += ['nombre' => 'Recorrido ' . $k, 'numero' => (int) $k];
    uasort($rutas, fn($a, $b) => $b['entregas'] <=> $a['entregas']);

    // FDR por repartidor: visitas de las órdenes (Seguimiento.Usuario = el repartidor titular de la visita).
    // Solo los que tuvieron al menos 20 visitas en todo el rango (los demás son cargas sueltas de oficina).
    $st = $db->prepare("SELECT $pS AS p, Usuario, SUM(Estado = 'No se pudo entregar') AS f, COUNT(*) AS v
                        FROM Seguimiento WHERE Eliminado = 0 AND Fecha BETWEEN ? AND ? AND NumerodeOrden > 0
                          AND Estado IN ('No se pudo entregar', 'Entregado al Cliente') GROUP BY p, Usuario");
    $st->bind_param('ss', $desde, $hasta);
    $st->execute();
    $rep = [];
    foreach ($st->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        $u = (string) $r['Usuario'];
        $rep[$u]['valores']['FDR'][(string) $r['p']] = ['valor' => $r['v'] > 0 ? $r['f'] / $r['v'] * 100 : null, 'num' => (float) $r['f'] * 100, 'den' => (float) $r['v']];
        $rep[$u]['visitas'] = ($rep[$u]['visitas'] ?? 0) + (int) $r['v'];
    }
    $st->close();
    $rep = array_filter($rep, fn($x) => $x['visitas'] >= 20);
    if ($rep) {
        $in = implode(',', array_map(fn($u) => "'" . $db->real_escape_string((string) $u) . "'", array_keys($rep)));
        $res = $db->query("SELECT Usuario, TRIM(CONCAT(IFNULL(Nombre, ''), ' ', IFNULL(Apellido, ''))) AS n FROM usuarios WHERE Usuario IN ($in)");
        while ($r = $res->fetch_assoc()) if (isset($rep[$r['Usuario']])) $rep[$r['Usuario']]['nombre'] = $r['n'];
    }
    foreach ($rep as $u => $x) $rep[$u]['nombre'] = ($x['nombre'] ?? '') !== '' ? $x['nombre'] : $u;
    uasort($rep, fn($a, $b) => $b['visitas'] <=> $a['visitas']);

    return ['empresa' => $e, 'externos' => $externos, 'repartidores' => array_values($rep), 'rutas' => array_values($rutas)];
}

/** Filas del catálogo de unas siglas, por sigla (para mostrar el semáforo fuera de Indicadores). Sin la tabla: vacío. */
function kpi_catalogo_de(mysqli $db, array $siglas): array
{
    try {
        $in = implode(',', array_map(fn($s) => "'" . $db->real_escape_string((string) $s) . "'", $siglas));
        $res = $db->query("SELECT Sigla, Nombre, Formula, Unidad, Sentido, Objetivo, Verde, Amarillo FROM kpi_catalogo WHERE Sigla IN ($in)");
        return $res ? array_column($res->fetch_all(MYSQLI_ASSOC), null, 'Sigla') : [];
    } catch (Throwable $e) {
        return [];
    }
}

// ── Calidad de servicio por cliente (el cliente como remitente) ───────────────────────────────────────────────
// Mismo FDR y OTD que la empresa, pero solo de los envíos del cliente (remitos de TransClientes). Lo muestran la
// ficha del cliente del TMS (Clientes → Tablero) y la del CRM, y entra en la salud del CRM. Para el cliente vale
// la ventana de 90 días: con pocos envíos por mes el porcentaje mensual salta mucho.

/** Arma {valor, num, den} de un porcentaje. */
function kpi_pct(float $num, float $den): array
{
    return ['valor' => $den > 0 ? $num / $den * 100 : null, 'num' => $num * 100, 'den' => $den];
}

/**
 * FDR y OTD de UN cliente por mes (últimos $n meses, con el actual) y de los últimos 90 días.
 * Entra por TransClientes.IngBrutosOrigen, que tiene índice (en los remitos es igual a idClienteOrigen).
 */
function kpi_servicio_cliente(mysqli $db, int $id, int $n = 4): array
{
    $periodos = kpi_periodos('mes', $n);
    $desde = min(reset($periodos)['desde'], date('Y-m-d', strtotime('-90 day')));
    $desdeEnvio = date('Y-m-d', strtotime($desde . ' -60 day')); // un envío se puede visitar días después del remito
    $st = $db->prepare("SELECT DATE_FORMAT(s.Fecha, '%Y-%m') AS p,
                               SUM(s.Estado = 'No se pudo entregar') AS f, COUNT(*) AS v,
                               SUM(s.Estado = 'Entregado al Cliente') AS ent,
                               SUM(s.Estado = 'Entregado al Cliente' AND t.FechaPrometida > '2000-01-01') AS conP,
                               SUM(s.Estado = 'Entregado al Cliente' AND t.FechaPrometida > '2000-01-01' AND s.Fecha <= t.FechaPrometida) AS ok,
                               SUM(s.Fecha >= CURDATE() - INTERVAL 90 DAY AND s.Estado = 'No se pudo entregar') AS f90,
                               SUM(s.Fecha >= CURDATE() - INTERVAL 90 DAY) AS v90,
                               SUM(s.Fecha >= CURDATE() - INTERVAL 90 DAY AND s.Estado = 'Entregado al Cliente') AS ent90,
                               SUM(s.Fecha >= CURDATE() - INTERVAL 90 DAY AND s.Estado = 'Entregado al Cliente' AND t.FechaPrometida > '2000-01-01') AS conP90,
                               SUM(s.Fecha >= CURDATE() - INTERVAL 90 DAY AND s.Estado = 'Entregado al Cliente' AND t.FechaPrometida > '2000-01-01' AND s.Fecha <= t.FechaPrometida) AS ok90
                        FROM TransClientes t
                        JOIN Seguimiento s ON s.CodigoSeguimiento = t.CodigoSeguimiento AND s.Eliminado = 0
                                          AND s.Estado IN ('No se pudo entregar', 'Entregado al Cliente') AND s.Fecha >= ?
                        WHERE t.IngBrutosOrigen = ? AND t.Eliminado = 0 AND t.TipoDeComprobante = 'Remito' AND t.Fecha >= ?
                        GROUP BY p");
    $st->bind_param('sis', $desde, $id, $desdeEnvio);
    $st->execute();
    $filas = array_column($st->get_result()->fetch_all(MYSQLI_ASSOC), null, 'p');
    $st->close();

    $meses = [];
    $t = ['f90' => 0, 'v90' => 0, 'ent90' => 0, 'conP90' => 0, 'ok90' => 0];
    foreach ($filas as $r) foreach ($t as $k => $_) $t[$k] += (float) $r[$k];
    foreach ($periodos as $clave => $per) {
        $r = $filas[$clave] ?? null;
        $meses[$clave] = ['etiqueta' => $per['etiqueta'], 'enCurso' => $clave === date('Y-m'),
                          'FDR' => kpi_pct((float) ($r['f'] ?? 0), (float) ($r['v'] ?? 0)),
                          'OTD' => kpi_pct((float) ($r['ok'] ?? 0), (float) ($r['conP'] ?? 0))];
    }
    return ['meses' => $meses, 'ultimos90' => kpi_servicio_90($t)];
}

/** FDR, OTD y cobertura de fecha prometida de una ventana de 90 días. */
function kpi_servicio_90(array $t): array
{
    return ['FDR' => kpi_pct((float) $t['f90'], (float) $t['v90']),
            'OTD' => kpi_pct((float) $t['ok90'], (float) $t['conP90']),
            'visitas' => (int) $t['v90'],
            'coberturaOTD' => $t['ent90'] > 0 ? round($t['conP90'] / $t['ent90'] * 100) : null];
}

/**
 * FDR y OTD de los últimos 90 días de TODOS los clientes, por idClienteOrigen (para la salud del CRM, que calcula
 * todos los clientes juntos). Recorre Seguimiento por fecha (tarda unos segundos): se guarda 15 minutos.
 * @return array<int,array> por idCliente, como kpi_servicio_90()
 */
function kpi_servicio_clientes(mysqli $db): array
{
    $base = (string) ($db->query("SELECT DATABASE() AS d")->fetch_assoc()['d'] ?? '');
    $cache = sys_get_temp_dir() . '/kpi_clientes_' . md5($base . '|' . date('Y-m-d')) . '.json';
    if (is_file($cache) && time() - filemtime($cache) < 900) {
        $r = json_decode((string) file_get_contents($cache), true);
        if (is_array($r)) return $r;
    }
    $res = $db->query("SELECT t.idClienteOrigen AS id,
                              SUM(s.Estado = 'No se pudo entregar') AS f90, COUNT(*) AS v90,
                              SUM(s.Estado = 'Entregado al Cliente') AS ent90,
                              SUM(s.Estado = 'Entregado al Cliente' AND t.FechaPrometida > '2000-01-01') AS conP90,
                              SUM(s.Estado = 'Entregado al Cliente' AND t.FechaPrometida > '2000-01-01' AND s.Fecha <= t.FechaPrometida) AS ok90
                       FROM Seguimiento s
                       JOIN TransClientes t ON t.CodigoSeguimiento = s.CodigoSeguimiento AND t.Eliminado = 0 AND t.TipoDeComprobante = 'Remito'
                       WHERE s.Eliminado = 0 AND s.Fecha >= CURDATE() - INTERVAL 90 DAY
                         AND s.Estado IN ('No se pudo entregar', 'Entregado al Cliente') AND t.idClienteOrigen > 0
                       GROUP BY t.idClienteOrigen");
    $out = [];
    while ($r = $res->fetch_assoc()) $out[(int) $r['id']] = kpi_servicio_90($r);
    @file_put_contents($cache, json_encode($out));
    return $out;
}

// ── Transportistas externos en un rango de fechas (Externos → Envíos, al liquidar) ───────────────────────────
// Mismas fórmulas que Indicadores (SC, IR, CPS, CPO), sobre los servicios ya informados (Externos_rendicion) de las
// órdenes del rango: los de un transportista y, para comparar, los de todos los externos juntos.

/** Valores SC, IR, CPS, CPO de unos totales {serv, envios, costo, ok, inc, con_res}. */
function kpi_valores_externo(array $x): array
{
    return [
        'SC' => ['valor' => $x['con_res'] > 0 ? $x['ok'] / $x['con_res'] * 100 : null, 'num' => $x['ok'] * 100, 'den' => $x['con_res']],
        'IR' => ['valor' => $x['serv'] > 0 ? $x['inc'] / $x['serv'] * 100 : null, 'num' => $x['inc'] * 100, 'den' => $x['serv']],
        'CPS' => ['valor' => $x['serv'] > 0 ? $x['costo'] / $x['serv'] : null, 'num' => $x['costo'], 'den' => $x['serv']],
        'CPO' => ['valor' => $x['envios'] > 0 ? $x['costo'] / $x['envios'] : null, 'num' => $x['costo'], 'den' => $x['envios']],
    ];
}

/** @return array{externo: array, todos: array, servicios: int, transportistas: int} */
function kpi_externo_rango(mysqli $db, int $idUsuario, string $desde, string $hasta): array
{
    $st = $db->prepare("SELECT x.IdEmpleado, COUNT(*) AS serv, COUNT(DISTINCT x.CodigoSeguimiento) AS envios,
                               SUM(x.PrecioPagado) AS costo, SUM(x.ok) AS ok, SUM(x.inc) AS inc, SUM(x.ok OR x.inc) AS con_res
                        FROM (SELECT er.id, er.IdEmpleado, er.CodigoSeguimiento, er.PrecioPagado,
                                     MAX(s.Estado = 'Entregado al Cliente') AS ok,
                                     MAX(s.Estado IN ('No se pudo entregar', 'Devuelto al Cliente')) AS inc
                              FROM Externos_rendicion er
                              JOIN Logistica l ON l.NumerodeOrden = er.idRendicion AND l.Eliminado = 0
                              LEFT JOIN Seguimiento s ON s.CodigoSeguimiento = er.CodigoSeguimiento AND s.NumerodeOrden = er.idRendicion
                                                     AND s.Eliminado = 0 AND s.Estado IN ('Entregado al Cliente', 'No se pudo entregar', 'Devuelto al Cliente')
                              WHERE l.Fecha BETWEEN ? AND ?
                              GROUP BY er.id) x
                        GROUP BY x.IdEmpleado");
    $st->bind_param('ss', $desde, $hasta);
    $st->execute();
    $filas = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();

    $cero = ['serv' => 0, 'envios' => 0, 'costo' => 0, 'ok' => 0, 'inc' => 0, 'con_res' => 0];
    $uno = $cero;
    $tot = $cero;
    foreach ($filas as $r) {
        foreach ($cero as $k => $_) {
            $tot[$k] += (float) $r[$k];
            if ((int) $r['IdEmpleado'] === $idUsuario) $uno[$k] = (float) $r[$k];
        }
    }
    return ['externo' => kpi_valores_externo($uno), 'todos' => kpi_valores_externo($tot),
            'servicios' => (int) $uno['serv'], 'transportistas' => count($filas)];
}

/**
 * Lo de HOY para el Panel de Control (decisión del 7/12: en el Panel va el FDR del día y la salida a tiempo).
 * FDR = visitas no concretadas / visitas de hoy. Salida a tiempo = órdenes de hoy que salieron hasta las 15:30
 * / órdenes de hoy que ya salieron; aparte, cuántas todavía no salieron (y si ya pasó el horario).
 */
function kpi_hoy(mysqli $db): array
{
    $r = $db->query("SELECT SUM(Estado = 'No se pudo entregar') AS f, COUNT(*) AS v FROM Seguimiento
                     WHERE Eliminado = 0 AND Fecha = CURDATE() AND Estado IN ('No se pudo entregar', 'Entregado al Cliente')")->fetch_assoc();
    $l = $db->query("SELECT SUM(HoraSalidaReal IS NOT NULL) AS salieron, SUM(HoraSalidaReal IS NOT NULL AND TIME(HoraSalidaReal) <= '15:30:00') AS ok,
                            SUM(HoraSalidaReal IS NULL) AS sinSalir
                     FROM Logistica WHERE Eliminado = 0 AND Fecha = CURDATE()")->fetch_assoc();
    return [
        'FDR' => kpi_pct((float) $r['f'], (float) $r['v']),
        'PPC' => kpi_pct((float) $l['ok'], (float) $l['salieron']),
        'sinSalir' => (int) $l['sinSalir'],
        'pasoHorario' => date('H:i') > '15:30',
    ];
}

/** verde | amarillo | rojo | null (sin límites o sin valor) */
function kpi_semaforo(array $k, ?float $valor): ?string
{
    if ($valor === null || $k['Verde'] === null || $k['Amarillo'] === null) return null;
    $v = (float) $k['Verde'];
    $a = (float) $k['Amarillo'];
    if ($k['Sentido'] === 'mayor') return $valor >= $v ? 'verde' : ($valor >= $a ? 'amarillo' : 'rojo');
    return $valor <= $v ? 'verde' : ($valor <= $a ? 'amarillo' : 'rojo');
}
