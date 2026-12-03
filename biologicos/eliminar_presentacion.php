<?php
require_once __DIR__ . "/../config/seguridad_administrador.php";
require_once "../config/conexion.php";

// La eliminación está deshabilitada para conservar las referencias de las presentaciones existentes.
http_response_code(403);
exit("Las presentaciones ya no se pueden eliminar. Crea una nueva si necesitas otra.");

// Obtener el ID de la presentación
$id_presentacion = $_GET['id'];

// Eliminar presentación
$sql = "DELETE FROM PRESENTACION
        WHERE id_presentacion = ?";

$stmt = $conexion->prepare($sql);

$stmt->bind_param(
    "i",
    $id_presentacion
);

if ($stmt->execute()) {
    header("Location: index.php");
    exit;
} else {
    echo "Error al eliminar la presentación: " . $stmt->error;
}

$stmt->close();
?>