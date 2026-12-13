<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\CadastroValidator;
use App\Domain\Departamento;
use App\Exception\ConflitoException;
use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Repository\DepartamentoRepository;

/**
 * Cadastro de departamentos. Nome único; não exclui departamento com
 * funcionário vinculado (o banco também recusa, por chave estrangeira).
 */
final class DepartamentoService
{
    public const MENSAGEM_NOME_DUPLICADO = 'Já existe um departamento com este nome.';
    public const MENSAGEM_NAO_ENCONTRADO = 'Departamento não encontrado.';

    public function __construct(
        private readonly DepartamentoRepository $repository,
        private readonly CadastroValidator $validator = new CadastroValidator(),
    ) {
    }

    /**
     * @return array{0: Departamento[], 1: array<int, int>} departamentos e ativos por id
     */
    public function listar(): array
    {
        return [$this->repository->todos(), $this->repository->contarAtivos()];
    }

    public function buscar(int $id): Departamento
    {
        return $this->repository->buscar($id) ?? throw new NotFoundException(self::MENSAGEM_NAO_ENCONTRADO);
    }

    /**
     * @param array<string, mixed> $dados
     */
    public function criar(array $dados): Departamento
    {
        $validos = $this->validar($dados, null);

        return $this->repository->criar(new Departamento(null, $validos['nome'], $validos['descricao']));
    }

    /**
     * @param array<string, mixed> $dados
     */
    public function atualizar(int $id, array $dados): Departamento
    {
        $this->buscar($id);
        $validos = $this->validar($dados, $id);
        $departamento = new Departamento($id, $validos['nome'], $validos['descricao']);

        if (!$this->repository->atualizar($departamento)) {
            throw new NotFoundException(self::MENSAGEM_NAO_ENCONTRADO);
        }

        return $departamento;
    }

    public function remover(int $id): void
    {
        $this->buscar($id);
        $vinculados = $this->repository->contarFuncionarios($id);

        if ($vinculados > 0) {
            throw new ConflitoException('departamento_em_uso', sprintf(
                'Não é possível excluir: %s a este departamento (contando os desligados, que ficam no histórico).',
                $vinculados === 1 ? 'há 1 funcionário vinculado' : "há $vinculados funcionários vinculados",
            ));
        }

        if (!$this->repository->remover($id)) {
            throw new NotFoundException(self::MENSAGEM_NAO_ENCONTRADO);
        }
    }

    /**
     * @param array<string, mixed> $dados
     * @return array<string, mixed>
     */
    private function validar(array $dados, ?int $idIgnorado): array
    {
        $resultado = $this->validator->validarDepartamento($dados);

        if (!isset($resultado->erros()['nome'])) {
            $mesmoNome = $this->repository->buscarPorNome($resultado->dados()['nome']);

            if ($mesmoNome !== null && $mesmoNome->id !== $idIgnorado) {
                $resultado = $resultado->comErro('nome', self::MENSAGEM_NOME_DUPLICADO);
            }
        }

        if (!$resultado->valido()) {
            throw new ValidationException($resultado->erros());
        }

        return $resultado->dados();
    }
}
