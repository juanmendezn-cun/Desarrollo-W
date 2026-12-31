<?php
declare(strict_types=1);
session_start();
require 'config.php';

// Solo usuarios con sesión iniciada
if (!isset($_SESSION['cedula'])) {
    header('Location: login.php');
    exit;
}

// Función para parsear fechas en DD/MM/YYYY a YYYY-MM-DD
function parseDateDMY(string $input): string
{
    $dt = DateTime::createFromFormat('d/m/Y', $input);
    if (! $dt) {
        throw new InvalidArgumentException("Fecha inválida (DD/MM/AAAA esperado): $input");
    }
    return $dt->format('Y-m-d');
}

// Función para normalizar fechas a YYYY-MM-DD
function normalizeDate(string $input): string
{
    if (strpos($input, '/') !== false) {
        // Si viene con barras, es DD/MM/YYYY
        return parseDateDMY($input);
    }
    // Si viene con guiones, asumimos YYYY-MM-DD
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $input)) {
        return $input;
    }
    throw new InvalidArgumentException("Formato de fecha no soportado: $input");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 0) Validar campos obligatorios
    foreach (['numero_contrato', 'fecha_elaboracion', 'fecha_inicio_periodo', 'fecha_fin_periodo',
              'valor_mensual', 'valor_por_cobrar', 'pago_numero', 'total_pagos',
              'planilla1_numero', 'planilla1_fecha', 'planilla1_periodo'] as $campo) {
        if (!isset($_POST[$campo]) || !is_string($_POST[$campo]) || trim($_POST[$campo]) === '') {
            http_response_code(400);
            exit('Falta el campo obligatorio: ' . $campo);
        }
    }

    // 1) Normalizar todas las fechas
    try {
        $fechaElab   = normalizeDate($_POST['fecha_elaboracion']);
        $fechaInicio = normalizeDate($_POST['fecha_inicio_periodo']);
        $fechaFin    = normalizeDate($_POST['fecha_fin_periodo']);
        $plan1Fecha  = normalizeDate($_POST['planilla1_fecha']);
        $plan2Fecha  = !empty($_POST['planilla2_fecha'])
                       ? normalizeDate($_POST['planilla2_fecha'])
                       : null;
    } catch (InvalidArgumentException $e) {
        http_response_code(400);
        exit('Fecha inválida.');
    }

    // 2) Recoger el resto de campos
    $contrato      = $_POST['numero_contrato'];
    $cedula        = $_SESSION['cedula'];
    $valorMensual  = floatval($_POST['valor_mensual']);
    $valorCobrar   = floatval(str_replace(['$', '.', ','], ['', '', '.'], $_POST['valor_por_cobrar']));
    $pagoNumero    = intval($_POST['pago_numero']);
    $totalPagos    = intval($_POST['total_pagos']);
    $plan1Num      = $_POST['planilla1_numero'];
    $plan1Periodo  = $_POST['planilla1_periodo'];
    $plan2Num      = $_POST['planilla2_numero']  ?: null;
    $plan2Periodo  = $_POST['planilla2_periodo'] ?: null;

    // El contrato debe pertenecer al usuario que inició sesión
    $ownStmt = $pdo->prepare("SELECT COUNT(*) FROM contratos WHERE Contrato = ? AND Identificacion_Contratista = ?");
    $ownStmt->execute([$contrato, $cedula]);
    if ((int)$ownStmt->fetchColumn() === 0) {
        http_response_code(403);
        exit('No tiene permiso sobre este contrato.');
    }

    // 3) Comprobar existencia de registro para este contrato y número de pago
    $checkSql = "
        SELECT COUNT(*) 
          FROM cuentas_cobro_datos_entrada
         WHERE Contrato   = :contrato
           AND PagoNumero = :pago_numero
    ";
    $checkStmt = $pdo->prepare($checkSql);
    $checkStmt->execute([
        ':contrato'    => $contrato,
        ':pago_numero' => $pagoNumero,
    ]);
    $exists = (int)$checkStmt->fetchColumn() > 0;

    // 4) Definir SQL y parámetros según exista o no
    if ($exists) {
        // UPDATE
        $sql = "
            UPDATE cuentas_cobro_datos_entrada
               SET ValorMensual     = :valor_mensual,
                   FechaElab        = :fecha_elab,
                   FechaInicio      = :fecha_inicio,
                   FechaFin         = :fecha_fin,
                   ValorPorCobrar   = :valor_cobrar,
                   TotalPagos       = :total_pagos,
                   Planilla1Num     = :plan1_num,
                   Planilla1Fecha   = :plan1_fecha,
                   Planilla1Periodo = :plan1_periodo,
                   Planilla2Num     = :plan2_num,
                   Planilla2Fecha   = :plan2_fecha,
                   Planilla2Periodo = :plan2_periodo
             WHERE Contrato   = :contrato
               AND PagoNumero = :pago_numero
        ";

        $params = [
            ':valor_mensual'  => $valorMensual,
            ':fecha_elab'     => $fechaElab,
            ':fecha_inicio'   => $fechaInicio,
            ':fecha_fin'      => $fechaFin,
            ':valor_cobrar'   => $valorCobrar,
            ':total_pagos'    => $totalPagos,
            ':plan1_num'      => $plan1Num,
            ':plan1_fecha'    => $plan1Fecha,
            ':plan1_periodo'  => $plan1Periodo,
            ':plan2_num'      => $plan2Num,
            ':plan2_fecha'    => $plan2Fecha,
            ':plan2_periodo'  => $plan2Periodo,
            ':contrato'       => $contrato,
            ':pago_numero'    => $pagoNumero,
        ];
    } else {
        // INSERT
        $sql = "
            INSERT INTO cuentas_cobro_datos_entrada
              (Contrato, CedulaUsuario, ValorMensual, FechaElab,
               FechaInicio, FechaFin, ValorPorCobrar,
               PagoNumero, TotalPagos,
               Planilla1Num, Planilla1Fecha, Planilla1Periodo,
               Planilla2Num, Planilla2Fecha, Planilla2Periodo)
            VALUES
              (:contrato, :cedula, :valor_mensual, :fecha_elab,
               :fecha_inicio, :fecha_fin, :valor_cobrar,
               :pago_numero, :total_pagos,
               :plan1_num, :plan1_fecha, :plan1_periodo,
               :plan2_num, :plan2_fecha, :plan2_periodo)
        ";

        $params = [
            ':contrato'       => $contrato,
            ':cedula'         => $cedula,
            ':valor_mensual'  => $valorMensual,
            ':fecha_elab'     => $fechaElab,
            ':fecha_inicio'   => $fechaInicio,
            ':fecha_fin'      => $fechaFin,
            ':valor_cobrar'   => $valorCobrar,
            ':pago_numero'    => $pagoNumero,
            ':total_pagos'    => $totalPagos,
            ':plan1_num'      => $plan1Num,
            ':plan1_fecha'    => $plan1Fecha,
            ':plan1_periodo'  => $plan1Periodo,
            ':plan2_num'      => $plan2Num,
            ':plan2_fecha'    => $plan2Fecha,
            ':plan2_periodo'  => $plan2Periodo,
        ];
    }

    // 5) Ejecutar la consulta
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    // Guarda en sesión lo que vamos a mostrar
    $_SESSION['current_contrato'] = $contrato;
    $_SESSION['current_pago']     = $pagoNumero;

    // 6) Redirigir al siguiente paso
    header('Location: cuenta_cobro.php');
    exit;
}
