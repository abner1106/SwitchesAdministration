<?php
session_start();
require_once 'conexion.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit();
}

$id = $_GET['id'] ?? 0;
$mensaje = '';
$error = '';

// Obtener datos del MikroTik
$stmt = $conn->prepare("SELECT * FROM mikrotiks WHERE id = ?");
$stmt->execute([$id]);
$mikrotik = $stmt->fetch();

if (!$mikrotik) {
    header('Location: mikrotiks_lista.php');
    exit();
}

// Procesar formulario
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre = $_POST['nombre'] ?? '';
    $ip = $_POST['ip'] ?? '';
    $ubicacion = $_POST['ubicacion'] ?? '';

    try {
        $stmt = $conn->prepare("UPDATE mikrotiks SET nombre = ?, ip_address = ?, ubicacion = ? WHERE id = ?");
        $stmt->execute([$nombre, $ip, $ubicacion, $id]);
        $mensaje = "✅ Nombre, IP y ubicación actualizados correctamente";

        // Recargar datos
        $stmt = $conn->prepare("SELECT * FROM mikrotiks WHERE id = ?");
        $stmt->execute([$id]);
        $mikrotik = $stmt->fetch();

    } catch (PDOException $e) {
        $error = "Error: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar MikroTik - <?= htmlspecialchars($mikrotik['nombre']) ?></title>
    <link rel="stylesheet" href="../css/editar_mikrotik.css">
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
                <a href="mikrotiks_lista.php" class="nav-item active">
                    <i class="fas fa-network-wired"></i> MikroTiks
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
                <h1><i class="fas fa-edit"></i> Editar MikroTik</h1>
                <div class="user-info">
                    <i class="fas fa-user-circle"></i>
                    <span><?= htmlspecialchars($_SESSION['admin_name']) ?></span>
                </div>
            </div>

            <?php if ($mensaje): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i> <?= htmlspecialchars($mensaje) ?>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <div class="edit-container">
                <div class="config-card">
                    <h2><i class="fas fa-cog"></i> Editando: <?= htmlspecialchars($mikrotik['nombre']) ?></h2>

                    <form method="POST" class="mikrotik-form">
                        <div class="form-group">
                            <label><i class="fas fa-tag"></i> Nombre del Router</label>
                            <input type="text" name="nombre" value="<?= htmlspecialchars($mikrotik['nombre']) ?>"
                                placeholder="Ej: Oficina Principal" required>
                            <small><i class="fas fa-info-circle"></i> Nombre identificativo en el sistema</small>
                        </div>

                        <div class="form-group">
                            <label><i class="fas fa-network-wired"></i> Dirección IP</label>
                            <input type="text" name="ip" value="<?= htmlspecialchars($mikrotik['ip_address']) ?>"
                                placeholder="192.168.1.1" required>
                            <small><i class="fas fa-info-circle"></i> IP de conexión al MikroTik</small>
                        </div>

                        <div class="form-group">
                            <label><i class="fas fa-map-marker-alt"></i> Ubicación</label>
                            <input type="text" name="ubicacion"
                                value="<?= htmlspecialchars($mikrotik['ubicacion'] ?? '') ?>"
                                placeholder="Ej: Oficina Central, Closet de Racks" required>
                            <small><i class="fas fa-info-circle"></i> Lugar físico donde está instalado el
                                MikroTik</small>
                        </div>

                        <div class="info-box">
                            <div class="info-item">
                                <span class="label">Puerto API</span>
                                <span class="value"><?= $mikrotik['api_port'] ?></span>
                            </div>
                            <div class="info-item">
                                <span class="label">Usuario</span>
                                <span class="value"><?= htmlspecialchars($mikrotik['username']) ?></span>
                            </div>
                            <div class="info-item">
                                <span class="label">ID</span>
                                <span class="value">#<?= $mikrotik['id'] ?></span>
                            </div>
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn-primary">
                                <i class="fas fa-save"></i> Guardar Cambios
                            </button>
                            <a href="mikrotiks_lista.php" class="btn-secondary">
                                <i class="fas fa-arrow-left"></i> Volver
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</body>

</html>