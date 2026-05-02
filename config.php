<?php
// config.php
$host     = '127.0.0.1';
$port     = 3306;
$dbname   = 'TFG';
$user     = 'root';
$password = '';

// Cargar la API Key de forma segura si el archivo existe
if (file_exists(__DIR__ . '/env.php')) {
    require_once __DIR__ . '/env.php';
}

try {
    $dsn = "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8";
    $pdo = new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    die('❌ Connexió fallida: ' . $e->getMessage());
}
?>