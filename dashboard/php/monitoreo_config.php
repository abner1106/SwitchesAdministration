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
$mikrotik_id = isset($_GET['mikrotik']) ? (int) $_GET['mikrotik'] : 0;

// Obtener MikroTiks activos
$mikrotiks = $conn->query("SELECT * FROM mikrotiks WHERE estado = 1 ORDER BY nombre")->fetchAll();

// Obtener configuración actual del MikroTik seleccionado
$config_actual = [
    'dns_log' => false,
    'proxy' => false,
    'firewall_log' => false,
    'connection_tracking' => false,
    'queue_stats' => false,
    'logs_disponibles' => []
];

if ($mikrotik_id) {
    $stmt = $conn->prepare("SELECT * FROM mikrotiks WHERE id = ?");
    $stmt->execute([$mikrotik_id]);
    $mikrotik = $stmt->fetch();

    if ($mikrotik) {
        $API = new RouterosAPI();
        $API->debug = false;
        $API->port = $mikrotik['api_port'];
        $API->timeout = 5;

        if ($API->connect($mikrotik['ip_address'], $mikrotik['username'], $mikrotik['password'])) {

            // Verificar logging de DNS
            $logs = $API->comm('/system/logging/print');
            foreach ($logs as $log) {
                if ($log['topics'] == 'dns') {
                    $config_actual['dns_log'] = true;
                }
            }

            // Verificar proxy
            $proxy = $API->comm('/ip/proxy/print');
            $config_actual['proxy'] = !empty($proxy) && $proxy[0]['enabled'] == 'true';

            // Verificar connection tracking
            $ct = $API->comm('/ip/firewall/connection/tracking/print');
            $config_actual['connection_tracking'] = $ct[0]['enabled'] == 'yes';

            // Verificar reglas de firewall para logging
            $fw_rules = $API->comm('/ip/firewall/filter/print');
            foreach ($fw_rules as $rule) {
                if (strpos($rule['comment'] ?? '', 'MONITOREO') !== false) {
                    $config_actual['firewall_log'] = true;
                }
            }

            // Verificar si las queues tienen estadísticas habilitadas
            // (Esto es más complejo, pero asumimos que si hay alguna queue, podemos pedir stats)
            $queues = $API->comm('/queue/simple/print');
            if (!empty($queues)) {
                $config_actual['queue_stats'] = true;
            }

            // Obtener logs recientes
            $logs_recientes = $API->comm('/log/print', ['limit' => 50]);
            $config_actual['logs_disponibles'] = $logs_recientes;

            $API->disconnect();
        } else {
            $error = "No se pudo conectar al MikroTik";
        }
    }
}

// Procesar acciones de configuración
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion']) && $mikrotik_id) {
    $accion = $_POST['accion'];

    $stmt = $conn->prepare("SELECT * FROM mikrotiks WHERE id = ?");
    $stmt->execute([$mikrotik_id]);
    $mikrotik = $stmt->fetch();

    if ($mikrotik) {
        $API = new RouterosAPI();
        $API->debug = false;
        $API->port = $mikrotik['api_port'];
        $API->timeout = 5;

        if ($API->connect($mikrotik['ip_address'], $mikrotik['username'], $mikrotik['password'])) {

            try {
                switch ($accion) {
                    case 'habilitar_dns_log':
                        $API->comm('/system/logging/add', [
                            'topics' => 'dns',
                            'action' => 'memory'
                        ]);
                        $mensaje = "✅ Log de DNS habilitado";
                        break;

                    case 'deshabilitar_dns_log':
                        $logs = $API->comm('/system/logging/print');
                        foreach ($logs as $log) {
                            if ($log['topics'] == 'dns') {
                                $API->comm('/system/logging/remove', ['.id' => $log['.id']]);
                            }
                        }
                        $mensaje = "✅ Log de DNS deshabilitado";
                        break;

                    case 'habilitar_proxy':
                        $API->comm('/ip/proxy/set', [
                            'enabled' => 'yes',
                            'port' => 8080,
                            'transparent' => 'yes'
                        ]);

                        // Redirigir HTTP al proxy
                        $API->comm('/ip/firewall/nat/add', [
                            'chain' => 'dstnat',
                            'protocol' => 'tcp',
                            'dst-port' => 80,
                            'action' => 'redirect',
                            'to-ports' => 8080,
                            'comment' => 'MONITOREO - Proxy HTTP'
                        ]);
                        $mensaje = "✅ Proxy transparente habilitado";
                        break;

                    case 'deshabilitar_proxy':
                        $API->comm('/ip/proxy/set', ['enabled' => 'no']);

                        // Eliminar reglas NAT
                        $nats = $API->comm('/ip/firewall/nat/print');
                        foreach ($nats as $nat) {
                            if (($nat['comment'] ?? '') == 'MONITOREO - Proxy HTTP') {
                                $API->comm('/ip/firewall/nat/remove', ['.id' => $nat['.id']]);
                            }
                        }
                        $mensaje = "✅ Proxy deshabilitado";
                        break;

                    case 'habilitar_firewall_log':
                        // Regla para log de tráfico web
                        $API->comm('/ip/firewall/filter/add', [
                            'chain' => 'forward',
                            'protocol' => 'tcp',
                            'dst-port' => '80,443',
                            'action' => 'log',
                            'log-prefix' => 'WEB-ACCESS',
                            'comment' => 'MONITOREO - Tráfico web'
                        ]);

                        // Regla para log de todo el tráfico
                        $API->comm('/ip/firewall/filter/add', [
                            'chain' => 'forward',
                            'action' => 'log',
                            'log-prefix' => 'ALL-TRAFFIC',
                            'comment' => 'MONITOREO - Todo tráfico'
                        ]);
                        $mensaje = "✅ Log de firewall habilitado";
                        break;

                    case 'deshabilitar_firewall_log':
                        $rules = $API->comm('/ip/firewall/filter/print');
                        foreach ($rules as $rule) {
                            if (strpos($rule['comment'] ?? '', 'MONITOREO') !== false) {
                                $API->comm('/ip/firewall/filter/remove', ['.id' => $rule['.id']]);
                            }
                        }
                        $mensaje = "✅ Log de firewall deshabilitado";
                        break;

                    case 'habilitar_connection_tracking':
                        $API->comm('/ip/firewall/connection/tracking/set', ['enabled' => 'yes']);
                        $mensaje = "✅ Connection tracking habilitado";
                        break;

                    case 'habilitar_queue_stats':
                        // Este comando no existe directamente en API, pero forzamos que los queues existan
                        // y mostramos cómo verificar stats
                        $queues = $API->comm('/queue/simple/print');
                        if (empty($queues)) {
                            // Crear un queue de ejemplo si no existe
                            $API->comm('/queue/simple/add', [
                                'name' => 'monitoreo_ejemplo',
                                'target' => '192.168.1.150/32',
                                'max-limit' => '20M/20M',
                                'comment' => 'MONITOREO - Queue de ejemplo'
                            ]);
                        }
                        $mensaje = "✅ Estadísticas de queues disponibles. Los queues existentes ya acumulan datos.";
                        break;

                    case 'limpiar_logs':
                        $API->comm('/log/remove', ['numbers' => 'all']);
                        $mensaje = "✅ Logs limpiados";
                        break;
                }

                // Recargar configuración
                $logs = $API->comm('/system/logging/print');
                $config_actual['dns_log'] = false;
                foreach ($logs as $log) {
                    if ($log['topics'] == 'dns')
                        $config_actual['dns_log'] = true;
                }

                $proxy = $API->comm('/ip/proxy/print');
                $config_actual['proxy'] = !empty($proxy) && $proxy[0]['enabled'] == 'true';

                $ct = $API->comm('/ip/firewall/connection/tracking/print');
                $config_actual['connection_tracking'] = $ct[0]['enabled'] == 'yes';

                $fw_rules = $API->comm('/ip/firewall/filter/print');
                $config_actual['firewall_log'] = false;
                foreach ($fw_rules as $rule) {
                    if (strpos($rule['comment'] ?? '', 'MONITOREO') !== false) {
                        $config_actual['firewall_log'] = true;
                    }
                }

                $queues = $API->comm('/queue/simple/print');
                $config_actual['queue_stats'] = !empty($queues);

                $logs_recientes = $API->comm('/log/print', ['limit' => 50]);
                $config_actual['logs_disponibles'] = $logs_recientes;

            } catch (Exception $e) {
                $error = "Error: " . $e->getMessage();
            }

            $API->disconnect();
        } else {
            $error = "No se pudo conectar al MikroTik";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Configuración de Monitoreo - Code Monkeys</title>
    <link rel="stylesheet" href="../css/dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .monitoreo-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            margin-bottom: 30px;
        }

        .tipo-card {
            background: var(--card-bg);
            border: var(--glass-border);
            border-radius: var(--border-radius);
            padding: 20px;
            transition: var(--transition);
        }

        .tipo-card:hover {
            border-color: var(--primary);
            transform: translateY(-2px);
        }

        .tipo-header {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 1px solid var(--primary);
        }

        .tipo-header i {
            font-size: 2rem;
            color: var(--primary);
        }

        .tipo-header h3 {
            color: var(--light);
            font-size: 1.2rem;
        }

        .tipo-desc {
            color: var(--gray);
            margin-bottom: 15px;
            font-size: 0.9rem;
            min-height: 60px;
        }

        .tipo-estado {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            margin-bottom: 15px;
        }

        .estado-activo {
            background: rgba(0, 255, 157, 0.2);
            color: #00ff9d;
            border: 1px solid #00ff9d;
        }

        .estado-inactivo {
            background: rgba(255, 51, 102, 0.2);
            color: #ff3366;
            border: 1px solid #ff3366;
        }

        .btn-config {
            padding: 8px 16px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            transition: var(--transition);
            margin-right: 10px;
        }

        .btn-activar {
            background: var(--primary);
            color: var(--dark);
        }

        .btn-desactivar {
            background: #ff3366;
            color: white;
        }

        .btn-activar:hover,
        .btn-desactivar:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-glow);
        }

        .logs-container {
            background: var(--card-bg);
            border: var(--glass-border);
            border-radius: var(--border-radius);
            padding: 20px;
            max-height: 400px;
            overflow-y: auto;
        }

        .log-entry {
            padding: 8px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.05);
            font-family: monospace;
            font-size: 0.85rem;
        }

        .log-time {
            color: var(--gray);
            margin-right: 10px;
        }

        .log-topic {
            display: inline-block;
            padding: 2px 6px;
            border-radius: 4px;
            background: rgba(0, 255, 157, 0.1);
            color: var(--primary);
            margin-right: 10px;
            font-size: 0.7rem;
        }

        .log-message {
            color: var(--light);
        }

        .dns-highlight {
            color: #ffaa00;
            font-weight: 600;
        }

        .http-highlight {
            color: #00ff9d;
        }

        .https-highlight {
            color: #0066ff;
        }

        .selector-mikrotik {
            margin-bottom: 30px;
        }

        .badge-info {
            display: inline-block;
            background: rgba(0, 102, 255, 0.2);
            color: #0066ff;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 0.7rem;
            margin-left: 10px;
        }
    </style>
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
                <a href="mikrotiks_lista.php" class="nav-item"><i class="fas fa-network-wired"></i> MikroTiks</a>
                <a href="monitoreo_config.php" class="nav-item active"><i class="fas fa-chart-line"></i> Monitoreo</a>
                <a href="clientes_lista.php" class="nav-item"><i class="fas fa-users"></i> Clientes</a>
                <a href="logout.php" class="nav-item"><i class="fas fa-sign-out-alt"></i> Salir</a>
            </nav>
        </div>

        <div class="main-content">
            <div class="top-bar">
                <h1><i class="fas fa-chart-line"></i> Configuración de Monitoreo</h1>
                <div class="user-info">
                    <i class="fas fa-user-circle"></i> <span><?= $_SESSION['admin_name'] ?></span>
                </div>
            </div>

            <?php if ($mensaje): ?>
                <div class="alert alert-success"><?= $mensaje ?></div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="alert alert-error"><?= $error ?></div>
            <?php endif; ?>

            <!-- Selector de MikroTik -->
            <div class="selector-mikrotik">
                <form method="GET">
                    <select name="mikrotik" onchange="this.form.submit()" class="mikrotik-select">
                        <option value="">Seleccionar MikroTik</option>
                        <?php foreach ($mikrotiks as $m): ?>
                            <option value="<?= $m['id'] ?>" <?= $m['id'] == $mikrotik_id ? 'selected' : '' ?>>
                                <?= htmlspecialchars($m['nombre']) ?> (<?= $m['ip_address'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>

            <?php if ($mikrotik_id && !empty($mikrotik)): ?>
                <!-- Grid de opciones de monitoreo -->
                <div class="monitoreo-grid">
                    <!-- DNS Log -->
                    <div class="tipo-card">
                        <div class="tipo-header">
                            <i class="fas fa-dns"></i>
                            <h3>Log de DNS</h3>
                        </div>
                        <div class="tipo-desc">
                            Permite ver los dominios que consultan los clientes (facebook.com, youtube.com, etc.)
                        </div>
                        <div class="tipo-estado <?= $config_actual['dns_log'] ? 'estado-activo' : 'estado-inactivo' ?>">
                            <?= $config_actual['dns_log'] ? 'ACTIVO' : 'INACTIVO' ?>
                        </div>
                        <form method="POST" style="display: inline;">
                            <input type="hidden" name="accion"
                                value="<?= $config_actual['dns_log'] ? 'deshabilitar_dns_log' : 'habilitar_dns_log' ?>">
                            <button type="submit"
                                class="btn-config <?= $config_actual['dns_log'] ? 'btn-desactivar' : 'btn-activar' ?>">
                                <i class="fas <?= $config_actual['dns_log'] ? 'fa-times' : 'fa-check' ?>"></i>
                                <?= $config_actual['dns_log'] ? 'Deshabilitar' : 'Habilitar' ?>
                            </button>
                        </form>
                    </div>

                    <!-- Proxy Transparente (HTTP) -->
                    <div class="tipo-card">
                        <div class="tipo-header">
                            <i class="fas fa-globe"></i>
                            <h3>Proxy HTTP</h3>
                        </div>
                        <div class="tipo-desc">
                            Permite ver URLs completas de sitios HTTP (no HTTPS). Redirige el tráfico web.
                        </div>
                        <div class="tipo-estado <?= $config_actual['proxy'] ? 'estado-activo' : 'estado-inactivo' ?>">
                            <?= $config_actual['proxy'] ? 'ACTIVO' : 'INACTIVO' ?>
                        </div>
                        <form method="POST" style="display: inline;">
                            <input type="hidden" name="accion"
                                value="<?= $config_actual['proxy'] ? 'deshabilitar_proxy' : 'habilitar_proxy' ?>">
                            <button type="submit"
                                class="btn-config <?= $config_actual['proxy'] ? 'btn-desactivar' : 'btn-activar' ?>">
                                <i class="fas <?= $config_actual['proxy'] ? 'fa-times' : 'fa-check' ?>"></i>
                                <?= $config_actual['proxy'] ? 'Deshabilitar' : 'Habilitar' ?>
                            </button>
                        </form>
                    </div>

                    <!-- Firewall Log (IPs) -->
                    <div class="tipo-card">
                        <div class="tipo-header">
                            <i class="fas fa-shield-alt"></i>
                            <h3>Log de Firewall</h3>
                        </div>
                        <div class="tipo-desc">
                            Registra todas las conexiones de los clientes (direcciones IP visitadas).
                        </div>
                        <div
                            class="tipo-estado <?= $config_actual['firewall_log'] ? 'estado-activo' : 'estado-inactivo' ?>">
                            <?= $config_actual['firewall_log'] ? 'ACTIVO' : 'INACTIVO' ?>
                        </div>
                        <form method="POST" style="display: inline;">
                            <input type="hidden" name="accion"
                                value="<?= $config_actual['firewall_log'] ? 'deshabilitar_firewall_log' : 'habilitar_firewall_log' ?>">
                            <button type="submit"
                                class="btn-config <?= $config_actual['firewall_log'] ? 'btn-desactivar' : 'btn-activar' ?>">
                                <i class="fas <?= $config_actual['firewall_log'] ? 'fa-times' : 'fa-check' ?>"></i>
                                <?= $config_actual['firewall_log'] ? 'Deshabilitar' : 'Habilitar' ?>
                            </button>
                        </form>
                    </div>

                    <!-- Connection Tracking -->
                    <div class="tipo-card">
                        <div class="tipo-header">
                            <i class="fas fa-exchange-alt"></i>
                            <h3>Connection Tracking</h3>
                        </div>
                        <div class="tipo-desc">
                            Necesario para ver conexiones activas y estadísticas de tráfico en tiempo real.
                        </div>
                        <div
                            class="tipo-estado <?= $config_actual['connection_tracking'] ? 'estado-activo' : 'estado-inactivo' ?>">
                            <?= $config_actual['connection_tracking'] ? 'ACTIVO' : 'INACTIVO' ?>
                        </div>
                        <?php if (!$config_actual['connection_tracking']): ?>
                            <form method="POST" style="display: inline;">
                                <input type="hidden" name="accion" value="habilitar_connection_tracking">
                                <button type="submit" class="btn-config btn-activar">
                                    <i class="fas fa-check"></i> Habilitar
                                </button>
                            </form>
                        <?php else: ?>
                            <span class="badge-info">Ya activo</span>
                        <?php endif; ?>
                    </div>

                    <!-- Queue Stats -->
                    <div class="tipo-card">
                        <div class="tipo-header">
                            <i class="fas fa-chart-bar"></i>
                            <h3>Estadísticas de Colas</h3>
                        </div>
                        <div class="tipo-desc">
                            Habilita la recolección de estadísticas de consumo (MB descargados/subidos por cliente).
                        </div>
                        <div class="tipo-estado <?= $config_actual['queue_stats'] ? 'estado-activo' : 'estado-inactivo' ?>">
                            <?= $config_actual['queue_stats'] ? 'DISPONIBLE' : 'SIN DATOS' ?>
                        </div>
                        <form method="POST" style="display: inline;">
                            <input type="hidden" name="accion" value="habilitar_queue_stats">
                            <button type="submit" class="btn-config btn-activar">
                                <i class="fas fa-chart-line"></i> Verificar/Forzar Stats
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Logs en tiempo real -->
                <div class="card">
                    <div class="card-header">
                        <h2><i class="fas fa-history"></i> Logs en Tiempo Real</h2>
                        <form method="POST" style="display: inline;">
                            <input type="hidden" name="accion" value="limpiar_logs">
                            <button type="submit" class="btn-config btn-desactivar">
                                <i class="fas fa-trash"></i> Limpiar Logs
                            </button>
                        </form>
                    </div>
                    <div class="logs-container" id="logs-container">
                        <?php if (!empty($config_actual['logs_disponibles'])): ?>
                            <?php foreach ($config_actual['logs_disponibles'] as $log): ?>
                                <?php
                                $clase = '';
                                if (strpos($log['topics'] ?? '', 'dns') !== false)
                                    $clase = 'dns-highlight';
                                elseif (strpos($log['message'] ?? '', '80') !== false)
                                    $clase = 'http-highlight';
                                elseif (strpos($log['message'] ?? '', '443') !== false)
                                    $clase = 'https-highlight';
                                ?>
                                <div class="log-entry <?= $clase ?>">
                                    <span class="log-time"><?= htmlspecialchars($log['time'] ?? '') ?></span>
                                    <span class="log-topic"><?= htmlspecialchars($log['topics'] ?? '') ?></span>
                                    <span class="log-message"><?= htmlspecialchars($log['message'] ?? '') ?></span>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="log-entry">No hay logs disponibles</div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Script para auto-refresh de logs -->
                <script>
                    function actualizarLogs() {
                        fetch('api_logs.php?mikrotik=<?= $mikrotik_id ?>')
                            .then(response => response.text())
                            .then(html => {
                                document.getElementById('logs-container').innerHTML = html;
                            });
                    }
                    // Actualizar cada 5 segundos
                    setInterval(actualizarLogs, 5000);
                </script>
            <?php else: ?>
                <div class="alert alert-warning">
                    Selecciona un MikroTik para configurar el monitoreo
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>

</html>