<?php
// Externos → Envíos → "Liquidaciones": las facturas que presentaron los repartidores externos (una por comprobante),
// con sus órdenes, servicios y lo pagado. Sale de Externos_rendicion (cada servicio queda con el comprobante que
// lo liquidó al cargar la factura desde las órdenes del repartidor).
include_once __DIR__ . '/../../../Conexion/Conexioni.php';
header('Content-Type: application/json; charset=utf-8');

$fecha = '/^\d{4}-\d{2}-\d{2}$/';
$desde = (string) ($_POST['Desde'] ?? '');
$hasta = (string) ($_POST['Hasta'] ?? '');
if (!preg_match($fecha, $desde) || !preg_match($fecha, $hasta)) { echo json_encode(['data' => []]); exit; }

$st = $mysqli->prepare("SELECT er.IdEmpleado,
                               MAX(TRIM(CONCAT(IFNULL(u.Nombre, ''), ' ', IFNULL(u.Apellido, '')))) AS Repartidor,
                               MAX(a.Descripcion) AS Tipo, er.NumeroComprobante AS Numero, MAX(er.FechaComprobante) AS Fecha,
                               GROUP_CONCAT(DISTINCT er.idRendicion ORDER BY er.idRendicion SEPARATOR ', ') AS Ordenes,
                               COUNT(DISTINCT er.idRendicion) AS CantOrdenes, COUNT(*) AS Servicios,
                               SUM(er.PrecioPagado) AS Pagado, SUM(IFNULL(er.CobranzaIntegrada, 0)) AS Cobranza,
                               MIN(er.Rendido) AS Rendido, MAX(er.UsuarioRendido) AS UsuarioRendido
                        FROM Externos_rendicion er
                        LEFT JOIN usuarios u ON u.id = er.IdEmpleado
                        LEFT JOIN AfipTipoDeComprobante a ON a.Codigo = er.TipoComprobante
                        WHERE er.NumeroComprobante <> '' AND er.FechaComprobante BETWEEN ? AND ?
                        GROUP BY er.IdEmpleado, er.TipoComprobante, er.NumeroComprobante
                        ORDER BY Fecha DESC, Repartidor");
$st->bind_param('ss', $desde, $hasta);
$st->execute();
$filas = $st->get_result()->fetch_all(MYSQLI_ASSOC);
$st->close();
echo json_encode(['data' => $filas], JSON_UNESCAPED_UNICODE);
