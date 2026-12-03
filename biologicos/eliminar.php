<?php
require_once __DIR__ . "/../config/seguridad_administrador.php";
require_once "../config/conexion.php";

// La eliminación está deshabilitada para conservar el historial que depende del catálogo.
http_response_code(403);
exit("Los biológicos ya no se pueden eliminar.");

// Obtener el ID del biológico
$id_biologico = $_GET['id'];

// Eliminar biológico
$sql = "DELETE FROM BIOLOGICO
        WHERE id_biologico = ?";

$stmt = $conexion->prepare($sql);

$stmt->bind_param(
    "i",
    $id_biologico
);

if ($stmt->execute()) {
    header("Location: index.php");
    exit;
} else {
    echo "Error al eliminar el biológico: " . $stmt->error;
}

$stmt->close();
?>