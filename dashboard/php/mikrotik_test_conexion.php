<?php
session_start();
require_once 'conexion.php';
require_once 'routeros_api.class.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit();
}

$id = $_GET['id'] ?? 0;

// Obtener datos del MikroTik
$stmt = $conn->prepare("SELECT * FROM mikrotiks WHERE id = ?");
$stmt->execute([$id]);
$mikrotik = $stmt->fetch();

if (!$mikrotik) {
    header('Location: mikrotiks_lista.php');
    exit();
}

// Probar conexión
$API = new RouterosAPI();
$API->debug = false;
$API->port = $mikrotik['api_port'];
$API->timeout = 5;

if ($API->connect($mikrotik['ip_address'], $mikrotik['username'], $mikrotik['password'])) {
    $_SESSION['mensaje'] = "✅ Conexión exitosa a {$mikrotik['nombre']}";
    $_SESSION['tipo_mensaje'] = 'success';
    $API->disconnect();
} else {
    $_SESSION['mensaje'] = "❌ Error de conexión a {$mikrotik['nombre']}. Verifica que el MikroTik esté accesible.";
    $_SESSION['tipo_mensaje'] = 'error';
}

header('Location: mikrotiks_lista.php');
exit();
?>