/**
 * O que cada perfil vê e faz na interface. É só conveniência: quem decide de
 * verdade é a API (backend/src/Domain/Acesso.php), que responde 403 ou
 * esconde os campos. Aqui a tela apenas evita mostrar botões que dariam erro.
 *
 * - RH: tudo, inclusive a tela de usuários.
 * - Gestor: lista de funcionários (dados profissionais da equipe, diretório
 *   dos demais) e férias da equipe, que ele registra (menos as próprias).
 * - Funcionário: diretório dos colegas, o próprio cadastro e as próprias
 *   férias, só para consulta.
 */

const TELAS_POR_PERFIL = {
  rh: ['painel', 'funcionarios', 'departamentos', 'cargos', 'ausencias', 'usuarios'],
  gestor: ['painel', 'funcionarios', 'ausencias'],
  funcionario: ['painel', 'funcionarios', 'ausencias'],
};

const ROTULOS_PERFIL = { rh: 'RH', gestor: 'Gestor', funcionario: 'Funcionário' };

export function rotuloPerfil(perfil) {
  return ROTULOS_PERFIL[perfil] ?? perfil;
}

export function telasDoPerfil(perfil) {
  return TELAS_POR_PERFIL[perfil] ?? ['painel'];
}

/** Tela pedida no endereço, ou a primeira permitida se o perfil não a tem. */
export function telaPermitida(perfil, tela) {
  const telas = telasDoPerfil(perfil);

  return telas.includes(tela) ? tela : telas[0];
}

/** Nome para o topo: o do funcionário ligado ou o e-mail (RH sem cadastro). */
export function nomeDoUsuario(usuario) {
  return usuario?.funcionario?.nome ?? usuario?.email ?? '';
}

/** Só gestor registra férias além do RH, e nunca as próprias. */
export function podeRegistrarAusencias(usuario) {
  return usuario.perfil === 'rh' || usuario.perfil === 'gestor';
}

/** Linha da tela de ausências: editar e excluir (a lista já vem filtrada pela API). */
export function podeGerenciarAusencia(usuario, ausencia) {
  if (usuario.perfil === 'rh') {
    return true;
  }

  return usuario.perfil === 'gestor' && ausencia.funcionario.id !== usuario.funcionario?.id;
}

/**
 * Funcionários que entram no select do formulário de ausências: para o RH,
 * todos; para o gestor, os da equipe (a API manda a visão "profissional")
 * menos ele mesmo.
 */
export function funcionariosParaAusencias(usuario, funcionarios) {
  if (usuario.perfil === 'rh') {
    return funcionarios;
  }

  if (usuario.perfil !== 'gestor') {
    return [];
  }

  return funcionarios.filter((f) => f.visao === 'profissional' && f.id !== usuario.funcionario?.id);
}

/** Opções do filtro "Funcionário" das ausências: só quem o perfil pode consultar. */
export function funcionariosDoFiltroDeAusencias(usuario, funcionarios) {
  if (usuario.perfil === 'rh') {
    return funcionarios;
  }

  if (usuario.perfil === 'gestor') {
    return funcionarios.filter((f) => f.visao !== 'diretorio');
  }

  return [];
}
