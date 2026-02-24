<?php
session_start();
require_once 'conexion.php';
require_once 'routeros_api.class.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit();
}

// Obtener TODOS los MikroTiks activos
$stmt = $conn->query("SELECT * FROM mikrotiks WHERE estado = 1 ORDER BY nombre");
$mikrotiks = $stmt->fetchAll();

$stats = [];
$error_conexion = '';
$mikrotik_seleccionado = null;
$mikrotik_id = isset($_GET['mikrotik']) ? (int) $_GET['mikrotik'] : 0;

// Si hay MikroTiks, determinar cuál mostrar
if (!empty($mikrotiks)) {
    // Si no hay ID seleccionado o el ID no existe, tomar el primero
    if ($mikrotik_id == 0 || !in_array($mikrotik_id, array_column($mikrotiks, 'id'))) {
        $mikrotik_seleccionado = $mikrotiks[0];
        $mikrotik_id = $mikrotik_seleccionado['id'];
    } else {
        // Buscar el MikroTik seleccionado
        foreach ($mikrotiks as $m) {
            if ($m['id'] == $mikrotik_id) {
                $mikrotik_seleccionado = $m;
                break;
            }
        }
    }

    // Conectar al MikroTik seleccionado
    if ($mikrotik_seleccionado) {
        $API = new RouterosAPI();
        $API->debug = false;
        $API->port = $mikrotik_seleccionado['api_port'];
        $API->timeout = 5;

        if ($API->connect($mikrotik_seleccionado['ip_address'], $mikrotik_seleccionado['username'], $mikrotik_seleccionado['password'])) {
            // Estadísticas del sistema
            $resource = $API->comm('/system/resource/print');
            $stats['router'] = $resource[0] ?? [];

            // Interfaces activas
            $interfaces = $API->comm('/interface/print', ['?running' => 'true']);
            $stats['interfaces_activas'] = count($interfaces);

            // Clientes DHCP
            $leases = $API->comm('/ip/dhcp-server/lease/print', ['?status' => 'bound']);
            $stats['clientes_dhcp'] = count($leases);

            // Detalle de interfaces
            $stats['interfaces'] = $API->comm('/interface/print');

            // Lista de clientes
            $stats['clientes'] = $leases;

            $API->disconnect();
        } else {
            $error_conexion = "No se pudo conectar al MikroTik seleccionado";
        }
    }
}

// Obtener clientes de la BD local
$stmt = $conn->query("SELECT COUNT(*) as total FROM clients");
$total_clientes = $stmt->fetch()['total'];

$stmt = $conn->query("SELECT COUNT(*) as total FROM servicios WHERE estado = 'activo'");
$clientes_activos = $stmt->fetch()['total'];

$stmt = $conn->query("SELECT COUNT(*) as total FROM pagos WHERE estado = 'pendiente'");
$pagos_pendientes = $stmt->fetch()['total'];
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Code Monkeys</title>
    <link rel="stylesheet" href="../css/agregar_mikrotik.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
                <a href="dashboard.php" class="nav-item active">
                    <i class="fas fa-home"></i> Dashboard
                </a>
                <a href="mikrotik_config.php" class="nav-item">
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

        <!-- Main Content -->
        <div class="main-content">
            <div class="top-bar">
                <h1>Dashboard</h1>
                <div class="top-bar-right">
                    <?php if (!empty($mikrotiks)): ?>
                        <div class="mikrotik-selector-container">
                            <i class="fas fa-network-wired selector-icon"></i>
                            <select id="mikrotikSelector" class="mikrotik-selector" onchange="cambiarMikrotik(this.value)">
                                <option value="">Seleccionar MikroTik</option>
                                <?php foreach ($mikrotiks as $m): ?>
                                    <option value="<?= $m['id'] ?>" <?= $m['id'] == $mikrotik_id ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($m['nombre']) ?> (<?= $m['ip_address'] ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>

                    <div class="user-info">
                        <i class="fas fa-user-circle"></i>
                        <span><?= $_SESSION['admin_name'] ?></span>
                    </div>
                </div>
            </div>

            <?php if (empty($mikrotiks)): ?>
                <div class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle"></i> No hay MikroTiks configurados
                    <a href="mikrotik_config.php" class="btn-config">Configurar MikroTik</a>
                </div>
            <?php endif; ?>

            <?php if ($error_conexion): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-triangle"></i> <?= $error_conexion ?>
                </div>
            <?php endif; ?>

            <?php if ($mikrotik_seleccionado): ?>
                <!-- Info del MikroTik seleccionado -->
                <div class="mikrotik-info-bar">
                    <i class="fas fa-info-circle"></i>
                    Mostrando datos de: <strong><?= htmlspecialchars($mikrotik_seleccionado['nombre']) ?></strong>
                    (<?= $mikrotik_seleccionado['ip_address'] ?>)
                </div>
            <?php endif; ?>

            <!-- Stats Cards -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-router"></i>
                    </div>
                    <div class="stat-info">
                        <h3>Router</h3>
                        <p class="stat-value"><?= $stats['router']['board-name'] ?? 'N/A' ?></p>
                        <p class="stat-detail"><?= $stats['router']['version'] ?? '' ?></p>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-network-wired"></i>
                    </div>
                    <div class="stat-info">
                        <h3>Interfaces</h3>
                        <p class="stat-value"><?= $stats['interfaces_activas'] ?? 0 ?></p>
                        <p class="stat-detail">Activas</p>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-wifi"></i>
                    </div>
                    <div class="stat-info">
                        <h3>Clientes DHCP</h3>
                        <p class="stat-value"><?= $stats['clientes_dhcp'] ?? 0 ?></p>
                        <p class="stat-detail">Conectados ahora</p>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-info">
                        <h3>Clientes BD</h3>
                        <p class="stat-value"><?= $total_clientes ?></p>
                        <p class="stat-detail"><?= $clientes_activos ?> activos</p>
                    </div>
                </div>
            </div>

            <!-- Uptime y Memoria -->
            <div class="info-grid">
                <div class="info-card">
                    <h3><i class="fas fa-clock"></i> Uptime del Router</h3>
                    <div class="uptime-display">
                        <?= $stats['router']['uptime'] ?? 'N/A' ?>
                    </div>
                    <div class="progress-bar">
                        <div class="progress" style="width: <?= $stats['router']['cpu-load'] ?? 0 ?>%"></div>
                    </div>
                    <p>CPU Load: <?= $stats['router']['cpu-load'] ?? 0 ?>%</p>
                </div>

                <div class="info-card">
                    <h3><i class="fas fa-memory"></i> Memoria</h3>
                    <?php
                    $total_mem = ($stats['router']['total-memory'] ?? 0) / 1024 / 1024;
                    $free_mem = ($stats['router']['free-memory'] ?? 0) / 1024 / 1024;
                    $used_mem = $total_mem - $free_mem;
                    $mem_percent = $total_mem > 0 ? round(($used_mem / $total_mem) * 100) : 0;
                    ?>
                    <div class="memory-stats">
                        <div class="memory-item">
                            <span class="memory-label">Total</span>
                            <span class="memory-value"><?= round($total_mem, 2) ?> MB</span>
                        </div>
                        <div class="memory-item">
                            <span class="memory-label">Usada</span>
                            <span class="memory-value"><?= round($used_mem, 2) ?> MB</span>
                        </div>
                        <div class="memory-item">
                            <span class="memory-label">Libre</span>
                            <span class="memory-value"><?= round($free_mem, 2) ?> MB</span>
                        </div>
                    </div>
                    <div class="progress-bar">
                        <div class="progress" style="width: <?= $mem_percent ?>%"></div>
                    </div>
                </div>
            </div>

            <!-- Tabla de Clientes Conectados -->
            <div class="card">
                <div class="card-header">
                    <h2><i class="fas fa-users"></i> Clientes Conectados (DHCP)</h2>
                    <span class="badge"><?= count($stats['clientes'] ?? []) ?> activos</span>
                </div>
                <div class="table-responsive">
                    <table class="clientes-table">
                        <thead>
                            <tr>
                                <th>IP</th>
                                <th>MAC Address</th>
                                <th>Hostname</th>
                                <th>Servidor</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($stats['clientes'])): ?>
                                <?php foreach ($stats['clientes'] as $cliente): ?>
                                    <tr>
                                        <td><?= $cliente['address'] ?? 'N/A' ?></td>
                                        <td><?= $cliente['mac-address'] ?? 'N/A' ?></td>
                                        <td><?= $cliente['host-name'] ?? 'Desconocido' ?></td>
                                        <td><?= $cliente['server'] ?? 'N/A' ?></td>
                                        <td><span class="status-active">● Activo</span></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="empty-table">No hay clientes conectados</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script>
        function cambiarMikrotik(id) {
            if (id) {
                window.location.href = 'dashboard.php?mikrotik=' + id;
            }
        }

        // Auto-refresh cada 30 segundos (opcional)
        // setInterval(function() {
        //     location.reload();
        // }, 30000);
    </script>
</body>

</html>