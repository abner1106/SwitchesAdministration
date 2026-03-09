<?php
session_start();
require_once 'conexion.php';
require_once 'routeros_api.class.php';

if (!isset($_SESSION['admin_id'])) {
    exit();
}

$mikrotik_id = isset($_GET['mikrotik']) ? (int) $_GET['mikrotik'] : 0;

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
            $logs = $API->comm('/log/print', ['limit' => 50]);

            foreach ($logs as $log) {
                $clase = '';
                if (strpos($log['topics'] ?? '', 'dns') !== false)
                    $clase = 'dns-highlight';
                elseif (strpos($log['message'] ?? '', '80') !== false)
                    $clase = 'http-highlight';
                elseif (strpos($log['message'] ?? '', '443') !== false)
                    $clase = 'https-highlight';

                echo '<div class="log-entry ' . $clase . '">';
                echo '<span class="log-time">' . htmlspecialchars($log['time'] ?? '') . '</span>';
                echo '<span class="log-topic">' . htmlspecialchars($log['topics'] ?? '') . '</span>';
                echo '<span class="log-message">' . htmlspecialchars($log['message'] ?? '') . '</span>';
                echo '</div>';
            }

            $API->disconnect();
        }
    }
}
?>