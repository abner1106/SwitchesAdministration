<?php
session_start();
require_once 'conexion.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: php/login.php');
    exit;
    exit();
}

$id = $_GET['id'] ?? 0;

if ($id) {
    try {
        $stmt = $conn->prepare("DELETE FROM mikrotiks WHERE id = ?");
        $stmt->execute([$id]);

        // Guardar mensaje en sesión para mostrarlo en la lista
        $_SESSION['mensaje'] = "✅ MikroTik eliminado correctamente";
        $_SESSION['tipo_mensaje'] = 'success';
    } catch (PDOException $e) {
        $_SESSION['mensaje'] = "❌ Error al eliminar: " . $e->getMessage();
        $_SESSION['tipo_mensaje'] = 'error';
    }
}

header('Location: mikrotiks_lista.php');
exit();
?>