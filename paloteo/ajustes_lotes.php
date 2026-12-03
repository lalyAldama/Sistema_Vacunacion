<?php
// Los ajustes manuales del paloteo se convierten en dosis aplicadas por lote para el
// movimiento de biológicos. Si el ajuste trae un lote elegido (ajustes[clave][lotes]) se descuenta
// de ese lote; si no, se asigna solo: el de caducidad más próxima que no esté vencido al inicio
// del mes del paloteo, entre los lotes de la unidad del biológico correspondiente.

/** Extrae de cada formato de paloteo los ajustes que deben reflejarse en el inventario por lote. */
function paloteoAjustesFuentes()
{
    return [
        "PALOTEO_GENERAL" => static function (array $ajustes): array {
            $salida = [];
            foreach ($ajustes as $clave => $datos) {
                if (!is_array($datos)) {
                    continue;
                }
                $lotes = is_array($datos["lotes"] ?? null) ? $datos["lotes"] : [];
                $salida[] = [(string)$clave, (int)($datos["migrantes"] ?? 0), (int)($lotes["migrantes"] ?? 0)];
                foreach (is_array($datos["dias"] ?? null) ? $datos["dias"] : [] as $dia => $ajusteDia) {
                    $salida[] = [(string)$clave, (int)$ajusteDia, (int)($lotes[$dia] ?? 0)];
                }
            }
            return $salida;
        }
    ];
}

/**
 * Lotes de la unidad con existencia (en dosis) antes de $limite (Y-m-d, exclusivo) para el renglón
 * del paloteo. Se descuentan los ajustes manuales de meses anteriores a $inicioMes y, del mes en
 * captura ($ajustesMes), los que tienen lote elegido y orden menor o igual a $hastaOrden, salvo
 * la casilla $excluir = [clave, campo]. Solo devuelve lotes con al menos $minimo dosis.
 *
 * @return array<int, array{id_lote: int, numero_lote: string, fecha_caducidad: string, existencia: int}>
 */
function paloteoLotesAjustables(
    $conexion,
    $idUnidad,
    $clave,
    $limite,
    $inicioMes,
    array $ajustesMes = [],
    $hastaOrden = 99,
    $excluir = null,
    $minimo = 1
) {
    $criterio = paloteoCriterioBiologico($clave);
    if ($criterio === null) {
        return [];
    }
    $idUnidad = (int)$idUnidad;
    $limite = $conexion->real_escape_string($limite);
    $sql = "SELECT l.id_lote, l.numero_lote, l.fecha_caducidad, b.nombre_biologico,
                   COALESCE((
                       SELECT iil.frascos_completos * p.dosis_por_frasco + iil.dosis_abiertas
                       FROM INVENTARIO_INICIAL_LOTE iil
                       INNER JOIN INVENTARIO_INICIAL ii ON ii.id_unidad = iil.id_unidad
                       WHERE iil.id_lote = l.id_lote AND iil.id_unidad = $idUnidad
                         AND ii.confirmado_en IS NOT NULL AND ii.fecha_corte < '$limite'
                   ), 0)
                   + COALESCE((
                       SELECT SUM(CASE
                           WHEN mb.tipo_movimiento = 'Entrada' AND mb.id_unidad = $idUnidad
                               THEN mb.cantidad_frascos * p.dosis_por_frasco
                           WHEN mb.tipo_movimiento = 'Donación' AND mb.id_unidad_receptora = $idUnidad
                               THEN mb.cantidad_frascos * p.dosis_por_frasco
                           WHEN mb.tipo_movimiento = 'Donación' AND mb.id_unidad = $idUnidad
                               THEN -mb.cantidad_frascos * p.dosis_por_frasco
                           WHEN mb.tipo_movimiento = 'Desecho' AND mb.id_unidad = $idUnidad
                               THEN -mb.cantidad_dosis
                           ELSE 0 END)
                       FROM MOVIMIENTO_BIOLOGICO mb
                       WHERE mb.id_lote = l.id_lote AND mb.fecha_movimiento < '$limite'
                   ), 0)
                   - (SELECT COUNT(*) FROM APLICACION_VACUNA av
                      WHERE av.id_lote = l.id_lote AND av.id_unidad = $idUnidad
                        AND av.fecha_aplicacion < '$limite')
                   - (SELECT COUNT(*) FROM APLICACION_VPH_ANONIMA aa
                      WHERE aa.id_lote = l.id_lote AND aa.id_unidad = $idUnidad
                        AND aa.fecha_aplicacion < '$limite') AS existencia
            FROM LOTE l
            INNER JOIN PRESENTACION p ON p.id_presentacion = l.id_presentacion
            INNER JOIN BIOLOGICO b ON b.id_biologico = p.id_biologico
            WHERE EXISTS (SELECT 1 FROM MOVIMIENTO_BIOLOGICO mb WHERE mb.id_lote = l.id_lote
                          AND mb.id_unidad = $idUnidad AND mb.tipo_movimiento = 'Entrada')
               OR EXISTS (SELECT 1 FROM INVENTARIO_INICIAL_LOTE iil WHERE iil.id_lote = l.id_lote
                          AND iil.id_unidad = $idUnidad)
            ORDER BY l.fecha_caducidad, l.id_lote";
    $consulta = $conexion->query($sql);
    if (!$consulta) {
        return [];
    }
    $previos = paloteoAjustesDosisPorLote($conexion, $idUnidad, null, $inicioMes);
    foreach (paloteoAjustesConLoteElegido($ajustesMes) as [$claveAjuste, $campo, $orden, $dosis, $idLoteAjuste]) {
        if ($orden > $hastaOrden || ($excluir !== null && $excluir[0] === $claveAjuste && $excluir[1] === $campo)) {
            continue;
        }
        $previos[$idLoteAjuste]["dosis"] = ($previos[$idLoteAjuste]["dosis"] ?? 0) + $dosis;
    }
    $salida = [];
    while ($fila = $consulta->fetch_assoc()) {
        $nombre = paloteoNormalizarNombre($fila["nombre_biologico"]);
        $coincide = $criterio[0] === "=" ? $nombre === substr($criterio, 1) : strpos($nombre, $criterio) !== false;
        $idLote = (int)$fila["id_lote"];
        $existencia = (int)round((float)$fila["existencia"] - ($previos[$idLote]["dosis"] ?? 0));
        if (!$coincide || $existencia < $minimo || $fila["fecha_caducidad"] < substr($limite, 0, 10)) {
            continue;
        }
        $salida[] = [
            "id_lote" => $idLote,
            "numero_lote" => (string)$fila["numero_lote"],
            "fecha_caducidad" => (string)$fila["fecha_caducidad"],
            "existencia" => $existencia
        ];
    }
    return $salida;
}

/**
 * Convierte los ID de lote elegidos dentro de datos_json (ajustes[clave][lotes]) con $convertir,
 * que recibe el ID actual y devuelve el nuevo ID o null si no tiene equivalente (se descarta la
 * elección y el ajuste vuelve a asignarse solo).
 */
function paloteoConvertirLotesJson($datosJson, callable $convertir)
{
    $datos = json_decode((string)$datosJson, true);
    if (!is_array($datos) || !is_array($datos["ajustes"] ?? null)) {
        return $datosJson;
    }
    $cambio = false;
    foreach ($datos["ajustes"] as $clave => $ajuste) {
        if (!is_array($ajuste) || !is_array($ajuste["lotes"] ?? null)) {
            continue;
        }
        foreach ($ajuste["lotes"] as $campo => $idLote) {
            $nuevo = $convertir((int)$idLote);
            if ($nuevo === null) {
                unset($datos["ajustes"][$clave]["lotes"][$campo]);
            } else {
                $datos["ajustes"][$clave]["lotes"][$campo] = (int)$nuevo;
            }
            $cambio = true;
        }
        if ($datos["ajustes"][$clave]["lotes"] === []) {
            unset($datos["ajustes"][$clave]["lotes"]);
        }
    }
    return $cambio ? json_encode($datos, JSON_UNESCAPED_UNICODE) : $datosJson;
}

/**
 * Ajustes del mes con lote elegido: [clave, campo, orden, dosis, id_lote]. El orden es el día del
 * ajuste; migrantes cuenta como cierre de mes (99).
 */
function paloteoAjustesConLoteElegido(array $ajustes): array
{
    $salida = [];
    foreach ($ajustes as $clave => $datos) {
        if (!is_array($datos) || !is_array($datos["lotes"] ?? null)) {
            continue;
        }
        foreach ($datos["lotes"] as $campo => $idLote) {
            $idLote = (int)$idLote;
            $dosis = $campo === "migrantes"
                ? (int)($datos["migrantes"] ?? 0)
                : (int)($datos["dias"][$campo] ?? 0);
            if ($idLote > 0 && $dosis !== 0) {
                $salida[] = [(string)$clave, (string)$campo, $campo === "migrantes" ? 99 : (int)$campo, $dosis, $idLote];
            }
        }
    }
    return $salida;
}

/** Lee los ajustes manuales guardados para el periodo que se está editando. */
function paloteoCargarAjustesMes($conexion, $idUnidad, $anio, $mes): array
{
    $stmt = $conexion->prepare(
        "SELECT datos_json FROM PALOTEO_GENERAL WHERE id_unidad = ? AND anio = ? AND mes = ? LIMIT 1"
    );
    if (!$stmt) {
        return [];
    }
    $stmt->bind_param("iii", $idUnidad, $anio, $mes);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $datos = $fila ? json_decode((string)$fila["datos_json"], true) : null;
    return is_array($datos["ajustes"] ?? null) ? $datos["ajustes"] : [];
}

// Devuelve un mensaje de error, o null si ningún lote elegido queda sin dosis en la fecha de su ajuste.
/** Valida que los ajustes positivos con lote elegido no consuman más dosis de las disponibles por fecha. */
function paloteoValidarLotesMes($conexion, $idUnidad, array $ajustes, $anio, $mes)
{
    $inicioMes = new DateTimeImmutable(sprintf("%04d-%02d-01", $anio, $mes));
    foreach (paloteoAjustesConLoteElegido($ajustes) as [$clave, $campo, $orden, $dosis, $idLote]) {
        if ($dosis <= 0) {
            continue;
        }
        $limite = $orden === 99
            ? $inicioMes->modify("+1 month")
            : $inicioMes->modify("+" . $orden . " day");
        $disponibles = paloteoLotesAjustables(
            $conexion,
            $idUnidad,
            $clave,
            $limite->format("Y-m-d"),
            $inicioMes->format("Y-m-d"),
            $ajustes,
            $orden,
            null,
            0
        );
        $encontrado = false;
        foreach ($disponibles as $lote) {
            $encontrado = $encontrado || $lote["id_lote"] === $idLote;
        }
        if (!$encontrado) {
            return "El lote elegido para un ajuste de "
                . ($campo === "migrantes" ? "migrantes" : "el día " . $campo)
                . " no está disponible o no tiene dosis suficientes en esa fecha, considerando los demás ajustes del mes.";
        }
    }
    return null;
}

/** Normaliza el nombre de un biológico para comparar criterios sin diferencias de acentos o mayúsculas. */
function paloteoNormalizarNombre($texto)
{
    $texto = mb_strtolower(trim((string)$texto), "UTF-8");
    return strtr($texto, ["á" => "a", "é" => "e", "í" => "i", "ó" => "o", "ú" => "u", "ü" => "u", "ñ" => "n"]);
}

// Criterio sobre el nombre del biológico: "=nombre" (exacto) o "texto" (contiene).
/** Traduce una clave de renglón del paloteo a una regla de coincidencia con el nombre del biológico. */
function paloteoCriterioBiologico($clave)
{
    $reglas = [
        "covid_pfizer" => "pfizer", "covid_moderna" => "moderna", "covid_otra" => "covid",
        "dpt_4_6" => "hexavalente", "tdpa_dpt_" => "=dpt", "tdpa_td_" => "=td", "tdpa_" => "tdpa",
        "bcg_" => "bcg", "hepb_" => "hepatitis b", "hexa_" => "hexavalente",
        "dpt_" => "=dpt", "rota_" => "rotavirus", "neumo20_" => "(20)", "neumo23_" => "(23)",
        "neumo_" => "(13)", "srp_" => "=srp", "sr_" => "=sr", "vph_" => "vph",
        "varicela_" => "varicela", "hepa_" => "hepatitis a", "td_" => "=td", "vsr_" => "vsr",
        "covid_" => "covid", "influenza" => "influenza"
    ];
    foreach ($reglas as $prefijo => $criterio) {
        if (strpos($clave, $prefijo) === 0) {
            return $criterio;
        }
    }
    return null;
}

/**
 * Dosis netas ajustadas manualmente en el paloteo, por lote.
 * El rango [$desde, $hasta) se compara contra el primer día del mes del paloteo.
 *
 * @return array<int, array{dosis: int, id_biologico: int}>
 */
/**
 * Suma los ajustes del paloteo por lote dentro del periodo indicado.
 *
 * Los ajustes antiguos sin lote elegido conservan la asignación automática por caducidad.
 *
 * @return array<int, array{dosis: int, id_biologico: int}>
 */
function paloteoAjustesDosisPorLote($conexion, $idUnidad, $desde = null, $hasta = null)
{
    static $catalogos = [];
    $idUnidad = (int)$idUnidad;
    if (!isset($catalogos[$idUnidad])) {
        $biologicos = [];
        $consulta = $conexion->query("SELECT id_biologico, nombre_biologico FROM BIOLOGICO");
        while ($consulta && ($fila = $consulta->fetch_assoc())) {
            $biologicos[(int)$fila["id_biologico"]] = paloteoNormalizarNombre($fila["nombre_biologico"]);
        }
        $lotes = [];
        $consulta = $conexion->query(
            "SELECT l.id_lote, p.id_biologico, l.fecha_caducidad
             FROM LOTE l INNER JOIN PRESENTACION p ON p.id_presentacion = l.id_presentacion
             WHERE EXISTS (SELECT 1 FROM MOVIMIENTO_BIOLOGICO mb WHERE mb.id_lote = l.id_lote
                           AND mb.id_unidad = $idUnidad AND mb.tipo_movimiento = 'Entrada')
                OR EXISTS (SELECT 1 FROM INVENTARIO_INICIAL_LOTE iil WHERE iil.id_lote = l.id_lote
                           AND iil.id_unidad = $idUnidad)
             ORDER BY l.fecha_caducidad, l.id_lote"
        );
        while ($consulta && ($fila = $consulta->fetch_assoc())) {
            $lotes[] = [(int)$fila["id_lote"], (int)$fila["id_biologico"], (string)$fila["fecha_caducidad"]];
        }
        $catalogos[$idUnidad] = [$biologicos, $lotes];
    }
    [$biologicos, $lotes] = $catalogos[$idUnidad];

    $elegirLote = static function ($clave, $inicioMes) use ($biologicos, $lotes) {
        $criterio = paloteoCriterioBiologico($clave);
        if ($criterio === null) {
            return null;
        }
        $candidatos = [];
        foreach ($lotes as $lote) {
            $nombre = $biologicos[$lote[1]] ?? "";
            $coincide = $criterio[0] === "=" ? $nombre === substr($criterio, 1) : strpos($nombre, $criterio) !== false;
            if ($coincide) {
                $candidatos[] = $lote;
            }
        }
        foreach ($candidatos as $lote) {
            if ($lote[2] >= $inicioMes) {
                return $lote;
            }
        }
        return $candidatos ? end($candidatos) : null;
    };

    $salida = [];
    foreach (paloteoAjustesFuentes() as $tabla => $extraer) {
        try {
            $existe = $conexion->query("SHOW TABLES LIKE '" . $tabla . "'");
            if (!$existe || $existe->num_rows === 0) {
                continue;
            }
            $stmt = $conexion->prepare("SELECT anio, mes, datos_json FROM " . $tabla . " WHERE id_unidad = ?");
            $stmt->bind_param("i", $idUnidad);
            $stmt->execute();
            $resultado = $stmt->get_result();
        } catch (Throwable $e) {
            continue;
        }
        while ($fila = $resultado->fetch_assoc()) {
            $inicioMes = sprintf("%04d-%02d-01", (int)$fila["anio"], (int)$fila["mes"]);
            if (($desde !== null && $inicioMes < $desde) || ($hasta !== null && $inicioMes >= $hasta)) {
                continue;
            }
            $datos = json_decode((string)$fila["datos_json"], true);
            $ajustes = is_array($datos["ajustes"] ?? null) ? $datos["ajustes"] : [];
            foreach ($extraer($ajustes) as [$clave, $dosis, $idLoteElegido]) {
                $lote = null;
                if ($dosis !== 0) {
                    foreach ($idLoteElegido ? $lotes : [] as $candidato) {
                        if ($candidato[0] === $idLoteElegido) {
                            $lote = $candidato;
                            break;
                        }
                    }
                    $lote = $lote ?? $elegirLote($clave, $inicioMes);
                }
                if ($lote === null) {
                    continue;
                }
                $salida[$lote[0]] = [
                    "dosis" => ($salida[$lote[0]]["dosis"] ?? 0) + $dosis,
                    "id_biologico" => $lote[1]
                ];
            }
        }
        $stmt->close();
    }
    return $salida;
}
