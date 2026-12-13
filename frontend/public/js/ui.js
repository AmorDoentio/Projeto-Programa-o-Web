/**
 * Fachada da apresentação: ponto de import único usado por app.js,
 * delegando cada responsabilidade ao seu próprio módulo.
 *
 * - ui/formulario.js   → campos, erros de validação e eventos
 * - ui/tabela.js       → listagem, estado de carregamento, ações e paginação
 * - ui/filtros.js      → busca e filtro de situação
 * - ui/desligamento.js → diálogo com a data do desligamento
 * - ui/mensagens.js    → mensagens de feedback
 * - ui/navegacao.js    → abas Funcionários, Departamentos e Cargos
 * - ui/cadastro.js     → telas de departamentos e cargos
 */
export * from './ui/formulario.js';
export * from './ui/tabela.js';
export * from './ui/filtros.js';
export * from './ui/desligamento.js';
export * from './ui/mensagens.js';
export * from './ui/navegacao.js';
export * from './ui/cadastro.js';
