<?php 
// Forzar params de cookie y sesión 
session_set_cookie_params([     
    'lifetime' => 0,     
    'path'     => '/',     
    'secure'   => false,     
    'httponly' => true,     
    'samesite' => 'Lax', 
]); 
session_start(); 
if (!isset($_SESSION['cedula'])) {     
    header('Location: login.php'); 
    exit; 
} 

// Incluir la conexión a la base de datos
require 'config.php';

// DEBUG: Mostrar la cédula del usuario logueado
// echo "DEBUG - Cédula del usuario: " . $_SESSION['cedula'] . "<br>";

// Consultar el número real de contratos del funcionario logueado
try {
    $sql_contratos = "SELECT COUNT(*) as total_contratos FROM contratos WHERE identificacion_contratista = ?";
    $stmt_contratos = $pdo->prepare($sql_contratos);
    $stmt_contratos->execute([$_SESSION['cedula']]);
    $resultado_contratos = $stmt_contratos->fetch(PDO::FETCH_ASSOC);
    $total_contratos = $resultado_contratos['total_contratos'];
    
    // DEBUG: Ver resultado de la consulta
    //echo "DEBUG - Total contratos encontrados: " . $total_contratos . "<br>";
        
} catch (PDOException $e) {
    // DEBUG: Ver error si existe
    // echo "ERROR en consulta de contratos: " . $e->getMessage() . "<br>";
    error_log('Panel: ' . $e->getMessage());
    $total_contratos = 0;
}

// Si es admin, contar total de usuarios
$total_usuarios = 0;
if ($_SESSION['rol'] === 'ADMIN') { // Convertir a minúscula para comparar
    try {
        $sql_usuarios = "SELECT COUNT(*) as total_usuarios FROM usuarios";
        $stmt_usuarios = $pdo->prepare($sql_usuarios);
        $stmt_usuarios->execute();
        $resultado_usuarios = $stmt_usuarios->fetch(PDO::FETCH_ASSOC);
        $total_usuarios = $resultado_usuarios['total_usuarios'];
        
        // DEBUG: Ver total de usuarios
        // echo "DEBUG - Total usuarios en sistema: " . $total_usuarios . "<br>";
        
    } catch (PDOException $e) {
        // DEBUG: Ver error de usuarios si existe
        // echo "ERROR en consulta de usuarios: " . $e->getMessage() . "<br>";
        $total_usuarios = 0;
    }
}

// DEBUG: Ver rol del usuario
// echo "DEBUG - Rol del usuario: " . $_SESSION['rol'] . "<br>";
// echo "DEBUG - ¿Es admin? " . (strtolower($_SESSION['rol']) === 'admin' ? 'SÍ' : 'NO') . "<br><br>";
?> 
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Panel de Control</title>
    <link href="assets/bootstrap/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<?php $esAdmin = ($_SESSION['rol'] === 'ADMIN'); ?>
<nav class="navbar navbar-dark bg-dark">
  <div class="container">
    <span class="navbar-brand">GeneradorNube</span>
    <a href="logout.php" class="btn btn-outline-light btn-sm">Cerrar Sesión</a>
  </div>
</nav>
<main class="container py-4">
  <div class="card mb-4"><div class="card-body">
    <h1 class="h4">¡Bienvenido, <?= htmlspecialchars($_SESSION['nombre']) ?>!</h1>
    <p class="mb-0 text-muted">Cédula: <?= htmlspecialchars($_SESSION['cedula']) ?>
      <span class="badge text-bg-primary ms-2"><?= htmlspecialchars(strtoupper($_SESSION['rol'])) ?></span></p>
  </div></div>

  <div class="row g-3 mb-4">
    <div class="col-6 col-md-3"><div class="card text-center"><div class="card-body">
      <div class="fs-2 fw-bold"><?= (int)$total_contratos ?></div><div class="text-muted">Contratos</div>
    </div></div></div>
    <?php if ($esAdmin): ?>
    <div class="col-6 col-md-3"><div class="card text-center"><div class="card-body">
      <div class="fs-2 fw-bold"><?= (int)$total_usuarios ?></div><div class="text-muted">Usuarios</div>
    </div></div></div>
    <?php endif; ?>
  </div>

  <div class="row g-4">
    <div class="col-md-6">
      <h2 class="h5">Panel Principal</h2>
      <div class="list-group">
        <a class="list-group-item list-group-item-action py-3" href="contratos.php"><strong>Mis Contratos</strong><br><span class="text-muted">Ver y gestionar tus contratos</span></a>
        <a class="list-group-item list-group-item-action py-3" href="perfil.php"><strong>Mi Perfil</strong><br><span class="text-muted">Actualizar información personal</span></a>
      </div>
    </div>
    <?php if ($esAdmin): ?>
    <div class="col-md-6">
      <h2 class="h5">Administración</h2>
      <div class="list-group">
        <a class="list-group-item list-group-item-action py-3" href="manage.php"><strong>Gestión de Usuarios</strong><br><span class="text-muted">Usuarios, contratos y obligaciones</span></a>
        <a class="list-group-item list-group-item-action py-3" href="reports.php"><strong>Reportes</strong><br><span class="text-muted">Indicadores y descarga en CSV</span></a>
      </div>
    </div>
    <?php endif; ?>
  </div>
</main>
</body>
</html>
