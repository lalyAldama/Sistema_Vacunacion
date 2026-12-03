<?php

/** Determina qué base de datos puede respaldar el rol autenticado. */
function respaldoBaseParaRol(string $rol): string
{
    if ($rol === "Administrador") {
        return "central";
    }
    if ($rol === "Administrador_unidad") {
        return "unidad";
    }
    throw new InvalidArgumentException("Esta función está disponible únicamente para administradores.");
}

/** Localiza el cliente de respaldo compatible con la versión de MySQL o MariaDB instalada. */
function respaldoBuscarEjecutable(string $nombre, string $raizXampp, string $versionServidor): string
{
    if (stripos($versionServidor, "mariadb") !== false) {
        $ruta = rtrim($raizXampp, "\\/") . DIRECTORY_SEPARATOR . "mysql"
            . DIRECTORY_SEPARATOR . "bin" . DIRECTORY_SEPARATOR . $nombre . ".exe";
    } elseif (preg_match('/^(\d+\.\d+)\./', $versionServidor, $version)) {
        $archivosPrograma = getenv("ProgramFiles");
        if ($archivosPrograma === false || $archivosPrograma === "") {
            throw new RuntimeException("No se pudo localizar el directorio de programas de MySQL.");
        }
        $ruta = $archivosPrograma . DIRECTORY_SEPARATOR . "MySQL" . DIRECTORY_SEPARATOR
            . "MySQL Server " . $version[1] . DIRECTORY_SEPARATOR . "bin"
            . DIRECTORY_SEPARATOR . $nombre . ".exe";
    } else {
        throw new RuntimeException("No se pudo identificar la versión del servidor de base de datos.");
    }
    if (!is_file($ruta) || !is_readable($ruta)) {
        throw new RuntimeException("No se encontró un cliente " . $nombre . " compatible con el servidor de base de datos.");
    }
    return $ruta;
}

/** Genera un respaldo consistente en un archivo temporal y devuelve su recurso y tamaño. */
function respaldoGenerar(mysqli $conexion, array $datosConexion, string $ejecutable): array
{
    if (!function_exists("proc_open")) {
        throw new RuntimeException("PHP no tiene habilitada la ejecución necesaria para generar respaldos.");
    }

    $resultado = $conexion->query(
        "SELECT TABLE_NAME FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
           AND (ENGINE IS NULL OR UPPER(ENGINE) <> 'INNODB') LIMIT 1"
    );
    if (!$resultado) {
        throw new RuntimeException("No se pudieron comprobar las tablas de la base de datos.");
    }
    $tablaSinTransacciones = $resultado->fetch_assoc();
    $resultado->free();
    if ($tablaSinTransacciones) {
        throw new RuntimeException(
            "La tabla " . $tablaSinTransacciones["TABLE_NAME"]
            . " no usa InnoDB. No se puede garantizar un respaldo consistente."
        );
    }

    $archivo = tmpfile();
    $errores = tmpfile();
    if ($archivo === false || $errores === false) {
        if (is_resource($archivo)) {
            fclose($archivo);
        }
        if (is_resource($errores)) {
            fclose($errores);
        }
        throw new RuntimeException("No se pudieron crear archivos temporales para el respaldo.");
    }

    try {
        $entorno = getenv();
        $entorno["MYSQL_PWD"] = $datosConexion["contrasena"];
        $comando = [
            $ejecutable,
            "--no-defaults",
            "--host=" . $datosConexion["servidor"],
            "--user=" . $datosConexion["usuario"],
            "--default-character-set=utf8mb4",
            "--single-transaction",
            "--skip-lock-tables",
            "--routines",
            "--events",
            "--triggers",
            "--hex-blob",
            "--no-tablespaces",
            $datosConexion["base_datos"]
        ];
        $proceso = proc_open($comando, [0 => ["pipe", "r"], 1 => $archivo, 2 => $errores], $tuberias, null, $entorno);
        if (!is_resource($proceso)) {
            throw new RuntimeException("No se pudo iniciar la herramienta de respaldo.");
        }
        fclose($tuberias[0]);
        $codigo = proc_close($proceso);
        if ($codigo !== 0) {
            rewind($errores);
            $detalle = stream_get_contents($errores);
            error_log("Error al generar respaldo de MySQL: " . trim((string)$detalle));
            throw new RuntimeException("No se pudo generar el respaldo completo. Revisa la configuración y los permisos de MySQL.");
        }
        $estadisticas = fstat($archivo);
        if ($estadisticas === false || $estadisticas["size"] < 1 || !rewind($archivo)) {
            throw new RuntimeException("El archivo de respaldo está vacío o no se pudo leer.");
        }
        fclose($errores);
        return ["archivo" => $archivo, "tamano" => $estadisticas["size"]];
    } catch (Throwable $error) {
        fclose($archivo);
        fclose($errores);
        throw $error;
    }
}
