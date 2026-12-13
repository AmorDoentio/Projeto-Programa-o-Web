import { criarPainelApi } from '../../public/js/api.js';
import { barrasPorDepartamento, indicadoresDoPainel, textosDosVazios } from '../../public/js/ui/painel.js';
import { iniciais } from '../../public/js/ui/sessao.js';
import { TELAS, TITULOS } from '../../public/js/ui/navegacao.js';
import { afirmarIgual } from '../assertivas.js';

/** Painel (tela inicial): indicadores por escopo, barras e textos. */
export async function testePainel() {
  let casos = 0;
  const caso = (esperado, recebido, descricao) => {
    afirmarIgual(esperado, recebido, descricao);
    casos += 1;
  };

  const empresa = {
    escopo: 'empresa',
    contagens: { ativos: 6, afastados: 1, desligados: 2, ausentes_hoje: 2, ausencias_agendadas: 3 },
  };
  caso(
    ['Ativos', 'Afastados', 'Ausentes hoje', 'Agendadas', 'Desligados'],
    indicadoresDoPainel(empresa).map((i) => i.rotulo),
    'RH vê cinco indicadores, com desligados',
  );
  caso(['6', '1', '2', '3', '2'], indicadoresDoPainel(empresa).map((i) => i.valor), 'valores dos indicadores');
  caso('alerta', indicadoresDoPainel(empresa)[2].tom, 'alguém ausente hoje destaca o indicador');

  const equipe = { escopo: 'equipe', departamento: { id: 1, nome: 'Vendas' }, contagens: { ativos: 1, afastados: 0, ausentes_hoje: 0, ausencias_agendadas: 0 } };
  const daEquipe = indicadoresDoPainel(equipe);
  caso(4, daEquipe.length, 'gestor não vê desligados');
  caso(['Na equipe', 'ativo em Vendas'], [daEquipe[0].rotulo, daEquipe[0].detalhe], 'indicador da equipe com o departamento, no singular');
  caso('neutro', daEquipe[2].tom, 'ninguém ausente: sem destaque');

  const ferias = { tipo: 'ferias', tipo_rotulo: 'Férias', data_fim: '2026-12-21' };
  const pessoal = indicadoresDoPainel({ escopo: 'pessoal', contagens: { ausencias_agendadas: 1 }, ausentes_hoje: [ferias] });
  caso(['Férias', 'até 21/12/2026'], [pessoal[0].valor, pessoal[0].detalhe], 'funcionário de férias hoje');
  caso('Em atividade', indicadoresDoPainel({ escopo: 'pessoal', contagens: {}, ausentes_hoje: [] })[0].valor, 'funcionário sem ausência hoje');

  caso(
    [['TI', 4, 100], ['Vendas', 2, 50], ['Compras', 0, 0], ['RH', 0, 0]],
    barrasPorDepartamento([
      { nome: 'Vendas', ativos: 2 }, { nome: 'RH', ativos: 0 }, { nome: 'TI', ativos: 4 }, { nome: 'Compras', ativos: 0 },
    ]).map((d) => [d.nome, d.ativos, d.percentual]),
    'barras do maior para o menor, empate por nome, % do maior',
  );
  caso([0], barrasPorDepartamento([{ nome: 'Vazio', ativos: 0 }]).map((d) => d.percentual), 'sem ativos, barra zerada (sem divisão por zero)');

  caso('Ninguém da equipe está de férias ou afastado hoje.', textosDosVazios('equipe').ausentes, 'vazio do gestor');
  caso('Você não tem férias ou afastamentos agendados.', textosDosVazios('pessoal').proximas, 'vazio do funcionário');

  caso(['CG', 'A', 'J'], [iniciais('Carla Gestora'), iniciais('admin@empresa.com.br'), iniciais('José')], 'iniciais do avatar');
  caso(true, TELAS.every((t) => Array.isArray(TITULOS[t])), 'toda tela tem título na barra');

  let url = '';
  const api = criarPainelApi({
    baseUrl: 'http://api.teste',
    fetchImpl: async (u) => {
      url = u;

      return { ok: true, status: 200, json: async () => ({ data: empresa }) };
    },
  });
  caso(empresa, await api.resumo(), 'cliente devolve o resumo');
  caso('http://api.teste/painel', url, 'cliente chama GET /painel');

  return casos;
}
