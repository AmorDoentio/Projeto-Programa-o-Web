<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\Ausencia;
use App\Domain\AusenciaValidator;
use App\Domain\Funcionario;
use App\Domain\TipoAusencia;
use App\Exception\ConflitoException;
use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Repository\AusenciaRepository;
use App\Repository\FiltroAusencias;
use App\Repository\FuncionarioRepository;
use App\Repository\Pagina;

/**
 * Férias e afastamentos.
 *
 * Regras: o período não começa antes da admissão, não se sobrepõe a outro
 * do mesmo funcionário, férias têm no máximo 30 dias e funcionário desligado
 * não recebe nem altera ausências (o que ele tinha fica como histórico).
 */
final class AusenciaService
{
    public const MENSAGEM_NAO_ENCONTRADA = 'Ausência não encontrada.';

    public function __construct(
        private readonly AusenciaRepository $repository,
        private readonly FuncionarioRepository $funcionarios,
        private readonly AusenciaValidator $validator = new AusenciaValidator(),
    ) {
    }

    public function hoje(): string
    {
        return $this->validator->hoje();
    }

    /**
     * @param array<string, mixed> $parametros funcionario_id, tipo, situacao, pagina, por_pagina
     * @param int|null $somenteDepartamento restringe à equipe (gestor)
     * @param int|null $somenteFuncionario restringe a uma pessoa (o próprio funcionário)
     */
    public function listar(array $parametros = [], ?int $somenteDepartamento = null, ?int $somenteFuncionario = null): Pagina
    {
        $filtro = $this->filtro($parametros);

        if ($somenteDepartamento !== null) {
            $filtro = $filtro->doDepartamento($somenteDepartamento);
        }

        if ($somenteFuncionario !== null) {
            $filtro = $filtro->doFuncionario($somenteFuncionario);
        }

        return $this->repository->listar($filtro);
    }

    /**
     * @param array<string, mixed> $parametros
     */
    public function listarDoFuncionario(int $funcionarioId, array $parametros = []): Pagina
    {
        $this->funcionario($funcionarioId);

        return $this->listar(['funcionario_id' => (string) $funcionarioId] + $parametros);
    }

    public function buscar(int $id): Ausencia
    {
        return $this->repository->buscar($id) ?? throw new NotFoundException(self::MENSAGEM_NAO_ENCONTRADA);
    }

    /**
     * @param array<string, mixed> $dados
     */
    public function criar(int $funcionarioId, array $dados): Ausencia
    {
        $funcionario = $this->funcionario($funcionarioId);

        if ($funcionario->desligado()) {
            throw new ConflitoException(
                'funcionario_desligado',
                'Funcionário desligado não recebe novas férias ou afastamentos.',
            );
        }

        return $this->repository->criar($this->validar($funcionario, $dados, null));
    }

    /**
     * @param array<string, mixed> $dados
     */
    public function atualizar(int $id, array $dados): Ausencia
    {
        $atual = $this->editavel($id);
        $ausencia = $this->validar($this->funcionario($atual->funcionarioId), $dados, $id)->comId($id);

        if (!$this->repository->atualizar($ausencia)) {
            throw new NotFoundException(self::MENSAGEM_NAO_ENCONTRADA);
        }

        return $this->buscar($id);
    }

    public function remover(int $id): void
    {
        $this->editavel($id);

        if (!$this->repository->remover($id)) {
            throw new NotFoundException(self::MENSAGEM_NAO_ENCONTRADA);
        }
    }

    private function editavel(int $id): Ausencia
    {
        $atual = $this->buscar($id);

        if ($atual->funcionarioDesligado) {
            throw new ConflitoException(
                'funcionario_desligado',
                'As férias e afastamentos de um funcionário desligado ficam no histórico e não podem ser alterados.',
            );
        }

        return $atual;
    }

    /** O funcionário (404 se não existe); o controller confere a permissão por ele. */
    public function funcionario(int $id): Funcionario
    {
        return $this->funcionarios->buscar($id)
            ?? throw new NotFoundException(FuncionarioService::MENSAGEM_NAO_ENCONTRADO);
    }

    /**
     * @param array<string, mixed> $dados
     */
    private function validar(Funcionario $funcionario, array $dados, ?int $ignorarId): Ausencia
    {
        $resultado = $this->validator->validar($dados);
        $erros = $resultado->erros();
        $normalizados = $resultado->dados();

        if (!isset($erros['data_inicio']) && $normalizados['data_inicio'] < $funcionario->dataAdmissao()) {
            $resultado = $resultado->comErro('data_inicio', sprintf(
                'A ausência não pode começar antes da admissão (%s).',
                Ausencia::formatar($funcionario->dataAdmissao()),
            ));
        }

        // Sobreposição só com o período inteiro válido: com uma data errada, a
        // comparação não diria nada útil.
        if (!isset($resultado->erros()['data_inicio']) && !isset($resultado->erros()['data_fim'])) {
            $outra = $this->repository->sobreposta(
                (int) $funcionario->id(),
                $normalizados['data_inicio'],
                $normalizados['data_fim'],
                $ignorarId,
            );

            if ($outra !== null) {
                $resultado = $resultado->comErro(
                    'data_inicio',
                    sprintf('O período se sobrepõe a outra ausência: %s.', $outra->descricao()),
                );
            }
        }

        if (!$resultado->valido()) {
            throw new ValidationException($resultado->erros());
        }

        return new Ausencia(
            null,
            (int) $funcionario->id(),
            TipoAusencia::from($normalizados['tipo']),
            $normalizados['data_inicio'],
            $normalizados['data_fim'],
            $normalizados['observacao'],
            $funcionario->nome(),
        );
    }

    /**
     * @param array<string, mixed> $parametros
     */
    private function filtro(array $parametros): FiltroAusencias
    {
        $erros = [];
        $inteiro = static fn (mixed $v): ?int => is_string($v) && preg_match('/^\d{1,9}$/', $v) === 1 ? (int) $v : (is_int($v) ? $v : null);

        $funcionarioId = null;
        if (($parametros['funcionario_id'] ?? '') !== '') {
            $funcionarioId = $inteiro($parametros['funcionario_id']);
            if ($funcionarioId === null || $funcionarioId < 1) {
                $erros['funcionario_id'] = 'O funcionário do filtro é inválido.';
            }
        }

        $tipo = null;
        if (($parametros['tipo'] ?? '') !== '') {
            $tipo = is_string($parametros['tipo']) ? TipoAusencia::tryFrom($parametros['tipo']) : null;
            if ($tipo === null) {
                $erros['tipo'] = 'O tipo deve ser ' . TipoAusencia::valores() . '.';
            }
        }

        $situacao = $parametros['situacao'] ?? '';
        if ($situacao !== '' && !in_array($situacao, FiltroAusencias::SITUACOES, true)) {
            $erros['situacao'] = 'A situação deve ser "atuais", "agendada", "em_andamento" ou "concluida".';
        }

        $pagina = $inteiro($parametros['pagina'] ?? '1');
        if ($pagina === null || $pagina < 1) {
            $erros['pagina'] = 'A página deve ser um número inteiro a partir de 1.';
        }

        $porPagina = $inteiro($parametros['por_pagina'] ?? (string) FiltroAusencias::POR_PAGINA_PADRAO);
        if ($porPagina === null || $porPagina < 1 || $porPagina > FiltroAusencias::POR_PAGINA_MAXIMO) {
            $erros['por_pagina'] = sprintf(
                'A quantidade por página deve ser um número entre 1 e %d.',
                FiltroAusencias::POR_PAGINA_MAXIMO,
            );
        }

        if ($erros !== []) {
            throw new ValidationException($erros);
        }

        return new FiltroAusencias(
            $this->hoje(),
            $funcionarioId,
            $tipo,
            $situacao === '' ? null : (string) $situacao,
            (int) $pagina,
            (int) $porPagina,
        );
    }
}
