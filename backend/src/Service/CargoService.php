<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\CadastroValidator;
use App\Domain\Cargo;
use App\Exception\ConflitoException;
use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Repository\CargoRepository;

/**
 * Cadastro de cargos e suas faixas salariais. Nome único; a faixa não pode
 * ser alterada de forma a deixar um funcionário ativo ou afastado fora dela;
 * não exclui cargo com funcionário vinculado.
 */
final class CargoService
{
    public const MENSAGEM_NOME_DUPLICADO = 'Já existe um cargo com este nome.';
    public const MENSAGEM_NAO_ENCONTRADO = 'Cargo não encontrado.';

    public function __construct(
        private readonly CargoRepository $repository,
        private readonly CadastroValidator $validator = new CadastroValidator(),
    ) {
    }

    /**
     * @return array{0: Cargo[], 1: array<int, int>} cargos e ativos por id
     */
    public function listar(): array
    {
        return [$this->repository->todos(), $this->repository->contarAtivos()];
    }

    public function buscar(int $id): Cargo
    {
        return $this->repository->buscar($id) ?? throw new NotFoundException(self::MENSAGEM_NAO_ENCONTRADO);
    }

    /**
     * @param array<string, mixed> $dados
     */
    public function criar(array $dados): Cargo
    {
        return $this->repository->criar($this->montar(null, $this->validar($dados, null)));
    }

    /**
     * @param array<string, mixed> $dados
     */
    public function atualizar(int $id, array $dados): Cargo
    {
        $this->buscar($id);
        $cargo = $this->montar($id, $this->validar($dados, $id));

        $foraDaFaixa = $this->repository->contarForaDaFaixa(
            $id,
            $cargo->salarioMinimoCentavos,
            $cargo->salarioMaximoCentavos,
        );

        if ($foraDaFaixa > 0) {
            throw new ConflitoException('faixa_salarial_em_uso', sprintf(
                'A nova faixa deixaria %s fora dela. Ajuste esses salários antes de mudar a faixa.',
                $foraDaFaixa === 1 ? '1 funcionário ativo ou afastado' : "$foraDaFaixa funcionários ativos ou afastados",
            ));
        }

        if (!$this->repository->atualizar($cargo)) {
            throw new NotFoundException(self::MENSAGEM_NAO_ENCONTRADO);
        }

        return $cargo;
    }

    public function remover(int $id): void
    {
        $this->buscar($id);
        $vinculados = $this->repository->contarFuncionarios($id);

        if ($vinculados > 0) {
            throw new ConflitoException('cargo_em_uso', sprintf(
                'Não é possível excluir: %s com este cargo (contando os desligados, que ficam no histórico).',
                $vinculados === 1 ? 'há 1 funcionário' : "há $vinculados funcionários",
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
        $resultado = $this->validator->validarCargo($dados);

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

    /**
     * @param array<string, mixed> $dados
     */
    private function montar(?int $id, array $dados): Cargo
    {
        return new Cargo($id, $dados['nome'], $dados['salario_minimo_centavos'], $dados['salario_maximo_centavos']);
    }
}
