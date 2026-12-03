<?php
// Endpoint JSON que devuelve los lotes disponibles para el biológico y la fecha de un ajuste manual.
require_once __DIR__ . "/../config/seguridad.php";

header("Content-Type: application/json; charset=UTF-8");

if (!isset($_SESSION["id_usuario"])) {
    http_response_code(401);
    echo json_encode(["error" => "Sesión no válida."]);
    exit();
}

require_once __DIR__ . "/../config/conexion.php";
require_once __DIR__ . "/../config/unidad_contexto.php";
require_once __DIR__ . "/ajustes_lotes.php";

$clave = (string)($_GET["clave"] ?? "");
$anio = filter_var($_GET["anio"] ?? null, FILTER_VALIDATE_INT);
$mes = filter_var($_GET["mes"] ?? null, FILTER_VALIDATE_INT);
$dia = filter_var($_GET["dia"] ?? 0, FILTER_VALIDATE_INT);
if (
    !preg_match('/^[a-z0-9_]{1,80}$/', $clave)
    || $anio === false || $anio < 2000 || $anio > 2100
    || $mes === false || $mes < 1 || $mes > 12
    || $dia === false || $dia < 0 || $dia > 31
) {
    http_response_code(400);
    echo json_encode(["error" => "Parámetros no válidos."]);
    exit();
}

$contextoUnidad = unidadObtenerContexto($conexion);
$inicioMes = new DateTimeImmutable(sprintf("%04d-%02d-01", $anio, $mes));
// Sin día (migrantes) se considera el cierre del mes.
$limite = $dia === 0
    ? $inicioMes->modify("+1 month")
    : $inicioMes->modify("+" . min($dia, (int)$inicioMes->format("t")) . " day");

$lotes = paloteoLotesAjustables(
    $conexion,
    (int)$contextoUnidad["id_unidad"],
    $clave,
    $limite->format("Y-m-d"),
    $inicioMes->format("Y-m-d"),
    paloteoCargarAjustesMes($conexion, (int)$contextoUnidad["id_unidad"], $anio, $mes),
    $dia === 0 ? 99 : $dia,
    [$clave, $dia === 0 ? "migrantes" : (string)$dia]
);
echo json_encode(["lotes" => $lotes], JSON_UNESCAPED_UNICODE);
