<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/Core/Autoload.php';
require_once __DIR__.'/banco_isolado.php';
/** Só aceita servidor novo sob TEMP e porta distinta de 3306. Nunca lê configuração local. */
function m4Sandbox(array $o,bool $database=true): PDO
{
    $port=$o['port']??'';$real=is_string($o['datadir']??null)?realpath($o['datadir']):false;$temp=realpath(sys_get_temp_dir());
    if(!is_string($port)||!ctype_digit($port)||(int)$port<1024||(int)$port>65535||(int)$port===3306||!$real||!$temp||strcasecmp(dirname($real),$temp)!==0||!str_starts_with(basename($real),'cogran-m4-'))throw new RuntimeException('Sandbox M4 não identificado.');
    $p=new PDO('mysql:host=127.0.0.1;port='.$port.';charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_TIMEOUT=>3]);
    $id=$p->query('SELECT @@port porta,@@datadir diretorio,VERSION() versao')->fetch();if((int)$id['porta']!==(int)$port||strcasecmp((string)realpath($id['diretorio']),$real)!==0||!str_starts_with($id['versao'],'10.4.32-MariaDB'))throw new RuntimeException('Identidade MariaDB isolada divergente.');
    if($database){$p->exec('USE cogran_m4_teste');if($p->query('SELECT DATABASE()')->fetchColumn()!=='cogran_m4_teste')throw new RuntimeException('Base M4 isolada não confirmada.');}return $p;
}
function m4SQL(PDO $p,string $sql): void
{
    $identity=$p->query('SELECT @@port porta,@@datadir diretorio')->fetch();$real=realpath($identity['diretorio']);$temp=realpath(sys_get_temp_dir());
    if((int)$identity['porta']===3306||!$real||!$temp||strcasecmp(dirname($real),$temp)!==0||!str_starts_with(basename($real),'cogran-m4-'))throw new RuntimeException('DDL fora da instância descartável.');
    foreach(preg_split('/\R/',$sql) as $line){
        if(preg_match('/^\s*(?:USE|CREATE\s+DATABASE(?:\s+IF\s+NOT\s+EXISTS)?)\s+`?([a-zA-Z0-9_]+)/i',$line,$m)&&!in_array($m[1],['cogran_m4_teste','cogran_m4_parcial'],true))throw new RuntimeException('Nome de base fora da autorização.');
    }
    $delimiter=';';$buffer='';foreach(preg_split('/\R/',$sql) as $line){
        if(preg_match('/^\s*DELIMITER\s+(\S+)/i',$line,$m)){$delimiter=$m[1];continue;}if(trim($line)===''||str_starts_with(ltrim($line),'--'))continue;$buffer.=$line."\n";
        if(str_ends_with(rtrim($buffer),$delimiter)){$p->exec(substr(rtrim($buffer),0,-strlen($delimiter)));$buffer='';}
    }if(trim($buffer)!=='')throw new RuntimeException('SQL isolado incompleto.');
}
