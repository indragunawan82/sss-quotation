<?php

// Local development router. Production must use public/index.php through Nginx.
$publicPath = __DIR__.'/public';
$uri = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/');
if ($uri !== '/' && is_file($publicPath.$uri)) {
    return false;
}
require $publicPath.'/index.php';
