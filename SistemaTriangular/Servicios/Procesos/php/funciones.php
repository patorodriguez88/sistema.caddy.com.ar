<?php
include_once "../../../Conexion/Conexioni.php";
require_once __DIR__ . '/../../../Funciones/php/eliminar_envio.php';
require_once __DIR__ . '/../../../Funciones/php/bultos.php';
require_once('../../../Google/geolocalizar.php');
date_default_timezone_set('America/Argentina/Buenos_Aires');

// Lista de servicios del modal de ventas (Funciones/js/ventas_curva.js). En Pendientes estaba vacía: el
// SELECT que la llenaba quedó comentado en Pendientes.php.
if (isset($_POST['ListarServicios'])) {
  $res = $mysqli->query("SELECT id,Titulo,PrecioVenta FROM Productos ORDER BY Titulo");
  echo json_encode(array('success' => 1, 'data' => $res ? $res->fetch_all(MYSQLI_ASSOC) : array()));
  exit;
}


// Corregir los bultos del envío desde la ficha de seguimiento (Funciones/php/bultos.php).
if (isset($_POST['BultosPrevisualizar']) || isset($_POST['ModificarBultos']) || isset($_POST['BultosUltimoCambio'])) {
  require_once __DIR__ . '/../../../Funciones/php/bultos.php';
  header('Content-Type: application/json; charset=utf-8');
  $idTransBultos = (int) ($_POST['id_transclientes'] ?? 0);

  if (isset($_POST['BultosUltimoCambio'])) {
    $hayTabla = $mysqli->query("SHOW TABLES LIKE 'BultosCambios'")->num_rows > 0;
    $ultimo = $hayTabla ? $mysqli->query("SELECT Antes, Despues, Usuario, Fecha FROM BultosCambios WHERE idTransClientes = {$idTransBultos} ORDER BY id DESC LIMIT 1")->fetch_assoc() : null;
    echo json_encode(['success' => 1, 'ultimo' => $ultimo]);
    exit;
  }

  $nuevoBultos = (int) ($_POST['bultos'] ?? 0);
  $r = isset($_POST['ModificarBultos'])
    ? bultosAplicar($mysqli, $idTransBultos, $nuevoBultos, (string) ($_POST['solo_bultos'] ?? '0') !== '1', (string) ($_SESSION['Usuario'] ?? ''))
    : bultosCalcular($mysqli, $idTransBultos, $nuevoBultos);
  if (!empty($r['error'])) {
    echo json_encode(['success' => 0, 'error' => $r['error']]);
    exit;
  }
  echo json_encode(['success' => 1, 'antes' => $r['antes'], 'nuevo' => $r['nuevo'], 'recalcula' => !empty($r['renglon']), 'importeAntes' => $r['importeAntes'], 'importeNuevo' => $r['importeNuevo']]);
  exit;
}

if (isset($_POST['usuarios_registration'])) {
  $query = "SELECT Usuario,NombreCompleto FROM Empleados where Inactivo=0 ORDER BY Usuario ASC";
  $result = $mysqli->query($query);

  // Construir el array de opciones para el select
  $options = array();
  while ($row = $result->fetch_assoc()) {
    $options[] = array('id' => $row['Usuario'], 'text' => $row['NombreCompleto']);
  }

  // Devolver las opciones como JSON
  header('Content-Type: application/json');
  echo json_encode($options);

  // Cerrar la conexión a la base de datos
  $mysqli->close();
}


//VIENE DESDE GUIAS.JS
if (isset($_POST['ChangeFlex'])) {

  $id = $_POST['id_transclientes'];
  bloquearSiFacturado(servicioFacturadoId($mysqli, $id));

  $mysqli->query("UPDATE TransClientes SET Flex = 
CASE
    WHEN Flex = 0 THEN 1
    WHEN Flex = 1 THEN 0
ELSE Flex END WHERE id='$id' LIMIT 1");

  $sql = $mysqli->query("SELECT Flex FROM TransClientes WHERE id='$id'");
  $dato = $sql->fetch_array(MYSQLI_ASSOC);

  echo json_encode(array('success' => 1, 'value' => $dato['Flex']));
}

if (isset($_POST['ControlPass'])) {

  // FIX (a pedido, Asana): antes esto exigía NIVEL=1 (Administrador) a
  // fuego, sin importar qué contraseña se escribiera - un operador nunca
  // podía modificar la fecha de un servicio, siempre "Usuario sin
  // Permisos". Ahora se puede habilitar por rol (permiso puntual
  // "Modificar Fecha de Envío" en Asignación de Roles y Permisos), sin
  // tener que hacer administrador a nadie. Nivel=1 puede siempre, para no
  // bloquear a un SuperAdmin por no tener el tilde puesto.
  require_once __DIR__ . '/../../../Menu/php/permisos_menu.php';

  $idUsuario = intval($_SESSION['idusuario'] ?? 0);
  $nivel = intval($_SESSION['Nivel'] ?? 0);
  $permisos = obtenerPermisosDelUsuario();
  $tienePermiso = $nivel === 1
    || in_array('accion_modificar_fecha_envio', $permisos, true);

  if (!$tienePermiso) {
    echo json_encode(array('Result' => 0));
    exit;
  }

  // Confirma identidad con la contraseña propia del usuario logueado
  // (misma columna Password en texto plano que ya usa CambiarPasswordObligatorio.php).
  $sql = "SELECT Password FROM usuarios WHERE Activo=1 AND id='" . $idUsuario . "'";
  $Resultado = $mysqli->query($sql);
  $row = $Resultado->fetch_array(MYSQLI_ASSOC);

  if ($row && !empty($row['Password']) && hash_equals((string)$row['Password'], (string)$_POST['pass'])) {

    echo json_encode(array('Result' => 1));
  } else {

    echo json_encode(array('Result' => 0));
  }
}

//VIENE DE GUIAS.JS

if (isset($_POST['ActualizarFechaServicio'])) {

  $Fecha = $_POST['Fecha_new'];
  $Cs = $_POST['Cs'];
  bloquearSiFacturado(servicioFacturadoCs($mysqli, $Cs), ['Result_Fechas' => 0]);

  //TRANS CLIENTES
  if ($sql = $mysqli->query("UPDATE TransClientes SET Fecha='$Fecha' WHERE Eliminado=0 AND CodigoSeguimiento='$Cs' LIMIT 1")) {

    //BUSCO ID TRANSCLIENTES
    $sql = "SELECT id FROM TransClientes WHERE CodigoSeguimiento='$Cs' AND Eliminado='0'";
    $Resultado = $mysqli->query($sql);
    $row = $Resultado->fetch_array(MYSQLI_ASSOC);

    //ACTUALIZO CTAS CTES
    $mysqli->query("UPDATE Ctasctes SET Fecha='$Fecha' WHERE idTransClientes='$row[id]' AND Eliminado='0' LIMIT 1");

    echo json_encode(array('Result_Fechas' => 1));
  } else {

    echo json_encode(array('Result_Fechas' => 0));
  }
}


if (isset($_POST['BuscarSeguimiento'])) {
  $sql = "SELECT Estado FROM Seguimiento WHERE id=(SELECT MAX(id) FROM Seguimiento WHERE CodigoSeguimiento='$_POST[CodigoSeguimiento]')";
  $Resultado = $mysqli->query($sql);
  $row = $Resultado->fetch_array(MYSQLI_ASSOC);
  echo json_encode(array('Estado' => $row['Estado']));
}

if ($_POST['id_servicio'] <> '') {
  $id = $_POST['id_servicio'];
  // Codigo = Productos.Codigo, el que se guarda en Ventas (antes devolvía el id y "Agregar venta" grababa
  // el id con espacios, ej. "       221"). ConCurva: el modal aplica la bonificación por cantidad.
  $id = (int) $id;
  $sqlservicios = $mysqli->query("SELECT id,PrecioVenta,Titulo,Codigo FROM Productos WHERE id='$id'");
  $datoservicios = $sqlservicios ? $sqlservicios->fetch_array(MYSQLI_ASSOC) : null;
  if (!$datoservicios) {
    echo json_encode(array('success' => 0));
  } else {
    echo json_encode(array('success' => 1, 'PrecioVenta' => $datoservicios['PrecioVenta'], 'Codigo' => $datoservicios['Codigo'],
      'Titulo' => $datoservicios['Titulo'],
      'ConCurva' => ventaSimpleConCurva($mysqli, (string) $datoservicios['Codigo'], (string) $datoservicios['Titulo']) ? 1 : 0));
  }
}


if (isset($_POST['TotalEnvios'])) {
  $sql = "SELECT COUNT(HojaDeRuta.id)as id,Logistica.NombreChofer,Logistica.Patente FROM HojaDeRuta 
  INNER JOIN Logistica ON HojaDeRuta.Recorrido=Logistica.Recorrido 
  WHERE HojaDeRuta.Recorrido='$_POST[Recorrido]' AND Logistica.Eliminado=0 AND 
  HojaDeRuta.NumerodeOrden=Logistica.NumerodeOrden 
  AND HojaDeRuta.Eliminado=0 AND Logistica.Estado<>'Cerrada'";
  $Resultado = $mysqli->query($sql);
  $row = $Resultado->fetch_array(MYSQLI_ASSOC);
  //VEHICULO
  $sqlvehiculo = "SELECT * FROM Vehiculos WHERE Dominio='$row[Patente]'";
  $Resultadovehiculo = $mysqli->query($sqlvehiculo);
  $rowvehiculo = $Resultadovehiculo->fetch_array(MYSQLI_ASSOC);
  $vehiculo = $rowvehiculo['Marca'] . ' ' . $rowvehiculo['Modelo'] . ' ' . $rowvehiculo['Color'] . ' (' . $rowvehiculo['Dominio'] . ')';
  echo json_encode(array('totalservicios' => $row['id'], 'chofer' => $row['NombreChofer'], 'vehiculo' => $vehiculo));
}

if (isset($_POST['BuscarDatos'])) {
  $sql = "SELECT id,idClienteOrigen,idClienteDestino,RazonSocial,ClienteDestino,Retirado,DomicilioOrigen,DomicilioDestino,
    CodigoSeguimiento,Entregado,CobrarEnvio,CobrarCaddy FROM TransClientes WHERE id='$_POST[id]' AND Eliminado='0'";
  $Resultado = $mysqli->query($sql);
  $row = $Resultado->fetch_array(MYSQLI_ASSOC);
  $CodigoSeguimiento = $row['CodigoSeguimiento'];
  $sqlhdr = "SELECT Estado FROM HojaDeRuta WHERE Seguimiento='$CodigoSeguimiento'";
  $Resultadohdr = $mysqli->query($sqlhdr);
  $rowhdr = $Resultadohdr->fetch_array(MYSQLI_ASSOC);

  $sqlseguimiento = "SELECT Estado FROM Seguimiento WHERE id=(SELECT MAX(id) FROM Seguimiento WHERE CodigoSeguimiento='$CodigoSeguimiento')";
  $Resultadoseguimiento = $mysqli->query($sqlseguimiento);
  $rowseguimiento = $Resultadoseguimiento->fetch_array(MYSQLI_ASSOC);


  if (isset($row['Retirado'])) {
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

if (isset($_POST['BuscarDatosVentas'])) {

  // FIX (reportado, 2026-09-17: "en el sistema anterior lo que estaba
  // not_invoice me lo pintaba de rojo en el formulario"): faltaba
  // not_invoice en el SELECT, así que la fila de Cobranza Integrada nunca
  // se pintaba de rojo acá (Clientes/Procesos/php/abmventas.php sí lo
  // tenía - mismo criterio, se agrega acá también).
  if ($_POST['idPedido'] <> '') {
    $id = $_POST['idPedido'];
    $sql = "SELECT idPedido,FechaPedido,Codigo,Titulo,Total,NumPedido,Precio,Cantidad,not_invoice FROM Ventas WHERE idPedido='$id' AND Eliminado='0'";
  } else {
    $sql = "SELECT CodigoSeguimiento FROM TransClientes WHERE id='$_POST[id]'";
    $Resultado = $mysqli->query($sql);
    $row = $Resultado->fetch_array(MYSQLI_ASSOC);
    $sql = "SELECT idPedido,FechaPedido,Codigo,Titulo,Total,NumPedido,Precio,Cantidad,not_invoice FROM Ventas WHERE NumPedido='$row[CodigoSeguimiento]' AND Eliminado='0'";
  }

  $Resultado = $mysqli->query($sql);
  $rows = array();
  while ($row = $Resultado->fetch_array(MYSQLI_ASSOC)) {
    $rows[] = ventaParaModal($mysqli, $row); // ConCurva + precio unitario (Funciones/php/bultos.php)
  }
  echo json_encode(array('data' => $rows));
}
//MODIFICAR VENTAS
if (isset($_POST['ModificarDatosVentas'])) {
  bloquearSiFacturado(servicioFacturadoId($mysqli, $_POST['idTrans'] ?? 0) || servicioFacturadoPedido($mysqli, $_POST['idPedido'] ?? 0), ['successventas' => 0, 'successtrans' => 0]);
  $info = "M: " . $_SESSION['Usuario'] . ' | ' . date('Y-m-d (h:m:s)');
  $sql = "SELECT Fecha,IF(FormaDePago='Origen',RazonSocial,ClienteDestino)as RazonSocial,
                       IF(FormaDePago='Origen',Cuit,idClienteDestino)as Cuit,TipoDeComprobante,NumeroComprobante,Debe,
                       IF(FormaDePago='Origen',idClienteOrigen,idClienteDestino)as idCliente,
                       Observaciones,id,CodigoSeguimiento FROM TransClientes WHERE id='$_POST[idTrans]'";
  $Resultado = $mysqli->query($sql);
  $row = $Resultado->fetch_array(MYSQLI_ASSOC);

  // Cantidad de este renglón antes del cambio y bultos del envío (ver abajo).
  $stCant = $mysqli->prepare("SELECT v.Cantidad AS CantVenta, t.Cantidad AS Bultos
                                FROM Ventas v JOIN TransClientes t ON t.id = ?
                               WHERE v.idPedido = ? LIMIT 1");
  $idTransCant = (int) $_POST['idTrans'];
  $idPedidoCant = (int) $_POST['idPedido'];
  $stCant->bind_param('ii', $idTransCant, $idPedidoCant);
  $stCant->execute();
  $cantAntes = $stCant->get_result()->fetch_assoc();
  $stCant->close();

  // Bonificación por cantidad (18/11): con curva el total se calcula acá, no se toma el del formulario.
  // Sin curva queda el del formulario (la colecta lleva la cantidad de paquetes con un solo cargo).
  $precioMod = (float) str_replace(',', '.', (string) ($_POST['precio'] ?? ''));
  if ($precioMod > 0 && ventaLlevaCurva($mysqli, (string) ($_POST['codigo'] ?? ''), (string) ($_POST['titulo'] ?? ''), (float) ($_POST['cantidad'] ?? 0))) {
    $_POST['total'] = (string) ventaTotalCalculado($mysqli, (string) $_POST['codigo'], (string) ($_POST['titulo'] ?? ''), $precioMod, (float) $_POST['cantidad']);
  }

  if ($mysqli->query("UPDATE Ventas SET Codigo='$_POST[codigo]',Titulo='$_POST[titulo]',Precio='$_POST[precio]',Cantidad='$_POST[cantidad]',Total='$_POST[total]',infoABM='$info',comentario='$_POST[observaciones]' WHERE idPedido='$_POST[idPedido]'")) {
    $successventas = 1;

    // FIX (4/11/2026, XBNWNT8V5): cambiar la cantidad acá solo tocaba la venta y el envío seguía
    // con los bultos viejos (etiqueta, colecta, app de reparto decían 2 y la venta 4). Si este
    // renglón era el que copiaba los bultos (misma cantidad que TransClientes.Cantidad), los bultos
    // pasan a la cantidad nueva, igual que "Modificar cantidad" de Etiquetas
    // (Logistica/Proceso/php/etiquetas_recorrido.php). Los renglones con otra cantidad (cobranza,
    // seguro, etc.) no tocan los bultos, ni los de servicios que se cobran por pallet / viaje: ahí la
    // cantidad es lo que se cobra y los bultos van aparte (Funciones/php/bultos.php).
    require_once __DIR__ . '/../../../Funciones/php/bultos.php';
    $cantNueva = (int) $_POST['cantidad'];
    if ($cantAntes && $cantNueva > 0 && renglonEsDeBultos($mysqli, (string) ($_POST['codigo'] ?? ''), (string) ($_POST['titulo'] ?? ''))
        && (int) $cantAntes['CantVenta'] === (int) $cantAntes['Bultos']
        && $cantNueva !== (int) $cantAntes['Bultos']) {
      $stBultos = $mysqli->prepare("UPDATE TransClientes SET Cantidad = ? WHERE id = ? AND Eliminado = 0 LIMIT 1");
      $stBultos->bind_param('ii', $cantNueva, $idTransCant);
      $stBultos->execute();
      $stBultos->close();
    }
    // FIX (reportado vía Asana, 2026-09-17): a los clientes con
    // Clientes.CobranzaIntegradaNoFactura=1 (ej. IGALFER) la línea de fee
    // (COBRANZA INTEGRADA X% / COBRO A CUENTA) se les carga con
    // Ventas.not_invoice=1 (ver Ventas/AgregarRepoVentaWeb.php) para que
    // NO se sume al importe a facturar - queda registrada, se liquida
    // aparte. Acá faltaba respetar ese flag (abmventas.php sí lo tenía).
    // Para el resto de los clientes not_invoice=0 y la CI se sigue
    // facturando normal, sin cambios.
    $sqlV = "SELECT SUM(Total)as Total FROM Ventas WHERE NumPedido='$row[CodigoSeguimiento]' AND Eliminado='0' AND not_invoice=0";
    $ResultadoV = $mysqli->query($sqlV);
    $rowV = $ResultadoV->fetch_array(MYSQLI_ASSOC);

    if ($mysqli->query("UPDATE TransClientes SET Debe='{$rowV['Total']}' WHERE id='{$_POST['idTrans']}' AND Eliminado='0' AND TipoDeComprobante='Remito' LIMIT 1")) {
      $successtrans = 1;

      // FIX (4/11/2026): antes se decidía con affected_rows, que da 0 también cuando el importe no
      // cambió: guardar dos veces el mismo importe insertaba otro cargo en la cuenta corriente
      // (XBNWNT8V5 quedó con 4 movimientos). Se mira si el cargo existe.
      $idTransCta = (int) $_POST['idTrans'];
      $ctaExistente = $mysqli->query("SELECT id FROM Ctasctes WHERE idTransClientes = {$idTransCta} AND Eliminado = '0' ORDER BY id LIMIT 1")->fetch_assoc();

      if ($ctaExistente) {
        $mysqli->query("UPDATE Ctasctes SET Debe='$rowV[Total]' WHERE id = " . (int) $ctaExistente['id'] . " LIMIT 1");
        $successctasctes = 1;
      } else {
        $successctasctes = 0;
        if ($rowV['Total'] > 0) {
          //SI NO EXISTE EN CTAS CTES Y EL TOTAL ES MAYOR A CERO LO INSERTO EN CTASCTES  
          if ($mysqli->query("INSERT INTO `Ctasctes`(`Fecha`, `RazonSocial`, `Cuit`, `TipoDeComprobante`, `NumeroVenta`, `Debe`,`Usuario`,`Observaciones`, `idCliente`,`idTransClientes`) VALUES ('{$row['Fecha']}','{$row['RazonSocial']}','{$row['Cuit']}','{$row['TipoDeComprobante']}',
        '{$row['NumeroComprobante']}','{$rowV['Total']}','{$_SESSION['Usuario']}','{$row['Observaciones']}','{$row['idCliente']}','{$row['id']}')")) {
            $successctasctesinsert = 1;
          } else {
            $successctasctesinsert = 0;
          }
        }
      }
    } else {
      $successtrans = 0;
    }
  } else {
    $successventas = 0;
  }
  echo json_encode(array('successventas' => $successventas, 'successtrans' => $successtrans, 'successctasctes' => $successctasctes, 'successctasctesinsert' => $successctasctesinsert));
}
//ELIMINAR DATOS VENTAS
if (($_POST['EliminarDatosVentas'] ?? '') == 1) {
  bloquearSiFacturado(servicioFacturadoPedido($mysqli, $_POST['idPedido'] ?? 0));
  $info = "B: " . $_SESSION['Usuario'] . ' | ' . date('Y-m-d (h:m:s)') . ' servicios.procesos.php.funciones';

  //PRIMERO OBTENGO EL NUMPEDIDO(CODIGO SEGUIMIENTO)
  $sql = "SELECT NumPedido FROM Ventas WHERE idPedido='$_POST[idPedido]' AND Eliminado='0'";
  $Resultado = $mysqli->query($sql);
  $rowventas = $Resultado->fetch_array(MYSQLI_ASSOC);

  if ($mysqli->query("UPDATE Ventas SET Eliminado=1,infoABM='$info' WHERE idPedido='$_POST[idPedido]' LIMIT 1")) {

    // FIX (ver comentario más arriba, mismo motivo): respetar not_invoice.
    $sqlV = "SELECT SUM(Total)as Total,NumPedido FROM Ventas WHERE NumPedido='$rowventas[NumPedido]' AND Eliminado='0' AND not_invoice=0";
    $ResultadoV = $mysqli->query($sqlV);
    $rowV = $ResultadoV->fetch_array(MYSQLI_ASSOC);

    if ($rowV['NumPedido'] <> '') {
      $mysqli->query("UPDATE TransClientes SET Debe='$rowV[Total]' WHERE CodigoSeguimiento='$rowV[NumPedido]' AND TipoDeComprobante='Remito' LIMIT 1");
    }
    //BUSCO ID TRANSCLIENTES
    $sql = "SELECT id FROM TransClientes WHERE CodigoSeguimiento='$rowV[NumPedido]' AND Eliminado='0'";
    $Resultado = $mysqli->query($sql);
    $row = $Resultado->fetch_array(MYSQLI_ASSOC);
    //ACTUALIZO CTAS CTES
    $mysqli->query("UPDATE Ctasctes SET Debe='$rowV[Total]' WHERE idTransClientes='$row[id]' AND Eliminado='0' LIMIT 1");

    echo json_encode(array('success' => 1));
  } else {

    echo json_encode(array('success' => 0));
  }
}

//AGREGAR DATOS VENTAS
if (isset($_POST['AgregarDatosVentas'])) {
  // Reescrito 18/11/2026, igual que Clientes (Clientes/Procesos/php/abmventas.php, 29/9): el producto se
  // busca por su Codigo real (antes llegaba el id, no lo encontraba, y el Codigo quedaba "       221" con
  // neto e IVA en 0); neto e IVA según la alícuota del producto y sobre el total; el total con la
  // bonificación por cantidad si la lleva; consultas preparadas.
  $cs = trim((string) ($_POST['codigoseguimiento'] ?? ''));
  bloquearSiFacturado(servicioFacturadoCs($mysqli, $cs));
  $codigoVenta = trim((string) ($_POST['codigoventa'] ?? ''));
  $cantidad = (float) ($_POST['cantidadventa'] ?? 1);
  if ($cantidad <= 0) $cantidad = 1;
  $precio = (float) str_replace(',', '.', (string) ($_POST['precioventa'] ?? 0));
  $Fecha = (isset($_POST['Fecha']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['Fecha']) && $_POST['Fecha'] !== '0000-00-00') ? $_POST['Fecha'] : date('Y-m-d');

  $st = $mysqli->prepare("SELECT Codigo, Titulo, Iva FROM Productos WHERE Codigo = ? LIMIT 1");
  $st->bind_param('s', $codigoVenta);
  $st->execute();
  $prod = $st->get_result()->fetch_assoc();
  $st->close();
  if ($cs === '' || !$prod || $precio <= 0) {
    echo json_encode(array('success' => 0, 'error' => !$prod ? 'Elegí un servicio.' : ($precio <= 0 ? 'Ingresá un precio mayor a 0.' : 'Falta el código de seguimiento.')));
    exit;
  }
  $titulo = trim((string) ($_POST['tituloventa'] ?? '')) !== '' ? (string) $_POST['tituloventa'] : (string) $prod['Titulo'];
  // Precio x curva si la lleva, si no precio x cantidad (lo mismo que mostraba el modal)
  $Total = ventaTotalCalculado($mysqli, (string) $prod['Codigo'], $titulo, $precio, $cantidad);
  [$Neto, $iva1, $iva2, $iva3] = ventaNetoIva($Total, $prod['Iva']);

  $st = $mysqli->prepare("SELECT if(FormaDePago='Origen',RazonSocial,ClienteDestino)as Cliente,
               if(FechaEntrega='0000-00-00',Fecha,FechaEntrega) as Fecha,
               if(FormaDePago='Origen',LocalidadOrigen,LocalidadDestino)as Localidad,NumeroComprobante,
               if(FormaDePago='Origen',idClienteOrigen,idClienteDestino)as idCliente, id
               FROM TransClientes WHERE CodigoSeguimiento = ? AND Eliminado='0' LIMIT 1");
  $st->bind_param('s', $cs);
  $st->execute();
  $row = $st->get_result()->fetch_assoc();
  $st->close();
  if (!$row) {
    echo json_encode(array('success' => 0, 'error' => 'No se encontró el envío ' . $cs));
    exit;
  }

  $st = $mysqli->prepare("INSERT INTO `Ventas`(`FechaPedido`, `Codigo`, `Titulo`, `Precio`, `Cantidad`, `Comentario`,
    `terminado`, `NumPedido`, `Total`, `Cliente`, `FechaEntrega`, `Localidad`, `NumeroRepo`, `ImporteNeto`, `Exento`, `Iva1`, `Iva2`, `Iva3`, `Usuario`,`idCliente`)
    VALUES (?,?,?,?,?,?,'1',?,?,?,?,?,?,?,'0',?,?,?,?,?)");
  $vals = array($Fecha, (string) $prod['Codigo'], $titulo, (string) $precio, (string) $cantidad, (string) ($_POST['observacionesventa'] ?? ''),
    $cs, (string) $Total, (string) $row['Cliente'], (string) $row['Fecha'], (string) $row['Localidad'], (string) $row['NumeroComprobante'],
    (string) $Neto, (string) $iva1, (string) $iva2, (string) $iva3, (string) ($_SESSION['Usuario'] ?? ''), (string) $row['idCliente']);
  $st->bind_param(str_repeat('s', count($vals)), ...$vals);
  if (!$st->execute()) {
    echo json_encode(array('success' => 0, 'error' => 'No se pudo guardar la venta.'));
    exit;
  }
  $st->close();

  // Debe del remito y su cuenta corriente = total de ventas del envío (respeta not_invoice)
  $st = $mysqli->prepare("SELECT SUM(Total) AS Total FROM Ventas WHERE NumPedido = ? AND Eliminado='0' AND not_invoice=0");
  $st->bind_param('s', $cs);
  $st->execute();
  $totalVentas = (float) ($st->get_result()->fetch_assoc()['Total'] ?? 0);
  $st->close();
  $st = $mysqli->prepare("UPDATE TransClientes SET Debe = ? WHERE CodigoSeguimiento = ? AND Eliminado='0' AND TipoDeComprobante='Remito' LIMIT 1");
  $st->bind_param('ds', $totalVentas, $cs);
  $st->execute();
  $st->close();
  $idTrans = (int) $row['id'];
  $st = $mysqli->prepare("UPDATE Ctasctes SET Debe = ? WHERE idTransClientes = ? AND Eliminado='0' LIMIT 1");
  $st->bind_param('di', $totalVentas, $idTrans);
  $st->execute();
  $st->close();

  echo json_encode(array('success' => 1));
}


if (isset($_POST['Pendientes'])) {

  $_SESSION['RecorridoMapa'] = $_POST['Recorrido'];

  $sql = "SELECT TransClientes.*,HojaDeRuta.Posicion,Seguimiento.Estado FROM TransClientes 
  INNER JOIN HojaDeRuta ON TransClientes.CodigoSeguimiento=HojaDeRuta.Seguimiento 
  INNER JOIN Seguimiento ON TransClientes.CodigoSeguimiento=Seguimiento.CodigoSeguimiento
  WHERE TransClientes.Eliminado='0' AND TransClientes.FechaEntrega=curdate() AND TransClientes.Recorrido='$_POST[Recorrido]'
  AND Seguimiento.id=(SELECT MAX(id) FROM Seguimiento WHERE Seguimiento.CodigoSeguimiento=TransClientes.CodigoSeguimiento)
  ORDER BY HojaDeRuta.Posicion ASC";

  $Resultado = $mysqli->query($sql);

  $rows = array();

  while ($row = $Resultado->fetch_array(MYSQLI_ASSOC)) {
    $rows[] = $row;
  }
  echo json_encode(array('data' => $rows));
}

if (isset($_POST['ActualizarDireccion'])) {

  $direccion = mb_convert_encoding($_POST['Direccion'], 'UTF-8', 'auto');
  $datosmapa = geolocalizar($direccion);

  $latitud = $datosmapa[0];
  $longitud = $datosmapa[1];

  if ($_POST['Estado'] == '1') {
    $Estado = 'Abierto';
  } else {
    $Estado = 'Cerrado';
  }
  if ($_POST['Retirado'] == '1') {
    $Retirado = 1;
  } else {
    $Retirado = 0;
  }
  if ($_POST['Entregado'] == '1') {
    $Entregado = 1;
  } else {
    $Entregado = 0;
  }
  if ($_POST['Cobranzaintegrada'] == '1') {
    $CobranzaIntegrada = 1;
  } else {
    $CobranzaIntegrada = 0;
  }
  if ($_POST['Cobrarcaddy'] == '1') {
    $CobarCaddy = 1;
  } else {
    $CobarCaddy = 0;
  }

  // FIX (2026-09-16, mismo bug de OFBX3F3FV / "Bernardo O'Higgins..."): todo
  // este bloque interpolaba $_POST y datos ya guardados (Destino encadenado
  // del movimiento anterior) sin escapar - un apóstrofe en la dirección
  // tipeada o ya guardada rompía las consultas en silencio.
  $direccionEsc = $mysqli->real_escape_string((string)($_POST['Direccion'] ?? ''));
  $calleEsc = $mysqli->real_escape_string((string)($_POST['calle'] ?? ''));
  $barrioEsc = $mysqli->real_escape_string((string)($_POST['barrio'] ?? ''));
  $numeroEsc = $mysqli->real_escape_string((string)($_POST['numero'] ?? ''));
  $ciudadEsc = $mysqli->real_escape_string((string)($_POST['Ciudad'] ?? ''));
  $cpEsc = $mysqli->real_escape_string((string)($_POST['cp'] ?? ''));
  $idClienteEsc = $mysqli->real_escape_string((string)($_POST['idCliente'] ?? ''));
  $codigoSeguimientoEsc = $mysqli->real_escape_string((string)($_POST['CodigoSeguimiento'] ?? ''));

  // ACTUALIZO CLIENTES
  if (!isset($_POST['idCliente'])) {
    $sql = $mysqli->query("UPDATE `Clientes` SET Direccion='$direccionEsc',
                      Calle='$calleEsc',Barrio='$barrioEsc',Numero='$numeroEsc',
                      Ciudad='$ciudadEsc',CodigoPostal='$cpEsc',Latitud='$latitud',Longitud='$longitud' WHERE id='$idClienteEsc'");
  }
  if (!isset($_POST['CodigoSeguimiento'])) {
    //ACTUALIZO HOJA DE RUTA
    $sql = $mysqli->query("UPDATE `HojaDeRuta` SET Localizacion='$direccionEsc',Estado='$Estado' WHERE Seguimiento='$codigoSeguimientoEsc'");

    //ACTUALIZO ROADMAP (analizar si las direcciones se van a actualizar en las hojas de ruta desde este punto)
    //   $sql=$mysqli->query("UPDATE `HojaDeRuta` SET Localizacion='$_POST[Direccion]',Estado='$Estado' WHERE Seguimiento='$_POST[CodigoSeguimiento]'");

  }
  //ACTUALIZO TRANS CLIENTES
  if ($_POST['Servicio'] == 'Entrega') {
    $sql = $mysqli->query("UPDATE `TransClientes` SET DomicilioDestino='$direccionEsc',Retirado='$Retirado',Entregado='$Entregado',CobrarCaddy='$CobrarCaddy',CobrarEnvio='$CobranzaIntegrada' WHERE id='$_POST[id]' AND Eliminado='0' LIMIT 1");
  } else {
    $sql = $mysqli->query("UPDATE `TransClientes` SET DomicilioOrigen='$direccionEsc',Retirado='$Retirado',Entregado='$Entregado',CobrarCaddy='$CobrarCaddy',CobrarEnvio='$CobranzaIntegrada' WHERE id='$_POST[id]' AND Eliminado='0' LIMIT 1");
  }
  echo json_encode(array('success' => 1, 'estado' => $_POST['Estado']));

  $Fecha = date("Y-m-d");
  $Hora = date("H:i");

  $sqlbusco = $mysqli->query("SELECT * FROM Seguimiento WHERE id=(SELECT MAX(id) FROM Seguimiento WHERE  CodigoSeguimiento='$codigoSeguimientoEsc')");
  $dato = $sqlbusco->fetch_array(MYSQLI_ASSOC);
  $EstadoSeguimiento = $_POST['EstadoSeguimiento'];
  $destinoEsc = $mysqli->real_escape_string((string)($dato['Destino'] ?? ''));

  $Visitas = $dato['Visitas'] + 1;
  $sqlseguimiento = $mysqli->query("INSERT INTO `Seguimiento`(`Fecha`, `Hora`, `Usuario`, `Sucursal`, `CodigoSeguimiento`, `Observaciones`, `Entregado`, `Estado`, `Destino`,
                              `Avisado`, `idCliente`, `Retirado`, `Visitas`, `idTransClientes`)VALUES('{$Fecha}','{$Hora}','{$_SESSION['Usuario']}',
                              '{$_SESSION['Sucursal']}','{$codigoSeguimientoEsc}','Carga Manual Sistema','{$Entregado}','{$EstadoSeguimiento}','{$destinoEsc}','{$dato['Avisado']}','{$idClienteEsc}',
                              '{$Retirado}','{$Visitas}','{$dato['idTransClientes']}')");
}

//ELIMINAR REGISTROS (ver Funciones/php/eliminar_envio.php)

if (($_POST['EliminarRegistro'] ?? '') == 1) {
  $r = eliminarEnvio($mysqli, $_POST['id'] ?? 0, $_SESSION['Usuario'], 'servicios.Procesos.php.funciones.php');
  bloquearSiFacturado(!empty($r['error']), ['hojaderuta' => 0, 'transclientes' => 0]);
  echo json_encode(array('success' => 1, 'hojaderuta' => $r['hojaderuta'], 'transclientes' => $r['transclientes']));
}


//AL AGREGAR UN MOVIMIENTO DE REGISTRO
if (isset($_POST['enter_registration'])) {

  $sqlbusco = $mysqli->query("SELECT * FROM Seguimiento WHERE id=(SELECT MAX(id) FROM Seguimiento WHERE  CodigoSeguimiento='$_POST[CodigoSeguimiento]')");
  $dato = $sqlbusco->fetch_array(MYSQLI_ASSOC);
  $EstadoSeguimiento = $_POST['state'];

  //BUSCO EL ID DE ESTADO
  $sql_state = $mysqli->query("SELECT id FROM Estados WHERE Estado='$EstadoSeguimiento'");
  $id_state = $sql_state->fetch_array(MYSQLI_ASSOC);
  $Obs = $_POST['obs'];

  $Fecha = date("Y-m-d");
  $Hora = date("H:i");

  // Fecha / hora reales del movimiento (el form las manda para "Entregado al
  // Cliente" / "No se pudo entregar"; si vienen vacías o mal, se usa ahora).
  $fechaPost = isset($_POST['fecha_entrega']) ? trim((string)$_POST['fecha_entrega']) : '';
  $horaPost  = isset($_POST['hora_entrega'])  ? trim((string)$_POST['hora_entrega'])  : '';
  if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaPost)) {
    $Fecha = $fechaPost;
  }
  if (preg_match('/^\d{2}:\d{2}$/', $horaPost)) {
    $Hora = $horaPost;
  }

  // Titular del movimiento: si el operador eligió un repartidor, ESE es el
  // Seguimiento.Usuario (si no, nunca se le puede atribuir/pagar). El usuario
  // de oficina que lo cargó queda en Observaciones. Nunca vacío.
  $usuarioOficina = trim((string)($_SESSION['Usuario'] ?? ''));
  $UsuarioTitular = $usuarioOficina;
  $idRepartidorSel = isset($_POST['user']) && $_POST['user'] !== '' ? (int)$_POST['user'] : 0;
  if ($idRepartidorSel > 0) {
    $rRep = $mysqli->query("SELECT Usuario FROM usuarios WHERE id = " . $idRepartidorSel . " LIMIT 1");
    if ($rRep && ($xRep = $rRep->fetch_assoc()) && trim((string)($xRep['Usuario'] ?? '')) !== '') {
      $UsuarioTitular = $xRep['Usuario'];
    }
  }
  if ($UsuarioTitular === '') {
    $UsuarioTitular = 'OFICINA';
  }
  $UsuarioTitularEsc = $mysqli->real_escape_string($UsuarioTitular);
  // usado por el INSERT a Roadmap del branch "Retirado del Cliente" (antes
  // quedaba indefinido -> '').
  $Usuario = $UsuarioTitular;

  $Visitas = $dato['Visitas'] + 1;
  $idCliente = $dato['idCliente'];
  $CodigoSeguimiento = $_POST['CodigoSeguimiento'];

  if ($EstadoSeguimiento == 'Entregado al Cliente') {
    if ($Obs == '') {
      $Obs = 'Ya entregamos tu paquete al cliente !.';
    }

    $Entregado = 1;
  } else {
    $Entregado = 0;
  }
  //RETIRADO
  if ($EstadoSeguimiento == 'Retirado del Cliente') {
    if ($CodigoSeguimiento) {
      $mysqli->query("UPDATE TransClientes SET Retirado='1' WHERE Eliminado=0 AND CodigoSeguimiento='$CodigoSeguimiento' LIMIT 1");
    }
    $Retirado = 1;

    if ($Obs == '') {
      $Obs = 'Ya retiramos el paquete !.';
    }

    $Result = $mysqli->query("SELECT * FROM TransClientes WHERE Eliminado=0 AND CodigoSeguimiento='$CodigoSeguimiento'");
    $Datos_transclientes = $Result->fetch_array(MYSQLI_ASSOC);

    $Pais = 'Argentina';

    // FIX (mismo bug de OFBX3F3FV / "Bernardo O'Higgins..."): estos campos
    // salen de TransClientes tal cual están guardados - una dirección o
    // nombre con apóstrofe rompía este INSERT sin avisar.
    $rmLocalizacion = $mysqli->real_escape_string((string)($Datos_transclientes['DomicilioDestino'] ?? ''));
    $rmCiudad = $mysqli->real_escape_string((string)($Datos_transclientes['CiudadDestino'] ?? ''));
    $rmProvincia = $mysqli->real_escape_string((string)($Datos_transclientes['ProvinciaDestino'] ?? ''));
    $rmCliente = $mysqli->real_escape_string((string)($Datos_transclientes['ClienteDestino'] ?? ''));
    $rmTitulo = $mysqli->real_escape_string((string)($Datos_transclientes['TipoDeComprobante'] ?? ''));
    $rmObservaciones = $mysqli->real_escape_string((string)($Datos_transclientes['Observaciones'] ?? ''));
    $rmUsuario = $mysqli->real_escape_string((string)$Usuario);

    $IngresaRoadmap = "INSERT INTO `Roadmap`(`Fecha`,`Recorrido`, `Localizacion`, `Ciudad`,
    `Provincia`,`Pais`,`Cliente`, `Titulo`, `Observaciones`,`Usuario`, `Estado`,
    `NumerodeOrden`,`Seguimiento`,`idCliente`,`NumeroRepo`,`ImporteCobranza`,`idTransClientes`)
    VALUES ('{$Fecha}','{$Datos_transclientes['Recorrido']}','{$rmLocalizacion}',
    '{$rmCiudad}','{$rmProvincia}','{$Pais}',
    '{$rmCliente}','{$rmTitulo}',
    '{$rmObservaciones}','{$rmUsuario}','Abierto',
    '{$Datos_transclientes['NumerodeOrden']}','{$CodigoSeguimiento}','{$Datos_transclientes['idClienteDestino']}',
    '{$Datos_transclientes['NumeroVenta']}','{$importevalorcobro}','{$Datos_transclientes['id']}')";

    $mysqli->query($IngresaRoadmap);
  } else {
    $Retirado = $dato['Retirado'];
  }

  // FIX (2026-10-09, reportado con 9X1A5MI0U): $Estadohdr solo se definía para Devuelto, Entregado y
  // En Transito; cualquier otro movimiento cargado a mano (ej: "No se pudo entregar") dejaba la Hoja de
  // Ruta con Estado='' y "Abrir todos" (que solo reabre los 'Cerrado') no lo levantaba. Por defecto queda
  // Cerrado, igual que cuando el chofer no lo puede entregar desde la app; En Transito lo abre.
  $Estadohdr = 'Cerrado';

  // DEVUELTO
  if ($EstadoSeguimiento == 'Devuelto al Cliente') {
    $Entregado = '0';
    $Devuelto = '1';
    $Estadohdr = 'Cerrado';

    //ACTUALIZO ROADMAP

    $mysqli->query("UPDATE Roadmap SET Devuelto='$Devuelto',Estado='Cerrado' WHERE Seguimiento='$CodigoSeguimiento' AND Eliminado=0");
  } else {

    $Devuelto = '0';
  }

  //ENTREGADO
  if ($Entregado == 1) {

    $Estadohdr = "Cerrado";

    //ACTUALIZO ROADMAP
    $mysqli->query("UPDATE Roadmap SET Estado='$Estadohdr' WHERE Seguimiento='$CodigoSeguimiento' AND Eliminado=0");
  }

  //EN TRANSITO
  if ($EstadoSeguimiento == 'En Transito') {
    $Estadohdr = "Abierto";
  }

  //OBSERVACIONES LE AGREGO CMS(CARGA MANUAL SISTEMA) + quién lo cargó a mano
  $Observaciones = 'CMS-' . $Obs;
  if ($usuarioOficina !== '' && $usuarioOficina !== $UsuarioTitular) {
    $Observaciones .= ' (cargado en oficina por ' . $usuarioOficina . ')';
  }
  $Observaciones = $mysqli->real_escape_string($Observaciones);

  //BUSCO EL ULTIMO RECORRIDO
  $sqlbuscotrans = $mysqli->query("SELECT MAX(id)as id,Recorrido,ClienteDestino,NumerodeOrden FROM `TransClientes` WHERE CodigoSeguimiento ='$CodigoSeguimiento' AND Eliminado=0");
  $datosqlbuscotrans = $sqlbuscotrans->fetch_array(MYSQLI_ASSOC);

  // NUMERO DE ORDEN - con criterio:
  // 1) el de la HojaDeRuta actual del código (no eliminada, la más nueva, > 0),
  //    salvo que esa orden sea de OTRO chofer que el repartidor elegido;
  // 2) si no hay (o es de otro chofer), y se eligió repartidor: el de Logistica
  //    de ese chofer para la fecha del movimiento (Cargada/Cerrada, la más nueva);
  // 3) si el elegido no tiene orden ese día, la de la HojaDeRuta; si no, 0.
  // Caso ZTYEYOJQS (16/9): salió en la 17158 de frodriguez, no se pudo entregar y
  // lo entregó LEON_623 (orden 17156); la entrega quedó con la 17158 y Externos no
  // se la mostraba a Leon (filtra Usuario + NumerodeOrden del chofer).
  $NumOrden = 0;
  $rHdr = $mysqli->query("SELECT h.NumerodeOrden, l.idUsuarioChofer FROM `HojaDeRuta` h
                          LEFT JOIN Logistica l ON l.NumerodeOrden = h.NumerodeOrden AND l.Eliminado = 0
                          WHERE h.Seguimiento='$CodigoSeguimiento' AND h.Eliminado=0 AND h.NumerodeOrden > 0
                          ORDER BY h.id DESC LIMIT 1");
  $ordenHdr = 0;
  if ($rHdr && ($xHdr = $rHdr->fetch_assoc())) {
    $ordenHdr = (int)$xHdr['NumerodeOrden'];
    $choferHdr = (int)($xHdr['idUsuarioChofer'] ?? 0);
    if ($idRepartidorSel === 0 || $choferHdr === 0 || $choferHdr === $idRepartidorSel) {
      $NumOrden = $ordenHdr;
    }
  }
  if ($NumOrden === 0 && $idRepartidorSel > 0) {
    $fEsc = $mysqli->real_escape_string($Fecha);
    $rLog = $mysqli->query("SELECT NumerodeOrden FROM `Logistica`
                            WHERE Fecha='$fEsc' AND idUsuarioChofer=" . $idRepartidorSel . "
                              AND Eliminado=0 AND Estado IN ('Cargada','Cerrada')
                            ORDER BY id DESC LIMIT 1");
    if ($rLog && ($xLog = $rLog->fetch_assoc())) {
      $NumOrden = (int)$xLog['NumerodeOrden'];
    }
  }
  if ($NumOrden === 0) {
    $NumOrden = $ordenHdr;
  }

  //EJECUTO LOS SQL

  // FIX (2026-09-15, reportado con el paquete WXHRZEPOP): este INSERT no
  // guardaba la columna Devuelto - el UPDATE de TransClientes/HojaDeRuta de
  // más abajo SÍ prendía Devuelto=1 al cargar un movimiento "Devuelto al
  // Cliente", pero la fila de Seguimiento quedaba con su propio Devuelto en
  // 0 (default). Cuando después se borra ese movimiento desde
  // Funciones/php/tablas.php::EliminarSeguimiento, esa acción decide si
  // revertir TransClientes.Devuelto mirando el Devuelto de LA FILA
  // borrada - como quedaba en 0, nunca revertía, y el paquete quedaba
  // Devuelto=1 para siempre (invisible en Hoja de Ruta/Pendientes) aunque
  // Estado volviera a mostrar el movimiento anterior ("En Origen").
  // FIX (2026-09-16, reportado con OFBX3F3FV / "Bernardo O'Higgins..."):
  // Destino sale encadenado del movimiento anterior (Seguimiento.Destino) y
  // ClienteDestino de TransClientes - ambos tal cual están guardados, así
  // que un apóstrofe en cualquiera de los dos rompía este INSERT (por eso
  // tampoco se podía marcar Entregado desde Seguimiento).
  $destinoEsc = $mysqli->real_escape_string((string)($dato['Destino'] ?? ''));
  $clienteDestinoEsc = $mysqli->real_escape_string((string)($datosqlbuscotrans['ClienteDestino'] ?? ''));
  $sqlseguimiento = "INSERT INTO `Seguimiento`(`Fecha`, `Hora`, `Usuario`, `Sucursal`, `CodigoSeguimiento`, `Observaciones`, `Entregado`, `Estado`, `Destino`,
`Avisado`, `idCliente`, `Retirado`, `Visitas`, `idTransClientes`, `Recorrido`,`NombreCompleto`,`state_id`,`NumerodeOrden`,`Devuelto`)VALUES('{$Fecha}','{$Hora}','{$UsuarioTitularEsc}',
'{$_SESSION['Sucursal']}','{$CodigoSeguimiento}','{$Observaciones}','{$Entregado}','{$EstadoSeguimiento}','{$destinoEsc}','{$dato['Avisado']}','{$idCliente}',
'{$Retirado}','{$Visitas}','{$datosqlbuscotrans['id']}','{$datosqlbuscotrans['Recorrido']}','{$clienteDestinoEsc}','{$id_state['id']}','{$NumOrden}','{$Devuelto}')";

  if ($mysqli->query($sqlseguimiento)) {
    // Propago el N° de orden a TransClientes si estaba en blanco (colectas que
    // se generan sin orden y recién la tienen al asignarse a un recorrido).
    $setOrden = ($NumOrden > 0 && (int)($datosqlbuscotrans['NumerodeOrden'] ?? 0) === 0)
      ? ",NumerodeOrden='$NumOrden'" : '';
    //ACTUALIZO TRANSCLIENTES
    if ($idRepartidorSel > 0) {
      $new_user = $idRepartidorSel;
      $Notas = date('Y-m-d H:i') . ' ' . $usuarioOficina . ' cargo mov. "' . $EstadoSeguimiento . '" (titular ' . $UsuarioTitular . ') desde Seguimiento; ';
      $NotasEsc = $mysqli->real_escape_string($Notas);
      $mysqli->query("UPDATE TransClientes SET Estado='$EstadoSeguimiento',Entregado='$Entregado',Devuelto='$Devuelto',idABM='$new_user',Notas = CONCAT(IFNULL(Notas,''), '$NotasEsc')$setOrden WHERE CodigoSeguimiento='$CodigoSeguimiento' AND Eliminado=0 AND Haber=0 LIMIT 1");
    } else {
      $dato_act_x_sistema = $usuarioOficina . ' ' . date('Y-m-d H:i');
      $mysqli->query("UPDATE TransClientes SET Estado='$EstadoSeguimiento',Entregado='$Entregado',Devuelto='$Devuelto',infoABM='$dato_act_x_sistema'$setOrden WHERE CodigoSeguimiento='$CodigoSeguimiento' AND Eliminado=0 AND Haber=0 LIMIT 1");
    }



    //ACTUALIZO HOJA DE RUTA

    $mysqli->query("UPDATE HojaDeRuta SET Devuelto='$Devuelto',Estado='$Estadohdr' WHERE Seguimiento='$CodigoSeguimiento' AND Eliminado=0 LIMIT 1");


    echo json_encode(array('success' => 1, 'estadohdr' => $Estadohdr));
  } else {
    echo json_encode(array('success' => 0));
  }
}
