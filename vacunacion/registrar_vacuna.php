<?php
require_once __DIR__ . "/../config/seguridad.php";

if(!isset($_SESSION["id_usuario"])) {
    header("Location: ../login.php");
    exit();
}
$id_usuario = (int)$_SESSION["id_usuario"];

require_once "../config/conexion.php";
if (!isset($conexion)) {
    die("Error: no se pudo establecer la conexión a la base de datos.");
}
require_once __DIR__ . "/../config/unidad_contexto.php";
unidadExigirPersonalDeUnidad();
$contextoUnidad = unidadObtenerContexto($conexion);
$idUnidad = $contextoUnidad["id_unidad"];
require_once __DIR__ . "/../Inventario_inicial/funciones.php";
inventarioInicialCrearDetalles($conexion);
require_once __DIR__ . "/antecedentes_funciones.php";
asegurarLoteOpcionalAntecedentes($conexion);
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["id_lote"] ?? "") !== "solo_registro") {
    inventarioInicialExigirConfirmado($conexion, $idUnidad, $_POST["fecha_aplicacion"] ?? null);
}
unidadAsegurarUnidadEnPacienteCenso($conexion);
require_once __DIR__ . "/funciones_vph.php";
asegurarEsquemaVph($conexion);
asegurarClasificacionHepatitisB($conexion);
asegurarClasificacionSr($conexion);
asegurarClasificacionVaricelaHepatitisA($conexion);
asegurarClasificacionDpt($conexion);

// Este flujo valida el paciente, el esquema y el lote antes de guardar una aplicación vacunal.
// =========================================================
// VERIFICAR PACIENTE
// =========================================================

if(!isset($_GET["id"]) || empty($_GET["id"])) {
    header("Location: index.php");
    exit();
}

$id_paciente = $_GET["id"];

$errorAplicacion = ($_GET["error"] ?? "") === "dosis_duplicada"
    ? "Esta dosis de la vacuna ya ha sido aplicada a este paciente."
    : "";

/** Normaliza nombres para comparar biológicos sin depender de acentos o separadores. */
function normalizarNombreBiologico($nombre)
{
    $nombre = mb_strtoupper(trim((string)$nombre), "UTF-8");
    $nombre = strtr($nombre, [
        "Á" => "A",
        "É" => "E",
        "Í" => "I",
        "Ó" => "O",
        "Ú" => "U",
        "Ü" => "U",
        "Ñ" => "N"
    ]);

    return preg_replace('/[^A-Z0-9]+/', '', $nombre);
}

/** Resuelve un alias solo cuando coincide con un único biológico del catálogo. */
function buscarIdBiologicoPorAlias($biologicos, $aliases)
{
    $aliasesNormalizados = array_map("normalizarNombreBiologico", $aliases);
    $idsEncontrados = [];

    foreach ($biologicos as $biologico) {
        if (in_array(
            normalizarNombreBiologico($biologico["nombre_biologico"]),
            $aliasesNormalizados,
            true
        )) {
            $idsEncontrados[(int)$biologico["id_biologico"]] = true;
        }
    }

    return count($idsEncontrados) === 1
        ? (int)array_key_first($idsEncontrados)
        : null;
}

/** Devuelve la edad cumplida en días, o null si la fecha de nacimiento no es válida. */
function edadActualEnDias($fechaNacimiento)
{
    try {
        $nacimiento = DateTimeImmutable::createFromFormat("!Y-m-d", (string)$fechaNacimiento);
        $hoy = new DateTimeImmutable("today");
        if (
            !$nacimiento ||
            $nacimiento->format("Y-m-d") !== $fechaNacimiento ||
            $nacimiento > $hoy
        ) {
            return null;
        }

        return $nacimiento->diff($hoy)->days;
    } catch (Throwable $e) {
        return null;
    }
}


// =========================================================
// OBTENER PACIENTE + CENSO + ESQUEMA
// =========================================================

$sqlPaciente = "SELECT
                    p.id_paciente,
                    p.ap_pat,
                    p.ap_mat,
                    p.nombres,
                    p.fecha_nacimiento,
                    p.sexo,
                    p.personal_salud,
                    p.curp,
                    c.id_censo,
                    c.nombre_censo,
                    e.id_esquema,
                    e.nombre_esquema
                FROM PACIENTE p
                INNER JOIN PACIENTE_CENSO pc
                    ON p.id_paciente = pc.id_paciente
                INNER JOIN CENSO c
                    ON pc.id_censo = c.id_censo
                INNER JOIN ESQUEMA e
                    ON c.id_esquema = e.id_esquema
                WHERE p.id_paciente = ? AND pc.id_unidad = ?";

$stmtPaciente = $conexion->prepare($sqlPaciente);

if(!$stmtPaciente) {
    die("Error al preparar consulta del paciente: " . $conexion->error);
}

$stmtPaciente->bind_param("si", $id_paciente, $idUnidad);
$stmtPaciente->execute();

$resultadoPaciente = $stmtPaciente->get_result();

if($resultadoPaciente->num_rows === 0) {
    die("Paciente no encontrado o no tiene un censo asignado.");
}

$paciente = $resultadoPaciente->fetch_assoc();
$edadDiasPaciente = edadActualEnDias($paciente["fecha_nacimiento"]);

$stmtPaciente->close();


// =========================================================
// OBTENER VACUNAS DEL ESQUEMA DEL PACIENTE
// =========================================================

$sqlVacunas = "SELECT DISTINCT
                    b.id_biologico,
                    b.nombre_biologico,
                    eb.id_esquema
               FROM ESQUEMA_BIOLOGICO eb
               INNER JOIN BIOLOGICO b
                    ON eb.id_biologico = b.id_biologico
               ORDER BY b.nombre_biologico";

$resultadoVacunas = $conexion->query($sqlVacunas);
if (!$resultadoVacunas) {
    die("Error al preparar consulta de vacunas: " . $conexion->error);
}
$vacunasArray = $resultadoVacunas->fetch_all(MYSQLI_ASSOC);


// =========================================================
// OBTENER TODAS LAS RELACIONES ESQUEMA-BIOLOGICO-DOSIS
// =========================================================

$sqlDosis = "SELECT
                ebd.id_esquema_biologico_dosis,
                eb.id_esquema,
                eb.id_biologico,
                e.nombre_esquema,
                d.id_dosis,
                d.nombre_dosis
             FROM ESQUEMA_BIOLOGICO_DOSIS ebd
             INNER JOIN ESQUEMA_BIOLOGICO eb
                  ON ebd.id_esquema_biologico = eb.id_esquema_biologico
             INNER JOIN DOSIS d
                  ON ebd.id_dosis = d.id_dosis
             INNER JOIN ESQUEMA e ON e.id_esquema = eb.id_esquema
             ORDER BY eb.id_biologico, ebd.id_esquema_biologico_dosis";

$resultadoDosis = $conexion->query($sqlDosis);
if (!$resultadoDosis) {
    die("Error al preparar consulta de dosis: " . $conexion->error);
}


// =========================================================
// OBTENER LOTES
// =========================================================

$sqlLotes = "SELECT
                l.id_lote,
                l.numero_lote,
                l.fecha_caducidad,
                p.id_biologico,
                b.nombre_biologico,
                p.nombre_presentacion
             FROM LOTE l
             INNER JOIN PRESENTACION p
                  ON l.id_presentacion = p.id_presentacion
             INNER JOIN BIOLOGICO b
                  ON p.id_biologico = b.id_biologico
             ORDER BY b.nombre_biologico, l.fecha_caducidad";

$resultadoLotes = $conexion->query($sqlLotes);

if(!$resultadoLotes) {
    die("Error al consultar lotes: " . $conexion->error);
}

$lotesArray = [];
while ($lote = $resultadoLotes->fetch_assoc()) {
    $lotesArray[] = [
        "id_lote" => $lote["id_lote"],
        "id_biologico" => $lote["id_biologico"],
        "numero_lote" => $lote["numero_lote"],
        "fecha_caducidad" => $lote["fecha_caducidad"],
        "nombre_biologico" => $lote["nombre_biologico"],
        "nombre_presentacion" => $lote["nombre_presentacion"]
    ];
}
$resultadoLotes->free();


// =========================================================
// OBTENER BIOLOGICOS
// =========================================================

$sqlBiologicos = "SELECT
                    id_biologico,
                    nombre_biologico
                  FROM BIOLOGICO
                  ORDER BY nombre_biologico";

$resultadoBiologicos = $conexion->query($sqlBiologicos);

if(!$resultadoBiologicos) {
    die("Error al consultar biológicos: " . $conexion->error);
}

$biologicosArray = $resultadoBiologicos->fetch_all(MYSQLI_ASSOC);
$idHexavalente = buscarIdBiologicoPorAlias($biologicosArray, [
    "HEXAVALENTE",
    "HEXAVALENTE DPTA HB VPI HIB",
    "HEXAVALENTE ACELULAR"
]);
$idDpt = buscarIdBiologicoPorAlias($biologicosArray, ["DPT"])
    ?? buscarIdBiologicoPorAlias($biologicosArray, ["123 DPT"]);
$idTdpa = buscarIdBiologicoPorAlias($biologicosArray, ["TDPA"]);
$idTd = buscarIdBiologicoPorAlias($biologicosArray, ["TD"]);
$idVph = buscarIdBiologicoPorAlias($biologicosArray, ["VPH"]);
$idHepatitisB = buscarIdBiologicoPorAlias($biologicosArray, [
    "ANTIHEPATITIS B",
    "HEPATITIS B"
]);
$idSr = buscarIdBiologicoPorAlias($biologicosArray, ["SR DOBLE VIRAL", "SR"]);
$idSrp = buscarIdBiologicoPorAlias($biologicosArray, ["SRP", "SRP TRIPLE VIRAL", "TRIPLE VIRAL"]);
$idVaricela = buscarIdBiologicoPorAlias($biologicosArray, ["VARICELA"]);
$idHepatitisA = buscarIdBiologicoPorAlias($biologicosArray, ["HEPATITIS A"]);
$categoriasVph = categoriasVph();
$biologicosConPreguntaReemplazo = array_values(array_filter(
    [$idHexavalente, $idTdpa],
    static fn($id) => $id !== null
));

$nacimientoDosisCero = DateTimeImmutable::createFromFormat("!Y-m-d", (string)$paciente["fecha_nacimiento"]);
if (!$nacimientoDosisCero || $nacimientoDosisCero->format("Y-m-d") !== $paciente["fecha_nacimiento"]) {
    die("La fecha de nacimiento del paciente no es válida.");
}
$rangoDosisCero = ["inicio" => null, "fin" => null];
for ($fecha = $nacimientoDosisCero; ; $fecha = $fecha->modify("+1 day")) {
    $edad = $nacimientoDosisCero->diff($fecha);
    if ($edad->y > 0) {
        break;
    }
    if ($edad->m >= 6 && ($edad->m < 11 || $edad->d <= 29)) {
        if ($rangoDosisCero["inicio"] === null) {
            $rangoDosisCero["inicio"] = $fecha->format("Y-m-d");
        }
        $rangoDosisCero["fin"] = $fecha->format("Y-m-d");
    }
}

$reemplazosPorBiologico = [];
if ($idHexavalente !== null && $idDpt !== null) {
    $reemplazosPorBiologico[(string)$idHexavalente][] = $idDpt;
}
if ($idTdpa !== null && $idTd !== null) {
    $reemplazosPorBiologico[(string)$idTdpa][] = $idTd;
}
if ($idTdpa !== null && $idDpt !== null) {
    $reemplazosPorBiologico[(string)$idTdpa][] = $idDpt;
}


// =========================================================
// GUARDAR APLICACIÓN
// =========================================================

if($_SERVER["REQUEST_METHOD"] == "POST") {
    unidadExigirPersonalDeUnidad();

    $id_biologico = $_POST["id_biologico"] ?? "";
    $id_esquema_biologico_dosis = $_POST["id_esquema_biologico_dosis"] ?? "";
    $id_lote = $_POST["id_lote"] ?? "";
    $soloRegistro = $id_lote === "solo_registro";
    $fecha_aplicacion = $_POST["fecha_aplicacion"] ?? "";
    $clasificacionVph = is_string($_POST["clasificacion_vph"] ?? null)
        ? $_POST["clasificacion_vph"]
        : "";
    $clasificacionHepatitisB = is_string($_POST["clasificacion_hepatitis_b"] ?? null)
        ? $_POST["clasificacion_hepatitis_b"]
        : "";
    $clasificacionSr = is_string($_POST["clasificacion_sr"] ?? null)
        ? $_POST["clasificacion_sr"]
        : "";
    $clasificacionVaricelaHepatitisA = is_string($_POST["clasificacion_varicela_hepatitis_a"] ?? null)
        ? $_POST["clasificacion_varicela_hepatitis_a"]
        : "";
    $rezagoVaricela = $_POST["rezago_varicela"] ?? "0";
    if (!is_string($rezagoVaricela) || !in_array($rezagoVaricela, ["0", "1"], true)) {
        die("La opción de rezago de varicela no es válida.");
    }
    $sinAntecedenteDpt = $_POST["sin_antecedente_dpt"] ?? "0";
    if (!is_string($sinAntecedenteDpt) || !in_array($sinAntecedenteDpt, ["0", "1"], true)) {
        die("La opción de antecedente vacunal de DPT no es válida.");
    }
    $sinAntecedenteDptGuardado = null;
    $dosis_cero = $_POST["dosis_cero"] ?? "";
    $id_biologico_indicado = $_POST["id_biologico_indicado"] ?? "";
    $observaciones = is_string($_POST["observaciones"] ?? null)
        ? $_POST["observaciones"]
        : "";
    $reemplazo = is_string($_POST["reemplazo"] ?? null)
        ? $_POST["reemplazo"]
        : "";
    $id_biologico_reemplazo = is_string($_POST["id_biologico_reemplazo"] ?? null)
        ? $_POST["id_biologico_reemplazo"]
        : "";
    $motivo_reemplazo = is_string($_POST["motivo_reemplazo"] ?? null)
        ? trim($_POST["motivo_reemplazo"])
        : "";


    // =====================================================
    // VALIDAR DATOS OBLIGATORIOS
    // =====================================================

    if(
        empty($id_biologico) ||
        empty($id_esquema_biologico_dosis) ||
        empty($fecha_aplicacion)
    ) {
        die("Faltan datos obligatorios para registrar la aplicación.");
    }

    $fechaDosisCero = DateTimeImmutable::createFromFormat("!Y-m-d", (string)$fecha_aplicacion);
    if (!$fechaDosisCero || $fechaDosisCero->format("Y-m-d") !== $fecha_aplicacion) {
        die("La fecha de aplicación no es válida.");
    }
    if ($soloRegistro && ($fecha_aplicacion < $paciente["fecha_nacimiento"] || $fecha_aplicacion > date("Y-m-d"))) {
        die("La fecha del antecedente debe estar entre el nacimiento y el día de hoy.");
    }
    $puedeSerDosisCero = $idSrp !== null
        && (int)$id_biologico === $idSrp
        && $fecha_aplicacion >= $rangoDosisCero["inicio"]
        && $fecha_aplicacion <= $rangoDosisCero["fin"];
    if ($puedeSerDosisCero && !in_array($dosis_cero, ["0", "1"], true)) {
        die("Indique si la aplicación de SRP es dosis cero.");
    }
    if (!$puedeSerDosisCero && $dosis_cero !== "" && $dosis_cero !== "0") {
        die("La dosis cero solo aplica a SRP entre los 6 meses y los 11 meses con 29 días.");
    }
    $dosis_cero = $puedeSerDosisCero ? (int)$dosis_cero : 0;

    $preguntarReemplazo = !$soloRegistro && in_array((int)$id_biologico, $biologicosConPreguntaReemplazo, true);
    if ($preguntarReemplazo && !in_array($reemplazo, ["0", "1"], true)) {
        die("Indique si habrá reemplazo de biológico.");
    }
    if (!$preguntarReemplazo && $reemplazo !== "" && $reemplazo !== "0") {
        die("El reemplazo solo está disponible para hexavalente y Tdpa.");
    }

    if (!$soloRegistro && $idVph !== null && (int)$id_biologico === $idVph) {
        if (!array_key_exists($clasificacionVph, $categoriasVph)) {
            die("Seleccione el grupo de población correspondiente para la aplicación de VPH.");
        }
    } else {
        $clasificacionVph = null;
    }
    if ($idHepatitisB === null || (int)$id_biologico !== $idHepatitisB) {
        $clasificacionHepatitisB = null;
    } elseif (!in_array($clasificacionHepatitisB, ["sin_antecedente", "riesgo"], true)) {
        $clasificacionHepatitisB = null;
    }
    if (!$soloRegistro && $idSr !== null && (int)$id_biologico === $idSr) {
        if (!in_array($clasificacionSr, ["personal_educativo", "otro"], true)) {
            die("Indica si la persona pertenece al personal educativo para la aplicación de SR.");
        }
    } else {
        $clasificacionSr = null;
    }
    if ($soloRegistro) {
        $clasificacionVaricelaHepatitisA = null;
    } elseif ($idVaricela !== null && (int)$id_biologico === $idVaricela) {
        $clasificacionVaricelaHepatitisA = $rezagoVaricela === "1" ? "rezago" : "rutina";
    } elseif ($idHepatitisA !== null && (int)$id_biologico === $idHepatitisA) {
        if ($clasificacionVaricelaHepatitisA === "") {
            $clasificacionVaricelaHepatitisA = "rutina";
        }
        if (!in_array($clasificacionVaricelaHepatitisA, ["rutina", "rezago", "riesgo"], true)) {
            die("Selecciona una clasificación válida para Hepatitis A.");
        }
    } else {
        $clasificacionVaricelaHepatitisA = null;
    }
    if ($rezagoVaricela === "1" && ($idVaricela === null || (int)$id_biologico !== $idVaricela)) {
        die("La opción de rezago de varicela solo aplica a esa vacuna.");
    }

    $idBiologicoLote = (int)$id_biologico;
    if ($reemplazo === "1") {
        $reemplazosPermitidos = $reemplazosPorBiologico[(string)$id_biologico] ?? [];
        if (
            $id_biologico_reemplazo === "" ||
            !in_array((int)$id_biologico_reemplazo, $reemplazosPermitidos, true) ||
            $motivo_reemplazo === ""
        ) {
            die("Seleccione un biológico de reemplazo permitido e indique el motivo.");
        }
        if (mb_strlen($motivo_reemplazo, "UTF-8") > 250) {
            die("El motivo del reemplazo no debe superar 250 caracteres.");
        }

        $idBiologicoLote = (int)$id_biologico_reemplazo;
        $observaciones = trim($observaciones);
        $observaciones = ($observaciones === "" ? "" : $observaciones . "\n")
            . "[reemplazo: " . $motivo_reemplazo . "]";
    } elseif (trim($observaciones) !== "") {
        $observaciones = trim($observaciones);
    }

    if (mb_strlen($observaciones, "UTF-8") > 500) {
        die("Las observaciones, incluido el motivo del reemplazo, no deben superar 500 caracteres.");
    }

    if (empty($id_lote)) {
        die("Seleccione un lote del biológico que se aplicó.");
    }

    // =====================================================
    // BIOLOGICO INDICADO
    // =====================================================

    if($id_biologico_indicado === "") {
        $id_biologico_indicado = null;
    }


    // =====================================================
    // VALIDAR QUE LA VACUNA PERTENEZCA AL ESQUEMA
    // =====================================================

    $sqlValidar = "SELECT
                        ebd.id_esquema_biologico_dosis,
                        ebd.id_dosis,
                        d.nombre_dosis
                   FROM ESQUEMA_BIOLOGICO_DOSIS ebd
                   INNER JOIN ESQUEMA_BIOLOGICO eb
                        ON ebd.id_esquema_biologico = eb.id_esquema_biologico
                   INNER JOIN DOSIS d ON d.id_dosis = ebd.id_dosis
                   WHERE ebd.id_esquema_biologico_dosis = ?
                   " . ($soloRegistro ? "" : "AND eb.id_esquema = ?") . "
                   AND eb.id_biologico = ?";

    $stmtValidar = $conexion->prepare($sqlValidar);

    if(!$stmtValidar) {
        die("Error al validar vacuna: " . $conexion->error);
    }

    if ($soloRegistro) {
        $stmtValidar->bind_param("ii", $id_esquema_biologico_dosis, $id_biologico);
    } else {
        $stmtValidar->bind_param("iii", $id_esquema_biologico_dosis, $paciente["id_esquema"], $id_biologico);
    }

    $stmtValidar->execute();

    $resultadoValidar = $stmtValidar->get_result();

    if($resultadoValidar->num_rows === 0) {
        die("La vacuna o dosis seleccionada no corresponde al esquema del paciente.");
    }

    $dosisValidada = $resultadoValidar->fetch_assoc();
    $stmtValidar->close();
    if (
        !$soloRegistro
        && $idVph !== null
        && (int)$id_biologico === $idVph
        && obtenerRenglonVph($clasificacionVph, $dosisValidada["nombre_dosis"]) === null
    ) {
        die("La dosis seleccionada no corresponde al grupo de población VPH.");
    }
    if (!$soloRegistro && $idHepatitisB !== null && (int)$id_biologico === $idHepatitisB) {
        $esDosisPrimeraSegunda = obtenerRenglonHepatitisB(
            "riesgo",
            $dosisValidada["nombre_dosis"]
        ) !== null;
        $nacimientoHepatitisB = DateTimeImmutable::createFromFormat(
            "!Y-m-d",
            (string)$paciente["fecha_nacimiento"]
        );
        $aplicacionHepatitisB = DateTimeImmutable::createFromFormat(
            "!Y-m-d",
            (string)$fecha_aplicacion
        );
        if (
            !$nacimientoHepatitisB
            || !$aplicacionHepatitisB
            || $nacimientoHepatitisB->format("Y-m-d") !== $paciente["fecha_nacimiento"]
            || $aplicacionHepatitisB->format("Y-m-d") !== $fecha_aplicacion
        ) {
            die("La fecha de nacimiento o de aplicación no es válida para clasificar Hepatitis B.");
        }
        $edadEnDiasHepatitisB = $nacimientoHepatitisB && $aplicacionHepatitisB
            && $nacimientoHepatitisB <= $aplicacionHepatitisB
            ? (int)$nacimientoHepatitisB->diff($aplicacionHepatitisB)->days
            : null;
        $esHepatitisBNeonatal = $edadEnDiasHepatitisB !== null
            && $edadEnDiasHepatitisB <= 7
            && normalizarNombreBiologico($dosisValidada["nombre_dosis"]) === "UNICA";
        $personalSalud = (int)$paciente["personal_salud"] === 1;

        if ($esDosisPrimeraSegunda && !$personalSalud && !$esHepatitisBNeonatal) {
            if ($clasificacionHepatitisB === null) {
                die("Indica si la aplicación de Hepatitis B es para una persona sin antecedente vacunal o población en riesgo.");
            }
            if (
                $clasificacionHepatitisB === "sin_antecedente"
                && (new DateTimeImmutable($paciente["fecha_nacimiento"]))->diff(new DateTimeImmutable($fecha_aplicacion))->y < 12
            ) {
                die("La categoría sin antecedente vacunal de Hepatitis B corresponde a mayores de 11 años.");
            }
        } else {
            $clasificacionHepatitisB = null;
        }
    }
    if (
        !$soloRegistro
        && $idVph !== null
        && (int)$id_biologico === $idVph
        && in_array($clasificacionVph, [
            "rezagados",
            "violencia_9_14",
            "violencia_15_19",
            "personas_vih"
        ], true)
    ) {
        $nacimientoVph = DateTimeImmutable::createFromFormat(
            "!Y-m-d",
            (string)$paciente["fecha_nacimiento"]
        );
        $aplicacionVph = DateTimeImmutable::createFromFormat(
            "!Y-m-d",
            (string)$fecha_aplicacion
        );
        if (
            !$nacimientoVph
            || !$aplicacionVph
            || $nacimientoVph->format("Y-m-d") !== $paciente["fecha_nacimiento"]
            || $aplicacionVph->format("Y-m-d") !== $fecha_aplicacion
            || $nacimientoVph > $aplicacionVph
        ) {
            die("La fecha de nacimiento o de aplicación no es válida para clasificar VPH.");
        }
        $edadVph = $nacimientoVph->diff($aplicacionVph)->y;
        $rangosEdadVph = [
            "primaria_11" => [11, 11],
            "rezagados" => [12, 16],
            "violencia_9_14" => [9, 14],
            "violencia_15_19" => [15, 19],
            "personas_vih" => [11, 49]
        ];
        [$edadMinimaVph, $edadMaximaVph] = $rangosEdadVph[$clasificacionVph];
        if ($edadVph < $edadMinimaVph || $edadVph > $edadMaximaVph) {
            die("La edad del paciente no corresponde al grupo VPH seleccionado.");
        }
    }
    if (
        $clasificacionVaricelaHepatitisA !== null
        && normalizarNombreBiologico($dosisValidada["nombre_dosis"]) !== "UNICA"
    ) {
        die("La clasificación seleccionada requiere registrar una dosis única.");
    }
    if (
        $clasificacionVaricelaHepatitisA !== null
        && in_array($clasificacionVaricelaHepatitisA, ["rutina", "rezago"], true)
    ) {
        $nacimientoEdadAplicacion = DateTimeImmutable::createFromFormat(
            "!Y-m-d",
            (string)$paciente["fecha_nacimiento"]
        );
        $fechaEdadAplicacion = DateTimeImmutable::createFromFormat("!Y-m-d", (string)$fecha_aplicacion);
        if (
            !$nacimientoEdadAplicacion
            || !$fechaEdadAplicacion
            || $nacimientoEdadAplicacion->format("Y-m-d") !== $paciente["fecha_nacimiento"]
            || $fechaEdadAplicacion->format("Y-m-d") !== $fecha_aplicacion
            || $nacimientoEdadAplicacion > $fechaEdadAplicacion
        ) {
            die("La fecha de nacimiento o de aplicación no es válida para clasificar la vacuna.");
        }
        $diferenciaEdadAplicacion = $nacimientoEdadAplicacion->diff($fechaEdadAplicacion);
        $edadMesesAplicacion = $diferenciaEdadAplicacion->y * 12 + $diferenciaEdadAplicacion->m;
        if ((int)$id_biologico === $idVaricela) {
            if ($edadMesesAplicacion >= 24 && $edadMesesAplicacion < 60 && $rezagoVaricela !== "1") {
                die("Marca la casilla de rezago para registrar varicela entre los 2 y 4 años.");
            }
            $clasificacionValidaPorEdad = $clasificacionVaricelaHepatitisA === "rutina"
                ? $edadMesesAplicacion >= 12 && $edadMesesAplicacion < 24
                : $edadMesesAplicacion >= 24 && $edadMesesAplicacion < 60;
        } else {
            if (
                $clasificacionVaricelaHepatitisA === "rutina"
                && $edadMesesAplicacion !== 18
            ) {
                die("La clasificación automática de Hepatitis A es para los 18 meses; selecciona rezago o población en riesgo si corresponde.");
            }
            $clasificacionValidaPorEdad = $clasificacionVaricelaHepatitisA === "rutina"
                ? $edadMesesAplicacion === 18
                : $edadMesesAplicacion >= 24 && $edadMesesAplicacion < 60;
        }
        if (!$clasificacionValidaPorEdad) {
            die("La edad del paciente no corresponde a la clasificación seleccionada para la vacuna.");
        }
    }
    if ($sinAntecedenteDpt === "1") {
        if (
            $idDpt === null
            || (int)$id_biologico !== $idDpt
            || !str_contains(
                normalizarNombreBiologico($dosisValidada["nombre_dosis"]),
                "UNICA"
            )
        ) {
            die("La opción de DPT sin antecedente solo aplica a una dosis única de DPT.");
        }
        $nacimientoDpt = DateTimeImmutable::createFromFormat(
            "!Y-m-d",
            (string)$paciente["fecha_nacimiento"]
        );
        $aplicacionDpt = DateTimeImmutable::createFromFormat("!Y-m-d", (string)$fecha_aplicacion);
        if (
            !$nacimientoDpt
            || !$aplicacionDpt
            || $nacimientoDpt->format("Y-m-d") !== $paciente["fecha_nacimiento"]
            || $aplicacionDpt->format("Y-m-d") !== $fecha_aplicacion
            || $nacimientoDpt > $aplicacionDpt
        ) {
            die("La fecha de nacimiento o de aplicación no es válida para clasificar DPT.");
        }
        $edadDpt = $nacimientoDpt->diff($aplicacionDpt)->y;
        if ($edadDpt < 5 || $edadDpt > 6) {
            die("La opción de DPT sin antecedente solo aplica entre los 5 y 6 años.");
        }
        $sinAntecedenteDptGuardado = 1;
    }


    // =====================================================
    // VALIDAR QUE EL LOTE CORRESPONDA A LA VACUNA
    // =====================================================

    if (!$soloRegistro) {
        $sqlValidarLote = "SELECT
                            l.id_lote,
                            p.nombre_presentacion
                       FROM LOTE l
                       INNER JOIN PRESENTACION p
                            ON l.id_presentacion = p.id_presentacion
                       WHERE l.id_lote = ?
                       AND p.id_biologico = ?";

        $stmtValidarLote = $conexion->prepare($sqlValidarLote);

        if(!$stmtValidarLote) {
            die("Error al validar lote: " . $conexion->error);
        }

        $stmtValidarLote->bind_param("ii", $id_lote, $idBiologicoLote);

        $stmtValidarLote->execute();

        $resultadoValidarLote = $stmtValidarLote->get_result();

        if($resultadoValidarLote->num_rows === 0) {
            die("El lote seleccionado no corresponde al biológico elegido para la aplicación.");
        }

        $stmtValidarLote->close();

        if ($idVph !== null && $idBiologicoLote === $idVph) {
            $existenciaVph = obtenerExistenciaVph($conexion, (int)$id_lote, $idUnidad);
            if (!$existenciaVph || (float)$existenciaVph["disponible"] <= 0) {
                die("El lote VPH seleccionado ya no tiene existencias para esta unidad.");
            }
        }
    } else {
        $id_lote = null;
    }



    // =====================================================
    // VALIDAR QUE NO SE HAYA APLICADO LA MISMA DOSIS
    // =====================================================

    $sqlVerificarDuplicado = "SELECT COUNT(*) as cantidad
                              FROM APLICACION_VACUNA av
                              INNER JOIN ESQUEMA_BIOLOGICO_DOSIS anterior
                                  ON anterior.id_esquema_biologico_dosis = av.id_esquema_biologico_dosis
                              INNER JOIN ESQUEMA_BIOLOGICO bio_anterior
                                  ON bio_anterior.id_esquema_biologico = anterior.id_esquema_biologico
                              WHERE av.id_paciente = ?
                              AND anterior.id_dosis = ?
                              AND bio_anterior.id_biologico = ?";

    $stmtVerificarDuplicado = $conexion->prepare($sqlVerificarDuplicado);

    if(!$stmtVerificarDuplicado) {
        die("Error al verificar dosis duplicada: " . $conexion->error);
    }

    $stmtVerificarDuplicado->bind_param(
        "sii",
        $id_paciente,
        $dosisValidada["id_dosis"],
        $id_biologico
    );

    if (!$stmtVerificarDuplicado->execute()) {
        die("Error al verificar dosis duplicada: " . $stmtVerificarDuplicado->error);
    }

    $resultadoVerificarDuplicado = $stmtVerificarDuplicado->get_result();
    $filaVerificacion = $resultadoVerificarDuplicado->fetch_assoc();
    $stmtVerificarDuplicado->close();

    if($filaVerificacion["cantidad"] > 0) {
        header("Location: registrar_vacuna.php?id=" . rawurlencode((string)$id_paciente) . "&error=dosis_duplicada");
        exit();
    }

    // =====================================================
    // INSERTAR APLICACIÓN
    // =====================================================

    $sqlInsertar = "INSERT INTO APLICACION_VACUNA (
                        id_paciente,
                        id_esquema_biologico_dosis,
                        id_lote,
                        id_unidad,
                        id_biologico_indicado,
                        fecha_aplicacion,
                        clasificacion_vph,
                        clasificacion_hepatitis_b,
                        clasificacion_sr,
                        clasificacion_varicela_hepatitis_a,
                        sin_antecedente_dpt,
                        dosis_cero,
                        observaciones,
                        id_usuario
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

    $stmtInsertar = $conexion->prepare($sqlInsertar);

    if(!$stmtInsertar) {
        die("Error al preparar registro: " . $conexion->error);
    }

    $stmtInsertar->bind_param(
        "siiiisssssiisi",
        $id_paciente,
        $id_esquema_biologico_dosis,
        $id_lote,
        $idUnidad,
        $id_biologico_indicado,
        $fecha_aplicacion,
        $clasificacionVph,
        $clasificacionHepatitisB,
        $clasificacionSr,
        $clasificacionVaricelaHepatitisA,
        $sinAntecedenteDptGuardado,
        $dosis_cero,
        $observaciones,
        $id_usuario
    );

    if(!$stmtInsertar->execute()) {
        die("Error al registrar aplicación: " . $stmtInsertar->error);
    }

    $stmtInsertar->close();

    echo "<script>
            alert('APLICACIÓN REGISTRADA CORRECTAMENTE');
            window.location.href='../censo/index.php?censo=" . (int)$paciente["id_censo"] . "&capturar_historial=1&volver_vacunacion=1';
          </script>";

    exit();
}
?>

<!DOCTYPE html>

<html lang="es">

<head>

    <meta charset="UTF-8">

    <title>REGISTRAR APLICACIÓN</title>
    <link rel="stylesheet" href="../css/estilos.css">
    <link rel="stylesheet" href="css/registrar-vacuna.css">

</head>

<body>

<main class="pagina-vacunacion">
    <?php if ($errorAplicacion !== ""): ?>
        <div class="alerta alerta-error" role="alert">
            <?php echo htmlspecialchars($errorAplicacion, ENT_QUOTES, "UTF-8"); ?>
        </div>
    <?php endif; ?>

    <header class="encabezado-vacunacion">
        <span class="etiqueta-vacunacion">REGISTRO DE SALUD</span>
        <h1>Registrar aplicación de vacuna</h1>
        <p>Completa los datos de la aplicación para guardar el registro en el expediente.</p>
    </header>

    <section class="tarjeta-vacunacion paciente-vacunacion" aria-labelledby="titulo-paciente">
        <div class="titulo-seccion-vacunacion">
            <span class="indicador-seccion">01</span>
            <div>
                <h2 id="titulo-paciente">Datos del paciente</h2>
                <p>Verifica la información antes de continuar.</p>
            </div>
        </div>

        <div class="datos-paciente">
            <div class="dato-paciente dato-paciente--nombre">
                <span>Nombre completo</span>
                <strong><?php echo htmlspecialchars($paciente["ap_pat"] . " " . $paciente["ap_mat"] . " " . $paciente["nombres"]); ?></strong>
            </div>
            <div class="dato-paciente">
                <span>Fecha de nacimiento</span>
                <strong><?php echo htmlspecialchars($paciente["fecha_nacimiento"]); ?></strong>
            </div>
            <div class="dato-paciente">
                <span>Sexo</span>
                <strong><?php echo htmlspecialchars($paciente["sexo"]); ?></strong>
            </div>
            <div class="dato-paciente">
                <span>CURP</span>
                <strong><?php echo htmlspecialchars($paciente["curp"] ?? ""); ?></strong>
            </div>
        </div>
    </section>

    <section class="tarjeta-vacunacion aplicacion-vacunacion" aria-labelledby="titulo-aplicacion">
        <div class="titulo-seccion-vacunacion">
            <span class="indicador-seccion">02</span>
            <div>
                <h2 id="titulo-aplicacion">Datos de la aplicación</h2>
                <p>Los campos marcados son necesarios para registrar la dosis.</p>
            </div>
        </div>

        <form method="POST" class="formulario-vacunacion">
            <div class="campo-vacuna campo-vacuna--ancho">
                <label for="tipo-registro">Tipo de registro</label>
                <select id="tipo-registro">
                    <option value="aplicacion">Aplicación con lote</option>
                    <option value="antecedente">Antecedente (solo registro)</option>
                </select>
                <p>Los antecedentes no descuentan inventario ni se incluyen en reportes.</p>
            </div>
            <div class="campo-vacuna campo-vacuna--destacado">
                <label for="vacuna">Vacuna</label>
                <select name="id_biologico" id="vacuna" required>
                    <option value="">SELECCIONE UNA VACUNA</option>
                </select>
            </div>

            <div id="seccion-clasificacion-vph" class="campo-vacuna bloque-condicional" hidden>
                <label for="clasificacion-vph">Grupo de población VPH</label>
                <select name="clasificacion_vph" id="clasificacion-vph" disabled>
                    <option value="">SELECCIONE EL GRUPO</option>
                    <?php foreach ($categoriasVph as $claveVph => $etiquetaVph): ?>
                        <option value="<?php echo htmlspecialchars($claveVph, ENT_QUOTES, "UTF-8"); ?>">
                            <?php echo htmlspecialchars($etiquetaVph, ENT_QUOTES, "UTF-8"); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p>Esta clasificación se utiliza en el paloteo. En aplicaciones vinculadas a expediente queda asociada al registro de vacunación.</p>
            </div>

            <div class="campo-vacuna">
                <label for="dosis">Dosis</label>
                <select name="id_esquema_biologico_dosis" id="dosis" required disabled>
                    <option value="">PRIMERO SELECCIONE UNA VACUNA</option>
                </select>
            </div>

            <div class="campo-vacuna">
                <label for="lote"><span id="etiqueta-lote">Lote de la vacuna del esquema</span></label>
                <select name="id_lote" id="lote" required disabled>
                    <option value="">PRIMERO SELECCIONE UNA VACUNA</option>
                </select>
            </div>

            <div class="campo-vacuna">
                <label for="fecha_aplicacion">Fecha de aplicación</label>
                <input type="date" name="fecha_aplicacion" id="fecha_aplicacion" value="<?php echo date('Y-m-d'); ?>" required>
            </div>

            <div id="seccion-dosis-cero" class="campo-vacuna" hidden>
                <label for="dosis_cero">¿Dosis cero?</label>
                <select name="dosis_cero" id="dosis_cero" disabled>
                    <option value="">SELECCIONE</option>
                    <option value="0">NO</option>
                    <option value="1">SÍ</option>
                </select>
            </div>

            <div id="seccion-reemplazo" class="campo-vacuna" hidden>
                <label for="reemplazo">¿Habrá reemplazo de biológico?</label>
                <select name="reemplazo" id="reemplazo" disabled>
                    <option value="">SELECCIONE</option>
                    <option value="0">NO</option>
                    <option value="1">SÍ</option>
                </select>
            </div>

            <div id="datos-reemplazo" class="campo-vacuna bloque-condicional" hidden>
                <label for="biologico-reemplazo">Biológico de reemplazo</label>
                <select name="id_biologico_reemplazo" id="biologico-reemplazo" disabled>
                    <option value="">PRIMERO SELECCIONE LA VACUNA DEL ESQUEMA</option>
                </select>
                <label for="motivo-reemplazo" class="etiqueta-secundaria">Motivo del reemplazo</label>
                <textarea name="motivo_reemplazo" id="motivo-reemplazo" rows="3" maxlength="250" disabled></textarea>
            </div>

            <div id="seccion-clasificacion-hepatitis-b" class="campo-vacuna bloque-condicional" hidden>
                <label for="clasificacion-hepatitis-b">Clasificación de Hepatitis B</label>
                <select name="clasificacion_hepatitis_b" id="clasificacion-hepatitis-b" disabled>
                    <option value="">SELECCIONE</option>
                    <option value="sin_antecedente">Mayores de 11 años sin antecedente vacunal</option>
                    <option value="riesgo">Población en riesgo</option>
                </select>
                <p>Para primera o segunda dosis, si la persona no está registrada como personal de salud, selecciona si es mayor de 11 años sin antecedente vacunal o si pertenece a población en riesgo. Personal de salud y recién nacidos de 0 a 7 días con dosis única se clasifican automáticamente.</p>
            </div>

            <div id="seccion-clasificacion-sr" class="campo-vacuna bloque-condicional" hidden>
                <label for="clasificacion-sr">¿La persona pertenece al personal educativo?</label>
                <select name="clasificacion_sr" id="clasificacion-sr" disabled>
                    <option value="">SELECCIONE</option>
                    <option value="personal_educativo">SÍ</option>
                    <option value="otro">NO</option>
                </select>
                <p>Este dato se utiliza para clasificar la aplicación de SR en el paloteo.</p>
            </div>

            <div id="seccion-clasificacion-varicela-hepatitis-a" class="campo-vacuna bloque-condicional" hidden>
                <label for="clasificacion-varicela-hepatitis-a">Clasificación de la aplicación</label>
                <select name="clasificacion_varicela_hepatitis_a" id="clasificacion-varicela-hepatitis-a" disabled>
                    <option value="">SELECCIONE</option>
                </select>
                <p>A los 18 meses se clasifica automáticamente. En otros casos, selecciona rezago o población en riesgo si corresponde.</p>
            </div>

            <div id="seccion-rezago-varicela" class="campo-vacuna bloque-condicional" hidden>
                <label for="rezago-varicela">
                    <input type="checkbox" name="rezago_varicela" id="rezago-varicela" value="1" disabled>
                    Rezago de varicela (2 a 4 años)
                </label>
            </div>

            <div id="seccion-clasificacion-dpt" class="campo-vacuna bloque-condicional" hidden>
                <label for="sin-antecedente-dpt">
                    <input type="checkbox" name="sin_antecedente_dpt" id="sin-antecedente-dpt" value="1" disabled>
                    Sin antecedente vacunal de DPT
                </label>
            </div>

            <div class="campo-vacuna campo-vacuna--ancho">
                <label for="observaciones">Observaciones</label>
                <textarea name="observaciones" id="observaciones" rows="4" maxlength="500"></textarea>
            </div>

            <div class="acciones-vacunacion campo-vacuna--ancho">
                <button type="submit">Guardar aplicación</button>
                <a href="index.php" class="btn btn-secundario">Regresar</a>
            </div>
        </form>
    </section>
</main>

<script>
    const idBiologicoSrp = <?php
        echo json_encode($idSrp, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    ?>;
    const rangoDosisCero = <?php
        echo json_encode($rangoDosisCero, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    ?>;
    const idBiologicoVph = <?php
        echo json_encode($idVph, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    ?>;
    const idBiologicoHepatitisB = <?php
        echo json_encode($idHepatitisB, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    ?>;
    const idBiologicoSr = <?php
        echo json_encode($idSr, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    ?>;
    const idBiologicoVaricela = <?php
        echo json_encode($idVaricela, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    ?>;
    const idBiologicoHepatitisA = <?php
        echo json_encode($idHepatitisA, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    ?>;
    const idBiologicoDpt = <?php
        echo json_encode($idDpt, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    ?>;
    const personalSaludPaciente = <?php
        echo json_encode((int)$paciente["personal_salud"] === 1, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    ?>;
    const fechaNacimientoPaciente = <?php
        echo json_encode($paciente["fecha_nacimiento"], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    ?>;
    const edadPacienteEnDias = <?php
        echo json_encode($edadDiasPaciente, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    ?>;
    const idEsquemaActual = <?php echo (int)$paciente["id_esquema"]; ?>;
    const fechaActual = <?php echo json_encode(date("Y-m-d")); ?>;
    const vacunasDisponibles = <?php
        echo json_encode($vacunasArray, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    ?>;

    const datosDosis = <?php
        $dosisArray = [];

        while($dosis = $resultadoDosis->fetch_assoc()) {
            $dosisArray[] = [
                "id_esquema_biologico_dosis" => $dosis["id_esquema_biologico_dosis"],
                "id_biologico" => $dosis["id_biologico"],
                "id_esquema" => $dosis["id_esquema"],
                "nombre_esquema" => $dosis["nombre_esquema"],
                "id_dosis" => $dosis["id_dosis"],
                "nombre_dosis" => $dosis["nombre_dosis"]
            ];
        }

        echo json_encode($dosisArray);
    ?>;

    const datosLotes = <?php
        echo json_encode($lotesArray, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    ?>;

    const biologicosReemplazo = <?php
        echo json_encode($biologicosArray, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    ?>;

    const reemplazosPorBiologico = <?php
        echo json_encode($reemplazosPorBiologico, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    ?>;

    const biologicosConPreguntaReemplazo = <?php
        echo json_encode($biologicosConPreguntaReemplazo, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    ?>;

</script>

<script src="js/vacunacion.js?v=<?php echo (int)filemtime(__DIR__ . "/js/vacunacion.js"); ?>"></script>




</body>

</html>