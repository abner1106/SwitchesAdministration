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

// Obtener MikroTiks activos
$stmt_mikrotiks = $conn->query("SELECT * FROM mikrotiks WHERE estado = 1 ORDER BY nombre");
$mikrotiks = $stmt_mikrotiks->fetchAll();

$mikrotik_seleccionado = null;
$interfaces = [];
$dhcp_servers = [];
$pools = [];
$networks = [];

// Procesar selección de MikroTik
if (isset($_GET['mikrotik_id']) || isset($_POST['mikrotik_id'])) {
    $mikrotik_id = $_POST['mikrotik_id'] ?? $_GET['mikrotik_id'] ?? 0;

    $stmt = $conn->prepare("SELECT * FROM mikrotiks WHERE id = ?");
    $stmt->execute([$mikrotik_id]);
    $mikrotik_seleccionado = $stmt->fetch();

    if ($mikrotik_seleccionado) {
        $API = new RouterosAPI();
        $API->debug = false;
        $API->port = $mikrotik_seleccionado['api_port'];
        $API->timeout = 5;

        if ($API->connect($mikrotik_seleccionado['ip_address'], $mikrotik_seleccionado['username'], $mikrotik_seleccionado['password'])) {

            // Obtener interfaces disponibles
            $interfaces_raw = $API->comm('/interface/print');
            foreach ($interfaces_raw as $iface) {
                if ($iface['type'] != 'bridge' && isset($iface['name'])) {
                    $interfaces[] = $iface['name'];
                }
            }

            // Obtener pools existentes
            $pools = $API->comm('/ip/pool/print');

            // Obtener servidores DHCP existentes
            $dhcp_servers = $API->comm('/ip/dhcp-server/print');

            // Obtener redes configuradas
            $networks = $API->comm('/ip/dhcp-server/network/print');

            $API->disconnect();
        } else {
            $error = "No se pudo conectar al MikroTik seleccionado";
        }
    }
}

// Procesar formulario de configuración
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion'])) {
    $mikrotik_id = $_POST['mikrotik_id'];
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
                    case 'crear_pool':
                        $nombre_pool = $_POST['nombre_pool'];
                        $rango = $_POST['rango_inicio'] . '-' . $_POST['rango_fin'];

                        $API->comm('/ip/pool/add', [
                            'name' => $nombre_pool,
                            'ranges' => $rango
                        ]);
                        $mensaje = "✅ Pool de IPs creado exitosamente";
                        break;

                    case 'crear_servidor':  // ← TU CÓDIGO AQUÍ
                        $nombre_servidor = $_POST['nombre_servidor'];
                        $interface = $_POST['interface'];
                        $pool = $_POST['pool'];
                        $lease_time = $_POST['lease_time'];

                        $API->comm('/ip/dhcp-server/add', [
                            'name' => $nombre_servidor,
                            'interface' => $interface,
                            'address-pool' => $pool,
                            'lease-time' => $lease_time,
                            'disabled' => 'no'
                        ]);
                        $mensaje = "✅ Servidor DHCP creado exitosamente";
                        break;

                    case 'configurar_red':
                        $red = $_POST['red'];
                        $gateway = $_POST['gateway'];
                        $dns1 = $_POST['dns1'];
                        $dns2 = $_POST['dns2'];

                        $API->comm('/ip/dhcp-server/network/add', [
                            'address' => $red,
                            'gateway' => $gateway,
                            'dns-server' => $dns1 . ',' . $dns2
                        ]);
                        $mensaje = "✅ Red configurada exitosamente";
                        break;

                    case 'configuracion_completa':
                        // Pool
                        $nombre_pool = $_POST['pool_nombre'];
                        $rango = $_POST['rango_inicio'] . '-' . $_POST['rango_fin'];
                        $API->comm('/ip/pool/add', ['name' => $nombre_pool, 'ranges' => $rango]);

                        // Servidor DHCP
                        $API->comm('/ip/dhcp-server/add', [
                            'name' => $_POST['servidor_nombre'],
                            'interface' => $_POST['interface'],
                            'address-pool' => $nombre_pool,
                            'lease-time' => $_POST['lease_time'],
                            'disabled' => 'no'
                        ]);

                        // Red
                        $API->comm('/ip/dhcp-server/network/add', [
                            'address' => $_POST['red'],
                            'gateway' => $_POST['gateway'],
                            'dns-server' => $_POST['dns1'] . ',' . $_POST['dns2']
                        ]);

                        $mensaje = "✅ Configuración DHCP completa aplicada exitosamente";
                        break;
                }

                // Recargar datos para mostrar actualizados
                $pools = $API->comm('/ip/pool/print');
                $dhcp_servers = $API->comm('/ip/dhcp-server/print');
                $networks = $API->comm('/ip/dhcp-server/network/print');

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
    <title>Configuración DHCP - Code Monkeys</title>
    <link rel="stylesheet" href="../css/mikrotik_dhcp.css">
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
                <a href="mikrotik_dhcp_config.php" class="nav-item active">
                    <i class="fas fa-dhcp"></i> Configurar DHCP
                </a>
                <a href="clientes_agregar.php" class="nav-item">
                    <i class="fas fa-user-plus"></i> Agregar Cliente
                </a>
                <a href="clientes_lista.php" class="nav-item">
                    <i class="fas fa-users"></i> Clientes
                </a>
                <a href="pagos.php" class="nav-item">
                    <i class="fas fa-dollar-sign"></i> Pagos
                </a>
                <a href="logout.php" class="nav-item">
                    <i class="fas fa-sign-out-alt"></i> Salir
                </a>
            </nav>
        </div>

        <!-- Main Content -->
        <div class="main-content">
            <div class="top-bar">
                <h1><i class="fas fa-dhcp"></i> Configuración DHCP en MikroTik</h1>
                <div class="user-info">
                    <i class="fas fa-user-circle"></i>
                    <span><?= htmlspecialchars($_SESSION['admin_name']) ?></span>
                </div>
            </div>

            <?php if ($mensaje): ?>
                <div class="alert alert-success"><?= $mensaje ?></div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-error"><?= $error ?></div>
            <?php endif; ?>

            <!-- Selector de MikroTik -->
            <div class="selector-card">
                <h2><i class="fas fa-server"></i> Seleccionar MikroTik</h2>
                <form method="GET" class="selector-form">
                    <select name="mikrotik_id" onchange="this.form.submit()" class="mikrotik-select">
                        <option value="">Seleccionar MikroTik</option>
                        <?php foreach ($mikrotiks as $m): ?>
                            <option value="<?= $m['id'] ?>" <?= ($mikrotik_seleccionado && $mikrotik_seleccionado['id'] == $m['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($m['nombre']) ?> (<?= $m['ip_address'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>

            <?php if ($mikrotik_seleccionado): ?>
                <!-- Configuración Rápida -->
                <div class="config-card">
                    <h2><i class="fas fa-bolt"></i> Configuración Rápida DHCP</h2>
                    <form method="POST" class="config-form">
                        <input type="hidden" name="mikrotik_id" value="<?= $mikrotik_seleccionado['id'] ?>">
                        <input type="hidden" name="accion" value="configuracion_completa">

                        <div class="form-row">
                            <div class="form-group">
                                <label><i class="fas fa-pool"></i> Nombre del Pool</label>
                                <input type="text" name="pool_nombre" value="dhcp_pool" required>
                            </div>

                            <div class="form-group">
                                <label><i class="fas fa-server"></i> Nombre del Servidor</label>
                                <input type="text" name="servidor_nombre" value="dhcp1" required>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label><i class="fas fa-ip"></i> Rango Inicio</label>
                                <input type="text" name="rango_inicio" value="192.168.1.100" placeholder="192.168.1.100"
                                    required>
                            </div>

                            <div class="form-group">
                                <label><i class="fas fa-ip"></i> Rango Fin</label>
                                <input type="text" name="rango_fin" value="192.168.1.200" placeholder="192.168.1.200"
                                    required>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label><i class="fas fa-network-wired"></i> Interfaz</label>
                                <select name="interface" required>
                                    <?php foreach ($interfaces as $iface): ?>
                                        <option value="<?= $iface ?>"><?= $iface ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-group">
                                <label><i class="fas fa-clock"></i> Lease Time</label>
                                <select name="lease_time">
                                    <option value="30m">30 minutos</option>
                                    <option value="1h">1 hora</option>
                                    <option value="1d">1 día</option>
                                    <option value="3d" selected>3 días</option>
                                    <option value="7d">7 días</option>
                                    <option value="30d">30 días</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label><i class="fas fa-network-wired"></i> Red (CIDR)</label>
                                <input type="text" name="red" value="192.168.1.0/24" placeholder="192.168.1.0/24" required>
                            </div>

                            <div class="form-group">
                                <label><i class="fas fa-route"></i> Gateway</label>
                                <input type="text" name="gateway" value="192.168.1.1" placeholder="192.168.1.1" required>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label><i class="fas fa-dns"></i> DNS Primario</label>
                                <input type="text" name="dns1" value="8.8.8.8" required>
                            </div>

                            <div class="form-group">
                                <label><i class="fas fa-dns"></i> DNS Secundario</label>
                                <input type="text" name="dns2" value="8.8.4.4" required>
                            </div>
                        </div>

                        <button type="submit" class="btn-primary">
                            <i class="fas fa-check"></i> Aplicar Configuración Completa
                        </button>
                    </form>
                </div>

                <!-- Configuraciones existentes -->
                <div class="config-grid">
                    <!-- Pools existentes -->
                    <div class="info-card">
                        <h3><i class="fas fa-pool"></i> Pools de IPs</h3>
                        <?php if (empty($pools)): ?>
                            <p class="empty">No hay pools configurados</p>
                        <?php else: ?>
                            <table class="mini-table">
                                <?php foreach ($pools as $pool): ?>
                                    <tr>
                                        <td><?= $pool['name'] ?></td>
                                        <td><?= $pool['ranges'] ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </table>
                        <?php endif; ?>
                    </div>

                    <!-- Servidores DHCP -->
                    <div class="info-card">
                        <h3><i class="fas fa-server"></i> Servidores DHCP</h3>
                        <?php if (empty($dhcp_servers)): ?>
                            <p class="empty">No hay servidores configurados</p>
                        <?php else: ?>
                            <table class="mini-table">
                                <?php foreach ($dhcp_servers as $server): ?>
                                    <tr>
                                        <td><?= $server['name'] ?></td>
                                        <td><?= $server['interface'] ?></td>
                                        <td><?= $server['address-pool'] ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </table>
                        <?php endif; ?>
                    </div>

                    <!-- Redes configuradas -->
                    <div class="info-card">
                        <h3><i class="fas fa-network-wired"></i> Redes</h3>
                        <?php if (empty($networks)): ?>
                            <p class="empty">No hay redes configuradas</p>
                        <?php else: ?>
                            <table class="mini-table">
                                <?php foreach ($networks as $net): ?>
                                    <tr>
                                        <td><?= $net['address'] ?></td>
                                        <td><?= $net['gateway'] ?></td>
                                        <td><?= $net['dns-server'] ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </table>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Opciones avanzadas -->
                <div class="advanced-card">
                    <h3><i class="fas fa-cog"></i> Opciones Avanzadas</h3>
                    <div class="advanced-buttons">
                        <button onclick="showModal('pool')" class="btn-secondary">
                            <i class="fas fa-plus"></i> Crear Pool
                        </button>
                        <button onclick="showModal('server')" class="btn-secondary">
                            <i class="fas fa-plus"></i> Crear Servidor
                        </button>
                        <button onclick="showModal('network')" class="btn-secondary">
                            <i class="fas fa-plus"></i> Configurar Red
                        </button>
                    </div>

                </div>


                <button onclick="activarWifi()" class="btn-secondary">
                    <i class="fas fa-wifi"></i> Activar WiFi
                </button>

                <script>
                    function activarWifi() {
                        fetch('api_wifi.php?accion=activar&mikrotik_id=<?= $mikrotik_seleccionado['id'] ?>')
                            .then(response => response.json())
                            .then(data => alert(data.mensaje));
                    }
                </script>
            <?php endif; ?>
        </div>
    </div>

    <!-- Modales para opciones avanzadas -->
    <!-- Modal para Crear Pool -->
    <div id="modalPool" class="modal">
        <div class="modal-content">
            <h2><i class="fas fa-pool"></i> Crear Pool de IPs</h2>
            <form method="POST">
                <input type="hidden" name="mikrotik_id" value="<?= $mikrotik_seleccionado['id'] ?? '' ?>">
                <input type="hidden" name="accion" value="crear_pool">

                <div class="form-group">
                    <label><i class="fas fa-tag"></i> Nombre del Pool</label>
                    <input type="text" name="nombre_pool" placeholder="Ej: dhcp_pool" required>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label><i class="fas fa-play"></i> Rango Inicio</label>
                        <input type="text" name="rango_inicio" placeholder="192.168.1.100" required>
                    </div>
                    <div class="form-group">
                        <label><i class="fas fa-stop"></i> Rango Fin</label>
                        <input type="text" name="rango_fin" placeholder="192.168.1.200" required>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn-primary">
                        <i class="fas fa-check"></i> Crear Pool
                    </button>
                    <button type="button" onclick="hideModal('pool')" class="btn-secondary">
                        <i class="fas fa-times"></i> Cancelar
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal para Crear Servidor DHCP -->
    <div id="modalServer" class="modal">
        <div class="modal-content">
            <h2><i class="fas fa-server"></i> Crear Servidor DHCP</h2>
            <form method="POST">
                <input type="hidden" name="mikrotik_id" value="<?= $mikrotik_seleccionado['id'] ?? '' ?>">
                <input type="hidden" name="accion" value="crear_servidor">

                <div class="form-group">
                    <label><i class="fas fa-tag"></i> Nombre del Servidor</label>
                    <input type="text" name="nombre_servidor" placeholder="Ej: dhcp1" required>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label><i class="fas fa-network-wired"></i> Interfaz</label>
                        <select name="interface" required>
                            <option value="">Seleccionar</option>
                            <?php foreach ($interfaces as $iface): ?>
                                <option value="<?= $iface ?>"><?= $iface ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-pool"></i> Pool de IPs</label>
                        <select name="pool" required>
                            <option value="">Seleccionar</option>
                            <?php foreach ($pools as $pool): ?>
                                <option value="<?= $pool['name'] ?>"><?= $pool['name'] ?> (<?= $pool['ranges'] ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label><i class="fas fa-clock"></i> Lease Time</label>
                    <select name="lease_time" required>
                        <option value="30m">30 minutos</option>
                        <option value="1h">1 hora</option>
                        <option value="1d">1 día</option>
                        <option value="3d" selected>3 días</option>
                        <option value="7d">7 días</option>
                        <option value="30d">30 días</option>
                    </select>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn-primary">
                        <i class="fas fa-check"></i> Crear Servidor
                    </button>
                    <button type="button" onclick="hideModal('server')" class="btn-secondary">
                        <i class="fas fa-times"></i> Cancelar
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal para Configurar Red -->
    <div id="modalNetwork" class="modal">
        <div class="modal-content">
            <h2><i class="fas fa-network-wired"></i> Configurar Red</h2>
            <form method="POST">
                <input type="hidden" name="mikrotik_id" value="<?= $mikrotik_seleccionado['id'] ?? '' ?>">
                <input type="hidden" name="accion" value="configurar_red">

                <div class="form-group">
                    <label><i class="fas fa-ip"></i> Red (CIDR)</label>
                    <input type="text" name="red" placeholder="192.168.1.0/24" required>
                </div>

                <div class="form-group">
                    <label><i class="fas fa-route"></i> Gateway</label>
                    <input type="text" name="gateway" placeholder="192.168.1.1" required>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label><i class="fas fa-dns"></i> DNS Primario</label>
                        <input type="text" name="dns1" value="8.8.8.8" required>
                    </div>
                    <div class="form-group">
                        <label><i class="fas fa-dns"></i> DNS Secundario</label>
                        <input type="text" name="dns2" value="8.8.4.4" required>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn-primary">
                        <i class="fas fa-check"></i> Configurar Red
                    </button>
                    <button type="button" onclick="hideModal('network')" class="btn-secondary">
                        <i class="fas fa-times"></i> Cancelar
                    </button>
                </div>
            </form>
        </div>
    </div>
    <script>
        // Funciones para mostrar/ocultar modales
        function showModal(type) {
            if (type === 'pool') {
                document.getElementById('modalPool').style.display = 'block';
            } else if (type === 'server') {
                document.getElementById('modalServer').style.display = 'block';
            } else if (type === 'network') {
                document.getElementById('modalNetwork').style.display = 'block';
            }
        }

        function hideModal(type) {
            if (type === 'pool') {
                document.getElementById('modalPool').style.display = 'none';
            } else if (type === 'server') {
                document.getElementById('modalServer').style.display = 'none';
            } else if (type === 'network') {
                document.getElementById('modalNetwork').style.display = 'none';
            }
        }

        // Cerrar modal si se hace clic fuera
        window.onclick = function (event) {
            const modals = ['modalPool', 'modalServer', 'modalNetwork'];
            modals.forEach(modalId => {
                const modal = document.getElementById(modalId);
                if (event.target == modal) {
                    modal.style.display = 'none';
                }
            });
        }

        // Actualizar los botones de Opciones Avanzadas
        document.addEventListener('DOMContentLoaded', function () {
            // Asignar funciones a los botones
            const btnPool = document.querySelector('button[onclick="showModal(\'pool\')"]');
            const btnServer = document.querySelector('button[onclick="showModal(\'server\')"]');
            const btnNetwork = document.querySelector('button[onclick="showModal(\'network\')"]');

            // También asegurar que los botones en "Opciones Avanzadas" funcionen
            const advancedButtons = document.querySelectorAll('.advanced-buttons .btn-secondary');
            if (advancedButtons.length >= 3) {
                advancedButtons[0].setAttribute('onclick', 'showModal("pool")');
                advancedButtons[1].setAttribute('onclick', 'showModal("server")');
                advancedButtons[2].setAttribute('onclick', 'showModal("network")');
            }
        });
    </script>