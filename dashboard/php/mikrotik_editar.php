<?php
require_once 'conexion.php';
require_once 'routeros_api.class.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit();
}

$id = $_GET['id'] ?? 0;
$mensaje = '';
$error = '';

// Obtener datos del MikroTik
$stmt = $conn->prepare("SELECT * FROM mikrotiks WHERE id = ?");
$stmt->execute([$id]);
$mikrotik = $stmt->fetch();

if (!$mikrotik) {
    header('Location: mikrotiks_lista.php');
    exit();
}

// Procesar formulario de edición
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre = $_POST['nombre'] ?? '';
    $ip = $_POST['ip'] ?? '';
    $user = $_POST['username'] ?? '';
    $pass = $_POST['password'] ?? '';
    $port = $_POST['port'] ?? 8728;
    $cambiar_en_mikrotik = isset($_POST['cambiar_en_router']);

    // Actualizar en BD primero
    try {
        $stmt = $conn->prepare("UPDATE mikrotiks SET 
                                nombre = ?, 
                                ip_address = ?, 
                                username = ?, 
                                password = ?, 
                                api_port = ? 
                                WHERE id = ?");
        $stmt->execute([$nombre, $ip, $user, $pass, $port, $id]);

        // Si marcó la opción, cambiar también en el MikroTik real
        if ($cambiar_en_mikrotik) {
            $API = new RouterosAPI();
            $API->debug = false;
            $API->port = $mikrotik['api_port'];
            $API->timeout = 5;

            // Conectar con credenciales ANTIGUAS para cambiar
            if ($API->connect($mikrotik['ip_address'], $mikrotik['username'], $mikrotik['password'])) {

                // Cambiar contraseña del usuario en el MikroTik
                $API->comm('/user/set', [
                    'numbers' => $user,
                    'password' => $pass
                ]);

                // Cambiar nombre del router (identity)
                $API->comm('/system/identity/set', [
                    'name' => $nombre
                ]);

                $API->disconnect();
                $mensaje = "✅ Configuración actualizada en BD y en el MikroTik";
            } else {
                $error = "⚠️ Datos actualizados en BD pero no se pudo conectar al MikroTik para aplicar cambios";
            }
        } else {
            $mensaje = "✅ Configuración actualizada en BD (sin cambios en el MikroTik)";
        }

        // Recargar datos
        $stmt = $conn->prepare("SELECT * FROM mikrotiks WHERE id = ?");
        $stmt->execute([$id]);
        $mikrotik = $stmt->fetch();

    } catch (PDOException $e) {
        $error = "Error en BD: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar MikroTik -
        <?= $mikrotik['nombre'] ?>
    </title>
    <link rel="stylesheet" href="../css/editar_mikrotik.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>

<body>
    <div class="dashboard">
        <!-- Sidebar -->
        <div class="sidebar">[...tu sidebar aquí...]</div>

        <div class="main-content">
            <div class="top-bar">
                <h1><i class="fas fa-edit"></i> Editar MikroTik</h1>
                <div class="user-info">
                    <i class="fas fa-user-circle"></i>
                    <span>
                        <?= $_SESSION['admin_name'] ?>
                    </span>
                </div>
            </div>

            <?php if ($mensaje): ?>
                <div class="alert alert-success">
                    <?= $mensaje ?>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-error">
                    <?= $error ?>
                </div>
            <?php endif; ?>

            <div class="config-card">
                <form method="POST" class="mikrotik-form">
                    <div class="form-group">
                        <label>Nombre del Router</label>
                        <input type="text" name="nombre" value="<?= htmlspecialchars($mikrotik['nombre']) ?>" required>
                        <small>Se cambiará en BD y opcionalmente en el MikroTik (identity)</small>
                    </div>

                    <div class="form-group">
                        <label>Dirección IP</label>
                        <input type="text" name="ip" value="<?= $mikrotik['ip_address'] ?>" required>
                        <small>IP de conexión (cambiar solo si el MikroTik cambió de IP)</small>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>Puerto API</label>
                            <input type="number" name="port" value="<?= $mikrotik['api_port'] ?>" required>
                        </div>

                        <div class="form-group">
                            <label>Usuario</label>
                            <input type="text" name="username" value="<?= htmlspecialchars($mikrotik['username']) ?>"
                                required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Contraseña</label>
                        <input type="password" name="password" value="<?= htmlspecialchars($mikrotik['password']) ?>"
                            required>
                    </div>

                    <div class="form-group checkbox">
                        <label>
                            <input type="checkbox" name="cambiar_en_router" checked>
                            <i class="fas fa-sync-alt"></i> Aplicar cambios también en el MikroTik real
                        </label>
                        <small>(Si marcas esto, cambiará la contraseña del usuario y el nombre en el router)</small>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn-primary">
                            <i class="fas fa-save"></i> Guardar Cambios
                        </button>
                        <a href="mikrotiks_lista.php" class="btn-secondary">
                            <i class="fas fa-arrow-left"></i> Volver
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</body>

</html>