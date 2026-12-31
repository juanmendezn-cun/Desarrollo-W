<?php
// Error reporting setup for development - remove in production
error_reporting(E_ALL);
ini_set('display_errors', '1');

session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => false,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

require 'config.php';

// Verificar usuario logueado
if (!isset($_SESSION['cedula'])) {
    header('Location: login.php');
    exit;
}

// Función helper para manejar valores NULL con mejor manejo de errores
function safe_html($value, $default = '') {
    if ($value === null || $value === '') {
        return htmlspecialchars($default, ENT_QUOTES, 'UTF-8');
    }
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Función para verificar si una clave existe en un array antes de accederla
function safe_array_get($array, $key, $default = '') {
    return isset($array[$key]) ? $array[$key] : $default;
}

$cedula = $_SESSION['cedula'];
$mensaje = '';
$error = '';

// Procesar formulario si se envía
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'cambiar_password':
                $password_actual = safe_array_get($_POST, 'password_actual');
                $password_nueva = safe_array_get($_POST, 'password_nueva');
                $password_confirmar = safe_array_get($_POST, 'password_confirmar');
                
                if (empty($password_actual) || empty($password_nueva) || empty($password_confirmar)) {
                    $error = 'Todos los campos de contraseña son obligatorios.';
                } elseif ($password_nueva !== $password_confirmar) {
                    $error = 'Las contraseñas nuevas no coinciden.';
                } elseif (strlen($password_nueva) < 6) {
                    $error = 'La nueva contraseña debe tener al menos 6 caracteres.';
                } else {
                    try {
                        // Verificar contraseña actual
                        $stmt = $pdo->prepare("SELECT ClaveHash FROM usuarios WHERE cedula = ?");
                        $stmt->execute([$cedula]);
                        $user = $stmt->fetch(PDO::FETCH_ASSOC);
                        
                        if ($user && password_verify($password_actual, $user['ClaveHash'])) {
                            // Actualizar contraseña
                            $hash_nueva = password_hash($password_nueva, PASSWORD_DEFAULT);
                            $stmt_update = $pdo->prepare("UPDATE usuarios SET ClaveHash = ? WHERE cedula = ?");
                            if ($stmt_update->execute([$hash_nueva, $cedula])) {
                                $mensaje = 'Contraseña actualizada correctamente.';
                            } else {
                                $error = 'Error al actualizar la contraseña.';
                            }
                        } else {
                            $error = 'La contraseña actual es incorrecta.';
                        }
                    } catch (PDOException $e) {
                        $error = 'Error en la base de datos al cambiar contraseña.';
                        error_log("Password change error: " . $e->getMessage());
                    }
                }
                break;
                
            case 'actualizar_info':
    $direccion = safe_array_get($_POST, 'direccion_residencia');
    $telefono = safe_array_get($_POST, 'telefono');
    $banco = safe_array_get($_POST, 'banco');
    $tipo_cuenta = safe_array_get($_POST, 'tipo_cuenta_bancaria');
    $numero_cuenta = safe_array_get($_POST, 'numero_cuenta_bancaria');
    $correo = safe_array_get($_POST, 'correo_electronico');
    $eps = safe_array_get($_POST, 'eps');
    $pension = safe_array_get($_POST, 'pension');
    
    try {
        $stmt = $pdo->prepare("
            UPDATE contratos 
            SET DIRECCION_RESIDENCIA = ?, TELEFONO = ?, BANCO = ?, 
                TIPO_CUENTA_BANCARIA = ?, NUMERO_CUENTA_BANCARIA = ?, CORREO_ELECTRONICO = ?,
                EPS = ?, PENSION = ?
            WHERE IDENTIFICACION_CONTRATISTA = ?
        ");
        if ($stmt->execute([$direccion, $telefono, $banco, $tipo_cuenta, $numero_cuenta, $correo, $eps, $pension, $cedula])) {
            $mensaje = 'Información personal actualizada correctamente.';
        } else {
            $error = 'Error al actualizar la información.';
        }
    } catch (PDOException $e) {
        $error = 'Error en la base de datos: ' . $e->getMessage();
        error_log("Profile update error: " . $e->getMessage());
    }
    break;
        }
    }
}

// Inicializar variables para evitar undefined variables
$usuario = null;
$contratos = [];
$obligaciones = [];

try {
    // Obtener datos del usuario
    $stmt_user = $pdo->prepare("SELECT * FROM usuarios WHERE cedula = ?");
    $stmt_user->execute([$cedula]);
    $usuario = $stmt_user->fetch(PDO::FETCH_ASSOC);

    // Obtener datos de contratos
    $stmt_contratos = $pdo->prepare("SELECT * FROM contratos WHERE IDENTIFICACION_CONTRATISTA = ?");
    $stmt_contratos->execute([$cedula]);
    $contratos = $stmt_contratos->fetchAll(PDO::FETCH_ASSOC);

    // Obtener obligaciones a través de JOIN con contratos
    $stmt_obligaciones = $pdo->prepare("
        SELECT o.*, c.CONTRATO, c.NOMBRE_CONTRATISTA 
        FROM obligaciones o 
        INNER JOIN contratos c ON o.CONTRATO_OB = c.CONTRATO 
        WHERE c.IDENTIFICACION_CONTRATISTA = ?
    ");
    $stmt_obligaciones->execute([$cedula]);
    $obligaciones = $stmt_obligaciones->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    $error = 'Error al cargar los datos del perfil: ' . $e->getMessage();
    error_log("Profile data loading error: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mi Perfil - Sistema de Gestión</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            background: rgba(255, 255, 255, 0.95);
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
            overflow: hidden;
            backdrop-filter: blur(10px);
        }

        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px 40px;
            text-align: center;
        }

        .header h1 {
            font-size: 2.5rem;
            margin-bottom: 10px;
        }

        .content {
            padding: 40px;
        }

        .tabs {
            display: flex;
            border-bottom: 2px solid #e2e8f0;
            margin-bottom: 30px;
            overflow-x: auto;
        }

        .tab {
            padding: 15px 25px;
            background: none;
            border: none;
            cursor: pointer;
            font-size: 16px;
            font-weight: 600;
            color: #4a5568;
            border-bottom: 3px solid transparent;
            transition: all 0.3s ease;
            white-space: nowrap;
        }

        .tab.active {
            color: #667eea;
            border-bottom-color: #667eea;
        }

        .tab:hover {
            color: #667eea;
            background: rgba(102, 126, 234, 0.1);
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
        }

        .section {
            background: white;
            border-radius: 15px;
            padding: 30px;
            margin-bottom: 30px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
        }

        .section-title {
            color: #2d3748;
            font-size: 1.5rem;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #2d3748;
        }

        .form-input, .form-select {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            font-size: 1rem;
            transition: all 0.3s ease;
            background: white;
        }

        .form-input:focus, .form-select:focus {
            outline: none;
            border-color: #4299e1;
            box-shadow: 0 0 0 3px rgba(66, 153, 225, 0.1);
        }

        .form-input:read-only {
            background: #f7fafc;
            color: #4a5568;
        }

        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 8px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-block;
            text-align: center;
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.4);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(102, 126, 234, 0.6);
        }

        .btn-secondary {
            background: #f7fafc;
            color: #4a5568;
            border: 2px solid #e2e8f0;
        }

        .btn-secondary:hover {
            background: #edf2f7;
            border-color: #cbd5e0;
        }

        .alert {
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-weight: 600;
        }

        .alert-success {
            background: #f0fff4;
            color: #22543d;
            border: 1px solid #c6f6d5;
        }

        .alert-error {
            background: #fed7d7;
            color: #742a2a;
            border: 1px solid #feb2b2;
        }

        .info-card {
            background: #f8fafc;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            border-left: 4px solid #667eea;
        }

        .table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        .table th,
        .table td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
        }

        .table th {
            background: #f7fafc;
            font-weight: 600;
            color: #2d3748;
        }

        .table tr:hover {
            background: #f7fafc;
        }

        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: #4a5568;
            text-decoration: none;
            font-weight: 600;
            margin-top: 20px;
            padding: 10px 20px;
            background: rgba(74, 85, 104, 0.1);
            border-radius: 25px;
            transition: all 0.3s ease;
        }

        .back-link:hover {
            background: rgba(74, 85, 104, 0.2);
            transform: translateX(-5px);
        }

        .password-section {
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            padding: 25px;
            background: #fafafa;
            margin-top: 20px;
        }

        .no-data {
            text-align: center;
            padding: 40px 20px;
            color: #4a5568;
            font-style: italic;
        }

        @media (max-width: 768px) {
            .tabs {
                flex-direction: column;
            }
            
            .form-grid {
                grid-template-columns: 1fr;
            }
            
            .content {
                padding: 20px;
            }
            
            .header h1 {
                font-size: 2rem;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Mi Perfil</h1>
            <p>Gestiona tu información personal y configuración de cuenta</p>
        </div>

        <div class="content">
            <?php if ($mensaje): ?>
                <div class="alert alert-success"><?= safe_html($mensaje) ?></div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="alert alert-error"><?= safe_html($error) ?></div>
            <?php endif; ?>

            <div class="tabs">
                <button class="tab active" onclick="showTab('usuario')">Información de Usuario</button>
                <button class="tab" onclick="showTab('contratos')">Información de Contratos</button>
                <button class="tab" onclick="showTab('obligaciones')">Obligaciones</button>
                <button class="tab" onclick="showTab('seguridad')">Seguridad</button>
            </div>

            <!-- Tab: Información de Usuario -->
            <div id="usuario" class="tab-content active">
                <div class="section">
                    <h3 class="section-title">Información de Usuario</h3>
                    
                    <?php if ($usuario && is_array($usuario)): ?>
                        <div class="info-card">
                            <div class="form-grid">
                                <div class="form-group">
                                    <label class="form-label">Cédula:</label>
                                    <input type="text" class="form-input" value="<?= safe_html(safe_array_get($usuario, 'Cedula', safe_array_get($usuario, 'cedula'))) ?>" readonly>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Nombre:</label>
                                    <input type="text" class="form-input" value="<?= safe_html(safe_array_get($usuario, 'Nombre', safe_array_get($usuario, 'nombre'))) ?>" readonly>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Email:</label>
                                    <input type="text" class="form-input" value="<?= safe_html(safe_array_get($usuario, 'Email', safe_array_get($usuario, 'email'))) ?>" readonly>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Rol:</label>
                                    <input type="text" class="form-input" value="<?= safe_html(safe_array_get($usuario, 'Rol', safe_array_get($usuario, 'rol'))) ?>" readonly>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Fecha de Creación:</label>
                                    <input type="text" class="form-input" value="<?= safe_html(safe_array_get($usuario, 'fecha_creacion'), 'No disponible') ?>" readonly>
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="no-data">
                            <p>No se encontró información de usuario.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Tab: Información de Contratos -->
            <div id="contratos" class="tab-content">
                <div class="section">
                    <h3 class="section-title">Información de Contratos</h3><br>
                    </div>
                    
                    <?php if (!empty($contratos) && is_array($contratos)): ?>
                        <?php foreach ($contratos as $index => $contrato): ?>
                            <?php if (is_array($contrato)): ?>
                                <div class="info-card" style="margin-bottom: 30px;">
                                    <div style="display: flex; justify-content: between; align-items: center; margin-bottom: 25px; border-bottom: 2px solid #667eea; padding-bottom: 15px;">
                                        <h4 style="color: #667eea; margin: 0;">Contrato #<?= safe_html(safe_array_get($contrato, 'CONTRATO')) ?></h4>
                                        <span style="background: #667eea; color: white; padding: 5px 15px; border-radius: 15px; font-size: 0.9rem;">
                                            <?= safe_html(safe_array_get($contrato, 'TIPO_CONTRATO', 'Sin especificar')) ?>
                                        </span>
                                    </div>

                                    <!-- Información Básica del Contrato (Solo Lectura) -->
                                    <h5 style="color: #4a5568; margin-bottom: 15px; font-size: 1.1rem;">📋 Información Básica del Contrato</h5>
                                    <div class="form-grid" style="margin-bottom: 25px;">
                                        <div class="form-group">
                                            <label class="form-label">Número de Contrato:</label>
                                            <input type="text" class="form-input" value="<?= safe_html(safe_array_get($contrato, 'CONTRATO')) ?>" readonly>
                                        </div>
                                        <div class="form-group">
                                            <label class="form-label">Nombre Contratista:</label>
                                            <input type="text" class="form-input" value="<?= safe_html(safe_array_get($contrato, 'NOMBRE_CONTRATISTA')) ?>" readonly>
                                        </div>
                                        <div class="form-group">
                                            <label class="form-label">Identificación Contratista:</label>
                                            <input type="text" class="form-input" value="<?= safe_html(safe_array_get($contrato, 'IDENTIFICACION_CONTRATISTA')) ?>" readonly>
                                        </div>
                                        <div class="form-group">
                                            <label class="form-label">Área:</label>
                                            <input type="text" class="form-input" value="<?= safe_html(safe_array_get($contrato, 'AREA')) ?>" readonly>
                                        </div>
                                        <div class="form-group">
                                            <label class="form-label">Tipo de Contrato:</label>
                                            <input type="text" class="form-input" value="<?= safe_html(safe_array_get($contrato, 'TIPO_CONTRATO')) ?>" readonly>
                                        </div>
                                        <div class="form-group">
                                            <label class="form-label">Riesgo ARL:</label>
                                            <input type="text" class="form-input" value="<?= safe_html(safe_array_get($contrato, 'RIESGO_ARL')) ?>" readonly>
                                        </div>
                                    </div>

                                    <!-- Fechas y Valores (Solo Lectura) -->
                                    <h5 style="color: #4a5568; margin-bottom: 15px; font-size: 1.1rem;">📅 Fechas y Valores</h5>
                                    <div class="form-grid" style="margin-bottom: 25px;">
                                        <div class="form-group">
                                            <label class="form-label">Fecha Inicio:</label>
                                            <input type="text" class="form-input" value="<?= safe_html(safe_array_get($contrato, 'FECHA_INICIO_CONTRATO')) ?>" readonly>
                                        </div>
                                        <div class="form-group">
                                            <label class="form-label">Fecha Fin:</label>
                                            <input type="text" class="form-input" value="<?= safe_html(safe_array_get($contrato, 'FECHA_FINAL_CONTRATO')) ?>" readonly>
                                        </div>
                                        <div class="form-group">
                                            <label class="form-label">Valor Mensual:</label>
                                            <input type="text" class="form-input" value="$ <?= number_format((float)(safe_array_get($contrato, 'VALOR_MENSUAL', 0)), 0, ',', '.') ?>" readonly>
                                        </div>
                                        <div class="form-group">
                                            <label class="form-label">Valor Total del Contrato:</label>
                                            <input type="text" class="form-input" value="$ <?= number_format((float)(safe_array_get($contrato, 'VALOR_TOTAL_CONTRATO', 0)), 0, ',', '.') ?>" readonly>
                                        </div>
                                        <div class="form-group">
                                            <label class="form-label">Duración del Contrato:</label>
                                            <input type="text" class="form-input" value="<?= safe_html(safe_array_get($contrato, 'DURACION_CONTRATO')) ?>" readonly>
                                        </div>
                                    </div>

                                    <!-- Objeto del Contrato (Solo Lectura) -->
                                    <h5 style="color: #4a5568; margin-bottom: 15px; font-size: 1.1rem;">📄 Objeto del Contrato</h5>
                                    <div class="form-group" style="margin-bottom: 25px;">
                                        <label class="form-label">Descripción:</label>
                                        <textarea class="form-input" rows="3" readonly style="resize: vertical;"><?= safe_html(safe_array_get($contrato, 'OBJETO_CONTRATO')) ?></textarea>
                                    </div>

                                      <!-- Información Personal Editable -->
                                        <h5 style="color: #22543d; margin-bottom: 15px; font-size: 1.1rem; display: flex; align-items: center; gap: 8px;">
                                            ✏️ Información Personal (Editable)
                                            <span style="background: #22543d; color: white; padding: 2px 8px; border-radius: 10px; font-size: 0.8rem;">PUEDES EDITAR</span>
                                        </h5>

                                        <form method="POST" action="" style="margin-bottom: 20px;">
                                            <input type="hidden" name="action" value="actualizar_info">
                                            
                                            <div class="form-grid">
                                                <div class="form-group">
                                                    <label class="form-label">Dirección de Residencia:</label>
                                                    <input type="text" name="direccion_residencia" class="form-input" 
                                                        value="<?= safe_html(safe_array_get($contrato, 'DIRECCION_RESIDENCIA')) ?>"
                                                        placeholder="Ingresa tu dirección actual">
                                                </div>
                                                <div class="form-group">
                                                    <label class="form-label">Teléfono:</label>
                                                    <input type="text" name="telefono" class="form-input" 
                                                        value="<?= safe_html(safe_array_get($contrato, 'TELEFONO')) ?>"
                                                        placeholder="Ejemplo: 300 123 4567">
                                                </div>
                                                <div class="form-group">
                                                    <label class="form-label">Banco:</label>
                                                    <input type="text" name="banco" class="form-input" 
                                                        value="<?= safe_html(safe_array_get($contrato, 'BANCO')) ?>"
                                                        placeholder="Ejemplo: Bancolombia, Banco de Bogotá">
                                                </div>
                                                <div class="form-group">
                                                    <label class="form-label">Tipo de Cuenta Bancaria:</label>
                                                    <select name="tipo_cuenta_bancaria" class="form-select">
                                                        <option value="">Seleccionar</option>
                                                        <option value="Ahorros" <?= (safe_array_get($contrato, 'TIPO_CUENTA_BANCARIA') === 'Ahorros') ? 'selected' : '' ?>>Ahorros</option>
                                                        <option value="Corriente" <?= (safe_array_get($contrato, 'TIPO_CUENTA_BANCARIA') === 'Corriente') ? 'selected' : '' ?>>Corriente</option>
                                                    </select>
                                                </div>
                                                <div class="form-group">
                                                    <label class="form-label">Número de Cuenta Bancaria:</label>
                                                    <input type="text" name="numero_cuenta_bancaria" class="form-input" 
                                                        value="<?= safe_html(safe_array_get($contrato, 'NUMERO_CUENTA_BANCARIA')) ?>"
                                                        placeholder="Número de cuenta sin espacios ni guiones">
                                                </div>
                                                <div class="form-group">
                                                    <label class="form-label">Correo Electrónico:</label>
                                                    <input type="email" name="correo_electronico" class="form-input" 
                                                        value="<?= safe_html(safe_array_get($contrato, 'CORREO_ELECTRONICO')) ?>"
                                                        placeholder="tu@email.com">
                                                </div>
                                                <div class="form-group">
                                                    <label class="form-label">EPS:</label>
                                                    <input type="text" name="eps" class="form-input" 
                                                        value="<?= safe_html(safe_array_get($contrato, 'EPS')) ?>"
                                                        placeholder="Ejemplo: SURA, Nueva EPS, Sanitas">
                                                </div>
                                                <div class="form-group">
                                                    <label class="form-label">Pensión:</label>
                                                    <input type="text" name="pension" class="form-input" 
                                                        value="<?= safe_html(safe_array_get($contrato, 'PENSION')) ?>"
                                                        placeholder="Ejemplo: Colpensiones, Porvenir, Protección">
                                                </div>
                                            </div>
                                            
                                            <button type="submit" class="btn btn-primary" style="margin-top: 15px;">
                                                💾 Actualizar Información Personal
                                            </button>
                                        </form>

                                    <!-- Información Adicional (Solo Lectura) -->
                                    <?php if (safe_array_get($contrato, 'Ciudad_Expedicion_Cedula') || safe_array_get($contrato, 'Fecha_Nacimiento') || safe_array_get($contrato, 'Genero')): ?>
                                        <h5 style="color: #4a5568; margin-bottom: 15px; font-size: 1.1rem;">👤 Información Adicional</h5>
                                        <div class="form-grid">
                                            <?php if (safe_array_get($contrato, 'Ciudad_Expedicion_Cedula')): ?>
                                                <div class="form-group">
                                                    <label class="form-label">Ciudad Expedición Cédula:</label>
                                                    <input type="text" class="form-input" value="<?= safe_html(safe_array_get($contrato, 'Ciudad_Expedicion_Cedula')) ?>" readonly>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (safe_array_get($contrato, 'Fecha_Nacimiento')): ?>
                                                <div class="form-group">
                                                    <label class="form-label">Fecha Nacimiento:</label>
                                                    <input type="text" class="form-input" value="<?= safe_html(safe_array_get($contrato, 'Fecha_Nacimiento')) ?>" readonly>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (safe_array_get($contrato, 'Genero')): ?>
                                                <div class="form-group">
                                                    <label class="form-label">Género:</label>
                                                    <input type="text" class="form-input" value="<?= safe_html(safe_array_get($contrato, 'Genero')) ?>" readonly>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        
                    <?php else: ?>
                        <div class="no-data">
                            <p>No se encontraron contratos asociados a tu cuenta.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
<!-- Tab: Obligaciones -->
<div id="obligaciones" class="tab-content">
    <div class="section">
        <h3 class="section-title">Obligaciones (Solo Lectura)</h3>
        
        <?php if (!empty($obligaciones) && is_array($obligaciones)): ?>
            <?php foreach ($obligaciones as $obligacion): ?>
                <?php if (is_array($obligacion)): ?>
                    <div class="info-card" style="margin-bottom: 30px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; border-bottom: 2px solid #667eea; padding-bottom: 15px;">
                            <h4 style="color: #667eea; margin: 0;">Contrato: <?= safe_html(safe_array_get($obligacion, 'CONTRATO_OB')) ?></h4>
                            <span style="background: #667eea; color: white; padding: 5px 15px; border-radius: 15px; font-size: 0.9rem;">
                                <?= safe_html(safe_array_get($obligacion, 'NOMBRE_CONTRATISTA', 'Sin especificar')) ?>
                            </span>
                        </div>

                        <?php if (safe_array_get($obligacion, 'SIPSE_OB')): ?>
                            <div class="form-group" style="margin-bottom: 20px;">
                                <label class="form-label">SIPSE:</label>
                                <input type="text" class="form-input" value="<?= safe_html(safe_array_get($obligacion, 'SIPSE_OB')) ?>" readonly>
                            </div>
                        <?php endif; ?>

                        <h5 style="color: #4a5568; margin-bottom: 15px; font-size: 1.1rem;">📋 Obligaciones Específicas</h5>
                        
                        <?php
                        // Generar dinámicamente todas las obligaciones que no estén vacías
                        $obligaciones_encontradas = false;
                        for ($i = 1; $i <= 19; $i++): 
                            $campo_obligacion = "OBLIGACIONESPECIFICA{$i}";
                            $valor_obligacion = safe_array_get($obligacion, $campo_obligacion);
                            
                            // Solo mostrar si el valor no está vacío y no es null
                            if (!empty($valor_obligacion) && trim($valor_obligacion) !== ''):
                                $obligaciones_encontradas = true;
                        ?>
                                <div class="form-group" style="margin-bottom: 15px;">
                                    <label class="form-label">Obligación <?= $i ?>:</label>
                                    <textarea class="form-input" rows="3" readonly style="resize: vertical; background: #f8fafc;"><?= safe_html($valor_obligacion) ?></textarea>
                                </div>
                        <?php 
                            endif;
                        endfor; 
                        ?>

                        <?php if (!$obligaciones_encontradas): ?>
                            <div class="no-data" style="padding: 20px; text-align: center; background: #f7fafc; border-radius: 8px;">
                                <p style="color: #4a5568; margin: 0;">No hay obligaciones específicas registradas para este contrato.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php endforeach; ?>
            
        <?php else: ?>
            <div class="no-data">
                <p>No se encontraron obligaciones asociadas a tu cuenta.</p>
            </div>
        <?php endif; ?>
    </div>
</div>

            <!-- Tab: Seguridad -->
            <div id="seguridad" class="tab-content">
                <div class="section">
                    <h3 class="section-title">Configuración de Seguridad</h3>
                    
                    <div class="password-section">
                        <h4 style="margin-bottom: 20px;">Cambiar Contraseña</h4>
                        
                        <form method="POST" action="" onsubmit="return validatePasswordForm()">
                            <input type="hidden" name="action" value="cambiar_password">
                            
                            <div class="form-group">
                                <label class="form-label">Contraseña Actual:</label>
                                <input type="password" name="password_actual" id="password_actual" class="form-input" required>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">Nueva Contraseña:</label>
                                <input type="password" name="password_nueva" id="password_nueva" class="form-input" required minlength="6">
                                <small style="color: #718096;">Mínimo 6 caracteres</small>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">Confirmar Nueva Contraseña:</label>
                                <input type="password" name="password_confirmar" id="password_confirmar" class="form-input" required minlength="6">
                            </div>
                            
                            <button type="submit" class="btn btn-primary">Cambiar Contraseña</button>
                        </form>
                    </div>
                </div>
            </div>

            <a href="dashboard.php" class="back-link">← Volver al Dashboard</a>
        </div>
    </div>

    <script>
        function showTab(tabName) {
            // Ocultar todos los contenidos
            const contents = document.querySelectorAll('.tab-content');
            contents.forEach(content => content.classList.remove('active'));
            
            // Remover clase active de todos los tabs
            const tabs = document.querySelectorAll('.tab');
            tabs.forEach(tab => tab.classList.remove('active'));
            
            // Mostrar el contenido seleccionado
            const targetTab = document.getElementById(tabName);
            if (targetTab) {
                targetTab.classList.add('active');
            }
            
            // Activar el tab seleccionado
            if (event && event.target) {
                event.target.classList.add('active');
            }
        }

        function validatePasswordForm() {
            const passwordNueva = document.getElementById('password_nueva').value;
            const passwordConfirmar = document.getElementById('password_confirmar').value;
            
            if (passwordNueva !== passwordConfirmar) {
                alert('Las contraseñas nuevas no coinciden.');
                return false;
            }
            
            if (passwordNueva.length < 6) {
                alert('La nueva contraseña debe tener al menos 6 caracteres.');
                return false;
            }
            
            return true;
        }

        // Initialize first tab on page load
        document.addEventListener('DOMContentLoaded', function() {
            showTab('usuario');
        });
    </script>
</body>
</html>