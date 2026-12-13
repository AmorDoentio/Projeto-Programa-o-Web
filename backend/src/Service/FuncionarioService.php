<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\Cpf;
use App\Domain\Funcionario;
use App\Domain\FuncionarioValidatorInterface;
use App\Domain\Situacao;
use App\Exception\ConflitoException;
use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Repository\FiltroFuncionarios;
use App\Repository\FuncionarioRepository;
use App\Repository\Pagina;

/**
 * Regras de negócio do cadastro de funcionários.
 * Não conhece HTTP (não lê $_GET, não monta JSON).
 *
 * Desligar não apaga: o cadastro fica com a situação "desligado" e a data,
 * e não pode mais ser alterado nem excluído. Excluir existe só para corrigir
 * um cadastro feito por engano.
 */
final class FuncionarioService
{
    /** Mesma frase no 422 (pré-checagem) e no 409 (UNIQUE do banco). */
    public const MENSAGEM_CPF_DUPLICADO = 'Já existe um funcionário cadastrado com este CPF.';
    public const MENSAGEM_EMAIL_DUPLICADO = 'Já existe um funcionário cadastrado com este e-mail.';
    public const MENSAGEM_NAO_ENCONTRADO = 'Funcionário não encontrado.';
    public const BUSCA_MAXIMO = 100;

    public function __construct(
        private readonly FuncionarioRepository $repository,
        private readonly FuncionarioValidatorInterface $validator,
    ) {
    }

    /**
     * @param array<string, mixed> $parametros busca, situacao, pagina e por_pagina (query string)
     */
    public function listar(array $parametros = []): Pagina
    {
        return $this->repository->listar($this->filtro($parametros));
    }

    public function buscar(int $id): Funcionario
    {
        $funcionario = $this->repository->buscar($id);

        if ($funcionario === null) {
            throw new NotFoundException(self::MENSAGEM_NAO_ENCONTRADO);
        }

        return $funcionario;
    }

    /**
     * @param array<string, mixed> $dados
     */
    public function criar(array $dados): Funcionario
    {
        return $this->repository->criar($this->montar(null, $this->validar($dados, null)));
    }

    /**
     * @param array<string, mixed> $dados
     */
    public function atualizar(int $id, array $dados): Funcionario
    {
        // 404 antes de validar: recurso inexistente é o erro mais específico.
        $atual = $this->buscar($id);

        if ($atual->desligado()) {
            throw new ConflitoException(
                'funcionario_desligado',
                'Funcionário desligado não pode ser alterado: o cadastro é mantido como histórico.',
            );
        }

        $funcionario = $this->montar($id, $this->validar($dados, $id));

        // O retorno bool cobre a corrida entre a leitura acima e a escrita.
        if (!$this->repository->atualizar($funcionario)) {
            throw new NotFoundException(self::MENSAGEM_NAO_ENCONTRADO);
        }

        return $funcionario;
    }

    /**
     * @param array<string, mixed> $dados data_desligamento
     */
    public function desligar(int $id, array $dados): Funcionario
    {
        $atual = $this->buscar($id);

        if ($atual->desligado()) {
            throw new ConflitoException('funcionario_desligado', 'Este funcionário já foi desligado.');
        }

        $resultado = $this->validator->validarDesligamento($dados, $atual);

        if (!$resultado->valido()) {
            throw new ValidationException($resultado->erros());
        }

        $desligado = $atual->desligar((string) $resultado->dados()['data_desligamento']);

        if (!$this->repository->atualizar($desligado)) {
            throw new NotFoundException(self::MENSAGEM_NAO_ENCONTRADO);
        }

        return $desligado;
    }

    public function remover(int $id): void
    {
        if ($this->buscar($id)->desligado()) {
            throw new ConflitoException(
                'funcionario_desligado',
                'Funcionário desligado não pode ser excluído: o cadastro é mantido como histórico.',
            );
        }

        if (!$this->repository->remover($id)) {
            throw new NotFoundException(self::MENSAGEM_NAO_ENCONTRADO);
        }
    }

    /**
     * @param array<string, mixed> $parametros
     */
    private function filtro(array $parametros): FiltroFuncionarios
    {
        $erros = [];

        $busca = $parametros['busca'] ?? '';
        if (!is_string($busca)) {
            $erros['busca'] = 'A busca deve ser um texto.';
            $busca = '';
        } elseif (mb_strlen(trim($busca)) > self::BUSCA_MAXIMO) {
            $erros['busca'] = sprintf('A busca deve ter no máximo %d caracteres.', self::BUSCA_MAXIMO);
        }

        $situacao = null;
        $situacaoInformada = $parametros['situacao'] ?? '';
        if ($situacaoInformada !== '') {
            $situacao = is_string($situacaoInformada) ? Situacao::tryFrom($situacaoInformada) : null;

            if ($situacao === null) {
                $erros['situacao'] = 'A situação deve ser "ativo", "afastado" ou "desligado".';
            }
        }

        $pagina = $this->inteiro($parametros['pagina'] ?? '1');
        if ($pagina === null || $pagina < 1) {
            $erros['pagina'] = 'A página deve ser um número inteiro a partir de 1.';
        }

        $porPagina = $this->inteiro($parametros['por_pagina'] ?? (string) FiltroFuncionarios::POR_PAGINA_PADRAO);
        if ($porPagina === null || $porPagina < 1 || $porPagina > FiltroFuncionarios::POR_PAGINA_MAXIMO) {
            $erros['por_pagina'] = sprintf(
                'A quantidade por página deve ser um número entre 1 e %d.',
                FiltroFuncionarios::POR_PAGINA_MAXIMO,
            );
        }

        if ($erros !== []) {
            throw new ValidationException($erros);
        }

        return new FiltroFuncionarios(trim($busca), $situacao, (int) $pagina, (int) $porPagina);
    }

    private function inteiro(mixed $valor): ?int
    {
        if (is_int($valor)) {
            return $valor;
        }

        return is_string($valor) && preg_match('/^\d{1,9}$/', $valor) === 1 ? (int) $valor : null;
    }

    /**
     * @param array<string, mixed> $dados
     * @return array<string, mixed>
     */
    private function validar(array $dados, ?int $idIgnorado): array
    {
        $resultado = $this->validator->validar($dados);
        $normalizados = $resultado->dados();

        // CPF e e-mail só são comparados quando o próprio campo passou na
        // validação. Erros nos outros campos não impedem a checagem: o usuário
        // vê todos os problemas na mesma resposta.
        if (!isset($resultado->erros()['cpf'])
            && $this->pertenceAOutro($this->repository->buscarPorCpf($normalizados['cpf']), $idIgnorado)) {
            $resultado = $resultado->comErro('cpf', self::MENSAGEM_CPF_DUPLICADO);
        }

        if (!isset($resultado->erros()['email'])
            && $this->pertenceAOutro($this->repository->buscarPorEmail($normalizados['email']), $idIgnorado)) {
            $resultado = $resultado->comErro('email', self::MENSAGEM_EMAIL_DUPLICADO);
        }

        if (!$resultado->valido()) {
            throw new ValidationException($resultado->erros());
        }

        return $normalizados;
    }

    private function pertenceAOutro(?Funcionario $encontrado, ?int $idIgnorado): bool
    {
        return $encontrado !== null && $encontrado->id() !== $idIgnorado;
    }

    /**
     * @param array<string, mixed> $dados
     */
    private function montar(?int $id, array $dados): Funcionario
    {
        return new Funcionario(
            $id,
            $dados['nome'],
            new Cpf($dados['cpf']),
            $dados['rg'],
            $dados['data_nascimento'],
            $dados['email'],
            $dados['telefone'],
            $dados['salario_centavos'],
            $dados['data_admissao'],
            Situacao::from($dados['situacao']),
        );
    }
}
