<?php
// CONEXION.PHP - Conexión a la base de datos para WISP Manager

// Configuración de la base de datos
$host = 'localhost';
$db = 'wisp_manager';
$user = 'root';
$pass = 'abner';
$port = '3306';
$charset = 'utf8mb4';

// Opciones de PDO
$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
    PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4"
];

// Variable global para la conexión
$conn = null;

try {
    // Crear DSN (Data Source Name)
    $dsn = "mysql:host=$host;port=$port;dbname=$db;charset=$charset";

    // Intentar conexión
    $conn = new PDO($dsn, $user, $pass, $options);

    // Verificar conexión con una consulta simple
    $conn->query("SELECT 1");

} catch (PDOException $e) {
    // Guardar error en log del servidor
    error_log("Error de conexión a BD: " . $e->getMessage());

    // Si es petición AJAX, responder con JSON
    if (
        !empty($_SERVER['HTTP_X_REQUESTED_WITH']) &&
        strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest'
    ) {

        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'message' => 'Error de conexión a la base de datos'
        ]);
        exit();
    }

    // Si no es AJAX, mostrar error amigable
    die("Error de conexión a la base de datos. Por favor, contacte al administrador.");
}

// Función para obtener la conexión
function getConnection()
{
    global $conn;
    return $conn;
}

// Función para verificar si la conexión está activa
function isConnected()
{
    global $conn;
    try {
        $conn->query("SELECT 1");
        return true;
    } catch (PDOException $e) {
        return false;
    }
}

// Función para ejecutar consultas de forma segura (helper)
function executeQuery($sql, $params = [])
{
    global $conn;
    try {
        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    } catch (PDOException $e) {
        error_log("Error en query: " . $e->getMessage());
        throw $e;
    }
}

// Función para obtener un solo registro
function fetchOne($sql, $params = [])
{
    $stmt = executeQuery($sql, $params);
    return $stmt->fetch();
}

// Función para obtener múltiples registros
function fetchAll($sql, $params = [])
{
    $stmt = executeQuery($sql, $params);
    return $stmt->fetchAll();
}

// Función para insertar y obtener el ID
function insertAndGetId($sql, $params = [])
{
    global $conn;
    executeQuery($sql, $params);
    return $conn->lastInsertId();
}

// Función para escapar strings (aunque PDO ya lo hace)
function sanitize($input)
{
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

// Al final del archivo, podemos hacer una prueba silenciosa
// (opcional, comentar en producción)
/*
if (isConnected()) {
    error_log("✅ Conexión a BD establecida correctamente");
} else {
    error_log("❌ Error en conexión a BD");
}
*/
?>