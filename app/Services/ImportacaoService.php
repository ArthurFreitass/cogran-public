<?php
declare(strict_types=1);
namespace Cogran\Services;
use Cogran\Repositories\{ImportacaoRepository,CargoPermissaoRepository};
use PDO;

final class ImportacaoService extends ServicoM2
{
    private ImportacaoRepository $repo;
    private array $limits;
    private array $baseLimits;
    public function __construct(PDO $pdo,array $policy,private ArquivoImportacaoStore $store,?array $limits=null)
    {
        parent::__construct($pdo,$policy);$this->repo=new ImportacaoRepository($pdo);$this->repo->assertSchema();$this->baseLimits=$limits??require dirname(__DIR__,2).'/config/importacoes.php';$this->limits=ParametroGlobalRuntime::imports($pdo,$this->baseLimits);
    }
    private function authorize(int $actor): void {$this->atomic($actor,'importar_arquivos',static fn():array=>[]);}
    public function rejectedUpload(int $actor,string $type,string $name,string $reason,?string $hash=null): void
    {
        $this->atomic($actor,'importar_arquivos',function()use($actor,$type,$name,$reason,$hash):array{
            $this->audit->domainChanged($actor,0,'IMPORTACAO_ARQUIVO_RECUSADO','importacao',null,['tipo'=>mb_substr($type,0,30,'UTF-8'),'nome'=>mb_substr(basename(str_replace('\\','/',$name)),0,255,'UTF-8'),'motivo'=>$reason,'hash_arquivo'=>$hash],gmdate('Y-m-d H:i:s'));return [];
        });
    }
    private function record(int $actor,array $meta,string $status,int $total,array $errors,string $operation,?string $reason=null): int
    {
        return $this->atomic($actor,'importar_arquivos',function()use($actor,$meta,$status,$total,$errors,$operation,$reason):array{
            $old=$this->repo->rows('SELECT id FROM importacao WHERE chave_operacao=?',[$operation]);if($old)return ['id'=>(int)$old[0]['id']];
            $id=$this->repo->attempt($actor,$meta,$status,0,$total,$reason,$operation);$this->repo->errors($id,$errors);
            $this->audit->domainChanged($actor,$id,'IMPORTACAO_'.$status,'importacao',null,['tipo'=>$meta['tipo'],'situacao'=>$status,'total_lidas'=>$total,'total_aceitas'=>0,'total_rejeitadas'=>$total],gmdate('Y-m-d H:i:s'));return ['id'=>$id];
        })['id'];
    }
    public function preview(int $actor,string $type,string $path,string $name,string $key): array
    {
        $this->authorize($actor);ModeloImportacao::get($type);
        if(!mb_check_encoding($name,'UTF-8')){$this->rejectedUpload($actor,$type,'Nome inválido','Nome do arquivo deve ser UTF-8.');throw new \InvalidArgumentException('Nome do arquivo deve ser UTF-8.');}
        $format=strtoupper(pathinfo($name,PATHINFO_EXTENSION));clearstatcache(true,$path);
        $rejection=!in_array($format,['CSV','XLSX'],true)?'Envie arquivo CSV ou XLSX; XLS não é suportado.':(!is_file($path)?'Arquivo não recebido.':(filesize($path)>$this->limits['max_bytes']?'Arquivo acima do limite configurado. Nenhum dado operacional foi gravado.':null));
        if($rejection!==null){$hash=is_file($path)&&filesize($path)<=$this->limits['max_bytes']?hash_file('sha256',$path):null;$this->rejectedUpload($actor,$type,$name,$rejection,$hash);throw new \InvalidArgumentException($rejection);}
        $clean=mb_substr(preg_replace('/[\x00-\x1F\x7F]/u','',basename(str_replace('\\','/',$name))),0,255,'UTF-8');
        $meta=['tipo'=>$type,'formato'=>$format,'nome'=>$clean,'hash'=>hash_file('sha256',$path),'versao'=>'tecnico-v1','tamanho_bytes'=>(int)filesize($path)];$rows=[];$result=['operacoes'=>[],'erros'=>[],'versoes'=>[],'lidas'=>0,'validas'=>0];
        $duplicates=$this->repo->rows('SELECT id,situacao FROM importacao WHERE hash_arquivo=? ORDER BY id',[$meta['hash']]);
        try{$rows=(new PlanilhaService($this->limits))->read($path,$format);
            if(array_filter($duplicates,static fn($r)=>$r['situacao']==='CONFIRMADA')){$result['lidas']=count($rows)-1;$result['validas']=$result['lidas'];}
            else $result=(new ImportacaoLinhaService($this->pdo,$this->policy))->prepare($actor,$type,$rows,$key);}
        catch(\InvalidArgumentException $e){$result['erros']=[['linha'=>0,'coluna'=>'arquivo','motivo'=>$e->getMessage()]];$result['lidas']=max(0,count($rows)-1);}
        $duplicates=$this->repo->rows("SELECT id,situacao FROM importacao WHERE hash_arquivo=? ORDER BY id",[$meta['hash']]);
        $data=['meta'=>$meta,'linhas'=>$rows,'resultado'=>$result,'duplicadas'=>$duplicates,'historico_id'=>null];
        if($result['erros'])$data['historico_id']=$this->record($actor,$meta,'FALHA',$result['lidas'],$result['erros'],hash('sha256',random_bytes(32)));
        $ticket=$this->store->create($actor,$data,$key);return $data+['ticket'=>$ticket];
    }
    public function view(int $actor,string $ticket,string $key): array
    {
        $this->authorize($actor);return $this->store->use($ticket,$actor,$key,static fn(array &$d):array=>$d['preview']+['historico_final'=>$d['resultado'],'ticket'=>$ticket]);
    }
    public function confirm(int $actor,string $ticket,string $key,array $input): int
    {
        $this->authorize($actor);DadosInsumo::fields($input,['confirmar','justificativa_reimportacao']);if(($input['confirmar']??'')!=='1')throw new \InvalidArgumentException('Confirme explicitamente a importação atômica.');
        return $this->store->use($ticket,$actor,$key,function(array &$state)use($actor,$ticket,$key,$input):int{
            if($state['resultado']!==null)return (int)$state['resultado'];$d=$state['preview'];if($d['resultado']['erros'])throw new \InvalidArgumentException('Prévia contém erros. Corrija o arquivo e envie novamente.');
            $reason=DadosInsumo::text($input,'justificativa_reimportacao',1000);$operation=hash('sha256',$ticket);
            try{$id=$this->atomic($actor,'importar_arquivos',function()use($actor,$d,$key,$operation,$reason):array{
                $currentLimits=ParametroGlobalRuntime::imports($this->pdo,$this->baseLimits);if(!isset($d['meta']['tamanho_bytes'])||$d['meta']['tamanho_bytes']>$currentLimits['max_bytes'])throw new \InvalidArgumentException('O arquivo excede o limite vigente ou a prévia é anterior à validação atual. Envie novamente para conferência.');
                $existing=$this->repo->rows('SELECT id FROM importacao WHERE chave_operacao=?',[$operation]);if($existing)return ['id'=>(int)$existing[0]['id']];
                $duplicates=$this->repo->rows('SELECT id,situacao FROM importacao WHERE hash_arquivo=? ORDER BY id FOR UPDATE',[$d['meta']['hash']]);
                if($duplicates&&$reason==='')throw new \InvalidArgumentException('Hash já recebido: informe justificativa de reimportação.');
                // §9.6: justificativa não autoriza repetir movimentos de arquivo já confirmado.
                if(array_filter($duplicates,static fn($r)=>$r['situacao']==='CONFIRMADA')){
                    $id=$this->repo->attempt($actor,$d['meta'],'CANCELADA',0,$d['resultado']['lidas'],$reason,$operation);
                    $this->repo->errors($id,[['linha'=>0,'coluna'=>'arquivo','motivo'=>'Arquivo já confirmado; reimportação não gera operações duplicadas.']]);
                    $this->audit->domainChanged($actor,$id,'IMPORTACAO_DUPLICADA_RECUSADA','importacao',null,['situacao'=>'CANCELADA','justificativa'=>$reason],gmdate('Y-m-d H:i:s'));return ['id'=>$id];
                }
                $id=$this->repo->attempt($actor,$d['meta'],'FALHA',0,$d['resultado']['lidas'],$reason===''?null:$reason,$operation);
                LoteImportacao::run($this->pdo,$id,function()use($actor,$d,$key,$id):void{
                    $lines=new ImportacaoLinhaService($this->pdo,$this->policy);$fresh=$lines->prepare($actor,$d['meta']['tipo'],$d['linhas'],$key);
                    if($fresh['erros'])throw new ConflitoEdicaoException('Dados mudaram ou há impedimentos. Gere uma nova prévia.');
                    if($fresh['versoes']!==$d['resultado']['versoes'])throw new ConflitoEdicaoException('Saldo, catálogo ou inventário mudou. Gere uma nova prévia.');
                    foreach($fresh['operacoes'] as $op)$lines->execute($actor,$op,$key);
                    $this->repo->finish($id,$fresh['lidas']);$this->audit->domainChanged($actor,$id,'IMPORTACAO_CONFIRMADA','importacao',null,['tipo'=>$d['meta']['tipo'],'total_lidas'=>$fresh['lidas'],'total_aceitas'=>$fresh['lidas'],'total_rejeitadas'=>0],gmdate('Y-m-d H:i:s'));
                });return ['id'=>$id];
            })['id'];}
            catch(\Throwable $e){
                if($e instanceof \InvalidArgumentException&&str_contains($e->getMessage(),'justificativa de reimportação'))throw $e;
                $id=$this->record($actor,$d['meta'],'FALHA',$d['resultado']['lidas'],[['linha'=>0,'coluna'=>'confirmacao','motivo'=>$e instanceof \PDOException?'Falha transacional; nenhuma linha operacional foi mantida.':mb_substr($e->getMessage(),0,255,'UTF-8')]],$operation,$reason===''?null:$reason);
            }
            $state['resultado']=$id;return $id;
        });
    }
    public function cancel(int $actor,string $ticket,string $key): int
    {
        $this->authorize($actor);return $this->store->use($ticket,$actor,$key,function(array &$s)use($actor,$ticket):int{if($s['resultado']!==null)return (int)$s['resultado'];$d=$s['preview'];$s['resultado']=$d['historico_id']??$this->record($actor,$d['meta'],'CANCELADA',$d['resultado']['lidas'],[],hash('sha256',$ticket));return (int)$s['resultado'];});
    }
    private function readPermission(int $actor): string
    {
        $rights=(new CargoPermissaoRepository($this->pdo))->forUser($actor);return AutorizacaoService::allows($rights,'importar_arquivos')?'importar_arquivos':'consultar_trilha_auditoria';
    }
    public function history(int $actor,array $in): array {return $this->atomic($actor,$this->readPermission($actor),fn():array=>$this->repo->history($in),'IMPORTACOES');}
    public function detail(int $actor,int $id): array {return $this->atomic($actor,$this->readPermission($actor),fn():array=>$this->repo->detail($id),'IMPORTACOES');}
}
