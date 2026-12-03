<?php
// Prueba la resolución de unidades y el mapa de IDs usando un adaptador de base simulado.
if (PHP_SAPI !== "cli") {
    exit(2);
}

if (($argv[1] ?? "") !== "--aislado") {
    $comando = [PHP_BINARY, "-n", __FILE__, "--aislado"];
    $proceso = proc_open($comando, [0 => ["pipe", "r"], 1 => ["pipe", "w"], 2 => ["pipe", "w"]], $pipes);
    if (!is_resource($proceso)) {
        fwrite(STDERR, "No se pudo iniciar la prueba aislada.\n");
        exit(2);
    }
    fclose($pipes[0]);
    $salida = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $errores = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $codigo = proc_close($proceso);
    echo $salida;
    fwrite(STDERR, $errores);
    exit($codigo);
}

if (class_exists("mysqli", false)) {
    fwrite(STDERR, "La prueba requiere un proceso sin mysqli.\n");
    exit(2);
}

if (!class_exists("mysqli", false)) {
class mysqli
{
    public $error = "";
    public $unidades = [];
    public $mapas = [];
    public function prepare($sql) { return new mysqli_stmt($this, $sql); }
    public function query($sql)
    {
        if (strpos($sql, "CREATE TABLE IF NOT EXISTS IMPORTACION_REGISTRO") !== 0) {
            throw new RuntimeException("Consulta inesperada: " . $sql);
        }
        return true;
    }
}

class mysqli_stmt
{
    public $error = "";
    private $conexion;
    private $sql;
    private $valores = [];

    public function __construct($conexion, $sql) { $this->conexion = $conexion; $this->sql = $sql; }
    public function bind_param($tipos, &...$valores) { $this->valores = $valores; return true; }
    public function execute() { return true; }
    public function close() {}
    public function get_result()
    {
        if (strpos($this->sql, "SELECT id_unidad, nombre_unidad FROM UNIDAD WHERE nombre_unidad") === 0) {
            $filas = array_values(array_filter($this->conexion->unidades, function ($unidad) {
                return $unidad["nombre_unidad"] === $this->valores[0];
            }));
        } elseif (strpos($this->sql, "SELECT id_unidad_destino FROM IMPORTACION_REGISTRO") === 0) {
            $filas = array_values(array_filter($this->conexion->mapas, function ($mapa) {
                return $mapa["uuid_instalacion"] === $this->valores[0]
                    && $mapa["id_unidad_origen"] === $this->valores[1]
                    && $mapa["id_unidad_destino"] !== $this->valores[2];
            }));
        } elseif (strpos($this->sql, "SELECT id_registro_destino FROM IMPORTACION_REGISTRO") === 0) {
            $filas = $this->valores[3] === "LOTE" && $this->valores[4] === "12"
                ? [["id_registro_destino" => "45"]] : [];
        } else {
            throw new RuntimeException("Sentencia inesperada: " . $this->sql);
        }
        return new ResultadoImportacionPrueba($filas);
    }
}
}

class ResultadoImportacionPrueba
{
    private $filas;
    public function __construct($filas) { $this->filas = $filas; }
    public function fetch_assoc() { return array_shift($this->filas) ?: null; }
}

require_once __DIR__ . "/../exportar_importar/importar_funciones.php";

$conexion = new mysqli();
$conexion->unidades = [
    ["id_unidad" => 7, "nombre_unidad" => "Unidad A"],
    ["id_unidad" => 8, "nombre_unidad" => "Unidad B"]
];
$fallos = 0;
$pruebas = 0;
$verificar = static function ($condicion, $mensaje) use (&$fallos, &$pruebas) {
    $pruebas++;
    if (!$condicion) {
        $fallos++;
        echo "FALLO: " . $mensaje . "\n";
    }
};
$esperarError = static function ($funcion, $texto) use ($verificar) {
    try {
        $funcion();
        $verificar(false, "Se esperaba error: " . $texto);
    } catch (RuntimeException $error) {
        $verificar(strpos($error->getMessage(), $texto) !== false, "Error inesperado: " . $error->getMessage());
    }
};

$a = importacionObtenerUnidad($conexion, 6, "uuid-a", "Unidad A");
$b = importacionObtenerUnidad($conexion, 6, "uuid-b", "Unidad B");
$verificar($a["id_destino"] === 7 && $b["id_destino"] === 8, "Resolver nombres con IDs locales iguales");
$verificar($a["id_origen"] === 6 && $a["uuid"] === "uuid-a", "Conservar identidad de origen");

$conexion->mapas = [
    ["uuid_instalacion" => "uuid-a", "id_unidad_origen" => 6, "id_unidad_destino" => 7]
];
$verificar(importacionObtenerUnidad($conexion, 6, "uuid-a", "Unidad A")["id_destino"] === 7, "Reimportar al mismo destino");
$verificar(importacionObtenerUnidad($conexion, 6, "uuid-b", "Unidad B")["id_destino"] === 8, "Distinguir instalaciones");
$esperarError(static function () use ($conexion) {
    importacionObtenerUnidad($conexion, 6, "uuid-a", "Unidad B");
}, "ya tienen registros importados a otra unidad");
$esperarError(static function () use ($conexion) {
    importacionObtenerUnidad($conexion, 6, "uuid-a", "No registrada");
}, "no existe en la base central");
$esperarError(static function () use ($conexion) {
    importacionObtenerUnidad($conexion, 6, "uuid-a", " ");
}, "está vacío");

$conexion->unidades[] = ["id_unidad" => 9, "nombre_unidad" => "Unidad B"];
$esperarError(static function () use ($conexion) {
    importacionObtenerUnidad($conexion, 6, "uuid-b", "Unidad B");
}, "varias unidades centrales");
$paquete = ["datos_unidad" => ["UNIDAD" => [["id_unidad" => 4, "nombre_unidad" => "Unidad B"]]]];
$esperarError(static function () use ($conexion, $paquete, $a) {
    importacionMapaUnidad($conexion, $paquete, $a, 4);
}, "varias unidades centrales");
$verificar(importacionMapaUnidad($conexion, $paquete, $a, 6) === 7, "Asignar unidad de origen al destino resuelto");
$verificar(importacionObtenerLoteAplicacion($conexion, $a, ["id_lote" => null]) === null, "Conservar antecedente sin lote");
$verificar(importacionObtenerLoteAplicacion($conexion, $a, ["id_lote" => "12"]) === "45", "Remapear lote de aplicación normal");
$esperarError(static function () use ($conexion, $a) {
    importacionObtenerLoteAplicacion($conexion, $a, []);
}, "sin información de lote");
$esperarError(static function () use ($conexion, $a) {
    importacionObtenerLoteAplicacion($conexion, $a, ["id_lote" => ""]);
}, "relación obligatoria vacía");
$esperarError(static function () use ($conexion, $a) {
    importacionObtenerLoteAplicacion($conexion, $a, ["id_lote" => "99"]);
}, "No se encontró el registro relacionado LOTE");

echo "Pruebas de importación de unidades: $pruebas; fallos: $fallos.\n";
exit($fallos ? 1 : 0);
