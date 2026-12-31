<?php
declare(strict_types=1);
session_start();
require 'config.php';

if (! isset($_SESSION['current_contrato'], $_SESSION['current_pago'])) {
    // Si no están, redirige de nuevo al paso 1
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
            Fecha_Inicio_Contrato, Fecha_Final_Contrato, Valor_Mensual, Valor_Total_Contrato,
            Area, Tipo_Contrato, Objeto_Contrato, Banco, TIPO_CUENTA_BANCARIA, Numero_Cuenta_Bancaria,
            Inicio_Suspension, Final_Suspension, Direccion_Residencia, Telefono, Riesgo_ARL, Duracion_Contrato,
            Rubro_Presupuestal, Prorroga_Mes1, Adicion1, Periodo_Suspension, Apoyo_Supervision, Cargo_Apoyo_Supervision, Ciudad_Cedula_Apoyo_Supervision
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
  <title>Certificación de Cumplimiento</title>
  <style>
    /* Contenedor de cabecera */
    header {
      text-align: center;
      margin-bottom: 1em; /* separa el logo del resto */
    }
    header img {
      max-width: 200px;   /* ancho máximo */
      height: auto;       /* conserva proporción */
    }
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
      font-size: 9pt;
      margin: 1cm 1.5cm;
      line-height: 1.3;
      zoom: 0.9;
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
      .signatures {
    display: flex;
    justify-content: space-between;
    margin: 3em 0;
  }
  .sig-block {
    width: 45%;               /* ajusta ancho de cada bloque */
    text-align: center;
  }
  .sig-line {
    border-bottom: 1px solid #000;
    margin-bottom: 0.3em;
    display: block;
    width: 100%;
    height: 0;
  }
  .sig-caption {
    font-style: Garamond;
    font-size: 0.9em;
    margin-bottom: 1em;
  }
  .sig-cc span {
    display: inline-block;
    border-bottom: 1px solid #000;
    width: 6em;              /* ancho de la línea para el número */
    margin: 0 .3em;
  }
  .sig-cc .de {
    margin-left: 1em;
    width: auto;
    border: none;
  }
  footer.footer {
  display: flex;
  justify-content: space-between; /* separa ambos bloques */
  padding: 1em 0;
  font-size: 9pt;
  line-height: 1.2;
}

.footer-left,
.footer-right {
  width: 45%;             /* ocupa 45% cada uno, con 10% de espacio entre */
}

/* Si quieres que el texto derecho se alinee a la derecha */
.footer-right {
  text-align: right;
}
</style>
</head>
<body>
  <header>
    <img src="assets/img/\LogoAlcaldiaMayor.png" alt="LogoAlcaldiaMayor">
  </header>

  <!-- 2) Resto del formulario -->
  <h2 style="text-align: center;">ALCALDÍA LOCAL DE SUBA</h2>
  <h3 style="text-align: center;">CERTIFICACIÓN DE CUMPLIMIENTO (Persona Natural)</h3></br>
  <span style="text-align: center;">Teniendo en cuenta el informe presentado por el contratista</span>
  <span class="line" style="text-align: center;"><?= htmlspecialchars($C['Nombre_Contratista']) ?></span>,&nbsp;
  <div>sobre las actividades desarrolladas para dar cumplimiento a los términos contratados y los resultados obtenidos, una vez realizada la revisión del informe, se autoriza el pago correspondiente al periodo comprendido entre: </div>
  <div class="section">
  <span class="label">Período:</span>
  <span class="line wide" style="text-align: center;"><?= fmtDateLong($D['FechaInicio']) ?></span>&nbsp;&nbsp;
  a&nbsp;&nbsp;
  <span class="line wide" style="text-align: center;"><?= fmtDateLong($D['FechaFin']) ?></span>
  </div> 
  <div class="section">
    <span class="label spacer-hor-large">No. Contrato:</span>
    <span class="wide spacer-hor-large"><?= htmlspecialchars($C['Contrato']) ?></span></br>
    <span class="label spacer-hor-large">Tipo contrato:</span>
    <span class="wide"><?= htmlspecialchars($C['Tipo_Contrato']) ?></span></br>
    <span class="label spacer-hor-large">Contratista:</span>
    <span class="wide"><?= htmlspecialchars($C['Nombre_Contratista']) ?></span></br>
    <span class="label spacer-hor-large">Cedula o NIT:</span>
    <span class="wide"><?= htmlspecialchars($C['Identificacion_Contratista']) ?></span></br>
    <span class="label spacer-hor-large">Objeto:</span>
    <span class="wide"><?= htmlspecialchars($C['Objeto_Contrato']) ?></span></br></br>
  </div>
  <div class="section">
    <span class="label spacer-hor-large">Plazo del contrato:</span>
    <span class="wide" style="margin-right: 25em;"><?= htmlspecialchars($C['Duracion_Contrato']) ?></span>
    <span class="label">Rubro presupuestal:</span>
    <span class="wide"><?= htmlspecialchars($C['Rubro_Presupuestal']) ?></span></br>
    <span class="label spacer-hor-large">Fecha iniciación:</span>
    <span style="text-align: center;"><?= fmtDateLong($C['Fecha_Inicio_Contrato']) ?></span></br>
    <span class="label spacer-hor-large">Fecha de terminación:</span>
    <span style="text-align: center;"><?= fmtDateLong($C['Fecha_Final_Contrato']) ?></span></br>
    <span class="label spacer-hor-large">Prórroga:</span>
    <span><?= htmlspecialchars($C['Prorroga_Mes1'] ?: 'N/A', ENT_QUOTES, 'UTF-8') ?></span></br>
    <span class="label spacer-hor-large">Valor inicial pactado:</span>
    <span class="wide" style="text-align: center; margin-right: 23em;"> $ <?= number_format((float)$C['Valor_Total_Contrato']) ?>
    </span>
    <span class="label">Pago N°:</span>
    <span><?= htmlspecialchars($D['PagoNumero']) ?></span></br>
    <span class="label spacer-hor-large">Valor adicional:</span>
    <span>$ <?= number_format((float)($C['Adicion1'] ?? 0), 0) ?></span></br>
    <span class="label spacer-hor-large">La suma de:</span><span>$ <?= number_format((float)$D['ValorPorCobrar'], 0, ',', '.') ?></span></span></br>
    <span class="label spacer-hor-large">Suspensión (Inicio/Fin):</span>
    <span><?= htmlspecialchars($C['Periodo_Suspension'] ?: 'N/A', ENT_QUOTES, 'UTF-8') ?></span></br>
    <span class="label spacer-hor-large">Número de PIN:</span>
    <span class="wide" style="text-align: center; margin-right: 25em;"><?= htmlspecialchars($D['Planilla1Num']) ?></span>
    <span class="wide" style="text-align: center;"><?= htmlspecialchars($D['Planilla2Num'] ?? 'N/A') ?></span></br>
    <span class="label spacer-hor-large">Periodo cotizado:</span>
    <span class="wide" style="text-align: center; margin-right: 25em;"><?= monthName($D['Planilla1Periodo'] ?? 'N/A') ?></span>
    <span class="wide" style="text-align: center;"><?= monthName($D['Planilla2Periodo'] ?? 'N/A') ?></span>
 </div>
  <div class="section">
  <span class="wide" style="text-align: center;">El apoyo a la supervisión verificó el cumplimiento del pago de los aportes parafiscales relativos a SENA, ICBF, Cajas de  Compensación Familiar, cuando corresponda y ARL y al Sistema de Seguridad Social Integral por parte del contratista, de  conformidad con el Parágrafo 1 del Art.23 la Ley 1150 de 2007 y Artículo 244 de la Ley 1955 de 2019, en la plataforma através del siguiente link https://www.adres.gov.co/eps/regimen-contributivo/Paginas/afiliados-compensados.aspx, al igual que con el  operador de pago correspondiente como mi planilla, soi, aportes en línea, etc. En consecuencia el supervisor certifica su cumplimiento.</span>&nbsp;&nbsp;
  </div> 
  <div class="section">
  <span class="label" style="margin-right: 3em;">En constancia se firma el:</span>
    <span class="wide" style="text-align: center;"><?= fmtDateLong($D['FechaElab']) ?></span></br></br>
  </div> 
<div class="signatures">
  <div class="sig-block">
    <span class="label">Apoyo a la supervisión,</span>
    <span class="sig-line" style="margin-top:2cm;"></span>
    <span class="sig-caption" style="font-weight: bold;"><?= htmlspecialchars($C['Apoyo_Supervision'] ?: 'N/A', ENT_QUOTES, 'UTF-8') ?></span></br>
    <span><?= htmlspecialchars($C['Cargo_Apoyo_Supervision'] ?: 'N/A', ENT_QUOTES, 'UTF-8') ?></span></br>
    <span><?= htmlspecialchars($C['Ciudad_Cedula_Apoyo_Supervision'] ?: 'N/A', ENT_QUOTES, 'UTF-8') ?></span>
  </div>
  <div class="sig-block">
    <span class="label">Supervisor,</span>
    <span class="sig-line" style="margin-top:2cm;"></span>
    <span class="sig-caption" style="font-weight: bold;">CESAR SALAMANCA ROJAS</span></br>
    <span class="sig-caption">ALCALDE LOCAL DE SUBA</span></br>
    <span>C.C. No. 80.075.201 de Bogotá D.C.<span>
  </div>
</div>
<footer class="footer">
  <div class="footer-left">
    Calle 146C Bis N°. 90 - 57<br>
    Teléfono (601) 382 06 60<br>
    Información Línea 195 Bogotá D.C. - Colombia<br>
    Página web: <a href="https://www.gobiernobogota.gov.co" class="enlace-footer">www.gobiernobogota.gov.co</a>
  </div>
  <div class="footer-right">
    GCO-GCI-F149<br>
    Versión: 01<br>
    Vigencia: 21 de octubre de 2019<br>
    Caso HOLA 75721<br>
    Página 1 de 1
  </div>
</footer>
<div class="action-bar no-print">
  <a button onclick="window.history.back()" class="btn-nav">← Anterior: Cuenta de cobro</a>
  <button onclick="window.print()" class="btn-print">🖨️ Guardar como PDF</button>
  <a href="informe_actividades.php" class="btn-nav">Siguiente: Informe de actividades →</a>
</div>
</body>
</html>

