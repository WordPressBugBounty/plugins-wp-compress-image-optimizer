<?php
/**
 * WP Compress — Instant Performance & Speed Optimization.
 * File: fixCss.php
 *
 * @package wp-compress-image-optimizer
 * @version 7.31.22
 */

global $zoneName, $cssUrlPath, $cssUrl, $zoneName, $cssPath, $dirName, $siteUrl, $contentRoot, $contentRel;

$debug = false;

function pathWalker($path, $find)
{
  $paths = explode('/', $path);
  $foldersUp = substr_count($find, '../');

  $array = array_splice($paths, 0, -$foldersUp);
  $array = implode('/', $array);

  return $array;
}

function fixCssRefuse()
{
  header_remove('Location');
  header('Cache-Control: private, no-store');
  http_response_code(403);
  die();
}

function fixCssUrl($url)
{
  return 'url("' . preg_replace_callback('/\\\\(?:\r\n|[\r\n\f]|[^\x00-\x1f\x7f])|["\x00-\x1f\x7f\\\\]/', function ($match) {
    $value = $match[0];
    return strlen($value) > 1 ? $value : sprintf('\\%X ', ord($value));
  }, $url) . '")';
}

function fixCssFrontController($root)
{
  $source = @file_get_contents($root . '/index.php', false, null, 0, 65536);
  if (!is_string($source) || !preg_match_all('~[\'"]/([^\'"/\\\\]+)/wp-blog-header\.php[\'"]~', $source, $found)) {
    return '';
  }

  return count(array_unique($found[1])) === 1 ? $found[1][0] : '';
}

function fixCssLocate()
{
  $roots = [dirname(__DIR__, 3)];
  $dir = __DIR__;
  for ($level = 0; $level < 8; $level++) {
    $parent = dirname($dir);
    if ($parent === $dir) {
      break;
    }
    $dir = $parent;
    $roots[] = $dir;
  }
  if (isset($_SERVER['DOCUMENT_ROOT']) && is_string($_SERVER['DOCUMENT_ROOT']) && $_SERVER['DOCUMENT_ROOT'] !== '') {
    $roots[] = rtrim($_SERVER['DOCUMENT_ROOT'], '/\\');
  }
  foreach (array_unique($roots) as $root) {
    if ($root === '' || !@is_dir($root)) {
      continue;
    }
    if (@is_file($root . '/wp-load.php')) {
      return [$root, $root . '/wp-load.php'];
    }
    if (!@is_file($root . '/wp-config.php') && !@is_file($root . '/index.php')) {
      continue;
    }
    $named = fixCssFrontController($root);
    if ($named !== '') {
      if (@is_file($root . '/' . $named . '/wp-load.php')) {
        return [$root, $root . '/' . $named . '/wp-load.php'];
      }
      continue;
    }
    $entries = @scandir($root);
    if (!is_array($entries)) {
      continue;
    }
    $cores = [];
    foreach ($entries as $entry) {
      if ($entry !== '.' && $entry !== '..' && @is_file($root . '/' . $entry . '/wp-load.php')) {
        $cores[] = $entry;
      }
    }
    if (count($cores) === 1) {
      return [$root, $root . '/' . $cores[0] . '/wp-load.php'];
    }
  }

  return null;
}

function fixCssHost($host)
{
  $host = strtolower((string) $host);

  return strpos($host, 'www.') === 0 ? substr($host, 4) : $host;
}

function fixCssRoots()
{
  global $dirName, $contentRoot;

  $roots = [];
  foreach ([$dirName, $contentRoot] as $candidate) {
    $real = is_string($candidate) && $candidate !== '' ? realpath($candidate) : false;
    if ($real !== false) {
      $roots[] = rtrim(str_replace('\\', '/', $real), '/');
    }
  }

  return $roots;
}

function fixCssMap($relative)
{
  global $dirName, $contentRoot, $contentRel;

  $relative = ltrim((string) $relative, '/');
  if ($contentRoot !== '' && $contentRel !== '' && strpos($relative . '/', $contentRel . '/') === 0) {
    return $contentRoot . substr($relative, strlen($contentRel));
  }

  return $dirName . '/' . $relative;
}

function fixCssStylesheet($path)
{
  $real = realpath($path);
  if ($real === false) {
    return '';
  }

  $real = str_replace('\\', '/', $real);
  foreach (fixCssRoots() as $root) {
    if (strpos($real, $root . '/') === 0 && substr($real, -4) === '.css' && is_file($real)) {
      return $real;
    }
  }

  return '';
}

function fixCssInsideRoot($path)
{
  global $dirName, $contentRoot;

  $path = str_replace('\\', '/', $path);
  $under = false;
  foreach ([$dirName, $contentRoot] as $candidate) {
    $root = rtrim(str_replace('\\', '/', (string) $candidate), '/');
    if ($root !== '' && fixCssNormal($path, $root) !== false) {
      $under = true;
      break;
    }
  }

  return $under;
}

function fixCssNormal($path, $root)
{
  $parts = [];
  foreach (explode('/', $path) as $part) {
    if ($part === '' || $part === '.') {
      continue;
    }

    if ($part === '..') {
      if (!$parts) {
        return false;
      }
      array_pop($parts);
      continue;
    }

    $parts[] = $part;
  }

  $normal = ($path !== '' && $path[0] === '/' ? '/' : '') . implode('/', $parts);

  return strpos($normal, $root . '/') === 0 ? $normal : false;
}

header('Cache-Control: private, no-store');


$rawCss = isset($_GET['css']) && is_string($_GET['css']) ? $_GET['css'] : '';
if ($rawCss === '') {
  die();
}

$forms = [$rawCss];
for ($level = 0; $level < 5; $level++) {
  $decoded = urldecode($forms[$level]);
  if ($decoded === $forms[$level]) {
    break;
  }
  $forms[] = $decoded;
}

foreach ($forms as $form) {
  if (in_array('..', preg_split('~[/?#&=;]+~', $form), true) || in_array('.', preg_split('~[/?#&=;]+~', $form), true) || preg_match('/[\x00-\x1f\x7f\\\\]/', $form)) {
    fixCssRefuse();
  }
}

$cssUrl = urldecode($rawCss);
$address = parse_url($cssUrl);
$scheme = strtolower($address['scheme'] ?? '');
if (!in_array($scheme, ['http', 'https'], true) || empty($address['host']) || isset($address['user']) || isset($address['pass'])) {
  fixCssRefuse();
}

$located = fixCssLocate();
if ($located === null) {
  fixCssRefuse();
}
$dirName = $located[0];
$contentRoot = '';
$contentRel = '';

$_SERVER['HTTP_DISABLEWPC'] = '1';
if (!defined('SHORTINIT')) {
  define('SHORTINIT', true);
}
if (!SHORTINIT) {
  fixCssRefuse();
}
require_once $located[1];
header_remove('Location');

if (!function_exists('get_option')) {
  fixCssRefuse();
}
if (defined('WP_CONTENT_DIR') && is_string(WP_CONTENT_DIR) && WP_CONTENT_DIR !== '' && defined('WP_CONTENT_URL') && is_string(WP_CONTENT_URL)) {
  $contentReal = realpath(WP_CONTENT_DIR);
  $contentPath = trim((string) parse_url(WP_CONTENT_URL, PHP_URL_PATH), '/');
  if ($contentReal !== false && $contentPath !== '' && strpos($contentPath, '..') === false) {
    $contentRoot = rtrim(str_replace('\\', '/', $contentReal), '/');
    $contentRel = $contentPath;
  }
}
$home = defined('WP_HOME') ? WP_HOME : get_option('home');
$site = defined('WP_SITEURL') ? WP_SITEURL : get_option('siteurl');
$siteUrl = '';
$defaultPort = $scheme === 'https' ? 443 : 80;
$port = $address['port'] ?? $defaultPort;
foreach ([$home, $site, defined('WP_CONTENT_URL') ? WP_CONTENT_URL : '', defined('WP_PLUGIN_URL') ? WP_PLUGIN_URL : ''] as $configuredUrl) {
  if (!is_string($configuredUrl)) {
    continue;
  }
  $configured = parse_url($configuredUrl);
  if (!in_array(strtolower($configured['scheme'] ?? ''), ['http', 'https'], true)
      || empty($configured['host']) || fixCssHost($address['host']) !== fixCssHost($configured['host'])
      || $port !== ($configured['port'] ?? $defaultPort)) {
    continue;
  }
  $siteUrl = $scheme . '://' . $address['host'] . (isset($address['port']) ? ':' . $port : '');
  break;
}
if ($siteUrl === '') {
  fixCssRefuse();
}

header('Cache-Control: private, no-store');


$zoneName = isset($_GET['zoneName']) && is_string($_GET['zoneName']) ? urldecode($_GET['zoneName']) : '';


$path = $address['path'] ?? '';


$extension = pathinfo($path, PATHINFO_EXTENSION);


if ($extension !== 'css') {
  header('Location: ' . $cssUrl, true, 302);
  die();
}


$cssFilename = basename($path);
$cssUrlPath = $siteUrl . substr($path, 0, strrpos($path, '/') + 1);

$cssPath = trim(dirname($path), '/');

$filePath = fixCssStylesheet(fixCssMap($cssPath . '/' . $cssFilename));

function replaceCSS($matches)
{
  global $zoneName, $cssUrlPath, $cssUrl, $zoneName, $cssPath, $dirName, $siteUrl;

  if (!empty($matches)) {
    $foundUrls = trim($matches[1]);

    if (strpos($foundUrls, 'data:') !== false) {
      return fixCssUrl($foundUrls);
    } else {

      $foundUrls = str_replace('("', '', $foundUrls);
      $foundUrls = str_replace("('", '', $foundUrls);
      $foundUrls = str_replace('")', '', $foundUrls);
      $foundUrls = str_replace("')", '', $foundUrls);

      
      $foundUrls = rtrim($foundUrls, ')');
      $foundUrls = ltrim($foundUrls, '(');
      $foundUrls = trim($foundUrls);

      
      if (strpos($foundUrls, '//') === 0 || strpos($foundUrls, 'http') === 0) {
        
        return fixCssUrl($foundUrls);
      } else {

        
        $foundUrls = rtrim($foundUrls, ')');
        $foundUrls = ltrim($foundUrls, '(');


        if (strpos($foundUrls, '../') !== false) {
          
          $removeRelative = str_replace('../', '', $foundUrls);

          
          $removedQueryVar = explode('?', $removeRelative);
          $removedQueryVar = $removedQueryVar[0];

          
          $walker = pathWalker($cssPath, $foundUrls);

          
          $walker .= '/' . $removedQueryVar;


          
          if (fixCssInsideRoot(fixCssMap($walker)) && file_exists(fixCssMap($walker))) {
            return fixCssUrl($siteUrl . '/' . $walker);
          }
        } elseif (strpos($foundUrls, './') !== false) {

          
          $foundUrls = ltrim($foundUrls, '(');
          $foundUrls = rtrim($foundUrls, ')');

          
          $removeRelative = str_replace('./', '', $foundUrls);

          
          return fixCssUrl($cssUrlPath . $removeRelative);
        } elseif (strpos($foundUrls, '/wp-content') !== false && strpos($foundUrls, '/wp-content') == 0) {

          $foundUrls = str_replace('("', '', $foundUrls);
          $foundUrls = str_replace("('", '', $foundUrls);
          $foundUrls = str_replace('")', '', $foundUrls);
          $foundUrls = str_replace("')", '', $foundUrls);
          return fixCssUrl($siteUrl . $foundUrls);
        } else {

          return fixCssUrl($cssUrlPath . $foundUrls);
        }
      }
    }
  }
}


if (file_exists($filePath)) {
  $fileContents = file_get_contents($filePath);

  if (!empty($fileContents)) {
    
    $re = '/url(\(((?:[^()]+|(?1))+)\))/m';
    $fileContents = preg_replace_callback($re, 'replaceCSS', $fileContents);

    $ts = gmdate("D, d M Y H:i:s") . " GMT";
    header("Last-Modified: $ts");
    header('Content-Type:text/css');
    $fileContents = trim($fileContents);
    
    echo $fileContents;
    die();
  }
}

header('Location: ' . $cssUrl, true, 302);
die();
