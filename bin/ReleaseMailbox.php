<?php
declare(strict_types=1);

// The account is the trust boundary. Only the local executor supplies executable callbacks.
final class ReleaseMailbox
{
    private string $key;

    public function __construct(private string $dir, private string $scope)
    {
        $path = releaseTarget($dir, 'executor.key');
        if (!is_file($path) || (PHP_OS_FAMILY !== 'Windows' &&
            (fileowner($path) !== posix_geteuid() || (fileperms($path) & 0777) !== 0600))) {
            throw new DomainException('Falta la clave privada 0600 del ejecutor de publicaciones.');
        }
        $this->key = releaseRead($path);
        if (!preg_match('/^[a-f0-9]{64}$/D', $this->key)) throw new DomainException('Clave del ejecutor inválida.');
    }

    private function lock(string $name)
    {
        $file = fopen(releaseTarget($this->dir, $name.'.lock'), 'c+e');
        if (!$file || !flock($file, LOCK_EX | LOCK_NB)) throw new DomainException('Otra operación ocupa el ejecutor.');
        return $file;
    }

    private function sign(array $data): string
    {
        return hash_hmac('sha256', json_encode([$this->scope, $data], JSON_THROW_ON_ERROR), $this->key);
    }

    private function write(string $file, array $data): void
    {
        releaseWrite($file, json_encode([$data, $this->sign($data)], JSON_THROW_ON_ERROR));
    }

    private function read(string $file): array
    {
        [$data, $mac] = json_decode(releaseRead($file), true, 8, JSON_THROW_ON_ERROR);
        if (!is_array($data) || !is_string($mac) || !hash_equals($this->sign($data), $mac)) {
            throw new DomainException('Firma de publicación incorrecta.');
        }
        return $data;
    }

    public static function safeMessage(string $message): string
    {
        if (strlen($message)>1600 || !preg_match("~^[\\p{L}\\p{N} .,:;_*/()|¿?¡!+'%-]+$~uD",$message)
            || preg_match('~(?:^|\s)(?:/[\w.]|[a-z]:/)|://|[a-f0-9]{64}|\bBearer\b~i',$message)) {
            return 'Diagnóstico reservado. Consulta el registro privado del ejecutor.';
        }
        return $message;
    }

    public static function diagnostic(Throwable $error): string
    {
        return $error instanceof DomainException ? self::safeMessage($error->getMessage()) : 'Error interno del ejecutor. Consulta su registro privado.';
    }

    public function submit(string $sha): int
    {
        if (!preg_match('/^[a-f0-9]{40}$/D', $sha)) throw new DomainException('SHA inválido.');
        $lock = $this->lock('submit');
        foreach (['request','claimed','pending'] as $name) {
            if (file_exists(releaseTarget($this->dir, $name.'.json'))) throw new DomainException('Hay una publicación o recuperación pendiente.');
        }
        $id = bin2hex(random_bytes(16));
        $request = ['deploy', $sha, $id, time()];
        $receipt = releaseTarget($this->dir, "receipt-$id.json");
        $this->write(releaseTarget($this->dir, 'request.json'), $request);
        echo "ZYNKO SHA=$sha id=$id esperando al ejecutor".PHP_EOL;
        $start = hrtime(true);
        while (hrtime(true) - $start < 1650e9) {
            clearstatcache();
            if (is_file($receipt)) {
                $result=$this->read($receipt);
                [$kind,$original,$code] = $result;
                if ($kind !== 'result' || $original !== $request || !in_array($code,[0,1,75],true)) {
                    throw new DomainException('Resultado ajeno o inválido.');
                }
                echo "ZYNKO SHA=$sha id=$id resultado=$code".PHP_EOL;
                if ($code!==0) {
                    $detail=$result[3]??null;
                    echo 'ZYNKO diagnóstico: '.(is_string($detail)?self::safeMessage($detail):'Consulta el registro privado del ejecutor.').PHP_EOL;
                }
                return $code;
            }
            if (time() > $request[3]+65 && is_file($this->dir.'/request.json')) {
                throw new DomainException('El ejecutor no tomó la solicitud a tiempo.');
            }
            usleep(500000);
        }
        throw new DomainException('Resultado no confirmado. Verificar recibo privado '.$id);
    }

    public function consume(Closure $publish, Closure $recover): int
    {
        $lock = $this->lock('executor');
        $incoming = releaseTarget($this->dir, 'request.json');
        $claim = releaseTarget($this->dir, 'claimed.json');
        $pending = releaseTarget($this->dir, 'pending.json');
        $interrupted = is_file($claim);
        if (is_file($pending)) {
            $recover();
            clearstatcache();
            if (is_file($pending)) throw new DomainException('Rescate pendiente.');
            $interrupted = true;
        }
        if (!is_file($claim)) {
            if (!is_file($incoming)) return 0;
            if (!rename($incoming, $claim)) throw new DomainException('No se pudo reservar la solicitud.');
        }
        try {
            $request = $this->read($claim);
            [$kind,$sha,$id,$at] = $request;
            if (count($request)!==4 || $kind!=='deploy' || !preg_match('/^[a-f0-9]{40}$/D',$sha)
                || !preg_match('/^[a-f0-9]{32}$/D',$id) || !is_int($at)) throw new DomainException('Solicitud inválida.');
        } catch (Throwable $error) {
            if (!rename($claim, $this->dir.'/rejected-'.bin2hex(random_bytes(12)))) throw new DomainException('No se pudo aislar la solicitud.');
            throw $error;
        }
        $receipt = releaseTarget($this->dir, "receipt-$id.json");
        if (file_exists($receipt)) {
            releaseRemove($claim);
            throw new DomainException('Solicitud ya procesada.');
        }
        $code = 75;
        $detail='Solicitud interrumpida o vencida. Verifica el estado del ejecutor antes de reintentar.';
        if (!$interrupted && $at <= time() && time()-$at <= 60) {
            try {
                echo "ZYNKO SHA=$sha id=$id".PHP_EOL;
                $publish($sha);
                $code = 0;
                $detail=null;
            } catch (Throwable $e) {
                $code = 1;
                $detail=self::diagnostic($e);
                fwrite(STDERR,$detail.PHP_EOL);
            }
        }
        $this->write($receipt, ['result',$request,$code,$detail]);
        releaseRemove($claim);
        return $code;
    }
}
