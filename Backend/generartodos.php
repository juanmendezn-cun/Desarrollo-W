<?php
session_start();

// Verificar sesión
if (!isset($_SESSION['current_contrato']) || !isset($_SESSION['current_pago'])) {
    header('Location: contratos.php');
    exit();
}

$documentos = [
    'cuenta_cobro.php',
    'informe_actividades.php',
    'certificacion_cumplimiento.php',
    'DeduccionRetenciones.php',
    'CalidadTributaria.php'
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Generando Todos los Documentos</title>
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0;
            padding: 20px;
        }

        .loading-container {
            background: white;
            padding: 40px;
            border-radius: 15px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            text-align: center;
            max-width: 500px;
            width: 100%;
        }

        .loading-title {
            font-size: 1.5rem;
            color: #2c3e50;
            margin-bottom: 20px;
        }

        .spinner {
            border: 4px solid #f3f3f3;
            border-top: 4px solid #3498db;
            border-radius: 50%;
            width: 50px;
            height: 50px;
            animation: spin 1s linear infinite;
            margin: 20px auto;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        .progress-info {
            margin: 20px 0;
            font-size: 1rem;
            color: #666;
        }

        .document-list {
            text-align: left;
            margin: 20px 0;
            padding: 20px;
            background: #f8f9fa;
            border-radius: 8px;
        }

        .document-item {
            padding: 5px 0;
            border-bottom: 1px solid #e9ecef;
        }

        .document-item:last-child {
            border-bottom: none;
        }

        .document-item.opening {
            color: #007bff;
            font-weight: bold;
        }

        .document-item.opened {
            color: #28a745;
        }

        .document-item.opened::before {
            content: "✓ ";
            margin-right: 5px;
        }

        .back-button {
            background: linear-gradient(135deg, #6c757d, #5a6268);
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: 25px;
            cursor: pointer;
            font-size: 1rem;
            text-decoration: none;
            display: inline-block;
            margin-top: 20px;
            transition: all 0.3s ease;
        }

        .back-button:hover {
            transform: scale(1.05);
        }

        .instructions {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            border-radius: 8px;
            padding: 15px;
            margin: 20px 0;
            font-size: 0.9rem;
            text-align: left;
        }

        .instructions strong {
            color: #856404;
        }
    </style>
</head>
<body>
    <div class="loading-container">
        <h1 class="loading-title">Abriendo Todos los Documentos</h1>
        <div class="spinner"></div>
        <div class="progress-info">
            Preparando documentos para generar PDFs...
        </div>

        <div class="instructions">
            <strong>Instrucciones:</strong><br>
            • Se abrirán pestañas para cada documento<br>
            • En cada pestaña, presiona <strong>Ctrl + P</strong><br>
            • Selecciona "Guardar como PDF"<br>
            • Repite para cada documento
        </div>

        <div class="document-list">
            <h3>Documentos a abrir:</h3>
            <?php foreach ($documentos as $index => $documento): ?>
                <div class="document-item" id="doc-<?php echo $index; ?>">
                    <?php 
                    $nombres = [
                        'cuenta_cobro.php' => 'Cuenta de Cobro',
                        'informe_actividades.php' => 'Informe de Actividades',
                        'certificacion_cumplimiento.php' => 'Certificación de Cumplimiento',
                        'DeduccionRetenciones.php' => 'Deducciones y Retenciones',
                        'CalidadTributaria.php' => 'Calidad Tributaria'
                    ];
                    echo $nombres[$documento] ?? $documento;
                    ?>
                </div>
            <?php endforeach; ?>
        </div>

        <a href="FinalizarProceso.php" class="back-button">
            ← Volver a Finalizar Proceso
        </a>
    </div>

    <script>
        const documentos = <?php echo json_encode($documentos); ?>;
        let currentIndex = 0;

        function abrirSiguienteDocumento() {
            if (currentIndex < documentos.length) {
                const documento = documentos[currentIndex];
                const docElement = document.getElementById('doc-' + currentIndex);
                
                // Marcar como abriendo
                docElement.classList.add('opening');
                
                // Abrir documento en nueva pestaña
                const newWindow = window.open(documento, '_blank');
                
                if (newWindow) {
                    // Marcar como abierto después de un momento
                    setTimeout(() => {
                        docElement.classList.remove('opening');
                        docElement.classList.add('opened');
                    }, 1000);
                } else {
                    alert('Por favor, permite las ventanas emergentes para abrir todos los documentos.');
                    docElement.classList.remove('opening');
                }
                
                currentIndex++;
                
                // Programar siguiente documento
                if (currentIndex < documentos.length) {
                    setTimeout(abrirSiguienteDocumento, 2000);
                } else {
                    // Todos los documentos fueron abiertos
                    setTimeout(() => {
                        document.querySelector('.loading-title').textContent = '¡Todos los Documentos Abiertos!';
                        document.querySelector('.spinner').style.display = 'none';
                        document.querySelector('.progress-info').textContent = 'Ahora puedes generar los PDFs en cada pestaña usando Ctrl + P';
                    }, 1000);
                }
            }
        }

        // Iniciar después de 2 segundos
        setTimeout(abrirSiguienteDocumento, 2000);

        // Confirmación antes de salir
        window.addEventListener('beforeunload', function(e) {
            if (currentIndex < documentos.length) {
                e.preventDefault();
                e.returnValue = '¿Estás seguro de que quieres salir? Aún se están abriendo documentos.';
            }
        });
    </script>
</body>
</html>