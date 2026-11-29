<?php
require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
require_once dirname(__FILE__) . '/../../../../core/php/authentification.php';
if (!isConnect() && !blink_camera::isOpenMediasAccess()) {
	header("Statut: 404 Page non trouvée");
	header('HTTP/1.0 404 Not Found');
	$_SERVER['REDIRECT_STATUS'] = 404;
	echo "<h1>404 Not found</h1>";
	echo "Page not found.";
	die();
}

$file = (string) init('file');
$pluginRoot = realpath(dirname(__FILE__) . '/../..');
$notFound = function () {
	header("Statut: 404 Page non trouvée");
	header('HTTP/1.0 404 Not Found');
	$_SERVER['REDIRECT_STATUS'] = 404;
	echo "<h1>404 Not found</h1>";
	echo "Page not found.";
	die();
};
// Résolution du chemin demandé : URL relative Jeedom (/plugins/blink_camera/...) ou chemin absolu.
$marker = '/plugins/blink_camera/';
if (strpos($file, "\0") !== false || $pluginRoot === false) {
	$notFound();
}
if (substr($file, 0, strlen($marker)) === $marker) {
	$candidate = $pluginRoot . '/' . substr($file, strlen($marker));
} elseif (substr($file, 0, 1) === '/') {
	$candidate = $file;
} else {
	$notFound();
}
// Canonicalisation (supprime ../ et liens symboliques) puis confinement au dossier du plugin.
$real = realpath($candidate);
if ($real === false || strpos($real, $pluginRoot . DIRECTORY_SEPARATOR) !== 0) {
	$notFound();
}
$file = $real;

//blink_camera::logdebug('blink_camera getResource.php '.$file);
$pathinfo = pathinfo($file);
$ext = strtolower($pathinfo['extension'] ?? '');
if (!in_array($ext, array('jpg', 'png', 'mp4'), true)) {
	$notFound();
}
if (file_exists($file)) {
	switch ($ext) {
		case 'png':
		$contentType = 'image/png';
		$md5 = init('md5');
		$etagFile = ($md5 == '') ? md5_file($file) : $md5;
		break;
		case 'jpg':
		$contentType = 'image/jpeg';
		$md5 = init('md5');
		$etagFile = ($md5 == '') ? md5_file($file) : $md5;
		break;
		case 'mp4':
		$contentType = 'video/mp4';
		$etagFile = md5_file($file);
		break;
		default:
		die();
	}
	header('Content-Type: ' . $contentType);
	$lastModified = filemtime($file);
	$ifModifiedSince = (isset($_SERVER['HTTP_IF_MODIFIED_SINCE']) ? $_SERVER['HTTP_IF_MODIFIED_SINCE'] : false);
	$etagHeader = (isset($_SERVER['HTTP_IF_NONE_MATCH']) ? trim($_SERVER['HTTP_IF_NONE_MATCH']) : false);
	header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $lastModified) . ' GMT');
	header('Etag: ' . $etagFile);
	header('Cache-Control: public');
	if ((isset($_SERVER['HTTP_IF_MODIFIED_SINCE']) && strtotime($_SERVER['HTTP_IF_MODIFIED_SINCE']) === $lastModified) || $etagHeader === $etagFile) {
		header('HTTP/1.1 304 Not Modified');
		exit;
	}
	echo file_get_contents($file);
	exit;
} else {
	header("Statut: 404 Page non trouvée");
	header('HTTP/1.0 404 Not Found');
	$_SERVER['REDIRECT_STATUS'] = 404;
	echo "<h1>404 Not found</h1>";
	echo "Page not found.";
	die();

}
