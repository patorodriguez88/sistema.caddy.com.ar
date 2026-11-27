<?php
// session_start();
include_once "../../../Conexion/Conexioni.php";
require_once __DIR__ . '/../../../Funciones/php/eliminar_envio.php';
require_once('../../../Google/geolocalizar.php');

date_default_timezone_set('America/Argentina/Buenos_Aires');

// Para una parada de COLECTA (idClienteDestino = 18587 Wepoint + idColecta),
// cuenta los bultos hijos que el chofer cerro sin escanear y todavia no
// fueron confirmados en oficina. En cualquier otra fila da 0.
const SQL_COLECTA_SIN_ESCANEAR = "IF(TransClientes.idClienteDestino = 18587 AND IFNULL(TransClientes.idColecta,0) > 0,
                       (SELECT COUNT(DISTINCT h.id)
                          FROM TransClientes h
                         WHERE h.idColecta = TransClientes.idColecta
                           AND h.id <> TransClientes.id
                           AND h.Eliminado = 0
                           AND EXISTS (SELECT 1 FROM Seguimiento s
                                        WHERE s.CodigoSeguimiento = h.CodigoSeguimiento
                                          AND s.status = 'pickup_not_scanned' AND s.Eliminado = 0)
                           AND NOT EXISTS (SELECT 1 FROM Seguimiento s2
                                            WHERE s2.CodigoSeguimiento = h.CodigoSeguimiento
                                              AND s2.status = 'pickup_scanned' AND s2.Eliminado = 0)),
                       0)";

// ---------------------------------------------------------------------------
// Confirmar colecta desde oficina.
// El chofer puede cerrar una colecta con bultos sin escanear (ni a mano ni
// confirmados por ML). Esos servicios quedan en Seguimiento.status =
// 'pickup_not_scanned'. Desde Hoja de Ruta la oficina los revisa y con este
// endpoint los pasa a 'pickup_scanned', dejando quien/cuando/como en las
// columnas que Seguimiento ya tiene (Usuario, TimeStamp, Observaciones).
// ---------------------------------------------------------------------------
if (isset($_POST['ConfirmarColecta'])) {

  $idColecta = (int)($_POST['idColecta'] ?? 0);
  $obs       = trim($_POST['obs'] ?? '');

  if ($idColecta <= 0) {
    echo json_encode(['success' => 0, 'msg' => 'Falta idColecta.']);
    exit;
  }

  $usuario  = $_SESSION['Usuario'] ?? ($_SESSION['Transportista'] ?? 'oficina');
  $sucursal = $_SESSION['Sucursal'] ?? '';

  $estRes = $mysqli->query("SELECT id, Estado FROM Estados WHERE Slug='pickup_scanned' LIMIT 1");
  $est    = $estRes ? $estRes->fetch_assoc() : null;
  if (!$est) {
    echo json_encode(['success' => 0, 'msg' => "Falta el estado 'pickup_scanned' en la tabla Estados."]);
    exit;
  }
  $estId  = (int)$est['id'];
  $estTxt = $mysqli->real_escape_string($est['Estado']);

  // Hijos de la colecta que quedaron sin escanear y todavia no fueron
  // confirmados (idempotente: si ya tiene un pickup_scanned, se saltea).
  $hijos = $mysqli->query(
    "SELECT h.id, h.CodigoSeguimiento, h.idClienteDestino, h.ClienteDestino,
            h.Recorrido, h.NumerodeOrden
       FROM TransClientes h
      WHERE h.idColecta = $idColecta
        AND h.Eliminado = 0
        AND EXISTS (SELECT 1 FROM Seguimiento s
                     WHERE s.CodigoSeguimiento = h.CodigoSeguimiento
                       AND s.status = 'pickup_not_scanned' AND s.Eliminado = 0)
        AND NOT EXISTS (SELECT 1 FROM Seguimiento s2
                         WHERE s2.CodigoSeguimiento = h.CodigoSeguimiento
                           AND s2.status = 'pickup_scanned' AND s2.Eliminado = 0)"
  );

  if (!$hijos) {
    echo json_encode(['success' => 0, 'msg' => 'Error al buscar los bultos: ' . $mysqli->error]);
    exit;
  }

  $obsTxt = 'Colecta confirmada en oficina por ' . $usuario . ($obs !== '' ? ' - ' . $obs : '');
  $obsEsc = $mysqli->real_escape_string($obsTxt);
  $usuEsc = $mysqli->real_escape_string($usuario);
  $sucEsc = $mysqli->real_escape_string($sucursal);

  // El server MySQL del hosting corre en horario de EE.UU. (system_time_zone=PDT),
  // asi que CURDATE()/CURTIME()/NOW() daban la hora ~4hs atrasada respecto de
  // Cordoba (ej. 12:37 se guardaba como 08:37). El resto del sistema toma la
  // hora de PHP con el timezone seteado arriba (date_default_timezone_set), asi
  // que se hace lo mismo aca en vez de las funciones de MySQL.
  $ahoraFecha = date('Y-m-d');
  $ahoraHora  = date('H:i:s');
  $ahoraTs    = date('Y-m-d H:i:s');

  $n = 0;
  while ($h = $hijos->fetch_assoc()) {
    $cs    = $mysqli->real_escape_string($h['CodigoSeguimiento']);
    $idCli = (int)$h['idClienteDestino'];
    $idTr  = (int)$h['id'];
    $dest  = $mysqli->real_escape_string($h['ClienteDestino'] ?? '');
    $rec   = $mysqli->real_escape_string($h['Recorrido'] ?? '');
    $nro   = (int)($h['NumerodeOrden'] ?? 0);

    $ins = $mysqli->query(
      "INSERT INTO Seguimiento
         (Fecha, Hora, Usuario, Sucursal, CodigoSeguimiento, Observaciones,
          Entregado, Estado, Destino, Avisado, idCliente, Retirado, Visitas,
          idTransClientes, TimeStamp, Recorrido, Devuelto, Webhook, state_id,
          NumerodeOrden, status, Eliminado, Estado_id)
       VALUES
         ('$ahoraFecha', '$ahoraHora', '$usuEsc', '$sucEsc', '$cs', '$obsEsc',
          0, '$estTxt', '$dest', 0, $idCli, 1, 0,
          $idTr, '$ahoraTs', '$rec', 0, 0, $estId,
          '$nro', 'pickup_scanned', 0, $estId)"
    );
    if ($ins) $n++;
  }

  echo json_encode(['success' => 1, 'confirmados' => $n]);
  exit;
}

// ---------------------------------------------------------------------------
// Resolver desde oficina bultos de COLECTA que quedaron trabados (Entregado=0,
// HdR cerrada, sin poder cerrar el recorrido). 3 acciones:
//   - EntregarColectaEnDeposito : el bulto SI llego al deposito, el chofer no
//        lo confirmo -> Entregado=1, status 'delivered'.
//   - MarcarNoRetirada          : nunca se retiro -> Estado='No se Pudo Retirar',
//        Retirado=0, se mueve a Recorrido 80 (sale del gate de finalizar_recorrido).
//   - DevolverColecta           : Devuelto=1, status 'returned_to_origin'.
// Input: idColecta (todos los hijos abiertos) o ids[] (TransClientes.id puntuales).
// ---------------------------------------------------------------------------
function _colectaBultosObjetivo(mysqli $mysqli): array
{
  $ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))));
  $idColecta = (int)($_POST['idColecta'] ?? 0);

  if ($ids) {
    $in = implode(',', $ids);
    $where = "h.id IN ($in)";
  } elseif ($idColecta > 0) {
    $where = "h.idColecta = $idColecta AND h.Entregado = 0 AND h.Devuelto = 0";
  } else {
    return [];
  }

  $rows = [];
  $res = $mysqli->query(
    "SELECT h.id, h.CodigoSeguimiento, h.idClienteDestino, h.ClienteDestino,
            h.Recorrido, h.NumerodeOrden
       FROM TransClientes h
      WHERE $where AND h.Eliminado = 0"
  );
  while ($res && $r = $res->fetch_assoc()) $rows[] = $r;
  return $rows;
}

function _resolverBultoColecta(mysqli $mysqli, array $h, string $status, string $estadoTxt, int $estadoId, array $setTc, string $obsTxt): bool
{
  $fecha = date('Y-m-d');
  $hora  = date('H:i:s');
  $ts    = date('Y-m-d H:i:s');

  $cs     = $mysqli->real_escape_string($h['CodigoSeguimiento']);
  $idCli  = (int)$h['idClienteDestino'];
  $idTr   = (int)$h['id'];
  $dest   = $mysqli->real_escape_string($h['ClienteDestino'] ?? '');
  $recSeg = $mysqli->real_escape_string((string)($setTc['Recorrido'] ?? $h['Recorrido'] ?? ''));
  $nro    = (int)($h['NumerodeOrden'] ?? 0);
  $obsEsc = $mysqli->real_escape_string($obsTxt);
  $stEsc  = $mysqli->real_escape_string($status);
  $etEsc  = $mysqli->real_escape_string($estadoTxt);
  $entregado = (int)($setTc['Entregado'] ?? 0);
  $retirado  = (int)($setTc['Retirado'] ?? 1);
  $devuelto  = (int)($setTc['Devuelto'] ?? 0);

  $mysqli->query(
    "INSERT INTO Seguimiento
       (Fecha, Hora, Usuario, Sucursal, CodigoSeguimiento, Observaciones,
        Entregado, Estado, Destino, Avisado, idCliente, Retirado, Visitas,
        idTransClientes, TimeStamp, Recorrido, Devuelto, Webhook, state_id,
        NumerodeOrden, status, Eliminado, Estado_id)
     VALUES
       ('$fecha', '$hora', '" . $mysqli->real_escape_string($_SESSION['Usuario'] ?? 'oficina') . "',
        '" . $mysqli->real_escape_string($_SESSION['Sucursal'] ?? '') . "', '$cs', '$obsEsc',
        $entregado, '$etEsc', '$dest', 0, $idCli, $retirado, 0,
        $idTr, '$ts', '$recSeg', $devuelto, 0, $estadoId,
        '$nro', '$stEsc', 0, $estadoId)"
  );

  // TransClientes
  $sets = ["Estado = '$etEsc'", "Entregado = $entregado", "Retirado = $retirado", "Devuelto = $devuelto"];
  if (isset($setTc['Recorrido']))    $sets[] = "Recorrido = '" . $mysqli->real_escape_string((string)$setTc['Recorrido']) . "'";
  if (!empty($setTc['FechaEntrega'])) $sets[] = "FechaEntrega = '$fecha'";
  $mysqli->query("UPDATE TransClientes SET " . implode(', ', $sets) . " WHERE id = $idTr LIMIT 1");

  // Cerrar la parada
  $mysqli->query("UPDATE HojaDeRuta SET Estado = 'Cerrado' WHERE idTransClientes = $idTr AND Eliminado = 0 LIMIT 1");
  $mysqli->query("UPDATE Roadmap SET Estado = 'Cerrado' WHERE Seguimiento = '$cs' AND Eliminado = 0 LIMIT 1");

  return true;
}

if (isset($_POST['EntregarColectaEnDeposito']) || isset($_POST['MarcarNoRetirada']) || isset($_POST['DevolverColecta'])) {

  $bultos = _colectaBultosObjetivo($mysqli);
  if (!$bultos) {
    echo json_encode(['success' => 0, 'msg' => 'No se encontraron bultos (falta idColecta o ids[]).']);
    exit;
  }

  $usuario = $_SESSION['Usuario'] ?? 'oficina';
  $obsUser = trim((string)($_POST['obs'] ?? ''));

  if (isset($_POST['EntregarColectaEnDeposito'])) {
    $e = $mysqli->query("SELECT id, Estado FROM Estados WHERE Slug='delivered' LIMIT 1");
    $e = $e ? $e->fetch_assoc() : null;
    $status = 'delivered';
    $estadoTxt = $e['Estado'] ?? 'Entregado al Cliente';
    $estadoId  = (int)($e['id'] ?? 7);
    $setTc = ['Entregado' => 1, 'Retirado' => 1, 'Devuelto' => 0, 'FechaEntrega' => 1];
    $obsTxt = 'Entrega en deposito confirmada en oficina por ' . $usuario . ($obsUser !== '' ? ' - ' . $obsUser : '');
  } elseif (isset($_POST['MarcarNoRetirada'])) {
    $e = $mysqli->query("SELECT id, Estado FROM Estados WHERE Estado='No se Pudo Retirar' LIMIT 1");
    $e = $e ? $e->fetch_assoc() : null;
    $status = 'pickup_failed';
    $estadoTxt = $e['Estado'] ?? 'No se Pudo Retirar';
    $estadoId  = (int)($e['id'] ?? 4);
    $setTc = ['Entregado' => 0, 'Retirado' => 0, 'Devuelto' => 0, 'Recorrido' => '80'];
    $obsTxt = 'Marcado "no se pudo retirar" en oficina por ' . $usuario . ($obsUser !== '' ? ' - ' . $obsUser : '');
  } else { // DevolverColecta
    $e = $mysqli->query("SELECT id, Estado FROM Estados WHERE Slug='returned_to_origin' LIMIT 1");
    $e = $e ? $e->fetch_assoc() : null;
    $status = 'returned_to_origin';
    $estadoTxt = $e['Estado'] ?? 'Devuelto al Cliente';
    $estadoId  = (int)($e['id'] ?? 9);
    $setTc = ['Entregado' => 0, 'Retirado' => 1, 'Devuelto' => 1];
    $obsTxt = 'Devuelto al cliente (colecta) desde oficina por ' . $usuario . ($obsUser !== '' ? ' - ' . $obsUser : '');
  }

  $n = 0;
  foreach ($bultos as $h) {
    if (_resolverBultoColecta($mysqli, $h, $status, $estadoTxt, $estadoId, $setTc, $obsTxt)) $n++;
  }

  echo json_encode(['success' => 1, 'resueltos' => $n]);
  exit;
}

if (isset($_POST['MarcaRetirado'])) {

  // if (isset($_POST['Retirado'], $_POST['id_trans']) && !empty($_POST['Retirado']) && !empty($_POST['id_trans'])) {

  // Obtener los valores POST
  $retirado = $_POST['Retirado'];
  $id_trans = $_POST['id_trans'];

  // Consulta SQL con consulta preparada
  $sql = "UPDATE TransClientes SET Retirado=? WHERE id=? LIMIT 1";

  // Preparar la consulta
  $stmt = $mysqli->prepare($sql);

  // Enlazar los parámetros
  $stmt->bind_param("si", $retirado, $id_trans);

  // Ejecutar la consulta

  if ($stmt->execute()) {

    echo json_encode(array('success' => 1));
  } else {

    echo json_encode(array('success' => 0));
  }

  // Cerrar conexión
  $stmt->close();
  $mysqli->close();

  // }else{
  // echo json_encode(array('response'=>'error todos nulos'));
  // }
}

if (isset($_POST['BuscarDatosClienteDestino'])) {

  // LocalidadDestino se habia perdido en la migracion (ver ciudad_nc_view
  // en HojaDeRuta2.php/HojaDeRuta3.php) - sin este campo el modal de
  // "Modificar Direccion" no tiene de donde mostrar la Ciudad.
  $sql = "SELECT b.ActivarCoordenadas,a.DomicilioDestino,a.LocalidadDestino,a.ClienteDestino,a.idClienteDestino,a.CodigoSeguimiento,b.Latitud,b.Longitud,b.Observaciones
    FROM TransClientes a
    INNER JOIN Clientes b ON a.idClienteDestino=b.id WHERE a.id='$_POST[id]'";
  $Resultado = $mysqli->query($sql);
  $rows = array();
  while ($row = $Resultado->fetch_array(MYSQLI_ASSOC)) {
    $rows[] = $row;
  }
  echo json_encode(array('data' => $rows));
}

if (isset($_POST['ActualizarDireccion'])) {

  if ($_POST['modificar_lat_lon_manual'] == 1) {
    $latitud = $_POST['lat'];
    $longitud = $_POST['lon'];
    $switch = 1;
  } else {

    $datosmapa = geolocalizar($_POST['Direccion']);
    $latitud = $datosmapa[0];
    $longitud = $datosmapa[1];
    $switch = 0;
  }

  // Ciudad / CP / calle / barrio / número solo se pisan si vienen de la dirección elegida en Google:
  // vacíos = el operador no eligió un lugar (o Google no trae ese dato) y se deja lo que había
  // (tarea Caddy 88: se grababan vacíos o los del envío anterior).
  $setsDir = '';
  foreach (['Calle' => 'calle', 'Barrio' => 'barrio', 'Numero' => 'numero', 'Ciudad' => 'ciudad', 'CodigoPostal' => 'cp'] as $col => $campo) {
    $valor = trim((string) ($_POST[$campo] ?? ''));
    if ($valor !== '') $setsDir .= ",$col='" . $mysqli->real_escape_string($valor) . "'";
  }
  $sql = $mysqli->query("UPDATE `Clientes` SET Direccion='$_POST[Direccion]'$setsDir,
                      Latitud='$latitud',Longitud='$longitud',
                      Observaciones='$_POST[obs]',ActivarCoordenadas='$switch' WHERE id='$_POST[id]' LIMIT 1");

  $sql0 = $mysqli->query("UPDATE `TransClientes` SET DomicilioDestino='$_POST[Direccion]',Observaciones='$_POST[obs]' WHERE idClienteDestino='$_POST[id]' AND CodigoSeguimiento='$_POST[cs]' LIMIT 1");
  // La localidad del envío también: antes quedaba la vieja aunque el operador corrigiera la ciudad (tarea 43, UFCUONIMR).
  $ciudadNueva = trim((string) ($_POST['ciudad'] ?? ''));
  if ($ciudadNueva !== '') {
    $stLoc = $mysqli->prepare("UPDATE TransClientes SET LocalidadDestino = ? WHERE idClienteDestino = ? AND CodigoSeguimiento = ? LIMIT 1");
    $idCli = (string) $_POST['id'];
    $csLoc = (string) $_POST['cs'];
    $stLoc->bind_param('sss', $ciudadNueva, $idCli, $csLoc);
    $stLoc->execute();
  }

  $sql1 = $mysqli->query("UPDATE `HojaDeRuta` SET Localizacion='$_POST[Direccion]' WHERE Seguimiento='$_POST[cs]' AND idCliente='$_POST[id]' LIMIT 1");

  echo json_encode(array('success' => 1, 'lat' => $latitud, 'lon' => $longitud));
}


if (isset($_POST['BuscarDatos'])) {

  $sql = "SELECT id,idClienteOrigen,idClienteDestino,RazonSocial,ClienteDestino,Retirado,DomicilioOrigen,DomicilioDestino,
    CodigoSeguimiento,Entregado,CobrarEnvio,CobrarCaddy FROM TransClientes WHERE id='$_POST[id]'";
  $Resultado = $mysqli->query($sql);
  $row = $Resultado->fetch_array(MYSQLI_ASSOC);
  $CodigoSeguimiento = $row['CodigoSeguimiento'];
  $sqlhdr = "SELECT Estado FROM HojaDeRuta WHERE Seguimiento='$CodigoSeguimiento'";
  $Resultadohdr = $mysqli->query($sqlhdr);
  $rowhdr = $Resultadohdr->fetch_array(MYSQLI_ASSOC);

  $sqlseguimiento = "SELECT Estado FROM Seguimiento WHERE id=(SELECT MAX(id) FROM Seguimiento WHERE CodigoSeguimiento='$CodigoSeguimiento')";
  $Resultadoseguimiento = $mysqli->query($sqlseguimiento);
  $rowseguimiento = $Resultadoseguimiento->fetch_array(MYSQLI_ASSOC);


  if ($row['Retirado'] == 1) {
    $Domicilio = $row['DomicilioDestino'];
    $RazonSocial = $row['ClienteDestino'];
    $idCliente = $row['idClienteDestino'];
    $Servicio = 'Entrega';
  } else {
    $Domicilio = $row['DomicilioOrigen'];
    $RazonSocial = $row['RazonSocial'];
    $idCliente = $row['idClienteOrigen'];
    $Servicio = 'Retiro';
  }
  echo json_encode(array('EstadoSeguimiento' => $rowseguimiento['Estado'], 'CobrarCaddy' => $row['CobrarCaddy'], 'CobrarEnvio' => $row['CobrarEnvio'], 'Entregado' => $row['Entregado'], 'Retirado' => $row['Retirado'], 'EstadoHdr' => $rowhdr['Estado'], 'RazonSocial' => $RazonSocial, 'Domicilio' => $Domicilio, 'idCliente' => $idCliente, 'CodigoSeguimiento' => $CodigoSeguimiento, 'Servicio' => $Servicio));
}


// Orden de egreso de Wepoint para un envío del recorrido 80 (DEPOSITO), con su motivo
if (isset($_POST['WepointPedirEgresoEnvio'])) {
  header('Content-Type: application/json; charset=utf-8');
  require_once __DIR__ . '/wepoint_egresos.php';
  echo json_encode(wepoint_egreso_solicitar_envio($mysqli, (int)$_POST['id'], (string)$_POST['motivo'], (string)($_SESSION['Usuario'] ?? 'sistema')), JSON_UNESCAPED_UNICODE);
  exit;
}

if (isset($_POST['Pendientes'])) {

  if (isset($_POST['Recorrido'])) {
    $_SESSION['RecorridoMapa'] = $_POST['Recorrido'];
  }

  // Clientes.HorarioEntregaDesde se trae como fallback (aliasedo,
  // TransClientes.* ya trae su propia columna HorarioEntregaSolicitado) -
  // TransClientes.HorarioEntregaSolicitado solo se carga hoy desde el flujo
  // normal de Ventas.php; Colecta/Flex y las altas desde TiendaNube/Meli/
  // importacion masiva nunca lo completan aunque el cliente sí tenga la
  // preferencia cargada en su ficha. El icono de aviso en pendientes.js usa
  // el fallback para no perder esa preferencia en silencio.
  if (isset($_SESSION['Recorrido']) && $_SESSION['Recorrido'] == 'Todos') {

    // Antes esta rama no joineaba Clientes en absoluto - sin Latitud/
    // Longitud, el icono de direccion (pendientes.js) mostraba TODAS las
    // filas en rojo por "sin coordenadas" aunque estuvieran bien.
    $sql = "SELECT TransClientes.*,
                   Clientes.Latitud,
                   Clientes.Longitud,
                   Clientes.HorarioEntregaDesde AS HorarioEntregaSolicitadoCliente,
                   Clientes.HorarioEntregaHasta AS HorarioEntregaHastaCliente,
                   IF(TransClientes.Retirado=1, HojaDeRuta.Posicion, HojaDeRuta.Posicion_retiro) AS Posicion,
                   HojaDeRuta.Estado AS HdrEstado,
                   HojaDeRuta.Hora,
                   HojaDeRuta.Hora_retiro,
                   " . SQL_COLECTA_SIN_ESCANEAR . " AS ColectaSinEscanear
            FROM TransClientes
            INNER JOIN HojaDeRuta ON TransClientes.id=HojaDeRuta.idTransClientes
            INNER JOIN Clientes ON Clientes.id=TransClientes.idClienteDestino
            WHERE Entregado=0
              AND TransClientes.Eliminado=0
              AND TransClientes.Haber=0
              AND TransClientes.CodigoSeguimiento<>''
              AND TransClientes.Devuelto=0";
  } else {

    // En una sesion nueva (recien se abrio la pantalla, todavia no se eligio
    // ningun recorrido con veo()) $_SESSION['Recorrido'] no existe - antes
    // esto tiraba un warning al leerlo directo, mezclado con el JSON de la
    // tabla de pendientes que se auto-inicializa al cargar la pagina.
    $recorrido = $mysqli->real_escape_string($_SESSION['Recorrido'] ?? '');
    $sql = "SELECT Clientes.Latitud,
                   Clientes.Longitud,
                   Clientes.HorarioEntregaDesde AS HorarioEntregaSolicitadoCliente,
                   Clientes.HorarioEntregaHasta AS HorarioEntregaHastaCliente,
                   TransClientes.*,
                   HojaDeRuta.Posicion,
                   HojaDeRuta.Posicion_retiro,
                   HojaDeRuta.Estado AS HdrEstado,
                   HojaDeRuta.Hora,
                   HojaDeRuta.Hora_retiro,
                   " . SQL_COLECTA_SIN_ESCANEAR . " AS ColectaSinEscanear
            FROM TransClientes
            INNER JOIN HojaDeRuta ON TransClientes.id=HojaDeRuta.idTransClientes
            INNER JOIN Clientes ON Clientes.id=TransClientes.idClienteDestino
            WHERE TransClientes.Entregado=0
              AND TransClientes.Eliminado=0
              AND TransClientes.Haber=0
              AND TransClientes.CodigoSeguimiento<>''
              AND TransClientes.Devuelto=0
              AND TransClientes.Recorrido='$recorrido'
            ORDER BY IF(TransClientes.Retirado=1, HojaDeRuta.Posicion, HojaDeRuta.Posicion_retiro) ASC";
  }

  $Resultado = $mysqli->query($sql);
  if (!$Resultado) {
    die("Error en la consulta: " . $mysqli->error);
  }

  $rows = array();
  $lat = array();

  while ($row = $Resultado->fetch_array(MYSQLI_ASSOC)) {

    if ($row['Retirado'] == 1) {
      $sqllat = "SELECT Latitud, Longitud FROM Clientes WHERE id='" . $row['idClienteDestino'] . "'";
    } else {
      $sqllat = "SELECT Latitud, Longitud FROM Clientes WHERE id='" . $row['idClienteOrigen'] . "'";
    }

    $Reslat = $mysqli->query($sqllat);
    if (!$Reslat) {
      die("Error en la consulta: " . $mysqli->error);
    }

    $latlong = $Reslat->fetch_array(MYSQLI_ASSOC);
    $lat[] = $latlong;
    $rows[] = $row;
  }

  // Lo de Wepoint de cada servicio: en el depósito, en un egreso, cambio pedido/rechazado
  require_once __DIR__ . '/wepoint_egresos.php';
  $wepoint = wepoint_info_envios($mysqli, array_column($rows, 'id'));
  foreach ($rows as &$r) {
    $r['Wepoint'] = $wepoint[(int)$r['id']] ?? null;
  }
  unset($r);

  echo json_encode(array('data' => $rows, 'lat' => $lat));
}


if (isset($_POST['Actualiza'])) {

  $Entregado = $_POST['entregado'];
  $Observaciones = 'Carga Manual: ' . $_POST['Observaciones'];
  if ($_POST['Fecha'] == '') {
    $Fecha = date("Y-m-d");
  } else {
    $Fecha = date("Y-m-d", strtotime($_POST['Fecha']));
  }
  if ($_POST['Hora'] == '') {
    $Hora = date("H:i");
  } else {
    $Hora = date('H:i', strtotime($_POST['Hora']));
  }

  $sql = $mysqli->query("SELECT CodigoSeguimiento,id,idClienteDestino,ClienteDestino FROM TransClientes WHERE id='$_POST[id]'");
  $sqldato = $sql->fetch_array(MYSQLI_ASSOC);
  $sql = $mysqli->query("UPDATE `TransClientes` SET Retirado='1',Entregado='$Entregado' WHERE id='$_POST[id]'");

  $sqlseguimiento = $mysqli->query("INSERT INTO `Seguimiento`(`Fecha`, `Hora`, `Usuario`, `Sucursal`, `CodigoSeguimiento`, `Observaciones`, `Entregado`, `Estado`,
                              `idCliente`, `Retirado`,`idTransClientes`,`Destino`)VALUES('{$Fecha}','{$Hora}','{$_SESSION['Usuario']}',
                              '{$_SESSION['Sucursal']}','{$sqldato['CodigoSeguimiento']}','{$Observaciones}','{$Entregado}','Entregado al Cliente',
                              '{$sqldato['idClienteDestino']}','1','{$sqldato['id']}','{$sqldato['ClienteDestino']}')");

  $sql = $mysqli->query("UPDATE `HojaDeRuta` SET Estado='Cerrado' WHERE Seguimiento='$sqldato[CodigoSeguimiento]'");

  echo json_encode(array('success' => 1));
}

if (isset($_POST['EliminarRegistro'])) {
  // ver Funciones/php/eliminar_envio.php
  $r = eliminarEnvio($mysqli, $_POST['id'] ?? 0, $_SESSION['Usuario'], 'Logistica/Proceso/php/pendientes.php');
  bloquearSiFacturado(!empty($r['error']), ['hojaderuta' => 0, 'transclientes' => 0]);
  echo json_encode(array('success' => 1, 'hojaderuta' => $r['hojaderuta'], 'transclientes' => $r['transclientes']));
}

//SELECT RECORRIDOS
if (isset($_POST['BuscarRecorridos'])) {

  $BuscarVenta = $mysqli->query("SELECT Numero,Nombre FROM Recorridos WHERE Activo=1");

  // ✅ evita Undefined array key
  $cs = $_POST['cs'] ?? '';

  // defaults
  $Rec = '';
  $Rec_label = "Seleccionar Recorrido";

  if ($cs !== '') {

    // ✅ ojo: tu query original tenía riesgo de SQL injection por "cs"
    $stmt = $mysqli->prepare("SELECT Recorrido FROM TransClientes WHERE CodigoSeguimiento = ? LIMIT 1");
    $stmt->bind_param("s", $cs);
    $stmt->execute();
    $res = $stmt->get_result();
    $RecorridoRow = $res->fetch_assoc();

    if ($RecorridoRow && isset($RecorridoRow['Recorrido'])) {
      $Rec = $RecorridoRow['Recorrido'];
      $Rec_label = 'Recorrido ' . $Rec;
    } else {
      // si no existe el seguimiento, no rompemos
      $Rec = '';
      $Rec_label = "Seleccionar Recorrido";
    }

    $stmt->close();
  }

  // primer option
  echo '<option value="' . htmlspecialchars((string)$Rec) . '">' . htmlspecialchars($Rec_label) . '</option>';

  while (($fila = $BuscarVenta->fetch_array(MYSQLI_ASSOC)) != NULL) {

    $stmt2 = $mysqli->prepare("SELECT Estado,NombreChofer FROM Logistica WHERE Recorrido=? AND Estado='Cargada' AND Eliminado='0' LIMIT 1");
    $stmt2->bind_param("s", $fila['Numero']);
    $stmt2->execute();
    $ActivosRes = $stmt2->get_result();
    $Row_Activo = $ActivosRes->fetch_assoc();

    if ($Row_Activo) {
      $Activo = '-> En Ruta ' . $Row_Activo['NombreChofer'];
    } else {
      $Activo = "";
    }

    $stmt2->close();

    echo '<option value="' . htmlspecialchars((string)$fila["Numero"]) . '">'
      . htmlspecialchars($fila["Numero"] . ' | ' . $fila["Nombre"] . ' ' . $Activo)
      . '</option>';
  }

  // ✅ mysqli: liberar bien
  if ($BuscarVenta instanceof mysqli_result) {
    $BuscarVenta->free();
  }
}
//HASTA ACA SELET RECORRIDOS
//SELECT RECORRIDOS
// if(isset($_POST['ActualizaRecorrido'])){

//   if($_POST['cs']<>''){
//     $sql=$mysqli->query("SELECT NumerodeOrden,NombreChofer FROM `Logistica` WHERE Recorrido='$_POST[r]' AND Eliminado=0 AND Estado IN('Alta','Cargada')");
//     $NOrden=$sql->fetch_array(MYSQLI_ASSOC);

//     if(($sql->num_rows) == 0) {
//     $NO=0;
//     $Transportista='';  
//     }else{
//     $NO=$NOrden['NumerodeOrden'];    
//     $Transportista=$NOrden['NombreChofer'];
//     }

//     $ActualizarTransClientes=$mysqli->query("UPDATE TransClientes SET Recorrido='$_POST[r]',NumerodeOrden='$NO',Transportista='$Transportista' WHERE CodigoSeguimiento='$_POST[cs]' LIMIT 1");
//     $ActualizarHojaDeRuta=$mysqli->query("UPDATE HojaDeRuta SET Recorrido='$_POST[r]',NumerodeOrden='$NO' WHERE Seguimiento='$_POST[cs]' LIMIT 1");

//   echo json_encode(array('success'=>1,'Recorrido'=>$_POST['r'],'CodigoSeguimiento'=>$_POST['cs']));  
//   }else{
//   echo json_encode(array('success'=>0));
//   }

// }
//HASTA ACA SELET RECORRIDOS
