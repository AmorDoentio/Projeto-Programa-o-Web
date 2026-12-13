<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * Validação de campos independente de HTTP e de banco de dados.
 * Devolve os dados normalizados e os erros por campo dentro de um
 * ValidationResult. As mesmas regras e mensagens existem no navegador
 * (frontend/public/js/validador.js).
 *
 * "Hoje" entra pelo construtor para que as regras de data ("não pode estar no
 * futuro", idade mínima) sejam testáveis sem depender do relógio.
 */
final class FuncionarioValidator implements FuncionarioValidatorInterface
{
    public const NOME_MINIMO = 3;
    public const NOME_MAXIMO = 120;
    public const RG_MINIMO = 4;
    public const RG_MAXIMO = 20;
    public const EMAIL_MAXIMO = 254;
    public const IDADE_MINIMA = 14;
    public const SALARIO_MAXIMO_CENTAVOS = 100_000_000;
    public const NASCIMENTO_MINIMO = '1900-01-01';

    /**
     * Palavras de letras (com acentos, inclusive decompostos) separadas por um
     * único espaço, hífen ou apóstrofo; cada palavra pode terminar em ponto
     * (abreviação). Recusa nomes feitos só de pontuação, como "Ana ---...".
     */
    private const PADRAO_NOME = "/^\\p{L}[\\p{L}\\p{M}]*\\.?(?:[ '\\-]\\p{L}[\\p{L}\\p{M}]*\\.?)*$/u";

    /** Parte local simples + domínio com pelo menos um ponto e TLD de letras. */
    private const PADRAO_EMAIL = '/^[a-z0-9._%+\-]+@(?:[a-z0-9](?:[a-z0-9\-]*[a-z0-9])?\.)+[a-z]{2,}$/';

    private readonly DateTimeImmutable $hoje;

    public function __construct(?DateTimeImmutable $hoje = null)
    {
        $this->hoje = ($hoje ?? new DateTimeImmutable('today'))->setTime(0, 0);
    }

    /**
     * @param array<string, mixed> $dados
     */
    public function validar(array $dados): ValidationResult
    {
        $cpfInformado = $this->texto($dados, 'cpf');
        $telefoneInformado = $this->texto($dados, 'telefone');

        $normalizados = [
            'nome' => Texto::normalizarEspacos($this->texto($dados, 'nome')),
            'cpf' => preg_replace('/\D+/', '', $cpfInformado) ?? '',
            'rg' => Texto::normalizarEspacos($this->texto($dados, 'rg')),
            'data_nascimento' => $this->texto($dados, 'data_nascimento'),
            'email' => mb_strtolower($this->texto($dados, 'email')),
            'telefone' => preg_replace('/\D+/', '', $telefoneInformado) ?? '',
            'salario_centavos' => 0,
            'data_admissao' => $this->texto($dados, 'data_admissao'),
            'situacao' => $this->texto($dados, 'situacao') === '' ? Situacao::Ativo->value : $this->texto($dados, 'situacao'),
        ];

        [$centavos, $erroSalario] = $this->validarSalario($dados['salario'] ?? null);
        $normalizados['salario_centavos'] = $centavos;

        $erros = [
            'nome' => $this->erroDeTipo($dados, 'nome') ?? $this->validarNome($normalizados['nome']),
            'cpf' => $this->erroDeTipo($dados, 'cpf') ?? $this->validarCpf($cpfInformado, new Cpf($normalizados['cpf'])),
            'rg' => $this->erroDeTipo($dados, 'rg') ?? $this->validarRg($normalizados['rg']),
            'data_nascimento' => $this->erroDeTipo($dados, 'data_nascimento', false)
                ?? $this->validarNascimento($normalizados['data_nascimento']),
            'email' => $this->erroDeTipo($dados, 'email', false) ?? $this->validarEmail($normalizados['email']),
            'telefone' => $this->erroDeTipo($dados, 'telefone') ?? $this->validarTelefone($telefoneInformado, $normalizados['telefone']),
            'salario' => $erroSalario,
            'data_admissao' => $this->erroDeTipo($dados, 'data_admissao', false)
                ?? $this->validarAdmissao($normalizados['data_admissao']),
            'situacao' => $this->erroDeTipo($dados, 'situacao', false) ?? $this->validarSituacao($normalizados['situacao']),
        ];

        // Idade mínima na admissão: só faz sentido com as duas datas válidas.
        if ($erros['data_nascimento'] === null && $erros['data_admissao'] === null) {
            $idade = Data::anosEntre(
                Data::ler($normalizados['data_nascimento']),
                Data::ler($normalizados['data_admissao']),
            );

            if ($idade < self::IDADE_MINIMA) {
                $erros['data_nascimento'] = sprintf(
                    'O funcionário deve ter pelo menos %d anos na data de admissão.',
                    self::IDADE_MINIMA,
                );
            }
        }

        return new ValidationResult(
            $normalizados,
            array_filter($erros, static fn (?string $erro): bool => $erro !== null),
        );
    }

    /**
     * @param array<string, mixed> $dados
     */
    public function validarDesligamento(array $dados, Funcionario $funcionario): ValidationResult
    {
        $data = $this->texto($dados, 'data_desligamento');
        $erro = $this->erroDeTipo($dados, 'data_desligamento', false)
            ?? $this->validarData($data, 'A data de desligamento', true);

        if ($erro === null && $data < $funcionario->dataAdmissao()) {
            $erro = sprintf(
                'A data de desligamento não pode ser anterior à admissão (%s).',
                $this->formatar($funcionario->dataAdmissao()),
            );
        }

        return new ValidationResult(
            ['data_desligamento' => $data],
            $erro === null ? [] : ['data_desligamento' => $erro],
        );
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

        return Texto::nfc(trim((string) $valor));
    }

    /**
     * Texto (e, quando $aceitaInteiro, número inteiro — o CPF pode chegar como
     * número) é aceito; lista, objeto, booleano e decimal recebem uma mensagem
     * própria, em vez de serem confundidos com campo vazio. Ausente ou null
     * cai em "obrigatório".
     *
     * @param array<string, mixed> $dados
     */
    private function erroDeTipo(array $dados, string $campo, bool $aceitaInteiro = true): ?string
    {
        $valor = $dados[$campo] ?? null;

        if ($valor === null || is_string($valor) || ($aceitaInteiro && is_int($valor))) {
            return null;
        }

        return sprintf('O campo %s deve ser um texto.', $campo);
    }

    private function validarNome(string $nome): ?string
    {
        if ($nome === '') {
            return 'O nome é obrigatório.';
        }

        if (Texto::tamanho($nome) < self::NOME_MINIMO) {
            return sprintf('O nome deve ter no mínimo %d caracteres.', self::NOME_MINIMO);
        }

        if (Texto::tamanho($nome) > self::NOME_MAXIMO) {
            return sprintf('O nome deve ter no máximo %d caracteres.', self::NOME_MAXIMO);
        }

        if (preg_match(self::PADRAO_NOME, $nome) !== 1) {
            return 'O nome contém caracteres inválidos.';
        }

        return null;
    }

    private function validarCpf(string $informado, Cpf $cpf): ?string
    {
        if ($informado === '') {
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

        if (Texto::tamanho($rg) < self::RG_MINIMO || Texto::tamanho($rg) > self::RG_MAXIMO) {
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

    private function validarNascimento(string $data): ?string
    {
        $erro = $this->validarData($data, 'A data de nascimento', true);

        if ($erro === null && $data < self::NASCIMENTO_MINIMO) {
            return 'A data de nascimento deve ser posterior a 01/01/1900.';
        }

        return $erro;
    }

    private function validarAdmissao(string $data): ?string
    {
        return $this->validarData($data, 'A data de admissão', true);
    }

    /**
     * Data obrigatória, real (nada de 30/02) e, se $semFuturo, até hoje.
     * $rotulo já vem com o artigo: "A data de admissão".
     */
    private function validarData(string $data, string $rotulo, bool $semFuturo): ?string
    {
        if ($data === '') {
            return $rotulo . ' é obrigatória.';
        }

        $lida = Data::ler($data);

        if ($lida === null) {
            return $rotulo . ' é inválida. Use o formato AAAA-MM-DD.';
        }

        if ($semFuturo && $lida > $this->hoje) {
            return $rotulo . ' não pode estar no futuro.';
        }

        return null;
    }

    private function validarEmail(string $email): ?string
    {
        if ($email === '') {
            return 'O e-mail é obrigatório.';
        }

        if (strlen($email) > self::EMAIL_MAXIMO) {
            return sprintf('O e-mail deve ter no máximo %d caracteres.', self::EMAIL_MAXIMO);
        }

        if (preg_match(self::PADRAO_EMAIL, $email) !== 1) {
            return 'O e-mail informado é inválido.';
        }

        return null;
    }

    /**
     * DDD + número: 10 dígitos (fixo) ou 11 (celular, começa com 9).
     * A máscara "(11) 98765-4321" é tolerada; "+55" e letras não.
     */
    private function validarTelefone(string $informado, string $digitos): ?string
    {
        if ($informado === '') {
            return 'O telefone é obrigatório.';
        }

        if (preg_match('/[^0-9()\-\s]/', $informado) === 1) {
            return 'O telefone deve conter apenas números, parênteses, espaços e hífen.';
        }

        if (strlen($digitos) !== 10 && strlen($digitos) !== 11) {
            return 'O telefone deve ter DDD e número, com 10 ou 11 dígitos.';
        }

        if (str_contains(substr($digitos, 0, 2), '0')) {
            return 'O DDD informado é inválido.';
        }

        if (strlen($digitos) === 11 && $digitos[2] !== '9') {
            return 'O celular deve começar com 9 depois do DDD.';
        }

        return null;
    }

    /**
     * Aceita número JSON (3500 ou 3500.5) ou texto com ponto decimal
     * ("3500.50"). Converte para centavos sem passar por float quando chega
     * como texto, e confere as casas decimais quando chega como número.
     *
     * @return array{0: int, 1: string|null} centavos e erro
     */
    private function validarSalario(mixed $valor): array
    {
        if ($valor === null || $valor === '') {
            return [0, 'O salário é obrigatório.'];
        }

        if (is_int($valor)) {
            return $this->limitesDoSalario($valor * 100);
        }

        if (is_float($valor)) {
            if (!is_finite($valor)) {
                return [0, 'O salário deve ser um número, como 3500.00.'];
            }

            $centavos = (int) round($valor * 100);

            if (abs($valor * 100 - $centavos) > 1e-6) {
                return [0, 'O salário deve ter no máximo duas casas decimais.'];
            }

            return $this->limitesDoSalario($centavos);
        }

        if (!is_string($valor)) {
            return [0, 'O campo salario deve ser um número.'];
        }

        $texto = trim($valor);

        if (preg_match('/^-\d/', $texto) === 1) {
            return [0, 'O salário deve ser maior que zero.'];
        }

        if (preg_match('/^\d+\.\d{3,}$/', $texto) === 1) {
            return [0, 'O salário deve ter no máximo duas casas decimais.'];
        }

        if (preg_match('/^(\d{1,12})(?:\.(\d{1,2}))?$/', $texto, $partes) !== 1) {
            return [0, 'O salário deve ser um número, como 3500.00.'];
        }

        $centavos = (int) $partes[1] * 100 + (int) str_pad($partes[2] ?? '0', 2, '0');

        return $this->limitesDoSalario($centavos);
    }

    /**
     * @return array{0: int, 1: string|null}
     */
    private function limitesDoSalario(int $centavos): array
    {
        if ($centavos <= 0) {
            return [0, 'O salário deve ser maior que zero.'];
        }

        if ($centavos > self::SALARIO_MAXIMO_CENTAVOS) {
            return [0, 'O salário deve ser de no máximo R$ 1.000.000,00.'];
        }

        return [$centavos, null];
    }

    private function validarSituacao(string $situacao): ?string
    {
        if ($situacao === Situacao::Desligado->value) {
            return 'Para desligar um funcionário, use o desligamento, que registra a data.';
        }

        if (Situacao::tryFrom($situacao) === null) {
            return 'A situação deve ser "ativo" ou "afastado".';
        }

        return null;
    }

    private function formatar(string $data): string
    {
        return Data::ler($data)?->format('d/m/Y') ?? $data;
    }
}
