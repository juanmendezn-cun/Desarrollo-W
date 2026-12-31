<?php
session_start();

// Verificar si hay una sesión activa
if (!isset($_SESSION['current_contrato']) || !isset($_SESSION['current_pago'])) {
    header('Location: contratos.php');
    exit();
}

$contrato = $_SESSION['current_contrato'];
$pago = $_SESSION['current_pago'];
$contratista = $_SESSION['nombre_contratista'] ?? 'Contratista';

// Consultar datos del contratista para mostrar información
require_once 'config.php';

try {
    $stmt = $pdo->prepare("SELECT Nombre_Contratista FROM contratos WHERE Contrato = ?");
    $stmt->execute([$contrato]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($result) {
        $contratista = $result['Nombre_Contratista'];
    }
} catch (Exception $e) {
    // Si hay error en la consulta, usar el nombre de sesión o valor por defecto
}

// Lista de documentos disponibles en el proceso
$documentos = [
    [
        'nombre' => 'Cuenta de Cobro',
        'descripcion' => 'Documento principal de facturación',
        'archivo' => 'cuenta_cobro.php',
        'icono' => '💰'
    ],
    [
        'nombre' => 'Informe de Actividades',
        'descripcion' => 'Detalle de actividades realizadas',
        'archivo' => 'informe_actividades.php',
        'icono' => '📋'
    ],
    [
        'nombre' => 'Certificación de Cumplimiento',
        'descripcion' => 'Certificación de cumplimiento de obligaciones',
        'archivo' => 'certificacion_cumplimiento.php',
        'icono' => '✅'
    ],
    [
        'nombre' => 'Deducciones y Retenciones',
        'descripcion' => 'Formato de deducciones y retenciones',
        'archivo' => 'DeduccionRetenciones.php',
        'icono' => '📊'
    ],
    [
        'nombre' => 'Calidad Tributaria',
        'descripcion' => 'Certificación de calidad tributaria del contratista',
        'archivo' => 'CalidadTributaria.php',
        'icono' => '🏛️'
    ]
];
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Finalización del Proceso - Documentos del Contrato</title>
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
            background: white;
            border-radius: 15px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            overflow: hidden;
        }

        .header {
            background: linear-gradient(135deg, #2c3e50, #34495e);
            color: white;
            padding: 30px;
            text-align: center;
        }

        .header h1 {
            font-size: 2.5rem;
            margin-bottom: 10px;
        }

        .header p {
            font-size: 1.1rem;
            opacity: 0.9;
        }

        .content {
            padding: 30px;
        }

        .section {
            margin-bottom: 40px;
        }

        .section-title {
            font-size: 1.8rem;
            color: #2c3e50;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 3px solid #3498db;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .summary-stats {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            padding: 20px;
            border-radius: 10px;
            text-align: center;
            margin-bottom: 30px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 20px;
            margin-top: 15px;
        }

        .stat-item {
            text-align: center;
        }

        .stat-number {
            font-size: 2rem;
            font-weight: bold;
            display: block;
        }

        .stat-label {
            font-size: 0.9rem;
            opacity: 0.9;
        }

        .instructions-card {
            background: #f8f9fa;
            border: 2px solid #e9ecef;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 30px;
        }

        .instructions-card h3 {
            color: #2c3e50;
            margin-bottom: 15px;
            font-size: 1.3rem;
        }

        .instructions-list {
            list-style: none;
            padding: 0;
        }

        .instructions-list li {
            padding: 8px 0;
            border-bottom: 1px solid #e9ecef;
        }

        .instructions-list li:last-child {
            border-bottom: none;
        }

        .instructions-list li::before {
            content: "✓ ";
            color: #28a745;
            font-weight: bold;
            margin-right: 5px;
        }

        .documents-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }

        .document-card {
            background: #fff;
            border: 2px solid #e3f2fd;
            border-radius: 10px;
            padding: 20px;
            text-align: center;
            transition: all 0.3s ease;
            position: relative;
        }

        .document-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.1);
            border-color: #2196f3;
        }

        .document-icon {
            font-size: 3rem;
            margin-bottom: 15px;
            display: block;
        }

        .document-name {
            font-size: 1.2rem;
            font-weight: bold;
            color: #2c3e50;
            margin-bottom: 8px;
        }

        .document-description {
            color: #666;
            font-size: 0.9rem;
            margin-bottom: 15px;
            line-height: 1.4;
        }

        .btn-generate {
            background: linear-gradient(135deg, #4CAF50, #45a049);
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: 25px;
            cursor: pointer;
            font-size: 1rem;
            text-decoration: none;
            display: inline-block;
            transition: all 0.3s ease;
            margin: 5px;
        }

        .btn-generate:hover {
            background: linear-gradient(135deg, #45a049, #4CAF50);
            transform: scale(1.05);
        }

        .btn-generate:visited {
            color: white;
        }

        .btn-primary {
            background: linear-gradient(135deg, #007bff, #0056b3);
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, #0056b3, #007bff);
        }

        .action-buttons {
            text-align: center;
            margin: 40px 0;
        }

        .btn-large {
            background: linear-gradient(135deg, #ff6b6b, #ee5a6f);
            color: white;
            border: none;
            padding: 15px 40px;
            border-radius: 30px;
            cursor: pointer;
            font-size: 1.2rem;
            text-decoration: none;
            display: inline-block;
            transition: all 0.3s ease;
            margin: 0 10px;
        }

        .btn-large:hover {
            background: linear-gradient(135deg, #ee5a6f, #ff6b6b);
            transform: scale(1.05);
        }

        .btn-large:visited {
            color: white;
        }

        .completion-message {
            background: linear-gradient(135deg, #28a745, #20c997);
            color: white;
            padding: 20px;
            border-radius: 10px;
            text-align: center;
            margin: 30px 0;
        }

        .completion-message h3 {
            margin-bottom: 10px;
        }

        @media (max-width: 768px) {
            .documents-grid {
                grid-template-columns: 1fr;
            }
            
            .header h1 {
                font-size: 2rem;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
        }

        .print-info {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            border-radius: 8px;
            padding: 15px;
            margin: 15px 0;
            font-size: 0.9rem;
        }

        .print-info strong {
            color: #856404;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🎉 Proceso Completado</h1>
            <p>Contrato: <strong><?php echo htmlspecialchars($contrato); ?></strong> | Pago: <strong><?php echo htmlspecialchars($pago); ?></strong></p>
            <p>Contratista: <strong><?php echo htmlspecialchars($contratista); ?></strong></p>
        </div>

        <div class="content">
            <!-- Estadísticas del proceso -->
            <div class="summary-stats">
                <h2>Resumen del Proceso</h2>
                <div class="stats-grid">
                    <div class="stat-item">
                        <span class="stat-number"><?php echo count($documentos); ?></span>
                        <span class="stat-label">Documentos Disponibles</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-number"><?php echo $contrato; ?></span>
                        <span class="stat-label">Número de Contrato</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-number"><?php echo $pago; ?></span>
                        <span class="stat-label">Número de Pago</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-number"><?php echo date('d/m/Y'); ?></span>
                        <span class="stat-label">Fecha de Finalización</span>
                    </div>
                </div>
            </div>

            <!-- Instrucciones -->
            <div class="section">
                <h2 class="section-title">📋 Instrucciones para Generar PDFs</h2>
                <div class="instructions-card">
                    <h3>¿Cómo generar tus documentos en PDF?</h3>
                    <ul class="instructions-list">
                        <li>Haz clic en "Ver Documento" para abrir cada formulario</li>
                        <li>Una vez abierto el documento, presiona <strong>Ctrl + P</strong> (o Cmd + P en Mac)</li>
                        <li>En las opciones de impresión, selecciona <strong>"Guardar como PDF"</strong></li>
                        <li>Elige la ubicación donde deseas guardar el archivo</li>
                        <li>Repite el proceso para cada documento que necesites</li>
                    </ul>
                    <div class="print-info">
                        <strong>💡 Consejo:</strong> Todos los documentos están optimizados para impresión. Asegúrate de que todos los campos estén completos antes de generar el PDF.
                    </div>
                </div>
            </div>

            <!-- Documentos generados -->
            <div class="section">
                <h2 class="section-title">📁 Documentos del Proceso</h2>
                
                <div class="documents-grid">
                    <?php foreach ($documentos as $documento): ?>
                        <div class="document-card">
                            <span class="document-icon"><?php echo $documento['icono']; ?></span>
                            <div class="document-name"><?php echo htmlspecialchars($documento['nombre']); ?></div>
                            <div class="document-description"><?php echo htmlspecialchars($documento['descripcion']); ?></div>
                            <a href="<?php echo $documento['archivo']; ?>" 
                               class="btn-generate" 
                               target="_blank">
                                📄 Ver Documento
                            </a>
                            <div style="margin-top: 10px; font-size: 0.8rem; color: #666;">
                                Presiona Ctrl+P para guardar como PDF
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Mensaje de finalización -->
            <div class="completion-message">
                <h3>¡Proceso Completado Exitosamente!</h3>
                <p>Todos los documentos de tu cuenta de cobro están listos. Genera los PDFs que necesites y guárdalos en tu computadora.</p>
            </div>

            <!-- Acciones finales -->
            <div class="action-buttons">
                <a href="generartodos.php" class="btn-large">
                    📦 Abrir Todos los Documentos
                </a>
                <a href="contratos.php" class="btn-large" style="background: linear-gradient(135deg, #6c757d, #5a6268);">
                    🔄 Nuevo Proceso
                </a>
                <a href="dashboard.php" class="btn-large" style="background: linear-gradient(135deg, #17a2b8, #138496);">
                    🏠 Volver a Dashboard
                </a>
            </div>
        </div>
    </div>

    <script>
        // Animación de entrada
        window.addEventListener('load', function() {
            document.querySelector('.container').style.opacity = '0';
            document.querySelector('.container').style.transform = 'translateY(20px)';
            document.querySelector('.container').style.transition = 'all 0.6s ease';
            
            setTimeout(function() {
                document.querySelector('.container').style.opacity = '1';
                document.querySelector('.container').style.transform = 'translateY(0)';
            }, 100);
        });

        // Efectos de hover mejorados
        document.addEventListener('DOMContentLoaded', function() {
            const documentCards = document.querySelectorAll('.document-card');
            documentCards.forEach(card => {
                card.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-5px) scale(1.02)';
                });
                
                card.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateY(0) scale(1)';
                });
            });

            // Confirmación para acciones importantes
            const actionButtons = document.querySelectorAll('a[href*="contratos.php"], a[href*="index.php"]');
            actionButtons.forEach(button => {
                button.addEventListener('click', function(e) {
                    const action = this.textContent.includes('Nuevo') ? 'iniciar un nuevo proceso' : 'salir al menú principal';
                    if (!confirm(`¿Estás seguro de que quieres ${action}?`)) {
                        e.preventDefault();
                    }
                });
            });
        });
    </script>
</body>
</html>