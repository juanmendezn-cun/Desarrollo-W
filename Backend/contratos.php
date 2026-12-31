<?php
declare(strict_types=1);
// Configurar cookie params y sesión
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

// 1) Obtener todos los contratos del usuario
$sqlAll = "SELECT Contrato, Identificacion_Contratista, Fecha_Inicio_Contrato, Fecha_Final_Contrato, Valor_Mensual, Area
             FROM contratos
            WHERE Identificacion_Contratista = ?";
$stmtAll = $pdo->prepare($sqlAll);
$stmtAll->execute([$_SESSION['cedula']]);
$contratos = $stmtAll->fetchAll(PDO::FETCH_ASSOC);

// 2) Si se seleccionó uno, obtener para prefill del formulario
$selected = null;
if (!empty($_GET['Contrato'])) {
    $id = $_GET['Contrato'];
    $sqlSel = "SELECT Contrato, Valor_Mensual AS ValorMensual FROM contratos WHERE Contrato = ? AND Identificacion_Contratista = ?";
    $stmtSel = $pdo->prepare($sqlSel);
    $stmtSel->execute([$id, $_SESSION['cedula']]);
    $selected = $stmtSel->fetch(PDO::FETCH_ASSOC);
}

// 3) Endpoint AJAX para buscar datos por número de pago
if (!empty($_GET['ajax']) && $_GET['ajax'] === 'buscar_pago') {
    $contrato = $_GET['contrato'] ?? '';
    $pagoNumero = $_GET['pago_numero'] ?? '';
    
    if (!$contrato || !$pagoNumero) {
        http_response_code(400);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Faltan parámetros']);
        exit;
    }

    if ($contrato && $pagoNumero) {
        $sqlExisting = "
            SELECT * FROM cuentas_cobro_datos_entrada 
            WHERE Contrato = ? AND PagoNumero = ?
              AND Contrato IN (SELECT Contrato FROM contratos WHERE Identificacion_Contratista = ?)
        ";
        $stmtExisting = $pdo->prepare($sqlExisting);
        $stmtExisting->execute([$contrato, $pagoNumero, $_SESSION['cedula']]);
        $existingData = $stmtExisting->fetch(PDO::FETCH_ASSOC);
        
        header('Content-Type: application/json');
        if (!$existingData) {
            http_response_code(404);
        }
        echo json_encode($existingData ?: []);
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mis Contratos - Sistema de Gestión</title>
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
            max-width: 1400px;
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
            padding: 30px;
            text-align: center;
            position: relative;
        }

        .header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 20"><defs><radialGradient id="a" cx="50%" cy="40%"><stop offset="0%" stop-color="white" stop-opacity="0.1"/><stop offset="100%" stop-color="white" stop-opacity="0"/></radialGradient></defs><rect width="100" height="20" fill="url(%23a)"/></svg>');
        }

        .header h1 {
            font-size: 2.5rem;
            margin-bottom: 10px;
            position: relative;
            z-index: 1;
        }

        .header p {
            font-size: 1.1rem;
            opacity: 0.9;
            position: relative;
            z-index: 1;
        }

        .content {
            padding: 40px;
        }

        .contracts-section {
            margin-bottom: 40px;
        }

        .section-title {
            color: #2d3748;
            font-size: 1.8rem;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .section-title::before {
            content: '📋';
            font-size: 1.5rem;
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #718096;
        }

        .empty-state .icon {
            font-size: 4rem;
            margin-bottom: 20px;
        }

        .contracts-table {
            background: white;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            margin-bottom: 30px;
        }

        .table-header {
            background: linear-gradient(135deg, #4299e1 0%, #3182ce 100%);
            color: white;
            display: grid;
            grid-template-columns: minmax(100px, auto) minmax(120px, auto) minmax(110px, auto) minmax(110px, auto) minmax(130px, auto) minmax(100px, auto) minmax(130px, max-content);
            gap: 1px;
            padding: 0;
            width: 100%;
        }

        .table-header > div {
            padding: 20px 15px;
            font-weight: 600;
            text-align: center;
            background: rgba(255, 255, 255, 0.1);
        }

        .table-row {
            display: grid;
            grid-template-columns: minmax(100px, auto) minmax(120px, auto) minmax(110px, auto) minmax(110px, auto) minmax(130px, auto) minmax(100px, auto) minmax(130px, max-content);
            gap: 1px;
            background: #f7fafc;
            border-bottom: 1px solid #e2e8f0;
            transition: all 0.3s ease;
            width: 100%;
        }

        .table-row:hover {
            background: #edf2f7;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }

        .table-cell {
            padding: 20px 15px;
            text-align: center;
            background: white;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .select-btn {
            background: linear-gradient(135deg, #48bb78 0%, #38a169 100%);
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 25px;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
            box-shadow: 0 2px 4px rgba(72, 187, 120, 0.3);
        }

        .select-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(72, 187, 120, 0.4);
        }

        .form-section {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            margin-bottom: 30px;
        }

        .form-title {
            color: #2d3748;
            font-size: 1.5rem;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .form-title::before {
            content: '📄';
            font-size: 1.3rem;
        }

        .fieldset {
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            padding: 25px;
            margin-bottom: 25px;
            background: #f8fafc;
        }

        .legend {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 10px 20px;
            border-radius: 20px;
            font-weight: 600;
            margin-bottom: 20px;
            display: inline-block;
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

        .form-input {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            font-size: 1rem;
            transition: all 0.3s ease;
            background: white;
        }

        .form-input:focus {
            outline: none;
            border-color: #4299e1;
            box-shadow: 0 0 0 3px rgba(66, 153, 225, 0.1);
        }

        .form-input:read-only {
            background: #f7fafc;
            color: #4a5568;
        }

        .form-select {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            font-size: 1rem;
            background: white;
            transition: all 0.3s ease;
        }

        .form-select:focus {
            outline: none;
            border-color: #4299e1;
            box-shadow: 0 0 0 3px rgba(66, 153, 225, 0.1);
        }

        .hint {
            font-size: 0.875rem;
            color: #718096;
            margin-top: 5px;
            font-style: italic;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
        }

        .submit-btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 15px 30px;
            border: none;
            border-radius: 25px;
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.4);
            margin-top: 20px;
        }

        .submit-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(102, 126, 234, 0.6);
        }

        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: rgba(74, 85, 104, 0.1);
            color: #4a5568;
            padding: 12px 20px;
            border-radius: 25px;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
            margin-top: 20px;
        }

        .back-link:hover {
            background: rgba(74, 85, 104, 0.2);
            transform: translateX(-5px);
        }

        .back-link::before {
            content: '←';
            font-size: 1.2rem;
        }

        @media (max-width: 768px) {
            .table-header,
            .table-row {
                grid-template-columns: 1fr;
                gap: 0;
            }
            
            .table-header > div,
            .table-cell {
                text-align: left;
                padding: 15px;
            }
            
            .form-grid {
                grid-template-columns: 1fr;
            }
            
            .header h1 {
                font-size: 2rem;
            }
            
            .content {
                padding: 20px;
            }
        }

        .animate-fade-in {
            animation: fadeIn 0.6s ease-out forwards;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
    </style>
</head>
<body>
    <div class="container animate-fade-in">
        <div class="header">
            <h1>Gestión de Contratos</h1>
            <p>Administra y gestiona todos tus contratos de manera eficiente</p>
        </div>

        <div class="content">
            <div class="contracts-section">
                <h2 class="section-title">Mis Contratos Disponibles</h2>

                <?php if (empty($contratos)): ?>
                    <div class="empty-state">
                        <div class="icon">📄</div>
                        <h3>No se encontraron contratos</h3>
                        <p>No hay contratos disponibles para su cédula en este momento.</p>
                    </div>
                <?php else: ?>
                    <div class="contracts-table">
                        <div class="table-header">
                            <div>Contrato</div>
                            <div>Identificación</div>
                            <div>Fecha Inicio</div>
                            <div>Fecha Fin</div>
                            <div>Valor Mensual</div>
                            <div>Área</div>
                            <div>Acción</div>
                        </div>
                        <?php foreach ($contratos as $c): ?>
                            <div class="table-row">
                                <div class="table-cell"><?= htmlspecialchars($c['Contrato'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="table-cell"><?= htmlspecialchars($c['Identificacion_Contratista'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="table-cell"><?= htmlspecialchars($c['Fecha_Inicio_Contrato'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="table-cell"><?= htmlspecialchars($c['Fecha_Final_Contrato'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="table-cell">$ <?= number_format((float)$c['Valor_Mensual'], 0, ',', '.') ?></div>
                                <div class="table-cell"><?= htmlspecialchars($c['Area'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="table-cell">
                                    <a href="contratos.php?Contrato=<?= urlencode((string)$c['Contrato']) ?>" class="select-btn">
                                        Seleccionar
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($selected): ?>
                <div id="preload-message" style="background: linear-gradient(135deg, #48bb78 0%, #38a169 100%); color: white; padding: 15px; border-radius: 10px; margin-bottom: 20px; text-align: center; display: none;">
                    <strong>ℹ️ Información Precargada</strong><br>
                    Se encontraron datos previos para este número de pago. Los campos han sido rellenados con la información existente.
                </div>
                
                <div class="form-section">
                    <h3 class="form-title">Formulario de Información Adicional</h3>
                    <p style="margin-bottom: 25px; color: #718096;">Contrato N° <?= htmlspecialchars($selected['Contrato'], ENT_QUOTES, 'UTF-8') ?></p>
                    
                    <form method="POST" action="procesar_contrato.php">
                        <div class="fieldset">
                            <div class="legend">Información General</div>
                            <div class="form-grid">
                                <div class="form-group">
                                    <label class="form-label">Número de contrato:</label>
                                    <input type="text" name="numero_contrato" class="form-input" readonly 
                                           value="<?= htmlspecialchars($selected['Contrato'], ENT_QUOTES, 'UTF-8') ?>">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Valor mensual:</label>
                                    <input type="text" id="valor_mensual" name="valor_mensual" class="form-input" readonly 
                                           value="<?= htmlspecialchars($selected['ValorMensual'], ENT_QUOTES, 'UTF-8') ?>">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Fecha elaboración del documento:</label>
                                    <input type="date" name="fecha_elaboracion" class="form-input" required 
                                           value="<?= htmlspecialchars($_SESSION['form_data']['fecha_elaboracion'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                    <div class="hint">Seleccione fecha de radicación de la cuenta de cobro</div>
                                </div>
                            </div>
                        </div>

                        <div class="fieldset">
                            <div class="legend">Información del Período a Cobrar</div>
                            <div class="form-grid">
                                <div class="form-group">
                                    <label class="form-label">Fecha inicial:</label>
                                    <input type="date" id="fecha_inicio_periodo" name="fecha_inicio_periodo" class="form-input" required 
                                           value="<?= htmlspecialchars($_SESSION['form_data']['fecha_inicio_periodo'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Fecha final:</label>
                                    <input type="date" id="fecha_fin_periodo" name="fecha_fin_periodo" class="form-input" required 
                                           value="<?= htmlspecialchars($_SESSION['form_data']['fecha_fin_periodo'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Valor por cobrar:</label>
                                    <input type="text" id="valor_por_cobrar" name="valor_por_cobrar" class="form-input" readonly 
                                           placeholder="Calculado automáticamente" 
                                           value="<?= isset($_SESSION['form_data']['valor_por_cobrar']) ? htmlspecialchars($_SESSION['form_data']['valor_por_cobrar'], ENT_QUOTES, 'UTF-8') : '' ?>">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Número de pago:</label>
                                    <input type="number" id="pago_numero" name="pago_numero" class="form-input" min="0" max="9" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Total pagos:</label>
                                    <input type="number" id="total_pagos" name="total_pagos" class="form-input" min="0" max="9" required>
                                </div>
                            </div>
                        </div>

                        <div class="fieldset">
                            <div class="legend">Información Planilla de Aportes Parafiscales</div>
                            <div class="form-grid">
                                <div class="form-group">
                                    <label class="form-label">N° PLANILLA 1:</label>
                                    <input type="text" name="planilla1_numero" class="form-input" required 
                                           placeholder="Digitar número de planilla">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Fecha de pago 1:</label>
                                    <input type="date" name="planilla1_fecha" class="form-input" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Período 1:</label>
                                    <select name="planilla1_periodo" class="form-select" required>
                                        <option value="">--Seleccionar mes--</option>
                                        <option value="01">Enero</option>
                                        <option value="02">Febrero</option>
                                        <option value="03">Marzo</option>
                                        <option value="04">Abril</option>
                                        <option value="05">Mayo</option>
                                        <option value="06">Junio</option>
                                        <option value="07">Julio</option>
                                        <option value="08">Agosto</option>
                                        <option value="09">Septiembre</option>
                                        <option value="10">Octubre</option>
                                        <option value="11">Noviembre</option>
                                        <option value="12">Diciembre</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">N° PLANILLA 2 (opcional):</label>
                                    <input type="text" name="planilla2_numero" class="form-input" 
                                           placeholder="Digitar número de planilla">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Fecha de pago 2 (opcional):</label>
                                    <input type="date" name="planilla2_fecha" class="form-input">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Período 2 (opcional):</label>
                                    <select name="planilla2_periodo" class="form-select">
                                        <option value="">--Seleccionar mes--</option>
                                        <option value="01">Enero</option>
                                        <option value="02">Febrero</option>
                                        <option value="03">Marzo</option>
                                        <option value="04">Abril</option>
                                        <option value="05">Mayo</option>
                                        <option value="06">Junio</option>
                                        <option value="07">Julio</option>
                                        <option value="08">Agosto</option>
                                        <option value="09">Septiembre</option>
                                        <option value="10">Octubre</option>
                                        <option value="11">Noviembre</option>
                                        <option value="12">Diciembre</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <input type="hidden" name="Contrato" value="<?= htmlspecialchars($selected['Contrato'], ENT_QUOTES, 'UTF-8') ?>">

                        <button type="submit" class="submit-btn">Guardar Información del Contrato</button>
                    </form>
                </div>
            <?php endif; ?>

            <a href="dashboard.php" class="back-link">Volver al Dashboard</a>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Cálculo automático del valor por cobrar
        const valorMensualEl = document.getElementById('valor_mensual');
        const fechaInicioEl = document.getElementById('fecha_inicio_periodo');
        const fechaFinEl = document.getElementById('fecha_fin_periodo');
        const valorPorCobrarEl = document.getElementById('valor_por_cobrar');
        const pagoNumeroEl = document.getElementById('pago_numero');
        const preloadMessage = document.getElementById('preload-message');

        function calcularValorPorCobrar() {
            const vm = parseFloat(valorMensualEl.value);
            const fiVal = fechaInicioEl.value;
            const ffVal = fechaFinEl.value;
            
            if (!vm || !fiVal || !ffVal) {
                valorPorCobrarEl.value = '';
                return;
            }
            
            const fi = new Date(fiVal);
            const ff = new Date(ffVal);
            const diffMs = ff - fi;
            
            if (diffMs < 0) {
                valorPorCobrarEl.value = 'Fechas inválidas';
                return;
            }
            
            const unDia = 1000 * 60 * 60 * 24;
            let dias = Math.floor(diffMs / unDia) + 1;
            if (dias > 30) dias = 30;
            
            const valorExacto = (vm / 30) * dias;
            const valorRedondeado = Math.ceil(valorExacto);
            valorPorCobrarEl.value = '$ ' + valorRedondeado.toLocaleString('es-CO');
        }

        // Función para precargar datos cuando se digite número de pago
        function buscarDatosPorPago() {
            const pagoNumero = pagoNumeroEl.value;
            const contrato = document.querySelector('input[name="numero_contrato"]').value;
            
            if (pagoNumero && contrato) {
                // Hacer petición AJAX
                fetch(`contratos.php?ajax=buscar_pago&contrato=${encodeURIComponent(contrato)}&pago_numero=${encodeURIComponent(pagoNumero)}`)
                    .then(response => response.json())
                    .then(data => {
                        if (data && Object.keys(data).length > 0) {
                            // Mostrar mensaje de información precargada
                            preloadMessage.style.display = 'block';
                            
                            // Precargar todos los campos
                            if (data.FechaElab) {
                                document.querySelector('input[name="fecha_elaboracion"]').value = data.FechaElab;
                            }
                            if (data.FechaInicio) {
                                fechaInicioEl.value = data.FechaInicio;
                            }
                            if (data.FechaFin) {
                                fechaFinEl.value = data.FechaFin;
                            }
                            if (data.ValorPorCobrar) {
                                valorPorCobrarEl.value = '$ ' + parseFloat(data.ValorPorCobrar).toLocaleString('es-CO');
                            }
                            if (data.TotalPagos) {
                                document.getElementById('total_pagos').value = data.TotalPagos;
                            }
                            
                            // Precargar planillas
                            if (data.Planilla1Num) {
                                document.querySelector('input[name="planilla1_numero"]').value = data.Planilla1Num;
                            }
                            if (data.Planilla1Fecha) {
                                document.querySelector('input[name="planilla1_fecha"]').value = data.Planilla1Fecha;
                            }
                            if (data.Planilla1Periodo) {
                                document.querySelector('select[name="planilla1_periodo"]').value = data.Planilla1Periodo;
                            }
                            if (data.Planilla2Num) {
                                document.querySelector('input[name="planilla2_numero"]').value = data.Planilla2Num;
                            }
                            if (data.Planilla2Fecha) {
                                document.querySelector('input[name="planilla2_fecha"]').value = data.Planilla2Fecha;
                            }
                            if (data.Planilla2Periodo) {
                                document.querySelector('select[name="planilla2_periodo"]').value = data.Planilla2Periodo;
                            }
                        } else {
                            // Ocultar mensaje si no hay datos
                            preloadMessage.style.display = 'none';
                        }
                    })
                    .catch(error => {
                        console.error('Error al buscar datos:', error);
                        preloadMessage.style.display = 'none';
                    });
            } else {
                preloadMessage.style.display = 'none';
            }
        }

        // Event listeners
        if (fechaInicioEl && fechaFinEl) {
            fechaInicioEl.addEventListener('change', calcularValorPorCobrar);
            fechaFinEl.addEventListener('change', calcularValorPorCobrar);
        }

        // Buscar datos cuando se cambie el número de pago
        if (pagoNumeroEl) {
            pagoNumeroEl.addEventListener('input', buscarDatosPorPago);
            pagoNumeroEl.addEventListener('change', buscarDatosPorPago);
        }

        // Restricciones para campos numéricos
        const totalEl = document.getElementById('total_pagos');
        const campos = [pagoNumeroEl, totalEl].filter(el => el);

        function capValue(el) {
            const min = parseInt(el.min, 10);
            const max = parseInt(el.max, 10);
            let val = parseInt(el.value, 10);
            
            if (isNaN(val)) {
                el.value = '';
                return;
            }
            if (val < min) val = min;
            if (val > max) val = max;
            el.value = val;
        }

        campos.forEach(el => {
            el.addEventListener('input', () => capValue(el));
            
            el.addEventListener('keydown', e => {
                const navKeys = ['Backspace','Tab','ArrowLeft','ArrowRight','Delete'];
                if (navKeys.includes(e.key)) return;
                if (e.key < '1' || e.key > '9') {
                    e.preventDefault();
                }
            });
        });

        // Animaciones suaves para las filas de la tabla
        const tableRows = document.querySelectorAll('.table-row');
        tableRows.forEach((row, index) => {
            row.style.animationDelay = `${index * 0.1}s`;
            row.classList.add('animate-fade-in');
        });
    });
    </script>
</body>
</html>