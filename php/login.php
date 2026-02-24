<?php
session_start();

// Evitar caché del navegador
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

// Incluir el archivo de conexión
require_once 'conexion.php';

// Usar la variable PDO de tu conexión
global $conn;
$pdo = $conn;

// Verificar si es petición AJAX
$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) &&
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';

// Si es POST y AJAX, procesar login y devolver JSON
if ($_SERVER["REQUEST_METHOD"] === "POST" && $isAjax) {
    header('Content-Type: application/json');

    $usuario = $_POST['username'] ?? '';
    $clave = $_POST['password'] ?? '';

    if (empty($usuario) || empty($clave)) {
        echo json_encode([
            'success' => false,
            'message' => '⚠️ Por favor, complete todos los campos.'
        ]);
        exit;
    }

    try {
        $stmt = $pdo->prepare("SELECT id, username, password, full_name, email, role 
                               FROM admins 
                               WHERE username = ?");
        $stmt->execute([$usuario]);
        $user_data = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user_data) {
            $hash = $user_data['password'];
            $password_verified = false;
            $hash_length = strlen($hash);

            if ($hash_length == 60 && substr($hash, 0, 4) == '$2y$') {
                $password_verified = password_verify($clave, $hash);
            } elseif ($hash_length == 64) {
                $password_verified = (hash('sha256', $clave) === $hash);
            } elseif ($hash_length == 128) {
                $password_verified = (hash('sha512', $clave) === $hash);
            } elseif ($hash_length == 40) {
                $password_verified = (sha1($clave) === $hash);
            } elseif ($hash_length == 32) {
                $password_verified = (md5($clave) === $hash);
            } else {
                $password_verified = password_verify($clave, $hash);
            }

            if ($password_verified) {
                $_SESSION['admin_id'] = $user_data['id'];
                $_SESSION['admin_username'] = $user_data['username'];
                $_SESSION['admin_name'] = $user_data['full_name'];
                $_SESSION['admin_email'] = $user_data['email'];
                $_SESSION['admin_role'] = $user_data['role'];
                $_SESSION['login_time'] = time();

                if ($hash_length != 60 || substr($hash, 0, 4) != '$2y$') {
                    $new_hash = password_hash($clave, PASSWORD_DEFAULT);
                    $update = $pdo->prepare("UPDATE admins SET password = ? WHERE id = ?");
                    $update->execute([$new_hash, $user_data['id']]);
                }

                echo json_encode([
                    'success' => true,
                    'message' => 'Login exitoso',
                    'redirect' => '../Dashboard/php/dashboard.php'
                ]);
                exit;

            } else {
                echo json_encode([
                    'success' => false,
                    'message' => '❌ Usuario o contraseña incorrectos.'
                ]);
                exit;
            }
        } else {
            echo json_encode([
                'success' => false,
                'message' => '❌ Usuario o contraseña incorrectos.'
            ]);
            exit;
        }
    } catch (PDOException $e) {
        error_log("Error en login: " . $e->getMessage());
        echo json_encode([
            'success' => false,
            'message' => '❌ Error en el sistema. Intente más tarde.'
        ]);
        exit;
    }
}

// Si es POST pero NO AJAX, procesar normalmente (para compatibilidad)
if ($_SERVER["REQUEST_METHOD"] === "POST" && !$isAjax) {
    $usuario = $_POST['username'] ?? '';
    $clave = $_POST['password'] ?? '';

    if (empty($usuario) || empty($clave)) {
        $mensaje = "⚠️ Por favor, complete todos los campos.";
        $mostrarMensaje = true;
    } else {
        try {
            $stmt = $pdo->prepare("SELECT id, username, password, full_name, email, role 
                                   FROM admins 
                                   WHERE username = ?");
            $stmt->execute([$usuario]);
            $user_data = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user_data) {
                $hash = $user_data['password'];
                $password_verified = false;
                $hash_length = strlen($hash);

                if ($hash_length == 60 && substr($hash, 0, 4) == '$2y$') {
                    $password_verified = password_verify($clave, $hash);
                } elseif ($hash_length == 64) {
                    $password_verified = (hash('sha256', $clave) === $hash);
                } elseif ($hash_length == 128) {
                    $password_verified = (hash('sha512', $clave) === $hash);
                } elseif ($hash_length == 40) {
                    $password_verified = (sha1($clave) === $hash);
                } elseif ($hash_length == 32) {
                    $password_verified = (md5($clave) === $hash);
                } else {
                    $password_verified = password_verify($clave, $hash);
                }

                if ($password_verified) {
                    $_SESSION['admin_id'] = $user_data['id'];
                    $_SESSION['admin_username'] = $user_data['username'];
                    $_SESSION['admin_name'] = $user_data['full_name'];
                    $_SESSION['admin_email'] = $user_data['email'];
                    $_SESSION['admin_role'] = $user_data['role'];
                    $_SESSION['login_time'] = time();

                    header("Location: ejemplo.html");
                    exit;
                } else {
                    $mensaje = "❌ Usuario o contraseña incorrectos.";
                    $mostrarMensaje = true;
                }
            } else {
                $mensaje = "❌ Usuario o contraseña incorrectos.";
                $mostrarMensaje = true;
            }
        } catch (PDOException $e) {
            error_log("Error en login: " . $e->getMessage());
            $mensaje = "❌ Error en el sistema. Intente más tarde.";
            $mostrarMensaje = true;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Code Monkeys - Login</title>
    <link rel="stylesheet" href="../css/login.css" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" />
    <link rel="icon" type="image/x-icon" href="../images/logo.png">
</head>

<body>
    <div class="background">
        <img src="../images/fondo2.jpg" alt="Technology Background">
        <div class="overlay"></div>
    </div>

    <div class="matrix-bg"></div>

    <div class="login-container">
        <div class="glass-effect"></div>
        <div class="logo">
            <img src="../images/logo.png" alt="Logo Code Monkeys" class="logo-img" />
            <h1>Code Monkeys</h1>
            <p>Sistema de administración</p>
        </div>

        <form action="<?= htmlspecialchars($_SERVER['PHP_SELF']) ?>" method="POST" autocomplete="off">
            <div class="input-group">
                <i class="fas fa-user"></i>
                <input type="text" id="username" name="username" placeholder="Nombre de usuario" required
                    autocomplete="username" />
            </div>

            <div class="input-group">
                <i class="fas fa-lock"></i>
                <input type="password" id="password" name="password" placeholder="Contraseña" required
                    autocomplete="current-password" />
            </div>

            <button type="submit" class="btn-login">INGRESAR AL SISTEMA</button>
        </form>

        <?php if (isset($mostrarMensaje) && $mostrarMensaje && !empty($mensaje)): ?>
            <div class="mensaje-error">
                <?= htmlspecialchars($mensaje) ?>
            </div>
        <?php endif; ?>

        <p class="footer-text">Code Monkeys - Switch Admin v1.0</p>
    </div>

    <script src="../js/login.js"></script>
</body>

</html>