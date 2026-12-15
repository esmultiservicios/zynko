<?php
// Only inserted into the private HTTP test copy. Unknown requests fail closed.
return static function (string $method,string $path,string $token,array $params): array {
        $success=static fn(array $data)=>[200,$data];
        if($path==='/oauth/access_token'){
            if($params['code']!=='qa-code'||$params['redirect_uri']!=='https://threads-qa.invalid/threads-oauth.php')
                throw new LogicException('Invalid test OAuth exchange');
            return $success(['access_token'=>'qa-short','user_id'=>'9100']);
        }
        if($path==='/access_token'&&$token==='qa-short')return $success(['access_token'=>'qa-threads']);
        if($path==='/refresh_access_token'&&$token==='qa-refresh')return $success(['access_token'=>'qa-renewed']);
        if($path==='/v1.0/debug_token'){
            if(!str_starts_with($token,'TH|9001|'))throw new LogicException('Incorrect app token');
            $input=$params['input_token'];
            if($input==='qa-expired'||$input==='qa-invalid')throw new RuntimeException('Autorización inválida.',401);
            if($input==='qa-outage')throw new RuntimeException('Proveedor no disponible.',503);
            $scopes=$input==='qa-basic'?['threads_basic']:self::SCOPES;
            $id=$input==='qa-other'?'9101':'9100';
            return $success(['data'=>['type'=>'USER','is_valid'=>true,'user_id'=>$id,'app_id'=>'9001',
                'issued_at'=>time()-($input==='qa-refresh'?5000000:300000),
                'expires_at'=>time()+($input==='qa-refresh'?172800:5000000),'scopes'=>$scopes]]);
        }
        if($path==='/v1.0/me')return $success(['id'=>$token==='qa-other'?'9101':'9100','username'=>'social_qa','name'=>'Threads QA']);
        if($path==='/v1.0/me/threads'&&$method==='GET'){
            $id=isset($params['after'])?'9112':'9111';
            $rows=['data'=>[['id'=>$id,'text'=>'Publicación QA '.$id,'username'=>'social_qa','timestamp'=>'2026-01-10T10:00:00+0000',
                'permalink'=>'https://www.threads.com/@social_qa/post/QA'.$id]]];
            if($id==='9111')$rows['paging']=['next'=>'https://example.invalid/do-not-follow','cursors'=>['after'=>'page2']];
            return $success($rows);
        }
        if($path==='/v1.0/me/replies')return $success(['data'=>[]]);
        if($path==='/v1.0/me/mentions')return $success(['data'=>[['id'=>'9120','text'=>'Mención QA pública',
            'username'=>'public_qa','timestamp'=>'2026-01-10T10:02:00+0000']]]);
        if(preg_match('~^/v1\.0/(9111|9112|9143)/conversation$~',$path,$m)){
            return $success(['data'=>$m[1]==='9111'?[['id'=>'9130','text'=>'Respuesta QA pública',
                'username'=>'public_qa','timestamp'=>'2026-01-10T10:01:00+0000']]:[]]);
        }
        if($path==='/v1.0/me/threads'&&$method==='POST'){
            if($params['media_type']!=='TEXT'||empty($params['text']))throw new LogicException('Unexpected publish payload');
            return $success(['id'=>isset($params['reply_to_id'])?'9140':($params['text']==='QA uncertain'?'9144':'9142')]);
        }
        if($path==='/v1.0/me/threads_publish'){
            if($params['creation_id']==='9144')throw new RuntimeException('Respuesta incierta.',503);
            return $success(['id'=>match($params['creation_id']){'9140'=>'9141','9142'=>'9143',default=>throw new LogicException('Unknown container')}]);
        }
        if(str_ends_with($path,'insights'))return $success(['data'=>[['name'=>'views','total_value'=>['value'=>12]]]]);
        throw new LogicException('Unexpected Threads QA endpoint');
};
