-- COGRAN - Seeds técnicos para uma instalação nova, sem dados operacionais.
-- Importar APOS schema.sql. Nao contem usuarios, senhas ou dados reais da COGRAN.
USE cogran;

INSERT INTO tipo_movimentacao (codigo, nome, efeito_saldo, ativo) VALUES
('ENTRADA','Entrada','POSITIVO',1),
('CONSUMO','Consumo','NEGATIVO',1),
('SAIDA','Saida','NEGATIVO',1),
('PERDA','Perda','NEGATIVO',1),
('DEVOLUCAO','Devolucao','POSITIVO',1),
('AJUSTE','Ajuste','VARIAVEL',1);

INSERT INTO motivo_movimentacao (tipo_movimentacao_id, nome, ativo)
SELECT id, 'Saldo inicial', 1 FROM tipo_movimentacao WHERE codigo = 'ENTRADA';

INSERT INTO modelo_consumo (codigo, nome, descricao, ativo) VALUES
('A','Por quantidade produzida','Consumo estimado = quantidade produzida x fator',1),
('B','Por peso total','Consumo estimado = peso total processado x fator',1),
('C','Faixas de peso medio','Fator conforme faixa de peso medio',1),
('D','Quantidade fixa','Quantidade fixa por lote, dia ou evento',1);

-- Causas e motivos operacionais devem ser definidos pelo responsável local.

INSERT INTO cargo (nome,descricao,ativo) VALUES
('Administrador','Administracao do sistema',1),
('Gestor de PCP','Planejamento e controle da producao',1),
('Operador de Estoque','Movimentacoes e contagens',1),
('Supervisor de Producao','Registros de producao e consumo',1),
('Visualizador/Auditor','Consultas e auditoria',1);

-- A matriz de perfis do ERS tem 26 linhas ampliadas.
-- + consultar_insumos: codigo especifico necessario para distinguir consulta de alteracao.
-- ADICAO DE IMPLEMENTACAO: submeter a validacao do PCP (D09).
INSERT INTO permissao (codigo,descricao) VALUES
('gerenciar_usuarios','Administrar usuarios'),
('gerenciar_cargos_permissoes','Administrar cargos e permissoes'),
('gerenciar_insumos','Cadastrar, editar e desativar insumos'),
('consultar_insumos','Consultar insumos'),
('gerenciar_categorias_unidades','Gerenciar categorias e unidades'),
('configurar_reposicao','Configurar parametros de reposicao'),
('registrar_entradas','Registrar entradas de estoque'),
('registrar_saidas','Registrar saidas de estoque'),
('registrar_perdas','Registrar perdas de estoque'),
('registrar_devolucoes','Registrar devolucoes de estoque'),
('estornar_movimentacao','Estornar movimentacoes'),
('realizar_inventario','Criar inventarios e registrar contagens'),
('encerrar_inventario','Encerrar inventarios e apurar divergencias'),
('consultar_divergencias','Consultar divergencias de inventario'),
('solicitar_ajuste','Solicitar ajuste de estoque'),
('aprovar_ajuste','Aprovar e rejeitar ajustes'),
('registrar_producao','Informar producao por lote'),
('confirmar_producao','Confirmar registro de producao'),
('configurar_parametros_consumo','Versionar parametros de consumo'),
('consultar_consumo','Consultar consumo estimado e efetivo'),
('importar_arquivos','Importar arquivos CSV/XLSX'),
('exportar_dados','Exportar dados e relatorios'),
('visualizar_dashboard','Visualizar dashboard'),
('visualizar_relatorios','Visualizar relatorios'),
('visualizar_valores_monetarios','Visualizar custos e valores monetarios'),
('consultar_historico_movimentacoes','Consultar historico de movimentacoes'),
('consultar_trilha_auditoria','Consultar trilha de auditoria');

-- Administrador: matriz integral. O sistema NAO concede automaticamente
-- permissao de autoaprovar ajuste; a regra deve ser verificada por transacao.
INSERT INTO cargo_permissao (cargo_id, permissao_id, escopo)
SELECT c.id, p.id, NULL FROM cargo c CROSS JOIN permissao p
WHERE c.nome = 'Administrador';

-- Gestor de PCP: tudo exceto administracao de usuarios e cargos.
INSERT INTO cargo_permissao (cargo_id, permissao_id, escopo)
SELECT c.id, p.id,
 CASE WHEN p.codigo = 'consultar_trilha_auditoria' THEN 'PARAMETROS' ELSE NULL END
FROM cargo c CROSS JOIN permissao p
WHERE c.nome = 'Gestor de PCP'
  AND p.codigo NOT IN ('gerenciar_usuarios','gerenciar_cargos_permissoes');

-- Operador: painel reduzido, historico das proprias movimentacoes.
INSERT INTO cargo_permissao (cargo_id, permissao_id, escopo)
SELECT c.id, p.id,
 CASE p.codigo
  WHEN 'visualizar_dashboard' THEN 'REDUZIDO'
  WHEN 'consultar_historico_movimentacoes' THEN 'PROPRIAS'
  ELSE NULL END
FROM cargo c CROSS JOIN permissao p
WHERE c.nome = 'Operador de Estoque'
 AND p.codigo IN ('consultar_insumos','registrar_entradas','registrar_saidas',
 'registrar_perdas','registrar_devolucoes','realizar_inventario',
 'consultar_divergencias','solicitar_ajuste','visualizar_dashboard',
 'consultar_historico_movimentacoes');

-- Supervisor: consultas restritas aos dados de consumo/producao.
INSERT INTO cargo_permissao (cargo_id, permissao_id, escopo)
SELECT c.id, p.id,
 CASE WHEN p.codigo IN ('consultar_divergencias','consultar_consumo',
  'exportar_dados','visualizar_dashboard','visualizar_relatorios')
  THEN 'CONSUMO' ELSE NULL END
FROM cargo c CROSS JOIN permissao p
WHERE c.nome = 'Supervisor de Producao'
 AND p.codigo IN ('consultar_insumos','consultar_divergencias',
 'registrar_producao','consultar_consumo','exportar_dados',
 'visualizar_dashboard','visualizar_relatorios');

-- Auditor somente leitura. Exportacao continua limitada ao que pode consultar.
INSERT INTO cargo_permissao (cargo_id, permissao_id, escopo)
SELECT c.id, p.id, NULL
FROM cargo c CROSS JOIN permissao p
WHERE c.nome = 'Visualizador/Auditor'
 AND p.codigo IN ('consultar_insumos','consultar_divergencias','consultar_consumo',
 'exportar_dados','visualizar_dashboard','visualizar_relatorios',
 'visualizar_valores_monetarios','consultar_historico_movimentacoes',
 'consultar_trilha_auditoria');

-- Parâmetros globais exigem autoria e devem ser configurados após criar o Administrador.
-- Não define prazos industriais, fatores de consumo ou políticas aprovadas pela empresa.
