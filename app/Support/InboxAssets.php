<?php
declare(strict_types=1);

/** The editor's shared styles and scripts must come from the same published revision. */
final class InboxAssets
{
    public const PATHS=[
        'assets/css/app.css','assets/css/zynko-ui.css','assets/css/inbox-composer.css','assets/css/client-directory.css',
        'assets/js/zynko-ui.js','assets/js/app.js','assets/js/inbox-media.js','assets/js/inbox-send-media.js','assets/js/client-directory.js',
        'assets/js/zynko-fold-panels.js','assets/css/zynko-modal-size.css','assets/js/zynko-modal-size.js','assets/js/zynko-tooltip.js',
    ];

    public static function hashes(string $root): array
    {
        $hashes=[];
        foreach(self::PATHS as $path){
            $hash=hash_file('sha256',$root.'/public/'.$path);
            if($hash===false)throw new RuntimeException('Falta un recurso de Bandeja.');
            $hashes[$path]=$hash;
        }
        return $hashes;
    }

    public static function version(string $root): string
    {
        static $versions=[];
        return $versions[$root]??=hash('sha256',implode('',self::hashes($root)));
    }
}
