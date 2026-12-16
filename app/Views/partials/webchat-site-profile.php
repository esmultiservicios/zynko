<?php
require_once dirname(__DIR__,2).'/Support/WebchatSite.php';
$canPublishSiteKnowledge=in_array($_SESSION['user']['role']??'',['owner','admin'],true)&&!zynkoIsImpersonating()
    &&zynkoPlanAllowsModule($zynkoPlanContext,'chatbot');
[$siteProducts,$siteSources]=$canPublishSiteKnowledge?WebchatSite::catalog(appDb(),$tid):[[],[]];
$siteUi=static fn(string $es,string $en): string=>htmlspecialchars(zynkoLanguage()==='en'?$en:$es,ENT_QUOTES,'UTF-8');
?>
<div class="zynko-editor-section"><i class="fa-solid fa-palette" aria-hidden="true"></i><h3><?=$siteUi('Perfil de esta instalación','Installation profile')?></h3></div>
<p class="field-help"><?=$siteUi('Los campos vacíos heredan el widget de la empresa. El logotipo debe estar en el dominio autorizado.','Blank fields inherit the company widget. The logo must be hosted on the authorized domain.')?></p>
<div class="settings-grid">
<?php foreach(['welcome_title'=>['Título','Title',160],'assistant_subtitle'=>['Subtítulo','Subtitle',190],
 'welcome_message'=>['Bienvenida','Welcome message',500],'launcher_label'=>['Texto del lanzador','Launcher label',255],
 'accent_color'=>['Color hexadecimal','Hex color',7],'logo_url'=>['Logotipo HTTPS','HTTPS logo',500]] as $field=>[$es,$en,$max]):?>
<label class="field"><span><?=$siteUi($es,$en)?></span><input name="site_profile[<?=$field?>]" maxlength="<?=$max?>" <?=$field==='logo_url'?'type="url"':''?>></label>
<?php endforeach;?>
<?php foreach([
 'language'=>['Idioma','Language',['es'=>['Español','Spanish'],'en'=>['Inglés','English']]],
 'theme'=>['Tema','Theme',['auto'=>['Sistema','System'],'light'=>['Claro','Light'],'dark'=>['Oscuro','Dark']]],
 'position'=>['Posición','Position',['bottom-right'=>['Abajo a la derecha','Bottom right'],'bottom-left'=>['Abajo a la izquierda','Bottom left'],'top-right'=>['Arriba a la derecha','Top right'],'top-left'=>['Arriba a la izquierda','Top left']]],
 'display_mode'=>['Apertura','Display',['launcher'=>['Lanzador','Launcher'],'open'=>['Abierto','Open']]],
 'sound_enabled'=>['Sonido','Sound',['1'=>['Activo','On'],'0'=>['Desactivado','Off']]],
 'survey_enabled'=>['Encuesta al cerrar','Survey on close',['1'=>['Activa','On'],'0'=>['Desactivada','Off']]],
] as $field=>[$es,$en,$options]):?>
<label class="field"><span><?=$siteUi($es,$en)?></span><select name="site_profile[<?=$field?>]" class="select2"><option value=""><?=$siteUi('Predeterminado','Default')?></option>
<?php foreach($options as $fieldValue=>[$optEs,$optEn]):?><option value="<?=$fieldValue?>"><?=$siteUi($optEs,$optEn)?></option><?php endforeach;?></select></label>
<?php endforeach;?>
</div>
<div class="zynko-editor-section"><i class="fa-solid fa-clock" aria-hidden="true"></i><h3><?=$siteUi('Horario del sitio','Site hours')?></h3></div>
<p class="field-help"><?=$siteUi('Se usa la zona horaria de la empresa. Fuera del horario se guarda el mensaje para el equipo. Deje todos los campos vacíos para usar la política habitual.','The company time zone applies. After hours, messages are saved for the team. Leave all fields blank to keep the usual policy.')?></p>
<div class="settings-grid">
<label class="field"><span><?=$siteUi('Inicio','Start')?></span><input type="time" name="site_profile[start]"></label>
<label class="field"><span><?=$siteUi('Fin','End')?></span><input type="time" name="site_profile[end]"></label>
<label class="field full"><span><?=$siteUi('Días','Days')?></span><select class="select2" name="site_profile[days][]" multiple>
<?php foreach([['Lunes','Monday'],['Martes','Tuesday'],['Miércoles','Wednesday'],['Jueves','Thursday'],['Viernes','Friday'],['Sábado','Saturday'],['Domingo','Sunday']] as $day=>[$es,$en]):?><option value="<?=$day+1?>"><?=$siteUi($es,$en)?></option><?php endforeach;?></select></label>
</div>
<?php if($canPublishSiteKnowledge):?>
<div class="zynko-editor-section"><i class="fa-solid fa-book-open" aria-hidden="true"></i><h3><?=$siteUi('Conocimiento público del sitio','Public site knowledge')?></h3></div>
<p class="field-help"><?=$siteUi('Seleccione únicamente material que pueda ver cualquier visitante de este sitio. La aprobación interna por sí sola no publica una fuente.','Select only material that any visitor to this site may see. Internal approval alone does not publish a source.')?></p>
<div class="settings-grid" data-webchat-site-knowledge>
<label class="field"><span><?=$siteUi('Producto','Product')?></span><select class="select2" name="site_profile[solution_id]"><option value="0"><?=$siteUi('Guías públicas y fuentes sin producto','Public guides and unassigned sources')?></option>
<?php foreach($siteProducts as $product):?><option value="<?=(int)$product['id']?>"><?=htmlspecialchars($product['name'],ENT_QUOTES,'UTF-8')?></option><?php endforeach;?></select></label>
<label class="field"><span><?=$siteUi('Fuentes autorizadas','Authorized sources')?></span><select class="select2" name="site_profile[source_ids][]" multiple>
<?php foreach($siteSources as $source):?><option value="<?=(int)$source['id']?>" data-solution="<?=(int)$source['solution_id']?>"><?=htmlspecialchars($source['name'],ENT_QUOTES,'UTF-8')?></option><?php endforeach;?></select></label>
</div>
<?php endif;?>
