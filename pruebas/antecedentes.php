<?php

// Comprueba que las aplicaciones normales y los antecedentes sin lote respeten sus validaciones.
if (($argv[1] ?? "") !== "--aislado") {
    $casos = [
        ["antecedente de esquema anterior", ["lote" => "solo_registro", "dosis" => "22"], true, null, "APLICACIÓN REGISTRADA"],
        ["aplicación normal", ["lote" => "7", "dosis" => "11"], true, 7, "APLICACIÓN REGISTRADA"],
        ["esquema anterior con lote", ["lote" => "7", "dosis" => "22"], false, null, "no corresponde al esquema"],
        ["antecedente antes del nacimiento", ["lote" => "solo_registro", "fecha" => "2018-12-31"], false, null, "entre el nacimiento"],
        ["antecedente en el futuro", ["lote" => "solo_registro", "fecha" => "2099-01-01"], false, null, "entre el nacimiento"],
        ["dosis duplicada", ["lote" => "solo_registro", "duplicada" => true], false, null, ""],
        ["aplicación anterior al corte", ["lote" => "7", "corte" => true], false, null, "posterior al corte"],
        ["antecedente anterior al corte", ["lote" => "solo_registro", "corte" => true], true, null, "APLICACIÓN REGISTRADA"]
    ];
    $fallos = 0;
    foreach ($casos as [$nombre, $entrada, $guardar, $lote, $mensaje]) {
        $comando = [
            PHP_BINARY, "-n", "-d", "extension_dir=" . ini_get("extension_dir"),
            "-d", "extension=mbstring", __FILE__, "--aislado"
        ];
        $proceso = proc_open($comando, [0 => ["pipe", "r"], 1 => ["pipe", "w"], 2 => ["pipe", "w"]], $pipes);
        if (!is_resource($proceso)) {
            throw new RuntimeException("No se pudo iniciar la prueba aislada.");
        }
        fwrite($pipes[0], json_encode($entrada, JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        $salida = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $errores = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $codigo = proc_close($proceso);
        $resultado = json_decode($salida, true);
        if ($codigo !== 0 || !is_array($resultado)) {
            fwrite(STDERR, "Error en $nombre: $errores $salida\n");
            exit(2);
        }
        if (($resultado["guardado"] !== null) !== $guardar
            || ($guardar && $resultado["guardado"][2] !== $lote)
            || ($mensaje !== "" && strpos($resultado["salida"], $mensaje) === false)
            || (!empty($entrada["duplicada"]) && !$resultado["verifico_duplicada"])) {
            $fallos++;
            echo "FALLO $nombre: " . $salida . "\n";
        }
    }
    echo "Pruebas de antecedentes: " . count($casos) . "; fallos: $fallos.\n";
    exit($fallos ? 1 : 0);
}

if (class_exists("mysqli", false) || !function_exists("mb_strtoupper")) {
    throw new RuntimeException("La prueba requiere PHP sin mysqli y con mbstring.");
}

$caso = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
$guardado = null;
$verificoDuplicada = false;
set_error_handler(static function ($nivel, $mensaje, $archivo, $linea) {
    throw new ErrorException($mensaje, 0, $nivel, $archivo, $linea);
});
ob_start();
register_shutdown_function(static function () use (&$guardado, &$verificoDuplicada) {
    $salida = ob_get_clean();
    echo json_encode(["guardado" => $guardado, "salida" => $salida, "verifico_duplicada" => $verificoDuplicada], JSON_THROW_ON_ERROR);
});

class ResultadoAntecedentes
{
    public $num_rows;
    private $filas;
    public function __construct(array $filas) { $this->filas = $filas; $this->num_rows = count($filas); }
    public function fetch_assoc() { return array_shift($this->filas); }
    public function fetch_all($modo) { return $this->filas; }
    public function free() {}
}

if (!class_exists("mysqli", false)) {
class mysqli
{
    public $connect_error = null;
    public $error = "";
    public function __construct(...$args) {}
    public function set_charset($charset) { return true; }
    public function prepare($sql) { return new SentenciaAntecedentes($sql); }
    public function query($sql)
    {
        if (strpos($sql, "CREATE TABLE IF NOT EXISTS") === 0) return true;
        if (strpos($sql, "SELECT IS_NULLABLE") === 0) return new ResultadoAntecedentes([["IS_NULLABLE" => "YES"]]);
        if (strpos($sql, "SELECT id_unidad FROM UNIDAD") === 0) return new ResultadoAntecedentes([["id_unidad" => 1]]);
        if (strpos($sql, "SELECT DISTINCT") === 0) return new ResultadoAntecedentes([]);
        if (strpos($sql, "SELECT") === 0 && strpos($sql, "FROM ESQUEMA_BIOLOGICO_DOSIS ebd") !== false) return new ResultadoAntecedentes([]);
        if (strpos($sql, "SELECT") === 0 && strpos($sql, "FROM LOTE l") !== false) return new ResultadoAntecedentes([]);
        if (strpos($sql, "SELECT") === 0 && strpos($sql, "FROM BIOLOGICO") !== false) {
            return new ResultadoAntecedentes([["id_biologico" => 1, "nombre_biologico" => "Vacuna ficticia"]]);
        }
        throw new RuntimeException("Consulta inesperada: " . $sql);
    }
}
}

class SentenciaAntecedentes
{
    public $error = "";
    private $sql;
    private $valores = [];
    public function __construct($sql) { $this->sql = $sql; }
    public function bind_param($tipos, &...$valores) { $this->valores = &$valores; return true; }
    public function execute()
    {
        global $guardado;
        if (strpos($this->sql, "INSERT INTO APLICACION_VACUNA") === 0) {
            $guardado = array_map(static function ($valor) {
                return is_numeric($valor) ? (int)$valor : $valor;
            }, $this->valores);
        }
        return true;
    }
    public function close() {}
    public function get_result()
    {
        global $caso, $verificoDuplicada;
        if (strpos($this->sql, "information_schema.COLUMNS") !== false) {
            return new ResultadoAntecedentes([["cantidad" => 1, "existe" => 1]]);
        }
        if (strpos($this->sql, "FROM USUARIO u") !== false) {
            return new ResultadoAntecedentes([["id_unidad" => 1, "nombre_unidad" => "Ficticia"]]);
        }
        if (strpos($this->sql, "FROM INVENTARIO_INICIAL WHERE") !== false) {
            return new ResultadoAntecedentes($caso["corte"] ?? false
                ? [["confirmado_en" => "2024-01-01", "fecha_corte" => "2024-01-01"]] : []);
        }
        if (strpos($this->sql, "FROM PACIENTE p") !== false) {
            return new ResultadoAntecedentes([[
                "id_paciente" => "paciente", "fecha_nacimiento" => "2019-01-01",
                "personal_salud" => 0, "id_censo" => 1, "id_esquema" => 1
            ]]);
        }
        if (strpos($this->sql, "FROM ESQUEMA_BIOLOGICO_DOSIS ebd") !== false) {
            $esAnterior = (int)$this->valores[0] === 22;
            $restringeEsquema = strpos($this->sql, "AND eb.id_esquema = ?") !== false;
            return new ResultadoAntecedentes($esAnterior && $restringeEsquema
                ? [] : [["id_dosis" => 1, "nombre_dosis" => "Primera"]]);
        }
        if (strpos($this->sql, "FROM LOTE l") !== false) {
            return new ResultadoAntecedentes([["id_lote" => 7, "nombre_presentacion" => "Ficticia"]]);
        }
        if (strpos($this->sql, "FROM APLICACION_VACUNA av") !== false) {
            $verificoDuplicada = true;
            return new ResultadoAntecedentes([["cantidad" => !empty($caso["duplicada"]) ? 1 : 0]]);
        }
        throw new RuntimeException("Sentencia inesperada: " . $this->sql);
    }
}

define("MYSQLI_ASSOC", 1);
session_start();
$_SESSION = ["id_usuario" => 1, "nombre_rol" => "Personal de unidad", "form_guard_secret" => "prueba"];
$_SERVER["SCRIPT_NAME"] = "login.php";
$_SERVER["REQUEST_METHOD"] = "POST";
$_GET["id"] = "paciente";
$inicio = time() - 3;
$nonce = str_repeat("a", 32);
$_POST = [
    "_form_started_at" => $inicio,
    "_form_proof" => $nonce . "." . hash_hmac("sha256", $inicio . "|" . $nonce, "prueba"),
    "id_biologico" => "1",
    "id_esquema_biologico_dosis" => $caso["dosis"] ?? "11",
    "id_lote" => $caso["lote"],
    "fecha_aplicacion" => $caso["fecha"] ?? "2020-01-01"
];
chdir(__DIR__ . "/../vacunacion");
require __DIR__ . "/../vacunacion/registrar_vacuna.php";
