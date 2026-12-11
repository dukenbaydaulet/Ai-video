<?php

// PHP кірістірілген сервері үшін router: бар файлдарды тікелей береді, қалғанын Laravel-ге жібереді.
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '');
$public = dirname(__DIR__).'/public';

if ($uri !== '/' && is_file($public.$uri)) {
    return false;
}

require_once $public.'/index.php';
