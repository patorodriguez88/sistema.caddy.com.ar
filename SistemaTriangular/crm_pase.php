<?php
// Botón "CRM" del menú: el CRM vive en su propio dominio (repo crm-caddy) y no ve la sesión del sistema.
// Se genera un pase al azar de un solo uso que vence en 60 segundos; en la base (crm_pases) queda solo su
// SHA-256. El CRM lo canjea en /entrar.php y abre su propia sesión, sin pedir la contraseña de nuevo.
require_once __DIR__ . '/Conexion/Conexioni.php'; // exige sesión iniciada en el sistema
require_once __DIR__ . '/Menu/php/permisos_menu.php';

$idUsuario = (int) ($_SESSION['idusuario'] ?? 0);
if ($idUsuario <= 0 || !nivelPuedeEntrarAlSistema($_SESSION['Nivel'] ?? null)) {
    http_response_code(403);
    exit('Sin acceso.');
}

$host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
$crm = match (true) {
    ($_SERVER['SERVER_NAME'] ?? '') === 'localhost' => 'http://localhost/sistema.caddy.com.ar/crm',
    str_contains($host, 'sandbox') => 'https://sandbox.crm.caddy.com.ar',
    default => 'https://crm.caddy.com.ar',
};

// Si el dominio del CRM todavía no existe (producción, hasta que se cree crm.caddy.com.ar en el hosting),
// se avisa en vez de mandar al navegador a una página que no carga.
$hostCrm = (string) parse_url($crm, PHP_URL_HOST);
if ($hostCrm !== 'localhost' && gethostbyname($hostCrm) === $hostCrm) {
    header('Content-Type: text/html; charset=utf-8');
    exit('<!doctype html><meta charset="utf-8"><title>Caddy CRM</title><div style="font-family:system-ui,sans-serif;max-width:520px;margin:80px auto;padding:24px;border:1px solid #e3e6ef;border-radius:12px">'
        . '<h3 style="margin-top:0">Caddy CRM todavía no está publicado</h3><p>El CRM de este entorno (' . htmlspecialchars($hostCrm) . ') todavía no está disponible. Avisale a sistemas.</p>'
        . '<p><a href="/SistemaTriangular/Inicio/Cpanel.php">Volver al Panel de Control</a></p></div>');
}

$pase = bin2hex(random_bytes(32));
$hash = hash('sha256', $pase);
try {
    $mysqli->query("DELETE FROM crm_pases WHERE Expira < NOW() - INTERVAL 1 DAY"); // limpieza
    $st = $mysqli->prepare("INSERT INTO crm_pases (Hash, idUsuario, Expira) VALUES (?, ?, NOW() + INTERVAL 60 SECOND)");
    $st->bind_param('si', $hash, $idUsuario);
    $st->execute();
    $st->close();
} catch (Throwable $e) {
    error_log('crm_pase.php: ' . $e->getMessage());
    header('Location: ' . $crm . '/login.php');
    exit;
}
// A qué pantalla del CRM ir (ej. la ficha de un cliente desde el Tablero): solo rutas internas del CRM.
$volver = (string) ($_GET['volver'] ?? '');
$volver = preg_match('#^/[A-Za-z0-9_./?=&%-]*$#', $volver) && !str_starts_with($volver, '//') ? $volver : '';

// Modo claro/oscuro elegido en el sistema (lo agrega Menu/js/funciones.js al link): el CRM arranca igual.
$tema = in_array($_GET['tema'] ?? '', ['light', 'dark'], true) ? $_GET['tema'] : '';

header('Cache-Control: no-store');
header('Location: ' . $crm . '/entrar.php?pase=' . $pase . ($volver !== '' ? '&volver=' . urlencode($volver) : '') . ($tema !== '' ? '&tema=' . $tema : ''));
