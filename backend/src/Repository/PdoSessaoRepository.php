<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Usuario;
use PDO;

final class PdoSessaoRepository implements SessaoRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function criar(string $tokenHash, int $usuarioId, string $expiraEm): void
    {
        $this->pdo->prepare('INSERT INTO sessoes (token_hash, usuario_id, expira_em) VALUES (:t, :u, :e)')
            ->execute(['t' => $tokenHash, 'u' => $usuarioId, 'e' => $expiraEm]);
    }

    public function usuario(string $tokenHash, string $agora): ?Usuario
    {
        $statement = $this->pdo->prepare(
            PdoUsuarioRepository::SELECT . ' JOIN sessoes s ON s.usuario_id = u.id
              WHERE s.token_hash = :t AND s.expira_em > :agora',
        );
        $statement->execute(['t' => $tokenHash, 'agora' => $agora]);
        $linha = $statement->fetch();

        return $linha === false ? null : PdoUsuarioRepository::hidratar($linha);
    }

    public function remover(string $tokenHash): void
    {
        $this->pdo->prepare('DELETE FROM sessoes WHERE token_hash = :t')->execute(['t' => $tokenHash]);
    }

    public function removerDoUsuario(int $usuarioId, ?string $exceto = null): void
    {
        $this->pdo->prepare('DELETE FROM sessoes WHERE usuario_id = :u AND token_hash <> :exceto')
            ->execute(['u' => $usuarioId, 'exceto' => $exceto ?? '']);
    }

    public function removerExpiradas(string $agora): void
    {
        $this->pdo->prepare('DELETE FROM sessoes WHERE expira_em <= :agora')->execute(['agora' => $agora]);
    }

    public function registrarFalha(string $email, string $quando): void
    {
        $this->pdo->prepare('INSERT INTO falhas_de_login (email, quando) VALUES (:email, :quando)')
            ->execute(['email' => $email, 'quando' => $quando]);
    }

    public function contarFalhas(string $email, string $desde): int
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM falhas_de_login WHERE email = :email AND quando > :desde');
        $statement->execute(['email' => $email, 'desde' => $desde]);

        return (int) $statement->fetchColumn();
    }

    public function limparFalhas(string $email): void
    {
        $this->pdo->prepare('DELETE FROM falhas_de_login WHERE email = :email')->execute(['email' => $email]);
    }
}
