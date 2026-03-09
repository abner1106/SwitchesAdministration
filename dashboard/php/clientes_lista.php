<?php
session_start();
require_once 'conexion.php';
require_once 'routeros_api.class.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit();
}

// Obtener todos los clientes con sus servicios y pagos
$query = "
    SELECT 
        c.*,
        s.id as servicio_id,
        s.ip_asignada,
        s.mac_address,
        s.puerto_mikrotik,
        s.fecha_activacion,
        s.fecha_corte,
        s.estado as estado_servicio,
        s.mikrotik_id,
        p.id as plan_id,
        p.nombre as plan_nombre,
        p.velocidad,
        p.precio,
        m.nombre as mikrotik_nombre,
        m.ip_address as mikrotik_ip,
        (SELECT COUNT(*) FROM pagos WHERE servicio_id = s.id AND estado = 'pendiente') as pagos_pendientes,
        (SELECT MAX(fecha_pago) FROM pagos WHERE servicio_id = s.id) as ultimo_pago,
        DATEDIFF(s.fecha_corte, CURDATE()) as dias_restantes
    FROM clients c
    INNER JOIN servicios s ON c.id = s.cliente_id
    INNER JOIN planes p ON s.plan_id = p.id
    LEFT JOIN mikrotiks m ON s.mikrotik_id = m.id
    ORDER BY 
        CASE 
            WHEN s.fecha_corte < CURDATE() THEN 0  -- Morosos primero
            WHEN s.fecha_corte = CURDATE() THEN 1  -- Vencen hoy
            ELSE 2                                   -- Al día
        END,
        s.fecha_corte ASC,  -- Los más atrasados primero
        c.nombre1 ASC
";

$stmt = $conn->prepare($query);
$stmt->execute();
$clientes = $stmt->fetchAll();

// Estadísticas
$stats = [
    'total' => count($clientes),
    'morosos' => 0,
    'al_dia' => 0,
    'por_vencer' => 0
];

foreach ($clientes as $cliente) {
    if ($cliente['dias_restantes'] < 0) {
        $stats['morosos']++;
    } elseif ($cliente['dias_restantes'] <= 5 && $cliente['dias_restantes'] >= 0) {
        $stats['por_vencer']++;
    } else {
        $stats['al_dia']++;
    }
}
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Clientes - Code Monkeys</title>
    <link rel="stylesheet" href="../css/clientes_lista.css">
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
                <a href="clientes_agregar.php" class="nav-item">
                    <i class="fas fa-user-plus"></i> Agregar Cliente
                </a>
                <a href="clientes_lista.php" class="nav-item active">
                    <i class="fas fa-users"></i> Lista Clientes
                </a>
                <a href="pagos.php" class="nav-item">
                    <i class="fas fa-dollar-sign"></i> Pagos
                </a>
                <a href="planes.php" class="nav-item">
                    <i class="fas fa-tags"></i> Planes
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
                <h1><i class="fas fa-users"></i> Clientes</h1>
                <div class="top-bar-right">
                    <div class="search-box">
                        <i class="fas fa-search"></i>
                        <input type="text" id="searchInput" placeholder="Buscar cliente...">
                    </div>
                    <div class="user-info">
                        <i class="fas fa-user-circle"></i>
                        <span>
                            <?= htmlspecialchars($_SESSION['admin_name']) ?>
                        </span>
                    </div>
                </div>
            </div>

            <!-- Stats Cards -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon total">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-info">
                        <span class="stat-value">
                            <?= $stats['total'] ?>
                        </span>
                        <span class="stat-label">Total Clientes</span>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon danger">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                    <div class="stat-info">
                        <span class="stat-value">
                            <?= $stats['morosos'] ?>
                        </span>
                        <span class="stat-label">Morosos</span>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon warning">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="stat-info">
                        <span class="stat-value">
                            <?= $stats['por_vencer'] ?>
                        </span>
                        <span class="stat-label">Por Vencer (5 días)</span>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon success">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div class="stat-info">
                        <span class="stat-value">
                            <?= $stats['al_dia'] ?>
                        </span>
                        <span class="stat-label">Al Día</span>
                    </div>
                </div>
            </div>

            <!-- Filtros -->
            <div class="filters-bar">
                <button class="filter-btn active" data-filter="todos">Todos</button>
                <button class="filter-btn" data-filter="morosos">Morosos</button>
                <button class="filter-btn" data-filter="por-vencer">Por Vencer</button>
                <button class="filter-btn" data-filter="al-dia">Al Día</button>
                <select class="filter-select" id="planFilter">
                    <option value="">Todos los planes</option>
                    <option value="20M">Básico 20M</option>
                    <option value="50M">Estándar 50M</option>
                    <option value="75M">Plus 75M</option>
                    <option value="100M">Premium 100M</option>
                </select>
            </div>

            <!-- Tabla de Clientes -->
            <div class="table-container">
                <table class="clientes-table">
                    <thead>
                        <tr>
                            <th>Cliente</th>
                            <th>Contacto</th>
                            <th>Plan</th>
                            <th>IP / Puerto</th>
                            <th>MikroTik</th>
                            <th>Vencimiento</th>
                            <th>Estado</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="clientesTableBody">
                        <?php foreach ($clientes as $cliente):
                            $estado_clase = '';
                            $estado_texto = '';

                            if ($cliente['dias_restantes'] < 0) {
                                $estado_clase = 'moroso';
                                $estado_texto = 'MOROSO';
                            } elseif ($cliente['dias_restantes'] == 0) {
                                $estado_clase = 'vencido';
                                $estado_texto = 'VENCE HOY';
                            } elseif ($cliente['dias_restantes'] <= 5) {
                                $estado_clase = 'por-vencer';
                                $estado_texto = 'POR VENCER';
                            } else {
                                $estado_clase = 'activo';
                                $estado_texto = 'ACTIVO';
                            }
                            ?>
                            <tr data-plan="<?= $cliente['velocidad'] ?>" data-estado="<?= $estado_clase ?>">
                                <td>
                                    <div class="cliente-info">
                                        <strong>
                                            <?= htmlspecialchars($cliente['nombre1'] . ' ' . $cliente['apellido_paterno']) ?>
                                        </strong>
                                        <small>
                                            <?= htmlspecialchars($cliente['colonia']) ?>
                                        </small>
                                    </div>
                                </td>
                                <td>
                                    <div class="contacto-info">
                                        <?php if ($cliente['telefono']): ?>
                                            <span><i class="fas fa-phone"></i>
                                                <?= htmlspecialchars($cliente['telefono']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="plan-info">
                                        <strong>
                                            <?= htmlspecialchars($cliente['plan_nombre']) ?>
                                        </strong>
                                        <small>
                                            <?= $cliente['velocidad'] ?> | $
                                            <?= number_format($cliente['precio'], 2) ?>
                                        </small>
                                    </div>
                                </td>
                                <td>
                                    <div class="ip-info">
                                        <span class="ip">
                                            <?= $cliente['ip_asignada'] ?: 'Sin IP' ?>
                                        </span>
                                        <?php if ($cliente['puerto_mikrotik']): ?>
                                            <small>Puerto:
                                                <?= $cliente['puerto_mikrotik'] ?>
                                            </small>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="mikrotik-info">
                                        <small>
                                            <?= htmlspecialchars($cliente['mikrotik_nombre'] ?: 'N/A') ?>
                                        </small>
                                    </div>
                                </td>
                                <td>
                                    <div class="fecha-info">
                                        <span class="fecha">
                                            <?= date('d/m/Y', strtotime($cliente['fecha_corte'])) ?>
                                        </span>
                                        <span class="dias <?= $estado_clase ?>">
                                            <?= $cliente['dias_restantes'] < 0 ? abs($cliente['dias_restantes']) . ' días atrasado' : $cliente['dias_restantes'] . ' días' ?>
                                        </span>
                                    </div>
                                </td>
                                <td>
                                    <span class="estado-badge <?= $estado_clase ?>">
                                        <?= $estado_texto ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="acciones">
                                        <a href="visualizar_cliente.php?id=<?= $cliente['id'] ?>" class="btn-icon"
                                            title="Ver detalles">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        <a href="editar_cliente.php?id=<?= $cliente['id'] ?>" class="btn-icon"
                                            title="Editar">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <a href="pago_registrar.php?cliente_id=<?= $cliente['id'] ?>"
                                            class="btn-icon success" title="Registrar pago">
                                            <i class="fas fa-dollar-sign"></i>
                                        </a>
                                        <?php if ($cliente['dias_restantes'] < 0): ?>
                                            <a href="cliente_suspender.php?id=<?= $cliente['id'] ?>" class="btn-icon warning"
                                                title="Suspender servicio" onclick="return confirm('¿Suspender servicio?')">
                                                <i class="fas fa-pause"></i>
                                            </a>
                                        <?php endif; ?>
                                        <a href="eliminar_cliente.php?id=<?= $cliente['id'] ?>" class="btn-icon danger"
                                            title="Eliminar" onclick="return confirm('¿Eliminar cliente?')">
                                            <i class="fas fa-trash"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        // Filtros
        document.querySelectorAll('.filter-btn').forEach(btn => {
            btn.addEventListener('click', function () {
                document.querySelectorAll('.filter-btn').forEach(b => b.classList.remove('active'));
                this.classList.add('active');

                let filtro = this.dataset.filter;
                let filas = document.querySelectorAll('#clientesTableBody tr');

                filas.forEach(fila => {
                    if (filtro === 'todos') {
                        fila.style.display = '';
                    } else {
                        let estado = fila.dataset.estado;
                        fila.style.display = estado === filtro ? '' : 'none';
                    }
                });
            });
        });

        // Filtro por plan
        document.getElementById('planFilter').addEventListener('change', function () {
            let plan = this.value;
            let filas = document.querySelectorAll('#clientesTableBody tr');

            filas.forEach(fila => {
                if (!plan || fila.dataset.plan === plan) {
                    fila.style.display = '';
                } else {
                    fila.style.display = 'none';
                }
            });
        });

        // Búsqueda
        document.getElementById('searchInput').addEventListener('keyup', function () {
            let texto = this.value.toLowerCase();
            let filas = document.querySelectorAll('#clientesTableBody tr');

            filas.forEach(fila => {
                let contenido = fila.textContent.toLowerCase();
                fila.style.display = contenido.includes(texto) ? '' : 'none';
            });
        });
    </script>
</body>

</html>