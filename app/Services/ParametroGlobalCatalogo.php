<?php
declare(strict_types=1);
namespace Cogran\Services;

/** Catálogo público fechado. Faixas técnicas, sem valores industriais presumidos. */
final class ParametroGlobalCatalogo
{
    public static function all(): array
    {
        return [
            'janela_analise_dias'=>['Reposição','Janela de análise','dias',1,65535,'Sem valor próprio, define a janela usada no consumo médio.'],
            'dias_seguranca'=>['Reposição','Dias de segurança','dias',0,65535,'Usado somente quando o insumo não possui valor próprio.'],
            'prazo_reposicao_dias'=>['Reposição','Prazo de reposição','dias',1,65535,'Preserva os prazos próprios de cada insumo.'],
            'tolerancia_divergencia_percentual'=>['Inventários','Tolerância de divergência','%',0,100,'Aplicável somente a novos inventários. Fotografias anteriores são preservadas.'],
            'm7_prazo_inventario_dias'=>['Acompanhamento','Intervalo de inventário','dias',1,3660,'Mesmo parâmetro de prazo utilizado pela central de alertas.'],
            'm7_prazo_ajuste_dias'=>['Acompanhamento','Prazo de ajuste pendente','dias',1,3660,'Mesmo prazo utilizado pela central de alertas; não altera solicitações.'],
            'retroatividade_dias'=>['Movimentações','Limite de retroatividade','dias',0,3660,'Valida novos lançamentos; não reabre períodos fechados.'],
            'janela_duplicidade_segundos'=>['Movimentações','Janela de conferência de duplicidade','segundos',1,86400,'Aplicável à conferência de saídas semelhantes; não permite duplicação.'],
            'importacao_max_bytes'=>['Arquivos','Tamanho máximo de importação','bytes',1,5242880,'Até o teto técnico de 5 MiB. Linhas, descompactação e atomicidade são preservadas.'],
            'inatividade_segundos'=>['Segurança','Tempo de inatividade da sessão','segundos',60,43200,'Aplicável a novos logins. Sessões anteriores conservam sua política de início.'],
            'senha_minima'=>['Segurança','Comprimento mínimo da senha','caracteres',10,72,'Não reduz a proteção inicial do M1. Aplicável a novas senhas.'],
            'historico_senhas'=>['Segurança','Histórico verificado de senhas','senhas',5,20,'Aumenta a verificação disponível; não recria históricos inexistentes.'],
        ];
    }
    public static function definition(string $key): array
    {
        if(!isset(self::all()[$key]))throw new \InvalidArgumentException('Parâmetro não disponível para configuração.');return self::all()[$key];
    }
    public static function value(string $key,$raw): string
    {
        $d=self::definition($key);
        if($key==='tolerancia_divergencia_percentual'){
            $v=DadosInsumo::decimal($raw,4);
            if(DecimalEstoque::cmp(DecimalEstoque::scaled($v),'1000000')>0)throw new \InvalidArgumentException('A tolerância deve estar entre 0 e 100%.');return $v;
        }
        return (string)DadosInsumo::integer($raw,$d[3],$d[4]);
    }
}
