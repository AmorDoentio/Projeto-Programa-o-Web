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
        public readonly bool $restrito = false,
    ) {
    }

    /**
     * Versão para quem não é do RH: sem desligados (o histórico é do RH) e
     * sem busca por CPF, para que o número não sirva de consulta.
     */
    public function restrito(): self
    {
        return new self($this->busca, $this->situacao, $this->pagina, $this->porPagina, $this->departamentoId, $this->cargoId, true);
    }

    /** Busca só com números feita por quem não pode buscar por CPF: não acha ninguém. */
    public function semResultado(): bool
    {
        return trim($this->busca) !== '' && $this->buscaPorNome() === '' && $this->buscaPorCpf() === ''
            || ($this->restrito && $this->situacao === Situacao::Desligado);
    }

    /** Chave para comparar com nome_busca; vazia quando a busca é por CPF. */
    public function buscaPorNome(): string
    {
        return preg_match('/\p{L}/u', $this->busca) === 1 ? Texto::chaveDeBusca($this->busca) : '';
    }

    /** Dígitos para comparar com o CPF; vazio quando a busca tem letras. */
    public function buscaPorCpf(): string
    {
        if ($this->restrito || $this->buscaPorNome() !== '') {
            return '';
        }

        return preg_replace('/\D+/', '', $this->busca) ?? '';
    }

    public function deslocamento(): int
    {
        return ($this->pagina - 1) * $this->porPagina;
    }
}
