<?php
declare(strict_types=1);

require dirname(__DIR__).'/app/Services/NivoWebsiteKnowledgeService.php';

$class=new ReflectionClass(NivoWebsiteKnowledgeService::class);
$crawler=$class->newInstanceWithoutConstructor();
$canonical=$class->getMethod('canonical');
$redirect=$class->getMethod('absoluteUrl');

foreach ([
    'https://0x7f.1/', 'https://0177.0.0.1/', 'https://2130706433/',
    'https://127.0.0.1./', 'https://%65xample.com/', 'https://[fe80::1%25eth0]/',
    'https://[example.com]/', 'https://example.com:8443/',
] as $url) {
    try {
        $canonical->invoke($crawler,$url);
    } catch (RuntimeException $error) {
        continue;
    }
    throw new LogicException('Se aceptó una autoridad inválida o ambigua.');
}

foreach ([
    'HTTPS://EXAMPLE.COM.:443/a?x=1'=>'https://example.com/a?x=1',
    'https://[2606:4700:4700:0:0:0:0:1111]:443/a'=>'https://[2606:4700:4700::1111]/a',
    'https://1.1.1.1:443/'=>'https://1.1.1.1/',
] as $url=>$expected) {
    if ($canonical->invoke($crawler,$url)!==$expected) throw new LogicException('Autoridad canónica incorrecta.');
}

if ($redirect->invoke($crawler,'https://example.com/a','//0x7f.1/b')!==null
    || $redirect->invoke($crawler,'https://example.com/a','https://example.com.:443/b')!=='https://example.com/b') {
    throw new LogicException('La redirección no pasa por las reglas de autoridad canónica.');
}
echo "OK 13 casos de destinos ambiguos, IPv6 y autoridad canónica en redirecciones\n";
