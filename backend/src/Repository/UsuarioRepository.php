<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Usuario;

interface UsuarioRepository
{
    /** @return Usuario[] em ordem de e-mail */
    public function todos(): array;

    public function buscar(int $id): ?Usuario;

    public function buscarPorEmail(string $email): ?Usuario;

    public function buscarPorFuncionario(int $funcionarioId): ?Usuario;

    public function criar(Usuario $usuario): Usuario;

    public function atualizar(Usuario $usuario): bool;

    public function remover(int $id): bool;

    public function contar(): int;
}
