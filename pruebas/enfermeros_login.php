<?php
// Simula la disponibilidad de las bases para comprobar las rutas de autenticación de cada rol.
if (extension_loaded("mysqli")) {
    throw new RuntimeException("Esta prueba debe ejecutarse con PHP -n, sin mysqli.");
}
$caso = $argv[1] ?? "";
class mysqli_sql_exception extends RuntimeException {}
class mysqli
{
    public $connect_error = null;
    public $error = "";
    public $base;
    public function __construct($servidor, $usuario, $contrasena, $base)
    {
        global $caso;
        if (
            ($base === "bd_unidad_vacunacion" && in_array($caso, ["central-sin-local", "central-incorrecta-sin-local", "sin-bases", "sin-local"], true))
            || ($base === "bd_central_vacunacion" && in_array($caso, ["unidad-sin-central", "desactivada-sin-central", "sin-bases"], true))
        ) {
            throw new mysqli_sql_exception("Conexión no disponible en la prueba.");
        }
        $this->base = $base;
    }
    public function set_charset($charset) { return true; }
    public function query($sql) { return true; }
    public function prepare($sql) { return new mysqli_stmt($this->base, $sql); }
}
class mysqli_stmt
{
    public $error = "";
    private $base;
    private $sql;
    public function __construct($base, $sql) { $this->base = $base; $this->sql = $sql; }
    public function bind_param($tipos, &...$valores) {}
    public function execute() { return true; }
    public function get_result()
    {
        global $caso;
        if (str_contains($this->sql, "USUARIO_DESACTIVADO")) {
            return new mysqli_result(in_array($caso, ["desactivada", "desactivada-sin-central"], true) ? null : ["ok" => 1]);
        }
        if ($this->base === "bd_central_vacunacion") {
            if (in_array($caso, ["central-sin-local", "central-incorrecta-sin-local"], true)) {
                return new mysqli_result([
                    "id_usuario" => 3, "nombre_usuario" => "ficticio",
                    "contrasena" => password_hash("clave-ficticia", PASSWORD_DEFAULT),
                    "nombre" => "Ficticio", "id_rol" => 2, "nombre_rol" => $GLOBALS["argv"][2] ?? "Administrador"
                ]);
            }
            return new mysqli_result(null);
        }
        return new mysqli_result([
            "id_usuario" => 2, "nombre_usuario" => "ficticio",
            "contrasena" => password_hash("clave-ficticia", PASSWORD_DEFAULT),
            "nombre" => "Ficticio", "id_rol" => 1, "nombre_rol" => $GLOBALS["argv"][2] ?? "Personal de unidad"
        ]);
    }
    public function close() {}
}
class mysqli_result
{
    public $num_rows;
    private $fila;
    public function __construct($fila) { $this->fila = $fila; $this->num_rows = $fila === null ? 0 : 1; }
    public function fetch_assoc() { return $this->fila; }
}
$_SERVER["REQUEST_METHOD"] = "POST";
$_SERVER["SCRIPT_NAME"] = "/login.php";
session_start();
$_SESSION["form_guard_secret"] = str_repeat("a", 64);
$inicio = time() - 3;
$nonce = str_repeat("b", 32);
$_POST = [
    "nombre_usuario" => "ficticio", "contrasena" => in_array($caso, ["incorrecta", "central-incorrecta-sin-local"], true) ? "incorrecta" : "clave-ficticia",
    "_human_check" => "", "_form_started_at" => (string)$inicio,
    "_form_proof" => $nonce . "." . hash_hmac("sha256", $inicio . "|" . $nonce, $_SESSION["form_guard_secret"])
];
register_shutdown_function(static function (): void {
    echo "RESULTADO_LOGIN:" . json_encode([
        "sesion" => isset($_SESSION["id_usuario"]),
        "rol" => $_SESSION["nombre_rol"] ?? null,
        "status" => http_response_code() ?: 200
    ]);
});
require __DIR__ . "/../login.php";
