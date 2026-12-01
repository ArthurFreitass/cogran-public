<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__,2).'/app/Core/Autoload.php';
use Cogran\Core\View;
$root=dirname(__DIR__,2);$data=json_decode(file_get_contents(__DIR__.'/../fixtures/icones-lucide.json'),true,512,JSON_THROW_ON_ERROR);$checks=0;
$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException($label);$checks++;};
$check(count($data['icons'])===37,'37 aliases preservados');
$check(count(array_unique(array_column($data['icons'],'lucide')))===33,'33 desenhos selecionados');
$check($data['lucide_commit']==='f12b0de177fbc2a6795e99be065887e72b237123','Origem fixada por commit');
foreach($data['icons'] as $name=>$entry){
    $svg=View::icon($name);$doc=new DOMDocument();$check($doc->loadXML($svg,LIBXML_NONET),'SVG válido: '.$name);$node=$doc->documentElement;
    foreach(['class'=>'icon','data-icon'=>$name,'viewBox'=>'0 0 24 24','stroke'=>'currentColor','stroke-width'=>'1.6',
        'fill'=>'none','stroke-linecap'=>'round','stroke-linejoin'=>'round','aria-hidden'=>'true','focusable'=>'false'] as $attr=>$expected)
        $check($node->getAttribute($attr)===$expected,'Contrato '.$attr.': '.$name);
    preg_match('~<svg\b[^>]*>(.*)</svg>~s',$svg,$m);
    $check(hash('sha256',$m[1])===$entry['geometry_sha256'],'Geometria idêntica à fonte oficial selecionada: '.$name);
    $types=[];foreach($node->childNodes as $shape){
        if(!$shape instanceof DOMElement)continue;
        $check(in_array($shape->tagName,['path','circle','rect','line','polyline','polygon','ellipse'],true),'Elemento SVG seguro');
        $types[$shape->tagName]=($types[$shape->tagName]??0)+1;
        foreach($shape->attributes as $attr)$check(!preg_match('/^(on|href|src|style)/i',$attr->name),'Atributo seguro');
    }
    $check($types===$entry['elements'],'Inventário de elementos correto');
    $check(str_starts_with($entry['source'],'https://raw.githubusercontent.com/lucide-icons/lucide/'.$data['lucide_commit'].'/icons/'),'Origem oficial por ícone');
    $check(strlen($entry['source_sha256'])===64,'Hash de arquivo-fonte registrado');
    $check($entry['original']['provenance']==='NAO COMPROVADA; SUBSTITUIDO','Sem atribuição retroativa de licença');
}
foreach(['inexistente','"><script>alert(1)</script>','../../config/database.php',''] as $bad){
    $check(View::icon($bad)===View::icon('info'),'Fallback seguro');
}
$notice=file_get_contents($root.'/THIRD-PARTY-NOTICES.md');preg_match_all('/```text\n(.*?)```/s',$notice,$licenses);
$check(count($licenses[1])===2,'ISC e MIT herdado preservados');
$check(hash('sha256',$licenses[1][0])===$data['license_source_sha256'],'Texto ISC integral e copyright sem mudanças');
$check(hash('sha256',$licenses[1][1])===$data['feather_license_sha256'],'Texto MIT Feather integral e copyright sem mudanças');
echo 'Ícones Lucide: '.$checks.' verificações aprovadas; sem banco ou rede.',PHP_EOL;
