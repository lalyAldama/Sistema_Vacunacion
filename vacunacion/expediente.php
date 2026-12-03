<?php
require_once __DIR__ . "/../config/seguridad.php";

if (!isset($_SESSION["id_usuario"])) {
    header("Location: ../login.php");
    exit();
}

require_once "../config/conexion.php";
require_once __DIR__ . "/../config/unidad_contexto.php";
unidadExigirPersonalDeUnidad();
$contextoUnidad = unidadObtenerContexto($conexion);
$idUnidad = $contextoUnidad["id_unidad"];

if (!isset($_GET["id"]) || empty($_GET["id"])) {
    http_response_code(400);
    exit("ID de paciente no especificado.");
}

$idPaciente = $_GET["id"];

$stmtPaciente = $conexion->prepare(
    "SELECT p.id_paciente, p.ap_pat, p.ap_mat, p.nombres, p.fecha_nacimiento, p.curp, p.sexo
     FROM PACIENTE p
     INNER JOIN PACIENTE_CENSO pc ON pc.id_paciente = p.id_paciente
     WHERE p.id_paciente = ? AND pc.id_unidad = ?"
);
if (!$stmtPaciente) {
    http_response_code(500);
    exit("Error al preparar consulta del paciente: " . $conexion->error);
}

$stmtPaciente->bind_param("si", $idPaciente, $idUnidad);
if (!$stmtPaciente->execute()) {
    http_response_code(500);
    exit("Error al consultar paciente: " . $stmtPaciente->error);
}

$resultadoPaciente = $stmtPaciente->get_result();
if ($resultadoPaciente->num_rows === 0) {
    http_response_code(404);
    exit("Paciente no encontrado en esta unidad.");
}

$paciente = $resultadoPaciente->fetch_assoc();
$stmtPaciente->close();

$stmtAplicaciones = $conexion->prepare(
    "SELECT av.id_aplicacion_vacuna,
            b.nombre_biologico,
            d.nombre_dosis,
            pr.nombre_presentacion,
            l.numero_lote,
            l.fecha_caducidad,
            av.fecha_aplicacion,
            av.dosis_cero,
            av.observaciones,
            c.nombre_censo,
            e.nombre_esquema
     FROM APLICACION_VACUNA av
     INNER JOIN ESQUEMA_BIOLOGICO_DOSIS ebd
         ON ebd.id_esquema_biologico_dosis = av.id_esquema_biologico_dosis
     INNER JOIN ESQUEMA_BIOLOGICO eb
         ON eb.id_esquema_biologico = ebd.id_esquema_biologico
     INNER JOIN BIOLOGICO b ON b.id_biologico = eb.id_biologico
     INNER JOIN DOSIS d ON d.id_dosis = ebd.id_dosis
     LEFT JOIN LOTE l ON l.id_lote = av.id_lote
     LEFT JOIN PRESENTACION pr ON pr.id_presentacion = l.id_presentacion
     INNER JOIN ESQUEMA e ON e.id_esquema = eb.id_esquema
     LEFT JOIN CENSO c ON c.id_esquema = e.id_esquema
     WHERE av.id_paciente = ? AND av.id_unidad = ?
     ORDER BY av.fecha_aplicacion DESC, av.id_aplicacion_vacuna DESC"
);

if (!$stmtAplicaciones) {
    http_response_code(500);
    exit("Error al preparar consulta de aplicaciones: " . $conexion->error);
}

$stmtAplicaciones->bind_param("si", $idPaciente, $idUnidad);
if (!$stmtAplicaciones->execute()) {
    http_response_code(500);
    exit("Error al consultar aplicaciones: " . $stmtAplicaciones->error);
}

$aplicaciones = $stmtAplicaciones->get_result()->fetch_all(MYSQLI_ASSOC);
$stmtAplicaciones->close();

/** Presenta una fecha en formato día/mes/año. */
function formatoFecha($fecha) {
    if (!$fecha) return "";
    $dt = new DateTime($fecha);
    return $dt->format("d/m/Y");
}

/** Presenta una fecha con el nombre del día y del mes en español. */
function formatoFechaCompleta($fecha) {
    if (!$fecha) return "";
    $dt = new DateTime($fecha);
    $dias = ["domingo", "lunes", "martes", "miércoles", "jueves", "viernes", "sábado"];
    $meses = ["enero", "febrero", "marzo", "abril", "mayo", "junio", "julio", "agosto", "septiembre", "octubre", "noviembre", "diciembre"];
    return $dias[$dt->format("w")] . ", " . $dt->format("d") . " de " . $meses[$dt->format("n") - 1] . " de " . $dt->format("Y");
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Expediente de vacunación</title>
    <link rel="stylesheet" href="../css/estilos.css">
    <link rel="stylesheet" href="css/registro-vacunacion.css">
    <style>
        .expediente-contenedor {
            max-width: 1200px;
            margin: 2rem auto;
            padding: 2rem;
        }
        .datos-paciente-expediente {
            background: #f5f5f5;
            padding: 1.5rem;
            border-radius: 8px;
            margin-bottom: 2rem;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
        }
        .dato-expediente {
            display: flex;
            flex-direction: column;
        }
        .dato-expediente span {
            font-size: 0.85rem;
            color: #666;
            font-weight: 600;
            text-transform: uppercase;
            margin-bottom: 0.25rem;
        }
        .dato-expediente strong {
            font-size: 1rem;
            color: #333;
        }
        .tabla-expediente-contenedor {
            max-height: 75vh;
            overflow: auto;
            margin-bottom: 2rem;
        }
        .tabla-expediente {
            width: 100%;
            border-collapse: collapse;
            background: white;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        .tabla-expediente thead {
            background: #2c5aa0;
            color: white;
        }
        .tabla-expediente th {
            padding: 1rem;
            text-align: left;
            font-weight: 600;
            font-size: 0.9rem;
            border-bottom: 2px solid #2c5aa0;
        }
        .tabla-expediente td {
            padding: 0.75rem 1rem;
            border-bottom: 1px solid #e0e0e0;
            font-size: 0.95rem;
        }
        .tabla-expediente tbody tr:hover {
            background: #f9f9f9;
        }
        .dosis-cero {
            background: #fff3cd;
            padding: 0.25rem 0.5rem;
            border-radius: 3px;
            font-size: 0.85rem;
            font-weight: 600;
            color: #856404;
            display: inline-block;
        }
        .sin-aplicaciones {
            text-align: center;
            padding: 2rem;
            background: #f9f9f9;
            border-radius: 8px;
            color: #666;
        }
        .volver-boton {
            display: inline-block;
            margin-bottom: 1rem;
            padding: 0.75rem 1.5rem;
            background: #6c757d;
            color: white;
            text-decoration: none;
            border-radius: 4px;
            font-size: 0.95rem;
            transition: background 0.3s;
        }
        .volver-boton:hover {
            background: #5a6268;
        }
    </style>
</head>
<body>
    <main class="expediente-contenedor">
        <a href="index.php" class="volver-boton">← Volver</a>

        <header class="encabezado-registro" style="margin-bottom: 2rem;">
            <div>
                <span class="sobrelinea-registro">EXPEDIENTE DE VACUNACIÓN</span>
                <h1>Historial completo del paciente</h1>
                <p>Todas las vacunas aplicadas en esta unidad, independientemente del censo actual.</p>
            </div>
        </header>

        <section class="datos-paciente-expediente">
            <div class="dato-expediente">
                <span>Nombre completo</span>
                <strong><?php echo htmlspecialchars($paciente["ap_pat"] . " " . $paciente["ap_mat"] . " " . $paciente["nombres"], ENT_QUOTES, "UTF-8"); ?></strong>
            </div>
            <div class="dato-expediente">
                <span>Fecha de nacimiento</span>
                <strong><?php echo htmlspecialchars($paciente["fecha_nacimiento"], ENT_QUOTES, "UTF-8"); ?></strong>
            </div>
            <div class="dato-expediente">
                <span>CURP</span>
                <strong><?php echo htmlspecialchars($paciente["curp"] ?? "No registrado", ENT_QUOTES, "UTF-8"); ?></strong>
            </div>
            <div class="dato-expediente">
                <span>Sexo</span>
                <strong><?php echo htmlspecialchars($paciente["sexo"] ?? "No especificado", ENT_QUOTES, "UTF-8"); ?></strong>
            </div>
        </section>

        <section>
            <h2>Aplicaciones de vacunas</h2>
            <?php if (count($aplicaciones) === 0): ?>
                <div class="sin-aplicaciones">
                    <p>Este paciente no tiene vacunas registradas.</p>
                </div>
            <?php else: ?>
                <p style="margin-bottom: 1rem; color: #666;">
                    Total de aplicaciones registradas: <strong><?php echo count($aplicaciones); ?></strong>
                </p>
                <div class="tabla-expediente-contenedor">
                    <table class="tabla-expediente">
                        <thead>
                            <tr>
                                <th>Fecha de aplicación</th>
                                <th>Biológico</th>
                                <th>Dosis</th>
                                <th>Presentación</th>
                                <th>Número de lote</th>
                                <th>Caducidad del lote</th>
                                <th>Esquema</th>
                                <th>Observaciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($aplicaciones as $aplicacion): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars(formatoFecha($aplicacion["fecha_aplicacion"]), ENT_QUOTES, "UTF-8"); ?></td>
                                    <td><?php echo htmlspecialchars($aplicacion["nombre_biologico"], ENT_QUOTES, "UTF-8"); ?></td>
                                    <td>
                                        <?php echo htmlspecialchars($aplicacion["nombre_dosis"], ENT_QUOTES, "UTF-8"); ?>
                                        <?php if ($aplicacion["dosis_cero"]): ?>
                                            <span class="dosis-cero">Dosis 0</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($aplicacion["nombre_presentacion"] ?? "—", ENT_QUOTES, "UTF-8"); ?></td>
                                    <td><?php echo htmlspecialchars($aplicacion["numero_lote"] ?? "Solo registro", ENT_QUOTES, "UTF-8"); ?></td>
                                    <td><?php echo htmlspecialchars($aplicacion["fecha_caducidad"] ?? "—", ENT_QUOTES, "UTF-8"); ?></td>
                                    <td><?php echo htmlspecialchars($aplicacion["nombre_esquema"], ENT_QUOTES, "UTF-8"); ?></td>
                                    <td><?php echo htmlspecialchars($aplicacion["observaciones"] ?? "—", ENT_QUOTES, "UTF-8"); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <div style="margin-top: 2rem; padding-top: 2rem; border-top: 1px solid #e0e0e0;">
            <a href="index.php" class="volver-boton">← Volver a búsqueda de pacientes</a>
        </div>
    </main>
</body>
</html>
