<?php
session_start();
require_once 'conexion.php';
require_once 'routeros_api.class.php';

// Tus datos del MikroTik
$MIKROTIK_IP = '192.168.1.92';
$MIKROTIK_USER = 'admin';  // Por defecto es admin, cámbialo si usas otro
$MIKROTIK_PASS = '12345678';       // Tu contraseña (vacía si no tiene)
$MIKROTIK_PORT = 8728;

$resultado = '';
$error = '';

// Si se envió el formulario, usar esos datos
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ip = $_POST['ip'] ?? $MIKROTIK_IP;
    $user = $_POST['username'] ?? $MIKROTIK_USER;
    $pass = $_POST['password'] ?? $MIKROTIK_PASS;
    $port = $_POST['port'] ?? $MIKROTIK_PORT;

    // Intentar conexión
    $API = new RouterosAPI();
    $API->debug = false;
    $API->port = (int) $port;
    $API->timeout = 5;
    $API->attempts = 3;

    $resultado = "🔄 Intentando conectar a $ip:$port con usuario '$user'...\n";

    if ($API->connect($ip, $user, $pass)) {
        $resultado .= "✅ ¡CONEXIÓN EXITOSA!\n\n";

        // Obtener información del sistema
        $system = $API->comm('/system/resource/print');
        if (!empty($system[0])) {
            $resultado .= "📊 INFORMACIÓN DEL ROUTER:\n";
            $resultado .= "   • Versión: " . ($system[0]['version'] ?? 'N/A') . "\n";
            $resultado .= "   • Uptime: " . ($system[0]['uptime'] ?? 'N/A') . "\n";
            $resultado .= "   • CPU Load: " . ($system[0]['cpu-load'] ?? '0') . "%\n";
            $resultado .= "   • Memoria Total: " . round(($system[0]['total-memory'] ?? 0) / 1024 / 1024, 2) . " MB\n";
            $resultado .= "   • Memoria Libre: " . round(($system[0]['free-memory'] ?? 0) / 1024 / 1024, 2) . " MB\n";
        }

        // Obtener interfaces
        $interfaces = $API->comm('/interface/print');
        $resultado .= "\n🌐 INTERFACES:\n";
        foreach ($interfaces as $iface) {
            $estado = ($iface['running'] ?? 'false') == 'true' ? '✅ ACTIVA' : '❌ INACTIVA';
            $resultado .= "   • " . str_pad($iface['name'] ?? 'N/A', 10) . " - " . $estado . "\n";
        }

        // Obtener clientes DHCP
        $leases = $API->comm('/ip/dhcp-server/lease/print', array(
            '?status' => 'bound'
        ));
        $resultado .= "\n👥 CLIENTES DHCP CONECTADOS: " . count($leases) . "\n";
        if (!empty($leases)) {
            foreach ($leases as $lease) {
                $resultado .= "   • " . ($lease['address'] ?? 'N/A') . " - " . ($lease['host-name'] ?? 'Sin nombre') . "\n";
            }
        }

        $API->disconnect();

    } else {
        $error = "❌ ERROR DE CONEXIÓN:\n";
        $error .= "   • Código: " . ($API->error_no ?? 'N/A') . "\n";
        $error .= "   • Mensaje: " . ($API->error_str ?? 'No se pudo conectar') . "\n\n";
        $error .= "🔧 POSIBLES CAUSAS:\n";
        $error .= "   1. API no habilitado en MikroTik\n";
        $error .= "   2. Puerto 8728 bloqueado por firewall\n";
        $error .= "   3. Credenciales incorrectas\n";
        $error .= "   4. IP no accesible\n\n";
        $error .= "📝 SOLUCIÓN EN MIKROTIK (por WinBox/SSH):\n";
        $error .= "   /ip service enable api\n";
        $error .= "   /ip service print\n";
        $error .= "   /ip firewall filter add chain=input protocol=tcp dst-port=8728 action=accept comment=\"Allow API\"\n";
    }
}
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Test MikroTik - Code Monkeys</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #0a0a0f 0%, #1a1a2e 100%);
            min-height: 100vh;
            padding: 20px;
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .container {
            width: 100%;
            max-width: 800px;
        }

        .card {
            background: rgba(10, 10, 15, 0.9);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(0, 255, 157, 0.2);
            border-radius: 20px;
            padding: 30px;
            box-shadow: 0 0 30px rgba(0, 255, 157, 0.1);
        }

        h1 {
            color: #00ff9d;
            text-align: center;
            margin-bottom: 10px;
            font-size: 2rem;
        }

        .subtitle {
            color: #a0a0b0;
            text-align: center;
            margin-bottom: 30px;
        }

        .mikrotik-data {
            background: rgba(0, 255, 157, 0.05);
            border: 1px solid rgba(0, 255, 157, 0.2);
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 30px;
        }

        .mikrotik-data h3 {
            color: #00ff9d;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .data-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
        }

        .data-item {
            display: flex;
            flex-direction: column;
        }

        .data-label {
            color: #a0a0b0;
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .data-value {
            color: white;
            font-size: 1.2rem;
            font-weight: bold;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            color: #a0a0b0;
            margin-bottom: 5px;
            font-size: 0.9rem;
        }

        .form-group input {
            width: 100%;
            padding: 12px;
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(0, 255, 157, 0.2);
            border-radius: 8px;
            color: white;
            font-size: 1rem;
        }

        .form-group input:focus {
            outline: none;
            border-color: #00ff9d;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 2fr;
            gap: 15px;
        }

        button {
            width: 100%;
            padding: 15px;
            background: linear-gradient(45deg, #00ff9d, #0066ff);
            color: #0a0a0f;
            border: none;
            border-radius: 8px;
            font-size: 1.1rem;
            font-weight: bold;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-top: 10px;
        }

        button:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(0, 255, 157, 0.3);
        }

        .resultado {
            margin-top: 30px;
            padding: 20px;
            border-radius: 10px;
            white-space: pre-wrap;
            font-family: 'Courier New', monospace;
            font-size: 0.9rem;
            line-height: 1.6;
        }

        .resultado.success {
            background: rgba(0, 255, 157, 0.1);
            border: 1px solid #00ff9d;
            color: #00ff9d;
        }

        .resultado.error {
            background: rgba(255, 51, 102, 0.1);
            border: 1px solid #ff3366;
            color: #ff3366;
        }

        .tips {
            margin-top: 20px;
            padding: 20px;
            background: rgba(255, 255, 255, 0.02);
            border-radius: 10px;
        }

        .tips h4 {
            color: #00ff9d;
            margin-bottom: 10px;
        }

        .tips code {
            background: rgba(0, 0, 0, 0.3);
            padding: 2px 6px;
            border-radius: 4px;
            color: #00ff9d;
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="card">
            <h1>🔌 Test Conexión MikroTik</h1>
            <p class="subtitle">Verifica la conexión con tu router hAP lite</p>

            <div class="mikrotik-data">
                <h3><i class="fas fa-network-wired"></i> Datos de tu MikroTik</h3>
                <div class="data-grid">
                    <div class="data-item">
                        <span class="data-label">IP</span>
                        <span class="data-value">192.168.1.92</span>
                    </div>
                    <div class="data-item">
                        <span class="data-label">Modelo</span>
                        <span class="data-value">hAP lite</span>
                    </div>
                    <div class="data-item">
                        <span class="data-label">RouterOS</span>
                        <span class="data-value">v6.45.9</span>
                    </div>
                    <div class="data-item">
                        <span class="data-label">MAC</span>
                        <span class="data-value">08:55:31:4B:28:37</span>
                    </div>
                </div>
            </div>

            <form method="POST">
                <div class="form-group">
                    <label>Dirección IP</label>
                    <input type="text" name="ip" value="192.168.1.92" readonly>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>Puerto API</label>
                        <input type="number" name="port" value="8728">
                    </div>

                    <div class="form-group">
                        <label>Usuario</label>
                        <input type="text" name="username" placeholder="admin" value="admin">
                    </div>
                </div>

                <div class="form-group">
                    <label>Contraseña</label>
                    <input type="password" name="password" placeholder="Ingresa tu contraseña">
                </div>

                <button type="submit">
                    <i class="fas fa-sync-alt"></i> Probar Conexión
                </button>
            </form>

            <?php if ($resultado): ?>
                <div class="resultado success">
                    <?= nl2br(htmlspecialchars($resultado)) ?>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="resultado error">
                    <?= nl2br(htmlspecialchars($error)) ?>
                </div>
            <?php endif; ?>

            <div class="tips">
                <h4>📋 Pasos para habilitar API en tu MikroTik:</h4>
                <ol style="color: #a0a0b0; margin-left: 20px;">
                    <li>Abre WinBox y conecta a 192.168.1.92</li>
                    <li>Ve a <strong>IP → Services</strong></li>
                    <li>Busca "api" y asegúrate que esté <span style="color: #00ff9d;">habilitado</span></li>
                    <li>Si no está, haz doble clic y marca "Enabled"</li>
                    <li>O por terminal: <code>/ip service enable api</code></li>
                </ol>
            </div>
        </div>
    </div>
</body>

</html>