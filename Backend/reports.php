<?php
declare(strict_types=1);
session_start();
require 'config.php';

// Solo administradores
if (!isset($_SESSION['cedula']) || strtoupper((string)($_SESSION['rol'] ?? '')) !== 'ADMIN') {
    http_response_code(403);
    exit('Acceso denegado. Debe ser administrador.');
}

function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function money($v): string { return '$ ' . number_format((float)$v, 0, ',', '.'); }
function filas(PDO $pdo, string $sql): array { return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }

$reportes = [];

$reportes['areas'] = [
    'titulo' => 'Contratos por área',
    'columnas' => ['Área', 'Contratos', 'Valor mensual'],
    'filas' => array_map(
        fn($r) => [$r['area'] ?: 'Sin área', (int)$r['total'], money($r['valor'])],
        filas($pdo, "SELECT AREA AS area, COUNT(*) AS total, SUM(VALOR_MENSUAL) AS valor
                       FROM contratos GROUP BY AREA ORDER BY COUNT(*) DESC")
    ),
];

// Las fechas se comparan en PHP para no depender del motor de base de datos
$hoy = new DateTimeImmutable('today', new DateTimeZone('America/Bogota'));
$limite = $hoy->modify('+60 days')->format('Y-m-d');
$porVencer = [];
foreach (filas($pdo, "SELECT CONTRATO AS contrato, NOMBRE_CONTRATISTA AS nombre, FECHA_FINAL_CONTRATO AS fin
                        FROM contratos ORDER BY FECHA_FINAL_CONTRATO") as $r) {
    $fin = substr((string)$r['fin'], 0, 10);
    if ($fin !== '' && $fin >= $hoy->format('Y-m-d') && $fin <= $limite) {
        $porVencer[] = [$r['contrato'], $r['nombre'], $fin];
    }
}
$reportes['vencimientos'] = [
    'titulo' => 'Contratos que vencen en los próximos 60 días',
    'columnas' => ['Contrato', 'Contratista', 'Fecha final'],
    'filas' => $porVencer,
];

$reportes['pagos'] = [
    'titulo' => 'Pagos registrados por contrato',
    'columnas' => ['Contrato', 'Pagos registrados', 'Total de pagos', 'Valor cobrado'],
    'filas' => array_map(
        fn($r) => [$r['contrato'], (int)$r['registrados'], (int)$r['total'], money($r['valor'])],
        filas($pdo, "SELECT Contrato AS contrato, COUNT(*) AS registrados, MAX(TotalPagos) AS total,
                            SUM(ValorPorCobrar) AS valor
                       FROM cuentas_cobro_datos_entrada GROUP BY Contrato ORDER BY Contrato")
    ),
];

$reportes['sin_obligaciones'] = [
    'titulo' => 'Contratos sin obligaciones registradas',
    'columnas' => ['Contrato', 'Contratista'],
    'filas' => array_map(
        fn($r) => [$r['contrato'], $r['nombre']],
        filas($pdo, "SELECT c.CONTRATO AS contrato, c.NOMBRE_CONTRATISTA AS nombre
                       FROM contratos c LEFT JOIN obligaciones o ON o.CONTRATO_OB = c.CONTRATO
                      WHERE o.CONTRATO_OB IS NULL ORDER BY c.CONTRATO")
    ),
];

// Exportar un reporte a CSV
$pedido = $_GET['csv'] ?? '';
if ($pedido !== '' && (!is_string($pedido) || !isset($reportes[$pedido]))) {
    http_response_code(404);
    exit('El reporte solicitado no existe.');
}
if (is_string($pedido) && isset($reportes[$pedido])) {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $pedido . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // para que Excel muestre las tildes
    $segura = fn($v) => preg_match('/^[=+\-@]/', (string)$v) ? "'" . $v : $v; // evita fórmulas
    foreach (array_merge([$reportes[$pedido]['columnas']], $reportes[$pedido]['filas']) as $fila) {
        fputcsv($out, array_map($segura, $fila), ';', '"', '');
    }
    exit;
}

$resumen = filas($pdo, "SELECT COUNT(*) AS total, SUM(VALOR_MENSUAL) AS valor FROM contratos")[0];
$maxArea = max(array_merge([1], array_column($reportes['areas']['filas'], 1)));
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Reportes - GeneradorNube</title>
  <link href="assets/bootstrap/bootstrap.min.css" rel="stylesheet">
  <style>@media print { .no-print { display: none !important; } }</style>
</head>
<body class="bg-light">
<nav class="navbar navbar-dark bg-dark no-print">
  <div class="container">
    <span class="navbar-brand">Reportes</span>
    <div>
      <button class="btn btn-outline-light btn-sm" onclick="window.print()">Imprimir / PDF</button>
      <a class="btn btn-warning btn-sm" href="dashboard.php">Dashboard</a>
    </div>
  </div>
</nav>
<main class="container py-4">
  <div class="row g-3 mb-4">
    <?php foreach ([['Contratos', (int)$resumen['total']], ['Valor mensual total', money($resumen['valor'])],
                    ['Vencen en 60 días', count($porVencer)]] as [$t, $v]): ?>
      <div class="col-12 col-md-4"><div class="card text-center"><div class="card-body">
        <div class="fs-3 fw-bold"><?= e($v) ?></div><div class="text-muted"><?= e($t) ?></div>
      </div></div></div>
    <?php endforeach; ?>
  </div>

  <?php foreach ($reportes as $id => $r): ?>
  <section class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
      <h2 class="h5 mb-0"><?= e($r['titulo']) ?></h2>
      <a class="btn btn-sm btn-success no-print" href="?csv=<?= e($id) ?>">Descargar CSV</a>
    </div>
    <div class="card-body table-responsive">
      <?php if (!$r['filas']): ?>
        <p class="text-muted mb-0">No hay registros para este reporte.</p>
      <?php else: ?>
        <table class="table table-sm table-striped mb-0">
          <thead><tr><?php foreach ($r['columnas'] as $c): ?><th><?= e($c) ?></th><?php endforeach; ?>
            <?php if ($id === 'areas'): ?><th class="w-25">Proporción</th><?php endif; ?></tr></thead>
          <tbody>
          <?php foreach ($r['filas'] as $fila): ?>
            <tr><?php foreach ($fila as $v): ?><td><?= e($v) ?></td><?php endforeach; ?>
              <?php if ($id === 'areas'): ?><td><div class="progress"><div class="progress-bar" style="width: <?= (int)round($fila[1] * 100 / $maxArea) ?>%"></div></div></td><?php endif; ?>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
  </section>
  <?php endforeach; ?>
</main>
</body>
</html>
