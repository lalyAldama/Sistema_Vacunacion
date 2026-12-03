<?php

/**
 * Abre la conexión de la unidad y, si se solicita, devuelve sus parámetros de conexión.
 *
 * @param array|null $datosConexion Recibe los parámetros usados para abrir la conexión.
 * @return mysqli Conexión activa con el juego de caracteres configurado.
 */
function conexionAbrirUnidad(?array &$datosConexion = null): mysqli
{
    $servidor = "localhost";
    $usuario = "root";
    $contrasena = "123456789";
    $baseDatos = "bd_unidad_vacunacion";
    $datosConexion = [
        "servidor" => $servidor,
        "usuario" => $usuario,
        "contrasena" => $contrasena,
        "base_datos" => $baseDatos
    ];

    $conexion = new mysqli(
        $servidor,
        $usuario,
        $contrasena,
        $baseDatos
    );

    if ($conexion->connect_error) {
        throw new RuntimeException("Error de conexión: " . $conexion->connect_error);
    }

    if (!$conexion->set_charset("utf8mb4")) {
        throw new RuntimeException("No fue posible configurar la conexión de la unidad: " . $conexion->error);
    }

    return $conexion;
}
