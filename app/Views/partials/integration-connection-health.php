<?php
$healthUser=$_SESSION['user']??[];
if(!in_array($healthUser['role']??'',['owner','admin'],true)||zynkoIsImpersonating()
    ||!zynkoPlanAllowsModule(zynkoPlanContext(appDb(),(int)$healthUser['tenant_id'],false),'integrations'))return;
require_once $root.'/app/Services/IntegrationConnections.php';
require __DIR__.'/integration-diagnostic-labels.php';
$connectionText=static fn(string $es,string $en):string=>htmlspecialchars(zynkoLanguage()==='en'?$en:$es,ENT_QUOTES,'UTF-8');
try{
    $connectionHealth=(new IntegrationConnections(appDb(),(int)$healthUser['tenant_id'],(int)$healthUser['id'],$root,[]))->diagnostics();
}catch(PDOException $e){return;}
?>
<section class="panel spaced server-health-panel" id="integration-health">
  <div class="panel-head premium-card-head"><span class="premium-card-head-icon" style="color:#08786f"><i class="fa-solid fa-heart-pulse"></i></span>
  <div><b><?=$connectionText('Diagnóstico por conexión','Connection diagnostics')?></b><small><?=htmlspecialchars((string)($healthUser['company']??''),ENT_QUOTES,'UTF-8')?></small></div></div>
  <?php if($connectionHealth):?>
    <label class="field"><span><?=$connectionText('Conexión','Connection')?></span><select class="select2" id="integration-health-select">
      <?php foreach($connectionHealth as $r):?><option value="<?=(int)$r['id']?>"><?=htmlspecialchars($r['label'],ENT_QUOTES,'UTF-8')?></option><?php endforeach;?>
    </select></label>
    <?php foreach($connectionHealth as $i=>$r):
      $probe=$r['test_result']?(json_decode($r['last_probe']??'',true)?:[]):[];
      $stage=$probe['stage']??'';
      $status=$r['test_result']??'pending';
      $http=(int)($probe['http_status']??0);
      if(!$r['catalog_enabled']||($r['product_code']==='external'&&!$r['key_valid'])){
          $stage=$r['catalog_enabled']?'authentication':'configuration';
          $status='degraded';
          $http=0;
      }
      $results=[
          'connectivity'=>$stage==='connectivity'?'down':($http?'up':'pending'),
          'authentication'=>$stage==='authentication'?'degraded':($status==='up'?'up':'pending'),
          'permissions'=>$stage==='permissions'?'degraded':($status==='up'?'up':'pending'),
          'functional'=>$stage==='functional'?$status:'pending',
      ];
    ?>
    <div class="server-health-grid" data-connection-health="<?=(int)$r['id']?>" <?=$i?'hidden':''?>>
      <?php if(!empty($r['native_managed'])):?>
        <p style="grid-column:1/-1"><i class="fa-solid fa-robot" aria-hidden="true"></i>
          <?=$r['status']==='enabled'&&!empty($r['catalog_enabled'])?$connectionText('Política de NIVO privado autorizada.','Private NIVO policy authorized.'):$connectionText('Política de NIVO privado deshabilitada.','Private NIVO policy disabled.')?>
          <a href="?page=integrations&amp;connections=1#nivo-private"><?=$connectionText('Revisar módulos y herramientas','Review modules and tools')?></a>
        </p>
      <?php else:?>
      <p style="grid-column:1/-1">
        <?php if(!$r['catalog_enabled']):?><?=$connectionText('Producto deshabilitado en el catálogo.','Product disabled in the catalog.')?>
        <?php elseif($r['product_code']==='external'&&!$r['key_valid']):?><?=$connectionText('La clave expiró o fue revocada.','The key expired or was revoked.')?>
        <?php else:?><?=$connectionText('Resultado del último sondeo','Last check result')?><?=!empty($probe['created_at'])?' · '.htmlspecialchars($probe['created_at'],ENT_QUOTES,'UTF-8'):''?>
        <?php endif;?>
        <?php if(isset($integrationStages[$stage])&&$status!=='up'):?>
          · <?=$connectionText(...$integrationStages[$stage])?> · <?=$connectionText(...($integrationResults[$status]??$integrationResults['pending']))?>
        <?php endif;?>
      </p>
      <?php foreach($results as $step=>$result):?>
        <article class="server-health-card is-<?=$result==='up'?'ok':($result==='down'?'error':'warning')?>">
          <b><?=$connectionText(...$integrationStages[$step])?></b>
          <span><?=$connectionText(...($integrationResults[$result]??$integrationResults['pending']))?></span>
          <?php if($http&&$stage===$step):?><small>HTTP <?=$http?></small><?php endif;?>
        </article>
      <?php endforeach;?>
      <?php endif;?>
    </div>
    <?php endforeach;?>
  <?php else:?><p><?=$connectionText('Aún no hay conexiones para diagnosticar en esta empresa.','This company has no connections to diagnose yet.')?></p><?php endif;?>
  <a class="secondary-action" style="background:#102a3b;color:#fff" href="?page=integrations&amp;connections=1#integration-connections"><i class="fa-solid fa-link" style="color:#92dafa"></i> <?=$connectionText('Revisar o probar conexión','Review or test connection')?></a>
</section>
<style>#integration-health [hidden]{display:none!important}</style>
<script>
(()=>{
  const select=document.getElementById('integration-health-select');
  if(!select)return;
  const update=()=>document.querySelectorAll('[data-connection-health]').forEach(row=>row.hidden=row.dataset.connectionHealth!==select.value);
  if(window.jQuery)jQuery(select).on('change',update);else select.addEventListener('change',update);
})();
</script>
