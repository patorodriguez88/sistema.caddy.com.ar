<?php
// Plan de Salidas: calendario semanal (recorrido × día × hora), localidades que pisa cada recorrido,
// excepciones por fecha y la regla de fecha prometida. Un solo lugar para calcularla: la pantalla
// Logística → Plan de Salidas la usa para "Probar" y el alta de envíos la va a usar para grabarla.
// Tablas: Conexion/migraciones/2026_12_10_plan_salidas.sql.
//
// Regla (decidida el 9-10/12/2026):
//   Flex:                     entra antes del corte (13:00) y es día hábil → el mismo día; si no, el día hábil siguiente.
//   Simple a Córdoba Capital: el día hábil siguiente al alta, a cualquier hora.
//   Simple al interior:       la próxima salida de un recorrido que pisa la localidad (desde el día siguiente).
//   Sin salida planificada:   alta + 72 h (si cae domingo o feriado, el día hábil siguiente).
// Día hábil: lunes a viernes; el sábado según la configuración (sabado_habil); nunca domingo ni feriado.

const PS_DIAS = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];

function ps_normalizar(?string $t): string
{
    $t = mb_strtolower(trim((string) $t), 'UTF-8');
    $t = strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'à' => 'a', 'è' => 'e', 'ì' => 'i', 'ò' => 'o', 'ù' => 'u']);
    $t = preg_replace('/[^a-z0-9]+/', ' ', $t);
    return trim(preg_replace('/\s+/', ' ', $t));
}

function ps_config(mysqli $db): array
{
    $c = ['sabado_habil' => '1', 'corte_flex' => '13:00', 'tope_horas' => '72', 'interior_mismo_dia' => '0'];
    try {
        foreach ($db->query("SELECT Clave, Valor FROM plan_salidas_config")->fetch_all(MYSQLI_ASSOC) as $r) $c[$r['Clave']] = $r['Valor'];
    } catch (Throwable $e) {
        // sin la migración corrida: valores por defecto
    }
    return $c;
}

// Córdoba Capital: por nombre ("Córdoba", "Capital", "Cordoba Capital", "Cba") o por código postal 5000–5023,
// que a veces viene escrito en la localidad ("X5000ATO").
function ps_es_capital(?string $localidad, ?string $cp = ''): bool
{
    $n = ps_normalizar($localidad);
    if (in_array($n, ['cordoba', 'cordoba capital', 'capital', 'cba', 'cba capital', 'cordoba cap', 'ciudad de cordoba'], true)) return true;
    foreach ([(string) $cp, (string) $localidad] as $t) {
        if (preg_match('/(?:^|[^0-9])(50(?:[01]\d|2[0-3]))(?:[^0-9]|$)/', $t, $m)) return true;
    }
    return false;
}

// [nombre normalizado => [ids]] de Localidades, más los alias (nombres como llegan en los envíos, vinculados
// desde el Plan de Salidas: "IIA" → Ischilín). Hay nombres repetidos (Villa Carlos Paz, Embalse): se usan todos.
function ps_mapa_localidades(mysqli $db, bool $recargar = false): array
{
    static $mapa = null;
    if ($mapa !== null && !$recargar) return $mapa;
    $mapa = [];
    foreach ($db->query("SELECT id, Localidad FROM Localidades")->fetch_all(MYSQLI_ASSOC) as $r) {
        $n = ps_normalizar($r['Localidad']);
        if ($n !== '') $mapa[$n][] = (int) $r['id'];
    }
    try {
        foreach ($db->query("SELECT Alias, idLocalidad FROM localidades_alias")->fetch_all(MYSQLI_ASSOC) as $r) {
            if (!isset($mapa[$r['Alias']])) $mapa[$r['Alias']] = [(int) $r['idLocalidad']];
        }
    } catch (Throwable $e) {
        // sin la migración de alias
    }
    return $mapa;
}

function ps_localidad_ids(mysqli $db, ?string $localidad): array
{
    return ps_mapa_localidades($db)[ps_normalizar($localidad)] ?? [];
}

// Excepciones entre dos fechas: ['Y-m-d' => [['Tipo','Recorrido','HoraSalida'], ...]]
function ps_excepciones(mysqli $db, string $desde, string $hasta): array
{
    $out = [];
    try {
        $st = $db->prepare("SELECT Fecha, Tipo, Recorrido, HoraSalida FROM plan_salidas_excepciones WHERE Fecha BETWEEN ? AND ?");
        $st->bind_param('ss', $desde, $hasta);
        $st->execute();
        foreach ($st->get_result()->fetch_all(MYSQLI_ASSOC) as $r) $out[$r['Fecha']][] = $r;
        $st->close();
    } catch (Throwable $e) {
    }
    return $out;
}

function ps_es_feriado(string $fecha, array $exc): bool
{
    foreach ($exc[$fecha] ?? [] as $x) if ($x['Tipo'] === 'feriado') return true;
    return false;
}

function ps_es_habil(string $fecha, array $cfg, array $exc): bool
{
    $dow = (int) date('N', strtotime($fecha));
    if ($dow === 7) return false;
    if ($dow === 6 && $cfg['sabado_habil'] !== '1') return false;
    return !ps_es_feriado($fecha, $exc);
}

function ps_siguiente_habil(string $fecha, array $cfg, array $exc): string
{
    for ($i = 1; $i <= 15; $i++) {
        $d = date('Y-m-d', strtotime("$fecha +$i day"));
        if (ps_es_habil($d, $cfg, $exc)) return $d;
    }
    return date('Y-m-d', strtotime("$fecha +1 day"));
}

// ¿Sale el recorrido ese día? Plan semanal, salvo excepción "no_sale"; o salida extra ("sale").
// Devuelve la hora programada ('' si sale sin hora) o null si no sale.
function ps_sale(int $recorrido, string $fecha, array $diasPlan, array $exc): ?string
{
    foreach ($exc[$fecha] ?? [] as $x) {
        if ((int) $x['Recorrido'] !== $recorrido) continue;
        if ($x['Tipo'] === 'no_sale') return null;
        if ($x['Tipo'] === 'sale') return (string) $x['HoraSalida'];
    }
    $dow = (int) date('N', strtotime($fecha));
    return array_key_exists($dow, $diasPlan) ? (string) $diasPlan[$dow] : null;
}

/**
 * Fecha prometida de un envío.
 * $e = ['alta' => 'Y-m-d H:i:s', 'flex' => bool, 'localidad' => string, 'cp' => string (opcional)]
 * Devuelve ['fecha' => 'Y-m-d', 'regla' => flex_mismo_dia|flex_dia_siguiente|capital|interior|tope, 'texto' => explicación,
 *           'recorrido' => Numero|null, 'hora' => 'HH:MM'|null]
 */
function ps_fecha_prometida(mysqli $db, array $e): array
{
    $cfg = ps_config($db);
    $ts = strtotime((string) ($e['alta'] ?? 'now')) ?: time();
    $dia = date('Y-m-d', $ts);
    $hora = date('H:i', $ts);
    $exc = ps_excepciones($db, $dia, date('Y-m-d', strtotime("$dia +30 day")));
    $r = fn($fecha, $regla, $texto, $rec = null, $h = null) => ['fecha' => $fecha, 'regla' => $regla, 'texto' => $texto, 'recorrido' => $rec, 'hora' => $h];

    if (!empty($e['flex'])) {
        $corte = substr($cfg['corte_flex'], 0, 5);
        if ($hora < $corte && ps_es_habil($dia, $cfg, $exc)) return $r($dia, 'flex_mismo_dia', "Flex que entró a las $hora, antes del corte de las $corte: se entrega en el día.");
        $f = ps_siguiente_habil($dia, $cfg, $exc);
        return $r($f, 'flex_dia_siguiente', $hora >= $corte ? "Flex que entró a las $hora, después del corte de las $corte: día hábil siguiente." : 'Flex que entró en un día no hábil: día hábil siguiente.');
    }

    $loc = (string) ($e['localidad'] ?? '');
    if (ps_es_capital($loc, (string) ($e['cp'] ?? ''))) {
        return $r(ps_siguiente_habil($dia, $cfg, $exc), 'capital', 'Córdoba Capital: día hábil siguiente al alta.');
    }

    $tope = function (string $motivo) use ($ts, $cfg, $exc, $r) {
        $h = max(1, (int) $cfg['tope_horas']);
        $f = date('Y-m-d', $ts + $h * 3600);
        if (!ps_es_habil($f, $cfg, $exc)) $f = ps_siguiente_habil($f, $cfg, $exc);
        return $r($f, 'tope', "$motivo Se aplica el tope de $h h.");
    };

    if (trim($loc) === '') return $tope('El envío no tiene localidad de destino.');
    $ids = ps_localidad_ids($db, $loc);
    if (!$ids) return $tope("La localidad \"$loc\" no está en Logística → Localidades.");

    // Recorridos que pisan la localidad y sus días planificados
    $in = implode(',', array_map('intval', $ids));
    $plan = [];
    try {
        $q = $db->query("SELECT p.Recorrido, p.DiaSemana, TIME_FORMAT(p.HoraSalida, '%H:%i') AS Hora
                         FROM plan_salidas p JOIN plan_salidas_localidades pl ON pl.Recorrido = p.Recorrido AND pl.idLocalidad IN ($in)
                         WHERE p.Activo = 1");
        foreach ($q->fetch_all(MYSQLI_ASSOC) as $x) $plan[(int) $x['Recorrido']][(int) $x['DiaSemana']] = (string) $x['Hora'];
        // recorridos con la localidad pero sin días: pueden tener salidas extra
        $q = $db->query("SELECT DISTINCT Recorrido FROM plan_salidas_localidades WHERE idLocalidad IN ($in)");
        foreach ($q->fetch_all(MYSQLI_ASSOC) as $x) $plan[(int) $x['Recorrido']] = $plan[(int) $x['Recorrido']] ?? [];
    } catch (Throwable $ex) {
        return $tope('El Plan de Salidas todavía no está cargado.');
    }
    if (!$plan) return $tope("Ningún recorrido del Plan de Salidas pisa \"$loc\".");

    $desde = $cfg['interior_mismo_dia'] === '1' ? 0 : 1;
    for ($i = $desde; $i <= 28; $i++) {
        $f = date('Y-m-d', strtotime("$dia +$i day"));
        if (ps_es_feriado($f, $exc)) continue;
        $mejor = null;
        foreach ($plan as $rec => $dias) {
            $h = ps_sale($rec, $f, $dias, $exc);
            if ($h === null) continue;
            if ($i === 0 && $h !== '' && $h <= $hora) continue; // ya salió
            if ($mejor === null || ($h !== '' && ($mejor[1] === '' || $h < $mejor[1]))) $mejor = [$rec, $h];
        }
        if ($mejor) {
            $nom = PS_DIAS[(int) date('N', strtotime($f))];
            return $r($f, 'interior', "Interior: próxima salida a \"$loc\" el $nom" . ($mejor[1] !== '' ? " a las {$mejor[1]}" : '') . " (recorrido {$mejor[0]}).", $mejor[0], $mejor[1] ?: null);
        }
    }
    return $tope("Ningún recorrido que pisa \"$loc\" tiene salidas en las próximas 4 semanas.");
}

// Ventana de 8 semanas que termina en el último día con salidas cargadas (en sandbox la base es una copia).
function ps_ventana(mysqli $db): array
{
    $max = (string) ($db->query("SELECT MAX(Fecha) AS f FROM Logistica WHERE Eliminado = 0 AND Fecha <= CURDATE() - INTERVAL 1 DAY")->fetch_assoc()['f'] ?? '');
    $hasta = $max ?: date('Y-m-d', strtotime('-1 day'));
    return [date('Y-m-d', strtotime("$hasta -55 day")), $hasta];
}

// Envíos entregados por recorrido real (el de la orden) y localidad, en la ventana.
function ps_entregas_por_recorrido(mysqli $db, string $desde, string $hasta): array
{
    $st = $db->prepare("SELECT CAST(l.Recorrido AS SIGNED) AS Recorrido, t.LocalidadDestino AS Loc, COUNT(DISTINCT s.CodigoSeguimiento) AS n
                        FROM Seguimiento s
                        JOIN Logistica l ON l.NumerodeOrden = s.NumerodeOrden AND l.Eliminado = 0
                        JOIN TransClientes t ON t.CodigoSeguimiento = s.CodigoSeguimiento AND t.Eliminado = 0
                        WHERE s.Eliminado = 0 AND s.Estado = 'Entregado al Cliente' AND s.NumerodeOrden > 0 AND s.Fecha BETWEEN ? AND ?
                        GROUP BY l.Recorrido, t.LocalidadDestino");
    $st->bind_param('ss', $desde, $hasta);
    $st->execute();
    return $st->get_result()->fetch_all(MYSQLI_ASSOC);
}

// Precarga: arma el plan con las salidas y entregas reales de las 8 semanas. Reemplaza lo que vino de una
// precarga anterior; lo cargado o cambiado a mano (Origen = 'manual') no se toca.
function ps_precargar(mysqli $mysqli, string $usuario): array
{
    $ahora = date('Y-m-d H:i:s');
    [$desde, $hasta] = ps_ventana($mysqli);

    // 1) Días: un recorrido activo sale un día de la semana si salió ese día en al menos 3 de las 8 semanas.
    //    Hora: la hora programada (Logistica.Hora) más repetida en esos días.
    $st = $mysqli->prepare("SELECT CAST(l.Recorrido AS SIGNED) AS Recorrido, l.Fecha, TIME_FORMAT(l.Hora, '%H:%i') AS Hora
                            FROM Logistica l JOIN Recorridos r ON r.Numero = l.Recorrido AND r.Activo = 1
                            WHERE l.Eliminado = 0 AND l.Fecha BETWEEN ? AND ?");
    $st->bind_param('ss', $desde, $hasta);
    $st->execute();
    $acum = [];
    foreach ($st->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        $dow = (int) date('N', strtotime($r['Fecha']));
        $acum[$r['Recorrido']][$dow]['fechas'][$r['Fecha']] = true;
        if ($r['Hora'] && $r['Hora'] !== '00:00') $acum[$r['Recorrido']][$dow]['horas'][$r['Hora']] = ($acum[$r['Recorrido']][$dow]['horas'][$r['Hora']] ?? 0) + 1;
    }
    $mysqli->begin_transaction();
    $mysqli->query("DELETE FROM plan_salidas WHERE Origen = 'precarga'");
    $mysqli->query("DELETE FROM plan_salidas_localidades WHERE Origen = 'precarga'");
    $ins = $mysqli->prepare("INSERT IGNORE INTO plan_salidas (Recorrido, DiaSemana, HoraSalida, Activo, Origen, Semanas, ActualizadoPor, Actualizado)
                             VALUES (?, ?, ?, 1, 'precarga', ?, ?, ?)");
    $enPlan = [];
    $nDias = 0;
    foreach ($acum as $rec => $dias) {
        foreach ($dias as $dow => $x) {
            $sem = count($x['fechas']);
            if ($sem < 3) continue;
            $h = null;
            if (!empty($x['horas'])) { arsort($x['horas']); $h = (string) array_key_first($x['horas']); }
            $rec = (int) $rec;
            $ins->bind_param('iisiss', $rec, $dow, $h, $sem, $usuario, $ahora);
            $ins->execute();
            $nDias += $ins->affected_rows;
            $enPlan[$rec] = true;
        }
    }
    // los recorridos cargados a mano también reciben localidades
    foreach ($mysqli->query("SELECT DISTINCT Recorrido FROM plan_salidas")->fetch_all(MYSQLI_ASSOC) as $r) $enPlan[(int) $r['Recorrido']] = true;

    // 2) Localidades: las del interior donde el recorrido entregó al menos 3 envíos en la ventana.
    $porRec = [];
    $sinMatch = [];
    foreach (ps_entregas_por_recorrido($mysqli, $desde, $hasta) as $r) {
        $rec = (int) $r['Recorrido'];
        if (!isset($enPlan[$rec]) || trim((string) $r['Loc']) === '' || ps_es_capital($r['Loc'])) continue;
        $ids = ps_localidad_ids($mysqli, $r['Loc']);
        if (!$ids) { $k = trim((string) $r['Loc']); $sinMatch[$k] = ($sinMatch[$k] ?? 0) + (int) $r['n']; continue; }
        foreach ($ids as $id) $porRec[$rec][$id] = ($porRec[$rec][$id] ?? 0) + (int) $r['n'];
    }
    $ins = $mysqli->prepare("INSERT IGNORE INTO plan_salidas_localidades (Recorrido, idLocalidad, Origen, Envios, ActualizadoPor, Actualizado)
                             VALUES (?, ?, 'precarga', ?, ?, ?)");
    $nLoc = 0;
    foreach ($porRec as $rec => $locs) {
        foreach ($locs as $id => $n) {
            if ($n < 3) continue;
            $ins->bind_param('iiiss', $rec, $id, $n, $usuario, $ahora);
            $ins->execute();
            $nLoc += $ins->affected_rows;
        }
    }
    $mysqli->commit();
    arsort($sinMatch);
    $sinMatch = array_filter($sinMatch, fn($n) => $n >= 3);
    return ['desde' => $desde, 'hasta' => $hasta, 'dias' => $nDias, 'recorridos' => count($acum), 'localidades' => $nLoc,
            'sinLocalidad' => array_slice($sinMatch, 0, 30, true)];
}

// Envíos del interior de la ventana agrupados por localidad. Las que coinciden con Logística → Localidades
// (por nombre o alias) van con clave "id<N>"; las que no, por nombre normalizado, con cómo llegan escritas
// y un domicilio de ejemplo para que el operador la pueda buscar.
function ps_envios_interior(mysqli $db): array
{
    static $cache = null;
    if ($cache !== null) return $cache;
    [$desde, $hasta] = ps_ventana($db);
    $st = $db->prepare("SELECT TRIM(LocalidadDestino) AS Loc, COUNT(*) AS n, MAX(DomicilioDestino) AS Dom FROM TransClientes
                        WHERE Eliminado = 0 AND TipoDeComprobante = 'Remito' AND Fecha BETWEEN ? AND ? GROUP BY TRIM(LocalidadDestino)");
    $st->bind_param('ss', $desde, $hasta);
    $st->execute();
    $filas = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    $agg = [];
    foreach ($filas as $r) {
        $loc = (string) $r['Loc'];
        if ($loc === '' || ps_es_capital($loc)) continue;
        $ids = ps_localidad_ids($db, $loc);
        $k = $ids ? 'id' . $ids[0] : 'x' . ps_normalizar($loc);
        if (!isset($agg[$k])) $agg[$k] = ['nombre' => $loc, 'envios' => 0, 'ids' => $ids, 'textos' => [], 'ejemplo' => ''];
        $agg[$k]['envios'] += (int) $r['n'];
        $agg[$k]['textos'][] = $loc;
        if ($agg[$k]['ejemplo'] === '' && trim((string) $r['Dom']) !== '') $agg[$k]['ejemplo'] = trim((string) $r['Dom']);
    }
    return $cache = ['desde' => $desde, 'hasta' => $hasta, 'porLocalidad' => $agg];
}

// Ids de localidades que pisa algún recorrido con al menos un día activo en el plan.
function ps_localidades_cubiertas(mysqli $db): array
{
    $c = [];
    foreach ($db->query("SELECT DISTINCT pl.idLocalidad FROM plan_salidas_localidades pl
                         JOIN plan_salidas p ON p.Recorrido = pl.Recorrido AND p.Activo = 1")->fetch_all(MYSQLI_ASSOC) as $r) $c[(int) $r['idLocalidad']] = true;
    return $c;
}

// Cobertura: localidades del interior con envíos (≥ 3 en la ventana) que ningún recorrido del plan pisa,
// separadas en las que existen en Localidades (se asignan a un recorrido) y las que no (se vinculan o se crean).
function ps_cobertura(mysqli $db): array
{
    $e = ps_envios_interior($db);
    $cub = ps_localidades_cubiertas($db);
    $sinSalida = [];
    $sinLocalidad = [];
    foreach ($e['porLocalidad'] as $x) {
        if ($x['envios'] < 3) continue;
        if (!$x['ids']) { $sinLocalidad[] = ['nombre' => $x['nombre'], 'envios' => $x['envios'], 'textos' => $x['textos'], 'ejemplo' => $x['ejemplo']]; continue; }
        if (array_filter($x['ids'], fn($i) => isset($cub[$i]))) continue;
        $sinSalida[] = ['nombre' => $x['nombre'], 'envios' => $x['envios'], 'id' => $x['ids'][0]];
    }
    $orden = fn($a, $b) => $b['envios'] <=> $a['envios'];
    usort($sinSalida, $orden);
    usort($sinLocalidad, $orden);
    return ['desde' => $e['desde'], 'hasta' => $e['hasta'], 'sinSalida' => array_slice($sinSalida, 0, 60), 'sinLocalidad' => array_slice($sinLocalidad, 0, 60)];
}

// Vincula nombres como llegan en los envíos a una localidad. Con $corregir, además reescribe esos nombres
// en TransClientes con el nombre de la localidad (todos los envíos con exactamente ese texto).
function ps_vincular(mysqli $db, array $textos, int $idLocalidad, bool $corregir, string $usuario): array
{
    $loc = $db->query("SELECT id, Localidad FROM Localidades WHERE id = " . (int) $idLocalidad)->fetch_assoc();
    if (!$loc) throw new RuntimeException('La localidad elegida no existe.');
    $propio = ps_normalizar($loc['Localidad']);
    $ahora = date('Y-m-d H:i:s');
    $ins = $db->prepare("INSERT INTO localidades_alias (Alias, Texto, idLocalidad, Usuario, Creado) VALUES (?, ?, ?, ?, ?)
                         ON DUPLICATE KEY UPDATE Texto = VALUES(Texto), idLocalidad = VALUES(idLocalidad), Usuario = VALUES(Usuario), Creado = VALUES(Creado)");
    $alias = 0;
    $limpios = [];
    foreach ($textos as $t) {
        $t = mb_substr(trim((string) $t), 0, 120);
        $n = mb_substr(ps_normalizar($t), 0, 80);
        if ($t === '' || $n === '') continue;
        $limpios[] = $t;
        if ($n === $propio) continue;
        $ins->bind_param('ssiss', $n, $t, $idLocalidad, $usuario, $ahora);
        $ins->execute();
        $alias++;
    }
    $corregidos = 0;
    if ($corregir && $limpios) {
        $marcas = implode(',', array_fill(0, count($limpios), '?'));
        $st = $db->prepare("UPDATE TransClientes SET LocalidadDestino = ? WHERE Eliminado = 0 AND TRIM(LocalidadDestino) IN ($marcas)");
        $params = array_merge([$loc['Localidad']], $limpios);
        $st->bind_param(str_repeat('s', count($params)), ...$params);
        $st->execute();
        $corregidos = $st->affected_rows;
    }
    ps_mapa_localidades($db, true);
    return ['alias' => $alias, 'corregidos' => $corregidos, 'localidad' => $loc['Localidad']];
}

// Localidad que aparece escrita en el domicilio ("Sarmiento 560, La Calera, Provincia de Córdoba" → La Calera):
// la que aparece como palabras completas más a la derecha. Sirve para sugerir cuando la localidad llegó mal.
function ps_localidad_en_domicilio(mysqli $db, ?string $domicilio): ?array
{
    // "Calle 123, Localidad, Provincia": la calle no cuenta (hay calles que se llaman como localidades: Sarmiento, Pilar)
    $partes = array_map('trim', explode(',', (string) $domicilio));
    $sinComas = count($partes) === 1; // "Rivadavia y Azurduy cosquin": la localidad va al final, nunca al principio
    if (!$sinComas) array_shift($partes);
    $d = ' ' . ps_normalizar(implode(' ', $partes)) . ' ';
    if (trim($d) === '') return null;
    static $nombres = null;
    if ($nombres === null) {
        $nombres = [];
        foreach ($db->query("SELECT id, Localidad FROM Localidades")->fetch_all(MYSQLI_ASSOC) as $r) {
            $n = ps_normalizar($r['Localidad']);
            if (strlen($n) >= 4 && !isset($nombres[$n])) $nombres[$n] = ['id' => (int) $r['id'], 'nombre' => $r['Localidad']];
        }
        uksort($nombres, fn($a, $b) => strlen($b) <=> strlen($a));
    }
    // Con comas el orden es calle, localidad, departamento, provincia: gana la PRIMERA que aparece después de la
    // calle ("…, Villa Santa Rosa, Río Primero, …" no es Río Primero). Sin comas, la del final.
    $mejor = null;
    $mejorPos = null;
    foreach ($nombres as $n => $l) {
        $p = $sinComas ? strrpos($d, " $n ") : strpos($d, " $n ");
        if ($p === false || ($sinComas && $p === 0)) continue;
        // "Villa María" y "María": van ordenadas de la más larga a la más corta, así que en empate gana la más larga
        $clave = $sinComas ? $p + strlen($n) : -$p;
        if ($mejorPos === null || $clave > $mejorPos) { $mejorPos = $clave; $mejor = $l; }
    }
    if ($mejor) return $mejor;
    // Sin localidad del interior: ¿es Córdoba Capital? ("X5000 AGG", "Ciudad de Córdoba", "…, Córdoba, …")
    foreach ($partes as $parte) {
        if (!ps_es_capital($parte)) continue;
        foreach ($nombres as $n => $l) if (ps_es_capital($l['nombre'])) return $l;
    }
    return null;
}

// Localidad de destino de un envío, con el nombre de Logística → Localidades (o "Córdoba" para Capital).
// La usa la aceptación de la preventa (Ventas/AgregarRepoVentaWeb.php) para que lo que se graba en TransClientes
// sea siempre una localidad conocida y no lo que adivine Google (el departamento "Colón", un código "JAB").
// Orden: la ciudad que mandaron (nombre o alias) → Capital por nombre o CP → la que figura en el domicilio →
// la única localidad de ese CP → la de Google si es una localidad conocida. '' si no hay ninguna confiable.
function ps_resolver_localidad(mysqli $db, ?string $ciudad, ?string $cp, ?string $domicilio, ?string $google = ''): string
{
    $ciudad = trim((string) $ciudad);
    $cpN = preg_replace('/\D/', '', (string) $cp);
    $capital = 'Córdoba';
    $nombreDe = function (array $ids) use ($db): string {
        static $nombres = null;
        if ($nombres === null) $nombres = array_column($db->query("SELECT id, Localidad FROM Localidades")->fetch_all(MYSQLI_ASSOC), 'Localidad', 'id');
        return (string) ($nombres[$ids[0]] ?? '');
    };
    $porCp = function (string $cp) use ($db): string {
        if ($cp === '') return '';
        $st = $db->prepare("SELECT Localidad FROM Localidades WHERE Cp = ?");
        $st->bind_param('s', $cp);
        $st->execute();
        $f = $st->get_result()->fetch_all(MYSQLI_ASSOC);
        $st->close();
        return count($f) === 1 ? (string) $f[0]['Localidad'] : '';
    };
    $cpCapital = $cpN !== '' && ps_es_capital('', $cpN);
    $ciudadCapital = $ciudad !== '' && ps_es_capital($ciudad);

    // 1) la ciudad que mandaron, si es una localidad del interior conocida (si es la misma escrita distinto,
    //    se deja como vino: "Villa María" y "VILLA MARIA" son la misma para el plan)
    if ($ciudad !== '' && !$ciudadCapital) {
        $ids = ps_localidad_ids($db, $ciudad);
        if ($ids) {
            $n = $nombreDe($ids);
            if (ps_es_capital($n)) return $capital;
            return ps_normalizar($n) === ps_normalizar($ciudad) ? $ciudad : $n;
        }
        // tres letras sueltas ("JJO", "MXW", "IIA") = el final de un código postal argentino (X5000JJO), no una ciudad
        if (preg_match('/^[A-Za-z]{3}$/', $ciudad)) $ciudad = '';
    }
    // 2) Capital: "Córdoba" con CP de Capital (o sin CP); "Córdoba" con CP del interior es la provincia
    if ($ciudadCapital && ($cpN === '' || $cpCapital)) return $capital;
    if ($cpCapital && $ciudad === '') return $capital;
    // Una localidad que no tenemos cargada, confirmada por el domicilio ("…, Villa Santa Rosa, Río Primero, …"):
    // no se adivina otra (Río Primero es el departamento). Queda como vino para que el operador la cree.
    $partesDom = array_map('ps_normalizar', explode(',', (string) $domicilio));
    if ($ciudad !== '' && !$ciudadCapital && count($partesDom) > 2 && $partesDom[1] === ps_normalizar($ciudad)) return '';
    // 3) la localidad escrita en el domicilio ("Sarmiento 560, La Calera, Provincia de Córdoba")
    $enDom = ps_localidad_en_domicilio($db, $domicilio);
    if ($enDom) return ps_es_capital($enDom['nombre']) ? $capital : $enDom['nombre'];
    // 4) el CP, si es de una sola localidad. Un CP de Capital solo cuenta si no mandaron otra ciudad:
    //    "COLONIA TIROLESA" con CP 5000 no es Capital, es una localidad que falta cargar.
    if ($cpCapital) return $ciudad === '' ? $capital : '';
    $n = $porCp($cpN);
    if ($n !== '') return ps_es_capital($n) ? $capital : $n;
    // 5) lo que dijo Google, solo si es una localidad conocida
    if (trim((string) $google) !== '') {
        if (ps_es_capital($google)) return $capital;
        $ids = ps_localidad_ids($db, $google);
        if ($ids) return $nombreDe($ids);
    }
    return '';
}

// Envíos de la ventana que llegaron con alguno de estos nombres de localidad, con la localidad sugerida.
function ps_envios_de_nombre(mysqli $db, array $textos): array
{
    $textos = array_values(array_filter(array_map(fn($t) => trim((string) $t), $textos), 'strlen'));
    if (!$textos) return [];
    [$desde, $hasta] = ps_ventana($db);
    $marcas = implode(',', array_fill(0, count($textos), '?'));
    $st = $db->prepare("SELECT id, Fecha, CodigoSeguimiento, ClienteDestino, DomicilioDestino, LocalidadDestino, RazonSocial FROM TransClientes
                        WHERE Eliminado = 0 AND TipoDeComprobante = 'Remito' AND Fecha BETWEEN ? AND ? AND TRIM(LocalidadDestino) IN ($marcas)
                        ORDER BY Fecha DESC LIMIT 300");
    $params = array_merge([$desde, $hasta], $textos);
    $st->bind_param(str_repeat('s', count($params)), ...$params);
    $st->execute();
    $out = [];
    foreach ($st->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        $sug = ps_localidad_en_domicilio($db, $r['DomicilioDestino']);
        $out[] = ['id' => (int) $r['id'], 'fecha' => $r['Fecha'], 'codigo' => $r['CodigoSeguimiento'], 'destinatario' => trim((string) $r['ClienteDestino']),
                  'domicilio' => trim((string) $r['DomicilioDestino']), 'localidad' => $r['LocalidadDestino'], 'remitente' => $r['RazonSocial'],
                  'sugerida' => $sug ? $sug['nombre'] : null];
    }
    return $out;
}

// Corrige la localidad de envíos puntuales: [idTransClientes => idLocalidad]. Graba el nombre de la localidad.
function ps_asignar_envios(mysqli $db, array $asignaciones): int
{
    $nombres = [];
    foreach ($db->query("SELECT id, Localidad FROM Localidades")->fetch_all(MYSQLI_ASSOC) as $r) $nombres[(int) $r['id']] = $r['Localidad'];
    $st = $db->prepare("UPDATE TransClientes SET LocalidadDestino = ? WHERE id = ? AND Eliminado = 0");
    $n = 0;
    foreach ($asignaciones as $idEnvio => $idLoc) {
        $idEnvio = (int) $idEnvio;
        if ($idEnvio <= 0 || !isset($nombres[(int) $idLoc])) continue;
        $nom = ps_es_capital($nombres[(int) $idLoc]) ? 'Córdoba' : $nombres[(int) $idLoc];
        $st->bind_param('si', $nom, $idEnvio);
        $st->execute();
        $n += $st->affected_rows;
    }
    return $n;
}

// Alta rápida de una localidad de Córdoba desde el Plan de Salidas (mismos campos que Logística → Localidades).
function ps_crear_localidad(mysqli $db, string $nombre, string $cp): int
{
    $nombre = mb_substr(trim(preg_replace('/\s+/', ' ', $nombre)), 0, 50);
    if ($nombre === '') throw new RuntimeException('Escribí el nombre de la localidad.');
    $ids = ps_mapa_localidades($db)[ps_normalizar($nombre)] ?? [];
    if ($ids) return $ids[0];
    $cp = mb_substr(trim($cp), 0, 10);
    $st = $db->prepare("INSERT INTO Localidades (Localidad, Provincia, Recorrido, Km, Web, Cp, DiaSalida) VALUES (?, 'Cordoba', '', '', 0, ?, '')");
    $st->bind_param('ss', $nombre, $cp);
    $st->execute();
    $id = (int) $db->insert_id;
    ps_mapa_localidades($db, true);
    return $id;
}

// Completa Lat/Lng de las localidades que no tienen, de a $max por llamada (Geocoding de Google, key de servidor).
// Las que Google no encuentra quedan en 0,0 para no volver a buscarlas. Devuelve cuántas quedan sin coordenadas.
function ps_geocodificar(mysqli $db, int $max = 25): array
{
    $cfg = __DIR__ . '/../../../Conexion/google_config.php';
    if (!is_file($cfg)) return ['hechas' => 0, 'faltan' => 0, 'error' => 'Falta Conexion/google_config.php en este servidor.'];
    require_once $cfg;
    $filas = $db->query("SELECT id, Localidad FROM Localidades WHERE Lat IS NULL LIMIT " . (int) $max)->fetch_all(MYSQLI_ASSOC);
    $up = $db->prepare("UPDATE Localidades SET Lat = ?, Lng = ? WHERE id = ?");
    $hechas = 0;
    foreach ($filas as $r) {
        $url = 'https://maps.googleapis.com/maps/api/geocode/json?region=ar&components=' . rawurlencode('country:AR|administrative_area:Cordoba')
             . '&address=' . rawurlencode($r['Localidad'] . ', Córdoba, Argentina') . '&key=' . GOOGLE_API_KEY_SERVER;
        $ctx = stream_context_create(['http' => ['timeout' => 8]]);
        $j = json_decode((string) @file_get_contents($url, false, $ctx), true);
        $status = $j['status'] ?? '';
        if ($status !== 'OK' && $status !== 'ZERO_RESULTS') break; // cuota o key: se reintenta en la próxima
        $p = $j['results'][0]['geometry']['location'] ?? ['lat' => 0, 'lng' => 0];
        $lat = (float) $p['lat'];
        $lng = (float) $p['lng'];
        $id = (int) $r['id'];
        $up->bind_param('ddi', $lat, $lng, $id);
        $up->execute();
        $hechas++;
    }
    $faltan = (int) $db->query("SELECT COUNT(*) AS n FROM Localidades WHERE Lat IS NULL")->fetch_assoc()['n'];
    return ['hechas' => $hechas, 'faltan' => $faltan];
}

// Datos del mapa del interior: localidades con coordenadas, envíos de la ventana y recorridos del plan que las pisan.
function ps_mapa(mysqli $db): array
{
    $e = ps_envios_interior($db);
    $envios = [];
    foreach ($e['porLocalidad'] as $x) foreach ($x['ids'] as $i) $envios[$i] = ($envios[$i] ?? 0) + $x['envios'];
    $recs = [];
    foreach ($db->query("SELECT pl.idLocalidad, pl.Recorrido FROM plan_salidas_localidades pl
                         WHERE EXISTS (SELECT 1 FROM plan_salidas p WHERE p.Recorrido = pl.Recorrido AND p.Activo = 1)")->fetch_all(MYSQLI_ASSOC) as $r) {
        $recs[(int) $r['idLocalidad']][] = (int) $r['Recorrido'];
    }
    $locs = [];
    foreach ($db->query("SELECT id, Localidad, Lat, Lng FROM Localidades WHERE Lat IS NOT NULL AND NOT (Lat = 0 AND Lng = 0)")->fetch_all(MYSQLI_ASSOC) as $r) {
        $id = (int) $r['id'];
        if (ps_es_capital($r['Localidad'])) continue;
        $locs[] = ['id' => $id, 'nombre' => $r['Localidad'], 'lat' => (float) $r['Lat'], 'lng' => (float) $r['Lng'],
                   'envios' => $envios[$id] ?? 0, 'recorridos' => $recs[$id] ?? []];
    }
    return ['desde' => $e['desde'], 'hasta' => $e['hasta'], 'localidades' => $locs];
}
