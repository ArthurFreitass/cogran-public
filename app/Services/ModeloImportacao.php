<?php
declare(strict_types=1);
namespace Cogran\Services;

/** ERS proposta §9.8 + versão e referência de devolução explicitamente autorizadas. */
final class ModeloImportacao
{
    public static function catalog(): array
    {
        return [
            'MOVIMENTACAO'=>['titulo'=>'Movimentações','colunas'=>['versao_modelo','codigo_insumo','tipo','quantidade','data_hora_ocorrencia','documento','motivo','justificativa','fornecedor','custo_unitario','movimentacao_origem_id'],
                'exemplo'=>['tecnico-v1','EXEMPLO-SINTETICO','ENTRADA','1,00','2026-11-21T10:00','EXEMPLO-NAO-IMPORTAR','','','','','']],
            'CONTAGEM'=>['titulo'=>'Contagens físicas','colunas'=>['versao_modelo','identificacao_inventario','codigo_insumo','quantidade','observacao'],
                'exemplo'=>['tecnico-v1','123','EXEMPLO-SINTETICO','1,00','Exemplo sintético']],
            'CONSUMO_EFETIVO'=>['titulo'=>'Consumo efetivo informado','colunas'=>['versao_modelo','codigo_insumo','periodo_inicio','periodo_fim','identificacao_lote','quantidade'],
                'exemplo'=>['tecnico-v1','EXEMPLO-SINTETICO','2026-11-21','2026-11-21','','1,00']]
        ];
    }
    public static function get(string $type): array
    {
        $all=self::catalog();if(!isset($all[$type]))throw new \InvalidArgumentException('Tipo de importação inválido.');return $all[$type];
    }
    public static function dictionary(): array
    {
        return ['versao_modelo'=>'tecnico-v1. Modelo técnico provisório, não layout oficial. Não alterar o cabeçalho.',
            'codigo_insumo'=>'Código existente e ativo; sem conversão de unidade.',
            'tipo'=>'ENTRADA, SAIDA, PERDA ou DEVOLUCAO. Nunca CONSUMO nem AJUSTE.',
            'quantidade'=>'Use vírgula ou ponto como separador decimal, nunca para milhares (1,00 ou 1.00). Respeite a precisão da unidade. Contagem aceita zero.',
            'data_hora_ocorrencia'=>'Texto AAAA-MM-DDThh:mm, horário de Brasília; política de retroatividade do M3.',
            'documento'=>'Referência obrigatória para ENTRADA/SAIDA; duplicidade de ENTRADA é bloqueada.',
            'motivo'=>'Nome exato de motivo/causa ativo do tipo SAIDA/PERDA. Não cria motivos.',
            'justificativa'=>'Obrigatória em PERDA/DEVOLUCAO; vazia nos demais tipos. Não autoriza ajustes.',
            'fornecedor'=>'Opcional, apenas ENTRADA.', 'custo_unitario'=>'Opcional, apenas ENTRADA com permissão monetária.',
            'movimentacao_origem_id'=>'Obrigatório para DEVOLUCAO: ID de SAIDA/CONSUMO existente, confirmado e compatível.',
            'identificacao_inventario'=>'ID numérico de inventário existente, aberto/em contagem, com responsável autorizado.',
            'observacao'=>'Texto opcional, até255 caracteres.', 'periodo_inicio'=>'AAAA-MM-DD.', 'periodo_fim'=>'AAAA-MM-DD, sem período futuro.',
            'identificacao_lote'=>'Código de lote existente, opcional; não cria produção.'];
    }
}
