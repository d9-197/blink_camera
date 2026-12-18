/*
 * Affichage d'une commande dans l'onglet "Commandes" de l'équipement.
 * Appelée automatiquement par core/js/plugin.template.js.
 * Le réordonnancement par glisser-déposer est géré par le core (Jeedom >= 4.4).
 */
function addCmdToTable(_cmd) {
    if (!isset(_cmd)) {
        var _cmd = { configuration: {} };
    }
    if (!isset(_cmd.configuration)) {
        _cmd.configuration = {};
    }
    // Commande créée par le plugin (logicalId renseigné).
    var isPluginCmd = init(_cmd.logicalId) != '';
    // Seules les commandes info ajoutées à la main peuvent être supprimées.
    var canRemove = !isPluginCmd && (init(_cmd.type) == 'info' || init(_cmd.type) == '');

    var tr = '<td class="hidden-xs">';
    tr += '<span class="cmdAttr" data-l1key="id"></span>';
    tr += '</td>';
    tr += '<td>';
    tr += '<div class="input-group">';
    tr += '<input class="cmdAttr form-control input-sm roundedLeft" data-l1key="name" placeholder="{{Nom de la commande}}">';
    tr += '<span class="input-group-btn"><a class="cmdAction btn btn-sm btn-default" data-l1key="chooseIcon" title="{{Choisir une icône}}"><i class="fas fa-icons"></i></a></span>';
    tr += '<span class="cmdAttr input-group-addon roundedRight" data-l1key="display" data-l2key="icon" style="font-size:19px;padding:0 5px 0 0!important;"></span>';
    tr += '</div>';
    if (isPluginCmd) {
        tr += '<span class="small text-muted" title="{{Identifiant logique}}">' + init(_cmd.logicalId) + '</span>';
    }
    tr += '</td>';
    tr += '<td>';
    tr += '<span class="type" type="' + init(_cmd.type) + '">' + jeedom.cmd.availableType() + '</span>';
    tr += '<span class="subType" subType="' + init(_cmd.subType) + '"></span>';
    tr += '</td>';
    tr += '<td>';
    tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isVisible" checked/>{{Afficher}}</label> ';
    if (init(_cmd.type) != 'action') {
        tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isHistorized"/>{{Historiser}}</label> ';
    }
    if (init(_cmd.subType) == 'binary') {
        tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="display" data-l2key="invertBinary"/>{{Inverser}}</label> ';
    }
    if (init(_cmd.type) != 'action' && (init(_cmd.subType) == 'numeric' || !isPluginCmd)) {
        tr += '<div style="margin-top:7px;">';
        tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="minValue" placeholder="{{Min}}" title="{{Min}}" style="width:30%;max-width:80px;display:inline-block;margin-right:2px;">';
        tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="maxValue" placeholder="{{Max}}" title="{{Max}}" style="width:30%;max-width:80px;display:inline-block;margin-right:2px;">';
        tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="unite" placeholder="{{Unité}}" title="{{Unité}}" style="width:30%;max-width:80px;display:inline-block;margin-right:2px;">';
        tr += '</div>';
    }
    tr += '</td>';
    tr += '<td>';
    tr += '<span class="cmdAttr" data-l1key="htmlstate"></span>';
    tr += '</td>';
    tr += '<td>';
    if (is_numeric(_cmd.id)) {
        tr += '<a class="btn btn-default btn-xs cmdAction" data-action="configure" title="{{Configuration avancée}}"><i class="fas fa-cogs"></i></a> ';
        tr += '<a class="btn btn-default btn-xs cmdAction" data-action="test"><i class="fas fa-rss"></i> {{Tester}}</a>';
    }
    if (canRemove) {
        tr += '<i class="fas fa-minus-circle pull-right cmdAction cursor" data-action="remove" title="{{Supprimer la commande}}"></i>';
    }
    tr += '</td>';

    var newRow = document.createElement('tr');
    newRow.innerHTML = tr;
    newRow.addClass('cmd');
    newRow.setAttribute('data-cmd_id', init(_cmd.id));
    document.getElementById('table_cmd').querySelector('tbody').appendChild(newRow);

    jeedom.eqLogic.buildSelectCmd({
        id: document.querySelector('.eqLogicAttr[data-l1key="id"]').jeeValue(),
        filter: { type: 'info' },
        error: function (error) {
            jeedomUtils.showAlert({ message: error.message, level: 'danger' });
        },
        success: function (result) {
            newRow.setJeeValues(_cmd, '.cmdAttr');
            jeedom.cmd.changeType(newRow, init(_cmd.subType));
            // Type et sous-type sont fixés par le plugin (une commande ajoutée à la main est une info).
            newRow.querySelectorAll('.cmdAttr[data-l1key="type"], .cmdAttr[data-l1key="subType"]').forEach(function (el) {
                el.disabled = true;
            });
        }
    });
}
