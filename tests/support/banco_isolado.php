<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/scripts/lib/InstalacaoNova.php';
/** Bootstrap compartilhado dos testes nativos: nunca lê configuração da aplicação. */
function instalarBancoIsolado(PDO $p,string $database): array
{
    $r=$p->query('SELECT @@port porta,@@datadir diretorio,VERSION() versao')->fetch(PDO::FETCH_ASSOC);
    $data=realpath($r['diretorio']);$temp=realpath(sys_get_temp_dir());
    if(!$data||!$temp||strcasecmp(dirname($data),$temp)!==0||(int)$r['porta']===3306
        ||!preg_match('/\Acogran-(?:m4|rf017)-[a-f0-9]{32}\z/',basename($data))
        ||!in_array($database,['cogran_m4_teste','cogran_m4_parcial','cogran_rf017_teste'],true))
        throw new RuntimeException('Bootstrap fora da instância descartável.');
    $result=InstalacaoNova::install(['host'=>'127.0.0.1','port'=>(string)$r['porta'],'name'=>$database,
        'username'=>'root','password'=>'','confirmar'=>'CRIAR BANCO NOVO'],dirname(__DIR__,2));
    $p->exec('USE `'.$database.'`');
    return $result;
}
/** Confere o resultado efetivo de todos os SELECTs de integridade. */
function verificarDiagnosticosIsolados(PDO $p,callable $check): void
{
    $file=dirname(__DIR__,2).'/database/verificacoes/integridade.sql';
    foreach(InstalacaoNova::statements(file_get_contents($file)) as $index=>$sql){
        if(!preg_match('/\ASELECT\b/i',$sql))throw new RuntimeException('Diagnóstico fora de SELECT.');
        $rows=$p->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        $ok=true;
        foreach($rows as $row){
            if(array_key_exists('duplicados',$row)){$ok=false;break;}
            foreach($row as $value)if(!is_numeric($value)||(int)$value!==0)$ok=false;
        }
        $check($ok,'Diagnóstico de integridade #'.($index+1).' sem inconsistências');
    }
}