<?php include_file('desktop', 'blink_camera', 'css', 'blink_camera');?>
<?php include_file('desktop', 'blink_camera_history', 'js', 'blink_camera');?>
<?php
if (!isConnect()) {
    throw new Exception('{{401 - Accès non autorisé}}');
}
if (init('id') == '') {
    throw new Exception(__('L\'id ne peut etre vide', __FILE__));
}

$blink_camera = blink_camera::byId(init('id'));
if (!is_object($blink_camera)) {
    throw new Exception(__('L\'équipement est introuvable : ', __FILE__) . init('id'));
}
if ($blink_camera->getEqType_name() != 'blink_camera') {
    throw new Exception(__('Cet équipement n\'est pas de type blink_camera : ', __FILE__) . $blink_camera->getEqType_name());
}
log::add('blink_camera','debug','History['.$blink_camera->getId().'] START');

$email=$blink_camera->getConfiguration('email');
$cameraConnected=false;

if (blink_camera::isConnected($email) && $blink_camera->isConfigured()) {
    $cameraConnected=true;
}

$storage=$blink_camera->getConfiguration('storage');
$configMedia=init('mode');
if (!isset($configMedia) || $configMedia=='') {
	$configMedia=$blink_camera->getConfigHistory();
}
if ($storage=='local' && $configMedia=='jpg') {
    $configMedia='thumb';
}
if ($configMedia!='') {
    $blink_camera->setConfigHistory($configMedia);
    $thumbFilter="";
    if ($configMedia=='thumb') {
        $thumbFilter=blink_camera::PREFIX_THUMBNAIL;
        $configMedia="jpg";
    }
    $formatMedia='.'.$configMedia;
}
$dir= dirname(__FILE__) ."/../../medias/" . $blink_camera->getId().'/';
$dirReal = realpath($dir);
if ($dirReal !== false) {
    $dir = $dirReal;
}
?>
<script>


var resizers = ['top', 'top-right', 'right', 'bottom-right', 'bottom', 'bottom-left', 'left', 'top-left']

if ('<?=$formatMedia?>'=='.jpg') {
    if ('<?=$thumbFilter?>'=='') {
        if ('<?=$storage?>'!='local') {
            document.querySelector('#btn-jpg').classList.remove('btn-secondary');
            document.querySelector('#btn-jpg').classList.add('btn-primary');
        }
        document.querySelector('#btn-mp4').classList.remove('btn-primary');
        document.querySelector('#btn-mp4').classList.add('btn-secondary');
        document.querySelector('#btn-thumb').classList.remove('btn-primary');
        document.querySelector('#btn-thumb').classList.add('btn-secondary');
    } else {
        if ('<?=$storage?>'!='local') {
            document.querySelector('#btn-jpg').classList.remove('btn-primary');
            document.querySelector('#btn-jpg').classList.add('btn-secondary');
        }
        document.querySelector('#btn-mp4').classList.remove('btn-primary');
        document.querySelector('#btn-mp4').classList.add('btn-secondary');
        document.querySelector('#btn-thumb').classList.remove('btn-secondary');
        document.querySelector('#btn-thumb').classList.add('btn-primary');
    }
} else {
    document.querySelector('#btn-jpg').classList.remove('btn-primary');
    document.querySelector('#btn-jpg').classList.add('btn-secondary');
    document.querySelector('#btn-mp4').classList.remove('btn-secondary');
    document.querySelector('#btn-mp4').classList.add('btn-primary');
    document.querySelector('#btn-thumb').classList.remove('btn-primary');
    document.querySelector('#btn-thumb').classList.add('btn-secondary');
}
if ('<?=$storage?>'=='local') {
    document.querySelector('#btn-jpg').unseen();
}



</script>
<?php
$archiver="downloadFilesZip.php";
if (!extension_loaded('zip')) {
    $archiver="downloadFiles.php";
}
$dirEncoded=urlencode($dir);
$filterAllEncoded=urlencode($thumbFilter.'.*'.$formatMedia);
$cameraNameEncoded=urlencode($blink_camera->getName());
?>
<?php
// Filtre par plage de date/heure (valeurs au format des champs datetime-local : AAAA-MM-JJTHH:MM).
$keyFrom=blink_camera::normalizeMediaDateBound(init('from',''));
$keyTo=blink_camera::normalizeMediaDateBound(init('to',''), true);
$filterFrom=($keyFrom!=='') ? init('from') : '';
$filterTo=($keyTo!=='') ? init('to') : '';
$isFiltered=($keyFrom!=='' || $keyTo!=='');
// Paramètres à ajouter aux liens de téléchargement pour qu'ils suivent le filtre.
$rangeParams=($filterFrom!=='' ? '&from='.urlencode($filterFrom) : '').($filterTo!=='' ? '&to='.urlencode($filterTo) : '');
$videoFiltered=array();
// Ajoute un fichier au jour $date s'il est dans la plage demandée.
$addMedia=function($fichier,$date) use (&$videoFiltered,$keyFrom,$keyTo) {
    if (!blink_camera::isMediaInDateRange($fichier,$keyFrom,$keyTo)) { return; }
    $videoFiltered[$date][]=array('id'=>$fichier);
};
// Libellé indiquant qu'un jour n'est que partiellement couvert par le filtre ('' si le jour est entier).
$partialDayLabel=function($date) use ($keyFrom,$keyTo) {
    $debut=($keyFrom!=='' && substr($keyFrom,0,10)===$date && substr($keyFrom,11,5)!=='00:00') ? substr($keyFrom,11,5) : '';
    $fin=($keyTo!=='' && substr($keyTo,0,10)===$date && substr($keyTo,11,5)!=='23:59') ? substr($keyTo,11,5) : '';
    if ($debut!=='' && $fin!=='') { return __('filtré de', __FILE__).' '.$debut.' '.__('à', __FILE__).' '.$fin; }
    if ($debut!=='') { return __('filtré à partir de', __FILE__).' '.$debut; }
    if ($fin!=='') { return __('filtré jusqu\'à', __FILE__).' '.$fin; }
    return '';
};
$nbMax= (int) config::byKey('nb_max_video', 'blink_camera');
if ($nbMax <= 0) {
    $nbMax=-1;
}
$cptVideo=0;
if ($thumbFilter=='') {
    if ($storage!='local' && $blink_camera->isConnected() && $blink_camera->getToken() && blink_camera::isModeEco()===false) {
        $blink_camera->forceCleanup(true);
    }
    log::add('blink_camera','debug','History['.$blink_camera->getId().'] Avant scandir');

    $scandir = is_dir($dir) ? scandir($dir) : array();
    log::add('blink_camera','debug','History['.$blink_camera->getId().'] Après scandir');
    foreach($scandir as $fichier){
        if ($formatMedia==".mp4") {
            if(preg_match("#[0-9]*-.*\.mp4$#",strtolower($fichier))){
                $datetime = explode("-", $fichier);
                $date=$datetime[1].'-'.$datetime[2].'-'.explode("_",$datetime[3])[0];
                $addMedia($fichier,$date);
            }
        } else {
            if(preg_match("#[0-9]*-.*\.jpg$#",strtolower($fichier)) && strpos(strtolower($fichier),blink_camera::PREFIX_THUMBNAIL)===false) {
                $datetime = explode("-", $fichier);
                $date=$datetime[1].'-'.$datetime[2].'-'.explode("_",$datetime[3])[0];
                $addMedia($fichier,$date);
            }
        }
    }
    log::add('blink_camera','debug','History['.$blink_camera->getId().'] Après boucle sur scandir');

} else {
    //liste les thumbnail*.jpg dans jeedom
    $scandir = is_dir($dir) ? scandir($dir) : array();
    foreach($scandir as $fichier){
        if(preg_match("#".blink_camera::PREFIX_THUMBNAIL."-.*\.jpg$#",strtolower($fichier))){
            $datetime = explode("_", $fichier);
            $date=str_replace(blink_camera::PREFIX_THUMBNAIL."-","",$datetime[0]);
            $addMedia($fichier,$date);
        }
    }
}
$facteur= (float) config::byKey('blink_size_videos', 'blink_camera');
$newHeight=720*$facteur;
$newWidth=2*$newHeight;

$cptVideo=0;
$cptDate=0;
krsort($videoFiltered);
$totalMedia=0;
foreach ($videoFiltered as $videoByDate) {
    $totalMedia+=count($videoByDate);
}
$nbAffiches=($nbMax>0) ? min($nbMax,$totalMedia) : $totalMedia;
$historyTitle=json_encode(__('Historique', __FILE__).' '.$blink_camera->getName(), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
// Libellés selon le mode : "vidéo(s)" ou "vignette(s)"
$nomMedia=function($n) use ($formatMedia) {
    if ($formatMedia=='.mp4') {
        return $n.' '.($n>1 ? __('vidéos', __FILE__) : __('vidéo', __FILE__));
    }
    return $n.' '.($n>1 ? __('vignettes', __FILE__) : __('vignette', __FILE__));
};
if ($totalMedia==0) {
    $summary=$isFiltered ? __('Aucun média sur cette période', __FILE__) : __('Aucun média pour cette caméra', __FILE__);
    $summaryTitle='';
} else if ($nbAffiches<$totalMedia) {
    $summary=$nomMedia($nbAffiches).' '.__('affichées sur', __FILE__).' '.$totalMedia;
    $summaryTitle=__('Seules les plus récentes sont affichées : le nombre maximum de vidéos se règle dans la configuration du plugin. Utilisez le filtre de dates pour voir les plus anciennes.', __FILE__);
} else {
    $summary=$nomMedia($totalMedia).($isFiltered ? ' '.__('sur cette période', __FILE__) : '');
    $summaryTitle='';
}
?>
<style>
.blink_historyToolbar { display:flex; flex-wrap:wrap; align-items:center; gap:8px; margin-bottom:6px; }
.blink_historyToolbar .blink_historySummary { margin-left:8px; }
.blink_historyToolbar .blink_historyDownloadAll { margin-left:auto; }
.blink_historyFilter { display:flex; flex-wrap:wrap; align-items:center; gap:6px; margin-bottom:10px; }
.blink_historyFilter input[type=datetime-local] { width:auto; display:inline-block; }
.blink_cameraHistoryDate .blink_dayCount { opacity:0.7; }
.blink_cameraHistoryDate .blink_dayPartial { margin-left:8px; color:var(--al-warning-color, #f0ad4e); font-size:0.85em; }
</style>
<div class="blink_historyToolbar">
    <button type="button" class="btn btn-secondary" id="btn-mp4">{{Vidéos}}</button>
    <button type="button" class="btn btn-secondary" id="btn-jpg">{{Vignettes des vidéos}}</button>
    <button type="button" class="btn btn-secondary" id="btn-thumb">{{Vignettes de la caméra}}</button>
    <span class="blink_historySummary"<?=$summaryTitle!=='' ? ' title="'.htmlspecialchars($summaryTitle, ENT_QUOTES).'"' : ''?>>
        <?=htmlspecialchars($summary)?>
        <?php if ($summaryTitle!=='') { ?><i class="fas fa-info-circle"></i><?php } ?>
    </span>
    <a class="btn btn-success blink_historyDownloadAll" target="_blank" href="plugins/blink_camera/core/php/<?=$archiver?>?pathfile=<?=$dirEncoded?>&filter=<?=$filterAllEncoded?>&archive=<?=$cameraNameEncoded?><?=$rangeParams?>"<?=$isFiltered ? ' title="{{Télécharge uniquement les médias de la période filtrée}}"' : ''?>>
        <i class="fas fa-download"></i> <?=$isFiltered ? '{{Télécharger la sélection}}' : '{{Tout télécharger}}'?>
    </a>
</div>
<div class="blink_historyFilter">
    <i class="fas fa-filter"></i>
    <label for="blink_historyFrom">{{Du}}</label>
    <input type="datetime-local" class="form-control input-sm" id="blink_historyFrom" value="<?=htmlspecialchars($filterFrom)?>">
    <label for="blink_historyTo">{{au}}</label>
    <input type="datetime-local" class="form-control input-sm" id="blink_historyTo" value="<?=htmlspecialchars($filterTo)?>">
    <button type="button" class="btn btn-sm btn-primary" id="blink_historyFilterApply"><i class="fas fa-check"></i> {{Filtrer}}</button>
    <?php if ($isFiltered) { ?>
    <button type="button" class="btn btn-sm btn-default" id="blink_historyFilterReset"><i class="fas fa-times"></i> {{Effacer}}</button>
    <?php } ?>
</div>
<?php
foreach ($videoFiltered as $date => $videoByDate) {
    if ($nbMax>0 && $cptVideo>=($nbMax)) {
        break;
    };
    $cptDate++;
    $filterDateEncoded=urlencode($thumbFilter.'.*'.$date.'.*'.$formatMedia);
    $archiveName=urlencode($blink_camera->getName().'-'.$date);
    $dateLabel=blink_camera::getDateLocaleJeedom($date);
    $partiel=$partialDayLabel($date);
    $nbJour=count($videoByDate);
    if ($nbMax>0) {
        $nbJour=min($nbJour, $nbMax-$cptVideo);
    }
    if ($cptDate==1) {
        $icone="fa fa-minus";
    } else {
        $icone="fa fa-plus";
    }

?>
    <div class="div_dayContainer">
        <legend>
            <a class="btn btn-xs btn-default toggleList toggleList_<?=$cptDate?>"><i class="<?=$icone?>"></i></a>
            <span class="blink_cameraHistoryDate spacer-left-5"><?=$dateLabel?> <span class="blink_dayCount">— <?=$nomMedia($nbJour)?></span>
<?php if ($partiel!=='') { ?>
                <span class="blink_dayPartial" title="{{Seule une partie de la journée est affichée (filtre de dates)}}"><i class="fas fa-filter"></i> <?=htmlspecialchars($partiel)?></span>
<?php } ?>
            </span>
            <a class="btn btn-xs btn-success spacer-left-5" target="_blank" href="plugins/blink_camera/core/php/<?=$archiver?>?pathfile=<?=$dirEncoded?>&filter=<?=$filterDateEncoded?>&archive=<?=$archiveName?><?=$rangeParams?>" title="<?=$partiel!=='' ? '{{Télécharger les médias affichés pour ce jour}}' : '{{Télécharger ce jour}}'?>"><i class="fas fa-download"></i></a>
        </legend>
<?php
    if ($cptDate==1) {
?>
       <div class="blink_cameraThumbnailContainer blink_cameraThumbnailContainer_<?=$cptDate?> active" >
<?php
    } else {
?>
        <div class="blink_cameraThumbnailContainer blink_cameraThumbnailContainer_<?=$cptDate?>" style="display:none;"> 
<?php   
    }
    rsort($videoByDate);
    foreach ($videoByDate as $video) {
        log::add('blink_camera','debug','History['.$blink_camera->getId().'] Display video by date ('.$storage.'): '.print_r($video,true));
        $cptVideo++;
        if ($nbMax>0 && $cptVideo>$nbMax) {
            break;
        };
        if (isset($video['created_at'])) {
            $filename=$video['id'].'-'.blink_camera::getDateJeedomTimezone($video['created_at']);
            log::add('blink_camera','debug','History['.$blink_camera->getId().'] Display video by date ('.$storage.'): before getMedia : '.$video['media']);
//            $path=$blink_camera->getMedia($video['media'], $blink_camera->getId(), $filename);
            log::add('blink_camera','debug','History['.$blink_camera->getId().'] Display video by date ('.$storage.'): after getMedia');
        } else {
            $filename=$video['id'];
            $path=$dir.'/'.$filename;

        }
        $datetime = explode("_", $filename);
        $time=$datetime[1];
        $time=substr($time,0,2).":".substr($time,2,2).":".substr($time,4,2);
        $reversedParts = explode('/', strrev($path), 2);
        $file= strrev($reversedParts[0]);
        if ($formatMedia=='.jpg') {
            $file=str_replace('mp4', 'jpg',$file); 
        }
        $path=$dir.'/'.$file;
        $blink_cameraName = str_replace(' ', '-', $blink_camera->getName());
        $pathEncoded=urlencode($path);
?>
            <div class="panel panel-primary blink_cardVideo">
                <div class="panel-heading blink_cameraHistoryDate">
                    <?=$time?>
                    <a target="_blank" href="core/php/downloadFile.php?pathfile=<?=$pathEncoded?>" class="btn btn-success btn-xs pull-right" style="color : white"><i class="fas fa-download"></i></a>
                    <?php
                    if ($cameraConnected) {
                            echo ' <a class="btn btn-danger bt_removefile_'.$cptVideo.' btn-xs pull-right" style="color : white" data-day="1" title="{{Supprimer}}"><i class="fas fa-trash"></i></a>';
                    ?>
                    <script>
                        document.querySelector('.bt_removefile_<?=$cptVideo?>').addEventListener('click', function(event) {
                            var filename = <?=json_encode('/' . $file, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
                            var idEquipment = <?=json_encode((string) $blink_camera->getId(), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
                            var direct = <?=json_encode((string) $dir, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
                            var card = event.target.closest('.blink_cardVideo');
                            if(event.target.getAttribute('data-day') == 1){
                                card = event.target.closest('.blink_cardVideo');
                            }
                            if(event.target.getAttribute('data-all') == 1){
                                card = document.querySelector('.div_dayContainer');
                            }
                            domUtils.ajax({
                                type: "POST",
                                url: "plugins/blink_camera/core/ajax/blink_camera.ajax.php",
                                data: {
                                    action: "removeRecord",
                                    file: filename,
                                    dir: direct,
                                    ideq: idEquipment,
                                },
                                dataType: 'json',
                                error: function(request, status, error) {
                                    handleAjaxError(request, status, error,$('#div_blink_cameraRecordAlert'));
                                },
                                success: function(data) {
                                    if (data.state != 'ok') {
                                        jeedomUtils.showAlert({message: data.result, level: 'danger'});
                                        return;
                                    }
                                    card.remove();
                                    //event.target.closest('.div_dayContainer').querySelector(".blink_cameraThumbnailContainer").packery({itemSelector:'.blink_cardVideo',gutter : 5,resize:true});
                                    relayout_<?=$cptDate?>();
                                }
                            });
                        });
                    </script>
                    <?php
                    }
                    ?>
                </div>
                <?php
                    if (strpos($file, '.mp4')) {
                        $strVideo="";
                        if (file_exists($dir . '/' . str_replace(".mp4",".jpg",$file))) {
                            $overlay=$dir . '/' . str_replace(".mp4",".jpg",$file);
                        } else {
                            $overlay="/plugins/blink_camera/img/play.png";
                        }
                        if (blink_camera::isModeEco()) {
                            $strVideo.="<div id=\"video-overlay-".$cptVideo."\">";
                            $strVideo.="<img height=\"".$newHeight."\" src=\"". blink_camera::GET_RESOURCE . urlencode($overlay)."\"/>";
                            //$strVideo.="<span style=\" position: absolute;top: 50%;left: 50%;transform: translate(-50%, -50%);\"><i style=\"font-size:5em;\" class=\"icon font-awesome-play-circle icon_green\"></i></span>";
                            $strVideo.="</div>";
                        }
                        $strVideo.= "<video id=\"video-".$cptVideo."\" class=\"displayVideo\"";
                        $strVideo.= " preload=\"none\" poster=\"". blink_camera::GET_RESOURCE . urlencode($overlay) . "\" ";
                        $strVideo.=" height=\"".$newHeight."\" controls loop data-src=\"". blink_camera::GET_RESOURCE.urlencode($dir . '/' . $file)."\" style=\"cursor:pointer\"><source src=\"". blink_camera::GET_RESOURCE.urlencode($dir.'/'.$file)."\">Your browser does not support the video tag.</video>";
                        echo $strVideo;
                        if (blink_camera::isModeEco()) {
                ?>
                        <script>
                                var overlay<?=$cptVideo?>         = document.getElementById('video-overlay-<?=$cptVideo?>'),
                                video<?=$cptVideo?>         = document.getElementById('video-<?=$cptVideo?>'),
                                videoPlaying<?=$cptVideo?>    = false;
                                function hideOverlay<?=$cptVideo?>() {
                                    overlay<?=$cptVideo?>.style.display = "none";
                                    video<?=$cptVideo?>.style.display = "block";
                                    videoPlaying<?=$cptVideo?> = true;
                                    video<?=$cptVideo?>.play();
                                    if ($('#video-<?=$cptVideo?>').is(":visible")) {
                                      //  $(".blink_cameraThumbnailContainer_<?=$cptDate?>").packery({itemSelector:'.blink_cardVideo',gutter : 5,resize:true});
                                     };
    
                                }
                                function showOverlay<?=$cptVideo?>() {
                                    // this check is to differentiate seek and actual pause 
                                    if (video<?=$cptVideo?>.readyState === 4) {
                                        overlay<?=$cptVideo?>.style.display = "block";
                                        videoPlaying<?=$cptVideo?> = true;
                                    }
                                    video<?=$cptVideo?>.style.display = "none";
                                }
                                video<?=$cptVideo?>.style.display = "none";
                               // video<?=$cptVideo?>.addEventListener('pause', showOverlay<?=$cptVideo?>);
                                overlay<?=$cptVideo?>.addEventListener('click', hideOverlay<?=$cptVideo?>);
                                
                            </script>
                <?php
                        }
                    } else {
                        list($width, $height, $type, $attr) = getimagesize($dir . '/' . $file);
                        if ($height<=200) {
                            $facteurImg=1;
                            $idIMG='';
                        } else {
                            $facteurImg=$facteur;
                            $idIMG=' id="'.$file.'" ';
                        }
                        $newHeight=$height*$facteurImg;
                        $newWidth=$width*$facteurImg;
                        echo '<!--ORIG HEIGHT: '.$height.' ORIG WIDTH: '.$width.' factor: '.$facteurImg.' HEIGTH: '.$newHeight.' WIDTH: '.$newWidth. ' -->';
                        $videoAssociee=str_replace('.jpg','.mp4',$file);
                        $attrVideo='';
                        if ($thumbFilter=='' && $videoAssociee!==$file && file_exists($dir.'/'.$videoAssociee)) {
                            // Vignette de vidéo : un clic lance la vidéo correspondante à la place de l'image.
                            $attrVideo=' data-video="'.blink_camera::GET_RESOURCE.urlencode($dir.'/'.$videoAssociee).'" title="{{Cliquer pour lire la vidéo}}" style="cursor:pointer"';
                        }
                        echo '<div><img '.$idIMG.' class="displayImage" loading="lazy" src="'. blink_camera::GET_RESOURCE . urlencode($dir . '/' . $file) .  '" height="'.$newHeight.'" width="'.$newWidth.'"'.$attrVideo.'/></div>';
                    }
                ?>
            </div>

<?php

    } // FIN VIDEOS
?>
        </div>
    </div>
    <script>
        pckry_<?=$cptDate?> = new Packery( '.blink_cameraThumbnailContainer_<?=$cptDate?>', {itemSelector:'.blink_cardVideo',gutter : 5,resize:true});
        pckry_<?=$cptDate?>.layout();
        function relayout_<?=$cptDate?>() {
            pckry_<?=$cptDate?>.layout();
        }
        new ResizeObserver(relayout_<?=$cptDate?>).observe(document.querySelector('.blink_cameraThumbnailContainer_<?=$cptDate?>'));
        // Packery lays out items using their size at call time; images/video posters are
        // still loading on first open, so it sizes tiles wrong and they overlap. The capture
        // listener catches each <img> as it finishes loading (load doesn't bubble, hence
        // capture:true), and the timeouts are a fallback for <video> posters, which don't
        // fire a load event of their own.
        document.querySelector('.blink_cameraThumbnailContainer_<?=$cptDate?>').addEventListener('load', function(e) {
            if (e.target.tagName === 'IMG' || e.target.tagName === 'VIDEO') {
                relayout_<?=$cptDate?>();
            }
        }, true);
        setTimeout(relayout_<?=$cptDate?>, 300);
        setTimeout(relayout_<?=$cptDate?>, 1000);
        document.querySelector('.toggleList_<?=$cptDate?>').addEventListener('click', function(event) {
            event.preventDefault();
            container=document.querySelector(".blink_cameraThumbnailContainer_<?=$cptDate?>")
            if (!container.classList.contains('active')) {
                container.classList.add('active');
                container.style.display = 'block';
                document.querySelector('.toggleList_<?=$cptDate?>').querySelector('i').classList.add('fa-minus');
                document.querySelector('.toggleList_<?=$cptDate?>').querySelector('i').classList.remove('fa-plus');
            } else {
                container.style.display = 'none';
                document.querySelector('.toggleList_<?=$cptDate?>').querySelector('i').classList.add('fa-plus');
                document.querySelector('.toggleList_<?=$cptDate?>').querySelector('i').classList.remove('fa-minus');
                container.classList.remove('active');
            }
        });
    </script>
<?php 
} // FIN DATES
?>
<script>
 
function blinkHistoryOpen(mode, from, to) {
    if (from === undefined) { from = document.getElementById('blink_historyFrom').value; }
    if (to === undefined) { to = document.getElementById('blink_historyTo').value; }
    var url = 'index.php?v=d&plugin=blink_camera&modal=blink_camera.history&id=<?=(int) $blink_camera->getId()?>&mode=' + mode;
    if (from) { url += '&from=' + encodeURIComponent(from); }
    if (to) { url += '&to=' + encodeURIComponent(to); }
    jeeDialog.dialog({title: <?=$historyTitle?>, contentUrl: url});
}
var blinkHistoryMode = <?=json_encode($thumbFilter!=='' ? 'thumb' : ltrim($formatMedia,'.'))?>;
document.getElementById('blink_historyFilterApply').addEventListener('click', function() {
    var from = document.getElementById('blink_historyFrom').value;
    var to = document.getElementById('blink_historyTo').value;
    if (from && to && from > to) {
        jeedomUtils.showAlert({message: '{{La date de début doit précéder la date de fin.}}', level: 'warning'});
        return;
    }
    blinkHistoryOpen(blinkHistoryMode, from, to);
});
['blink_historyFrom', 'blink_historyTo'].forEach(function(id) {
    document.getElementById(id).addEventListener('keydown', function(e) {
        if (e.key === 'Enter') { document.getElementById('blink_historyFilterApply').click(); }
    });
});
if (document.getElementById('blink_historyFilterReset')) {
    document.getElementById('blink_historyFilterReset').addEventListener('click', function() {
        blinkHistoryOpen(blinkHistoryMode, '', '');
    });
}
document.querySelector('#btn-thumb').addEventListener('click', function() { blinkHistoryOpen('thumb'); });
document.querySelector('#btn-mp4').addEventListener('click', function() { blinkHistoryOpen('mp4'); });
if ('<?=$storage?>'!='local') {
    document.querySelector('#btn-jpg').addEventListener('click', function() { blinkHistoryOpen('jpg'); });
}
// Mode "Vignettes des vidéos" : clic sur une vignette = lecture de la vidéo à sa place.
document.querySelectorAll('img.displayImage[data-video]').forEach(function(img) {
    img.addEventListener('click', function() {
        var video = document.createElement('video');
        video.className = 'displayVideo';
        video.controls = true;
        video.autoplay = true;
        video.poster = img.src;
        video.src = img.getAttribute('data-video');
        video.width = img.width;
        video.height = img.height;
        img.replaceWith(video);
    });
});


/*document.querySelectorAll("img.displayImage").forEach(function (vignette) {
    magnify(vignette.id, (1/<?=$facteur?>));
});*/


</script>
