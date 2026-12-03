<?php
// Cálculo de seguros: una sola lógica para la pantalla (Procesos/php/seguros.php) y el informe PDF
// (Informes/SegurosPdf.php).
//
// Qué entra: los envíos (TransClientes) del período. NO entran:
//  - las guías de carga: son las colectas y su valor declarado es la suma de los envíos que agrupan,
//    que ya se cuentan uno por uno (sumarlas contaba la mercadería dos veces);
//  - los recibos de pago: no son envíos.
// "A revisar": envíos con valor declarado mayor a Variables.ValorDeclaradoMaximo (Datos → Variables).
// No se suman al total a asegurar hasta que alguien los corrija; casi siempre son errores de carga
// (ej. 99.999.999,99, el tope del campo, cuando el Excel traía otra cosa en esa columna). 0 = sin límite.

const SEGUROS_TIPOS_FUERA = ['GUIA DE CARGA', 'Recibo de Pago'];

function seguroVariable(mysqli $mysqli, string $nombre, float $porDefecto = 0.0): float
{
    $stmt = $mysqli->prepare("SELECT Valor FROM Variables WHERE Nombre = ? LIMIT 1");
    $stmt->bind_param('s', $nombre);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ? (float) $row['Valor'] : $porDefecto;
}

/**
 * @return array{con_seguro:array,sin_seguro:array,excluidos:array,a_revisar:array,monto_min_global:float,valor_maximo:float}
 */
function seguroCalcular(mysqli $mysqli, string $desde, string $hasta, ?int $clienteId, array $excluidos): array
{
    $montoMinGlobal = seguroVariable($mysqli, 'MontoMinimoSeguro');
    $valorMaximo = seguroVariable($mysqli, 'ValorDeclaradoMaximo');

    $tiposFuera = "'" . implode("','", SEGUROS_TIPOS_FUERA) . "'";
    $sql = "SELECT
                t.id, t.Fecha, t.NumeroComprobante, t.CodigoSeguimiento, t.RazonSocial, t.CodigoProveedor,
                t.TipoDeComprobante, IFNULL(t.Origen, '') AS Origen,
                COALESCE(t.ValorDeclarado, 0) AS ValorDeclarado,
                c.id                          AS idCliente,
                COALESCE(c.sure, 0)           AS sure,
                COALESCE(c.sure_min, 0)       AS sure_min,
                COALESCE(c.sure_perc, 100)    AS sure_perc
            FROM TransClientes t
            LEFT JOIN Clientes c ON c.id = t.idClienteOrigen AND t.idClienteOrigen > 0
            WHERE t.Eliminado = 0 AND t.Fecha BETWEEN ? AND ?
              AND IFNULL(t.TipoDeComprobante, '') NOT IN ($tiposFuera)"
          . ($clienteId ? " AND t.idClienteOrigen = ?" : "")
          . " ORDER BY t.Fecha DESC, t.RazonSocial";

    $stmt = $mysqli->prepare($sql);
    if ($clienteId) {
        $stmt->bind_param('ssi', $desde, $hasta, $clienteId);
    } else {
        $stmt->bind_param('ss', $desde, $hasta);
    }
    $stmt->execute();
    $items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $con = $sin = $exc = $revisar = [];
    foreach ($items as $row) {
        $idCliente = $row['idCliente'] !== null ? (int) $row['idCliente'] : null;
        if (!empty($excluidos) && $idCliente !== null && in_array($idCliente, $excluidos, true)) {
            $exc[] = $row;
            continue;
        }

        $valorDeclarado = (float) $row['ValorDeclarado'];

        if ($valorMaximo > 0 && $valorDeclarado > $valorMaximo) {
            $revisar[] = $row;
            continue;
        }

        if ((int) $row['sure'] === 1) {
            $perc = (float) $row['sure_perc'];
            $min  = (float) $row['sure_min'];
            // ValorDeclarado ya viene con el % aplicado (ej: 45690 = 30% de 152300).
            // Se recupera el valor real revirtiéndolo y se usa ValorDeclarado como efectivo.
            $row['valor_real']       = $perc > 0 ? round($valorDeclarado * 100 / $perc, 2) : $valorDeclarado;
            $row['valor_efectivo']   = round($valorDeclarado, 2);
            $row['monto_minimo']     = $min;
            $row['valor_a_asegurar'] = round(max($valorDeclarado, $min), 2);
            $row['perc_aplicado']    = $perc;
            $con[] = $row;
        } else {
            $row['valor_real']       = $valorDeclarado;
            $row['valor_efectivo']   = $valorDeclarado;
            $row['monto_minimo']     = $montoMinGlobal;
            $row['valor_a_asegurar'] = round(max($valorDeclarado, $montoMinGlobal), 2);
            $row['perc_aplicado']    = 100;
            $sin[] = $row;
        }
    }

    return [
        'con_seguro'       => $con,
        'sin_seguro'       => $sin,
        'excluidos'        => $exc,
        'a_revisar'        => $revisar,
        'monto_min_global' => $montoMinGlobal,
        'valor_maximo'     => $valorMaximo,
    ];
}
