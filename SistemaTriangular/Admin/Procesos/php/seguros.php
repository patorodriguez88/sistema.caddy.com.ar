<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
include_once "../../../Conexion/Conexioni.php";
require_once __DIR__ . '/seguros_calculo.php';
date_default_timezone_set('America/Argentina/Cordoba');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    switch ($_POST['accion'] ?? '') {
        case 'cargar_clientes':
            cargarClientes();
            break;
        case 'datos_seguros':
            datosSeguros();
            break;
    }
}

function cargarClientes()
{
    global $mysqli;
    $sql = "SELECT id, nombrecliente, sure, sure_min, sure_perc
            FROM Clientes
            WHERE Eliminado = 0
            ORDER BY nombrecliente";
    $result = $mysqli->query($sql);
    $clientes = [];
    while ($row = $result->fetch_assoc()) {
        $clientes[] = $row;
    }
    echo json_encode(['success' => 1, 'data' => $clientes]);
}

function datosSeguros()
{
    global $mysqli;

    $desde     = (string) ($_POST['desde'] ?? date('Y-m-01'));
    $hasta     = (string) ($_POST['hasta'] ?? date('Y-m-t'));
    $clienteId = isset($_POST['cliente']) && $_POST['cliente'] !== '' ? (int) $_POST['cliente'] : null;
    $excluidos = isset($_POST['excluidos']) && is_array($_POST['excluidos'])
                 ? array_map('intval', $_POST['excluidos'])
                 : [];

    echo json_encode(['success' => 1] + seguroCalcular($mysqli, $desde, $hasta, $clienteId, $excluidos));
}
