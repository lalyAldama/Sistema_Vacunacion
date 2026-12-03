<?php

/** Devuelve la ruta externa donde se guarda la configuración de esta instalación. */
function conexionRutaConfiguracion(): string
{
    $raizAplicacion = realpath(dirname(__DIR__));
    if ($raizAplicacion === false) {
        throw new RuntimeException("No se pudo localizar la aplicacion.");
    }
    return dirname(__DIR__, 3) . DIRECTORY_SEPARATOR
        . "vacunacion-" . hash("sha256", $raizAplicacion) . ".php";
}

/** Lee y valida las credenciales guardadas por el instalador. */
function conexionDatosInstalacion(): array
{
    $ruta = conexionRutaConfiguracion();
    if (!is_file($ruta)) {
        throw new RuntimeException("El sistema todavia no se ha configurado.");
    }
    $datos = require $ruta;
    if (!is_array($datos)
        || !isset($datos["servidor"], $datos["usuario"], $datos["contrasena"])
        || !is_string($datos["servidor"])
        || !is_string($datos["usuario"])
        || !is_string($datos["contrasena"])) {
        throw new RuntimeException("La configuracion de base de datos no es valida.");
    }
    return $datos;
}
