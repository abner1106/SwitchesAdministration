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

// Obtener MikroTiks disponibles (torres)
$stmt_mikrotiks = $conn->query("SELECT * FROM mikrotiks WHERE estado = 1 ORDER BY nombre");
$mikrotiks = $stmt_mikrotiks->fetchAll();

// Obtener planes disponibles
$stmt_planes = $conn->query("SELECT * FROM planes ORDER BY velocidad");
$planes = $stmt_planes->fetchAll();

// Procesar formulario
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mikrotik_id = $_POST['mikrotik_id'];
    $plan_id = $_POST['plan_id'];

    // Datos del cliente
    $nombre = $_POST['nombre'];
    $apellido = $_POST['apellido'];
    $direccion = $_POST['direccion'];
    $colonia = $_POST['colonia'];
    $telefono = $_POST['telefono'];

    // Datos de red
    $ip_asignada = $_POST['ip_asignada'];
    $mac_address = $_POST['mac_address']; // MAC de la antena del cliente

    // Validaciones
    if (empty($nombre) || empty($apellido) || empty($ip_asignada)) {
        $error = "⚠️ Nombre, apellido e IP son obligatorios";
    } else {
        // Obtener datos del MikroTik
        $stmt = $conn->prepare("SELECT * FROM mikrotiks WHERE id = ?");
        $stmt->execute([$mikrotik_id]);
        $mikrotik = $stmt->fetch();

        try {
            $conn->beginTransaction();

            // 1. Guardar en BD local
            $stmt = $conn->prepare("INSERT INTO clients (nombre1, apellido_paterno, direccion, colonia, telefono, estado) 
                                    VALUES (?, ?, ?, ?, ?, 'activo')");
            $stmt->execute([$nombre, $apellido, $direccion, $colonia, $telefono]);
            $cliente_id = $conn->lastInsertId();

            // 2. Crear servicio
            $fecha_corte = date('Y-m-d', strtotime('+30 days'));
            $stmt = $conn->prepare("INSERT INTO servicios (cliente_id, plan_id, ip_asignada, mac_address, fecha_corte, mikrotik_id) 
                                    VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$cliente_id, $plan_id, $ip_asignada, $mac_address, $fecha_corte, $mikrotik_id]);

            // 3. Configurar en MikroTik
            $API = new RouterosAPI();
            $API->debug = false;
            $API->port = $mikrotik['api_port'];

            if ($API->connect($mikrotik['ip_address'], $mikrotik['username'], $mikrotik['password'])) {

                // Obtener velocidad del plan
                $plan_data = array_filter($planes, fn($p) => $p['id'] == $plan_id);
                $plan = reset($plan_data);
                $velocidad = $plan['velocidad']; // Ej: "20M"

                // Crear lease estático en MikroTik
                $API->comm('/ip/dhcp-server/lease/add', [
                    'address' => $ip_asignada,
                    'mac-address' => $mac_address,
                    'comment' => "$nombre $apellido",
                    'server' => 'dhcp1',
                    'disabled' => 'no'
                ]);

                // Crear queue para limitar velocidad
                $API->comm('/queue/simple/add', [
                    'name' => "Cliente_$cliente_id",
                    'target' => "$ip_asignada/32",
                    'max-limit' => "$velocidad/$velocidad",
                    'comment' => "$nombre $apellido"
                ]);

                $API->disconnect();
                $mensaje = "✅ Cliente creado exitosamente en BD y MikroTik";
            } else {
                $mensaje = "⚠️ Cliente guardado en BD pero sin conexión al MikroTik";
            }

            $conn->commit();

        } catch (Exception $e) {
            $conn->rollBack();
            $error = "❌ Error: " . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nuevo Cliente - Code Monkeys</title>
    <link rel="stylesheet" href="../css/clientes_nuevo.css">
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
                <a href="dashboard.php" class="nav-item active">
                    <i class="fas fa-home"></i> Dashboard
                </a>
                <a href="test_mikrotik.php" class="nav-item">
                    <i class="fas fa-network-wired"></i> agregar nuevo MikroTik
                </a>

                <a href="mikrotiks_lista.php" class="nav-item">
                    <i class="fas fa-network-wired"></i> configurar MikroTik
                </a>
                <a href="clientes_agregar.php" class="nav-item">
                    <i class="fas fa-users"></i> Clientes
                </a>
                <a href="clientes_nuevo.php" class="nav-item">
                    <i class="fas fa-users"></i> Clientes Nuevos
                </a>

                <a href="planes.php" class="nav-item">
                    <i class="fas fa-tags"></i> Planes
                </a>

                <a href="mikrotik_dhcp_config.php" class="nav-item">
                    <i class="fas fa-dollar-sign"></i> configurar DHCP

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
                <h1><i class="fas fa-user-plus"></i> Nuevo Cliente</h1>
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

            <div class="form-container">
                <form method="POST" class="cliente-form">
                    <div class="form-section">
                        <h2><i class="fas fa-tower"></i> Conexión a la Torre</h2>
                        <div class="form-row">
                            <div class="form-group">
                                <label>MikroTik (Torre)</label>
                                <select name="mikrotik_id" required>
                                    <option value="">Seleccionar torre</option>
                                    <?php foreach ($mikrotiks as $m): ?>
                                        <option value="<?= $m['id'] ?>">
                                            <?= $m['nombre'] ?> (
                                            <?= $m['ip_address'] ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-group">
                                <label>Plan de Internet</label>
                                <select name="plan_id" required>
                                    <option value="">Seleccionar plan</option>
                                    <?php foreach ($planes as $p): ?>
                                        <option value="<?= $p['id'] ?>">
                                            <?= $p['nombre'] ?> (
                                            <?= $p['velocidad'] ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <h2><i class="fas fa-user"></i> Datos del Cliente</h2>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Nombre *</label>
                                <input type="text" name="nombre" required>
                            </div>
                            <div class="form-group">
                                <label>Apellido *</label>
                                <input type="text" name="apellido" required>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label>Dirección</label>
                                <input type="text" name="direccion">
                            </div>
                            <div class="form-group">
                                <label>Colonia</label>
                                <input type="text" name="colonia">
                            </div>
                        </div>

                        <div class="form-group">
                            <label>Teléfono</label>
                            <input type="text" name="telefono">
                        </div>
                    </div>

                    <div class="form-section">
                        <h2><i class="fas fa-wifi"></i> Configuración de Antena</h2>
                        <div class="form-row">
                            <div class="form-group">
                                <label>IP Asignada *</label>
                                <input type="text" name="ip_asignada" placeholder="192.168.1.100" required>
                                <small>IP fija para la antena del cliente</small>
                            </div>

                            <div class="form-group">
                                <label>MAC Address de la Antena *</label>
                                <input type="text" name="mac_address" placeholder="00:11:22:33:44:55" required>
                                <small>Dirección física de la antena</small>
                            </div>
                        </div>

                        <div class="info-box">
                            <i class="fas fa-info-circle"></i>
                            <strong>¿Cómo obtengo la MAC?</strong> En la antena del cliente, ejecuta:
                            <code>/interface wireless print</code> o busca en la etiqueta física
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn-primary">
                            <i class="fas fa-save"></i> Crear Cliente
                        </button>
                        <a href="clientes_lista.php" class="btn-secondary">
                            <i class="fas fa-times"></i> Cancelar
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</body>

</html>