<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Funcionario;

/**
 * Contrato de persistência. O serviço depende desta abstração,
 * permitindo trocar de banco (SQLite, MariaDB, MySQL) sem alterar as regras de negócio.
 */
interface FuncionarioRepository
{
    /**
     * Página da listagem, ordenada por nome (sem diferenciar acentos nem
     * maiúsculas), com o id como desempate.
     */
    public function listar(FiltroFuncionarios $filtro): Pagina;

    public function buscar(int $id): ?Funcionario;

    public function buscarPorCpf(string $cpf): ?Funcionario;

    /** Comparação sem diferenciar maiúsculas. */
    public function buscarPorEmail(string $email): ?Funcionario;

    public function criar(Funcionario $funcionario): Funcionario;

    /**
     * @return bool true quando o registro existia e foi alterado
     */
    public function atualizar(Funcionario $funcionario): bool;

    /**
     * @return bool true quando o registro existia e foi removido
     */
    public function remover(int $id): bool;
}
