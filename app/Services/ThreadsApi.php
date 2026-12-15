<?php
declare(strict_types=1);

final class ThreadsApi
{
    private const GRAPH = 'https://graph.threads.com';
    public const SCOPES = ['threads_basic','threads_content_publish','threads_read_replies',
        'threads_manage_mentions','threads_manage_insights'];
    public const FIELDS = 'id,text,username,permalink,timestamp,has_replies';

    public function __construct(private array $env, private ?Closure $transport = null) {}

    public static function ready(array $env): bool
    {
        return preg_match('/^\d{1,30}$/D', $env['THREADS_APP_ID'] ?? '') === 1
            && trim($env['THREADS_APP_SECRET'] ?? '') !== ''
            && self::base($env) !== '';
    }

    public static function base(array $env): string
    {
        $url = rtrim((string)($env['APP_URL'] ?? ''), '/');
        return preg_match('~^https://[a-z0-9.-]+(?::[0-9]+)?(?:/[a-z0-9._-]+)*$~iD', $url) ? $url : '';
    }

    public static function id(mixed $value): string
    {
        $id = is_string($value) || is_int($value) ? (string)$value : '';
        return preg_match('/^\d{1,30}$/D', $id) ? $id : '';
    }

    public function authorize(string $state): string
    {
        return 'https://threads.com/oauth/authorize?'.http_build_query([
            'client_id'=>$this->env['THREADS_APP_ID'], 'redirect_uri'=>$this->redirect(),
            'scope'=>implode(',', self::SCOPES), 'response_type'=>'code', 'state'=>$state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    private function redirect(): string
    {
        return self::base($this->env).'/threads-oauth.php';
    }

    public function exchange(string $code): array
    {
        if ($code === '' || strlen($code) > 4096) throw new RuntimeException('No se recibió un código válido de Threads.');
        $short = $this->call('POST', '/oauth/access_token', '', [
            'client_id'=>$this->env['THREADS_APP_ID'], 'client_secret'=>$this->env['THREADS_APP_SECRET'],
            'redirect_uri'=>$this->redirect(), 'grant_type'=>'authorization_code', 'code'=>$code,
        ]);
        $long = $this->longToken($this->token($short));
        $account = self::id($short['user_id'] ?? '');
        return [$this->token($long), $account];
    }

    public function longToken(string $token): array
    {
        return $this->call('GET','/access_token',$token,[
            'grant_type'=>'th_exchange_token','client_secret'=>$this->env['THREADS_APP_SECRET'],
        ]);
    }

    public function refresh(string $token): string
    {
        return $this->token($this->call('GET','/refresh_access_token',$token,['grant_type'=>'th_refresh_token']));
    }

    private function token(array $data): string
    {
        $token = $data['access_token'] ?? '';
        if (!is_string($token) || $token === '' || strlen($token)>4096) throw new RuntimeException('Threads no devolvió una credencial válida.');
        return $token;
    }

    public function inspect(string $token): array
    {
        $debug = $this->call('GET','/v1.0/debug_token',
            'TH|'.$this->env['THREADS_APP_ID'].'|'.$this->env['THREADS_APP_SECRET'], ['input_token'=>$token])['data'] ?? [];
        $account = self::id($debug['user_id'] ?? '');
        $expires = (int)($debug['expires_at'] ?? 0);
        $dataExpiry = (int)($debug['data_access_expires_at'] ?? 0);
        if (empty($debug['is_valid']) || ($debug['type'] ?? '') !== 'USER' || $account === ''
            || (isset($debug['app_id']) && (string)$debug['app_id'] !== (string)$this->env['THREADS_APP_ID'])
            || ($expires && $expires <= time()) || ($dataExpiry && $dataExpiry <= time())) {
            throw new RuntimeException('La autorización de Threads no está vigente para esta aplicación.', 401);
        }
        $scopes = array_values(array_intersect(self::SCOPES, (array)($debug['scopes'] ?? [])));
        if (!in_array('threads_basic', $scopes, true)) throw new RuntimeException('La autorización requiere threads_basic.', 403);
        $profile=$this->call('GET','/v1.0/me',$token,['fields'=>'id,username,name,threads_profile_picture_url']);
        if (self::id($profile['id'] ?? '') !== $account) throw new RuntimeException('Threads no confirmó la identidad de la cuenta.', 403);
        return [
            'id'=>$account,'scopes'=>$scopes,'expires'=>$expires,'issued'=>(int)($debug['issued_at'] ?? 0),
            'data_expiry'=>$dataExpiry, 'username'=>mb_substr((string)($profile['username'] ?? ''),0,120),
            'name'=>mb_substr((string)($profile['name'] ?? ''),0,160),
            'photo'=>self::photo((string)($profile['threads_profile_picture_url'] ?? '')),
        ];
    }

    private static function photo(string $url): string
    {
        $host=strtolower((string)parse_url($url,PHP_URL_HOST));
        if (parse_url($url,PHP_URL_SCHEME)!=='https' || parse_url($url,PHP_URL_USER)!==null || strlen($url)>2048) return '';
        foreach (['.cdninstagram.com','.fbcdn.net'] as $domain) if (str_ends_with($host,$domain)) return $url;
        return '';
    }

    public function page(string $token, string $path, string $cursor = '', array $extra = []): array
    {
        $params=$extra+['fields'=>self::FIELDS,'limit'=>25];
        if ($cursor !== '') $params['after']=$cursor;
        try {
            $data=$this->call('GET','/v1.0/'.$path,$token,$params);
        } catch (RuntimeException $error) {
            if ($cursor==='' || $error->getCode()!==400) throw $error;
            unset($params['after']);
            $data=$this->call('GET','/v1.0/'.$path,$token,$params);
        }
        if (!isset($data['data']) || !is_array($data['data'])) throw new RuntimeException('Threads no devolvió una página válida.');
        // Use only the cursor. Paging URLs can include credentials or point outside the API.
        $after=(string)($data['paging']['cursors']['after'] ?? '');
        return [$data['data'], !empty($data['paging']['next']) && strlen($after)<=2048 && $after!==$cursor ? $after : ''];
    }

    public function insights(string $token, string $post = ''): array
    {
        $path=$post===''?'me/threads_insights':$post.'/insights';
        $result=$this->call('GET','/v1.0/'.$path,$token,['metric'=>$post===''?'views,likes,replies,reposts,quotes,followers_count':'views,likes,replies,reposts,quotes,shares']);
        return is_array($result['data']??null)?$result['data']:[];
    }

    public function create(string $token, string $text, string $replyTo): string
    {
        $params=['media_type'=>'TEXT','text'=>$text];
        if ($replyTo !== '') $params['reply_to_id']=$replyTo;
        return self::id($this->call('POST','/v1.0/me/threads',$token,$params)['id']??'');
    }

    public function publish(string $token, string $container): string
    {
        return self::id($this->call('POST','/v1.0/me/threads_publish',$token,['creation_id'=>$container])['id']??'');
    }

    private function call(string $method,string $path,string $token,array $params): array
    {
        if ($this->transport) {
            [$status,$result]=($this->transport)($method,$path,$token,$params);
        } else {
            $form=http_build_query($params,'','&',PHP_QUERY_RFC3986);
            $url=self::GRAPH.$path.($method==='GET'&&$form!==''?'?'.$form:'');
            $curl=curl_init($url);
            $headers=['Accept: application/json'];
            // OAuth token endpoints explicitly document the access_token parameter.
            if ($token!=='' && ($path==='/access_token'||$path==='/refresh_access_token'||$path==='/v1.0/debug_token')) {
                curl_setopt($curl,CURLOPT_URL,$url.(str_contains($url,'?')?'&':'?').'access_token='.rawurlencode($token));
            } elseif ($token!=='') {
                $headers[]='Authorization: Bearer '.$token;
            }
            if ($method==='POST') {$headers[]='Content-Type: application/x-www-form-urlencoded';curl_setopt($curl,CURLOPT_POSTFIELDS,$form);}
            $body='';
            curl_setopt_array($curl,[CURLOPT_HTTPHEADER=>$headers,CURLOPT_PROTOCOLS_STR=>'HTTPS',
                CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>10,CURLOPT_FOLLOWLOCATION=>false,
                CURLOPT_WRITEFUNCTION=>static function ($handle,string $chunk) use (&$body): int {
                    if (strlen($body)+strlen($chunk)>2097152) return 0;
                    $body.=$chunk;
                    return strlen($chunk);
                }]);
            $ok=curl_exec($curl);
            $status=$ok===false?0:(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
            unset($curl);
            $result=json_decode($body,true,64,JSON_BIGINT_AS_STRING);
        }
        $error=(int)($result['error']['code']??0);
        if ($status>=200 && $status<300 && is_array($result) && !isset($result['error'])) return $result;
        if ($status===401||$error===190) throw new RuntimeException('La autorización de Threads requiere reconexión.',401);
        if ($status===403||in_array($error,[10,200,299],true)) throw new RuntimeException('Meta rechazó los permisos para esta operación de Threads.',403);
        if ($status===429||in_array($error,[4,17,32,613],true)) throw new RuntimeException('Se alcanzó un límite de Threads. Consulte más tarde.',429);
        if ($status>=400 && $status<500) throw new RuntimeException('Threads rechazó la solicitud.',400);
        throw new RuntimeException('Threads no confirmó el resultado de la solicitud.',503);
    }

    public static function verifyCallback(string $signed,string $secret): ?array
    {
        if ($secret==='' || strlen($signed)>8192 || !preg_match('/^([A-Za-z0-9_-]+)\.([A-Za-z0-9_-]+)$/D',$signed,$m)) return null;
        $decode=static fn(string $text)=>base64_decode(strtr($text,'-_','+/'),true);
        $signature=$decode($m[1]);
        if ($signature===false || !hash_equals(hash_hmac('sha256',$m[2],$secret,true),$signature)) return null;
        $data=json_decode($decode($m[2])?:'',true,32,JSON_BIGINT_AS_STRING);
        if (($data['algorithm']??null)!=='HMAC-SHA256' || self::id($data['user_id']??'')==='') return null;
        if ((int)($data['issued_at']??0)<=0 || (int)$data['issued_at']>time()+120) return null;
        if (!empty($data['expires']) && (int)$data['expires']<time()) return null;
        return $data;
    }
}
