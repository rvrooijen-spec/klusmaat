<?php
$root = getenv('KM_WP') ?: __DIR__ . '/wp';
$path = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$f = $root . $path;
if ($path !== '/' && is_file($f) && substr($f, -4) !== '.php') return false;
if (is_file($f) && substr($f, -4) === '.php') { chdir(dirname($f)); $_SERVER['SCRIPT_FILENAME']=$f; $_SERVER['SCRIPT_NAME']=$path; require $f; return; }
$_SERVER['SCRIPT_FILENAME'] = $root.'/index.php'; $_SERVER['SCRIPT_NAME'] = '/index.php'; chdir($root);
require $root . '/index.php';
