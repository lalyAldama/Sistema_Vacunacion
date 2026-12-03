<?php
// Simula el alta de personal de unidad y comprueba la validación ante fallos de conexión.
if (extension_loaded("mysqli")) {
    throw new RuntimeException("Esta prueba debe ejecutarse con PHP -n, sin mysqli.");
}
define("MYSQLI_ASSOC", 1);
if (!function_exists("mb_strlen")) {
    function mb_strlen($valor, $encoding) { return strlen($valor); }
}
$escrituras = 0;
$rolesFiltrados = false;
class mysqli
{
    public $connect_error = null;
    public $error = "";
    public function __construct(...$args)
    {
        if (($GLOBALS["argv"][1] ?? "") === "guardar-sin-unidad"
            && ($args[3] ?? "") === "bd_unidad_vacunacion") {
            throw new RuntimeException("Base de unidad no disponible en la prueba.");
        }
    }
    public function set_charset($charset) { return true; }
    public function prepare($sql) { return new mysqli_stmt($sql); }
    public function query($sql)
    {
        global $rolesFiltrados;
        if (str_contains($sql, "FROM ROL")) {
            $rolesFiltrados = str_contains($sql, "WHERE nombre_rol IN ('Administrador', 'Supervisor')");
            return new mysqli_result([["id_rol" => 1, "nombre_rol" => "Administrador"]]);
        }
        return new mysqli_result([["id_unidad" => 1, "nombre_unidad" => "Ficticia"]]);
    }
    public function close() {}
}
class mysqli_stmt
{
    public $error = "";
    private $sql;
    public function __construct($sql) { $this->sql = $sql; }
    public function bind_param($tipos, &...$valores) { return true; }
    public function execute()
    {
        global $escrituras;
        if (preg_match('/^\s*(INSERT|UPDATE|DELETE)/i', $this->sql)) {
            $escrituras++;
        }
        return true;
    }
    public function get_result()
    {
        if (str_contains($this->sql, "SELECT nombre_rol")) {
            return new mysqli_result([["nombre_rol" => ($GLOBALS["argv"][1] ?? "") === "guardar-sin-unidad"
                ? "Supervisor" : "Personal de unidad"]]);
        }
        if (str_contains($this->sql, "SELECT 1 FROM UNIDAD")) {
            return new mysqli_result([["existe" => 1]]);
        }
        return new mysqli_result([]);
    }
    public function close() {}
}
class mysqli_result
{
    public $num_rows;
    private $filas;
    public function __construct($filas) { $this->filas = $filas; $this->num_rows = count($filas); }
    public function fetch_assoc() { return $this->filas[0] ?? null; }
    public function fetch_all($mode) { return $this->filas; }
    public function free() {}
}

$_SERVER["REQUEST_METHOD"] = "GET";
$_SERVER["SCRIPT_NAME"] = "/usuarios/index.php";
require_once __DIR__ . "/../config/seguridad.php";
$_SESSION["id_usuario"] = 1;
$_SESSION["nombre_rol"] = "Administrador";
$caso = $argv[1] ?? "";
$_GET = ["id" => "2", "fuente" => "unidad"];
if (in_array($caso, ["guardar", "guardar-sin-unidad"], true)) {
    $_SERVER["REQUEST_METHOD"] = "POST";
    $_POST = ["guardar" => "1", "nombre_usuario" => "ficticio", "contrasena" => "clave-ficticia",
        "nombre" => "Nombre", "ap_pat" => "Apellido", "ap_mat" => "Otro",
        "id_rol" => "3", "id_unidad" => "1"];
}
register_shutdown_function(static function () use (&$escrituras, &$rolesFiltrados): void {
    echo "RESULTADO_SEDE:" . json_encode([
        "escrituras" => $escrituras, "codigo" => http_response_code(), "roles_filtrados" => $rolesFiltrados
    ]);
});
if (!in_array($caso, ["guardar", "guardar-sin-unidad", "editar", "eliminar"], true)) {
    throw new RuntimeException("Caso desconocido.");
}
require __DIR__ . "/../usuarios/" . ($caso === "guardar-sin-unidad" ? "guardar" : $caso) . ".php";
