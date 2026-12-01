<?php
declare(strict_types=1);
namespace Cogran\Services;
use Cogran\Repositories\AuditoriaConsultaRepository;

final class AuditoriaService extends ServicoM2
{
    private function allowed(array $p): ?array
    {
        if(!array_key_exists('consultar_trilha_auditoria',$p)||!in_array($p['consultar_trilha_auditoria'],[null,'PARAMETROS'],true))throw new \DomainException('Consulta de auditoria não autorizada.');return $p['consultar_trilha_auditoria']==='PARAMETROS'?AuditoriaApresentacao::parameterEntities():null;
    }
    private function filters(array $in,?array $allowed): array
    {
        DadosInsumo::fields($in,['data_inicio','data_fim','usuario_id','entidade','acao','resultado','modulo','entidade_id','pagina','ordem','direcao']);$today=DadosConsumo::today();
        $f=['data_inicio'=>DadosConsumo::date($in['data_inicio']??(new \DateTimeImmutable($today))->modify('-29 days')->format('Y-m-d')),'data_fim'=>DadosConsumo::date($in['data_fim']??$today)];
        if($f['data_inicio']>$f['data_fim']||$f['data_fim']>$today)throw new \InvalidArgumentException('Informe um período válido, sem datas futuras.');
        if((int)(new \DateTimeImmutable($f['data_inicio']))->diff(new \DateTimeImmutable($f['data_fim']))->days>=366)throw new \InvalidArgumentException('Restrinja a consulta a até 366 dias.');
        $z=new \DateTimeZone('America/Sao_Paulo');$u=new \DateTimeZone('UTC');$f['inicio_utc']=(new \DateTimeImmutable($f['data_inicio'],$z))->setTimezone($u)->format('Y-m-d H:i:s');$f['fim_utc']=(new \DateTimeImmutable($f['data_fim'],$z))->modify('+1 day')->setTimezone($u)->format('Y-m-d H:i:s');
        $f['usuario_id']=($in['usuario_id']??'')===''?null:DadosInsumo::integer($in['usuario_id'],1,4294967295);
        foreach(['entidade'=>60,'acao'=>60,'resultado'=>7,'modulo'=>3,'entidade_id'=>19,'ordem'=>20,'direcao'=>4] as $k=>$max)$f[$k]=DadosInsumo::text($in,$k,$max);
        if($f['entidade']!==''&&!in_array($f['entidade'],$allowed??AuditoriaApresentacao::entities(),true))throw new \InvalidArgumentException('Entidade não disponível no seu escopo.');
        if($f['modulo']!==''&&!isset(AuditoriaApresentacao::modules()[$f['modulo']]))throw new \InvalidArgumentException('Módulo inválido.');
        if($f['resultado']!==''&&!in_array($f['resultado'],['SUCESSO','NEGADO','FALHA'],true))throw new \InvalidArgumentException('Resultado inválido.');
        if($f['acao']!==''&&!preg_match('/\A[A-Z][A-Z_0-9]{0,59}\z/',$f['acao']))throw new \InvalidArgumentException('Informe um código de ação válido.');
        if($f['entidade_id']!==''&&!preg_match('/\A[0-9]{1,19}\z/',$f['entidade_id']))throw new \InvalidArgumentException('Informe uma referência numérica.');
        $f['ordem']=$f['ordem']?:'data_hora_utc';$f['direcao']=$f['direcao']?:'DESC';if(!in_array($f['ordem'],['id','data_hora_utc'],true)||!in_array($f['direcao'],['ASC','DESC'],true))throw new \InvalidArgumentException('Ordenação inválida.');$f['pagina']=DadosInsumo::integer($in['pagina']??'1',1,1000000);return $f;
    }
    private function project(array $row): array
    {
        $row['entidade_id']=AuditoriaApresentacao::reference($row['entidade_id']);$row['acao_rotulo']=AuditoriaApresentacao::action($row['acao']);if(!preg_match('/\A[A-Z][A-Z_0-9]{0,59}\z/',$row['acao']))$row['acao']='';if(!in_array($row['entidade'],AuditoriaApresentacao::entities(),true))$row['entidade']='Outra operação';return $row;
    }
    public function listing(int $actor,array $input): array
    {
        return $this->atomic($actor,'consultar_trilha_auditoria',function(array $p)use($input):array{$allowed=$this->allowed($p);$f=$this->filters($input,$allowed);$r=new AuditoriaConsultaRepository($this->pdo);$out=$r->page($f,$allowed);$out['rows']=array_map([$this,'project'],$out['rows']);$users=$r->options($allowed);$usersLimited=count($users)>500;if($usersLimited)$users=[];return $out+['filters'=>$f,'users'=>$users,'usersLimited'=>$usersLimited,'restricted'=>$allowed!==null,'entities'=>$allowed??AuditoriaApresentacao::entities(),'canExport'=>AutorizacaoService::allows($p,'exportar_dados')];},'PARAMETROS');
    }
    public function detail(int $actor,int $id): array
    {
        return $this->atomic($actor,'consultar_trilha_auditoria',function(array $p)use($id):array{$row=(new AuditoriaConsultaRepository($this->pdo))->detail($id,$this->allowed($p));if(!$row)throw new \OutOfBoundsException('Evento não encontrado no seu escopo de consulta.');$money=AutorizacaoService::allows($p,'visualizar_valores_monetarios');$before=AuditoriaApresentacao::detail($row['valores_anteriores'],$row['entidade'],$money);$after=AuditoriaApresentacao::detail($row['valores_posteriores'],$row['entidade'],$money);unset($row['valores_anteriores'],$row['valores_posteriores']);return ['event'=>$this->project($row),'before'=>$before,'after'=>$after];},'PARAMETROS');
    }
    public function export(int $actor,array $input,string $format): array
    {
        if(!in_array($format,['CSV','XLSX'],true))throw new \InvalidArgumentException('Formato inválido.');
        return $this->atomic($actor,'consultar_trilha_auditoria',function(array $p)use($actor,$input,$format):array{
            $allowed=$this->allowed($p);if(!AutorizacaoService::allows($p,'exportar_dados'))throw new \DomainException('Exportação de auditoria não autorizada.');$f=$this->filters($input,$allowed);$repo=new AuditoriaConsultaRepository($this->pdo);$out=$repo->page($f,$allowed,true);$money=AutorizacaoService::allows($p,'visualizar_valores_monetarios');
            $rows=[['Registro','Data e hora — Brasília','Responsável','Ação','Entidade','Referência','Resultado','Anterior — campos permitidos','Posterior — campos permitidos']];
            foreach($out['rows'] as $raw){$r=$this->project($raw);$before=AuditoriaApresentacao::detail($raw['valores_anteriores'],$raw['entidade'],$money);$after=AuditoriaApresentacao::detail($raw['valores_posteriores'],$raw['entidade'],$money);$rows[]=[(string)$r['id'],AuditoriaApresentacao::date($r['data_hora_utc']),$r['responsavel']??'Rotina do sistema',$r['acao_rotulo'],$r['entidade'],$r['entidade_id'],$r['resultado'],json_encode($before['values'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),json_encode($after['values'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)];}
            $limits=require dirname(__DIR__,2).'/config/importacoes.php';$bytes=(new PlanilhaService($limits))->write($format,['Auditoria'=>$rows,'Consulta'=>[['Período',$f['data_inicio'].' a '.$f['data_fim']],['Registros',(string)$out['total']],['Privacidade','Campos privados, textos livres e não reconhecidos omitidos.']]]);if(strlen($bytes)>$limits['max_bytes'])throw new \InvalidArgumentException('Arquivo acima do limite. Restrinja os filtros.');
            $this->audit->domainChanged($actor,0,'AUDITORIA_EXPORTADA','auditoria',null,['formato'=>$format,'total'=>$out['total'],'filtros'=>array_intersect_key($f,array_flip(['data_inicio','data_fim','entidade','acao','resultado','usuario_id','modulo','entidade_id']))],gmdate('Y-m-d H:i:s'));return ['bytes'=>$bytes,'total'=>$out['total']];
        },'PARAMETROS');
    }
}
