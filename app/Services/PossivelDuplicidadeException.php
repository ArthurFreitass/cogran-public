<?php
declare(strict_types=1);
namespace Cogran\Services;

/** Aviso de domínio: a transação é revertida antes de apresentar a confirmação. */
final class PossivelDuplicidadeException extends \InvalidArgumentException
{
    public function __construct(public array $confirmation,string $label='saída')
    {
        parent::__construct('Possível '.$label.' duplicada: mesmo insumo, tipo e quantidade na janela configurada. Confira e justifique uma nova operação intencional.');
    }
}
