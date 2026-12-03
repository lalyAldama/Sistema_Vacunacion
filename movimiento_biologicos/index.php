<?php
require_once __DIR__ . "/../config/seguridad.php";

if (!isset($_SESSION["id_usuario"])) {
    header("Location: ../login.php");
    exit();
}

require_once "../config/conexion.php";
require_once __DIR__ . "/../config/unidad_contexto.php";
require_once __DIR__ . "/../Inventario_inicial/funciones.php";
$contextoUnidad = unidadObtenerContexto($conexion);
$idUnidad = $contextoUnidad["id_unidad"];
inventarioInicialCrearDetalles($conexion);
$soloConsulta = $contextoUnidad["solo_consulta"];
require_once __DIR__ . "/../vacunacion/funciones_vph.php";
asegurarEsquemaVph($conexion);

$zonaHoraria = new DateTimeZone("America/Mexico_City");
$mesActual = (new DateTimeImmutable("today", $zonaHoraria))->format("Y-m");
$mesSolicitado = $_GET["mes"] ?? "";
$mesValido = is_string($mesSolicitado)
    && preg_match('/^(\d{4})-(\d{2})$/', $mesSolicitado, $partes)
    && checkdate((int)$partes[2], 1, (int)$partes[1])
    && $mesSolicitado <= $mesActual;
$mes = $mesValido ? $mesSolicitado : $mesActual;
$puedeRegistrarMovimientos = $mes === $mesActual && !$soloConsulta;
$inicioMes = $mes . "-01";
$finMes = date("Y-m-d", strtotime($inicioMes . " +1 month"));
$inicioAnio = substr($mes, 0, 4) . "-01-01";
$nombreMes = date("F Y", strtotime($inicioMes));
$meses = ["January"=>"enero", "February"=>"febrero", "March"=>"marzo", "April"=>"abril", "May"=>"mayo", "June"=>"junio", "July"=>"julio", "August"=>"agosto", "September"=>"septiembre", "October"=>"octubre", "November"=>"noviembre", "December"=>"diciembre"];
$nombreMes = strtr($nombreMes, $meses);
$nombreMesEncabezado = mb_strtoupper(strtr(date("F", strtotime($inicioMes)), $meses), "UTF-8");
$anioEncabezado = substr($mes, 0, 4);

function cargarFilas($conexion, $sql, $tipos = "", ...$params) {
    $stmt = $conexion->prepare($sql);
    if (!$stmt) die("Error al preparar el informe: " . htmlspecialchars($conexion->error));
    if ($tipos !== "") $stmt->bind_param($tipos, ...$params);
    if (!$stmt->execute()) die("Error al consultar el informe: " . htmlspecialchars($stmt->error));
    $resultado = $stmt->get_result();
    $filas = $resultado->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $filas;
}

$biologicos = cargarFilas($conexion, "SELECT b.id_biologico, b.nombre_biologico,
                                            p.id_presentacion, p.nombre_presentacion
                                     FROM BIOLOGICO b
                                     LEFT JOIN PRESENTACION p ON p.id_biologico = b.id_biologico
                                     ORDER BY b.nombre_biologico, p.nombre_presentacion");

function normalizarNombre($texto) {
    $texto = mb_strtoupper(trim($texto), "UTF-8");
    $texto = strtr($texto, ["Á"=>"A", "É"=>"E", "Í"=>"I", "Ó"=>"O", "Ú"=>"U", "Ü"=>"U", "Ñ"=>"N"]);
    return preg_replace('/[^A-Z0-9]+/', '', $texto);
}

$catalogo = [
    ["grupo"=>"BCG", "filas"=>[["BCG", ["BCG"]]]],
    ["grupo"=>"HEPATITIS B", "familiaEdad"=>"HEPATITIS B", "filas"=>[
        ["ANTI HEPATITIS B Pediatrica", ["ANTI HEPATITIS B", "HEPATITIS B PEDIATRICA", "PRESENTACION HEPATITIS B PEDIATRICA"]],
        ["ANTI HEPATITIS B Adultos", ["ANTI HEPATITIS B", "HEPATITIS B ADULTOS", "PRESENTACION HEPATITIS B ADULTOS"]]
    ]],
    ["grupo"=>"HEPATITIS A", "filas"=>[["ANTI HEPATITIS A", ["ANTI HEPATITIS A", "HEPATITIS A"]]]],
    ["grupo"=>"DPT", "filas"=>[["DPT", ["DPT"]]]],
    ["grupo"=>"ROTAVIRUS", "filas"=>[["ROTAVIRUS\nRV1", ["ROTAVIRUS RV1", "ROTAVIRUS", "ANTIROTAVIRUS"]]]],
    ["grupo"=>"HEXAVALENTE", "filas"=>[
        ["HEXAVALENTE\n(DPTa+HB+VPI+Hib)", ["HEXAVALENTE DPTA HB VPI HIB", "HEXAVALENTE", "HEXAVALENTE ACELULAR"]],
        ["HEXAVALENTE/DPT", ["HEXAVALENTE DPT", "HEXAVALENTE DPT REEMPLAZO"]]
    ]],
    ["grupo"=>"NEUMOCOCO 13", "filas"=>[["ANTI NEUMOCOCO 13 VALENTE", ["ANTI NEUMOCOCO 13 VALENTE", "ANTINEUMOCOCO 13 VALENTE", "ANTINEUMOCOCICA CONJUGADA 13"]]]],
    ["grupo"=>"NEUMOCOCO 20", "filas"=>[["ANTI NEUMOCOCO 20 VALENTE", ["ANTI NEUMOCOCO 20 VALENTE", "ANTINEUMOCOCO 20 VALENTE", "ANTI NEUMO COCCICA 20 VALENTE", "ANTI NEUMO COCCO 20 VALENTE", "ANTINEUMOCOCICA CONJUGADA 20"]]]],
    ["grupo"=>"NEUMOCOCO 23", "filas"=>[["ANTI NEUMOCOCO 23 VALENTE", ["ANTI NEUMOCOCO 23 VALENTE", "ANTINEUMOCOCO 23 VALENTE", "ANTI NEUMO COCCICA 23 VALENTE", "ANTI NEUMO COCCO 23 VALENTE", "ANTINEUMOCOCICA POLISCARIDA 23"]]]],
    ["grupo"=>"TRIPLE VIRAL", "filas"=>[["TRIPLE VIRAL SRP", ["TRIPLE VIRAL SRP", "SRP"]]]],
    ["grupo"=>"DOBLE VIRAL", "filas"=>[["DOBLE VIRAL SR", ["DOBLE VIRAL SR", "DOBLE VIRAL"]]]],
    ["grupo"=>"VPH", "filas"=>[["VPH", ["VPH", "VIRUS DEL PAPILOMA HUMANO"]]]],
    ["grupo"=>"VARICELA", "filas"=>[["ANTI VARICELA", ["ANTI VARICELA", "VARICELA"]]]],
    ["grupo"=>"TD", "filas"=>[["TD", ["TD"]]]],
    ["grupo"=>"TDPA", "filas"=>[
        ["TDPA", ["TDPA"]], ["TDPA/TD", ["TDPA TD", "TDPA/TD"]], ["TDPA/DPT", ["TDPA DPT", "TDPA/DPT"]]
    ]],
    ["grupo"=>"INFLUENZA", "familiaEdad"=>"INFLUENZA", "filas"=>[
        ["ANTI INFLUENZA ESTACIONAL\nNIÑOS", ["ANTI INFLUENZA ESTACIONAL NINOS", "INFLUENZA ESTACIONAL NINOS", "INFLUENZA ESTACIONAL PEDIATRICA", "ANTI INFLUENZA PEDIATRICA", "PRESENTACION INFLUENZA PEDIATRICA"]],
        ["ANTI INFLUENZA ESTACIONAL\nADULTOS", ["ANTI INFLUENZA ESTACIONAL ADULTOS", "INFLUENZA ESTACIONAL ADULTOS", "PRESENTACION INFLUENZA ADULTOS"]]
    ]],
    ["grupo"=>"COVID PFIZER", "filas"=>[["COVID-19 PFIZER", ["COVID 19 PFIZER", "PFIZER COVID 19"]]]],
    ["grupo"=>"COVID MODERNA", "familiaEdad"=>"COVID MODERNA", "filas"=>[
        ["COVID-19 MODERNA NIÑOS", ["COVID 19 MODERNA NINOS", "MODERNA NINOS", "PRESENTACION COVID MODERNA PEDIATRICA"]],
        ["COVID-19 MODERNA ADULTOS", ["COVID 19 MODERNA ADULTOS", "MODERNA ADULTOS", "PRESENTACION COVID MODERNA ADULTOS"]]
    ]],
    ["grupo"=>"COVID OTRA", "filas"=>[["COVID-19 OTRA", ["COVID 19 OTRA", "OTRA COVID 19"]]]],
    ["grupo"=>"VSR", "filas"=>[["VIRUS SINCITAL\nRESPIRATORIO VSR", ["VIRUS SINCITAL RESPIRATORIO VSR", "VSR"]]]]
];
$idsPorNombre = [];
$presentacionesPorNombre = $presentacionesPorBiologico = [];
foreach ($biologicos as $biologico) {
    $idBio = (int)$biologico["id_biologico"];
    $idsPorNombre[normalizarNombre($biologico["nombre_biologico"])] = $idBio;
    if (!empty($biologico["id_presentacion"])) {
        $idPresentacion = (int)$biologico["id_presentacion"];
        $presentacionesPorNombre[normalizarNombre($biologico["nombre_presentacion"])] = ["id"=>$idPresentacion, "biologico"=>$idBio];
        $presentacionesPorBiologico[$idBio][] = $idPresentacion;
    }
}
foreach ($catalogo as &$grupo) {
    foreach ($grupo["filas"] as &$fila) {
        $fila["ids"] = [];
        $fila["presentaciones"] = [];
        foreach ($fila[1] as $alias) {
            $clave = normalizarNombre($alias);
            if (isset($idsPorNombre[$clave])) $fila["ids"][] = $idsPorNombre[$clave];
            if (isset($presentacionesPorNombre[$clave])) {
                $fila["presentaciones"][] = $presentacionesPorNombre[$clave]["id"];
                $fila["ids"][] = $presentacionesPorNombre[$clave]["biologico"];
            }
        }
        if ($grupo["grupo"] === "INFLUENZA") {
            $nombreFila = normalizarNombre($fila[0]);
            $esFilaPediatrica = strpos($nombreFila, "NINOS") !== false
                || strpos($nombreFila, "PEDIATR") !== false;
            foreach ($presentacionesPorNombre as $nombrePresentacion => $presentacion) {
                if (strpos($nombrePresentacion, "INFLUENZA") === false) continue;

                $esPresentacionPediatrica = strpos($nombrePresentacion, "NINO") !== false
                    || strpos($nombrePresentacion, "PEDIATR") !== false;
                $esPresentacionAdulta = strpos($nombrePresentacion, "ADULT") !== false;
                if (
                    ($esFilaPediatrica && $esPresentacionPediatrica)
                    || (!$esFilaPediatrica && $esPresentacionAdulta)
                ) {
                    $fila["presentaciones"][] = $presentacion["id"];
                    $fila["ids"][] = $presentacion["biologico"];
                }
            }
        }
        $fila["ids"] = array_values(array_unique($fila["ids"]));
        $fila["presentaciones"] = array_values(array_unique($fila["presentaciones"]));
        
        if (!$fila["presentaciones"]) {
            foreach ($fila["ids"] as $idBio) $fila["presentaciones"] = array_merge($fila["presentaciones"], $presentacionesPorBiologico[$idBio] ?? []);
            $fila["presentaciones"] = array_values(array_unique($fila["presentaciones"]));
        }
        if (isset($grupo["familiaEdad"])) {
            $fila["familiaEdad"] = $grupo["familiaEdad"];
            $fila["edadReporte"] = strpos(normalizarNombre($fila[0]), "PEDIATRICA") !== false
                || strpos(normalizarNombre($fila[0]), "NINOS") !== false
                ? "pediatrica"
                : "adulto";
        }
    }
    unset($fila);
}
unset($grupo);


$idHexavalente = null;
foreach (["HEXAVALENTE", "HEXAVALENTE DPTA HB VPI HIB", "HEXAVALENTE ACELULAR"] as $alias) {
    $idHexavalente = $idsPorNombre[normalizarNombre($alias)] ?? $idHexavalente;
}
$idDpt = $idsPorNombre[normalizarNombre("DPT")] ?? null;
$idTdpa = $idsPorNombre[normalizarNombre("TDPA")] ?? null;
$idTd = $idsPorNombre[normalizarNombre("TD")] ?? null;

$paresReemplazo = [];
$filaPorParReemplazo = [];
if ($idHexavalente !== null && $idDpt !== null) {
    $clavePar = $idHexavalente . ":" . $idDpt;
    $paresReemplazo[$clavePar] = normalizarNombre("HEXAVALENTE/DPT");
    $filaPorParReemplazo[$clavePar] = "HEXAVALENTE";
}
if ($idTdpa !== null && $idTd !== null) {
    $clavePar = $idTdpa . ":" . $idTd;
    $paresReemplazo[$clavePar] = normalizarNombre("TDPA/TD");
    $filaPorParReemplazo[$clavePar] = "TDPA";
}
if ($idTdpa !== null && $idDpt !== null) {
    $clavePar = $idTdpa . ":" . $idDpt;
    $paresReemplazo[$clavePar] = normalizarNombre("TDPA/DPT");
    $filaPorParReemplazo[$clavePar] = "TDPA";
}

$sqlReemplazosMes = "SELECT av.id_lote, av.fecha_aplicacion,
                            eb.id_biologico AS id_biologico_indicado,
                            p.id_biologico AS id_biologico_lote,
                            b.nombre_biologico AS nombre_biologico_reemplazo
                     FROM APLICACION_VACUNA av
                     INNER JOIN ESQUEMA_BIOLOGICO_DOSIS ebd
                         ON ebd.id_esquema_biologico_dosis = av.id_esquema_biologico_dosis
                     INNER JOIN ESQUEMA_BIOLOGICO eb
                         ON eb.id_esquema_biologico = ebd.id_esquema_biologico
                     INNER JOIN LOTE l ON l.id_lote = av.id_lote
                     INNER JOIN PRESENTACION p ON p.id_presentacion = l.id_presentacion
                     INNER JOIN BIOLOGICO b ON b.id_biologico = p.id_biologico
                     WHERE av.id_unidad = ?
                       AND av.fecha_aplicacion >= ?
                       AND av.fecha_aplicacion < ?
                     ORDER BY av.fecha_aplicacion, av.id_aplicacion_vacuna";
$aplicacionesMes = cargarFilas(
    $conexion,
    $sqlReemplazosMes,
    "iss",
    $idUnidad,
    $inicioMes,
    $finMes
);
$reemplazosPorLote = [];
$reemplazosPorFila = [];
foreach ($aplicacionesMes as $aplicacion) {
    $clavePar = (int)$aplicacion["id_biologico_indicado"]
        . ":"
        . (int)$aplicacion["id_biologico_lote"];
    if (!isset($filaPorParReemplazo[$clavePar])) {
        continue;
    }

    $idLote = (int)$aplicacion["id_lote"];
    $fecha = date("d/m/Y", strtotime($aplicacion["fecha_aplicacion"]));
    $nota = "Reemplazo de " . $filaPorParReemplazo[$clavePar]
        . " en fecha: " . $fecha;
    $reemplazosPorLote[$idLote][$nota] = $nota;

    $filaReemplazo = $paresReemplazo[$clavePar];
    $notaFila = "Fue reemplazada por: "
        . $aplicacion["nombre_biologico_reemplazo"]
        . " en fecha: "
        . $fecha;
    $reemplazosPorFila[$filaReemplazo][$notaFila] = $notaFila;
}

$sql = "SELECT p.id_biologico AS id_biologico_lote,
               eb.id_biologico AS id_biologico_indicado,
               COUNT(*) AS total
        FROM APLICACION_VACUNA av
        INNER JOIN LOTE l ON l.id_lote = av.id_lote
        INNER JOIN PRESENTACION p ON p.id_presentacion = l.id_presentacion
        INNER JOIN ESQUEMA_BIOLOGICO_DOSIS ebd
            ON ebd.id_esquema_biologico_dosis = av.id_esquema_biologico_dosis
        INNER JOIN ESQUEMA_BIOLOGICO eb
            ON eb.id_esquema_biologico = ebd.id_esquema_biologico
        WHERE av.id_unidad = ? AND av.fecha_aplicacion >= ? AND av.fecha_aplicacion < ?
        GROUP BY p.id_biologico, eb.id_biologico";
$aplicadasMes = cargarFilas($conexion, $sql, "iss", $idUnidad, $inicioMes, $finMes);
$aplicadasAnio = cargarFilas($conexion, $sql, "iss", $idUnidad, $inicioAnio, $finMes);
$sqlAplicacionesVphAnonimas = "SELECT pr.id_biologico AS id_biologico_lote,
                                      pr.id_biologico AS id_biologico_indicado,
                                      COUNT(*) AS total
                               FROM APLICACION_VPH_ANONIMA aa
                               INNER JOIN LOTE l ON l.id_lote = aa.id_lote
                               INNER JOIN PRESENTACION pr ON pr.id_presentacion = l.id_presentacion
                               WHERE aa.id_unidad = ? AND aa.fecha_aplicacion >= ? AND aa.fecha_aplicacion < ?
                               GROUP BY pr.id_biologico";
$aplicadasMes = array_merge(
    $aplicadasMes,
    cargarFilas($conexion, $sqlAplicacionesVphAnonimas, "iss", $idUnidad, $inicioMes, $finMes)
);
$aplicadasAnio = array_merge(
    $aplicadasAnio,
    cargarFilas($conexion, $sqlAplicacionesVphAnonimas, "iss", $idUnidad, $inicioAnio, $finMes)
);

$ajustesPaloteoMes = paloteoAjustesDosisPorLote($conexion, $idUnidad, $inicioMes, $finMes);
$ajustesPaloteoAnio = paloteoAjustesDosisPorLote($conexion, $idUnidad, $inicioAnio, $finMes);
foreach ([[&$aplicadasMes, $ajustesPaloteoMes], [&$aplicadasAnio, $ajustesPaloteoAnio]] as [&$destinoAjustes, $ajustesPeriodo]) {
    foreach ($ajustesPeriodo as $ajustePaloteo) {
        $destinoAjustes[] = [
            "id_biologico_lote" => $ajustePaloteo["id_biologico"],
            "id_biologico_indicado" => $ajustePaloteo["id_biologico"],
            "total" => $ajustePaloteo["dosis"]
        ];
    }
}
unset($destinoAjustes);

function separarAplicacionesPorBiologicoYReemplazo($filas, $paresReemplazo)
{
    $porBiologico = [];
    $porReemplazo = [];

    foreach ($filas as $fila) {
        $idBiologicoLote = (int)$fila["id_biologico_lote"];
        $idBiologicoIndicado = (int)$fila["id_biologico_indicado"];
        $clavePar = $idBiologicoIndicado . ":" . $idBiologicoLote;
        $total = (int)$fila["total"];

        if (isset($paresReemplazo[$clavePar])) {
            $claveFila = $paresReemplazo[$clavePar];
            $porReemplazo[$claveFila] = ($porReemplazo[$claveFila] ?? 0) + $total;
        } else {
            $porBiologico[$idBiologicoLote] =
                ($porBiologico[$idBiologicoLote] ?? 0) + $total;
        }
    }

    return [$porBiologico, $porReemplazo];
}

[$appsMes, $appsReemplazoMes] =
    separarAplicacionesPorBiologicoYReemplazo($aplicadasMes, $paresReemplazo);
[$appsAnio, $appsReemplazoAnio] =
    separarAplicacionesPorBiologicoYReemplazo($aplicadasAnio, $paresReemplazo);

$sqlDesecho = "SELECT p.id_presentacion,
                      SUM(CASE WHEN mb.fecha_movimiento >= ? AND mb.fecha_movimiento < ? THEN mb.cantidad_dosis ELSE 0 END) AS mes,
                      SUM(CASE WHEN mb.fecha_movimiento >= ? AND mb.fecha_movimiento < ? THEN mb.cantidad_dosis ELSE 0 END) AS anio
               FROM MOVIMIENTO_BIOLOGICO mb
               INNER JOIN LOTE l ON l.id_lote = mb.id_lote
               INNER JOIN PRESENTACION p ON p.id_presentacion = l.id_presentacion
               WHERE mb.id_unidad = ? AND mb.tipo_movimiento = 'Desecho'
                 AND mb.fecha_movimiento < ?
               GROUP BY p.id_presentacion";
$desechos = cargarFilas($conexion, $sqlDesecho, "ssssis", $inicioMes, $finMes, $inicioAnio, $finMes, $idUnidad, $finMes);

$sqlEntradas = "SELECT p.id_presentacion,
                       SUM(CASE WHEN mb.fecha_movimiento >= ? AND mb.fecha_movimiento < ? THEN mb.cantidad_frascos ELSE 0 END) AS mes,
                       SUM(CASE WHEN mb.fecha_movimiento >= ? AND mb.fecha_movimiento < ? THEN mb.cantidad_frascos ELSE 0 END) AS anio
                FROM MOVIMIENTO_BIOLOGICO mb
                INNER JOIN LOTE l ON l.id_lote = mb.id_lote
                INNER JOIN PRESENTACION p ON p.id_presentacion = l.id_presentacion
                WHERE mb.id_unidad = ? AND mb.tipo_movimiento = 'Entrada' AND mb.fecha_movimiento < ?
                GROUP BY p.id_presentacion";
$entradas = cargarFilas($conexion, $sqlEntradas, "ssssis", $inicioMes, $finMes, $inicioAnio, $finMes, $idUnidad, $finMes);


$sqlLotes = "SELECT b.id_biologico, b.nombre_biologico, p.id_presentacion, l.id_lote, l.numero_lote,
                    l.fecha_caducidad, p.dosis_por_frasco,
                    SUM(CASE WHEN mb.tipo_movimiento = 'Entrada' THEN mb.cantidad_frascos ELSE 0 END) AS recibidos,
                    (SELECT COUNT(*) FROM APLICACION_VACUNA av
                     WHERE av.id_lote = l.id_lote AND av.id_unidad = ? AND av.fecha_aplicacion < ?)
                    + (SELECT COUNT(*) FROM APLICACION_VPH_ANONIMA aa
                       WHERE aa.id_lote = l.id_lote AND aa.id_unidad = ? AND aa.fecha_aplicacion < ?) AS aplicaciones,
                    SUM(CASE WHEN mb.tipo_movimiento = 'Desecho' THEN mb.cantidad_dosis ELSE 0 END) AS dosis_desechadas,
                    COALESCE((
                        SELECT SUM(CASE
                            WHEN mbd.id_unidad = ? THEN -mbd.cantidad_frascos
                            WHEN mbd.id_unidad_receptora = ? THEN mbd.cantidad_frascos
                            ELSE 0
                        END)
                        FROM MOVIMIENTO_BIOLOGICO mbd
                        WHERE mbd.id_lote = l.id_lote
                          AND mbd.tipo_movimiento = 'Donación'
                          AND (mbd.id_unidad = ? OR mbd.id_unidad_receptora = ?)
                          AND mbd.fecha_movimiento < ?
                    ), 0) AS donaciones_netas,
                    MAX(CASE WHEN ii.confirmado_en IS NOT NULL AND ii.fecha_corte < ?
                        THEN iil.frascos_completos * p.dosis_por_frasco + iil.dosis_abiertas
                        ELSE 0 END) AS dosis_iniciales
             FROM LOTE l
             INNER JOIN PRESENTACION p ON p.id_presentacion = l.id_presentacion
             INNER JOIN BIOLOGICO b ON b.id_biologico = p.id_biologico
             LEFT JOIN INVENTARIO_INICIAL_LOTE iil ON iil.id_lote = l.id_lote AND iil.id_unidad = ?
             LEFT JOIN INVENTARIO_INICIAL ii ON ii.id_unidad = iil.id_unidad
             LEFT JOIN MOVIMIENTO_BIOLOGICO mb ON mb.id_lote = l.id_lote AND mb.id_unidad = ? AND mb.fecha_movimiento < ?
             GROUP BY b.id_biologico, b.nombre_biologico, p.id_presentacion, l.id_lote, l.numero_lote, l.fecha_caducidad, p.dosis_por_frasco
             HAVING recibidos <> 0 OR aplicaciones <> 0 OR dosis_desechadas <> 0 OR donaciones_netas <> 0 OR dosis_iniciales <> 0
             ORDER BY b.nombre_biologico, l.fecha_caducidad, l.numero_lote";
$lotesSaldo = cargarFilas(
    $conexion,
    $sqlLotes,
    "isisiiiissiis",
    $idUnidad,
    $finMes,
    $idUnidad,
    $finMes,
    $idUnidad,
    $idUnidad,
    $idUnidad,
    $idUnidad,
    $finMes,
    $finMes,
    $idUnidad,
    $idUnidad,
    $finMes
);
$lotesApertura = cargarFilas(
    $conexion,
    $sqlLotes,
    "isisiiiissiis",
    $idUnidad,
    $inicioMes,
    $idUnidad,
    $inicioMes,
    $idUnidad,
    $idUnidad,
    $idUnidad,
    $idUnidad,
    $inicioMes,
    $inicioMes,
    $idUnidad,
    $idUnidad,
    $inicioMes
);

$sumarAjustesPaloteoALotes = static function (array $lotes, array $ajustes): array {
    foreach ($lotes as &$lote) {
        $lote["aplicaciones"] = (float)$lote["aplicaciones"]
            + ($ajustes[(int)$lote["id_lote"]]["dosis"] ?? 0);
    }
    return $lotes;
};
$lotesSaldo = $sumarAjustesPaloteoALotes(
    $lotesSaldo,
    paloteoAjustesDosisPorLote($conexion, $idUnidad, null, $finMes)
);
$lotesApertura = $sumarAjustesPaloteoALotes(
    $lotesApertura,
    paloteoAjustesDosisPorLote($conexion, $idUnidad, null, $inicioMes)
);

$sqlLotesConMovimientoMes = "SELECT mb.id_lote
                             FROM MOVIMIENTO_BIOLOGICO mb
                             WHERE mb.fecha_movimiento >= ? AND mb.fecha_movimiento < ?
                               AND (
                                   (mb.id_unidad = ? AND mb.tipo_movimiento IN ('Entrada', 'Desecho', 'Donación'))
                                   OR (mb.tipo_movimiento = 'Donación' AND mb.id_unidad_receptora = ?)
                               )
                             UNION
                             SELECT av.id_lote
                             FROM APLICACION_VACUNA av
                             WHERE av.id_unidad = ? AND av.id_lote IS NOT NULL AND av.fecha_aplicacion >= ? AND av.fecha_aplicacion < ?
                             UNION
                             SELECT aa.id_lote
                             FROM APLICACION_VPH_ANONIMA aa
                             WHERE aa.id_unidad = ? AND aa.fecha_aplicacion >= ? AND aa.fecha_aplicacion < ?";
$movimientosLotesMes = cargarFilas(
    $conexion,
    $sqlLotesConMovimientoMes,
    "ssiiississ",
    $inicioMes,
    $finMes,
    $idUnidad,
    $idUnidad,
    $idUnidad,
    $inicioMes,
    $finMes,
    $idUnidad,
    $inicioMes,
    $finMes
);
$lotesConMovimientoMes = [];
foreach (array_keys($ajustesPaloteoMes) as $idLoteAjustado) {
    $lotesConMovimientoMes[(int)$idLoteAjustado] = true;
}
foreach ($movimientosLotesMes as $movimientoLote) {
    $lotesConMovimientoMes[(int)$movimientoLote["id_lote"]] = true;
}

$sqlLotesMes = "SELECT b.id_biologico, p.id_presentacion, l.id_lote, l.numero_lote,
                       l.fecha_caducidad, SUM(mb.cantidad_frascos) AS frascos,
                       GROUP_CONCAT(DISTINCT NULLIF(TRIM(mb.observaciones), '') SEPARATOR ' | ') AS observaciones
                FROM MOVIMIENTO_BIOLOGICO mb
                INNER JOIN LOTE l ON l.id_lote = mb.id_lote
                INNER JOIN PRESENTACION p ON p.id_presentacion = l.id_presentacion
                INNER JOIN BIOLOGICO b ON b.id_biologico = p.id_biologico
                WHERE mb.id_unidad = ? AND mb.tipo_movimiento = 'Entrada'
                  AND mb.fecha_movimiento >= ? AND mb.fecha_movimiento < ?
                GROUP BY b.id_biologico, p.id_presentacion, l.id_lote, l.numero_lote, l.fecha_caducidad
                ORDER BY b.nombre_biologico, l.fecha_caducidad";
$lotesEntradasMes = cargarFilas($conexion, $sqlLotesMes, "iss", $idUnidad, $inicioMes, $finMes);

$sqlLotesDesecho = "SELECT p.id_presentacion, l.id_lote,
                           GROUP_CONCAT(DISTINCT NULLIF(TRIM(mb.observaciones), '') SEPARATOR ' | ') AS observaciones
                    FROM MOVIMIENTO_BIOLOGICO mb
                    INNER JOIN LOTE l ON l.id_lote = mb.id_lote
                    INNER JOIN PRESENTACION p ON p.id_presentacion = l.id_presentacion
                    WHERE mb.id_unidad = ? AND mb.tipo_movimiento = 'Desecho'
                      AND mb.fecha_movimiento >= ? AND mb.fecha_movimiento < ?
                    GROUP BY p.id_presentacion, l.id_lote";
$lotesDesechoMes = cargarFilas($conexion, $sqlLotesDesecho, "iss", $idUnidad, $inicioMes, $finMes);


$sqlLotesDonacion = "SELECT p.id_presentacion, l.id_lote,
                            SUM(mb.cantidad_dosis) AS dosis_donadas,
                            GROUP_CONCAT(DISTINCT CASE
                                WHEN mb.id_unidad_receptora IS NULL AND mb.observaciones LIKE 'Unidad receptora: %'
                                THEN TRIM(SUBSTRING_INDEX(SUBSTRING(mb.observaciones, 19), CHAR(10), 1))
                                ELSE u.nombre_unidad END SEPARATOR ' | ') AS unidad_receptora,
                            GROUP_CONCAT(DISTINCT NULLIF(TRIM(CASE
                                WHEN mb.id_unidad_receptora IS NULL AND mb.observaciones LIKE 'Unidad receptora: %'
                                THEN SUBSTRING(mb.observaciones, LOCATE(CHAR(10), mb.observaciones) + 1)
                                ELSE mb.observaciones END), '') SEPARATOR ' | ') AS observaciones
                     FROM MOVIMIENTO_BIOLOGICO mb
                     INNER JOIN LOTE l ON l.id_lote = mb.id_lote
                     INNER JOIN PRESENTACION p ON p.id_presentacion = l.id_presentacion
                     LEFT JOIN UNIDAD u ON u.id_unidad = mb.id_unidad_receptora
                     WHERE mb.id_unidad = ?
                       AND mb.tipo_movimiento = 'Donación'
                       AND mb.fecha_movimiento >= ?
                       AND mb.fecha_movimiento < ?
                     GROUP BY p.id_presentacion, l.id_lote";

$lotesDonacionMes = cargarFilas(
    $conexion,
    $sqlLotesDonacion,
    "iss",
    $idUnidad,
    $inicioMes,
    $finMes
);

$sqlJeringas = "SELECT j.id_jeringa, j.tipo,
                       COALESCE(SUM(CASE
                           WHEN mj.fecha_movimiento < ? THEN
                               CASE WHEN mj.tipo_movimiento = 'Entrada' THEN mj.cantidad_jeringas ELSE -mj.cantidad_jeringas END
                           ELSE 0
                       END), 0) AS existencia_inicial,
                       COALESCE(SUM(CASE
                           WHEN mj.fecha_movimiento >= ? AND mj.fecha_movimiento < ?
                                AND mj.tipo_movimiento = 'Entrada' THEN mj.cantidad_jeringas
                           ELSE 0
                       END), 0) AS entradas_mes,
                       COALESCE(SUM(CASE
                           WHEN mj.fecha_movimiento >= ? AND mj.fecha_movimiento < ?
                                AND mj.tipo_movimiento = 'Uso' THEN mj.cantidad_jeringas
                           ELSE 0
                       END), 0) AS usos_mes,
                       COALESCE(SUM(CASE
                           WHEN mj.fecha_movimiento >= ? AND mj.fecha_movimiento < ?
                                AND mj.tipo_movimiento = 'Desecho' THEN mj.cantidad_jeringas
                           ELSE 0
                       END), 0) AS desechos_mes,
                       COALESCE(SUM(CASE
                           WHEN mj.fecha_movimiento >= ? AND mj.fecha_movimiento < ?
                                AND mj.tipo_movimiento = 'Uso' THEN mj.cantidad_jeringas
                           ELSE 0
                       END), 0) AS usos_anio,
                       COALESCE(SUM(CASE
                           WHEN mj.fecha_movimiento < ? THEN
                               CASE WHEN mj.tipo_movimiento = 'Entrada' THEN mj.cantidad_jeringas ELSE -mj.cantidad_jeringas END
                           ELSE 0
                       END), 0) AS existencia_final,
                       COALESCE((
                           SELECT mj2.necesidad
                           FROM MOVIMIENTO_JERINGA mj2
                           WHERE mj2.id_jeringa = j.id_jeringa
                             AND mj2.id_unidad = ?
                             AND mj2.fecha_movimiento < ?
                           ORDER BY mj2.fecha_movimiento DESC, mj2.id_movimiento_jeringa DESC
                           LIMIT 1
                       ), 0) AS necesidad
                FROM JERINGA j
                LEFT JOIN MOVIMIENTO_JERINGA mj
                    ON mj.id_jeringa = j.id_jeringa
                   AND mj.id_unidad = ?
                   AND mj.fecha_movimiento < ?
                GROUP BY j.id_jeringa, j.tipo
                ORDER BY j.tipo";
$jeringas = cargarFilas(
    $conexion,
    $sqlJeringas,
    str_repeat("s", 10) . "isis",
    $inicioMes,
    $inicioMes,
    $finMes,
    $inicioMes,
    $finMes,
    $inicioMes,
    $finMes,
    $inicioAnio,
    $finMes,
    $finMes,
    $idUnidad,
    $finMes,
    $idUnidad,
    $finMes
);

$jeringasIniciales = cargarFilas(
    $conexion,
    "SELECT iij.id_jeringa, iij.cantidad, ii.fecha_corte
     FROM INVENTARIO_INICIAL_JERINGA iij
     INNER JOIN INVENTARIO_INICIAL ii ON ii.id_unidad = iij.id_unidad
     WHERE iij.id_unidad = ? AND ii.confirmado_en IS NOT NULL AND ii.fecha_corte < ?",
    "is",
    $idUnidad,
    $finMes
);
$inicialJeringaPorId = [];
foreach ($jeringasIniciales as $inicialJeringa) {
    $inicialJeringaPorId[(int)$inicialJeringa["id_jeringa"]] = $inicialJeringa;
}
foreach ($jeringas as &$jeringa) {
    $inicial = $inicialJeringaPorId[(int)$jeringa["id_jeringa"]] ?? null;
    if ($inicial) {
        $jeringa["existencia_final"] += (int)$inicial["cantidad"];
        if ($inicial["fecha_corte"] < $inicioMes) {
            $jeringa["existencia_inicial"] += (int)$inicial["cantidad"];
        }
    }
}
unset($jeringa);


function mapaPorBiologico($filas, $campo = "total", $idCampo = "id_biologico") {
    $mapa = [];
    foreach ($filas as $fila) $mapa[(int)$fila[$idCampo]] = $fila[$campo];
    return $mapa;
}
$desechoMes = mapaPorBiologico($desechos, "mes", "id_presentacion");
$desechoAnio = mapaPorBiologico($desechos, "anio", "id_presentacion");
$entradasMes = mapaPorBiologico($entradas, "mes", "id_presentacion");
$entradasAnio = mapaPorBiologico($entradas, "anio", "id_presentacion");
$detallePorBio = $aperturaPorBio = [];
foreach ($lotesApertura as $lote) {
    $dosisPorFrasco = max(1, (float)$lote["dosis_por_frasco"]);
    $existencia = (float)$lote["recibidos"]
        + (float)$lote["donaciones_netas"]
        + ((float)$lote["dosis_iniciales"] - (float)$lote["aplicaciones"] - (float)$lote["dosis_desechadas"])
            / $dosisPorFrasco;
    $idBiologico = (int)$lote["id_biologico"];
    $aperturaPorBio[$idBiologico] =
        ($aperturaPorBio[$idBiologico] ?? 0) + $existencia;
}
foreach ($lotesEntradasMes as $lote) $detallePorBio[(int)$lote["id_presentacion"]][(int)$lote["id_lote"]]["entrada"] = $lote;
foreach ($lotesSaldo as $lote) {
    $dosisPorFrasco = max(1, (float)$lote["dosis_por_frasco"]);
    $saldoEnDosis = ((float)$lote["recibidos"] + (float)$lote["donaciones_netas"]) * $dosisPorFrasco
        + (float)$lote["dosis_iniciales"] - (float)$lote["aplicaciones"] - (float)$lote["dosis_desechadas"];
    if ($saldoEnDosis != 0 || isset($lotesConMovimientoMes[(int)$lote["id_lote"]])) {
        $detallePorBio[(int)$lote["id_presentacion"]][(int)$lote["id_lote"]]["saldo"] = $lote;
    }
}
foreach ($lotesDesechoMes as $lote) $detallePorBio[(int)$lote["id_presentacion"]][(int)$lote["id_lote"]]["desecho"] = $lote;
foreach ($lotesDonacionMes as $lote) {
    $detallePorBio[(int)$lote["id_presentacion"]][(int)$lote["id_lote"]]["donacion"] = $lote;
}

$appsEdadMes = $appsEdadAnio = [];
$rangosEdad = ["mes"=>[$inicioMes, $finMes], "anio"=>[$inicioAnio, $finMes]];
foreach ($catalogo as $grupo) {
    if (empty($grupo["familiaEdad"])) continue;
    $idsFamilia = [];
    foreach ($grupo["filas"] as $definicion) $idsFamilia = array_merge($idsFamilia, $definicion["ids"]);
    $idsFamilia = array_values(array_unique(array_map("intval", $idsFamilia)));
    if (!$idsFamilia) continue;

    $listaIds = implode(",", $idsFamilia);
    foreach ($rangosEdad as $periodo => [$desde, $hasta]) {
        $sqlEdad = "SELECT
                        SUM(CASE WHEN DATEDIFF(av.fecha_aplicacion, pa.fecha_nacimiento) BETWEEN 0 AND 7 THEN 1 ELSE 0 END) AS pediatrica,
                        SUM(CASE WHEN DATEDIFF(av.fecha_aplicacion, pa.fecha_nacimiento) >= 8 THEN 1 ELSE 0 END) AS adulto
                    FROM APLICACION_VACUNA av
                    INNER JOIN PACIENTE pa ON pa.id_paciente = av.id_paciente
                    INNER JOIN LOTE l ON l.id_lote = av.id_lote
                    INNER JOIN PRESENTACION pr ON pr.id_presentacion = l.id_presentacion
                    WHERE av.id_unidad = ? AND av.fecha_aplicacion >= ? AND av.fecha_aplicacion < ?
                      AND pr.id_biologico IN ($listaIds)";
        $conteoEdad = cargarFilas(
            $conexion,
            $sqlEdad,
            "iss",
            $idUnidad,
            $desde,
            $hasta
        )[0] ?? ["pediatrica"=>0, "adulto"=>0];
        // Los ajustes del paloteo no tienen edad: se cuentan en la fila de adultos.
        $ajustesPeriodo = $periodo === "mes" ? $ajustesPaloteoMes : $ajustesPaloteoAnio;
        foreach ($ajustesPeriodo as $ajustePaloteo) {
            if (in_array((int)$ajustePaloteo["id_biologico"], $idsFamilia, true)) {
                $conteoEdad["adulto"] = (float)$conteoEdad["adulto"] + $ajustePaloteo["dosis"];
            }
        }
        $destino = $periodo === "mes" ? "appsEdadMes" : "appsEdadAnio";
        ${$destino}[$grupo["familiaEdad"]] = $conteoEdad;
    }
}

function h($valor) { return htmlspecialchars((string)$valor, ENT_QUOTES, "UTF-8"); }
function fmt($valor) { return number_format((float)$valor, 2, ".", ""); }
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Movimiento de biológicos</title>
    <link rel="stylesheet" href="../css/estilos.css">
    <style>
        .filtro-informe { display: flex; align-items: end; gap: 8px; margin: 16px 0; }
        .filtro-informe input[type="month"] { width: 175px; }
        .boton-icono { display: inline-flex; width: 40px; height: 40px; align-items: center; justify-content: center; padding: 8px; border: 0; border-radius: 5px; cursor: pointer; }
        .boton-icono svg { width: 20px; height: 20px; }
        .boton-icono:disabled { opacity: .55; cursor: not-allowed; }
        .tabla-movimiento { overflow-x: auto; }
        .tabla-movimiento table { min-width: 1250px; border-collapse: collapse; }
        .tabla-movimiento th, .tabla-movimiento td { border: 3px solid #333; padding: 10px; text-align: center; vertical-align: middle; }
        .tabla-movimiento th { background: #f1f1f1; }
        .tabla-movimiento thead tr:first-child th:first-child { background: #fff200; }
        .tabla-jeringas table { min-width: 950px; }
        .tabla-movimiento td.biologico { text-align: center; }
        .detalle-lote { display: block; white-space: nowrap; }
        .saldo-negativo { color: #b00020; font-weight: bold; }
        .nota-reemplazo { margin: 12px 0; }
        .detalle-enlace {
            display: inline-block;
            margin-top: 4px;
            color: #687386;
            font-size: 0.82em;
            text-decoration: none;
        }
        .detalle-enlace:hover {
            color: #245a84;
            text-decoration: underline;
        }
        .movimiento {
            display: inline-block;
            padding: 3px 6px;
            border-radius: 3px;
            font-weight: 700;
        }
        .movimiento-entrada {
            color: #145c2b;
            background: #b8f2c8;
        }
        .movimiento-desecho {
            color: #124e75;
            background: #b8e5ff;
        }
        .movimiento-donacion {
            color: #665000;
            background: #fff176;
        }
        .movimiento-reemplazo {
            color: #6a1b9a;
            background: #f1e5f5;
        }
        .movimiento .detalle-enlace {
            color: inherit;
        }
        .botones button:disabled {
            background: #87949a;
            cursor: not-allowed;
            opacity: 0.7;
        }
        .encabezado-institucional {
            display: grid;
            grid-template-columns: repeat(12, minmax(0, 1fr));
            gap: 0 10px;
            margin: 0 0 22px;
            padding: 14px;
            border: 1px solid #DCE9ED;
            border-left: 5px solid #347F91;
            border-radius: 8px;
            background: #fff;
            color: #34495E;
            box-shadow: 0 2px 8px rgba(40, 95, 112, 0.08);
        }
        .encabezado-institucional h2 {
            grid-column: 1 / -1;
            margin: 0 0 6px;
            padding: 2px 0 8px;
            border-bottom: 2px solid #347F91;
            color: #285F70;
            font-size: 14px;
            text-align: center;
        }
        .campo-encabezado {
            display: flex;
            align-items: center;
            min-width: 0;
            gap: 6px;
            padding: 5px 2px;
            border-bottom: 1px solid #DCE9ED;
        }
        .campo-encabezado label {
            flex: 0 0 auto;
            margin: 0;
            color: #285F70;
            font-size: 10px;
            white-space: nowrap;
        }
        .campo-encabezado input {
            min-width: 0;
            min-height: 25px;
            padding: 2px 4px;
            border: 0;
            border-radius: 0;
            border-bottom: 2px solid #347F91;
            background: transparent;
            color: #34495E;
            font-size: 12px;
            font-weight: 600;
            text-align: center;
        }
        .campo-encabezado input:focus {
            outline: 1px solid #347F91;
            box-shadow: none;
        }
        .campo-entidad { grid-column: span 6; }
        .campo-region { grid-column: span 3; }
        .campo-unidad { grid-column: span 6; }
        .campo-clues { grid-column: span 6; }
        .campo-elabora { grid-column: span 6; }
        .campo-puesto { grid-column: span 6; }
        .campo-periodo { grid-column: span 2; }
        .estado-encabezado {
            grid-column: 1 / -1;
            margin: 4px 0 0;
            color: #52636b;
            font-size: 11px;
            text-align: right;
        }
        @media (max-width: 700px) {
            .campo-encabezado { grid-column: span 6; }
            .campo-entidad, .campo-unidad, .campo-elabora { grid-column: 1 / -1; }
        }
        @media print {
            .campo-encabezado input {
                border: 0;
                border-bottom: 2px solid #347F91;
                appearance: none;
                -webkit-appearance: none;
            }
            .estado-encabezado { display: none; }
        }
    </style>
    <link rel="stylesheet" href="../css/tema_reportes.css">
</head>
<body>
    <h1>MOVIMIENTO DE BIOLÓGICOS Y JERINGAS</h1>
    <section class="encabezado-institucional" aria-label="Encabezado institucional editable">
        <h2>SERVICIOS DE SALUD DE CHIHUAHUA</h2>
        <div class="campo-encabezado campo-entidad">
            <label for="encabezado-entidad">ENTIDAD FEDERATIVA</label>
            <input id="encabezado-entidad" data-encabezado="entidad" value="CHIHUAHUA">
        </div>
        <div class="campo-encabezado campo-region">
            <label for="encabezado-region">REGIÓN</label>
            <input id="encabezado-region" data-encabezado="region" value="3">
        </div>
        <div class="campo-encabezado campo-unidad">
            <label for="encabezado-unidad">UNIDAD</label>
            <input id="encabezado-unidad" data-encabezado="unidad" value="CENTRO DE SALUD COLONIA ALMANCÉN">
        </div>
        <div class="campo-encabezado campo-clues">
            <label for="encabezado-clues">CLUES</label>
            <input id="encabezado-clues" data-encabezado="clues" value="CHSSA001685">
        </div>
        <div class="campo-encabezado campo-elabora">
            <label for="encabezado-elabora">ELABORA</label>
            <input id="encabezado-elabora" data-encabezado="elabora" value="ENFRA. Remedios Díaz García">
        </div>
        <div class="campo-encabezado campo-puesto">
            <label for="encabezado-puesto">PUESTO</label>
            <input id="encabezado-puesto" data-encabezado="puesto" value="ENFERMERO">
        </div>
        <div class="campo-encabezado campo-periodo">
            <label for="encabezado-mes">MES</label>
            <input id="encabezado-mes" value="<?php echo h($nombreMesEncabezado); ?>" readonly>
        </div>
        <div class="campo-encabezado campo-periodo">
            <label for="encabezado-anio">AÑO</label>
            <input id="encabezado-anio" value="<?php echo h($anioEncabezado); ?>" readonly>
        </div>

    </section>
        <form class="filtro-informe" method="get">
        <label for="mes"><strong>MES DEL INFORME:</strong></label>
        <input id="mes" name="mes" type="month" max="<?php echo h($mesActual); ?>" value="<?php echo h($mes); ?>">
        <button class="boton-icono" type="submit" aria-label="Consultar informe" title="Consultar informe">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="10.8" cy="10.8" r="6.8"></circle><path d="m16 16 5 5"></path>
            </svg>
        </button>
    </form>

    <h2>MOVIMIENTO DE BIOLÓGICOS</h2>
    <div class="botones">
        <?php if ($puedeRegistrarMovimientos): ?>
        <a class="btn boton-icono" href="entrada.php" aria-label="Agregar nueva entrada" title="Agregar nueva entrada">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7.5 12 3l8 4.5v9L12 21l-8-4.5z"></path><path d="m4.5 7.8 7.5 4.4 7.5-4.4M12 12.2V21"></path><path d="M12 6v4m-2-2h4"></path></svg>
        </a>
        <a class="btn boton-icono" href="desecho.php" aria-label="Registrar desecho" title="Registrar desecho">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M10 11v6m4-6v6M6 7l1 14h10l1-14M9 7V4h6v3"></path></svg>
        </a>
        <a class="btn boton-icono" href="donacion.php" aria-label="Registrar donación" title="Registrar donación">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s-8-4.8-8-11a4.5 4.5 0 0 1 8-2.8A4.5 4.5 0 0 1 20 10c0 6.2-8 11-8 11Z"></path><path d="M8 12h8m-4-4v8"></path></svg>
        </a>
        <?php else: ?>
        <button class="btn boton-icono" type="button" disabled aria-label="Agregar nueva entrada deshabilitada" title="Agregar nueva entrada deshabilitada">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7.5 12 3l8 4.5v9L12 21l-8-4.5z"></path><path d="m4.5 7.8 7.5 4.4 7.5-4.4M12 12.2V21"></path><path d="M12 6v4m-2-2h4"></path></svg>
        </button>
        <button class="btn boton-icono" type="button" disabled aria-label="Registrar desecho deshabilitado" title="Registrar desecho deshabilitado">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M10 11v6m4-6v6M6 7l1 14h10l1-14M9 7V4h6v3"></path></svg>
        </button>
        <button class="btn boton-icono" type="button" disabled aria-label="Registrar donación deshabilitada" title="Registrar donación deshabilitada">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s-8-4.8-8-11a4.5 4.5 0 0 1 8-2.8A4.5 4.5 0 0 1 20 10c0 6.2-8 11-8 11Z"></path><path d="M8 12h8m-4-4v8"></path></svg>
        </button>
        <?php endif; ?>
    </div>
    <?php if (!$puedeRegistrarMovimientos): ?>
        <p role="status">Estás consultando un periodo anterior. Los registros están deshabilitados para proteger el informe histórico.</p>
    <?php endif; ?>
    <p><strong>PERIODO:</strong> <?php echo h(mb_strtoupper($nombreMes, "UTF-8")); ?></p>
    <div class="contenedor-tabla tabla-movimiento">
        <table>
            <thead>
                <tr>
                    <th rowspan="3">EXISTENCIA DEL MES ANTERIOR<br>EN FRASCOS</th>
                    <th rowspan="3">BIOLÓGICO</th>
                    <th colspan="4">FRASCOS RECIBIDOS</th>
                    <th colspan="2">DOSIS EN EL MES</th>
                    <th colspan="2">EN EL AÑO</th>
                    <th colspan="3">EXISTENCIA AL CORTE DEL INFORME</th>
                    <th rowspan="3">DOSIS DONADAS</th>
                    <th rowspan="3">UNIDAD QUE RECIBIÓ LA DONACIÓN</th>
                    <th rowspan="3">OBSERVACIONES</th>
                    <th rowspan="3">NECESIDAD</th>
                </tr>
                <tr>
                    <th colspan="3">EN EL MES</th><th rowspan="2">EN EL AÑO</th>
                    <th rowspan="2">APLICADAS</th><th rowspan="2">DESECHADAS</th>
                    <th rowspan="2">APLICADAS</th><th rowspan="2">DESECHADAS</th>
                    <th rowspan="2">CANTIDAD</th><th rowspan="2">LOTE</th><th rowspan="2">CADUCIDAD</th>
                </tr>
                <tr><th>CANTIDAD</th><th>LOTE</th><th>CADUCIDAD</th></tr>
            </thead>
            <tbody>
            <?php foreach ($catalogo as $grupo):
                $filasGrupo = [];
                foreach ($grupo["filas"] as $definicion) {
                    $detalles = [];
                    foreach ($definicion["presentaciones"] as $idPresentacion) {
                        foreach (($detallePorBio[$idPresentacion] ?? []) as $idLote => $detalle) $detalles[$idLote] = $detalle;
                    }
                    uasort($detalles, function($a, $b) {
                        $la = $a["saldo"] ?? $a["entrada"];
                        $lb = $b["saldo"] ?? $b["entrada"];
                        return strcmp($la["fecha_caducidad"] . $la["numero_lote"], $lb["fecha_caducidad"] . $lb["numero_lote"]);
                    });
                    $filasGrupo[] = ["definicion"=>$definicion, "detalles"=>array_values($detalles), "cantidad_filas"=>max(1, count($detalles))];
                }
                $totalFilasGrupo = array_sum(array_column($filasGrupo, "cantidad_filas"));
                $idsGrupo = [];
                $presentacionesGrupo = [];
                foreach ($grupo["filas"] as $definicion) {
                    $idsGrupo = array_merge($idsGrupo, $definicion["ids"]);
                    $presentacionesGrupo = array_merge(
                        $presentacionesGrupo,
                        $definicion["presentaciones"]
                    );
                }
                $existenciaAnterior = 0;
                foreach (array_unique($idsGrupo) as $idBioGrupo) $existenciaAnterior += (float)($aperturaPorBio[$idBioGrupo] ?? 0);
                $entradasAnioGrupo = 0;
                foreach (array_unique($presentacionesGrupo) as $idPresentacionGrupo) {
                    $entradasAnioGrupo += (float)($entradasAnio[$idPresentacionGrupo] ?? 0);
                }
                $existenciaCorteGrupo = 0;
                if (!empty($grupo["familiaEdad"])) {
                    $lotesExistenciaContados = [];
                    foreach ($filasGrupo as $filaFamilia) {
                        foreach ($filaFamilia["detalles"] as $detalleFamilia) {
                            $saldoFamilia = $detalleFamilia["saldo"] ?? null;
                            if (!$saldoFamilia) continue;

                            $idLoteFamilia = (int)$saldoFamilia["id_lote"];
                            if (isset($lotesExistenciaContados[$idLoteFamilia])) continue;
                            $lotesExistenciaContados[$idLoteFamilia] = true;

                            $dosisPorFrascoFamilia = max(
                                1,
                                (float)$saldoFamilia["dosis_por_frasco"]
                            );
                            $existenciaCorteGrupo += (float)$saldoFamilia["recibidos"]
                                + (float)$saldoFamilia["donaciones_netas"]
                                + ((float)$saldoFamilia["dosis_iniciales"] - (
                                    (float)$saldoFamilia["aplicaciones"]
                                    + (float)$saldoFamilia["dosis_desechadas"]
                                )) / $dosisPorFrascoFamilia;
                        }
                    }
                }
                $esPrimeraFilaGrupo = true;
                foreach ($filasGrupo as $indiceDatosFila => $datosFila):
                    $definicion = $datosFila["definicion"];
                    $idsFila = $definicion["ids"];
                    $cantidadFilasProducto = $datosFila["cantidad_filas"];
                    $esPrimeraFilaFamilia = $indiceDatosFila === 0;
                    for ($i = 0; $i < $cantidadFilasProducto; $i++):
                        $detalle = $datosFila["detalles"][$i] ?? [];
                        $loteSaldo = $detalle["saldo"] ?? null;
                        $loteEntrada = $detalle["entrada"] ?? null;
                        $loteDesecho = $detalle["desecho"] ?? null;
                        $loteDonacion = $detalle["donacion"] ?? null;
                        $dpf = $loteSaldo ? max(1, (float)$loteSaldo["dosis_por_frasco"]) : 1;
                        $stockLote = $loteSaldo
                            ? (float)$loteSaldo["recibidos"]
                                + (float)$loteSaldo["donaciones_netas"]
                                + ((float)$loteSaldo["dosis_iniciales"] - (float)$loteSaldo["aplicaciones"] - (float)$loteSaldo["dosis_desechadas"]) / $dpf
                            : 0;
                        $sumarBio = function($mapa) use ($idsFila) { $total = 0; foreach ($idsFila as $id) $total += (float)($mapa[$id] ?? 0); return $total; };
                        $sumarPresentacion = function($mapa) use ($definicion) { $total = 0; foreach ($definicion["presentaciones"] as $id) $total += (float)($mapa[$id] ?? 0); return $total; };
                        $aplicadasMesFila = isset($definicion["familiaEdad"])
                            ? (float)($appsEdadMes[$definicion["familiaEdad"]][$definicion["edadReporte"]] ?? 0)
                            : $sumarBio($appsMes)
                                + (float)($appsReemplazoMes[normalizarNombre($definicion[0])] ?? 0);
                        $aplicadasAnioFila = isset($definicion["familiaEdad"])
                            ? (float)($appsEdadAnio[$definicion["familiaEdad"]][$definicion["edadReporte"]] ?? 0)
                            : $sumarBio($appsAnio)
                                + (float)($appsReemplazoAnio[normalizarNombre($definicion[0])] ?? 0);
            ?>
                <tr>
                    <?php if ($esPrimeraFilaGrupo): ?>
                    <td rowspan="<?php echo $totalFilasGrupo; ?>"><?php echo fmt($existenciaAnterior); ?></td>
                    <?php $esPrimeraFilaGrupo = false; endif; ?>
                    <?php if ($i === 0): ?>
                    <td class="biologico" rowspan="<?php echo $cantidadFilasProducto; ?>"><?php echo nl2br(h($definicion[0])); ?></td>
                    <?php endif; ?>
                    <td><?php echo $loteEntrada ? fmt($loteEntrada["frascos"]) : ""; ?></td>
                    <td><?php echo $loteEntrada ? h($loteEntrada["numero_lote"]) : ""; ?></td>
                    <td><?php echo $loteEntrada ? h($loteEntrada["fecha_caducidad"]) : ""; ?></td>
                    <?php if ($i === 0): ?>
                    <?php if (!isset($definicion["familiaEdad"]) || $esPrimeraFilaFamilia): ?>
                    <td rowspan="<?php echo isset($definicion["familiaEdad"]) ? $totalFilasGrupo : $cantidadFilasProducto; ?>"><?php echo fmt(isset($definicion["familiaEdad"]) ? $entradasAnioGrupo : $sumarPresentacion($entradasAnio)); ?></td>
                    <?php endif; ?>
                    <td rowspan="<?php echo $cantidadFilasProducto; ?>"><?php echo fmt($aplicadasMesFila); ?></td>
                    <td rowspan="<?php echo $cantidadFilasProducto; ?>"><?php echo fmt($sumarPresentacion($desechoMes)); ?></td>
                    <td rowspan="<?php echo $cantidadFilasProducto; ?>"><?php echo fmt($aplicadasAnioFila); ?></td>
                    <td rowspan="<?php echo $cantidadFilasProducto; ?>"><?php echo fmt($sumarPresentacion($desechoAnio)); ?></td>
                    <?php endif; ?>
                    <?php if (!isset($definicion["familiaEdad"]) || ($esPrimeraFilaFamilia && $i === 0)): ?>
                    <td
                        class="<?php echo $existenciaCorteGrupo < 0 && !empty($grupo["familiaEdad"]) ? "saldo-negativo" : ($stockLote < 0 ? "saldo-negativo" : ""); ?>"
                        rowspan="<?php echo isset($definicion["familiaEdad"]) ? $totalFilasGrupo : 1; ?>"
                    ><?php echo fmt(isset($definicion["familiaEdad"]) ? $existenciaCorteGrupo : $stockLote); ?></td>
                    <?php endif; ?>
                    <td><?php echo $loteSaldo ? h($loteSaldo["numero_lote"]) : ""; ?></td>
                    <td><?php echo $loteSaldo ? h($loteSaldo["fecha_caducidad"]) : ""; ?></td>
                    <?php if ($i === 0): ?>
                    <td rowspan="<?php echo $cantidadFilasProducto; ?>">
                        <?php echo $loteDonacion ? fmt($loteDonacion["dosis_donadas"]) : ""; ?>
                    </td>
                    <td rowspan="<?php echo $cantidadFilasProducto; ?>">
                        <?php echo $loteDonacion ? h($loteDonacion["unidad_receptora"] ?? "") : ""; ?>
                    </td>
                    <?php endif; ?>
                    <td><?php
                        $observaciones = [];
                        $idLoteObservacion = (int)($loteSaldo["id_lote"] ?? $loteEntrada["id_lote"] ?? 0);

                        if ($i === 0) {
                            $claveFilaReemplazo = normalizarNombre($definicion[0]);
                            foreach ($reemplazosPorFila[$claveFilaReemplazo] ?? [] as $notaReemplazo) {
                                $observaciones[] = '<span class="movimiento movimiento-reemplazo">'
                                    . h($notaReemplazo) . '</span>';
                            }
                        }

                        foreach ($reemplazosPorLote[$idLoteObservacion] ?? [] as $notaReemplazo) {
                            $observaciones[] = '<span class="movimiento movimiento-reemplazo">'
                                . h($notaReemplazo) . '</span>';
                        }

                        if (!empty($loteEntrada["observaciones"])) {
                            $observaciones[] = '<span class="movimiento movimiento-entrada">Entrada: '
                                . h($loteEntrada["observaciones"]) . '</span>';
                        }

                        if (!empty($loteDesecho["observaciones"])) {
                            $urlDesecho = "detalle_movimiento.php?" . http_build_query([
                                "tipo" => "Desecho",
                                "lote" => $loteDesecho["id_lote"],
                                "mes" => $mes
                            ]);

                            $observaciones[] = '<span class="movimiento movimiento-desecho">Desecho: '
                                . h($loteDesecho["observaciones"])
                                . ' <a class="detalle-enlace" href="' . h($urlDesecho) . '">Ver detalles</a></span>';
                        }

                        if (!empty($loteDonacion["observaciones"])) {
                            $urlDonacion = "detalle_movimiento.php?" . http_build_query([
                                "tipo" => "Donación",
                                "lote" => $loteDonacion["id_lote"],
                                "mes" => $mes
                            ]);

                            $observaciones[] = '<span class="movimiento movimiento-donacion">Donación: '
                                . h($loteDonacion["observaciones"])
                                . ' <a class="detalle-enlace" href="' . h($urlDonacion) . '">Ver detalles</a></span>';
                        }

                        echo implode("<br>", $observaciones);
                    ?></td>
                    <?php if ($i === 0): ?>
                    <td rowspan="<?php echo $cantidadFilasProducto; ?>"></td>
                    <?php endif; ?>
                </tr>
            <?php endfor; endforeach; endforeach; ?>
            </tbody>
        </table>
    </div>
    <h2 id="jeringas">MOVIMIENTO DE JERINGAS</h2>
    <?php if (($_GET["jeringas"] ?? "") === "registrado"): ?>
    <?php endif; ?>
    <div class="botones">
        <?php if ($puedeRegistrarMovimientos): ?>
        <a class="btn boton-icono" href="entrada_jeringa.php" aria-label="Nueva entrada de jeringas" title="Nueva entrada de jeringas">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"></path></svg>
        </a>
        <a class="btn boton-icono" href="salida_jeringa.php" aria-label="Nueva salida de jeringas" title="Nueva salida de jeringas">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"></path></svg>
        </a>
        <?php else: ?>
        <button class="btn boton-icono" type="button" disabled aria-label="Nueva entrada de jeringas deshabilitada" title="Nueva entrada de jeringas deshabilitada">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"></path></svg>
        </button>
        <button class="btn boton-icono" type="button" disabled aria-label="Nueva salida de jeringas deshabilitada" title="Nueva salida de jeringas deshabilitada">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14" ></path></svg>
        </button>
        <?php endif; ?>
    </div>
    <div class="contenedor-tabla tabla-movimiento tabla-jeringas">
        <table>
            <thead>
                <tr>
                    <th rowspan="2">EXISTENCIA ANTERIOR</th>
                    <th rowspan="2">JERINGA</th>
                    <th colspan="4">JERINGAS RECIBIDAS</th>
                    <th colspan="3">SALIDA DE JERINGAS</th>
                    <th colspan="3">EXISTENCIA FINAL DE JERINGAS</th>
                    <th rowspan="2">NECESIDAD</th>
                </tr>
                <tr>
                    <th>JERINGAS</th>
                    <th>LOTE</th>
                    <th>CADUCIDAD</th>
                    <th>EN EL MES</th>
                    <th>USADAS EN EL MES</th>
                    <th>DESECHADAS</th>
                    <th>USADAS EN EL AÑO</th>
                    <th>CANTIDAD UNIDAD</th>
                    <th>LOTE</th>
                    <th>CADUCIDAD</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($jeringas as $jeringa): ?>
                <tr>
                    <td class="<?php echo (int)$jeringa["existencia_inicial"] < 0 ? "saldo-negativo" : ""; ?>">
                        <?php echo (int)$jeringa["existencia_inicial"]; ?>
                    </td>
                    <td><?php echo h($jeringa["tipo"]); ?></td>
                    <td><?php echo (int)$jeringa["entradas_mes"]; ?></td>
                    <td></td>
                    <td></td>
                    <td><?php echo (int)$jeringa["entradas_mes"]; ?></td>
                    <td><?php echo (int)$jeringa["usos_mes"]; ?></td>
                    <td><?php echo (int)$jeringa["desechos_mes"]; ?></td>
                    <td><?php echo (int)$jeringa["usos_anio"]; ?></td>
                    <td class="<?php echo (int)$jeringa["existencia_final"] < 0 ? "saldo-negativo" : ""; ?>">
                        <?php echo (int)$jeringa["existencia_final"]; ?>
                    </td>
                    <td></td>
                    <td></td>
                    <td><?php echo (int)$jeringa["necesidad"]; ?></td>
                </tr>
                <?php endforeach; ?>
                <?php if (!$jeringas): ?>
                <tr>
                    <td colspan="13">No hay tipos de jeringa registrados en el catálogo.</td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <script>
        (function () {
            const claveAlmacenamiento = "sistema-vacunacion.encabezado-movimiento";
            const campos = document.querySelectorAll("[data-encabezado]");
            const estado = document.getElementById("estado-encabezado");
            const selectorPeriodo = document.getElementById("mes");
            const campoMes = document.getElementById("encabezado-mes");
            const campoAnio = document.getElementById("encabezado-anio");
            const nombresMeses = [
                "ENERO", "FEBRERO", "MARZO", "ABRIL", "MAYO", "JUNIO",
                "JULIO", "AGOSTO", "SEPTIEMBRE", "OCTUBRE", "NOVIEMBRE", "DICIEMBRE"
            ];

            function actualizarPeriodoEncabezado() {
                const partes = selectorPeriodo.value.split("-");
                const indiceMes = Number(partes[1]) - 1;
                if (partes.length === 2 && nombresMeses[indiceMes]) {
                    campoMes.value = nombresMeses[indiceMes];
                    campoAnio.value = partes[0];
                }
            }

            try {
                const guardado = JSON.parse(localStorage.getItem(claveAlmacenamiento) || "{}");
                campos.forEach(function (campo) {
                    const clave = campo.dataset.encabezado;
                    if (typeof guardado[clave] === "string") campo.value = guardado[clave];
                });
            } catch (error) {
                estado.textContent = "No se pudieron cargar los datos guardados del encabezado.";
            }

            actualizarPeriodoEncabezado();
            selectorPeriodo.addEventListener("change", actualizarPeriodoEncabezado);

            campos.forEach(function (campo) {
                campo.addEventListener("input", function () {
                    try {
                        const datos = {};
                        campos.forEach(function (entrada) {
                            datos[entrada.dataset.encabezado] = entrada.value;
                        });
                        localStorage.setItem(claveAlmacenamiento, JSON.stringify(datos));
                        estado.textContent = "Cambios guardados en este navegador.";
                    } catch (error) {
                        estado.textContent = "No fue posible guardar los cambios en este navegador.";
                    }
                });
            });
        })();
    </script>
</body>
</html>
