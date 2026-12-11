<?php
declare(strict_types=1);

final class NivoFlowRoutes
{
    public static function handle(PDO $db,int $tenant,int $user,array $plan): void
    {
        require_once __DIR__.'/../Services/NivoFlowCatalog.php';
        $english=zynkoLanguage()==='en';
        $say=static fn($es,$en)=>$english?$en:$es;
        $send=static function(bool $ok,string $message,array $data=[]): never {
            header('Cache-Control: no-store');
            header('Content-Type: application/json; charset=utf-8');
            echo NivoFlowGraph::encode(['ok'=>$ok,'message'=>$message,'data'=>$data]);
            exit;
        };
        if(!in_array($_SESSION['user']['role']??'',['owner','admin'],true)||zynkoIsImpersonating()){
            http_response_code(403);$send(false,$say('No autorizado.','Not authorized.'));
        }
        try{assertAuthCsrf();}catch(RuntimeException $error){
            http_response_code(403);$send(false,$say('Actualiza la página antes de continuar.','Refresh the page before continuing.'));
        }
        zynkoPlanRequireModule($plan,'chatbot');
        $allowed=['list','detail','save','publish','restore','archive','simulate','simulate_turn'];
        $operation=(string)($_POST['operation']??'');
        try{
            if(!in_array($operation,$allowed,true))throw new DomainException('operation');
            $raw=(string)($_POST['payload']??'{}');
            if(strlen($raw)>230000)throw new DomainException('length');
            $data=json_decode($raw,true,64,JSON_THROW_ON_ERROR);
            if(!is_array($data))throw new DomainException('operation');
            $catalog=new NivoFlowCatalog($db,$tenant,$user);
            if($operation==='list')$send(true,'',$catalog->listing($plan)+['initial'=>NivoFlowGraph::initial()]);
            if($operation==='detail')$send(true,'',$catalog->detail((int)($data['id']??0)));
            if($operation==='simulate')$send(true,'',['turns'=>$catalog->simulate($data)]);
            if($operation==='simulate_turn'){
                $states=array_filter($_SESSION['nivo_simulations']??[],static fn(array $state):bool=>$state['expires']>time());
                $id=$data['simulation']??'';
                $input=$data['message']??null;
                $turnId=$data['turn']??null;
                if(!is_string($input)||!is_string($id)||!is_string($turnId)||!preg_match('/^[a-f0-9-]{36}$/Di',$turnId))throw new DomainException('length');
                if($id===''){
                    $id=bin2hex(random_bytes(16));
                    $state=['tenant'=>$tenant,'user'=>$user,'graph'=>NivoFlowGraph::validate((array)($data['graph']??[]),true),
                        'channel'=>(string)($data['channel']??'webchat'),'node'=>null,'variables'=>[]];
                    if(count($states)>=4)array_shift($states);
                }else{
                    $state=$states[$id]??null;
                    if(!$state||$state['tenant']!==$tenant||$state['user']!==$user)throw new DomainException('simulationExpired');
                    if($state['turn_id']===$turnId)$send(true,'',['simulation'=>$id,'turn'=>$state['last_turn']]);
                    if($state['last_turn']['state']!=='waiting')throw new DomainException('simulationExpired');
                }
                $turn=$catalog->simulateTurn($state['graph'],$state['channel'],$input,$state['node'],$state['variables']);
                $states[$id]=array_replace($state,['expires'=>time()+1800,'turn_id'=>$turnId,'last_turn'=>$turn,
                    'node'=>$turn['node'],'variables'=>$turn['variables']]);
                $_SESSION['nivo_simulations']=$states;
                $send(true,'',['simulation'=>$id,'turn'=>$turn]);
            }
            $id=$catalog->change($operation,$data,$user,$plan);
            zynkoSystemLog('info','admin_action','NIVO Flow Builder',['operation'=>$operation,'flow_id'=>$id]);
            $listing=$catalog->listing($plan);
            if($operation!=='archive')$listing['flow']=$catalog->detail($id);
            $send(true,$say('Cambios guardados.','Changes saved.'),$listing);
        }catch(DomainException|JsonException $error){
            $errors=[
                'simulationExpired'=>['Reinicia la simulación para continuar.','Restart the simulation to continue.'],
                'variables'=>['El flujo superó el límite de variables.','The flow exceeded its variable limit.'],
                'graph'=>['El flujo puede contener hasta 60 bloques.','A flow can contain up to 60 blocks.'],
                'node'=>['Hay un bloque inválido o duplicado.','A block is invalid or duplicated.'],
                'start'=>['Conserva un solo bloque de inicio.','Keep one start block.'],
                'connection'=>['Completa todas las conexiones antes de continuar.','Complete all connections before continuing.'],
                'unreachable'=>['Conecta todos los bloques desde Inicio.','Connect all blocks to Start.'],
                'loop'=>['Cada ciclo debe esperar una respuesta o una integración.','A loop must wait for a reply or integration.'],
                'text'=>['Completa el texto de los bloques de mensaje y pregunta.','Fill in all message and question text.'],
                'variable'=>['Usa una variable válida. Empieza con una letra y usa letras, números o guion bajo.','Use a valid variable. Start with a letter and use letters, digits or underscores.'],
                'menu'=>['Agrega de dos a nueve opciones con textos y valores únicos.','Add two to nine options with unique labels and values.'],
                'condition'=>['Selecciona un operador para cada condición.','Choose an operator for every condition.'],
                'schedule'=>['Revisa el horario, los días y la zona horaria.','Check the hours, days and time zone.'],
                'reference'=>['Selecciona una clave API o introduce un ID de plantilla válido.','Select an API key or enter a valid template ID.'],
                'length'=>['Uno de los campos supera el límite o tiene un valor inválido.','A field exceeds its limit or has an invalid value.'],
                'name'=>['Escribe un nombre de hasta 120 caracteres.','Enter a name of up to 120 characters.'],
                'missing'=>['El flujo o versión no está disponible.','The flow or version is unavailable.'],
                'conflict'=>['Otra sesión modificó el flujo. Vuelve a abrirlo antes de guardar.','Another session changed the flow. Reopen it before saving.'],
                'channel'=>['Selecciona al menos un canal autorizado para NIVO.','Select at least one authorized NIVO channel.'],
                'channelUnavailable'=>['Revisa el plan, el modo de atención y la política de NIVO para los canales seleccionados.','Check the plan, attention mode and NIVO policy for the selected channels.'],
                'channelUsed'=>['Un canal seleccionado ya tiene otro flujo publicado.','A selected channel already has another published flow.'],
                'templateChannel'=>['Las plantillas requieren WhatsApp Cloud API o Coexistence en todos los canales seleccionados.','Templates require WhatsApp Cloud API or Coexistence on every selected channel.'],
                'integrationPlan'=>['El nodo de integración requiere un plan activo con API.','The integration block requires an active plan with API access.'],
                'integrationKey'=>['La clave API debe estar vigente y autorizada para los canales seleccionados.','The API key must be active and authorized for the selected channels.'],
                'integrationPrivateOnly'=>['Esta operación requiere una sesión administrativa y solo se ejecuta en el simulador.','This operation requires an administrative session and only runs in the simulator.'],
            ];
            $send(false,$say(...($errors[$error->getMessage()]??['Solicitud inválida.','Invalid request.'])));
        }catch(PDOException $error){
            if(($error->errorInfo[0]??null)==='42S02')$send(false,$say('Aplica la actualización SQL oficial para usar Flujos.','Apply the official SQL upgrade to use Flows.'));
            if(($error->errorInfo[0]??null)==='23000')$send(false,$say('La asignación cambió en otra sesión. Vuelve a cargar los canales.','The assignment changed in another session. Reload the channels.'));
            error_log('ZYNKO flow administration failed: '.get_class($error));
            $send(false,$say('No se pudo completar la operación del flujo.','The flow operation could not be completed.'));
        }
    }
}
