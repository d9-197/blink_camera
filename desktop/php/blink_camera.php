<?php
if (!isConnect('admin')) {
    throw new Exception('{{401 - Accès non autorisé}}');
}
$plugin = plugin::byId('blink_camera');
sendVarToJS('eqType', $plugin->getId());
$eqLogics = eqLogic::byType($plugin->getId());
?>

<div class="row row-overflow">
    <!-- Page d'accueil du plugin -->
    <div class="col-xs-12 eqLogicThumbnailDisplay">
        <legend><i class="fas fa-cog"></i> {{Gestion}}</legend>
        <div class="eqLogicThumbnailContainer">
            <div class="cursor eqLogicAction logoPrimary" data-action="add">
                <i class="fas fa-plus-circle"></i>
                <br>
                <span>{{Ajouter}}</span>
            </div>
            <div class="cursor eqLogicAction logoSecondary" data-action="scan">
                <i class="fas fa-search-plus"></i>
                <br>
                <span>{{Ajouter toutes les caméras}}</span>
            </div>
            <div class="cursor eqLogicAction logoSecondary" data-action="account">
                <i class="fas fa-user-shield"></i>
                <br>
                <span>{{Comptes Blink}}</span>
            </div>
            <div class="cursor eqLogicAction logoSecondary" data-action="gotoPluginConf">
                <i class="fas fa-wrench"></i>
                <br>
                <span>{{Configuration}}</span>
            </div>
        </div>

        <legend><i class="fas fa-video"></i> {{Mes caméras}}</legend>
        <?php
        if (count($eqLogics) == 0) {
            echo '<br><div class="text-center" style="font-size:1.2em;font-weight:bold;">{{Aucun équipement Blink. Commencez par déclarer un compte (Comptes Blink), puis cliquez sur "Ajouter toutes les caméras".}}</div>';
        } else {
            echo '<div class="input-group" style="margin:5px;">';
            echo '<input class="form-control roundedLeft" placeholder="{{Rechercher}}" id="in_searchEqlogic">';
            echo '<div class="input-group-btn">';
            echo '<a id="bt_resetSearch" class="btn" style="width:30px"><i class="fas fa-times"></i></a>';
            echo '<a class="btn roundedRight hidden" id="bt_pluginDisplayAsTable" data-coreSupport="1" data-state="0"><i class="fas fa-grip-lines"></i></a>';
            echo '</div>';
            echo '</div>';

            echo '<div class="eqLogicThumbnailContainer">';
            foreach ($eqLogics as $eqLogic) {
                $opacity = ($eqLogic->getIsEnable()) ? '' : 'disableCard';
                $deviceType = $eqLogic->getBlinkHumanDeviceType();
                $storage = $eqLogic->getConfiguration('storage');
                $details = $deviceType . (($storage != '') ? ' - {{Stockage}} ' . $storage : '');
                echo '<div class="eqLogicDisplayCard cursor ' . $opacity . '" data-eqLogic_id="' . $eqLogic->getId() . '" title="' . htmlspecialchars($details, ENT_QUOTES) . '">';
                echo '<img src="' . $plugin->getPathImgIcon() . '"/>';
                echo '<br>';
                echo '<span class="name">' . $eqLogic->getHumanName(true, true) . '</span>';
                echo '<span class="hiddenAsCard displayTableRight hidden">';
                echo '<span class="label label-info">' . htmlspecialchars($details, ENT_QUOTES) . '</span> ';
                echo ($eqLogic->getIsVisible() == 1) ? '<i class="fas fa-eye" title="{{Equipement visible}}"></i>' : '<i class="fas fa-eye-slash" title="{{Equipement non visible}}"></i>';
                echo '</span>';
                echo '</div>';
            }
            echo '</div>';
        }
        ?>
    </div> <!-- /.eqLogicThumbnailDisplay -->

    <!-- Page de l'équipement -->
    <div class="col-xs-12 eqLogic" style="display: none;">
        <div class="input-group pull-right" style="display:inline-flex;">
            <span class="input-group-btn">
                <!-- Les balises <a></a> sont fermées à la ligne suivante pour éviter les espaces entre les boutons. -->
                <a class="btn btn-sm btn-default eqLogicAction roundedLeft" data-action="configure"><i class="fas fa-cogs"></i><span class="hidden-xs"> {{Configuration avancée}}</span>
                </a><a class="btn btn-sm btn-success eqLogicAction" data-action="save"><i class="fas fa-check-circle"></i> {{Sauvegarder}}
                </a><a class="btn btn-sm btn-danger eqLogicAction roundedRight" data-action="remove"><i class="fas fa-minus-circle"></i> {{Supprimer}}
                </a>
            </span>
        </div>
        <ul class="nav nav-tabs" role="tablist">
            <li role="presentation"><a href="#" class="eqLogicAction" aria-controls="home" role="tab" data-toggle="tab" data-action="returnToThumbnailDisplay"><i class="fas fa-arrow-circle-left"></i></a></li>
            <li role="presentation" class="active"><a href="#eqlogictab" aria-controls="home" role="tab" data-toggle="tab"><i class="fas fa-tachometer-alt"></i> {{Equipement}}</a></li>
            <li role="presentation"><a href="#commandtab" aria-controls="home" role="tab" data-toggle="tab"><i class="fas fa-list"></i> {{Commandes}}</a></li>
        </ul>
        <div class="tab-content">
            <!-- Onglet Equipement -->
            <div role="tabpanel" class="tab-pane active" id="eqlogictab">
                <form class="form-horizontal">
                    <fieldset>
                        <!-- Colonne gauche : paramètres -->
                        <div class="col-lg-6">
                            <legend><i class="fas fa-wrench"></i> {{Paramètres généraux}}</legend>
                            <div class="form-group">
                                <label class="col-sm-4 control-label">{{Nom de l'équipement}}</label>
                                <div class="col-sm-6">
                                    <input id="ideq" type="text" class="eqLogicAttr form-control" data-l1key="id" style="display:none;">
                                    <input type="text" class="eqLogicAttr form-control" data-l1key="name" placeholder="{{Nom de l'équipement}}">
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="col-sm-4 control-label">{{Objet parent}}</label>
                                <div class="col-sm-6">
                                    <select id="sel_object" class="eqLogicAttr form-control" data-l1key="object_id">
                                        <option value="">{{Aucun}}</option>
                                        <?php
                                        $options = '';
                                        foreach ((jeeObject::buildTree(null, false)) as $object) {
                                            $options .= '<option value="' . $object->getId() . '">' . str_repeat('&nbsp;&nbsp;', $object->getConfiguration('parentNumber')) . $object->getName() . '</option>';
                                        }
                                        echo $options;
                                        ?>
                                    </select>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="col-sm-4 control-label">{{Catégorie}}</label>
                                <div class="col-sm-6">
                                    <?php
                                    foreach (jeedom::getConfiguration('eqLogic:category') as $key => $value) {
                                        echo '<label class="checkbox-inline">';
                                        echo '<input type="checkbox" class="eqLogicAttr" data-l1key="category" data-l2key="' . $key . '">' . $value['name'];
                                        echo '</label>';
                                    }
                                    ?>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="col-sm-4 control-label">{{Options}}</label>
                                <div class="col-sm-6">
                                    <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isEnable" checked>{{Activer}}</label>
                                    <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isVisible" checked>{{Visible}}</label>
                                </div>
                            </div>

                            <legend><i class="fas fa-video"></i> {{Caméra Blink associée}}
                                <a class="btn btn-default btn-xs pull-right" id="bt_refresh_blink_cfg" title="{{Recharger les listes depuis les serveurs Blink}}"><i class="fas fa-sync"></i> {{Recharger}}</a>
                            </legend>
                            <div class="form-group">
                                <label class="col-sm-4 control-label">{{Compte Blink}}
                                    <sup><i class="fas fa-question-circle tooltips" title="{{Les comptes se déclarent depuis la page du plugin, bouton Comptes Blink}}"></i></sup>
                                </label>
                                <div class="col-sm-6">
                                    <select id="select_email" class="form-control"></select>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="col-sm-4 control-label">{{Système}}
                                    <sup><i class="fas fa-question-circle tooltips" title="{{Système (network) Blink auquel la caméra est rattachée}}"></i></sup>
                                </label>
                                <div class="col-sm-6">
                                    <select id="select_reseau" class="form-control"></select>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="col-sm-4 control-label">{{Caméra}}</label>
                                <div class="col-sm-6">
                                    <select id="select_camera" class="form-control"></select>
                                </div>
                            </div>

                            <legend><i class="fas fa-info"></i> {{Description}}</legend>
                            <div class="form-group">
                                <label class="col-sm-4 control-label">{{Commentaire}}</label>
                                <div class="col-sm-6">
                                    <textarea class="form-control eqLogicAttr autogrow" data-l1key="comment"></textarea>
                                </div>
                            </div>
                        </div>

                        <!-- Colonne droite : informations en lecture seule -->
                        <div class="col-lg-6" id="blink_info_panel">
                            <legend><i class="fas fa-info-circle"></i> {{Informations Blink}}
                                <a class="btn btn-default btn-xs pull-right" id="bt_refresh_blink_info" title="{{Recharger}}"><i class="fas fa-sync"></i></a>
                            </legend>
                            <table class="table table-condensed blink-info-table">
                                <tbody>
                                    <tr><th colspan="2"><i class="fas fa-video"></i> {{Caméra}}</th></tr>
                                    <tr><td>{{Modèle}}</td><td id="info_model">-</td></tr>
                                    <tr><td>{{Stockage}}</td><td id="info_storage">-</td></tr>
                                    <tr><td>{{Caméra (device)}}</td><td id="info_camera">-</td></tr>
                                    <tr><td>{{Caméra armée}}</td><td id="info_armed">-</td></tr>
                                    <tr><td>{{Batterie}}</td><td id="info_battery">-</td></tr>
                                    <tr><td>{{Wifi}}</td><td id="info_wifi">-</td></tr>
                                    <tr><td>{{Température}}</td><td id="info_temp">-</td></tr>

                                    <tr><th colspan="2"><i class="fas fa-bell"></i> {{Evénements}}</th></tr>
                                    <tr><td>{{Dernier événement}}</td><td id="info_last_event">-</td></tr>
                                    <tr><td>{{Source dernier événement}}</td><td id="info_source_last_event">-</td></tr>
                                    <tr><td>{{Dernière notif. détection}}</td><td id="info_last_motion_event">-</td></tr>

                                    <tr><th colspan="2"><i class="fas fa-user"></i> {{Compte et système}}</th></tr>
                                    <tr><td>{{Email}}</td><td id="info_email">-</td></tr>
                                    <tr><td>{{Connecté ?}}</td><td id="info_connected">-</td></tr>
                                    <tr><td>{{Compte / Région}}</td><td id="info_account">-</td></tr>
                                    <tr><td>{{Système (network)}}</td><td id="info_network">-</td></tr>
                                    <tr><td>{{Sync module}}</td><td id="info_sync_id">-</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </fieldset>
                </form>
            </div><!-- /#eqlogictab -->

            <!-- Onglet Commandes -->
            <div role="tabpanel" class="tab-pane" id="commandtab">
                <a class="btn btn-default btn-sm pull-right cmdAction" data-action="add" style="margin-top:5px;"><i class="fas fa-plus-circle"></i> {{Ajouter une commande}}</a>
                <br><br>
                <div class="table-responsive">
                    <table id="table_cmd" class="table table-bordered table-condensed">
                        <thead>
                            <tr>
                                <th class="hidden-xs" style="min-width:50px;width:70px;">ID</th>
                                <th style="min-width:200px;width:350px;">{{Nom}}</th>
                                <th style="width:150px;">{{Type}}</th>
                                <th style="min-width:260px;">{{Options}}</th>
                                <th>{{Etat}}</th>
                                <th style="min-width:80px;width:160px;">{{Actions}}</th>
                            </tr>
                        </thead>
                        <tbody>
                        </tbody>
                    </table>
                </div>
            </div><!-- /#commandtab -->
        </div><!-- /.tab-content -->
    </div><!-- /.eqLogic -->
</div><!-- /.row row-overflow -->

<?php include_file('desktop', 'blink_camera', 'js', 'blink_camera'); ?>
<?php include_file('core', 'plugin.template', 'js'); ?>
<?php include_file('desktop', 'blink_camera', 'css', 'blink_camera'); ?>
<?php include_file('desktop', 'blink_camera_config2', 'js', 'blink_camera'); ?>
<script>
function onVisible(element, callback) {
    new IntersectionObserver((entries, observer) => {
        entries.forEach(entry => {
            if (entry.intersectionRatio > 0) {
                callback(element);
                observer.disconnect();
            }
        });
    }).observe(element);
}
// Chargement des listes et du panneau d'informations à l'affichage d'un équipement.
// L'IntersectionObserver et l'événement "change" de #ideq peuvent se déclencher tous les deux
// pour le même affichage : on ignore un second déclenchement pour le même équipement à moins de 2 s.
var blinkLastLoad = { id: '', at: 0 };
function blinkLoadEquipment(force) {
    var ideq = document.getElementById('ideq').value;
    if (ideq == '') { return; }
    var now = Date.now();
    if (!force && blinkLastLoad.id === ideq && (now - blinkLastLoad.at) < 2000) { return; }
    blinkLastLoad = { id: ideq, at: now };
    initSelect(force);
    loadEquipmentInfo();
}
onVisible(document.querySelector("#select_camera"), () => {
    blinkLoadEquipment(false);
});
document.querySelector("#select_email").addEventListener("change", blinkOnEmailChange);
document.querySelector("#select_reseau").addEventListener("change", blinkOnNetworkChange);
document.querySelector("#select_camera").addEventListener("change", blinkSaveSelection);
document.querySelector("#ideq").addEventListener("change", (event) => {
    blinkLoadEquipment(false);
});
document.querySelector("#bt_refresh_blink_cfg").addEventListener("click", function (e) {
    blinkLoadEquipment(true);
});

function blinkSetInfo(id, html) {
    var el = document.getElementById(id);
    if (el) { el.innerHTML = html; }
}

function loadEquipmentInfo() {
    var ideq = document.getElementById('ideq').value;
    if (!ideq) { return; }
    domUtils.ajax({
        type: "POST",
        url: "plugins/blink_camera/core/ajax/blink_camera.ajax.php",
        data: { action: "getEquipmentInfo", ideq: ideq },
        dataType: 'json',
        global: false,
        error: function (request, status, error) {},
        success: function (data) {
            if (!data || data.state !== 'ok') { return; }
            var info;
            try { info = JSON.parse(data.result); } catch (e) { return; }
            var esc = function (v) { return blinkEscapeHtml(v); };
            var fmtSimple = function (v, suffix) {
                if (v === '' || v === null || typeof v === 'undefined') { return '-'; }
                return esc(suffix ? v + suffix : v);
            };
            var yesNo = function (b) {
                if (b === null) { return '-'; }
                return b ? '<span class="label label-success">{{Oui}}</span>' : '<span class="label label-danger">{{Non}}</span>';
            };
            var armed = info.cmd_arm_status_camera !== '' ? info.cmd_arm_status_camera : info.cmd_arm_status;
            var armedBool = (armed === '1' || armed === 1) ? true : ((armed === '0' || armed === 0) ? false : null);
            var model = info.cmd_model || ((info.camera_type || '') + (info.camera_type_h ? ' (' + info.camera_type_h + ')' : ''));
            blinkSetInfo('info_model', fmtSimple(model));
            blinkSetInfo('info_storage', fmtSimple(info.storage));
            blinkSetInfo('info_network', esc(info.network_id || '-') + (info.network_name ? ' (' + esc(info.network_name) + ')' : ''));
            blinkSetInfo('info_camera', esc(info.camera_id || '-') + (info.camera_name ? ' (' + esc(info.camera_name) + ')' : ''));
            blinkSetInfo('info_sync_id', fmtSimple(info.sync_id));
            blinkSetInfo('info_account', fmtSimple(info.account_id) + ' / ' + fmtSimple(info.region));
            blinkSetInfo('info_email', fmtSimple(info.email));
            blinkSetInfo('info_connected', yesNo(info.is_connected === true || info.is_connected === 'true' || info.is_connected === 1));
            blinkSetInfo('info_last_event', fmtSimple(info.cmd_last_event));
            blinkSetInfo('info_last_motion_event', fmtSimple(info.cmd_last_motion_event));
            blinkSetInfo('info_source_last_event', fmtSimple(info.cmd_source_last_event));
            blinkSetInfo('info_armed', yesNo(armedBool));
            blinkSetInfo('info_battery', fmtSimple(info.cmd_battery, '%'));
            blinkSetInfo('info_wifi', fmtSimple(info.cmd_wifi_strength, ' dB'));
            blinkSetInfo('info_temp', fmtSimple(info.cmd_temperature, '°'));
        }
    });
}
document.querySelector("#bt_refresh_blink_info").addEventListener("click", function (e) {
    loadEquipmentInfo();
});
</script>
