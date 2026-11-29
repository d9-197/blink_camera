<?php

try {
    require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
    require_once dirname(__FILE__) . '/../class/blink_camera.class.php';
    include_file('core', 'authentification', 'php');

    if (!isConnect('admin')) {
        throw new Exception(__('401 - Accès non autorisé', __FILE__));
    }
    ajax::init();

    blink_camera::logdebug('AJAX : action='.init('action'));

    // Équipement du plugin désigné par "ideq" (refuse les équipements d'un autre plugin).
    $requireCam = function () {
        $id = (string) init('ideq');
        if ($id === '' || !ctype_digit($id)) {
            throw new Exception(__('Équipement introuvable', __FILE__));
        }
        $cam = blink_camera::byId($id);
        if (!is_object($cam) || $cam->getEqType_name() !== 'blink_camera') {
            throw new Exception(__('Équipement introuvable', __FILE__));
        }
        return $cam;
    };
    // Adresse e-mail de compte Blink valide.
    $requireEmail = function () {
        $email = trim((string) init('email'));
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception(__('Adresse e-mail invalide', __FILE__));
        }
        return $email;
    };

    if (init('action') == 'removeRecord') { 
        $file = init('file');
        $dir = init('dir');
        $idEquipment = $requireCam()->getId();
        $filepath = blink_camera::resolveMediaPath($dir.'/'.$file);
        if ($filepath === false) {
            throw new Exception(__('Fichier introuvable', __FILE__));
        }
        // Suppression cloud d'abord : elle a besoin du fichier local pour retrouver l'identifiant du média.
        if (!blink_camera::endsWith($file, "*") && !str_starts_with($file, blink_camera::PREFIX_THUMBNAIL)) {
            blink_camera::deleteMediaCloud($filepath,$idEquipment);
        }
        blink_camera::deleteMedia($filepath);
        ajax::success();
    }

    if (init('action') == 'getConfig') {
        $config = blink_camera::getAccountConfigDatas(false,false);
		if ($config===null) {
			throw new Exception(__('Unable to load Blink Camera configuration.', __FILE__));
        }

        $return=json_encode($config);
		ajax::success($return);
    }

    if (init('action') == 'getEmails') {
        $config = blink_camera::getConfigBlinkAccountsList();
		if ($config===null) {
			throw new Exception(__('Unable to load Blink Camera configuration.', __FILE__));
        }
        $return=json_encode($config);
		ajax::success($return);
    }
    if (init('action') == 'getNetworks') {
        $config = blink_camera::getAccountConfigDatas(false,false);
        if ($config===null) {
            throw new Exception(__('Unable to load Blink Camera configuration.', __FILE__));
        }
        $return=json_encode(array());
        foreach ($config as $emails) {
            foreach ($emails as $email) {
                if ($email['email']===init('email')) {
                    $return=json_encode($email['networks']);
                }
            }
        }
        ajax::success($return);
    }
    if (init('action') == 'getCameras') {
        $config = blink_camera::getAccountConfigDatas(false,false);
        if ($config===null) {
            throw new Exception(__('Unable to load Blink Camera configuration.', __FILE__));
        }
        $return=json_encode(array());
        foreach ($config as $emails) {
            foreach ($emails as $email) {
                foreach ($email['networks'] as $network) {
                    if ($network['network_id']===init('netid')) {
                        $return=json_encode($network['camera']);
                    }
                }
            }
        }
        ajax::success($return);
    }

    if (init('action') == 'getEmail') {
        $cam=$requireCam();
        $config = $cam->getConfiguration('email');
		/*if ($config==null) {
			throw new Exception(__('Unable to load Blink Camera configuration.', __FILE__));
        }*/
        $return=json_encode($config);
		ajax::success($return);
    }
    if (init('action') == 'setEmail') {
        $cam=$requireCam();
        $newEmail=trim((string) init('email'));
        if ($newEmail!=="") {
            $newEmail=$requireEmail();
            $cam->setConfiguration('email',$newEmail);
            $cam->save();
        }
        $json='{"status":"true"}';
        $return=json_encode($json);
		ajax::success($return);
    }
    if (init('action') == 'getNetwork') {
        $cam=$requireCam();
        $config=json_encode(array('network_id'=>(string)$cam->getConfiguration('network_id'),'network_name'=>(string)$cam->getConfiguration('network_name')));
		/*if ($config==null) {
			throw new Exception(__('Unable to load Blink Camera configuration.', __FILE__));
        }*/
		ajax::success($config);
    }
    if (init('action') == 'setNetwork') {
        $cam=$requireCam();
        $newNetId=init('netid');
        $newNetName=init('netname');
        if ($newNetId!="" && $newNetName!="") {
            $cam->setConfiguration('network_id',$newNetId);
            $cam->setConfiguration('network_name',$newNetName);
            $cam->save();
        }
        blink_camera::logdebug('blink_camera.ajax - setNetwork: '.$cam->getConfiguration('network_id').' - '.$cam->getConfiguration('network_name'));
        $json='{"status":"true"}';
        $return=json_encode($json);
		ajax::success($return);
    }
    if (init('action') == 'getCamera') {
        $cam=$requireCam();
        $config=json_encode(array('device_id'=>(string)$cam->getConfiguration('camera_id'),'device_name'=>(string)$cam->getConfiguration('camera_name')));
		/*if ($config==null) {
			throw new Exception(__('Unable to load Blink Camera configuration.', __FILE__));
        }*/
		ajax::success($config);
    }
    if (init('action') == 'setCamera') {
        $cam=$requireCam();
        $newDevId=init('devid');
        $newDevName=init('devname');
        if ($newDevId!="" && $newDevName!="") {
            $cam->setConfiguration('camera_id',$newDevId);
            $cam->setConfiguration('camera_name',$newDevName);
            $cam->save();
        }
        blink_camera::logdebug('blink_camera.ajax - setCamera: '.$cam->getConfiguration('camera_id').' - '.$cam->getConfiguration('camera_name'));
        $json='{"status":"true"}';
        $return=json_encode($json);
		ajax::success($return);
    }
    if (init('action') == 'update_cfg_account') {
        $email=$requireEmail();
        $key=(string) init('key');
        // Seules ces clés sont modifiables depuis l'interface (jamais le jeton, la région, etc.)
        if (!in_array($key, array('pwd', 'new', 'verif'), true)) {
            throw new Exception(__('Paramètre non autorisé', __FILE__));
        }
        $value=(string) init('value');
        if ($key=='pwd') {
            if ($value==='') {
                // Champ laissé vide : on conserve le mot de passe enregistré (il n'est jamais renvoyé au navigateur)
                ajax::success(json_encode('{"status":"true"}'));
            }
            $value= utils::encrypt($value);
        }
        blink_camera::logdebug('blink_camera.ajax - update_cfg_account: '.$email.' key='.$key);
        blink_camera::setConfigBlinkAccount($email,$key,$value);
        $json='{"status":"true"}';
        $return=json_encode($json);
		ajax::success($return);
    }
    if (init('action') == 'remove_cfg_account') {
        $email=$requireEmail();
        blink_camera::logdebug('blink_camera.ajax - remove_cfg_account: '.$email);
        blink_camera::delConfigBlinkAccount($email);
        $json='{"status":"true"}';
        $return=json_encode($json);
		ajax::success($return);
    }
    if (init('action') == 'reinit_cfg_account') {
        blink_camera::logdebug('blink_camera.ajax - reinit_cfg_account');
        blink_camera::delAllConfigBlinkAccounts();
        $json='{"status":"true"}';
        $return=json_encode($json);
		ajax::success($return);
    }
    if (init('action') == 'test_blink') {
        $email=$requireEmail();
        $status = blink_camera::getToken($email,false);
        blink_camera::logdebug('blink_camera.ajax - test_blink: '.$email.' status:'.var_export($status, true));
        $json='{"token":"false"}';
        if ($status===true) {
            $json='{"token":"true"}';
            if ($need_pin_verification=blink_camera::getConfigBlinkAccount($email,"verif")==="false") {
                $json='{"token":"verif"}';
            }
        } else {
            if (blink_camera::getConfigBlinkAccount($email,'limitLogin')==="true") {
                $json='{"token":"limit"}';
            }

        }
        blink_camera::logdebug("blink_camera.ajax - test_blink : ".$json);
        $return=json_encode($json);
		ajax::success($return);
    }
    if (init('action') == 'reinitConfig') {
        $status = blink_camera::getToken($requireEmail(),false);
        $json='{"reinit":"KO"}';
        config::save('token', '', 'blink_camera');
        config::save('account', '', 'blink_camera');
        config::save('region', '', 'blink_camera');
        config::save('client', '', 'blink_camera');
        config::save('verif', '', 'blink_camera');
        blink_camera::logdebug("reinit config");
        $json='{"reinit":"OK"}';
        $return=json_encode($json);
		ajax::success($return);
    }
    
    if (init('action') == 'verifyPinCode') {
            $pin = trim((string) init('pin'));
            if (!preg_match('/^[0-9]{4,10}$/', $pin)) {
                throw new Exception(__('Code PIN invalide', __FILE__));
            }
            $email=$requireEmail();
            $status= blink_camera::queryPostPinVerify($pin,$email);
            blink_camera::logdebug("blink_camera.ajax - verifyPinCode : ".print_r(array('status' => $status),true));
            ajax::success(json_encode(array('status' => $status)));
    }

    if (init('action') == 'getEquipmentInfo') {
        $cam = $requireCam();
        $email = $cam->getConfiguration('email');
        $info = array(
            'name'           => $cam->getName(),
            'eqlogic_id'     => $cam->getId(),
            'camera_type'    => $cam->getConfiguration('camera_type'),
            'camera_type_h'  => $cam->getBlinkHumanDeviceType(),
            'storage'        => $cam->getConfiguration('storage'),
            'sync_id'        => $cam->getConfiguration('sync_id'),
            'network_id'     => $cam->getConfiguration('network_id'),
            'network_name'   => $cam->getConfiguration('network_name'),
            'camera_id'      => $cam->getConfiguration('camera_id'),
            'camera_name'    => $cam->getConfiguration('camera_name'),
            'email'          => $email,
            'account_id'     => '',
            'region'         => '',
            'is_connected'   => false,
        );
        if ($email !== '' && $email !== null) {
            $info['account_id']   = (string) blink_camera::getConfigBlinkAccount($email, 'accountId');
            $info['region']       = (string) blink_camera::getConfigBlinkAccount($email, 'region');
            $info['is_connected'] = (bool) blink_camera::isConnected($email);
        }
        // Snapshot of the main info commands (read-only diagnostic).
        foreach (array('last_event','last_motion_event','battery','wifi_strength','temperature','arm_status_camera','arm_status','model','source_last_event') as $logical) {
            $cmd = $cam->getCmd(null, $logical);
            $info['cmd_' . $logical] = is_object($cmd) ? (string) $cmd->execCmd() : '';
        }
        ajax::success(json_encode($info));
    }

    if (init('action') == 'getWebhookInfo') {
        ajax::success(json_encode(array(
            'url'   => blink_camera::getWebhookUrl(),
            'token' => blink_camera::getWebhookToken(),
        )));
    }
    if (init('action') == 'regenerateWebhookToken') {
        blink_camera::regenerateWebhookToken();
        ajax::success(json_encode(array(
            'url'   => blink_camera::getWebhookUrl(),
            'token' => blink_camera::getWebhookToken(),
        )));
    }


    throw new Exception(__('Aucune méthode correspondante à : ', __FILE__) . init('action'));
    /*     * *********Catch exeption*************** */
} catch (Exception $e) {
    ajax::error(displayException($e), $e->getCode());
}
?>