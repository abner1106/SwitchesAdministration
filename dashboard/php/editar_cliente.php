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
$cliente_id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

// Obtener datos del cliente
$stmt = $conn->prepare("SELECT c.*, s.id as servicio_id, s.plan_id, s.ip_asignada, 
                               s.mac_address, s.puerto_mikrotik, s.mikrotik_id, p.velocidad as plan_velocidad
                        FROM clients c
                        INNER JOIN servicios s ON c.id = s.cliente_id
                        INNER JOIN planes p ON s.plan_id = p.id
                        WHERE c.id = ?");
$stmt->execute([$cliente_id]);
$cliente = $stmt->fetch();

if (!$cliente) {
    header('Location: clientes_lista.php');
    exit();
}

// Obtener MikroTiks y Planes para los selects
$mikrotiks = $conn->query("SELECT * FROM mikrotiks WHERE estado = 1 ORDER BY nombre")->fetchAll();
$planes = $conn->query("SELECT * FROM planes ORDER BY velocidad")->fetchAll();

// Procesar formulario
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre1 = $_POST['nombre1'];
    $nombre2 = $_POST['nombre2'] ?? null;
    $apellido_paterno = $_POST['apellido_paterno'];
    $apellido_materno = $_POST['apellido_materno'] ?? null;
    $direccion = $_POST['direccion'];
    $colonia = $_POST['colonia'];
    $calle = $_POST['calle'] ?? null;
    $referencia = $_POST['referencia'] ?? null;
    $telefono = $_POST['telefono'] ?? null;
    $ip_asignada = $_POST['ip_asignada'];
    $mac_address = $_POST['mac_address'] ?? null;
    $puerto_mikrotik = $_POST['puerto_mikrotik'] ?? null;
    $plan_id = $_POST['plan_id'];
    $mikrotik_id = $_POST['mikrotik_id'];
    $estado = $_POST['estado'];

    try {
        $conn->beginTransaction();

        // Actualizar cliente
        $stmt = $conn->prepare("UPDATE clients SET 
            nombre1 = ?, nombre2 = ?, apellido_paterno = ?, apellido_materno = ?,
            direccion = ?, colonia = ?, calle = ?, referencia = ?, telefono = ?, estado = ?
            WHERE id = ?");
        $stmt->execute([
            $nombre1,
            $nombre2,
            $apellido_paterno,
            $apellido_materno,
            $direccion,
            $colonia,
            $calle,
            $referencia,
            $telefono,
            $estado,
            $cliente_id
        ]);

        // Actualizar servicio
        $stmt = $conn->prepare("UPDATE servicios SET 
            plan_id = ?, ip_asignada = ?, mac_address = ?, puerto_mikrotik = ?, mikrotik_id = ?
            WHERE cliente_id = ?");
        $stmt->execute([$plan_id, $ip_asignada, $mac_address, $puerto_mikrotik, $mikrotik_id, $cliente_id]);

        $conn->commit();
        $mensaje = "✅ Cliente actualizado correctamente";

        // Recargar datos
        $stmt = $conn->prepare("SELECT c.*, s.plan_id, s.ip_asignada, s.mac_address, 
                                       s.puerto_mikrotik, s.mikrotik_id, p.velocidad as plan_velocidad
                                FROM clients c
                                INNER JOIN servicios s ON c.id = s.cliente_id
                                INNER JOIN planes p ON s.plan_id = p.id
                                WHERE c.id = ?");
        $stmt->execute([$cliente_id]);
        $cliente = $stmt->fetch();

    } catch (Exception $e) {
        $conn->rollBack();
        $error = "❌ Error: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Cliente - Code Monkeys</title>
    <link rel="stylesheet" href="../css/clientes_agregar.css">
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
                <a href="dashboard.php" class="nav-item"><i class="fas fa-home"></i> Dashboard</a>
                <a href="clientes_lista.php" class="nav-item active"><i class="fas fa-users"></i> Clientes</a>
                <a href="planes.php" class="nav-item"><i class="fas fa-tags"></i> Planes</a>
                <a href="pagos.php" class="nav-item"><i class="fas fa-dollar-sign"></i> Pagos</a>
                <a href="logout.php" class="nav-item"><i class="fas fa-sign-out-alt"></i> Salir</a>
            </nav>
        </div>

        <div class="main-content">
            <div class="top-bar">
                <h1><i class="fas fa-edit"></i> Editar Cliente</h1>
                <div class="user-info">
                    <i class="fas fa-user-circle"></i> <span>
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

            <form method="POST" class="cliente-form">
                <div class="form-section">
                    <h2><i class="fas fa-user"></i> Datos Personales</h2>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Nombre *</label>
                            <input type="text" name="nombre1" value="<?= htmlspecialchars($cliente['nombre1']) ?>"
                                required>
                        </div>
                        <div class="form-group">
                            <label>Segundo Nombre</label>
                            <input type="text" name="nombre2"
                                value="<?= htmlspecialchars($cliente['nombre2'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Apellido Paterno *</label>
                            <input type="text" name="apellido_paterno"
                                value="<?= htmlspecialchars($cliente['apellido_paterno']) ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Apellido Materno</label>
                            <input type="text" name="apellido_materno"
                                value="<?= htmlspecialchars($cliente['apellido_materno'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Teléfono</label>
                        <input type="text" name="telefono" value="<?= htmlspecialchars($cliente['telefono'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Estado</label>
                        <select name="estado">
                            <option value="activo" <?= $cliente['estado'] == 'activo' ? 'selected' : '' ?>>Activo</option>
                            <option value="suspendido" <?= $cliente['estado'] == 'suspendido' ? 'selected' : '' ?>
                                >Suspendido</option>
                            <option value="cortado" <?= $cliente['estado'] == 'cortado' ? 'selected' : '' ?>>Cortado
                            </option>
                        </select>
                    </div>
                </div>

                <div class="form-section">
                    <h2><i class="fas fa-map-marker-alt"></i> Dirección</h2>
                    <div class="form-group">
                        <label>Dirección *</label>
                        <input type="text" name="direccion" value="<?= htmlspecialchars($cliente['direccion']) ?>"
                            required>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Colonia *</label>
                            <input type="text" name="colonia" value="<?= htmlspecialchars($cliente['colonia']) ?>"
                                required>
                        </div>
                        <div class="form-group">
                            <label>Calle</label>
                            <input type="text" name="calle" value="<?= htmlspecialchars($cliente['calle'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Referencia</label>
                        <textarea name="referencia"><?= htmlspecialchars($cliente['referencia'] ?? '') ?></textarea>
                    </div>
                </div>

                <div class="form-section">
                    <h2><i class="fas fa-cog"></i> Configuración MikroTik</h2>
                    <div class="form-row">
                        <div class="form-group">
                            <label>MikroTik</label>
                            <select name="mikrotik_id">
                                <?php foreach ($mikrotiks as $m): ?>
                                    <option value="<?= $m['id'] ?>" <?= $m['id'] == $cliente['mikrotik_id'] ? 'selected' : '' ?>>
                                        <?= $m['nombre'] ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Plan</label>
                            <select name="plan_id">
                                <?php foreach ($planes as $p): ?>
                                    <option value="<?= $p['id'] ?>" <?= $p['id'] == $cliente['plan_id'] ? 'selected' : '' ?>>
                                        <?= $p['nombre'] ?> (
                                        <?= $p['velocidad'] ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>IP Asignada</label>
                            <input type="text" name="ip_asignada" value="<?= $cliente['ip_asignada'] ?>" required>
                        </div>
                        <div class="form-group">
                            <label>MAC Address</label>
                            <input type="text" name="mac_address"
                                value="<?= htmlspecialchars($cliente['mac_address'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Puerto</label>
                        <input type="text" name="puerto_mikrotik"
                            value="<?= htmlspecialchars($cliente['puerto_mikrotik'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn-primary"><i class="fas fa-save"></i> Guardar Cambios</button>
                    <a href="clientes_lista.php" class="btn-secondary"><i class="fas fa-times"></i> Cancelar</a>
                </div>
            </form>
        </div>
    </div>
</body>

</html>