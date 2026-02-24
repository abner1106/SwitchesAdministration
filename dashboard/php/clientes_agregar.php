<?php
session_start();
set_time_limit(60); // Aumenta a 60 segundos
require_once 'conexion.php';
require_once 'routeros_api.class.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit();
}

$mensaje = '';
$error = '';

// Obtener todos los MikroTiks para el selector
$stmt_mikrotiks = $conn->query("SELECT * FROM mikrotiks WHERE estado = 1 ORDER BY nombre");
$mikrotiks = $stmt_mikrotiks->fetchAll();

// Obtener planes disponibles
$stmt_planes = $conn->query("SELECT * FROM planes ORDER BY velocidad");
$planes = $stmt_planes->fetchAll();

// Procesar formulario
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mikrotik_id = $_POST['mikrotik_id'] ?? '';
    $plan_id = $_POST['plan_id'] ?? '';

    // Datos del cliente
    $nombre1 = $_POST['nombre1'] ?? '';
    $nombre2 = $_POST['nombre2'] ?? '';
    $apellido_paterno = $_POST['apellido_paterno'] ?? '';
    $apellido_materno = $_POST['apellido_materno'] ?? '';
    $direccion = $_POST['direccion'] ?? '';
    $colonia = $_POST['colonia'] ?? '';
    $calle = $_POST['calle'] ?? '';
    $referencia = $_POST['referencia'] ?? '';
    $telefono = $_POST['telefono'] ?? '';

    // Datos del servicio en MikroTik
    $ip_asignada = $_POST['ip_asignada'] ?? '';
    $mac_address = $_POST['mac_address'] ?? '';
    $puerto_mikrotik = $_POST['puerto_mikrotik'] ?? ''; // Ej: ether2, wlan1

    // Velocidad del plan
    $velocidad_plan = '';
    foreach ($planes as $plan) {
        if ($plan['id'] == $plan_id) {
            $velocidad_plan = $plan['velocidad']; // Ej: 20M, 50M, 100M
            break;
        }
    }

    // Validaciones básicas
    if (empty($nombre1) || empty($apellido_paterno) || empty($direccion) || empty($colonia)) {
        $error = "⚠️ Los campos obligatorios deben estar completos";
    } elseif (empty($mikrotik_id) || empty($plan_id)) {
        $error = "⚠️ Debe seleccionar un MikroTik y un Plan";
    } elseif (empty($ip_asignada)) {
        $error = "⚠️ La IP asignada es obligatoria para configurar el cliente en MikroTik";
    } else {
        // Obtener datos del MikroTik seleccionado
        $stmt = $conn->prepare("SELECT * FROM mikrotiks WHERE id = ?");
        $stmt->execute([$mikrotik_id]);
        $mikrotik = $stmt->fetch();

        try {
            $conn->beginTransaction();

            // 1. Insertar cliente en BD local
            $stmt = $conn->prepare("INSERT INTO clients (
                nombre1, nombre2, apellido_paterno, apellido_materno, 
                direccion, colonia, calle, referencia, telefono, estado
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'activo')");

            $stmt->execute([
                $nombre1,
                $nombre2 ?: null,
                $apellido_paterno,
                $apellido_materno ?: null,
                $direccion,
                $colonia,
                $calle ?: null,
                $referencia ?: null,
                $telefono ?: null
            ]);

            $cliente_id = $conn->lastInsertId();

            // 2. Crear servicio en BD local
            $fecha_activacion = date('Y-m-d');
            $fecha_corte = date('Y-m-d', strtotime('+30 days'));

            $stmt = $conn->prepare("INSERT INTO servicios (
                cliente_id, plan_id, ip_asignada, mac_address, puerto_mikrotik, 
                fecha_activacion, fecha_corte, estado, mikrotik_id
            ) VALUES (?, ?, ?, ?, ?, ?, ?, 'activo', ?)");

            $stmt->execute([
                $cliente_id,
                $plan_id,
                $ip_asignada,
                $mac_address ?: null,
                $puerto_mikrotik ?: null,
                $fecha_activacion,
                $fecha_corte,
                $mikrotik_id
            ]);

            // 3. CONFIGURAR EN MIKROTIK
            if ($mikrotik) {
                $API = new RouterosAPI();
                $API->debug = false;
                $API->port = $mikrotik['api_port'];
                $API->timeout = 5;

                if ($API->connect($mikrotik['ip_address'], $mikrotik['username'], $mikrotik['password'])) {

                    $nombre_cliente = "$nombre1 $apellido_paterno";

                    // PASO 1: Agregar lease estático DHCP (opcional, si tiene MAC)
                    if (!empty($mac_address)) {
                        $API->comm('/ip/dhcp-server/lease/add', [
                            'address' => $ip_asignada,
                            'mac-address' => $mac_address,
                            'comment' => $nombre_cliente,
                            'disabled' => 'no'
                        ]);
                    }

                    // PASO 2: Crear SIMPLE QUEUE para control de velocidad
                    // Convertir velocidad a formato MikroTik (ej: "20M" -> "20M")
                    $max_limit = $velocidad_plan . '/' . $velocidad_plan; // Download/Upload

                    $API->comm('/queue/simple/add', [
                        'name' => "Cliente_$cliente_id",
                        'target' => "$ip_asignada/32",
                        'max-limit' => $max_limit,
                        'comment' => $nombre_cliente,
                        'disabled' => 'no'
                    ]);

                    // PASO 3: Opcional - ARP binding si tiene puerto específico
                    if (!empty($puerto_mikrotik)) {
                        $API->comm('/ip/arp/add', [
                            'address' => $ip_asignada,
                            'mac-address' => $mac_address ?: '00:00:00:00:00:00',
                            'interface' => $puerto_mikrotik,
                            'comment' => $nombre_cliente
                        ]);
                    }

                    $API->disconnect();
                    $mensaje = "✅ Cliente creado exitosamente en MikroTik con velocidad {$velocidad_plan}";
                } else {
                    $mensaje = "⚠️ Cliente guardado en BD pero NO se pudo conectar al MikroTik";
                }
            }

            $conn->commit();

        } catch (Exception $e) {
            $conn->rollBack();
            $error = "❌ Error al guardar: " . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Agregar Cliente MikroTik - Code Monkeys</title>
    <link rel="stylesheet" href="../css/clientes_agregar.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>

<body>
    <div class="dashboard">
        <!-- Sidebar -->
        <div class="sidebar">
            <div class="sidebar-header">
                <img src="../images/logo.png" alt="Code Monkeys" class="sidebar-logo">
                <h3>Code Monkeys</h3>
            </div>
            <nav class="sidebar-nav">
                <a href="dashboard.php" class="nav-item">
                    <i class="fas fa-home"></i> Dashboard
                </a>
                <a href="mikrotiks_lista.php" class="nav-item">
                    <i class="fas fa-network-wired"></i> MikroTiks
                </a>
                <a href="clientes_agregar.php" class="nav-item active">
                    <i class="fas fa-user-plus"></i> Agregar Cliente
                </a>
                <a href="clientes_lista.php" class="nav-item">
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

        <!-- Main Content -->
        <div class="main-content">
            <div class="top-bar">
                <h1><i class="fas fa-user-plus"></i> Agregar Cliente a MikroTik</h1>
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

            <div class="form-container">
                <form method="POST" class="cliente-form" id="clienteForm">
                    <!-- Selección de MikroTik y Plan -->
                    <div class="form-section">
                        <h2><i class="fas fa-cog"></i> Configuración en MikroTik</h2>
                        <div class="form-row">
                            <div class="form-group">
                                <label><i class="fas fa-server"></i> MikroTik *</label>
                                <select name="mikrotik_id" required>
                                    <option value="">Seleccionar MikroTik</option>
                                    <?php foreach ($mikrotiks as $m): ?>
                                        <option value="<?= $m['id'] ?>"><?= htmlspecialchars($m['nombre']) ?>
                                            (<?= $m['ip_address'] ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                                <small>Router donde se creará el cliente</small>
                            </div>

                            <div class="form-group">
                                <label><i class="fas fa-tachometer-alt"></i> Plan de Velocidad *</label>
                                <select name="plan_id" required>
                                    <option value="">Seleccionar Plan</option>
                                    <?php foreach ($planes as $p): ?>
                                        <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['nombre']) ?>
                                            (<?= $p['velocidad'] ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                                <small>Velocidad que tendrá el cliente</small>
                            </div>
                        </div>

                        <!-- Configuración MikroTik específica -->
                        <div class="form-row">
                            <div class="form-group">
                                <label><i class="fas fa-ip"></i> IP Asignada *</label>
                                <input type="text" name="ip_asignada" placeholder="Ej: 192.168.1.100" required>
                                <small>IP fija para el cliente</small>
                            </div>

                            <div class="form-group">
                                <label><i class="fas fa-network-wired"></i> MAC Address</label>
                                <input type="text" name="mac_address" placeholder="Ej: 00:11:22:33:44:55">
                                <small>Opcional - Para DHCP estático</small>
                            </div>
                        </div>

                        <div class="form-group">
                            <label><i class="fas fa-plug"></i> Puerto Físico</label>
                            <input type="text" name="puerto_mikrotik" placeholder="Ej: ether2, wlan1">
                            <small>Puerto donde se conecta el cliente (opcional)</small>
                        </div>
                    </div>

                    <!-- Datos del Cliente -->
                    <div class="form-section">
                        <h2><i class="fas fa-user"></i> Datos del Cliente</h2>

                        <div class="form-row">
                            <div class="form-group">
                                <label><i class="fas fa-user"></i> Primer Nombre *</label>
                                <input type="text" name="nombre1" placeholder="Ej: Juan" required>
                            </div>
                            <div class="form-group">
                                <label><i class="fas fa-user"></i> Segundo Nombre</label>
                                <input type="text" name="nombre2" placeholder="Ej: Carlos">
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label><i class="fas fa-user-tag"></i> Apellido Paterno *</label>
                                <input type="text" name="apellido_paterno" placeholder="Ej: Pérez" required>
                            </div>
                            <div class="form-group">
                                <label><i class="fas fa-user-tag"></i> Apellido Materno</label>
                                <input type="text" name="apellido_materno" placeholder="Ej: García">
                            </div>
                        </div>

                        <div class="form-group">
                            <label><i class="fas fa-phone"></i> Teléfono</label>
                            <input type="text" name="telefono" placeholder="Ej: 555-123-4567">
                        </div>

                        <div class="form-group">
                            <label><i class="fas fa-map-marker-alt"></i> Dirección Completa *</label>
                            <input type="text" name="direccion" placeholder="Ej: Av. Principal #123" required>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label><i class="fas fa-city"></i> Colonia *</label>
                                <input type="text" name="colonia" placeholder="Ej: Centro" required>
                            </div>
                            <div class="form-group">
                                <label><i class="fas fa-road"></i> Calle</label>
                                <input type="text" name="calle" placeholder="Ej: Av. Principal">
                            </div>
                        </div>

                        <div class="form-group">
                            <label><i class="fas fa-map-pin"></i> Referencia</label>
                            <textarea name="referencia" rows="2"
                                placeholder="Ej: Casa azul, frente al parque"></textarea>
                        </div>
                    </div>

                    <!-- Info de lo que se creará -->
                    <div class="info-box">
                        <h3><i class="fas fa-info-circle"></i> Se creará en MikroTik:</h3>
                        <ul>
                            <li><i class="fas fa-check-circle"></i> <strong>Simple Queue</strong> con límite de
                                velocidad según el plan</li>
                            <li><i class="fas fa-check-circle"></i> <strong>IP estática</strong> asignada al cliente
                            </li>
                            <li><i class="fas fa-check-circle"></i> <strong>DHCP lease</strong> (si se proporciona MAC)
                            </li>
                            <li><i class="fas fa-check-circle"></i> <strong>ARP entry</strong> (si se especifica puerto)
                            </li>
                        </ul>
                    </div>

                    <div class="form-notes">
                        <i class="fas fa-asterisk"></i> Campos obligatorios
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn-primary">
                            <i class="fas fa-save"></i> Crear Cliente en MikroTik
                        </button>
                        <a href="clientes.php" class="btn-secondary">
                            <i class="fas fa-times"></i> Cancelar
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <style>
        .info-box {
            background: rgba(0, 255, 157, 0.05);
            border: var(--glass-border);
            border-radius: 12px;
            padding: 1.5rem;
            margin: 1.5rem 0;
        }

        .info-box h3 {
            color: var(--primary);
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .info-box ul {
            list-style: none;
            padding: 0;
        }

        .info-box li {
            color: var(--light);
            margin-bottom: 0.8rem;
            display: flex;
            align-items: center;
            gap: 0.8rem;
        }

        .info-box li i {
            color: var(--primary);
        }
    </style>

    <script>
        // Validación de IP
        document.querySelector('input[name="ip_asignada"]').addEventListener('input', function (e) {
            let value = e.target.value;
            let ipRegex = /^(\d{1,3}\.){0,3}\d{0,3}$/;
            if (!ipRegex.test(value)) {
                e.target.value = value.slice(0, -1);
            }
        });

        // Validación de MAC
        document.querySelector('input[name="mac_address"]').addEventListener('input', function (e) {
            let value = e.target.value.toUpperCase();
            value = value.replace(/[^A-F0-9]/g, '');
            let parts = [];
            for (let i = 0; i < value.length; i += 2) {
                if (value.substr(i, 2).length === 2) {
                    parts.push(value.substr(i, 2));
                }
            }
            if (parts.length) {
                e.target.value = parts.join(':');
            }
        });
    </script>
</body>

</html>