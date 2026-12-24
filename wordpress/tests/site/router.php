<?php
// Router voor de testserver. KM_MAP=/klus test WordPress in een submap.
$root = getenv('KM_WP') ?: __DIR__ . '/wp';
$map = getenv('KM_MAP') ?: '';
unset($_SERVER['PATH_INFO']); // zet alleen deze testserver; Apache doet dat bij WordPress niet
$path = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if ($map !== '' && $path !== $map && !str_starts_with($path, $map . '/')) { http_response_code(404); echo 'Buiten de site'; return; }
$binnen = substr($path, strlen($map)) ?: '/';
$f = $root . $binnen;
if ($binnen !== '/' && is_file($f) && substr($f, -4) !== '.php') return false;
if (is_dir($f) && is_file(rtrim($f, '/') . '/index.php') && $binnen !== '/') { $f = rtrim($f, '/') . '/index.php'; $binnen = rtrim($binnen, '/') . '/index.php'; }
if (is_file($f) && substr($f, -4) === '.php') { chdir(dirname($f)); $_SERVER['SCRIPT_FILENAME']=$f; $_SERVER['SCRIPT_NAME']=$map . $binnen; $_SERVER['PHP_SELF']=$map . $binnen; require $f; return; }
$_SERVER['SCRIPT_FILENAME'] = $root.'/index.php'; $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = $map . '/index.php'; chdir($root);
require $root . '/index.php';
