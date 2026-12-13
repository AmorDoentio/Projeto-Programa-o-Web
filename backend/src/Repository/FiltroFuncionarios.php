<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Situacao;
use App\Domain\Texto;

/**
 * Critérios da listagem: busca por nome ou CPF, situação, departamento,
 * cargo e página.
 *
 * A busca com letras procura no nome, sem diferenciar acentos nem
 * maiúsculas ("jose" acha "José"). A busca só com números (e máscara)
 * procura no CPF: "529.982" acha "52998224725".
 */
final class FiltroFuncionarios
{
    public const POR_PAGINA_PADRAO = 10;
    public const POR_PAGINA_MAXIMO = 100;

    public function __construct(
        public readonly string $busca = '',
        public readonly ?Situacao $situacao = null,
        public readonly int $pagina = 1,
        public readonly int $porPagina = self::POR_PAGINA_PADRAO,
        public readonly ?int $departamentoId = null,
        public readonly ?int $cargoId = null,
    ) {
    }

    /** Chave para comparar com nome_busca; vazia quando a busca é por CPF. */
    public function buscaPorNome(): string
    {
        return preg_match('/\p{L}/u', $this->busca) === 1 ? Texto::chaveDeBusca($this->busca) : '';
    }

    /** Dígitos para comparar com o CPF; vazio quando a busca tem letras. */
    public function buscaPorCpf(): string
    {
        return $this->buscaPorNome() === '' ? (preg_replace('/\D+/', '', $this->busca) ?? '') : '';
    }

    public function deslocamento(): int
    {
        return ($this->pagina - 1) * $this->porPagina;
    }
}
