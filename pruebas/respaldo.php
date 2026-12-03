<?php
// Comprueba los roles autorizados y la generación del respaldo de base de datos.
if (PHP_SAPI !== "cli") {
    exit(2);
}
require_once __DIR__ . "/../config/conexion_unidad.php";
require_once __DIR__ . "/../exportar_importar/respaldo_funciones.php";
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/** Lanza un error de prueba cuando el resultado del respaldo no coincide con lo esperado. */
function verificarRespaldo(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}

verificarRespaldo(respaldoBaseParaRol("Administrador") === "central", "Base de sede incorrecta.");
verificarRespaldo(respaldoBaseParaRol("Administrador_unidad") === "unidad", "Base de unidad incorrecta.");
foreach (["Supervisor", "Personal de unidad", ""] as $rol) {
    try {
        respaldoBaseParaRol($rol);
        throw new RuntimeException("Se permitió un rol no autorizado.");
    } catch (InvalidArgumentException $error) {
        verificarRespaldo(str_contains($error->getMessage(), "administradores"), "Rechazo inesperado.");
    }
}

$conexion = conexionAbrirUnidad($datosConexion);
$sufijo = bin2hex(random_bytes(6));
$origen = "prueba_respaldo_origen_" . $sufijo;
$destino = "prueba_respaldo_destino_" . $sufijo;
$origenCreado = false;
$destinoCreado = false;
$archivo = null;
try {
    $conexion->query("CREATE DATABASE `" . $origen . "` CHARACTER SET utf8mb4");
    $origenCreado = true;
    $conexion->query("CREATE DATABASE `" . $destino . "` CHARACTER SET utf8mb4");
    $destinoCreado = true;
    $conexion->select_db($origen);
    $conexion->query("CREATE TABLE ejemplo (id INT PRIMARY KEY, texto VARCHAR(100), datos BLOB) ENGINE=InnoDB");
    $conexion->query("INSERT INTO ejemplo VALUES (1, 'Texto ficticio', 0x00FF27410A)");
    $conexion->query("CREATE VIEW vista_ejemplo AS SELECT id, texto FROM ejemplo");
    $datosConexion["base_datos"] = $origen;
    $raizXampp = dirname(dirname(PHP_BINARY));
    $resultado = respaldoGenerar($conexion, $datosConexion, respaldoBuscarEjecutable("mysqldump", $raizXampp, $conexion->server_info));
    $archivo = $resultado["archivo"];
    verificarRespaldo($resultado["tamano"] > 0, "El respaldo está vacío.");

    $errores = tmpfile();
    if ($errores === false) {
        throw new RuntimeException("No se pudo preparar la restauración de prueba.");
    }
    $entorno = getenv();
    $entorno["MYSQL_PWD"] = $datosConexion["contrasena"];
    $proceso = proc_open([
        respaldoBuscarEjecutable("mysql", $raizXampp, $conexion->server_info), "--no-defaults",
        "--host=" . $datosConexion["servidor"], "--user=" . $datosConexion["usuario"],
        "--default-character-set=utf8mb4", $destino
    ], [0 => $archivo, 1 => ["pipe", "w"], 2 => $errores], $tuberias, null, $entorno);
    if (!is_resource($proceso)) {
        fclose($errores);
        throw new RuntimeException("No se pudo iniciar la restauración de prueba.");
    }
    $salida = stream_get_contents($tuberias[1]);
    fclose($tuberias[1]);
    $codigo = proc_close($proceso);
    rewind($errores);
    $detalle = stream_get_contents($errores);
    fclose($errores);
    verificarRespaldo($codigo === 0, "Falló la restauración de prueba: " . $detalle . $salida);
    $conexion->select_db($destino);
    $fila = $conexion->query("SELECT texto, HEX(datos) AS datos FROM ejemplo WHERE id=1")->fetch_assoc();
    verificarRespaldo($fila["texto"] === "Texto ficticio" && $fila["datos"] === "00FF27410A", "Los datos restaurados no coinciden.");
    verificarRespaldo((int)$conexion->query("SELECT COUNT(*) AS n FROM vista_ejemplo")->fetch_assoc()["n"] === 1,
        "No se restauró la vista.");

    $conexion->select_db($origen);
    $conexion->query("CREATE TABLE no_transaccional (id INT) ENGINE=MyISAM");
    try {
        respaldoGenerar($conexion, $datosConexion, respaldoBuscarEjecutable("mysqldump", $raizXampp, $conexion->server_info));
        throw new RuntimeException("Se aceptó una tabla sin soporte transaccional.");
    } catch (RuntimeException $error) {
        verificarRespaldo(str_contains($error->getMessage(), "no usa InnoDB"), "Rechazo inesperado de tabla no transaccional.");
    }
    $conexion->query("DROP TABLE no_transaccional");
    $credencialesInvalidas = $datosConexion;
    $credencialesInvalidas["usuario"] = "cuenta_inexistente_respaldo";
    try {
        respaldoGenerar($conexion, $credencialesInvalidas, respaldoBuscarEjecutable("mysqldump", $raizXampp, $conexion->server_info));
        throw new RuntimeException("Se aceptaron credenciales inválidas.");
    } catch (RuntimeException $error) {
        verificarRespaldo(str_contains($error->getMessage(), "No se pudo generar el respaldo completo"),
            "No se detectó el fallo de autenticación.");
    }
    echo "Correcto: permisos, respaldo y restauración de datos binarios y vista, y errores de generación.\n";
} finally {
    if (is_resource($archivo)) {
        fclose($archivo);
    }
    if ($destinoCreado) {
        $conexion->query("DROP DATABASE `" . $destino . "`");
    }
    if ($origenCreado) {
        $conexion->query("DROP DATABASE `" . $origen . "`");
    }
    $conexion->close();
}
