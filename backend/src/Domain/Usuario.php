<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Quem usa o sistema. O hash da senha não sai daqui para a API.
 *
 * $funcionarioNome, $departamentoId e $funcionarioDesligado vêm do cadastro
 * ligado (quando há), preenchidos pelo repositório: é com eles que as
 * permissões sabem qual é a equipe de um gestor.
 */
final class Usuario
{
    public function __construct(
        public readonly ?int $id,
        public readonly string $email,
        public readonly string $senhaHash,
        public readonly Perfil $perfil,
        public readonly ?int $funcionarioId = null,
        public readonly bool $ativo = true,
        public readonly string $funcionarioNome = '',
        public readonly ?int $departamentoId = null,
        public readonly bool $funcionarioDesligado = false,
    ) {
    }

    public function comId(int $id): self
    {
        return new self(
            $id,
            $this->email,
            $this->senhaHash,
            $this->perfil,
            $this->funcionarioId,
            $this->ativo,
            $this->funcionarioNome,
            $this->departamentoId,
            $this->funcionarioDesligado,
        );
    }

    public function comSenha(string $hash): self
    {
        return new self(
            $this->id,
            $this->email,
            $hash,
            $this->perfil,
            $this->funcionarioId,
            $this->ativo,
            $this->funcionarioNome,
            $this->departamentoId,
            $this->funcionarioDesligado,
        );
    }

    /** Pode entrar: ativo e, se ligado a um funcionário, não desligado. */
    public function podeEntrar(): bool
    {
        return $this->ativo && !$this->funcionarioDesligado;
    }

    public function rh(): bool
    {
        return $this->perfil === Perfil::Rh;
    }
}
