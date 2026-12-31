<?php 
session_start(); 
require 'config.php'; 

// Verificar acceso de administrador
if (!isset($_SESSION['cedula']) || strtoupper($_SESSION['rol']) !== 'ADMIN') {
    die('Acceso denegado. Debe ser administrador para acceder a esta página.'); 
}

// Aumentar límite de memoria si es necesario
ini_set('memory_limit', '256M');

$message = '';
$error = '';

// --- CARGA INICIAL DE DATOS ---

// Contar total de usuarios
try {
    $count_stmt = $pdo->query("SELECT COUNT(*) as total FROM usuarios");
    $total_users = $count_stmt->fetch(PDO::FETCH_ASSOC)['total'];
} catch (Exception $e) {
    $total_users = 0;
}

// Leer todos los usuarios
$stmt = $pdo->prepare("SELECT Cedula, Nombre, Email, Rol FROM usuarios ORDER BY Nombre ASC");
$stmt->execute();
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Leer contratos con TODAS las columnas (para listados y datalist)
$contracts_stmt = $pdo->query("
    SELECT c.*, u.Nombre as usuario_nombre 
    FROM contratos c 
    LEFT JOIN usuarios u ON c.IDENTIFICACION_CONTRATISTA = u.Cedula 
    ORDER BY c.FECHA_INICIO_CONTRATO DESC
");
$contracts = $contracts_stmt->fetchAll(PDO::FETCH_ASSOC);

// Leer obligaciones (todas las columnas)
$obligations_stmt = $pdo->query("
    SELECT * FROM obligaciones ORDER BY CONTRATO_OB DESC
");
$obligations = $obligations_stmt->fetchAll(PDO::FETCH_ASSOC);
$total_obligations = count($obligations);

// ----------------- OPERACIONES CRUD -----------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        // -------- Usuarios (insert/update/delete/change_password) --------
        if ($_POST['action'] === 'insert_user') {
            $cedula = trim($_POST['cedula']);
            $nombre = trim($_POST['nombre']);
            $email = trim($_POST['email']);
            $clave = password_hash($_POST['clave'], PASSWORD_DEFAULT);
            $rol = $_POST['rol'];
            
            // Verificar que el usuario no exista
            $check_stmt = $pdo->prepare("SELECT COUNT(*) FROM usuarios WHERE Cedula = ? OR Email = ?");
            $check_stmt->execute([$cedula, $email]);
            
            if ((int)$check_stmt->fetchColumn() === 0) {
                $i = $pdo->prepare("INSERT INTO usuarios (Cedula, Nombre, Email, ClaveHash, Rol) VALUES (?,?,?,?,?)");
                $i->execute([$cedula, $nombre, $email, $clave, $rol]);
                $message = "Usuario creado exitosamente";
            http_response_code(201);
            } else {
                $error = "Ya existe un usuario con esa cédula o email";
                http_response_code(409);
            }
        }

        if ($_POST['action'] === 'update_user') {
            $cedula = trim($_POST['edit_cedula']);
            $nombre = trim($_POST['edit_nombre']);
            $email = trim($_POST['edit_email']);
            $rol = $_POST['edit_rol'];
            $original_cedula = $_POST['original_cedula'];
            
            $u_stmt = $pdo->prepare("UPDATE usuarios SET Cedula=?, Nombre=?, Email=?, Rol=? WHERE Cedula=?");
            $u_stmt->execute([$cedula, $nombre, $email, $rol, $original_cedula]);
            $message = "Usuario actualizado exitosamente";
        }

        if ($_POST['action'] === 'delete_user') {
            $cedula = $_POST['delete_cedula'];
            
            // Verificar que no sea el último admin
            $admin_count = $pdo->query("SELECT COUNT(*) FROM usuarios WHERE Rol = 'ADMIN'")->fetchColumn();
            $user_role = $pdo->prepare("SELECT Rol FROM usuarios WHERE Cedula = ?");
            $user_role->execute([$cedula]);
            $role = $user_role->fetchColumn();
            
            if ($role !== 'ADMIN' || $admin_count > 1) {
                $d_stmt = $pdo->prepare("DELETE FROM usuarios WHERE Cedula = ?");
                $d_stmt->execute([$cedula]);
                $message = "Usuario eliminado exitosamente";
            } else {
                $error = "No se puede eliminar el último administrador";
            }
        }

        // NUEVA ACCIÓN: cambiar contraseña
        if ($_POST['action'] === 'change_password') {
            $cedula = trim($_POST['change_cedula']);
            $new_password = $_POST['new_password'] ?? '';
            // Validación mínima
            if (empty($new_password) || strlen($new_password) < 6) {
                throw new Exception("La nueva contraseña debe tener al menos 6 caracteres.");
            }
            $hash = password_hash($new_password, PASSWORD_DEFAULT);
            $upd = $pdo->prepare("UPDATE usuarios SET ClaveHash = ? WHERE Cedula = ?");
            $upd->execute([$hash, $cedula]);
            $message = "Contraseña actualizada correctamente para la cédula $cedula";
        }

        // -------- Contratos (insert/update/delete) --------
        if ($_POST['action'] === 'insert_contract') {
            $fields = [
                'CONTRATO' => trim($_POST['contrato']),
                'TIPO_CONTRATO' => trim($_POST['tipo_contrato']),
                'NOMBRE_CONTRATISTA' => trim($_POST['nombre_contratista']),
                'IDENTIFICACION_CONTRATISTA' => trim($_POST['identificacion_contratista']),
                'VALOR_TOTAL_CONTRATO' => !empty($_POST['valor_total_contrato']) ? floatval($_POST['valor_total_contrato']) : null,
                'DURACION_CONTRATO' => trim($_POST['duracion_contrato']),
                'VALOR_MENSUAL' => !empty($_POST['valor_mensual']) ? floatval($_POST['valor_mensual']) : null,
                'FECHA_INICIO_CONTRATO' => !empty($_POST['fecha_inicio_contrato']) ? $_POST['fecha_inicio_contrato'] : null,
                'FECHA_FINAL_CONTRATO' => !empty($_POST['fecha_final_contrato']) ? $_POST['fecha_final_contrato'] : null,
                'OBJETO_CONTRATO' => trim($_POST['objeto_contrato']),
                'RUBRO_PRESUPUESTAL' => trim($_POST['rubro_presupuestal']),
                'APOYO_SUPERVISION' => trim($_POST['apoyo_supervision'] ?? ''),
                'CARGO_APOYO_SUPERVISION' => trim($_POST['cargo_apoyo_supervision'] ?? ''),
                'Cedula_Apoyo_Supervision' => trim($_POST['cedula_apoyo_supervision'] ?? ''),
                'Ciudad_Cedula_Apoyo_Supervision' => trim($_POST['ciudad_cedula_apoyo_supervision'] ?? ''),
                'RIESGO_ARL' => trim($_POST['riesgo_arl'] ?? ''),
                'SIPSE' => trim($_POST['sipse'] ?? ''),
                'AREA' => trim($_POST['area']),
                'ADICION1' => !empty($_POST['adicion1']) ? floatval($_POST['adicion1']) : null,
                'PRORROGA_MES1' => trim($_POST['prorroga_mes1'] ?? ''),
                'PRORROGA_DIAS1' => trim($_POST['prorroga_dias1'] ?? ''),
                'ADICION2' => !empty($_POST['adicion2']) ? floatval($_POST['adicion2']) : null,
                'PRORROGA_MES2' => trim($_POST['prorroga_mes2'] ?? ''),
                'PRORROGA_DIAS2' => trim($_POST['prorroga_dias2'] ?? ''),
                'TOTAL_ADICION' => !empty($_POST['total_adicion']) ? floatval($_POST['total_adicion']) : null,
                'TOTAL_PRORROGA' => !empty($_POST['total_prorroga']) ? floatval($_POST['total_prorroga']) : null,
                'INICIO_SUSPENSION' => !empty($_POST['inicio_suspension']) ? $_POST['inicio_suspension'] : null,
                'FINAL_SUSPENSION' => !empty($_POST['final_suspension']) ? $_POST['final_suspension'] : null,
                'PERIODO_SUSPENSION' => trim($_POST['periodo_suspension'] ?? ''),
                'EPS' => trim($_POST['eps'] ?? ''),
                'ARL' => trim($_POST['arl'] ?? ''),
                'PENSION' => trim($_POST['pension'] ?? ''),
                'DIRECCION_RESIDENCIA' => trim($_POST['direccion_residencia'] ?? ''),
                'TELEFONO' => trim($_POST['telefono'] ?? ''),
                'BANCO' => trim($_POST['banco'] ?? ''),
                'NUMERO_CUENTA_BANCARIA' => trim($_POST['numero_cuenta_bancaria'] ?? ''),
                'TIPO_CUENTA_BANCARIA' => trim($_POST['tipo_cuenta_bancaria'] ?? ''),
                'CORREO_ELECTRONICO' => trim($_POST['correo_electronico'] ?? ''),
                'LUGAR_EXPEDICION_CEDULA' => trim($_POST['lugar_expedicion_cedula'] ?? ''),
                'VIGENCIA' => trim($_POST['vigencia'] ?? ''),
                'SALDO_CRP' => !empty($_POST['saldo_crp']) ? floatval($_POST['saldo_crp']) : null,
                'DECLARA_RENTA' => !empty($_POST['declara_renta']) ? intval($_POST['declara_renta']) : null,
                'DEPENDIENTES' => !empty($_POST['dependientes']) ? intval($_POST['dependientes']) : null,
                'TIPO_DOCUMENTO_DEPENDIENTE' => trim($_POST['tipo_documento_dependiente'] ?? ''),
                'NUMERO_DOCUMENTO_DEPENDIENTE' => trim($_POST['numero_documento_dependiente'] ?? '')
            ];
            
            $columns = implode(', ', array_keys($fields));
            $placeholders = str_repeat('?,', count($fields) - 1) . '?';
            $values = array_values($fields);
            
            $sql = "INSERT INTO contratos ($columns) VALUES ($placeholders)";
            $contract_stmt = $pdo->prepare($sql);
            $contract_stmt->execute($values);
            $message = "Contrato creado exitosamente";
            http_response_code(201);
        }

        if ($_POST['action'] === 'update_contract') {
            $fields = [
                'CONTRATO' => trim($_POST['contrato']),
                'TIPO_CONTRATO' => trim($_POST['tipo_contrato']),
                'NOMBRE_CONTRATISTA' => trim($_POST['nombre_contratista']),
                'VALOR_TOTAL_CONTRATO' => !empty($_POST['valor_total_contrato']) ? floatval($_POST['valor_total_contrato']) : null,
                'DURACION_CONTRATO' => trim($_POST['duracion_contrato']),
                'VALOR_MENSUAL' => !empty($_POST['valor_mensual']) ? floatval($_POST['valor_mensual']) : null,
                'FECHA_INICIO_CONTRATO' => !empty($_POST['fecha_inicio_contrato']) ? $_POST['fecha_inicio_contrato'] : null,
                'FECHA_FINAL_CONTRATO' => !empty($_POST['fecha_final_contrato']) ? $_POST['fecha_final_contrato'] : null,
                'OBJETO_CONTRATO' => trim($_POST['objeto_contrato']),
                'RUBRO_PRESUPUESTAL' => trim($_POST['rubro_presupuestal']),
                'APOYO_SUPERVISION' => trim($_POST['apoyo_supervision'] ?? ''),
                'CARGO_APOYO_SUPERVISION' => trim($_POST['cargo_apoyo_supervision'] ?? ''),
                'Cedula_Apoyo_Supervision' => trim($_POST['cedula_apoyo_supervision'] ?? ''),
                'Ciudad_Cedula_Apoyo_Supervision' => trim($_POST['ciudad_cedula_apoyo_supervision'] ?? ''),
                'RIESGO_ARL' => trim($_POST['riesgo_arl'] ?? ''),
                'SIPSE' => trim($_POST['sipse'] ?? ''),
                'AREA' => trim($_POST['area']),
                'ADICION1' => !empty($_POST['adicion1']) ? floatval($_POST['adicion1']) : null,
                'PRORROGA_MES1' => trim($_POST['prorroga_mes1'] ?? ''),
                'PRORROGA_DIAS1' => trim($_POST['prorroga_dias1'] ?? ''),
                'ADICION2' => !empty($_POST['adicion2']) ? floatval($_POST['adicion2']) : null,
                'PRORROGA_MES2' => trim($_POST['prorroga_mes2'] ?? ''),
                'PRORROGA_DIAS2' => trim($_POST['prorroga_dias2'] ?? ''),
                'TOTAL_ADICION' => !empty($_POST['total_adicion']) ? floatval($_POST['total_adicion']) : null,
                'TOTAL_PRORROGA' => !empty($_POST['total_prorroga']) ? floatval($_POST['total_prorroga']) : null,
                'INICIO_SUSPENSION' => !empty($_POST['inicio_suspension']) ? $_POST['inicio_suspension'] : null,
                'FINAL_SUSPENSION' => !empty($_POST['final_suspension']) ? $_POST['final_suspension'] : null,
                'PERIODO_SUSPENSION' => trim($_POST['periodo_suspension'] ?? ''),
                'EPS' => trim($_POST['eps'] ?? ''),
                'ARL' => trim($_POST['arl'] ?? ''),
                'PENSION' => trim($_POST['pension'] ?? ''),
                'DIRECCION_RESIDENCIA' => trim($_POST['direccion_residencia'] ?? ''),
                'TELEFONO' => trim($_POST['telefono'] ?? ''),
                'BANCO' => trim($_POST['banco'] ?? ''),
                'NUMERO_CUENTA_BANCARIA' => trim($_POST['numero_cuenta_bancaria'] ?? ''),
                'TIPO_CUENTA_BANCARIA' => trim($_POST['tipo_cuenta_bancaria'] ?? ''),
                'CORREO_ELECTRONICO' => trim($_POST['correo_electronico'] ?? ''),
                'LUGAR_EXPEDICION_CEDULA' => trim($_POST['lugar_expedicion_cedula'] ?? ''),
                'VIGENCIA' => trim($_POST['vigencia'] ?? ''),
                'SALDO_CRP' => !empty($_POST['saldo_crp']) ? floatval($_POST['saldo_crp']) : null,
                'DECLARA_RENTA' => !empty($_POST['declara_renta']) ? intval($_POST['declara_renta']) : null,
                'DEPENDIENTES' => !empty($_POST['dependientes']) ? intval($_POST['dependientes']) : null,
                'TIPO_DOCUMENTO_DEPENDIENTE' => trim($_POST['tipo_documento_dependiente'] ?? ''),
                'NUMERO_DOCUMENTO_DEPENDIENTE' => trim($_POST['numero_documento_dependiente'] ?? '')
            ];
            
            $original_contrato = $_POST['original_contrato'];
            $setParts = array_map(function($key) { return "$key=?"; }, array_keys($fields));
            $setClause = implode(', ', $setParts);
            $values = array_values($fields);
            $values[] = $original_contrato; // Para el WHERE
            
            $sql = "UPDATE contratos SET $setClause WHERE CONTRATO=?";
            $update_contract = $pdo->prepare($sql);
            $update_contract->execute($values);
            $message = "Contrato actualizado exitosamente";
        }

        if ($_POST['action'] === 'delete_contract') {
            $contrato = $_POST['delete_contrato'];
            $d_stmt = $pdo->prepare("DELETE FROM contratos WHERE CONTRATO = ?");
            $d_stmt->execute([$contrato]);
            $message = "Contrato eliminado exitosamente";
        }

        // -------- Obligaciones (nueva sección CRUD) --------
        // Definimos las columnas que existen en la tabla 'obligaciones' según la imagen:
        $ob_cols = [
            'CONTRATO_OB',
            'OBLIGACIONESPECIFICA1','OBLIGACIONESPECIFICA2','OBLIGACIONESPECIFICA3','OBLIGACIONESPECIFICA4',
            'OBLIGACIONESPECIFICA5','OBLIGACIONESPECIFICA6','OBLIGACIONESPECIFICA7','OBLIGACIONESPECIFICA8',
            'OBLIGACIONESPECIFICA9','OBLIGACIONESPECIFICA10','OBLIGACIONESPECIFICA11','OBLIGACIONESPECIFICA12',
            'OBLIGACIONESPECIFICA13','OBLIGACIONESPECIFICA14','OBLIGACIONESPECIFICA15','OBLIGACIONESPECIFICA16',
            'OBLIGACIONESPECIFICA17','OBLIGACIONESPECIFICA18','OBLIGACIONESPECIFICA19',
            'SIPSE_OB'
        ];

        if ($_POST['action'] === 'insert_obligation') {
            $fields = [];
            foreach ($ob_cols as $col) {
                $val = isset($_POST[$col]) ? trim($_POST[$col]) : null;
                // For numeric/nullable handling we keep as-is; all are varchar in DB per screenshot
                $fields[$col] = $val === '' ? null : $val;
            }

            // Verificar no duplicado por PK CONTRATO_OB
            $check = $pdo->prepare("SELECT COUNT(*) FROM obligaciones WHERE CONTRATO_OB = ?");
            $check->execute([$fields['CONTRATO_OB']]);
            if ($check->fetchColumn() > 0) {
                $error = "Ya existe un registro de obligaciones para el contrato " . htmlspecialchars($fields['CONTRATO_OB']);
            } else {
                $columns = implode(', ', array_keys($fields));
                $placeholders = rtrim(str_repeat('?,', count($fields)), ',');
                $stmt = $pdo->prepare("INSERT INTO obligaciones ($columns) VALUES ($placeholders)");
                $stmt->execute(array_values($fields));
                $message = "Obligación creada exitosamente";
            http_response_code(201);
            }
        }

        if ($_POST['action'] === 'update_obligation') {
            $contract_key = $_POST['original_contrato_ob'];
            $fields = [];
            foreach ($ob_cols as $col) {
                // skip PK on set; we'll include all columns but CONTRATO_OB can be updated if user changes it
                $val = isset($_POST[$col]) ? trim($_POST[$col]) : null;
                $fields[$col] = $val === '' ? null : $val;
            }

            // Build SET clause (we'll allow updating CONTRATO_OB as well, using original key in WHERE)
            $setParts = [];
            $values = [];
            foreach ($fields as $k => $v) {
                $setParts[] = "$k = ?";
                $values[] = $v;
            }
            $values[] = $contract_key; // WHERE original key

            $sql = "UPDATE obligaciones SET " . implode(', ', $setParts) . " WHERE CONTRATO_OB = ?";
            $u = $pdo->prepare($sql);
            $u->execute($values);
            $message = "Obligación actualizada exitosamente";
        }

        if ($_POST['action'] === 'delete_obligation') {
            $contrato_ob = $_POST['delete_contrato_ob'];
            $d = $pdo->prepare("DELETE FROM obligaciones WHERE CONTRATO_OB = ?");
            $d->execute([$contrato_ob]);
            $message = "Registro de obligaciones eliminado exitosamente";
        }

    } catch (Exception $e) {
        // Mensaje de error genérico + mensaje real para debugging (puedes quitar en producción)
        $error = "Error: " . $e->getMessage();
    }

    // --- Recargar datos después de operaciones ---
    try {
        $count_stmt = $pdo->query("SELECT COUNT(*) as total FROM usuarios");
        $total_users = $count_stmt->fetch(PDO::FETCH_ASSOC)['total'];
    } catch (Exception $e) {
        $total_users = 0;
    }

    $stmt = $pdo->prepare("SELECT Cedula, Nombre, Email, Rol FROM usuarios ORDER BY Nombre ASC");
    $stmt->execute();
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $contracts_stmt = $pdo->query("
        SELECT c.*, u.Nombre as usuario_nombre 
        FROM contratos c 
        LEFT JOIN usuarios u ON c.IDENTIFICACION_CONTRATISTA = u.Cedula 
        ORDER BY c.FECHA_INICIO_CONTRATO DESC
    ");
    $contracts = $contracts_stmt->fetchAll(PDO::FETCH_ASSOC);

    $obligations_stmt = $pdo->query("SELECT * FROM obligaciones ORDER BY CONTRATO_OB DESC");
    $obligations = $obligations_stmt->fetchAll(PDO::FETCH_ASSOC);
    $total_obligations = count($obligations);
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestión Administrativa</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        table { border-collapse: collapse; width: 100%; margin: 20px 0; font-size: 12px; }
        th, td { border: 1px solid #ddd; padding: 6px; text-align: left; }
        th { background-color: #f2f2f2; font-weight: bold; }
        .form-section { margin: 30px 0; padding: 20px; border: 1px solid #ccc; background-color: #f9f9f9; }
        .form-inline { display: inline-block; margin: 5px 0; }
        .form-inline input, .form-inline select, .form-inline textarea { margin: 2px; font-size: 11px; }
        .message { color: green; font-weight: bold; background: #d4edda; padding: 10px; margin: 10px 0; border: 1px solid #c3e6cb; }
        .error { color: red; font-weight: bold; background: #f8d7da; padding: 10px; margin: 10px 0; border: 1px solid #f5c6cb; }
        button { padding: 5px 10px; margin: 2px; cursor: pointer; }
        .btn-danger { background-color: #dc3545; color: white; border: none; }
        .btn-primary { background-color: #007bff; color: white; border: none; }
        .btn-success { background-color: #28a745; color: white; border: none; }
        .btn-warning { background-color: #ffc107; color: black; border: none; }
        input[type="text"], input[type="email"], input[type="password"], input[type="number"], 
        input[type="date"], select, textarea { padding: 4px; }
        .compact-form input { width: 80px; }
        .compact-form select { width: 90px; }
        .compact-form textarea { width: 120px; height: 40px; }
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 15px; }
        .form-group { display: flex; flex-direction: column; }
        .form-group label { font-weight: bold; margin-bottom: 5px; }
        .navigation { background: #343a40; color: white; padding: 15px; margin: -20px -20px 20px -20px; }
        .navigation a { color: #ffc107; text-decoration: none; margin-right: 20px; }
        .navigation a:hover { text-decoration: underline; }
        .collapsible {
            background-color: #007bff;
            color: white;
            cursor: pointer;
            padding: 15px;
            width: 100%;
            border: none;
            text-align: left;
            outline: none;
            font-size: 16px;
            font-weight: bold;
            border-radius: 5px;
            margin-bottom: 10px;
            transition: 0.3s;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .collapsible:hover { background-color: #0056b3; }
        .collapsible.active { background-color: #0056b3; }
        .collapsible::after {
            content: '\002B';
            font-weight: bold;
            color: white;
            transition: transform 0.3s;
        }
        .collapsible.active::after {
            content: '\2212';
        }
        .collapsible-content {
            display: none;
            background-color: #f9f9f9;
            border: 1px solid #ddd;
            border-radius: 0 0 5px 5px;
            margin-bottom: 10px;
        }
        .collapsible-content.show {
            display: block;
        }
        .contract-table-wrapper, .obligation-table-wrapper {
            max-height: 600px;
            overflow-y: auto;
            border: 1px solid #ddd;
            margin: 20px 0;
        }
        .contract-table {
            width: 100%;
            min-width: 1800px;
        }
        .obligation-table {
            width: 100%;
            min-width: 1200px;
        }
        .contract-table thead th, .obligation-table thead th {
            position: sticky;
            top: 0;
            background: #f2f2f2;
            z-index: 10;
        }
        .filter-section {
            margin: 15px 0;
            background: #f8f9fa;
            padding: 15px;
            border-radius: 5px;
        }

        /* Estilo para el formulario de cambio de contraseña inline */
        .change-pass-form { display: none; margin-top: 6px; }
        .change-pass-input { width: 160px; padding: 4px; margin-right: 6px; }
        .small-btn { font-size: 11px; padding: 4px 8px; }
    </style>
</head>
<body>

<div class="navigation">
    <h1 style="margin: 0; display: inline-block;">Panel de Gestión Administrativa</h1>
    <div style="float: right;">
        <a href="dashboard.php">Dashboard</a>
        <a href="reports.php">Reportes</a>
        <a href="logout.php">Cerrar Sesión</a>
    </div>
</div>

<?php if ($message): ?>
    <div class="message"><?php echo htmlspecialchars($message); ?></div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="error"><?php echo htmlspecialchars($error); ?></div>
<?php endif; ?>

<!-- GESTIÓN DE USUARIOS -->
<button type="button" class="collapsible" data-target="users-content">
    <span>👥 Gestión de Usuarios (<?php echo $total_users; ?> usuarios - Mostrando <?php echo count($users); ?>)</span>
</button>
<div class="collapsible-content" id="users-content">
    <div class="form-section" style="border: none; margin: 0;">
        <!-- Filtro de búsqueda -->
        <div style="margin: 10px 0; background: #f8f9fa; padding: 15px; border-radius: 5px;">
            <input type="text" id="userSearch" placeholder="Buscar usuarios por cédula, nombre, email o rol..." 
                   style="width: 100%; padding: 8px; font-size: 14px; border: 1px solid #ddd; border-radius: 4px;">
            <div style="margin-top: 5px; font-size: 12px; color: #666;">
                Mostrando <span id="visibleCount"><?php echo count($users); ?></span> de <?php echo count($users); ?> usuarios
            </div>
        </div>

        <div style="max-height: 600px; overflow-y: auto; border: 1px solid #ddd;">
            <table id="usersTable">
                <thead style="position: sticky; top: 0; background: #f2f2f2;">
                    <tr>
                        <th>Cédula</th>
                        <th>Nombre</th>
                        <th>Email</th>
                        <th>Rol</th>
                        <th style="width: 380px;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($users as $user): 
                        $safeCed = htmlspecialchars($user['Cedula']);
                    ?>
                    <tr class="user-row">
                        <td><?php echo $safeCed ?></td>
                        <td><?php echo htmlspecialchars($user['Nombre']) ?></td>
                        <td><?php echo htmlspecialchars($user['Email']) ?></td>
                        <td><?php echo htmlspecialchars($user['Rol']) ?></td>
                        <td>
                            <button type="button" class="btn-warning small-btn" onclick="editUser('<?php echo $safeCed ?>')">Editar</button>

                            <!-- Botón para mostrar el formulario inline de cambio de contraseña -->
                            <button type="button" class="btn-primary small-btn" onclick="toggleChangePass('<?php echo $safeCed ?>')">Cambiar contraseña</button>

                            <form class="form-inline" method="POST" style="display: inline;" 
                                  onsubmit="return confirm('¿Está seguro de eliminar este usuario?')">
                                <input type="hidden" name="action" value="delete_user">
                                <input type="hidden" name="delete_cedula" value="<?php echo $safeCed ?>">
                                <button type="submit" class="btn-danger small-btn">Eliminar</button>
                            </form>

                            <!-- Formulario inline oculto para cambiar contraseña -->
                            <div id="changePassForm-<?php echo $safeCed ?>" class="change-pass-form">
                                <form method="POST" onsubmit="return validateChangePassForm('<?php echo $safeCed ?>')">
                                    <input type="hidden" name="action" value="change_password">
                                    <input type="hidden" name="change_cedula" value="<?php echo $safeCed ?>">
                                    <input type="password" name="new_password" id="new_password_<?php echo $safeCed ?>" placeholder="Nueva contraseña (mín 6)" class="change-pass-input" required>
                                    <button type="submit" class="btn-success small-btn">Guardar</button>
                                    <button type="button" class="btn-warning small-btn" onclick="toggleChangePass('<?php echo $safeCed ?>')">Cancelar</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Formulario de edición (oculto por defecto) -->
        <div id="editUserForm" style="display: none; background: #fff3cd; padding: 15px; margin: 15px 0; border: 1px solid #ffeaa7; border-radius: 5px;">
            <h4>Editar Usuario</h4>
            <form method="POST">
                <input type="hidden" name="action" value="update_user">
                <input type="hidden" name="original_cedula" id="editOriginalCedula">
                
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 10px;">
                    <div>
                        <label>Cédula:</label>
                        <input type="text" name="edit_cedula" id="editCedula" required style="width: 100%;">
                    </div>
                    <div>
                        <label>Nombre:</label>
                        <input type="text" name="edit_nombre" id="editNombre" required style="width: 100%;">
                    </div>
                    <div>
                        <label>Email:</label>
                        <input type="email" name="edit_email" id="editEmail" required style="width: 100%;">
                    </div>
                    <div>
                        <label>Rol:</label>
                        <select name="edit_rol" id="editRol" required style="width: 100%;">
                            <option value="USUARIO">Usuario</option>
                            <option value="ADMIN">Administrador</option>
                        </select>
                    </div>
                </div>
                
                <div style="margin-top: 10px;">
                    <button type="submit" class="btn-primary">Actualizar Usuario</button>
                    <button type="button" class="btn-primary" onclick="cancelUserEdit()">Cancelar</button>
                </div>
            </form>
        </div>

        <h3>➕ Agregar Nuevo Usuario</h3>
        <form method="POST">
            <input type="hidden" name="action" value="insert_user">
            <div class="form-grid">
                <div class="form-group">
                    <label>Cédula:</label>
                    <input type="text" name="cedula" required maxlength="20">
                </div>
                <div class="form-group">
                    <label>Nombre:</label>
                    <input type="text" name="nombre" required maxlength="200">
                </div>
                <div class="form-group">
                    <label>Email:</label>
                    <input type="email" name="email" required maxlength="100">
                </div>
                <div class="form-group">
                    <label>Contraseña:</label>
                    <input type="password" name="clave" required minlength="6">
                </div>
                <div class="form-group">
                    <label>Rol:</label>
                    <select name="rol" required>
                        <option value="USUARIO">Usuario</option>
                        <option value="ADMIN">Administrador</option>
                    </select>
                </div>
            </div>
            <button type="submit" class="btn-success">Crear Usuario</button>
        </form>
    </div>
</div>

<!-- GESTIÓN DE CONTRATOS -->
<button type="button" class="collapsible" data-target="contracts-content">
    <span>📋 Gestión de Contratos (<?php echo count($contracts); ?> contratos)</span>
</button>
<div class="collapsible-content" id="contracts-content">
    <div class="form-section" style="border: none; margin: 0;">
        <!-- Filtro de búsqueda para contratos -->
        <div class="filter-section">
            <input type="text" id="contractSearch" placeholder="Buscar contratos por número, contratista, tipo, área..." 
                   style="width: 100%; padding: 8px; font-size: 14px; border: 1px solid #ddd; border-radius: 4px;">
            <div style="margin-top: 5px; font-size: 12px; color: #666;">
                Mostrando <span id="contractVisibleCount"><?php echo count($contracts); ?></span> de <?php echo count($contracts); ?> contratos
            </div>
        </div>

        <div class="contract-table-wrapper">
            <table class="contract-table" id="contractsTable">
                <thead>
                    <tr>
                        <th style="min-width: 100px;">Contrato</th>
                        <th style="min-width: 120px;">Tipo</th>
                        <th style="min-width: 200px;">Contratista</th>
                        <th style="min-width: 120px;">Identificación</th>
                        <th style="min-width: 120px;">Valor Total</th>
                        <th style="min-width: 100px;">Duración</th>
                        <th style="min-width: 120px;">Valor Mensual</th>
                        <th style="min-width: 100px;">F. Inicio</th>
                        <th style="min-width: 100px;">F. Final</th>
                        <th style="min-width: 150px;">Objeto</th>
                        <th style="min-width: 100px;">Rubro</th>
                        <th style="min-width: 120px;">Área</th>
                        <th style="min-width: 150px;">Apoyo Supervisión</th>
                        <th style="min-width: 100px;">SIPSE</th>
                        <th style="min-width: 100px;">Vigencia</th>
                        <th style="min-width: 100px;">EPS</th>
                        <th style="min-width: 100px;">ARL</th>
                        <th style="min-width: 100px;">Pensión</th>
                        <th style="min-width: 120px;">Teléfono</th>
                        <th style="min-width: 100px;">Banco</th>
                        <th style="min-width: 120px;">Cuenta</th>
                        <th style="min-width: 100px;">Tipo Cuenta</th>
                        <th style="min-width: 150px;">Email</th>
                        <th style="min-width: 200px;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($contracts as $contract): ?>
                    <tr class="contract-row">
                        <td><?php echo htmlspecialchars($contract['CONTRATO'] ?? '') ?></td>
                        <td><?php echo htmlspecialchars($contract['TIPO_CONTRATO'] ?? '') ?></td>
                        <td><?php echo htmlspecialchars($contract['NOMBRE_CONTRATISTA'] ?? '') ?></td>
                        <td><?php echo htmlspecialchars($contract['IDENTIFICACION_CONTRATISTA'] ?? '') ?></td>
                        <td>$<?php echo $contract['VALOR_TOTAL_CONTRATO'] ? number_format($contract['VALOR_TOTAL_CONTRATO'], 0, ',', '.') : '0' ?></td>
                        <td><?php echo htmlspecialchars($contract['DURACION_CONTRATO'] ?? '') ?></td>
                        <td>$<?php echo $contract['VALOR_MENSUAL'] ? number_format($contract['VALOR_MENSUAL'], 0, ',', '.') : '0' ?></td>
                        <td><?php echo $contract['FECHA_INICIO_CONTRATO'] ?? '' ?></td>
                        <td><?php echo $contract['FECHA_FINAL_CONTRATO'] ?? '' ?></td>
                        <td title="<?php echo htmlspecialchars($contract['OBJETO_CONTRATO'] ?? '') ?>" style="max-width: 150px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                            <?php echo htmlspecialchars(substr($contract['OBJETO_CONTRATO'] ?? '', 0, 50)) ?><?php echo strlen($contract['OBJETO_CONTRATO'] ?? '') > 50 ? '...' : '' ?>
                        </td>
                        <td><?php echo htmlspecialchars($contract['RUBRO_PRESUPUESTAL'] ?? '') ?></td>
                        <td><?php echo htmlspecialchars($contract['AREA'] ?? '') ?></td>
                        <td><?php echo htmlspecialchars($contract['APOYO_SUPERVISION'] ?? '') ?></td>
                        <td><?php echo htmlspecialchars($contract['SIPSE'] ?? '') ?></td>
                        <td><?php echo htmlspecialchars($contract['VIGENCIA'] ?? '') ?></td>
                        <td><?php echo htmlspecialchars($contract['EPS'] ?? '') ?></td>
                        <td><?php echo htmlspecialchars($contract['ARL'] ?? '') ?></td>
                        <td><?php echo htmlspecialchars($contract['PENSION'] ?? '') ?></td>
                        <td><?php echo htmlspecialchars($contract['TELEFONO'] ?? '') ?></td>
                        <td><?php echo htmlspecialchars($contract['BANCO'] ?? '') ?></td>
                        <td><?php echo htmlspecialchars($contract['NUMERO_CUENTA_BANCARIA'] ?? '') ?></td>
                        <td><?php echo htmlspecialchars($contract['TIPO_CUENTA_BANCARIA'] ?? '') ?></td>
                        <td><?php echo htmlspecialchars($contract['CORREO_ELECTRONICO'] ?? '') ?></td>
                        <td>
                            <button type="button" class="btn-warning" onclick="editContract('<?php echo htmlspecialchars($contract['CONTRATO']) ?>')">Editar</button>
                            
                            <form class="form-inline" method="POST" style="display: inline;" onsubmit="return confirm('¿Está seguro de eliminar este contrato?')">
                                <input type="hidden" name="action" value="delete_contract">
                                <input type="hidden" name="delete_contrato" value="<?php echo htmlspecialchars($contract['CONTRATO']) ?>">
                                <button type="submit" class="btn-danger">Eliminar</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <h3>➕ Agregar / Editar Contrato</h3>
        <form method="POST" id="contractForm">
            <input type="hidden" name="action" value="insert_contract" id="contractAction">
            <input type="hidden" name="original_contrato" id="originalContrato">
            
            <div class="form-grid">
                <div class="form-group">
                    <label>Número de Contrato:</label>
                    <input type="text" name="contrato" id="contrato" required maxlength="50">
                </div>
                <div class="form-group">
                    <label>Tipo de Contrato:</label>
                    <input type="text" name="tipo_contrato" id="tipo_contrato" required maxlength="100">
                </div>
                <div class="form-group">
                    <label>Nombre Contratista:</label>
                    <input type="text" name="nombre_contratista" id="nombre_contratista" required maxlength="200">
                </div>
                <div class="form-group">
                    <label>Identificación Contratista:</label>
                    <input type="text" name="identificacion_contratista" id="identificacion_contratista" required maxlength="20">
                </div>
                <div class="form-group">
                    <label>Valor Total:</label>
                    <input type="number" name="valor_total_contrato" id="valor_total_contrato" step="0.01" min="0">
                </div>
                <div class="form-group">
                    <label>Duración:</label>
                    <input type="text" name="duracion_contrato" id="duracion_contrato" maxlength="20">
                </div>
                <div class="form-group">
                    <label>Valor Mensual:</label>
                    <input type="number" name="valor_mensual" id="valor_mensual" step="0.01" min="0">
                </div>
                <div class="form-group">
                    <label>Fecha Inicio:</label>
                    <input type="date" name="fecha_inicio_contrato" id="fecha_inicio_contrato">
                </div>
                <div class="form-group">
                    <label>Fecha Final:</label>
                    <input type="date" name="fecha_final_contrato" id="fecha_final_contrato">
                </div>
                <div class="form-group">
                    <label>Rubro Presupuestal:</label>
                    <input type="text" name="rubro_presupuestal" id="rubro_presupuestal" maxlength="20">
                </div>
                <div class="form-group">
                    <label>Área:</label>
                    <input type="text" name="area" id="area" maxlength="100">
                </div>
                <div class="form-group">
                    <label>Apoyo Supervisión:</label>
                    <input type="text" name="apoyo_supervision" id="apoyo_supervision" maxlength="200">
                </div>
            </div>
            
            <div class="form-group">
                <label>Objeto del Contrato:</label>
                <textarea name="objeto_contrato" id="objeto_contrato" rows="4" style="width: 100%;" required></textarea>
            </div>
            
            <!-- Campos adicionales colapsables -->
            <button type="button" class="collapsible" data-target="additional-fields" style="margin: 20px 0 10px 0; background-color: #28a745;">
                <span>📋 Campos Adicionales del Contrato</span>
            </button>
            <div class="collapsible-content" id="additional-fields">
                <div class="form-grid" style="padding: 20px;">
                    <!-- (mantener los mismos campos del formulario anterior) -->
                    <div class="form-group">
                        <label>Cargo Apoyo Supervisión:</label>
                        <input type="text" name="cargo_apoyo_supervision" id="cargo_apoyo_supervision" maxlength="100">
                    </div>
                    <div class="form-group">
                        <label>Cédula Apoyo Supervisión:</label>
                        <input type="text" name="cedula_apoyo_supervision" id="cedula_apoyo_supervision" maxlength="20">
                    </div>
                    <div class="form-group">
                        <label>Ciudad Cédula Apoyo:</label>
                        <input type="text" name="ciudad_cedula_apoyo_supervision" id="ciudad_cedula_apoyo_supervision" maxlength="100">
                    </div>
                    <div class="form-group">
                        <label>Riesgo ARL:</label>
                        <input type="text" name="riesgo_arl" id="riesgo_arl" maxlength="50">
                    </div>
                    <div class="form-group">
                        <label>SIPSE:</label>
                        <input type="text" name="sipse" id="sipse" maxlength="20">
                    </div>
                    <div class="form-group">
                        <label>Adición 1:</label>
                        <input type="number" name="adicion1" id="adicion1" step="0.01">
                    </div>
                    <div class="form-group">
                        <label>Prórroga Mes 1:</label>
                        <input type="text" name="prorroga_mes1" id="prorroga_mes1" maxlength="20">
                    </div>
                    <div class="form-group">
                        <label>Prórroga Días 1:</label>
                        <input type="text" name="prorroga_dias1" id="prorroga_dias1" maxlength="20">
                    </div>
                    <div class="form-group">
                        <label>Adición 2:</label>
                        <input type="number" name="adicion2" id="adicion2" step="0.01">
                    </div>
                    <div class="form-group">
                        <label>Prórroga Mes 2:</label>
                        <input type="text" name="prorroga_mes2" id="prorroga_mes2" maxlength="20">
                    </div>
                    <div class="form-group">
                        <label>Prórroga Días 2:</label>
                        <input type="text" name="prorroga_dias2" id="prorroga_dias2" maxlength="20">
                    </div>
                    <div class="form-group">
                        <label>Total Adición:</label>
                        <input type="number" name="total_adicion" id="total_adicion" step="0.01">
                    </div>
                    <div class="form-group">
                        <label>Total Prórroga:</label>
                        <input type="number" name="total_prorroga" id="total_prorroga" step="0.01">
                    </div>
                    <div class="form-group">
                        <label>Inicio Suspensión:</label>
                        <input type="date" name="inicio_suspension" id="inicio_suspension">
                    </div>
                    <div class="form-group">
                        <label>Final Suspensión:</label>
                        <input type="date" name="final_suspension" id="final_suspension">
                    </div>
                    <div class="form-group">
                        <label>Período Suspensión:</label>
                        <input type="text" name="periodo_suspension" id="periodo_suspension" maxlength="50">
                    </div>
                    <div class="form-group">
                        <label>EPS:</label>
                        <input type="text" name="eps" id="eps" maxlength="100">
                    </div>
                    <div class="form-group">
                        <label>ARL:</label>
                        <input type="text" name="arl" id="arl" maxlength="100">
                    </div>
                    <div class="form-group">
                        <label>Pensión:</label>
                        <input type="text" name="pension" id="pension" maxlength="100">
                    </div>
                    <div class="form-group">
                        <label>Teléfono:</label>
                        <input type="text" name="telefono" id="telefono" maxlength="20">
                    </div>
                    <div class="form-group">
                        <label>Banco:</label>
                        <input type="text" name="banco" id="banco" maxlength="100">
                    </div>
                    <div class="form-group">
                        <label>Número Cuenta:</label>
                        <input type="text" name="numero_cuenta_bancaria" id="numero_cuenta_bancaria" maxlength="30">
                    </div>
                    <div class="form-group">
                        <label>Tipo Cuenta:</label>
                        <select name="tipo_cuenta_bancaria" id="tipo_cuenta_bancaria">
                            <option value="">Seleccionar</option>
                            <option value="AHORROS">Ahorros</option>
                            <option value="CORRIENTE">Corriente</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Email:</label>
                        <input type="email" name="correo_electronico" id="correo_electronico" maxlength="100">
                    </div>
                    <div class="form-group">
                        <label>Lugar Expedición Cédula:</label>
                        <input type="text" name="lugar_expedicion_cedula" id="lugar_expedicion_cedula" maxlength="100">
                    </div>
                    <div class="form-group">
                        <label>Vigencia:</label>
                        <input type="text" name="vigencia" id="vigencia" maxlength="20">
                    </div>
                    <div class="form-group">
                        <label>Saldo CRP:</label>
                        <input type="number" name="saldo_crp" id="saldo_crp" step="0.01">
                    </div>
                    <div class="form-group">
                        <label>Declara Renta:</label>
                        <select name="declara_renta" id="declara_renta">
                            <option value="">Seleccionar</option>
                            <option value="1">Sí</option>
                            <option value="0">No</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Dependientes:</label>
                        <select name="dependientes" id="dependientes">
                            <option value="">Seleccionar</option>
                            <option value="1">Sí</option>
                            <option value="0">No</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Tipo Doc. Dependiente:</label>
                        <select name="tipo_documento_dependiente" id="tipo_documento_dependiente">
                            <option value="">Seleccionar</option>
                            <option value="CC">Cédula Ciudadanía</option>
                            <option value="TI">Tarjeta Identidad</option>
                            <option value="RC">Registro Civil</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Número Doc. Dependiente:</label>
                        <input type="text" name="numero_documento_dependiente" id="numero_documento_dependiente" maxlength="30">
                    </div>
                </div>
                
                <div style="padding: 0 20px 20px 20px;">
                    <div class="form-group">
                        <label>Dirección de Residencia:</label>
                        <textarea name="direccion_residencia" id="direccion_residencia" rows="3" style="width: 100%;"></textarea>
                    </div>
                </div>
            </div>
            
            <button type="submit" class="btn-success" id="submitBtn">Crear Contrato</button>
            <button type="button" class="btn-primary" onclick="cancelEdit()" id="cancelBtn" style="display:none;">Cancelar</button>
        </form>
    </div>
</div>

<!-- GESTIÓN DE OBLIGACIONES -->
<button type="button" class="collapsible" data-target="obligations-content">
    <span>📝 Gestión de Obligaciones (<?php echo $total_obligations; ?> registros)</span>
</button>
<div class="collapsible-content" id="obligations-content">
    <div class="form-section" style="border: none; margin: 0;">

        <div class="filter-section">
            <input type="text" id="obligationSearch" placeholder="Buscar obligaciones por contrato, SIPSE o texto..." 
                   style="width: 100%; padding: 8px; font-size: 14px; border: 1px solid #ddd; border-radius: 4px;">
            <div style="margin-top: 5px; font-size: 12px; color: #666;">
                Mostrando <span id="obligationVisibleCount"><?php echo count($obligations); ?></span> de <?php echo count($obligations); ?> registros
            </div>
        </div>

        <div class="obligation-table-wrapper">
            <table class="obligation-table" id="obligationsTable">
                <thead>
                    <tr>
                        <th>Contrato</th>
                        <th style="min-width: 250px;">Obligaciones (resumen)</th>
                        <th>SIPSE</th>
                        <th style="min-width: 200px;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($obligations as $ob): ?>
                    <tr class="obligation-row">
                        <td><?php echo htmlspecialchars($ob['CONTRATO_OB']) ?></td>
                        <td title="<?php 
                            // concatenar primeros textos para mostrar en tooltip
                            $summary = '';
                            for ($i = 1; $i <= 19; $i++) {
                                $key = "OBLIGACIONESPECIFICA{$i}";
                                if (!empty($ob[$key])) {
                                    $summary .= $ob[$key] . " | ";
                                }
                            }
                            echo htmlspecialchars(rtrim($summary, " | "));
                        ?>">
                            <?php
                                // mostrar primer texto o resumen en la celda
                                $first = '';
                                for ($i = 1; $i <= 3; $i++) {
                                    $k = "OBLIGACIONESPECIFICA{$i}";
                                    if (!empty($ob[$k])) { $first = $ob[$k]; break; }
                                }
                                echo htmlspecialchars(substr($first, 0, 80)) . (strlen($first) > 80 ? '...' : '');
                            ?>
                        </td>
                        <td><?php echo htmlspecialchars($ob['SIPSE_OB'] ?? '') ?></td>
                        <td>
                            <button type="button" class="btn-warning" onclick="editObligation('<?php echo htmlspecialchars($ob['CONTRATO_OB']) ?>')">Editar</button>

                            <form method="POST" class="form-inline" style="display:inline;" onsubmit="return confirm('¿Eliminar registro de obligaciones?')">
                                <input type="hidden" name="action" value="delete_obligation">
                                <input type="hidden" name="delete_contrato_ob" value="<?php echo htmlspecialchars($ob['CONTRATO_OB']) ?>">
                                <button type="submit" class="btn-danger">Eliminar</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <h3>➕ Agregar / Editar Obligación</h3>
        <form method="POST" id="obligationForm">
            <input type="hidden" name="action" value="insert_obligation" id="obAction">
            <input type="hidden" name="original_contrato_ob" id="originalContratoOb">

            <div class="form-grid">
                <div class="form-group">
                    <label>Contrato (clave PK / FK):</label>
                    <input list="contrato_list" type="text" name="CONTRATO_OB" id="CONTRATO_OB" required maxlength="50">
                    <datalist id="contrato_list">
                        <?php foreach($contracts as $c): ?>
                            <option value="<?php echo htmlspecialchars($c['CONTRATO']); ?>"> <?php echo htmlspecialchars($c['NOMBRE_CONTRATISTA'] ?? '') ?></option>
                        <?php endforeach; ?>
                    </datalist>
                </div>
                <div class="form-group">
                    <label>SIPSE (SIPSE_OB):</label>
                    <input type="text" name="SIPSE_OB" id="SIPSE_OB" maxlength="20">
                </div>
            </div>

            <div style="margin-top: 10px;">
                <strong>Obligaciones específicas (puedes dejar en blanco las no aplicables)</strong>
                <div class="form-grid" style="margin-top:10px;">
                    <?php for ($i = 1; $i <= 19; $i++): 
                        $name = "OBLIGACIONESPECIFICA{$i}";
                    ?>
                        <div class="form-group">
                            <label><?php echo $name; ?>:</label>
                            <textarea name="<?php echo $name; ?>" id="<?php echo $name; ?>" rows="2"></textarea>
                        </div>
                    <?php endfor; ?>
                </div>
            </div>

            <div style="margin-top: 12px;">
                <button type="submit" class="btn-success" id="obSubmitBtn">Crear Obligación</button>
                <button type="button" class="btn-primary" onclick="cancelObligationEdit()" id="obCancelBtn" style="display:none;">Cancelar</button>
            </div>
        </form>

    </div>
</div>

<script>
// --- Collapsibles ---
document.addEventListener('DOMContentLoaded', function() {
    var collapsibles = document.querySelectorAll('.collapsible');
    collapsibles.forEach(function(collapsible) {
        collapsible.addEventListener('click', function() {
            this.classList.toggle('active');
            var targetId = this.getAttribute('data-target');
            var content = document.getElementById(targetId);
            if (content) content.classList.toggle('show');
        });
    });
});

// ----------------- Contracts JS -----------------
<?php echo "var contractsData = " . json_encode($contracts) . ";"; ?>

function editContract(contrato) {
    var contractData = contractsData.find(function(c) { return c.CONTRATO === contrato; });
    if (!contractData) {
        alert('No se encontraron los datos del contrato');
        return;
    }
    document.getElementById('contractAction').value = 'update_contract';
    document.getElementById('originalContrato').value = contrato;
    document.getElementById('submitBtn').textContent = 'Actualizar Contrato';
    document.getElementById('submitBtn').className = 'btn-primary';
    document.getElementById('cancelBtn').style.display = 'inline-block';

    document.getElementById('contrato').value = contractData.CONTRATO || '';
    document.getElementById('tipo_contrato').value = contractData.TIPO_CONTRATO || '';
    document.getElementById('nombre_contratista').value = contractData.NOMBRE_CONTRATISTA || '';
    document.getElementById('identificacion_contratista').value = contractData.IDENTIFICACION_CONTRATISTA || '';
    document.getElementById('valor_total_contrato').value = contractData.VALOR_TOTAL_CONTRATO || '';
    document.getElementById('duracion_contrato').value = contractData.DURACION_CONTRATO || '';
    document.getElementById('valor_mensual').value = contractData.VALOR_MENSUAL || '';
    document.getElementById('fecha_inicio_contrato').value = contractData.FECHA_INICIO_CONTRATO || '';
    document.getElementById('fecha_final_contrato').value = contractData.FECHA_FINAL_CONTRATO || '';
    document.getElementById('objeto_contrato').value = contractData.OBJETO_CONTRATO || '';
    document.getElementById('rubro_presupuestal').value = contractData.RUBRO_PRESUPUESTAL || '';
    document.getElementById('area').value = contractData.AREA || '';
    document.getElementById('apoyo_supervision').value = contractData.APOYO_SUPERVISION || '';

    // campos adicionales
    document.getElementById('cargo_apoyo_supervision').value = contractData.CARGO_APOYO_SUPERVISION || '';
    document.getElementById('cedula_apoyo_supervision').value = contractData.Cedula_Apoyo_Supervision || '';
    document.getElementById('ciudad_cedula_apoyo_supervision').value = contractData.Ciudad_Cedula_Apoyo_Supervision || '';
    document.getElementById('riesgo_arl').value = contractData.RIESGO_ARL || '';
    document.getElementById('sipse').value = contractData.SIPSE || '';
    document.getElementById('adicion1').value = contractData.ADICION1 || '';
    document.getElementById('prorroga_mes1').value = contractData.PRORROGA_MES1 || '';
    document.getElementById('prorroga_dias1').value = contractData.PRORROGA_DIAS1 || '';
    document.getElementById('adicion2').value = contractData.ADICION2 || '';
    document.getElementById('prorroga_mes2').value = contractData.PRORROGA_MES2 || '';
    document.getElementById('prorroga_dias2').value = contractData.PRORROGA_DIAS2 || '';
    document.getElementById('total_adicion').value = contractData.TOTAL_ADICION || '';
    document.getElementById('total_prorroga').value = contractData.TOTAL_PRORROGA || '';
    document.getElementById('inicio_suspension').value = contractData.INICIO_SUSPENSION || '';
    document.getElementById('final_suspension').value = contractData.FINAL_SUSPENSION || '';
    document.getElementById('periodo_suspension').value = contractData.PERIODO_SUSPENSION || '';
    document.getElementById('eps').value = contractData.EPS || '';
    document.getElementById('arl').value = contractData.ARL || '';
    document.getElementById('pension').value = contractData.PENSION || '';
    document.getElementById('direccion_residencia').value = contractData.DIRECCION_RESIDENCIA || '';
    document.getElementById('telefono').value = contractData.TELEFONO || '';
    document.getElementById('banco').value = contractData.BANCO || '';
    document.getElementById('numero_cuenta_bancaria').value = contractData.NUMERO_CUENTA_BANCARIA || '';
    document.getElementById('tipo_cuenta_bancaria').value = contractData.TIPO_CUENTA_BANCARIA || '';
    document.getElementById('correo_electronico').value = contractData.CORREO_ELECTRONICO || '';
    document.getElementById('lugar_expedicion_cedula').value = contractData.LUGAR_EXPEDICION_CEDULA || '';
    document.getElementById('vigencia').value = contractData.VIGENCIA || '';
    document.getElementById('saldo_crp').value = contractData.SALDO_CRP || '';
    document.getElementById('declara_renta').value = contractData.DECLARA_RENTA || '';
    document.getElementById('dependientes').value = contractData.DEPENDIENTES || '';
    document.getElementById('tipo_documento_dependiente').value = contractData.TIPO_DOCUMENTO_DEPENDIENTE || '';
    document.getElementById('numero_documento_dependiente').value = contractData.NUMERO_DOCUMENTO_DEPENDIENTE || '';

    document.getElementById('contractForm').scrollIntoView({ behavior: 'smooth' });
}

function cancelEdit() {
    document.getElementById('contractAction').value = 'insert_contract';
    document.getElementById('originalContrato').value = '';
    document.getElementById('submitBtn').textContent = 'Crear Contrato';
    document.getElementById('submitBtn').className = 'btn-success';
    document.getElementById('cancelBtn').style.display = 'none';
    document.getElementById('contractForm').reset();
}

// ----------------- Obligations JS -----------------
<?php echo "var obligationsData = " . json_encode($obligations) . ";"; ?>

function editObligation(contratoOb) {
    var ob = obligationsData.find(function(o) { return o.CONTRATO_OB === contratoOb; });
    if (!ob) { alert('Registro de obligaciones no encontrado'); return; }

    document.getElementById('obAction').value = 'update_obligation';
    document.getElementById('originalContratoOb').value = contratoOb;
    document.getElementById('obSubmitBtn').textContent = 'Actualizar Obligación';
    document.getElementById('obSubmitBtn').className = 'btn-primary';
    document.getElementById('obCancelBtn').style.display = 'inline-block';

    document.getElementById('CONTRATO_OB').value = ob.CONTRATO_OB || '';
    document.getElementById('SIPSE_OB').value = ob.SIPSE_OB || '';

    for (var i = 1; i <= 19; i++) {
        var key = 'OBLIGACIONESPECIFICA' + i;
        var el = document.getElementById(key);
        if (el) el.value = ob[key] || '';
    }

    document.getElementById('obligationForm').scrollIntoView({ behavior: 'smooth' });
}

function cancelObligationEdit() {
    document.getElementById('obAction').value = 'insert_obligation';
    document.getElementById('originalContratoOb').value = '';
    document.getElementById('obSubmitBtn').textContent = 'Crear Obligación';
    document.getElementById('obSubmitBtn').className = 'btn-success';
    document.getElementById('obCancelBtn').style.display = 'none';
    document.getElementById('obligationForm').reset();
}

// ----------------- Búsquedas en tablas -----------------
document.getElementById('userSearch').addEventListener('input', function() {
    const searchTerm = this.value.toLowerCase();
    const rows = document.querySelectorAll('#usersTable tbody tr');
    let visibleCount = 0;
    rows.forEach(function(row) {
        const cells = row.querySelectorAll('td');
        const cedula = cells[0].textContent.toLowerCase();
        const nombre = cells[1].textContent.toLowerCase();
        const email = cells[2].textContent.toLowerCase();
        const rol = cells[3].textContent.toLowerCase();
        if (cedula.includes(searchTerm) || nombre.includes(searchTerm) || email.includes(searchTerm) || rol.includes(searchTerm)) {
            row.style.display = '';
            visibleCount++;
        } else row.style.display = 'none';
    });
    document.getElementById('visibleCount').textContent = visibleCount;
});

document.getElementById('contractSearch').addEventListener('input', function() {
    const searchTerm = this.value.toLowerCase();
    const rows = document.querySelectorAll('#contractsTable tbody tr');
    let visibleCount = 0;
    rows.forEach(function(row) {
        const cells = row.querySelectorAll('td');
        let found = false;
        for (let i = 0; i < cells.length - 1; i++) {
            if (cells[i].textContent.toLowerCase().includes(searchTerm)) { found = true; break; }
        }
        if (found) { row.style.display = ''; visibleCount++; } else row.style.display = 'none';
    });
    document.getElementById('contractVisibleCount').textContent = visibleCount;
});

document.getElementById('obligationSearch').addEventListener('input', function() {
    const searchTerm = this.value.toLowerCase();
    const rows = document.querySelectorAll('#obligationsTable tbody tr');
    let visibleCount = 0;
    rows.forEach(function(row) {
        const cells = row.querySelectorAll('td');
        let found = false;
        // Buscar en contrato, resumen y SIPSE
        for (let i = 0; i < cells.length - 1; i++) {
            if (cells[i].textContent.toLowerCase().includes(searchTerm)) { found = true; break; }
        }
        if (found) { row.style.display = ''; visibleCount++; } else row.style.display = 'none';
    });
    document.getElementById('obligationVisibleCount').textContent = visibleCount;
});

// Funciones para editar usuario (ya existentes)
function editUser(cedula) {
    const rows = document.querySelectorAll('#usersTable tbody tr');
    let userData = null;
    rows.forEach(function(row) {
        const cells = row.querySelectorAll('td');
        if (cells[0].textContent.trim() === cedula) {
            userData = {
                cedula: cells[0].textContent.trim(),
                nombre: cells[1].textContent.trim(),
                email: cells[2].textContent.trim(),
                rol: cells[3].textContent.trim()
            };
        }
    });
    if (userData) {
        document.getElementById('editOriginalCedula').value = userData.cedula;
        document.getElementById('editCedula').value = userData.cedula;
        document.getElementById('editNombre').value = userData.nombre;
        document.getElementById('editEmail').value = userData.email;
        document.getElementById('editRol').value = userData.rol;
        document.getElementById('editUserForm').style.display = 'block';
        document.getElementById('editUserForm').scrollIntoView({ behavior: 'smooth' });
    }
}
function cancelUserEdit() { document.getElementById('editUserForm').style.display = 'none'; }

// ----------------- Cambio de contraseña inline -----------------
function toggleChangePass(cedula) {
    var el = document.getElementById('changePassForm-' + cedula);
    if (!el) return;
    if (el.style.display === 'block') el.style.display = 'none';
    else el.style.display = 'block';
}

function validateChangePassForm(cedula) {
    var input = document.getElementById('new_password_' + cedula);
    if (!input) return false;
    if (input.value.length < 6) {
        alert('La contraseña debe tener al menos 6 caracteres.');
        input.focus();
        return false;
    }
    // allow submit
    return true;
}
</script>

</body>
</html>
