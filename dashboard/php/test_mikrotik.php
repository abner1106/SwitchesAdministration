<?php
session_start();
require_once 'conexion.php';
require_once 'routeros_api.class.php';

// Si no hay sesión, redirigir al login
if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit();
}

$resultado = '';
$error = '';

// Probar conexión con datos del formulario
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ip = $_POST['ip'] ?? '';
    $user = $_POST['username'] ?? '';
    $pass = $_POST['password'] ?? '';
    $port = $_POST['port'] ?? 8728;

    // Intentar conexión
    $API = new RouterosAPI();
    $API->debug = false;
    $API->port = (int) $port;
    $API->timeout = 5; // Timeout de 5 segundos

    $resultado = "🔄 Intentando conectar a $ip:$port...\n";

    if ($API->connect($ip, $user, $pass)) {
        $resultado .= "✅ ¡Conexión exitosa a MikroTik!\n\n";

        // Obtener información básica del sistema
        $system = $API->comm('/system/resource/print');
        if (!empty($system)) {
            $resultado .= "📊 Información del Router:\n";
            $resultado .= "   • Versión: " . ($system[0]['version'] ?? 'N/A') . "\n";
            $resultado .= "   • Uptime: " . ($system[0]['uptime'] ?? 'N/A') . "\n";
            $resultado .= "   • CPU: " . ($system[0]['cpu-load'] ?? 'N/A') . "%\n";
            $resultado .= "   • Memoria Libre: " . ($system[0]['free-memory'] ?? 'N/A') . "\n";
        }

        // Obtener interfaces
        $interfaces = $API->comm('/interface/print');
        $resultado .= "\n🌐 Interfaces activas:\n";
        $activas = 0;
        foreach ($interfaces as $iface) {
            if (isset($iface['running']) && $iface['running'] == 'true') {
                $activas++;
                $resultado .= "   • " . ($iface['name'] ?? 'N/A') . " - " . ($iface['type'] ?? 'N/A') . "\n";
            }
        }
        $resultado .= "\n   Total interfaces activas: $activas\n";

        // Obtener clientes DHCP
        $leases = $API->comm('/ip/dhcp-server/lease/print', array(
            '?status' => 'bound'
        ));
        $resultado .= "\n👥 Clientes DHCP conectados: " . count($leases) . "\n";

        $API->disconnect();

        // Preguntar si quiere guardar la configuración
        echo "<script>
            if (confirm('¿Deseas guardar esta configuración para usarla en el sistema?')) {
                window.location.href = 'guardar_mikrotik.php?ip=$ip&port=$port&user=$user&pass=" . urlencode($pass) . "';
            }
        </script>";

    } else {
        $error = "❌ Error de conexión:\n";
        $error .= "   • Código: " . ($API->error_no ?? 'N/A') . "\n";
        $error .= "   • Mensaje: " . ($API->error_str ?? 'No se pudo conectar') . "\n\n";
        $error .= "📝 Verifica:\n";
        $error .= "   • Que la IP sea correcta\n";
        $error .= "   • Que el API esté habilitado en MikroTik (IP > Services)\n";
        $error .= "   • Que el puerto API (8728) esté abierto\n";
        $error .= "   • Las credenciales de acceso\n";
    }
}
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Agregar y Probar Conexión MikroTik - Code Monkeys</title>
    <link rel="stylesheet" href="../css/test_mikrotik.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>

<body>
    <div class="test-container">
        <div class="test-card">
            <div class="header">
                <img src="../images/logo.png" alt="Code Monkeys" class="logo">
                <h1>Probar Conexión MikroTik</h1>
                <p>Ingresa los datos de tu router para verificar la conexión</p>
            </div>

            <form method="POST" class="test-form">
                <div class="form-group">
                    <label><i class="fas fa-network-wired"></i> Dirección IP</label>
                    <input type="text" name="ip" placeholder="192.168.1.1" required value="<?= $_POST['ip'] ?? '' ?>">
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label><i class="fas fa-plug"></i> Puerto API</label>
                        <input type="number" name="port" value="<?= $_POST['port'] ?? 8728 ?>" required>
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-user"></i> Usuario</label>
                        <input type="text" name="username" placeholder="admin" required
                            value="<?= $_POST['username'] ?? '' ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label><i class="fas fa-lock"></i> Contraseña</label>
                    <input type="password" name="password" placeholder="••••••••" required>
                </div>

                <button type="submit" class="btn-test">
                    <i class="fas fa-sync-alt"></i> Probar Conexión
                </button>
            </form>

            <?php if ($resultado): ?>
                <div class="resultado success">
                    <pre><?= nl2br(htmlspecialchars($resultado)) ?></pre>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="resultado error">
                    <pre><?= nl2br(htmlspecialchars($error)) ?></pre>
                </div>
            <?php endif; ?>

            <div class="tips">
                <h3><i class="fas fa-lightbulb"></i> Tips para habilitar API en MikroTik:</h3>
                <ol>
                    <li>Accede por WinBox o SSH a tu MikroTik</li>
                    <li>Ve a: <strong>IP > Services</strong></li>
                    <li>Habilita el servicio <strong>api</strong> (puerto 8728)</li>
                    <li>Asegúrate que tu IP esté en la lista de allowed networks</li>
                    <li>Comando por terminal: <code>/ip service enable api</code></li>
                </ol>
            </div>
        </div>
    </div>
</body>

</html>