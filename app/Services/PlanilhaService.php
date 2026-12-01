<?php
declare(strict_types=1);
namespace Cogran\Services;

/** CSV/OOXML simples, sem macros, fórmulas, rede ou biblioteca externa. */
final class PlanilhaService
{
    public function __construct(private array $limits) {}
    public static function safe(string $cell): string
    {
        return preg_match('/^[\x00-\x20\p{Z}]*[=+\-@\x{2212}]/u',$cell)?"'".$cell:$cell;
    }
    private function xml(string $text): \SimpleXMLElement
    {
        if(preg_match('/<!DOCTYPE|<!ENTITY/i',$text))throw new \InvalidArgumentException('XML com entidades não é permitido.');
        $old=libxml_use_internal_errors(true);
        try{$xml=simplexml_load_string($text,'SimpleXMLElement',LIBXML_NONET|LIBXML_COMPACT);if($xml===false)throw new \InvalidArgumentException('XML da planilha inválido.');return $xml;}
        finally{libxml_clear_errors();libxml_use_internal_errors($old);}
    }
    private function scanXml(string $text): void
    {
        if(preg_match('/<!DOCTYPE|<!ENTITY/i',$text))throw new \InvalidArgumentException('XML com entidades não é permitido.');
        $old=libxml_use_internal_errors(true);$r=new \XMLReader();
        try{
            if(!$r->XML($text,null,LIBXML_NONET|LIBXML_COMPACT))throw new \InvalidArgumentException('XML inválido.');
            while($r->read())if($r->nodeType===\XMLReader::ELEMENT&&($r->localName==='f'||$r->getAttribute('TargetMode')==='External'))throw new \InvalidArgumentException('Fórmulas e referências externas não são permitidas.');
            if(libxml_get_errors())throw new \InvalidArgumentException('XML da planilha inválido.');
        }finally{$r->close();libxml_clear_errors();libxml_use_internal_errors($old);}
    }
    private function textCell(string $xml): string
    {
        if(strlen($xml)>$this->limits['max_celula']*8+1024)throw new \InvalidArgumentException('Célula acima do limite.');$v='';foreach($this->xml($xml)->xpath('.//*[local-name()="t"]') as $t)$v.=(string)$t;
        if(mb_strlen($v,'UTF-8')>$this->limits['max_celula'])throw new \InvalidArgumentException('Célula acima do limite.');return $v;
    }
    public function read(string $path,string $format): array
    {
        clearstatcache(true,$path);
        if(!is_file($path)||filesize($path)>$this->limits['max_bytes']||filesize($path)===0)throw new \InvalidArgumentException('Arquivo vazio ou acima do limite de tamanho.');
        $rows=$format==='CSV'?$this->csv($path):($format==='XLSX'?$this->xlsx($path):throw new \InvalidArgumentException('Formato permitido: CSV ou XLSX.'));
        if(count($rows)<2)throw new \InvalidArgumentException('Informe cabeçalho e ao menos uma linha.');
        foreach($rows as $row){if(count($row)>$this->limits['max_colunas'])throw new \InvalidArgumentException('Quantidade de colunas acima do limite.');foreach($row as $cell){if(mb_strlen($cell,'UTF-8')>$this->limits['max_celula']||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/',$cell))throw new \InvalidArgumentException('Célula inválida ou acima do limite.');}}
        return $rows;
    }
    private function csv(string $path): array
    {
        $bytes=file_get_contents($path);if(str_starts_with($bytes,"\xEF\xBB\xBF"))$bytes=substr($bytes,3);
        if(!mb_check_encoding($bytes,'UTF-8')||str_contains($bytes,"\0")||str_starts_with($bytes,'PK'))throw new \InvalidArgumentException('CSV deve ser texto UTF-8, com ou sem BOM.');
        $first=strtok($bytes,"\r\n");$separator=str_contains((string)$first,';')?';':',';
        // Não aceitar aspas abertas/soltas que fgetcsv poderia tolerar silenciosamente.
        $quoted=false;$start=true;$closed=false;
        for($i=0,$len=strlen($bytes);$i<$len;$i++){$c=$bytes[$i];if($quoted){if($c==='"'){if(($bytes[$i+1]??'')==='"')$i++;else{$quoted=false;$closed=true;}}continue;}
            if($c==='"'){if(!$start||$closed)throw new \InvalidArgumentException('Aspas inválidas no CSV.');$quoted=true;$start=false;}
            elseif($c===$separator||$c==="\r"||$c==="\n"){$start=true;$closed=false;}
            else{if($closed)throw new \InvalidArgumentException('Conteúdo após fechamento de aspas.');$start=false;}}
        if($quoted)throw new \InvalidArgumentException('CSV com aspas não encerradas.');
        $stream=fopen('php://temp','w+b');fwrite($stream,$bytes);rewind($stream);$rows=[];
        try{while(($row=fgetcsv($stream,0,$separator,'"',''))!==false){if($row===[null])continue;$rows[]=array_map(static fn($v)=>(string)$v,$row);if(count($rows)>$this->limits['max_linhas']+1)throw new \InvalidArgumentException('Quantidade de linhas acima do limite.');}}finally{fclose($stream);}return $rows;
    }
    private function xlsx(string $path): array
    {
        $zip=new \ZipArchive();if($zip->open($path,\ZipArchive::RDONLY)!==true)throw new \InvalidArgumentException('XLSX inválido ou corrompido.');
        try{
            if($zip->numFiles>$this->limits['max_partes'])throw new \InvalidArgumentException('XLSX contém partes demais.');$total=0;$names=[];
            for($i=0;$i<$zip->numFiles;$i++){$s=$zip->statIndex($i);$name=$s['name'];$total+=$s['size'];
                if(isset($names[$name])||str_contains($name,'..')||str_contains($name,'\\')||str_starts_with($name,'/')||($s['encryption_method']??0)!==0)throw new \InvalidArgumentException('Estrutura ZIP insegura.');$names[$name]=true;
                if($total>$this->limits['max_descompactado']||$s['size']>$this->limits['max_descompactado'])throw new \InvalidArgumentException('XLSX descompactado acima do limite.');
                if(preg_match('/vba|macro|externalLink|embedding|activeX/i',$name))throw new \InvalidArgumentException('Macros e conteúdo ativo não são permitidos.');
                if(preg_match('/\.(xml|rels)$/i',$name)){$part=$zip->getFromIndex($i);if($part===false)throw new \InvalidArgumentException('Parte ZIP corrompida.');$this->scanXml($part);
                    if(preg_match('/macroEnabled/i',$part))throw new \InvalidArgumentException('Macros não são permitidas.');}
                elseif(!str_ends_with($name,'/'))throw new \InvalidArgumentException('Parte binária ou desconhecida no XLSX.');
            }
            foreach(['[Content_Types].xml','xl/workbook.xml','xl/_rels/workbook.xml.rels'] as $required)if(!isset($names[$required]))throw new \InvalidArgumentException('Arquivo não é uma planilha XLSX.');
            if($zip->statName('xl/workbook.xml')['size']>$this->limits['max_partes']*$this->limits['max_celula']||$zip->statName('xl/_rels/workbook.xml.rels')['size']>$this->limits['max_partes']*$this->limits['max_celula'])throw new \InvalidArgumentException('Metadados XLSX acima do limite.');
            $work=$this->xml($zip->getFromName('xl/workbook.xml'));$sheets=$work->xpath('//*[local-name()="sheet"]');if(!$sheets)throw new \InvalidArgumentException('Planilha sem aba de dados.');
            $attrs=$sheets[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');$rid=(string)$attrs['id'];$relations=$this->xml($zip->getFromName('xl/_rels/workbook.xml.rels'));$sheetPath=null;
            foreach($relations->children('http://schemas.openxmlformats.org/package/2006/relationships') as $rel){$a=$rel->attributes();if((string)$a['Id']===$rid){$target=(string)$a['Target'];$sheetPath=str_starts_with($target,'/')?ltrim($target,'/'):'xl/'.$target;}}
            if($sheetPath===null||!isset($names[$sheetPath])||!str_starts_with($sheetPath,'xl/worksheets/'))throw new \InvalidArgumentException('Referência de aba inválida.');
            $strings=[];$reader=new \XMLReader();
            if(isset($names['xl/sharedStrings.xml'])){try{$reader->XML($zip->getFromName('xl/sharedStrings.xml'),null,LIBXML_NONET|LIBXML_COMPACT);while($reader->read())if($reader->nodeType===\XMLReader::ELEMENT&&$reader->localName==='si'){$strings[]=$this->textCell($reader->readOuterXml());if(count($strings)>($this->limits['max_linhas']+1)*$this->limits['max_colunas'])throw new \InvalidArgumentException('Tabela de textos acima do limite.');}}finally{$reader->close();}}
            $rows=[];$values=null;$last=-1;$depth=-1;$rowCount=0;
            try{$reader->XML($zip->getFromName($sheetPath),null,LIBXML_NONET|LIBXML_COMPACT);
                while($reader->read()){
                    if($reader->nodeType===\XMLReader::ELEMENT&&$reader->localName==='row'){if(++$rowCount>$this->limits['max_linhas']+1)throw new \InvalidArgumentException('Quantidade de linhas acima do limite.');$values=[];$last=-1;$depth=$reader->depth;}
                    elseif($reader->nodeType===\XMLReader::ELEMENT&&$reader->localName==='c'){
                        if($values===null||$reader->depth!==$depth+1)throw new \InvalidArgumentException('Estrutura de célula inválida.');$ref=(string)$reader->getAttribute('r');if(!preg_match('/\A([A-Z]+)[1-9][0-9]*\z/',$ref,$m))throw new \InvalidArgumentException('Referência de célula inválida.');$col=0;foreach(str_split($m[1]) as $letter)$col=$col*26+ord($letter)-64;$col--;
                        if($col<=$last||$col>=$this->limits['max_colunas'])throw new \InvalidArgumentException('Coluna duplicada ou acima do limite.');$last=$col;while(count($values)<$col)$values[]='';$type=(string)$reader->getAttribute('t');$raw=$reader->readOuterXml();
                        if(strlen($raw)>$this->limits['max_celula']*8+1024)throw new \InvalidArgumentException('Célula acima do limite.');
                        if($type==='inlineStr')$v=$this->textCell($raw);
                        else{$cell=$this->xml($raw)->xpath('./*[local-name()="v"]');$v=$cell?(string)$cell[0]:'';if($type==='s'){if(!ctype_digit($v)||!array_key_exists((int)$v,$strings))throw new \InvalidArgumentException('Índice de texto inválido.');$v=$strings[(int)$v];}elseif(!in_array($type,['','n','str'],true))throw new \InvalidArgumentException('Tipo de célula não suportado.');}$values[]=$v;
                    }elseif($reader->nodeType===\XMLReader::END_ELEMENT&&$reader->localName==='row'){if($values)$rows[]=$values;$values=null;}
                }
            }finally{$reader->close();}return $rows;
        }finally{$zip->close();}
    }
    public function write(string $format,array $sheets): string
    {
        if($format==='CSV'){$stream=fopen('php://temp','w+b');fwrite($stream,"\xEF\xBB\xBF");foreach(reset($sheets) as $row)fputcsv($stream,array_map(static fn($v)=>self::safe((string)($v??'')),$row),';','"','');rewind($stream);$bytes=stream_get_contents($stream);fclose($stream);return $bytes;}
        if($format!=='XLSX')throw new \InvalidArgumentException('Formato permitido: CSV ou XLSX.');
        $path=tempnam(sys_get_temp_dir(),'cogran-xlsx-');$zip=new \ZipArchive();
        try{if($zip->open($path,\ZipArchive::OVERWRITE)!==true)throw new \RuntimeException('Não foi possível gerar XLSX.');$ns='http://schemas.openxmlformats.org/spreadsheetml/2006/main';$books='';$rels='';$types='';$n=0;
            $e=static fn($v)=>htmlspecialchars((string)$v,ENT_XML1|ENT_QUOTES,'UTF-8');
            foreach($sheets as $name=>$rows){$n++;$books.='<sheet name="'.$e($name).'" sheetId="'.$n.'" r:id="rId'.$n.'"/>';$rels.='<Relationship Id="rId'.$n.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$n.'.xml"/>';$types.='<Override PartName="/xl/worksheets/sheet'.$n.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';$xml='<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="'.$ns.'"><sheetData>';
                foreach($rows as $i=>$row){$xml.='<row r="'.($i+1).'">';foreach(array_values($row) as $j=>$value){$k=$j+1;$col='';do{$k--;$col=chr(65+$k%26).$col;$k=intdiv($k,26);}while($k>0);$xml.='<c r="'.$col.($i+1).'" t="inlineStr"><is><t xml:space="preserve">'.$e(self::safe((string)($value??''))).'</t></is></c>';}$xml.='</row>';}
                $zip->addFromString('xl/worksheets/sheet'.$n.'.xml',$xml.'</sheetData></worksheet>');
            }
            $zip->addFromString('[Content_Types].xml','<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'.$types.'</Types>');
            $zip->addFromString('_rels/.rels','<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $zip->addFromString('xl/workbook.xml','<?xml version="1.0"?><workbook xmlns="'.$ns.'" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'.$books.'</sheets></workbook>');
            $zip->addFromString('xl/_rels/workbook.xml.rels','<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'</Relationships>');$zip->close();return file_get_contents($path);
        }finally{if(is_file($path))unlink($path);}
    }
}
