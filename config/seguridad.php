<?php

// Inicializa la sesión, controla su vigencia y agrega protecciones comunes a formularios y navegación.
date_default_timezone_set("America/Chihuahua");

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set("session.use_strict_mode", "1");
    ini_set("session.use_only_cookies", "1");
    session_set_cookie_params([
        "lifetime" => 0,
        "path" => "/",
        "secure" => !empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off",
        "httponly" => true,
        "samesite" => "Lax"
    ]);
    session_start();
}

if (!isset($_SESSION["form_guard_secret"])) {
    $_SESSION["form_guard_secret"] = bin2hex(random_bytes(32));
}

$archivoActual = basename($_SERVER["SCRIPT_NAME"] ?? "");
if (!empty($_SESSION["id_usuario"]) && $archivoActual !== "login.php" && $archivoActual !== "logout.php") {
    $ahora = time();

    if (in_array($_SESSION["nombre_rol"] ?? "", ["Personal de unidad", "Administrador_unidad"], true)) {
        require_once __DIR__ . "/conexion_unidad.php";
        require_once __DIR__ . "/../usuarios/enfermeros_funciones.php";
        try {
            $conexionEstado = conexionAbrirUnidad();
            enfermerosAsegurarTabla($conexionEstado);
            $cuentaActiva = enfermerosCuentaActiva($conexionEstado, (int)$_SESSION["id_usuario"], $_SESSION["nombre_rol"]);
            $conexionEstado->close();
        } catch (Throwable $e) {
            error_log("No se pudo comprobar el estado de la cuenta: " . $e->getMessage());
            http_response_code(503);
            exit("No se pudo comprobar el estado de la cuenta. Inténtalo más tarde.");
        }
        if (!$cuentaActiva) {
            session_unset();
            session_destroy();
            $raizAplicacion = realpath(__DIR__ . "/..");
            $raizDocumentos = realpath($_SERVER["DOCUMENT_ROOT"] ?? "");
            $rutaBase = $raizAplicacion && $raizDocumentos
                ? str_replace("\\", "/", substr($raizAplicacion, strlen($raizDocumentos))) : "";
            header("Location: " . rtrim($rutaBase, "/") . "/login.php?sesion=desactivada");
            exit();
        }
    }
    $_SESSION["ultima_actividad"] = $ahora;
}

/**
 * Verifica la marca oculta, el tiempo de envío y la firma de las solicitudes POST.
 */
function validarFormularioHumano()
{
    // Los formularios POST reciben una marca de tiempo y una firma generadas por el servidor.
    if (($_SERVER["REQUEST_METHOD"] ?? "") !== "POST") {
        return;
    }

    $campoTrampa = $_POST["_human_check"] ?? "";
    $inicio = filter_var($_POST["_form_started_at"] ?? null, FILTER_VALIDATE_INT);
    $prueba = $_POST["_form_proof"] ?? "";
    $secreto = $_SESSION["form_guard_secret"] ?? "";

    if (!is_string($campoTrampa) || trim($campoTrampa) !== "") {
        http_response_code(400);
        exit("No fue posible validar el formulario. Regresa e inténtalo de nuevo.");
    }

    if (
        $inicio === false
        || !is_string($prueba)
        || !preg_match('/^([a-f0-9]{32})\.([a-f0-9]{64})$/', $prueba, $partes)
        || !is_string($secreto)
        || $secreto === ""
        || time() - $inicio < 2
        || time() - $inicio > 3600
    ) {
        http_response_code(400);
        exit("No fue posible validar el formulario. Regresa e inténtalo de nuevo.");
    }

    $firmaEsperada = hash_hmac("sha256", $inicio . "|" . $partes[1], $secreto);
    if (!hash_equals($firmaEsperada, $partes[2])) {
        http_response_code(400);
        exit("No fue posible validar el formulario. Regresa e inténtalo de nuevo.");
    }
}

validarFormularioHumano();

/**
 * Agrega los campos de validación a formularios POST dentro del HTML generado.
 */
function agregarProteccionHumanaAFormularios($html)
{
    // Se agregan campos invisibles solo a formularios POST para evitar editar cada formulario por separado.
    return preg_replace_callback('/<form\b[^>]*>/i', function ($coincidencia) {
        if (!preg_match('/\bmethod\s*=\s*(?:"post"|\'post\'|post)(?:\s|>)/i', $coincidencia[0])) {
            return $coincidencia[0];
        }

        $inicio = time();
        $nonce = bin2hex(random_bytes(16));
        $firma = hash_hmac(
            "sha256",
            $inicio . "|" . $nonce,
            $_SESSION["form_guard_secret"]
        );

        return $coincidencia[0]
            . '<div aria-hidden="true" style="position:absolute;left:-10000px;width:1px;height:1px;overflow:hidden;">'
            . '<label for="verificacion-' . $nonce . '">Deja este campo vacío</label>'
            . '<input id="verificacion-' . $nonce . '" type="text" name="_human_check" tabindex="-1" autocomplete="off">'
            . '</div>'
            . '<input type="hidden" name="_form_started_at" value="' . $inicio . '">'
            . '<input type="hidden" name="_form_proof" value="' . $nonce . '.' . $firma . '">';
    }, $html);
}

ob_start("agregarProteccionHumanaAFormularios");

/**
 * Inserta el enlace y los recursos de navegación compartida en páginas autenticadas.
 */
function agregarNavegacionPrincipal($html)
{
    // Inyecta el acceso al menú en páginas autenticadas, sin duplicarlo en la propia pantalla del menú.
    $archivoActual = basename($_SERVER["SCRIPT_NAME"] ?? "");
    if (
        empty($_SESSION["id_usuario"])
        || $archivoActual === "logout.php"
        || stripos($html, "<body") === false
    ) {
        return $html;
    }

    $raizAplicacion = realpath(__DIR__ . "/..");
    $raizDocumentos = realpath($_SERVER["DOCUMENT_ROOT"] ?? "");
    $rutaBase = "";
    if ($raizAplicacion && $raizDocumentos) {
        $rutaBase = str_replace(
            "\\",
            "/",
            substr($raizAplicacion, strlen($raizDocumentos))
        );
    }
    $rutaMenu = rtrim($rutaBase, "/") . "/menu.php";
    $rutaEstilos = rtrim($rutaBase, "/") . "/css/navegacion.css";
    $rutaScript = rtrim($rutaBase, "/") . "/js/navegacion.js";
    $rutaMenu = htmlspecialchars($rutaMenu, ENT_QUOTES, "UTF-8");
    $rutaEstilos = htmlspecialchars($rutaEstilos, ENT_QUOTES, "UTF-8");
    $rutaScript = htmlspecialchars($rutaScript, ENT_QUOTES, "UTF-8");

    $etiquetasHead = '<script src="' . $rutaScript . '" data-menu-url="' . $rutaMenu . '" defer></script>';
    $mostrarBoton = !in_array($archivoActual, ["menu.php", "login.php"], true);
    if ($mostrarBoton) {
        $etiquetasHead = '<link rel="stylesheet" href="' . $rutaEstilos . '">' . PHP_EOL . $etiquetasHead;
    }

    $html = preg_replace('/<\/head>/i', $etiquetasHead . PHP_EOL . '</head>', $html, 1);
    if (!$mostrarBoton) {
        return $html;
    }

    return preg_replace(
        '/<body\b[^>]*>/i',
        '$0' . PHP_EOL
            . '<a class="boton-menu-principal" href="' . $rutaMenu . '">'
            . '<svg aria-hidden="true" viewBox="0 0 24 24" focusable="false">'
            . '<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1V10Z"/>'
            . '<path d="M2 10 12 2l10 8"/>'
            . '</svg>'
            . '<span>Menú principal</span>'
            . '</a>',
        $html,
        1
    );
}

ob_start("agregarNavegacionPrincipal");
