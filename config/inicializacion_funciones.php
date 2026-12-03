<?php

require_once __DIR__ . "/../Inventario_inicial/funciones.php";

/** Devuelve la ruta temporal donde se conserva la autorización de inicialización. */
function inicializacionRutaAutorizacion(): string
{
    return dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . "tmp" . DIRECTORY_SEPARATOR
        . "vacunacion-inicializacion-" . hash("sha256", (string)realpath(__DIR__ . "/..")) . ".json";
}

/** Valida los datos básicos antes de crear la cuenta y la unidad iniciales. */
function inicializacionVerificarDatos(array $datos): void
{
    foreach (["unidad" => 150, "usuario" => 50, "nombre" => 100, "ap_pat" => 50, "ap_mat" => 50] as $campo => $limite) {
        if (!isset($datos[$campo]) || !is_string($datos[$campo])
            || trim($datos[$campo]) === "" || mb_strlen(trim($datos[$campo]), "UTF-8") > $limite) {
            throw new InvalidArgumentException("Completa todos los datos y respeta los límites indicados.");
        }
    }
    if (strlen(trim($datos["usuario"])) > 50) {
        throw new InvalidArgumentException("El nombre de usuario no debe superar 50 bytes.");
    }
    if (!isset($datos["contrasena"], $datos["confirmacion"])
        || !is_string($datos["contrasena"]) || !is_string($datos["confirmacion"])
        || strlen($datos["contrasena"]) < 8 || strlen($datos["contrasena"]) > 72
        || !hash_equals($datos["contrasena"], $datos["confirmacion"])) {
        throw new InvalidArgumentException("Las contraseñas deben coincidir y tener entre 8 y 72 bytes.");
    }
}

/**
 * Inicializa una base vacía para sede o unidad.
 *
 * Usa un bloqueo por base de datos y una transacción para evitar inicializaciones
 * simultáneas o dejar creados solo algunos de los registros iniciales.
 */
function inicializacionEjecutar(mysqli $conexion, string $tipo, array $datos): void
{
    if (!in_array($tipo, ["sede", "unidad"], true)) {
        throw new InvalidArgumentException("Selecciona sede o unidad.");
    }
    inicializacionVerificarDatos($datos);
    $nombreBase = $conexion->query("SELECT DATABASE() AS nombre")->fetch_assoc()["nombre"];
    $stmt = $conexion->prepare("SELECT GET_LOCK(?, 5) AS obtenido");
    $llave = "inicializacion:" . $nombreBase;
    $stmt->bind_param("s", $llave);
    $stmt->execute();
    $bloqueo = (int)$stmt->get_result()->fetch_assoc()["obtenido"];
    $stmt->close();
    if ($bloqueo !== 1) {
        throw new RuntimeException("No se pudo obtener el bloqueo de inicialización. Inténtalo de nuevo.");
    }

    $transaccion = false;
    try {
        $tablas = $conexion->query(
            "SELECT UPPER(TABLE_NAME) AS nombre, UPPER(ENGINE) AS motor
             FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND UPPER(TABLE_NAME) IN ('USUARIO', 'UNIDAD', 'ROL')"
        )->fetch_all(MYSQLI_ASSOC);
        $motores = array_column($tablas, "motor", "nombre");
        foreach (["USUARIO", "UNIDAD", "ROL"] as $tabla) {
            if (($motores[$tabla] ?? "") !== "INNODB") {
                throw new RuntimeException("La tabla " . $tabla . " no existe o no usa InnoDB. Importa primero la base preparada.");
            }
        }
        if ((int)$conexion->query("SELECT COUNT(*) AS n FROM USUARIO")->fetch_assoc()["n"] !== 0
            || (int)$conexion->query("SELECT COUNT(*) AS n FROM UNIDAD")->fetch_assoc()["n"] !== 0) {
            throw new RuntimeException("La base ya contiene usuarios o unidades. No se modificó ningún dato.");
        }
        $tablasOperativas = $conexion->query(
            "SELECT DISTINCT t.TABLE_NAME FROM information_schema.TABLES t
             INNER JOIN information_schema.COLUMNS c
               ON c.TABLE_SCHEMA = t.TABLE_SCHEMA AND c.TABLE_NAME = t.TABLE_NAME
             WHERE t.TABLE_SCHEMA = DATABASE() AND t.TABLE_TYPE = 'BASE TABLE'
               AND (UPPER(c.COLUMN_NAME) = 'ID_UNIDAD' OR UPPER(t.TABLE_NAME) IN ('PACIENTE', 'TUTOR', 'LOTE'))
               AND UPPER(t.TABLE_NAME) NOT IN ('USUARIO', 'UNIDAD', 'INVENTARIO_INICIAL')"
        );
        while ($tabla = $tablasOperativas->fetch_assoc()) {
            $nombreTabla = str_replace("`", "``", $tabla["TABLE_NAME"]);
            if ($conexion->query("SELECT 1 FROM `" . $nombreTabla . "` LIMIT 1")->fetch_assoc()) {
                throw new RuntimeException("La base contiene datos operativos en " . $tabla["TABLE_NAME"] . ". No se modificó ningún dato.");
            }
        }
        $existeMarcador = (int)$conexion->query(
            "SELECT COUNT(*) AS n FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND UPPER(TABLE_NAME) = 'INICIALIZACION_SISTEMA'"
        )->fetch_assoc()["n"] > 0;
        if ($existeMarcador && (int)$conexion->query("SELECT COUNT(*) AS n FROM INICIALIZACION_SISTEMA")->fetch_assoc()["n"] > 0) {
            throw new RuntimeException("Esta base ya fue inicializada. No se modificó ningún dato.");
        }
        if ($tipo === "unidad") {
            $existeIdentidad = (int)$conexion->query(
                "SELECT COUNT(*) AS n FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND UPPER(TABLE_NAME) = 'INSTALACION_SINCRONIZACION'"
            )->fetch_assoc()["n"] > 0;
            if ($existeIdentidad && (int)$conexion->query("SELECT COUNT(*) AS n FROM INSTALACION_SINCRONIZACION")->fetch_assoc()["n"] > 0) {
                throw new RuntimeException("La base de unidad ya tiene una identidad de sincronización. No se modificó ningún dato.");
            }
        }
        $conexion->query(
            "CREATE TABLE IF NOT EXISTS INICIALIZACION_SISTEMA (
                id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
                tipo VARCHAR(10) NOT NULL,
                creada_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB"
        );
        $motorMarcador = $conexion->query(
            "SELECT UPPER(ENGINE) AS motor FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND UPPER(TABLE_NAME) = 'INICIALIZACION_SISTEMA'"
        )->fetch_assoc();
        if (($motorMarcador["motor"] ?? "") !== "INNODB") {
            throw new RuntimeException("La tabla de inicialización no usa InnoDB.");
        }
        if ($tipo === "unidad") {
            inventarioInicialCrearCabecera($conexion);
            $conexion->query(
                "CREATE TABLE IF NOT EXISTS INSTALACION_SINCRONIZACION (
                    id_instalacion TINYINT UNSIGNED NOT NULL PRIMARY KEY,
                    uuid_instalacion CHAR(36) NOT NULL,
                    creada_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY uq_uuid_instalacion (uuid_instalacion)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
            $motorIdentidad = $conexion->query(
                "SELECT UPPER(ENGINE) AS motor FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND UPPER(TABLE_NAME) = 'INSTALACION_SINCRONIZACION'"
            )->fetch_assoc();
            if (($motorIdentidad["motor"] ?? "") !== "INNODB") {
                throw new RuntimeException("La tabla de identidad no usa InnoDB.");
            }
        }
        $conexion->begin_transaction();
        $transaccion = true;
        if ($conexion->query("SELECT id_usuario FROM USUARIO LIMIT 1 FOR UPDATE")->fetch_assoc()
            || $conexion->query("SELECT id_unidad FROM UNIDAD LIMIT 1 FOR UPDATE")->fetch_assoc()
            || $conexion->query("SELECT id FROM INICIALIZACION_SISTEMA LIMIT 1 FOR UPDATE")->fetch_assoc()) {
            throw new RuntimeException("La base ya fue inicializada o contiene datos. No se modificó ningún dato.");
        }
        $roles = $tipo === "sede" ? ["Administrador", "Supervisor"] : ["Administrador_unidad", "Personal de unidad"];
        $idRol = null;
        foreach ($roles as $nombreRol) {
            $stmt = $conexion->prepare("SELECT id_rol FROM ROL WHERE nombre_rol = ? LIMIT 2 FOR UPDATE");
            $stmt->bind_param("s", $nombreRol);
            $stmt->execute();
            $resultado = $stmt->get_result();
            $fila = $resultado->fetch_assoc();
            $duplicado = $resultado->fetch_assoc();
            $stmt->close();
            if ($duplicado) {
                throw new RuntimeException("Hay roles duplicados en la base. Corrígelos antes de inicializar.");
            }
            if (!$fila) {
                $stmt = $conexion->prepare("INSERT INTO ROL (nombre_rol) VALUES (?)");
                $stmt->bind_param("s", $nombreRol);
                $stmt->execute();
                $idActual = (int)$conexion->insert_id;
                $stmt->close();
            } else {
                $idActual = (int)$fila["id_rol"];
            }
            if ($idRol === null) {
                $idRol = $idActual;
            }
        }
        $nombreUnidad = trim($datos["unidad"]);
        $stmt = $conexion->prepare("INSERT INTO UNIDAD (id_unidad, nombre_unidad) VALUES (1, ?)");
        $stmt->bind_param("s", $nombreUnidad);
        $stmt->execute();
        $stmt->close();
        if ($tipo === "unidad") {
            $conexion->query("INSERT INTO INVENTARIO_INICIAL (id_unidad) VALUES (1)");
        }
        $usuario = trim($datos["usuario"]);
        $nombre = trim($datos["nombre"]);
        $paterno = trim($datos["ap_pat"]);
        $materno = trim($datos["ap_mat"]);
        $hash = password_hash($datos["contrasena"], PASSWORD_DEFAULT);
        $stmt = $conexion->prepare(
            "INSERT INTO USUARIO (nombre_usuario, contrasena, nombre, ap_pat, ap_mat, id_rol, id_unidad)
             VALUES (?, ?, ?, ?, ?, ?, 1)"
        );
        $stmt->bind_param("sssssi", $usuario, $hash, $nombre, $paterno, $materno, $idRol);
        $stmt->execute();
        $stmt->close();
        if ($tipo === "unidad") {
            $bytes = random_bytes(16);
            $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
            $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
            $uuid = vsprintf("%s%s-%s-%s-%s-%s%s%s", str_split(bin2hex($bytes), 4));
            $stmt = $conexion->prepare("INSERT INTO INSTALACION_SINCRONIZACION (id_instalacion, uuid_instalacion) VALUES (1, ?)");
            $stmt->bind_param("s", $uuid);
            $stmt->execute();
            $stmt->close();
        }
        $stmt = $conexion->prepare("INSERT INTO INICIALIZACION_SISTEMA (id, tipo) VALUES (1, ?)");
        $stmt->bind_param("s", $tipo);
        $stmt->execute();
        $stmt->close();
        $conexion->commit();
        $transaccion = false;
    } finally {
        if ($transaccion) {
            $conexion->rollback();
        }
        $stmt = $conexion->prepare("SELECT RELEASE_LOCK(?) AS liberado");
        $stmt->bind_param("s", $llave);
        $stmt->execute();
        $liberado = (int)$stmt->get_result()->fetch_assoc()["liberado"];
        $stmt->close();
        if ($liberado !== 1) {
            error_log("No se pudo liberar el bloqueo de inicialización.");
        }
    }
}
