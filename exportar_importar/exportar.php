<?php
// Prepara y descarga un paquete cifrado con los datos de la unidad y sus mapas de sincronización.
require_once __DIR__ . "/../config/seguridad.php";

if (!isset($_SESSION["id_usuario"])) {
    http_response_code(401);
    exit("Se requiere una sesión autenticada.");
}
if (!in_array($_SESSION["nombre_rol"] ?? "", ["Personal de unidad", "Administrador_unidad"], true)) {
    http_response_code(403);
    exit("La exportación está disponible únicamente para el personal autorizado de la unidad.");
}
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    header("Allow: POST");
    exit("Método no permitido.");
}

require_once __DIR__ . "/../config/conexion.php";
require_once __DIR__ . "/../config/unidad_contexto.php";
$contextoUnidad = unidadObtenerContexto($conexion);
require_once __DIR__ . "/../Inventario_inicial/funciones.php";
inventarioInicialCrearDetalles($conexion);
inventarioInicialExigirConfirmado($conexion, (int)$contextoUnidad["id_unidad"]);
require_once __DIR__ . "/funciones.php";
$uuidInstalacion = asegurarEsquemaExportacionUnidad($conexion);
$sqlMapaCorrecciones = "CREATE TABLE IF NOT EXISTS CORRECCION_MAPA_ENTIDAD (
    tabla VARCHAR(40) NOT NULL,
    id_central INT NOT NULL,
    id_local INT NOT NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (tabla, id_central),
    UNIQUE KEY uq_correccion_mapa_entidad_local (tabla, id_local)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
if (!$conexion->query($sqlMapaCorrecciones)) {
    die("No se pudo preparar el mapa de correcciones: " . $conexion->error);
}

$contrasenaPaquete = $_POST["contrasena_paquete"] ?? null;
$confirmarContrasena = $_POST["confirmar_contrasena"] ?? null;
$tokenRecibido = $_POST["token_exportacion"] ?? null;
if (
    !is_string($contrasenaPaquete)
    || !is_string($confirmarContrasena)
    || !is_string($tokenRecibido)
    || strlen($contrasenaPaquete) < 14
    || strlen($contrasenaPaquete) > 128
    || !hash_equals($contrasenaPaquete, $confirmarContrasena)
) {
    http_response_code(400);
    exit("La contraseña no es válida o las dos entradas no coinciden.");
}

$unidadOrigen = $contextoUnidad;
$idUnidadOrigen = $contextoUnidad["id_unidad"];

$tokenEsperado = hash_hmac(
    "sha256",
    "exportar_unidad|" . (int)$unidadOrigen["id_unidad"],
    $_SESSION["form_guard_secret"]
);
if (!hash_equals($tokenEsperado, $tokenRecibido)) {
    http_response_code(400);
    exit("La solicitud de exportación venció. Regresa e inténtalo de nuevo.");
}
unidadAsegurarUnidadEnPacienteCenso($conexion);

$existeTabla = function ($nombreTabla) use ($conexion) {
    $stmt = $conexion->prepare(
        "SELECT COUNT(*) AS cantidad
         FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?"
    );
    if (!$stmt) {
        die("Error al verificar las tablas para exportar: " . $conexion->error);
    }
    $stmt->bind_param("s", $nombreTabla);
    if (!$stmt->execute()) {
        die("Error al verificar la tabla " . $nombreTabla . ": " . $stmt->error);
    }
    $existe = (int)$stmt->get_result()->fetch_assoc()["cantidad"] === 1;
    $stmt->close();
    return $existe;
};
if ($existeTabla("CENSO_HISTORIAL")) {
    require_once __DIR__ . "/../censo/historial.php";
    censoHistorialAsegurarTabla($conexion);
}

$consultasCatalogo = [
    "ESQUEMA" => "SELECT id_esquema, nombre_esquema FROM ESQUEMA ORDER BY id_esquema",
    "CENSO" => "SELECT id_censo, nombre_censo, id_esquema FROM CENSO ORDER BY id_censo",
    "BIOLOGICO" => "SELECT id_biologico, nombre_biologico FROM BIOLOGICO ORDER BY id_biologico",
    "DOSIS" => "SELECT id_dosis, nombre_dosis FROM DOSIS ORDER BY id_dosis",
    "ESQUEMA_BIOLOGICO" => "SELECT id_esquema_biologico, id_esquema, id_biologico FROM ESQUEMA_BIOLOGICO ORDER BY id_esquema_biologico",
    "ESQUEMA_BIOLOGICO_DOSIS" => "SELECT id_esquema_biologico_dosis, id_esquema_biologico, id_dosis FROM ESQUEMA_BIOLOGICO_DOSIS ORDER BY id_esquema_biologico_dosis",
    "COMORBILIDAD" => "SELECT id_comorbilidad, nombre_comorbilidad FROM COMORBILIDAD ORDER BY id_comorbilidad",
    "JERINGA" => "SELECT id_jeringa, tipo FROM JERINGA ORDER BY id_jeringa"
];
$filtroVphLotes = $existeTabla("APLICACION_VPH_ANONIMA")
    ? " OR EXISTS (SELECT 1 FROM APLICACION_VPH_ANONIMA aa WHERE aa.id_lote = l.id_lote AND aa.id_unidad = {$idUnidadOrigen})"
    : "";
$consultasDatos = [
    "TUTOR" => "SELECT t.* FROM TUTOR t
                WHERE EXISTS (
                    SELECT 1 FROM PACIENTE p
                    INNER JOIN PACIENTE_CENSO pc ON pc.id_paciente = p.id_paciente
                    WHERE p.id_tutor = t.id_tutor AND pc.id_unidad = {$idUnidadOrigen}
                )
                ORDER BY t.id_tutor",
    "PACIENTE" => "SELECT p.* FROM PACIENTE p
                   WHERE EXISTS (
                       SELECT 1 FROM PACIENTE_CENSO pc
                       WHERE pc.id_paciente = p.id_paciente AND pc.id_unidad = {$idUnidadOrigen}
                   )
                   ORDER BY p.id_paciente",
    "PACIENTE_CENSO" => "SELECT * FROM PACIENTE_CENSO WHERE id_unidad = {$idUnidadOrigen} ORDER BY id_paciente_censo",
    "PACIENTE_COMORBILIDAD" => "SELECT pcm.* FROM PACIENTE_COMORBILIDAD pcm
                                INNER JOIN PACIENTE_CENSO pc ON pc.id_paciente = pcm.id_paciente
                                WHERE pc.id_unidad = {$idUnidadOrigen}
                                ORDER BY pcm.id_paciente_comorbilidad",
    "PRESENTACION" => "SELECT * FROM PRESENTACION ORDER BY id_presentacion",
    "LOTE" => "SELECT l.* FROM LOTE l
               WHERE EXISTS (
                   SELECT 1 FROM MOVIMIENTO_BIOLOGICO mb
                   WHERE mb.id_lote = l.id_lote
                     AND (mb.id_unidad = {$idUnidadOrigen} OR mb.id_unidad_receptora = {$idUnidadOrigen})
               )
               OR EXISTS (
                   SELECT 1 FROM APLICACION_VACUNA av
                   WHERE av.id_lote = l.id_lote AND av.id_unidad = {$idUnidadOrigen}
               )
               OR EXISTS (
                   SELECT 1 FROM INVENTARIO_INICIAL_LOTE iil
                   WHERE iil.id_lote = l.id_lote AND iil.id_unidad = {$idUnidadOrigen}
               ){$filtroVphLotes}
               ORDER BY l.id_lote",
    "APLICACION_VACUNA" => "SELECT av.* FROM APLICACION_VACUNA av
                            INNER JOIN PACIENTE_CENSO pc ON pc.id_paciente = av.id_paciente
                            WHERE av.id_unidad = {$idUnidadOrigen} AND pc.id_unidad = {$idUnidadOrigen}
                            ORDER BY av.id_aplicacion_vacuna",
    "APLICACION_VPH_ANONIMA" => "SELECT id_aplicacion_vph_anonima, id_esquema_biologico_dosis, id_lote, id_unidad, id_usuario AS id_usuario_origen, fecha_aplicacion, clasificacion_vph, es_migrante, creado_en FROM APLICACION_VPH_ANONIMA WHERE id_unidad = {$idUnidadOrigen} ORDER BY id_aplicacion_vph_anonima",
    "MOVIMIENTO_BIOLOGICO" => "SELECT * FROM MOVIMIENTO_BIOLOGICO
                               WHERE id_unidad = {$idUnidadOrigen}
                                  OR (tipo_movimiento = 'Donación' AND id_unidad_receptora = {$idUnidadOrigen})
                               ORDER BY id_movimiento",
    "MOVIMIENTO_JERINGA" => "SELECT * FROM MOVIMIENTO_JERINGA WHERE id_unidad = {$idUnidadOrigen} ORDER BY id_movimiento_jeringa",
    "INVENTARIO_INICIAL" => "SELECT id_unidad, fecha_corte, confirmado_en FROM INVENTARIO_INICIAL WHERE id_unidad = {$idUnidadOrigen} AND confirmado_en IS NOT NULL",
    "INVENTARIO_INICIAL_LOTE" => "SELECT id_unidad, id_lote, frascos_completos, dosis_abiertas FROM INVENTARIO_INICIAL_LOTE WHERE id_unidad = {$idUnidadOrigen} ORDER BY id_lote",
    "INVENTARIO_INICIAL_JERINGA" => "SELECT id_unidad, id_jeringa, cantidad FROM INVENTARIO_INICIAL_JERINGA WHERE id_unidad = {$idUnidadOrigen} ORDER BY id_jeringa",
    "PALOTEO_GENERAL" => "SELECT id_paloteo, id_unidad, anio, mes, datos_json, id_usuario AS id_usuario_origen, actualizado_en FROM PALOTEO_GENERAL WHERE id_unidad = {$idUnidadOrigen} ORDER BY id_paloteo",
    "PALOTEO_INFLUENZA" => "SELECT id_paloteo, id_unidad, anio, mes, datos_json, id_usuario AS id_usuario_origen, actualizado_en FROM PALOTEO_INFLUENZA WHERE id_unidad = {$idUnidadOrigen} ORDER BY id_paloteo",
    "PALOTEO_COVID" => "SELECT id_paloteo, id_unidad, anio, mes, datos_json, id_usuario AS id_usuario_origen, actualizado_en FROM PALOTEO_COVID WHERE id_unidad = {$idUnidadOrigen} ORDER BY id_paloteo",
    "INFORME_ANUAL_META" => "SELECT id_unidad, anio, clave, meta, id_usuario AS id_usuario_origen, actualizado_en FROM INFORME_ANUAL_META WHERE id_unidad = {$idUnidadOrigen} ORDER BY anio, clave",
    "INFORME_ANUAL_ENCABEZADO" => "SELECT id_unidad, clave, valor, id_usuario AS id_usuario_origen, actualizado_en FROM INFORME_ANUAL_ENCABEZADO WHERE id_unidad = {$idUnidadOrigen} ORDER BY clave",
    "CENSO_CONFIGURACION" => "SELECT id_censo, edad_minima, edad_maxima, sexo, embarazo, poblacion_indigena_afromexicana, migrante, personal_salud, jornalero_agricola FROM CENSO_CONFIGURACION ORDER BY id_censo",
    "CENSO_HISTORIAL" => "SELECT id_historial, tipo_reporte, id_censo, id_unidad, fecha_captura, hash_contenido, TO_BASE64(contenido) AS contenido_base64 FROM CENSO_HISTORIAL WHERE id_unidad = {$idUnidadOrigen} ORDER BY id_historial",
    "UNIDAD" => "SELECT id_unidad, nombre_unidad FROM UNIDAD ORDER BY id_unidad"
];

$banderasTransaccion = MYSQLI_TRANS_START_READ_ONLY
    | MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT;
if (!$conexion->begin_transaction($banderasTransaccion)) {
    die("No fue posible iniciar una lectura consistente para la exportación: " . $conexion->error);
}

$resultadoMapaCorrecciones = $conexion->query(
    "SELECT tabla, id_central, id_local FROM CORRECCION_MAPA_ENTIDAD"
);
if (!$resultadoMapaCorrecciones) {
    $conexion->rollback();
    die("No se pudieron consultar las relaciones de correcciones: " . $conexion->error);
}
$correccionMapas = [];
$idsOrigenCorreccionPorTabla = [];
$columnasIdCorreccion = [
    "LOTE" => "id_lote",
    "MOVIMIENTO_BIOLOGICO" => "id_movimiento",
    "MOVIMIENTO_JERINGA" => "id_movimiento_jeringa",
    "PALOTEO_GENERAL" => "id_paloteo",
    "PALOTEO_INFLUENZA" => "id_paloteo",
    "PALOTEO_COVID" => "id_paloteo"
];
while ($mapa = $resultadoMapaCorrecciones->fetch_assoc()) {
    $tablaMapa = (string)$mapa["tabla"];
    if (!isset($columnasIdCorreccion[$tablaMapa])) {
        continue;
    }
    $idCentral = (int)$mapa["id_central"];
    $idLocal = (int)$mapa["id_local"];
    $idOrigenCorreccion = "CORRECCION:" . $idCentral;
    $idsOrigenCorreccionPorTabla[$tablaMapa][$idLocal] = $idOrigenCorreccion;
    $correccionMapas[] = [
        "tabla" => $tablaMapa,
        "id_origen" => $idOrigenCorreccion,
        "id_destino" => $idCentral
    ];
}
$resultadoMapaCorrecciones->free();

$tablasOpcionales = [
    "APLICACION_VPH_ANONIMA",
    "PALOTEO_GENERAL",
    "PALOTEO_INFLUENZA",
    "PALOTEO_COVID",
    "INFORME_ANUAL_META",
    "INFORME_ANUAL_ENCABEZADO",
    "CENSO_CONFIGURACION",
    "CENSO_HISTORIAL"
];
$datosCatalogos = [];
$datosUnidad = [];
foreach ($consultasCatalogo as $tabla => $consulta) {
    if (!$existeTabla($tabla)) {
        http_response_code(500);
        exit("Falta la tabla de catálogo requerida para exportar: " . $tabla . ".");
    }
    $resultado = $conexion->query($consulta);
    if (!$resultado) {
        die("Error al exportar el catálogo " . $tabla . ": " . $conexion->error);
    }
    $datosCatalogos[$tabla] = $resultado->fetch_all(MYSQLI_ASSOC);
    $resultado->free();
}
foreach ($consultasDatos as $tabla => $consulta) {
    if (!$existeTabla($tabla)) {
        if (in_array($tabla, $tablasOpcionales, true)) {
            $datosUnidad[$tabla] = [];
            continue;
        }
        http_response_code(500);
        exit("Falta una tabla requerida para exportar: " . $tabla . ".");
    }
    $resultado = $conexion->query($consulta);
    if (!$resultado) {
        die("Error al exportar los datos de " . $tabla . ": " . $conexion->error);
    }
    $datosUnidad[$tabla] = $resultado->fetch_all(MYSQLI_ASSOC);
    if (isset($columnasIdCorreccion[$tabla], $idsOrigenCorreccionPorTabla[$tabla])) {
        $columnaId = $columnasIdCorreccion[$tabla];
        foreach ($datosUnidad[$tabla] as &$filaDatos) {
            $idLocal = (int)($filaDatos[$columnaId] ?? 0);
            if (isset($idsOrigenCorreccionPorTabla[$tabla][$idLocal])) {
                $filaDatos[$columnaId] = $idsOrigenCorreccionPorTabla[$tabla][$idLocal];
            }
        }
        unset($filaDatos);
    }
    if (in_array($tabla, ["APLICACION_VACUNA", "APLICACION_VPH_ANONIMA", "MOVIMIENTO_BIOLOGICO", "INVENTARIO_INICIAL_LOTE"], true)
        && isset($idsOrigenCorreccionPorTabla["LOTE"])) {
        foreach ($datosUnidad[$tabla] as &$filaDatos) {
            $idLoteLocal = (int)($filaDatos["id_lote"] ?? 0);
            if (isset($idsOrigenCorreccionPorTabla["LOTE"][$idLoteLocal])) {
                $filaDatos["id_lote"] = $idsOrigenCorreccionPorTabla["LOTE"][$idLoteLocal];
            }
        }
        unset($filaDatos);
    }
    $resultado->free();
}

$idsPacientesIncluidos = [];
foreach ($datosUnidad["PACIENTE"] as $filaPaciente) {
    $idsPacientesIncluidos[(string)$filaPaciente["id_paciente"]] = true;
}
foreach (["PACIENTE_CENSO", "PACIENTE_COMORBILIDAD", "APLICACION_VACUNA"] as $tablaRelacionada) {
    foreach ($datosUnidad[$tablaRelacionada] as $filaRelacionada) {
        $idPaciente = (string)($filaRelacionada["id_paciente"] ?? "");
        if ($idPaciente !== "" && !isset($idsPacientesIncluidos[$idPaciente])) {
            $conexion->rollback();
            http_response_code(409);
            exit(
                "No se puede generar el paquete: " . $tablaRelacionada
                . " hace referencia al paciente " . htmlspecialchars($idPaciente, ENT_QUOTES, "UTF-8")
                . ", que no existe en PACIENTE. Corrige esa relación en la unidad y vuelve a exportar."
            );
        }
    }
}

if (!$conexion->commit()) {
    $conexion->rollback();
    die("No fue posible finalizar la lectura de la exportación: " . $conexion->error);
}

$registrosIncluidos = [];
foreach ($datosCatalogos as $tabla => $filas) {
    $registrosIncluidos[$tabla] = count($filas);
}
foreach ($datosUnidad as $tabla => $filas) {
    $registrosIncluidos[$tabla] = count($filas);
}
$paquete = [
    "formato" => "sistema-vacunacion-unidad",
    "version" => $datosUnidad["INVENTARIO_INICIAL"] ? 3 : 2,
    "generado_en_utc" => gmdate("Y-m-d\TH:i:s\Z"),
    "unidad_origen" => [
        "id_local" => (int)$unidadOrigen["id_unidad"],
        "nombre" => (string)$unidadOrigen["nombre_unidad"],
        "uuid_instalacion" => $uuidInstalacion
    ],
    "registros_incluidos" => $registrosIncluidos,
    "correccion_mapa" => $correccionMapas,
    "catalogos" => $datosCatalogos,
    "datos_unidad" => $datosUnidad
];
$jsonPaquete = json_encode(
    $paquete,
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
);
$datosComprimidos = gzencode($jsonPaquete, 6);
if ($datosComprimidos === false) {
    http_response_code(500);
    exit("No fue posible comprimir el paquete de exportación.");
}

$iteracionesKdf = 310000;
$sal = random_bytes(16);
$iv = random_bytes(12);
$clave = hash_pbkdf2("sha256", $contrasenaPaquete, $sal, $iteracionesKdf, 32, true);
$tag = "";
$datosCifrados = openssl_encrypt(
    $datosComprimidos,
    "aes-256-gcm",
    $clave,
    OPENSSL_RAW_DATA,
    $iv,
    $tag,
    "sistema-vacunacion-unidad:v1",
    16
);
if ($datosCifrados === false || strlen($tag) !== 16) {
    http_response_code(500);
    exit("No fue posible cifrar el paquete de exportación.");
}
$sobre = json_encode([
    "formato" => "sistema-vacunacion-cifrado",
    "version" => 1,
    "cifrado" => "AES-256-GCM",
    "derivacion" => "PBKDF2-HMAC-SHA256",
    "iteraciones" => $iteracionesKdf,
    "sal" => base64_encode($sal),
    "iv" => base64_encode($iv),
    "tag" => base64_encode($tag),
    "datos" => base64_encode($datosCifrados)
], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

$nombreSeguroUnidad = trim(preg_replace(
    '/[^A-Za-z0-9]+/', "_",
    (string)iconv("UTF-8", "ASCII//TRANSLIT", (string)$unidadOrigen["nombre_unidad"])
), "_");
$nombreArchivo = ($nombreSeguroUnidad !== "" ? $nombreSeguroUnidad : "unidad_" . (int)$unidadOrigen["id_unidad"])
    . "_exportacion_" . gmdate("Ymd_His") . ".vax";
header("Content-Type: application/vnd.sistema-vacunacion.exportacion+json");
header("Content-Disposition: attachment; filename=\"" . $nombreArchivo . "\"");
header("Content-Length: " . strlen($sobre));
header("Cache-Control: no-store, private");
header("X-Content-Type-Options: nosniff");
echo $sobre;
