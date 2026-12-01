<?php
require __DIR__.'/../layouts/cabecalho.php';
$local=static fn(string $d):string=>(new \DateTimeImmutable($d,new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('America/Sao_Paulo'))->format('d/m/Y H:i:s');
$labels=['ENTRADA'=>'Entrada','SAIDA'=>'Saída','PERDA'=>'Perda','DEVOLUCAO'=>'Devolução','CONSUMO'=>'Consumo','AJUSTE'=>'Ajuste','MANUAL'=>'Manual','CALCULO'=>'Cálculo','IMPORTACAO'=>'Importação','CONFIRMADA'=>'Confirmada','ESTORNADA'=>'Estornada'];
$typeIcons=['ENTRADA'=>'entry','SAIDA'=>'outbound','PERDA'=>'loss','DEVOLUCAO'=>'return','CONSUMO'=>'consume','AJUSTE'=>'settings'];
?>
<div class="page-heading m3-heading"><div class="m3-heading-body"><span class="m3-heading-icon"><?= \Cogran\Core\View::icon('history') ?></span><div><h1>Histórico de movimentações</h1><p>Ocorrências e períodos em Brasília; saldos preservados no instante do registro.</p></div></div></div>
<section class="card user-form-card m2-form m3-card m3-filters" aria-labelledby="m3-filtros-titulo">
  <div class="card-heading"><h2 id="m3-filtros-titulo">Filtros da consulta</h2><p>Combine os filtros para localizar os lançamentos. Deixe em branco para consultar todos os registros do seu escopo.</p></div>
  <form method="get" action="<?= $e($basePath) ?>/movimentacoes/historico">
    <div class="m3-filter-grid">
      <?php foreach(['insumo_id'=>'Insumo (ID)','categoria_id'=>'Categoria (ID)','usuario_id'=>'Operador (ID)','data_inicio'=>'Data inicial','data_fim'=>'Data final','documento'=>'Documento'] as $field=>$label): ?>
      <div class="field">
        <label for="<?= $e($field) ?>"><?= $e($label) ?></label>
        <input id="<?= $e($field) ?>" name="<?= $e($field) ?>" type="<?= str_starts_with($field,'data_')?'date':'text' ?>" value="<?= $e($field==='usuario_id'&&$onlyActor!==null?(string)$onlyActor:(is_string($input[$field]??null)?$input[$field]:'')) ?>" <?= $field==='usuario_id'&&$onlyActor!==null?'readonly aria-describedby="m3-escopo-ajuda"':'' ?>>
        <?php if($field==='usuario_id'&&$onlyActor!==null): ?><small id="m3-escopo-ajuda">A consulta está limitada às suas movimentações.</small><?php endif; ?>
      </div>
      <?php endforeach; ?>
      <?php foreach(['tipo'=>['ENTRADA','SAIDA','PERDA','DEVOLUCAO','CONSUMO','AJUSTE'],'origem'=>['MANUAL','CALCULO','IMPORTACAO','AJUSTE'],'situacao'=>['CONFIRMADA','ESTORNADA']] as $field=>$choices): ?>
      <div class="field"><label for="<?= $e($field) ?>"><?= $e(['tipo'=>'Tipo','origem'=>'Origem do registro','situacao'=>'Situação'][$field]) ?></label>
        <select id="<?= $e($field) ?>" name="<?= $e($field) ?>"><option value="">Todos</option><?php foreach($choices as $choice): ?><option value="<?= $e($choice) ?>" <?= $filters[$field]===$choice?'selected':'' ?>><?= $e($labels[$choice]??$choice) ?></option><?php endforeach; ?></select>
      </div>
      <?php endforeach; ?>
    </div>
    <div class="m3-actions"><button class="button primary" type="submit"><?= \Cogran\Core\View::icon('search') ?>Consultar histórico</button><a class="button secondary" href="<?= $e($basePath) ?>/movimentacoes/historico">Limpar filtros</a></div>
  </form>
</section>
<section class="card users-card m3-results" aria-labelledby="m3-resultados-titulo">
  <div class="card-heading"><h2 id="m3-resultados-titulo"><?= (int)$total ?> registro(s)</h2><p>Originais estornados e compensações permanecem no livro. Um filtro não redefine o saldo do estoque.</p></div>
  <?php if(!$items): ?>
  <div class="empty-state m3-empty" role="status"><?= \Cogran\Core\View::icon('history') ?><h3>Nenhuma movimentação encontrada.</h3><p>Revise os filtros para consultar outros registros disponíveis no seu escopo.</p><a class="button secondary" href="<?= $e($basePath) ?>/movimentacoes/historico">Limpar filtros</a></div>
  <?php else: ?>
  <p class="m3-table-hint" id="m3-tabela-ajuda"><?= \Cogran\Core\View::icon('horizontal-scroll') ?>A tabela pode ser rolada horizontalmente. Use a barra de rolagem ou as setas do teclado.</p>
  <div class="table-wrap" tabindex="0" role="region" aria-labelledby="m3-resultados-titulo" aria-describedby="m3-tabela-ajuda">
    <table><caption class="sr-only">Movimentações conforme os filtros, com quantidade e saldos do lançamento.</caption>
      <thead><tr><th scope="col">ID / insumo</th><th scope="col">Tipo / situação</th><th scope="col">Ocorrência</th><th scope="col" class="m3-numeric">Quantidade</th><th scope="col" class="m3-numeric">Antes → depois</th><th scope="col">Operador</th><th scope="col">Documento</th><?php if($money): ?><th scope="col" class="m3-numeric">Custo informativo</th><?php endif; ?><th scope="col">Ação</th></tr></thead>
      <tbody>
      <?php foreach($items as $r): ?><?php $date=$local($r['data_hora_ocorrencia']); ?>
      <tr>
        <td>#<?= (int)$r['id'] ?><br><?= $e($r['codigo']) ?></td>
        <td><span class="m3-type"><?= \Cogran\Core\View::icon((int)$r['eh_estorno']?'undo':($typeIcons[$r['tipo']]??'box')) ?><?= $e($labels[$r['tipo']]??$r['tipo']) ?><?= (int)$r['eh_estorno']?' / Estorno':'' ?></span><span class="m3-status"><?= $e($labels[$r['situacao']]??$r['situacao']) ?></span></td>
        <td class="m3-time"><time datetime="<?= $e(str_replace(' ','T',$r['data_hora_ocorrencia']).'Z') ?>"><?= $e(substr($date,0,10)) ?><small><?= $e(substr($date,11)) ?></small></time></td>
        <td class="m3-numeric"><?= $e(($r['sinal']>0?'+':'−').$r['quantidade'].' '.$r['sigla']) ?></td>
        <td class="m3-numeric"><?= $e($r['saldo_anterior'].' → '.$r['saldo_posterior']) ?></td>
        <td><?= (int)$r['usuario_id'] ?></td>
        <td class="m3-document"><?= $e($r['documento_referencia']??'Não informado') ?></td>
        <?php if($money): ?><td class="m3-numeric"><?= $e($r['custo_unitario']??'Não informado') ?></td><?php endif; ?>
        <td><a class="m3-table-action" href="<?= $e($basePath) ?>/movimentacoes/historico/detalhes?id=<?= (int)$r['id'] ?>" aria-label="Detalhes da movimentação <?= (int)$r['id'] ?>">Detalhes<?= \Cogran\Core\View::icon('chevron-right') ?></a></td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
  <nav class="user-pagination m3-pagination" aria-label="Paginação">
    <span>Página <?= (int)$page ?> de <?= (int)$pages ?></span><div>
    <?php $query=array_filter($input,static fn($v,$k)=>is_string($v)&&in_array($k,['insumo_id','categoria_id','usuario_id','tipo','origem','situacao','data_inicio','data_fim','documento'],true),ARRAY_FILTER_USE_BOTH);foreach(['Anterior'=>$page-1,'Próxima'=>$page+1] as $label=>$number): ?>
    <?php if($number>=1&&$number<=$pages): ?><a class="button secondary" href="<?= $e($basePath.'/movimentacoes/historico?'.http_build_query($query+['pagina'=>(string)$number])) ?>"><?= \Cogran\Core\View::icon($label==='Anterior'?'chevron-left':'chevron-right') ?><?= $e($label) ?></a><?php endif; ?>
    <?php endforeach; ?>
    </div>
  </nav>
</section>
<?php $sourceExport='MOVIMENTACOES';$filtersExport=$_GET;require __DIR__.'/../components/exportar-consulta.php';require __DIR__.'/../layouts/rodape.php'; ?>
