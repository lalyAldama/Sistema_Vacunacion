<?php
// Exporta desde las bases de trabajo la estructura inicial y catálogos que usa el instalador.
if (PHP_SAPI !== "cli") {
    exit("Esta herramienta solo se ejecuta desde la consola.\n");
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
require_once __DIR__ . "/../config/conexion_unidad.php";

$catalogos = [
    "biologico", "censo", "censo_configuracion", "comorbilidad", "dosis",
    "esquema", "esquema_biologico", "esquema_biologico_dosis", "jeringa",
    "presentacion", "rol"
];
$destino = __DIR__ . "/datos";
if (!is_dir($destino) && !mkdir($destino, 0770, true)) {
    throw new RuntimeException("No se pudo crear el directorio de datos del instalador.");
}

foreach (["unidad", "central"] as $tipo) {
    if ($tipo === "unidad") {
        $base = conexionAbrirUnidad();
    } else {
        require __DIR__ . "/../config/conexion_bd_central.php";
        $base = $conexion;
    }

    foreach (["TRIGGERS" => "TRIGGER_SCHEMA", "ROUTINES" => "ROUTINE_SCHEMA", "EVENTS" => "EVENT_SCHEMA"] as $objeto => $columna) {
        $resultado = $base->query("SELECT COUNT(*) AS n FROM information_schema.$objeto WHERE $columna = DATABASE()");
        if ((int)$resultado->fetch_assoc()["n"] !== 0) {
            throw new RuntimeException("La base $tipo contiene $objeto; revisa su exportacion antes de continuar.");
        }
    }
    $tablas = $base->query(
        "SELECT TABLE_NAME, TABLE_TYPE FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME"
    )->fetch_all(MYSQLI_ASSOC);
    $nombres = array_column($tablas, "TABLE_NAME");
    foreach ($catalogos as $catalogo) {
        if (!in_array($catalogo, $nombres, true)) {
            throw new RuntimeException("Falta el catalogo $catalogo en la base $tipo.");
        }
    }

    $sql = "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n";
    foreach ($tablas as $tabla) {
        if ($tabla["TABLE_TYPE"] !== "BASE TABLE") {
            throw new RuntimeException("La base $tipo contiene una vista que requiere revision.");
        }
        $nombre = str_replace("`", "``", $tabla["TABLE_NAME"]);
        $definicion = $base->query("SHOW CREATE TABLE `$nombre`")->fetch_row()[1];
        $definicion = preg_replace('/ AUTO_INCREMENT=\d+/', '', $definicion);
        $definicion = str_replace("utf8mb4_0900_ai_ci", "utf8mb4_unicode_ci", $definicion);
        $sql .= $definicion . ";\n";
    }
    foreach ($catalogos as $catalogo) {
        $filas = $base->query("SELECT * FROM `$catalogo`");
        while ($fila = $filas->fetch_assoc()) {
            $columnas = array_map(static function ($columna) {
                return "`" . str_replace("`", "``", $columna) . "`";
            }, array_keys($fila));
            $valores = array_map(static function ($valor) use ($base) {
                return $valor === null ? "NULL" : "'" . $base->real_escape_string($valor) . "'";
            }, array_values($fila));
            $sql .= "INSERT INTO `$catalogo` (" . implode(",", $columnas) . ") VALUES ("
                . implode(",", $valores) . ");\n";
        }
    }
    $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";
    $archivo = $destino . "/" . $tipo . ".sql";
    if (file_put_contents($archivo, $sql, LOCK_EX) !== strlen($sql)) {
        throw new RuntimeException("No se pudo guardar el archivo de la base $tipo.");
    }
    $base->close();
    echo "Preparada la estructura y los catalogos de $tipo.\n";
}
