<?php
require_once __DIR__ . "/config/seguridad.php";

// Cierra la sesión y elimina también la cookie para que el navegador deje de enviarla.
session_unset();
if (ini_get("session.use_cookies")) {
    $parametrosCookie = session_get_cookie_params();
    setcookie(session_name(), "", [
        "expires" => time() - 42000,
        "path" => $parametrosCookie["path"],
        "domain" => $parametrosCookie["domain"],
        "secure" => $parametrosCookie["secure"],
        "httponly" => $parametrosCookie["httponly"],
        "samesite" => $parametrosCookie["samesite"] ?? "Lax"
    ]);
}
session_destroy();

header("Location: login.php");
exit();

?>