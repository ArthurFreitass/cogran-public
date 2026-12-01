<?php
declare(strict_types=1);
namespace Cogran\Services;
use PDO;
use Cogran\Repositories\MotivoHomologacaoRepository;

final class MotivoHomologacaoService
{
    public const NOME='Saída para homologação';
    public const CONFIRMACAO='CADASTRAR SAIDA PARA HOMOLOGACAO';
    public function __construct(private PDO $pdo,private string $rf='RF017') {self::perfil($rf);}
    public static function perfil(string $rf): array
    {
        $profiles=[
            'RF017'=>['nome'=>self::NOME,'tipo'=>'SAIDA','confirmacao'=>self::CONFIRMACAO],
            'RF018'=>['nome'=>'Perda para homologação','tipo'=>'PERDA','confirmacao'=>'CADASTRAR PERDA PARA HOMOLOGACAO'],
        ];
        if(!isset($profiles[$rf])) throw new \DomainException('Perfil de homologação não autorizado.');
        return $profiles[$rf];
    }
    private function normalizar(string $s): string
    {
        $s=mb_strtolower(trim(preg_replace('/\s+/u',' ',$s)),'UTF-8');
        return strtr($s,['á'=>'a','à'=>'a','â'=>'a','ã'=>'a','ä'=>'a','é'=>'e','ê'=>'e','í'=>'i','ó'=>'o','ô'=>'o','õ'=>'o','ú'=>'u','ü'=>'u','ç'=>'c']);
    }
    public function conferir(bool $lock=false): array
    {
        if(PHP_SAPI!=='cli') throw new \DomainException('Somente CLI.');
        $profile=self::perfil($this->rf);
        $repo=new MotivoHomologacaoRepository($this->pdo);$tipo=$repo->tipo($lock,$profile['tipo']);
        if(!$tipo || !(int)$tipo['ativo'] || $tipo['efeito_saldo']!=='NEGATIVO') throw new \DomainException('Tipo '.$profile['tipo'].' ativo com efeito NEGATIVO não encontrado.');
        $equivalentes=[];
        foreach($repo->motivos((int)$tipo['id'],$lock) as $row) if($this->normalizar($row['nome'])===$this->normalizar($profile['nome'])) $equivalentes[]=$row;
        if(count($equivalentes)>1) throw new \DomainException('Há equivalentes múltiplos; revisar o catálogo sem alterar registros.');
        $existente=$equivalentes[0]??null;
        if($existente && !(int)$existente['ativo']) throw new \DomainException('Motivo equivalente inativo: reativação não autorizada.');
        return ['tipo'=>$tipo,'existente'=>$existente];
    }
    public function cadastrar(string $ambiente,string $confirmacao): array
    {
        $profile=self::perfil($this->rf);
        if(PHP_SAPI!=='cli' || $ambiente!=='B' || $confirmacao!==$profile['confirmacao']) throw new \DomainException('Confirmação explícita do Ambiente B e do cadastro necessária.');
        if($this->pdo->inTransaction()) throw new \RuntimeException('Transação externa recusada.');
        $this->pdo->beginTransaction();
        try {
            // Serializa execuções do mesmo perfil pelo tipo pai antes de inserir filhos.
            $state=$this->conferir(true);
            if($state['existente']) {$this->pdo->commit();return ['id'=>(int)$state['existente']['id'],'criado'=>false];}
            $repo=new MotivoHomologacaoRepository($this->pdo);
            $id=$repo->inserir((int)$state['tipo']['id'],$profile['nome']);
            $repo->auditar($id,(int)$state['tipo']['id'],$profile['nome'],$this->rf);
            $this->pdo->commit(); return ['id'=>$id,'criado'=>true];
        } catch(\Throwable $e) {if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
