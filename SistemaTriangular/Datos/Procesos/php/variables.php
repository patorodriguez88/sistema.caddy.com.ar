<?php
// Datos → Variables: parámetros generales del sistema (tabla Variables). Solo se editan Valor y
// Observaciones; el Nombre lo usa el código para leerla, así que no se cambia ni se crean desde acá
// (las nuevas entran por migración). Queda quién la cambió por última vez (Usuario + TimeStamp).
include_once "../../../Conexion/Conexioni.php";
require_once __DIR__ . '/../../../Menu/php/permisos_menu.php';
date_default_timezone_set('America/Argentina/Cordoba');
header('Content-Type: application/json; charset=utf-8');

function varOut(array $r): void
{
    echo json_encode($r);
    exit;
}

if (!tieneMenuPermiso('Datos', 'Variables')) {
    http_response_code(403);
    varOut(['ok' => false, 'error' => 'No tenés permiso para ver las variables.']);
}

$accion = $_POST['accion'] ?? '';

if ($accion === 'listar') {
    $res = $mysqli->query("SELECT id, Nombre, Valor, Observaciones, TimeStamp, Usuario FROM Variables ORDER BY Nombre");
    varOut(['ok' => true, 'data' => $res->fetch_all(MYSQLI_ASSOC)]);
}

if ($accion === 'guardar') {
    $id = intval($_POST['id'] ?? 0);
    $valorTxt = str_replace(',', '.', trim((string) ($_POST['valor'] ?? '')));
    $obs = trim((string) ($_POST['observaciones'] ?? ''));

    if ($id <= 0) varOut(['ok' => false, 'error' => 'Variable inválida.']);
    if ($valorTxt === '' || !is_numeric($valorTxt)) varOut(['ok' => false, 'error' => 'El valor tiene que ser un número.']);
    $valor = (float) $valorTxt;
    if ($valor < 0) varOut(['ok' => false, 'error' => 'El valor no puede ser negativo.']);
    if ($valor >= 100000000) varOut(['ok' => false, 'error' => 'El valor tiene que ser menor a 100.000.000.']); // double(10,2)
    if (mb_strlen($obs) > 500) varOut(['ok' => false, 'error' => 'Las observaciones son muy largas.']);

    $usuario = mb_substr((string) ($_SESSION['Usuario'] ?? ''), 0, 15); // Usuario es char(15)
    $stmt = $mysqli->prepare("UPDATE Variables SET Valor = ?, Observaciones = ?, Usuario = ? WHERE id = ? LIMIT 1");
    $stmt->bind_param('dssi', $valor, $obs, $usuario, $id);
    $stmt->execute();
    $stmt->close();
    varOut(['ok' => true]);
}

varOut(['ok' => false, 'error' => 'Acción desconocida.']);
