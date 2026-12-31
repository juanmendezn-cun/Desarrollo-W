<?php
declare(strict_types=1);
session_start();
require 'config.php';

// 1) Recuperar de la sesión el contrato y el número de pago recién procesados
// Nuevo: leemos la pareja contrato/pago que acabamos de procesar
if (!isset($_SESSION['current_contrato'], $_SESSION['current_pago'])) {
    header('Location: contratos.php');
    exit;
}
$contrato   = $_SESSION['current_contrato'];
$pagoNumero = $_SESSION['current_pago'];

function monthName(string $num): string
{
    static $meses = [
        '01' => 'Enero',
        '02' => 'Febrero',
        '03' => 'Marzo',
        '04' => 'Abril',
        '05' => 'Mayo',
        '06' => 'Junio',
        '07' => 'Julio',
        '08' => 'Agosto',
        '09' => 'Septiembre',
        '10' => 'Octubre',
        '11' => 'Noviembre',
        '12' => 'Diciembre',
    ];
    // Por si acaso llega un valor inválido:
    return $meses[$num] ?? $num;
}


// 2) Traer datos generales del contrato
$stmtC = $pdo->prepare(
    "SELECT Contrato, Identificacion_Contratista, Nombre_Contratista, 
            Fecha_Inicio_Contrato, Fecha_Final_Contrato, Valor_Mensual,
            Area, Tipo_Contrato, Objeto_Contrato, Banco, TIPO_CUENTA_BANCARIA, Numero_Cuenta_Bancaria,
            Inicio_Suspension, Final_Suspension, Direccion_Residencia, Telefono, Riesgo_ARL
       FROM contratos 
      WHERE Contrato = ?"
);
$stmtC->execute([$contrato]);
$C = $stmtC->fetch(PDO::FETCH_ASSOC);
if (!$C) {
    die("Contrato no encontrado.");
}

// 3) Traer datos de la entrada de cobro para este pago
$stmtD = $pdo->prepare(
    "SELECT FechaElab, FechaInicio, FechaFin, ValorPorCobrar,
            PagoNumero, TotalPagos,
            Planilla1Num, Planilla1Fecha, Planilla1Periodo,
            Planilla2Num, Planilla2Fecha, Planilla2Periodo
       FROM cuentas_cobro_datos_entrada
      WHERE Contrato = ? AND PagoNumero = ?"
);
$stmtD->execute([$contrato, $pagoNumero]);
$D = $stmtD->fetch(PDO::FETCH_ASSOC);
if (!$D) {
    die("No existe registro de cobro para pago #$pagoNumero.");
}

// Después: meses en español
/**
 * Formatea una fecha “2025-07-30” como “30 de julio de 2025” sin errores de zona.
 */
function fmtDateLong(string $d): string
{
    // 1) Creamos el objeto Fecha sólo con Y-m-d en zona de Bogotá
    $dt = DateTime::createFromFormat(
        'Y-m-d', 
        $d, 
        new DateTimeZone('America/Bogota')
    );
    if (! $dt) {
        return $d;
    }
    // 2) Formateamos en español
    static $meses = [
        '01'=>'enero','02'=>'febrero','03'=>'marzo','04'=>'abril',
        '05'=>'mayo','06'=>'junio','07'=>'julio','08'=>'agosto',
        '09'=>'septiembre','10'=>'octubre','11'=>'noviembre','12'=>'diciembre',
    ];
    $dia  = $dt->format('j');
    $mes  = $dt->format('m');
    $anio = $dt->format('Y');
    return sprintf("%d de %s de %d", $dia, $meses[$mes], $anio);
}


?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Cuenta de Cobro <?= htmlspecialchars($contrato) ?></title>
  <style>
    .action-bar {
  display: flex;
  align-items: center;        /* centra verticalmente */
  justify-content: space-between; /* pone un control a cada extremo y el botón en medio */
  margin: 2em 0;
}

.btn-nav, .btn-print {
  font-size: 1.1em;            /* agranda un poco el texto */
  text-decoration: none;
  color: #0066cc;
}
    @media print {
  .no-print {
    display: none !important;
            }
                }
    body {
      font-family: "Garamond", serif;
      font-size: 10pt;
      margin: 2cm 1.5cm;
      line-height: 1.3;
    }
    h1, h2, h3 + p {
      text-align: center;
      margin: 0;
    }
    .small {
      font-size: 10pt;
    }
    .section {
      margin: 1em 0;
    }
    .line {
      display: inline-block;
      border-bottom: 1px solid #000;
      vertical-align: bottom;
      margin: 0 .2em;
    }
    .wide { width: 200px; }
    .mid  { width: 120px; }
    .short{ width: 60px; }
    .label {
      display: inline-block;
      width: 100px;
      white-space: nowrap;
    }
    .footer {
      margin-top: 2em;
      font-size: 10pt;
    }
    .spacer-small { 
      margin-top: 0.5em; 
    }
    .spacer-medium { 
    margin-top: 1em; 
    }
    .spacer-large {
    margin-top: 2em; 
    }
    .spacer-hor-small { 
    margin-right: 0.5em; 
    }
    .spacer-hor-medium { 
    margin-right: 1em;
    }
    .spacer-hor-large {
    margin-right: 2em; 
    }
    .spacer-hor {
    margin-right: 10em; 
    }
    .value {
    display: inline-block;
    margin-left: 2em;   /* empuja el valor hacia la derecha */
    }
    .underline {
    display: inline-block;   /* o inline */
    border-bottom: 1px solid #000;
    padding-bottom: 2px;     /* separación entre texto y línea */
    }
    .main-header {
    text-align: center;
    margin-bottom: 2em;
    }
    </style>
</head>
<body>

 <div class="main-header"><p>Documento de Cobro de Servicios prestados  por personas naturales no comerciantes inscritas en el regimen simplificado
(Art 3 decreto 522 de 2003) y Certificación de cumplimiento de requisitos  de acuerdo con lo establecido en el parágrafo primero del Artículo 4 del Decreto 2271 de 2009, en el artículo 50 de la Ley 789 de 2002, en la Ley 828 de 2003 y ley 1819 de 2016.</p></div>
  <div>
    <span class="label spacer-large spacer-hor-medium">Ciudad y fecha:</span>
    <span class="spacer-hor-large">Bogotá D.C.</span>
    <span class="spacer-hor-small"><?= fmtDateLong($D['FechaElab']) ?></span>
    <span class="label spacer-hor-small ">Documento No.:</span>
    <span class="line short spacer-hor-large label"><?= htmlspecialchars($C['Identificacion_Contratista']) ?></span>
  </div>
  </br>
  <div>
    <span class="spacer-hor-small">Yo,</span>
    <span class="underline spacer-hor-small"><?= htmlspecialchars($C['Nombre_Contratista']) ?></span>,
    identificado como aparece al pie de mi firma, me permito manifestar bajo la gravedad del juramento que de conformidad con los art. 383, 388 y  330  del Estatuto Tributario  mis ingresos se encuentran clasificados de acuerdo con la determinación cedular informada.
  </div>

  <h3 class="spacer-medium" style="margin-bottom: 0.2em; text-align: center;">EL FONDO DE DESARROLLO LOCAL DE SUBA</h3>
  <p style="text-align: center; margin-top: 0;">NIT 899.999.061-9</br>Dirección: Calle 146C Bis # 90 - 57 • Teléfono (601) 382 06 60</p>

  <div class="section">
    <h3 class="spacer-medium" style="margin-bottom: 0.2em; text-align: center;">DEBE A:</h3>
    <span class="underline spacer-hor-small"><?= htmlspecialchars($C['Nombre_Contratista']) ?></span>,
    identificado con cédula de ciudadanía
    <span class="underline"><?= htmlspecialchars($C['Identificacion_Contratista']) ?></span>
  </div>

  <div class="field">
    <span class="label">Por concepto:</span>&nbsp;&nbsp;
    <span class="content"><?= htmlspecialchars($C['Objeto_Contrato']) ?></span>
  </div>

  <div class="section">
    <span class="label">Período:</span>
    <span class="line wide" style="text-align: center;"><?= fmtDateLong($D['FechaInicio']) ?></span>&nbsp;&nbsp;
    a&nbsp;&nbsp;
    <span class="line wide" style="text-align: center;"><?= fmtDateLong($D['FechaFin']) ?></span>
  </div>

  <div class="section">
    <span class="label" style="margin-right: 2em;">Fecha de suspensión:</span>
    <span class="line wide" style="text-align: center;">
      <?= $C['Inicio_Suspension'] ? fmtDateLong($C['Inicio_Suspension']) : 'N/A' ?>
    </span>
    a
    <span class="line wide" style="text-align: center;">
      <?= $C['Final_Suspension'] ? fmtDateLong($C['Final_Suspension']) : 'N/A' ?>
    </span>
  </div>

  <div class="section">
    La suma de:&nbsp;&nbsp;
    <span class="underline" style="text-align: center; width: 80%;">
      $ <?= number_format((float)$D['ValorPorCobrar'], 0, ',', '.') ?>
    </span>
  </div>

  <div class="section">
    <span class="label">No. Contrato:</span>
    <span class="underline spacer-hor-large"><?= htmlspecialchars($C['Contrato']) ?></span>
    <span class="label">Tipo contrato:</span>
    <span class="underline"><?= htmlspecialchars($C['Tipo_Contrato']) ?></span>
  </div>

  <div class="section">
    <span class="label" style="margin-right: 5em">Planillas pago seguridad social:</span>
    <span class="line wide" style="text-align: center;"><?= htmlspecialchars($D['Planilla1Num']) ?></span> --
    <span class="line wide" style="text-align: center;"><?= htmlspecialchars($D['Planilla2Num'] ?? 'N/A') ?></span>
  </div>

  <div class="section">
    <span class="label">Periodo de pago:</span>
    <span class="line mid" style="text-align: center;"><?= monthName($D['Planilla1Periodo']) ?></span>
    <span class="label" style="text-align: center;">Riesgo ARL:</span><span class="line short" style="text-align: center;"><?= htmlspecialchars($C['Riesgo_ARL']) ?></span>--
    <span class="line wide" style="text-align: center;"><?= monthName($D['Planilla2Periodo'] ?? 'N/A') ?></span>
  </div>

  <div class="section">
    <span class="label">Fecha de pago:</span>
    <span class="line wide" style="text-align: center;"><?= fmtDateLong($D['Planilla1Fecha']) ?></span> --
    <span class="line wide" style="text-align: center;"><?= $D['Planilla2Fecha'] ? fmtDateLong($D['Planilla2Fecha']) : 'N/A' ?></span>
  </div>

  <div class="section">
    <span class="label" style="margin-right: 1em">Favor consignar en:</span>
    <span class="line wide spacer-hor-medium" style="text-align: center;"><?= htmlspecialchars($C['Banco']) ?></span>
    Cuenta. <span class="underline spacer-hor-medium"><?= htmlspecialchars($C['TIPO_CUENTA_BANCARIA'] ?? 'N/A') ?></span>
    No. <span class="underline"><?= htmlspecialchars($C['Numero_Cuenta_Bancaria']) ?></span>
  </div>

  <div class="section">
    <span class="label" style="margin-right: 3.5em;">Ingreso base de cotización:</span>
    <span class="line wide" style="text-align: center; margin-right: 1.5em;">
      $ <?= number_format((float)$D['ValorPorCobrar'] * 0.4, 0, ',', '.') ?>
    </span>
    Pago:<span class="line short" style="text-align: center; margin-right: 1.5em;"><?= htmlspecialchars($D['PagoNumero']) ?></span> 
    de &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<span class="line short" style="text-align: center;"><?= htmlspecialchars($D['TotalPagos']) ?></span>
  </div>

  <div class="footer main-header">
    <p>Conozco  la  responsabilidad  que  implica  jurar  en  falso  de  conformidad  con  el  Código  Penal  y  Certifico  bajo  la  gravedad  del juramento  que  los  documentos  soportes  del  pago  de  aportes  obligatorios  al  sistema  de  seguridad  social  en  salud  y  ARL, corresponde   a   los   ingresos   provenientes   del   contrato   de   prestación   de   servicios     celebrado   con   EL   FONDO   DE DESARROLLO  LOCAL  DE  SUBA  materia  del  pago  sujeto  a  retención.    De  igual  manera  certifico  que  todo  lo  declarado anteriormente es verdadero y se puede comprobar en cualquier momento para lo cual otorgo las autorizaciones correspondientes.</p>
    <p><strong>Dirección:</strong> <span class="line wide" style="text-align: center; margin-right: 4em;"><?= htmlspecialchars($C['Direccion_Residencia']) ?></span>
       <strong>Teléfono:</strong> <span class="line wide" style="text-align: center;"><?= htmlspecialchars($C['Telefono']) ?></span>
    </p>
  </div>
<div class="action-bar no-print">
  <a button onclick="window.history.back()" class="btn-nav">← Anterior: Contratos</a>
  <button onclick="window.print()" class="btn-print">🖨️ Guardar como PDF</button>
  <a href="certificacion_cumplimiento.php" class="btn-nav">Siguiente: Certificación de Cumplimiento →</a>
</div>
</body>
</html>