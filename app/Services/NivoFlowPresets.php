<?php
declare(strict_types=1);

require_once __DIR__.'/NivoFlowGraph.php';

final class NivoFlowPresets
{
    public static function all(string $language,bool $companyTemplate): array
    {
        $t=static fn(string $es,string $en):string=>$language==='en'?$en:$es;
        $node=static fn(string $id,string $type,int $column,int $row,array $properties=[]):array=>
            ['id'=>$id,'type'=>$type,'x'=>24+230*$column,'y'=>48+134*$row]+$properties;
        $start=static fn(string $next):array=>$node('start','start',1,0,['next'=>$next]);
        $option=static fn(string $label,string $value,string $next):array=>compact('label','value','next');
        $preset=static fn(string $name,string $description,string $icon,string $tone,array $nodes,string $instructions=''):array=>
            compact('name','description','icon','tone')+['graph'=>['instructions'=>$instructions,'dailyLimit'=>500,'nodes'=>$nodes]];
        $handoff=$t('Le transferiré con nuestro equipo para que pueda continuar la atención.','I will transfer you to our team so they can assist you.');
        $hours=$node('hours','schedule',1,2,['label'=>$t('Horario de atención','Support hours'),'scheduleMode'=>'company','yes'=>'handoff','no'=>'outside']);
        $agent=$node('handoff','handoff',0,3,['text'=>$handoff]);
        $goodbye=$t('Gracias por comunicarse con {{company}}.','Thank you for contacting {{company}}.');
        $outside=$t('En este momento estamos fuera del horario de atención. Por favor, vuelva a escribirnos durante nuestro horario habitual.','We are currently outside support hours. Please contact us again during business hours.');
        $catalog=[
            'blank'=>$preset($t('Flujo en blanco','Blank flow'),$t('Empiece con Inicio y Fin.','Start with Start and End.'),'file','slate',NivoFlowGraph::initial()['nodes']),
            'general'=>$preset($t('Atención general','General assistance'),$t('Ofrece información o deriva al equipo.','Offer information or hand off to the team.'),'comments','teal',[
                $start('menu'),$node('menu','menu',1,1,['text'=>$t('Bienvenido a {{company}}. ¿Cómo podemos ayudarle?','Welcome to {{company}}. How can we help?'),'variable'=>'topic','options'=>[
                    $option($t('Información','Information'),'info','info'),$option($t('Atención humana','Human assistance'),'agent','handoff')]]),
                $node('info','ask',0,2,['text'=>$t('Indíquenos de qué servicio desea recibir información.','Please tell us which service you would like to learn about.'),'variable'=>'service','next'=>'handoff']),$agent]),
            'outside'=>$preset($t('Fuera de horario','After hours'),$t('Consulta el horario de NIVO antes de transferir.','Check NIVO business hours before handing off.'),'moon','purple',[
                $start('welcome'),$node('welcome','message',1,1,['text'=>$t('Bienvenido a {{company}}.','Welcome to {{company}}.'),'next'=>'hours']),
                $hours,$agent,$node('outside','end',2,3,['text'=>$outside])]),
            'knowledge'=>$preset($t('NIVO IA','NIVO AI'),$t('Consulta conocimiento aprobado y ofrece atención humana si hace falta.','Search approved knowledge and offer human assistance as needed.'),'wand-magic-sparkles','purple',[
                $start('ask'),$node('ask','ask',1,1,['text'=>$t('¿En qué podemos ayudarle?','How can we help?'),'variable'=>'question','next'=>'knowledge']),
                $node('knowledge','knowledge',1,2,['text'=>'{{question}}','yes'=>'end','no'=>'handoff']),$agent,$node('end','end',2,3,['text'=>$goodbye])]),
        ];
        foreach([
            'sales'=>[$t('Ventas','Sales'),$t('Recoge el producto o servicio de interés.','Capture the product or service of interest.'),'cart-shopping','teal','interest',$t('¿Qué producto o servicio le interesa?','Which product or service are you interested in?')],
            'support'=>[$t('Soporte','Support'),$t('Recoge el detalle de la incidencia.','Capture the issue details.'),'headset','blue','issue',$t('Describa la incidencia. Evite incluir contraseñas o datos sensibles.','Describe the issue. Please leave out passwords and sensitive data.')],
            'billing'=>[$t('Facturación','Billing'),$t('Solicita la referencia de la factura.','Ask for the invoice reference.'),'file-invoice','amber','invoice',$t('¿Cuál es la referencia de la factura que desea consultar?','Which invoice reference would you like to ask about?')],
            'appointments'=>[$t('Citas','Appointments'),$t('Recoge la fecha solicitada para que el equipo confirme la cita.','Capture a preferred date so the team can confirm the appointment.'),'calendar-days','sky','preferred_date',$t('¿Qué fecha y hora prefiere? El equipo confirmará la disponibilidad.','What date and time would you prefer? The team will confirm availability.')],
        ] as $key=>[$name,$description,$icon,$tone,$variable,$question]){
            $catalog[$key]=$preset($name,$description,$icon,$tone,[
                $start('ask'),$node('ask','ask',1,1,['text'=>$question,'variable'=>$variable,'next'=>'hours']),
                $hours,$agent,$node('outside','end',2,3,['text'=>$outside]),
            ]);
        }
        if($companyTemplate){
            $catalog['es-services']=$preset('ES MULTISERVICIOS',$t('Bienvenida, selección de producto, consulta y soporte según horario.','Welcome, product selection, knowledge lookup and scheduled support.'),'building','teal',[
                $start('welcome'),
                $node('welcome','message',1,1,['text'=>$t('Bienvenido a ES MULTISERVICIOS. Soy NIVO, su asistente virtual.','Welcome to ES MULTISERVICIOS. I am NIVO, your virtual assistant.'),'next'=>'products']),
                $node('products','menu',1,2,['text'=>$t('Seleccione el producto sobre el que desea consultar.','Select the product you would like to ask about.'),'variable'=>'product','options'=>[
                    $option('IZZY','izzy','ask'),$option('CAMI','cami','ask'),$option('ZYNKO','zynko','ask'),$option($t('Otros','Other'),'otros','ask')]]),
                $node('ask','ask',1,3,['text'=>$t('Indique su consulta. Evite incluir datos sensibles.','Please tell me how I can help. Leave out sensitive data.'),'variable'=>'question','next'=>'knowledge']),
                $node('knowledge','knowledge',1,4,['text'=>'{{question}}','scope'=>'product','yes'=>'confirm','no'=>'unavailable']),
                $node('unavailable','message',2,5,['text'=>$t('No encontré información autorizada para esta consulta.','I could not find approved information for this request.'),'next'=>'confirm']),
                $node('confirm','menu',1,6,['text'=>$t('¿Se resolvió su consulta?','Did this resolve your request?'),'variable'=>'resolved','options'=>[
                    $option($t('Sí','Yes'),'yes','end'),$option($t('No, necesito soporte','No, I need support'),'no','hours')]]),
                $node('end','end',0,7,['text'=>$goodbye]),
                array_replace($hours,['x'=>484,'y'=>986]),
                array_replace($agent,['x'=>254,'y'=>1120]),
                $node('outside','end',2,8,['text'=>$t('En este momento estamos fuera del horario de atención. Si corresponde, puede registrar un ticket en https://help.lear.com para seguimiento.','We are currently outside support hours. If appropriate, submit a ticket at https://help.lear.com for follow-up.')]),
            ],$t('Mantenga un trato formal. Consulte únicamente fuentes aprobadas del producto seleccionado. Respete el procedimiento de soporte de ES MULTISERVICIOS.','Use a formal tone. Search only approved sources for the selected product. Follow the ES MULTISERVICIOS support procedure.'));
        }
        $order=['general','sales','support','billing','appointments','outside','knowledge','es-services','blank'];
        return array_replace(array_intersect_key(array_fill_keys($order,null),$catalog),$catalog);
    }
}
