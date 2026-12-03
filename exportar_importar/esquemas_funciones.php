<?php

require_once __DIR__ . "/importar_funciones.php";
require_once __DIR__ . "/../censo/configuracion.php";

/** Comprueba que los catálogos de un esquema ya existente coincidan con el paquete recibido. */
function esquemasVerificarExistentes(mysqli $conexion, array $paquete, int $idEsquema): void
{
    $secciones = [
        "ESQUEMA" => ["id_esquema", ["id_esquema", "nombre_esquema"]],
        "CENSO" => ["id_censo", ["id_censo", "nombre_censo", "id_esquema"]],
        "DOSIS" => ["id_dosis", ["id_dosis", "nombre_dosis"]],
        "ESQUEMA_BIOLOGICO" => ["id_esquema_biologico", ["id_esquema_biologico", "id_esquema", "id_biologico"]],
        "ESQUEMA_BIOLOGICO_DOSIS" => ["id_esquema_biologico_dosis", ["id_esquema_biologico_dosis", "id_esquema_biologico", "id_dosis"]],
        "CENSO_CONFIGURACION" => ["id_censo", ["id_censo", "edad_minima", "edad_maxima", "sexo", "embarazo",
            "poblacion_indigena_afromexicana", "migrante", "personal_salud", "jornalero_agricola"]]
    ];
    foreach ($secciones as $tabla => [$clave, $columnas]) {
        $filas = $tabla === "CENSO_CONFIGURACION" ? $paquete["configuracion"] : $paquete["catalogos"][$tabla];
        foreach ($filas as $fila) {
            foreach ($columnas as $columna) {
                if (!array_key_exists($columna, $fila)) {
                    throw new RuntimeException("El paquete contiene datos incompletos en " . $tabla . ".");
                }
            }
            $stmt = importacionConsultar($conexion, "SELECT " . implode(", ", $columnas)
                . " FROM " . $tabla . " WHERE " . $clave . " = ? FOR UPDATE", "s", [(string)$fila[$clave]]);
            $existente = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$existente) {
                throw new RuntimeException("El esquema ya existe, pero falta un dato de " . $tabla . ". No se modificó ningún dato.");
            }
            foreach ($columnas as $columna) {
                if (($existente[$columna] === null) !== ($fila[$columna] === null)
                    || (string)$existente[$columna] !== (string)$fila[$columna]) {
                    throw new RuntimeException("El esquema ya existe con una diferencia en " . $tabla . ". No se modificó ningún dato.");
                }
            }
        }
    }
    $stmt = importacionConsultar($conexion,
        "SELECT COUNT(*) AS n FROM ESQUEMA_BIOLOGICO WHERE id_esquema = ?", "i", [$idEsquema]);
    $cantidadBiologicos = (int)$stmt->get_result()->fetch_assoc()["n"];
    $stmt->close();
    $stmt = importacionConsultar($conexion,
        "SELECT COUNT(*) AS n FROM ESQUEMA_BIOLOGICO_DOSIS d
         INNER JOIN ESQUEMA_BIOLOGICO b ON b.id_esquema_biologico = d.id_esquema_biologico
         WHERE b.id_esquema = ?", "i", [$idEsquema]);
    $cantidadDosis = (int)$stmt->get_result()->fetch_assoc()["n"];
    $stmt->close();
    if ($cantidadBiologicos !== count($paquete["catalogos"]["ESQUEMA_BIOLOGICO"])
        || $cantidadDosis !== count($paquete["catalogos"]["ESQUEMA_BIOLOGICO_DOSIS"])) {
        throw new RuntimeException("El esquema ya existe con biológicos o dosis diferentes. No se modificó ningún dato.");
    }
}

/** Valida e incorpora un paquete de esquema, sus reglas de censo y las presentaciones relacionadas. */
function esquemasAplicarPaquete(mysqli $conexion, array $paquete, int $idUnidad): int
{
    $tablas = [
        "ESQUEMA", "CENSO", "BIOLOGICO", "DOSIS",
        "ESQUEMA_BIOLOGICO", "ESQUEMA_BIOLOGICO_DOSIS"
    ];
    if ($idUnidad < 1 || ($paquete["formato"] ?? null) !== "sistema-vacunacion-esquema"
        || ($paquete["version"] ?? null) !== 1
        || !is_array($paquete["catalogos"] ?? null)
        || !is_array($paquete["configuracion"] ?? null) || !array_is_list($paquete["configuracion"])
        || !is_array($paquete["presentaciones"] ?? null) || !array_is_list($paquete["presentaciones"])
    ) {
        throw new RuntimeException("El archivo no contiene un paquete de esquema válido.");
    }
    foreach ($tablas as $tabla) {
        if (!isset($paquete["catalogos"][$tabla])
            || !is_array($paquete["catalogos"][$tabla])
            || !array_is_list($paquete["catalogos"][$tabla])) {
            throw new RuntimeException("Falta el catálogo " . $tabla . " en el paquete.");
        }
        foreach ($paquete["catalogos"][$tabla] as $fila) {
            if (!is_array($fila) || array_is_list($fila)) {
                throw new RuntimeException("El catálogo " . $tabla . " contiene datos inválidos.");
            }
        }
    }
    if (count($paquete["catalogos"]["ESQUEMA"]) !== 1
        || count($paquete["catalogos"]["CENSO"]) !== 1
        || count($paquete["configuracion"]) !== 1
    ) {
        throw new RuntimeException("El paquete debe contener un esquema y su censo configurado.");
    }
    $esquema = $paquete["catalogos"]["ESQUEMA"][0];
    $censo = $paquete["catalogos"]["CENSO"][0];
    $config = $paquete["configuracion"][0];
    $idEsquema = filter_var($esquema["id_esquema"] ?? null, FILTER_VALIDATE_INT);
    $idCenso = filter_var($censo["id_censo"] ?? null, FILTER_VALIDATE_INT);
    if ($idEsquema === false || $idEsquema < 1 || $idCenso === false || $idCenso < 1
        || (int)($censo["id_esquema"] ?? 0) !== $idEsquema
        || !is_array($config) || (int)($config["id_censo"] ?? 0) !== $idCenso
    ) {
        throw new RuntimeException("La identidad del esquema o del censo no es válida.");
    }
    foreach ($paquete["catalogos"]["ESQUEMA_BIOLOGICO"] as $fila) {
        if ((int)($fila["id_esquema"] ?? 0) !== $idEsquema) {
            throw new RuntimeException("El paquete contiene biológicos de otro esquema.");
        }
    }
    if (!$paquete["catalogos"]["ESQUEMA_BIOLOGICO"] || !$paquete["catalogos"]["ESQUEMA_BIOLOGICO_DOSIS"]) {
        throw new RuntimeException("El esquema debe incluir biológicos y dosis.");
    }
    $biologicos = [];
    foreach ($paquete["catalogos"]["BIOLOGICO"] as $fila) {
        $id = filter_var($fila["id_biologico"] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1 || isset($biologicos[$id])) {
            throw new RuntimeException("El catálogo de biológicos contiene identificadores inválidos o repetidos.");
        }
        $biologicos[$id] = true;
    }
    $dosis = [];
    foreach ($paquete["catalogos"]["DOSIS"] as $fila) {
        $id = filter_var($fila["id_dosis"] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1 || isset($dosis[$id])) {
            throw new RuntimeException("El catálogo de dosis contiene identificadores inválidos o repetidos.");
        }
        $dosis[$id] = true;
    }
    $relaciones = [];
    $biologicosEsquema = [];
    foreach ($paquete["catalogos"]["ESQUEMA_BIOLOGICO"] as $fila) {
        $id = filter_var($fila["id_esquema_biologico"] ?? null, FILTER_VALIDATE_INT);
        $bio = filter_var($fila["id_biologico"] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1 || isset($relaciones[$id]) || !isset($biologicos[$bio])
            || isset($biologicosEsquema[$bio])) {
            throw new RuntimeException("El esquema contiene relaciones de biológicos inválidas.");
        }
        $relaciones[$id] = 0;
        $biologicosEsquema[$bio] = true;
    }
    $idsDosis = [];
    $dosisUsadas = [];
    $pares = [];
    foreach ($paquete["catalogos"]["ESQUEMA_BIOLOGICO_DOSIS"] as $fila) {
        $id = filter_var($fila["id_esquema_biologico_dosis"] ?? null, FILTER_VALIDATE_INT);
        $relacion = filter_var($fila["id_esquema_biologico"] ?? null, FILTER_VALIDATE_INT);
        $idDosis = filter_var($fila["id_dosis"] ?? null, FILTER_VALIDATE_INT);
        $par = $relacion . ":" . $idDosis;
        if ($id === false || $id < 1 || isset($idsDosis[$id])
            || !isset($relaciones[$relacion]) || !isset($dosis[$idDosis]) || isset($pares[$par])) {
            throw new RuntimeException("El esquema contiene relaciones de dosis inválidas.");
        }
        $idsDosis[$id] = true;
        $dosisUsadas[$idDosis] = true;
        $pares[$par] = true;
        $relaciones[$relacion]++;
    }
    if (in_array(0, $relaciones, true) || count($dosis) !== count($dosisUsadas)) {
        throw new RuntimeException("El paquete contiene biológicos del esquema sin dosis o dosis sin relación con el esquema.");
    }
    foreach ($paquete["presentaciones"] as $fila) {
        $bio = is_array($fila) ? filter_var($fila["id_biologico"] ?? null, FILTER_VALIDATE_INT) : false;
        if ($bio === false || !isset($biologicos[$bio])) {
            throw new RuntimeException("El paquete contiene una presentación de un biológico que no está en el catálogo.");
        }
    }
    $stmt = importacionConsultar($conexion, "SELECT id_esquema FROM ESQUEMA WHERE id_esquema = ? FOR UPDATE", "i", [$idEsquema]);
    $existe = $stmt->get_result()->num_rows > 0;
    $stmt->close();
    if ($existe) {
        esquemasVerificarExistentes($conexion, $paquete, $idEsquema);
    }
    $catalogos = $paquete["catalogos"];
    if ($existe) {
        foreach (["ESQUEMA", "CENSO", "DOSIS", "ESQUEMA_BIOLOGICO", "ESQUEMA_BIOLOGICO_DOSIS"] as $tabla) {
            $catalogos[$tabla] = [];
        }
    }
    $catalogos["COMORBILIDAD"] = [];
    $catalogos["JERINGA"] = [];
    importacionValidarCatalogo($conexion, ["catalogos" => $catalogos]);
    importacionValidarPresentaciones($conexion, [
        "datos_unidad" => ["PRESENTACION" => $paquete["presentaciones"]]
    ]);

    $columnas = [
        "edad_minima", "edad_maxima", "sexo", "embarazo",
        "poblacion_indigena_afromexicana", "migrante", "personal_salud", "jornalero_agricola"
    ];
    foreach ($columnas as $columna) {
        if (!array_key_exists($columna, $config)) {
            throw new RuntimeException("La configuración del censo está incompleta.");
        }
    }
    $edadMinima = filter_var($config["edad_minima"], FILTER_VALIDATE_INT);
    $edadMaxima = $config["edad_maxima"] === null
        ? null : filter_var($config["edad_maxima"], FILTER_VALIDATE_INT);
    if ($edadMinima === false || $edadMinima < 0 || $edadMinima > 120
        || ($edadMaxima !== null && ($edadMaxima === false || $edadMaxima < $edadMinima || $edadMaxima > 120))
        || !in_array($config["sexo"], [null, "F", "M"], true)) {
        throw new RuntimeException("La regla de edad o sexo del censo no es válida.");
    }
    foreach (array_slice($columnas, 3) as $columna) {
        if ($config[$columna] !== null && !in_array((string)$config[$columna], ["0", "1"], true)) {
            throw new RuntimeException("La regla de grupos poblacionales no es válida.");
        }
    }
    if (!$existe) {
        $camposGrupo = array_slice($columnas, 2);
        $reglas = $conexion->query(
            "SELECT id_censo, edad_minima, edad_maxima, " . implode(", ", $camposGrupo)
            . " FROM CENSO_CONFIGURACION FOR UPDATE"
        );
        if (!$reglas) {
            throw new RuntimeException("No se pudieron comprobar las reglas de censos: " . $conexion->error);
        }
        foreach ($reglas as $regla) {
            $maxActual = $regla["edad_maxima"] === null ? PHP_INT_MAX : (int)$regla["edad_maxima"];
            $maxNuevo = $edadMaxima === null ? PHP_INT_MAX : $edadMaxima;
            if ($edadMinima > $maxActual || (int)$regla["edad_minima"] > $maxNuevo) {
                continue;
            }
            $coinciden = true;
            $especificidadActual = 0;
            $especificidadNueva = 0;
            foreach ($camposGrupo as $campo) {
                $especificidadActual += $regla[$campo] !== null ? 1 : 0;
                $especificidadNueva += $config[$campo] !== null ? 1 : 0;
                if ($regla[$campo] !== null && $config[$campo] !== null
                    && (string)$regla[$campo] !== (string)$config[$campo]) {
                    $coinciden = false;
                }
            }
            if ($coinciden && $especificidadActual === $especificidadNueva) {
                throw new RuntimeException("La regla nueva puede coincidir con más de un censo; revisa los rangos y grupos antes de importarla.");
            }
        }
        $reglas->free();
        $valores = array_map(static fn($columna) => $config[$columna], $columnas);
        $stmt = importacionConsultar(
            $conexion,
            "INSERT INTO CENSO_CONFIGURACION (id_censo, " . implode(", ", $columnas)
                . ") VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
            "sssssssss",
            array_merge([$idCenso], $valores)
        );
        $stmt->close();
    }

    $stmtPacientes = importacionConsultar(
        $conexion,
        "SELECT pc.id_paciente_censo, pc.id_censo, p.id_paciente, p.fecha_nacimiento, p.sexo, p.embarazo,
                p.poblacion_indigena_afromexicana, p.estatus_migratorio,
                p.personal_salud, p.jornalero_agricola
         FROM PACIENTE_CENSO pc
         LEFT JOIN PACIENTE p ON p.id_paciente = pc.id_paciente
         WHERE pc.id_unidad = ? FOR UPDATE",
        "i",
        [$idUnidad]
    );
    $pacientes = $stmtPacientes->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmtPacientes->close();
    $reasignados = 0;
    $recargarReglas = true;
    foreach ($pacientes as $paciente) {
        $fecha = DateTimeImmutable::createFromFormat("!Y-m-d", (string)$paciente["fecha_nacimiento"]);
        if ($paciente["id_paciente"] === null || !$fecha
            || $fecha->format("Y-m-d") !== $paciente["fecha_nacimiento"]
            || $fecha > new DateTimeImmutable("today")) {
            throw new RuntimeException("Hay una asignación con paciente inexistente o fecha de nacimiento inválida. No se importó el esquema.");
        }
        $nuevo = censoDeterminarId(
            $conexion,
            (string)$paciente["fecha_nacimiento"],
            (string)$paciente["sexo"],
            (int)$paciente["embarazo"],
            (int)$paciente["poblacion_indigena_afromexicana"],
            $paciente["estatus_migratorio"] === "No aplica" ? 0 : 1,
            (int)$paciente["personal_salud"],
            (int)$paciente["jornalero_agricola"],
            $recargarReglas
        );
        $recargarReglas = false;
        if ($nuevo !== (int)$paciente["id_censo"]) {
            $stmt = importacionConsultar(
                $conexion,
                "UPDATE PACIENTE_CENSO SET id_censo = ? WHERE id_paciente_censo = ? AND id_unidad = ?",
                "iii",
                [$nuevo, (int)$paciente["id_paciente_censo"], $idUnidad]
            );
            $stmt->close();
            $reasignados++;
        }
    }
    return $reasignados;
}
