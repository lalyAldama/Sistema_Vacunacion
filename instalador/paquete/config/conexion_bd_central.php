<?php
// Abre la conexión central con las credenciales guardadas por el instalador.
require_once __DIR__ . "/conexion_instalacion.php";

$datos = conexionDatosInstalacion();
$servidor = $datos["servidor"];
$usuario = $datos["usuario"];
$contrasena = $datos["contrasena"];
$base_datos = "bd_central_vacunacion";

try {
    $conexion = new mysqli($servidor, $usuario, $contrasena, $base_datos);
} catch (mysqli_sql_exception $errorConexion) {
    if (defined("CENTRAL_CONNECTION_OPTIONAL") && CENTRAL_CONNECTION_OPTIONAL) {
        $conexionCentralDisponible = false;
        return;
    }
    throw $errorConexion;
}
if (!$conexion->set_charset("utf8mb4")) {
    throw new RuntimeException("No se pudo configurar la conexion central.");
}
$conexionCentralDisponible = true;
