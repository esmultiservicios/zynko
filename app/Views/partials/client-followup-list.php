<?php
$followStates=['pending'=>['Pendiente','Pending'],'done'=>['Completado','Completed'],'cancelled'=>['Reprogramado','Replaced']];
$mediaLabels=['internal'=>['Aviso interno','In-app reminder'],'email'=>['Correo','Email'],'whatsapp'=>['WhatsApp','WhatsApp']];
$deliveryLabels=['pending'=>['En cola','Queued'],'ready'=>['Disponible','Ready'],'seen'=>['Visto','Seen'],'processing'=>['En proceso','Processing'],
 'accepted'=>['Aceptado','Accepted'],'blocked'=>['Bloqueado','Blocked'],'uncertain'=>['Incierto','Uncertain'],'cancelled'=>['Cancelado','Cancelled']];
?>
<?php if(!$clientAppointments['rows']):
 $emptyTitle=$ct('No hay seguimientos en esta vista.','There are no follow-ups in this view.');
 $emptyDescription=$ct('Las actividades aparecen aquí cuando están programadas o registradas.','Activities appear here when scheduled or recorded.');
 $emptyIcon='fa-calendar-days'; require __DIR__.'/premium-empty.php';
 endif;?>
<?php foreach($clientAppointments['rows'] as $meeting):
 $fid=(int)$meeting['id']; $person=(int)$meeting['client_id']; $editable=$clientWrite&&$meeting['status']==='pending'&&($clientManageAll||(int)$meeting['user_id']===$clientActor||(int)$meeting['created_by']===$clientActor);
 ?>
 <article class="client-list-row premium-record-item">
   <div class="client-record-title"><i class="fa-solid fa-calendar-check" data-tone="<?=$meeting['overdue']?'amber':'blue'?>" aria-hidden="true"></i><div><b><?=$ce($meeting['client_name']?:$ct('Cliente','Client'))?></b><small><?=$ce(substr($meeting['display_at'],0,16))?> · <?=$ce($meeting['zone'])?> · <?=$ce($meeting['responsible_name']??'')?></small>
   <?php if($meeting['note']):?><p><?=$ce($meeting['note'])?></p><?php endif;?>
   <?php foreach($meeting['delivery'] as $medium=>$state):?><small><?=$ct(...($mediaLabels[$medium]??[$medium,$medium]))?> · <?=$ct(...($deliveryLabels[$state]??[$state,$state]))?></small><?php endforeach;?></div></div>
   <span class="ui-badge <?=$meeting['overdue']?'danger':($meeting['status']==='done'?'success':'muted')?>"><?=$meeting['overdue']?$ct('Vencido','Overdue'):$ct(...$followStates[$meeting['status']])?></span>
   <div class="user-action-wrap">
      <?php $actionsToggleClass='user-action-toggle'; require __DIR__.'/premium-actions-toggle.php';?>
      <div class="user-action-menu" role="menu">
        <?php if($meeting['conversation_id']&&zynkoInboxConversation($clientDb,$clientTenant,(int)$meeting['conversation_id'])):?><a role="menuitem" href="?page=inbox&amp;conversation=<?=(int)$meeting['conversation_id']?>"><i class="fa-solid fa-comments" data-tone="teal" aria-hidden="true"></i><span><b><?=$ct('Abrir conversación','Open conversation')?></b><small><?=$ct('Ir a Bandeja','Open Inbox')?></small></span></a><?php endif;?>
        <a role="menuitem" href="?page=clients&amp;contact=<?=$person?>#client-activities"><i class="fa-solid fa-clock-rotate-left" data-tone="purple" aria-hidden="true"></i><span><b><?=$ct('Consultar historial','View history')?></b><small><?=$ct('Ver la actividad del cliente','See this client’s activity')?></small></span></a>
        <?php if($editable):?>
        <a role="menuitem" href="?page=clients&amp;view=agenda&amp;appointment=<?=$fid?>"><i class="fa-solid fa-calendar-days" data-tone="blue" aria-hidden="true"></i><span><b><?=$ct('Reprogramar','Reschedule')?></b><small><?=$ct('Elegir fecha y responsable','Choose the date and owner')?></small></span></a>
        <form data-client-form><input type="hidden" name="action" value="client_followup_done"><input type="hidden" name="csrf" value="<?=$ce(authCsrfToken())?>"><input type="hidden" name="contact_id" value="<?=$person?>"><input type="hidden" name="followup_id" value="<?=$fid?>">
          <button role="menuitem" type="submit"><i class="fa-solid fa-circle-check" data-tone="teal" aria-hidden="true"></i><span><b><?=$ct('Completar','Complete')?></b><small><?=$ct('Cerrar el seguimiento','Close the follow-up')?></small></span></button></form>
        <?php endif;?>
      </div>
   </div>
 </article>
<?php endforeach;?>
