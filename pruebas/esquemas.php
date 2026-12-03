<?php
// Comprueba la importación de esquemas, su reimportación segura y el alcance por unidad.
require_once __DIR__ . "/../config/conexion_unidad.php";
require_once __DIR__ . "/../exportar_importar/esquemas_funciones.php";
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conexion = conexionAbrirUnidad();

$sql = [
    "CREATE TEMPORARY TABLE ESQUEMA (id_esquema INT PRIMARY KEY, nombre_esquema VARCHAR(100)) ENGINE=InnoDB",
    "CREATE TEMPORARY TABLE CENSO (id_censo INT PRIMARY KEY, nombre_censo VARCHAR(100), id_esquema INT) ENGINE=InnoDB",
    "CREATE TEMPORARY TABLE BIOLOGICO (id_biologico INT PRIMARY KEY, nombre_biologico VARCHAR(100)) ENGINE=InnoDB",
    "CREATE TEMPORARY TABLE DOSIS (id_dosis INT PRIMARY KEY, nombre_dosis VARCHAR(100)) ENGINE=InnoDB",
    "CREATE TEMPORARY TABLE ESQUEMA_BIOLOGICO (id_esquema_biologico INT PRIMARY KEY, id_esquema INT, id_biologico INT) ENGINE=InnoDB",
    "CREATE TEMPORARY TABLE ESQUEMA_BIOLOGICO_DOSIS (id_esquema_biologico_dosis INT PRIMARY KEY, id_esquema_biologico INT, id_dosis INT) ENGINE=InnoDB",
    "CREATE TEMPORARY TABLE PRESENTACION (id_presentacion INT PRIMARY KEY, id_biologico INT, nombre_presentacion VARCHAR(100), dosis_por_frasco INT, ml_por_dosis DECIMAL(8,2)) ENGINE=InnoDB",
    "CREATE TEMPORARY TABLE CENSO_CONFIGURACION (id_censo INT PRIMARY KEY, edad_minima INT, edad_maxima INT NULL, sexo CHAR(1) NULL, embarazo INT NULL, poblacion_indigena_afromexicana INT NULL, migrante INT NULL, personal_salud INT NULL, jornalero_agricola INT NULL) ENGINE=InnoDB",
    "CREATE TEMPORARY TABLE PACIENTE (id_paciente VARCHAR(36) PRIMARY KEY, fecha_nacimiento DATE, sexo CHAR(1), embarazo INT, poblacion_indigena_afromexicana INT, estatus_migratorio VARCHAR(30), personal_salud INT, jornalero_agricola INT) ENGINE=InnoDB",
    "CREATE TEMPORARY TABLE PACIENTE_CENSO (id_paciente_censo INT PRIMARY KEY, id_paciente VARCHAR(36), id_censo INT, id_unidad INT) ENGINE=InnoDB",
    "CREATE TEMPORARY TABLE LOTE (id_lote INT PRIMARY KEY, numero_lote VARCHAR(50), fecha_caducidad DATE) ENGINE=InnoDB",
    "CREATE TEMPORARY TABLE APLICACION_VACUNA (id_aplicacion_vacuna INT PRIMARY KEY, id_paciente VARCHAR(36), id_esquema_biologico_dosis INT, id_unidad INT, id_lote INT, fecha_aplicacion DATE, dosis_cero INT, observaciones VARCHAR(100)) ENGINE=InnoDB",
    "INSERT INTO ESQUEMA VALUES (1,'Anterior')",
    "INSERT INTO CENSO VALUES (1,'Anterior',1)",
    "INSERT INTO CENSO_CONFIGURACION VALUES (1,0,120,NULL,NULL,NULL,NULL,NULL,NULL)",
    "INSERT INTO BIOLOGICO VALUES (1,'Biologico ficticio')",
    "INSERT INTO DOSIS VALUES (1,'Primera')",
    "INSERT INTO ESQUEMA_BIOLOGICO VALUES (1,1,1)",
    "INSERT INTO ESQUEMA_BIOLOGICO_DOSIS VALUES (1,1,1)",
    "INSERT INTO LOTE VALUES (1,'FICTICIO','2030-01-01')",
    "INSERT INTO APLICACION_VACUNA VALUES (1,'uno',1,1,1,'2024-01-01',0,''),(2,'dos',1,2,1,'2024-02-01',0,'')",
    "INSERT INTO PACIENTE VALUES ('uno','2000-01-01','M',0,0,'No aplica',0,0),('dos','2000-01-01','M',0,0,'No aplica',0,0),('tres','2000-01-01','F',0,0,'No aplica',0,0)",
    "INSERT INTO PACIENTE_CENSO VALUES (1,'uno',1,1),(2,'dos',1,2),(3,'tres',1,1)"
];
foreach ($sql as $sentencia) {
    $conexion->query($sentencia);
}
$paquete = [
    "formato" => "sistema-vacunacion-esquema", "version" => 1,
    "catalogos" => [
        "ESQUEMA" => [["id_esquema" => 2, "nombre_esquema" => "Nuevo"]],
        "CENSO" => [["id_censo" => 2, "nombre_censo" => "Nuevo", "id_esquema" => 2]],
        "BIOLOGICO" => [["id_biologico" => 1, "nombre_biologico" => "Biologico ficticio"]],
        "DOSIS" => [["id_dosis" => 1, "nombre_dosis" => "Primera"]],
        "ESQUEMA_BIOLOGICO" => [["id_esquema_biologico" => 2, "id_esquema" => 2, "id_biologico" => 1]],
        "ESQUEMA_BIOLOGICO_DOSIS" => [["id_esquema_biologico_dosis" => 2, "id_esquema_biologico" => 2, "id_dosis" => 1]]
    ],
    "configuracion" => [["id_censo" => 2, "edad_minima" => 0, "edad_maxima" => 120, "sexo" => "M",
        "embarazo" => null, "poblacion_indigena_afromexicana" => null, "migrante" => null,
        "personal_salud" => null, "jornalero_agricola" => null]],
    "presentaciones" => []
];
/** Verifica una condición de prueba y reporta el caso esperado si falla. */
function verificar(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}
/** Ejecuta una importación de esquema dentro de una transacción de prueba. */
function importarPrueba(mysqli $conexion, array $paquete, int $unidad): int
{
    $conexion->begin_transaction();
    try {
        $resultado = esquemasAplicarPaquete($conexion, $paquete, $unidad);
        $conexion->commit();
        return $resultado;
    } catch (Throwable $e) {
        $conexion->rollback();
        throw $e;
    }
}
/** Comprueba que un paquete inválido se rechace con el motivo esperado. */
function rechazarPrueba(mysqli $conexion, array $paquete, string $mensaje): void
{
    try {
        importarPrueba($conexion, $paquete, 1);
    } catch (Throwable $e) {
        verificar(str_contains($e->getMessage(), $mensaje), "Rechazo inesperado: " . $e->getMessage());
        return;
    }
    throw new RuntimeException("Se esperaba un rechazo del paquete.");
}

verificar(censoDeterminarId($conexion, "2000-01-01", "M", 0, 0, 0, 0, 0) === 1, "Regla inicial inválida.");
verificar(importarPrueba($conexion, $paquete, 1) === 1, "No se reasignó exactamente un paciente.");
$asignaciones = $conexion->query("SELECT id_censo FROM PACIENTE_CENSO ORDER BY id_paciente_censo")->fetch_all(MYSQLI_NUM);
verificar(array_map(static fn($fila) => (int)$fila[0], $asignaciones) === [2, 1, 1], "La reasignación afectó a otra unidad o población.");
verificar(importarPrueba($conexion, $paquete, 1) === 0, "La reimportación no fue segura.");
verificar((int)$conexion->query("SELECT COUNT(*) AS n FROM ESQUEMA")->fetch_assoc()["n"] === 2, "La reimportación modificó los esquemas.");
verificar(importarPrueba($conexion, $paquete, 2) === 1, "No se reasignó la segunda unidad.");
$conexion->query("INSERT INTO PACIENTE_CENSO VALUES (4,'inexistente',1,1)");
rechazarPrueba($conexion, $paquete, "paciente inexistente");
$conexion->query("DELETE FROM PACIENTE_CENSO WHERE id_paciente_censo = 4");
$fuente = file_get_contents(__DIR__ . "/../vacunacion/registrar_vacuna.php");
verificar((bool)preg_match('/\$sqlVerificarDuplicado = "([^"]+)";/s', $fuente, $consulta), "No se encontró la consulta de duplicados.");
$stmt = $conexion->prepare($consulta[1]);
foreach ([["uno", 1, 1, 1], ["uno", 2, 1, 0], ["uno", 1, 2, 0], ["tres", 1, 1, 0]] as [$paciente, $idDosis, $idBio, $esperado]) {
    $stmt->bind_param("sii", $paciente, $idDosis, $idBio);
    $stmt->execute();
    verificar((int)$stmt->get_result()->fetch_assoc()["cantidad"] === $esperado, "Reconocimiento de dosis incorrecto.");
}
$stmt->close();
$fuente = file_get_contents(__DIR__ . "/../censo/index.php");
verificar((bool)preg_match('/\$sql = "\s*(SELECT\s+av\.id_aplicacion_vacuna,.*?ORDER BY av\.fecha_aplicacion ASC, av\.id_aplicacion_vacuna ASC)\s*";/s', $fuente, $consulta), "No se encontró la consulta del censo.");
$consultaCenso = str_replace(['$idUnidad', '$listaIds'], ["1", "'uno','dos'"], $consulta[1]);
$filas = $conexion->query($consultaCenso)->fetch_all(MYSQLI_ASSOC);
verificar(count($filas) === 1 && (int)$filas[0]["id_biologico"] === 1 && (int)$filas[0]["id_dosis"] === 1,
    "El censo no reconoció la aplicación o mezcló unidades.");
$diferente = $paquete;
$diferente["catalogos"]["ESQUEMA"][0]["nombre_esquema"] = "Diferente";
rechazarPrueba($conexion, $diferente, "diferencia");

$conflicto = $paquete;
$conflicto["catalogos"]["ESQUEMA"][0]["id_esquema"] = 3;
$conflicto["catalogos"]["CENSO"][0]["id_censo"] = 3;
$conflicto["catalogos"]["CENSO"][0]["id_esquema"] = 3;
$conflicto["catalogos"]["ESQUEMA_BIOLOGICO"][0]["id_esquema"] = 3;
$conflicto["configuracion"][0]["id_censo"] = 3;
$conflicto["catalogos"]["BIOLOGICO"][0]["nombre_biologico"] = "Diferente";
rechazarPrueba($conexion, $conflicto, "diferencia");
verificar((int)$conexion->query("SELECT COUNT(*) AS n FROM ESQUEMA WHERE id_esquema=3")->fetch_assoc()["n"] === 0, "El conflicto dejó datos parciales.");

$empate = $conflicto;
$empate["catalogos"]["BIOLOGICO"][0]["nombre_biologico"] = "Biologico ficticio";
$empate["catalogos"]["ESQUEMA_BIOLOGICO"][0]["id_esquema_biologico"] = 3;
$empate["catalogos"]["ESQUEMA_BIOLOGICO_DOSIS"][0]["id_esquema_biologico_dosis"] = 3;
$empate["catalogos"]["ESQUEMA_BIOLOGICO_DOSIS"][0]["id_esquema_biologico"] = 3;
rechazarPrueba($conexion, $empate, "más de un censo");
verificar((int)$conexion->query("SELECT COUNT(*) AS n FROM ESQUEMA WHERE id_esquema=3")->fetch_assoc()["n"] === 0, "El empate dejó datos parciales.");

$nuevo = $paquete;
$nuevo["catalogos"]["ESQUEMA"][0]["id_esquema"] = 3;
$nuevo["catalogos"]["CENSO"][0]["id_censo"] = 3;
$nuevo["catalogos"]["CENSO"][0]["id_esquema"] = 3;
$nuevo["catalogos"]["BIOLOGICO"][] = ["id_biologico" => 3, "nombre_biologico" => "Biologico nuevo del esquema"];
$nuevo["catalogos"]["ESQUEMA_BIOLOGICO"][0] = ["id_esquema_biologico" => 3, "id_esquema" => 3, "id_biologico" => 3];
$nuevo["catalogos"]["ESQUEMA_BIOLOGICO_DOSIS"][0] = ["id_esquema_biologico_dosis" => 3, "id_esquema_biologico" => 3, "id_dosis" => 1];
$nuevo["configuracion"][0]["id_censo"] = 3;
$nuevo["configuracion"][0]["sexo"] = "F";
$nuevo["configuracion"][0]["embarazo"] = 1;
$nuevo["presentaciones"][] = ["id_presentacion" => 3, "id_biologico" => 3, "nombre_presentacion" => "Presentacion nueva",
    "dosis_por_frasco" => 1, "ml_por_dosis" => "0.50"];
verificar(importarPrueba($conexion, $nuevo, 1) === 0, "La importación del nuevo biológico alteró pacientes no elegibles.");
verificar((int)$conexion->query("SELECT COUNT(*) AS n FROM BIOLOGICO WHERE id_biologico=3")->fetch_assoc()["n"] === 1,
    "No se importó el biológico nuevo del esquema.");
verificar((int)$conexion->query("SELECT COUNT(*) AS n FROM PRESENTACION WHERE id_presentacion=3")->fetch_assoc()["n"] === 1,
    "No se importó la presentación del biológico nuevo.");
verificar(importarPrueba($conexion, $nuevo, 1) === 0, "La reimportación del biológico nuevo falló.");

$conflictoCatalogo = $paquete;
array_unshift($conflictoCatalogo["catalogos"]["BIOLOGICO"], ["id_biologico" => 4, "nombre_biologico" => "Biologico adicional"]);
$conflictoCatalogo["catalogos"]["BIOLOGICO"][1]["nombre_biologico"] = "Biologico diferente";
rechazarPrueba($conexion, $conflictoCatalogo, "diferencia");
verificar((int)$conexion->query("SELECT COUNT(*) AS n FROM BIOLOGICO WHERE id_biologico=4")->fetch_assoc()["n"] === 0,
    "El conflicto del catálogo dejó biológicos parcialmente importados.");
$conflictoPresentacion = $paquete;
$conflictoPresentacion["catalogos"]["BIOLOGICO"][] = ["id_biologico" => 4, "nombre_biologico" => "Biologico adicional"];
$conflictoPresentacion["presentaciones"][] = ["id_presentacion" => 3, "id_biologico" => 4,
    "nombre_presentacion" => "Presentacion diferente", "dosis_por_frasco" => 1, "ml_por_dosis" => "0.50"];
rechazarPrueba($conexion, $conflictoPresentacion, "tiene datos distintos");
verificar((int)$conexion->query("SELECT COUNT(*) AS n FROM BIOLOGICO WHERE id_biologico=4")->fetch_assoc()["n"] === 0,
    "El conflicto de presentación dejó biológicos parcialmente importados.");
$presentacionInvalida = $paquete;
$presentacionInvalida["presentaciones"][] = ["id_presentacion" => 4, "id_biologico" => 99];
rechazarPrueba($conexion, $presentacionInvalida, "no está en el catálogo");

if (($argv[1] ?? "") === "--exportar") {
    $conexion->query("INSERT INTO BIOLOGICO VALUES (2,'Biologico sin esquema')");
    $conexion->query("INSERT INTO PRESENTACION VALUES (2,2,'Presentacion sin esquema',1,0.50)");
    $_SERVER["REQUEST_METHOD"] = "GET";
    require_once __DIR__ . "/../config/seguridad.php";
    $_SESSION["id_usuario"] = 1;
    $_SESSION["nombre_rol"] = "Personal de unidad";
    $conexionTemporal = $conexion;
    require_once __DIR__ . "/../config/conexion.php";
    $conexion = $conexionTemporal;
    $_SESSION["nombre_rol"] = "Administrador";
    $_SERVER["REQUEST_METHOD"] = "POST";
    $_POST = [
        "token" => hash_hmac("sha256", "exportar_esquema", $_SESSION["form_guard_secret"]),
        "censo" => "2",
        "contrasena" => "clave-ficticia-de-prueba",
        "confirmacion" => "clave-ficticia-de-prueba"
    ];
    require __DIR__ . "/../exportar_importar/exportar_esquema.php";
    exit;
}

$proceso = proc_open([PHP_BINARY, "-d", "display_startup_errors=0", "-d", "display_errors=0", __FILE__, "--exportar"], [
    0 => ["pipe", "r"], 1 => ["pipe", "w"], 2 => ["pipe", "w"]
], $tuberias);
verificar(is_resource($proceso), "No se pudo iniciar la prueba de exportación.");
fclose($tuberias[0]);
$contenido = stream_get_contents($tuberias[1]);
$errores = stream_get_contents($tuberias[2]);
fclose($tuberias[1]);
fclose($tuberias[2]);
verificar(proc_close($proceso) === 0, "Falló la exportación de prueba: " . $errores);
$sobre = json_decode($contenido, true, 32, JSON_THROW_ON_ERROR);
$descifrado = importacionDescifrarSobre($sobre, "clave-ficticia-de-prueba", "sistema-vacunacion-esquema:v1");
verificar((int)$descifrado["catalogos"]["ESQUEMA"][0]["id_esquema"] === 2, "El paquete exportado no contiene el esquema solicitado.");
verificar(in_array("Biologico sin esquema", array_column($descifrado["catalogos"]["BIOLOGICO"], "nombre_biologico"), true),
    "El paquete no contiene el biológico ajeno al esquema.");
verificar(in_array("Presentacion sin esquema", array_column($descifrado["presentaciones"], "nombre_presentacion"), true),
    "El paquete no contiene la presentación ajena al esquema.");
verificar(importarPrueba($conexion, $descifrado, 1) === 0, "No se pudo importar el archivo exportado.");
verificar((int)$conexion->query("SELECT COUNT(*) AS n FROM BIOLOGICO WHERE id_biologico=2")->fetch_assoc()["n"] === 1,
    "No se importó el biológico ajeno al esquema.");
verificar((int)$conexion->query("SELECT COUNT(*) AS n FROM PRESENTACION WHERE id_presentacion=2")->fetch_assoc()["n"] === 1,
    "No se importó la presentación ajena al esquema.");
verificar(importarPrueba($conexion, $descifrado, 1) === 0, "La reimportación del catálogo completo falló.");
try {
    importacionDescifrarSobre($sobre, "contraseña-incorrecta", "sistema-vacunacion-esquema:v1");
    throw new RuntimeException("Se aceptó una contraseña incorrecta.");
} catch (RuntimeException $e) {
    verificar(str_contains($e->getMessage(), "No se pudo descifrar"), $e->getMessage());
}
echo "Correcto: exportación cifrada, importación, reasignación por unidad, reimportación, conflictos y rollback.\n";
$conexion->close();
