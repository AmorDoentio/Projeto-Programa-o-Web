<?php

declare(strict_types=1);

namespace App\Http;

use App\Exception\ConflitoException;
use App\Exception\HttpException;
use App\Exception\MethodNotAllowedException;
use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Service\FuncionarioService;
use PDOException;
use Throwable;

/**
 * Traduz exceções em respostas HTTP.
 * É o único lugar que conhece o formato JSON de erro: as exceções de negócio
 * (NotFoundException, ValidationException) carregam apenas dados semânticos e
 * não sabem qual status HTTP lhes corresponde. Também é aqui que a recusa do
 * banco (SQLSTATE 23000) vira 409 — e só vira cpf_conflict ou email_conflict
 * quando a restrição violada é realmente a desse campo.
 */
final class ErrorHandler
{
    /** Coluna UNIQUE => [código do erro, mensagem]. */
    private const CAMPOS_UNICOS = [
        'cpf' => ['cpf_conflict', FuncionarioService::MENSAGEM_CPF_DUPLICADO],
        'email' => ['email_conflict', FuncionarioService::MENSAGEM_EMAIL_DUPLICADO],
    ];

    public function toResponse(Throwable $exception): Response
    {
        if ($exception instanceof ValidationException) {
            return $this->validationResponse($exception);
        }

        if ($exception instanceof NotFoundException) {
            return $this->notFoundResponse($exception);
        }

        if ($exception instanceof ConflitoException) {
            return Response::json([
                'error' => [
                    'code' => $exception->codigo(),
                    'message' => $exception->getMessage(),
                ],
            ], 409);
        }

        if ($exception instanceof PDOException && $this->isIntegrityViolation($exception)) {
            return $this->integrityResponse($exception);
        }

        if (!$exception instanceof HttpException) {
            error_log(sprintf('[api] %s: %s', $exception::class, $exception->getMessage()));

            return Response::json([
                'error' => [
                    'code' => 'internal_error',
                    'message' => 'Erro interno do servidor.',
                ],
            ], 500);
        }

        return Response::json(
            ['error' => $this->payload($exception)],
            $exception->status(),
            $this->headersFor($exception),
        );
    }

    private function validationResponse(ValidationException $exception): Response
    {
        return Response::json([
            'error' => [
                'code' => 'validation_error',
                'message' => $exception->getMessage(),
                'fields' => $exception->fields(),
            ],
        ], 422);
    }

    private function notFoundResponse(NotFoundException $exception): Response
    {
        return Response::json([
            'error' => [
                'code' => 'not_found',
                'message' => $exception->getMessage(),
            ],
        ], 404);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(HttpException $exception): array
    {
        return [
            'code' => $exception->errorCode(),
            'message' => $exception->getMessage(),
        ];
    }

    /**
     * SQLSTATE 23000 cobre qualquer violação de integridade (UNIQUE, NOT NULL,
     * FOREIGN KEY, CHECK). Só as UNIQUE de cpf e e-mail têm tradução
     * específica; as demais recebem uma mensagem genérica, em vez de culpar
     * um campo que não tem nada a ver.
     */
    private function isIntegrityViolation(PDOException $exception): bool
    {
        return (string) $exception->getCode() === '23000';
    }

    private function integrityResponse(PDOException $exception): Response
    {
        // Gatilho da migração 003: dois pedidos simultâneos gravando períodos
        // que se sobrepõem. O serviço já barra o caso comum com 422.
        if (str_contains($exception->getMessage(), 'ausencia_sobreposta')) {
            return Response::json([
                'error' => [
                    'code' => 'ausencia_sobreposta',
                    'message' => 'O período se sobrepõe a outra ausência deste funcionário.',
                    'fields' => ['data_inicio' => 'O período se sobrepõe a outra ausência deste funcionário.'],
                ],
            ], 409);
        }

        foreach (self::CAMPOS_UNICOS as $campo => [$codigo, $mensagem]) {
            if ($this->isUniqueViolation($exception, $campo)) {
                return Response::json([
                    'error' => [
                        'code' => $codigo,
                        'message' => $mensagem,
                        'fields' => [$campo => $mensagem],
                    ],
                ], 409);
            }
        }

        error_log(sprintf('[api] integridade: %s', $exception->getMessage()));

        return Response::json([
            'error' => [
                'code' => 'integrity_conflict',
                'message' => 'A operação viola uma restrição de integridade do banco de dados.',
            ],
        ], 409);
    }

    /**
     * A restrição UNIQUE falando: o valor chegou duas vezes ao banco.
     * O serviço já barra o caso comum com 422; este ramo cobre a corrida
     * entre a consulta e o INSERT. A mensagem do MariaDB cita o nome do
     * índice ("Duplicate entry '...' for key 'uq_funcionarios_cpf'").
     */
    private function isUniqueViolation(PDOException $exception, string $campo): bool
    {
        $mensagem = strtolower($exception->getMessage());

        return preg_match('/(?<![a-z])' . preg_quote($campo, '/') . '(?![a-z])/', $mensagem) === 1
            && (str_contains($mensagem, 'unique') || str_contains($mensagem, 'duplicate'));
    }

    /**
     * @return array<string, string>
     */
    private function headersFor(HttpException $exception): array
    {
        if ($exception instanceof MethodNotAllowedException) {
            return ['Allow' => implode(', ', $exception->allowedMethods())];
        }

        return [];
    }
}
