/**
 * Fachada da apresentação: ponto de import único usado por app.js,
 * delegando cada responsabilidade ao seu próprio módulo.
 *
 * - ui/formulario.js   → campos, erros de validação e eventos
 * - ui/tabela.js       → listagem, estado de carregamento, ações e paginação
 * - ui/filtros.js      → busca e filtro de situação
 * - ui/desligamento.js → diálogo com a data do desligamento
 * - ui/mensagens.js    → mensagens de feedback
 * - ui/navegacao.js    → abas do topo
 * - ui/cadastro.js     → telas de departamentos e cargos
 * - ui/ausencias.js    → tela de férias e afastamentos
 * - ui/painel.js       → tela inicial com indicadores e listas
 * - ui/sessao.js       → login, topo com o usuário, troca de senha e "Meus dados"
 */
export * from './ui/formulario.js';
export * from './ui/tabela.js';
export * from './ui/filtros.js';
export * from './ui/desligamento.js';
export * from './ui/mensagens.js';
export * from './ui/navegacao.js';
export * from './ui/cadastro.js';
export * from './ui/ausencias.js';
export * from './ui/sessao.js';
export * from './ui/painel.js';
