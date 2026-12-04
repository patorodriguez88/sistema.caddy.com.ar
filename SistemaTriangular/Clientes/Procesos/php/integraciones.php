<?php
include_once "../../../Conexion/Conexioni.php";
date_default_timezone_set('America/Argentina/Cordoba');
header('Content-Type: application/json; charset=utf-8');

// Claves de integración del cliente (ficha → Integraciones).
//
// Sirven para que otro sistema (WePoint) cree envíos a nombre del cliente con la API de Caddy sin que
// el cliente tenga que crear usuario y contraseña. Son tokens de la API (usuarios_token) con estas reglas:
//  - se muestran UNA sola vez al generarlas; en la base queda solo el SHA-256 (TokenHash) y el prefijo;
//  - cuelgan de un usuario técnico del cliente (NIVEL=5, ACTIVO=0: no entra a plataforma ni al sistema);
//  - no vencen; se revocan desde la ficha (Estado='Revocado') sin tocar las otras claves ni los accesos web;
//  - queda registrado quién la generó y quién del cliente lo autorizó (los envíos se le facturan a él).
// La API las valida en clases/token.class.php (Token::condicion).

const NIVEL_INTEGRACION = 5;

function responder(array $datos): void
{
  echo json_encode($datos);
  exit;
}

$operador = (string) ($_SESSION['Usuario'] ?? '');

if (isset($_POST['ListarClavesIntegracion'])) {
  $idCliente = intval($_POST['id'] ?? 0);
  if ($idCliente <= 0) responder(['data' => []]);

  $stmt = $mysqli->prepare("SELECT TokenId, Nombre, Prefijo, Estado, Fecha, CreadoPor, AutorizadoPor, UltimoUso, FechaRevocado, RevocadoPor
                            FROM usuarios_token WHERE idCliente=? AND TokenHash IS NOT NULL ORDER BY Estado='Activo' DESC, TokenId DESC");
  $stmt->bind_param("i", $idCliente);
  $stmt->execute();
  $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
  $stmt->close();
  responder(['data' => $rows]);
}

// Estado de Tienda Nube del cliente (solo lectura). Lo que se guarda en Clientes:
//  - user_id_tn: id de la tienda (queda aunque desinstalen, hasta store/redact);
//  - token_tiendanube: lo graba la plataforma al instalar la app; app/uninstalled lo borra;
//  - carrier_id_tn: el medio de envío "Caddy" creado en la tienda (sin él, el checkout no nos cotiza).
// La actividad real sale de Cotizaciones (Observaciones='Tienda Nube') y PreVenta (API_TIENDANUBE).
if (isset($_POST['EstadoTiendaNube'])) {
  $idCliente = intval($_POST['id'] ?? 0);
  if ($idCliente <= 0) responder(['estado' => 'no_conectada']);

  $stmt = $mysqli->prepare("SELECT user_id_tn, carrier_id_tn, FechaConexionTN,
                                   IFNULL(token_tiendanube, '') <> '' AS tiene_token
                            FROM Clientes WHERE id = ? LIMIT 1");
  $stmt->bind_param("i", $idCliente);
  $stmt->execute();
  $c = $stmt->get_result()->fetch_assoc();
  $stmt->close();

  $tienda = trim((string) ($c['user_id_tn'] ?? ''));
  if (!$c || $tienda === '' || $tienda === '0') responder(['estado' => 'no_conectada']);

  $tieneToken = (int) $c['tiene_token'] === 1;
  $tieneCarrier = (int) ($c['carrier_id_tn'] ?? 0) > 0;
  $estado = $tieneToken && $tieneCarrier ? 'conectada' : ($tieneToken ? 'sin_carrier' : 'desinstalada');

  $stmt = $mysqli->prepare("SELECT MAX(Fecha) AS ultima, SUM(Fecha >= CURDATE() - INTERVAL 30 DAY) AS ult30
                            FROM Cotizaciones WHERE NCliente = ? AND Observaciones = 'Tienda Nube'");
  $stmt->bind_param("i", $idCliente);
  $stmt->execute();
  $cot = $stmt->get_result()->fetch_assoc();
  $stmt->close();

  $stmt = $mysqli->prepare("SELECT MAX(Fecha) AS ultimo, SUM(Fecha >= CURDATE() - INTERVAL 30 DAY) AS ult30
                            FROM PreVenta WHERE NCliente = ? AND TipoDeComprobante = 'API_TIENDANUBE' AND Eliminado = 0");
  $stmt->bind_param("i", $idCliente);
  $stmt->execute();
  $ped = $stmt->get_result()->fetch_assoc();
  $stmt->close();

  responder([
    'estado'            => $estado,
    'tienda'            => $tienda,
    'carrier'           => $tieneCarrier ? (string) $c['carrier_id_tn'] : null,
    'conectada_desde'   => $c['FechaConexionTN'],
    'ultima_cotizacion' => $cot['ultima'] ?? null,
    'cotizaciones_30d'  => (int) ($cot['ult30'] ?? 0),
    'ultimo_pedido'     => $ped['ultimo'] ?? null,
    'pedidos_30d'       => (int) ($ped['ult30'] ?? 0),
  ]);
}

if (isset($_POST['CrearClaveIntegracion'])) {
  $idCliente = intval($_POST['id'] ?? 0);
  $nombre = trim((string) ($_POST['nombre'] ?? ''));
  $autorizado = trim((string) ($_POST['autorizado_por'] ?? ''));

  if ($idCliente <= 0) responder(['success' => 0, 'error' => 'Cliente inválido.']);
  if ($nombre === '' || mb_strlen($nombre) > 60) responder(['success' => 0, 'error' => 'Poné para qué es la clave (por ejemplo WePoint).']);
  if ($autorizado === '' || mb_strlen($autorizado) > 120) responder(['success' => 0, 'error' => 'Poné quién del cliente pidió o autorizó la integración.']);

  $stmt = $mysqli->prepare("SELECT id, nombrecliente FROM Clientes WHERE id=? AND Eliminado=0 LIMIT 1");
  $stmt->bind_param("i", $idCliente);
  $stmt->execute();
  $cliente = $stmt->get_result()->fetch_assoc();
  $stmt->close();
  if (!$cliente) responder(['success' => 0, 'error' => 'El cliente no existe o está eliminado.']);

  // Usuario técnico del cliente: uno solo por cliente, compartido por todas sus claves.
  $usuarioTecnico = 'integracion.' . $idCliente;
  $stmt = $mysqli->prepare("SELECT id FROM usuarios WHERE Usuario=? AND NIVEL=? AND NdeCliente=? LIMIT 1");
  $nivel = NIVEL_INTEGRACION;
  $stmt->bind_param("sii", $usuarioTecnico, $nivel, $idCliente);
  $stmt->execute();
  $idUsuario = (int) ($stmt->get_result()->fetch_assoc()['id'] ?? 0);
  $stmt->close();

  $mysqli->begin_transaction();
  try {
    if ($idUsuario === 0) {
      // Contraseña al azar que nadie conoce y ACTIVO=0: con este usuario no se puede iniciar sesión.
      $passwordInutil = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
      $nombreUsuario = mb_substr('Integraciones ' . $cliente['nombrecliente'], 0, 40);
      $gidAsanaVacio = ''; // NOT NULL sin default
      $stmt = $mysqli->prepare("INSERT INTO usuarios (Nombre, Usuario, PASSWORD, NIVEL, ACTIVO, Estado, NdeCliente, gid_asana)
                                VALUES (?, ?, ?, ?, 0, 'Integracion', ?, ?)");
      $stmt->bind_param("sssiis", $nombreUsuario, $usuarioTecnico, $passwordInutil, $nivel, $idCliente, $gidAsanaVacio);
      $stmt->execute();
      $idUsuario = (int) $mysqli->insert_id;
      $stmt->close();
    }

    // cdy_ + 48 hex (192 bits). El prefijo fijo hace que se reconozca si aparece pegada en algún lado.
    $clave = 'cdy_' . bin2hex(random_bytes(24));
    $hash = hash('sha256', $clave);
    $prefijo = substr($clave, 0, 10);
    $ahora = date('Y-m-d H:i:s');

    $stmt = $mysqli->prepare("INSERT INTO usuarios_token (UsuarioId, Token, TokenHash, Estado, Fecha, Nombre, Prefijo, idCliente, CreadoPor, AutorizadoPor)
                              VALUES (?, NULL, ?, 'Activo', ?, ?, ?, ?, ?, ?)");
    $idUsuarioTxt = (string) $idUsuario; // UsuarioId es varchar
    $stmt->bind_param("sssssiss", $idUsuarioTxt, $hash, $ahora, $nombre, $prefijo, $idCliente, $operador, $autorizado);
    $stmt->execute();
    $stmt->close();
    $mysqli->commit();
  } catch (Throwable $e) {
    $mysqli->rollback();
    responder(['success' => 0, 'error' => 'No se pudo generar la clave: ' . $e->getMessage()]);
  }

  responder(['success' => 1, 'clave' => $clave]);
}

if (isset($_POST['RevocarClaveIntegracion'])) {
  $idCliente = intval($_POST['id'] ?? 0);
  $tokenId = intval($_POST['token_id'] ?? 0);
  if ($idCliente <= 0 || $tokenId <= 0) responder(['success' => 0, 'error' => 'Faltan datos.']);

  $ahora = date('Y-m-d H:i:s');
  $stmt = $mysqli->prepare("UPDATE usuarios_token SET Estado='Revocado', FechaRevocado=?, RevocadoPor=?
                            WHERE TokenId=? AND idCliente=? AND TokenHash IS NOT NULL AND Estado='Activo' LIMIT 1");
  $stmt->bind_param("ssii", $ahora, $operador, $tokenId, $idCliente);
  $stmt->execute();
  $ok = $stmt->affected_rows === 1;
  $stmt->close();

  responder($ok ? ['success' => 1] : ['success' => 0, 'error' => 'La clave no existe o ya estaba revocada.']);
}

responder(['success' => 0, 'error' => 'Acción desconocida.']);
