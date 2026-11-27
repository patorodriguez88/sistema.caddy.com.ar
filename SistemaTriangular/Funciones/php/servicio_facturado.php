<?php
// Un servicio (envío / remito de TransClientes) ya facturado es intocable: no se le cambia la fecha,
// el importe, los renglones de venta, Simple/Flex ni se elimina. Si hay que corregirlo, primero se
// hace la nota de crédito (facturar.php, Facturar=3), que lo libera (Facturado=0) y queda editable.
//
// Facturado = TransClientes.Facturado=1 o un cargo vivo en Ctasctes con Facturado=1
// (los dos los graba facturar.php y los dos los libera la NC).
//
// FIX (27/11/2026): desde la ficha de Servicios se podía cambiar la fecha de un servicio facturado
// (y también editar/borrar renglones, cambiar Flex o eliminarlo desde varias pantallas).

const SERVICIO_FACTURADO_MSG = 'El servicio ya está facturado: no se puede modificar ni eliminar. Si hay que corregirlo, primero hacé la nota de crédito.';

function servicioFacturadoId(mysqli $db, $idTrans): bool
{
    $idTrans = (int) $idTrans;
    if ($idTrans <= 0) return false;
    $st = $db->prepare("SELECT
        (SELECT IFNULL(MAX(Facturado),0) FROM TransClientes WHERE id = ?) +
        (SELECT COUNT(*) FROM Ctasctes WHERE idTransClientes = ? AND IFNULL(Eliminado,0) = 0 AND Facturado = 1)");
    $st->bind_param('ii', $idTrans, $idTrans);
    $st->execute();
    $n = (int) $st->get_result()->fetch_row()[0];
    $st->close();
    return $n > 0;
}

// Por código de seguimiento: alcanza con que una guía viva con ese código esté facturada.
function servicioFacturadoCs(mysqli $db, $cs): bool
{
    $cs = trim((string) $cs);
    if ($cs === '') return false;
    $st = $db->prepare("SELECT t.id FROM TransClientes t WHERE t.CodigoSeguimiento = ? AND IFNULL(t.Eliminado,0) = 0");
    $st->bind_param('s', $cs);
    $st->execute();
    $ids = array_column($st->get_result()->fetch_all(MYSQLI_ASSOC), 'id');
    $st->close();
    foreach ($ids as $id) if (servicioFacturadoId($db, $id)) return true;
    return false;
}

// Por renglón de Ventas (idPedido): el servicio es el de su NumPedido.
function servicioFacturadoPedido(mysqli $db, $idPedido): bool
{
    $idPedido = (int) $idPedido;
    if ($idPedido <= 0) return false;
    $st = $db->prepare("SELECT NumPedido FROM Ventas WHERE idPedido = ? LIMIT 1");
    $st->bind_param('i', $idPedido);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    return $row ? servicioFacturadoCs($db, $row['NumPedido']) : false;
}

// Corta el request con un JSON de error si el servicio está facturado. $extra agrega las claves de
// "éxito" que espera cada pantalla (en 0) para que ninguna lo tome como guardado.
function bloquearSiFacturado(bool $facturado, array $extra = []): void
{
    if (!$facturado) return;
    echo json_encode(array_merge($extra, ['success' => 0, 'facturado' => 1, 'error' => SERVICIO_FACTURADO_MSG, 'msg' => SERVICIO_FACTURADO_MSG]));
    exit;
}
