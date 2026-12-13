<?php

declare(strict_types=1);

/**
 * Suíte HTTP: o contrato visto de fora, como o frontend vê.
 *
 *   php backend/tests/rodar.php
 *   docker compose --profile testes run --rm testes
 *
 * Roda contra o container já no ar (APP_URL) e contra o banco de verdade.
 * Os casos ficam em casos/crud.php, casos/cadastros.php, casos/ausencias.php e casos/protocolo.php; o apoio (pedido,
 * CPF novo, funcionário descartável) em apoioHttp.php.
 */

require __DIR__ . '/assertivas.php';
require __DIR__ . '/http.php';
require __DIR__ . '/apoioHttp.php';
require __DIR__ . '/casos/crud.php';
require __DIR__ . '/casos/protocolo.php';
require __DIR__ . '/casos/cadastros.php';
require __DIR__ . '/casos/ausencias.php';
require __DIR__ . '/casos/acesso.php';
require __DIR__ . '/casos/painel.php';

define('URL', rtrim(getenv('APP_URL') ?: 'http://localhost:8081', '/'));
define('ORIGEM', getenv('ORIGEM_PERMITIDA') ?: 'http://localhost:8080');

$testes = [
    'health' => 'testeHealth',
    'login' => 'testeLogin',
    'perfis' => 'testePerfis',
    'painel' => 'testePainel',
    'lista' => 'testeLista',
    'criar' => 'testeCriar',
    'criar inválido' => 'testeCriarInvalido',
    'cpf e e-mail repetidos' => 'testeDuplicados',
    'buscar' => 'testeBuscar',
    'busca, filtro e paginação' => 'testeFiltros',
    'atualizar' => 'testeAtualizar',
    'desligamento' => 'testeDesligamento',
    'remover' => 'testeRemover',
    'departamentos' => 'testeDepartamentos',
    'cargos' => 'testeCargos',
    'férias e afastamentos' => 'testeAusencias',
    'excluir ausência' => 'testeAusenciaExcluida',
    'rota inexistente' => 'testeRotaInexistente',
    'método não permitido' => 'testeMetodoNaoPermitido',
    'json inválido' => 'testeJsonInvalido',
    'tipo de conteúdo' => 'testeTipoDeConteudo',
    'tipo de conteúdo sem caixa' => 'testeTipoDeConteudoSemCaixa',
    'id não numérico' => 'testeIdNaoNumerico',
    'cors' => 'testeCors',
    'conteúdo json' => 'testeConteudoJson',
    'options' => 'testeOpcoes',
    'head' => 'testeHead',
    'corpo não objeto' => 'testeCorpoNaoObjeto',
    'location com prefixo' => 'testeLocationComPrefixo',
];

$inicio = hrtime(true);
$falhas = 0;
$casos = 0;

foreach ($testes as $nome => $funcao) {
    try {
        $quantos = $funcao();
        $casos += $quantos;
        echo "ok    $nome ($quantos casos)\n";
    } catch (Throwable $erro) {
        $falhas++;
        echo "FALHA $nome\n      "
            . str_replace("\n", "\n      ", $erro->getMessage()) . "\n";
    }
}

$duracao = (hrtime(true) - $inicio) / 1e6;

echo "\n" . count($testes) . " testes, $casos casos, $falhas falha(s) em "
    . number_format($duracao, 1, ',', '.') . " ms\n";

exit($falhas === 0 ? 0 : 1);
