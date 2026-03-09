<?php
session_start();
require_once 'conexion.php';
require_once 'routeros_api.class.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit();
}

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($id) {
    try {
        // Obtener información del servicio antes de eliminar (para MikroTik)
        $stmt = $conn->prepare("SELECT s.*, m.ip_address, m.username, m.password, m.api_port 
                                FROM servicios s
                                LEFT JOIN mikrotiks m ON s.mikrotik_id = m.id
                                WHERE s.cliente_id = ?");
        $stmt->execute([$id]);
        $servicio = $stmt->fetch();

        // 1. ELIMINAR DEL MIKROTIK (si hay información)
        if ($servicio && !empty($servicio['ip_address']) && !empty($servicio['mikrotik_id'])) {

            $API = new RouterosAPI();
            $API->debug = false;
            $API->port = $servicio['api_port'] ?: 8728;
            $API->timeout = 5;

            if ($API->connect($servicio['ip_address'], $servicio['username'], $servicio['password'])) {

                // Eliminar ARP entry si existe
                if (!empty($servicio['ip_asignada'])) {
                    $arp_entries = $API->comm('/ip/arp/print', [
                        '?address' => $servicio['ip_asignada']
                    ]);

                    foreach ($arp_entries as $arp) {
                        if (!empty($arp['.id'])) {
                            $API->comm('/ip/arp/remove', ['.id' => $arp['.id']]);
                        }
                    }
                }

                // Eliminar Simple Queue si existe
                if (!empty($servicio['ip_asignada'])) {
                    $queues = $API->comm('/queue/simple/print', [
                        '?target' => $servicio['ip_asignada'] . '/32'
                    ]);

                    foreach ($queues as $queue) {
                        if (!empty($queue['.id'])) {
                            $API->comm('/queue/simple/remove', ['.id' => $queue['.id']]);
                        }
                    }
                }

                // Eliminar DHCP lease si existe (por si acaso)
                if (!empty($servicio['mac_address'])) {
                    $leases = $API->comm('/ip/dhcp-server/lease/print', [
                        '?mac-address' => $servicio['mac_address']
                    ]);

                    foreach ($leases as $lease) {
                        if (!empty($lease['.id'])) {
                            $API->comm('/ip/dhcp-server/lease/remove', ['.id' => $lease['.id']]);
                        }
                    }
                }

                $API->disconnect();
            }
        }

        // 2. ELIMINAR DE LA BASE DE DATOS
        $conn->beginTransaction();

        // Eliminar pagos primero (por si acaso)
        $stmt = $conn->prepare("DELETE p FROM pagos p 
                                INNER JOIN servicios s ON p.servicio_id = s.id 
                                WHERE s.cliente_id = ?");
        $stmt->execute([$id]);

        // Eliminar servicio
        $stmt = $conn->prepare("DELETE FROM servicios WHERE cliente_id = ?");
        $stmt->execute([$id]);

        // Eliminar cliente
        $stmt = $conn->prepare("DELETE FROM clients WHERE id = ?");
        $stmt->execute([$id]);

        $conn->commit();

        $_SESSION['mensaje'] = "✅ Cliente eliminado correctamente del sistema y del MikroTik";
        $_SESSION['tipo_mensaje'] = 'success';

    } catch (PDOException $e) {
        $conn->rollBack();
        $_SESSION['mensaje'] = "❌ Error al eliminar de BD: " . $e->getMessage();
        $_SESSION['tipo_mensaje'] = 'error';
    } catch (Exception $e) {
        $_SESSION['mensaje'] = "❌ Error al eliminar de MikroTik: " . $e->getMessage();
        $_SESSION['tipo_mensaje'] = 'error';
    }
} else {
    $_SESSION['mensaje'] = "❌ ID de cliente no válido";
    $_SESSION['tipo_mensaje'] = 'error';
}

header('Location: clientes_lista.php');
exit();
?>