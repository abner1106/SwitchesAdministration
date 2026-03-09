<?php
//verificar sesión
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

// Inicializar estadísticas - CORREGIDO
$stats = [
    'router' => [],
    'interfaces_activas' => 0,
    'clientes_conectados' => 0,
    'interfaces' => [],
    'clientes' => []
];

// Variable para errores de conexión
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
            $stats['interfaces'] = $API->comm('/interface/print');

            // ✅ 1. Obtener TODOS los clientes DHCP (leases)
            $leases = $API->comm('/ip/dhcp-server/lease/print');

            // ✅ 2. Obtener TODAS las IPs fijas (entradas ARP estáticas)
            $arp_entries = $API->comm('/ip/arp/print', [
                '?dynamic' => 'no'
            ]);

            // ✅ 3. Combinar TODOS los clientes
            $todos_clientes = [];
            $ips_vistas = [];

            // Agregar leases DHCP
            foreach ($leases as $lease) {
                if (!empty($lease['address'])) {
                    $lease['tipo'] = 'DHCP';
                    $lease['display_name'] = $lease['comment'] ?? $lease['host-name'] ?? 'Cliente DHCP';
                    $todos_clientes[] = $lease;
                    $ips_vistas[$lease['address']] = true;
                }
            }

            // Agregar ARP estáticas que no estén ya incluidas
            foreach ($arp_entries as $arp) {
                if (!empty($arp['address']) && !isset($ips_vistas[$arp['address']])) {
                    $arp['tipo'] = 'IP Fija';
                    $arp['mac-address'] = $arp['mac-address'] ?? 'N/A';
                    $arp['display_name'] = $arp['comment'] ?? 'IP Fija';
                    $todos_clientes[] = $arp;
                    $ips_vistas[$arp['address']] = true;
                }
            }

            // ✅ 4. Guardar en estadísticas
            $stats['clientes_conectados'] = count($todos_clientes);
            $stats['clientes'] = $todos_clientes;

            $API->disconnect();
        } else {
            $error_conexion = "No se pudo conectar al MikroTik seleccionado";
        }
    }
}

// Estadísticas generales desde la base de datos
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
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <!-- El CSS se carga desde archivo externo -->
    <link rel="stylesheet" href="../css/dashboard.css">
    <style>
        /* Estilos adicionales para badges */
        .badge-info {
            background: rgba(0, 102, 255, 0.2);
            color: #0066ff;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 0.8rem;
            font-weight: 600;
            border: 1px solid #0066ff;
        }

        .badge-success {
            background: rgba(0, 255, 157, 0.2);
            color: #00ff9d;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 0.8rem;
            font-weight: 600;
            border: 1px solid #00ff9d;
        }
    </style>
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
                <a href="test_mikrotik.php" class="nav-item">
                    <i class="fas fa-network-wired"></i> Agregar nuevo MikroTik
                </a>
                <a href="mikrotiks_lista.php" class="nav-item">
                    <i class="fas fa-list"></i> Lista MikroTiks
                </a>
                <a href="mikrotik_dhcp_config.php" class="nav-item">
                    <i class="fas fa-cog"></i> Configurar DHCP
                </a>
                <a href="clientes_agregar.php" class="nav-item">
                    <i class="fas fa-user-plus"></i> Agregar Cliente
                </a>
                <a href="clientes_lista.php" class="nav-item">
                    <i class="fas fa-users"></i> Lista Clientes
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
                        <span><?= htmlspecialchars($_SESSION['admin_name']) ?></span>
                    </div>
                </div>
            </div>

            <?php if (empty($mikrotiks)): ?>
                <div class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle"></i> No hay MikroTiks configurados
                    <a href="test_mikrotik.php" class="btn-config">Configurar MikroTik</a>
                </div>
            <?php endif; ?>

            <?php if ($error_conexion): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-triangle"></i> <?= $error_conexion ?>
                </div>
            <?php endif; ?>

            <?php if ($mikrotik_seleccionado && !empty($stats['router'])): ?>
                <div class="mikrotik-info-bar">
                    <i class="fas fa-info-circle"></i>
                    Mostrando datos de: <strong><?= htmlspecialchars($mikrotik_seleccionado['nombre']) ?></strong>
                    (<?= $mikrotik_seleccionado['ip_address'] ?>)
                </div>
            <?php endif; ?>

            <!-- Stats Grid -->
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

                <!-- Clientes Conectados (DHCP + IP Fija) -->
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-wifi"></i>
                    </div>
                    <div class="stat-info">
                        <h3>Clientes Conectados</h3>
                        <p class="stat-value"><?= $stats['clientes_conectados'] ?? 0 ?></p>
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

            <?php if (!empty($stats['router'])): ?>
                <!-- Info Grid -->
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
            <?php endif; ?>

            <!-- Tabla de Clientes Conectados -->
            <div class="card">
                <div class="card-header">
                    <h2><i class="fas fa-users"></i> Clientes Conectados</h2>
                    <span class="badge"><?= count($stats['clientes'] ?? []) ?> activos</span>
                </div>
                <div class="table-responsive">
                    <table class="clientes-table">
                        <thead>
                            <tr>
                                <th>IP</th>
                                <th>MAC Address</th>
                                <th>Nombre/Comentario</th>
                                <th>Tipo</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($stats['clientes'])): ?>
                                <?php foreach ($stats['clientes'] as $cliente): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($cliente['address'] ?? 'N/A') ?></td>
                                        <td><?= htmlspecialchars($cliente['mac-address'] ?? 'N/A') ?></td>
                                        <td><?= htmlspecialchars($cliente['display_name'] ?? 'Desconocido') ?></td>
                                        <td>
                                            <?php if (($cliente['tipo'] ?? '') == 'IP Fija'): ?>
                                                <span class="badge badge-info">IP Fija</span>
                                            <?php else: ?>
                                                <span class="badge badge-success">DHCP</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><span class="status-active">● Activo</span></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="empty-table">
                                        <?php if (empty($mikrotiks)): ?>
                                            No hay MikroTiks configurados
                                        <?php elseif (!empty($stats['router'])): ?>
                                            No hay clientes conectados
                                        <?php else: ?>
                                            Conectando al MikroTik...
                                        <?php endif; ?>
                                    </td>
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
    </script>
</body>

</html>