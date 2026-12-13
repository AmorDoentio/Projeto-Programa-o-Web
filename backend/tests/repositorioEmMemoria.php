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
 * MariaDB é o que a interface e o esquema já prometem: a ordem por nome sem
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
                if ($filtro->semResultado() || ($filtro->restrito && $funcionario->desligado())) {
                    return false;
                }

                if ($filtro->buscaPorNome() !== ''
                    && !str_contains(Texto::chaveDeBusca($funcionario->nome()), $filtro->buscaPorNome())) {
                    return false;
                }

                if ($filtro->buscaPorCpf() !== ''
                    && !str_contains($funcionario->cpf()->digitos(), $filtro->buscaPorCpf())) {
                    return false;
                }

                if ($filtro->departamentoId !== null && $funcionario->departamentoId() !== $filtro->departamentoId) {
                    return false;
                }

                if ($filtro->cargoId !== null && $funcionario->cargoId() !== $filtro->cargoId) {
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

/**
 * Dublês mínimos de departamentos e cargos para os testes do serviço de
 * funcionários: o que ele usa é buscar() e todos(). As regras de exclusão e de
 * faixa são testadas contra o MariaDB (grupos/cadastros.php).
 */
final class DepartamentoRepositoryEmMemoria implements App\Repository\DepartamentoRepository
{
    /** @param array<int, App\Domain\Departamento> $itens */
    public function __construct(private array $itens = [])
    {
    }

    public function todos(): array
    {
        return array_values($this->itens);
    }

    public function buscar(int $id): ?App\Domain\Departamento
    {
        return $this->itens[$id] ?? null;
    }

    public function buscarPorNome(string $nome): ?App\Domain\Departamento
    {
        foreach ($this->itens as $item) {
            if (strcasecmp($item->nome, $nome) === 0) {
                return $item;
            }
        }

        return null;
    }

    public function criar(App\Domain\Departamento $departamento): App\Domain\Departamento
    {
        $criado = $departamento->comId(count($this->itens) + 1);
        $this->itens[(int) $criado->id] = $criado;

        return $criado;
    }

    public function atualizar(App\Domain\Departamento $departamento): bool
    {
        $this->itens[(int) $departamento->id] = $departamento;

        return true;
    }

    public function remover(int $id): bool
    {
        unset($this->itens[$id]);

        return true;
    }

    public function contarFuncionarios(int $id): int
    {
        return 0;
    }

    public function contarAtivos(): array
    {
        return [];
    }
}

final class CargoRepositoryEmMemoria implements App\Repository\CargoRepository
{
    /** @param array<int, App\Domain\Cargo> $itens */
    public function __construct(private array $itens = [])
    {
    }

    public function todos(): array
    {
        return array_values($this->itens);
    }

    public function buscar(int $id): ?App\Domain\Cargo
    {
        return $this->itens[$id] ?? null;
    }

    public function buscarPorNome(string $nome): ?App\Domain\Cargo
    {
        foreach ($this->itens as $item) {
            if (strcasecmp($item->nome, $nome) === 0) {
                return $item;
            }
        }

        return null;
    }

    public function criar(App\Domain\Cargo $cargo): App\Domain\Cargo
    {
        $criado = $cargo->comId(count($this->itens) + 1);
        $this->itens[(int) $criado->id] = $criado;

        return $criado;
    }

    public function atualizar(App\Domain\Cargo $cargo): bool
    {
        $this->itens[(int) $cargo->id] = $cargo;

        return true;
    }

    public function remover(int $id): bool
    {
        unset($this->itens[$id]);

        return true;
    }

    public function contarFuncionarios(int $id): int
    {
        return 0;
    }

    public function contarAtivos(): array
    {
        return [];
    }

    public function contarForaDaFaixa(int $id, int $minimoCentavos, int $maximoCentavos): int
    {
        return 0;
    }
}

/**
 * Dublê mínimo de AusenciaRepository para o teste do FuncionarioService:
 * guarda as ausências num array, sem regra nenhuma (as regras são do serviço
 * e do banco, testadas em grupos/ausencias.php contra o MariaDB).
 */
final class AusenciaRepositoryEmMemoria implements App\Repository\AusenciaRepository
{
    /** @var array<int, App\Domain\Ausencia> */
    private array $itens = [];

    public function listar(App\Repository\FiltroAusencias $filtro): Pagina
    {
        $itens = array_values(array_filter(
            $this->itens,
            static fn (App\Domain\Ausencia $a): bool => $filtro->funcionarioId === null || $a->funcionarioId === $filtro->funcionarioId,
        ));

        return new Pagina($itens, count($itens), 1, max(1, count($itens)));
    }

    public function buscar(int $id): ?App\Domain\Ausencia
    {
        return $this->itens[$id] ?? null;
    }

    public function criar(App\Domain\Ausencia $ausencia): App\Domain\Ausencia
    {
        $nova = $ausencia->comId(count($this->itens) + 1);
        $this->itens[(int) $nova->id] = $nova;

        return $nova;
    }

    public function atualizar(App\Domain\Ausencia $ausencia): bool
    {
        if (!isset($this->itens[(int) $ausencia->id])) {
            return false;
        }

        $this->itens[(int) $ausencia->id] = $ausencia;

        return true;
    }

    public function remover(int $id): bool
    {
        $existia = isset($this->itens[$id]);
        unset($this->itens[$id]);

        return $existia;
    }

    public function sobreposta(int $funcionarioId, string $inicio, string $fim, ?int $ignorarId = null): ?App\Domain\Ausencia
    {
        foreach ($this->itens as $a) {
            if ($a->funcionarioId === $funcionarioId && $a->id !== $ignorarId && $a->dataInicio <= $fim && $inicio <= $a->dataFim) {
                return $a;
            }
        }

        return null;
    }

    public function primeira(int $funcionarioId): ?App\Domain\Ausencia
    {
        $dele = array_filter($this->itens, static fn ($a): bool => $a->funcionarioId === $funcionarioId);
        usort($dele, static fn ($a, $b): int => strcmp($a->dataInicio, $b->dataInicio));

        return $dele[0] ?? null;
    }

    public function ultima(int $funcionarioId): ?App\Domain\Ausencia
    {
        $dele = array_filter($this->itens, static fn ($a): bool => $a->funcionarioId === $funcionarioId);
        usort($dele, static fn ($a, $b): int => strcmp($b->dataFim, $a->dataFim));

        return $dele[0] ?? null;
    }

    public function emAndamento(array $funcionarioIds, string $hoje): array
    {
        $resultado = [];

        foreach ($this->itens as $a) {
            if (in_array($a->funcionarioId, $funcionarioIds, true) && $a->dataInicio <= $hoje && $hoje <= $a->dataFim) {
                $resultado[$a->funcionarioId] = $a;
            }
        }

        return $resultado;
    }
}
