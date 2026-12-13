<?php if($monitorAdmin):?><div class="infra-workspace-footer"><?=$h($user['company']??'ZYNKO')?> · <?=zynkoLanguage()==='en'?'Institutional monitoring center':'Centro institucional de monitoreo'?></div><?php endif?>
</div>
<script>
(() => {
  const workspace=document.querySelector('.infra-workspace');
  if(!workspace)return;
  let lastHeight=-1;
  function fit(){
    const top=workspace.getBoundingClientRect().top+window.scrollY;
    const height=Math.max(0,Math.floor(window.innerHeight-top-20));
    if(height===lastHeight)return;
    lastHeight=height;
    workspace.style.setProperty('--infra-available-height',height+'px');
  }
  const queue=()=>requestAnimationFrame(fit);
  const observer=new ResizeObserver(queue);
  const main=workspace.closest('main');
  if(main)observer.observe(main);
  const header=main?.previousElementSibling;
  if(header)observer.observe(header);
  window.addEventListener('resize',queue,{passive:true});
  window.addEventListener('load',queue,{once:true});
  queue();

})();
</script>
