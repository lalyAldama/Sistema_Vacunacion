<?php
// Renderiza el menú con el rol indicado para comprobar sus opciones disponibles.
$_SERVER["REQUEST_METHOD"] = "GET";
$_SERVER["SCRIPT_NAME"] = "/menu.php";
require_once __DIR__ . "/../config/seguridad.php";
$_SESSION["id_usuario"] = 1;
$_SESSION["nombre_rol"] = $argv[1] ?? "";
$_SESSION["nombre"] = "Cuenta ficticia";
require __DIR__ . "/../menu.php";
