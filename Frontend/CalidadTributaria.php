<?php
declare(strict_types=1);
session_start();
require 'config.php';

if (! isset($_SESSION['current_contrato'], $_SESSION['current_pago'])) {
    header('Location: contratos.php');
    exit;
}

$contrato   = $_SESSION['current_contrato'];
$pagoNumero = $_SESSION['current_pago'];

// Manejar datos del formulario enviados por AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_save'])) {
    $form_data = [
        // Información Personal
        'pensionado' => $_POST['pensionado'] ?? '',
        'devolucion' => $_POST['devolucion'] ?? '',
        'declarante' => $_POST['declarante'] ?? '',
        'anio_renta' => trim($_POST['anio_renta'] ?? ''),
        'tabla_retencion' => $_POST['tabla_retencion'] ?? '',
        'costos_deducciones' => $_POST['costos_deducciones'] ?? '',
        
        // Depuración Cálculo de Renta
        'iva' => $_POST['iva'] ?? '',
        'afc' => $_POST['afc'] ?? '',
        'aportes_voluntarios' => $_POST['aportes_voluntarios'] ?? '',
        'intereses_vivienda' => $_POST['intereses_vivienda'] ?? '',
        'medicina_prepagada' => $_POST['medicina_prepagada'] ?? '',
        'dependientes' => $_POST['dependientes'] ?? '',
        
        // Datos de firma
        'expedida_en' => trim($_POST['expedida_en'] ?? ''),
        'dia_firma' => trim($_POST['dia_firma'] ?? ''),
        'mes_firma' => trim($_POST['mes_firma'] ?? ''),
        'anio_firma' => trim($_POST['anio_firma'] ?? ''),
        'correo_institucional' => trim($_POST['correo_institucional'] ?? '')
    ];
    
    $_SESSION['calidad_tributaria_data'] = $form_data;
    header('Content-Type: application/json');
    echo json_encode(['status' => 'success']);
    exit;
}

// Recuperar datos guardados
$form_data = $_SESSION['calidad_tributaria_data'] ?? [];

// Consultar datos del contratista
$stmtC = $pdo->prepare(
    "SELECT Contrato, Identificacion_Contratista, Nombre_Contratista, 
            DIRECCION_RESIDENCIA, TELEFONO, CORREO_ELECTRONICO
       FROM contratos 
      WHERE Contrato = ?"
);
$stmtC->execute([$contrato]);
$C = $stmtC->fetch(PDO::FETCH_ASSOC);

if (!$C) {
    die("Contrato no encontrado.");
}

// -----------------------
// Consulta a cuentas_cobro_datos_entrada para fecha de firma
// -----------------------
$meses_es = [
    1 => 'ENERO', 2 => 'FEBRERO', 3 => 'MARZO', 4 => 'ABRIL',
    5 => 'MAYO', 6 => 'JUNIO', 7 => 'JULIO', 8 => 'AGOSTO',
    9 => 'SEPTIEMBRE', 10 => 'OCTUBRE', 11 => 'NOVIEMBRE', 12 => 'DICIEMBRE'
];

$dia_firma  = (string) ($form_data['dia_firma']  ?? '');
$mes_firma  = (string) ($form_data['mes_firma']  ?? '');
$anio_firma = (string) ($form_data['anio_firma'] ?? '');

try {
    $stmtDate = $pdo->prepare(
        "SELECT FechaElab
           FROM cuentas_cobro_datos_entrada
          WHERE Contrato = ? AND PagoNumero = ?"
    );
    $stmtDate->execute([$contrato, $pagoNumero]);
    $rowDate = $stmtDate->fetch(PDO::FETCH_ASSOC);
} catch (\Throwable $e) {
    $rowDate = false;
}

if ($rowDate && !empty($rowDate['FechaElab'])) {
    try {
        $dt = new DateTime($rowDate['FechaElab'], new DateTimeZone('America/Bogota'));
        $dia_firma  = $dt->format('d');
        $mes_firma  = $meses_es[(int)$dt->format('n')] ?? $dt->format('n');
        $anio_firma = $dt->format('Y');
    } catch (\Exception $e) {
        // fallback si formato inesperado
    }
} else {
    if ($mes_firma !== '' && is_numeric($mes_firma)) {
        $mes_firma = $meses_es[(int)$mes_firma] ?? $mes_firma;
    }
    if ($dia_firma === '' && $mes_firma === '' && $anio_firma === '') {
        $now = new DateTime('now', new DateTimeZone('America/Bogota'));
        $dia_firma  = $now->format('d');
        $mes_firma  = $meses_es[(int)$now->format('n')] ?? $now->format('n');
        $anio_firma = $now->format('Y');
    }
}

$dia_firma  = (string)$dia_firma;
$mes_firma  = (string)$mes_firma;
$anio_firma = (string)$anio_firma;
// ----------------------- end fecha block
// -----------------------


// Función para obtener valor guardado o valor por defecto
function getFormValue($key, $default = '') {
    global $form_data;
    return htmlspecialchars($form_data[$key] ?? $default);
}

// Función para marcar checkbox/radio
function isChecked($key, $value) {
    global $form_data;
    return ($form_data[$key] ?? '') === $value ? 'checked' : '';
}

$logoPath = 'assets/img/BogotaSecGob.png';
$footerLogoPath = 'assets/img/LogoAlcaldiaMayor.png';

// Configurar variables de sesión para FinalizarProceso.php
$_SESSION['contratista_id'] = $_SESSION['current_contrato'];
$_SESSION['proceso_id'] = $_SESSION['current_contrato'] . '_P' . $_SESSION['current_pago'];
$_SESSION['nombre_contratista'] = $C['Nombre_Contratista'] ?? 'Contratista';
$_SESSION['cedula'] = $C['Identificacion_Contratista'] ?? '';
$_SESSION['correo'] = $C['CORREO_ELECTRONICO'] ?? '';
$_SESSION['telefono'] = $C['TELEFONO'] ?? '';
$_SESSION['direccion'] = $C['DIRECCION_RESIDENCIA'] ?? '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Certificación Calidad Tributaria del Contratista</title>
  <meta name="viewport" content="width=device-width,initial-scale=1"/>
  <style>
    /* Página A4 / Letter vertical */
    @page { size: A4 portrait; margin: 6mm; }
    html, body { margin:0; padding:0; height:100%; background:#fff; color:#000; font-family: Arial, Helvetica, sans-serif; }
    body { font-size: 12px; line-height:1.2; }

    /* Marco de página - PANTALLA: ancho completo */
    .page-frame {
      margin: 0 auto;
      width: 100%;
      max-width: none;
      padding: 20px;
      box-sizing: border-box;
      min-height: calc(100vh - 40px);
      display: flex;
      flex-direction: column;
    }

    /* Contenido principal */
    .form-content { flex: 1; }

    /* Encabezado */
    .header-section { 
      width: 100%; 
      margin-bottom: 20px; 
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
    }
    .logo-container { width: 15%; }
    .logo-container img { max-width: 100%; height: auto; display: block; max-height: 80px; }
    .title-container { width: 70%; text-align: right; padding-right: 50px; }
    .main-title { font-size: 18px; font-weight: 700; text-align: right; margin-bottom: 5px; }
    .subtitle { font-size: 14px; font-weight: normal; text-align: right; }

    /* Información del contrato */
    .contract-section { margin-bottom: 20px; font-size: 12px; }
    .contract-line { margin-bottom: 10px; }
    .underline-field { border-bottom: 1px solid #000; min-width: 150px; padding: 2px 5px; margin: 0 3px; display: inline-block; }
    .underline-short { min-width: 80px; }
    .underline-medium { min-width: 200px; }
    .underline-long { min-width: 300px; }

    /* Tablas de declaraciones */
    .declaration-table { width: 100%; border-collapse: collapse; margin-bottom: 20px; font-size: 11px; }
    .declaration-table th, .declaration-table td { border: 1px solid #000; padding: 8px; vertical-align: middle; }
    .declaration-table th { background: #e9ecef; font-weight: 700; text-align: center; }
    .declaration-table .declaration-text { text-align: left; padding: 10px; line-height: 1.3; }
    .declaration-table .checkbox-cell { width: 50px; text-align: center; }
    .declaration-table input[type="checkbox"], .declaration-table input[type="radio"] { width: 18px; height: 18px; }

    /* Párrafo de solicitud */
    .solicitud-paragraph { font-size: 11px; text-align: justify; margin-bottom: 20px; line-height: 1.4; }

    /* Sección de certificación */
    .certificacion-intro { font-size: 11px; margin-bottom: 15px; line-height: 1.3; }

    /* Sección de firma */
    .signature-section { margin-top: 25px; font-size: 11px; }
    .signature-date { margin-bottom: 20px; }
    .signature-fields { line-height: 2; }

    /* Indicador de página */
    .page-indicator { text-align: right; font-size: 10px; margin-bottom: 15px; color: #000; font-weight: 700; }

    /* Pie de página - left text, centered code (absolutely centered), logo right (screen version) */
    .footer {
      margin-top: auto;
      padding-top: 12px;
      font-size: 9px;
      box-sizing: border-box;
      position: relative; /* importante para centrar absolutamente el bloque central */
      min-height: 72px; /* espacio mínimo para que no colisione con contenido */
    }

    .footer-left {
      position: relative;
      float: left;
      width: 40%;
      text-align: left;
      line-height: 1.3;
      font-weight: 400;
      font-size: 9px;
    }

    .footer-center {
      position: absolute;
      left: 50%;
      transform: translateX(-50%);
      text-align: center;
      line-height: 1.3;
      font-weight: 700;
      font-size: 9px;
      width: 280px; /* ancho fijo razonable para que el texto quede centrado */
      box-sizing: border-box;
    }

    .footer-logo {
      position: absolute;
      right: 0;
      top: 0;
      width: 120px;
      display: flex;
      align-items: flex-start;
      justify-content: flex-end;
    }

    .footer-logo img { max-width: 100%; height: auto; display: block; max-height: 70px; }

    /* Footer especialmente para impresión: aparecerá en cada página impresa (position:fixed) */
    .print-footer { display: none; } /* oculto en pantalla */

    /* Inputs y botones */
    .editable-input { border: none; background: transparent; font-size: inherit; padding: 2px; box-sizing: border-box; }
    .editable-input.error { background: #ffe6e6; border: 1px solid #f00; }

    .action-bar {
      display: grid;
      grid-template-columns: 1fr auto 1fr;
      align-items: center;
      gap: 15px;
      width: 100%;
      box-sizing: border-box;
      margin-top: 20px;
    }
    .action-left { justify-self: start; text-align: left; }
    .action-center { justify-self: center; text-align: center; }
    .action-right { justify-self: end; text-align: right; }

    .btn-nav, .btn-print {
      font-size: 1rem;
      color: #0066cc;
      background: none;
      border: none;
      cursor: pointer;
      text-decoration: underline;
      padding: 8px 12px;
    }

    .auto-save-indicator {
      position: fixed;
      top: 15px;
      right: 15px;
      background: #28a745;
      color: #fff;
      padding: 8px 12px;
      border-radius: 4px;
      font-size: 12px;
      opacity: 0;
      transition: opacity .2s;
      z-index: 9999;
    }
    .auto-save-indicator.show { opacity: 1; }

/* Reemplaza la sección @media print en tu código con esta versión corregida */

@media print {
  body { font-size: 10px; line-height: 1.2; }

  /* dejar espacio al final para footer fijo */
  .page-frame { 
    padding-bottom: 40mm !important; /* Aumentado para dar más espacio al footer */
    width: calc(100% - 12mm) !important;
    max-width: 210mm !important;
    padding-left: 0 !important;
    padding-right: 0 !important;
    padding-top: 0 !important;
    margin: 0 auto !important;
    overflow: visible !important;
  }

  .main-title { font-size: 15px !important; }
  .subtitle { font-size: 12px !important; }
  .contract-section { font-size: 10px !important; }
  .declaration-table { font-size: 9px !important; }
  .solicitud-paragraph { font-size: 9px !important; }
  .certificacion-intro { font-size: 9px !important; }
  .signature-section { font-size: 9px !important; }
  
  /* NO ocultar el footer de pantalla completamente, solo modificarlo */
  .footer { 
    display: block !important;
    position: fixed !important;
    left: 6mm !important;
    right: 6mm !important;
    bottom: 6mm !important;
    font-size: 8px !important;
    z-index: 9999 !important;
    background: white !important;
    padding: 5px 0 !important;
  }

  /* Ajustar el footer de pantalla para impresión */
  .footer-left {
    float: left !important;
    width: 35% !important;
    font-size: 8px !important;
  }

  .footer-center {
    position: absolute !important;
    left: 50% !important;
    transform: translateX(-50%) !important;
    width: 250px !important;
    font-size: 8px !important;
    font-weight: 700 !important;
  }

  .footer-logo {
    position: absolute !important;
    right: 0 !important;
    top: 0 !important;
    width: 100px !important;
  }

  .footer-logo img { 
    max-width: 100% !important; 
    height: auto !important; 
    max-height: 60px !important; 
  }

  .declaration-table th, .declaration-table td { padding: 5px !important; }
  .declaration-table .declaration-text { padding: 6px !important; }

  .declaration-table th {
    background: #e9ecef !important;
    -webkit-print-color-adjust: exact !important;
    print-color-adjust: exact !important;
  }

  .no-print { display: none !important; }
  .auto-save-indicator { display: none !important; }

  .page-break { page-break-before: always; }

  /* El print-footer alternativo ya no es necesario, pero lo mantenemos por si acaso */
  .print-footer {
    display: none !important; /* Usamos solo el footer principal */
  }

  /* asegurar que el footer no oculte contenido en la última página */
  .page-frame:after { content: ""; display: block; height: 35mm; }
}
  </style>
</head>
<body>
  <div id="autoSaveIndicator" class="auto-save-indicator no-print">✓ Guardado automáticamente</div>

  <div class="page-frame" id="pageFrame">
    <div class="form-content">
      <form id="calidadTributariaForm" method="post" action="">
        <!-- Encabezado -->
        <div class="header-section">
          <div class="logo-container">
            <img src="<?= htmlspecialchars($logoPath) ?>" alt="Logo Bogotá">
          </div>
          <div class="title-container">
            <div class="main-title">CERTIFICACIÓN CALIDAD TRIBUTARIA DEL CONTRATISTA</div>
            <div class="subtitle">Declaración Juramentada</div>
          </div>
        </div>

        <div class="page-indicator">Página 1 de 2</div>

        <!-- Información del contrato -->
        <div class="contract-section">
          <div class="contract-line">
            Número de Contrato <span class="underline-field underline-medium"><?= htmlspecialchars($C['Contrato'] ?? '') ?></span>
          </div>
          <div class="contract-line" style="margin-top: 15px;">
            Yo, <span class="underline-field underline-long"><?= htmlspecialchars($C['Nombre_Contratista'] ?? '') ?></span>, identificado(a) con cédula de
          </div>
          <div class="contract-line">
            ciudadanía No. <span class="underline-field underline-medium"><?= htmlspecialchars($C['Identificacion_Contratista'] ?? '') ?></span> expedida en la ciudad de 
            <input type="text" name="expedida_en" value="<?= getFormValue('expedida_en') ?>" class="editable-input underline-field underline-medium" placeholder="____________" style="border-bottom: 1px solid #000;">
            .
          </div>
        </div>

        <!-- Primera tabla: Información Personal -->
        <table class="declaration-table">
          <thead>
            <tr>
              <th style="width: 75%;">INFORMACIÓN PERSONAL</th>
              <th class="checkbox-cell">SI</th>
              <th class="checkbox-cell">NO</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td class="declaration-text">Soy Pensionado</td>
              <td class="checkbox-cell"><input type="radio" name="pensionado" value="si" <?= isChecked('pensionado', 'si') ?>></td>
              <td class="checkbox-cell"><input type="radio" name="pensionado" value="no" <?= isChecked('pensionado', 'no') ?>></td>
            </tr>
            <tr>
              <td class="declaration-text">Devolución de saldos (No estoy obligado a cotizar pensión)</td>
              <td class="checkbox-cell"><input type="radio" name="devolucion" value="si" <?= isChecked('devolucion', 'si') ?>></td>
              <td class="checkbox-cell"><input type="radio" name="devolucion" value="no" <?= isChecked('devolucion', 'no') ?>></td>
            </tr>
            <tr>
              <td class="declaration-text">Soy Declarante de Renta año 20<input type="text" class="editable-input" style="width: 30px;" name="anio_renta" value="<?= getFormValue('anio_renta') ?>" placeholder="__" maxlength="2"></td>
              <td class="checkbox-cell"><input type="radio" name="declarante" value="si" <?= isChecked('declarante', 'si') ?>></td>
              <td class="checkbox-cell"><input type="radio" name="declarante" value="no" <?= isChecked('declarante', 'no') ?>></td>
            </tr>
            <tr>
              <td class="declaration-text">
                Para efectos de la aplicación de la tabla de retención en la fuente de qué trata el artículo 383 Parágrafo 4 del artículo 1.2.4.1.17 del Decreto 1625 de 2016.
                Haré uso de costos y deducciones asociadas a los pagos o abonos en cuenta por concepto de HONORARIOS; o por compensaciones por SERVICIOS PERSONALES.
              </td>
              <td class="checkbox-cell"><input type="radio" name="tabla_retencion" value="si" <?= isChecked('tabla_retencion', 'si') ?>></td>
              <td class="checkbox-cell"><input type="radio" name="tabla_retencion" value="no" <?= isChecked('tabla_retencion', 'no') ?>></td>
            </tr>
            </tbody>
        </table>

        <!-- Párrafo de solicitud -->
        <div class="solicitud-paragraph">
          Solicito que al momento de la depuración de la base de la retención en la fuente sea tenida en cuenta la exención prevista en el numeral 10 del artículo 206 del Estatuto Tributario. Toda vez que cumplo con las previsiones del numeral 6 del artículo 1.2.4.1.6 del Decreto 1625 de 2016 modificado por el artículo 9 del Decreto 2231 de 2023.
        </div>

        <!-- Introducción a certificación -->
        <div class="certificacion-intro">
          De acuerdo con lo anterior, <strong>CERTIFICO QUE:</strong> (Seleccione con X para cada concepto que le aplique y anexe el soporte según corresponda):
        </div>

        <!-- Segunda tabla: Depuración Cálculo de Renta -->
        <table class="declaration-table">
          <thead>
            <tr>
              <th style="width: 75%;">DEPURACIÓN CÁLCULO DE RENTA</th>
              <th class="checkbox-cell">SI</th>
              <th class="checkbox-cell">NO</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td class="declaration-text">
                ¿Soy responsable del Impuesto a las ventas – IVA?<br>
                <small>(Anexar RUT y certificación de autorización de numeración de facturación electrónica)</small>
              </td>
              <td class="checkbox-cell"><input type="radio" name="iva" value="si" <?= isChecked('iva', 'si') ?>></td>
              <td class="checkbox-cell"><input type="radio" name="iva" value="no" <?= isChecked('iva', 'no') ?>></td>
            </tr>
            <tr>
              <td class="declaration-text">
                ¿Hago aportes a cuenta AFC – Ahorro de Fomento a la Construcción-?<br>
                <small>(Anexar soporte de pago de aporte mensual)</small>
              </td>
              <td class="checkbox-cell"><input type="radio" name="afc" value="si" <?= isChecked('afc', 'si') ?>></td>
              <td class="checkbox-cell"><input type="radio" name="afc" value="no" <?= isChecked('afc', 'no') ?>></td>
            </tr>
            <tr>
              <td class="declaration-text">
                ¿A la fecha hago aportes VOLUNTARIOS a pensión?<br>
                <small>(Anexar soporte de pago de aporte mensual)</small>
              </td>
              <td class="checkbox-cell"><input type="radio" name="aportes_voluntarios" value="si" <?= isChecked('aportes_voluntarios', 'si') ?>></td>
              <td class="checkbox-cell"><input type="radio" name="aportes_voluntarios" value="no" <?= isChecked('aportes_voluntarios', 'no') ?>></td>
            </tr>
            <tr>
              <td class="declaration-text">
                ¿Aporto certificación de pago de intereses en préstamos de vivienda del año inmediatamente anterior?<br>
                <small>(Anexar certificación en la primera cuenta)</small>
              </td>
              <td class="checkbox-cell"><input type="radio" name="intereses_vivienda" value="si" <?= isChecked('intereses_vivienda', 'si') ?>></td>
              <td class="checkbox-cell"><input type="radio" name="intereses_vivienda" value="no" <?= isChecked('intereses_vivienda', 'no') ?>></td>
            </tr>
          </tbody>
        </table>

        <!-- Página 2 -->
        <div class="page-break"></div>
        
        <!-- Encabezado página 2 -->
        <div class="header-section">
          <div class="logo-container">
            <img src="<?= htmlspecialchars($logoPath) ?>" alt="Logo Bogotá">
          </div>
          <div class="title-container">
            <div class="main-title">CERTIFICACIÓN CALIDAD TRIBUTARIA DEL CONTRATISTA</div>
            <div class="subtitle">Declaración Juramentada</div>
          </div>
        </div>

        <div class="page-indicator">Página 2 de 2</div>

        <!-- Tercera tabla: Continuación Depuración Cálculo de Renta -->
        <table class="declaration-table">
          <thead>
            <tr>
              <th style="width: 75%;">DEPURACIÓN CÁLCULO DE RENTA</th>
              <th class="checkbox-cell">SI</th>
              <th class="checkbox-cell">NO</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td class="declaration-text">
                ¿Aporto certificación de pagos a medicina prepagada y/o planes adicionales de salud del año inmediatamente anterior o del período objeto de pago?<br>
                <small>(Anexar certificación en la primera cuenta)</small>
              </td>
              <td class="checkbox-cell"><input type="radio" name="medicina_prepagada" value="si" <?= isChecked('medicina_prepagada', 'si') ?>></td>
              <td class="checkbox-cell"><input type="radio" name="medicina_prepagada" value="no" <?= isChecked('medicina_prepagada', 'no') ?>></td>
            </tr>
            <tr>
              <td class="declaration-text">
                ¿Certifico que tengo dependientes de acuerdo con los requisitos exigidos en el parágrafo 2 del artículo 387 del Estatuto Tributario y en concordancia con ley 2277 de 2022 y Art 388 del Estatuto Tributario; Decreto 1625 de 2016 artículo 1.2.4.1.6 y artículo 1.2.4.1.18 modificado por el artículo 9 del Decreto 2250 de 2017). base retención (10%) de los ingresos brutos y hasta máximos de 32 UVT?<br>
                <small>(Anexar formato gco-gci-f137 y sus soportes)</small>
              </td>
              <td class="checkbox-cell"><input type="radio" name="dependientes" value="si" <?= isChecked('dependientes', 'si') ?>></td>
              <td class="checkbox-cell"><input type="radio" name="dependientes" value="no" <?= isChecked('dependientes', 'no') ?>></td>
            </tr>
          </tbody>
        </table>

        <!-- Sección de firma -->
        <div class="signature-section">
          <div class="signature-date">
            Se expide y firma a los (<span class="underline-field" style="min-width: 30px; text-align: center;"><?= htmlspecialchars($dia_firma) ?></span>) días del mes de <span class="underline-field" style="min-width: 100px; text-align: center;"><?= htmlspecialchars($mes_firma) ?></span> del<span class="underline-field" style="min-width: 30px; text-align: center;"><?= htmlspecialchars($anio_firma) ?></span>.
          </div>
          <div style="height:20px;"></div>
          </br>
          </br>
          </br>
          </br>
          <div class="signature-fields">
            Firma: <span class="underline-field underline-long"></span><br><br>
            Nombre: <span class="underline-field underline-long"><?= htmlspecialchars($C['Nombre_Contratista'] ?? '') ?></span><br><br>
            C.C: <span class="underline-field underline-long"><?= htmlspecialchars($C['Identificacion_Contratista'] ?? '') ?></span><br><br>
            Dirección de correspondencia: <span class="underline-field underline-long"><?= htmlspecialchars($C['DIRECCION_RESIDENCIA'] ?? '') ?></span><br><br>
            Teléfono de contacto: <span class="underline-field underline-long"><?= htmlspecialchars($C['TELEFONO'] ?? '') ?></span><br><br>
            Correo electrónico institucional: <input type="text" class="editable-input" style="width: 150px;" name="correo_institucional" value="<?= getFormValue('correo_institucional') ?>" placeholder="____________________">@gobiernobogota.gov.co<br><br>
            Correo electrónico personal: <span class="underline-field underline-long"><?= htmlspecialchars($C['CORREO_ELECTRONICO'] ?? '') ?></span>
          </div>
        </div>

      </form>
    </div>

    <!-- Pie de página en pantalla (izquierda, centro, logo) -->
    <div class="footer">
      <div class="footer-left">
        Edificio Liévano<br>
        Calle 11 No. 8 -17<br>
        Código Postal: 111711<br>
        Tel. 3387000 - 3820660<br>
        Información Línea 195<br>
        www.gobiernobogota.gov.co
      </div>

      <div class="footer-center">
        Código: GCO-GCI-F138<br>
        Versión: 07<br>
        Vigencia: 21 de febrero de 2025<br>
        Caso HOLA: 124431
      </div>

      <div class="footer-logo">
        <img src="<?= htmlspecialchars($footerLogoPath) ?>" alt="Logo pie de página">
      </div>
    </div>

    <!-- Footer para impresión (se renderiza en cada página al imprimir) -->
    <div class="print-footer" aria-hidden="true">
      <div class="pf-left">
        Edificio Liévano<br>
        Calle 11 No. 8 -17<br>
        Código Postal: 111711<br>
        Tel. 3387000 - 3820660<br>
        Información Línea 195<br>
        www.gobiernobogota.gov.co
      </div>
      <div class="pf-center">
        Código: GCO-GCI-F138<br>
        Versión: 07<br>
        Vigencia: 21 de febrero de 2025<br>
        Caso HOLA: 124431
        <span class="page-number" aria-hidden="true"></span>
      </div>
      <div class="pf-right">
        <img src="<?= htmlspecialchars($footerLogoPath) ?>" alt="Logo pie">
      </div>
      <div style="clear:both"></div>
    </div>

    <!-- Botones de navegación -->
    <div class="action-bar no-print">
      <div class="action-left">
        <a href="javascript:history.back()" class="btn-nav">← Anterior: Dependientes</a>
      </div>

      <div class="action-center">
        <button type="button" onclick="window.print()" class="btn-print">🖨️ Guardar como PDF</button>
      </div>

      <div class="action-right">
            <a href="FinalizarProceso.php" class="btn-nav">Finalizar proceso →</a>
      </div>
    </div>
  </div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('calidadTributariaForm');
    const indicator = document.getElementById('autoSaveIndicator');
    let saveTimeout;
    let isPageUnloading = false;

    function autoSave() {
        if (isPageUnloading) return;
        
        const fd = new FormData(form);
        fd.append('ajax_save', '1');
        
        fetch(window.location.href, { 
            method: 'POST', 
            body: fd 
        })
        .then(r => r.json())
        .then(data => {
            if (data.status === 'success') {
                indicator.classList.add('show');
                setTimeout(() => indicator.classList.remove('show'), 1200);
            }
        })
        .catch(e => console.error('Error guardando:', e));
    }

    // Auto-guardar cuando cambien los campos
    form.addEventListener('change', function() {
        clearTimeout(saveTimeout);
        saveTimeout = setTimeout(autoSave, 600);
    });

    form.addEventListener('input', function() {
        clearTimeout(saveTimeout);
        saveTimeout = setTimeout(autoSave, 900);
    });

    // Validación de campos numéricos
    document.querySelectorAll('input[name="anio_renta"], input[name="dia_firma"], input[name="anio_firma"]').forEach(input => {
        input.addEventListener('input', function() {
            this.value = this.value.replace(/[^0-9]/g, '');
        });
    });

    // Guardar antes de salir de la página
    window.addEventListener('beforeunload', function() {
        isPageUnloading = true;
        const fd = new FormData(form);
        fd.append('ajax_save', '1');
        
        if (navigator.sendBeacon) {
            navigator.sendBeacon(window.location.href, fd);
        } else {
            const xhr = new XMLHttpRequest();
            xhr.open('POST', window.location.href, false);
            xhr.send(fd);
        }
    });
});
</script>
</body>
</html>
