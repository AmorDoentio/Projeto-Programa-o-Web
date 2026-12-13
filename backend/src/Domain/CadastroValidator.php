<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Validação dos cadastros de apoio: departamento e cargo.
 * Mesmas regras e mensagens em frontend/public/js/validador.js.
 */
final class CadastroValidator
{
    public const NOME_MINIMO = 2;
    public const NOME_MAXIMO = 80;
    public const DESCRICAO_MAXIMO = 255;

    /**
     * Começa com letra ou número; depois letras, números, espaço e a
     * pontuação comum em nomes de setor e cargo ("P&D", "TI / Suporte",
     * "Analista de RH (Pleno)").
     */
    private const PADRAO_NOME = "/^[\\p{L}\\p{N}][\\p{L}\\p{M}\\p{N} &\\/.,()'\\-]*$/u";

    /**
     * @param array<string, mixed> $dados nome, descricao
     */
    public function validarDepartamento(array $dados): ValidationResult
    {
        $nome = $this->texto($dados, 'nome');
        $descricao = $this->texto($dados, 'descricao');

        $erros = array_filter([
            'nome' => $this->erroDeTipo($dados, 'nome') ?? $this->validarNome($nome, 'O nome do departamento'),
            'descricao' => $this->erroDeTipo($dados, 'descricao')
                ?? (Texto::tamanho($descricao) > self::DESCRICAO_MAXIMO
                    ? sprintf('A descrição deve ter no máximo %d caracteres.', self::DESCRICAO_MAXIMO)
                    : null),
        ], static fn (?string $erro): bool => $erro !== null);

        return new ValidationResult(['nome' => $nome, 'descricao' => $descricao], $erros);
    }

    /**
     * @param array<string, mixed> $dados nome, salario_minimo, salario_maximo
     */
    public function validarCargo(array $dados): ValidationResult
    {
        $nome = $this->texto($dados, 'nome');
        [$minimo, $erroMinimo] = Dinheiro::lerCentavos($dados['salario_minimo'] ?? null, 'O salário mínimo', 'salario_minimo');
        [$maximo, $erroMaximo] = Dinheiro::lerCentavos($dados['salario_maximo'] ?? null, 'O salário máximo', 'salario_maximo');

        if ($erroMinimo === null && $erroMaximo === null && $maximo < $minimo) {
            $erroMaximo = 'O salário máximo não pode ser menor que o mínimo.';
        }

        $erros = array_filter([
            'nome' => $this->erroDeTipo($dados, 'nome') ?? $this->validarNome($nome, 'O nome do cargo'),
            'salario_minimo' => $erroMinimo,
            'salario_maximo' => $erroMaximo,
        ], static fn (?string $erro): bool => $erro !== null);

        return new ValidationResult(
            ['nome' => $nome, 'salario_minimo_centavos' => $minimo, 'salario_maximo_centavos' => $maximo],
            $erros,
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

    private function validarNome(string $nome, string $rotulo): ?string
    {
        if ($nome === '') {
            return $rotulo . ' é obrigatório.';
        }

        if (Texto::tamanho($nome) < self::NOME_MINIMO || Texto::tamanho($nome) > self::NOME_MAXIMO) {
            return sprintf('%s deve ter entre %d e %d caracteres.', $rotulo, self::NOME_MINIMO, self::NOME_MAXIMO);
        }

        if (preg_match(self::PADRAO_NOME, $nome) !== 1) {
            return $rotulo . ' contém caracteres inválidos.';
        }

        return null;
    }
}
