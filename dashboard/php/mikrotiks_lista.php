<?php
session_start();
require_once 'conexion.php';
require_once 'routeros_api.class.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: php/login.php');
    exit();
}

// Obtener mensajes de sesión (si existen)
$mensaje = $_SESSION['mensaje'] ?? '';
$tipo_mensaje = $_SESSION['tipo_mensaje'] ?? '';
unset($_SESSION['mensaje']);
unset($_SESSION['tipo_mensaje']);

// Obtener TODOS los MikroTiks configurados
$stmt = $conn->query("SELECT * FROM mikrotiks WHERE estado = 1 ORDER BY nombre");
$mikrotiks = $stmt->fetchAll();

// PROCESAR EN LOTES PARA EVITAR TIMEOUT
$tiempo_inicio = microtime(true);
$tiempo_maximo = 25; // Dejar 5 segundos de margen (30-5=25)
$lote_actual = 0;
$tamano_lote = 2; // Procesar 2 MikroTiks por lote

// Función para verificar tiempo restante
function tiempoRestante($inicio, $maximo)
{
    return (microtime(true) - $inicio) < $maximo;
}

// Función para obtener datos del MikroTik con timeout reducido
function obtenerDatosMikrotik($mikrotik)
{
    $API = new RouterosAPI();
    $API->debug = false;
    $API->port = $mikrotik['api_port'];
    $API->timeout = 3; // Timeout reducido para no demorar
    $API->attempts = 2; // Solo 2 intentos
    $API->delay = 1; // Delay de 1 segundo

    $datos = [
        'conectado' => false,
        'version' => 'N/A',
        'uptime' => 'N/A',
        'cpu' => '0',
        'modelo' => 'N/A',
        'identity' => 'N/A',
        'clientes' => 0
    ];

    try {
        if ($API->connect($mikrotik['ip_address'], $mikrotik['username'], $mikrotik['password'])) {
            $datos['conectado'] = true;

            // Obtener información básica (con timeout individual)
            $resource = $API->comm('/system/resource/print');
            $identity = $API->comm('/system/identity/print');

            $datos['version'] = $resource[0]['version'] ?? 'N/A';
            $datos['uptime'] = $resource[0]['uptime'] ?? 'N/A';
            $datos['cpu'] = $resource[0]['cpu-load'] ?? '0';
            $datos['modelo'] = $resource[0]['board-name'] ?? 'N/A';
            $datos['identity'] = $identity[0]['name'] ?? 'N/A';

            // Obtener clientes DHCP (solo si hay tiempo)
            $leases = $API->comm('/ip/dhcp-server/lease/print', ['?status' => 'bound']);
            $datos['clientes'] = count($leases);

            $API->disconnect();
        }
    } catch (Exception $e) {
        // Error silencioso
    }

    return $datos;
}

// Procesar MikroTiks en lotes
$resultados = [];
$indice = 0;

while ($indice < count($mikrotiks) && tiempoRestante($tiempo_inicio, $tiempo_maximo)) {
    $mikrotik = $mikrotiks[$indice];
    $datos = obtenerDatosMikrotik($mikrotik);
    $resultados[$indice] = array_merge($mikrotik, $datos);
    $indice++;

    // Pequeña pausa entre conexiones para no saturar
    usleep(500000); // 0.5 segundos
}

// Si quedan MikroTiks sin procesar, marcar como "no verificados"
while ($indice < count($mikrotiks)) {
    $mikrotik = $mikrotiks[$indice];
    $resultados[$indice] = array_merge($mikrotik, [
        'conectado' => false,
        'version' => 'No verificado',
        'uptime' => 'Timeout',
        'cpu' => '0',
        'modelo' => $mikrotik['modelo'] ?? 'N/A',
        'identity' => $mikrotik['nombre'],
        'clientes' => 0
    ]);
    $indice++;
}

$mikrotiks = $resultados;

// Contar estadísticas después del procesamiento
$total_mikrotiks = count($mikrotiks);
$conectados = count(array_filter($mikrotiks, fn($m) => $m['conectado'] === true));
$desconectados = count(array_filter($mikrotiks, fn($m) => $m['conectado'] === false));
$total_clientes = array_sum(array_column($mikrotiks, 'clientes'));

// Tiempo de procesamiento para debug
$tiempo_total = round(microtime(true) - $tiempo_inicio, 2);
// echo "<!-- Tiempo de procesamiento: {$tiempo_total} segundos -->";
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MikroTiks - Code Monkeys</title>
    <link rel="stylesheet" href="../css/mikrotik-lista.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Estilos adicionales para mejor feedback visual */
        .tiempo-procesamiento {
            font-size: 0.8rem;
            color: #6c757d;
            margin-left: 10px;
        }

        .no-verificado {
            background-color: #fff3cd !important;
            border-left: 4px solid #ffc107;
        }

        .timeout-badge {
            background-color: #ffc107;
            color: #856404;
            padding: 2px 8px;
            border-radius: 4px;
            font-size: 0.75rem;
            font-weight: 600;
            display: inline-block;
        }

        .card-footer .tiempo-info {
            font-size: 0.7rem;
            color: #6c757d;
            text-align: right;
            margin-top: 5px;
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

        <!-- Main Content -->
        <div class="main-content">
            <div class="top-bar">
                <h1>
                    <i class="fas fa-network-wired"></i> MikroTiks
                    <span class="tiempo-procesamiento">(<?= $tiempo_total ?>s)</span>
                </h1>
                <div class="top-bar-right">
                    <div class="user-info">
                        <i class="fas fa-user-circle"></i>
                        <span><?= htmlspecialchars($_SESSION['admin_name']) ?></span>
                    </div>
                </div>
            </div>

            <!-- Mensajes de alerta -->
            <?php if ($mensaje): ?>
                <div class="alert alert-<?= $tipo_mensaje ?>" id="alerta-mensaje">
                    <i class="fas fa-<?= $tipo_mensaje == 'success' ? 'check-circle' : 'exclamation-circle' ?>"></i>
                    <?= htmlspecialchars($mensaje) ?>
                </div>
            <?php endif; ?>

            <!-- Action Bar -->
            <div class="action-bar">
                <a href="test_mikrotik.php" class="btn-primary">
                    <i class="fas fa-plus-circle"></i> Agregar Nuevo MikroTik
                </a>
                <?php if ($indice < count($mikrotiks)): ?>
                    <span class="timeout-badge">
                        <i class="fas fa-clock"></i> Algunos routers no se verificaron por timeout
                    </span>
                <?php endif; ?>
            </div>

            <!-- Stats Resumen -->
            <div class="stats-resumen">
                <div class="stat-resumen-card">
                    <div class="stat-resumen-icon">
                        <i class="fas fa-server"></i>
                    </div>
                    <div class="stat-resumen-info">
                        <span class="stat-resumen-value"><?= $total_mikrotiks ?></span>
                        <span class="stat-resumen-label">Total Routers</span>
                    </div>
                </div>

                <div class="stat-resumen-card">
                    <div class="stat-resumen-icon success">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div class="stat-resumen-info">
                        <span class="stat-resumen-value"><?= $conectados ?></span>
                        <span class="stat-resumen-label">Conectados</span>
                    </div>
                </div>

                <div class="stat-resumen-card">
                    <div class="stat-resumen-icon warning">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                    <div class="stat-resumen-info">
                        <span class="stat-resumen-value"><?= $desconectados ?></span>
                        <span class="stat-resumen-label">Desconectados</span>
                    </div>
                </div>

                <div class="stat-resumen-card">
                    <div class="stat-resumen-icon info">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-resumen-info">
                        <span class="stat-resumen-value"><?= $total_clientes ?></span>
                        <span class="stat-resumen-label">Clientes Totales</span>
                    </div>
                </div>
            </div>

            <!-- Grid de MikroTiks -->
            <div class="mikrotiks-grid">
                <?php if (empty($mikrotiks)): ?>
                    <div class="empty-state">
                        <i class="fas fa-network-wired"></i>
                        <h3>No hay MikroTiks configurados</h3>
                        <p>Comienza agregando tu primer router</p>
                        <a href="test_mikrotik.php" class="btn-primary">
                            <i class="fas fa-plus-circle"></i> Agregar MikroTik
                        </a>
                    </div>
                <?php else: ?>
                    <?php foreach ($mikrotiks as $m): ?>
                        <?php
                        $clase_adicional = '';
                        if ($m['version'] === 'No verificado') {
                            $clase_adicional = 'no-verificado';
                        }
                        ?>
                        <div
                            class="mikrotik-card <?= $m['conectado'] ? 'conectado' : 'desconectado' ?> <?= $clase_adicional ?>">
                            <div class="card-header">
                                <div class="status-indicator"></div>
                                <h3><?= htmlspecialchars($m['nombre']) ?></h3>
                                <div class="card-actions">
                                    <a href="editar_mikrotic.php?id=<?= $m['id'] ?>" class="btn-icon" title="Editar">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <a href="mikrotik_test_conexion.php?id=<?= $m['id'] ?>" class="btn-icon"
                                        title="Probar conexión">
                                        <i class="fas fa-sync-alt"></i>
                                    </a>
                                </div>
                            </div>

                            <div class="card-body">
                                <!-- IP y Puerto -->
                                <div class="info-row">
                                    <i class="fas fa-ip"></i>
                                    <span class="label">IP:</span>
                                    <span class="value"><?= $m['ip_address'] ?>:<?= $m['api_port'] ?></span>
                                </div>

                                <!-- Ubicación -->
                                <div class="info-row">
                                    <i class="fas fa-map-marker-alt"></i>
                                    <span class="label">Ubicación:</span>
                                    <span class="value"><?= htmlspecialchars($m['ubicacion'] ?? 'No especificada') ?></span>
                                </div>

                                <!-- Identity en MikroTik -->
                                <div class="info-row">
                                    <i class="fas fa-tag"></i>
                                    <span class="label">Identity:</span>
                                    <span class="value"><?= htmlspecialchars($m['identity']) ?></span>
                                </div>

                                <?php if ($m['conectado']): ?>
                                    <!-- Modelo -->
                                    <div class="info-row">
                                        <i class="fas fa-microchip"></i>
                                        <span class="label">Modelo:</span>
                                        <span class="value"><?= htmlspecialchars($m['modelo']) ?></span>
                                    </div>

                                    <!-- Versión -->
                                    <div class="info-row">
                                        <i class="fas fa-code-branch"></i>
                                        <span class="label">Versión:</span>
                                        <span class="value"><?= $m['version'] ?></span>
                                    </div>

                                    <!-- Uptime -->
                                    <div class="info-row">
                                        <i class="fas fa-clock"></i>
                                        <span class="label">Uptime:</span>
                                        <span class="value"><?= $m['uptime'] ?></span>
                                    </div>

                                    <!-- CPU -->
                                    <div class="info-row">
                                        <i class="fas fa-tachometer-alt"></i>
                                        <span class="label">CPU:</span>
                                        <span class="value"><?= $m['cpu'] ?>%</span>
                                    </div>

                                    <!-- Clientes DHCP -->
                                    <div class="info-row">
                                        <i class="fas fa-users"></i>
                                        <span class="label">Clientes:</span>
                                        <span class="value"><?= $m['clientes'] ?> conectados</span>
                                    </div>

                                    <div class="status-badge conectado">
                                        <i class="fas fa-check-circle"></i> Conectado
                                    </div>
                                <?php else: ?>
                                    <?php if ($m['version'] === 'No verificado'): ?>
                                        <div class="info-row">
                                            <i class="fas fa-clock"></i>
                                            <span class="label">Estado:</span>
                                            <span class="value warning">Timeout (no verificado)</span>
                                        </div>
                                        <div class="status-badge timeout">
                                            <i class="fas fa-hourglass-half"></i> No verificado
                                        </div>
                                    <?php else: ?>
                                        <div class="info-row">
                                            <i class="fas fa-exclamation-triangle"></i>
                                            <span class="label">Estado:</span>
                                            <span class="value error">No responde</span>
                                        </div>
                                        <div class="status-badge desconectado">
                                            <i class="fas fa-times-circle"></i> Desconectado
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>

                            <div class="card-footer">
                                <a href="dashboard.php?mikrotik=<?= $m['id'] ?>" class="btn-select">
                                    <i class="fas fa-arrow-right"></i> Ver Dashboard
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <!-- Card para agregar nuevo -->
                    <div class="mikrotik-card add-card">
                        <div class="card-body">
                            <i class="fas fa-plus-circle add-icon"></i>
                            <h3>Agregar MikroTik</h3>
                            <p>Configura un nuevo router</p>
                            <a href="test_mikrotik.php" class="btn-add">
                                <i class="fas fa-plus"></i> Nuevo
                            </a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($indice < count($mikrotiks)): ?>
                <div class="alert alert-warning" style="margin-top: 20px;">
                    <i class="fas fa-info-circle"></i>
                    Solo se verificaron <?= $indice ?> de <?= count($mikrotiks) ?> routers debido al límite de tiempo.
                    Los routers restantes se mostrarán como "No verificados".
                    <a href="mikrotiks_lista.php" style="margin-left: 10px; color: #856404; font-weight: bold;">
                        <i class="fas fa-sync-alt"></i> Reintentar
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Auto-ocultar alertas después de 5 segundos
        setTimeout(() => {
            document.querySelectorAll('.alert').forEach(alert => {
                if (alert.id !== 'alerta-mensaje') return;
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            });
        }, 5000);
    </script>
</body>

</html>