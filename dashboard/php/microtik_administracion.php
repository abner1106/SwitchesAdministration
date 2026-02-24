<?php
session_start();
require_once 'conexion.php';
require_once 'routeros_api.class.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit();
}

$mensaje = '';
$error = '';

// Procesar formulario de conexión
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ip = $_POST['ip'] ?? '';
    $user = $_POST['username'] ?? '';
    $pass = $_POST['password'] ?? '';
    $port = $_POST['port'] ?? 8728;
    $nombre = $_POST['nombre'] ?? 'MikroTik Principal';

    // Probar conexión
    $API = new RouterosAPI();
    $API->debug = false;
    $API->port = $port;

    if ($API->connect($ip, $user, $pass)) {
        // Conexión exitosa - guardar en BD
        try {
            $stmt = $conn->prepare("INSERT INTO mikrotiks (nombre, ip_address, api_port, username, password, estado) 
                                    VALUES (?, ?, ?, ?, ?, 1)");
            $stmt->execute([$nombre, $ip, $port, $user, $pass]);
            $mensaje = "✅ Conexión exitosa con MikroTik";
        } catch (PDOException $e) {
            $error = "Error guardando configuración: " . $e->getMessage();
        }
        $API->disconnect();
    } else {
        $error = "❌ No se pudo conectar a MikroTik. Verifica: IP, usuario, contraseña y que el API esté habilitado";
    }
}

// Obtener MikroTiks configurados
$mikrotiks = [];
try {
    $stmt = $conn->query("SELECT * FROM mikrotiks WHERE estado = 1");
    $mikrotiks = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = "Error cargando configuraciones: " . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Configuración MikroTik - Code Monkeys</title>
    <link rel="stylesheet" href="../css/micotik_administracion.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>

<body>
    <div class="dashboard">
        <div class="sidebar">
            <div class="sidebar-header">
                <img src="../images/logo.png" alt="Code Monkeys" class="sidebar-logo">
                <h3>Code Monkeys</h3>
            </div>
            <nav class="sidebar-nav">
                <a href="dashboard.php" class="nav-item">
                    <i class="fas fa-home"></i> Dashboard
                </a>
                <a href="mikrotik_config.php" class="nav-item active">
                    <i class="fas fa-network-wired"></i> MikroTik
                </a>
                <a href="clientes.php" class="nav-item">
                    <i class="fas fa-users"></i> Clientes
                </a>
                <a href="planes.php" class="nav-item">
                    <i class="fas fa-tags"></i> Planes
                </a>
                <a href="pagos.php" class="nav-item">
                    <i class="fas fa-dollar-sign"></i> Pagos
                </a>
                <a href="vouchers.php" class="nav-item">
                    <i class="fas fa-ticket-alt"></i> Vouchers
                </a>
                <a href="logout.php" class="nav-item">
                    <i class="fas fa-sign-out-alt"></i> Salir
                </a>
            </nav>
        </div>

        <div class="main-content">
            <div class="top-bar">
                <h1>Configuración MikroTik</h1>
                <div class="user-info">
                    <i class="fas fa-user-circle"></i>
                    <span>
                        <?= $_SESSION['admin_name'] ?>
                    </span>
                </div>
            </div>

            <?php if ($mensaje): ?>
                <div class="alert alert-success">
                    <?= $mensaje ?>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-error">
                    <?= $error ?>
                </div>
            <?php endif; ?>

            <div class="config-grid">
                <div class="config-card">
                    <h2><i class="fas fa-plug"></i> Nueva Conexión MikroTik</h2>
                    <form method="POST" class="mikrotik-form">
                        <div class="form-group">
                            <label>Nombre del Router</label>
                            <input type="text" name="nombre" placeholder="Ej: MikroTik Principal" required>
                        </div>

                        <div class="form-group">
                            <label>Dirección IP</label>
                            <input type="text" name="ip" placeholder="192.168.1.1" required>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label>Puerto API</label>
                                <input type="number" name="port" value="8728" required>
                            </div>

                            <div class="form-group">
                                <label>Usuario</label>
                                <input type="text" name="username" placeholder="admin" required>
                            </div>
                        </div>

                        <div class="form-group">
                            <label>Contraseña</label>
                            <input type="password" name="password" placeholder="••••••••" required>
                        </div>

                        <button type="submit" class="btn-primary">
                            <i class="fas fa-link"></i> Probar y Guardar Conexión
                        </button>
                    </form>
                </div>

                <!-- MikroTiks Configurados -->
                <div class="config-card">
                    <h2><i class="fas fa-list"></i> Routers Configurados</h2>

                    <?php if (empty($mikrotiks)): ?>
                        <p class="empty-state">No hay routers configurados aún</p>
                    <?php else: ?>
                        <div class="mikrotik-list">
                            <?php foreach ($mikrotiks as $m): ?>
                                <div class="mikrotik-item">
                                    <div class="mikrotik-info">
                                        <strong>
                                            <?= $m['nombre'] ?>
                                        </strong>
                                        <span class="ip">
                                            <?= $m['ip_address'] ?>:
                                            <?= $m['api_port'] ?>
                                        </span>
                                        <span class="estado activo">● Activo</span>
                                    </div>
                                    <div class="mikrotik-actions">
                                        <a href="mikrotik_detalle.php?id=<?= $m['id'] ?>" class="btn-icon" title="Ver detalles">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        <a href="mikrotik_test.php?id=<?= $m['id'] ?>" class="btn-icon" title="Probar conexión">
                                            <i class="fas fa-sync-alt"></i>
                                        </a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</body>

</html>