<?php
declare(strict_types=1);

require_once __DIR__.'/NivoFlowGraph.php';

final class NivoFlowPresets
{
    public static function all(string $language,bool $companyTemplate): array
    {
        $t=static fn(string $es,string $en):string=>$language==='en'?$en:$es;
        $nodes=[];
        $add=static function(string $id,string $type,int $column,int $row,array $fields=[])use(&$nodes):void{
            $nodes[]=['id'=>$id,'type'=>$type,'x'=>24+245*$column,'y'=>48+123*$row]+$fields;
        };
        $option=static fn(string $label,string $value,string $next):array=>compact('label','value','next');
        $followUp=$t('Puede escribir otra consulta o elegir una opción.','You can write another question or choose an option.');
        $labels=[
            'products'=>$t('Información de productos','Product information'),
            'sales'=>$t('Ventas y cotizaciones','Sales and quotes'),
            'support'=>$t('Soporte técnico','Technical support'),
            'billing'=>$t('Facturación','Billing'),
            'appointments'=>$t('Citas y disponibilidad','Appointments and availability'),
            'features'=>$t('Funcionalidades','Features'),
            'pricing'=>$t('Planes y precios','Plans and pricing'),
            'demo'=>$t('Solicitar una demostración','Request a demo'),
            'human'=>$t('Atención humana','Human assistance'),
            'finish'=>$t('Finalizar','Finish'),
        ];
        $catalog=[];
        $definitions=[
            'general'=>[$t('Atención general','General assistance'),$t('Identifica el servicio y responde con conocimiento aprobado.','Identify the service and answer using approved knowledge.'),'comments','teal'],
            'sales'=>[$t('Ventas','Sales'),$t('Orienta sobre funcionalidades, precios y demostraciones.','Answer questions about features, prices and demos.'),'cart-shopping','teal'],
            'support'=>[$t('Soporte','Support'),$t('Identifica la incidencia y busca una solución antes de escalar.','Identify the issue and look for a solution before escalating.'),'headset','blue'],
            'billing'=>[$labels['billing'],$t('Orienta según el tipo de trámite de facturación.','Guide visitors through billing requests.'),'file-invoice','amber'],
            'appointments'=>[$t('Citas','Appointments'),$t('Consulta procedimientos de disponibilidad y recoge preferencias.','Look up availability procedures and capture preferences.'),'calendar-days','sky'],
            'outside'=>[$t('Fuera de horario','After hours'),$t('Mantiene la atención con conocimiento autorizado.','Keep assisting with approved knowledge.'),'moon','purple'],
            'knowledge'=>[$t('NIVO IA','NIVO AI'),$t('Conserva el contexto para consultas de seguimiento.','Keep context across follow-up questions.'),'wand-magic-sparkles','purple'],
        ];
        if($companyTemplate)$definitions['es-services']=['ES MULTISERVICIOS',$t('Atención de productos, ventas, soporte y facturación.','Product, sales, support and billing assistance.'),'building','teal'];

        foreach($definitions as $key=>[$name,$description,$icon,$tone]){
            $nodes=[];
            $company=$key==='es-services';
            $scope=$company?'product':'';
            $opening=match($key){
                'general','es-services'=>'main',
                'outside'=>'outside_intro',
                'knowledge'=>'question',
                default=>$key.'_ask',
            };
            $entry=['next'=>$opening,'handoff'=>'request_human'];
            if(in_array($key,['general','es-services','outside','knowledge'],true))$entry['query']='lookup';
            if($key==='general')unset($entry['query'],$entry['handoff']);
            $add('start','start',1,0,$entry);
            if(in_array($key,['general','es-services'],true)){
                $options=[];
                foreach(['products','sales','support','billing'] as $intent){
                    $options[]=$option($labels[$intent],$intent,$intent==='products'?($company?'products':'product_ask'):$intent.'_ask');
                }
                $options[]=$option($labels['human'],'human','request_human');
                $greeting=$key==='general'?$t("¡Bienvenido a {{company}}! 👋\nSoy NIVO, tu asistente virtual. Selecciona una opción para comenzar.","Welcome to {{company}}! 👋\nI’m NIVO, your virtual assistant. Select an option to begin."):
                    $t("¡Bienvenido a {{company}}! 👋\n¿En qué podemos ayudarle hoy?","Welcome to {{company}}! 👋\nHow can we help you today?");
                $add('main','menu',1,1,['text'=>$greeting,'variable'=>'intent','options'=>$options]+($key==='general'?['menuMode'=>'required']:['fallback'=>'lookup']));
            }
            if($company){
                $add('products','menu',1,2,['text'=>$t('¿Sobre qué producto desea información?','Which product would you like to learn about?'),'variable'=>'product','options'=>[
                    $option('IZZY','izzy','overview'),$option('CAMI','cami','overview'),$option('ZYNKO','zynko','overview'),
                    $option($t('Otros','Other'),'otros','clear_product'),
                ],'fallback'=>'general_lookup']);
                $add('overview','knowledge',1,3,['label'=>$t('Información del producto','Product overview'),'text'=>'{{selection_query}}','scope'=>'product','yes'=>'product_actions','no'=>'product_unavailable']);
                $add('product_unavailable','message',2,3,['text'=>$t('No encontré una descripción autorizada de este producto.','I could not find an approved description for this product.'),'next'=>'product_actions']);
                $add('product_actions','menu',1,4,['text'=>$followUp,'variable'=>'intent','options'=>[
                    $option($labels['features'],'features','features'),$option($labels['pricing'],'pricing','pricing'),
                    $option($labels['demo'],'demo','demo_ask'),$option($labels['human'],'human','request_human'),
                    $option($labels['finish'],'finish','end'),
                ],'fallback'=>'general_lookup']);
                foreach(['features','pricing'] as $index=>$intent){
                    $query=$intent==='features'?$t('funcionalidades características','features capabilities'):$t('planes precios tarifas','plans pricing rates');
                    $add($intent,'knowledge',1+$index,5,['label'=>$labels[$intent],'text'=>$query,'scope'=>'product','yes'=>'product_actions','no'=>'product_unavailable']);
                }
                $add('clear_product','variable',3,1,['variable'=>'product','value'=>'','next'=>'clear_topic']);
                $add('clear_topic','variable',4,1,['variable'=>'knowledge_topic','value'=>'','next'=>'other_ask']);
                $add('other_ask','ask',3,2,['text'=>$t('Indique el servicio y su consulta.','Please specify the service and your question.'),'variable'=>'question','next'=>'general_lookup']);
                $add('general_lookup','knowledge',3,3,['text'=>'{{question}}','yes'=>'followup','no'=>'unavailable']);
            }
            if($key==='outside'){
                $add('outside_intro','message',1,1,['text'=>$t('Soy NIVO. Puedo orientarle y revisar las alternativas de atención.','I am NIVO. I can answer questions and check your support options.'),'next'=>'question']);
            }
            $intents=match($key){
                'general'=>['product','sales','support','billing'],
                'es-services'=>['sales','support','billing','demo'],
                'sales'=>['sales','demo'],
                'support','billing','appointments'=>[$key],
                default=>[],
            };
            foreach($intents as $index=>$intent){
                $prompt=match($intent){
                    'product'=>$t('¿Qué producto o servicio desea conocer?','Which product or service would you like to learn about?'),
                    'sales'=>$t('¿Qué producto le interesa y qué necesita resolver?','Which product are you interested in, and what do you need to accomplish?'),
                    'support'=>$t('Indique el producto y describa la incidencia. Omita contraseñas y datos sensibles.','Tell us the product and describe the issue. Leave out passwords and sensitive details.'),
                    'billing'=>$t('¿Necesita una copia, una corrección o ayuda con un pago? Omita datos bancarios.','Do you need a copy, a correction or help with a payment? Leave out banking details.'),
                    'appointments'=>$t('Indique el servicio y la fecha y hora que prefiere. Revisaré el procedimiento disponible.','Tell me which service and date and time you prefer. I will check the available procedure.'),
                    'demo'=>$t('Indique qué desea ver en la demostración y, si lo desea, el mejor horario para contactarle.','Tell us what you would like to see in a demo and, if you wish, a convenient time to reach you.'),
                };
                $add($intent.'_ask','ask',$index,6,['text'=>$prompt,'variable'=>$intent.'_request','next'=>$intent.'_context']);
                $add($intent.'_context','variable',$index,7,['label'=>$t('Conservar solicitud','Keep request'),'variable'=>'topic','value'=>'{{'.$intent.'_request}}','next'=>$intent.'_lookup']);
                $add($intent.'_lookup','knowledge',$index,8,['label'=>$t('Consultar fuentes autorizadas','Search approved sources'),
                    'text'=>'{{'.$intent.'_request}}','yes'=>match($intent){'demo'=>'demo_next','appointments'=>'appointment_note',default=>'followup'},
                    'no'=>match($intent){'demo'=>'demo_next','appointments'=>'appointment_note',default=>'unavailable'}]);
                if($intent==='appointments'){
                    $add('appointment_note','message',3,7,['text'=>$t('He recogido su preferencia. Este chat no reserva citas ni verifica cupos en tiempo real.','I have recorded your preference. This chat does not book appointments or verify real-time openings.'),'next'=>'followup']);
                }
                if($intent==='demo'){
                    $add('demo_next','menu',3,9,['text'=>$t('¿Desea que el equipo continúe con su solicitud de demostración?','Would you like the team to follow up on your demo request?'),'variable'=>'intent','options'=>[
                        $option($t('Continuar solicitud','Continue request'),'confirm','request_demo'),
                        $option($t('Seguir con NIVO','Continue with NIVO'),'question','question'),
                    ],'fallback'=>'lookup']);
                    $add('request_demo','variable',3,10,['label'=>$labels['demo'],'variable'=>'handoff_reason','value'=>'demo_request','next'=>'hours']);
                }
            }
            $add('question','ask',5,1,['text'=>$t('¿En qué puedo ayudarle? Puede indicarme el producto, servicio o trámite.','How may I help? You can include the product, service or request.'),'variable'=>'question','next'=>$company?'general_lookup':'lookup']);
            if($company){
                $add('lookup','condition',5,2,['variable'=>'product','operator'=>'empty','yes'=>'general_lookup','no'=>'scoped_lookup']);
                $add('scoped_lookup','knowledge',6,3,['text'=>'{{question}}','scope'=>$scope,'yes'=>'product_actions','no'=>'product_unavailable']);
            }else{
                $add('lookup','knowledge',5,2,['label'=>$t('Consultar conocimiento autorizado','Search approved knowledge'),'text'=>'{{question}}','context'=>'{{topic}}','yes'=>'remember','no'=>'unavailable']);
                $add('remember','variable',5,4,['label'=>$t('Conservar tema','Keep topic'),'variable'=>'topic','value'=>'{{question}}','next'=>'followup']);
            }
            $choices=[];
            if($key==='sales')$choices[]=$option($labels['demo'],'demo','demo_ask');
            if($company)$choices[]=$option($t('Cambiar producto','Change product'),'products','products');
            if($key==='outside'){
                $choices[]=$option($t('Dejar una solicitud pendiente','Leave a request for follow-up'),'leave_request','pending_request');
                $add('pending_request','ask',7,5,['text'=>$t('Describa brevemente la solicitud que desea dejar pendiente.','Briefly describe the request you would like the team to follow up on.'),'variable'=>'followup_request','next'=>'pending_reason']);
                $add('pending_reason','variable',7,6,['label'=>$t('Motivo de seguimiento','Follow-up reason'),'variable'=>'handoff_reason','value'=>'requested_followup','next'=>'queued']);
                $add('queued','handoff',7,7,['text'=>$t('Su solicitud queda pendiente para que el equipo la revise en horario de atención.','Your request is queued for review during business hours.')]);
            }
            $choices[]=$option($t('Hacer otra consulta','Ask another question'),'question','question');
            $choices[]=$option($labels['human'],'human','request_human');
            $choices[]=$option($labels['finish'],'finish','end');
            $add('followup','menu',5,5,['text'=>$followUp,'variable'=>'intent','options'=>$choices,'fallback'=>$company?'general_lookup':'lookup']);
            $add('unavailable','message',6,4,['text'=>$t('No encontré información autorizada para responder con certeza. Puede precisar qué tarea o función desea conocer, o solicitar atención humana.','I could not find enough approved information to answer. You can specify the task or feature you want to learn about, or request human assistance.'),'next'=>'followup']);

            $add('request_human','variable',4,9,['label'=>$t('Motivo de atención humana','Human assistance reason'),'variable'=>'handoff_reason','value'=>'visitor_request','next'=>'hours']);
            $add('hours','schedule',4,10,['label'=>$t('Horario de atención','Business hours'),'scheduleMode'=>'company','yes'=>'availability','no'=>'no_human']);
            $add('availability','schedule',4,11,['label'=>$t('Disponibilidad del equipo','Team availability'),'scheduleMode'=>'agents','yes'=>'handoff','no'=>'no_human']);
            $add('handoff','handoff',4,12,['text'=>$t('Su conversación queda en la cola del equipo. El historial de su consulta se conserva.','Your conversation is now in the team queue. Your conversation history is retained.')]);
            $alternative=$company?$t(' Si necesita seguimiento, puede registrar un ticket en https://help.lear.com.',' For follow-up, you can submit a ticket at https://help.lear.com.'):'';
            $add('no_human','message',5,11,['text'=>$t('El equipo no está disponible en este momento. Puede continuar con NIVO o volver a escribir durante el horario de atención.','The team is unavailable right now. You can continue with NIVO or try again during business hours.').$alternative,'next'=>'followup']);
            $add('end','end',6,6,['text'=>$t('Gracias por comunicarse con {{company}}.','Thank you for contacting {{company}}.')]);
            $instructions=$t('Ofrezca orientación formal en función de las fuentes aprobadas. Precios, promociones, políticas y disponibilidad requieren respaldo explícito.','Provide formal guidance based on approved sources. Prices, offers, policies and availability require explicit support.');
            $catalog[$key]=compact('name','description','icon','tone')+['graph'=>compact('instructions','nodes')+['dailyLimit'=>500]];
        }
        $name=$t('Flujo en blanco','Blank flow');
        $description=$t('Empiece con Inicio y Fin.','Start with Start and End.');
        $catalog['blank']=compact('name','description')+['icon'=>'file','tone'=>'slate','graph'=>NivoFlowGraph::initial()];
        return $catalog;
    }
}
