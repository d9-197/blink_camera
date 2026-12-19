<?php

/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Jeedom is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
 */
try {
	require_once __DIR__ . '/blink_camera.inc.php';
	include_file('core', 'authentification', 'php');
	// Téléchargement réservé aux administrateurs connectés.
	if (!isConnect('admin')) {
		throw new Exception(__('401 - Accès non autorisé', __FILE__));
	}
	unautorizedInDemo();
	$archivename = blink_camera::cleanSpecialCharacters(init('archive'));
	if ($archivename === '' || trim($archivename, '_') === '') {
		$archivename = 'archive';
	}
	$files = blink_camera::listFilesForDownload(init('pathfile'), init('filter'), init('from'), init('to'));
	if ($files === false) {
		throw new Exception(__('401 - Accès non autorisé', __FILE__));
	}
	blink_camera::logdebug('downloadFilesZip - ' . count($files) . ' file(s), archive: ' . $archivename);

	$zipPath = jeedom::getTmpFolder('downloads') . '/' . $archivename . '.zip';
	$zip = new ZipArchive();
	if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
		throw new Exception('Unable to create archive');
	}
	foreach ($files as $file) {
		$zip->addFile($file, basename($file));
	}
	$zip->close();

	header('Content-Type: application/octet-stream');
	header('Content-Disposition: attachment; filename="' . $archivename . '.zip"');
	header('X-Content-Type-Options: nosniff');
	readfile($zipPath);
	@unlink($zipPath);
	exit;
} catch (Exception $e) {
	echo displayException($e);
}
