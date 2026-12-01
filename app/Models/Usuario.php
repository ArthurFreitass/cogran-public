<?php
declare(strict_types=1);
namespace Cogran\Models;

final class Usuario
{
    public function __construct(public int $id, public string $nome, public string $cargo, public bool $trocaObrigatoria, public ?int $expiraEm = null) {}

    public static function fromRow(array $row): self
    {
        return new self((int) $row['id'], $row['nome'], $row['cargo_nome'], (bool) $row['troca_senha_obrigatoria']);
    }
}
