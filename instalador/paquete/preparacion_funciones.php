<?php
require_once __DIR__ . "/config/inicializacion_funciones.php";

/** Ejecuta un comando local y devuelve su salida, reportando fallos de ejecución. */
function preparacionComando(array $comando): string
{
    $proceso = proc_open($comando, [0 => ["pipe", "r"], 1 => ["pipe", "w"], 2 => ["pipe", "w"]], $tuberias);
    if (!is_resource($proceso)) {
        throw new RuntimeException("No se pudo comprobar la seguridad del archivo de configuracion.");
    }
    fclose($tuberias[0]);
    $salida = stream_get_contents($tuberias[1]);
    $errores = stream_get_contents($tuberias[2]);
    fclose($tuberias[1]);
    fclose($tuberias[2]);
    if (proc_close($proceso) !== 0 || $salida === false || $errores === false) {
        throw new RuntimeException("No se pudieron establecer los permisos de la configuracion.");
    }
    return $salida;
}

/** Restringe los permisos del archivo de configuración a cuentas administrativas y al proceso actual. */
function preparacionProtegerArchivo(string $ruta): void
{
    $sistema = getenv("SystemRoot");
    if (PHP_OS_FAMILY !== "Windows" || !function_exists("proc_open") || !is_string($sistema) || $sistema === "") {
        throw new RuntimeException("Se necesita Windows con ejecucion de procesos habilitada para proteger la configuracion.");
    }
    $carpeta = $sistema . DIRECTORY_SEPARATOR . "System32" . DIRECTORY_SEPARATOR;
    $identidad = preparacionComando([$carpeta . "whoami.exe", "/user", "/fo", "csv", "/nh"]);
    if (!preg_match('/\bS-1-(?:\d+-)+\d+\b/', $identidad, $sid)) {
        throw new RuntimeException("No se pudo identificar la cuenta que ejecuta Apache.");
    }
    preparacionComando([
        $carpeta . "icacls.exe", $ruta, "/inheritance:r", "/grant:r",
        "*S-1-5-18:(F)", "*S-1-5-32-544:(F)", "*" . $sid[0] . ":(F)"
    ]);
}

/** Importa el SQL de estructura en una base y consume todos los resultados de la operación. */
function preparacionImportar(mysqli $conexion, string $archivo): void
{
    $sql = file_get_contents($archivo);
    if ($sql === false || $sql === "") {
        throw new RuntimeException("No se encontro la estructura preparada de la base.");
    }
    $conexion->multi_query($sql);
    do {
        $resultado = $conexion->store_result();
        if ($resultado instanceof mysqli_result) {
            $resultado->free();
        }
        if (!$conexion->more_results()) {
            break;
        }
        $conexion->next_result();
    } while (true);
}

/**
 * Crea las bases de datos, importa su estructura e inicializa la instalación.
 *
 * La configuración se escribe fuera del directorio público y queda protegida al finalizar.
 */
function preparacionEjecutar(
    mysqli $conexion,
    string $tipo,
    array $datos,
    array $bases,
    string $directorioDatos,
    string $rutaConfiguracion
): void {
    if (!in_array($tipo, ["sede", "unidad"], true)) {
        throw new InvalidArgumentException("Selecciona sede o unidad.");
    }
    inicializacionVerificarDatos($datos);
    if (array_keys($bases) !== ["unidad", "central"]) {
        throw new InvalidArgumentException("La configuracion de bases no es valida.");
    }
    foreach ($bases as $base) {
        if (!is_string($base) || !preg_match('/^[a-zA-Z0-9_]{1,64}$/D', $base)) {
            throw new InvalidArgumentException("El nombre de una base no es valido.");
        }
    }
    if ($bases["unidad"] === $bases["central"]) {
        throw new InvalidArgumentException("Las bases deben ser diferentes.");
    }
    if (file_exists($rutaConfiguracion)) {
        throw new RuntimeException("Este sistema ya tiene configuracion. No se modifico ninguna base.");
    }
    foreach (["unidad", "central"] as $nombreTipo) {
        if (!is_readable($directorioDatos . DIRECTORY_SEPARATOR . $nombreTipo . ".sql")) {
            throw new RuntimeException("Falta la estructura preparada de la base $nombreTipo.");
        }
    }
    if (!is_dir(dirname($rutaConfiguracion)) || !is_writable(dirname($rutaConfiguracion))) {
        throw new RuntimeException("No se puede escribir la configuracion fuera de la carpeta publica.");
    }
    if (PHP_OS_FAMILY !== "Windows" || !function_exists("proc_open")) {
        throw new RuntimeException("Se necesita Windows con ejecucion de procesos habilitada para proteger la configuracion.");
    }
    $lock = $conexion->query("SELECT GET_LOCK('vacunacion_instalacion', 5) AS obtenido")->fetch_assoc();
    if ((int)$lock["obtenido"] !== 1) {
        throw new RuntimeException("Hay otra instalacion en curso.");
    }
    try {
        foreach ($bases as $nombre) {
            $stmt = $conexion->prepare("SELECT COUNT(*) AS n FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?");
            $stmt->bind_param("s", $nombre);
            $stmt->execute();
            $existe = (int)$stmt->get_result()->fetch_assoc()["n"] !== 0;
            $stmt->close();
            if ($existe) {
                throw new RuntimeException("Ya existe la base $nombre. No se modifico ninguna base.");
            }
        }
        foreach ($bases as $nombre) {
            $conexion->query("CREATE DATABASE `$nombre` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        }
        foreach ($bases as $nombreTipo => $nombre) {
            $conexion->select_db($nombre);
            preparacionImportar($conexion, $directorioDatos . DIRECTORY_SEPARATOR . $nombreTipo . ".sql");
        }
        $conexion->select_db($bases[$tipo === "sede" ? "central" : "unidad"]);
        inicializacionEjecutar($conexion, $tipo, $datos);

        $usuarioAplicacion = "vac_" . bin2hex(random_bytes(12));
        $contrasenaAplicacion = bin2hex(random_bytes(32));
        $cuentasCreadas = [];
        try {
            foreach (["localhost", "127.0.0.1", "::1"] as $host) {
                $cuenta = "'" . $usuarioAplicacion . "'@'$host'";
                $conexion->query("CREATE USER $cuenta IDENTIFIED BY '$contrasenaAplicacion'");
                $cuentasCreadas[] = $cuenta;
                foreach ($bases as $nombre) {
                    $conexion->query("GRANT ALL PRIVILEGES ON `$nombre`.* TO $cuenta");
                }
            }
            $archivo = fopen($rutaConfiguracion, "x");
            if ($archivo === false) {
                throw new RuntimeException("No se pudo crear la configuracion fuera de la carpeta publica.");
            }
            try {
                preparacionProtegerArchivo($rutaConfiguracion);
                $datosAplicacion = [
                    "servidor" => "localhost",
                    "usuario" => $usuarioAplicacion,
                    "contrasena" => $contrasenaAplicacion
                ];
                $contenido = "<?php\nreturn " . var_export($datosAplicacion, true) . ";\n";
                if (fwrite($archivo, $contenido) !== strlen($contenido) || !fflush($archivo)) {
                    throw new RuntimeException("No se pudo guardar la configuracion de MySQL.");
                }
            } catch (Throwable $error) {
                fclose($archivo);
                if (!unlink($rutaConfiguracion)) {
                    error_log("No se pudo eliminar la configuracion incompleta de la instalacion.");
                }
                throw $error;
            }
            fclose($archivo);
            $cuentasCreadas = [];
        } finally {
            foreach ($cuentasCreadas as $cuenta) {
                try {
                    $conexion->query("DROP USER $cuenta");
                } catch (Throwable $error) {
                    error_log("No se pudo eliminar la cuenta temporal de la instalacion: " . $error->getMessage());
                }
            }
        }
    } finally {
        $liberado = $conexion->query("SELECT RELEASE_LOCK('vacunacion_instalacion') AS liberado")->fetch_assoc();
        if ((int)$liberado["liberado"] !== 1) {
            error_log("No se pudo liberar el bloqueo de instalacion.");
        }
    }
}
