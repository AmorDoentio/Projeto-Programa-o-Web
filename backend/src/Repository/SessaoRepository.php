<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Usuario;

/**
 * Sessões de login e tentativas falhas. Os instantes são texto ISO em UTC
 * ("2026-12-13T20:00:00Z"), que se comparam corretamente como texto.
 */
interface SessaoRepository
{
    public function criar(string $tokenHash, int $usuarioId, string $expiraEm): void;

    /** O dono da sessão, se ela existe e não expirou. */
    public function usuario(string $tokenHash, string $agora): ?Usuario;

    public function remover(string $tokenHash): void;

    /** Encerra as sessões do usuário, menos a $exceto (a atual, ao trocar a senha). */
    public function removerDoUsuario(int $usuarioId, ?string $exceto = null): void;

    public function removerExpiradas(string $agora): void;

    public function registrarFalha(string $email, string $quando): void;

    public function contarFalhas(string $email, string $desde): int;

    public function limparFalhas(string $email): void;
}
