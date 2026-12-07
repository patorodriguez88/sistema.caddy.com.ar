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
        foreach ($porPeriodo as $p => $x) {
            $v['SC'][$p] = ['valor' => $x['con_res'] > 0 ? $x['ok'] / $x['con_res'] * 100 : null, 'num' => $x['ok'], 'den' => $x['con_res']];
            $v['IR'][$p] = ['valor' => $x['serv'] > 0 ? $x['inc'] / $x['serv'] * 100 : null, 'num' => $x['inc'], 'den' => $x['serv']];
            $v['CPS'][$p] = ['valor' => $x['serv'] > 0 ? $x['costo'] / $x['serv'] : null, 'num' => $x['costo'], 'den' => $x['serv']];
            $v['CPO'][$p] = ['valor' => $x['envios'] > 0 ? $x['costo'] / $x['envios'] : null, 'num' => $x['costo'], 'den' => $x['envios']];
        }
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

    return ['empresa' => $e, 'externos' => $externos];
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
