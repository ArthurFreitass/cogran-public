<?php
declare(strict_types=1);
namespace Cogran\Services;

/** Arquivos privados assinados, vinculados ao usuário; flock serializa confirmar/cancelar. */
final class ArquivoImportacaoStore
{
    public function __construct(private string $directory,private array $limits)
    {
        if(!is_dir($directory)&&!mkdir($directory,0700,true))throw new \RuntimeException('Diretório privado indisponível.');
        $real=realpath($directory);$public=realpath(dirname(__DIR__,2).'/public');
        if(!$real||is_link($directory)||($public&&str_starts_with(strtolower($real.DIRECTORY_SEPARATOR),strtolower($public.DIRECTORY_SEPARATOR))))throw new \RuntimeException('Diretório de importações inseguro.');$this->directory=$real;
    }
    private function path(string $ticket,int $actor): string {if(!preg_match('/\A[a-f0-9]{48}\z/',$ticket)||$actor<1)throw new \InvalidArgumentException('Prévia inválida.');return $this->directory.DIRECTORY_SEPARATOR.'m6-'.$actor.'-'.$ticket.'.json';}
    private function encode(array $data,string $key): string {$json=json_encode($data,JSON_THROW_ON_ERROR);return json_encode(['dados'=>$data,'assinatura'=>hash_hmac('sha256',$json,$key)],JSON_THROW_ON_ERROR);}
    public function create(int $actor,array $data,string $key): string
    {
        $files=glob($this->directory.DIRECTORY_SEPARATOR.'m6-'.$actor.'-*.json');$count=0;
        foreach($files as $old){if(is_link($old)||!preg_match('/\Am6-'.$actor.'-[a-f0-9]{48}\.json\z/',basename($old)))continue;
            if(filemtime($old)<time()-$this->limits['validade_segundos']){$lock=fopen($old,'r+b');if($lock&&flock($lock,LOCK_EX|LOCK_NB)){flock($lock,LOCK_UN);fclose($lock);unlink($old);}elseif($lock)fclose($lock);}else $count++;}
        if($count>=$this->limits['max_previas_usuario'])throw new \InvalidArgumentException('Limite de prévias temporárias atingido. Aguarde a expiração antes de novo envio.');
        $bytes=$this->encode(['usuario'=>$actor,'expira'=>time()+$this->limits['validade_segundos'],'preview'=>$data,'resultado'=>null],$key);
        if(strlen($bytes)>$this->limits['max_previa_bytes'])throw new \InvalidArgumentException('Prévia acima do limite de memória. Divida o arquivo e confira períodos/documentos antes de reenviar.');
        $ticket=bin2hex(random_bytes(24));$path=$this->path($ticket,$actor);$f=fopen($path,'x+b');if(!$f)throw new \RuntimeException('Não foi possível guardar a prévia.');
        try{chmod($path,0600);if(fwrite($f,$bytes)!==strlen($bytes))throw new \RuntimeException('Prévia incompleta.');}finally{fclose($f);}return $ticket;
    }
    public function use(string $ticket,int $actor,string $key,callable $work)
    {
        $path=$this->path($ticket,$actor);clearstatcache(true,$path);if(is_link($path)||!is_file($path)||filesize($path)>$this->limits['max_previa_bytes'])throw new \InvalidArgumentException('Prévia ausente ou inválida.');$f=fopen($path,'r+b');if(!$f)throw new \RuntimeException('Prévia indisponível.');
        try{if(!flock($f,LOCK_EX))throw new \RuntimeException('Prévia em uso.');$raw=stream_get_contents($f);$record=json_decode($raw,true,32,JSON_THROW_ON_ERROR);$data=$record['dados'];
            if(!hash_equals(hash_hmac('sha256',json_encode($data,JSON_THROW_ON_ERROR),$key),(string)$record['assinatura'])||(int)$data['usuario']!==$actor)throw new \DomainException('Prévia pertence a outra sessão ou usuário.');
            if($data['expira']<time())throw new \InvalidArgumentException('Prévia expirada. Envie novamente o arquivo.');
            $result=$work($data);$bytes=$this->encode($data,$key);rewind($f);ftruncate($f,0);if(fwrite($f,$bytes)!==strlen($bytes))throw new \RuntimeException('Não foi possível finalizar a prévia.');fflush($f);return $result;
        }finally{flock($f,LOCK_UN);fclose($f);}
    }
}
