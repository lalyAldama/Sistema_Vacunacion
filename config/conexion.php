<?php

require_once __DIR__ . "/seguridad.php";

// La conexión depende del rol: coordinación consulta la base central y el personal trabaja con la de su unidad.
if (
    !defined("FORZAR_CONEXION_LOCAL")
    && in_array($_SESSION["nombre_rol"] ?? "", ["Administrador", "Supervisor"], true)
) {
    require_once __DIR__ . "/conexion_bd_central.php";
    return;
}

require_once __DIR__ . "/conexion_unidad.php";
$conexion = conexionAbrirUnidad();

?>