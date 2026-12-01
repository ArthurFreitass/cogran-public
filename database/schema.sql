-- COGRAN - Esquema consolidado M1-M9, primeira distribuicao publica.
-- MariaDB 10.4.32 / InnoDB / utf8mb4_unicode_ci.
-- Executar somente em banco NOVO e VAZIO, selecionado pelo instalador.
-- Sem dados, alteracoes incrementais, desativacao de FKs ou DEFINER fixo.
-- Cadastros tecnicos separados em seeds.sql; nunca reaplicar em banco existente.

CREATE TABLE `cargo` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `nome` varchar(60) NOT NULL,
  `descricao` varchar(255) DEFAULT NULL,
  `ativo` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nome` (`nome`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `permissao` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `codigo` varchar(80) NOT NULL,
  `descricao` varchar(255) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `codigo` (`codigo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cargo_permissao` (
  `cargo_id` int(10) unsigned NOT NULL,
  `permissao_id` int(10) unsigned NOT NULL,
  `escopo` enum('PROPRIAS','CONSUMO','REDUZIDO','PARAMETROS') DEFAULT NULL,
  PRIMARY KEY (`cargo_id`,`permissao_id`),
  KEY `fk_cp_permissao` (`permissao_id`),
  CONSTRAINT `fk_cp_cargo` FOREIGN KEY (`cargo_id`) REFERENCES `cargo` (`id`),
  CONSTRAINT `fk_cp_permissao` FOREIGN KEY (`permissao_id`) REFERENCES `permissao` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `usuario` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `nome` varchar(120) NOT NULL,
  `login` varchar(60) NOT NULL,
  `email` varchar(150) DEFAULT NULL,
  `matricula` varchar(30) DEFAULT NULL,
  `senha_hash` varchar(255) NOT NULL,
  `cargo_id` int(10) unsigned NOT NULL,
  `ativo` tinyint(1) NOT NULL DEFAULT 1,
  `motivo_desativacao` varchar(255) DEFAULT NULL,
  `troca_senha_obrigatoria` tinyint(1) NOT NULL DEFAULT 1,
  `tentativas_falhas` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `bloqueado_ate` datetime DEFAULT NULL,
  `criado_em` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `login` (`login`),
  KEY `fk_usuario_cargo` (`cargo_id`),
  CONSTRAINT `fk_usuario_cargo` FOREIGN KEY (`cargo_id`) REFERENCES `cargo` (`id`),
  CONSTRAINT `ck_usuario_inativo` CHECK (`ativo` = 1 or `motivo_desativacao` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `senha_historico` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `usuario_id` int(10) unsigned NOT NULL,
  `senha_hash` varchar(255) NOT NULL,
  `criado_em` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_senhah_usuario` (`usuario_id`),
  CONSTRAINT `fk_senhah_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuario` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `sessao` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `token_hash` char(64) NOT NULL,
  `usuario_id` int(10) unsigned NOT NULL,
  `iniciada_em` datetime NOT NULL,
  `ultima_atividade_em` datetime NOT NULL,
  `expira_em` datetime NOT NULL,
  `encerrada_em` datetime DEFAULT NULL,
  `motivo_encerramento` enum('LOGOUT','INATIVIDADE','DURACAO_MAXIMA','CONTA_DESATIVADA','SENHA_ALTERADA') DEFAULT NULL,
  `inatividade_segundos_inicio` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `token_hash` (`token_hash`),
  KEY `idx_sessao_usuario_encerrada` (`usuario_id`,`encerrada_em`),
  CONSTRAINT `fk_sessao_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuario` (`id`),
  CONSTRAINT `ck_sessao_expiracao` CHECK (`expira_em` >= `iniciada_em`),
  CONSTRAINT `ck_m9_sessao_inatividade_inicio` CHECK (`inatividade_segundos_inicio` is null or `inatividade_segundos_inicio` between 60 and 43200)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `categoria` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `nome` varchar(80) NOT NULL,
  `descricao` varchar(255) DEFAULT NULL,
  `ativo` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nome` (`nome`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `unidade_medida` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `sigla` varchar(10) NOT NULL,
  `nome` varchar(60) NOT NULL,
  `casas_decimais` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `ativo` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sigla` (`sigla`),
  CONSTRAINT `ck_unidade_casas` CHECK (`casas_decimais` between 0 and 4)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `insumo` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `codigo` varchar(30) NOT NULL,
  `nome` varchar(150) NOT NULL,
  `descricao` varchar(500) DEFAULT NULL,
  `categoria_id` int(10) unsigned NOT NULL,
  `unidade_medida_id` int(10) unsigned NOT NULL,
  `ativo` tinyint(1) NOT NULL DEFAULT 1,
  `motivo_desativacao` varchar(255) DEFAULT NULL,
  `criado_em` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `codigo` (`codigo`),
  KEY `fk_insumo_categoria` (`categoria_id`),
  KEY `fk_insumo_unidade` (`unidade_medida_id`),
  CONSTRAINT `fk_insumo_categoria` FOREIGN KEY (`categoria_id`) REFERENCES `categoria` (`id`),
  CONSTRAINT `fk_insumo_unidade` FOREIGN KEY (`unidade_medida_id`) REFERENCES `unidade_medida` (`id`),
  CONSTRAINT `ck_insumo_inativo` CHECK (`ativo` = 1 or `motivo_desativacao` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `insumo_custo` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `insumo_id` int(10) unsigned NOT NULL,
  `custo_unitario` decimal(15,4) NOT NULL,
  `vigencia_inicio` date NOT NULL,
  `vigencia_fim` date DEFAULT NULL,
  `usuario_id` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_insumo_custo_vigencia` (`insumo_id`,`vigencia_inicio`),
  UNIQUE KEY `uk_m4_custo_insumo` (`id`,`insumo_id`),
  KEY `fk_custo_usuario` (`usuario_id`),
  CONSTRAINT `fk_custo_insumo` FOREIGN KEY (`insumo_id`) REFERENCES `insumo` (`id`),
  CONSTRAINT `fk_custo_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuario` (`id`),
  CONSTRAINT `ck_custo_valor` CHECK (`custo_unitario` >= 0),
  CONSTRAINT `ck_custo_vigencia` CHECK (`vigencia_fim` is null or `vigencia_fim` >= `vigencia_inicio`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `insumo_parametro_reposicao` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `insumo_id` int(10) unsigned NOT NULL,
  `estoque_minimo` decimal(15,4) DEFAULT NULL,
  `dias_seguranca` smallint(5) unsigned DEFAULT NULL,
  `prazo_reposicao_dias` smallint(5) unsigned DEFAULT NULL,
  `janela_analise_dias` smallint(5) unsigned DEFAULT NULL,
  `vigencia_inicio` date NOT NULL,
  `vigencia_fim` date DEFAULT NULL,
  `usuario_id` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_reposicao_vigencia` (`insumo_id`,`vigencia_inicio`),
  KEY `fk_reposicao_usuario` (`usuario_id`),
  CONSTRAINT `fk_reposicao_insumo` FOREIGN KEY (`insumo_id`) REFERENCES `insumo` (`id`),
  CONSTRAINT `fk_reposicao_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuario` (`id`),
  CONSTRAINT `ck_reposicao_minimo` CHECK (`estoque_minimo` is null or `estoque_minimo` >= 0),
  CONSTRAINT `ck_reposicao_prazo` CHECK (`prazo_reposicao_dias` is null or `prazo_reposicao_dias` > 0),
  CONSTRAINT `ck_reposicao_janela` CHECK (`janela_analise_dias` is null or `janela_analise_dias` > 0),
  CONSTRAINT `ck_reposicao_vigencia` CHECK (`vigencia_fim` is null or `vigencia_fim` >= `vigencia_inicio`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `tipo_movimentacao` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `codigo` varchar(30) NOT NULL,
  `nome` varchar(60) NOT NULL,
  `efeito_saldo` enum('POSITIVO','NEGATIVO','VARIAVEL') NOT NULL,
  `ativo` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `codigo` (`codigo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `motivo_movimentacao` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `tipo_movimentacao_id` int(10) unsigned NOT NULL,
  `nome` varchar(80) NOT NULL,
  `ativo` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_motivo_por_tipo` (`tipo_movimentacao_id`,`nome`),
  CONSTRAINT `fk_motivo_tipo` FOREIGN KEY (`tipo_movimentacao_id`) REFERENCES `tipo_movimentacao` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `importacao` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `tipo` enum('MOVIMENTACAO','CONTAGEM','CONSUMO_EFETIVO') NOT NULL,
  `formato` enum('CSV','XLSX') NOT NULL,
  `nome_arquivo` varchar(255) NOT NULL,
  `hash_arquivo` char(64) NOT NULL,
  `versao_modelo` varchar(20) NOT NULL,
  `modo` enum('ATOMICO','PARCIAL') NOT NULL DEFAULT 'ATOMICO',
  `situacao` enum('CONFIRMADA','CANCELADA','FALHA','REVERTIDA') NOT NULL,
  `total_lidas` int(10) unsigned NOT NULL DEFAULT 0,
  `total_aceitas` int(10) unsigned NOT NULL DEFAULT 0,
  `total_rejeitadas` int(10) unsigned NOT NULL DEFAULT 0,
  `justificativa_reimportacao` text DEFAULT NULL,
  `usuario_id` int(10) unsigned NOT NULL,
  `data_hora` datetime NOT NULL,
  `chave_operacao` char(64) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_importacao_operacao` (`chave_operacao`),
  KEY `fk_importacao_usuario` (`usuario_id`),
  KEY `idx_importacao_hash` (`hash_arquivo`),
  CONSTRAINT `fk_importacao_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuario` (`id`),
  CONSTRAINT `ck_importacao_totais` CHECK (`total_lidas` = `total_aceitas` + `total_rejeitadas`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `importacao_erro` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `importacao_id` int(10) unsigned NOT NULL,
  `numero_linha` int(10) unsigned NOT NULL,
  `coluna` varchar(60) DEFAULT NULL,
  `motivo` varchar(255) NOT NULL,
  `severidade` enum('ERRO','AVISO') NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_imperro_importacao` (`importacao_id`),
  CONSTRAINT `fk_imperro_importacao` FOREIGN KEY (`importacao_id`) REFERENCES `importacao` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `inventario` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `tipo` enum('QUINZENAL','EXTRAORDINARIO') NOT NULL,
  `situacao` enum('ABERTO','EM_CONTAGEM','ENCERRADO','CANCELADO') NOT NULL DEFAULT 'ABERTO',
  `escopo_tipo` enum('TODOS','CATEGORIA','LISTA') NOT NULL,
  `categoria_id` int(10) unsigned DEFAULT NULL,
  `data_hora_corte` datetime NOT NULL,
  `motivo` text DEFAULT NULL,
  `criado_por_id` int(10) unsigned NOT NULL,
  `criado_em` datetime NOT NULL,
  `concluido_por_id` int(10) unsigned DEFAULT NULL,
  `concluido_em` datetime DEFAULT NULL,
  `chave_abertura` char(64) DEFAULT NULL,
  `assinatura_abertura` char(64) DEFAULT NULL,
  `politica_snapshot` longtext DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_inventario_abertura` (`chave_abertura`),
  KEY `fk_inventario_categoria` (`categoria_id`),
  KEY `fk_inventario_criador` (`criado_por_id`),
  KEY `fk_inventario_concluidor` (`concluido_por_id`),
  CONSTRAINT `fk_inventario_categoria` FOREIGN KEY (`categoria_id`) REFERENCES `categoria` (`id`),
  CONSTRAINT `fk_inventario_concluidor` FOREIGN KEY (`concluido_por_id`) REFERENCES `usuario` (`id`),
  CONSTRAINT `fk_inventario_criador` FOREIGN KEY (`criado_por_id`) REFERENCES `usuario` (`id`),
  CONSTRAINT `ck_inventario_escopo` CHECK (`escopo_tipo` = 'CATEGORIA' and `categoria_id` is not null or `escopo_tipo` <> 'CATEGORIA' and `categoria_id` is null),
  CONSTRAINT `ck_inventario_motivo` CHECK (`tipo` <> 'EXTRAORDINARIO' or `motivo` is not null and char_length(trim(`motivo`)) > 0),
  CONSTRAINT `ck_inventario_conclusao` CHECK (`concluido_por_id` is null and `concluido_em` is null or `concluido_por_id` is not null and `concluido_em` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `inventario_responsavel` (
  `inventario_id` int(10) unsigned NOT NULL,
  `usuario_id` int(10) unsigned NOT NULL,
  PRIMARY KEY (`inventario_id`,`usuario_id`),
  KEY `fk_invresp_usuario` (`usuario_id`),
  CONSTRAINT `fk_invresp_inventario` FOREIGN KEY (`inventario_id`) REFERENCES `inventario` (`id`),
  CONSTRAINT `fk_invresp_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuario` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `inventario_item` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `inventario_id` int(10) unsigned NOT NULL,
  `insumo_id` int(10) unsigned NOT NULL,
  `saldo_virtual_corte` decimal(15,4) NOT NULL,
  `codigo_corte` varchar(30) DEFAULT NULL,
  `nome_corte` varchar(150) DEFAULT NULL,
  `categoria_id_corte` int(10) unsigned DEFAULT NULL,
  `categoria_nome_corte` varchar(80) DEFAULT NULL,
  `unidade_sigla_corte` varchar(10) DEFAULT NULL,
  `casas_decimais_corte` tinyint(3) unsigned DEFAULT NULL,
  `custo_unitario_corte` decimal(15,4) DEFAULT NULL,
  `custo_id_corte` int(10) unsigned DEFAULT NULL,
  `movimento_corte_id` bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_invitem_insumo` (`inventario_id`,`insumo_id`),
  KEY `fk_invitem_insumo` (`insumo_id`),
  KEY `fk_m4_item_custo` (`custo_id_corte`,`insumo_id`),
  CONSTRAINT `fk_invitem_insumo` FOREIGN KEY (`insumo_id`) REFERENCES `insumo` (`id`),
  CONSTRAINT `fk_invitem_inventario` FOREIGN KEY (`inventario_id`) REFERENCES `inventario` (`id`),
  CONSTRAINT `fk_m4_item_custo` FOREIGN KEY (`custo_id_corte`, `insumo_id`) REFERENCES `insumo_custo` (`id`, `insumo_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `contagem_fisica` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `inventario_item_id` int(10) unsigned NOT NULL,
  `versao` smallint(5) unsigned NOT NULL,
  `quantidade` decimal(15,4) NOT NULL,
  `observacao` varchar(255) DEFAULT NULL,
  `contador_id` int(10) unsigned NOT NULL,
  `data_hora_contagem` datetime NOT NULL,
  `importacao_id` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_contagem_versao` (`inventario_item_id`,`versao`),
  UNIQUE KEY `uk_m4_contagem_item` (`id`,`inventario_item_id`),
  KEY `fk_contagem_contador` (`contador_id`),
  KEY `fk_contagem_importacao` (`importacao_id`),
  CONSTRAINT `fk_contagem_contador` FOREIGN KEY (`contador_id`) REFERENCES `usuario` (`id`),
  CONSTRAINT `fk_contagem_importacao` FOREIGN KEY (`importacao_id`) REFERENCES `importacao` (`id`),
  CONSTRAINT `fk_contagem_item` FOREIGN KEY (`inventario_item_id`) REFERENCES `inventario_item` (`id`),
  CONSTRAINT `ck_contagem_quantidade` CHECK (`quantidade` >= 0),
  CONSTRAINT `ck_contagem_versao` CHECK (`versao` >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `causa_divergencia` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `nome` varchar(80) NOT NULL,
  `ativo` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nome` (`nome`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `divergencia` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `inventario_item_id` int(10) unsigned NOT NULL,
  `classificacao_tolerancia` enum('SEM_DIVERGENCIA','DENTRO','FORA','NAO_CONTADO') NOT NULL,
  `situacao_tratamento` enum('EM_TRATAMENTO','TRATADA') DEFAULT NULL,
  `diferenca_quantidade` decimal(15,4) DEFAULT NULL,
  `percentual_divergencia` decimal(21,4) DEFAULT NULL,
  `valor_divergencia` decimal(30,2) DEFAULT NULL,
  `causa_divergencia_id` int(10) unsigned DEFAULT NULL,
  `classificado_por_id` int(10) unsigned DEFAULT NULL,
  `classificado_em` datetime DEFAULT NULL,
  `contagem_referencia_id` int(10) unsigned DEFAULT NULL,
  `percentual_aproximado` tinyint(1) NOT NULL DEFAULT 0,
  `valor_aproximado` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `inventario_item_id` (`inventario_item_id`),
  KEY `fk_divergencia_causa` (`causa_divergencia_id`),
  KEY `fk_divergencia_usuario` (`classificado_por_id`),
  KEY `fk_m4_divergencia_contagem` (`contagem_referencia_id`,`inventario_item_id`),
  CONSTRAINT `fk_divergencia_causa` FOREIGN KEY (`causa_divergencia_id`) REFERENCES `causa_divergencia` (`id`),
  CONSTRAINT `fk_divergencia_item` FOREIGN KEY (`inventario_item_id`) REFERENCES `inventario_item` (`id`),
  CONSTRAINT `fk_divergencia_usuario` FOREIGN KEY (`classificado_por_id`) REFERENCES `usuario` (`id`),
  CONSTRAINT `fk_m4_divergencia_contagem` FOREIGN KEY (`contagem_referencia_id`, `inventario_item_id`) REFERENCES `contagem_fisica` (`id`, `inventario_item_id`),
  CONSTRAINT `ck_divergencia_sem_contagem` CHECK (`classificacao_tolerancia` <> 'NAO_CONTADO' or `diferenca_quantidade` is null and `percentual_divergencia` is null and `valor_divergencia` is null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `solicitacao_ajuste` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `divergencia_id` int(10) unsigned DEFAULT NULL,
  `insumo_id` int(10) unsigned NOT NULL,
  `quantidade_sugerida` decimal(15,4) DEFAULT NULL,
  `quantidade_solicitada` decimal(15,4) NOT NULL,
  `motivo` text NOT NULL,
  `causa_divergencia_id` int(10) unsigned DEFAULT NULL,
  `situacao` enum('PENDENTE','APROVADO','REJEITADO') NOT NULL DEFAULT 'PENDENTE',
  `solicitante_id` int(10) unsigned NOT NULL,
  `data_hora_solicitacao` datetime NOT NULL,
  `aprovador_id` int(10) unsigned DEFAULT NULL,
  `data_hora_decisao` datetime DEFAULT NULL,
  `quantidade_aprovada` decimal(15,4) DEFAULT NULL,
  `motivo_decisao` text DEFAULT NULL,
  `chave_solicitacao` char(64) DEFAULT NULL,
  `assinatura_solicitacao` char(64) DEFAULT NULL,
  `justificativa_quantidade` text DEFAULT NULL,
  `codigo_insumo_solicitado` varchar(30) DEFAULT NULL,
  `nome_insumo_solicitado` varchar(150) DEFAULT NULL,
  `unidade_sigla_solicitada` varchar(10) DEFAULT NULL,
  `casas_decimais_solicitadas` tinyint(3) unsigned DEFAULT NULL,
  `divergencia_pendente_id` int(10) unsigned GENERATED ALWAYS AS (case when `situacao` = 'PENDENTE' then `divergencia_id` else NULL end) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_ajuste_requisicao` (`chave_solicitacao`),
  UNIQUE KEY `uk_ajuste_divergencia_pendente` (`divergencia_pendente_id`),
  KEY `fk_ajuste_divergencia` (`divergencia_id`),
  KEY `fk_ajuste_insumo` (`insumo_id`),
  KEY `fk_ajuste_causa` (`causa_divergencia_id`),
  KEY `fk_ajuste_solicitante` (`solicitante_id`),
  KEY `fk_ajuste_aprovador` (`aprovador_id`),
  CONSTRAINT `fk_ajuste_aprovador` FOREIGN KEY (`aprovador_id`) REFERENCES `usuario` (`id`),
  CONSTRAINT `fk_ajuste_causa` FOREIGN KEY (`causa_divergencia_id`) REFERENCES `causa_divergencia` (`id`),
  CONSTRAINT `fk_ajuste_divergencia` FOREIGN KEY (`divergencia_id`) REFERENCES `divergencia` (`id`),
  CONSTRAINT `fk_ajuste_insumo` FOREIGN KEY (`insumo_id`) REFERENCES `insumo` (`id`),
  CONSTRAINT `fk_ajuste_solicitante` FOREIGN KEY (`solicitante_id`) REFERENCES `usuario` (`id`),
  CONSTRAINT `ck_ajuste_quantidade` CHECK (`quantidade_solicitada` <> 0),
  CONSTRAINT `ck_ajuste_aprovador` CHECK (`aprovador_id` is null or `aprovador_id` <> `solicitante_id`),
  CONSTRAINT `ck_ajuste_pendente` CHECK (`situacao` <> 'PENDENTE' or `aprovador_id` is null and `data_hora_decisao` is null and `quantidade_aprovada` is null),
  CONSTRAINT `ck_ajuste_decidido` CHECK (`situacao` = 'PENDENTE' or `aprovador_id` is not null and `data_hora_decisao` is not null),
  CONSTRAINT `ck_ajuste_rejeitado` CHECK (`situacao` <> 'REJEITADO' or `motivo_decisao` is not null and char_length(trim(`motivo_decisao`)) > 0),
  CONSTRAINT `ck_ajuste_aprovado` CHECK (`situacao` <> 'APROVADO' or `quantidade_aprovada` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `lote_producao` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `identificacao` varchar(40) NOT NULL,
  `criado_em` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `identificacao` (`identificacao`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `registro_producao` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `lote_producao_id` int(10) unsigned NOT NULL,
  `versao` smallint(5) unsigned NOT NULL,
  `situacao` enum('REGISTRADO','CONFIRMADO','SUBSTITUIDO','ANULADO') NOT NULL DEFAULT 'REGISTRADO',
  `data_processamento` date NOT NULL,
  `quantidade_aves` int(10) unsigned NOT NULL,
  `peso_medio` decimal(8,3) NOT NULL,
  `base_peso` enum('VIVO','PROCESSADO') NOT NULL DEFAULT 'VIVO',
  `peso_total` decimal(15,3) DEFAULT NULL,
  `informacoes_adicionais` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`informacoes_adicionais`)),
  `registrado_por_id` int(10) unsigned NOT NULL,
  `registrado_em` datetime NOT NULL,
  `confirmado_por_id` int(10) unsigned DEFAULT NULL,
  `confirmado_em` datetime DEFAULT NULL,
  `justificativa_anulacao` text DEFAULT NULL,
  `registro_anterior_id` int(10) unsigned DEFAULT NULL,
  `motivo_correcao` text DEFAULT NULL,
  `politica_snapshot` longtext DEFAULT NULL,
  `pendencias_calculo` longtext DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_registro_producao_versao` (`lote_producao_id`,`versao`),
  KEY `fk_registro_autor` (`registrado_por_id`),
  KEY `fk_registro_confirma` (`confirmado_por_id`),
  KEY `fk_m5_registro_anterior` (`registro_anterior_id`),
  CONSTRAINT `fk_m5_registro_anterior` FOREIGN KEY (`registro_anterior_id`) REFERENCES `registro_producao` (`id`),
  CONSTRAINT `fk_registro_autor` FOREIGN KEY (`registrado_por_id`) REFERENCES `usuario` (`id`),
  CONSTRAINT `fk_registro_confirma` FOREIGN KEY (`confirmado_por_id`) REFERENCES `usuario` (`id`),
  CONSTRAINT `fk_registro_lote` FOREIGN KEY (`lote_producao_id`) REFERENCES `lote_producao` (`id`),
  CONSTRAINT `ck_registro_quantidade` CHECK (`quantidade_aves` > 0),
  CONSTRAINT `ck_registro_peso` CHECK (`peso_medio` > 0 and (`peso_total` is null or `peso_total` > 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `modelo_consumo` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `codigo` varchar(10) NOT NULL,
  `nome` varchar(80) NOT NULL,
  `descricao` varchar(255) DEFAULT NULL,
  `ativo` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `codigo` (`codigo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `parametro_consumo` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `insumo_id` int(10) unsigned NOT NULL,
  `modelo_consumo_id` int(10) unsigned NOT NULL,
  `fator` decimal(15,6) DEFAULT NULL,
  `unidade_fator` varchar(40) NOT NULL,
  `base_quantidade_fixa` enum('LOTE','DIA','EVENTO') DEFAULT NULL,
  `vigencia_inicio` date NOT NULL,
  `vigencia_fim` date DEFAULT NULL,
  `motivo_alteracao` text NOT NULL,
  `criado_por_id` int(10) unsigned NOT NULL,
  `criado_em` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_paramconsumo_vigencia` (`insumo_id`,`vigencia_inicio`),
  KEY `fk_paramconsumo_modelo` (`modelo_consumo_id`),
  KEY `fk_paramconsumo_autor` (`criado_por_id`),
  CONSTRAINT `fk_paramconsumo_autor` FOREIGN KEY (`criado_por_id`) REFERENCES `usuario` (`id`),
  CONSTRAINT `fk_paramconsumo_insumo` FOREIGN KEY (`insumo_id`) REFERENCES `insumo` (`id`),
  CONSTRAINT `fk_paramconsumo_modelo` FOREIGN KEY (`modelo_consumo_id`) REFERENCES `modelo_consumo` (`id`),
  CONSTRAINT `ck_paramconsumo_fator` CHECK (`fator` is null or `fator` >= 0),
  CONSTRAINT `ck_paramconsumo_vigencia` CHECK (`vigencia_fim` is null or `vigencia_fim` >= `vigencia_inicio`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `parametro_consumo_faixa` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `parametro_consumo_id` int(10) unsigned NOT NULL,
  `peso_medio_min` decimal(8,3) NOT NULL,
  `peso_medio_max` decimal(8,3) DEFAULT NULL,
  `fator` decimal(15,6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_faixa_inicio` (`parametro_consumo_id`,`peso_medio_min`),
  CONSTRAINT `fk_faixa_parametro` FOREIGN KEY (`parametro_consumo_id`) REFERENCES `parametro_consumo` (`id`),
  CONSTRAINT `ck_faixa_min` CHECK (`peso_medio_min` >= 0),
  CONSTRAINT `ck_faixa_max` CHECK (`peso_medio_max` is null or `peso_medio_max` > `peso_medio_min`),
  CONSTRAINT `ck_faixa_fator` CHECK (`fator` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `calculo_consumo` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `registro_producao_id` int(10) unsigned NOT NULL,
  `insumo_id` int(10) unsigned NOT NULL,
  `parametro_consumo_id` int(10) unsigned NOT NULL,
  `versao` smallint(5) unsigned NOT NULL,
  `calculo_anterior_id` int(10) unsigned DEFAULT NULL,
  `resultado` decimal(15,4) NOT NULL,
  `situacao` enum('GERADO','PENDENTE_ANALISE','SUBSTITUIDO') NOT NULL DEFAULT 'GERADO',
  `data_hora_calculo` datetime NOT NULL,
  `fotografia` longtext DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_calculo_versao` (`registro_producao_id`,`insumo_id`,`versao`),
  KEY `fk_calculo_insumo` (`insumo_id`),
  KEY `fk_calculo_anterior` (`calculo_anterior_id`),
  KEY `idx_calculo_parametro` (`parametro_consumo_id`),
  CONSTRAINT `fk_calculo_anterior` FOREIGN KEY (`calculo_anterior_id`) REFERENCES `calculo_consumo` (`id`),
  CONSTRAINT `fk_calculo_insumo` FOREIGN KEY (`insumo_id`) REFERENCES `insumo` (`id`),
  CONSTRAINT `fk_calculo_parametro` FOREIGN KEY (`parametro_consumo_id`) REFERENCES `parametro_consumo` (`id`),
  CONSTRAINT `fk_calculo_registro` FOREIGN KEY (`registro_producao_id`) REFERENCES `registro_producao` (`id`),
  CONSTRAINT `ck_calculo_valor` CHECK (`resultado` >= 0),
  CONSTRAINT `ck_calculo_versao` CHECK (`versao` >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `consumo_efetivo` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `insumo_id` int(10) unsigned NOT NULL,
  `fonte` enum('INFORMADO_DIRETO','APURADO_INVENTARIO') NOT NULL,
  `periodo_inicio` date NOT NULL,
  `periodo_fim` date NOT NULL,
  `lote_producao_id` int(10) unsigned DEFAULT NULL,
  `quantidade` decimal(15,4) NOT NULL,
  `inventario_inicial_id` int(10) unsigned DEFAULT NULL,
  `inventario_final_id` int(10) unsigned DEFAULT NULL,
  `importacao_id` int(10) unsigned DEFAULT NULL,
  `usuario_id` int(10) unsigned NOT NULL,
  `data_hora_registro` datetime NOT NULL,
  `fotografia` longtext DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_efetivo_lote` (`lote_producao_id`),
  KEY `fk_efetivo_inv_inicio` (`inventario_inicial_id`),
  KEY `fk_efetivo_inv_fim` (`inventario_final_id`),
  KEY `fk_efetivo_importacao` (`importacao_id`),
  KEY `fk_efetivo_usuario` (`usuario_id`),
  KEY `idx_efetivo_periodo` (`insumo_id`,`periodo_inicio`,`periodo_fim`),
  CONSTRAINT `fk_efetivo_importacao` FOREIGN KEY (`importacao_id`) REFERENCES `importacao` (`id`),
  CONSTRAINT `fk_efetivo_insumo` FOREIGN KEY (`insumo_id`) REFERENCES `insumo` (`id`),
  CONSTRAINT `fk_efetivo_inv_fim` FOREIGN KEY (`inventario_final_id`) REFERENCES `inventario` (`id`),
  CONSTRAINT `fk_efetivo_inv_inicio` FOREIGN KEY (`inventario_inicial_id`) REFERENCES `inventario` (`id`),
  CONSTRAINT `fk_efetivo_lote` FOREIGN KEY (`lote_producao_id`) REFERENCES `lote_producao` (`id`),
  CONSTRAINT `fk_efetivo_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuario` (`id`),
  CONSTRAINT `ck_consumoefetivo_periodo` CHECK (`periodo_fim` >= `periodo_inicio`),
  CONSTRAINT `ck_consumoefetivo_quantidade` CHECK (`quantidade` >= 0),
  CONSTRAINT `ck_consumoefetivo_inventarios` CHECK (`fonte` <> 'APURADO_INVENTARIO' or `inventario_inicial_id` is not null and `inventario_final_id` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `movimentacao` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `insumo_id` int(10) unsigned NOT NULL,
  `tipo_movimentacao_id` int(10) unsigned NOT NULL,
  `motivo_movimentacao_id` int(10) unsigned DEFAULT NULL,
  `quantidade` decimal(15,4) NOT NULL,
  `sinal` tinyint(4) NOT NULL,
  `data_hora_ocorrencia` datetime NOT NULL,
  `data_hora_registro` datetime NOT NULL,
  `usuario_id` int(10) unsigned NOT NULL,
  `justificativa` text DEFAULT NULL,
  `documento_referencia` varchar(60) DEFAULT NULL,
  `fornecedor` varchar(120) DEFAULT NULL,
  `custo_unitario` decimal(15,4) DEFAULT NULL,
  `origem_registro` enum('MANUAL','IMPORTACAO','CALCULO','AJUSTE') NOT NULL,
  `eh_estorno` tinyint(1) NOT NULL DEFAULT 0,
  `movimentacao_referencia_id` bigint(20) unsigned DEFAULT NULL,
  `situacao` enum('CONFIRMADA','ESTORNADA') NOT NULL DEFAULT 'CONFIRMADA',
  `saldo_anterior` decimal(15,4) NOT NULL,
  `saldo_posterior` decimal(15,4) NOT NULL,
  `importacao_id` int(10) unsigned DEFAULT NULL,
  `calculo_consumo_id` int(10) unsigned DEFAULT NULL,
  `solicitacao_ajuste_id` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `calculo_consumo_id` (`calculo_consumo_id`),
  UNIQUE KEY `solicitacao_ajuste_id` (`solicitacao_ajuste_id`),
  KEY `fk_mov_tipo` (`tipo_movimentacao_id`),
  KEY `fk_mov_motivo` (`motivo_movimentacao_id`),
  KEY `fk_mov_usuario` (`usuario_id`),
  KEY `fk_mov_referencia` (`movimentacao_referencia_id`),
  KEY `fk_mov_importacao` (`importacao_id`),
  KEY `idx_mov_historico` (`insumo_id`,`data_hora_ocorrencia`),
  KEY `idx_mov_ultimo` (`insumo_id`,`id`),
  KEY `idx_mov_doc` (`insumo_id`,`documento_referencia`),
  CONSTRAINT `fk_mov_ajuste` FOREIGN KEY (`solicitacao_ajuste_id`) REFERENCES `solicitacao_ajuste` (`id`),
  CONSTRAINT `fk_mov_calculo` FOREIGN KEY (`calculo_consumo_id`) REFERENCES `calculo_consumo` (`id`),
  CONSTRAINT `fk_mov_importacao` FOREIGN KEY (`importacao_id`) REFERENCES `importacao` (`id`),
  CONSTRAINT `fk_mov_insumo` FOREIGN KEY (`insumo_id`) REFERENCES `insumo` (`id`),
  CONSTRAINT `fk_mov_motivo` FOREIGN KEY (`motivo_movimentacao_id`) REFERENCES `motivo_movimentacao` (`id`),
  CONSTRAINT `fk_mov_referencia` FOREIGN KEY (`movimentacao_referencia_id`) REFERENCES `movimentacao` (`id`),
  CONSTRAINT `fk_mov_tipo` FOREIGN KEY (`tipo_movimentacao_id`) REFERENCES `tipo_movimentacao` (`id`),
  CONSTRAINT `fk_mov_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuario` (`id`),
  CONSTRAINT `ck_mov_quantidade` CHECK (`quantidade` > 0),
  CONSTRAINT `ck_mov_sinal` CHECK (`sinal` in (-1,1)),
  CONSTRAINT `ck_mov_saldo` CHECK (`saldo_posterior` = `saldo_anterior` + `sinal` * `quantidade`),
  CONSTRAINT `ck_mov_data` CHECK (`data_hora_ocorrencia` <= `data_hora_registro`),
  CONSTRAINT `ck_mov_estorno` CHECK (`eh_estorno` = 0 or `movimentacao_referencia_id` is not null),
  CONSTRAINT `ck_mov_origem` CHECK ((`origem_registro` <> 'IMPORTACAO' or `importacao_id` is not null) and (`origem_registro` <> 'CALCULO' or `calculo_consumo_id` is not null))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `alerta` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `tipo` enum('PONTO_PEDIDO','ESTOQUE_CRITICO','RUPTURA','DIVERGENCIA_PENDENTE','AJUSTE_PENDENTE','INVENTARIO_ATRASADO','PARAMETRO_AUSENTE','CONSUMO_PENDENTE_ANALISE','IMPORTACAO_FALHA') NOT NULL,
  `situacao` enum('ATIVO','RECONHECIDO','ENCERRADO') NOT NULL DEFAULT 'ATIVO',
  `data_hora_inicio` datetime NOT NULL,
  `reconhecido_por_id` int(10) unsigned DEFAULT NULL,
  `data_hora_reconhecimento` datetime DEFAULT NULL,
  `data_hora_encerramento` datetime DEFAULT NULL,
  `insumo_id` int(10) unsigned DEFAULT NULL,
  `inventario_id` int(10) unsigned DEFAULT NULL,
  `divergencia_id` int(10) unsigned DEFAULT NULL,
  `solicitacao_ajuste_id` int(10) unsigned DEFAULT NULL,
  `importacao_id` int(10) unsigned DEFAULT NULL,
  `calculo_consumo_id` int(10) unsigned DEFAULT NULL,
  `registro_producao_id` int(10) unsigned DEFAULT NULL,
  `fotografia` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`fotografia`)),
  `chave_ativa` varchar(100) GENERATED ALWAYS AS (case when `situacao` in ('ATIVO','RECONHECIDO') then concat(`tipo`,':',coalesce(concat('I',`insumo_id`),concat('V',`inventario_id`),concat('D',`divergencia_id`),concat('A',`solicitacao_ajuste_id`),concat('F',`importacao_id`),concat('C',`calculo_consumo_id`),concat('P',`registro_producao_id`),'GLOBAL')) else NULL end) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_m7_alerta_ativo` (`chave_ativa`),
  KEY `fk_alerta_usuario` (`reconhecido_por_id`),
  KEY `fk_alerta_insumo` (`insumo_id`),
  KEY `fk_alerta_inventario` (`inventario_id`),
  KEY `fk_alerta_divergencia` (`divergencia_id`),
  KEY `fk_alerta_ajuste` (`solicitacao_ajuste_id`),
  KEY `fk_alerta_importacao` (`importacao_id`),
  KEY `fk_alerta_calculo` (`calculo_consumo_id`),
  KEY `idx_alerta_painel` (`situacao`,`tipo`),
  KEY `fk_m7_alerta_producao` (`registro_producao_id`),
  CONSTRAINT `fk_alerta_ajuste` FOREIGN KEY (`solicitacao_ajuste_id`) REFERENCES `solicitacao_ajuste` (`id`),
  CONSTRAINT `fk_alerta_calculo` FOREIGN KEY (`calculo_consumo_id`) REFERENCES `calculo_consumo` (`id`),
  CONSTRAINT `fk_alerta_divergencia` FOREIGN KEY (`divergencia_id`) REFERENCES `divergencia` (`id`),
  CONSTRAINT `fk_alerta_importacao` FOREIGN KEY (`importacao_id`) REFERENCES `importacao` (`id`),
  CONSTRAINT `fk_alerta_insumo` FOREIGN KEY (`insumo_id`) REFERENCES `insumo` (`id`),
  CONSTRAINT `fk_alerta_inventario` FOREIGN KEY (`inventario_id`) REFERENCES `inventario` (`id`),
  CONSTRAINT `fk_alerta_usuario` FOREIGN KEY (`reconhecido_por_id`) REFERENCES `usuario` (`id`),
  CONSTRAINT `fk_m7_alerta_producao` FOREIGN KEY (`registro_producao_id`) REFERENCES `registro_producao` (`id`),
  CONSTRAINT `ck_alerta_referencia` CHECK ((`insumo_id` is not null) + (`inventario_id` is not null) + (`divergencia_id` is not null) + (`solicitacao_ajuste_id` is not null) + (`importacao_id` is not null) + (`calculo_consumo_id` is not null) <= 1),
  CONSTRAINT `ck_m7_alerta_producao` CHECK (`registro_producao_id` is null or `insumo_id` is null and `inventario_id` is null and `divergencia_id` is null and `solicitacao_ajuste_id` is null and `importacao_id` is null and `calculo_consumo_id` is null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `parametro_global` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `chave` varchar(60) NOT NULL,
  `valor` varchar(255) NOT NULL,
  `vigencia_inicio` datetime NOT NULL,
  `vigencia_fim` datetime DEFAULT NULL,
  `motivo` varchar(255) NOT NULL,
  `usuario_id` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_global_chave_vigencia` (`chave`,`vigencia_inicio`),
  KEY `fk_global_usuario` (`usuario_id`),
  CONSTRAINT `fk_global_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuario` (`id`),
  CONSTRAINT `ck_global_vigencia` CHECK (`vigencia_fim` is null or `vigencia_fim` >= `vigencia_inicio`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `auditoria` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `data_hora_utc` datetime(3) NOT NULL,
  `usuario_id` int(10) unsigned DEFAULT NULL,
  `acao` varchar(60) NOT NULL,
  `entidade` varchar(60) NOT NULL,
  `entidade_id` varchar(64) DEFAULT NULL,
  `resultado` enum('SUCESSO','NEGADO','FALHA') NOT NULL,
  `valores_anteriores` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`valores_anteriores`)),
  `valores_posteriores` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`valores_posteriores`)),
  `origem` varchar(60) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_auditoria_usuario` (`usuario_id`),
  KEY `idx_auditoria_data_usuario` (`data_hora_utc`,`usuario_id`),
  KEY `idx_auditoria_entidade` (`entidade`,`entidade_id`),
  CONSTRAINT `fk_auditoria_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuario` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Protecoes de historico e transicoes, em suas definicoes finais.
DELIMITER $$
CREATE TRIGGER trg_auditoria_delete BEFORE DELETE ON auditoria FOR EACH ROW
BEGIN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Auditoria imutavel';
END$$

CREATE TRIGGER trg_auditoria_update BEFORE UPDATE ON auditoria FOR EACH ROW
BEGIN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Auditoria imutavel';
END$$

CREATE TRIGGER trg_calculo_delete BEFORE DELETE ON calculo_consumo FOR EACH ROW
BEGIN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Calculo de consumo nao pode ser excluido';
END$$

CREATE TRIGGER trg_calculo_update BEFORE UPDATE ON calculo_consumo FOR EACH ROW
BEGIN
 IF NOT (((OLD.situacao='GERADO' AND NEW.situacao='SUBSTITUIDO') OR
   (OLD.situacao='PENDENTE_ANALISE' AND NEW.situacao IN('GERADO','SUBSTITUIDO')))
   AND NEW.id <=> OLD.id AND NEW.registro_producao_id <=> OLD.registro_producao_id
   AND NEW.insumo_id <=> OLD.insumo_id AND NEW.parametro_consumo_id <=> OLD.parametro_consumo_id
   AND NEW.versao <=> OLD.versao AND NEW.calculo_anterior_id <=> OLD.calculo_anterior_id
   AND NEW.resultado <=> OLD.resultado AND NEW.data_hora_calculo <=> OLD.data_hora_calculo
   AND NEW.fotografia <=> OLD.fotografia) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Calculo imutavel; transicao invalida';
 END IF;
END$$

CREATE TRIGGER trg_m5_efetivo_delete BEFORE DELETE ON consumo_efetivo FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Consumo efetivo historico nao pode ser excluido'; END$$

CREATE TRIGGER trg_m5_efetivo_update BEFORE UPDATE ON consumo_efetivo FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Consumo efetivo historico imutavel'; END$$

CREATE TRIGGER trg_contagem_delete BEFORE DELETE ON contagem_fisica FOR EACH ROW
BEGIN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Contagem imutavel';
END$$

CREATE TRIGGER trg_m4_contagem_insert BEFORE INSERT ON contagem_fisica FOR EACH ROW
BEGIN
 IF COALESCE((SELECT v.situacao FROM inventario v JOIN inventario_item i ON i.inventario_id=v.id
    WHERE i.id=NEW.inventario_item_id),'') NOT IN('ABERTO','EM_CONTAGEM')
 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Inventario nao aceita novas contagens'; END IF;
END$$

CREATE TRIGGER trg_contagem_update BEFORE UPDATE ON contagem_fisica FOR EACH ROW
BEGIN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Contagem imutavel: registre nova versao';
END$$

CREATE TRIGGER trg_divergencia_delete BEFORE DELETE ON divergencia FOR EACH ROW
BEGIN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Divergencia nao pode ser excluida';
END$$

CREATE TRIGGER trg_m4_divergencia_insert BEFORE INSERT ON divergencia FOR EACH ROW
BEGIN
 IF COALESCE((SELECT v.situacao FROM inventario v JOIN inventario_item it ON it.inventario_id=v.id WHERE it.id=NEW.inventario_item_id),'') <> 'EM_CONTAGEM'
   OR (NEW.contagem_referencia_id IS NOT NULL AND COALESCE((SELECT inventario_item_id FROM contagem_fisica WHERE id=NEW.contagem_referencia_id),0) <> NEW.inventario_item_id)
 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Apuracao ou referencia de contagem invalida'; END IF;
END$$

CREATE TRIGGER trg_m4_divergencia_update BEFORE UPDATE ON divergencia FOR EACH ROW
BEGIN
 IF NOT(NEW.id <=> OLD.id AND NEW.inventario_item_id <=> OLD.inventario_item_id
   AND NEW.classificacao_tolerancia <=> OLD.classificacao_tolerancia
   AND NEW.diferenca_quantidade <=> OLD.diferenca_quantidade
   AND NEW.percentual_divergencia <=> OLD.percentual_divergencia
   AND NEW.valor_divergencia <=> OLD.valor_divergencia
   AND NEW.contagem_referencia_id <=> OLD.contagem_referencia_id
   AND NEW.percentual_aproximado <=> OLD.percentual_aproximado
   AND NEW.valor_aproximado <=> OLD.valor_aproximado
   AND (NEW.situacao_tratamento <=> OLD.situacao_tratamento
     OR (OLD.situacao_tratamento IS NULL AND (NEW.situacao_tratamento <=> 'EM_TRATAMENTO'))
     OR ((OLD.situacao_tratamento <=> 'EM_TRATAMENTO') AND (NEW.situacao_tratamento <=> 'TRATADA'))))
 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Apuracao do inventario e imutavel'; END IF;
END$$

CREATE TRIGGER trg_m4_inventario_delete BEFORE DELETE ON inventario FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Inventario historico nao pode ser excluido'; END$$

CREATE TRIGGER trg_m4_inventario_update BEFORE UPDATE ON inventario FOR EACH ROW
BEGIN
 IF NOT (OLD.situacao IN('ABERTO','EM_CONTAGEM')
   AND ((OLD.situacao='ABERTO' AND NEW.situacao='EM_CONTAGEM')
     OR (OLD.situacao='EM_CONTAGEM' AND NEW.situacao='ENCERRADO')
     OR NEW.situacao='CANCELADO')
   AND NEW.id <=> OLD.id AND NEW.tipo <=> OLD.tipo
   AND NEW.escopo_tipo <=> OLD.escopo_tipo AND NEW.categoria_id <=> OLD.categoria_id
   AND NEW.data_hora_corte <=> OLD.data_hora_corte AND NEW.motivo <=> OLD.motivo
   AND NEW.criado_por_id <=> OLD.criado_por_id AND NEW.criado_em <=> OLD.criado_em
   AND NEW.chave_abertura <=> OLD.chave_abertura
   AND NEW.assinatura_abertura <=> OLD.assinatura_abertura
   AND NEW.politica_snapshot <=> OLD.politica_snapshot
   AND ((NEW.situacao='EM_CONTAGEM' AND NEW.concluido_por_id IS NULL AND NEW.concluido_em IS NULL)
     OR (NEW.situacao IN('ENCERRADO','CANCELADO') AND NEW.concluido_por_id IS NOT NULL AND NEW.concluido_em IS NOT NULL)))
 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Transicao ou alteracao de inventario proibida'; END IF;
END$$

CREATE TRIGGER trg_m4_item_delete BEFORE DELETE ON inventario_item FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Item historico nao pode ser excluido'; END$$

CREATE TRIGGER trg_m4_item_insert BEFORE INSERT ON inventario_item FOR EACH ROW
BEGIN
 IF COALESCE((SELECT situacao FROM inventario WHERE id=NEW.inventario_id),'') <> 'ABERTO'
 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Fotografia so pode ser criada na abertura'; END IF;
 IF NEW.movimento_corte_id IS NULL
   OR NEW.movimento_corte_id <> COALESCE((SELECT MAX(id) FROM movimentacao WHERE insumo_id=NEW.insumo_id),0)
 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Ancora do livro invalida para o insumo'; END IF;
 IF (NEW.custo_id_corte IS NULL AND NEW.custo_unitario_corte IS NOT NULL)
   OR (NEW.custo_id_corte IS NOT NULL AND NOT EXISTS(SELECT 1 FROM insumo_custo c
     WHERE c.id=NEW.custo_id_corte AND c.insumo_id=NEW.insumo_id
       AND c.custo_unitario=NEW.custo_unitario_corte))
 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Referencia ou valor do custo de corte invalido'; END IF;
END$$

CREATE TRIGGER trg_m4_item_update BEFORE UPDATE ON inventario_item FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Fotografia do inventario e imutavel'; END$$

CREATE TRIGGER trg_m4_responsavel_delete BEFORE DELETE ON inventario_responsavel FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Responsavel historico nao pode ser excluido'; END$$

CREATE TRIGGER trg_m4_responsavel_insert BEFORE INSERT ON inventario_responsavel FOR EACH ROW
BEGIN
 IF COALESCE((SELECT situacao FROM inventario WHERE id=NEW.inventario_id),'') <> 'ABERTO'
 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Responsavel so pode ser designado na abertura'; END IF;
END$$

CREATE TRIGGER trg_m4_responsavel_update BEFORE UPDATE ON inventario_responsavel FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Responsaveis da abertura sao historicos'; END$$

CREATE TRIGGER trg_mov_delete BEFORE DELETE ON movimentacao FOR EACH ROW
BEGIN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Movimentacao nao pode ser excluida';
END$$

CREATE TRIGGER trg_mov_duplicada BEFORE INSERT ON movimentacao FOR EACH ROW
BEGIN
 IF NEW.documento_referencia IS NOT NULL AND NEW.eh_estorno = 0
    AND (SELECT codigo FROM tipo_movimentacao WHERE id = NEW.tipo_movimentacao_id) = 'ENTRADA'
    AND EXISTS (
      SELECT 1 FROM movimentacao m
      JOIN tipo_movimentacao t ON t.id = m.tipo_movimentacao_id
      WHERE m.insumo_id = NEW.insumo_id
        AND m.documento_referencia = NEW.documento_referencia
        AND m.situacao = 'CONFIRMADA' AND m.eh_estorno = 0
        AND t.codigo = 'ENTRADA'
    ) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Entrada duplicada para insumo e documento';
 END IF;
END$$

CREATE TRIGGER trg_mov_update BEFORE UPDATE ON movimentacao FOR EACH ROW
BEGIN
 IF NOT (OLD.situacao = 'CONFIRMADA' AND NEW.situacao = 'ESTORNADA'
   AND NEW.id <=> OLD.id AND NEW.insumo_id <=> OLD.insumo_id
   AND NEW.tipo_movimentacao_id <=> OLD.tipo_movimentacao_id
   AND NEW.motivo_movimentacao_id <=> OLD.motivo_movimentacao_id
   AND NEW.quantidade <=> OLD.quantidade AND NEW.sinal <=> OLD.sinal
   AND NEW.data_hora_ocorrencia <=> OLD.data_hora_ocorrencia
   AND NEW.data_hora_registro <=> OLD.data_hora_registro
   AND NEW.usuario_id <=> OLD.usuario_id AND NEW.justificativa <=> OLD.justificativa
   AND NEW.documento_referencia <=> OLD.documento_referencia
   AND NEW.fornecedor <=> OLD.fornecedor AND NEW.custo_unitario <=> OLD.custo_unitario
   AND NEW.origem_registro <=> OLD.origem_registro AND NEW.eh_estorno <=> OLD.eh_estorno
   AND NEW.movimentacao_referencia_id <=> OLD.movimentacao_referencia_id
   AND NEW.saldo_anterior <=> OLD.saldo_anterior AND NEW.saldo_posterior <=> OLD.saldo_posterior
   AND NEW.importacao_id <=> OLD.importacao_id
   AND NEW.calculo_consumo_id <=> OLD.calculo_consumo_id
   AND NEW.solicitacao_ajuste_id <=> OLD.solicitacao_ajuste_id) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Movimentacao imutavel: somente estorno de situacao e permitido';
 END IF;
END$$

CREATE TRIGGER trg_m5_parametro_delete BEFORE DELETE ON parametro_consumo FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Parametro historico nao pode ser excluido'; END$$

CREATE TRIGGER trg_m5_parametro_update BEFORE UPDATE ON parametro_consumo FOR EACH ROW
BEGIN
 IF NOT (NEW.id <=> OLD.id AND NEW.insumo_id <=> OLD.insumo_id AND NEW.modelo_consumo_id <=> OLD.modelo_consumo_id
  AND NEW.fator <=> OLD.fator AND NEW.unidade_fator <=> OLD.unidade_fator
  AND NEW.base_quantidade_fixa <=> OLD.base_quantidade_fixa AND NEW.vigencia_inicio <=> OLD.vigencia_inicio
  AND NEW.motivo_alteracao <=> OLD.motivo_alteracao AND NEW.criado_por_id <=> OLD.criado_por_id
  AND NEW.criado_em <=> OLD.criado_em AND NEW.vigencia_fim IS NOT NULL
  AND NEW.vigencia_fim>=OLD.vigencia_inicio AND (OLD.vigencia_fim IS NULL OR NEW.vigencia_fim<OLD.vigencia_fim)) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Parametro imutavel; crie nova versao';
 END IF;
END$$

CREATE TRIGGER trg_m5_faixa_delete BEFORE DELETE ON parametro_consumo_faixa FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Faixa historica imutavel'; END$$

CREATE TRIGGER trg_m5_faixa_update BEFORE UPDATE ON parametro_consumo_faixa FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Faixa historica imutavel'; END$$

CREATE TRIGGER trg_m5_producao_delete BEFORE DELETE ON registro_producao FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Producao nao pode ser excluida'; END$$

CREATE TRIGGER trg_m5_producao_update BEFORE UPDATE ON registro_producao FOR EACH ROW
BEGIN
 IF NOT (NEW.id <=> OLD.id AND NEW.lote_producao_id <=> OLD.lote_producao_id
  AND NEW.versao <=> OLD.versao AND NEW.data_processamento <=> OLD.data_processamento
  AND NEW.quantidade_aves <=> OLD.quantidade_aves AND NEW.peso_medio <=> OLD.peso_medio
  AND NEW.base_peso <=> OLD.base_peso AND NEW.peso_total <=> OLD.peso_total
  AND NEW.informacoes_adicionais <=> OLD.informacoes_adicionais
  AND NEW.registrado_por_id <=> OLD.registrado_por_id AND NEW.registrado_em <=> OLD.registrado_em
  AND NEW.registro_anterior_id <=> OLD.registro_anterior_id AND NEW.motivo_correcao <=> OLD.motivo_correcao
  AND NEW.politica_snapshot <=> OLD.politica_snapshot
  AND ((NEW.situacao='ANULADO' AND NEW.justificativa_anulacao IS NOT NULL AND LENGTH(TRIM(NEW.justificativa_anulacao))>0)
       OR NEW.justificativa_anulacao <=> OLD.justificativa_anulacao)
  AND ((OLD.situacao='REGISTRADO' AND NEW.situacao='CONFIRMADO'
     AND NEW.confirmado_por_id IS NOT NULL AND NEW.confirmado_por_id<>OLD.registrado_por_id AND NEW.confirmado_em IS NOT NULL)
   OR (OLD.situacao='CONFIRMADO' AND NEW.situacao IN('CONFIRMADO','SUBSTITUIDO','ANULADO')
     AND NEW.confirmado_por_id <=> OLD.confirmado_por_id AND NEW.confirmado_em <=> OLD.confirmado_em))) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Producao historica imutavel ou transicao invalida';
 END IF;
END$$

CREATE TRIGGER trg_ajuste_delete BEFORE DELETE ON solicitacao_ajuste FOR EACH ROW
BEGIN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Solicitacao de ajuste nao pode ser excluida';
END$$

CREATE TRIGGER trg_ajuste_update BEFORE UPDATE ON solicitacao_ajuste FOR EACH ROW
BEGIN
 IF NOT(OLD.situacao='PENDENTE' AND NEW.situacao IN('APROVADO','REJEITADO')
   AND NEW.id <=> OLD.id AND NEW.divergencia_id <=> OLD.divergencia_id
   AND NEW.insumo_id <=> OLD.insumo_id AND NEW.quantidade_sugerida <=> OLD.quantidade_sugerida
   AND NEW.quantidade_solicitada <=> OLD.quantidade_solicitada AND NEW.motivo <=> OLD.motivo
   AND NEW.causa_divergencia_id <=> OLD.causa_divergencia_id
   AND NEW.solicitante_id <=> OLD.solicitante_id AND NEW.data_hora_solicitacao <=> OLD.data_hora_solicitacao
   AND NEW.chave_solicitacao <=> OLD.chave_solicitacao AND NEW.assinatura_solicitacao <=> OLD.assinatura_solicitacao
   AND NEW.justificativa_quantidade <=> OLD.justificativa_quantidade
   AND NEW.codigo_insumo_solicitado <=> OLD.codigo_insumo_solicitado
   AND NEW.nome_insumo_solicitado <=> OLD.nome_insumo_solicitado
   AND NEW.unidade_sigla_solicitada <=> OLD.unidade_sigla_solicitada
   AND NEW.casas_decimais_solicitadas <=> OLD.casas_decimais_solicitadas)
 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Solicitacao ou decisao de ajuste imutavel'; END IF;
END$$

DELIMITER ;
