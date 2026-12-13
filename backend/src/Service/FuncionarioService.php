<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\Ausencia;
use App\Domain\Cpf;
use App\Domain\Funcionario;
use App\Domain\FuncionarioValidatorInterface;
use App\Domain\Situacao;
use App\Exception\ConflitoException;
use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Repository\AusenciaRepository;
use App\Repository\CargoRepository;
use App\Repository\DepartamentoRepository;
use App\Repository\FiltroFuncionarios;
use App\Repository\FuncionarioRepository;
use App\Repository\Pagina;
use DateTimeImmutable;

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
        private readonly DepartamentoRepository $departamentos,
        private readonly CargoRepository $cargos,
        private readonly AusenciaRepository $ausencias,
        private readonly string $hoje = '',
    ) {
    }

    /** AAAA-MM-DD; os testes fixam a data pelo construtor. */
    public function hoje(): string
    {
        return $this->hoje !== '' ? $this->hoje : (new DateTimeImmutable('today'))->format('Y-m-d');
    }

    /**
     * Férias ou afastamento em andamento hoje, por id de funcionário, para a
     * listagem mostrar "De férias até 10/07".
     *
     * @param Funcionario[] $funcionarios
     * @return array<int, Ausencia>
     */
    public function ausenciasEmAndamento(array $funcionarios): array
    {
        return $this->ausencias->emAndamento(
            array_map(static fn (Funcionario $f): int => (int) $f->id(), $funcionarios),
            $this->hoje(),
        );
    }

    /**
     * Nomes de departamentos e cargos por id, para a resposta da API mostrar
     * "Financeiro" e não só o número. As duas tabelas são pequenas.
     *
     * @return array{departamentos: array<int, string>, cargos: array<int, string>}
     */
    public function rotulos(): array
    {
        $nomes = static fn (array $itens): array => array_column(
            array_map(static fn (object $item): array => [$item->id, $item->nome], $itens),
            1,
            0,
        );

        return [
            'departamentos' => $nomes($this->departamentos->todos()),
            'cargos' => $nomes($this->cargos->todos()),
        ];
    }

    /**
     * @param array<string, mixed> $parametros busca, situacao, pagina e por_pagina (query string)
     * @param bool $restrito sem desligados e sem busca por CPF (quem não é do RH)
     */
    public function listar(array $parametros = [], bool $restrito = false): Pagina
    {
        $filtro = $this->filtro($parametros);

        return $this->repository->listar($restrito ? $filtro->restrito() : $filtro);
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

        $data = (string) $resultado->dados()['data_desligamento'];
        $ultima = $this->ausencias->ultima($id);

        if ($ultima !== null && $ultima->dataFim > $data) {
            throw new ValidationException(['data_desligamento' => sprintf(
                'Há uma ausência registrada até %s (%s). Ajuste ou exclua essa ausência antes de desligar nesta data.',
                Ausencia::formatar($ultima->dataFim),
                $ultima->descricao(),
            )]);
        }

        $desligado = $atual->desligar($data);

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

        $departamentoId = $this->filtroDeId($parametros, 'departamento_id', $erros, 'O departamento do filtro é inválido.');
        $cargoId = $this->filtroDeId($parametros, 'cargo_id', $erros, 'O cargo do filtro é inválido.');

        if ($erros !== []) {
            throw new ValidationException($erros);
        }

        return new FiltroFuncionarios(trim($busca), $situacao, (int) $pagina, (int) $porPagina, $departamentoId, $cargoId);
    }

    /**
     * @param array<string, mixed>  $parametros
     * @param array<string, string> $erros
     */
    private function filtroDeId(array $parametros, string $campo, array &$erros, string $mensagem): ?int
    {
        $valor = $parametros[$campo] ?? '';

        if ($valor === '') {
            return null;
        }

        $id = $this->inteiro($valor);

        if ($id === null || $id < 1) {
            $erros[$campo] = $mensagem;

            return null;
        }

        return $id;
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

        $resultado = $this->validarVinculos($resultado);

        // Mudar a admissão para depois de uma ausência já registrada deixaria
        // férias anteriores à contratação.
        if ($idIgnorado !== null && !isset($resultado->erros()['data_admissao'])) {
            $primeira = $this->ausencias->primeira($idIgnorado);

            if ($primeira !== null && $primeira->dataInicio < $normalizados['data_admissao']) {
                $resultado = $resultado->comErro('data_admissao', sprintf(
                    'A admissão não pode ser posterior à primeira ausência registrada (%s).',
                    $primeira->descricao(),
                ));
            }
        }

        if (!$resultado->valido()) {
            throw new ValidationException($resultado->erros());
        }

        return $normalizados;
    }

    /**
     * Departamento e cargo precisam existir, e o salário precisa caber na
     * faixa do cargo. Só confere o que o validador já aceitou no formato.
     */
    private function validarVinculos(\App\Domain\ValidationResult $resultado): \App\Domain\ValidationResult
    {
        $erros = $resultado->erros();
        $dados = $resultado->dados();

        if (!isset($erros['departamento_id']) && $this->departamentos->buscar($dados['departamento_id']) === null) {
            $resultado = $resultado->comErro('departamento_id', 'O departamento selecionado não existe.');
        }

        if (isset($erros['cargo_id'])) {
            return $resultado;
        }

        $cargo = $this->cargos->buscar($dados['cargo_id']);

        if ($cargo === null) {
            return $resultado->comErro('cargo_id', 'O cargo selecionado não existe.');
        }

        if (!isset($erros['salario']) && !$cargo->aceitaSalario($dados['salario_centavos'])) {
            $resultado = $resultado->comErro('salario', $cargo->mensagemDeFaixa());
        }

        return $resultado;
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
            $dados['departamento_id'],
            $dados['cargo_id'],
            $dados['salario_centavos'],
            $dados['data_admissao'],
            Situacao::from($dados['situacao']),
        );
    }
}
