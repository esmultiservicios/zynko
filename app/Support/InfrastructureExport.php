<?php
declare(strict_types=1);

final class ZynkoInfrastructureExport
{
    public static function excel(array $headers,array $rows): string
    {
        $document='<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<?mso-application progid="Excel.Sheet"?>'
            .'<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">'
            .'<Worksheet ss:Name="Monitoring"><Table>';
        foreach([$headers,...$rows] as $row){
            $document.='<Row>';
            foreach($row as $value){
                // Strings prevent spreadsheet clients from interpreting monitor labels as formulas.
                $text=preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/','',(string)$value);
                $document.='<Cell><Data ss:Type="String">'.htmlspecialchars($text,ENT_XML1|ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</Data></Cell>';
            }
            $document.='</Row>';
        }
        return $document.'</Table></Worksheet></Workbook>';
    }

    public static function pdf(string $title,array $headers,array $rows): string
    {
        $objects=[1=>'<< /Type /Catalog /Pages 2 0 R >>',2=>'',3=>'<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>'];
        $columns=[13,27,14,13,12,7,19];
        $format=static function(array $row)use($columns):array{
            $parts=[];$height=1;
            foreach($columns as $i=>$width){
                $text=(string)iconv('UTF-8','Windows-1252//TRANSLIT//IGNORE',(string)($row[$i]??''));
                $text=preg_replace('/[\x00-\x1F\x7F]/',' ',$text);
                $parts[$i]=explode("\n",wordwrap($text,$width,"\n",true));
                $height=max($height,count($parts[$i]));
            }
            $lines=[];
            for($line=0;$line<$height;++$line){
                $cells=[];
                foreach($columns as $i=>$width)$cells[]=str_pad($parts[$i][$line]??'',$width);
                $lines[]=implode(' | ',$cells);
            }
            return $lines;
        };
        $heading=iconv('UTF-8','Windows-1252//TRANSLIT//IGNORE',$title)?:'ZYNKO';
        $header=[$heading,'',...$format($headers),str_repeat('-',123)];
        $pages=[];$current=$header;
        foreach($rows as $row){
            $lines=$format($row);
            if(count($current)+count($lines)>48){$pages[]=$current;$current=$header;}
            array_push($current,...$lines);
        }
        $pages[]=$current;
        $kids=[];
        foreach($pages as $lines){
            $pageId=count($objects)+1;$streamId=$pageId+1;
            $kids[]=$pageId.' 0 R';
            $body="BT /F1 9 Tf 12 TL 26 564 Td\n";
            foreach($lines as $line)$body.='('.addcslashes($line,"\\()").") Tj T*\n";
            $body.="ET\n";
            $objects[$pageId]="<< /Type /Page /Parent 2 0 R /MediaBox [0 0 842 595] /Resources << /Font << /F1 3 0 R >> >> /Contents $streamId 0 R >>";
            $objects[$streamId]='<< /Length '.strlen($body)." >>\nstream\n".$body."endstream";
        }
        $objects[2]='<< /Type /Pages /Count '.count($kids).' /Kids ['.implode(' ',$kids).'] >>';
        $document="%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";$offsets=[];
        foreach($objects as $id=>$object){
            $offsets[$id]=strlen($document);
            $document.="$id 0 obj\n$object\nendobj\n";
        }
        $xref=strlen($document);$size=count($objects)+1;
        $document.="xref\n0 $size\n0000000000 65535 f \n";
        foreach($offsets as $offset)$document.=sprintf("%010d 00000 n \n",$offset);
        return $document."trailer\n<< /Size $size /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    }
}
