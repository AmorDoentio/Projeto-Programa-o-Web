<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use App\Domain\Funcionario;
use App\Domain\Texto;
use App\Repository\FiltroFuncionarios;
use App\Repository\FuncionarioRepository;
use App\Repository\Pagina;

/**
 * A segunda implementação de FuncionarioRepository: a mesma coleção, sem SQL.
 *
 * Vive junto dos testes porque é um dublê, e existe para provar que as
 * promessas da interface não dependem do banco (LSP). O que copiamos do
 * SQLite é o que a interface e o esquema já prometem: a ordem por nome sem
 * acento nem maiúscula (id como desempate), a busca por nome ou CPF, e CPF e
 * e-mail únicos. Sem isso o dublê seria mais permissivo que o original, e um
 * dublê permissivo esconde falha em vez de revelar.
 */
final class FuncionarioRepositoryEmMemoria implements FuncionarioRepository
{
    /** @var array<int, Funcionario> */
    private array $funcionarios = [];

    private int $proximoId = 1;

    public function listar(FiltroFuncionarios $filtro): Pagina
    {
        $encontrados = array_values(array_filter(
            $this->funcionarios,
            static function (Funcionario $funcionario) use ($filtro): bool {
                if ($filtro->buscaPorNome() !== ''
                    && !str_contains(Texto::chaveDeBusca($funcionario->nome()), $filtro->buscaPorNome())) {
                    return false;
                }

                if ($filtro->buscaPorCpf() !== ''
                    && !str_contains($funcionario->cpf()->digitos(), $filtro->buscaPorCpf())) {
                    return false;
                }

                return $filtro->situacao === null || $funcionario->situacao() === $filtro->situacao;
            },
        ));

        usort($encontrados, static function (Funcionario $a, Funcionario $b): int {
            $porNome = strcmp(Texto::chaveDeBusca($a->nome()), Texto::chaveDeBusca($b->nome()));

            return $porNome !== 0 ? $porNome : (int) $a->id() <=> (int) $b->id();
        });

        return new Pagina(
            array_slice($encontrados, $filtro->deslocamento(), $filtro->porPagina),
            count($encontrados),
            $filtro->pagina,
            $filtro->porPagina,
        );
    }

    public function buscar(int $id): ?Funcionario
    {
        return $this->funcionarios[$id] ?? null;
    }

    public function buscarPorCpf(string $cpf): ?Funcionario
    {
        foreach ($this->funcionarios as $funcionario) {
            if ($funcionario->cpf()->digitos() === $cpf) {
                return $funcionario;
            }
        }

        return null;
    }

    public function buscarPorEmail(string $email): ?Funcionario
    {
        foreach ($this->funcionarios as $funcionario) {
            if (strcasecmp($funcionario->email(), $email) === 0) {
                return $funcionario;
            }
        }

        return null;
    }

    public function criar(Funcionario $funcionario): Funcionario
    {
        $this->recusarRepetidos($funcionario);

        $gravado = $funcionario->comId($this->proximoId++);
        $this->funcionarios[(int) $gravado->id()] = $gravado;

        return $gravado;
    }

    public function atualizar(Funcionario $funcionario): bool
    {
        $id = (int) $funcionario->id();

        if (!isset($this->funcionarios[$id])) {
            return false;
        }

        $this->recusarRepetidos($funcionario, $id);
        $this->funcionarios[$id] = $funcionario;

        return true;
    }

    public function remover(int $id): bool
    {
        if (!isset($this->funcionarios[$id])) {
            return false;
        }

        unset($this->funcionarios[$id]);

        return true;
    }

    /**
     * As promessas que não vêm da interface, e sim do esquema: cpf e email
     * UNIQUE. Lança o mesmo tipo de erro do PDO para que o contrato valha nos
     * dois.
     */
    private function recusarRepetidos(Funcionario $funcionario, int $ignorarId = 0): void
    {
        $mesmoCpf = $this->buscarPorCpf($funcionario->cpf()->digitos());

        if ($mesmoCpf !== null && (int) $mesmoCpf->id() !== $ignorarId) {
            throw new PDOException('UNIQUE constraint failed: funcionarios.cpf', 23000);
        }

        $mesmoEmail = $this->buscarPorEmail($funcionario->email());

        if ($mesmoEmail !== null && (int) $mesmoEmail->id() !== $ignorarId) {
            throw new PDOException('UNIQUE constraint failed: funcionarios.email', 23000);
        }
    }
}
