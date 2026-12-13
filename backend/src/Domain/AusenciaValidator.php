<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * Formato e limites de uma ausência, sem consultar o banco. O que depende
 * do funcionário (admissão, desligamento, sobreposição) fica no serviço.
 * Mesmas regras e mensagens em frontend/public/js/validador.js.
 */
final class AusenciaValidator
{
    public const OBSERVACAO_MAXIMO = 255;

    /** Ninguém agenda férias para daqui a cinco anos: barra datas digitadas errado. */
    public const ANTECEDENCIA_MAXIMA = '+1 year';

    private readonly DateTimeImmutable $hoje;

    public function __construct(?DateTimeImmutable $hoje = null)
    {
        $this->hoje = ($hoje ?? new DateTimeImmutable('today'))->setTime(0, 0);
    }

    public function hoje(): string
    {
        return $this->hoje->format('Y-m-d');
    }

    /**
     * @param array<string, mixed> $dados tipo, data_inicio, data_fim, observacao
     */
    public function validar(array $dados): ValidationResult
    {
        $tipoInformado = $this->texto($dados, 'tipo');
        $inicio = $this->texto($dados, 'data_inicio');
        $fim = $this->texto($dados, 'data_fim');
        $observacao = $this->texto($dados, 'observacao');
        $tipo = TipoAusencia::tryFrom($tipoInformado);

        $erros = [
            'tipo' => $this->erroDeTipo($dados, 'tipo') ?? match (true) {
                $tipoInformado === '' => 'Selecione o tipo de ausência.',
                $tipo === null => 'O tipo deve ser ' . TipoAusencia::valores() . '.',
                default => null,
            },
            'data_inicio' => $this->erroDeTipo($dados, 'data_inicio') ?? $this->validarData($inicio, 'A data de início'),
            'data_fim' => $this->erroDeTipo($dados, 'data_fim') ?? $this->validarData($fim, 'A data de fim'),
            'observacao' => $this->erroDeTipo($dados, 'observacao')
                ?? (Texto::tamanho($observacao) > self::OBSERVACAO_MAXIMO
                    ? sprintf('A observação deve ter no máximo %d caracteres.', self::OBSERVACAO_MAXIMO)
                    : null),
        ];

        if ($erros['data_inicio'] === null && Data::ler($inicio) > $this->hoje->modify(self::ANTECEDENCIA_MAXIMA)) {
            $erros['data_inicio'] = 'A data de início pode ser de no máximo um ano a partir de hoje.';
        }

        if ($erros['data_inicio'] === null && $erros['data_fim'] === null) {
            $dias = Ausencia::diasEntre($inicio, $fim);

            if ($dias < 1) {
                $erros['data_fim'] = 'A data de fim não pode ser anterior à data de início.';
            } elseif ($tipo !== null && $dias > $tipo->maximoDias()) {
                $erros['data_fim'] = $tipo === TipoAusencia::Ferias
                    ? sprintf('As férias podem ter no máximo %d dias por período (este tem %d).', $tipo->maximoDias(), $dias)
                    : sprintf('Um afastamento pode ter no máximo %d dias por registro (este tem %d).', $tipo->maximoDias(), $dias);
            }
        }

        return new ValidationResult(
            ['tipo' => $tipo?->value ?? '', 'data_inicio' => $inicio, 'data_fim' => $fim, 'observacao' => $observacao],
            array_filter($erros, static fn (?string $erro): bool => $erro !== null),
        );
    }

    /**
     * @param array<string, mixed> $dados
     */
    private function texto(array $dados, string $campo): string
    {
        $valor = $dados[$campo] ?? '';

        return is_string($valor) ? Texto::normalizarEspacos(Texto::nfc($valor)) : '';
    }

    /**
     * @param array<string, mixed> $dados
     */
    private function erroDeTipo(array $dados, string $campo): ?string
    {
        $valor = $dados[$campo] ?? null;

        return $valor === null || is_string($valor) ? null : sprintf('O campo %s deve ser um texto.', $campo);
    }

    /** $rotulo já vem com o artigo: "A data de início". */
    private function validarData(string $data, string $rotulo): ?string
    {
        if ($data === '') {
            return $rotulo . ' é obrigatória.';
        }

        if (Data::ler($data) === null) {
            return $rotulo . ' é inválida. Use o formato AAAA-MM-DD.';
        }

        return null;
    }
}
