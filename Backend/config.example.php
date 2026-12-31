<?php
// Copie este archivo como config.php y complete sus propios datos. config.php no se sube a Git.
define('DB_SERVER', 'localhost\\SQLEXPRESS');
define('DB_NAME', 'cuentas_cobro');
define('DB_USER', 'usuario_de_la_base');
define('DB_PASS', 'escriba_aqui_la_clave');

try {
    $dsn = "sqlsrv:Server=" . DB_SERVER . ";Database=" . DB_NAME;
    $pdo = new PDO($dsn, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Error de conexión con la base de datos.");
}
