<?php
declare(strict_types=1);
require_once __DIR__.'/memoria_m8.php';
function memoriaM9(): array
{
    [$p,$password,$policy]=memoriaM8();$now=gmdate('Y-m-d H:i:s');
    $p->exec('ALTER TABLE sessao ADD COLUMN inatividade_segundos_inicio INTEGER CHECK(inatividade_segundos_inicio IS NULL OR inatividade_segundos_inicio BETWEEN 60 AND 43200)');
    $p->exec("INSERT INTO parametro_global(chave,valor,vigencia_inicio,motivo,usuario_id) VALUES('dias_seguranca','9','2025-01-01 00:00:00','Configuração exclusivamente sintética M9',1)");
    $p->prepare("UPDATE parametro_global SET motivo=? WHERE chave='dias_seguranca'")->execute(['Exemplo sintético <script>window.__m9_xss=1</script>']);
    $q=$p->prepare("INSERT INTO auditoria(data_hora_utc,usuario_id,acao,entidade,entidade_id,resultado,valores_anteriores,valores_posteriores,origem) VALUES(?,1,?,?,?,?,?,?,'CLI')");
    for($i=1;$i<=80;$i++)$q->execute([$now,$i%3===0?'MOVIMENTO_TESTE':'PARAMETRO_TESTE',$i%3===0?'movimentacao':'parametro_consumo',(string)$i,['SUCESSO','NEGADO','FALHA'][$i%3],json_encode(['versao'=>1,'quantidade'=>'12.5000','token'=>'segredo-sintetico-m9']),json_encode(['versao'=>2,'quantidade'=>'10.0000','senha_hash'=>'hash-sintetico-m9','observacao'=>'Texto livre privado sintético'])]);
    return [$p,$password,$policy];
}
