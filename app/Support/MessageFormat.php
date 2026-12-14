<?php
declare(strict_types=1);

/** Text is the wire/storage contract. Never accept HTML or provider-specific tags. */
final class MessageFormat
{
    private const TOKENS= <<<'REGEX'
#\\[*_~\x60\\]|```[\s\S]+?```|`[^`\n]+`|https?://[^\s<>]+|^(?:[-*+] |\d+\. |> )|(?<![\pL\pN*_~\\])(\*\*|__|~~|\*|_|~)(?=\S)([^\n]*?\S)\1(?![\pL\pN*_~])#mu
REGEX;
    public static function runs(string $body):array
    {
        preg_match_all(self::TOKENS,$body,$matches,PREG_OFFSET_CAPTURE|PREG_SET_ORDER);
        $runs=[];$pos=0;
        foreach($matches as $match){
            [$raw,$offset]=$match[0];
            if($offset>$pos)$runs[]=['text',substr($body,$pos,$offset-$pos)];
            $pos=$offset+strlen($raw);
            if(isset($match[1])){
                $mark=$match[1][0];$text=$match[2][0];
                if(str_contains($text,$mark[0])||str_ends_with($text,'\\'))$runs[]=['text',$raw];
                else $runs[]=[match($mark[0]){'*'=>'strong','_'=>'em','~'=>'del'},$text];
            }elseif($raw[0]==='`'){
                $n=str_starts_with($raw,'```')?3:1;
                $runs[]=[$n===3?'pre':'code',substr($raw,$n,-$n)];
            }elseif($raw[0]==='\\')$runs[]=['text',substr($raw,1)];
            elseif(str_starts_with($raw,'http'))$runs[]=['link',$raw];
            else $runs[]=['text',in_array($raw,['* ','+ ','- '],true)?'• ':$raw];
        }
        if($pos<strlen($body))$runs[]=['text',substr($body,$pos)];
        return $runs;
    }

    public static function encode(string $body,string $channel):string
    {
        $marks=['strong'=>'*','em'=>'_','del'=>'~','code'=>'`','pre'=>'```'];
        $out='';
        foreach(self::runs($body) as [$kind,$value]){
            $mark=$channel==='whatsapp'?($marks[$kind]??''):'';
            if($channel==='whatsapp'&&$value==='• ')$value='- ';
            $out.=$mark.$value.$mark;
        }
        return $out;
    }

    public static function telegram(string $body):array
    {
        $types=['strong'=>'bold','em'=>'italic','del'=>'strikethrough','code'=>'code','pre'=>'pre'];
        $text='';$offset=0;$entities=[];
        foreach(self::runs($body) as [$kind,$value]){
            $length=intdiv(strlen(mb_convert_encoding($value,'UTF-16LE','UTF-8')),2);
            if(isset($types[$kind]))$entities[]=['type'=>$types[$kind],'offset'=>$offset,'length'=>$length];
            $text.=$value;
            $offset+=$length;
        }
        return [$text,$entities];
    }

    public static function html(string $body):string
    {
        $html='';
        foreach(self::runs($body) as [$kind,$value]){
            $safe=htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
            if($kind==='pre')$kind='code';
            $html.=match($kind){
                'text'=>$safe,
                'link'=>'<a href="'.$safe.'" rel="noopener noreferrer" target="_blank">'.$safe.'</a>',
                default=>'<'.$kind.'>'.$safe.'</'.$kind.'>'
            };
        }
        return $html;
    }
}
