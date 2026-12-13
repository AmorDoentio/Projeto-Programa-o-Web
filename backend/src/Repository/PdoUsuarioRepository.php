<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Perfil;
use App\Domain\Usuario;
use PDO;

final class PdoUsuarioRepository implements UsuarioRepository
{
    /** O cadastro ligado entra pelo LEFT JOIN: RH pode não ter um. */
    public const SELECT = "SELECT u.id, u.email, u.senha_hash, u.perfil, u.funcionario_id, u.ativo,
                                  f.nome AS funcionario_nome, f.departamento_id,
                                  COALESCE(f.situacao = 'desligado', 0) AS funcionario_desligado
                             FROM usuarios u
                             LEFT JOIN funcionarios f ON f.id = u.funcionario_id";

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function todos(): array
    {
        return array_map([self::class, 'hidratar'], $this->pdo->query(self::SELECT . ' ORDER BY u.email')->fetchAll());
    }

    public function buscar(int $id): ?Usuario
    {
        return $this->umPor('u.id = :valor', $id);
    }

    public function buscarPorEmail(string $email): ?Usuario
    {
        return $this->umPor('u.email = :valor', $email);
    }

    public function buscarPorFuncionario(int $funcionarioId): ?Usuario
    {
        return $this->umPor('u.funcionario_id = :valor', $funcionarioId);
    }

    public function criar(Usuario $usuario): Usuario
    {
        $this->pdo->prepare(
            'INSERT INTO usuarios (email, senha_hash, perfil, funcionario_id, ativo)
             VALUES (:email, :senha_hash, :perfil, :funcionario_id, :ativo)',
        )->execute($this->parametros($usuario));

        return $this->buscar((int) $this->pdo->lastInsertId()) ?? $usuario;
    }

    public function atualizar(Usuario $usuario): bool
    {
        $statement = $this->pdo->prepare(
            "UPDATE usuarios
                SET email = :email, senha_hash = :senha_hash, perfil = :perfil,
                    funcionario_id = :funcionario_id, ativo = :ativo,
                    atualizado_em = strftime('%Y-%m-%dT%H:%M:%SZ', 'now')
              WHERE id = :id",
        );
        $statement->execute($this->parametros($usuario) + ['id' => $usuario->id]);

        return $statement->rowCount() > 0;
    }

    public function remover(int $id): bool
    {
        $statement = $this->pdo->prepare('DELETE FROM usuarios WHERE id = :id');
        $statement->execute(['id' => $id]);

        return $statement->rowCount() > 0;
    }

    public function contar(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM usuarios')->fetchColumn();
    }

    /**
     * @return array<string, mixed>
     */
    private function parametros(Usuario $usuario): array
    {
        return [
            'email' => $usuario->email,
            'senha_hash' => $usuario->senhaHash,
            'perfil' => $usuario->perfil->value,
            'funcionario_id' => $usuario->funcionarioId,
            'ativo' => $usuario->ativo ? 1 : 0,
        ];
    }

    private function umPor(string $condicao, int|string $valor): ?Usuario
    {
        $statement = $this->pdo->prepare(self::SELECT . ' WHERE ' . $condicao);
        $statement->execute(['valor' => $valor]);
        $linha = $statement->fetch();

        return $linha === false ? null : self::hidratar($linha);
    }

    /**
     * @param array<string, mixed> $linha
     */
    public static function hidratar(array $linha): Usuario
    {
        return new Usuario(
            (int) $linha['id'],
            (string) $linha['email'],
            (string) $linha['senha_hash'],
            Perfil::from((string) $linha['perfil']),
            $linha['funcionario_id'] === null ? null : (int) $linha['funcionario_id'],
            (bool) $linha['ativo'],
            (string) ($linha['funcionario_nome'] ?? ''),
            $linha['departamento_id'] === null ? null : (int) $linha['departamento_id'],
            (bool) $linha['funcionario_desligado'],
        );
    }
}
