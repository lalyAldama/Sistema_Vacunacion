<?php
// Prueba el instalador con bases temporales y verifica sus guardas y resultados de configuración.
if (PHP_SAPI !== "cli") {
    exit(2);
}
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
require_once __DIR__ . "/../config/conexion_unidad.php";
$conexion = conexionAbrirUnidad();
$directorio = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "vacunacion-prueba-" . bin2hex(random_bytes(12));
if (!mkdir($directorio, 0700) || !mkdir($directorio . DIRECTORY_SEPARATOR . "config", 0700)
    || !mkdir($directorio . DIRECTORY_SEPARATOR . "Inventario_inicial", 0700)) {
    throw new RuntimeException("No se pudo preparar el directorio de prueba.");
}
$archivos = [
    __DIR__ . "/../instalador/paquete/preparacion_funciones.php" => $directorio . "/preparacion_funciones.php",
    __DIR__ . "/../config/inicializacion_funciones.php" => $directorio . "/config/inicializacion_funciones.php",
    __DIR__ . "/../Inventario_inicial/funciones.php" => $directorio . "/Inventario_inicial/funciones.php"
];
foreach ($archivos as $origen => $destino) {
    if (!copy($origen, $destino)) {
        throw new RuntimeException("No se pudo preparar el codigo de prueba.");
    }
}
require $directorio . "/preparacion_funciones.php";
$basesCreadas = [];
$configuraciones = [];
$usuariosCreados = [];
$comprobar = static function (bool $condicion, string $mensaje): void {
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
};
$crearNombres = static function () use ($conexion, &$basesCreadas, $comprobar): array {
    $prefijo = "prueba_inst_" . bin2hex(random_bytes(10));
    $bases = ["unidad" => $prefijo . "_u", "central" => $prefijo . "_c"];
    foreach ($bases as $base) {
        $stmt = $conexion->prepare("SELECT COUNT(*) AS n FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?");
        $stmt->bind_param("s", $base);
        $stmt->execute();
        $existe = (int)$stmt->get_result()->fetch_assoc()["n"];
        $stmt->close();
        $comprobar($existe === 0, "La base de prueba ya existe.");
        $basesCreadas[] = $base;
    }
    return $bases;
};
$datos = [
    "unidad" => "Unidad ficticia", "usuario" => "administrador_ficticio",
    "nombre" => "Nombre", "ap_pat" => "Apellido", "ap_mat" => "Otro",
    "contrasena" => "clave-ficticia-123", "confirmacion" => "clave-ficticia-123"
];
try {
    foreach (["unidad", "sede"] as $tipo) {
        $bases = $crearNombres();
        $configuracion = $directorio . "/config-$tipo.php";
        $configuraciones[] = $configuracion;
        preparacionEjecutar(
            $conexion, $tipo, $datos, $bases,
            __DIR__ . "/../instalador/datos", $configuracion
        );
        $datosAplicacion = require $configuracion;
        $comprobar(
            preg_match('/^vac_[0-9a-f]{24}$/D', $datosAplicacion["usuario"]) === 1,
            "La cuenta de aplicacion no es independiente."
        );
        $usuariosCreados[] = $datosAplicacion["usuario"];
        $baseActiva = $bases[$tipo === "sede" ? "central" : "unidad"];
        $baseOtra = $bases[$tipo === "sede" ? "unidad" : "central"];
        $conexionAplicacion = new mysqli(
            "127.0.0.1", $datosAplicacion["usuario"], $datosAplicacion["contrasena"], $baseActiva
        );
        $comprobar((int)$conexionAplicacion->query("SELECT COUNT(*) AS n FROM usuario")->fetch_assoc()["n"] === 1, "La cuenta de aplicacion no puede consultar su base.");
        $conexionAplicacion->close();
        $conexion->select_db($baseActiva);
        $usuario = $conexion->query(
            "SELECT u.contrasena, r.nombre_rol FROM usuario u JOIN rol r ON r.id_rol = u.id_rol"
        )->fetch_assoc();
        $comprobar(
            $usuario !== null
            && password_verify($datos["contrasena"], $usuario["contrasena"])
            && $usuario["nombre_rol"] === ($tipo === "sede" ? "Administrador" : "Administrador_unidad"),
            "No se creo correctamente el administrador de $tipo."
        );
        $comprobar((int)$conexion->query("SELECT COUNT(*) AS n FROM paciente")->fetch_assoc()["n"] === 0, "Se copiaron pacientes.");
        $comprobar((int)$conexion->query("SELECT COUNT(*) AS n FROM biologico")->fetch_assoc()["n"] > 0, "No se copiaron los catalogos.");
        if ($tipo === "unidad") {
            $comprobar((int)$conexion->query("SELECT COUNT(*) AS n FROM instalacion_sincronizacion")->fetch_assoc()["n"] === 1, "Falta la identidad de unidad.");
        }
        $conexion->select_db($baseOtra);
        $comprobar((int)$conexion->query("SELECT COUNT(*) AS n FROM usuario")->fetch_assoc()["n"] === 0, "La otra base contiene usuarios.");
        $comprobar((int)$conexion->query("SELECT COUNT(*) AS n FROM paciente")->fetch_assoc()["n"] === 0, "La otra base contiene pacientes.");
        $otraConfiguracion = $directorio . "/no-debe-crearse-$tipo.php";
        try {
            preparacionEjecutar($conexion, $tipo, $datos, $bases, __DIR__ . "/../instalador/datos", $otraConfiguracion);
            throw new RuntimeException("Se aceptaron bases existentes.");
        } catch (RuntimeException $error) {
            $comprobar(str_contains($error->getMessage(), "Ya existe la base"), "No se rechazo la base existente correctamente.");
        }
        $comprobar(!file_exists($otraConfiguracion), "Se creo configuracion con bases existentes.");
        $conexion->select_db($baseActiva);
        $comprobar((int)$conexion->query("SELECT COUNT(*) AS n FROM usuario")->fetch_assoc()["n"] === 1, "Se modificaron usuarios existentes.");
    }
    echo "Correcto: instalacion de sede y unidad, catalogos, administrador y proteccion de bases existentes.\n";
} finally {
    foreach ($basesCreadas as $base) {
        $conexion->query("DROP DATABASE IF EXISTS `$base`");
    }
    foreach ($usuariosCreados as $usuario) {
        foreach (["localhost", "127.0.0.1", "::1"] as $host) {
            $conexion->query("DROP USER '$usuario'@'$host'");
        }
    }
    $conexion->close();
    foreach ($configuraciones as $archivo) {
        if (is_file($archivo)) {
            unlink($archivo);
        }
    }
    foreach ($archivos as $archivo) {
        unlink($archivo);
    }
    rmdir($directorio . "/Inventario_inicial");
    rmdir($directorio . "/config");
    rmdir($directorio);
}
