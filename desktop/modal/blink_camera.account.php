<?php include_file('desktop', 'blink_camera', 'css', 'blink_camera');?>


<?php
// Gestion des comptes Blink (identifiants) : administrateurs uniquement.
if (!isConnect('admin')) {
    throw new Exception('{{401 - Accès non autorisé}}');
}

?>
<div class="panel panel-info">
    <div class="panel-heading"><i class="fas fa-user-plus"></i> {{Ajouter un compte Blink}}</div>
    <div class="panel-body">
        <form class="form-horizontal" id="blink_add_account_form" autocomplete="off" onsubmit="addAccount(); return false;">
            <div class="form-group">
                <label class="col-sm-2 control-label" for="new_email">{{Email}}</label>
                <div class="col-sm-4">
                    <input id="new_email" type="email" class="blink_account form-control" maxlength="254" autocomplete="off" placeholder="{{adresse e-mail du compte Blink}}"/>
                </div>
                <label class="col-sm-2 control-label" for="new_pwd">{{Mot de passe}}</label>
                <div class="col-sm-4">
                    <input id="new_pwd" type="password" class="form-control" autocomplete="new-password" placeholder="{{mot de passe du compte Blink}}"/>
                </div>
            </div>
            <div class="form-group">
                <div class="col-sm-offset-2 col-sm-10">
                    <button type="submit" id="bt_new_account" class="btn btn-success"><i class="fas fa-plus-circle"></i> {{Ajouter et tester la connexion}}</button>
                    <span class="help-block">{{Le compte est ajouté puis la connexion est testée. Si Blink demande un code de vérification (SMS), le champ de saisie s'affiche juste après.}}</span>
                </div>
            </div>
        </form>
    </div>
</div>
<?php
// Les données doivent être chargées AVANT l'en-tête (il affiche le nombre de comptes).
$eqLogics = blink_camera::byType('blink_camera', false);
$config = blink_camera::getAccountConfigDatas(false,false);
if ($config==null) {
    throw new Exception(__('Unable to load Blink Camera configuration.', __FILE__));
}
$accountList = (isset($config['emails']) && is_array($config['emails'])) ? $config['emails'] : array();
$cptAccount=0;
?>
    <div class="panel panel-info">
        <div class="panel-heading"><i class="fa fa-table"></i> {{Comptes Blink}} (<?=count($accountList)?>)</div>
            <form class="form-horizontal">
                <fieldset> 
                <?php 
                foreach ($accountList as $email) {
                // Le mot de passe n'est jamais renvoyé au navigateur : on indique seulement s'il est enregistré.
                $hasPwd=(string) blink_camera::getConfigBlinkAccount($email['email'],'pwd') !== '';
                // Nombre d'équipements qui utilisent ce compte (affiché dans la confirmation de suppression)
                $eqCount=0;
                foreach ($eqLogics as $eqL) {
                    if ($eqL->getConfiguration('email') === $email['email']) { $eqCount++; }
                }
                ?>
                    <div class="form-group">
                        <div class="col-sm-3">
                            <input id="email_<?=$cptAccount?>" disabled  class="blink_account form-control" placeholder="{{Compte Blink}}"/>
                        </div>
                        <label class="col-sm-2 control-label">{{Mot de passe}}</label>
                        <div class="col-sm-3">
                            <input id="pwd_<?=$cptAccount?>" type="password" class="blink_pwd form-control" placeholder="{{Mot de Passe}}"/>
                        </div>
                        <div class="col-sm-2">
                            <a id="bt_verify_pwd_<?=$cptAccount?>" class="btn btn-success btn-xs" onclick="checkConnexionBlink(<?=$cptAccount?>)">{{Tester}}</a>
                            <a id="bt_force_pin_<?=$cptAccount?>" class="btn btn-success btn-xs" onclick="forcePinVerif(<?=$cptAccount?>)">{{Forcer le contrôle du code PIN}}</a>
                        </div>
                        <div class="col-sm-2">
                            <a id="bt_del_account_<?=$cptAccount?>" class="btn btn-danger btn-xs" data-eqcount="<?=$eqCount?>" onclick="removeConfigAccount(<?=$cptAccount?>)"><i class="fas fa-trash"></i> {{Supprimer le compte}}</a>
                        </div>
                    </div>
                    <div id="verifdiv_<?=$cptAccount?>">
                        <div class="form-group">
                            <label class="col-lg-9 control-label text-danger">{{Vous allez recevoir un SMS de Blink avec un code pin, vous devez le renseigner ici et cliquer sur le bouton "Envoyer".}}</label>
                        </div>
                        <div class="form-group">
                            <label class="col-lg-3 control-label">{{Code PIN de vérification}}</label>
                            <div class="col-lg-3">
                                <input  class="form-control" id="pincode_<?=$cptAccount?>"/>
                            </div>
                            <div class="col-lg-3">
                                <a id="bt_verifypin_<?=$cptAccount?>" class="btn btn-success btn-xs" onclick="verifyPin(<?=$cptAccount?>)">{{Envoyer}}</a>
                            </div>
                        </div>
                    </div>
                    <script>
                        document.getElementById("email_<?=$cptAccount?>").value=<?=json_encode((string) $email['email'], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
                        <?php if ($hasPwd) { ?>
                        document.getElementById("pwd_<?=$cptAccount?>").placeholder='{{Mot de passe enregistré (laisser vide pour le conserver)}}';
                        <?php } ?>
                        document.querySelector('#verifdiv_<?=$cptAccount?>').unseen();
                        //checkConnexionBlink(<?=$cptAccount?>);
                    </script>

                <?php
                        $cptAccount++;
                    } 
                ?>
                </fieldset>
            </form>
            <?php if ($cptAccount === 0) { ?>
                <p class="text-muted text-center">{{Aucun compte Blink configuré. Ajoutez-en un ci-dessus.}}</p>
            <?php } ?>
            <br>
        </div>
    </div>
<?php if ($cptAccount > 0) { ?>
<div class="panel panel-danger">
    <div class="panel-heading"><i class="fas fa-exclamation-triangle"></i> {{Zone de danger}}</div>
    <div class="panel-body">
        <a id="bt_reinit" class="btn btn-danger btn-xs" data-count="<?=$cptAccount?>" onclick="reinitAccounts()"><i class="fas fa-trash"></i> {{Supprimer tous les comptes}}</a>
        <span class="text-muted spacer-left-5">{{Les équipements ne pourront plus se connecter à Blink tant qu’un compte n’est pas recréé.}}</span>
    </div>
</div>
<?php } ?>
<?php include_file('desktop', 'blink_camera_config2', 'js', 'blink_camera');?>
<script>if (typeof blinkAccountDialogReady === 'function') { blinkAccountDialogReady(); }</script>
