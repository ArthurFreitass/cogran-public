<?php
// Metadados exclusivamente de apresentação; filtros e autorizações são validados pelo Service.
$today=\Cogran\Services\DadosConsumo::today();
$defaultStart=(new DateTimeImmutable($today))->modify('-29 days')->format('Y-m-d');
$choices=[
 'categoria_id'=>['Categoria',array_column($categories,'nome','id')],
 'insumo_id'=>['Insumo',array_column(array_map(static fn($i)=>['id'=>$i['id'],'label'=>$i['codigo'].' · '.$i['nome']],$items),'label','id')],
 'usuario_id'=>['Responsável',array_column($users,'nome','id')],
 'lote_producao_id'=>['Lote',array_column($lots,'identificacao','id')],
 'tipo'=>['Tipo de movimentação',['ENTRADA'=>'Entrada','SAIDA'=>'Saída','PERDA'=>'Perda','DEVOLUCAO'=>'Devolução','AJUSTE'=>'Ajuste','CONSUMO'=>'Consumo']],
 'origem'=>['Origem',['MANUAL'=>'Manual','IMPORTACAO'=>'Importação','CALCULO'=>'Cálculo','AJUSTE'=>'Ajuste']],
 'ativo'=>['Situação do cadastro',['1'=>'Ativo','0'=>'Inativo']],
 'nivel'=>['Situação do estoque',['NORMAL'=>'Normal','REPOSICAO'=>'Reposição','CRITICO'=>'Crítico','ZERADO'=>'Ruptura','INDEFINIDO'=>'Indefinido']],
 'tipo_inventario'=>['Tipo de inventário',['QUINZENAL'=>'Quinzenal','EXTRAORDINARIO'=>'Extraordinário']],
 'situacao'=>['Situação',$selected==='INVENTARIOS'?['ABERTO'=>'Aberto','EM_CONTAGEM'=>'Em contagem','ENCERRADO'=>'Encerrado','CANCELADO'=>'Cancelado']:['CONFIRMADA'=>'Confirmada','ESTORNADA'=>'Estornada']],
 'detalhe'=>['Detalhamento',['ITENS'=>'Itens e divergências','CONTAGENS'=>'Todas as versões de contagens','AJUSTES'=>'Solicitações e decisões de ajuste']],
 'tolerancia'=>['Tolerância',['SEM_DIVERGENCIA'=>'Sem divergência','DENTRO'=>'Dentro','FORA'=>'Fora','NAO_CONTADO'=>'Não contado']],
 'tratamento'=>['Tratamento',['EM_TRATAMENTO'=>'Em tratamento','TRATADA'=>'Tratada','PENDENTE'=>'Pendente']],
 'fonte'=>['Fonte do consumo efetivo',['INFORMADO_DIRETO'=>'Informado diretamente','APURADO_INVENTARIO'=>'Apurado por inventários']],
 'entidade'=>['Entidade do histórico',$entities],
];
if($selected==='CRITICO')$choices['nivel'][1]=array_intersect_key($choices['nivel'][1],array_flip(['REPOSICAO','CRITICO','ZERADO']));
$filterLabels=['data_inicio'=>'De','data_fim'=>in_array($selected,['ESTOQUE','CRITICO'],true)?'Data de referência':'Até','inventario_id'=>'Inventário ID'];
foreach($choices as $key=>$choice)$filterLabels[$key]=$choice[0];
$filterDescription=[];foreach($input as $key=>$value){if($value===null||$value===''||!isset($filterLabels[$key]))continue;$filterDescription[]=$filterLabels[$key].': '.($choices[$key][1][$value]??\Cogran\Services\RelatorioApresentacao::cell($key,$value));}
?>
