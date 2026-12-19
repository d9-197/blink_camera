function openScan(event) {
  jeeDialog.dialog({
    id: 'md_blinkScan',
    title: "{{Ajout des caméras}}",
    buttons: {
      confirm: {
        label: '<i class="icon securite-exit7"></i> {{Fermer}}',
        className: 'success',
        callback: {
          click: function(event) {
            reloadParentPage();
          }
        }
      },
      cancel: {
        className: 'hidden'
      }
    },
    contentUrl: 'index.php?v=d&plugin=blink_camera&modal=blink_camera.scan'
  });
}
document.querySelector(".eqLogicAction[data-action=scan]").addEventListener('click', openScan);

function openAccount(event) {
  jeeDialog.dialog({
    id: 'md_blinkAccounts',
    title: "{{Comptes Blink}}",
    buttons: {
      confirm: {
        label: '<i class="icon securite-exit7"></i> {{Fermer}}',
        className: 'success',
        callback: {
          click: function(event) {
            event.target.closest('#md_blinkAccounts')._jeeDialog.destroy();
          }
        }
      },
      cancel: {
        className: 'hidden'
      }
    },
    contentUrl: 'index.php?v=d&plugin=blink_camera&modal=blink_camera.account&id=' + document.getElementById('ideq').value });
}
document.querySelector(".eqLogicAction[data-action=account]").addEventListener('click', openAccount);
/*
 * Listes Compte / Système / Caméra de la page équipement.
 * Une seule requête asynchrone (getSelectData) remplit les trois listes ; le serveur n'interroge
 * Blink que pour le compte affiché et garde le résultat en cache quelques minutes.
 * Le bouton "Recharger" force la relecture chez Blink (refresh=1).
 */
var blinkSelectState = { email: '', networks: [], requestId: 0 };

function blinkAjax(data, success) {
  domUtils.ajax({
    type: "POST",
    url: "plugins/blink_camera/core/ajax/blink_camera.ajax.php",
    data: data,
    dataType: 'json',
    global: false,
    error: function (request, status, error) {
      handleAjaxError(request, status, error);
    },
    success: function (res) {
      if (!res || res.state != 'ok') {
        jeedomUtils.showAlert({ message: (res && res.result) ? res.result : '{{Erreur}}', level: 'danger' });
        return;
      }
      if (success) { success(res.result); }
    }
  });
}

function blinkFillSelect(selectId, items, valueKey, textKey, selectedValue, selectedText) {
  var select = document.getElementById(selectId);
  var html = '';
  var found = false;
  (items || []).forEach(function (item) {
    var value = (valueKey === null) ? item : item[valueKey];
    var text = (textKey === null) ? item : item[textKey];
    if (String(value) === String(selectedValue)) { found = true; }
    html += '<option value="' + blinkEscapeHtml(value) + '">' + blinkEscapeHtml(text) + '</option>';
  });
  // Valeur enregistrée sur l'équipement mais absente chez Blink : on la garde affichée.
  if (!found && selectedValue !== '' && selectedValue !== null && typeof selectedValue !== 'undefined') {
    html += '<option value="' + blinkEscapeHtml(selectedValue) + '">' + blinkEscapeHtml(selectedText || selectedValue) + '</option>';
  }
  select.innerHTML = html;
  if (selectedValue !== '' && selectedValue !== null && typeof selectedValue !== 'undefined') {
    select.value = String(selectedValue);
  }
  select.disabled = false;
}

function blinkCamerasOf(networkId) {
  var cams = [];
  blinkSelectState.networks.forEach(function (net) {
    if (String(net.network_id) === String(networkId)) { cams = net.camera || []; }
  });
  return cams;
}

function blinkSetSelectsLoading() {
  ['select_email', 'select_reseau', 'select_camera'].forEach(function (id) {
    var select = document.getElementById(id);
    select.disabled = true;
    select.innerHTML = '<option value="">{{Chargement...}}</option>';
  });
}

// Remplit les trois listes avec les valeurs de l'équipement.
function initSelect(refresh) {
  var ideq = document.getElementById('ideq').value;
  if (ideq == '') { return; }
  var requestId = ++blinkSelectState.requestId;
  blinkSetSelectsLoading();
  blinkAjax({ action: 'getSelectData', ideq: ideq, refresh: refresh ? 1 : 0 }, function (result) {
    if (requestId !== blinkSelectState.requestId) { return; } // réponse d'un chargement plus ancien
    var data = JSON.parse(result);
    blinkSelectState.email = data.email;
    blinkSelectState.networks = data.networks || [];
    if (data.warning) { jeedomUtils.showAlert({ message: data.warning, level: 'warning' }); }
    var cur = data.current || {};
    var sameAccount = (cur.email === data.email);
    blinkFillSelect('select_email', data.emails, null, null, data.email, data.email);
    blinkFillSelect('select_reseau', blinkSelectState.networks, 'network_id', 'network_name',
      sameAccount ? cur.network_id : '', sameAccount ? cur.network_name : '');
    var netId = document.getElementById('select_reseau').value;
    blinkFillSelect('select_camera', blinkCamerasOf(netId), 'device_id', 'device_name',
      (sameAccount && netId === cur.network_id) ? cur.camera_id : '',
      (sameAccount && netId === cur.network_id) ? cur.camera_name : '');
  });
}

// Enregistre en une seule sauvegarde le compte, le système et la caméra sélectionnés.
function blinkSaveSelection() {
  var ideq = document.getElementById('ideq').value;
  if (ideq == '') { return; }
  var net = document.getElementById('select_reseau');
  var cam = document.getElementById('select_camera');
  blinkAjax({
    action: 'setBlinkDevice',
    ideq: ideq,
    email: document.getElementById('select_email').value,
    netid: net.value,
    netname: net.selectedIndex >= 0 ? net.options[net.selectedIndex].text : '',
    devid: cam.value,
    devname: cam.selectedIndex >= 0 ? cam.options[cam.selectedIndex].text : ''
  });
}

// Changement de compte : on charge ses systèmes, on prend le premier système et la première caméra.
function blinkOnEmailChange() {
  var email = document.getElementById('select_email').value;
  var requestId = ++blinkSelectState.requestId;
  ['select_reseau', 'select_camera'].forEach(function (id) {
    var select = document.getElementById(id);
    select.disabled = true;
    select.innerHTML = '<option value="">{{Chargement...}}</option>';
  });
  blinkAjax({ action: 'getSelectData', ideq: document.getElementById('ideq').value, email: email }, function (result) {
    if (requestId !== blinkSelectState.requestId) { return; }
    var data = JSON.parse(result);
    blinkSelectState.email = data.email;
    blinkSelectState.networks = data.networks || [];
    if (data.warning) { jeedomUtils.showAlert({ message: data.warning, level: 'warning' }); }
    blinkFillSelect('select_reseau', blinkSelectState.networks, 'network_id', 'network_name', '', '');
    blinkFillSelect('select_camera', blinkCamerasOf(document.getElementById('select_reseau').value), 'device_id', 'device_name', '', '');
    blinkSaveSelection();
  });
}

// Changement de système : les caméras sont déjà connues, aucun appel à Blink.
function blinkOnNetworkChange() {
  blinkFillSelect('select_camera', blinkCamerasOf(document.getElementById('select_reseau').value), 'device_id', 'device_name', '', '');
  blinkSaveSelection();
}

function checkOptionValueExist(mySelect, myOption) {
  for (i = 0; i < document.getElementById(mySelect).length; ++i) {
    if (document.getElementById(mySelect).options[i].value == myOption) {
      return true;
    }
  }
  return false;
}
function updateConfigAccount(email, key, value) {
  domUtils.ajax({
    type: "POST",
    async: false,
    url: "plugins/blink_camera/core/ajax/blink_camera.ajax.php",
    data: {
      action: "update_cfg_account",
      email: email,
      key: key,
      value: '' + value,
    },
    dataType: 'json',
    error: function (request, status, error) {
      handleAjaxError(request, status, error, document.getElementById('div_alert'));
    },
    success: function (data) {
      $res = JSON.parse(JSON.parse(data.result));
      if ($res.status != "true") {
        jeedomUtils.showAlert({ message: "{{Erreur lors de la mise à jour de la configuration du compte}}", level: 'warning' });
      }
      return;
    }
  });
}
function blinkEscapeHtml(value) {
  return String(value).replace(/[&<>"']/g, function (c) {
    return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
  });
}
// Demande de confirmation (boîte de dialogue Jeedom, window.confirm en repli) avant une action destructrice
function blinkConfirm(message, callback) {
  if (typeof jeeDialog !== 'undefined' && typeof jeeDialog.confirm === 'function') {
    jeeDialog.confirm(message, function (result) {
      if (result) { callback(); }
    });
  } else if (window.confirm(message.replace(/<[^>]*>/g, ' '))) {
    callback();
  }
}
// Recharge la fenêtre des comptes (ferme la fenêtre ouverte puis la rouvre)
function reloadAccountDialog() {
  var dlg = document.getElementById('md_blinkAccounts');
  if (dlg && dlg._jeeDialog) { dlg._jeeDialog.destroy(); }
  openAccount();
}
function reinitAccounts() {
  var button = document.getElementById('bt_reinit');
  var count = button ? (parseInt(button.getAttribute('data-count'), 10) || 0) : 0;
  var message = '{{Supprimer TOUS les comptes Blink}} (' + count + ') ?'
    + '<br><br><span class="text-danger">{{Les équipements ne pourront plus se connecter à Blink tant qu’un compte n’est pas recréé.}}</span>'
    + '<br><br>{{Cette action est irréversible.}}';
  blinkConfirm(message, function () {
    domUtils.ajax({
      type: "POST",
      async: false,
      url: "plugins/blink_camera/core/ajax/blink_camera.ajax.php",
      data: {
        action: "reinit_cfg_account"
      },
      dataType: 'json',
      error: function (request, status, error) {
        handleAjaxError(request, status, error, document.getElementById('div_alert'));
      },
      success: function (data) {
        $res = JSON.parse(JSON.parse(data.result));
        if ($res.status != "true") {
          jeedomUtils.showAlert({ message: "{{Erreur lors de la réinitialisation de la configuration des comptes}}", level: 'warning' });
        }
        return;
      }
    });
    reloadAccountDialog();
  });
}
function removeConfigAccount(accountNumber) {
  var email = document.getElementById("email_" + accountNumber).value;
  var button = document.getElementById("bt_del_account_" + accountNumber);
  var eqCount = button ? (parseInt(button.getAttribute('data-eqcount'), 10) || 0) : 0;
  var message = '{{Supprimer le compte Blink}} <b>' + blinkEscapeHtml(email) + '</b> ?';
  if (eqCount > 0) {
    message += '<br><br><span class="text-danger">' + eqCount + ' {{équipement(s) utilisent ce compte et ne pourront plus se connecter à Blink.}}</span>';
  }
  message += '<br><br>{{Cette action est irréversible.}}';
  blinkConfirm(message, function () {
    domUtils.ajax({
      type: "POST",
      async: false,
      url: "plugins/blink_camera/core/ajax/blink_camera.ajax.php",
      data: {
        action: "remove_cfg_account",
        email: email
      },
      dataType: 'json',
      error: function (request, status, error) {
        handleAjaxError(request, status, error, document.getElementById('div_alert'));
      },
      success: function (data) {
        $res = JSON.parse(JSON.parse(data.result));
        if ($res.status != "true") {
          jeedomUtils.showAlert({ message: "{{Erreur lors de la mise à jour de la configuration du compte}}", level: 'warning' });
        }
        return;
      }
    });
    reloadAccountDialog();
  });
}
function savePwd(accountNumber) {
  // Champ vide = on conserve le mot de passe enregistré (il n'est jamais renvoyé au navigateur)
  if (document.getElementById("pwd_" + accountNumber).value === '') { return; }
  updateConfigAccount(document.getElementById("email_" + accountNumber).value, 'pwd', document.getElementById("pwd_" + accountNumber).value);
};
function addAccount() {
  var emailInput = document.getElementById('new_email');
  var pwdInput = document.getElementById('new_pwd');
  var button = document.getElementById('bt_new_account');
  var email = emailInput.value.trim();
  var pwd = pwdInput ? pwdInput.value : '';
  if (email.length > 254 || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
    jeedomUtils.showAlert({ message: "{{Adresse e-mail invalide}}", level: 'warning' });
    emailInput.focus();
    return;
  }
  var exists = false;
  document.querySelectorAll('input[id^="email_"]').forEach(function (input) {
    if (input.value.toLowerCase() === email.toLowerCase()) { exists = true; }
  });
  if (exists) {
    jeedomUtils.showAlert({ message: "{{Ce compte existe déjà}}", level: 'warning' });
    emailInput.focus();
    return;
  }
  if (button) { button.disabled = true; }
  updateConfigAccount(email, 'new', 'xxx');
  if (pwd !== '') { updateConfigAccount(email, 'pwd', pwd); }
  // La fenêtre est rechargée : le test de connexion (ou le focus sur le mot de passe) se fait à la fin du chargement
  window.blinkPendingAccount = { email: email, test: pwd !== '' };
  reloadAccountDialog();
};
// Appelée à la fin du chargement de la fenêtre des comptes
function blinkAccountDialogReady() {
  var pending = window.blinkPendingAccount;
  window.blinkPendingAccount = null;
  var newEmail = document.getElementById('new_email');
  if (!pending) {
    if (newEmail) { newEmail.focus(); }
    return;
  }
  var found = null;
  document.querySelectorAll('input[id^="email_"]').forEach(function (input) {
    if (input.value === pending.email) { found = input.id.replace('email_', ''); }
  });
  if (found === null) { return; }
  if (pending.test) {
    checkConnexionBlink(found);
  } else {
    var pwd = document.getElementById('pwd_' + found);
    if (pwd) { pwd.focus(); pwd.scrollIntoView({ block: 'center' }); }
  }
}
function checkConnexionBlink(accountNumber) {
  savePwd(accountNumber);
  domUtils.ajax({
    type: "POST",
    url: "plugins/blink_camera/core/ajax/blink_camera.ajax.php",
    data: {
      action: "test_blink",
      email: document.getElementById("email_" + accountNumber).value
    },
    dataType: 'json',
    error: function (request, status, error) {
      handleAjaxError(request, status, error, document.getElementById('div_alert'));
    },
    success: function (data) {
      $res = JSON.parse(JSON.parse(data.result));
      if ($res.token == "true") {
        document.getElementById('verifdiv_' + accountNumber).unseen();
        if (document.getElementById('blink_cfg')!=null) { document.getElementById('blink_cfg').seen();}
        jeedomUtils.showAlert({ title:document.getElementById("email_" + accountNumber).value,message: "{{Connexion à votre compte Blink OK}}" , level: 'info' });
        //checkBlinkCameraConfig();
        //sessionStorage.setItem("blink_camera_refresh", "REFRESH");
      } else if ($res.token == "verif") {
        jeedomUtils.showAlert({ message: "{{Connexion à votre compte Blink OK mais un code de vérification est nécessaire}} (" + document.getElementById("email_" + accountNumber).value + ")", level: 'warning' });
        //jeedomUtils.showAlert({message: "{{Connexion à votre compte Blink OK - Email de vérification nécessaire}}", level: 'info'});
        document.getElementById('verifdiv_' + accountNumber).seen();
      } else if ($res.token == "limit") {
        jeedomUtils.showAlert({ message: "{{limite connexion}}", level: 'danger' });
        document.getElementById('verifdiv_' + accountNumber).unseen();
        //jeedomUtils.showAlert({message: "{{Erreur de connexion à votre compte Blink}}", level: 'danger'});
        if (document.getElementById('blink_cfg')!=null) {document.getElementById('blink_cfg').unseen();}
      } else {
        jeedomUtils.showAlert({ message: "{{Erreur de connexion à votre compte Blink}} (" + document.getElementById("email_" + accountNumber).value + ")", level: 'danger' });
        document.getElementById('verifdiv_' + accountNumber).unseen();
        //jeedomUtils.showAlert({message: "{{Erreur de connexion à votre compte Blink}}", level: 'danger'});
        if (document.getElementById('blink_cfg')!=null) {document.getElementById('blink_cfg').unseen();}
      }
      return;
    }
  });
};
function forcePinVerif(accountNumber) {
  updateConfigAccount(document.getElementById("email_" + accountNumber).value, 'verif', 'false');
  checkConnexionBlink(accountNumber);
};

function verifyPin(accountNumber) {
  domUtils.ajax({
    type: 'POST',
    url: 'plugins/blink_camera/core/ajax/blink_camera.ajax.php',
    data: {
      action: 'verifyPinCode',
      pin: document.getElementById("pincode_" + accountNumber).value,
      email: document.getElementById("email_" + accountNumber).value
    },
    dataType: 'json',
    global: false,
    error: function (request, status, error) {
      bootbox.alert("ERREUR 'verifyPinCode' !<br>Erreur lors l'envoi du code de vérification à Blink.");
    },
    success: function (json_res) {
      checkConnexionBlink(accountNumber);
    }
  });
};
function reloadParentPage(e) {
  document.querySelector('.btClose').removeEventListener('click',reloadParentPage,{ once: true });
  var vars = getUrlVars()
  var url = 'index.php?'
  for (var i in vars) {
      if (i != 'id' && i != 'saveSuccessFull' && i != 'removeSuccessFull') {
          url += i + '=' + vars[i].replace('#', '') + '&'
      }
  }   
  url=url.substring(0, url.length - 1);
  jeedomUtils.loadPage(url)
};
function loadCameraPage(idcam) {
  var vars = getUrlVars()
  var url = 'index.php?'
  for (var i in vars) {
      if (i != 'id' && i != 'saveSuccessFull' && i != 'removeSuccessFull') {
          url += i + '=' + vars[i].replace('#', '') + '&'
      }
  }   
  url += 'id='+idcam
  jeedomUtils.loadPage(url)
};
document.querySelectorAll('.bt_return_cfg').forEach(function (key, value) {key.addEventListener('click',reloadParentPage);})
