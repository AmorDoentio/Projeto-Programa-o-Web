<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Validação de campos independente de HTTP e de banco de dados.
 * Devolve os dados normalizados e os erros por campo dentro de um
 * ValidationResult, sem arrays soltos.
 */
final class PessoaValidator implements PessoaValidatorInterface
{
    private const NOME_MINIMO = 3;
    private const NOME_MAXIMO = 120;
    private const RG_MINIMO = 4;
    private const RG_MAXIMO = 20;

    /**
     * Palavras de letras (com acentos, inclusive decompostos) separadas por um
     * único espaço, hífen ou apóstrofo; cada palavra pode terminar em ponto
     * (abreviação). Recusa nomes feitos só de pontuação, como "Ana ---...".
     */
    private const PADRAO_NOME = "/^\\p{L}[\\p{L}\\p{M}]*\\.?(?:[ '\\-]\\p{L}[\\p{L}\\p{M}]*\\.?)*$/u";

    /**
     * @param array<string, mixed> $dados
     */
    public function validar(array $dados): ValidationResult
    {
        $cpfInformado = $this->texto($dados, 'cpf');

        $normalizados = [
            'nome' => $this->normalizarEspacos($this->texto($dados, 'nome')),
            'cpf' => preg_replace('/\D+/', '', $cpfInformado) ?? '',
            'rg' => $this->normalizarEspacos($this->texto($dados, 'rg')),
            'nome_genitora' => $this->normalizarEspacos($this->texto($dados, 'nome_genitora')),
        ];

        $erros = array_filter(
            [
                'nome' => $this->erroDeTipo($dados, 'nome') ?? $this->validarNome($normalizados['nome'], 'nome'),
                'cpf' => $this->erroDeTipo($dados, 'cpf') ?? $this->validarCpf($cpfInformado, new Cpf($normalizados['cpf'])),
                'rg' => $this->erroDeTipo($dados, 'rg') ?? $this->validarRg($normalizados['rg']),
                'nome_genitora' => $this->erroDeTipo($dados, 'nome_genitora')
                    ?? $this->validarNome($normalizados['nome_genitora'], 'nome da genitora'),
            ],
            static fn (?string $erro): bool => $erro !== null,
        );

        return new ValidationResult($normalizados, $erros);
    }

    /**
     * @param array<string, mixed> $dados
     */
    private function texto(array $dados, string $campo): string
    {
        $valor = $dados[$campo] ?? '';

        if (!is_string($valor) && !is_int($valor)) {
            return '';
        }

        return $this->nfc(trim((string) $valor));
    }

    /**
     * Texto e número inteiro são aceitos (o CPF pode chegar como número);
     * lista, objeto, booleano e decimal recebem uma mensagem própria, em vez
     * de serem confundidos com campo vazio. Ausente ou null cai em "obrigatório".
     *
     * @param array<string, mixed> $dados
     */
    private function erroDeTipo(array $dados, string $campo): ?string
    {
        $valor = $dados[$campo] ?? null;

        if ($valor === null || is_string($valor) || is_int($valor)) {
            return null;
        }

        return sprintf('O campo %s deve ser um texto.', $campo);
    }

    /**
     * Composição Unicode NFC: "e" + acento combinante vira "é". Sem isso, o
     * mesmo nome digitado no macOS (NFD) e no Windows (NFC) ficaria diferente
     * e teria tamanho diferente. A extensão intl é opcional: sem ela, o padrão
     * de nome também aceita as marcas combinantes (\p{M}).
     */
    private function nfc(string $valor): string
    {
        if (!class_exists(\Normalizer::class)) {
            return $valor;
        }

        $normalizado = \Normalizer::normalize($valor, \Normalizer::FORM_C);

        return is_string($normalizado) ? $normalizado : $valor;
    }

    private function normalizarEspacos(string $valor): string
    {
        return preg_replace('/\s+/u', ' ', $valor) ?? $valor;
    }

    /**
     * Tamanho em caracteres visíveis: o acento combinante não conta como
     * letra extra. Assim "José" tem 4 caracteres em NFC e em NFD, com ou sem
     * a extensão intl, e o limite bate com o do navegador.
     */
    private function tamanho(string $valor): int
    {
        return mb_strlen(preg_replace('/\p{M}/u', '', $valor) ?? $valor);
    }

    private function validarNome(string $nome, string $rotulo): ?string
    {
        if ($nome === '') {
            return sprintf('O %s é obrigatório.', $rotulo);
        }

        if ($this->tamanho($nome) < self::NOME_MINIMO) {
            return sprintf('O %s deve ter no mínimo %d caracteres.', $rotulo, self::NOME_MINIMO);
        }

        if ($this->tamanho($nome) > self::NOME_MAXIMO) {
            return sprintf('O %s deve ter no máximo %d caracteres.', $rotulo, self::NOME_MAXIMO);
        }

        if (preg_match(self::PADRAO_NOME, $nome) !== 1) {
            return sprintf('O %s contém caracteres inválidos.', $rotulo);
        }

        return null;
    }

    private function validarCpf(string $informado, Cpf $cpf): ?string
    {
        if ($cpf->digitos() === '' && $informado === '') {
            return 'O CPF é obrigatório.';
        }

        // Só a máscara é tolerada; letras e outros símbolos não são apagados
        // em silêncio ("abc529.982.247-25" não vira um CPF válido).
        if (preg_match('/[^0-9.\-\s]/', $informado) === 1) {
            return 'O CPF deve conter apenas números, pontos e hífen.';
        }

        if (strlen($cpf->digitos()) !== 11) {
            return 'O CPF deve conter 11 dígitos.';
        }

        if (!$cpf->valido()) {
            return 'O CPF informado é inválido.';
        }

        return null;
    }

    private function validarRg(string $rg): ?string
    {
        if ($rg === '') {
            return 'O RG é obrigatório.';
        }

        if (mb_strlen($rg) < self::RG_MINIMO || mb_strlen($rg) > self::RG_MAXIMO) {
            return sprintf('O RG deve ter entre %d e %d caracteres.', self::RG_MINIMO, self::RG_MAXIMO);
        }

        if (preg_match('#^[A-Za-z0-9./\- ]+$#', $rg) !== 1) {
            return 'O RG contém caracteres inválidos.';
        }

        if (preg_match('/\d/', $rg) !== 1) {
            return 'O RG deve conter números.';
        }

        return null;
    }
}
