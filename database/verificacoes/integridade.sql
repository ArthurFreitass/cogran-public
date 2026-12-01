-- Somente contagens e diagnósticos; nunca selecionar credenciais/sessões individuais.
SELECT COUNT(*) totais_inconsistentes FROM importacao WHERE total_lidas<>total_aceitas+total_rejeitadas OR (chave_operacao IS NOT NULL AND modo<>'ATOMICO');
SELECT COUNT(*) movimentos_sem_importacao FROM movimentacao m LEFT JOIN importacao i ON i.id=m.importacao_id WHERE m.origem_registro='IMPORTACAO' AND i.id IS NULL;
SELECT COUNT(*) orfaos FROM alerta a LEFT JOIN registro_producao r ON r.id=a.registro_producao_id WHERE a.registro_producao_id IS NOT NULL AND r.id IS NULL;
SELECT COUNT(*) fotografias_invalidas FROM alerta WHERE fotografia IS NOT NULL AND NOT JSON_VALID(fotografia);
SELECT COUNT(*) referencias_incompativeis FROM alerta WHERE registro_producao_id IS NOT NULL AND (insumo_id IS NOT NULL OR inventario_id IS NOT NULL OR divergencia_id IS NOT NULL OR solicitacao_ajuste_id IS NOT NULL OR importacao_id IS NOT NULL OR calculo_consumo_id IS NOT NULL);
SELECT chave_ativa,COUNT(*) duplicados FROM alerta WHERE chave_ativa IS NOT NULL GROUP BY chave_ativa HAVING COUNT(*)>1;
SELECT COUNT(*) fotografias_invalidas FROM sessao WHERE inatividade_segundos_inicio IS NOT NULL AND (inatividade_segundos_inicio<60 OR inatividade_segundos_inicio>43200);
SELECT COUNT(*) configuracoes_sobrepostas FROM parametro_global a JOIN parametro_global b ON a.chave=b.chave AND a.id<b.id AND (a.vigencia_fim IS NULL OR b.vigencia_inicio<a.vigencia_fim) AND (b.vigencia_fim IS NULL OR a.vigencia_inicio<b.vigencia_fim);
SELECT COUNT(*) movimentos_saldo_invalido FROM movimentacao WHERE saldo_posterior<>saldo_anterior+sinal*quantidade OR saldo_anterior<0 OR saldo_posterior<0;
SELECT COUNT(*) custos_corte_incompativeis FROM inventario_item i LEFT JOIN insumo_custo c ON c.id=i.custo_id_corte AND c.insumo_id=i.insumo_id WHERE i.custo_id_corte IS NOT NULL AND c.id IS NULL;
SELECT COUNT(*) contagens_referencia_incompativeis FROM divergencia d LEFT JOIN contagem_fisica c ON c.id=d.contagem_referencia_id AND c.inventario_item_id=d.inventario_item_id WHERE d.contagem_referencia_id IS NOT NULL AND c.id IS NULL;
SELECT COUNT(*) calculos_com_movimento_duplicado FROM (SELECT calculo_consumo_id FROM movimentacao WHERE calculo_consumo_id IS NOT NULL GROUP BY calculo_consumo_id HAVING COUNT(*)>1) d;
SELECT COUNT(*) movimentos_calculados_incoerentes FROM movimentacao m LEFT JOIN calculo_consumo c ON c.id=m.calculo_consumo_id WHERE m.origem_registro='CALCULO' AND (c.id IS NULL OR c.insumo_id<>m.insumo_id OR m.eh_estorno<>0 OR m.sinal<>-1);
SELECT COUNT(*) confirmacoes_sem_segregacao FROM registro_producao WHERE confirmado_por_id IS NOT NULL AND confirmado_por_id=registrado_por_id;
