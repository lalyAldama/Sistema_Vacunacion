<?php
// Verifica inicialización de bases vacías, repetición segura y rechazo de estados incompatibles.
if (PHP_SAPI !== "cli") {
    exit(2);
}
require_once __DIR__ . "/../config/conexion_unidad.php";
require_once __DIR__ . "/../config/inicializacion_funciones.php";
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conexion = conexionAbrirUnidad();
$bases = [];
$crear = static function () use ($conexion, &$bases): string {
    $nombre = "prueba_inicializacion_" . bin2hex(random_bytes(6));
    $conexion->query("CREATE DATABASE `" . $nombre . "` CHARACTER SET utf8mb4");
    $bases[] = $nombre;
    $conexion->select_db($nombre);
    $conexion->query("CREATE TABLE ROL (id_rol INT AUTO_INCREMENT PRIMARY KEY, nombre_rol VARCHAR(50) NOT NULL) ENGINE=InnoDB");
    $conexion->query("CREATE TABLE UNIDAD (id_unidad INT AUTO_INCREMENT PRIMARY KEY, nombre_unidad VARCHAR(150) NOT NULL) ENGINE=InnoDB");
    $conexion->query("CREATE TABLE USUARIO (id_usuario INT AUTO_INCREMENT PRIMARY KEY, nombre_usuario VARCHAR(50) NOT NULL UNIQUE, contrasena VARCHAR(255) NOT NULL, nombre VARCHAR(100) NOT NULL, ap_pat VARCHAR(50) NOT NULL, ap_mat VARCHAR(50) NOT NULL, id_rol INT NOT NULL, id_unidad INT, FOREIGN KEY (id_rol) REFERENCES ROL(id_rol), FOREIGN KEY (id_unidad) REFERENCES UNIDAD(id_unidad)) ENGINE=InnoDB");
    return $nombre;
};
$comprobar = static function ($condicion, string $mensaje): void {
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
};
$rechazar = static function (callable $accion, string $mensaje) use ($comprobar): void {
    try {
        $accion();
    } catch (Throwable $e) {
        $comprobar(str_contains($e->getMessage(), $mensaje), "Error inesperado: " . $e->getMessage());
        return;
    }
    throw new RuntimeException("No se rechazó: " . $mensaje);
};
$datos = [
    "unidad" => "Unidad ficticia", "usuario" => "administrador_ficticio",
    "nombre" => "Nombre", "ap_pat" => "Apellido", "ap_mat" => "Otro",
    "contrasena" => "clave-ficticia-123", "confirmacion" => "clave-ficticia-123"
];
try {
    $crear();
    inicializacionEjecutar($conexion, "unidad", $datos);
    $usuario = $conexion->query("SELECT u.contrasena, r.nombre_rol, u.id_unidad FROM USUARIO u JOIN ROL r ON r.id_rol=u.id_rol")->fetch_assoc();
    $comprobar($usuario["nombre_rol"] === "Administrador_unidad" && (int)$usuario["id_unidad"] === 1
        && password_verify($datos["contrasena"], $usuario["contrasena"]), "Usuario de unidad incorrecto.");
    $uuid = $conexion->query("SELECT uuid_instalacion FROM INSTALACION_SINCRONIZACION")->fetch_assoc()["uuid_instalacion"];
    $comprobar((bool)preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $uuid), "UUID inválido.");
    $rechazar(static fn() => inicializacionEjecutar($conexion, "unidad", $datos), "ya contiene");
    $conexion->query("DELETE FROM USUARIO");
    $conexion->query("DELETE FROM UNIDAD");
    $rechazar(static fn() => inicializacionEjecutar($conexion, "unidad", $datos), "ya fue inicializada");

    $crear();
    inicializacionEjecutar($conexion, "unidad", $datos);
    $otroUuid = $conexion->query("SELECT uuid_instalacion FROM INSTALACION_SINCRONIZACION")->fetch_assoc()["uuid_instalacion"];
    $comprobar($otroUuid !== $uuid, "Dos instalaciones comparten UUID.");

    $crear();
    inicializacionEjecutar($conexion, "sede", $datos);
    $rol = $conexion->query("SELECT r.nombre_rol FROM USUARIO u JOIN ROL r ON r.id_rol=u.id_rol")->fetch_assoc()["nombre_rol"];
    $comprobar($rol === "Administrador", "Usuario central incorrecto.");
    $comprobar((int)$conexion->query("SELECT COUNT(*) AS n FROM ROL WHERE nombre_rol='Supervisor'")->fetch_assoc()["n"] === 1,
        "No se preparó el rol de supervisor.");

    $crear();
    $conexion->query("INSERT INTO UNIDAD (nombre_unidad) VALUES ('Existente')");
    $rechazar(static fn() => inicializacionEjecutar($conexion, "unidad", $datos), "ya contiene");
    $comprobar((int)$conexion->query("SELECT COUNT(*) AS n FROM USUARIO")->fetch_assoc()["n"] === 0, "Se creó un usuario en una base no vacía.");

    $crear();
    $conexion->query("CREATE TABLE PACIENTE (id INT PRIMARY KEY) ENGINE=InnoDB");
    $conexion->query("INSERT INTO PACIENTE VALUES (1)");
    $rechazar(static fn() => inicializacionEjecutar($conexion, "unidad", $datos), "datos operativos");

    $crear();
    $conexion->query("CREATE TABLE INSTALACION_SINCRONIZACION (id_instalacion INT PRIMARY KEY, uuid_instalacion CHAR(36)) ENGINE=InnoDB");
    $conexion->query("INSERT INTO INSTALACION_SINCRONIZACION VALUES (1,'00000000-0000-4000-8000-000000000000')");
    $rechazar(static fn() => inicializacionEjecutar($conexion, "unidad", $datos), "identidad de sincronización");

    $crear();
    $conexion->query("CREATE TRIGGER prueba_fallo BEFORE INSERT ON USUARIO FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fallo simulado'");
    $rechazar(static fn() => inicializacionEjecutar($conexion, "unidad", $datos), "fallo simulado");
    foreach (["UNIDAD", "USUARIO", "ROL", "INSTALACION_SINCRONIZACION", "INICIALIZACION_SISTEMA"] as $tabla) {
        $comprobar((int)$conexion->query("SELECT COUNT(*) AS n FROM " . $tabla)->fetch_assoc()["n"] === 0, "La reversión dejó datos en " . $tabla);
    }
    $invalido = $datos;
    $invalido["confirmacion"] = "distinta";
    $rechazar(static fn() => inicializacionEjecutar($conexion, "sede", $invalido), "contraseñas");
    echo "Correcto: sede, unidad, UUID, bloqueo de bases existentes, validación y reversión.\n";
} finally {
    foreach ($bases as $base) {
        $conexion->query("DROP DATABASE `" . $base . "`");
    }
    $conexion->close();
}
