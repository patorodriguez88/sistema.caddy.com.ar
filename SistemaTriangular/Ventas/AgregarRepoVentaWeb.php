<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');

include_once "../Conexion/Conexioni.php";
include_once __DIR__ . "/../Funciones/origen_envio.php";
// Escape para los textos que van dentro del SQL: un apostrofo en el nombre o la
// direccion ("O'Higgins", "D'Ascenzi") cortaba la consulta y el pase de preventa a
// venta quedaba colgado a mitad de camino (2026-09-29). Se escapa en cada VALUES,
// sin tocar las variables (se reusan en webhooks/mails).
$esc = function ($v) use ($mysqli) { return $mysqli->real_escape_string((string) $v); };
date_default_timezone_set('America/Argentina/Buenos_Aires');

if (isset($_GET['Recorrido_t'])) {
    $_SESSION['Recorrido'] = $_GET['Recorrido_t'];
}




// Localidad que mandó el cliente, validada contra nuestra tabla Localidades por el CP (2026-11-11, tarea 43,
// IGALFER). Devuelve el nombre de Localidades si Ciudad y CP coinciden entre sí (ej. BERROTARAN + 5817 ->
// "Berrotaran"; CAPITAL/CORDOBA + 5000..5023 -> "Córdoba"), o '' si no se puede confiar en ese par.
// Los que mandan Ciudad y CP coherentes no necesitan que Google les "corrija" la localidad: con una
// dirección corta ("Sarmiento 245") Google elegía la calle de otra ciudad y el envío quedaba mal.
function localidadValidadaPorCp(mysqli $mysqli, string $ciudad, string $cp): string
{
    $cp = preg_replace('/\D/', '', $cp);
    $norm = function ($s) {
        $s = mb_strtolower(trim((string) $s), 'UTF-8');
        $s = strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        return preg_replace('/[^a-z0-9]+/', ' ', $s);
    };
    $ciudadN = trim($norm($ciudad));
    if ($cp === '' || $ciudadN === '') return '';
    $esCordoba = in_array($ciudadN, ['cordoba', 'capital', 'cordoba capital', 'cba', 'ciudad de cordoba', 'provincia de cordoba'], true);
    if ((int) $cp >= 5000 && (int) $cp <= 5023) {
        return $esCordoba ? 'Córdoba' : '';
    }
    $st = $mysqli->prepare("SELECT Localidad FROM Localidades WHERE Cp = ?");
    $st->bind_param('s', $cp);
    $st->execute();
    $res = $st->get_result();
    $porCp = [];
    while ($l = $res->fetch_assoc()) {
        if (trim($norm($l['Localidad'])) === $ciudadN) return $l['Localidad'];
        $porCp[] = $l['Localidad'];
    }
    // "CORDOBA" con un CP del interior = mandaron la PROVINCIA, no la ciudad (tarea Caddy 88, IGALFER:
    // CORDOBA + 5111 terminó en Villa María porque Google buscó solo la calle). Si ese CP es de una sola
    // localidad nuestra, es esa (5111 → Río Ceballos). Si el CP es de varias, no se adivina.
    if ($esCordoba && count($porCp) === 1) return $porCp[0];
    return '';
}

//FUNCION PARA GENERAR CODIGOS ALEATORIOS DE 6 DIGIGITOS
function generarCodigo($longitud)
{

    $key = '';

    $pattern = '1234567890ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    $max = strlen($pattern) - 1;

    for ($i = 0; $i < $longitud; $i++) {

        $key .= $pattern[mt_rand(0, $max)];
    }

    return $key;
}

//Genero el ultimo numero para la reposicion
$BuscaNumRepo = $mysqli->query("SELECT MAX(NumeroRepo) AS NumeroRepo FROM Ventas");
if ($row = $BuscaNumRepo->fetch_array(MYSQLI_ASSOC)) {
    // intval (no trim): mismo bug de fondo que el de Posicion mas abajo -
    // si Ventas estuviera vacia, MAX() da NULL y trim(null)+1 tira
    // TypeError en PHP8 ("Unsupported operand types: string + int").
    $NRepo = intval($row['NumeroRepo']) + 1;
}

$NumeroRepo = '';

if ($NumeroRepo == '') {
    $NumeroRepo = $NRepo;
    $_SESSION['NumeroRepo'] = $NumeroRepo;
}

//PRIMERO DEFINO LAS VARIABLES
$Usuario = $_SESSION['Usuario'];
$fecha = date('Y-m-d');
$idPreVenta = $_POST['id']; //ID DE PREVENTA
$recorrido = $_POST['recorrido_t']; //RECORRIDO


// FIX (2026-09-16, reportado con localidades de IGALFER mal): era "<="
// -> una vuelta de más accediendo a $idPreVenta[count($idPreVenta)]
// (fuera de rango, mismo patrón de bug ya visto y corregido en
// Ventas/Procesos/php/preventa.php::ActualizaRecorrido_all y
// Ventas/Procesos/js/colecta.js). Esa iteración fantasma procesaba una
// "preventa" con id vacío (sin fila real), con Datos casi todos null.
// FIX (2026-10-14, QGRV0UT7T de VENEX y SA4VAJXL6): dos aceptaciones de la misma
// preventa al mismo tiempo (dos operadores, o dos clicks) creaban dos remitos con el
// mismo código de seguimiento, y el segundo con el Debe doble (sumaba las Ventas del
// primero). Cargado se ponía en 1 recién al final. Ahora cada preventa se "reclama"
// con un UPDATE atómico antes de procesarla: si otra request ya la tomó, se saltea.
// Si la request muere antes de crear la guía, se libera (Cargado=0) para reintentar.
$pvEnCurso = null;
register_shutdown_function(function () use ($mysqli, &$pvEnCurso) {
    if ($pvEnCurso === null) return;
    try {
        $st = $mysqli->prepare("UPDATE PreVenta SET Cargado=0 WHERE id=? LIMIT 1");
        $st->bind_param('i', $pvEnCurso);
        $st->execute();
        $st->close();
    } catch (\Throwable $e) {
        error_log('AgregarRepoVentaWeb.php: no se pudo liberar la preventa ' . $pvEnCurso . ': ' . $e->getMessage());
    }
});

for ($i = 0; $i < count($idPreVenta); $i++) {

    if ($recorrido[$i] <> 0) {

        $idPv = intval($idPreVenta[$i]);
        $stR = $mysqli->prepare("UPDATE PreVenta SET Cargado=1 WHERE id=? AND Cargado=0 AND Eliminado=0 LIMIT 1");
        $stR->bind_param('i', $idPv);
        $stR->execute();
        $reclamada = $stR->affected_rows === 1;
        $stR->close();
        if (!$reclamada) {
            continue; // ya aceptada (o eliminada) por otra request
        }
        $pvEnCurso = $idPv;

        $BuscoPreventa = $mysqli->query("SELECT * FROM PreVenta WHERE id='$idPreVenta[$i]'");
        $DatosPreVenta = $BuscoPreventa->fetch_array(MYSQLI_ASSOC);

        //SI EN PREVENTA NO TIENE CODIGO DE SEGUIMIENTO
        if ($DatosPreVenta['CodigoSeguimiento']) {

            $NumeroPedido = $DatosPreVenta['CodigoSeguimiento'];

            // Si ese código ya tiene guía, la preventa ya se pasó: no se crea otra
            // (queda Cargado=1). Si no, es el reintento de un pase que se cortó a mitad
            // de camino: las Ventas del intento anterior quedaron sueltas y se sumarían
            // al Debe. Se anulan.
            $stT = $mysqli->prepare("SELECT id FROM TransClientes WHERE CodigoSeguimiento=? AND Eliminado=0 LIMIT 1");
            $stT->bind_param('s', $NumeroPedido);
            $stT->execute();
            $yaTieneTrans = (bool) $stT->get_result()->fetch_row();
            $stT->close();
            if ($yaTieneTrans) {
                $pvEnCurso = null;
                continue;
            } else {
                $stV = $mysqli->prepare("UPDATE Ventas SET Eliminado=1 WHERE NumPedido=? AND Eliminado=0");
                $stV->bind_param('s', $NumeroPedido);
                $stV->execute();
                $stV->close();
            }
        } else {

            $NumeroPedido = generarCodigo(9);
        }



        $Cantidad = $DatosPreVenta['Cantidad'];

        //SI EL CLIENTE ES FERNIPLAST
        if ($DatosPreVenta['NCliente'] == '19396') {

            //SERVICIO FERNIPLAST
            $SQL = $mysqli->query("SELECT * FROM Productos WHERE Codigo='184'");
            $DatosProductos = $SQL->fetch_array(MYSQLI_ASSOC);

            if (($Cantidad == 1) || ($Cantidad == 2)) {

                $Total = $DatosProductos['PrecioVenta'];
            } else if ($Cantidad >= 3) {

                $Total = ($DatosProductos['PrecioVenta'] + (($DatosProductos['PrecioVenta'] / 2) * ($Cantidad - 2)));
            } else {

                $Total = $DatosPreVenta['Total'];
            }
        } else {

            $Total = $DatosPreVenta['Total'];
        }

        $Codigo = $DatosPreVenta['NumeroComprobante'];
        $titulo = $DatosPreVenta['TipoDeComprobante'];

        $Observaciones = $DatosPreVenta['Observaciones'];
        $NVentaWeb = $DatosPreVenta['NumeroVenta'];
        $idClienteOrigenPreVenta = $DatosPreVenta['NCliente'];
        $idClienteDestinoPreVenta = $DatosPreVenta['idClienteDestino'];
        $CobrarEnvio = $DatosPreVenta['Cobranza'];
        $CodigoProveedor = $DatosPreVenta['idProveedor'];
        $FechaEntrega = $DatosPreVenta['FechaEntrega'];
        $order_id = $DatosPreVenta['order_id'];
        $shipments_id = $DatosPreVenta['shipments_id'];
        $status = $DatosPreVenta['status'];
        // Origen del envío (ver Conexion/migraciones/2026_10_06_origen_envios.sql). Las altas que
        // todavía no lo graban en PreVenta (ej. Meli/Procesos) se deducen del TipoDeComprobante.
        $origen = $DatosPreVenta['Origen'] ?? '';
        if ($origen === '' || $origen === null) {
            $tipoPv = (string) $DatosPreVenta['TipoDeComprobante'];
            if ($tipoPv === 'API_MELI' || $tipoPv === 'API_TIENDANUBE') {
                $origen = $tipoPv;
            } elseif ($tipoPv === 'SOLICITUD WEB') {
                $origen = 'PLATAFORMA';
            } elseif (stripos($tipoPv, 'Tarifa') === 0) {
                $origen = 'API';
            } else {
                $origen = 'PREVENTA';
            }
        }

        if ($CodigoProveedor) {
            $wepoint_c = $CodigoProveedor;
        } else {
            $wepoint_c = $NumeroPedido;
        }

        if ($DatosPreVenta['FormaDePago'] == '') {
            $FormaDePago = 'Origen';
        } else {
            $FormaDePago = $DatosPreVenta['FormaDePago'];
        }


        if ($CobrarEnvio <> 0) {
            $CobrarEnvio_label = 1;
        } else {
            $CobrarEnvio_label = 0;
        }

        $datosFechaSalida = '';
        if ($datosFechaSalida == '') {
            $FechaSalida = isset($DatosPreVenta['FechaSalida']) ? $DatosPreVenta['FechaSalida'] : '';
        }

        // BUSCO LOS DATOS DEL CLIENTE DE ORIGEN
        $BuscarClienteOrigen = $mysqli->query("SELECT * FROM Clientes WHERE id='$idClienteOrigenPreVenta';");
        $rowO = $BuscarClienteOrigen->fetch_array(MYSQLI_ASSOC);
        $_SESSION['idClienteOrigen_t'] = $rowO['id'];    //id
        $_SESSION['NCliente'] = $rowO['Cuit'];    //CUIT
        $_SESSION['NombreClienteOrigen_t'] = $rowO['nombrecliente']; //NOMBRE CLIENTE
        $_SESSION['OrdenCliente_t'] = $rowO['Orden']; //Provincia Destino
        $_SESSION['DomicilioEmisor_t'] = $rowO['Direccion']; //Domicilio
        $_SESSION['SituacionFiscalEmisor_t'] = $rowO['SituacionFiscal']; //SituacionFiscal
        $_SESSION['LocalidadOrigen_t'] = $rowO['Ciudad']; //Ciudad
        $_SESSION['ProvinciaOrigen_t'] = $rowO['Provincia']; //Provincia Destino
        $_SESSION['TelefonoEmisor_t'] = $rowO['Celular']; //Telefono
        $_SESSION['RetiroOrigen_t'] = $rowO['Retiro'];

        // BUSCO LOS DATOS DEL CLIENTE DESTINO  
        $BuscarCliente = $mysqli->query("SELECT * FROM Clientes WHERE id='$idClienteDestinoPreVenta';");
        $row = $BuscarCliente->fetch_array(MYSQLI_ASSOC);
        $_SESSION['idClienteDestino_t'] = $row['id'];    //id
        $_SESSION['NClienteDestino_t'] = $row['Cuit'];    //CUIT
        $_SESSION['NombreClienteDestino_t'] = $row['nombrecliente']; //NOMBRE CLIENTE
        $_SESSION['DomicilioDestino_t'] = $row['Direccion']; //Domicilio
        $_SESSION['SituacionFiscalDestino_t'] = $row['SituacionFiscal']; //SituacionFiscal
        // Teléfono del destinatario: manda el que vino en el pedido (PreVenta), que es el que decide quien
        // encarga el envío. La ficha del cliente es solo la agenda (último dato conocido) y se usa si el
        // pedido vino sin teléfono. Antes se copiaba siempre Clientes.Celular y un teléfono corregido por el
        // remitente nunca llegaba al envío (caso Momentos/WePoint: fichas con el teléfono de la empresa).
        // Cuenta como teléfono si tiene al menos 8 dígitos: hay pedidos con "S/N" o "XXXXXXX" y esos no
        // pueden pisar un teléfono real de la ficha.
        $telefonoPedido = '';
        foreach (['Celular', 'Telefono'] as $campoTel) {
            $tel = trim((string) ($DatosPreVenta[$campoTel] ?? ''));
            if (strlen(preg_replace('/\D/', '', $tel)) >= 8) {
                $telefonoPedido = $tel;
                break;
            }
        }
        $_SESSION['TelefonoDestino_t'] = $telefonoPedido !== ''
            ? $telefonoPedido
            : (trim((string) ($row['Celular'] ?? '')) !== '' ? $row['Celular'] : (string) ($row['Telefono'] ?? '')); //Telefono
        $_SESSION['LocalidadDestino_t'] = $row['Ciudad']; //Ciudad
        $_SESSION['ProvinciaDestino_t'] = $row['Provincia']; //Provincia Destino
        $_SESSION['OrdenCliente_t'] = $row['Orden']; //Provincia Destino


        $datosmapa = null; // no arrastrar el geocode del pedido anterior de la tanda
        $locGeo = '';

        // //INGRESO LAT Y LONG EN CLIENTES
        if (isset($rowO['Latitud']) && isset($rowO['Longitud'])) {

            require_once('../Google/geolocalizar.php');

            // Si Ciudad y CP del cliente son coherentes (tabla Localidades), se respetan: se geolocaliza la
            // dirección DENTRO de esa ciudad y no se pisan Ciudad/CP con lo que adivine Google (tarea 43).
            $localidadCliente = localidadValidadaPorCp($mysqli, (string) ($row['Ciudad'] ?? ''), (string) ($row['CodigoPostal'] ?? ''));
            $consultaGeo = $row['Direccion'];
            if ($localidadCliente !== '' && mb_stripos($consultaGeo, $localidadCliente) === false) {
                $consultaGeo .= ', ' . $localidadCliente . ', Córdoba, Argentina';
            }
            if ($localidadCliente !== '') $_SESSION['LocalidadDestino_t'] = $localidadCliente;

            $datosmapa = geolocalizar($consultaGeo);
            $latitud = $datosmapa[0] ?? '';
            $longitud = $datosmapa[1] ?? '';

            if ($latitud !== '' && $longitud !== '') {
                // CP y localidad REALES del geocode (indices 3 y 4). Los sistemas
                // de origen mandan CP/Ciudad basura (ej. San Francisco como X5016)
                // -> se corrige con lo que dice Google para esas coordenadas.
                $cpGeo  = isset($datosmapa[3]) ? trim((string)$datosmapa[3]) : '';
                $locGeo = isset($datosmapa[4]) ? trim((string)$datosmapa[4]) : '';
                $provGeo = isset($datosmapa[5]) ? trim((string)$datosmapa[5]) : '';

                // FIX (2026-09-16, reportado con IGALFER: localidades random
                // tipo "Worblaufen"/"Tlaltenango"/"Madrid" en pedidos de
                // Córdoba): geolocalizar() no restringe el geocode a
                // Argentina - una dirección corta o ambigua puede matchear
                // con un lugar de cualquier parte del mundo, y ANTES esto
                // pisaba ciegamente una Ciudad ya buena con lo que sea que
                // haya devuelto Google. Ahora solo se acepta el reemplazo si
                // la provincia que devolvió el geocode es la esperada
                // (coincide con la Provincia que ya teníamos, o -si esa
                // vino vacía- al menos "contiene Córdoba", que es donde
                // opera Caddy) - si no, se guarda el CP/lat/lng igual (esos
                // no vienen del texto ambiguo, son coordenadas puntuales
                // confiables) pero la Ciudad/Provincia se dejan como estaban.
                $provinciaEsperada = trim((string)($row['Provincia'] ?? ''));
                $provinciaAceptable = $provGeo !== '' && (
                    ($provinciaEsperada !== '' && mb_stripos($provGeo, $provinciaEsperada) !== false)
                    || ($provinciaEsperada === '' && mb_stripos($provGeo, 'Córdoba') !== false)
                );

                $sets   = "Latitud='" . $mysqli->real_escape_string($latitud) . "',"
                        . "Longitud='" . $mysqli->real_escape_string($longitud) . "'";
                if ($localidadCliente !== '') {
                    // Ciudad y CP del cliente validados: se dejan, solo se normaliza el nombre de la ciudad.
                    $sets .= ",Ciudad='" . $mysqli->real_escape_string($localidadCliente) . "'";
                } else {
                    if ($cpGeo !== '')  $sets .= ",CodigoPostal='" . $mysqli->real_escape_string($cpGeo) . "'";
                    if ($locGeo !== '' && $provinciaAceptable) $sets .= ",Ciudad='" . $mysqli->real_escape_string($locGeo) . "'";
                    // reflejar en la sesion lo que se va a usar en el remito / carga
                    if ($locGeo !== '' && $provinciaAceptable) $_SESSION['LocalidadDestino_t'] = $locGeo;
                }
                $mysqli->query("UPDATE Clientes SET $sets WHERE id='$idClienteDestinoPreVenta' LIMIT 1");
            }
        }

        // Localidad de destino con el nombre de nuestra tabla Localidades (11/12/2026, Plan de Salidas): primero
        // lo que dice el pedido (PreVenta), después la ficha del destinatario y Google. Antes quedaba lo que adivinaba
        // Google (el departamento "Colón" o "Punilla", un código como "JAB") y se guardaba en la ficha: todos los
        // envíos siguientes a ese destinatario heredaban el error y se prometían con el tope de 72 h.
        require_once __DIR__ . '/../Logistica/Proceso/php/plan_salidas_lib.php';
        $locResuelta = ps_resolver_localidad($mysqli, (string) ($DatosPreVenta['LocalidadDestino'] ?? ''), (string) ($DatosPreVenta['cpdestino'] ?? ''), (string) ($DatosPreVenta['DomicilioDestino'] ?? ''));
        if ($locResuelta === '') {
            $domGeo = is_array($datosmapa) && !empty($datosmapa[2]) ? (string) $datosmapa[2] : (string) ($row['Direccion'] ?? '');
            $locResuelta = ps_resolver_localidad($mysqli, (string) ($row['Ciudad'] ?? ''), (string) ($row['CodigoPostal'] ?? ''), $domGeo, $locGeo);
        }
        if ($locResuelta === '') {
            // Ninguna conocida: vale más lo que escribió el remitente ("COLONIA TIROLESA", que falta cargar en
            // Localidades) que el departamento que devuelve Google. Aparece en Plan de Salidas para crearla.
            $locPedido = trim((string) ($DatosPreVenta['LocalidadDestino'] ?? ''));
            if ($locPedido !== '' && !preg_match('/^[A-Za-z]{3}$/', $locPedido)) $_SESSION['LocalidadDestino_t'] = $locPedido;
        } else {
            $_SESSION['LocalidadDestino_t'] = $locResuelta;
            if (trim((string) ($row['Ciudad'] ?? '')) !== $locResuelta && !empty($row['id'])) {
                $stLoc = $mysqli->prepare("UPDATE Clientes SET Ciudad = ? WHERE id = ? LIMIT 1");
                $idDestLoc = (int) $row['id'];
                $stLoc->bind_param('si', $locResuelta, $idDestLoc);
                $stLoc->execute();
                $stLoc->close();
            }
        }

        //SEGURO

        //DETERMINO ELVALOR DE LA VARIABLE MONTOMINIMOSEGURO
        $sql_variables = $mysqli->query("SELECT Valor FROM Variables WHERE Nombre='MontoMinimoSeguro'");
        $dato_variables = $sql_variables->fetch_array(MYSQLI_ASSOC);
        $dato_seguro_minimo = $dato_variables['Valor'];

        //VALOR DECLARADO
        if ($DatosPreVenta['ValorDeclarado'] == 0) {

            $ValorDeclarado = $dato_seguro_minimo;
        } else {
            if ($rowO['sure_perc'] <> 0) {

                $ValorDeclarado = (($DatosPreVenta['ValorDeclarado'] * $rowO['sure_perc']) / 100);
            } else {

                $ValorDeclarado = $DatosPreVenta['ValorDeclarado'];
            }
        }




        if ($rowO['sure'] == 1) {

            //SI EL CLIENTE TIENE SEGURO MINIMO
            if ($rowO['sure_min'] <> 0) {

                $sql_productos = $mysqli->query("SELECT Codigo,Titulo FROM Productos WHERE Codigo='0000000164'");
                $data_productos = $sql_productos->fetch_array(MYSQLI_ASSOC);

                $seguro_min = $rowO['sure_min'] / 100;
                $seguro_min_iva = $seguro_min * 0.21;
                $total_sure = $seguro_min + $seguro_min_iva;
                $codigo_sure = $data_productos['Codigo'];
                $titulo_sure = $data_productos['Titulo'];
                $precio_sure = $total_sure;
                $cantidad_sure = 1;
                $cliente_sure = $rowO['nombrecliente'];
                $importe_neto_sure = $seguro_min;

                $comentario_sure = 'SEGURO MIN (' . $rowO['sure_min'] . ')';

                $edicion = isset($edicion) ? $edicion : '';
                $iva2 = isset($iva2) ? $iva2 : 0;
                $iva3 = isset($iva3) ? $iva3 : 0;
                $Cantidad = is_numeric($Cantidad) ? $Cantidad : 0;
                $sql = "INSERT INTO Ventas(Codigo,FechaPedido,Titulo,Precio,Cantidad,Comentario,Total,Cliente,NumeroRepo,
                ImporteNeto,Iva1,NumPedido,Usuario,idPreVenta,NVentaWeb,CobrarEnvio,idCliente)
                VALUES('{$esc($codigo_sure)}','{$esc($fecha)}','{$esc($titulo_sure)}','{$esc($precio_sure)}','{$esc($cantidad_sure)}','{$esc($comentario_sure)}','{$esc($total_sure)}','{$esc($cliente_sure)}',
                '{$esc($NumeroRepo)}','{$esc($importe_neto_sure)}','{$esc($seguro_min_iva)}','{$esc($NumeroPedido)}','{$esc($Usuario)}','{$esc($idPreVenta[$i])}'
                ,'{$esc($NVentaWeb)}','{$esc($CobrarEnvio)}','{$esc($rowO['id'])}')";

                $mysqli->query($sql);

                //COMPRUEBO EL VALOR DEL SEGURO SEGUN VALOR DECLARADO
                $prueba_sure = ($ValorDeclarado - $rowO['sure_min']);
            } else {

                $prueba_sure = ($ValorDeclarado - $dato_seguro_minimo);
            }

            if ($prueba_sure > 0) {

                $sql_productos = $mysqli->query("SELECT Codigo,Titulo FROM Productos WHERE Codigo='0000000164'");
                $data_productos = $sql_productos->fetch_array(MYSQLI_ASSOC);

                $seguro = $prueba_sure / 100;
                $seguro_iva = $seguro * 0.21;
                $total_sure = $seguro + $seguro_iva;
                $codigo_sure = $data_productos['Codigo'];
                $titulo_sure = $data_productos['Titulo'];
                $precio_sure = $total_sure;
                $cantidad_sure = 1;
                $cliente_sure = $rowO['nombrecliente'];
                $importe_neto_sure = $seguro;
                $comentario_sure = 'SEGURO VALOR DECLARADO (' . $ValorDeclarado . ')';

                $sql = "INSERT INTO Ventas(Codigo,FechaPedido,Titulo,Precio,Cantidad,Comentario,Total,Cliente,NumeroRepo,
                ImporteNeto,Iva1,NumPedido,Usuario,idPreVenta,NVentaWeb,CobrarEnvio,idCliente)
                VALUES('{$esc($codigo_sure)}','{$esc($fecha)}','{$esc($titulo_sure)}','{$esc($precio_sure)}','{$esc($cantidad_sure)}','{$esc($comentario_sure)}','{$esc($total_sure)}','{$esc($cliente_sure)}',
                '{$esc($NumeroRepo)}','{$esc($importe_neto_sure)}','{$esc($seguro_iva)}','{$esc($NumeroPedido)}','{$esc($Usuario)}','{$esc($idPreVenta[$i])}'
                ,'{$esc($NVentaWeb)}','{$esc($CobrarEnvio)}','{$esc($rowO['id'])}')";

                $mysqli->query($sql);
            }
        }
        //Busco el titulo en la tabla
        $ClienteOrigen = $_SESSION['NombreClienteOrigen_t'];
        $edicion = isset($edicion) ? $edicion : '';
        $iva2 = isset($iva2) ? $iva2 : 0;
        $iva3 = isset($iva3) ? $iva3 : 0;
        $Cantidad = is_numeric($Cantidad) ? $Cantidad : 0;
        $Total = is_numeric($Total) ? $Total : 0;
        $iva1 = $Total * 0.21;
        $ImporteNeto = $Total - $iva1;

        $precio = is_numeric($Total) ? $Total : 0;

        // ASIGNO EL CODIGO DE SEGUIMIENTO EN LA PREVENTA    
        $sqlPreventa = $mysqli->query("UPDATE PreVenta SET CodigoSeguimiento='$NumeroPedido' WHERE id='$idPreVenta[$i]'");

        $sql = "INSERT INTO Ventas(Codigo,FechaPedido,Titulo,Edicion,Precio,Cantidad,Total,Cliente,NumeroRepo,
        ImporteNeto,Iva1,Iva2,Iva3,NumPedido,Usuario,idPreVenta,NVentaWeb,CobrarEnvio,idCliente)
        VALUES('{$esc($Codigo)}','{$esc($fecha)}','{$esc($titulo)}','{$esc($edicion)}','{$esc($precio)}','{$esc($Cantidad)}','{$esc($Total)}','{$esc($ClienteOrigen)}',
        '{$esc($NumeroRepo)}','{$esc($ImporteNeto)}','{$esc($iva1)}','{$esc($iva2)}','{$esc($iva3)}','{$esc($NumeroPedido)}','{$esc($Usuario)}','{$esc($idPreVenta[$i])}'
        ,'{$esc($NVentaWeb)}','{$esc($CobrarEnvio)}','{$esc($rowO['id'])}')";

        $mysqli->query($sql);

        // ── COBRANZA INTEGRADA (cobro por cuenta y orden del cliente) ─────────────
        // Genera la línea del fee (% sobre el monto cobrado). El producto y el %
        // salen de Clientes.Cod -> Productos (fallback id 178). Si el cliente tiene
        // el convenio "no se factura" (Clientes.CobranzaIntegradaNoFactura = 1) la
        // línea se marca not_invoice = 1: no suma a la factura, se liquida por la
        // rendición de cobranza integrada. Portado de Caddy_produccion (AgregarRepoVentaWeb).
        if (isset($DatosPreVenta['Cobranza']) && $DatosPreVenta['Cobranza'] != 0) {

            $codigo_cod = (!empty($rowO['Cod']) && $rowO['Cod'] != 0) ? (int) $rowO['Cod'] : 178;
            $porc_cod   = $mysqli->query("SELECT Codigo,Titulo,PorcentajeVenta,Iva FROM Productos WHERE id='$codigo_cod'")->fetch_array(MYSQLI_ASSOC);

            if ($porc_cod) {

                $cobranzaCI = (float) $DatosPreVenta['Cobranza'];
                $PorcCobro  = (float) $porc_cod['PorcentajeVenta'];
                $ivaSimple  = ($porc_cod['Iva'] == 21) ? 1.21 : (($porc_cod['Iva'] == 10.5) ? 1.105 : 1);

                $TotalP       = (($cobranzaCI * $PorcCobro) / 100) * $ivaSimple;
                $iva3P        = $TotalP - ($TotalP / $ivaSimple);
                $ImporteNetoP = $TotalP - $iva3P;

                $not_invoice_ci = (int) ($rowO['CobranzaIntegradaNoFactura'] ?? 0);

                $codigoP = $mysqli->real_escape_string($porc_cod['Codigo']);
                $tituloP = $mysqli->real_escape_string($porc_cod['Titulo']);

                $sql_ci = "INSERT INTO Ventas
                    (Codigo,FechaPedido,Titulo,Precio,Cantidad,Total,Cliente,NumeroRepo,
                     ImporteNeto,Iva3,NumPedido,Usuario,Comentario,CobrarEnvio,idCliente,NVentaWeb,idPreVenta,not_invoice)
                    VALUES('{$esc($codigoP)}','{$esc($fecha)}','{$esc($tituloP)}','{$esc($TotalP)}','1','{$esc($TotalP)}','{$esc($ClienteOrigen)}',
                    '{$esc($NumeroRepo)}','{$esc($ImporteNetoP)}','{$esc($iva3P)}','{$esc($NumeroPedido)}','{$esc($Usuario)}','','{$esc($cobranzaCI)}',
                    '{$esc($rowO['id'])}','{$esc($NVentaWeb)}','{$esc($idPreVenta[$i])}','{$esc($not_invoice_ci)}')";

                $mysqli->query($sql_ci);
            }
        }

        //INGRESA EN TRANSCLIENTES
        $Fecha = date('Y-m-d');
        $CuitClienteA = $_SESSION['NCliente'];    //CUIT
        $TipoDeComprobante = 'Remito';
        $Compra = '0';
        $Haber = '0';
        $ClienteDestino = $_SESSION['NombreClienteDestino_t']; //NOMBRE CLIENTE
        $CuitDestino = $_SESSION['NClienteDestino_t'];
        $DomicilioDestino = $_SESSION['DomicilioDestino_t']; //Domicilio
        $LocalidadDestino = $_SESSION['LocalidadDestino_t']; //Ciudad
        $ProvinciaDestino = $_SESSION['ProvinciaDestino_t']; //Provincia Destino
        $SituacionFiscalDestino = $_SESSION['SituacionFiscalDestino_t']; //SituacionFiscal
        $IngBrutosDestino = '';
        $TelefonoDestino = $_SESSION['TelefonoDestino_t']; //Telefono
        $ClienteOrigen = $_SESSION['NombreClienteOrigen_t']; //Nombre Cliente Origen
        $DomicilioOrigen = $_SESSION['DomicilioEmisor_t']; //Domicilio
        $SituacionFiscalOrigen = $_SESSION['SituacionFiscalEmisor_t']; //SituacionFiscal
        $LocalidadOrigen = $_SESSION['LocalidadOrigen_t'];
        $ProvinciaOrigen = $_SESSION['ProvinciaOrigen_t']; //ProvinciaOrigen
        $IdOrigen = $_SESSION['idClienteOrigen_t']; //id
        $TelefonoOrigen = $_SESSION['TelefonoEmisor_t']; //Telefono
        $EntregaEn = 'Domicilio';
        $idClienteDestino = $_SESSION['idClienteDestino_t'];    //id
        $Kilometros = $_GET['kilometros'];

        if ($_SESSION['RetiroOrigen_t'] == 1) {
            $Retirado = 1;
        } else {
            $Retirado = 0;
        }

        $Cero = '0';

        // COMPRUEBO SI LA ENTREGA NECESITA REDESPACHO
        $sqlredespacho = $mysqli->query("SELECT * FROM Localidades WHERE Localidad='$_SESSION[LocalidadDestino_t]'");
        $datosql = $sqlredespacho->fetch_array(MYSQLI_ASSOC);
        if ($datosql['Web'] == 0) {
            $Redespacho = 0; //MODIFICAR A UNO PARA ACTIVAR REDESPACHO
        } else {
            $Redespacho = 0;
        }
        $Recorrido_Limpio = trim($recorrido[$i]);
        //BUSCO SI HAY RECORRIDOS ACTIVOS PARA CARGAR LOS DATOS
        $sqlLogistica = $mysqli->query("SELECT NombreChofer FROM Logistica WHERE Eliminado=0 AND Estado='Cargada' AND Recorrido='$Recorrido_Limpio'");
        $datoLogistica = $sqlLogistica->fetch_array(MYSQLI_ASSOC);
        $Transportista = $datoLogistica['NombreChofer'];

        if ($Total <> 0) {
            $CobrarCaddy = 1;
        } else {
            $CobrarCaddy = 0;
        }
        $Recorrido_Limpio = trim($recorrido[$i]);

        // Importe a facturar: sin las líneas not_invoice=1 (Cobranza Integrada de los clientes con
        // "Cobranza Integrada no factura", ver más arriba), igual que al recalcular el Debe en
        // Servicios/funciones.php, funciones_recorridos.php y abmventas.php.
        $sql_total_ventas = $mysqli->query("SELECT SUM(Total)as total_ventas FROM Ventas WHERE NumPedido='{$esc($NumeroPedido)}' AND Eliminado=0 AND IFNULL(not_invoice,0)=0");
        $dato_total_ventas = $sql_total_ventas->fetch_array(MYSQLI_ASSOC);
        $total_ventas = $dato_total_ventas['total_ventas'];
        $estado = 'En Origen';

        $IngresaTransaccion = "INSERT INTO
    TransClientes(Fecha,RazonSocial,Cuit,TipoDeComprobante,NumeroComprobante,CompraMercaderia,Debe,Haber,
    ClienteDestino,DocumentoDestino,DomicilioDestino,LocalidadDestino,SituacionFiscalDestino,IngBrutosDestino,TelefonoDestino,
    CodigoSeguimiento,NumeroVenta,Cantidad,DomicilioOrigen,SituacionFiscalOrigen,LocalidadOrigen,IngBrutosOrigen,TelefonoOrigen,
    FormaDePago,EntregaEn,Usuario,CodigoProveedor,Observaciones,Transportista,Recorrido,ProvinciaDestino,ProvinciaOrigen,
    idClienteOrigen,idClienteDestino,Retirado,Redespacho,Kilometros,CobrarEnvio,CobrarCaddy,ValorDeclarado,FechaEntrega,order_id,shipments_id,status,Wepoint_c,Estado,Origen)
    VALUES('{$esc($Fecha)}','{$esc($ClienteOrigen)}','{$esc($CuitClienteA)}',
    '{$esc($TipoDeComprobante)}','{$esc($NumeroRepo)}','{$esc($Compra)}','{$esc($total_ventas)}','{$esc($Haber)}','{$esc($ClienteDestino)}','{$esc($CuitDestino)}',
    '{$esc($DomicilioDestino)}','{$esc($LocalidadDestino)}','{$esc($SituacionFiscalDestino)}','{$esc($IngBrutosDestino)}','{$esc($TelefonoDestino)}',
    '{$esc($NumeroPedido)}','{$esc($NumeroRepo)}','{$esc($Cantidad)}','{$esc($DomicilioOrigen)}','{$esc($SituacionFiscalOrigen)}','{$esc($LocalidadOrigen)}',
    '{$esc($IdOrigen)}','{$esc($TelefonoOrigen)}','{$esc($FormaDePago)}','{$esc($EntregaEn)}','{$esc($Usuario)}','{$esc($CodigoProveedor)}','{$esc($Observaciones)}',
    '{$esc($Transportista)}','{$esc($Recorrido_Limpio)}','{$esc($ProvinciaDestino)}','{$esc($ProvinciaOrigen)}','{$esc($IdOrigen)}','{$esc($idClienteDestino)}','{$esc($Retirado)}',
    '{$esc($Redespacho)}','{$esc($Kilometros)}','{$esc($CobrarEnvio_label)}','{$esc($CobrarCaddy)}','{$esc($ValorDeclarado)}','{$esc($FechaEntrega)}','{$esc($order_id)}',
    '{$esc($shipments_id)}','{$esc($status)}','{$esc($wepoint_c)}','{$esc($estado)}','{$esc($origen)}')";

        $mysqli->query($IngresaTransaccion);

        //obtengo el id de transclientes
        $idTransClientes = $mysqli->insert_id;
        $pvEnCurso = null; // ya tiene guía: aunque falle lo que sigue, no se libera para no duplicarla

        // INGRESA MOVIMIENTO EN HOJA DE RUTA
        $Asignado = 'Unica Vez';
        $EstadoH = 'Abierto';
        $NOrden = $NumeroRepo;

        //DETECTO LA FECHA DE SALIDA Y EL NUMERO DE ORDEN DE LOGISTICA
        $sqlveorecabierto = $mysqli->query("SELECT Fecha,NumerodeOrden FROM Logistica WHERE Recorrido='$recorrido[$i]' AND Estado IN('Alta','Cargada') AND Eliminado=0");
        $datoveorecabierto = $sqlveorecabierto->fetch_array(MYSQLI_ASSOC);
        $FechaSalida = $datoveorecabierto['Fecha'];
        $NOrdenLogistica = $datoveorecabierto['NumerodeOrden'];

        $Pais = 'Argentina';
        $idCliente = $_SESSION['idClienteDestino_t'];

        if ($_SESSION['OrdenCliente_t'] == '0') {
            $sql = $mysqli->query("SELECT MAX(Posicion)as Posicion FROM HojaDeRuta WHERE Recorrido='$recorrido[$i]' AND Estado='Abierto'");
            $Dato = $sql->fetch_array(MYSQLI_ASSOC);
            // FIX (2026-09-22): mismo root cause que el bug de HojaDeRuta
            // faltante en colectas (ver Ventas/Procesos/php/colecta.php) -
            // MAX(Posicion) da NULL cuando el recorrido arranca sin ninguna
            // fila "Abierto" (primer pedido del día para esa ruta), y
            // trim(null)+1 tira TypeError en PHP8 ("Unsupported operand
            // types: string + int") - la request moría ACÁ, antes del
            // INSERT de HojaDeRuta, sin ningún aviso. intval() lo soluciona
            // de raíz (intval(null) = 0).
            $Orden = intval($Dato['Posicion']) + 1;
        } else {
            $Orden = $_SESSION['OrdenCliente_t'];
        }

        try {

        $Ingresahojaderuta = $mysqli->query("INSERT IGNORE INTO `HojaDeRuta`(
    `Fecha`,
    `Recorrido`,
    `Localizacion`,
    `Ciudad`,
    `Provincia`,
    `Pais`,
    `Cliente`,
    `Titulo`,
    `Observaciones`,
    `Usuario`,
    `Asignado`,
    `Estado`,
    `NumerodeOrden`,
    `Seguimiento`,
    `idCliente`,
    `Posicion`,
    `Celular`,
    `NumeroRepo`,
    `ImporteCobranza`,`idTransClientes`) VALUES ('{$esc($Fecha)}','{$esc($Recorrido_Limpio)}','{$esc($DomicilioDestino)}','{$esc($LocalidadDestino)}','{$esc($ProvinciaDestino)}','{$esc($Pais)}',
    '{$esc($ClienteDestino)}','{$esc($TipoDeComprobante)}','{$esc($Observaciones)}','{$esc($Usuario)}','{$esc($Asignado)}','{$esc($EstadoH)}','{$esc($NOrdenLogistica)}',
    '{$esc($NumeroPedido)}','{$esc($idCliente)}','{$esc($Orden)}','{$esc($TelefonoDestino)}','{$esc($NOrden)}','{$esc($CobrarEnvio)}',{$idTransClientes})");


        //INGRESA EN ROADMAP

        $IngresaRoadmap = $mysqli->query("INSERT IGNORE INTO `Roadmap`(
            `Fecha`,
            `Recorrido`,
            `Localizacion`,
            `Ciudad`,
            `Provincia`,
            `Pais`,
            `Cliente`,
            `Titulo`,
            `Observaciones`,
            `Usuario`,
            `Asignado`,
            `Estado`,
            `NumerodeOrden`,
            `Seguimiento`,
            `idCliente`,
            `Posicion`,
            `Celular`,
            `NumeroRepo`,
            `ImporteCobranza`,`idTransClientes`)VALUES ('{$esc($FechaEntrega)}','{$esc($Recorrido_Limpio)}','{$esc($DomicilioDestino)}','{$esc($LocalidadDestino)}','{$esc($ProvinciaDestino)}','{$esc($Pais)}',
            '{$esc($ClienteDestino)}','{$esc($TipoDeComprobante)}','{$esc($Observaciones)}','{$esc($Usuario)}','{$esc($Asignado)}','{$esc($EstadoH)}','{$esc($NOrdenLogistica)}',
            '{$esc($NumeroPedido)}','{$esc($idCliente)}','{$esc($Orden)}','{$esc($TelefonoDestino)}','{$esc($NOrden)}','{$esc($CobrarEnvio)}',{$idTransClientes})");

        } catch (\Throwable $e) {
            // FIX (2026-09-22): mysqli en modo estricto (default desde PHP
            // 8.1, nunca configurado distinto en Conexioni.php) tira
            // excepcion en vez de devolver false ante un error de query -
            // sin este try/catch, cualquier error acá mataba la request
            // entera (500 en blanco) sin loguear ni avisar nada, dejando el
            // pedido a medio crear. Se loguea en la misma tabla que usa
            // colecta.php para este tipo de fallas.
            error_log('AgregarRepoVentaWeb.php: excepcion insertando HojaDeRuta/Roadmap para idTransClientes='
                . (isset($idTransClientes) ? $idTransClientes : '?') . ', Recorrido=' . $recorrido[$i] . ': ' . $e->getMessage());
            try {
                $stmt = $mysqli->prepare("INSERT INTO ErroresColecta (idTransClientes, Recorrido, Paso, MysqlErrno, MysqlError) VALUES (?,?,?,?,?)");
                if ($stmt) {
                    $idTCLog = isset($idTransClientes) ? intval($idTransClientes) : null;
                    $recorridoLog = intval($recorrido[$i]);
                    $paso = 'AgregarRepoVentaWeb';
                    $mysqlErrno = ($e instanceof \mysqli_sql_exception) ? $e->getCode() : null;
                    $mensajeError = $e->getMessage();
                    $stmt->bind_param('iisis', $idTCLog, $recorridoLog, $paso, $mysqlErrno, $mensajeError);
                    $stmt->execute();
                    $stmt->close();
                }
            } catch (\Throwable $e2) {
                error_log('AgregarRepoVentaWeb.php: no se pudo loguear en ErroresColecta: ' . $e2->getMessage());
            }
        }


        //INGRESA EN SEGUIMIENTO
        $Fecha = date("Y-m-d");
        $Hora = date("H:i");

        $Sucursal = $_SESSION['Sucursal'];
        $Estado = 'En Origen';
        $ObsSeg = textoOrigenEnvio($origen);
        $sqlSeg = "INSERT IGNORE INTO Seguimiento(Fecha,Hora,Usuario,Sucursal,CodigoSeguimiento,Observaciones,Entregado,Estado,Retirado,idTransClientes,Recorrido,status)
        VALUES('{$esc($Fecha)}','{$esc($Hora)}','{$esc($Usuario)}','{$esc($Sucursal)}','{$esc($NumeroPedido)}','{$esc($ObsSeg)}','{$esc($Entregado)}','{$esc($Estado)}','{$esc($Retirado)}','{$esc($idTransClientes)}','{$esc($Recorrido_Limpio)}','{$esc($status)}')";
        $mysqli->query($sqlSeg);
        $Cargado = $mysqli->query("UPDATE IGNORE PreVenta SET Cargado=1 WHERE id='$idPreVenta[$i]'");



        //WEBHOOK
        //DATOS
        $Fecha = date("Y-m-d");
        $Hora = date("H:i");
        $state = $Estado;
        $CodigoSeguimiento = $NumeroPedido;
        $sql = $mysqli->query("SELECT ingBrutosOrigen,idClienteDestino,CodigoProveedor FROM TransClientes WHERE CodigoSeguimiento='$CodigoSeguimiento'");
        $idCliente = $sql->fetch_array(MYSQLI_ASSOC);
        $idClienteOrigen = $idCliente['ingBrutosOrigen'];
        $idClienteDestino = $idCliente['idClienteDestino'];

        if ($idCliente['CodigoProveedor'] <> '') {

            $codigo = $idCliente['CodigoProveedor'];
            //CLIENTE ORIGEN
            $sql = $mysqli->query("SELECT Webhook FROM Clientes WHERE id='$idClienteOrigen'");
            $Webhook = $sql->fetch_array(MYSQLI_ASSOC);

            if ($Webhook['Webhook'] == 1) {

                // //BUSCO EL LOS DATOS DE CONEXION AL WEBHOOK
                $sql = $mysqli->query("SELECT * FROM Webhook WHERE idCliente='$idClienteOrigen'");
                if ($sql_webhook = $sql->fetch_array(MYSQLI_ASSOC)) {
                    $Servidor = $sql_webhook['Endpoint'];
                    $Token = $sql_webhook['Token'];

                    $newstatedate = $Fecha . 'T' . $Hora;

                    $curl = curl_init();

                    curl_setopt_array($curl, array(
                        CURLOPT_URL => $Servidor,
                        CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_ENCODING => '',
                        CURLOPT_MAXREDIRS => 10,
                        CURLOPT_TIMEOUT => 0,
                        CURLOPT_FOLLOWLOCATION => true,
                        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
                        CURLOPT_CUSTOMREQUEST => 'POST',
                        CURLOPT_POSTFIELDS => '{
                        "new_state": "' . $state . '", 
                        "new_state_date": "' . $newstatedate . '", 
                        "package_code": "' . $codigo . '" 
                        }',
                        CURLOPT_HTTPHEADER => array(
                            'x-clicoh-token: ' . $Token . '',
                            'Content-Type: application/json'
                        ),
                    ));

                    $response = curl_exec($curl);

                    // Comprueba el código de estado HTTP
                    if (!curl_errno($curl)) {
                        switch ($http_code = curl_getinfo($curl, CURLINFO_HTTP_CODE)) {
                            case 200:
                                $Response = 200; # OK
                                // break;
                            default:
                                $Response = $http_code;
                                // echo 'Unexpected HTTP code: ', $http_code, "\n";
                        }
                    }

                    curl_close($curl);

                    $postfields = $state . ' ' . $newstatedate . ' ' . $codigo;

                    $sql = $mysqli->query("INSERT INTO `Webhook_notifications`(`idCliente`, `idCaddy`, `idProveedor`, `Servidor`, `State`, `Estado`, `Fecha`, `Hora`, `User`, `Response`) VALUES 
    ('{$esc($idClienteOrigen)}','{$esc($CodigoSeguimiento)}','{$esc($codigo)}','{$esc($Servidor)}','{$esc($postfields)}','{$esc($state)}','{$esc($Fecha)}','{$esc($Hora)}','{$esc($_SESSION['Usuario'])}','{$esc($Response)}')");
                }
            }
            //end if Cliente Origen

            //CLIENTE DESTINO
            $sql = $mysqli->query("SELECT Webhook FROM Clientes WHERE id='$idClienteDestino'");
            $Webhook = $sql->fetch_array(MYSQLI_ASSOC);
            if ($Webhook['Webhook'] == 1) {
                //BUSCO EL LOS DATOS DE CONEXION AL WEBHOOK

                $sql = $mysqli->query("SELECT * FROM Webhook WHERE idCliente='$idClienteDestino'");
                if ($sql_webhook = $sql->fetch_array(MYSQLI_ASSOC)) {
                    $Servidor = $sql_webhook['Endpoint'];
                    $Token = $sql_webhook['Token'];
                    $newstatedate = $Fecha . 'T' . $Hora;

                    $curl = curl_init();
                    curl_setopt_array($curl, array(
                        CURLOPT_URL => 'https://sandbox-api.clicoh.com/api/v1/caddy/webhook/',
                        CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_ENCODING => '',
                        CURLOPT_MAXREDIRS => 10,
                        CURLOPT_TIMEOUT => 0,
                        CURLOPT_FOLLOWLOCATION => true,
                        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
                        CURLOPT_CUSTOMREQUEST => 'POST',
                        CURLOPT_POSTFIELDS => '{
                        "new_state": "' . $newstate . '", 
                        "new_state_date": "' . $newstatedate . '", 
                        "package_code": "' . $codigo . '" 
                    }',
                        CURLOPT_HTTPHEADER => array(
                            'x-clicoh-token: ' . $Token . '',
                            'Content-Type: application/json'
                        ),
                    ));

                    $response = curl_exec($curl);
                    // Comprueba el código de estado HTTP
                    if (!curl_errno($curl)) {
                        switch ($http_code = curl_getinfo($curl, CURLINFO_HTTP_CODE)) {
                            case 200:
                                $Response = 200; # OK
                                // break;
                            default:
                                $Response = $http_code;
                                // echo 'Unexpected HTTP code: ', $http_code, "\n";
                        }
                    }

                    curl_close($curl);

                    $postfields = $state . ' ' . $newstatedate . ' ' . $codigo;

                    $sql = $mysqli->query("INSERT IGNORE INTO `Webhook_notifications`(`idCliente`, `idCaddy`, `idProveedor`, `Servidor`, `State`, `Estado`, `Fecha`, `Hora`, `User`, `Response`) VALUES 
        ('{$esc($idClienteOrigen)}','{$esc($CodigoSeguimiento)}','{$esc($codigo)}','{$esc($Servidor)}','{$esc($postfields)}','{$esc($state)}','{$esc($Fecha)}','{$esc($Hora)}','{$esc($_SESSION['Usuario'])}','{$esc($Response)}')");
                }
            }
            //end if Cliente Destino
        }
        //END CODIGO PROVEEDOR

        //INGRESA EN CTAS CTES
        $TipoDeComprobante = 'Servicios de Logistica';
        if ($FormaDePago == 'Origen') {
            $IngresaCtasctes = "INSERT IGNORE INTO Ctasctes(Fecha,NumeroVenta,RazonSocial,Cuit,Debe,Haber,Usuario,TipoDeComprobante,idCliente,idTransClientes)VALUES
            ('{$esc($Fecha)}','{$esc($NumeroRepo)}','{$esc($_SESSION['NombreClienteOrigen_t'])}','{$esc($CuitClienteA)}','{$esc($total_ventas)}','{$esc($Cero)}','{$esc($Usuario)}','{$esc($TipoDeComprobante)}',
        '{$esc($_SESSION['idClienteOrigen_t'])}','{$esc($idTransClientes)}')";
        } elseif ($FormaDePago == 'Destino') {
            $IngresaCtasctes = "INSERT IGNORE INTO Ctasctes(Fecha,NumeroVenta,RazonSocial,Cuit,Debe,Haber,Usuario,TipoDeComprobante,idCliente,idTransClientes)VALUES
		('{$esc($Fecha)}','{$esc($NumeroRepo)}','{$esc($ClienteDestino)}','{$esc($CuitDestino)}','{$esc($total_ventas)}','{$esc($Cero)}','{$esc($Usuario)}','{$esc($TipoDeComprobante)}',
    '{$esc($_SESSION['idClienteDestino_t'])}','{$esc($idTransClientes)}')";
        }

        if ($Total != 0) {
            $mysqli->query($IngresaCtasctes);
        }
    }

    //VERIFICO SI LA PREVENTA VIENE DE LA API DE TIENDA NUBE
    if (isset($DatosPreVenta, $CodigoSeguimiento) && $DatosPreVenta["TipoDeComprobante"] === 'API_TIENDANUBE') {

        include_once "../TiendaNube/api_tn.php";

        $OrderId_tn = $DatosPreVenta["NumeroComprobante"];
        $idCliente_tn = $DatosPreVenta["NCliente"];

        fulfill($idCliente_tn, $OrderId_tn, $CodigoSeguimiento);
    }
}

//PONE LAS REPOSICIONES EN 1 TERMINADO   
$Termina = "UPDATE Ventas SET terminado=1 WHERE NumeroRepo='$NumeroRepo'";
$mysqli->query($Termina);
$NumeroRepo = '';
$Comentario = '';
unset($_SESSION['NumeroPedido']);
unset($_SESSION['NCliente']);
unset($_SESSION['NClienteDestino_t']);


// header("location:Pendientes.php");