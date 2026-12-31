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

// Manejar datos de dependientes enviados por AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_save'])) {
    $dependientes_data = [];
    for ($i = 0; $i < 8; $i++) {
        $dependientes_data[$i] = [
            'nombres' => trim($_POST["nombres_$i"] ?? ''),
            'parentesco' => trim($_POST["parentesco_$i"] ?? ''),
            'edad' => trim($_POST["edad_$i"] ?? ''),
            'ingresos' => trim($_POST["ingresos_$i"] ?? '')
        ];
    }
    $checkboxes = [
        'checkbox_1' => isset($_POST['checkbox_1']),
        'checkbox_2' => isset($_POST['checkbox_2']),
        'checkbox_3' => isset($_POST['checkbox_3']),
        'checkbox_4' => isset($_POST['checkbox_4']),
        'checkbox_5' => isset($_POST['checkbox_5'])
    ];
    $_SESSION['dependientes_data'] = $dependientes_data;
    $_SESSION['dependientes_checkboxes'] = $checkboxes;
    header('Content-Type: application/json');
    echo json_encode(['status' => 'success']);
    exit;
}

$dependientes_data = $_SESSION['dependientes_data'] ?? [];
$checkboxes_data = $_SESSION['dependientes_checkboxes'] ?? [];

$stmtC = $pdo->prepare(
    "SELECT Contrato, Identificacion_Contratista, Nombre_Contratista, 
            Area, Tipo_Contrato, Objeto_Contrato,
            TIPO_DOCUMENTO_DEPENDIENTE, NUMERO_DOCUMENTO_DEPENDIENTE,
            TELEFONO
       FROM contratos 
      WHERE Contrato = ?"
);
$stmtC->execute([$contrato]);
$C = $stmtC->fetch(PDO::FETCH_ASSOC);
if (!$C) {
    die("Contrato no encontrado.");
}

$phone = isset($C['TELEFONO']) && trim((string)$C['TELEFONO']) !== '' ? trim((string)$C['TELEFONO']) : '(601) 382 06 60';

$stmtF = $pdo->prepare(
    "SELECT FechaElab
       FROM cuentas_cobro_datos_entrada
      WHERE Contrato = ? AND PagoNumero = ?"
);
$stmtF->execute([$contrato, $pagoNumero]);
$fechaData = $stmtF->fetch(PDO::FETCH_ASSOC);

if ($fechaData && !empty($fechaData['FechaElab'])) {
    $fechaElab = new DateTime($fechaData['FechaElab'], new DateTimeZone('America/Bogota'));
    $dia = $fechaElab->format('d');
    $mesNum = $fechaElab->format('n');
    $anio = $fechaElab->format('Y');
} else {
    $fechaHoy = new DateTime('now', new DateTimeZone('America/Bogota'));
    $dia = $fechaHoy->format('d');
    $mesNum = $fechaHoy->format('n');
    $anio = $fechaHoy->format('Y');
}

$meses_es = [
    1 => 'ENERO', 2 => 'FEBRERO', 3 => 'MARZO', 4 => 'ABRIL',
    5 => 'MAYO', 6 => 'JUNIO', 7 => 'JULIO', 8 => 'AGOSTO',
    9 => 'SEPTIEMBRE', 10 => 'OCTUBRE', 11 => 'NOVIEMBRE', 12 => 'DICIEMBRE'
];
$mes = $meses_es[(int)$mesNum] ?? (string)$mesNum;

$logoPath = 'assets/img/BogotaSecGob.png';
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Solicitud de Deducción de Retención en la Fuente</title>
  <meta name="viewport" content="width=device-width,initial-scale=1"/>
  <style>
/* Página A4 / Letter vertical */
@page { size: A4 portrait; margin: 6mm; }
html, body { margin:0; padding:0; height:100%; background:#fff; color:#000; font-family: Arial, Helvetica, sans-serif; }
body { font-size: 12px; line-height:1.2; }

/* Marco de página - PANTALLA: ancho completo */
.page-frame {
  margin: 0 auto;
  width: 100%;                  /* Ancho completo en pantalla */
  max-width: none;              /* Sin límite de ancho en pantalla */
  padding: 20px;                /* Padding interno para breathing room */
  box-sizing: border-box;
}

/* Encabezado: con bordes */
.header-table { width:100%; border-collapse: collapse; margin-bottom:12px; }
.header-table td { vertical-align: middle; padding:8px; border: 1px solid #000; }
.logo-cell { width:18%; text-align:left; }
.title-cell { width:64%; text-align:center; font-weight:700; font-size:16px; }
.code-cell  { width:18%; text-align:center; font-size:11px; }
.logo-cell img { max-width:100%; height:auto; display:block; max-height:70px; }

.content-section { font-size: 11px; margin-bottom:10px; text-align:justify; line-height: 1.3; }
.date-section { text-align:center; margin-bottom:10px; }
.date-inline { display:inline-table; border-collapse:collapse; vertical-align:middle; }
.date-label-inline { font-weight:700; padding-right:12px; font-size:12px; vertical-align:middle; }
.date-table td { border:1px solid #000; padding:6px 10px; text-align:center; font-weight:700; vertical-align:middle; background:#fff; }
.date-table td.label { background:#e9ecef; font-weight:700; }

.section-header { background:#e9ecef; padding:8px; margin-top:10px; margin-bottom:10px; font-weight:700; text-align:center; font-size:12px; }

.info-table { width:100%; border-collapse: collapse; table-layout: fixed; margin-bottom:10px; }
.info-table td.label-cell { background:#e9ecef; border:1px solid #000; padding:8px; font-weight:700; text-align:center; font-size:11px; }
.info-table td.value-cell { border:1px solid #000; padding:8px; text-align:center; font-size:11px; }
.info-table td { width:25%; box-sizing:border-box; }

.reminder { font-size:11px; margin-bottom:10px; line-height: 1.3; }

.dependientes-table { width:100%; border-collapse: collapse; font-size:11px; margin-bottom:10px; }
.dependientes-table th, .dependientes-table td { border:1px solid #000; padding:8px; text-align:center; vertical-align:middle; }
.dependientes-table th { background:#e9ecef; font-weight:700; }
.blank-cell { min-height:32px; padding:6px; text-align:left; vertical-align:middle; }

.editable-input { 
  width:100%; 
  border:none; 
  background:transparent; 
  font-size:11px; 
  text-align:center; 
  padding:6px; 
  box-sizing:border-box; 
}
.editable-input.error { background:#ffe6e6; border:1px solid #f00; }

.checkbox-list-title { font-weight:700; margin-top:12px; margin-bottom:8px; font-size:11px; }

.checkbox-item { 
  display:flex; 
  justify-content:space-between; 
  align-items:flex-start; 
  background:#e9ecef; 
  border:1px solid #000; 
  padding:10px; 
  margin-bottom:8px; 
  font-size:11px; 
}
.checkbox-content { flex:1; padding-right:10px; }
.checkbox-content strong { display:block; margin-bottom:8px; }

.requisitos { font-size:10px; margin-top:6px; }
.requisitos ul { margin:6px 0 0 20px; padding:0; }
.requisitos li { margin-bottom:4px; line-height:1.2; }

.checkbox-item input[type="checkbox"] { width:20px; height:20px; cursor:pointer; margin-left:10px; }

.declaration { 
  border:1px solid #000; 
  padding:10px; 
  font-weight:700; 
  text-align:center; 
  margin-top:12px; 
  margin-bottom:12px; 
  font-size:11px; 
  line-height: 1.3;
}

.signature-line { border-bottom:1px solid #000; width:300px; height:50px; margin:12px auto 8px; }

.action-bar {  
  display: grid;  
  grid-template-columns: 1fr auto 1fr; 
  align-items: center; 
  gap: 15px; 
  width: 100%; 
  box-sizing: border-box;
  margin-top: 15px;
}
.action-left  { justify-self: start;  text-align: left;  }
.action-center{ justify-self: center; text-align: center; }
.action-right { justify-self: end;    text-align: right; }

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
  position:fixed; 
  top:15px; 
  right:15px; 
  background:#28a745; 
  color:#fff; 
  padding:8px 12px; 
  border-radius:4px; 
  font-size:12px; 
  opacity:0; 
  transition:opacity .2s; 
  z-index:9999; 
}
.auto-save-indicator.show { opacity:1; }

/* Estilos para impresión: compactar y ajustar a página A4 */
@media print {
  body { font-size: 8px; line-height: 1.1; }
  
  /* IMPRESIÓN: ancho limitado para A4 y sin padding */
  .page-frame {
    width: calc(100% - 12mm) !important;
    max-width: 210mm !important;
    padding: 0 !important;
    margin: 0 auto !important;
    overflow: hidden !important;
    page-break-inside: avoid !important;
    break-inside: avoid !important;
  }
  
  /* Ajustar borde del contenedor en impresión */
  .form-border-container {
    border: 1.5px solid #000 !important;
    padding: 8px !important;
  }
  
  /* Reducir tamaños para impresión */
  .title-cell { font-size:11px !important; }
  .code-cell { font-size:6.5px !important; }
  .content-section { font-size:7.5px !important; margin-bottom:4px !important; }
  .date-label-inline { font-size:8px !important; }
  .date-table td { padding:3px 6px !important; font-size:8px !important; }
  .section-header { font-size:8px !important; padding:4px !important; margin:4px 0 !important; }
  .info-table td.label-cell, .info-table td.value-cell { padding:4px !important; font-size:7.5px !important; }
  .reminder { font-size:7.5px !important; margin-bottom:4px !important; }
  .dependientes-table { font-size:7.5px !important; margin-bottom:4px !important; }
  .dependientes-table th, .dependientes-table td { padding:4px !important; }
  .blank-cell { min-height:18px !important; padding:3px !important; }
  .editable-input { font-size:7.5px !important; padding:3px !important; }
  .checkbox-list-title { font-size:8px !important; margin:4px 0 !important; }
  .checkbox-item { padding:6px !important; margin-bottom:4px !important; font-size:7.5px !important; }
  .checkbox-content strong { margin-bottom:3px !important; }
  .requisitos { font-size:7px !important; margin-top:3px !important; }
  .requisitos ul { margin:3px 0 0 12px !important; }
  .requisitos li { margin-bottom:2px !important; line-height:1.1 !important; }
  .checkbox-item input[type="checkbox"] { width:14px !important; height:14px !important; }
  .declaration { padding:6px !important; font-size:7.5px !important; margin:6px 0 !important; }
  .signature-line { width:200px !important; height:30px !important; margin:6px auto !important; }
  
  /* Forzar fondos de color en impresión */
  .date-table td.label, .info-table td.label-cell, .dependientes-table th, .section-header, .checkbox-item { 
    background:#e9ecef !important; 
    -webkit-print-color-adjust:exact !important; 
    print-color-adjust:exact !important; 
  }
  
  /* Evitar saltos de página dentro de elementos */
  .page-frame, .header-table, .info-table, .dependientes-table, .checkbox-item, .declaration { 
    page-break-inside: avoid !important; 
    break-inside: avoid !important; 
  }
  
  /* Ocultar elementos no imprimibles */
  .auto-save-indicator, .no-print { display:none !important; }
  .editable-input { border: none !important; background: transparent !important; }
}
  </style>
</head>
<body>
  <div id="autoSaveIndicator" class="auto-save-indicator no-print">✓ Guardado automáticamente</div>

  <div class="page-frame" id="pageFrame">
    <div class="form-border-container">
    <form id="dependientesForm" method="post" action="">
      <table class="header-table" role="presentation">
        <tr>
          <td class="logo-cell">
            <img src="<?= htmlspecialchars($logoPath) ?>" alt="Logo">
          </td>
          <td class="title-cell">
            SOLICITUD DE DEDUCCIÓN DE LA BASE DE LA RETENCIÓN EN LA FUENTE POR CONCEPTO DE DEPENDIENTES
          </td>
          <td class="code-cell">
            Código: GCO-GCI-F137<br>Versión: 04<br>Vigencia: 21 de febrero de 2025<br>Caso 124431
          </td>
        </tr>
      </table>

      <div class="content-section">
        Con la presente me permito solicitar la aplicación de la deducción mensual del 10% del total de mis ingresos brutos provenientes del CONTRATO de Prestación de Servicios N°
        <strong><?= htmlspecialchars($C['Contrato'] ?? '') ?></strong> que suscribí con la <strong>ALCALDÍA LOCAL DE SUBA</strong>, teniendo en cuenta que bajo la gravedad de juramento, <strong>CERTIFICO</strong> que la(s) persona(s) que relacioné a continuación dependen de mí económicamente, situación que me otorga el derecho a tomar la deducción mencionada hasta un máximo de 32 UVT mensuales, en concordancia con la ley 2277 de 2022 y el Artículo 388 del Estatuto Tributario; artículos 1.2.4.1.6 del Decreto 1625 de 2016 y artículo 1.2.4.1.18 del Decreto 1625 de 2016 modificado por el artículo 9 del Decreto 2250 de 2017.
      </div>

      <div class="date-section" aria-label="Fecha de solicitud">
        <span class="date-label-inline">FECHA DE SOLICITUD</span>
        <span class="date-inline">
          <table class="date-table" role="presentation">
            <tr>
              <td class="label">DÍA</td><td><?= htmlspecialchars($dia) ?></td>
              <td class="label">MES</td><td><?= htmlspecialchars($mes) ?></td>
              <td class="label">AÑO</td><td><?= htmlspecialchars($anio) ?></td>
            </tr>
          </table>
        </span>
      </div>

      <div class="section-header">INFORMACIÓN DILIGENCIADA POR EL CONTRATISTA</div>

      <table class="info-table" role="presentation">
        <tr>
          <td class="label-cell">NOMBRES Y APELLIDOS DEL CONTRATISTA</td>
          <td class="label-cell">CÉDULA N°</td>
          <td class="label-cell">UBICACIÓN (PROYECTO-SITIO TRABAJO)</td>
          <td class="label-cell">TELÉFONO</td>
        </tr>
        <tr>
          <td class="value-cell"><?= htmlspecialchars($C['Nombre_Contratista'] ?? '') ?></td>
          <td class="value-cell"><?= htmlspecialchars($C['Identificacion_Contratista'] ?? '') ?></td>
          <td class="value-cell"><?= htmlspecialchars($C['Area'] ?? '') ?></td>
          <td class="value-cell"><?= htmlspecialchars($phone) ?></td>
        </tr>
      </table>

      <div class="reminder"><strong>RECUERDE:</strong> La deducción de la base de retención en la fuente por concepto de dependientes, no podrá ser solicitada por más de un contribuyente en relación con un mismo dependiente y su vigencia será hasta el 31 de diciembre de cada año.</div>

      <div>
        <strong>Relacione los datos del dependiente que desea declarar</strong>
        <table class="dependientes-table" role="table" aria-label="Dependientes">
          <thead>
            <tr>
              <th>NOMBRES Y APELLIDOS</th>
              <th>PARENTESCO</th>
              <th>EDAD</th>
              <th>INGRESOS DEL DEPENDIENTE</th>
            </tr>
          </thead>
          <tbody>
            <?php for ($i = 0; $i < 8; $i++):
              $nombres = htmlspecialchars($dependientes_data[$i]['nombres'] ?? '');
              $parentesco = htmlspecialchars($dependientes_data[$i]['parentesco'] ?? '');
              $edad = htmlspecialchars($dependientes_data[$i]['edad'] ?? '');
              $ingresos = htmlspecialchars($dependientes_data[$i]['ingresos'] ?? '');
            ?>
            <tr>
              <td class="blank-cell"><input class="editable-input" name="nombres_<?= $i ?>" value="<?= $nombres ?>" placeholder="Nombres y apellidos"></td>
              <td class="blank-cell"><input class="editable-input" name="parentesco_<?= $i ?>" value="<?= $parentesco ?>" placeholder="Ej: Hijo(a), Padre"></td>
              <td class="blank-cell"><input class="editable-input edad-input" name="edad_<?= $i ?>" value="<?= $edad ?>" placeholder="Edad o N/A"></td>
              <td class="blank-cell"><input class="editable-input ingresos-input" name="ingresos_<?= $i ?>" value="<?= $ingresos ?>" placeholder="Ingresos o N/A"></td>
            </tr>
            <?php endfor; ?>
          </tbody>
        </table>
      </div>

      <div class="checkbox-list-title">Marque con una X en el recuadro la(s) solicitud(es) que desea realizar.</div>

      <div class="checkbox-item">
        <div class="checkbox-content">
          <strong>Los hijos que tengan hasta 18 años y dependan económicamente de usted.</strong>
          <div class="requisitos"><small><strong>Requisito:</strong> Copia auténtica del Registro Civil de Nacimiento, en caso de no estar inscrito.</small></div>
        </div>
        <input type="checkbox" name="checkbox_1" <?= ($checkboxes_data['checkbox_1'] ?? false) ? 'checked' : '' ?>>
      </div>

      <div class="checkbox-item">
        <div class="checkbox-content">
          <strong>Los hijos con edad entre 18 y 25 años a los cuales les está financiando su educación superior en instituciones certificadas por el ICFES o la autoridad oficial correspondiente; o programas técnico de educación no formal
debidamente acreditados por la autoridad competente.</strong>
          <div class="requisitos">
            <strong>Requisitos:</strong>
            <ul>
              <li>Certificado de constancia de estudios del año en curso emitida por la institución de educación superior ó programas de educación no formal el cual debe contener la siguiente información:</li>
              <li>Nombre del estudiante.</li>
              <li>Nombre o razón social y NIT de la entidad beneficiaria.</li>
              <li>Copia auténtica del Registro Civil de Nacimiento, en caso de no estar inscrito.</li>
            </ul>
          </div>
        </div>
        <input type="checkbox" name="checkbox_2" <?= ($checkboxes_data['checkbox_2'] ?? false) ? 'checked' : '' ?>>
      </div>

      <div class="checkbox-item">
        <div class="checkbox-content">
          <strong>Los hijos con edad mayor a 23 años que se encuentren en situación de dependencia originada en factores físicos ó psicológicos.</strong>
          <div class="requisitos">
            <ul>
              <li>Copia auténtica del Registro Civil de Nacimiento, en caso de no estar inscrito.</li>
              <li>Certificado emitido por Ministerio de Salud y Protección Social o la entidad determinada por las normas vigentes.</li>
            </ul>
          </div>
        </div>
        <input type="checkbox" name="checkbox_3" <?= ($checkboxes_data['checkbox_3'] ?? false) ? 'checked' : '' ?>>
      </div>

      <div class="checkbox-item">
        <div class="checkbox-content">
          <strong>El cónyuge o compañero (a) permanente del contribuyente que se encuentre en situación de dependencia ya sea por ausencia de ingresos o ingresos menores el año anterior a 260 UVT o por dependencia originada en factores
físicos o psicológicos que sea certificado por el Instituto Nacional de Medicina Legal.</strong>
          <div class="requisitos">
            <ul>
              <li>Copia auténtica del Registro Civil de Matrimonio, en caso de no estar inscrito.</li>
              <li>Para compañero (a) permanente: Escritura pública de unión marital de hecho o declaración de convivencia ante notario, en caso de no estar inscrito.</li>
              <li>Certificación de Contador Público en la que conste la ausencia de ingresos o ingresos menores en el año a 10 salarios mínimos mensuales vigentes.</li>
              <li>Certificado emitido por el Instituto Nacional de Medicina Legal en caso de dependencia por factores físicos o psicológicos.</li>
            </ul>
          </div>
        </div>
        <input type="checkbox" name="checkbox_4" <?= ($checkboxes_data['checkbox_4'] ?? false) ? 'checked' : '' ?>>
      </div>

      <div class="checkbox-item">
        <div class="checkbox-content">
          <strong>Los padres y los hermanos del contribuyente que se encuentren en dependencia ya sea por ausencia de ingresos ó ingresos en el año anterior a 260 UVT por dependencia originada en factores físicos ó psicológicos que sea
certificado por el Instituto Nacional de Medicina Legal.</strong>
          <div class="requisitos">
            <ul>
              <li>Para el caso de los Padres: Copia auténtica del registro civil de nacimiento del trabajador.</li>
              <li>Para el caso de los Hermanos: Copia auténtica del registro civil de nacimiento del trabajador y de sus hermanos donde acrediten el parentesco.</li>
              <li>Certificación de Contador Público y copia de la Tarjeta Profesional en la que conste la ausencia de ingresos ó ingresos menores en el año anterior a 260 UVT.</li>
              <li>Certificado emitido por el Instituto Nacional de Medicina Legal en caso de dependencia por factores físicos ó psicológicos.</li>
            </ul>
          </div>
        </div>
        <input type="checkbox" name="checkbox_5" <?= ($checkboxes_data['checkbox_5'] ?? false) ? 'checked' : '' ?>>
      </div>

      <div class="declaration">DECLARACIÓN JURAMENTADA: </br></br>DECLARO BAJO LA GRAVEDAD DE JURAMENTO QUE LA ANTERIOR INFORMACIÓN ES VERÍDICA Y PODRÁ SER COMPROBADA POR LA ENTIDAD CUANDO LO CONSIDERE CONVENIENTE. DECLARO QUE ES CIERTO Y VERDADERO QUE MIS BENEFICIARIOS RELACIONADOS EN ESTE FORMATO DEPENDEN ECÓMICAMENTE DE MÍ</div>
            </br>
      <div class="signature-line"></div>
      <div style="text-align:center;font-weight:bold;margin-bottom:6px;">FIRMA DEL CONTRATISTA</div>

<!-- Botones: anterior (izq), guardar (centro), siguiente (der) -->
<div class="action-bar no-print">
  <div class="action-left">
    <button type="button" onclick="window.history.back()" class="btn-nav">← Anterior: Informe de actividades</button>
  </div>

  <div class="action-center">
    <button type="button" onclick="window.print()" class="btn-print">🖨️ Guardar como PDF</button>
  </div>

  <div class="action-right">
    <a href="CalidadTributaria.php" class="btn-nav">Siguiente: Certificación calidad tributaria del contratista →</a>
  </div>
</div>

    </form>
  </div>
 </div> <!-- cierre form-border-container -->

<script>
(function(){
  const pageFrame = document.getElementById('pageFrame');

  function mmToPx(mm) { return (mm / 25.4) * 96; }

  function beforePrintHandler() {
    const pageWidthMM = 210;
    const pageHeightMM = 297;
    const pageMarginMM = 6;
    const printableW = mmToPx(pageWidthMM - 2 * pageMarginMM);
    const printableH = mmToPx(pageHeightMM - 2 * pageMarginMM);

    // Restaurar estilos previos por si quedaron
    pageFrame.style.transform = '';
    pageFrame.style.transformOrigin = '';
    pageFrame.style.maxWidth = '';
    pageFrame.style.width = '';
    pageFrame.style.marginLeft = '';
    pageFrame.style.marginRight = '';
    pageFrame.style.overflow = 'hidden';

    // Usar maxWidth en px (evita que el browser añada márgenes laterales inesperados)
    pageFrame.style.maxWidth = printableW + 'px';
    pageFrame.style.width = '100%';

    // Medir contenido (alto)
    // Forzamos reflow para obtener scrollHeight correcto
    const contentH = pageFrame.scrollHeight;

    // Calcular escala solo si excede la altura imprimible
    let scale = 1;
    if (contentH > printableH) {
      scale = printableH / contentH;
      scale = Math.max(scale, 0.45); // límite inferior razonable
    }

    if (scale < 1) {
      // Centramos la transformación horizontalmente y escalamos
      pageFrame.style.transformOrigin = 'top center';
      pageFrame.style.transform = 'scale(' + scale + ')';

      // Fijamos alturas del documento para que el motor de impresión no agregue otra página
      const visualHeight = Math.ceil(contentH * scale);
      document.documentElement.style.height = printableH + 'px';
      document.body.style.height = printableH + 'px';
      pageFrame.style.maxHeight = printableH + 'px';
      pageFrame.style.overflow = 'hidden';
    } else {
      // Si no escalamos, aseguramos que no haya alturas forzadas
      document.documentElement.style.height = '';
      document.body.style.height = '';
      pageFrame.style.maxHeight = '';
      pageFrame.style.overflow = '';
      pageFrame.style.transform = '';
    }

    // eliminar margen inferior que pudiera provocar salto de página
    pageFrame.style.marginBottom = '0';
  }

  function afterPrintHandler() {
    // Restaurar todo a su estado normal
    pageFrame.style.transform = '';
    pageFrame.style.transformOrigin = '';
    pageFrame.style.maxWidth = '';
    pageFrame.style.width = '';
    pageFrame.style.marginLeft = '';
    pageFrame.style.marginRight = '';
    pageFrame.style.maxHeight = '';
    pageFrame.style.overflow = '';
    pageFrame.style.marginBottom = '';

    document.documentElement.style.height = '';
    document.body.style.height = '';
  }

  if (window.matchMedia) {
    const mql = window.matchMedia('print');
    mql.addListener(function(m) {
      if (m.matches) beforePrintHandler(); else afterPrintHandler();
    });
  }
  window.addEventListener('beforeprint', beforePrintHandler);
  window.addEventListener('afterprint', afterPrintHandler);

  document.querySelectorAll('button[onclick*="window.print"]').forEach(btn=>{
    btn.addEventListener('click', function(){
      beforePrintHandler();
      // restaurar después de un tiempo prudente
      setTimeout(afterPrintHandler, 1800);
    });
  });
})();

// --- resto del script (validaciones/autoguardado) ---
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('dependientesForm');
    const indicator = document.getElementById('autoSaveIndicator');
    let saveTimeout;
    let isPageUnloading = false;

    function validarEdad(input) {
        const valor = input.value.trim().toUpperCase();
        if (valor === '') { input.classList.remove('error'); return true; }
        if (valor === 'N/A' || valor === 'NA') { input.value = 'N/A'; input.classList.remove('error'); return true; }
        const numero = parseInt(valor);
        if (!isNaN(numero) && numero >= 0 && numero <= 120) { input.classList.remove('error'); return true; }
        input.classList.add('error'); return false;
    }

    function validarIngresos(input) {
        const valor = input.value.trim();
        if (valor === '') { input.classList.remove('error'); return true; }
        if (valor.toUpperCase() === 'N/A' || valor.toUpperCase() === 'NA') { input.value = 'N/A'; input.classList.remove('error'); return true; }
        const numero = valor.replace(/\./g, '').replace(/,/g, '.');
        if (!isNaN(parseFloat(numero)) && isFinite(numero)) {
            const partes = numero.split('.');
            partes[0] = partes[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.');
            input.value = partes.join(',');
            input.classList.remove('error');
            return true;
        }
        input.classList.add('error'); return false;
    }

    function guardarDatos() {
        if (isPageUnloading) return;
        const fd = new FormData(form);
        fd.append('ajax_save','1');
        fetch(window.location.href, { method:'POST', body: fd })
        .then(r=>r.json()).then(data=>{
            if (data.status === 'success') {
                indicator.classList.add('show');
                setTimeout(()=>indicator.classList.remove('show'),1200);
            }
        }).catch(e=>console.error(e));
    }

    document.querySelectorAll('.edad-input').forEach(input=>{
        input.addEventListener('input', function() {
            this.value = this.value.replace(/[^0-9NAna\/]/g, '');
            validarEdad(this);
            clearTimeout(saveTimeout);
            saveTimeout = setTimeout(guardarDatos, 900);
        });
        input.addEventListener('blur', function(){ validarEdad(this); });
    });

    document.querySelectorAll('.ingresos-input').forEach(input=>{
        input.addEventListener('input', function() {
            this.value = this.value.replace(/[^0-9.,NAna\/]/g, '');
            clearTimeout(saveTimeout);
            saveTimeout = setTimeout(guardarDatos, 900);
        });
        input.addEventListener('blur', function(){ validarIngresos(this); });
    });

    document.querySelectorAll('input[type="text"]:not(.edad-input):not(.ingresos-input)').forEach(input=>{
        input.addEventListener('input', function(){ clearTimeout(saveTimeout); saveTimeout = setTimeout(guardarDatos, 900); });
    });

    document.querySelectorAll('input[type="checkbox"]').forEach(cb=>{
        cb.addEventListener('change', function(){ clearTimeout(saveTimeout); saveTimeout = setTimeout(guardarDatos, 600); });
    });

    window.addEventListener('beforeunload', function(){
        isPageUnloading = true;
        const fd = new FormData(form); fd.append('ajax_save','1');
        if (navigator.sendBeacon) navigator.sendBeacon(window.location.href, fd);
        else {
            const xhr = new XMLHttpRequest();
            xhr.open('POST', window.location.href, false);
            xhr.send(fd);
        }
    });
});
</script>
</body>
</html>
