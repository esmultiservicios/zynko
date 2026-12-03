<?php
declare(strict_types=1);

function zynkoLanguage(): string
{
    foreach([$_SESSION['lang']??null,$_SESSION['user']['locale']??null,$_COOKIE['zynko_public_lang']??null] as $preference){
        if(in_array($preference,['es','en'],true))return $preference;
    }
    $preference='es';
    $best=0.0;
    foreach(explode(',',substr((string)($_SERVER['HTTP_ACCEPT_LANGUAGE']??''),0,512)) as $entry){
        if(!preg_match('/^\s*(es|en)(?:-[a-z0-9]{1,8})*(?:\s*;\s*q=(0(?:\.\d{1,3})?|1(?:\.0{1,3})?))?\s*$/iD',$entry,$match))continue;
        $quality=isset($match[2])?(float)$match[2]:1.0;
        if($quality<=$best)continue;
        $preference=strtolower($match[1]);
        $best=$quality;
    }
    return $preference;
}

function zynkoSaveVisitorLanguage(string $locale): void
{
    if(!in_array($locale,['es','en'],true))return;
    setcookie('zynko_public_lang',$locale,[
        'expires'=>time()+31536000,'path'=>'/',
        'secure'=>!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off',
        'httponly'=>true,'samesite'=>'Lax',
    ]);
    $_COOKIE['zynko_public_lang']=$locale;
}

function zynkoSelectLanguage(string $locale): void
{
    zynkoSaveVisitorLanguage($locale);
    if(!isset($_SESSION['user']))return;
    $_SESSION['lang']=$locale;
    if(!empty($_SESSION['zynko_platform_context']))return;
    try {
        appDb()->prepare('UPDATE users SET locale=? WHERE id=?')->execute([$locale,(int)$_SESSION['user']['id']]);
        $_SESSION['user']['locale']=$locale;
    } catch(Throwable $error) {
        error_log('ZYNKO: no se pudo guardar el idioma del perfil.');
    }
}
