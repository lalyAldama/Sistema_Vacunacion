<?php
require_once __DIR__ . "/conexion_instalacion.php";

/** Abre la base de unidad y opcionalmente devuelve los parámetros de conexión usados. */
function conexionAbrirUnidad(?array &$datosConexion = null): mysqli
{
    $datos = conexionDatosInstalacion();
    $datosConexion = $datos + ["base_datos" => "bd_unidad_vacunacion"];
    $conexion = new mysqli(
        $datos["servidor"],
        $datos["usuario"],
        $datos["contrasena"],
        $datosConexion["base_datos"]
    );
    if (!$conexion->set_charset("utf8mb4")) {
        throw new RuntimeException("No se pudo configurar la conexion de la unidad.");
    }
    return $conexion;
}
