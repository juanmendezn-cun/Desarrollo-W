<?php
// Configura params de cookie para abarcar todo el host, antes de session_start()
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => false,
    'httponly' => true,
    'samesite' => 'Lax',
]);

// Inicia la sesión
session_start();

require 'config.php'; // Asume que $pdo está definido

// Mensaje de error para mostrar en la UI
$error = '';

// Procesar intento de login
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Obtener valores del formulario de forma segura (evitar warnings)
    $cedula   = isset($_POST['cedula']) ? trim((string)$_POST['cedula']) : '';
    $password = isset($_POST['password']) ? (string)$_POST['password'] : '';

    if ($cedula === '' || $password === '') {
        $error = 'Por favor ingresa cédula y contraseña.';
        http_response_code(400);
    } else {
        try {
            // Buscar usuario por cédula
            $sql  = "SELECT Cedula, ClaveHash, Rol, Nombre FROM usuarios WHERE Cedula = ?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$cedula]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            // Si no existe usuario
            if (!$user) {
                // Mantener mensaje genérico por seguridad
                $error = 'Cédula o contraseña incorrectos';
            } else {
                // Valor almacenado en la DB (puede ser hash o texto plano)
                $stored = isset($user['ClaveHash']) ? (string)$user['ClaveHash'] : '';

                // Detectar si el valor almacenado es un hash reconocido por password_* functions
                $info = password_get_info($stored);
                $login_ok = false;

                if (!empty($info) && isset($info['algo']) && $info['algo'] !== 0) {
                    // Parece un hash: verificar con password_verify
                    if (password_verify($password, $stored)) {
                        $login_ok = true;

                        // Rehash si fuera necesario (por ejemplo, si cambió algoritmo o costo)
                        if (password_needs_rehash($stored, PASSWORD_DEFAULT)) {
                            $newHash = password_hash($password, PASSWORD_DEFAULT);
                            $upd = $pdo->prepare("UPDATE usuarios SET ClaveHash = ? WHERE Cedula = ?");
                            // Intentamos actualizar el hash (no condicionamos el login a esto)
                            try { $upd->execute([$newHash, $cedula]); } catch (Throwable $e) { /* ignore update failure */ }
                        }
                    }
                } else {
                    // No parece un hash (valor antiguo / texto plano) -> comparar directamente
                    // Usamos hash_equals para comparación resistente a timing si ambos son strings
                    if (hash_equals($stored, $password)) {
                        $login_ok = true;

                        // Migrar al hash seguro (lazy migration)
                        $newHash = password_hash($password, PASSWORD_DEFAULT);
                        $upd = $pdo->prepare("UPDATE usuarios SET ClaveHash = ? WHERE Cedula = ?");
                        try {
                            $upd->execute([$newHash, $cedula]);
                        } catch (Throwable $e) {
                            // Si la migración falla, no bloqueamos el login; sólo registramos el fallo
                            error_log("Error migrando clave a hash para usuario {$cedula}: " . $e->getMessage());
                        }
                    }
                }

                if ($login_ok) {
                    session_regenerate_id(true); // evita reutilizar el identificador de sesión
                    // Establecer la sesión (mantener nombres de columnas esperados)
                    $_SESSION['cedula'] = $user['Cedula'];
                    $_SESSION['nombre'] = $user['Nombre'];
                    $_SESSION['rol']    = $user['Rol'];

                    // Redireccionar al dashboard
                    header('Location: dashboard.php');
                    exit;
                } else {
                    $error = 'Cédula o contraseña incorrectos';
                }
            }
            if ($error !== '') {
                http_response_code(401);
            }
        } catch (Throwable $e) {
            http_response_code(500);
            // En caso de error en la BD, mostrar mensaje genérico y registrar el error en log del servidor
            error_log("Login error for cedula={$cedula}: " . $e->getMessage());
            $error = 'Ocurrió un error al procesar la petición. Intenta nuevamente más tarde.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Iniciar Sesión</title>
    <link href="assets/bootstrap/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<main class="container min-vh-100 d-flex align-items-center justify-content-center py-4">
  <div class="card shadow border-0 overflow-hidden w-100" style="max-width: 900px">
    <div class="row g-0">
      <div class="col-md-6 text-white text-center d-flex align-items-end p-4"
           style="min-height: 240px; background: linear-gradient(rgba(0,0,0,.2), rgba(0,0,0,.6)), url('assets/img/VenASuba.png') center/cover">
        <div class="w-100">
          <h1 class="h2">¡Bienvenido Veci!</h1>
          <p class="mb-0">Accede de forma segura al Generador de cuentas</p>
        </div>
      </div>
      <div class="col-md-6 card-body p-4 p-lg-5">
        <h2 class="h3 text-center mb-4">Generador de cuentas</h2>
        <?php if ($error): ?>
          <div class="alert alert-danger error-message" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        <form method="POST" autocomplete="off">
          <div class="mb-3">
            <label class="form-label" for="cedula">Cédula</label>
            <input class="form-control form-control-lg" type="text" id="cedula" name="cedula" required autocomplete="username">
          </div>
          <div class="mb-4">
            <label class="form-label" for="password">Contraseña</label>
            <input class="form-control form-control-lg" type="password" id="password" name="password" required autocomplete="current-password">
          </div>
          <button type="submit" class="btn btn-primary btn-lg w-100 btn-login">Iniciar Sesión</button>
        </form>
        <p class="text-center text-muted small mt-3 mb-0">¿Olvidaste tu contraseña? Contacta al administrador.</p>
      </div>
    </div>
  </div>
</main>
</body>
</html>
