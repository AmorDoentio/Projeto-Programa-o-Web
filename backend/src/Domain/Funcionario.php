<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Entidade de domínio: não conhece HTTP nem banco de dados.
 * Datas no formato AAAA-MM-DD; salário em centavos inteiros.
 */
final class Funcionario
{
    public function __construct(
        private readonly ?int $id,
        private readonly string $nome,
        private readonly Cpf $cpf,
        private readonly string $rg,
        private readonly string $dataNascimento,
        private readonly string $email,
        private readonly string $telefone,
        private readonly int $departamentoId,
        private readonly int $cargoId,
        private readonly int $salarioCentavos,
        private readonly string $dataAdmissao,
        private readonly Situacao $situacao = Situacao::Ativo,
        private readonly ?string $dataDesligamento = null,
    ) {
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function nome(): string
    {
        return $this->nome;
    }

    public function cpf(): Cpf
    {
        return $this->cpf;
    }

    public function rg(): string
    {
        return $this->rg;
    }

    public function dataNascimento(): string
    {
        return $this->dataNascimento;
    }

    public function email(): string
    {
        return $this->email;
    }

    /** Só os dígitos: DDD + número. */
    public function telefone(): string
    {
        return $this->telefone;
    }

    public function departamentoId(): int
    {
        return $this->departamentoId;
    }

    public function cargoId(): int
    {
        return $this->cargoId;
    }

    public function salarioCentavos(): int
    {
        return $this->salarioCentavos;
    }

    public function dataAdmissao(): string
    {
        return $this->dataAdmissao;
    }

    public function situacao(): Situacao
    {
        return $this->situacao;
    }

    public function dataDesligamento(): ?string
    {
        return $this->dataDesligamento;
    }

    public function desligado(): bool
    {
        return $this->situacao === Situacao::Desligado;
    }

    /**
     * Devolve uma cópia com o identificador atribuído pela persistência.
     * Mantém a entidade imutável, sem expor setter.
     */
    public function comId(int $id): self
    {
        return $this->copiar(id: $id);
    }

    /** Cópia desligada na data informada; o resto do cadastro é preservado. */
    public function desligar(string $data): self
    {
        return $this->copiar(situacao: Situacao::Desligado, dataDesligamento: $data);
    }

    private function copiar(
        ?int $id = null,
        ?Situacao $situacao = null,
        ?string $dataDesligamento = null,
    ): self {
        return new self(
            $id ?? $this->id,
            $this->nome,
            $this->cpf,
            $this->rg,
            $this->dataNascimento,
            $this->email,
            $this->telefone,
            $this->departamentoId,
            $this->cargoId,
            $this->salarioCentavos,
            $this->dataAdmissao,
            $situacao ?? $this->situacao,
            $dataDesligamento ?? $this->dataDesligamento,
        );
    }
}
