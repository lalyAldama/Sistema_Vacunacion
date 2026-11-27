<?php
/**
 * Script para generar registros en PACIENTE_CENSO basándose en datos importados
 * Este script conecta cada paciente con su censo correspondiente según su edad y características
 */

$conn = new mysqli('localhost', 'root', '', 'bd_unidad_vacunacion');
$conn->set_charset('utf8mb4');

if ($conn->connect_error) {
    die('Error de conexión: ' . $conn->connect_error);
}

echo "=== GENERANDO REGISTROS EN PACIENTE_CENSO ===\n\n";

try {
    // Verificar que existen pacientes
    $result = $conn->query('SELECT COUNT(*) as cnt FROM PACIENTE');
    $row = $result->fetch_assoc();
    $totalPacientes = $row['cnt'];
    echo "Total de pacientes encontrados: $totalPacientes\n\n";
    
    // Obtener todos los censos disponibles
    $censos = [];
    $result = $conn->query('SELECT id_censo, nombre_censo FROM CENSO ORDER BY id_censo');
    while ($row = $result->fetch_assoc()) {
        $censos[$row['id_censo']] = $row['nombre_censo'];
    }
    echo "Censos disponibles:\n";
    foreach ($censos as $id => $nombre) {
        echo "  - ID: $id, Nombre: $nombre\n";
    }
    
    // Obtener unidades disponibles
    $unidades = [];
    $result = $conn->query('SELECT id_unidad, nombre_unidad FROM UNIDAD');
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $unidades[$row['id_unidad']] = $row['nombre_unidad'];
        }
    }
    
    if (empty($unidades)) {
        echo "\n⚠️  NO HAY UNIDADES DEFINIDAS. Necesitas crear una unidad primero.\n";
        echo "Por favor:\n";
        echo "1. Ingresa a tu aplicación como Admin/Supervisor\n";
        echo "2. Ve a Menú > Gestión Admin > Unidades\n";
        echo "3. Crea una unidad (ej: 'Unidad de Salud Principal')\n";
        echo "4. Luego ejecuta este script nuevamente\n";
        exit(1);
    }
    
    echo "\nUnidades disponibles:\n";
    foreach ($unidades as $id => $nombre) {
        echo "  - ID: $id, Nombre: $nombre\n";
    }
    
    // Función simplificada para determinar el censo por NOMBRE
    function determinarCenso($nombreCenso, $fechaNacimiento, $embarazo) {
        $fechaNacObj = new DateTime($fechaNacimiento);
        $hoy = new DateTime();
        $edad = $hoy->diff($fechaNacObj)->y;
        
        // Mapeo simple por edad y nombre del censo
        if (strpos(strtolower($nombreCenso), '0-9') !== false || 
            strpos(strtolower($nombreCenso), '0 a 9') !== false) {
            if ($edad >= 0 && $edad <= 9) return true;
        } elseif (strpos(strtolower($nombreCenso), '10-19') !== false ||
                  strpos(strtolower($nombreCenso), '10 a 19') !== false) {
            if ($edad >= 10 && $edad <= 19) return true;
        } elseif (strpos(strtolower($nombreCenso), 'adultos') !== false ||
                  strpos(strtolower($nombreCenso), 'embarazadas') !== false) {
            if ($edad >= 20 || $embarazo == 1) return true;
        }
        
        return false;
    }
    
    // Comenzar transacción
    $conn->begin_transaction();
    
    echo "\n\n=== PROCESANDO PACIENTES ===\n";
    
    // Obtener pacientes sin asignación de censo
    $sql = "SELECT p.id_paciente, p.fecha_nacimiento, p.embarazo
            FROM PACIENTE p
            LEFT JOIN PACIENTE_CENSO pc ON p.id_paciente = pc.id_paciente
            WHERE pc.id_paciente IS NULL
            ORDER BY p.fecha_nacimiento DESC";
    
    $result = $conn->query($sql);
    
    if (!$result) {
        throw new Exception('Error en consulta: ' . $conn->error);
    }
    
    $procesados = 0;
    $sinCenso = 0;
    $idUnidad = key($unidades); // Usar la primera unidad disponible
    
    echo "Asignando pacientes a la unidad: " . $unidades[$idUnidad] . " (ID: $idUnidad)\n\n";
    
    // Preparar statement para inserción
    $stmtInsert = $conn->prepare(
        'INSERT INTO PACIENTE_CENSO (id_paciente, id_censo, id_unidad) VALUES (?, ?, ?)'
    );
    
    if (!$stmtInsert) {
        throw new Exception('Error al preparar statement: ' . $conn->error);
    }
    
    while ($paciente = $result->fetch_assoc()) {
        $idCenso = null;
        
        // Buscar el censo más apropiado
        foreach ($censos as $id => $nombre) {
            if (determinarCenso($nombre, $paciente['fecha_nacimiento'], (int)$paciente['embarazo'])) {
                $idCenso = $id;
                break;
            }
        }
        
        // Si no encontró censo por regla, asignar al primero (0-9 años por defecto)
        if (!$idCenso) {
            $idCenso = key($censos);
        }
        
        if ($idCenso) {
            $stmtInsert->bind_param('sii', $paciente['id_paciente'], $idCenso, $idUnidad);
            if (!$stmtInsert->execute()) {
                throw new Exception('Error al insertar: ' . $stmtInsert->error);
            }
            $procesados++;
            
            if ($procesados % 50 === 0) {
                echo "Procesados: $procesados pacientes...\n";
            }
        } else {
            $sinCenso++;
        }
    }
    
    $stmtInsert->close();
    
    // Confirmar transacción
    if (!$conn->commit()) {
        throw new Exception('Error al confirmar transacción: ' . $conn->error);
    }
    
    echo "\n COMPLETADO\n";
    echo "   - Pacientes asignados a censo: $procesados\n";
    echo "   - Pacientes sin censo: $sinCenso\n";
    
    // Verificar resultados
    $result = $conn->query('SELECT COUNT(*) as cnt FROM PACIENTE_CENSO');
    $row = $result->fetch_assoc();
    echo "\n📊 Total de registros en PACIENTE_CENSO: " . $row['cnt'] . "\n";
    
} catch (Exception $e) {
    $conn->rollback();
    echo " ERROR: " . $e->getMessage() . "\n";
    exit(1);
}

$conn->close();
echo "\n Ya puedes ingresar a tu aplicación y ver los pacientes en los censos.\n";
?>
