<?php
declare(strict_types=1);
session_start();
require 'config.php'; // asume que $pdo está definido

// DEBUG (elimina en producción)
// ini_set('display_errors', '1');
// ini_set('display_startup_errors', '1');
// error_reporting(E_ALL);

// 1) Validar sesión
if (!isset($_SESSION['current_contrato'], $_SESSION['current_pago'])) {
    header('Location: contratos.php');
    exit;
}
$contrato   = (string) $_SESSION['current_contrato'];
$pagoNumero = (string) $_SESSION['current_pago'];

// 2) Procesar guardado de actividades
$mensajeGuardado = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_actividades'])) {
    $pdo->beginTransaction();
    try {
        // Esperamos arrays: actividad[numOb], producto[numOb], medio[numOb]
        foreach ($_POST['actividad'] as $numOb => $actividad) {
            $numOb = (int)$numOb;
            $actividad = trim((string)$actividad);
            $producto  = trim((string)($_POST['producto'][$numOb] ?? ''));
            $medio     = trim((string)($_POST['medio'][$numOb] ?? ''));

            $stmtCheck = $pdo->prepare("
                SELECT id FROM actividades
                WHERE contrato = ? AND numero_pago = ? AND numero_obligacion = ?
            ");
            $stmtCheck->execute([$contrato, $pagoNumero, $numOb]);
            $existe = $stmtCheck->fetchColumn();

            if ($existe) {
                $stmtUpdate = $pdo->prepare("
                    UPDATE actividades
                    SET actividad = ?, producto = ?, medio_verificacion = ?, fecha_actualizacion = CURRENT_TIMESTAMP
                    WHERE id = ?
                ");
                $stmtUpdate->execute([$actividad, $producto, $medio, $existe]);
            } else {
                $stmtInsert = $pdo->prepare("
                    INSERT INTO actividades (contrato, numero_pago, numero_obligacion, actividad, producto, medio_verificacion)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $stmtInsert->execute([$contrato, $pagoNumero, $numOb, $actividad, $producto, $medio]);
            }
        }
        $pdo->commit();
        $mensajeGuardado = 'Actividades guardadas correctamente.';
    } catch (Throwable $e) {
        $pdo->rollBack();
        $mensajeGuardado = 'Error al guardar actividades: ' . $e->getMessage();
    }
}

// 3) Traer datos contrato y pago
$stmtC = $pdo->prepare("
  SELECT Contrato, Fecha_Inicio_Contrato, Fecha_Final_Contrato, 
         Tipo_Contrato, Valor_Total_Contrato, Identificacion_Contratista,
         Nombre_Contratista, Duracion_Contrato, Rubro_Presupuestal,
         Prorroga_Mes1, Adicion1, Periodo_Suspension, Objeto_Contrato,Eps, Arl, Pension,
         Apoyo_Supervision, Ciudad_Cedula_Apoyo_Supervision
    FROM contratos
   WHERE Contrato = ?
");
$stmtC->execute([$contrato]);
$C = $stmtC->fetch(PDO::FETCH_ASSOC);

$stmtD = $pdo->prepare("
  SELECT FechaElab, FechaInicio, FechaFin, ValorPorCobrar
    FROM cuentas_cobro_datos_entrada
   WHERE Contrato = ? AND PagoNumero = ?
");
$stmtD->execute([$contrato, $pagoNumero]);
$D = $stmtD->fetch(PDO::FETCH_ASSOC);

// 4) Traer obligaciones
$stmtO = $pdo->prepare("SELECT * FROM obligaciones WHERE CONTRATO_OB = ?");
$stmtO->execute([$contrato]);
$obligacionesData = $stmtO->fetch(PDO::FETCH_ASSOC);

// Construir lista de obligaciones (las no vacías)
$obligacionesActivas = [];
if ($obligacionesData) {
    for ($i = 1; $i <= 20; $i++) {
        $campo = "OBLIGACIONESPECIFICA{$i}";
        if (!empty(trim((string)($obligacionesData[$campo] ?? '')))) {
            $obligacionesActivas[$i] = $obligacionesData[$campo];
        }
    }
}

// 5) Cargar actividades ya guardadas (si las hay)
$actividadesExistentes = [];
if (!empty($obligacionesActivas)) {
    $nums = array_keys($obligacionesActivas);
    $placeholders = implode(',', array_fill(0, count($nums), '?'));
    $params = array_merge([$contrato, $pagoNumero], $nums);
    $sql = "SELECT numero_obligacion, actividad, producto, medio_verificacion
            FROM actividades
            WHERE contrato = ? AND numero_pago = ? AND numero_obligacion IN ($placeholders)";
    $stmtA = $pdo->prepare($sql);
    $stmtA->execute($params);
    foreach ($stmtA->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $actividadesExistentes[(int)$row['numero_obligacion']] = $row;
    }
}

// 6) Helper formato fecha
function fmtDate(string $d = ''): string {
    if ($d === '' || $d === null) return '';
    $dt = DateTime::createFromFormat('Y-m-d', $d, new DateTimeZone('America/Bogota'));
    static $meses = [
      '01'=>'enero','02'=>'febrero','03'=>'marzo','04'=>'abril',
      '05'=>'mayo','06'=>'junio','07'=>'julio','08'=>'agosto',
      '09'=>'septiembre','10'=>'octubre','11'=>'noviembre','12'=>'diciembre',
    ];
    if (!$dt) return $d;
    return $dt->format('j') . ' de ' . $meses[$dt->format('m')] . ' de ' . $dt->format('Y');
}
function formatCedulaDots(string $raw): string {
    // quitar todo lo que no sea dígito
    $digits = preg_replace('/\D+/', '', $raw);
    if ($digits === '') return $raw; // si no hay dígitos, devolver original
    // insertar puntos cada 3 dígitos (no descarta ceros a la izquierda)
    return preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $digits);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Informe Mensual de Actividades No. <?= htmlspecialchars($pagoNumero, ENT_QUOTES, 'UTF-8') ?></title>
<style>
/* TODO EL DOCUMENTO EN ORIENTACIÓN HORIZONTAL - VERSIÓN OPTIMIZADA */
@page {
  size: A4 landscape;
  margin: 2.5cm 1.2cm 1.2cm 1.2cm; /* OPTIMIZADO: Reducido de 2.2cm 1.5cm 1.5cm 1.5cm */
  
  @top-center {
    content: url('assets/img/LogoAlcaldiaMayor.png');
    margin-top: 0.3cm; /* OPTIMIZADO: Reducido de 0.3cm */
    margin-bottom: 0.3cm; /* OPTIMIZADO: Reducido de 0.4cm */
  }
  
  @bottom-right {
    content: "GCO-GCI-F110\A Versión: 06\A Vigencia: 17 de julio de 2019\A Página " counter(page) " de " counter(pages);
    font-size: 7pt; /* OPTIMIZADO: Reducido de 8pt */
    font-family: Arial, sans-serif;
    white-space: pre;
    text-align: right;
    color: #666;
  }
}

/* Reset básico OPTIMIZADO */
body {
  margin: 0;
  padding: 0;
  font-family: Arial, sans-serif;
  font-size: 9.5pt; /* OPTIMIZADO: Reducido de 10pt */
  line-height: 1.25; /* OPTIMIZADO: Reducido de 1.3 */
}

/* LOGO SOLO EN PANTALLA - se oculta en impresión porque ya está en @top-center */
.screen-logo {
  text-align: center;
  padding: 15px 0; /* OPTIMIZADO: Reducido de 20px 0 */
  border-bottom: 1px solid #ccc;
  margin-bottom: 15px; /* OPTIMIZADO: Reducido de 20px */
}

.screen-logo img {
  max-height: 55px; /* OPTIMIZADO: Reducido de 60px */
  width: auto;
}

@media print {
  .screen-logo {
    display: none; /* Se oculta en impresión porque el logo ya está en @top-center */
  }
}

/* CONTENEDOR PRINCIPAL - ASEGURAR FLUJO CORRECTO */
.main-content {
  margin: 0;
  padding: 0 12px;
  position: relative; /* CAMBIO: Posicionamiento relativo */
  overflow: visible; /* CAMBIO: Contenido visible */
}

/* TABLAS OPTIMIZADAS */
table {
  width: 100%;
  border-collapse: collapse;
  margin-bottom: 0.8em; /* OPTIMIZADO: Reducido de 1em */
}

th, td {
  border: 1px solid #000;
  padding: 3px 5px; /* OPTIMIZADO: Reducido de 4px 6px */
  vertical-align: top;
}

th {
  background: #eee;
  text-align: center;
  font-weight: bold;
  font-size: 9pt; /* OPTIMIZADO: Añadido para headers más compactos */
}

/* EVITAR CORTES DE PÁGINA EN ELEMENTOS CRÍTICOS */
.no-break {
  page-break-inside: avoid;
  margin-bottom: 0.6em; /* OPTIMIZADO: Reducido para elementos que usan esta clase */
}

/* HEADER DEL TÍTULO OPTIMIZADO */
.header-table {
  width: 100%;
  border-collapse: collapse;
  margin-bottom: 0.8em; /* OPTIMIZADO: Reducido de 1em */
}

.header-table th {
  border: 1px solid #000;
  background: #eee;
  padding: 6px; /* OPTIMIZADO: Reducido de 8px */
  text-align: center;
}

.title-cell {
  font-size: 1.1em; /* OPTIMIZADO: Reducido de 1.2em */
  font-weight: bold;
  line-height: 1.1; /* OPTIMIZADO: Reducido de 1.2 */
}

.title-cell .periodo {
  font-size: 0.8em; /* OPTIMIZADO: Reducido de 0.85em */
  font-weight: normal;
  display: block;
  margin-top: 0.2em; /* OPTIMIZADO: Reducido de 0.3em */
}

/* DATOS BÁSICOS OPTIMIZADOS */
.datos-basicos {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 1em;
    table-layout: fixed; /* ayuda al comportamiento predecible */
}
  .datos-basicos col { width: 25%; } /* 4 columnas iguales */
.datos-basicos th, .datos-basicos td {
    padding: 5px;
    font-size: 9pt;
    border: 1px solid #000;
    vertical-align: top;
    overflow-wrap: break-word; /* evita que una palabra muy larga rompa la celda */
    word-break: break-word;
}
.datos-basicos th { background:#eee; text-align:center; font-weight:bold; }

/* TABLA DE OBLIGACIONES OPTIMIZADA PARA HORIZONTAL */
.obligaciones-table {
  width: 100%;
  border-collapse: collapse;
  margin-bottom: 0.8em; /* OPTIMIZADO: Reducido de 1em */
}

.obligaciones-table thead th {
  background: #eee;
  font-weight: bold;
  text-align: center;
  padding: 10px 5px; /* OPTIMIZADO: Reducido de 12px 6px */
  font-size: 8.5pt; /* OPTIMIZADO: Reducido de 9pt */
  line-height: 1.1;
}

.obligaciones-table tbody tr {
  page-break-inside: avoid;
  break-inside: avoid;
  height: auto !important;
  min-height: 55px; /* OPTIMIZADO: Altura mínima reducida */
}

.obligaciones-table tbody td {
  padding: 5px 3px; /* OPTIMIZADO: Reducido de 6px 4px */
  font-size: 8.5pt; /* OPTIMIZADO: Reducido de 9pt */
  line-height: 1.2;
}

/* HEADER DE TABLA QUE SE REPITE EN CADA PÁGINA */
.obligaciones-table thead {
  display: table-header-group;
}

/* AJUSTE DEL ANCHO DE COLUMNAS APROVECHANDO EL ESPACIO HORIZONTAL */
.obligaciones-table th:nth-child(1) { width: 35%; }
.obligaciones-table th:nth-child(2) { width: 25%; }
.obligaciones-table th:nth-child(3) { width: 25%; }
.obligaciones-table th:nth-child(4) { width: 15%; }

/* TEXTAREAS EN LA TABLA OPTIMIZADAS */
.obligaciones-table textarea {
  width: 100%;
  box-sizing: border-box;
  font-family: inherit;
  font-size: 9pt; /* OPTIMIZADO: Reducido de 10pt */
  border: 1px solid #ccc;
  padding: 3px; /* OPTIMIZADO: Reducido de 4px */
  resize: vertical;
  min-height: 55px; /* OPTIMIZADO: Reducido de 60px */
  overflow: hidden; /* Oculta scrollbars para auto-resize */
  transition: height 0.2s ease; /* Transición suave */
  line-height: 1.2; /* OPTIMIZADO: Añadido para mejor aprovechamiento */
}

/* PARA EL BLOQUE DE FIRMAS */
.footer-signatures {
  display: flex;
  justify-content: space-between;
  margin-top: 1.5em; /* OPTIMIZADO: Reducido de 2em */
  page-break-inside: avoid;
}

.sig {
  width: 30%;
  text-align: center;
  font-size: 8pt; /* OPTIMIZADO: Reducido de 9pt */
}

.sig .line {
  border-bottom: 1px solid #000;
  margin: 1.2em 0 0.2em; /* OPTIMIZADO: Reducido de 1.5em 0 0.3em */
  display: block;
}

/* ESTILOS PARA LAS NUEVAS TABLAS */
.info-adicional-table {
  width: 100%;
  border-collapse: collapse;
  margin-bottom: 0.8em; /* OPTIMIZADO: Reducido de 1em */
}

.info-adicional-table th {
  border: 1px solid #000;
  padding: 5px; /* OPTIMIZADO: Reducido de 6px */
  text-align: center;
  font-weight: bold;
}

.info-adicional-table td {
  border: 1px solid #000;
  padding: 5px; /* OPTIMIZADO: Reducido de 6px */
  text-align: center;
  font-size: 8.5pt; /* OPTIMIZADO: Reducido de 9pt */
}

/* Colores específicos para los headers */
.header-azul-fuerte {
  background: #b3d9ff !important;
  color: #000 !important;
}

.header-azul-claro {
  background: #e6f3ff !important;
  color: #000 !important;
}

/* Inputs pequeños para nombres de campos BD */
.campo-bd-input {
  width: 120px;
  font-size: 7pt; /* OPTIMIZADO: Reducido de 8pt */
  border: 1px solid #ccc;
  padding: 2px;
  margin: 0;
}

/* CORRECCIÓN PARA EL CONTENEDOR DE INFO Y FIRMAS */
.info-firmas-container {
  margin-top: 1.2em;
  page-break-inside: avoid;
  max-height: none; /* CAMBIO: Eliminar max-height que estaba limitando */
  overflow: visible; /* CAMBIO: Asegurar que el contenido sea visible */
  position: relative; /* CAMBIO: Posicionamiento relativo para evitar conflictos */
  clear: both; /* CAMBIO: Limpiar flotantes previos */
}

/* Tabla de información adicional compacta OPTIMIZADA */
.info-adicional-compacta {
  width: 100%;
  border-collapse: collapse;
  margin-bottom: 0;
  border: 1px solid #000;
  table-layout: fixed;
  font-size: 7.5pt; /* OPTIMIZADO: Reducido de 8pt */
  position: relative; /* CAMBIO: Posicionamiento relativo */
  z-index: 1; /* CAMBIO: Z-index bajo para que no interfiera */
}

.info-adicional-compacta th {
  background: #b3d9ff;
  color: #000;
  font-weight: bold;
  border: 1px solid #000;
  padding: 3px; /* OPTIMIZADO: Reducido de 4px */
  text-align: center;
  vertical-align: middle;
  font-size: 7.5pt; /* OPTIMIZADO: Reducido de 8pt */
  line-height: 1.0; /* OPTIMIZADO: Reducido */
}

.info-adicional-compacta td {
  text-align: center;
  font-size: 7.5pt; /* OPTIMIZADO: Reducido de 8pt */
  border: 1px solid #000;
  padding: 3px; /* OPTIMIZADO: Reducido de 4px */
  vertical-align: middle;
  font-weight: bold;
  line-height: 1.0; /* OPTIMIZADO: Reducido */
}

/* ASEGURAR QUE LA TABLA DE FIRMAS NO TENGA POSITIONING ABSOLUTO */
.firmas-compacta {
  width: 100%;
  border-collapse: collapse;
  margin: 0;
  border: 1px solid #000;
  border-top: none;
  table-layout: fixed;
  font-size: 7.5pt;
  position: static; /* CAMBIO: Posicionamiento estático explícito */
  float: none; /* CAMBIO: Sin flotación */
  z-index: 1; /* CAMBIO: Z-index bajo para que no interfiera */
}

.firmas-compacta th {
  background: #b3d9ff;
  color: #000;
  font-weight: bold;
  border: 1px solid #000;
  padding: 3px; /* OPTIMIZADO: Reducido de 4px */
  text-align: center;
  font-size: 7.5pt; /* OPTIMIZADO: Reducido de 8pt */
  line-height: 1.0; /* OPTIMIZADO: Reducido */
}

.firmas-compacta td {
  padding: 5px; /* OPTIMIZADO: Reducido de 6px */
  border: 1px solid #000;
  vertical-align: top;
  font-size: 7.5pt; /* OPTIMIZADO: Reducido de 8pt */
  line-height: 1.1; /* OPTIMIZADO: Reducido */
}

/* CORRECCIÓN ESPECÍFICA PARA ELEMENTOS QUE PUEDEN CAUSAR SUPERPOSICIÓN */
.firmas-compacta tbody tr,
.firmas-compacta tbody td {
  position: static; /* CAMBIO: Posicionamiento estático */
  z-index: auto; /* CAMBIO: Z-index automático */
}

/* Celda de declaración más compacta OPTIMIZADA */
.declaracion-cell {
  width: 60%;
  min-height: 70px; /* OPTIMIZADO: Reducido de 75px */
}

.declaracion-contratista {
  min-height: 70px; /* OPTIMIZADO: Reducido de 75px */
  display: flex;
  flex-direction: column;
  justify-content: flex-start;
}

.declaracion-supervisor {
  min-height: 140px; /* OPTIMIZADO: Reducido de 150px */
  display: flex;
  flex-direction: column;
  justify-content: flex-start;
}

.declaracion-title {
  font-weight: bold;
  font-size: 7.5pt; /* OPTIMIZADO: Reducido de 8pt */
  margin-bottom: 3px; /* OPTIMIZADO: Reducido de 4px */
}

.declaracion-text {
  font-size: 6.5pt; /* OPTIMIZADO: Reducido de 7pt */
  line-height: 1.15; /* OPTIMIZADO: Reducido de 1.2 */
  text-align: justify;
}

/* Celdas de firma más compactas OPTIMIZADAS */
.firma-cell {
  width: 40%;
  padding: 0;
}

.firma-table-inner {
  width: 100%;
  height: 100%;
  border-collapse: collapse;
}

.firma-table-inner th {
  background: #e6f3ff;
  color: #000;
  font-weight: bold;
  padding: 3px; /* OPTIMIZADO: Reducido de 4px */
  text-align: center;
  border-bottom: 1px solid #000;
  font-size: 7.5pt; /* OPTIMIZADO: Reducido de 8pt */
  line-height: 1.0; /* OPTIMIZADO: Reducido */
}

.firma-table-inner td {
  padding: 3px; /* OPTIMIZADO: Reducido de 4px */
  vertical-align: bottom;
  height: 65px; /* OPTIMIZADO: Reducido de 70px */
}

.firma-nombre {
  font-weight: bold;
  margin-bottom: 1px; /* OPTIMIZADO: Reducido de 2px */
  font-size: 6.5pt; /* OPTIMIZADO: Reducido de 7pt */
}

.firma-cc {
  margin-bottom: 3px; /* OPTIMIZADO: Reducido de 4px */
  font-size: 5.5pt; /* OPTIMIZADO: Reducido de 6pt */
}

.firma-linea {
  height: 22px; /* OPTIMIZADO: Reducido de 25px */
  border-bottom: 1px solid #000;
  margin-bottom: 1px; /* OPTIMIZADO: Reducido de 2px */
  margin-top: 12px; /* OPTIMIZADO: Reducido de 15px */
}

.firma-texto {
  font-size: 5.5pt; /* OPTIMIZADO: Reducido de 6pt */
  margin-top: 0.5px;
  text-align: center;
}

/* SEPARADOR ENTRE SECCIONES */
.section-separator {
  height: 1em;
  clear: both;
  display: block;
  width: 100%;
}

/* ESTILOS PARA LA BARRA DE ACCIÓN - VERSIÓN CORREGIDA */
.action-bar {
  display: flex !important;
  justify-content: space-between !important;
  align-items: center !important;
  width: 100% !important;
  margin: 2em 0 !important;
  padding: 0 !important;
  min-height: 50px !important;
  max-height: 50px !important;
  height: 50px !important;
  background: transparent !important;
  border: none !important;
  box-sizing: border-box !important;
  position: relative !important;
  clear: both !important;
}

/* CONTENEDORES - ALTURA FIJA PARA ALINEACIÓN PERFECTA */
.action-bar .left,
.action-bar .center,
.action-bar .right {
  flex: 1 !important;
  display: flex !important;
  align-items: center !important;
  height: 50px !important;
  min-height: 50px !important;
  max-height: 50px !important;
  margin: 0 !important;
  padding: 0 !important;
  box-sizing: border-box !important;
  position: relative !important;
}

.action-bar .left {
  justify-content: flex-start !important;
}

.action-bar .center {
  justify-content: center !important;
}

.action-bar .right {
  justify-content: flex-end !important;
}

/* BOTONES CON ALTURA EXACTA Y ALINEACIÓN FORZADA */
.action-bar .btn-nav {
  background: transparent !important;
  color: #4a90e2 !important;
  border-color: transparent !important;
  text-decoration: none !important;
}

.action-bar .btn-nav:hover {
  background: rgba(74, 144, 226, 0.1) !important;
  color: #3875c7 !important;
  text-decoration: none !important;
  border-color: transparent !important;
}

/* ESTILOS ESPECÍFICOS PARA BOTÓN DE IMPRESIÓN - GRIS AZULADO */
.action-bar .btn-print {
  background: #6c7b8a !important;
  color: white !important;
  border-color: #6c7b8a !important;
  font-weight: 500 !important;
}

.action-bar .btn-print:hover {
  background: #5a6875 !important;
  border-color: #5a6875 !important;
  color: white !important;
}

/* ELIMINAR ESTILOS CONFLICTIVOS DE BOTÓN */
.action-bar button.btn-print {
  outline: none !important;
  appearance: none !important;
  -webkit-appearance: none !important;
  -moz-appearance: none !important;
}

.action-bar button.btn-print:focus {
  outline: 2px solid #80bdff !important;
  outline-offset: 2px !important;
}

/* ESTILOS ESPECÍFICOS PARA IMPRESIÓN OPTIMIZADOS */
/* REEMPLAZA LA SECCIÓN @media print DE TU CÓDIGO EXISTENTE CON ESTA VERSION CORREGIDA */

@media print {
  body {
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
  }
  
  /* OCULTAR ELEMENTOS NO IMPRIMIBLES */
  .no-print {
    display: none !important;
  }

  /* ASEGURAR QUE NO SE IMPRIMA LA BARRA DE ACCIÓN */
  .action-bar {
    display: none !important;
    position: absolute !important;
    top: -9999px !important;
    left: -9999px !important;
  }
  
  /* ASEGURAR QUE LAS TABLAS TENGAN EL COMPORTAMIENTO CORRECTO EN IMPRESIÓN */
  .info-firmas-container {
    page-break-inside: avoid;
    break-inside: avoid;
    position: static;
    max-height: none;
    overflow: visible;
  }
  
  /* OPTIMIZACIONES ADICIONALES PARA IMPRESIÓN */
  .header-table {
    margin-bottom: 0.6em;
  }
  
  .datos-basicos {
    margin-bottom: 1.2em;
  }
  
  /* TABLA DE OBLIGACIONES CON CORRECCIÓN DE BORDES */
  .obligaciones-table {
    margin-bottom: 0.8em;
    page-break-before: auto;
    
    /* CAMBIO CRÍTICO: usar border-collapse separate */
    border-collapse: separate !important;
    border-spacing: 0 !important;
    
    table-layout: fixed !important;
    width: 100% !important;
    
    /* CONFIGURACIÓN PARA BORDES CONTINUOS */
    box-decoration-break: clone;
    -webkit-box-decoration-break: clone;
  }

  /* HEADERS - MANTENER ANCHOS FIJOS */
  .obligaciones-table thead th:nth-child(1) { 
    width: 35% !important; 
  }
  .obligaciones-table thead th:nth-child(2) { 
    width: 25% !important; 
  }
  .obligaciones-table thead th:nth-child(3) { 
    width: 25% !important; 
  }
  .obligaciones-table thead th:nth-child(4) { 
    width: 15% !important; 
  }
  
  /* HEADER CON BORDES CONTINUOS */
  .obligaciones-table thead th {
    border: 1px solid #000 !important;
    box-decoration-break: clone;
    -webkit-box-decoration-break: clone;
  }
  
  /* FILAS - PERMITIR CORTES PERO MANTENER BORDES */
  .obligaciones-table tbody tr {
    /* CAMBIO CRÍTICO: permitir page-break-inside */
    page-break-inside: auto !important;
    break-inside: auto !important;
    -webkit-column-break-inside: auto !important;
    
    height: auto !important;
    min-height: 55px;
    
    /* BORDES CONTINUOS */
    box-decoration-break: clone;
    -webkit-box-decoration-break: clone;
  }

  /* CELDAS CON BORDES CONTINUOS */
  .obligaciones-table tbody td {
    height: auto !important;
    vertical-align: top !important;
    padding: 4px 3px !important;
    width: auto;
    max-width: none;
    overflow: hidden;
    position: relative;
    font-size: 8.5pt !important;
    line-height: 1.2 !important;
    
    /* BORDES EXPLÍCITOS PARA CADA CELDA */
    border: 1px solid #000 !important;
    
    /* PERMITIR CORTES Y MANTENER DECORACIÓN */
    page-break-inside: auto !important;
    break-inside: auto !important;
    -webkit-column-break-inside: auto !important;
    
    /* CLONAR BORDES EN SALTOS */
    box-decoration-break: clone !important;
    -webkit-box-decoration-break: clone !important;
  }

  /* CONTROL ESPECÍFICO DE ANCHOS DE COLUMNAS EN IMPRESIÓN */
  .obligaciones-table tbody td:nth-child(1) { 
    width: 35% !important; 
    max-width: 35% !important;
  }
  .obligaciones-table tbody td:nth-child(2) { 
    width: 25% !important; 
    max-width: 25% !important;
  }
  .obligaciones-table tbody td:nth-child(3) { 
    width: 25% !important; 
    max-width: 25% !important;
  }
  .obligaciones-table tbody td:nth-child(4) { 
    width: 15% !important; 
    max-width: 15% !important;
  }

  /* OCULTAR TEXTAREA EN IMPRESIÓN */
  .obligaciones-table textarea {
    display: none !important;
  }

  /* MOSTRAR DIVS DE CONTENIDO EN IMPRESIÓN */
  .print-content {
    display: block !important;
    width: 100%;
    max-width: 100%;
    min-height: 55px;
    padding: 4px;
    border: none !important; /* Sin border adicional ya que la celda padre lo tiene */
    font-family: Arial, sans-serif;
    font-size: 9pt;
    line-height: 1.3;
    white-space: pre-wrap;
    word-wrap: break-word;
    word-break: break-word;
    overflow-wrap: break-word;
    hyphens: auto;
    background: white;
    margin: 0;
    vertical-align: top;
    box-sizing: border-box;
    overflow: hidden;
    text-align: left;
    
    /* PERMITIR QUE EL CONTENIDO TAMBIÉN SE CORTE */
    page-break-inside: auto !important;
    break-inside: auto !important;
  }

  /* EVITAR CORTES EN OTRAS SECCIONES CRÍTICAS */
  .info-firmas-container {
    page-break-inside: avoid;
    break-inside: avoid;
  }
  
  .info-adicional-compacta,
  .firmas-compacta {
    page-break-inside: avoid;
    break-inside: avoid;
  }
  
  /* ASEGURAR QUE EL HEADER DE TABLA SE REPITA */
  .obligaciones-table thead {
    display: table-header-group !important;
    page-break-after: avoid !important;
    break-after: avoid !important;
  }
}

/* OCULTAR DIVS DE CONTENIDO EN PANTALLA */
.print-content {
  display: none;
}

/* ELEMENTOS QUE NO DEBEN IMPRIMIRSE */
.no-print {
  display: inline-block;
}

/* EVITAR DESPERDICIO DE ESPACIO EN FILAS VACÍAS O CON POCO CONTENIDO */
.obligaciones-table tbody tr:has(textarea:empty),
.obligaciones-table tbody tr:has(.print-content:empty) {
  height: 55px; /* OPTIMIZADO: Altura mínima para filas vacías */
}

/* MENSAJE DE ÉXITO/ERROR OPTIMIZADO */
.mensaje-guardado {
  background-color: #d4edda;
  border: 1px solid #c3e6cb;
  color: #155724;
  padding: 6px 10px; /* OPTIMIZADO: Reducido de 8px 12px */
  border-radius: 4px;
  margin-bottom: 0.8em; /* OPTIMIZADO: Reducido de 1em */
  font-size: 9pt; /* OPTIMIZADO: Añadido */
}

.mensaje-error {
  background-color: #f8d7da;
  border: 1px solid #f5c6cb;
  color: #721c24;
  padding: 6px 10px; /* OPTIMIZADO: Reducido de 8px 12px */
  border-radius: 4px;
  margin-bottom: 0.8em; /* OPTIMIZADO: Reducido de 1em */
  font-size: 9pt; /* OPTIMIZADO: Añadido */
}

/* BOTONES OPTIMIZADOS */
button {
  background: #007bff;
  color: white;
  border: none;
  padding: 6px 12px; /* OPTIMIZADO: Reducido de 8px 16px */
  border-radius: 4px;
  cursor: pointer;
  font-size: 10pt; /* OPTIMIZADO: Reducido de 11pt */
}

button:hover {
  background: #0056b3;
}

button[type="button"] {
  background: #6c757d;
}

button[type="button"]:hover {
  background: #545b62;
}

/* BOTONES MÁS COMPACTOS (SOLO PANTALLA) */
@media screen {
  .no-print {
    margin-top: 0.8em; /* OPTIMIZADO */
    margin-bottom: 0.8em; /* OPTIMIZADO */
  }
}

.sign-decl { page-break-inside: avoid; border-collapse: collapse; width:100%; margin-bottom:0.8em; } /* OPTIMIZADO */
.sign-decl th, .sign-decl td { border:1px solid #000; padding:5px; vertical-align:top; } /* OPTIMIZADO */

.firmas-header {
  background:#b3d9ff;
  color:#000;
  font-weight:bold;
  text-align:left;
  padding:6px; /* OPTIMIZADO: Reducido de 8px */
}

/* estructura 2 columnas: left (declarations) big, right (signatures) narrow */
.decl-cell { width:65%; font-size:8pt; padding:8px; } /* OPTIMIZADO: Reducido de 9pt y 10px */
.sign-cell { width:35%; padding:0; }

/* tabla interna de firmas a la derecha */
.right-table { border-collapse: collapse; width:100%; height:100%; }
.right-table th, .right-table td { border:1px solid #000; padding:5px; text-align:center; background:#e6f3ff; font-weight:bold; } /* OPTIMIZADO: Reducido de 6px */
.right-table .data-cell { background: #fff; text-align:center; vertical-align:bottom; font-size:8pt; padding:6px; } /* OPTIMIZADO: Reducido de 9pt y 8px */

/* caja para firma */
.firma-box { border:1px solid #000; height:65px; width:88%; margin:0.2em auto; } /* OPTIMIZADO: Reducido de 72px */

/* Inputs visibles SOLO EN PANTALLA */
.no-print { display:inline-block; }
.no-print input[type="text"] { font-size:8pt; padding:3px; width:85%; box-sizing:border-box; } /* OPTIMIZADO: Reducido de 9pt y 4px */

/* Mostrar texto limpio en impresión, ocultar inputs */
.print-only { display:none; }

/* Alineación y espaciado de declaraciones */
.decl-text { text-align:justify; }
.decl-title { font-weight:bold; margin-bottom:5px; } /* OPTIMIZADO: Reducido de 6px */
</style>
</head>
<body>

<!-- LOGO VISIBLE SOLO EN PANTALLA -->
<div class="screen-logo no-print">
  <img src="assets/img/LogoAlcaldiaMayor.png" alt="Logo Alcaldía Mayor">
</div>

<div class="main-content">

  <!-- MENSAJE DE GUARDADO Y BOTONES: MARCADOS COMO NO-PRINT -->
  <?php if ($mensajeGuardado): ?>
    <div class="no-print <?= strpos($mensajeGuardado, 'Error') === 0 ? 'mensaje-error' : 'mensaje-guardado' ?>">
      <?= htmlspecialchars($mensajeGuardado, ENT_QUOTES, 'UTF-8') ?>
    </div>
  <?php endif; ?>

  <!-- TÍTULO -->
  <table class="header-table no-break">
    <tr>
      <th class="title-cell">
        INFORME MENSUAL DE ACTIVIDADES No. <?= htmlspecialchars($pagoNumero, ENT_QUOTES, 'UTF-8') ?><br>
        <span class="periodo">Período: DEL <?= fmtDate($D['FechaInicio'] ?? '') ?> AL <?= fmtDate($D['FechaFin'] ?? '') ?></span>
      </th>
    </tr>
  </table>

  <!-- DATOS BÁSICOS -->
  <table class="datos-basicos no-break">
    <colgroup>
    <col>
    <col>
    <col>
    <col>
  </colgroup>
    <tr><th colspan="4">Datos básicos del contrato</th></tr>
    <tr>
      <td colspan="2" style="text-align:center;"><strong>TIPO DE CONTRATO</strong></td>
      <td colspan="2"><?= htmlspecialchars($C['Tipo_Contrato'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
    </tr>
    <tr>
      <td colspan="2" style="text-align:center;"><strong>No. CONTRATO Y FECHA</strong></td>
      <td colspan="2"><?= htmlspecialchars($C['Contrato'] ?? '', ENT_QUOTES, 'UTF-8') ?> – <?= fmtDate($C['Fecha_Inicio_Contrato'] ?? '') ?></td>
    </tr>
    <tr>
      <td colspan="2" style="text-align:center;"><strong>NOMBRE DEL CONTRATISTA</strong></td>
      <td colspan="2"><?= htmlspecialchars($C['Nombre_Contratista'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
    </tr>
    <tr>
      <td colspan="2" style="text-align:center;"><strong>C.C. o NIT</strong></td>
      <td colspan="2"><?= htmlspecialchars($C['Identificacion_Contratista'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
    </tr>
    <tr>
      <td colspan="2" style="text-align:center;"><strong>PLAZO DE EJECUCIÓN</strong></td>
      <td colspan="2"><?= htmlspecialchars($C['Duracion_Contrato'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
    </tr>
    <tr>
      <td colspan="2" style="text-align:center;"><strong>VALOR TOTAL DEL CONTRATO</strong></td>
      <td colspan="2">$ <?= number_format((float)($C['Valor_Total_Contrato'] ?? 0), 0, ',', '.') ?></td>
    </tr>
    <tr>
      <td colspan="2" style="text-align:center;"><strong>VALOR DEL PERÍODO DE COBRO</strong></td>
      <td colspan="2">$ <?= number_format((float)($D['ValorPorCobrar'] ?? 0), 0, ',', '.') ?></td>
    </tr>
    <tr>
      <td colspan="2" style="text-align:center;"><strong>RUBRO PRESUPUESTAL</strong></td>
      <td colspan="2"><?= htmlspecialchars($C['Rubro_Presupuestal'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
    </tr>
    <tr>
      <td colspan="2" style="text-align:center;"><strong>FECHA ACTA DE INICIO</strong></td>
      <td colspan="2"><?= fmtDate($C['Fecha_Inicio_Contrato'] ?? '') ?></td>
    </tr>
    <tr>
      <td colspan="2" style="text-align:center;"><strong>PRÓRROGA</strong></td>
      <td colspan="2"><?= htmlspecialchars($C['Prorroga_Mes1'] ?? 'N/A', ENT_QUOTES, 'UTF-8') ?></td>
    </tr>
    <tr>
      <td colspan="2" style="text-align:center;"><strong>ADICIÓN</strong></td>
      <td colspan="2">$ <?= number_format((float)($C['Adicion1'] ?? 0), 0, ',', '.') ?></td>
    </tr>
    <tr>
      <td colspan="2" style="text-align:center;"><strong>SUSPENSIÓN</strong></td>
      <td colspan="2"><?= htmlspecialchars($C['Periodo_Suspension'] ?? 'N/A', ENT_QUOTES, 'UTF-8') ?></td>
    </tr>
    <tr>
      <td colspan="2" style="text-align:center;"><strong>FECHA PREVISTA DE TERMINACIÓN</strong></td>
      <td colspan="2"><?= fmtDate($C['Fecha_Final_Contrato'] ?? '') ?></td>
    </tr>
    <tr>
      <td colspan="2" style="text-align:center;"><strong>OBJETO DEL CONTRATO</strong></td>
      <td colspan="2"><?= htmlspecialchars($C['Objeto_Contrato'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
    </tr>
  </table>

  <!-- FORMULARIO: OBLIGACIONES + ACTIVIDADES/PRODUCTOS/MEDIO -->
  <form method="post" class="no-break">
    <table class="obligaciones-table">
      <thead>
        <tr>
          <th>OBLIGACIONES ESPECÍFICAS</th>
          <th>ACTIVIDAD</th>
          <th>PRODUCTOS</th>
          <th>MEDIO DE VERIFICACIÓN Y SU UBICACIÓN FISICA O VIRTUAL</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!empty($obligacionesActivas)): ?>
          <?php foreach ($obligacionesActivas as $num => $texto):
              $act  = $actividadesExistentes[$num]['actividad'] ?? '';
              $prod = $actividadesExistentes[$num]['producto'] ?? '';
              $med  = $actividadesExistentes[$num]['medio_verificacion'] ?? '';
          ?>
            <tr>
              <td style="vertical-align: top;"><?= nl2br(htmlspecialchars($texto, ENT_QUOTES, 'UTF-8')) ?></td>
              <td style="vertical-align: top;">
                <textarea name="actividad[<?= $num ?>]" rows="4" placeholder="Describa las actividades realizadas..."><?= htmlspecialchars($act, ENT_QUOTES, 'UTF-8') ?></textarea>
                <div class="print-content" data-field="actividad" data-num="<?= $num ?>"><?= nl2br(htmlspecialchars($act, ENT_QUOTES, 'UTF-8')) ?></div>
              </td>
              <td style="vertical-align: top;">
                <textarea name="producto[<?= $num ?>]" rows="4" placeholder="Describa los productos entregados..."><?= htmlspecialchars($prod, ENT_QUOTES, 'UTF-8') ?></textarea>
                <div class="print-content" data-field="producto" data-num="<?= $num ?>"><?= nl2br(htmlspecialchars($prod, ENT_QUOTES, 'UTF-8')) ?></div>
              </td>
              <td style="vertical-align: top;">
                <textarea name="medio[<?= $num ?>]" rows="4" placeholder="Indique el medio de verificación..."><?= htmlspecialchars($med, ENT_QUOTES, 'UTF-8') ?></textarea>
                <div class="print-content" data-field="medio" data-num="<?= $num ?>"><?= nl2br(htmlspecialchars($med, ENT_QUOTES, 'UTF-8')) ?></div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php else: ?>
          <tr><td colspan="4" style="text-align:center; font-style:italic;">No se encontraron obligaciones específicas para este contrato.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>

    <!-- BOTONES (NO-PRINT) -->
    <div class="no-print" style="display:flex; justify-content:center; align-items:center; width:100%; margin:1em 0;">
      <button type="submit" name="guardar_actividades">💾 Guardar actividades</button>
    </div>
  </form>

  <!-- INFO ADICIONAL + FIRMAS COMPACTAS -->
  <div class="info-firmas-container">
      
      <!-- TABLA DE INFORMACIÓN ADICIONAL COMPACTA -->
      <table class="info-adicional-compacta">
          <tr>
              <th colspan="4">INFORMACIÓN ADICIONAL</th>
          </tr>
          <tr>
              <th rowspan="2" style="width: 20%;">APORTES DE SEGURIDAD SOCIAL</th>
              <th style="width: 26.67%;">NOMBRE DE LA EMPRESA EN DONDE SE APORTA PAGO DE SALUD</th>
              <th style="width: 26.67%;">NOMBRE DE LA EMPRESA EN DONDE SE APORTA PAGO DE ARL</th>
              <th style="width: 26.66%;">NOMBRE DE LA EMPRESA EN DONDE SE APORTA PENSION</th>
          </tr>
          <tr>
              <td><?= htmlspecialchars($C['Eps'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars($C['Arl'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars($C['Pension'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
          </tr>
      </table>

      <!-- TABLA DE FIRMAS COMPACTA -->
      <table class="firmas-compacta">
          <tr>
              <th colspan="2">FIRMAS</th>
          </tr>
          
          <!-- FILA 1: DECLARACIÓN CONTRATISTA + CONTRATISTA -->
          <tr>
              <td class="declaracion-cell" style="vertical-align: middle;">
                  <div class="declaracion-contratista">
                      <div class="declaracion-title">DECLARACIÓN DEL CONTRATISTA:</div>
                      <div class="declaracion-text">
                          Manifiesto que he cumplido con las obligaciones derivadas del contrato y que las actividades mencionadas en el presente informe corresponden a las labores efectivamente desarrolladas en el período indicado, declarando que seré responsable por las afirmaciones contenidas en el presente documento, que sirve como soporte para certificar el cumplimiento del objeto del contrato.
                      </div>
                  </div>
              </td>
              <td class="firma-cell">
                  <table class="firma-table-inner">
                      <tr>
                          <th>CONTRATISTA</th>
                      </tr>
                      <tr>
                          <td>
                              <div class="firma-linea"></div>
                              <div class="firma-texto">Firma</div>
                              <div class="firma-nombre"><?= htmlspecialchars($C['Nombre_Contratista'] ?? '', ENT_QUOTES, 'UTF-8') ?></div>
                              <div class="firma-cc"><strong>C.C. N°: <?= htmlspecialchars(formatCedulaDots($C['Identificacion_Contratista'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong></div>

                          </td>
                      </tr>
                  </table>
              </td>
          </tr>
          
          <!-- FILA 2: DECLARACIÓN SUPERVISOR (ocupa 2 filas con rowspan) + SUPERVISOR -->
          <tr>
              <td rowspan="2" class="declaracion-cell" style="vertical-align: middle;">
                  <div class="declaracion-supervisor">
                      <div class="declaracion-title">DECLARACIÓN DEL SUPERVISOR Y/O INTERVENTOR:</div>
                      <div class="declaracion-text">
                          Una vez verificados los soportes allegados por el contratista manifiesto que el/la contratista ha cumplido a la fecha con las obligaciones establecidas en el contrato.
                      </div>
                  </div>
              </td>
              <td class="firma-cell">
                  <table class="firma-table-inner">
                      <tr>
                          <th>SUPERVISOR / INTERVENTOR</th>
                      </tr>
                      <tr>
                          <td>
                              <div class="firma-nombre">CESAR SALAMANCA ROJAS</div>
                              <div class="firma-cc"><strong>C.C. N°: 80.075.201 de Bogotá D.C.</strong></div>
                              <div class="firma-cc"><strong>Alcalde Local de Suba</strong></div>
                              <div class="firma-linea"></div>
                              <div class="firma-texto">Firma</div>
                          </td>
                      </tr>
                  </table>
              </td>
          </tr>
          
          <!-- FILA 3: APOYO A LA SUPERVISIÓN -->
          <tr>
              <td class="firma-cell">
                  <table class="firma-table-inner">
                      <tr>
                          <th>APOYO A LA SUPERVISIÓN (CUANDO APLIQUE)</th>
                      </tr>
                      <tr>
                          <td>
                              <div class="firma-nombre"><?= htmlspecialchars($C['Apoyo_Supervision'] ?? '', ENT_QUOTES, 'UTF-8') ?></div>
                              <div class="firma-cc"><strong><?= htmlspecialchars($C['Ciudad_Cedula_Apoyo_Supervision'] ?? '', ENT_QUOTES, 'UTF-8') ?></strong></div>
                              <div class="firma-linea"></div>
                              <div class="firma-texto">Firma</div>
                          </td>
                      </tr>
                  </table>
              </td>
          </tr>
      </table>      
  </div> <!-- CERRAR info-firmas-container -->
  
  <!-- SEPARADOR PARA ASEGURAR FLUJO CORRECTO -->
  <div class="section-separator"></div>

</div> <!-- CERRAR main-content -->

<!-- BARRA DE ACCIÓN FUERA DEL MAIN-CONTENT -->
<div class="action-bar no-print" role="navigation" aria-label="Acciones">
  <div class="left">
    <a class="btn-nav" href="#" onclick="window.history.back(); return false;">
      ← Anterior: Certificación de cumplimiento
    </a>
  </div>
  
  <div class="center">
    <button type="button" class="btn-print" onclick="window.print()">
      🖨️ Guardar como PDF
    </button>
  </div>
  
  <div class="right">
    <a class="btn-nav" href="DeduccionRetenciones.php">
      Siguiente: Deducción retención en la fuente →
    </a>
  </div>
</div>
<script>
// FUNCIÓN PARA AUTO-AJUSTAR ALTURA DE TEXTAREA
function autoResizeTextarea(textarea) {
    // Resetear altura para recalcular
    textarea.style.height = 'auto';
    
    // Calcular nueva altura basada en scrollHeight
    const newHeight = Math.max(textarea.scrollHeight, 55); // OPTIMIZADO: Mínimo 55px (era 60px)
    textarea.style.height = newHeight + 'px';
}

// INICIALIZAR AUTO-RESIZE EN TODOS LOS TEXTAREA
document.addEventListener('DOMContentLoaded', function() {
    // Seleccionar todos los textarea en la tabla de obligaciones
    const textareas = document.querySelectorAll('.obligaciones-table textarea');
    
    textareas.forEach(function(textarea) {
        // Auto-ajustar al cargar la página (para contenido existente)
        autoResizeTextarea(textarea);
        
        // Auto-ajustar cuando el usuario escribe
        textarea.addEventListener('input', function() {
            autoResizeTextarea(this);
            syncPrintContent(this); // Sincronizar contenido para impresión
        });
        
        // Auto-ajustar cuando se pega contenido
        textarea.addEventListener('paste', function() {
            const self = this;
            // Pequeño delay para que el paste se complete
            setTimeout(() => {
                autoResizeTextarea(self);
                syncPrintContent(self); // Sincronizar contenido para impresión
            }, 10);
        });
        
        // Auto-ajustar cuando pierde el foco (por si se cambia el contenido de otra forma)
        textarea.addEventListener('blur', function() {
            autoResizeTextarea(this);
            syncPrintContent(this); // Sincronizar contenido para impresión
        });
    });
});

// FUNCIÓN ADICIONAL PARA MANEJAR REDIMENSIONAMIENTO DE VENTANA
window.addEventListener('resize', function() {
    const textareas = document.querySelectorAll('.obligaciones-table textarea');
    textareas.forEach(function(textarea) {
        autoResizeTextarea(textarea);
    });
});

// PREPARAR CONTENIDO PARA IMPRESIÓN
window.addEventListener('beforeprint', function() {
    const textareas = document.querySelectorAll('.obligaciones-table textarea');
    textareas.forEach(function(textarea) {
        // Encontrar el div correspondiente para mostrar el contenido
        const printDiv = textarea.nextElementSibling;
        if (printDiv && printDiv.classList.contains('print-content')) {
            // Actualizar el contenido del div con el valor actual del textarea
            const content = textarea.value || '';
            // Convertir saltos de línea a <br> para HTML
            printDiv.innerHTML = content.replace(/\n/g, '<br>') || '&nbsp;';
        }
    });
});

// MANTENER SINCRONIZACIÓN ENTRE TEXTAREA Y DIV DE IMPRESIÓN
function syncPrintContent(textarea) {
    const printDiv = textarea.nextElementSibling;
    if (printDiv && printDiv.classList.contains('print-content')) {
        const content = textarea.value || '';
        printDiv.innerHTML = content.replace(/\n/g, '<br>') || '&nbsp;';
    }
}
</script>
</body>
</html>