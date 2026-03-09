<?php
session_start();
require_once 'conexion.php';
require_once 'routeros_api.class.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit();
}

$cliente_id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

// Obtener datos del cliente
$stmt = $conn->prepare("SELECT c.*, s.plan_id, s.ip_asignada, s.mac_address, 
                               s.puerto_mikrotik, s.fecha_activacion, s.fecha_corte,
                               p.nombre as plan_nombre, p.velocidad, p.precio,
                               m.nombre as mikrotik_nombre, m.ip_address as mikrotik_ip,
                               m.username, m.password, m.api_port
                        FROM clients c
                        INNER JOIN servicios s ON c.id = s.cliente_id
                        INNER JOIN planes p ON s.plan_id = p.id
                        LEFT JOIN mikrotiks m ON s.mikrotik_id = m.id
                        WHERE c.id = ?");
$stmt->execute([$cliente_id]);
$cliente = $stmt->fetch();

if (!$cliente) {
    header('Location: clientes_lista.php');
    exit();
}

// Obtener historial de pagos
$stmt = $conn->prepare("SELECT * FROM pagos WHERE servicio_id = (SELECT id FROM servicios WHERE cliente_id = ?) 
                        ORDER BY fecha_pago DESC LIMIT 10");
$stmt->execute([$cliente_id]);
$pagos = $stmt->fetchAll();

// Conectar al MikroTik para obtener estadísticas de consumo
$estadisticas = [];
$error_mikrotik = '';
$conexiones_activas = [];
$trafico_realtime = [];

if (!empty($cliente['mikrotik_id']) && !empty($cliente['ip_asignada'])) {
    $stmt = $conn->prepare("SELECT * FROM mikrotiks WHERE id = ?");
    $stmt->execute([$cliente['mikrotik_id']]);
    $mikrotik = $stmt->fetch();

    if ($mikrotik) {
        $API = new RouterosAPI();
        $API->debug = false;
        $API->port = $mikrotik['api_port'];
        $API->timeout = 5;

        if ($API->connect($mikrotik['ip_address'], $mikrotik['username'], $mikrotik['password'])) {

            // ============================================
            // 1. OBTENER QUEUE SIMPLE (CONSUMO ACUMULADO)
            // ============================================
            // DESPUÉS (con stats):
            // Obtener queue simple para este cliente - VERSIÓN CORREGIDA
            $queues = $API->comm('/queue/simple/print', [
                '?target' => $cliente['ip_asignada'] . '/32'
            ]);

            if (!empty($queues)) {
                $queue = $queues[0];

                // SOLUCIÓN: Obtener estadísticas por separado
                $queue_stats = $API->comm('/queue/simple/print', [
                    '?target' => $cliente['ip_asignada'] . '/32',
                    'stats' => 'yes'
                ]);

                if (!empty($queue_stats)) {
                    $queue = array_merge($queue, $queue_stats[0]);
                }

                // Ahora sí procesar los datos
                $bytes_in = intval($queue['bytes-in'] ?? 0);
                $bytes_out = intval($queue['bytes-out'] ?? 0);

                $estadisticas['consumo_mb'] = [
                    'descarga' => round($bytes_in / 1024 / 1024, 2),
                    'subida' => round($bytes_out / 1024 / 1024, 2),
                    'total' => round(($bytes_in + $bytes_out) / 1024 / 1024, 2)
                ];

                $estadisticas['queue'] = [
                    'bytes_in' => $bytes_in,
                    'bytes_out' => $bytes_out,
                    'max_limit' => $queue['max-limit'] ?? 'N/A'
                ];
            }
            // ============================================
            // 2. OBTENER CONEXIONES ACTIVAS (TRÁFICO EN TIEMPO REAL)
            // ============================================
            $conexiones = $API->comm('/ip/firewall/connection/print', [
                '?src-address' => $cliente['ip_asignada']
            ]);

            $conexiones_dst = $API->comm('/ip/firewall/connection/print', [
                '?dst-address' => $cliente['ip_asignada']
            ]);

            $todas_conexiones = array_merge($conexiones, $conexiones_dst);
            $conexiones_activas = [];

            foreach ($todas_conexiones as $conn) {
                // Filtrar conexiones válidas
                if (!empty($conn['src-address']) && !empty($conn['dst-address'])) {
                    // Extraer solo IPs (quitar puerto)
                    $src_parts = explode(':', $conn['src-address']);
                    $dst_parts = explode(':', $conn['dst-address']);

                    // Determinar dirección del tráfico
                    if (strpos($conn['src-address'], $cliente['ip_asignada']) === 0) {
                        // El cliente es origen (está navegando)
                        $conexiones_activas[] = [
                            'tipo' => 'salida',
                            'destino' => $dst_parts[0] ?? $conn['dst-address'],
                            'puerto_destino' => $dst_parts[1] ?? '',
                            'protocolo' => $conn['protocol'] ?? 'tcp',
                            'bytes' => $conn['bytes'] ?? 0,
                            'tiempo' => $conn['timeout'] ?? ''
                        ];
                    } else {
                        // El cliente es destino (alguien le envía datos)
                        $conexiones_activas[] = [
                            'tipo' => 'entrada',
                            'origen' => $src_parts[0] ?? $conn['src-address'],
                            'puerto_origen' => $src_parts[1] ?? '',
                            'protocolo' => $conn['protocol'] ?? 'tcp',
                            'bytes' => $conn['bytes'] ?? 0,
                            'tiempo' => $conn['timeout'] ?? ''
                        ];
                    }
                }
            }

            $estadisticas['conexiones_activas'] = count($conexiones_activas);
            $estadisticas['conexiones_detalle'] = array_slice($conexiones_activas, 0, 20); // Últimas 20 conexiones

            // ============================================
            // 3. OBTENER TRÁFICO CON TORCH (MÁS DETALLADO)
            // NOTA: Esto es más complejo y puede no estar disponible vía API
            // ============================================

            // Intentar obtener estadísticas de firewall
            $fw_stats = $API->comm('/ip/firewall/filter/print', [
                '?src-address' => $cliente['ip_asignada']
            ]);

            // Obtener ARP entry
            $arp = $API->comm('/ip/arp/print', [
                '?address' => $cliente['ip_asignada']
            ]);
            $estadisticas['arp'] = $arp[0] ?? null;

            $API->disconnect();
        } else {
            $error_mikrotik = "No se pudo conectar al MikroTik para obtener estadísticas en tiempo real";
        }
    }
}

// Procesar fechas
$fecha_corte = strtotime($cliente['fecha_corte']);
$dias_restantes = ceil(($fecha_corte - time()) / (60 * 60 * 24));
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detalle Cliente - <?= htmlspecialchars($cliente['nombre1']) ?></title>
    <link rel="stylesheet" href="../css/dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .cliente-detalle {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
            margin-bottom: 30px;
        }

        .detalle-card {
            background: var(--card-bg);
            border: var(--glass-border);
            border-radius: var(--border-radius);
            padding: 20px;
        }

        .detalle-card h3 {
            color: var(--primary);
            margin-bottom: 15px;
            border-bottom: 1px solid var(--primary);
            padding-bottom: 10px;
        }

        .info-row {
            display: flex;
            margin-bottom: 10px;
            padding: 5px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.05);
        }

        .info-label {
            width: 140px;
            color: var(--gray);
        }

        .info-value {
            flex: 1;
            color: var(--light);
            font-weight: 500;
        }

        .badge-estado {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
        }

        .badge-activo {
            background: rgba(0, 255, 157, 0.2);
            color: #00ff9d;
            border: 1px solid #00ff9d;
        }

        .badge-suspendido {
            background: rgba(255, 170, 0, 0.2);
            color: #ffaa00;
            border: 1px solid #ffaa00;
        }

        .badge-cortado {
            background: rgba(255, 51, 102, 0.2);
            color: #ff3366;
            border: 1px solid #ff3366;
        }

        .stats-consumo {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
            margin: 20px 0;
        }

        .consumo-item {
            text-align: center;
            padding: 15px;
            background: rgba(0, 255, 157, 0.05);
            border-radius: 10px;
        }

        .consumo-valor {
            font-size: 2rem;
            font-weight: 700;
            color: var(--primary);
        }

        .consumo-label {
            color: var(--gray);
            font-size: 0.9rem;
        }

        .velocidad-actual {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-top: 10px;
        }

        .velocidad-item {
            text-align: center;
            padding: 10px;
            background: rgba(0, 102, 255, 0.1);
            border-radius: 8px;
        }

        .velocidad-valor {
            font-size: 1.3rem;
            font-weight: 600;
            color: var(--secondary);
        }

        .pagos-table {
            width: 100%;
            border-collapse: collapse;
        }

        .pagos-table th {
            text-align: left;
            padding: 10px;
            background: rgba(0, 0, 0, 0.3);
            color: var(--gray);
        }

        .pagos-table td {
            padding: 10px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.05);
        }

        .conexiones-container {
            max-height: 300px;
            overflow-y: auto;
            margin-top: 15px;
        }

        .conexion-item {
            padding: 8px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.05);
            font-size: 0.9rem;
        }

        .conexion-salida {
            color: #ffaa00;
        }

        .conexion-entrada {
            color: #00ff9d;
        }

        .protocolo-badge {
            display: inline-block;
            padding: 2px 6px;
            border-radius: 4px;
            background: rgba(255, 255, 255, 0.1);
            font-size: 0.75rem;
            margin-left: 5px;
        }

        .text-danger {
            color: #ff3366;
        }

        .text-warning {
            color: #ffaa00;
        }
    </style>
</head>

<body>
    <div class="dashboard">
        <div class="sidebar">[... sidebar ...]</div>

        <div class="main-content">
            <div class="top-bar">
                <h1><i class="fas fa-user"></i> Detalle del Cliente</h1>
                <div class="user-info">
                    <i class="fas fa-user-circle"></i> <span><?= $_SESSION['admin_name'] ?></span>
                </div>
            </div>

            <div class="cliente-detalle">
                <!-- Información Personal -->
                <div class="detalle-card">
                    <h3><i class="fas fa-user"></i> Información Personal</h3>
                    <div class="info-row">
                        <span class="info-label">Nombre:</span>
                        <span
                            class="info-value"><?= htmlspecialchars($cliente['nombre1'] . ' ' . $cliente['nombre2'] . ' ' . $cliente['apellido_paterno'] . ' ' . $cliente['apellido_materno']) ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Teléfono:</span>
                        <span class="info-value"><?= htmlspecialchars($cliente['telefono'] ?? 'No registrado') ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Dirección:</span>
                        <span
                            class="info-value"><?= htmlspecialchars($cliente['direccion'] . ', ' . $cliente['colonia']) ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Estado:</span>
                        <span class="info-value">
                            <span class="badge-estado badge-<?= $cliente['estado'] ?>">
                                <?= strtoupper($cliente['estado']) ?>
                            </span>
                        </span>
                    </div>
                </div>

                <!-- Información del Plan -->
                <div class="detalle-card">
                    <h3><i class="fas fa-tachometer-alt"></i> Plan Contratado</h3>
                    <div class="info-row">
                        <span class="info-label">Plan:</span>
                        <span class="info-value"><?= htmlspecialchars($cliente['plan_nombre']) ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Velocidad:</span>
                        <span class="info-value"><?= $cliente['velocidad'] ?> (<?= $cliente['precio'] ?>)</span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">MikroTik:</span>
                        <span
                            class="info-value"><?= htmlspecialchars($cliente['mikrotik_nombre'] ?? 'No asignado') ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">IP Asignada:</span>
                        <span class="info-value"><?= $cliente['ip_asignada'] ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">MAC Address:</span>
                        <span class="info-value"><?= $cliente['mac_address'] ?? 'No registrada' ?></span>
                    </div>
                </div>

                <!-- Estado del Servicio -->
                <div class="detalle-card">
                    <h3><i class="fas fa-calendar-alt"></i> Estado del Servicio</h3>
                    <div class="info-row">
                        <span class="info-label">Activación:</span>
                        <span class="info-value"><?= date('d/m/Y', strtotime($cliente['fecha_activacion'])) ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Corte:</span>
                        <span class="info-value"><?= date('d/m/Y', strtotime($cliente['fecha_corte'])) ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Días restantes:</span>
                        <span
                            class="info-value <?= $dias_restantes < 0 ? 'text-danger' : ($dias_restantes < 5 ? 'text-warning' : '') ?>">
                            <?= $dias_restantes < 0 ? abs($dias_restantes) . ' días vencido' : $dias_restantes . ' días' ?>
                        </span>
                    </div>
                </div>

                <!-- Consumo en Tiempo Real -->
                <div class="detalle-card">
                    <h3><i class="fas fa-chart-line"></i> Consumo en Tiempo Real</h3>

                    <?php if (isset($estadisticas['consumo_mb'])): ?>
                        <div class="stats-consumo">
                            <div class="consumo-item">
                                <div class="consumo-valor"><?= $estadisticas['consumo_mb']['descarga'] ?></div>
                                <div class="consumo-label">MB Descargados</div>
                            </div>
                            <div class="consumo-item">
                                <div class="consumo-valor"><?= $estadisticas['consumo_mb']['subida'] ?></div>
                                <div class="consumo-label">MB Subidos</div>
                            </div>
                            <div class="consumo-item">
                                <div class="consumo-valor"><?= $estadisticas['consumo_mb']['total'] ?></div>
                                <div class="consumo-label">MB Totales</div>
                            </div>
                        </div>

                        <?php if (!empty($estadisticas['velocidad_actual'])): ?>
                            <div class="velocidad-actual">
                                <div class="velocidad-item">
                                    <div class="velocidad-valor"><?= $estadisticas['velocidad_actual']['descarga_mbps'] ?> Mbps
                                    </div>
                                    <div class="consumo-label">Velocidad Descarga</div>
                                </div>
                                <div class="velocidad-item">
                                    <div class="velocidad-valor"><?= $estadisticas['velocidad_actual']['subida_mbps'] ?> Mbps
                                    </div>
                                    <div class="consumo-label">Velocidad Subida</div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="info-row">
                            <span class="info-label">Conexiones activas:</span>
                            <span class="info-value"><?= $estadisticas['conexiones_activas'] ?? 0 ?></span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Límite de velocidad:</span>
                            <span
                                class="info-value"><?= $estadisticas['queue']['max_limit'] ?? $cliente['velocidad'] ?></span>
                        </div>
                    <?php else: ?>
                        <p class="text-gray">No hay datos de consumo disponibles</p>
                        <?php if ($error_mikrotik): ?>
                            <p class="text-danger"><i class="fas fa-exclamation-triangle"></i> <?= $error_mikrotik ?></p>
                        <?php endif; ?>

                        <!-- Mostrar al menos datos básicos -->
                        <div class="stats-consumo">
                            <div class="consumo-item">
                                <div class="consumo-valor">0</div>
                                <div class="consumo-label">MB Descargados</div>
                            </div>
                            <div class="consumo-item">
                                <div class="consumo-valor">0</div>
                                <div class="consumo-label">MB Subidos</div>
                            </div>
                            <div class="consumo-item">
                                <div class="consumo-valor">0</div>
                                <div class="consumo-label">MB Totales</div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Conexiones Activas Detalladas -->
            <?php if (!empty($conexiones_activas)): ?>
                <div class="card">
                    <div class="card-header">
                        <h2><i class="fas fa-network-wired"></i> Conexiones Activas</h2>
                        <span class="badge"><?= count($conexiones_activas) ?> conexiones</span>
                    </div>
                    <div class="conexiones-container">
                        <?php foreach ($conexiones_activas as $conn): ?>
                            <div class="conexion-item">
                                <?php if ($conn['tipo'] == 'salida'): ?>
                                    <span class="conexion-salida"><i class="fas fa-arrow-up"></i> SALIDA</span>
                                    <strong>→ <?= $conn['destino'] ?></strong>
                                    <?php if (!empty($conn['puerto_destino'])): ?>
                                        <span class="protocolo-badge">Puerto <?= $conn['puerto_destino'] ?></span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="conexion-entrada"><i class="fas fa-arrow-down"></i> ENTRADA</span>
                                    <strong>← <?= $conn['origen'] ?></strong>
                                    <?php if (!empty($conn['puerto_origen'])): ?>
                                        <span class="protocolo-badge">Puerto <?= $conn['puerto_origen'] ?></span>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <span class="protocolo-badge"><?= strtoupper($conn['protocolo']) ?></span>
                                <small style="color: var(--gray); float: right;">
                                    <?= round($conn['bytes'] / 1024, 1) ?> KB
                                </small>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Historial de Pagos -->
            <div class="card">
                <div class="card-header">
                    <h2><i class="fas fa-history"></i> Historial de Pagos</h2>
                    <a href="pago_registrar.php?cliente_id=<?= $cliente['id'] ?>" class="btn-primary">
                        <i class="fas fa-plus"></i> Registrar Pago
                    </a>
                </div>
                <table class="clientes-table">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Monto</th>
                            <th>Periodo</th>
                            <th>Método</th>
                            <th>Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($pagos)): ?>
                            <?php foreach ($pagos as $pago): ?>
                                <tr>
                                    <td><?= date('d/m/Y', strtotime($pago['fecha_pago'])) ?></td>
                                    <td>$<?= number_format($pago['monto'], 2) ?></td>
                                    <td><?= date('d/m/Y', strtotime($pago['periodo_inicio'])) ?> -
                                        <?= date('d/m/Y', strtotime($pago['periodo_fin'])) ?>
                                    </td>
                                    <td><?= ucfirst($pago['metodo_pago']) ?></td>
                                    <td><span class="badge badge-success">Pagado</span></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="empty-table">No hay pagos registrados</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="form-actions" style="margin-top: 20px;">
                <a href="clientes_lista.php" class="btn-secondary"><i class="fas fa-arrow-left"></i> Volver</a>
                <a href="editar_cliente.php?id=<?= $cliente['id'] ?>" class="btn-primary"><i class="fas fa-edit"></i>
                    Editar</a>
                <a href="pago_registrar.php?cliente_id=<?= $cliente['id'] ?>" class="btn-success"><i
                        class="fas fa-dollar-sign"></i> Registrar Pago</a>
                <a href="eliminar_cliente.php?id=<?= $cliente['id'] ?>" class="btn-danger"
                    onclick="return confirm('¿Eliminar este cliente?')"><i class="fas fa-trash"></i> Eliminar</a>
            </div>
        </div>
    </div>
</body>

</html>