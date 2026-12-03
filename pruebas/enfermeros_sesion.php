<?php
// Simula el estado de una cuenta de unidad durante una solicitud autenticada.
if (extension_loaded("mysqli")) {
    throw new RuntimeException("Esta prueba debe ejecutarse con PHP -n, sin mysqli.");
}
$caso = $argv[1] ?? "";
class mysqli
{
    public $error = "";
    public function __construct(...$args) {}
    public function set_charset($charset) { return true; }
    public function query($sql)
    {
        global $caso;
        if ($caso === "error") {
            throw new RuntimeException("Error ficticio de base de datos");
        }
        return true;
    }
    public function prepare($sql) { return new mysqli_stmt(); }
    public function close() {}
}
class mysqli_stmt
{
    private $rol;
    public function bind_param($tipos, &...$valores) { $this->rol = $valores[1]; }
    public function execute() { return true; }
    public function get_result()
    {
        global $caso;
        $rolEsperado = $GLOBALS["argv"][2] ?? "Personal de unidad";
        $rolReal = $caso === "rol-cambiado"
            ? ($rolEsperado === "Administrador_unidad" ? "Personal de unidad" : "Administrador_unidad")
            : $rolEsperado;
        return (object)["num_rows" => $caso !== "desactivada" && $this->rol === $rolReal ? 1 : 0];
    }
    public function close() {}
}

$_SERVER["REQUEST_METHOD"] = "GET";
$_SERVER["SCRIPT_NAME"] = "/menu.php";
session_start();
$_SESSION["id_usuario"] = 1;
$_SESSION["nombre_rol"] = $argv[2] ?? "Personal de unidad";
$_SESSION["ultima_actividad"] = time();
$continuo = false;
register_shutdown_function(static function () use (&$continuo): void {
    echo json_encode([
        "continuo" => $continuo,
        "sesion" => isset($_SESSION["id_usuario"]),
        "codigo" => http_response_code()
    ]);
});
ob_start();
require __DIR__ . "/../config/seguridad.php";
$continuo = true;
