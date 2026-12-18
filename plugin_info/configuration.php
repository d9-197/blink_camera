<?php
require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';
include_file('core', 'authentification', 'php');
if (!isConnect()) {
    include_file('desktop', '404', 'php');
    die();
}
?>
<form class="form-horizontal">
    <div class="pull-right" style="margin:0 15px 10px 0;">
        <a href="https://fr.tipeee.com/duke-9" target="_blank" rel="noopener">
            <img width="30" src="plugins/blink_camera/plugin_info/tipeee_tip_btn.svg"/>
            <span>{{Merci aux tipeurs qui soutiennent les développements}}</span>
        </a>
    </div>
    <fieldset>
        <legend><i class="fas fa-sync"></i> {{Paramètres généraux}}</legend>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Recherche des nouveaux évenements sur les serveurs Blink}}</label>
            <div class="col-md-4">
                <select id="scan_interval_select" class="configKey form-control" data-l1key="blink_scan_interval">
                    <option value="1m">{{Toutes les minutes}}</option>
                    <option value="5m">{{Toutes les 5 minutes}}</option>
                    <option value="30m">{{Toutes les 30 minutes}}</option>
                    <option value="1h">{{Toutes les heures}}</option>
                    <option value="1d">{{Une fois par jour}}</option>
                </select>
                <div id="warning_interval" class="alert alert-danger" style="display:none;margin:5px 0 0 0;">
                    <i class="fas fa-exclamation-triangle"></i> {{WARNING_INTERVAL}}
                </div>
            </div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Unité de température}}</label>
            <div class="col-md-4">
                <select class="configKey form-control" data-l1key="blink_tempUnit">
                    <option value="C">{{° C}}</option>
                    <option value="F">{{° F}}</option>
                </select>
            </div>
        </div>

        <legend><i class="fas fa-lock"></i> {{Sécurité}}</legend>
        <div class="form-group" id="medias_security">
            <label class="col-md-4 control-label">{{Bloquer l'accès aux URLs des vidéos et images sans être authentifié dans Jeedom ?}}</label>
            <div class="col-md-4">
                <input type="checkbox" class="configKey" data-l1key="medias_security"/>
            </div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Adresse de Jeedom à utiliser pour les URL}}</label>
            <div class="col-md-4">
                <select class="configKey form-control" data-l1key="blink_base_url">
                    <option value="internal">{{Interne}}</option>
                    <option value="external">{{Externe}}</option>
                </select>
            </div>
        </div>

        <legend><i class="fas fa-th-large"></i> {{Widget}}</legend>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Contenu de la vignette}}</label>
            <div class="col-md-4">
                <select id="thumb_type_select" class="configKey form-control" data-l1key="blink_dashboard_content_type">
                    <option value="1">{{Vignette de la caméra}}</option>
                    <option value="2">{{Vignette de la dernière vidéo}}</option>
                    <option value="3">{{Dernière vidéo}}</option>
                </select>
            </div>
        </div>
        <div class="form-group" id="fallback_thumb" style="display:none;">
            <label class="col-md-4 control-label">{{Afficher la vignette de caméra s'il n'y a pas de vidéo ?}}</label>
            <div class="col-md-4">
                <input id="fallback_checkbox" type="checkbox" class="configKey" data-l1key="fallback_to_thumbnail"/>
                <div id="warning_thumb" class="alert alert-warning" style="display:none;margin:5px 0 0 0;">
                    <i class="fas fa-info-circle"></i> {{Les vignettes de vidéos ne sont pas disponibles si vous utilisez le stockage local (USB).}}
                </div>
            </div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Taille de la vignette}}</label>
            <div class="col-md-4">
                <select class="configKey form-control" data-l1key="blink_size_thumbnail">
                    <option value="-1.0">{{Largeur du widget}}</option>
                    <option value="0.1">10%</option>
                    <option value="0.2">20%</option>
                    <option value="0.3">30%</option>
                    <option value="0.4">40%</option>
                    <option value="0.5">50%</option>
                </select>
            </div>
        </div>

        <legend><i class="fas fa-folder-open"></i> {{Vue historique}}</legend>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Nombre maximum de vidéos téléchargées}}</label>
            <div class="col-md-4">
                <input type="number" class="configKey form-control" data-l1key="nb_max_video" min="0"/>
            </div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Taille des aperçus des vidéos}}</label>
            <div class="col-md-4">
                <select class="configKey form-control" data-l1key="blink_size_videos">
                    <option value="0.1">10%</option>
                    <option value="0.2">20%</option>
                    <option value="0.3">30%</option>
                    <option value="0.4">40%</option>
                    <option value="0.5">50%</option>
                    <option value="0.6">60%</option>
                    <option value="0.7">70%</option>
                    <option value="0.8">80%</option>
                    <option value="0.9">90%</option>
                    <option value="1">100%</option>
                </select>
            </div>
        </div>
        <div class="form-group">
            <label class="col-md-4 control-label">{{Mode éco}}</label>
            <div class="col-md-4">
                <input id="mode_eco_checkbox" type="checkbox" class="configKey" data-l1key="mode_eco"/>
                <div class="help-block">{{Mode eco desc}}</div>
            </div>
        </div>

        <legend><i class="fas fa-bell"></i> {{Notifications de détection (webhook)}}</legend>
        <div class="form-group">
            <label class="col-md-4 control-label">{{URL du webhook}}</label>
            <div class="col-md-6">
                <div class="input-group">
                    <input id="webhook_url" type="text" class="form-control roundedLeft" readonly value=""/>
                    <span class="input-group-btn">
                        <a id="webhook_copy" class="btn btn-default" title="{{Copier}}"><i class="fas fa-copy"></i>
                        </a><a id="webhook_regen" class="btn btn-default roundedRight" title="{{Régénérer le jeton}}"><i class="fas fa-sync"></i></a>
                    </span>
                </div>
                <div class="help-block">{{webhook_desc}}</div>
            </div>
        </div>

        <legend><i class="fas fa-hdd"></i> {{Sauvegarde}}</legend>
        <div class="form-group" id="medias_backup">
            <label class="col-md-4 control-label">{{Inclure les vidéos/images des caméras dans la sauvegarde Jeedom ?}}</label>
            <div class="col-md-4">
                <input type="checkbox" class="configKey" data-l1key="include_medias_in_backup"/>
                <div class="help-block">{{backup desc}}</div>
            </div>
        </div>
    </fieldset>
</form>
<script>
    function blinkUpdateThumbOptions() {
        var value = document.querySelector('#thumb_type_select').value;
        document.querySelector('#fallback_thumb').style.display = (value == 2 || value == 3) ? 'block' : 'none';
        document.querySelector('#warning_thumb').style.display = (value == 2) ? 'block' : 'none';
    }
    document.querySelector('#thumb_type_select').addEventListener('change', function (event) {
        blinkUpdateThumbOptions();
        // Choix explicite de l'utilisateur : la vignette de la dernière vidéo n'existe pas en stockage local.
        if (event.isTrusted && this.value == 2) {
            document.querySelector('#fallback_checkbox').checked = true;
        }
    });
    function blinkUpdateIntervalWarning() {
        var select = document.querySelector('#scan_interval_select');
        var tooShort = (select.value == '1m');
        document.querySelector('#warning_interval').style.display = tooShort ? 'block' : 'none';
        select.closest('.form-group').classList.toggle('has-error', tooShort);
    }
    document.querySelector('#scan_interval_select').addEventListener('change', blinkUpdateIntervalWarning);

    function loadWebhookInfo(action) {
        domUtils.ajax({
            type: 'POST',
            url: 'plugins/blink_camera/core/ajax/blink_camera.ajax.php',
            data: { action: action },
            dataType: 'json',
            error: function () {},
            success: function (data) {
                if (data && data.state === 'ok') {
                    try {
                        var p = JSON.parse(data.result);
                        document.querySelector('#webhook_url').value = p.url || '';
                    } catch (e) {}
                }
            }
        });
    }
    loadWebhookInfo('getWebhookInfo');
    document.querySelector('#webhook_regen').addEventListener('click', function (event) {
        event.preventDefault();
        jeeDialog.confirm('{{Régénérer le jeton invalidera l\'URL actuelle. Continuer ?}}', function (result) {
            if (result) {
                loadWebhookInfo('regenerateWebhookToken');
            }
        });
    });
    document.querySelector('#webhook_copy').addEventListener('click', function (event) {
        event.preventDefault();
        var url = document.querySelector('#webhook_url').value;
        if (url === '') { return; }
        var input = document.querySelector('#webhook_url');
        input.select();
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(url);
        } else {
            document.execCommand('copy');
        }
        jeedomUtils.showAlert({ message: '{{URL copiée}}', level: 'success' });
    });
</script>
<?php include_file('desktop', 'blink_camera', 'js', 'blink_camera'); ?>
