<?php
session_start();
require_once 'conexion.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit();
}

$ip = $_GET['ip'] ?? '';
$port = $_GET['port'] ?? 8728;
$user = $_GET['user'] ?? '';
$pass = $_GET['pass'] ?? '';

if ($ip && $user && $pass) {
    try {
        // Verificar si ya existe
        $stmt = $conn->prepare("SELECT id FROM mikrotiks WHERE ip_address = ?");
        $stmt->execute([$ip]);

        if ($stmt->fetch()) {
            // Actualizar
            $stmt = $conn->prepare("UPDATE mikrotiks SET username = ?, password = ?, api_port = ?, estado = 1 WHERE ip_address = ?");
            $stmt->execute([$user, $pass, $port, $ip]);
            $mensaje = "Configuración actualizada correctamente";
        } else {
            // Insertar nueva
            $stmt = $conn->prepare("INSERT INTO mikrotiks (nombre, ip_address, api_port, username, password, estado) VALUES (?, ?, ?, ?, ?, 1)");
            $stmt->execute(["MikroTik " . $ip, $ip, $port, $user, $pass]);
            $mensaje = "Configuración guardada correctamente";
        }

        header("Location: dashboard.php?success=" . urlencode($mensaje));
        exit();

    } catch (PDOException $e) {
        header("Location: test_mikrotik.php?error=" . urlencode("Error guardando: " . $e->getMessage()));
        exit();
    }
} else {
    header("Location: test_mikrotik.php?error=" . urlencode("Faltan datos"));
    exit();
}
?>