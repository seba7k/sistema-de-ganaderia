<?php
declare(strict_types=1);

/**
 * Arranque común: configuración, dirección base y verificación del servidor.
 *
 * Este archivo evita a propósito la sintaxis de PHP 8. Si el hosting tiene una
 * versión vieja, tiene que llegar a mostrar qué falta en vez de morir con un
 * error de sintaxis y una pantalla en blanco.
 */

if (defined('RAIZ_APP')) {
    return;
}

define('RAIZ_APP', dirname(__DIR__));

// Las pruebas automáticas (pruebas/correr.php) traen su propia configuración:
// así no dependen de config.php ni tocan la base de la instalación.
$configuracion = defined('CONFIG_FORZADA') ? CONFIG_FORZADA : require RAIZ_APP . '/config.php';

// Configuración local de desarrollo: pisa solo las claves que define.
if (!defined('CONFIG_FORZADA') && is_file(RAIZ_APP . '/config.local.php')) {
    $configuracion = array_replace_recursive($configuracion, require RAIZ_APP . '/config.local.php');
}

define('APP_DEMO', !empty($configuracion['demo']));
define('GESTION_AVANZADA', !empty($configuracion['gestion_avanzada']));
define('URL_AMIGABLES', !isset($configuracion['url_amigables']) || $configuracion['url_amigables']);
define('MINUTOS_INACTIVIDAD', (int) (isset($configuracion['minutos_inactividad']) ? $configuracion['minutos_inactividad'] : 60));
define('FORMATO_DIIO', isset($configuracion['formato_diio']) && is_string($configuracion['formato_diio']) ? trim($configuracion['formato_diio']) : '');
define('CLAVE_HUELLA_CONFIG', isset($configuracion['clave_huella']) && is_string($configuracion['clave_huella']) ? $configuracion['clave_huella'] : '');
define('DIAS_SESION_APP', (int) (isset($configuracion['dias_sesion_app']) ? $configuracion['dias_sesion_app'] : 30));
// Avisos de errores del servidor (src/alertas.php) y carpeta donde se anotan.
define('CONFIG_ALERTAS', isset($configuracion['alertas']) && is_array($configuracion['alertas']) ? $configuracion['alertas'] : array());
define('CARPETA_DATOS', isset($configuracion['carpeta_datos']) && is_string($configuracion['carpeta_datos']) ? $configuracion['carpeta_datos'] : RAIZ_APP . '/datos');
// Ley 21.719: quién responde por los datos y cuánto se guardan (src/privacidad.php).
define('CONFIG_PRIVACIDAD', isset($configuracion['privacidad']) && is_array($configuracion['privacidad']) ? $configuracion['privacidad'] : array());
require_once __DIR__ . '/alertas.php';
activar_alertas_de_errores();

define('CONFIG_BD', array_merge(
    array(
        'motor'   => 'mysql',
        'host'    => 'localhost',
        'puerto'  => 3306,
        'nombre'  => '',
        'usuario' => '',
        'clave'   => '',
        'sslmode' => 'verify-full',
        'sslrootcert' => '',
        'archivo' => RAIZ_APP . '/datos/ganaderia.sqlite',
    ),
    isset($configuracion['base_datos']) && is_array($configuracion['base_datos']) ? $configuracion['base_datos'] : array()
));

date_default_timezone_set((string) (isset($configuracion['zona_horaria']) ? $configuracion['zona_horaria'] : 'America/Santiago'));

error_reporting(E_ALL);
ini_set('display_errors', !empty($configuracion['mostrar_errores']) ? '1' : '0');
ini_set('log_errors', '1');

/*
 * Dirección base.
 *
 * El sistema tiene que funcionar tanto en la raíz de un dominio como en una
 * subcarpeta (rparra.cl/pt). Todos los enlaces se arman sobre esta base, que se
 * deduce de dónde está index.php en vez de escribirse a mano.
 */
if (PHP_SAPI === 'cli') {
    define('BASE_URL', '');
} else {
    $script = str_replace('\\', '/', (string) (isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : ''));
    // Con el servidor de desarrollo de PHP y un script de ruteo, SCRIPT_NAME no
    // termina en /index.php: en ese caso la aplicación está en la raíz.
    define('BASE_URL', substr($script, -10) === '/index.php' ? substr($script, 0, -10) : '');
}

/** Ruta interna pedida, sin la dirección base: '/', '/hacienda', '/api/catalogo'… */
function ruta_actual()
{
    // index.php?r=/hacienda funciona siempre, tenga o no mod_rewrite el hosting.
    if (isset($_GET['r']) && is_string($_GET['r']) && $_GET['r'] !== '') {
        $ruta = $_GET['r'];
    } else {
        $ruta = parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/', PHP_URL_PATH);
        $ruta = is_string($ruta) ? rawurldecode($ruta) : '/';
        if (BASE_URL !== '' && strpos($ruta, BASE_URL) === 0) {
            $ruta = (string) substr($ruta, strlen(BASE_URL));
        }
    }

    $ruta = '/' . ltrim($ruta, '/');
    if ($ruta === '/index.php') {
        return '/';
    }
    return strlen($ruta) > 1 ? rtrim($ruta, '/') : $ruta;
}

function es_https()
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    // Hostings que terminan el TLS en un proxy y le pasan HTTP plano a PHP.
    return isset($_SERVER['HTTP_X_FORWARDED_PROTO'])
        && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https';
}

/**
 * Qué tiene de malo el formato_diio de config.php, o null si se puede usar.
 * La app de terreno también lo usa, y solo entiende la forma /patrón/banderas.
 */
function problema_formato_diio($formato)
{
    if ($formato === '') {
        return null;
    }
    if (@preg_match($formato, '') === false) {
        return 'El «formato_diio» de config.php no es una expresión regular válida. '
            . 'Corrígelo, o déjalo vacío para no revisar el formato del DIIO.';
    }
    if (preg_match('#^/.*/[imsu]*$#s', $formato) !== 1) {
        return 'El «formato_diio» de config.php tiene que ir entre barras, como \'/^\\d{9}$/\': '
            . 'la app de terreno no entiende otros delimitadores ni banderas.';
    }
    return null;
}

/** Lo que le falta al servidor para poder correr el sistema. Vacío = todo bien. */
function requisitos_pendientes()
{
    $pendientes = array();
    $bd = CONFIG_BD;

    if (PHP_VERSION_ID < 80100) {
        $pendientes[] = 'Se necesita PHP 8.1 o superior y el servidor tiene PHP ' . PHP_VERSION
            . '. En cPanel: «Select PHP Version» o «MultiPHP Manager».';
    }
    if (!extension_loaded('mbstring')) {
        $pendientes[] = 'Falta la extensión mbstring. En cPanel: «Select PHP Version» → pestaña Extensions → marcar mbstring.';
    }

    $problema_diio = problema_formato_diio(FORMATO_DIIO);
    if ($problema_diio !== null) {
        $pendientes[] = $problema_diio;
    }

    if ($bd['motor'] === 'sqlite') {
        if (!extension_loaded('pdo_sqlite')) {
            $pendientes[] = 'Falta la extensión pdo_sqlite. En cPanel: «Select PHP Version» → Extensions → marcar pdo_sqlite.';
        }
        $carpeta = dirname($bd['archivo']);
        if (is_dir($carpeta) ? !is_writable($carpeta) : !is_writable(dirname($carpeta))) {
            $pendientes[] = 'PHP no puede escribir en la carpeta de la base. En el Administrador de archivos: clic derecho → Change Permissions → 755.';
        }
    } elseif ($bd['motor'] === 'pgsql') {
        if (!extension_loaded('pdo_pgsql')) {
            $pendientes[] = 'Falta la extensión pdo_pgsql de PHP.';
        }
        if ($bd['host'] === '' || $bd['nombre'] === '' || $bd['usuario'] === '') {
            $pendientes[] = 'Faltan el servidor, el nombre o el usuario de PostgreSQL en config.php.';
        }
    } elseif ($bd['motor'] === 'mysql') {
        if (!extension_loaded('pdo_mysql')) {
            $pendientes[] = 'Falta la extensión pdo_mysql. En cPanel: «Select PHP Version» → Extensions → marcar pdo_mysql.';
        }
        if ($bd['nombre'] === '' || $bd['usuario'] === '' || strpos($bd['nombre'], 'TU_USUARIO') !== false) {
            $pendientes[] = 'Faltan los datos de la base MySQL. En cPanel, «Bases de datos MySQL»: crea una base y un usuario, '
                . 'agrega el usuario a la base con todos los privilegios, y completa nombre, usuario y clave en config.php.';
        }
    } else {
        $pendientes[] = 'Motor de base de datos desconocido. Usa mysql, sqlite o pgsql.';
    }

    return $pendientes;
}

/** Pantalla autónoma para cuando el sistema no puede arrancar. No depende de nada más. */
function mostrar_aviso_servidor(array $mensajes, $titulo = 'Falta configurar el servidor')
{
    if (!headers_sent()) {
        http_response_code(503);
        header('Content-Type: text/html; charset=utf-8');
    }
    echo '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8') . '</title></head>'
        . '<body style="margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;'
        . 'background:#0f2417;font-family:system-ui,sans-serif;color:#16201a">'
        . '<div style="background:#fff;border-radius:16px;padding:32px;max-width:560px;box-shadow:0 20px 60px rgba(0,0,0,.35)">'
        . '<h1 style="margin:0 0 6px;font-size:20px">' . htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8') . '</h1>'
        . '<p style="margin:0 0 18px;color:#5a6b60">Gestión ganadera requiere completar la configuración:</p><ul style="padding-left:20px;line-height:1.6">';
    foreach ($mensajes as $mensaje) {
        echo '<li style="margin-bottom:10px">' . htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8') . '</li>';
    }
    echo '</ul></div></body></html>';
}

/*
 * Un error no controlado no puede terminar en pantalla en blanco ni mostrar el
 * detalle técnico: se registra en el log del servidor y el usuario ve un aviso.
 * Las peticiones a la API reciben JSON, porque del otro lado hay una app y no
 * una persona leyendo HTML.
 */
set_exception_handler(function ($error) {
    error_log('[ganaderia] ' . $error);
    registrar_error_servidor('ERROR', get_class($error), $error->getMessage(), $error->getFile(), $error->getLine());
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, (string) $error . PHP_EOL);
        exit(1);
    }
    if (strpos(ruta_actual(), '/api/') === 0) {
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(array('error' => 'Error interno del servidor. Quedó registrado en el log.'));
        return;
    }
    mostrar_aviso_servidor(
        array('Ocurrió un error inesperado. El detalle quedó registrado en el log de errores del servidor.'),
        'Algo salió mal'
    );
});
