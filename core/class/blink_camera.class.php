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

/* * ***************************Includes********************************* */
require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
require_once dirname(__FILE__) .'/../../vendor/autoload.php';
require_once dirname(__FILE__) .'/BlinkOAuthTrait.php';
//include dirname(__FILE__) .'/blink_const.php';

use GuzzleHttp\Client;
use GuzzleHttp\Exception\TransferException;
//use GuzzleHttp\Exception\BadResponseException;
use GuzzleHttp\Psr7;
use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\Cookie\SetCookie;

class blink_camera extends eqLogic
{
    use BlinkOAuthTrait;
    // Legacy constants (kept for reference)
    const BLINK_URL_LOGIN="/api/v5/account/login";
    const BLINK_DEFAULT_USER_AGENT="Mozilla/5.0 (Linux ; Android 14) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.6099.193 Mobile Safari/537.36";
    const BLINK_CLIENT_NAME="Jeedom";
    const BLINK_DEVICE_IDENTIFIER="Jeedom";
    // OAuth 2.0 PKCE constants (Blink migrated to this flow in late 2025)
    const OAUTH_AUTHORIZE_URL  = "https://api.oauth.blink.com/oauth/v2/authorize";
    const OAUTH_SIGNIN_URL     = "https://api.oauth.blink.com/oauth/v2/signin";
    const OAUTH_2FA_URL        = "https://api.oauth.blink.com/oauth/v2/2fa/verify";
    const OAUTH_TOKEN_URL      = "https://api.oauth.blink.com/oauth/token";
    const OAUTH_CLIENT_ID      = "ios";
    const OAUTH_REDIRECT_URI   = "immedia-blink://applinks.blink.com/signin/callback";
    const OAUTH_SCOPE          = "client";
    const OAUTH_USER_AGENT     = "Mozilla/5.0 (iPhone; CPU iPhone OS 18_7 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148";
    const OAUTH_TOKEN_UA       = "Blink/2511191620 CFNetwork/3860.200.71 Darwin/25.1.0";
    const TIER_ENDPOINT        = "https://rest-prod.immedia-semi.com/api/v1/users/tier_info";
    // Minimum delay before re-issuing a brand-new signin (and thus a brand-new 2FA email) while
    // a verification is already pending for this account. Blink emails a fresh code on every
    // /oauth/v2/signin call, so retrying too fast invalidates the code the user is holding and
    // eventually trips Blink's own "2fa_rate_limit_exceeded" 429 lockout (600s cooldown).
    const OAUTH_PENDING_TTL    = 300;
    // Consecutive transient refresh failures (network/DNS/5xx/429) tolerated before giving up on the
    // stored session and falling back to a full OAuth flow (cron is hourly: 24 ~ one day of outage).
    const OAUTH_MAX_TRANSIENT_FAILURES = 24;
    /*     * *************************Attributs****************************** */
    const FORMAT_DATETIME="Y-m-d\TH:i:sT" ;
    const FORMAT_DATETIME_OUT="Y-m-d_His" ;
    const FORMAT_DATETIME_OUT_FR="d/m/Y H:i:s" ;
    const FORMAT_DATE_OUT="Y-m-d" ;
    const FORMAT_DATE_OUT_FR="d/m/Y" ;
    const ERROR_IMG="/plugins/blink_camera/img/error.png";
    const NO_EVENT_IMG="/plugins/blink_camera/img/no_event.png";
    const GET_RESOURCE="/plugins/blink_camera/core/php/getResource.php?file=";
    const PREFIX_THUMBNAIL="thumbnail";    
    const ATTENTE_MAXI_DEFAUT=2;
    public static $_widgetPossibility = array('custom' => array(
        'visibility' => true,
        'displayName' => true,
        'displayObjectName' => true,
        'optionalParameters' => true,
        'background-color' => true,
        'text-color' => true,
        'border' => true,
        'border-radius' => true,
        'layout' => true
    ));

    public static function logDebugBlinkAPIRequest($message) {
        config::save('log::level::blink_camera_api', config::byKey('log::level::blink_camera'));
        //log::add('blink_camera_api','debug',$message);
        return;
    }
    public static function logDebugBlinkAPIResponse($message) {
        config::save('log::level::blink_camera_api', config::byKey('log::level::blink_camera'));
        //log::add('blink_camera_api','debug',$message);
        return;
    }
    private static function logDebugBlinkResponse($message) {
        if (log::getLogLevel('blink_camera')==100) {
            //message::add('Blink Camera',__('APImessage', __FILE__). __($message, __FILE__));
        }
        self::logdebug(__('APImessage', __FILE__). __($message, __FILE__));
    }
    public static function cleanSpecialCharacters($string, $replacement='_') {
        $string = str_replace(' ', '-', $string); // Replaces all spaces with hyphens.
        return preg_replace('/[^A-Za-z0-9]/', $replacement, $string); // Removes special chars.
     }
    /**
     * Masque les secrets et données personnelles avant écriture dans le log : jetons, mots de passe,
     * code PIN, en-têtes Authorization, numéros de série / MAC / IP, adresses e-mail (partiellement).
     */
    public static function redactForLog($message) {
        if (!is_string($message) || $message === '') { return $message; }
        $secretKeys = 'token|access_token|refresh_token|id_token|pwd|pwd_prev|password|pin|code_verifier|csrf|csrf_token|authorization|apikey|api_key|secret|sealed_secret|webhook_token';
        // print_r : [key] => value
        $message = preg_replace('/(\[(?:' . $secretKeys . ')\]\s*=>\s*)[^\r\n]+/i', '$1***', $message);
        $message = preg_replace('/(\[(?:serial|mac|ip_address)\]\s*=>\s*)([^\r\n\s]{2})[^\r\n]*/i', '$1$2***', $message);
        // JSON : "key":"value"
        $message = preg_replace('/("(?:' . $secretKeys . ')"\s*:\s*")[^"]*(")/i', '$1***$2', $message);
        // key=value (URL, texte)
        $message = preg_replace('/\b(' . $secretKeys . ')=[^\s&,;"\']+/i', '$1=***', $message);
        // En-tête Bearer
        $message = preg_replace('/(Bearer\s+)[A-Za-z0-9._~+\/=-]{8,}/i', '$1***', $message);
        // Adresses e-mail : on garde le premier caractère et le domaine
        $message = preg_replace('/([A-Za-z0-9._%+-])[A-Za-z0-9._%+-]*@([A-Za-z0-9.-]+\.[A-Za-z]{2,})/', '$1***@$2', $message);
        return $message;
    }

    public static function logdebug($message) {
        log::add('blink_camera','debug',self::redactForLog($message));
        return;
    }

    public static function loginfo($message) {
        log::add('blink_camera','info',self::redactForLog($message));
    }

    public static function logerror($message) {
        log::add('blink_camera','error',self::redactForLog($message));
    }

    public static function logwarn($message) {
        log::add('blink_camera','warning',self::redactForLog($message));
    }
    public static function searchForFile($fileToSearchFor){
        foreach (glob($fileToSearchFor) as $filesFound) {
            return $filesFound;
        }
        return false;
    }

    // -------------------------------------------------------------------------
    // OAuth 2.0 PKCE helpers and flow steps are provided by BlinkOAuthTrait.
    // See core/class/BlinkOAuthTrait.php
    // -------------------------------------------------------------------------
    // -------------------------------------------------------------------------

    private static function cronRefresh($cron_interval,$_eqLogic_id = null)
    {
        self::logdebug('cronRefresh: '.$cron_interval);
        if ($_eqLogic_id == null) {
            $eqLogics = self::byType('blink_camera', true);
        } else {
            $eqLogics = array(self::byId($_eqLogic_id));
        }
        foreach ($eqLogics as $cam) {
            $email=$cam->getConfiguration("email");
            if (self::isConnected($email)) {
                if ($cam->getIsEnable() == 1) {
                    $cam->refreshCameraInfos();
                    $cam->getLastEventDate();
                }
            }
        }
    }
    public static function cron($_eqLogic_id = null)
    {
        if (config::byKey('blink_scan_interval', 'blink_camera','')=='') {
            config::save('blink_scan_interval','1m');
        }
        if (config::byKey('blink_scan_interval', 'blink_camera')=='1m') {
            blink_camera::cronRefresh('1m',$_eqLogic_id);
        }
    }
    public static function cron5($_eqLogic_id = null)
    {
        if (config::byKey('blink_scan_interval', 'blink_camera')=='5m') {
            blink_camera::cronRefresh('5m',$_eqLogic_id);
        }
    }
    public static function cron10($_eqLogic_id = null)
    {
        if (config::byKey('blink_scan_interval', 'blink_camera')=='10m') {
            blink_camera::cronRefresh('10m',$_eqLogic_id);
        }
    }
    public static function cron15($_eqLogic_id = null)
    {
        if (config::byKey('blink_scan_interval', 'blink_camera')=='15m') {
            blink_camera::cronRefresh('15m',$_eqLogic_id);
        }
    }
    public static function cron30($_eqLogic_id = null)
    {
        if (config::byKey('blink_scan_interval', 'blink_camera')=='30m') {
            blink_camera::cronRefresh('30m',$_eqLogic_id);
        }
    }
    public static function cronHourly($_eqLogic_id = null)
    {
        if ($_eqLogic_id == null) {
            $eqLogics = self::byType('blink_camera', true);
        } else {
            $eqLogics = array(self::byId($_eqLogic_id));
        }
        $emailFound=array();
        foreach ($eqLogics as $cam) {
            $email=$cam->getConfiguration("email");
            $emailFound=blink_camera::addIfNotAlreadyIn($emailFound,$email);
            if (self::isConnected($email)) {
                if ($cam->getIsEnable() == 1) {
                    if (config::byKey('blink_scan_interval', 'blink_camera')=='1h') {
                        self::logdebug('cronRefresh: 1h');
                        $cam->refreshCameraInfos();
                        $cam->getLastEventDate();
                    }
                    $cam->forceCleanup(true);
               }
            }
        }
        foreach($emailFound as $email) {
            self::logdebug('cronHourly refresh token for email: '.$email);
            blink_camera::getToken($email);
        }
    }
    public static function cronDaily($_eqLogic_id = null)
    {
        if (config::byKey('blink_scan_interval', 'blink_camera')=='1d') {
            blink_camera::cronRefresh('1d',$_eqLogic_id);
        }
    }
    
    private static function startwith(string $text,string $criteria) {
        return substr( $text, 0, strlen($criteria)) === $criteria;
    }
    public static function isOpenMediasAccess() {
        return !config::byKey('medias_security', 'blink_camera');
    }
    public static function initNewConfigAccount() {
        $email=config::byKey('param1', 'blink_camera');
        self::logdebug('initNewConfigAccount '.$email);
        config::remove('configBlinkAccounts','blink_camera');
        //config::save('configBlinkAccounts','-','blink_camera');
        self::setConfigBlinkAccount($email,'pwd',utils::encrypt(config::byKey('param2', 'blink_camera')));
        //self::setConfigBlinkAccount($email,'pwd',config::byKey('param2', 'blink_camera'));
        self::setConfigBlinkAccount($email,'accountId',config::byKey('account', 'blink_camera'));
        self::setConfigBlinkAccount($email,'token',config::byKey('token', 'blink_camera'));
        self::setConfigBlinkAccount($email,'client',config::byKey('client', 'blink_camera'));
        self::setConfigBlinkAccount($email,'region',config::byKey('region', 'blink_camera'));
        self::setConfigBlinkAccount($email,'uniqId',config::byKey('unique_id', 'blink_camera'));
        self::setConfigBlinkAccount($email,'notificationKey',config::byKey('notification_key', 'blink_camera'));
        self::setConfigBlinkAccount($email,'limitLogin',config::byKey('limit_login', 'blink_camera'));
        self::setConfigBlinkAccount($email,'verif',config::byKey('verif', 'blink_camera'));
        
    }
    private static function addIfNotAlreadyIn($tableau, $element)
    {
      if (! in_array ($element, $tableau) )
      {
      $tableau[] = $element;
      }
       return $tableau;
    }
    public static function getConfigBlinkAccount(string $email, string $key) {
        $accounts=config::byKey('configBlinkAccounts','blink_camera');
        foreach($accounts as $account) {
            if ($account['email'] == $email) {
                //self::logdebug('getConfigBlinkAccount('.$email.') '.$key.': '. $account[$key]);
                return $account[$key];
            }
        }
    }
    public static function getConfigBlinkAccountAll(string $email) {
        $accounts=config::byKey('configBlinkAccounts','blink_camera');
        foreach($accounts as $account) {
            if ($account['email'] == $email) {
                return $account;
            }
        }
    }
    public static function getConfigBlinkAccountsList() {
        $accounts=config::byKey('configBlinkAccounts','blink_camera');
        $listAccounts=array();
        foreach($accounts as $account) {
            if ($account['email'] && $account['email']!="") {
                $listAccounts[]=$account['email'];
            }
        }
        return $listAccounts;
    }

    public static function setConfigBlinkAccount(string $email, string $key,string $value) {
        if ($email && $email !="") {
            $accounts=config::byKey('configBlinkAccounts','blink_camera');
            //self::logdebug('setConfigBlinkAccount ('.$email.') '.$key.':'.$value);
            $accountIndex=0;
            $updated=false;
            foreach($accounts as $account) {
                if ($account['email'] == $email) {
    //                self::logdebug('setConfigBlinkAccount account found: '. print_r($account,true));
                    if ($key !="new") {
                        $account[$key]=$value;
                    }
                    $account["modification_date"]=self::getDatetimeLocaleJeedom(date_format(date_create("now"), self::FORMAT_DATETIME_OUT));
                    $updated=true;
                }
                $accountsObj[]=$account;
                $accountIndex++;
            } 
            if ($updated==false) {
                self::logdebug('setConfigBlinkAccount ('.$email.') new account');
                $newAccount=array();
                $newAccount['email']=$email;
                $newAccount["modification_date"]=self::getDatetimeLocaleJeedom(date_format(date_create("now"), self::FORMAT_DATETIME_OUT));
                $newAccount[$key]=$value;
                $accountsObj[]=$newAccount;
            }
            config::save('configBlinkAccounts',json_encode($accountsObj),'blink_camera');
            return true;
        } 
        return false;
    }
    public static function delConfigBlinkAccount(string $email) {
        $accounts=config::byKey('configBlinkAccounts','blink_camera');
        if (!is_array($accounts)) {
            return true;
        }
        $kept=array();
        $updated=false;
        foreach($accounts as $account) {
            // On retire le compte demandé ainsi que les entrées vides laissées par d'anciennes suppressions
            if (!is_array($account) || !isset($account['email'])) {
                $updated=true;
                continue;
            }
            if ($account['email'] == $email) {
                $updated=true;
                continue;
            }
            $kept[]=$account;
        }
        if ($updated==true) {
            config::save('configBlinkAccounts',json_encode($kept),'blink_camera');
        }
        return true;
    }
    public static function delAllConfigBlinkAccounts() {
        config::remove('configBlinkAccounts','blink_camera');
    }

    // -------------------------------------------------------------------------
    // Centralized authenticated REST API call wrapper.
    //
    // Handles:
    //  - 401 -> automatic OAuth refresh_token + retry once
    //  - 429 -> respect Retry-After (capped) + retry once
    //  - 5xx -> linear backoff + retry once
    //  - logging, locking, error swallowing consistent across callers
    //
    // $opts is a Guzzle request options array (headers, json, query, ...).
    // Returns ['status'=>int, 'body'=>?array, 'raw'=>?string, 'error'=>?string].
    // -------------------------------------------------------------------------
    private static function tryRefreshToken(string $email): bool {
        $refreshToken = self::getConfigBlinkAccount($email, 'refresh_token');
        $hardwareId   = self::getConfigBlinkAccount($email, 'oauth_hardware_id');
        if (!$refreshToken || !$hardwareId) {
            self::logdebug('tryRefreshToken('.$email.'): missing refresh_token or hardware_id');
            return false;
        }
        $res    = self::oauthRefreshAccessToken($refreshToken, $hardwareId);
        $tokens = $res['tokens'];
        if (!$tokens || empty($tokens['access_token'])) {
            self::logdebug('tryRefreshToken('.$email.'): refresh failed'.($res['transient'] ? ' (transient)' : ''));
            return false;
        }
        self::setConfigBlinkAccount($email, 'token', $tokens['access_token']);
        if (!empty($tokens['refresh_token'])) {
            self::setConfigBlinkAccount($email, 'refresh_token', $tokens['refresh_token']);
        }
        self::logdebug('tryRefreshToken('.$email.'): success');
        return true;
    }

    /**
     * URL de base de l'API REST Blink pour une région (tier) donnée.
     * On utilise rest-<region>.immedia-semi.com (un seul niveau sous immedia-semi.com) : il est
     * couvert par le certificat générique *.immedia-semi.com, la vérification TLS y fonctionne.
     * L'ancienne forme rest.<region>.immedia-semi.com (deux niveaux) n'est pas couverte par ce
     * certificat (erreur cURL 60) et imposait de désactiver la vérification.
     */
    public static function restBaseUri(string $region): string {
        return 'https://rest-'.$region.'.immedia-semi.com';
    }

    /**
     * Ancienne URL de base rest.<region>.immedia-semi.com. Son certificat ne couvre pas ce nom
     * (cURL 60) : n'est utilisée qu'en dernier recours par getCameraInfo(), sans vérification TLS
     * (choix d'Alain, 24/12/2026). Ne pas l'utiliser ailleurs.
     */
    public static function legacyRestBaseUri(string $region): string {
        return 'https://rest.'.$region.'.immedia-semi.com';
    }

    public static function apiCall(string $email, string $method, string $url, array $opts = [], string $lockId = 'apiCall', bool $legacyHost = false) {
        $maxRetries = 1;
        $attempt    = 0;
        $lastResult = ['status' => 0, 'body' => null, 'raw' => null, 'error' => null];
        $refreshed  = false;
        while ($attempt <= $maxRetries) {
            $attempt++;
            $token  = self::getConfigBlinkAccount($email, 'token');
            $region = self::getConfigBlinkAccount($email, 'region');
            $accId  = self::getConfigBlinkAccount($email, 'accountId');
            if ($token === '' || $region === '' || $accId === '') {
                self::logdebug('apiCall('.$email.'): missing token/region/account, abort');
                return ['status' => 0, 'body' => null, 'raw' => null, 'error' => 'unauthenticated'];
            }
            $baseuri = $legacyHost ? self::legacyRestBaseUri($region) : self::restBaseUri($region);
            $fullUrl = $baseuri.'/'.ltrim($url, '/');
            if ($legacyHost) {
                // Vérification TLS désactivée pour ce seul appel (certificat ne couvrant pas l'hôte).
                $opts['verify'] = false;
            }
            $reqOpts = array_replace_recursive([
                'http_errors' => false,
                'headers'     => [
                    'Authorization' => 'Bearer '.$token,
                    'User-Agent'    => self::BLINK_DEFAULT_USER_AGENT,
                    'Accept'        => '*/*',
                ],
            ], $opts);
            $lock = self::checkAndGetLock($lockId);
            self::logDebugBlinkAPIRequest('CALL['.$lockId.' '.$method.' attempt='.$attempt.']: '.$fullUrl);
            try {
                $client = new GuzzleHttp\Client(['base_uri' => $baseuri]);
                $r = $client->request($method, $fullUrl, $reqOpts);
                self::releaseLock($lock);
            } catch (Exception $e) {
                self::releaseLock($lock);
                self::logdebug('apiCall transport error: '.$e->getMessage());
                $lastResult = ['status' => 0, 'body' => null, 'raw' => null, 'error' => $e->getMessage()];
                if ($attempt <= $maxRetries) { usleep(500000); continue; }
                return $lastResult;
            }
            $status = $r->getStatusCode();
            $raw    = (string)$r->getBody();
            $body   = json_decode($raw, true);
            self::logDebugBlinkAPIResponse('STATUS='.$status.' '.substr($raw, 0, 500));
            $lastResult = ['status' => $status, 'body' => $body, 'raw' => $raw, 'error' => null];

            if ($status === 401 && !$refreshed) {
                self::logdebug('apiCall: 401 received, attempting refresh_token');
                $refreshed = true;
                if (self::tryRefreshToken($email)) { continue; }
                return $lastResult;
            }
            if ($status === 429 && $attempt <= $maxRetries) {
                $retryAfter = (int)$r->getHeaderLine('Retry-After');
                $wait       = max(1, min($retryAfter ?: 2, 10));
                self::logdebug('apiCall: 429 received, sleeping '.$wait.'s');
                sleep($wait);
                continue;
            }
            if ($status >= 500 && $status < 600 && $attempt <= $maxRetries) {
                self::logdebug('apiCall: '.$status.' received, backoff and retry');
                usleep(1500000);
                continue;
            }
            return $lastResult;
        }
        return $lastResult;
    }

    // -------------------------------------------------------------------------
    // Detection notification webhook (POST endpoint protected by shared token).
    // -------------------------------------------------------------------------
    public static function getWebhookToken(): string {
        $token = config::byKey('webhook_token', 'blink_camera', '');
        if (!$token || strlen($token) < 32) {
            $token = bin2hex(random_bytes(24));
            config::save('webhook_token', $token, 'blink_camera');
        }
        return $token;
    }

    public static function regenerateWebhookToken(): string {
        $token = bin2hex(random_bytes(24));
        config::save('webhook_token', $token, 'blink_camera');
        return $token;
    }

    public static function getWebhookUrl(): string {
        $base  = trim(network::getNetworkAccess(config::byKey('blink_base_url', 'blink_camera') ?: 'internal', '', '', false), '/');
        return $base . '/plugins/blink_camera/core/php/notification.php?token=' . self::getWebhookToken();
    }

    /**
     * Handle a detection notification from an external bridge.
     * Returns true if a matching camera was found and updated.
     */
    public static function handleDetectionNotification(array $payload): bool {
        $networkId = isset($payload['network_id']) && is_scalar($payload['network_id']) ? (string)$payload['network_id'] : '';
        $cameraId  = isset($payload['camera_id'])  && is_scalar($payload['camera_id'])  ? (string)$payload['camera_id']  : '';
        $source    = isset($payload['source']) && is_scalar($payload['source']) ? (string)$payload['source'] : 'pir';
        $timestamp = isset($payload['timestamp']) && is_scalar($payload['timestamp']) && $payload['timestamp'] !== ''
            ? (string)$payload['timestamp']
            : date(self::FORMAT_DATETIME_OUT);
        // Champs issus d'un appel externe : on n'accepte que des valeurs courtes et sans caractère de contrôle.
        if (!preg_match('/^[A-Za-z0-9_-]{1,32}$/', $source)) {
            $source = 'unknown';
        }
        if (!preg_match('/^[0-9T:_+.Z -]{1,40}$/', $timestamp)) {
            $timestamp = date(self::FORMAT_DATETIME_OUT);
        }
        if (!preg_match('/^[0-9A-Za-z_-]{0,64}$/', $networkId)) { $networkId = ''; }
        if (!preg_match('/^[0-9A-Za-z_-]{0,64}$/', $cameraId)) { $cameraId = ''; }
        if ($networkId === '' || $cameraId === '') {
            self::logwarn('handleDetectionNotification: missing network_id or camera_id');
            return false;
        }
        $matched = false;
        foreach (self::byType('blink_camera', true) as $cam) {
            if ((string)$cam->getConfiguration('network_id') === $networkId
                && (string)$cam->getConfiguration('camera_id') === $cameraId) {
                $cam->checkAndUpdateCmd('last_motion_event', $timestamp . '|' . $source);
                self::loginfo('Detection notification for ' . $cam->getName() . ' (' . $source . ' @ ' . $timestamp . ')');
                if ($cam->getIsEnable() == 1) {
                    try { $cam->getLastEventDate(true); }
                    catch (Exception $e) { self::logdebug('handleDetectionNotification refresh error: ' . $e->getMessage()); }
                }
                $matched = true;
            }
        }
        if (!$matched) {
            self::logwarn('handleDetectionNotification: no camera matches network=' . $networkId . ' camera=' . $cameraId);
        }
        return $matched;
    }

    public static function queryGet(string $url, string $email) {
        $result = self::apiCall($email, 'GET', $url, [], 'queryGet');
        if ($result['status'] >= 200 && $result['status'] < 300) {
            return $result['body'];
        }
        return null;
    }
 
    public static function queryGetMedia(string $url, string $file_path, string $email) {
        $_tokenBlink=self::getConfigBlinkAccount($email,'token');
        $_accountBlink=self::getConfigBlinkAccount($email,'accountId');
        $_regionBlink=self::getConfigBlinkAccount($email,'region');
        $jsonrep=null;
        if (!$_tokenBlink=="" && !$_accountBlink=="" && !$_regionBlink=="") {
            $lock=self::checkAndGetLock('queryGetMedia');
            self::logDebugBlinkAPIRequest("CALL[queryGetMedia]: ".$url);
            try {
                $client = new GuzzleHttp\Client(['base_uri' => self::restBaseUri($_regionBlink).'/'.$url]);
                $r = $client->request('GET', $url, [
                    'sink' => $file_path,
                    //['http_errors' => false],
                    'headers' => [
                        'Authorization' => 'Bearer ' . $_tokenBlink,
                        'User-Agent' =>  ''.self::BLINK_DEFAULT_USER_AGENT,
                        'Content-Type' => 'application/json',
                        'Accept' => '/'
                        ]
                ]);
                self::releaseLock($lock);
                $jsonrep= json_decode($r->getBody(), true);
            
                self::logDebugBlinkAPIResponse(print_r($jsonrep,true));
            }  catch (Exception $e) {
                self::releaseLock($lock);
                self::logdebug('ERROR:'.print_r($e->getTraceAsString(), true));
                self::logdebug('ERROR:'.print_r($e->getMessage(), true));
                return 1;
            }
        }    
        return $jsonrep;
    }
    
    public static function queryPostLogin(string $url, string $datas, string $email) {
        self::logdebug('queryPostLogin(url='.$url.',datas='.$datas.') START');
        
        self::logDebugBlinkAPIRequest("CALL[queryPostLogin]: ".$url);
        $lock=self::checkAndGetLock('queryPostLogin');  
        $jsonrep=null;
        try {
            $client = new GuzzleHttp\Client(['base_uri' => self::restBaseUri('prod').'/'. $url]);
            $r = $client->request('POST', 'login', [
                //['http_errors' => false],
                ['timeout' => 1],
                'headers' => [
                    'Content-Type'=> 'application/json',
                    'User-Agent' =>  self::BLINK_DEFAULT_USER_AGENT,
                    'Accept' => '/'
                ],
                'json' => json_decode($datas)
            ]);
            self::releaseLock($lock);
            $jsonrep= json_decode($r->getBody(), true);
            self::logDebugBlinkAPIResponse(print_r($jsonrep,true));
            self::setConfigBlinkAccount($email,'limit_login', 'false');
            return $jsonrep;
        }  catch (Exception $e) {
            self::releaseLock($lock);
            //{"message":"Login limit exceeded. Please disable any 3rd party automation and try again in 60 minutes."
            $responseJson = json_decode('{code="999"}');
            $response = $e->getResponse();
            if (is_null($response)==false) {
                $responseJson = json_decode($response->getBody()->getContents(),true);
            }
            if (isset($responseJson['message'])) {
                self::logDebugBlinkResponse($responseJson['message']);
                if (self::startwith(strtolower($responseJson['message']),"Login limit exceeded")) {
                    self::setConfigBlinkAccount($email,'limit_login', 'false');
                }
            }
            self::logdebug('ERROR:'.print_r($e->getTraceAsString(), true));
            self::logdebug('ERROR:'.print_r($e->getMessage(), true));
            throw $e;
        }
    }
    // 
    public static function queryPostPinVerify(string $pin, string $email) {
        self::logdebug('queryPostPinVerify('.$email.') START');
        $cookies        = self::getConfigBlinkAccount($email, 'oauth_cookies');
        $verifier       = self::getConfigBlinkAccount($email, 'oauth_code_verifier');
        $challenge      = self::getConfigBlinkAccount($email, 'oauth_code_challenge');
        $hardwareId     = self::getConfigBlinkAccount($email, 'oauth_hardware_id');
        $csrf           = self::getConfigBlinkAccount($email, 'oauth_csrf_token');
        $signinLocation = self::getConfigBlinkAccount($email, 'oauth_signin_location');
        if (!$cookies || !$verifier || !$challenge || !$hardwareId || !$csrf) {
            self::logerror('queryPostPinVerify: OAuth state missing, please re-authenticate');
            return 1;
        }
        $lock = self::checkAndGetLock('queryPostPinVerify');
        try {
            $jar    = self::deserializeCookieJar($cookies);
            $verify = self::oauthVerify2FA($jar, $pin, $csrf);
            if (!$verify['ok']) {
                self::logerror('queryPostPinVerify: 2FA verification rejected');
                self::setConfigBlinkAccount($email, 'verif', 'false');
                self::releaseLock($lock);
                return 1;
            }
            $startUrl = !empty($verify['location']) ? $verify['location'] : ($signinLocation ?: null);
            $ok = self::finalizeOAuth($email, $jar, $verifier, $challenge, $hardwareId, $startUrl);
            self::releaseLock($lock);
            if ($ok) {
                self::logdebug('queryPostPinVerify: verification OK');
                return 0;
            }
            return 1;
        } catch (Exception $e) {
            self::releaseLock($lock);
            self::logdebug('queryPostPinVerify ERROR: ' . $e->getMessage());
            return 1;
        }
    }
    public static function queryPost(string $url, string $datas="{}", string $email) {
        $payload = json_decode($datas);
        $result  = self::apiCall($email, 'POST', $url, ['json' => $payload], 'queryPost');
        if ($result['status'] >= 200 && $result['status'] < 300) {
            return $result['body'];
        }
        return null;
    }
   /* public  function queryPostLiveview() {
        $network_id=$this->getConfiguration("network_id");
        $camera_id=$this->getConfiguration("camera_id");
        $datas='{"intent":"liveview","motion_event_start_time":""}';
        $_accountBlink=config::byKey('account', 'blink_camera');
        $_regionBlink=config::byKey('region', 'blink_camera');
        $_tokenBlink=config::byKey('token', 'blink_camera');
        $url="api/v5/accounts/".$_accountBlink."/networks/".$network_id."/cameras/".$camera_id."/liveview";
        self::logdebug('queryPostLiveview(url='.$url.') START');
        self::logdebug('queryPostLiveview datas:'.$datas);
        try {
            $baseuri=self::restBaseUri($_regionBlink);
            $client = new GuzzleHttp\Client(['base_uri' =>  $baseuri]);
            $r = $client->request('POST',$baseuri.'/'.$url,  [
                //['http_errors' => false],
                ['timeout' => 1],
                'headers' => [
                    'Authorization' => 'Bearer ' . $_tokenBlink,
                    'User-Agent' =>  self::BLINK_DEFAULT_USER_AGENT
                ],
                'json' => json_decode($datas)
            ]);
            return json_decode($r->getBody());
        }  catch (Exception $e) {
            self::logdebug('ERROR:'.print_r($e->getTraceAsString(), true));
            self::logdebug('ERROR:'.print_r($e->getMessage(), true));
        }
        return "";
    }*/
    public function getConfigHistory() {
        $cfgHisto=$this->getConfiguration('history_display_mode');
        if (!isset($cfgHisto) || $cfgHisto=='') {
            $this->setConfigHistory();
            $cfgHisto=$this->getConfiguration('history_display_mode');
        }
//        self::logdebug('getConfigHistory:'.print_r($cfgHisto, true));
        return $cfgHisto;
    }
    public function setConfigHistory(string $cfgHisto="mp4") {
        // Simple préférence d'affichage : on n'écrit que si elle change, et en save(true)
        // pour ne pas déclencher postSave() (appels API Blink, ~3 s à chaque ouverture
        // de l'historique).
        if ($this->getConfiguration('history_display_mode') === $cfgHisto) {
            return;
        }
        $this->setConfiguration('history_display_mode',$cfgHisto);
        $this->save(true);
    }
    public static function isConnected(string $email="") {
        $_tokenBlink=self::getConfigBlinkAccount($email,'token');
        //self::logdebug("isConnected($email) - token:".$_tokenBlink);
        $_accountBlink=self::getConfigBlinkAccount($email,'accountId');
        //self::logdebug("isConnected($email) - accountId:".$_accountBlink);
        $_regionBlink=self::getConfigBlinkAccount($email,'region');
        //self::logdebug("isConnected($email) - region:".$_regionBlink);
        $_verif=self::getConfigBlinkAccount($email,'verif');
        //self::logdebug("isConnected($email) - verif:".$_verif);
        if ($_tokenBlink!=="" && $_accountBlink!=="" && $_regionBlink!=="" && $_verif=="true") {
            return true;
        } else {
            //self::logdebug("isConnected($email) - FALSE");
        } ;
    }
    public static function getToken(string $email, bool $forceReinit = false)
    {
        $argu = $forceReinit ? 'TRUE' : 'FALSE';
        self::logdebug('getToken('.$email.','.$argu.') START');

        $cryptedPwd = self::getConfigBlinkAccount($email, 'pwd');
        if (!$cryptedPwd || $cryptedPwd === '') {
            self::logdebug('getToken('.$email.','.$argu.') no password provided');
            return false;
        }
        $pwd        = utils::decrypt($cryptedPwd);
        $pwd_prev   = '' . utils::decrypt(self::getConfigBlinkAccount($email, 'pwd_prev'));
        $email_prev = '' . self::getConfigBlinkAccount($email, 'account_prev');
        if (!$forceReinit) {
            $forceReinit = ($email !== $email_prev || $pwd !== $pwd_prev);
        }

        $_tokenBlink   = self::getConfigBlinkAccount($email, 'token');
        $_regionBlink  = self::getConfigBlinkAccount($email, 'region');
        $_accountBlink = self::getConfigBlinkAccount($email, 'accountId');

        if ($_tokenBlink === 'BAD_TOKEN') {
            self::logdebug('getToken('.$email.'): clearing BAD_TOKEN marker, will retry full OAuth');
            self::setConfigBlinkAccount($email, 'token', '');
            $_tokenBlink = '';
        }

        // 1) Reuse existing access token if still valid (homescreen probe).
        if (!$forceReinit && $_tokenBlink && $_accountBlink && $_regionBlink) {
            $reponseHomescreen = self::getHomescreenData('getToken', $email);
            if (isset($reponseHomescreen['message'])) {
                return true;
            }
            self::logdebug('getToken: homescreen probe KO, need to refresh token');
        }

        // 2) Try OAuth refresh_token before asking for credentials again.
        if (!$forceReinit) {
            $refreshToken = self::getConfigBlinkAccount($email, 'refresh_token');
            $hardwareId   = self::getConfigBlinkAccount($email, 'oauth_hardware_id');
            if ($refreshToken && $hardwareId) {
                $res    = self::oauthRefreshAccessToken($refreshToken, $hardwareId);
                $tokens = $res['tokens'];
                $transient = $res['transient'];
                if ($tokens && !empty($tokens['access_token'])) {
                    self::setConfigBlinkAccount($email, 'token', $tokens['access_token']);
                    if (!empty($tokens['refresh_token'])) {
                        self::setConfigBlinkAccount($email, 'refresh_token', $tokens['refresh_token']);
                    }
                    $tier = self::getTierInfoStatus($email);
                    if ($tier === 'ok') {
                        self::setConfigBlinkAccount($email, 'verif', 'true');
                        self::setConfigBlinkAccount($email, 'refresh_transient_failures', '0');
                        self::logdebug('getToken: refresh_token success');
                        return true;
                    }
                    // New tokens are already stored: on a transient tier_info failure keep them.
                    $transient = ($tier === 'transient');
                }
                if ($transient) {
                    $fails = (int) self::getConfigBlinkAccount($email, 'refresh_transient_failures') + 1;
                    if ($fails < self::OAUTH_MAX_TRANSIENT_FAILURES) {
                        self::setConfigBlinkAccount($email, 'refresh_transient_failures', (string) $fails);
                        self::logdebug('getToken: transient failure #'.$fails.' (network/server), session kept, retry at next cron');
                        return false;
                    }
                    self::logerror('getToken('.$email.'): '.$fails.' consecutive transient refresh failures, falling back to full OAuth');
                }
                self::setConfigBlinkAccount($email, 'refresh_transient_failures', '0');
                self::logdebug('getToken: refresh_token failed, falling back to full OAuth');
            }
        }

        // 3) Resume a pending 2FA verification instead of re-issuing a brand-new signin.
        // Without this guard, every retriggered test_blink/getToken call while the user is
        // typing their PIN (e.g. the UI re-checks after a wrong code) restarts the whole
        // signin, which emails a NEW code and silently invalidates the one the user has ­—
        // a few of those within Blink's 10-minute window trips their 2fa_rate_limit_exceeded.
        $pendingSince    = (int) self::getConfigBlinkAccount($email, 'oauth_pending_since');
        $hasPendingState = self::getConfigBlinkAccount($email, 'oauth_code_verifier')
            && self::getConfigBlinkAccount($email, 'oauth_cookies')
            && self::getConfigBlinkAccount($email, 'oauth_csrf_token');
        if (!$forceReinit && $hasPendingState
            && self::getConfigBlinkAccount($email, 'verif') === 'false'
            && $pendingSince && (time() - $pendingSince) < self::OAUTH_PENDING_TTL) {
            self::logdebug('getToken('.$email.'): 2FA verification already pending ('.(time() - $pendingSince).'s ago), not re-sending signin');
            return true;
        }

        // 4) Full OAuth 2.0 PKCE flow.
        self::logdebug('getToken('.$email.') : starting full OAuth flow');
        self::setConfigBlinkAccount($email, 'account_prev', $email);
        if ($pwd !== '') {
            self::setConfigBlinkAccount($email, 'pwd_prev', utils::encrypt($pwd));
        }
        self::setConfigBlinkAccount($email, 'token', '');
        self::setConfigBlinkAccount($email, 'accountId', '');
        self::setConfigBlinkAccount($email, 'region', '');
        self::setConfigBlinkAccount($email, 'refresh_token', '');

        $pkce       = self::generatePKCE();
        $hardwareId = self::generateHardwareId();
        $jar        = new CookieJar();

        if (!self::oauthDoAuthorize($jar, $hardwareId, $pkce['challenge'])) {
            self::logerror('OAuth: authorize endpoint failed');
            return false;
        }
        $csrf = self::oauthGetCsrfToken($jar);
        if (!$csrf) {
            self::logerror('OAuth: CSRF token not found on signin page');
            return false;
        }

        try {
            $signin = self::oauthSignin($jar, $email, $pwd, $csrf);
        } catch (Exception $e) {
            self::logerror('OAuth signin exception: ' . $e->getMessage());
            return false;
        }

        if ($signin['status'] === 'RATE_LIMITED') {
            self::setConfigBlinkAccount($email, 'limitLogin', 'true');
            self::logerror('OAuth signin rate-limited by Blink' . (!empty($signin['retry_after']) ? ' (retry in ' . $signin['retry_after'] . 's)' : ''));
            return false;
        }
        self::setConfigBlinkAccount($email, 'limitLogin', 'false');

        if ($signin['status'] === 'ERROR') {
            self::setConfigBlinkAccount($email, 'token', 'BAD_TOKEN');
            self::setConfigBlinkAccount($email, 'verif', 'false');
            self::logerror('OAuth signin rejected (invalid credentials?)');
            return false;
        }

        // Persist OAuth state so a subsequent PIN verification (or retry) can resume.
        self::setConfigBlinkAccount($email, 'oauth_cookies',          self::serializeCookieJar($jar));
        self::setConfigBlinkAccount($email, 'oauth_code_verifier',    $pkce['verifier']);
        self::setConfigBlinkAccount($email, 'oauth_code_challenge',   $pkce['challenge']);
        self::setConfigBlinkAccount($email, 'oauth_hardware_id',      $hardwareId);
        self::setConfigBlinkAccount($email, 'oauth_csrf_token',       $csrf);
        self::setConfigBlinkAccount($email, 'oauth_signin_location',  $signin['location'] ?? '');

        if ($signin['status'] === '2FA_REQUIRED') {
            $via = !empty($signin['tsv_state']) ? strtoupper($signin['tsv_state']) : 'email';
            self::loginfo('Verification required via ' . $via . (!empty($signin['phone']) ? ' (' . $signin['phone'] . ')' : ''));
            self::setConfigBlinkAccount($email, 'verif', 'false');
            self::setConfigBlinkAccount($email, 'oauth_pending_since', (string) time());
            return true;
        }

        // 'SUCCESS' — follow the redirect chain to the auth code and exchange for tokens.
        $ok = self::finalizeOAuth($email, $jar, $pkce['verifier'], $pkce['challenge'], $hardwareId, $signin['location'] ?? null);
        if (!$ok) {
            self::setConfigBlinkAccount($email, 'verif', 'false');
            return false;
        }
        return true;
    }


    /*public static function reformatConfigDatas(array $jsonin, string $region, string $account)
    {
        $jsonstr= "{\"region\":\"".$region."\",\"account\":\"".$account."\",\"networks\":[";
        $nets= array();
        foreach ($jsonin['media'] as $media) {
            $network_id="".$media['network_id'];
            if (!in_array($network_id, $nets, true)) {
                $nets[]=$network_id;
            }
        }
        $nbNet=0;
        foreach ($nets as $currentnet) {
            if ($nbNet>0) {
                $jsonstr=$jsonstr.",";
            }
            $nbNet=$nbNet + 1;
            $nbCam=0;
            $cameras=array();
            $jsonstr=$jsonstr."{\"network_id\":\"".$currentnet."\" ,\"network_name\":\"".$jsonin['media'][0]['network_name']."\" ,\"camera\" :[";
            foreach ($jsonin['media'] as $media) {
                if ($media['network_id']==$currentnet) {
                    if (!in_array($media['device_id'], $cameras, true)) {
                        if ($nbCam>0) {
                            $jsonstr=$jsonstr.",";
                        }
                        $nbCam=$nbCam + 1;
                        $cameras[]=$media['device_id'];
                        $jsonstr=$jsonstr."{\"device_id\":\"".$media['device_id']."\",\"device_name\":\"".$media['device_name']."\"}";
                    }
                }
            }
            $jsonstr=$jsonstr."]}";
        }
        $jsonstr=$jsonstr."]}";
        return $jsonstr;
    }*/
    public static function getNoEventImg() {
        return self::NO_EVENT_IMG; 
    }
    public static function reformatConfigDatas(array $jsonin,string $email)
    {

        $account=self::getConfigBlinkAccount($email,'accountId');
        $region=self::getConfigBlinkAccount($email,'region');
        $jsonstr= "{\"email\":\"".$email."\",\"region\":\"".$region."\",\"account\":\"".$account."\",\"networks\":[";
        $nets= array();
        foreach ($jsonin['networks'] as $netw) {
            $network_id="".$netw['id'];
            if (!array_key_exists($network_id, $nets)) {
                $nets[$network_id]=$netw['name'];
            }
        }
        $nbNet=0;
        foreach ($nets as $currentnet => $currentnetname) {
            if ($nbNet>0) {
                $jsonstr=$jsonstr.",";
            }
            $nbNet=$nbNet + 1;
            $nbCam=0;
            $cameras=array();
            $jsonstr=$jsonstr."{\"network_id\":\"".$currentnet."\" ,\"network_name\":\"".$currentnetname."\" ,\"camera\" :[";
            foreach ($jsonin['cameras'] as $cams) {
                if ($cams['network_id']==$currentnet) {
                    if (!in_array($cams['id'], $cameras, true)) {
                        if ($nbCam>0) {
                            $jsonstr=$jsonstr.",";
                        }
                        $nbCam=$nbCam + 1;
                        $cameras[]=$cams['id'];
                        $jsonstr=$jsonstr."{\"device_id\":\"".$cams['id']."\",\"device_name\":\"".$cams['name']."\"}";
                    }
                }
            }
            foreach ($jsonin['owls'] as $cams) {
                if ($cams['network_id']==$currentnet) {
                    if (!in_array($cams['id'], $cameras, true)) {
                        if ($nbCam>0) {
                            $jsonstr=$jsonstr.",";
                        }
                        $nbCam=$nbCam + 1;
                        $cameras[]=$cams['id'];
                        $jsonstr=$jsonstr."{\"device_id\":\"".$cams['id']."\",\"device_name\":\"".$cams['name']."\",\"device_type\":\"".$cams['type']."\"}";
                    }
                }
            }
			/*foreach ($jsonin['hawks'] as $cams) {
                if ($cams['network_id']==$currentnet) {
                    if (!in_array($cams['id'], $cameras, true)) {
                        if ($nbCam>0) {
                            $jsonstr=$jsonstr.",";
                        }
                        $nbCam=$nbCam + 1;
                        $cameras[]=$cams['id'];
                        $jsonstr=$jsonstr."{\"device_id\":\"".$cams['id']."\",\"device_name\":\"".$cams['name']."\",\"device_type\":\"".$cams['type']."\"}";
                    }
                }
            }*/
            foreach ($jsonin['doorbells'] as $cams) {
                if ($cams['network_id']==$currentnet) {
                    if (!in_array($cams['id'], $cameras, true)) {
                        if ($nbCam>0) {
                            $jsonstr=$jsonstr.",";
                        }
                        $nbCam=$nbCam + 1;
                        $cameras[]=$cams['id'];
                        $jsonstr=$jsonstr."{\"device_id\":\"".$cams['id']."\",\"device_name\":\"".$cams['name']."\"}";
                    }
                }
            }
            $jsonstr=$jsonstr."]}";
        }
        $jsonstr=$jsonstr."]}";
        return $jsonstr;
    }
    // Durée de conservation (s) de la liste systèmes/caméras d'un compte pour la page équipement.
    const ACCOUNT_TREE_CACHE_TTL = 300;

    /**
     * Systèmes (networks) et caméras d'UN compte Blink, au format de reformatConfigDatas()['networks'].
     * Un seul appel homescreen pour ce compte (au lieu d'un par compte déclaré), mis en cache
     * ACCOUNT_TREE_CACHE_TTL secondes. $useCache=false force la relecture chez Blink.
     * Retourne null si Blink n'a pas répondu correctement (rien n'est alors mis en cache).
     */
    public static function getAccountTree(string $email, bool $useCache = true) {
        if ($email === '') {
            return array();
        }
        $cacheKey = 'blink_camera::accountTree::' . md5($email);
        if ($useCache) {
            $cached = cache::byKey($cacheKey)->getValue(null);
            if (is_array($cached)) {
                return $cached;
            }
        }
        $datas = self::getHomescreenData('getAccountTree', $email);
        if (!is_array($datas) || !isset($datas['networks']) || !is_array($datas['networks'])) {
            return null;
        }
        // Même contenu que reformatConfigDatas(), construit en tableau (pas de JSON concaténé).
        $networks = array();
        foreach ($datas['networks'] as $netw) {
            $netId = (string) $netw['id'];
            if (isset($networks[$netId])) {
                continue;
            }
            $networks[$netId] = array('network_id' => $netId, 'network_name' => (string) $netw['name'], 'camera' => array());
        }
        foreach (array('cameras', 'owls', 'doorbells') as $col) {
            if (!isset($datas[$col]) || !is_array($datas[$col])) {
                continue;
            }
            foreach ($datas[$col] as $device) {
                $netId = (string) ($device['network_id'] ?? '');
                if (!isset($networks[$netId])) {
                    continue;
                }
                $devId = (string) $device['id'];
                foreach ($networks[$netId]['camera'] as $known) {
                    if ($known['device_id'] === $devId) {
                        continue 2;
                    }
                }
                $networks[$netId]['camera'][] = array('device_id' => $devId, 'device_name' => (string) $device['name']);
            }
        }
        $networks = array_values($networks);
        cache::set($cacheKey, $networks, self::ACCOUNT_TREE_CACHE_TTL);
        return $networks;
    }

    public static function getAccountConfigDatas($force_json_string=false,$forceReinitToken=false) {
        $emails=self::getConfigBlinkAccountsList();
        self::logdebug('getAccountConfigDatas() emails: '.print_r($emails,true));
        $reto=array();
        $notFirst=false;
        foreach($emails as $email) {
            if ($email && $email!=='') {
                if ($notFirst) {
                    //$reto=$reto.",";
                }
                self::logdebug('getAccountConfigDatas() for email: '.$email);
                //if (self::isConnected($email)) {
                    $datas=self::getHomescreenData("getAccountConfigDatas",$email);
                    if ($datas==null) 
                        $datas=[];
                    self::logdebug('getAccountConfigDatas() avant reformat '.print_r($datas,true));
                    $datas=self::reformatConfigDatas($datas,$email);
                    self::logdebug('getAccountConfigDatas() after reformat '.print_r($datas,true));
                    $reto[]=json_decode($datas,true);
                //} else {
                    //$reto+='{"message":"{{Impossible de se connecter au compte Blink. Vérifiez vos identifiants et mots de passe. Recharger la page ensuite.}}"}';
                //}
                $notFirst=true;
            }
        }
        //$reto=$reto."]";
        self::logdebug('getAccountConfigDatas() reto '.print_r($reto,true));
        return $force_json_string ? json_encode($reto,true) : array("emails"=>$reto);
	}


    public function reformatVideoDatas(array $jsonin)
    {
        $out = array();
        $networkId = (string) $this->getConfiguration('network_id');
        $cameraId  = (string) $this->getConfiguration('camera_id');
        foreach ($jsonin['media'] as $media) {
            if ($networkId === (string) $media['network_id'] && $cameraId === (string) $media['device_id']) {
                $clip = array(
                    'deleted' => !empty($media['deleted']),
                    'id'      => (string) $media['id'],
                );
                if (isset($media['source'])) {
                    $clip['source'] = (string) $media['source'];
                }
                $clip['device_id']   = (string) $media['device_id'];
                $clip['device_name'] = (string) $media['device_name'];
                $clip['media']       = (string) $media['media'];
                $clip['thumbnail']   = (string) $media['thumbnail'];
                $clip['created_at']  = (string) $media['created_at'];
                $out[] = $clip;
            }
        }
        return json_encode($out);
    }
    
    public static function timestampToBlinkDate($timestamp) {
        $blinkDateFormat="c"; #format ISO : 2021-12-05T14:06:22+00:00 
        return self::getDateJeedomTimezone(gmdate($blinkDateFormat,$timestamp));
    }

    public static function getDateJeedomTimezone(string $date="")
    {
        $dtim = date_create_from_format(self::FORMAT_DATETIME, $date);
        // Manage negative timezone
        // https://github.com/d9-197/blink_camera/issues/13
        if (getTZoffsetMin()<0) {
            $dtim=date_sub($dtim, new DateInterval("PT".abs(getTZoffsetMin())."M"));  
        } else {
            $dtim=date_add($dtim, new DateInterval("PT".abs(getTZoffsetMin())."M"));  
        }
        return date_format($dtim, self::FORMAT_DATETIME_OUT);
    }
    public static function getDatetimeLocaleJeedom($valeur, $_format = self::FORMAT_DATETIME_OUT)
    {
            if (config::byKey('language', 'core', 'fr_FR')==='fr_FR' && !empty($valeur)){
                $dtim = date_create_from_format($_format, $valeur);
                return date_format($dtim, self::FORMAT_DATETIME_OUT_FR);
            }
            return $valeur;
    }
    public static function getDateLocaleJeedom($valeur, $_format = self::FORMAT_DATE_OUT)
    {
            if (config::byKey('language', 'core', 'fr_FR')==='fr_FR' && !empty($valeur)){
                $dtim = date_create_from_format($_format, $valeur);
                return date_format($dtim, self::FORMAT_DATE_OUT_FR);
            }
            return $valeur;
    }


    public static function getMedia($urlMedia, $equipement_id, $filename="default",$format="mp4")
    {
        $cam = self::byId($equipement_id);
        if ($cam->getConfiguration('storage')=='local') {
            return self::getMediaLocal($urlMedia,$equipement_id);
        } else {
            return self::getMediaForce($urlMedia, $equipement_id, $filename,$format,false);
        }
    }
    private static function getMediaForce($urlMedia, $equipement_id, $filename="default",$format="mp4",$overwrite=false)
    {
        $cam = self::byId($equipement_id);
        $email=$cam->getConfiguration("email");

        //self::logdebug('blink_camera->getMediaForce() url : '.$urlMedia);
        if (!empty($urlMedia)) {
                $_tokenBlink=self::getConfigBlinkAccount($email,'token');
                $_accountBlink=self::getConfigBlinkAccount($email,'accountId');
                $_regionBlink=self::getConfigBlinkAccount($email,'region');
                $filenameTab = explode('/', $urlMedia);
               // self::logdebug("blink_camera->getMediaForce() split : ".print_r($filenameTab,true));
                if (count($filenameTab)>0) {
                    if ($filename==="default") {
                        $filename = 'thumb.png';
                        $filename = $filenameTab[count($filenameTab)-1];
                    }
                    if ($filenameTab[count($filenameTab)-2]==="thumb" || $format!=="mp4") {
                        if (!strpos($filename, '.jpg')) {
                            $filename =$filename .".jpg";
                        }
                    } else if ($format==="mp4"){
                        if (!strpos($filename, '.mp4')) {
                            $filename =$filename .".mp4";
                        }
                    }
                } else {
                    $filename='thumb.png';
                }
                $folderBase=__DIR__.'/../../medias/'.$equipement_id.'/';
            if (($filename=="last" || !file_exists($folderBase.$filename) || $overwrite) && self::isConnected($email)) {
                //self::logdebug("blink_camera->getMediaForce() url : $urlMedia - path : $filename");
                if (!empty($_tokenBlink) && !empty($_accountBlink) && !empty($_regionBlink)) {
                    clearstatcache(true, $folderBase);
                    if (!is_dir($folderBase) && !mkdir($folderBase, 0775, true)) {
                        clearstatcache(true, $folderBase);
                        if (!is_dir($folderBase)) {
                            self::logerror("blink_camera->getMediaForce() unable to create media folder: $folderBase");
                            return self::ERROR_IMG;
                        }
                    }
                    chmod($folderBase, 0775);
                    if (!file_exists($folderBase.$filename) || $overwrite) {
                        $file_path = fopen($folderBase.$filename, 'w');
                        if (file_exists($folderBase.$filename)) {
                            chmod($folderBase.$filename, 0775);
                        }
                        try {
                            self::logDebugBlinkAPIRequest("CALL[getMediaForce] -->");
                            $dlResult = self::queryGetMedia($urlMedia,$folderBase.$filename,$email);
                            clearstatcache(true, $folderBase.$filename);
                            if ($dlResult === 1 || !file_exists($folderBase.$filename) || filesize($folderBase.$filename) === 0) {
                                // Téléchargement échoué : on ne laisse pas de fichier vide (il serait considéré comme présent).
                                self::logdebug("blink_camera->getMediaForce() download failed: $urlMedia");
                                self::deleteMedia($folderBase.$filename);
                                return self::ERROR_IMG;
                            }
                            chmod($folderBase.$filename, 0775);
                        } 
                        catch (TransferException $e) {
                            self::logdebug('An error occured during Blink Cloud call: '.$urlMedia. ' - ERROR:'.print_r($e->getMessage(), true));
                            self::deleteMedia($folderBase.$filename);
                            self::logdebug("blink_camera->getMediaForce() url : $urlMedia - path : error.png 1");
                            return self::ERROR_IMG;
                        }
                    }
                } else {
                    self::logdebug("blink_camera->getMediaForce() url : $urlMedia - path : error.png 2");
                    return self::ERROR_IMG;
                }
            }
                //self::logdebug("blink_camera->getMediaForce() url : $urlMedia - path : $filename");
                return '/plugins/blink_camera/medias/'.$equipement_id.'/'.$filename;
        }
        self::logdebug("blink_camera->getMediaForce() url : $urlMedia - path : error.png 3");
        return self::ERROR_IMG;
    }

    public static function getHomescreenData($callOrig="",$email)
    {
        $jsonrep=json_decode('{"message":"error"}',true);
        //if (self::isConnected($email)) {
            $_accountBlink=self::getConfigBlinkAccount($email,'accountId');
            $url='/api/v4/accounts/'.$_accountBlink.'/homescreen';
            try {
                self::logDebugBlinkAPIRequest("CALL[getHomescreenData from ".$callOrig." (email=".$email.")] -->");
                $jsonrep=self::queryGet($url,$email);
                #$folderJson=__DIR__.'/../../medias/getHomescreenData.json';
                #file_put_contents($folderJson,json_encode($jsonrep));
            }
            catch (Exception $e) {
                $errorTxt='ERROR: getHomescreenData - '.print_r($e->getMessage(), true);
                self::logwarn($errorTxt);
                if (method_exists($e,'getResponse')) {
                    $response = $e->getResponse();
                    if (is_null($response)==false) {
                        return json_decode($response->getBody()->getContents(),true);
                    }
                }
                $jsonrep=json_decode('{"message":"'.$errorTxt.'"}',true);

            }
            self::logdebug('getHomescreenData RESULT:\n'.print_r($jsonrep,true));
            return $jsonrep;
        //}
    }
        
    // -------------------------------------------------------------------------
    // Centralized Blink device-type metadata.
    //
    // For every known camera/device type, declares:
    //   - collection: the JSON key under which Blink's homescreen lists it
    //                 ('cameras', 'owls', 'doorbells', ...).
    //   - url_segment: the URL path fragment used for /api/v1 endpoints
    //                  (config, clip, thumbnail, ...).
    //   - has_temperature / has_wifi: whether the cam reports those values
    //                                  (battery-powered outdoor cams do, mains
    //                                  Mini/Doorbell don't).
    //   - human: i18n key resolved to the human-readable model name.
    //
    // Adding a new model is a single-line operation here; downstream callers
    // (requestNewMedia, cameraArm, cameraDisarm, postSave) then pick it up.
    // -------------------------------------------------------------------------
    public static function getDeviceTypeMap(): array {
        // 'mains_arm' = arm/disarm goes via /api/v1/.../<segment>/<id>/config
        // with {"enabled":true|false}. The legacy /network/.../camera/.../enable
        // path is used for the older battery-powered outdoor cams (xt/xt2/catalina/sedona).
        return [
            // Battery outdoor cameras — legacy /network arm/disarm path.
            'xt'       => ['collection' => 'cameras',   'url_segment' => 'cameras',   'has_temperature' => true,  'has_wifi' => true,  'mains_arm' => false, 'human' => 'xt'],
            'xt2'      => ['collection' => 'cameras',   'url_segment' => 'cameras',   'has_temperature' => true,  'has_wifi' => true,  'mains_arm' => false, 'human' => 'xt2'],
            'catalina' => ['collection' => 'cameras',   'url_segment' => 'cameras',   'has_temperature' => true,  'has_wifi' => true,  'mains_arm' => false, 'human' => 'catalina'],
            'sedona'   => ['collection' => 'cameras',   'url_segment' => 'cameras',   'has_temperature' => true,  'has_wifi' => true,  'mains_arm' => false, 'human' => 'sedona'],
            // Mains-powered Indoor (legacy "white").
            'white'    => ['collection' => 'cameras',   'url_segment' => 'cameras',   'has_temperature' => true,  'has_wifi' => true,  'mains_arm' => false, 'human' => 'white'],
            // Mini family — listed under 'owls' in the homescreen response, both for owl and hawk.
            'owl'      => ['collection' => 'owls',      'url_segment' => 'owls',      'has_temperature' => false, 'has_wifi' => false, 'mains_arm' => true,  'human' => 'owl'],
            'hawk'     => ['collection' => 'owls',      'url_segment' => 'owls',      'has_temperature' => false, 'has_wifi' => false, 'mains_arm' => true,  'human' => 'hawk'],
            // Doorbell.
            'lotus'    => ['collection' => 'doorbells', 'url_segment' => 'doorbells', 'has_temperature' => false, 'has_wifi' => false, 'mains_arm' => true,  'human' => 'lotus'],
        ];
    }

    public static function getDeviceTypeInfo(string $type): array {
        $map = self::getDeviceTypeMap();
        if (isset($map[$type])) {
            return $map[$type];
        }
        // Unknown type → fall back to legacy "camera" wiring; the user gets the
        // basic feature set rather than nothing.
        return ['collection' => 'cameras', 'url_segment' => 'cameras', 'has_temperature' => true, 'has_wifi' => true, 'mains_arm' => false, 'human' => 'type_name_missing'];
    }

    public static function getKnownDeviceCollections(): array {
        $map = self::getDeviceTypeMap();
        $cols = [];
        foreach ($map as $info) {
            if (!in_array($info['collection'], $cols, true)) {
                $cols[] = $info['collection'];
            }
        }
        return $cols;
    }

    /*     * *********************Méthodes d'instance************************* */
    public function getBlinkDeviceType() {
        $valeur = $this->getConfiguration("camera_type");
        $email = $this->getConfiguration("email");
        self::logdebug('getBlinkDeviceType '.$this->getId().' TYPE DEVICE dans configuration='.$valeur);
        if ($valeur=="" && $this->isConfigured()&& self::isConnected($email)) {
            $datas=self::getHomescreenData("getBlinkDeviceType",$email);
            $camera_id = $this->getConfiguration("camera_id");
            // Iterate through every known device collection so adding a new
            // entry in getDeviceTypeMap() automatically extends the lookup.
            foreach (self::getKnownDeviceCollections() as $col) {
                if (!isset($datas[$col]) || !is_array($datas[$col])) { continue; }
                foreach ($datas[$col] as $device) {
                    if ("".$device['id']==="".$camera_id) {
                        $valeur=$device['type'] ?? $valeur;
                    }
                }
            }
            self::logdebug('getBlinkDeviceType '.$this->getId().' NEW TYPE DEVICE='.$valeur);
            if ($valeur!=="") {
                $this->setConfiguration("camera_type",$valeur);
                // save($_direct=true) : évite de redéclencher postSave() (qui peut lui-même
                // appeler getBlinkDeviceType()/refreshCameraInfos() -> boucle infinie sinon).
                $this->save(true);
            }
        }
		return $valeur;
    }

    public function getBlinkHumanDeviceType() {
        return self::getBlinkHumanDeviceTypeStatic($this->getBlinkDeviceType());
    }

    public static function getBlinkHumanDeviceTypeStatic(string $type): string {
        if ($type === '') { return ''; }
        if (__($type, __FILE__) == $type) {
            return __('type_name_missing', __FILE__).' : '.$type;
        }
        return __($type, __FILE__);
    }
    private static function getMediaLocal($clip_id_req="",$equipement_id=null) {
        $cam = self::byId($equipement_id);
        $email=$cam->getConfiguration("email");
        self::logdebug('getMediaLocal Call : '.$cam->getId().' '.$cam->getName());
        $_accountBlink=self::getConfigBlinkAccount($email,'accountId');

        $netId=$cam->getConfiguration('network_id');
        $syncId=$cam->getConfiguration('sync_id');
        $lastManifest=$cam->getConfiguration('manifest');
        $fileExists=blink_camera::searchForFile(dirname(__FILE__) . '/../../medias/'.$equipement_id.'/'.$clip_id_req.'*.*');
        if ($fileExists!==false)
        {
            self::logdebug('getMediaLocal FILE ALREADY EXISTS FOR CLIP '.$fileExists);
            return $fileExists;
        }
        if (!$syncId =="") {
self::logdebug('getMediaLocal PHASE 1 - syncId=: '.$syncId);
            if (!isset($lastManifest) || $lastManifest=='') {
                $cam->requestNewManifest($_accountBlink,$netId,$syncId);
            }
            $lastManifest=$cam->getConfiguration('manifest');
            if (isset($lastManifest) && $lastManifest!=='') {
//$folderJson=__DIR__.'/../../medias/'.$cam->getId().'-localStorage_ph1.json';
//file_put_contents($folderJson,json_encode($jsonrep));
//jeedomUtils.sleep(1);
self::logdebug('getMediaLocal PHASE 1 - syncId=: '.$syncId.' - result: '.print_r($lastManifest,true));
                $url_manifest='/api/v1/accounts/'.$_accountBlink.'/networks/'.$netId.'/sync_modules/'.$syncId.'/local_storage/manifest';
                $url_manifest_req=$url_manifest.'/request';
                $url=$url_manifest_req.'/'.$lastManifest;
                try {
                    $flagToRelease=self::checkAndGetLock('getMediaLocal-Phase2-syncId-'.$syncId,10);
                    $jsonrep=self::queryGet($url,$email);
                    self::releaseLock($flagToRelease);
                } catch (TransferException $e) {
                    if (null !=$e->getMessage())
                    {
                        $jsonException=json_decode($e->getMessage());
                        if (isset($jsonException['code']) && $jsonException['code']==2102) {
                            self::logdebug('MANIFEST STALE (syncId: '.$syncId.'): '.$lastManifest);
                        } else if (isset($jsonException['code']) && $jsonException['code']==1700) {
                            self::logdebug('MANIFEST RETRIEVAL ERROR (syncId: '.$syncId.'): '.$lastManifest);
                        } else {
                            self::logdebug('An error occured during GET MANIFEST (syncId: '.$syncId.'): '.$lastManifest. ' - ERROR:'.print_r($e->getMessage(), true));
                        }
                    }
                    self::releaseLock($flagToRelease);
                    $cam->requestNewManifest($_accountBlink,$netId,$syncId);
                    $lastManifest=$cam->getConfiguration('manifest');
                    $url=$url_manifest_req.'/'.$lastManifest;
                    $flagToRelease=self::checkAndGetLock('getMediaLocal-Phase2-syncId-'.$syncId,10);
                    $jsonrep=self::queryGet($url,$email);
                    self::releaseLock($flagToRelease);
                }
                if (isset($jsonrep)) {
//$folderJson=__DIR__.'/../../medias/'.$cam->getId().'-localStorage_ph2.json';
//file_put_contents($folderJson,json_encode($jsonrep));
self::logdebug('getMediaLocal PHASE 2 syncId=: '.$syncId.' - result: '.print_r($jsonrep,true));
                    $manifest_id=$jsonrep['manifest_id'];
                    if (isset($manifest_id)) {
                        foreach ($jsonrep['clips'] as $clips) {
                            $clip_id=$clips['id'];
                            self::logdebug('getMediaLocal PHASE 3 - syncId=: '.$syncId.' - clip_id_req : '.$clip_id_req.' VERSUS clip_id : '.$clip_id);
                            if ($clip_id_req=="" || $clip_id_req==$clip_id) {
                                $camera_name=$clips['camera_name'];
                                $clip_date=$clips['created_at'];
                                $filename=$clip_id.'-'.self::getDateJeedomTimezone($clip_date);
                                $cameraApiName=$cam->getConfiguration('camera_name');
                                self::logdebug('getMediaLocal PHASE 3 - syncId=: '.$syncId.' - clip_id : '.$clip_id.' - camera_name : '.strtolower($camera_name).' ('.self::cleanSpecialCharacters(str_replace(" ","",strtolower($cameraApiName)),'').') - created_at : ' .$clip_date);
                                if (strtolower($camera_name)===self::cleanSpecialCharacters(str_replace(" ","",strtolower($cameraApiName)),'')) {
                                    $url_media=$url_manifest.'/'.$manifest_id.'/clip/request/'.$clip_id;
                                    self::logdebug('getMediaLocal PHASE 3 - syncId=: '.$syncId.' - clip_id : '.$clip_id.' will be downloaded');
                                    try {
                                        $flagToRelease=self::checkAndGetLock('getMediaLocal-Phase3-syncId-'.$syncId,100);
                                        $jsonrep=self::queryPost($url_media,"{}",$email);
                                        self::releaseLock($flagToRelease);
                                    } catch (Exception $e) {
                                        if (null !=$e->getMessage())
                                        {
                                            $jsonException=json_decode($e->getMessage());
                                            self::releaseLock($flagToRelease);
                                            if (isset($jsonException['code']) && $jsonException['code']==307) {
                                                self::logdebug('System busy...');
                                                return "";
                                            } else {
                                                self::logdebug('An error occured during call API LOCAL STORAGE POST: '.$url_media. ' - ERROR:'.print_r($e->getMessage(), true));
                                                self::logdebug("blink_camera->getMediaLocal() : error.png 1");
                                                return self::ERROR_IMG;
                                            }
                                        }      
                                    }
                                    self::logdebug('getMediaLocal PHASE 3 - syncId=: '.$syncId.' - result : '.$jsonrep);
//$folderJson=__DIR__.'/../../medias/'.$cam->getId().'-localStorage_ph3.json';
//file_put_contents($folderJson,json_encode($jsonrep));
                                    $flagToRelease=self::checkAndGetLock('getMediaLocal-getMediaForce-syncId-'.$syncId.'-clip_id-'.$clip_id,10);
                                    $resultMedia= self::getMediaForce($url_media, $cam->getId(), $filename,'mp4',false);
                                    self::releaseLock($flagToRelease);
                                    return $resultMedia;
                                }
                            }
                        }
                        self::logdebug('getMediaLocal clip_id not found in clips list !');
                    } else {
                        self::logdebug('getMediaLocal pas de manifest !');
                    }
                } else {
                    self::logdebug('getMediaLocal pas de réponse de API manifest !');
                }
            } else {
                self::logdebug('getMediaLocal pas de réponse de API manifest REQUEST !');
            }
        } else {
            self::logdebug('getMediaLocal syncID not found !');
        }
        self::logdebug("blink_camera->getMediaLocal() : error.png 2");
        return self::ERROR_IMG;
    }
    private static function checkAndGetLock($ident='all', $attente_maxi=self::ATTENTE_MAXI_DEFAUT) {
        $previousCaller=config::byKey('api_last_call_caller','blink_camera');
        $newCaller=$ident.'-'.blink_camera::generateRandomString(10);
        //self::logdebug('checkAndGetLock('.$newCaller.') START');
        $idx=1;
        while (isset ($previousCaller) && $previousCaller <> $newCaller && $previousCaller <> '' && $idx <= $attente_maxi) {
            if ($idx==1) {
                self::logdebug('checkAndGetLock('.$newCaller.') Debut attente de '.$previousCaller);
            } else {
                //self::logdebug('checkAndGetLock('.$newCaller.') Suite attente de '.$previousCaller.' ('.($idx-1).'s)');
            }
            sleep(1);
            $previousCaller=config::byKey('api_last_call_caller','blink_camera');
            $idx++;
        }
        if ($idx>=2) {
            self::logdebug('checkAndGetLock('.$newCaller.') Fin attente de '.$previousCaller. ' ('.($idx-1).'s)');
        }
        config::save('api_last_call_caller', $newCaller,'blink_camera');

        //config::remove('api_last_call_caller','blink_camera');
        //self::logdebug('checkAndGetLock('.$newCaller.') END');
        return $newCaller;

    }
    private static function releaseLock($caller) {
        if (config::byKey('api_last_call_caller','blink_camera')!='local') {
            $previousCaller=config::byKey('api_last_call_caller','blink_camera');
            if ($previousCaller==$caller) {
                self::logdebug('releaseLock('.$caller.') DONE');
                config::remove('api_last_call_caller','blink_camera');
            }
        }
    }
    public function isConfigured()
    {
        $email = $this->getConfiguration("network_id");
        $network_id = $this->getConfiguration("network_id");
        $camera_id = $this->getConfiguration("camera_id");
        if ($email!=="" && $network_id!=="" && $camera_id!=="") {
            return true;
        }
        return false;
    }
 
	/**
     * Extrait l'état caméra (pile, Wi-Fi, alimentation) d'une réponse Blink, au format
     * ['ac_power', 'battery_voltage', 'wifi_strength'], ou null si la réponse ne le contient pas.
     * - /network/{n}/camera/{c}        : { "camera_status": { ... } }
     * - /network/{n}/camera/{c}/config : { "camera": [ { ... } ] } (forme lue par blinkpy)
     */
    public static function extractCameraStatus($body) {
        if (!is_array($body)) {
            return null;
        }
        $candidate = null;
        if (isset($body['camera_status']) && is_array($body['camera_status'])) {
            $candidate = $body['camera_status'];
        } else if (isset($body['camera'][0]) && is_array($body['camera'][0])) {
            $candidate = $body['camera'][0];
        } else if (isset($body['camera']) && is_array($body['camera']) && isset($body['camera']['battery_voltage'])) {
            $candidate = $body['camera'];
        }
        if ($candidate === null) {
            return null;
        }
        $hasVoltage = isset($candidate['battery_voltage']) && is_numeric($candidate['battery_voltage']) && (float) $candidate['battery_voltage'] > 0;
        $hasWifi = isset($candidate['wifi_strength']) && is_numeric($candidate['wifi_strength']) && (float) $candidate['wifi_strength'] != 0;
        $hasAc = isset($candidate['ac_power']);
        // ac_power seul ne suffit que s'il vaut true (caméra secteur) : une réponse « sur pile »
        // sans tension ni Wi-Fi est inutilisable, on passe à l'endpoint suivant.
        if (!$hasVoltage && !$hasWifi && !($hasAc && (bool) $candidate['ac_power'])) {
            return null;
        }
        return array(
            'ac_power'        => $hasAc ? (bool) $candidate['ac_power'] : false,
            'battery_voltage' => $hasVoltage ? (float) $candidate['battery_voltage'] : null,
            'wifi_strength'   => $hasWifi ? (float) $candidate['wifi_strength'] : null,
        );
    }

	public function getCameraInfo() {
        // Renvoie toujours un tableau : soit ['camera_status' => [...]] normalisé, soit
        // ['message' => ...] en cas d'échec ; l'appelant ne met alors PAS à jour pile / Wi-Fi.
        // Ordre d'essai : /network/{n}/camera/{c} puis /network/{n}/camera/{c}/config (utilisé par
        // blinkpy), sur rest-<region> avec vérification TLS ; en dernier recours /network/{n}/camera/{c}
        // sur l'ancien hôte rest.<region> SANS vérification TLS (le jeton Bearer y est envoyé).
        // Celui qui a répondu la dernière fois est essayé en premier.
        $email=$this->getConfiguration('email');
        if (!self::isConnected($email) || !$this->isConfigured()) {
            return array('message' => 'not connected or not configured');
        }
        $base='/network/'.$this->getConfiguration('network_id').'/camera/'.$this->getConfiguration('camera_id');
        // nom => [chemin, ancien hôte rest.<region> sans vérification TLS ?]
        $sources = array(
            'camera' => array($base, false),
            'config' => array($base.'/config', false),
            'legacy' => array($base, true),
        );
        $preferred = $this->getConfiguration('camera_info_source', '');
        if (isset($sources[$preferred])) {
            $sources = array($preferred => $sources[$preferred]) + $sources;
        }
        $errors = array();
        foreach ($sources as $name => $source) {
            list($url, $legacyHost) = $source;
            self::logDebugBlinkAPIRequest("CALL[getCameraInfo ".$name."] -->");
            $result = self::apiCall($email, 'GET', $url, [], 'queryGet', $legacyHost);
            if ($legacyHost) {
                $url = self::legacyRestBaseUri((string) self::getConfigBlinkAccount($email, 'region')).$url.' (TLS non vérifié)';
            }
            $status = (int) $result['status'];
            $cameraStatus = ($status >= 200 && $status < 300) ? self::extractCameraStatus($result['body']) : null;
            if ($cameraStatus !== null) {
                if ($preferred !== $name) {
                    self::loginfo('getCameraInfo '.$this->getConfiguration('camera_id').' : pile/Wi-Fi lus via '.$url.' (HTTP '.$status.')');
                    $this->setConfiguration('camera_info_source', $name);
                }
                return array('camera_status' => $cameraStatus);
            }
            $errors[] = $url.' HTTP '.$status;
            self::logdebug('getCameraInfo (type device='.$this->getBlinkDeviceType().') - échec '.$url.' - HTTP '.$status
                .' - '.($result['error'] ?? '').' '.substr((string) $result['raw'], 0, 300));
        }
        // Visible sans mode debug : seul moyen de savoir pourquoi pile/Wi-Fi ne bougent plus.
        self::loginfo('getCameraInfo '.$this->getConfiguration('camera_id').' : pile/Wi-Fi indisponibles ('.implode(' ; ', $errors).'), dernières valeurs conservées');
        return array('message' => implode(' ; ', $errors));
	}

	public function getCameraThumbnail($forceDownload=false) {
        self::logdebug('blink_camera->getCameraThumbnail() '.$this->getId().' START ' );
        $email=$this->getConfiguration('email');
		if ($this->getBlinkDeviceType()!=="owlZZ") {
	      	$lastThumbnailTime = (int) $this->getConfiguration("last_camera_thumb_time");
	      	$newtime=time();
	      	if ($forceDownload || ($newtime-$lastThumbnailTime)>5*6) {
		        $datas=self::getHomescreenData("getCameraThumbnail",$email);
                
                //self::logdebug('getHomescreenData - responce: '.print_r($datas, true));
                
                $camera_id = $this->getConfiguration("camera_id");

                //self::logdebug('getCameraThumbnail (Camera id:'.$this->getId().')- refresh thumbnail URL- previous time: '.$lastThumbnailTime.' - new time:'.$newtime.' - path:'.$path);
	        	foreach ($datas['cameras'] as $device) {
                    if ("".$device['id']==="".$camera_id) {
                        $timestamp_thumb=$device['thumbnail'];
                        $pattern="/.*ts=([0-9]*).*/";
                        
                        if (preg_match($pattern, $timestamp_thumb, $matches)) {
                            $timestamp_thumb="-".self::timestampToBlinkDate($matches[1]);
                        } else {
                            $timestamp_thumb="";
                        }
                        $path=self::getMediaForce($device['thumbnail'].'.jpg', $this->getId(),"thumbnail".$timestamp_thumb,"jpg",false);
                    }
                }	  
                foreach ($datas['owls'] as $device) {
                    if ("".$device['id']==="".$camera_id) {
                        $timestamp_thumb=$device['thumbnail'];
                        $pattern="/.*ts=([0-9]*).*/";
                        
                        if (preg_match($pattern, $timestamp_thumb, $matches)) {
                            $timestamp_thumb="-".self::timestampToBlinkDate($matches[1]);
                        } else {
                            $timestamp_thumb="";
                        }
                        $path=self::getMediaForce($device['thumbnail'].'.jpg', $this->getId(),"thumbnail".$timestamp_thumb,"jpg",false);
                    }
                }
                foreach ($datas['doorbells'] as $device) {
                    if ("".$device['id']==="".$camera_id) {
                        $timestamp_thumb=$device['thumbnail'];
                        $pattern="/.*ts=([0-9]*).*/";
                        
                        if (preg_match($pattern, $timestamp_thumb, $matches)) {
                            $timestamp_thumb="-".self::timestampToBlinkDate($matches[1]);
                        } else {
                            $timestamp_thumb="";
                        }
                        $path=self::getMediaForce($device['thumbnail'].'.jpg', $this->getId(),"thumbnail".$timestamp_thumb,"jpg",false);
                    }
                }

           		$pathRandom=trim(network::getNetworkAccess(config::byKey('blink_base_url', 'blink_camera'), '', '', false), '/').str_replace(" ","%20",self::GET_RESOURCE.$path."&".blink_camera::generateRandomString());
          		if (isset($path) && $path <> "") {
          		}
          		$this->setConfiguration("last_camera_thumb_time",$newtime);
          		$this->setConfiguration("camera_thumb_url",$pathRandom);
                $this->checkAndUpdateCmd('camera_thumb_url',$pathRandom);
                $this->checkAndUpdateCmd('camera_thumb_path',$path);
                $path=$pathRandom;

			} else {
          		$path= $this->getConfiguration("camera_thumb_url");
	      		//self::logdebug('getCameraThumbnail (Camera id:'.$this->getId().')- not need to refresh thumbnail URL- previous time: '.$lastThumbnailTime.' - new time:'.$newtime.' - path:'.$path);
        	}
		}
        self::logdebug('blink_camera->getCameraThumbnail() '.$this->getId().' END '.$path );
		return $path;
	}

    public function getVideoList(int $page=1)
    {
        if ($this->getConfiguration('storage')=='local') {

            $result=$this->getVideoListLocal($page);
        } else {
            $result=$this->getVideoListCloud($page);
        }
        //$folderJson=__DIR__.'/../../medias/'.$this->getId().'/getVideoList_'.$this->getConfiguration('storage').'.json';
        //file_put_contents($folderJson,$result);
        return json_decode($result,true);        
    }
    // Nombre d'éléments de la dernière page de clips demandée (toutes caméras confondues, avant filtrage
    // par caméra) et indicateur de présence d'une page suivante.
    public static $_lastCloudRawCount = -1;
    public static $_lastCloudHasMore = false;
    // Cache court (secondes) des pages de clips, par compte et par page.
    const MEDIA_PAGE_CACHE_TTL = 60;
    // Depuis fin novembre 2026, Blink n'alimente plus /api/v2/.../media/changed : l'application utilise
    // POST /api/v4/accounts/{id}/media (pagination par curseur "pagination_key", 200 clips par page).
    const V4_MEDIA_START_TIME = '1970-01-01T00:00:00+0000';
    private static $_mediaPageCache = array();

    /**
     * Ne garde que le chemin (+ requête) d'une URL de média renvoyée par Blink. Le jeton d'accès n'est ainsi
     * jamais envoyé à un autre hôte que l'API Blink. Retourne '' si l'URL est inutilisable.
     */
    private static function mediaUrlToPath($url): string {
        $url = (string) $url;
        if ($url === '') { return ''; }
        $parts = parse_url($url);
        if ($parts === false || empty($parts['path'])) { return ''; }
        $path = $parts['path'] . (isset($parts['query']) ? '?' . $parts['query'] : '');
        if ($path[0] !== '/' || substr($path, 0, 2) === '//') { return ''; }
        return $path;
    }

    /**
     * Une page de clips cloud (toutes caméras du compte) via l'API v4, normalisée au format historique
     * (id, created_at, deleted, source, device_id, device_name, network_id, media, thumbnail).
     * @return array|null ['media' => array, 'more' => bool, 'next' => mixed] ou null en cas d'erreur d'appel
     */
    private static function fetchV4MediaPage(string $email, int $page) {
        if ($page < 1) { return null; }
        $cacheKey = $email . '|' . $page;
        $now = time();
        if (isset(self::$_mediaPageCache[$cacheKey]) && ($now - self::$_mediaPageCache[$cacheKey]['t']) < self::MEDIA_PAGE_CACHE_TTL) {
            return self::$_mediaPageCache[$cacheKey]['data'];
        }
        $accId = self::getConfigBlinkAccount($email, 'accountId');
        if (!$accId) { return null; }
        $query = array('start_time' => self::V4_MEDIA_START_TIME);
        if ($page > 1) {
            $prev = self::fetchV4MediaPage($email, $page - 1);
            if ($prev === null) { return null; }
            if (empty($prev['more'])) {
                return array('media' => array(), 'more' => false, 'next' => null);
            }
            $query['pagination_key'] = $prev['next'];
        }
        $res = self::apiCall($email, 'POST', '/api/v4/accounts/' . $accId . '/media?' . http_build_query($query), [], 'queryGet');
        if ($res['status'] !== 200 || !is_array($res['body']) || !isset($res['body']['media']) || !is_array($res['body']['media'])) {
            self::logdebug('fetchV4MediaPage page=' . $page . ' ERROR status=' . $res['status'] . ' error=' . ($res['error'] ?? '-'));
            return null;
        }
        $items = array();
        $min = null; $max = null;
        foreach ($res['body']['media'] as $m) {
            if (!is_array($m) || empty($m['id']) || empty($m['created_at'])) { continue; }
            if (isset($m['type']) && $m['type'] !== 'video') { continue; }
            $mediaPath = self::mediaUrlToPath($m['media'] ?? '');
            if ($mediaPath === '') { continue; }
            $created = (string) $m['created_at'];
            if ($min === null || strcmp($created, $min) < 0) { $min = $created; }
            if ($max === null || strcmp($created, $max) > 0) { $max = $created; }
            $items[] = array(
                'id'          => (string) $m['id'],
                'created_at'  => $created,
                'deleted'     => !empty($m['deleted']),
                'source'      => (string) ($m['source'] ?? ($m['event_type'] ?? '')),
                'device_id'   => (string) ($m['device_id'] ?? ''),
                'device_name' => (string) ($m['device_name'] ?? ''),
                'network_id'  => (string) ($m['network_id'] ?? ''),
                'media'       => $mediaPath,
                'thumbnail'   => self::mediaUrlToPath($m['thumbnail'] ?? ''),
            );
        }
        $next = $res['body']['pagination_key'] ?? null;
        $more = ($next !== null && $next !== '' && (!isset($query['pagination_key']) || $next !== $query['pagination_key']));
        $data = array('media' => $items, 'more' => $more, 'next' => $next);
        self::$_mediaPageCache[$cacheKey] = array('t' => $now, 'data' => $data);
        self::logdebug('fetchV4MediaPage page=' . $page . ' clips=' . count($items) . ' oldest=' . ($min ?? '-') . ' newest=' . ($max ?? '-') . ' more=' . ($more ? 'yes' : 'no'));
        return $data;
    }

    /**
     * Page de clips (toutes caméras confondues) pour forceCleanup. null si non connecté ou erreur d'appel.
     */
    public function getCloudMediaPageRaw(int $page) {
        $email = $this->getConfiguration('email');
        if (!self::isConnected($email) || !$this->isConfigured()) { return null; }
        try {
            return self::fetchV4MediaPage($email, $page);
        } catch (Exception $e) {
            self::logdebug('getCloudMediaPageRaw error: ' . $e->getMessage());
            return null;
        }
    }

    public function getVideoListCloud(int $page=1)
    {
        $email = $this->getConfiguration("email");
        $jsonstr="erreur_cloud";
        self::$_lastCloudRawCount = -1;
        self::$_lastCloudHasMore = false;
        if (self::isConnected($email) && $this->isConfigured()) {
            try {
                $pageData = self::fetchV4MediaPage($email, $page);
            } catch (Exception $e) {
                self::logdebug('An error occured during Blink Cloud call (media list page ' . $page . ') - ERROR:' . $e->getMessage());
                return $jsonstr;
            }
            if ($pageData !== null) {
                self::$_lastCloudRawCount = count($pageData['media']);
                self::$_lastCloudHasMore = $pageData['more'];
                $jsonstr = $this->reformatVideoDatas($pageData);
            }
            return $jsonstr;
        }
	}
    public function getVideoListLocal($page)
    { 
        $network_id = $this->getConfiguration("network_id");
        $camera_id = $this->getConfiguration("camera_id");
        $email = $this->getConfiguration("email");
        $result="erreur_local";
        if (self::isConnected($email) && $this->isConfigured()) {
            $_accountBlink=self::getConfigBlinkAccount($email,'accountId');
            $_regionBlink=self::getConfigBlinkAccount($email,'region');
            $syncId=$this->getConfiguration('sync_id');
            $lastManifest=$this->getConfiguration('manifest');
            $cameraApiName=$this->getConfiguration('camera_name');

            if (!$syncId =="") {
                self::logdebug('getVideoListLocal '.$this->getName().' syncId=: '.$syncId .' - lastManifest:'.$lastManifest);
                //if (!isset($lastManifest) || $lastManifest=='') {
                $lastRequestTime=(int) $this->getConfiguration('manifest_timestamp');
                if ((date_timestamp_get(date_create())-$lastRequestTime) > 10) {
                    $this->requestNewManifest($_accountBlink,$network_id,$syncId);
                }
                //}
                $lastManifest=$this->getConfiguration('manifest');
                if (isset($lastManifest) && $lastManifest!=='') {
    //jeedomUtils.sleep(1);
    self::logdebug('getVideoListLocal '.$this->getName().' ('.$cameraApiName.') Phase 1 : '.print_r($lastManifest,true));
                    $url_manifest='/api/v1/accounts/'.$_accountBlink.'/networks/'.$network_id.'/sync_modules/'.$syncId.'/local_storage/manifest';
                    $url_manifest_req=$url_manifest.'/request';
                    $url=$url_manifest_req.'/'.$lastManifest;
                    try {
                        $jsonrep=self::queryGet($url,$email);
                    } catch (TransferException $e) {
                        if (null !=$e->getMessage())
                        {
                            $jsonException=json_decode($e->getMessage());
                            if (isset($jsonException['code']) && $jsonException['code']==2102) {
                                self::logdebug('MANIFEST STALE (syncId: '.$syncId.'): '.$lastManifest);
                                $this->requestNewManifest($_accountBlink,$network_id,$syncId);
                                $lastManifest=$this->getConfiguration('manifest');
                            } else if (isset($jsonException['code']) && $jsonException['code']==1700) {
                                self::logdebug('MANIFEST RETRIEVAL ERROR (syncId: '.$syncId.'): '.$lastManifest);
                            } else {
                                self::logdebug('An error occured during GET MANIFEST (syncId: '.$syncId.'): '.$lastManifest. ' - ERROR:'.print_r($e->getMessage(), true));
                            }
                        }             
                        $url=$url_manifest_req.'/'.$lastManifest;
                        try {
                            //jeedomUtils.sleep(5);
                            $jsonrep=self::queryGet($url,$email);
                        } catch (TransferException $e) {
                            self::logdebug('An error occured during RETRY OF GET MANIFEST (syncId: '.$syncId.'): '.$lastManifest. ' - ERROR:'.print_r($e->getMessage(), true));
                            unset($jsonrep);
                        }
                    }
                    if (isset($jsonrep)) {
    //$folderJson=__DIR__.'/../../medias/'.$this->getId().'/getlistvideolocal_ph2.json';
    //file_put_contents($folderJson,json_encode($jsonrep));
                        self::logdebug('getVideoListLocal '.$this->getName().' ('.$cameraApiName.') ('.self::cleanSpecialCharacters(str_replace(" ","",strtolower($cameraApiName)),'').') Phase 2 : '.print_r($jsonrep,true));
                        $manifest_id=$jsonrep['manifest_id'];
                        if (isset($manifest_id)) {
                            $result= array();
                            $idx=0;
                            foreach ($jsonrep['clips'] as $clip) {
                                if (strtolower($clip['camera_name'])===self::cleanSpecialCharacters(str_replace(" ","",strtolower($cameraApiName)),'')) {
                                    $clip['media']=$clip['id'];
                                    $clip['thumbnail']=$clip['id'];
                                    $clip['deleted']=(bool) 0;
                                    $clip['source']="-";
                                    $clip['device_id']=$this->getConfiguration('camera_id');
                                    $clip['device_name']=$clip['camera_name'];
                                    $result[$idx]=$clip;
                                    $idx++;
                                }
                            }
                            if ($idx>0) {
                                //$folderJson=__DIR__.'/../../medias/'.$this->getId().'/getlistvideolocal_result.json';
                                //file_put_contents($folderJson,json_encode($result));
                                self::logdebug('getVideoListLocal '.$this->getName().' ('.$cameraApiName.') result  : '.print_r($result,true));
                                return json_encode($result);
                            } else {
                                $result="no video";
                            }
                            
                        } else {
                            self::logdebug('getVideoListLocal pas de manifest !');
                        }
                    } else {
                        self::logdebug('getVideoListLocal pas de réponse de API manifest !');
                    }
                } else {
                    self::logdebug('getVideoListLocal pas de réponse de API manifest REQUEST !');
                }
            } else {
                self::logdebug('getVideoListLocal syncID not found !');
            }
        }
        return json_encode($result);
    }

    function requestNewManifest($_accountBlink,$network_id,$syncId) {
           $email = $this->getConfiguration("email");
            self::logdebug('REQUEST NEW MANISFEST for syncId: '.$syncId);
            $flagToRelease=self::checkAndGetLock('requestNewManifest-syncId-'.$syncId);
            $url_manifest='/api/v1/accounts/'.$_accountBlink.'/networks/'.$network_id.'/sync_modules/'.$syncId.'/local_storage/manifest';
            $url_manifest_req=$url_manifest.'/request';
            try {
                $jsonReqManisfest=self::queryPost($url_manifest_req,"{}",$email);
                //$folderJson=__DIR__.'/../../medias/'.$this->getId().'/requestNewManifest_ph1.json';
                //file_put_contents($folderJson,json_encode($jsonReqManisfest));
                $this->setConfiguration('manifest',$jsonReqManisfest['id']);
                $this->setConfiguration('manifest_timestamp',date_timestamp_get(date_create()));
                self::logdebug('FOUND NEW MANISFEST for syncId: '.$syncId.' New manisfest id: '.$jsonReqManisfest['id']);
                self::propagateManifest($syncId,$jsonReqManisfest['id']);
                self::releaseLock($flagToRelease);
            } catch (Exception $e) {
                self::logdebug('An error occured during Blink Cloud call POST : '.$url_manifest_req. ' - ERROR:'.print_r($e->getMessage(), true));
                if (method_exists($e,'getResponse')) {
                    $responseJson = json_decode('{code="999"}');
                    $response = $e->getResponse();
                    if (is_null($response)==false) {
                        $responseJson = json_decode($response->getBody()->getContents(),true);
                    }
                    if($responseJson['code']===307) {
        //                        sleep(5);
        //                        self::releaseLock('getVideoListLocal-syncId-'.$syncId);
        //                        self::checkAndGetLock('getVideoListLocal-syncId-'.$syncId,10);
        //                        $jsonReqManisfest=self::queryPost($url_manifest_req);
                    };
                }
                self::releaseLock($flagToRelease);
            }
    }
    public static function propagateManifest($syncId,$newManisfetId) {
        $eqLogics = self::byType('blink_camera', true);
        foreach ($eqLogics as $cam) {
            if ($syncId==$cam->getConfiguration('sync_id')) {
                $cam->setConfiguration('manifest',$newManisfetId);
                $cam->setConfiguration('manifest_timestamp',date_timestamp_get(date_create()));
                self::logdebug('NEW MANISFEST PROPAGATED TO: '.$cam->getName().' - '.$cam->getId().' - New manisfest id: '.$newManisfetId);
            }
        }
    }

    public function requestNewMediaCamera($type="clip")
    {
        return $this->requestNewMedia($type,"camera");
    }
    public function requestNewMediaDoorbell($type="clip")
    {
        return $this->requestNewMedia($type,"doorbells");
    }
    public function requestNewMediaMini($type="clip")
    {
        return $this->requestNewMedia($type,"owl");
    }
	public function requestNewMediaMini2($type="clip")
    {
        return $this->requestNewMedia($type,"hawk");
    }
	public function requestNewMedia($type="clip",$typeDevice="camera")
    {
        $email = $this->getConfiguration("email");
        $jsonrep=json_decode('["message":"erreur"]');
        if (($type==="clip" || $type ==="thumbnail" ) &&self::isConnected($email) && $this->isConfigured()) {
            $_accountBlink=self::getConfigBlinkAccount($email,'accountId');
                    // Resolve URL segment via the central device-type map. Legacy callers
                    // pass "camera"/"owl"/"hawk"/"doorbells" — translate them all.
                    $networkId = $this->getConfiguration('network_id');
                    $cameraId  = $this->getConfiguration('camera_id');
                    if ($typeDevice === 'owl' || $typeDevice === 'hawk') {
                        $url = '/api/v1/accounts/'.$_accountBlink.'/networks/'.$networkId.'/owls/'.$cameraId.'/'.$type;
                    } else if ($typeDevice === 'doorbells' || $typeDevice === 'lotus') {
                        $url = '/api/v1/accounts/'.$_accountBlink.'/networks/'.$networkId.'/doorbells/'.$cameraId.'/'.$type;
                    } else {
                        $url = '/network/'.$networkId.'/camera/'.$cameraId.'/'.$type;
                    }
                    self::logDebugBlinkAPIRequest("CALL[requestNewMedia]: --> ");
                try {
                    $jsonrep=self::queryPost($url,"{}",$email);
                } catch (TransferException $e) {
                    self::logdebug('An error occured during Blink Cloud call: '.$url. ' - ERROR:'.print_r($e->getMessage(), true));
                    $responseJson = json_decode('{code="999"}');
                    $response = $e->getResponse();
                    if (is_null($response)==false) {
                        $responseJson = json_decode($response->getBody()->getContents(),true);
                    }
                    if (isset($responseJson['message'])) {
                        self::logDebugBlinkResponse($responseJson['message']);
                    }
                    return false;
                }
            return $jsonrep;
        }
	}


    public function forceCleanup($download=false)
    {
        $email = $this->getConfiguration("email");
        $nbMax= (int) config::byKey('nb_max_video', 'blink_camera');
        if ($nbMax <= 0) {
            $nbMax=-1;
        }
        $cptVideo=0;
        $existingFilesOnJeedom = is_dir($this->getMediaDir()) ? scandir($this->getMediaDir(),SCANDIR_SORT_DESCENDING) : array();
        $fileToDelete =array();
        $fileOnCloudAndOnJeedom =array();
        $fileToDownload =array();
        $fileCloud =array();
        $fileCloudThumb =array();
        $fileToKeep=array();
        $fileToKeep[]="last.mp4";
        $fileToKeep[]="thumbnail.jpg";
        if ($this->isConnected($email)) {
            $storage=$this->getConfiguration('storage');
            $networkId=(string)$this->getConfiguration('network_id');
            $cameraId=(string)$this->getConfiguration('camera_id');

            if ($storage=='local') {
                // Stockage USB : un seul "page=1" possible via getVideoList, on garde l'ancien chemin.
                $videosJson=$this->getVideoList(1);
                if (is_array($videosJson)) {
                    foreach ($videosJson as $videoApi) {
                        $filename=$videoApi['id'].'-'.self::getDateJeedomTimezone($videoApi['created_at']).'.mp4';
                        if (!array_key_exists($filename, $fileToDownload)) {
                            $fileToDownload[$filename]=$videoApi['media'];
                            $thumbName=$videoApi['id'].'-'.self::getDateJeedomTimezone($videoApi['created_at']).'.jpg';
                            $fileCloudThumb[$thumbName]=$videoApi['thumbnail'];
                            if (in_array($filename, $existingFilesOnJeedom, true)) {
                                $fileOnCloudAndOnJeedom[]=$filename;
                            }
                            if (in_array($thumbName, $existingFilesOnJeedom, true)) {
                                $fileOnCloudAndOnJeedom[]=$thumbName;
                            }
                        }
                    }
                }
            } else {
                // Cloud : parcours direct de la liste des clips v4 (ordre décroissant côté Blink)
                // et arrêt dès qu'on a nbMax vidéos pour CETTE caméra. Les pages précédentes
                // peuvent contenir 0 vidéo Porche (autres caméras très actives) sans nous
                // arrêter — seule une page totalement vide signale la fin de pagination.
                $pageMax=200; // garde-fou
                $emptyApiPagesInARow=0;
                $listingFailed=false;
                $targetCount=$nbMax > 0 ? $nbMax : PHP_INT_MAX;
                for ($page=1;$page<=$pageMax;$page++) {
                    $rawPage=$this->getCloudMediaPageRaw($page);
                    if ($rawPage === null) {
                        self::logdebug('forceCleanup: API error on page '.$page.', stopping (no local file will be deleted)');
                        $listingFailed=true;
                        break;
                    }
                    $rawCount=isset($rawPage['media']) && is_array($rawPage['media']) ? count($rawPage['media']) : 0;
                    if ($rawCount === 0) {
                        // Page vide : fin de pagination s'il n'y a plus de curseur, sinon on continue
                        // (une page vide peut précéder des pages contenant des clips).
                        $emptyApiPagesInARow++;
                        if (empty($rawPage['more']) || $emptyApiPagesInARow >= 10) {
                            self::logdebug('forceCleanup: end of Blink pagination at page '.$page);
                            break;
                        }
                        continue;
                    }
                    $emptyApiPagesInARow=0;
                    $addedThisPage=0;
                    foreach ($rawPage['media'] as $videoApi) {
                        if ((string)$videoApi['network_id'] !== $networkId) { continue; }
                        if ((string)$videoApi['device_id']  !== $cameraId)  { continue; }
                        if (!isset($videoApi['deleted']) || $videoApi['deleted']) { continue; }
                        $filename=$videoApi['id'].'-'.self::getDateJeedomTimezone($videoApi['created_at']).'.mp4';
                        if (array_key_exists($filename, $fileToDownload)) { continue; }
                        $fileToDownload[$filename]=$videoApi['media'];
                        $cptVideo++;
                        $addedThisPage++;
                        $thumbName=$videoApi['id'].'-'.self::getDateJeedomTimezone($videoApi['created_at']).'.jpg';
                        $fileCloudThumb[$thumbName]=isset($videoApi['thumbnail']) ? $videoApi['thumbnail'] : '';
                        if (in_array($filename, $existingFilesOnJeedom, true)) {
                            $fileOnCloudAndOnJeedom[]=$filename;
                        }
                        if (in_array($thumbName, $existingFilesOnJeedom, true)) {
                            $fileOnCloudAndOnJeedom[]=$thumbName;
                        }
                        if ($cptVideo >= $targetCount) { break; }
                    }
                    self::logdebug('forceCleanup page '.$page.' raw='.$rawCount.' addedForCamera='.$addedThisPage.' totalForCamera='.$cptVideo);
                    if ($cptVideo >= $targetCount) {
                        // On a déjà les N plus récentes pour cette caméra, on s'arrête.
                        break;
                    }
                    if (empty($rawPage['more'])) {
                        break; // dernière page Blink
                    }
                }
                if ($listingFailed) {
                    // Liste incomplète : on ne supprime rien localement.
                    $existingFilesOnJeedom=array();
                }
            }
            //self::logdebug( 'blink_camera->forceCleanup() Videos listed on cloud : '. count($fileToDownload));
                   
            $cptVideo=0;

            // TELECHARGEMENT DES FICHIERS MANQUANTS
            // Trier par clé (filename = "<id>-<YYYY-MM-DD_HHMMSS>.mp4") décroissant
            // pour que les N plus récentes vidéos soient en tête lorsque nb_max_video > 0.
            $fileToDownload=array_unique($fileToDownload);
            krsort($fileToDownload);
            
            // Récupération des videos
            foreach ($fileToDownload as $filename => $urlMedia) {
                if ($nbMax>0 && $cptVideo>=$nbMax) {
                    break;
                } 
                if (array_search($filename, $fileOnCloudAndOnJeedom) === false) {
                    if ($download) { // Si demandé, on télécharge les vidéos disponibles
                        $path=$this->getMedia($urlMedia, $this->getId(), $filename);
                        //self::logdebug( 'blink_camera->forceCleanup() download file: '. $filename);
                        $filenameThumb=str_replace(".mp4",".jpg",$filename);
                        // Fix du 29 03 2022 : 
                        //$path=$this->getMedia($fileCloudThumb[$filenameThumb], $this->getId(), $filenameThumb);                        
                        $path=$this->getMedia($fileCloudThumb[$filenameThumb], $this->getId(), $filenameThumb,"jpg");                        
                        //self::logdebug( 'blink_camera->forceCleanup() download file: '. $filenameThumb);
                    }
                }
                $fileToKeep[]=$filename;
                $fileToKeep[]=str_replace(".mp4",".jpg",$filename);
                $cptVideo++;
            }

            // SUPPRESSION DES FICHIERS QUI NE SONT PLUS SUR CLOUD
            $cptVideo=0;
            foreach ($existingFilesOnJeedom as $file) {
                // On conserve les  "nbMax" derniers fichiers dans le cas du stockage local 
                // existingFilesOnJeedom etant classé par ordre décroissant de nom (et donc date)
                if ($storage=='local'){
                    if ($nbMax>0 && $cptVideo>=$nbMax) {
                        break;
                    } 
                    $fileToKeep[]=$file;
                    $cptVideo++;
                }
                if (array_search($file, $fileToKeep) === false) {
                    if ($file!=="." && $file!=="..") {
                        // On ne supprime pas les thumbnail de camera
                        if (preg_match("#.*".self::PREFIX_THUMBNAIL."-.*\.jpg$#",strtolower($file))!==1){
                            $fileToDelete[]=$file;
                        }
                    }
                }
            }
        }

        // Nettoyage des fichiers du dossier medias
        foreach ($fileToDelete as $file) {
            if ($file!=="." && $file!=="..") {
                //self::logdebug( 'blink_camera->forceCleanup() Delete file: '. $this->getMediaDir().'/'.$file);
                self::deleteMedia($this->getMediaDir().'/'.$file);
            }
        }

        $temp =$this->getLastEvent(false);
        //self::getMedia($temp['media'], $this->getId(), 'last','mp4');
        $info = $this->getCmd(null, 'source_last_event');
        if (is_object($info)) {
            $this->checkAndUpdateCmd('source_last_event', $temp['source']);
        }
		// récup thumbnail de la caméra
		$this->getCameraThumbnail(true);
    }

    public function getLastEvent($include_deleted=false)
    {
        self::logdebug('blink_camera->getLastEvent() '.$this->getName().' START');
        // L'ordre des clips renvoyés par Blink n'est pas garanti chronologique d'une page à l'autre :
        // on parcourt les pages (jusqu'à la dernière ou en erreur) et on garde le clip le plus récent.
        $storage=$this->getConfiguration('storage');
        $pageMax=10;
        if ($storage=='local') {
            $pageMax=1;
        }
        $pagesScanned=0;
        $lastPage=0;
        for ($page=1;$page<=$pageMax;$page++) {
            $jsonvideo=$this->getVideoList($page);
            $pagesScanned++;
            if (isset($jsonvideo) && is_array($jsonvideo)) {
                foreach ($jsonvideo as $event) {
                    if ($storage=='local' || $include_deleted || $event['deleted']===false) {
                        if (!isset($last_event) || $last_event['created_at']<$event['created_at']) {
                            $last_event=$event;
                            $lastPage=$page;
                        }
                    }
                }
            }
            if ($storage=='local') {
                break;
            }
            // Fin de pagination (plus de curseur) ou erreur d'appel
            if (!self::$_lastCloudHasMore) {
                break;
            }
        }
        if (isset($last_event)) {
            self::logdebug('blink_camera->getLastEvent() '.$this->getName().' pages='.$pagesScanned.' newest on page='.$lastPage);
            self::logdebug('blink_camera->getLastEvent() '.$this->getName().' return an event:'.$last_event['created_at']);
            self::logdebug('blink_camera->getLastEvent() '.$this->getName().' return an event:'.$last_event['media']);
            self::getMedia($last_event['media'], $this->getId(), 'last','mp4');
            return $last_event;
        }
        return null;
    }

  private static function generateRandomString($length = 10) {
    $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $charactersLength = strlen($characters);
    $randomString = '';
    for ($i = 0; $i < $length; $i++) {
        $randomString .= $characters[rand(0, $charactersLength - 1)];
    }
    return $randomString;
	}
  
    public function getLastEventDate($ignorePrevious=false)
    {
        self::logdebug('blink_camera->getLastEventDate() START');
        if ($this->isConfigured()) {
            $event = $this->getLastEvent(false);
            self::logdebug('blink_camera->getLastEventDate() POST getLastEvent');
            if (!isset($event)) {
                self::logdebug('blink_camera->getLastEventDate() '.$this->getId().' pas d\'event');
                /*
                $this->checkAndUpdateCmd('last_event', "-");
                $this->checkAndUpdateCmd('thumb_path',"-");
                $this->checkAndUpdateCmd('thumb_url',"-");
                $this->checkAndUpdateCmd('clip_path',"-");
                $this->checkAndUpdateCmd('clip_url',"-");
                */
            } else {
                self::logdebug('blink_camera->getLastEventDate() '.$this->getId().' event trouvé');
                $infoCmd=$this->getCmd(null, 'last_event');
                if (is_object($infoCmd) && isset($event)) {
                    $previous=$infoCmd->execCmd();
                    self::logdebug('blink_camera->getLastEventDate() '.$this->getId().' previous='.$previous);
                    $new=self::getDateJeedomTimezone($event['created_at']);
                    self::logdebug('blink_camera->getLastEventDate() '.$this->getId().' new='.$new);
                    $infoCmd=$this->getCmd(null, 'clip_path');
                    $clip_path=$infoCmd->execCmd();
                    if ((isset($new) && $new!="" && ($new>$previous || $ignorePrevious)) || $clip_path==blink_camera::ERROR_IMG) {
                        self::logdebug('New event detected:'.$new. ' (previous:'.$previous.')');
                        $this->checkAndUpdateCmd('last_event', $new);
                        $pathThumb=self::getMedia($event['thumbnail'],$this->getId(),$event['id'].'-'.self::getDateJeedomTimezone($event['created_at']),'jpg');
                        $this->checkAndUpdateCmd('thumb_path',$pathThumb);
                        $urlThumb=trim(network::getNetworkAccess(config::byKey('blink_base_url', 'blink_camera'), '', '', false), '/').str_replace(" ","%20",self::GET_RESOURCE.$pathThumb);
                        $this->checkAndUpdateCmd('thumb_url',$urlThumb);
                        $pathLastVideo=self::getMedia($event['media'],$this->getId(),$event['id'].'-'.self::getDateJeedomTimezone($event['created_at']));
                        if ($pathLastVideo!=='') {
                            $this->checkAndUpdateCmd('clip_path',$pathLastVideo);
                            $urlLastVideo=trim(network::getNetworkAccess(config::byKey('blink_base_url', 'blink_camera'), '', '', false), '/').str_replace(" ","%20",self::GET_RESOURCE.$pathLastVideo);
                            $this->checkAndUpdateCmd('clip_url',$urlLastVideo);
                        }
                    }
                }
                $info = $this->getCmd(null, 'source_last_event');
                if (is_object($info) && isset($event)) {
                    //self::logdebug('blink_camera->getLastEvent() init last event source '.print_r($event,true) );
                    $this->checkAndUpdateCmd('source_last_event', $event['source']);
                }
            }
            self::logdebug('blink_camera->getLastEventDate() '.$this->getId().' recalcul vignette START '.print_r($event,true) );
            //Recalcul de la vignette à afficher
            $facteur= (float) config::byKey('blink_size_thumbnail', 'blink_camera');
            if ($facteur<=0) {
                $hauteurVignette='width="100%"';
                $largeurVignette='width="100%"';
            } else {
                $hauteurVignette='height="'.(720*$facteur).'"';
                $largeurVignette='width="'.(1280*$facteur).'"';    
            }
            $urlLine ='<img src="#urlFile#" '.$largeurVignette.' '. $hauteurVignette.' class="vignette" style="display:block;padding:5px;" data-eqLogic_id="'.$this->getId().'"/>';
            $config_thumb=config::byKey('blink_dashboard_content_type', 'blink_camera');
            
            if ($config_thumb==="1" && $this->getBlinkDeviceType()!=="owlZZ") {
                // On affiche la vignette de la caméra
                $this->getCameraThumbnail();
              	$thumbUrlCmd=$this->getCmd(null, 'camera_thumb_path');
          	  	$urlFile=$thumbUrlCmd->execCmd();
            } else if ($config_thumb==="3") {
                $clipUrlCmd=$this->getCmd(null, 'clip_path');
                $urlFile=$clipUrlCmd->execCmd();
                //On affiche la video
                $urlLine ='<video class="displayVideo vignette" '. $hauteurVignette.' controls data-src="#urlFile#" style="display:block;padding:5px;cursor:pointer"><source src="#urlFile#">Your browser does not support the video tag.</video>';
            } else  {
                $thumbUrlCmd=$this->getCmd(null, 'thumb_path');
                $urlFile=$thumbUrlCmd->execCmd();
                //On affiche la vignette de la derniere video
            }
            $fileExists=blink_camera::searchForFile(dirname(__FILE__) . '/../../../..'.$urlFile);
            if ($fileExists==false)
            {              
                $urlFile="-";         
            }
            if (($urlFile ==="-" || $urlFile ==="") && $config_thumb !== 1) {
                $urlLine ='<img src="#urlFile#" '.$largeurVignette.' '. $hauteurVignette.' class="vignette" style="display:block;padding:5px;" data-eqLogic_id="'.$this->getId().'"/>';
                if ((boolean) config::byKey('fallback_to_thumbnail', 'blink_camera')) {
                    $this->getCameraThumbnail();
                   	$thumbUrlCmd=$this->getCmd(null, 'camera_thumb_path');
              	  	$urlFile=$thumbUrlCmd->execCmd();
                } else {
                    $urlFile=self::getNoEventImg();
                }
            }
            if (!isset($urlFile) || $urlFile ==="") {
                $urlFile=self::getNoEventImg();
            }
            if ($urlFile!==self::getNoEventImg()) {
                $urlFile=self::GET_RESOURCE.$urlFile;
            }
            $replace['#urlFile#']=$urlFile;
            self::logdebug('blink_camera->getLastEventDate() '.$this->getId().' recalcul vignette END '.print_r($replace,true) );
            $this->checkAndUpdateCmd('thumbnail',template_replace($replace, $urlLine));
        }
        self::logdebug('blink_camera->getLastEventDate() '.$this->getId().' END');
	}
	public function refreshCameraInfos($callOrig="") {
        $email=$this->getConfiguration('email');
		if ($this->isConfigured()&& $this->isConnected($email)) {
            $this->getCameraThumbnail();
            //$this->emptyCacheWidget();
            
            if ($this->getBlinkDeviceType()!=="owl" && $this->getBlinkDeviceType()!=="hawk" && $this->getBlinkDeviceType()!=="lotus") {
                $datas=$this->getCameraInfo();
                $cameraStatus = (isset($datas['message']) == false && isset($datas['camera_status']) && is_array($datas['camera_status']))
                    ? $datas['camera_status'] : null;
                if ($cameraStatus === null) {
                    // Réponse absente ou incomplète : on garde les dernières valeurs connues de
                    // pile et Wi-Fi plutôt que d'écrire 1 % / 0 (et de lever une fausse alerte pile).
                    self::logdebug('refreshCameraInfos() '.$this->getConfiguration('camera_id').' - infos caméra indisponibles, pile/Wi-Fi non mis à jour : '.substr(print_r($datas,true), 0, 300));
                } else {
                   /* // MAJ Température 
                    $tempe=(float) $datas['camera_status']['temperature'];
                    self::logdebug('refreshCameraInfos() '.$this->getConfiguration('camera_id').' - temperature = '.print_r($tempe,true));
                    $blink_tempUnit=config::byKey('blink_tempUnit', 'blink_camera');
                    if ($blink_tempUnit==="C") {
                        $tempe =($tempe - 32) / 1.8;
                    }
                   
                    $this->checkAndUpdateCmd('temperature', $tempe);
                    $this->setConfiguration('camera_temperature',$tempe);
                    */
                    self::logdebug('refreshCameraInfos() cameraInfo '.$this->getConfiguration('camera_id').' - cameraInfo: = '.print_r($datas,true));
                    
                    $ac_power=(boolean) ($cameraStatus['ac_power'] ?? false);
                    // MAJ Power 
                    if (!$ac_power && isset($cameraStatus['battery_voltage']) && is_numeric($cameraStatus['battery_voltage']) && (float) $cameraStatus['battery_voltage'] > 0) {
                        $power=(float) $cameraStatus['battery_voltage'];
                        //$this->checkAndUpdateCmd('power', ($power/100));
                        $this->setConfiguration('camera_voltage',($power/100));
                        $power_full=170;
                        $power_empty=135;
                        if ($power>=$power_full) {
                            $battery = 100;
                        } else if ($power<=$power_full && $power>=$power_empty) {
                            $battery = ceil(($power*100)/$power_full);
                        } else {
                            $battery = 1;
                        }
                        $this->checkAndUpdateCmd('battery', $battery);
                        $this->setConfiguration('battery',$battery);
                        $this->batteryStatus($battery);
                        $this->setConfiguration('noBatterieCheck', 0);
                    } else if ($ac_power) {
                        $this->checkAndUpdateCmd('battery', '');
                        //$this->checkAndUpdateCmd('power', '');
                        $this->setConfiguration('battery',100);
                        $this->batteryStatus(100);
                        $this->setConfiguration('noBatterieCheck', 1);
                    }
                    // MAJ WIFI (0 = valeur absente côté Blink, on ne l'écrit pas)
                    if (isset($cameraStatus['wifi_strength']) && is_numeric($cameraStatus['wifi_strength']) && (float) $cameraStatus['wifi_strength'] != 0) {
                        $wifi=(float) $cameraStatus['wifi_strength'];
                        $this->checkAndUpdateCmd('wifi_strength', $wifi);
                        $this->setConfiguration('camera_wifi',$wifi);
                    }
                }
            } else {
                $this->checkAndUpdateCmd('battery', 100);
                //$this->checkAndUpdateCmd('power', 100);    
                $this->setConfiguration('battery',100);
                $this->batteryStatus(100);
                $this->setConfiguration('noBatterieCheck', 1);
            }
            $datas=self::getHomescreenData("refreshCameraInfos - ".$callOrig,$email);
            if (isset($datas['message']) ==false) {
                $this->setConfiguration('storage', 'cloud');
                if (isset($datas['cameras'])) {
                    foreach($datas['cameras'] as $camera) {
                        if ($camera['id']==$this->getConfiguration('camera_id')) {
                            self::logdebug('refreshCameraInfos() CAMERA '.$this->getConfiguration('camera_name').' '.$this->getConfiguration('camera_id').' - '.print_r($camera,true));
                            if ($camera['enabled']===true) {
                                $this->checkAndUpdateCmd('arm_status_camera', 1);
                                $this->setConfiguration('camera_status',true);
                            } else 
                            {
                                $this->checkAndUpdateCmd('arm_status_camera', 0);
                                $this->setConfiguration('camera_status',false);
                            }
                            $this->setConfiguration('camera_type',$camera['type']);
                            $this->setConfiguration('camera_name',$camera['name']);
                            $this->setConfiguration('camera_battery_status',$camera['battery']);
                            $signal=$camera['signals'];
                            $tempe=(float) $signal['temp'];
                            //self::logdebug('refreshCameraInfos() '.$this->getConfiguration('camera_id').' - temperature = '.print_r($tempe,true));
                            $blink_tempUnit=config::byKey('blink_tempUnit', 'blink_camera');
                            if ($blink_tempUnit==="C") {
                                $tempe =($tempe - 32) / 1.8;
                            }
                            $this->checkAndUpdateCmd('temperature', $tempe);
                            $this->setConfiguration('camera_temperature',$tempe);
                            break;
                        }
                    }
                }
                if (isset($datas['owls'])) {
                    foreach($datas['owls'] as $camera) {
                        if ($camera['id']==$this->getConfiguration('camera_id')) {
                            self::logdebug('refreshCameraInfos() OWL '.$this->getConfiguration('camera_name').' '.$this->getConfiguration('camera_id').' - '.print_r($camera,true));
                            if ($camera['enabled']===true) {
                                $this->checkAndUpdateCmd('arm_status_camera', 1);
                                $this->setConfiguration('camera_status',true);
                            } else 
                            {
                                $this->checkAndUpdateCmd('arm_status_camera', 0);
                                $this->setConfiguration('camera_status',false);
                            }
                            $this->setConfiguration('camera_type',$camera['type']);
                            $this->setConfiguration('camera_name',$camera['name']);
                            //$this->setConfiguration('camera_battery_status',$camera['battery']);
                            break;
                        }
                    }
                }
				/*if (isset($datas['hawks'])) {
                    foreach($datas['hawks'] as $camera) {
                        if ($camera['id']==$this->getConfiguration('camera_id')) {
                            self::logdebug('refreshCameraInfos() HAWK '.$this->getConfiguration('camera_name').' '.$this->getConfiguration('camera_id').' - '.print_r($camera,true));
                            if ($camera['enabled']===true) {
                                $this->checkAndUpdateCmd('arm_status_camera', 1);
                                $this->setConfiguration('camera_status',true);
                            } else 
                            {
                                $this->checkAndUpdateCmd('arm_status_camera', 0);
                                $this->setConfiguration('camera_status',false);
                            }
                            $this->setConfiguration('camera_type',$camera['type']);
                            $this->setConfiguration('camera_name',$camera['name']);
                            //$this->setConfiguration('camera_battery_status',$camera['battery']);
                            break;
                        }
                    }
                }*/
                if (isset($datas['doorbells'])) {
                    foreach($datas['doorbells'] as $camera) {
                        if ($camera['id']==$this->getConfiguration('camera_id')) {
                            self::logdebug('refreshCameraInfos() DOORBELLS '.$this->getConfiguration('camera_name').' '.$this->getConfiguration('camera_id').' - '.print_r($camera,true));
                            if ($camera['enabled']===true) {
                                $this->checkAndUpdateCmd('arm_status_camera', 1);
                                $this->setConfiguration('camera_status',true);
                            } else 
                            {
                                $this->checkAndUpdateCmd('arm_status_camera', 0);
                                $this->setConfiguration('camera_status',false);
                            }
                            $this->setConfiguration('camera_type',$camera['type']);
                            $this->setConfiguration('camera_name',$camera['name']);
                            $this->setConfiguration('camera_battery_status',$camera['battery']);
                            $signal=$camera['signals'];
                            $batteryLevel=(float) $signal['battery'];

                            $battery=100*$batteryLevel/3;
                            $this->checkAndUpdateCmd('battery', $battery);
                            $this->setConfiguration('battery',$battery);
                            $this->batteryStatus($battery);
        
                            // MAJ WIFI
                            $wifi=100*(float) $signal['wifi']/5;
                            $this->checkAndUpdateCmd('wifi_strength', $wifi);
                            $this->setConfiguration('camera_wifi',$wifi);
                            break;
                        }
                    }
                }
                if (isset($datas['networks'])) {                
                    foreach($datas['networks'] as $network) {
                        if ($network['id']==$this->getConfiguration('network_id')) {
                            self::logdebug('refreshCameraInfos() NETWORKS '.$this->getConfiguration('camera_name').' '.$this->getConfiguration('camera_id').' - '.print_r($network,true));

                            if ($network['armed']===true) {
                                $this->checkAndUpdateCmd('arm_status', 1);
                            } else 
                            {
                                $this->checkAndUpdateCmd('arm_status', 0);
                            }
                            $this->setConfiguration('network_status',$network['armed']);
                            $this->setConfiguration('network_time_zone',$network['time_zone']);
                            $this->setConfiguration('network_name',$network['name']);
                            break;
                        }
                    }
                }
                if (isset($datas['sync_modules'])) {                
                    foreach($datas['sync_modules'] as $syncMod) {
                        if ($syncMod['network_id']==$this->getConfiguration('network_id')) {
                            self::logdebug('refreshCameraInfos() SYNC_MODULES '.$this->getConfiguration('camera_name').' '.$this->getConfiguration('camera_id').' - '.print_r($syncMod,true));
                            self::logdebug('refreshCameraInfos: '.$this->getName().' sync module - local_storage_enabled='.$syncMod['local_storage_enabled'].' - local_storage_compatible='.$syncMod['local_storage_compatible'].' - local_storage_status='.$syncMod['local_storage_status']);
                            $this->setConfiguration('storage', 'cloud');
                            if ($syncMod['local_storage_enabled'] && $syncMod['local_storage_compatible'] && $syncMod['local_storage_status']==='active') {
                                $this->setConfiguration('storage', 'local');
                            }
                            $this->setConfiguration('sync_id',$syncMod['id']);
                            self::logdebug('refreshCameraInfos: sync_id='.$syncMod['id']);
                            break;
                        }
                    }
                }
                self::logdebug('refreshCameraInfos: storage='.$this->getConfiguration('storage'));
                $this->setConfiguration('account_storage',$datas['video_stats']['storage']);
                $this->setConfiguration('account_auto_delete_days', $datas['video_stats']['auto_delete_days']);
                // save($_direct=true) : postSave() peut appeler refreshCameraInfos() (voir plus bas) ;
                // un save() normal ici redéclencherait postSave() -> boucle infinie.
                $this->save(true);
            }
		}
    }
    
    public function getMediaDir()
    {
        return __DIR__.'/../../medias/'.$this->getId();
    }
    public static function isModeEco() {
        return (boolean) config::byKey('mode_eco', 'blink_camera');
    }
    public function networkArm()
    {
        $email=$this->getConfiguration('email');
        if (self::isConnected($email) && $this->isConfigured()) {
                $url='/network/'.$this->getConfiguration('network_id').'/arm';
                try {
                    self::queryPost($url,"{}",$email);
                    //jeedomUtils.sleep(1);
                    $this->refreshCameraInfos("networkArm");
                    return true;
                } catch (TransferException $e) {
                    self::logdebug('An error occured during Blink Cloud call: '.$url. ' - ERROR:'.print_r($e->getMessage(), true));
                    $responseJson = json_decode('{code="999"}');
                    $response = $e->getResponse();
                    if (is_null($response)==false) {
                        $responseJson = json_decode($response->getBody()->getContents(),true);
                    }
                    if (isset($responseJson['message'])) {
                        self::logDebugBlinkResponse($responseJson['message']);
                    }
                    return false;
                }
        }
        return false;
    }
    public function networkDisarm()
    {
        $email=$this->getConfiguration('email');
        if (self::isConnected($email) && $this->isConfigured()) {
            $url='/network/'.$this->getConfiguration('network_id').'/disarm';
            try {
                self::queryPost($url,"{}",$email);
                //jeedomUtils.sleep(1);
                $this->refreshCameraInfos("networkDisarm");
                return true;
            } catch (TransferException $e) {
                self::logdebug('An error occured during Blink Cloud call: '.$url. ' - ERROR:'.print_r($e->getMessage(), true));
                $responseJson = json_decode('{code="999"}');
                $response = $e->getResponse();
                if (is_null($response)==false) {
                    $responseJson = json_decode($response->getBody()->getContents(),true);
                }
                if (isset($responseJson['message'])) {
                    self::logDebugBlinkResponse($responseJson['message']);
                }
            return false;
            }
        }
        return false;
    }



    public function cameraArm()
    {
        $email=$this->getConfiguration('email');
        if (self::isConnected($email) && $this->isConfigured()) {
            // BUG FIX: was 'token' instead of 'accountId' — the Mini/Mini2/Doorbell URL
            // contained the bearer token where the numeric account_id was expected,
            // making /config requests fail silently.
            $account_id=self::getConfigBlinkAccount($email,'accountId');
            $network_id=$this->getConfiguration('network_id');
            $camera_id=$this->getConfiguration('camera_id');
            $info = self::getDeviceTypeInfo($this->getBlinkDeviceType());
            if ($info['mains_arm']) {
                $url   = '/api/v1/accounts/'.$account_id.'/networks/'.$network_id.'/'.$info['url_segment'].'/'.$camera_id.'/config';
                $datas = "{\"enabled\":true}";
            } else {
                $url   = '/network/'.$network_id.'/camera/'.$camera_id.'/enable';
                $datas = "{}";
            }
            try {
                self::queryPost($url,$datas,$email);
                //jeedomUtils.sleep(1);
                $this->refreshCameraInfos("cameraArm");
                return true;
            } catch (TransferException $e) {
                self::logdebug('An error occured during Blink Cloud call: '.$url. ' - ERROR:'.print_r($e->getMessage(), true));
                $responseJson = json_decode('{code="999"}');
                $response = $e->getResponse();
                if (is_null($response)==false) {
                    $responseJson = json_decode($response->getBody()->getContents(),true);
                }
                if (isset($responseJson['message'])) {
                    self::logDebugBlinkResponse($responseJson['message']);
                }
            return false;
            }
        }
        return false;
    }

    public function cameraDisarm()
    {
        $email=$this->getConfiguration('email');
        if (self::isConnected($email) && $this->isConfigured()) {
            $account_id=self::getConfigBlinkAccount($email,'accountId');
            $network_id=$this->getConfiguration('network_id');
            $camera_id=$this->getConfiguration('camera_id');
            $info = self::getDeviceTypeInfo($this->getBlinkDeviceType());
            if ($info['mains_arm']) {
                $url   = '/api/v1/accounts/'.$account_id.'/networks/'.$network_id.'/'.$info['url_segment'].'/'.$camera_id.'/config';
                $datas = "{\"enabled\":false}";
            } else {
                $url   = '/network/'.$network_id.'/camera/'.$camera_id.'/disable';
                $datas = "{}";
            }
            try {
                self::queryPost($url,$datas,$email);
                //jeedomUtils.sleep(1);
                $this->refreshCameraInfos("cameraDisarm");
                return true;
            } catch (TransferException $e) {
                self::logdebug('An error occured during Blink Cloud call: '.$url. ' - ERROR:'.print_r($e->getMessage(), true));
                $responseJson = json_decode('{code="999"}');
                $response = $e->getResponse();
                if (is_null($response)==false) {
                    $responseJson = json_decode($response->getBody()->getContents(),true);
                }
                if (isset($responseJson['message'])) {
                    self::logDebugBlinkResponse($responseJson['message']);
                }
            return false;
            }
        }
        return false;
    }

    /**
     * Retourne le chemin canonique d'un fichier/dossier s'il se trouve bien DANS le dossier medias du plugin
     * (et pas le dossier medias lui-même), sinon false.
     */
    public static function resolveMediaPath($filepath) {
        if (!is_string($filepath) || $filepath === '' || strpos($filepath, "\0") !== false) {
            return false;
        }
        $real = realpath($filepath);
        $base = realpath(__DIR__ . '/../../medias');
        if ($real === false || $base === false) {
            return false;
        }
        if (strpos($real, $base . DIRECTORY_SEPARATOR) !== 0) {
            return false;
        }
        return $real;
    }

    /**
     * Liste les fichiers d'un dossier media (sans shell) filtrés par une expression simple.
     * Le filtre n'accepte que [A-Za-z0-9_.*-] (le délimiteur et les métacaractères dangereux sont refusés).
     * @return array|false liste de chemins complets, ou false si le dossier ou le filtre est invalide
     */
    /**
     * Date/heure d'un média d'après son nom (id-AAAA-MM-JJ_HHMMSS.ext ou thumbnail-AAAA-MM-JJ_HHMMSS.jpg).
     * @return string|null "AAAA-MM-JJ HH:MM:SS", ou null si le nom ne contient pas de date
     */
    public static function getMediaDateKey($filename) {
        if (preg_match('/(\d{4}-\d{2}-\d{2})_(\d{2})(\d{2})(\d{2})/', (string) $filename, $m)) {
            return $m[1].' '.$m[2].':'.$m[3].':'.$m[4];
        }
        return null;
    }

    /**
     * Normalise une borne de filtre au format des champs datetime-local (AAAA-MM-JJTHH:MM).
     * @return string "AAAA-MM-JJ HH:MM:SS" (secondes à 00 pour le début, 59 pour la fin), ou '' si invalide/vide
     */
    public static function normalizeMediaDateBound($value, $isEnd = false) {
        $value = (string) $value;
        if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value)) {
            return '';
        }
        return str_replace('T', ' ', $value).($isEnd ? ':59' : ':00');
    }

    /**
     * Le média est-il dans la plage [$keyFrom, $keyTo] (bornes déjà normalisées, '' = pas de borne) ?
     */
    public static function isMediaInDateRange($filename, $keyFrom, $keyTo) {
        if ($keyFrom === '' && $keyTo === '') {
            return true;
        }
        $key = self::getMediaDateKey($filename);
        if ($key === null) {
            return false;
        }
        if ($keyFrom !== '' && strcmp($key, $keyFrom) < 0) {
            return false;
        }
        if ($keyTo !== '' && strcmp($key, $keyTo) > 0) {
            return false;
        }
        return true;
    }

    public static function listFilesForDownload($dirParam, $filter, $from = '', $to = '') {
        $dir = self::resolveMediaPath($dirParam);
        if ($dir === false || !is_dir($dir)) {
            return false;
        }
        $filter = (string) $filter;
        if ($filter !== '' && (strlen($filter) > 200 || !preg_match('/^[A-Za-z0-9_.*-]+$/', $filter))) {
            return false;
        }
        $keyFrom = self::normalizeMediaDateBound($from);
        $keyTo = self::normalizeMediaDateBound($to, true);
        $files = array();
        foreach (scandir($dir) as $entry) {
            $full = $dir . DIRECTORY_SEPARATOR . $entry;
            if ($entry === '.' || $entry === '..' || is_link($full) || !is_file($full)) {
                continue;
            }
            if (($filter === '' || preg_match('~' . $filter . '~i', $entry) === 1)
                && self::isMediaInDateRange($entry, $keyFrom, $keyTo)) {
                $files[] = $full;
            }
        }
        return $files;
    }

    private static function removeRecursive($path) {
        if (is_link($path) || is_file($path)) {
            return @unlink($path);
        }
        foreach (scandir($path) as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                self::removeRecursive($path . DIRECTORY_SEPARATOR . $entry);
            }
        }
        return @rmdir($path);
    }

    public static function deleteMedia($filepath,$folder=false) {
        // On controle que l'on soit bien dans le dossier de stockage des medias du plugin !
        $real = self::resolveMediaPath($filepath);
        if ($real === false) {
            self::logdebug('Plugin blink camera try to delete file not in "medias" folder : '.(is_string($filepath) ? $filepath : ''));
            return false;
        }
        if (is_dir($real) && !is_link($real)) {
            return $folder ? self::removeRecursive($real) : false;
        }
        return @unlink($real);
    }
    
    /**
     * Endpoint de suppression des clips cloud.
     * HYPOTHÈSE (non vérifiée contre Blink au 18/12/2026) : aucun endpoint de suppression v4 n'est
     * documenté publiquement (blinkpy 0.26.0 n'en a pas ; les projets tiers qui lisent la liste v4
     * appellent toujours cet endpoint v1). On suppose qu'il accepte les identifiants issus de
     * POST /api/v4/accounts/{id}/media. Le résultat réel est journalisé (statut + corps de réponse).
     */
    const CLOUD_MEDIA_DELETE_URL = '/api/v1/accounts/%s/media/delete';

    /**
     * Corps JSON {"media_list":[id]}. L'identifiant est écrit tel quel s'il est numérique : un
     * json_decode/json_encode PHP le convertirait en float au-delà de PHP_INT_MAX et le corromprait.
     * HYPOTHÈSE : Blink attend un nombre (comme pour les anciens identifiants), pas une chaîne.
     */
    public static function buildCloudDeleteBody(string $mediaId): string {
        if (ctype_digit($mediaId)) {
            return '{"media_list":[' . (ltrim($mediaId, '0') ?: '0') . ']}';
        }
        return json_encode(array('media_list' => array($mediaId)));
    }

    /**
     * Interprétation de la réponse de suppression. Ancien comportement connu (v1) : HTTP 200 et
     * code 711 ("deleted"). HYPOTHÈSE : pour un id v4, un 2xx sans champ "code" vaut aussi succès.
     * Un 2xx avec un autre code est traité comme un échec (pas de faux succès).
     */
    public static function isCloudDeleteSuccess(array $res): bool {
        if ($res['status'] < 200 || $res['status'] >= 300) { return false; }
        if (!is_array($res['body']) || !array_key_exists('code', $res['body'])) { return true; }
        return (string) $res['body']['code'] === '711';
    }

    public static function deleteMediaCloud($filepath,$idEquipment) {
        $filepath=self::resolveMediaPath($filepath);
        $cam=self::byId($idEquipment);
        if ($filepath === false || !is_object($cam)) {
            return false;
        }
        $email=$cam->getConfiguration('email');
        // On controle que l'on soit bien dans le dossier de stockage des medias du plugin !
        if (strpos($filepath, '/plugins/blink_camera/') === false || strpos($filepath, '/medias/') === false) {
            self::logdebug('Plugin blink camera try to delete file in Blink cloud but not in "medias" folder');
            return false;
        }
        $mediaId=explode('-',basename($filepath))[0];
        if ($mediaId === '' || !self::isConnected($email)) {
            return false;
        }
        $accId=self::getConfigBlinkAccount($email,'accountId');
        if (!$accId) {
            return false;
        }
        $url=sprintf(self::CLOUD_MEDIA_DELETE_URL, $accId);
        $res=self::apiCall($email, 'POST', $url, [
            'body'    => self::buildCloudDeleteBody($mediaId),
            'headers' => ['Content-Type' => 'application/json'],
        ], 'queryPost');
        $ok=self::isCloudDeleteSuccess($res);
        self::logdebug('deleteMediaCloud: media='.$mediaId.' (len='.strlen($mediaId).') status='.$res['status']
            .' result='.($ok ? 'OK' : 'FAILED').' body='.substr((string) $res['raw'], 0, 300)
            .($res['error'] ? ' error='.$res['error'] : ''));
        if (!$ok && is_array($res['body']) && isset($res['body']['message'])) {
            self::logDebugBlinkResponse($res['body']['message']);
        }
        if ($ok) {
            // La liste v4 en cache contiendrait encore le clip : on l'oublie pour ce compte.
            foreach (array_keys(self::$_mediaPageCache) as $k) {
                if (strpos($k, $email.'|') === 0) { unset(self::$_mediaPageCache[$k]); }
            }
            $infoCmd=$cam->getCmd(null, 'last_event');
            if (is_object($infoCmd)) {
                $previous=$infoCmd->execCmd();
                if ($previous != '' && strpos(basename($filepath), (string) $previous) !== false) {
                    // Si on a supprimé le dernier event, on force le recalcul de la date de dernier event
                    $cam->getLastEventDate(true);
                }
            }
        }
        return $ok;
    }

    public static function endsWith($haystack, $needle)
    {
        $length = strlen($needle);
        if ($length == 0) {
            return true;
        }

        return (substr($haystack, -$length) === $needle);
    }



    private static function genererIdAleatoire($longueur = 16)
    {
        //return substr(str_shuffle(str_repeat($x='0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ', ceil($longueur/strlen($x)) )),1,$longueur);
        return substr(str_shuffle(str_repeat($x='0123456789', ceil($longueur/strlen($x)) )),1,$longueur);
    }

  	public static function backupExclude() {
        $pathToExclude= array();
        if (!(boolean)config::byKey('include_medias_in_backup', 'blink_camera')) {
            $pathToExclude[]="medias";
        }
        return $pathToExclude;
    }
    public function preInsert()
    {
        //$this->setConfiguration("test","PREUPDATE2");
    }

    public function postInsert()
    {
    }

    public function preSave()
    {
        //$this->setDisplay("width", "400px");
        //$this->setDisplay("showNameOndashboard", 0);
    }

    public function postSave()
    {
        $typeDevice=$this->getBlinkDeviceType();
        $this->setConfiguration("type",$typeDevice);
        
                /* NETTOYAGE */
        $download_local = $this->getCmd(null, 'download_local');
        if (is_object($download_local)) {
            $download_local->remove();
        }
        $power = $this->getCmd(null, 'power');
        if (is_object($power)) {
            $power->remove();
        }

        /* COMMANDES COMMUNES A TOUS LES MODELES */
        $info = $this->getCmd(null, 'arm_status');
        if (!is_object($info)) {
            self::loginfo( 'Create new information : arm_status (network)');
            $info = new blink_cameraCmd();
            $info->setName(__('Système armé ?', __FILE__));
            $info->setDisplay("showNameOndashboard", 1);
            $info->setIsVisible(true);
            $info->setLogicalId('arm_status');
            $info->setEqLogic_id($this->getId());
            $info->setType('info');
            $info->setTemplate('dashboard', 'lock');
            $info->setTemplate('mobile', 'lock');
            $info->setSubType('binary');
            $info->setConfiguration('generic_type',"LOCK_STATE");
            $info->setOrder(1);
            $info->save();
        }
        $info = $this->getCmd(null, 'last_event');
        if (!is_object($info)) {
            self::loginfo( 'Create new information : last_event');
            $info = new blink_cameraCmd();
            $info->setName(__('Dernier événement', __FILE__));
            $info->setLogicalId('last_event');
            $info->setEqLogic_id($this->getId());
            $info->setType('info');
            $info->setIsVisible(true);
            $info->setTemplate('dashboard', 'default');
            $info->setDisplay("showNameOndashboard", 1);
            $info->setSubType('string');
            $info->setOrder(6);
            $info->save();
        }
        $info = $this->getCmd(null, 'last_motion_event');
        if (!is_object($info)) {
            self::loginfo('Create new information : last_motion_event');
            $info = new blink_cameraCmd();
            $info->setName(__('Dernière notification de détection', __FILE__));
            $info->setLogicalId('last_motion_event');
            $info->setEqLogic_id($this->getId());
            $info->setType('info');
            $info->setSubType('string');
            $info->setIsVisible(0);
            $info->setIsHistorized(0);
            $info->setOrder(7);
            $info->save();
        }
        $info = $this->getCmd(null, 'model');
        if (!is_object($info)) {
            self::loginfo('Create new information : model');
            $info = new blink_cameraCmd();
            $info->setName(__('Modèle', __FILE__));
            $info->setLogicalId('model');
            $info->setEqLogic_id($this->getId());
            $info->setType('info');
            $info->setSubType('string');
            $info->setIsVisible(0);
            $info->setIsHistorized(0);
            $info->setOrder(8);
            $info->save();
        }
        // Refresh "model" info every time the equipment is saved.
        $type = $this->getBlinkDeviceType();
        if ($type !== '' && $type !== null) {
            $human = self::getBlinkHumanDeviceTypeStatic($type);
            $this->checkAndUpdateCmd('model', $type . ' (' . $human . ')');
        }

        $info = $this->getCmd(null, 'thumbnail');
        if (!is_object($info)) {
            self::loginfo( 'Create new information : thumbnail');
            $info = new blink_cameraCmd();
            $info->setName(__('Vignette', __FILE__));
            $info->setDisplay("showNameOndashboard", 0);
            $info->setIsVisible(true);
            $info->setTemplate('dashboard', 'default');
            $info->setLogicalId('thumbnail');
            $info->setEqLogic_id($this->getId());
            $info->setType('info');
            $info->setSubType('string');
            $info->setOrder(7);
            $info->save();
        }

        $info = $this->getCmd(null, 'clip_path');
        if (!is_object($info)) {
            self::loginfo( 'Create new information : clip_path');
            $info = new blink_cameraCmd();
            $info->setName(__('Chemin vidéo', __FILE__));
            $info->setDisplay("showNameOndashboard", 1);
            $info->setIsVisible(0);
            $info->setTemplate('dashboard', 'default');
            $info->setLogicalId('clip_path');
            $info->setEqLogic_id($this->getId());
            $info->setType('info');
            $info->setSubType('string');
            $info->setOrder(8);
            $info->save();
        }
        $info = $this->getCmd(null, 'thumb_path');
        if (!is_object($info)) {
            self::loginfo( 'Create new information : thumb_path');
            $info = new blink_cameraCmd();
            $info->setName(__('Chemin vignette', __FILE__));
            $info->setDisplay("showNameOndashboard", 1);
            $info->setIsVisible(0);
            $info->setTemplate('dashboard', 'default');
            $info->setLogicalId('thumb_path');
            $info->setEqLogic_id($this->getId());
            $info->setType('info');
            $info->setSubType('string');
            $info->setOrder(9);
            $info->save();
        }
        $info = $this->getCmd(null, 'camera_thumb_path');
        if (!is_object($info)) {
            self::loginfo( 'Create new information : camera_thumb_path');
            $info = new blink_cameraCmd();
            $info->setName(__('Chemin vignette caméra', __FILE__));
            $info->setDisplay("showNameOndashboard", 1);
            $info->setIsVisible(0);
            $info->setTemplate('dashboard', 'default');
            $info->setLogicalId('camera_thumb_path');
            $info->setEqLogic_id($this->getId());
            $info->setType('info');
            $info->setSubType('string');
            $info->setOrder(9);
            $info->save();
        }
        $info = $this->getCmd(null, 'thumb_url');
        if (!is_object($info)) {
            self::loginfo( 'Create new information : thumb_url');
            $info = new blink_cameraCmd();
            $info->setName(__('URL vignette', __FILE__));
            $info->setDisplay("showNameOndashboard", 1);
            $info->setIsVisible(0);
            $info->setTemplate('dashboard', 'default');
            $info->setLogicalId('thumb_url');
            $info->setEqLogic_id($this->getId());
            $info->setType('info');
            $info->setSubType('string');
            $info->setOrder(10);
            $info->save();
        }
        $info = $this->getCmd(null, 'camera_thumb_url');
        if (!is_object($info)) {
            self::loginfo( 'Create new information : camera_thumb_url');
            $info = new blink_cameraCmd();
            $info->setName(__('URL vignette caméra', __FILE__));
            $info->setDisplay("showNameOndashboard", 1);
            $info->setIsVisible(0);
            $info->setTemplate('dashboard', 'default');
            $info->setLogicalId('camera_thumb_url');
            $info->setEqLogic_id($this->getId());
            $info->setType('info');
            $info->setSubType('string');
            $info->setOrder(10);
            $info->save();
        }
        $info = $this->getCmd(null, 'clip_url');
        if (!is_object($info)) {
            self::loginfo( 'Create new information : clip_url');
            $info = new blink_cameraCmd();
            $info->setName(__('URL dernière vidéo', __FILE__));
            $info->setDisplay("showNameOndashboard", 1);
            $info->setIsVisible(0);
            $info->setTemplate('dashboard', 'default');
            $info->setLogicalId('clip_url');
            $info->setEqLogic_id($this->getId());
            $info->setType('info');
            $info->setSubType('string');
            $info->setOrder(11);
            $info->save();
        }
        $refresh = $this->getCmd(null, 'refresh');
        if (!is_object($refresh)) {
            self::loginfo( 'Create new action : refresh');
            $refresh = new blink_cameraCmd();
            $refresh->setName(__('Rafraichir', __FILE__));
            $refresh->setEqLogic_id($this->getId());
            $refresh->setLogicalId('refresh');
            $refresh->setType('action');
            $refresh->setSubType('other');
            //$refresh->setOrder(100);
            $refresh->save();
        }
        
        $arm_network = $this->getCmd(null, 'arm_network');
        if (!is_object($arm_network)) {
            self::loginfo( 'Create new action : arm_network');
            $arm_network = new blink_cameraCmd();
            $arm_network->setName(__('Armer le système', __FILE__));
            $arm_network->setEqLogic_id($this->getId());
            $arm_network->setLogicalId('arm_network');
            $arm_network->setType('action');
            $arm_network->setSubType('other');
            //$arm_network->setOrder(101);
            $arm_network->setDisplay('icon','<i class="jeedom jeedom-lock-ferme"></i>'); 
            $arm_network->useIconAndName();
            $arm_network->save();
        }
        
        $arm_network = $this->getCmd(null, 'disarm_network');
        if (!is_object($arm_network)) {
            self::loginfo( 'Create new action : disarm_network');
            $arm_network = new blink_cameraCmd();
            $arm_network->setName(__('Désarmer le système', __FILE__));
            $arm_network->setEqLogic_id($this->getId());
            $arm_network->setLogicalId('disarm_network');
            $arm_network->setType('action');
            $arm_network->setSubType('other');
            //$arm_network->setOrder(102);
            $arm_network->setDisplay('icon','<i class="jeedom jeedom-lock-ouvert"></i>'); 
            $arm_network->useIconAndName();
            $arm_network->save();
        }

        $history = $this->getCmd(null, 'history');
        if (!is_object($history)) {
            self::loginfo( 'Create new action : history');
            $history = new blink_cameraCmd();
            $history->setName(__('Historique', __FILE__));
            $history->setDisplay('icon','<i class="fa fa-clock"></i>'); 
            $history->setEqLogic_id($this->getId());
            $history->setLogicalId('history');
            $history->setType('action');
            $history->setSubType('other');
            //$history->setOrder(105);
            $history->useIconAndName();
            $history->save();
        }
		$newClip = $this->getCmd(null, 'new_clip');
        if (!is_object($newClip)) {
            self::loginfo( 'Create new action : new_clip');
            $newClip = new blink_cameraCmd();
            $newClip->setName(__('Prendre une vidéo', __FILE__));
            $newClip->setEqLogic_id($this->getId());
            $newClip->setLogicalId('new_clip');
            $newClip->setType('action');
            $newClip->setSubType('other');
            $newClip->setDisplay('icon','<i class="fa fa-video"></i>'); 
            $newClip->useIconAndName();
            //$newClip->setOrder(106);
            $newClip->save();
        }

        $newThumbnail = $this->getCmd(null, 'new_thumbnail');
        if (!is_object($newThumbnail)) {
            self::loginfo( 'Create new action : new_thumbnail');
            $newThumbnail = new blink_cameraCmd();
            $newThumbnail->setName(__('Prendre une photo', __FILE__));
            $newThumbnail->setEqLogic_id($this->getId());
            $newThumbnail->setLogicalId('new_thumbnail');
            $newThumbnail->setType('action');
            $newThumbnail->setSubType('other');
            $newThumbnail->setDisplay('icon','<i class="fa fa-camera"></i>'); 
            $newThumbnail->useIconAndName();
            //$newClip->setOrder(106);
            $newThumbnail->save();
        }

		$force_download = $this->getCmd(null, 'force_download');
        if (!is_object($force_download)) {
            self::loginfo( 'Create new action : force_download');
            $force_download = new blink_cameraCmd();
            $force_download->setName(__('Forcer le téléchargement', __FILE__));
            $force_download->setEqLogic_id($this->getId());
            $force_download->setLogicalId('force_download');
            $force_download->setType('action');
            $force_download->setSubType('other');
            $force_download->setDisplay('icon','<i class="fa fa-download"></i>'); 
            $force_download->useIconAndName();
            //$force_download->setOrder(107);
            $force_download->save();
        }

        $arm_camera = $this->getCmd(null, 'arm_camera');
        if (!is_object($arm_camera)) {
            self::loginfo( 'Create new action : arm_camera');
            $arm_camera = new blink_cameraCmd();
            $arm_camera->setName(__('Armer la caméra', __FILE__));
            $arm_camera->setEqLogic_id($this->getId());
            $arm_camera->setLogicalId('arm_camera');
            $arm_camera->setType('action');
            $arm_camera->setSubType('other');
            //$arm_camera->setOrder(103);
            $arm_camera->setDisplay('icon','<i class="jeedom jeedom-lock-ferme"></i>'); 
            $arm_camera->useIconAndName();
            $arm_camera->save();
        }
        
        $disarm_camera = $this->getCmd(null, 'disarm_camera');
        if (!is_object($disarm_camera)) {
            self::loginfo( 'Create new action : disarm_camera');
            $disarm_camera = new blink_cameraCmd();
            $disarm_camera->setName(__('Désarmer la caméra', __FILE__));
            $disarm_camera->setEqLogic_id($this->getId());
            $disarm_camera->setLogicalId('disarm_camera');
            $disarm_camera->setType('action');
            $disarm_camera->setSubType('other');
            //$arm_camera->setOrder(104);
            $disarm_camera->setDisplay('icon','<i class="jeedom jeedom-lock-ouvert"></i>'); 
            $disarm_camera->useIconAndName();
            $disarm_camera->save();
        }
        $arm_status_camera = $this->getCmd(null, 'arm_status_camera');
        if (!is_object($arm_status_camera)) {
            self::loginfo( 'Create new information : arm_status_camera');
            $arm_status_camera = new blink_cameraCmd();
            $arm_status_camera->setName(__('Caméra armée ?', __FILE__));
            $arm_status_camera->setDisplay("showNameOndashboard", 1);
            $arm_status_camera->setIsVisible(true);
            $arm_status_camera->setLogicalId('arm_status_camera');
            $arm_status_camera->setEqLogic_id($this->getId());
            $arm_status_camera->setType('info');
            $arm_status_camera->setTemplate('dashboard', 'lock');
            $arm_status_camera->setTemplate('mobile', 'lock');
            $arm_status_camera->setSubType('binary');
            $arm_status_camera->setConfiguration('generic_type',"LOCK_STATE");
            $arm_status_camera->setOrder(2);
            $arm_status_camera->save();
        }
        $battery = $this->getCmd(null, 'battery');
        if (!is_object($battery)) {
            self::loginfo( 'Create new information : battery');
            $battery = new blink_cameraCmd();
            $battery->setName(__('Pile', __FILE__));
            $battery->setTemplate('dashboard', 'badge');
            $battery->setDisplay("showNameOndashboard", 1);
            $battery->setConfiguration('historizeRound',"2");
            $battery->setUnite('%');
            $battery->setIsVisible(0);
            $battery->setLogicalId('battery');
            $battery->setEqLogic_id($this->getId());
            $battery->setType('info');
            $battery->setSubType('numeric');
            $battery->setOrder(12);
            $battery->save();
        }


        /* COMMANDES NON DISPONIBLES SUR owl et lotus  */
        if ($typeDevice!="" and $typeDevice!="owl" and $typeDevice!="hawk" and $typeDevice!="lotus") {

            $temperature = $this->getCmd(null, 'temperature');
            if (!is_object($temperature)) {
                self::loginfo( 'Create new information : temperature');
                $temperature = new blink_cameraCmd();
                $temperature->setName(__('Température', __FILE__));
                $temperature->setTemplate('dashboard', 'badge');
                $temperature->setDisplay("showNameOndashboard", 1);
                $temperature->setConfiguration('generic_type',"TEMPERATURE");
                $temperature->setConfiguration('historizeRound',"1");
                $temperature->setUnite('°'.config::byKey('blink_tempUnit', 'blink_camera'));
                $temperature->setIsVisible(true);
                $temperature->setLogicalId('temperature');
                $temperature->setEqLogic_id($this->getId());
                $temperature->setType('info');
                $temperature->setSubType('numeric');
                $temperature->setOrder(3);
                $temperature->save();
            }

            $wifi_strength = $this->getCmd(null, 'wifi_strength');
            if (!is_object($wifi_strength)) {
                self::loginfo( 'Create new information : wifi_strength');
                $wifi_strength = new blink_cameraCmd();
                $wifi_strength->setName(__('Puissance Wifi', __FILE__));
                $wifi_strength->setTemplate('dashboard', 'badge');
                $wifi_strength->setDisplay("showNameOndashboard", 1);
                $wifi_strength->setConfiguration('historizeRound',"0");
                $wifi_strength->setConfiguration('historizeRound',"0");
                $wifi_strength->setUnite('dB');
                $wifi_strength->setIsVisible(true);
                $wifi_strength->setLogicalId('wifi_strength');
                $wifi_strength->setEqLogic_id($this->getId());
                $wifi_strength->setType('info');
                $wifi_strength->setSubType('numeric');
                $wifi_strength->setOrder(5);
                $wifi_strength->save();
            }
        } else {
            $cmdToHide = $this->getCmd(null, 'wifi_strength');
            if (is_object($cmdToHide)) {
                //$cmdToHide->remove();
                $cmdToHide->setIsVisible(0);
                $cmdToHide->save();
            }
            $cmdToHide = $this->getCmd(null, 'temperature');
            if (is_object($cmdToHide)) {
                //$cmdToHide->remove();
                $cmdToHide->setIsVisible(0);
                $cmdToHide->save();
            }
        }
        
         /* COMMANDES DISPONIBLES UNIQUEMENT SUR lotus (Doorbell) */
        if ($typeDevice!="" && $typeDevice=="lotus") {
            $info = $this->getCmd(null, 'source_last_event');
            if (!is_object($info)) {
                self::loginfo( 'Create new information : source_last_event');
                $info = new blink_cameraCmd();
                $info->setName(__('Source du dernier événement', __FILE__));
                $info->setDisplay("showNameOndashboard", 1);
                $info->setIsVisible(0);
                $info->setTemplate('dashboard', 'default');
                $info->setLogicalId('source_last_event');
                $info->setEqLogic_id($this->getId());
                $info->setType('info');
                $info->setSubType('string');
                $info->save();
            }
        } else {
            $cmdToHide = $this->getCmd(null, 'source_last_event');
            if (is_object($cmdToHide)) {
                //$cmdToHide->remove();
                $cmdToHide->setIsVisible(0);
                $cmdToHide->save();
            }
        }

        /* construction des clés uniques pour les API Blink */
  /*      $email=$this->getConfiguration('email');
        self::logdebug("postSave - email " . $email);
        if ($email !=="") {
            self::setConfigBlinkAccount($email,'pwd',utils::encrypt(config::byKey('param2','blink_camera')));
            self::logdebug("postSave - pwd save in configuration");
            $notification_key=self::getConfigBlinkAccount($email,'notification_key');
            $unique_id=self::getConfigBlinkAccount($email,'uniqId');;
            if (!isset($notification_key) || $notification_key==="" || strlen($notification_key) <> 152) {
                $notification_key=self::genererIdAleatoire(152);
                self::setConfigBlinkAccount($email,'notification_key', $notification_key);
            }
            if (!isset($unique_id) || $unique_id==="" || strlen($unique_id) <> 16) {
                $unique_id=self::genererIdAleatoire(16);
                self::setConfigBlinkAccount($email,'uniqId', $unique_id);
            }
        }
*/
        // Sans ceci, une caméra qu'on vient d'activer/configurer reste vide sur le
        // dashboard (vignette, statut...) jusqu'au prochain passage du cron (1 à 5 min).
        // On rafraîchit donc immédiatement, comme le fait l'action "Rafraichir".
        if ($this->getIsEnable() == 1 && $this->isConfigured()) {
            $email = $this->getConfiguration('email');
            if (self::isConnected($email)) {
                $this->getLastEventDate();
                $this->refreshCameraInfos('postSave');
            }
        }
    }

    public function preUpdate()
    {
    }

    public function postUpdate()
    {

    }

    public function preRemove()
    {
        self::deleteMedia($this->getMediaDir(),true);
    }

    public function postRemove()
    {
    }
    
    public function toHtml($_version = 'dashboard', $_fluxOnly = false)
    {
        return parent::toHtml($_version);
    }

    /*
     * Non obligatoire mais ca permet de déclencher une action après modification de variable de configuration
    public static function postConfig_<Variable>() {
    }
     */

    /*
     * Non obligatoire mais ca permet de déclencher une action avant modification de variable de configuration
    public static function preConfig_<Variable>() {
    }
     */
    public static function postConfig_param1($value)
    {
        self::postConfigOverall($value);
    }
    public static function postConfig_param2($value)
    {
        self::postConfigOverall($value);
    }
    public static function postConfig_blink_dashboard_content_type($value)
    {
        self::postConfigOverall($value);
	}
    public static function postConfig_blink_size_videos($value)
    {
        self::postConfigOverall($value);
	}	

    public static function postConfigOverall($value)
    {

    }
	public static function templateWidget()
	{
        $return = array('info' => array('binary' => array()));
        $return['info']['binary']['Camera or System status'] = array(
            'template' => 'switch',
            'display' => array(
                '#icon#' => '<i class=\'jeedom jeedom-lock-ferme\'></i>',
            ),
            'replace' => array(
                '#_icon_on_#' => '<i class=\'jeedom jeedom-lock-ferme\'></i>',
                '#_icon_off_#' => '<i class=\'jeedom jeedom-lock-ouvert\'></i>',
                '#_time_widget_#' => '0'
            )
        );
        return $return;
    }
    public function dumpConfiguration() {
        $values = array(
            'plugin' => 'blink_camera',
            'id' => $this->getId()
        );
        $sql = 'SELECT `id`, `configuration` FROM eqLogic where `eqtype_name` =:plugin and `id` = :id';
        $values = DB::Prepare($sql, $values, DB::FETCH_TYPE_ALL);
        foreach ($values as $value) {
            self::logdebug($this->getName().' ('.$this->getID().') dumpConfiguration :');
            self::logdebug($value['configuration']);
        }
    }
}


class blink_cameraCmd extends cmd
{
    /*     * *************************Attributs****************************** */
    public static $_widgetPossibility = array('custom' => true, 'custom::layout' => true);


    /*     * ***********************Methode static*************************** */


    /*     * *********************Methode d'instance************************* */
    public function toHtml($_version = 'dashboard', $_options = '', $_cmdColor = null) {
        if ($this->getLogicalId() == 'arm_status_camera' || $this->getLogicalId() == 'arm_status') {
            $bl_cam=$this->getEqLogic();
            $email=$bl_cam->getConfiguration('email');
            if ($bl_cam->isConnected($email) && $bl_cam->isConfigured()) {
                if ($this->getLogicalId() == 'arm_status_camera') {
                    $on = $bl_cam->getCmd(null, 'arm_camera');
                    $off = $bl_cam->getCmd(null, 'disarm_camera');
                } else {
                    $on = $bl_cam->getCmd(null, 'arm_network');
                    $off = $bl_cam->getCmd(null, 'disarm_network');
                }
                if (is_object($on) && is_object($off)) {
                    $replace['cmd_on_id'] = $on->getId();
                    $replace['cmd_off_id'] = $off->getId();
                    $replace['_icon_on_'] ='<i class=\"icon jeedom-lock-ferme\"></i>';
                    $replace['_icon_off_'] ='<i class=\"icon jeedom-lock-ouvert\"></i>';
                } else {
                    $replace['cmd_on_id'] = '""';
                    $replace['cmd_off_id'] = '""';
                    $replace['_icon_on_'] ='';
                    $replace['_icon_off_'] ='';
                }
                return parent::toHtml($_version,$replace,$_cmdColor);
    //		    $template = $this->getTemplate($_version, 'default');
    //            blink_camera::logdebug('cmd->toHtml '. $replace['#id#'].' template : '.$template);
    //            if ($template =='blink_camera::switch') {
    //              blink_camera::logdebug('cmd->toHtml '. $replace['#id#'].' parent : '.print_r($result,true));
    //            }
            } else {
                return "";
            } 
        }else if ($this->getLogicalId() == 'arm_status') {
            $result=parent::toHtml($_version,$_options,$_cmdColor);
            return $result;
        } else if ($this->getLogicalId()==='history') {
            $bl_cam=$this->getEqLogic();
                if ($bl_cam->isConfigured()) {
                $result=parent::toHtml($_version,$_options,$_cmdColor);
                $result.="<script>document.querySelector('.cmd[data-cmd_id=\"".$this->getId()."\"]').addEventListener('click', function(event) {";
//                $result.="alert('index.php?v=d&plugin=blink_camera&modal=blink_camera.history&id=".$bl_cam->getId()."');";
                $result.="jeeDialog.dialog({title: ".json_encode(__('Historique', __FILE__).' '.$bl_cam->getName(), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).",contentUrl: 'index.php?v=d&plugin=blink_camera&modal=blink_camera.history&id=".$bl_cam->getId()."'});";
                $result.="})";
                $result.="</script>";

                return $result;
            } else {
                return "";
            }

        }else if ($this->getLogicalId() == 'battery') {
            $result=parent::toHtml($_version,$_options,$_cmdColor);
            // blink_camera::logdebug('toHtml battery avant custo : '.print_r($result,true));
               
            $bl_cam=$this->getEqLogic();
            $email=$bl_cam->getConfiguration('email');
            if ($bl_cam->getConfiguration('noBatterieCheck', 0) == 1) {
               //$result= '<span class="label label-primary" style="font-size : 1em;" title="{{Secteur}}"><i class="fa fa-plug"></i></span>';
            }
            return $result;
        } else if ($this->getLogicalId()==='last_event') {
            //blink_camera::logdebug('toHtml last_event avant custo : '.print_r($result,true));
            $valeurLastEvent=$this->execCmd();
            $params = array(
                'state' => blink_camera::getDatetimeLocaleJeedom($valeurLastEvent)
            );
            $this->setDisplay('parameters',$params);

            return parent::toHtml($_version,$_options,$_cmdColor);
            //return str_replace($result,$valeurLastEvent,blink_camera::getDatetimeLocaleJeedom($valeurLastEvent));
        }else if ($this->getType()!=='action') {
            $bl_cam=$this->getEqLogic();
            $email=$bl_cam->getConfiguration('email');
            if ($this->getLogicalId()==='thumbnail' && !$bl_cam->isConnected($email) ) {
                return "<div class=\"badge text-warning text-wrap\">".__('Mode hors ligne', __FILE__)."</div>".parent::toHtml($_version, $_options, $_cmdColor);
            } else if ($bl_cam->isConfigured()) {
                return parent::toHtml($_version, $_options, $_cmdColor);
            } else {
                return "";
            }
        } else {
            $bl_cam=$this->getEqLogic();
            $email=$bl_cam->getConfiguration('email');
            if ($bl_cam->isConnected($email) && $bl_cam->isConfigured()) {
                return parent::toHtml($_version, $_options, $_cmdColor);
            } else {
                return "";
            }
        }
        
    }
    /*
     * Non obligatoire permet de demander de ne pas supprimer les commandes même si elles ne sont pas dans la nouvelle configuration de l'équipement envoyé en JS
      public function dontRemoveCmd() {
      return true;
      }
     */
	public function useIconAndName($_version="dashboard") {
		$version2 = jeedom::versionAlias($_version, false);
		$this->setDisplay('showIconAndName' . $version2, "1");
	}

    public function execute($_options = array())
    {
        $eqlogic = $this->getEqLogic(); //récupère l'éqlogic de la commande $this
        $email=$eqlogic->getConfiguration('email');
        switch ($this->getLogicalId()) {	//vérifie le logicalid de la commande
            case 'refresh':
                if ($eqlogic->isConfigured() && blink_camera::isConnected($email)) {
                    //rafraichissement de la datetime du dernier event
                    $eqlogic->getLastEventDate();
                    $eqlogic->refreshCameraInfos("execute refresh");
                }
                //blink_camera::initNewConfigAccount();
				break;
			case 'force_download':
                // Nettoyage des fichiers du dossier medias
				$eqlogic->forceCleanup(true);
                 
                //rafraichissement de la datetime du dernier event
                $eqlogic->getLastEventDate();
                $eqlogic->refreshCameraInfos("execute force_download");
                break;
			
			case 'new_clip':
                if ($eqlogic->getBlinkDeviceType()==="owl") {
                    $eqlogic->requestNewMediaMini("clip");
                } else if ($eqlogic->getBlinkDeviceType()==="hawk") {
                    $eqlogic->requestNewMediaMini2("clip");
                } else if ($eqlogic->getBlinkDeviceType()==="lotus") {
                    $eqlogic->requestNewMediaDoorbell("clip");
                } else {
                    $eqlogic->requestNewMediaCamera("clip");
                }
                $eqlogic->getLastEventDate();
                $eqlogic->refreshCameraInfos("execute new_clip");
				break;

            case 'new_thumbnail':
                if ($eqlogic->getBlinkDeviceType()==="owl") {
                    $eqlogic->requestNewMediaMini("thumbnail");
                } else if ($eqlogic->getBlinkDeviceType()==="hawk") {
                    $eqlogic->requestNewMediaMini2("thumbnail");
                } else if ($eqlogic->getBlinkDeviceType()==="lotus") {
                    $eqlogic->requestNewMediaDoorbell("thumbnail");
                } else {
                    $eqlogic->requestNewMediaCamera("thumbnail");
                }
                $eqlogic->getLastEventDate();
                $eqlogic->refreshCameraInfos("execute new_thumbnail");
                break;                
                
            case 'arm_network':
                $eqlogic->networkArm();
                break;

            case 'disarm_network':
                $eqlogic->networkDisarm();
                break;

            case 'arm_camera':
                $eqlogic->cameraArm();
                break;

            case 'disarm_camera':
                $eqlogic->cameraDisarm();
                break;
        }
    }

}