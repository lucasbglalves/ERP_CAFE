const API_BASE = "/api";

const state = {
  setores: [],
  usuarios: [],
  produtos: [],
  fornecedores: [],
  solicitacoes: [],
  aprovacoes: [],
  cotacoes: [],
  pedidos: [],
  contasPagar: [],
  integracaoEstoqueRetornos: []
};

const adminEdit = {
  usuarioId: null,
  produtoId: null,
  fornecedorId: null
};

function byId(id) {
  return document.getElementById(id);
}

function brl(valor) {
  return valor.toLocaleString("pt-BR", { style: "currency", currency: "BRL" });
}

async function apiGet(path) {
  const r = await fetch(`${API_BASE}${path}`, { headers: authHeaders() });
  if (!r.ok) throw new Error(await r.text());
  return r.json();
}

async function apiPost(path, body) {
  const r = await fetch(`${API_BASE}${path}`, {
    method: "POST",
    headers: { "Content-Type": "application/json", ...authHeaders() },
    body: JSON.stringify(body ?? {})
  });
  if (!r.ok) throw new Error(await r.text());
  return r.json();
}

async function apiPatch(path, body) {
  const r = await fetch(`${API_BASE}${path}`, {
    method: "PATCH",
    headers: { "Content-Type": "application/json", ...authHeaders() },
    body: JSON.stringify(body ?? {})
  });
  if (!r.ok) throw new Error(await r.text());
  return r.json();
}

async function apiUpload(path, formData) {
  const r = await fetch(`${API_BASE}${path}`, {
    method: "POST",
    headers: { ...authHeaders() },
    body: formData
  });
  if (!r.ok) throw new Error(await r.text());
  return r.json();
}

function authHeaders() {
  const id = Number(localStorage.getItem("currentUserId") ?? 0);
  return id > 0 ? { "X-User-Id": String(id) } : {};
}

function fillSelect(el, items, getValue, getLabel, placeholder, selectedValue = null) {
  el.innerHTML = "";
  const opt0 = document.createElement("option");
  opt0.value = "";
  opt0.textContent = placeholder;
  opt0.disabled = true;
  opt0.selected = selectedValue == null;
  el.appendChild(opt0);
  for (const it of items) {
    const o = document.createElement("option");
    o.value = String(getValue(it));
    o.textContent = getLabel(it);
    if (selectedValue != null && String(selectedValue) === o.value) o.selected = true;
    el.appendChild(o);
  }
}

function getCurrentUser() {
  const id = Number(localStorage.getItem("currentUserId") ?? 0);
  return state.usuarios.find((u) => u.id_usuario === id) ?? null;
}

function applyPermissions() {
  const u = getCurrentUser();
  const pill = byId("perfilPill");
  if (pill) pill.textContent = u ? `Sessão: ${u.nome} (${u.perfil})` : "Sessão: -";

  const isAdmin = u?.perfil === "ADMIN";
  document.querySelectorAll(".admin-only").forEach((el) => {
    el.style.display = isAdmin ? "" : "none";
  });

  // se não é admin e está na tela admin, volta pro dashboard
  if (!isAdmin) {
    const adminScreen = byId("admin");
    if (adminScreen?.classList.contains("active")) {
      document.querySelectorAll(".screen").forEach((s) => s.classList.remove("active"));
      byId("dashboard").classList.add("active");
      document.querySelectorAll(".nav-btn").forEach((b) => b.classList.remove("active"));
      document.querySelectorAll(".nav-btn[data-screen='dashboard']").forEach((b) => b.classList.add("active"));
    }
  }
}

let chartStatusBarras;
let chartStatusRosca;

function obterDadosDashboard() {
  const usuarioById = new Map(state.usuarios.map((u) => [u.id_usuario, u]));
  return {
    solicitacoesPendentes: state.solicitacoes.filter((s) => s.status === "PENDENTE").length,
    aprovacaoFinanceira: state.aprovacoes.filter((a) => usuarioById.get(a.id_usuario)?.perfil === "FINANCEIRO" && a.status === "PENDENTE").length,
    cotacoesAbertas: state.cotacoes.length,
    pedidosAbertos: state.pedidos.filter((p) => p.status !== "RECEBIDO").length
  };
}

function renderDashboardCharts(dados) {
  if (typeof Chart === "undefined") return;

  const labels = [
    "Solicitações pendentes",
    "Em aprovação financeira",
    "Cotações abertas",
    "Pedidos em aberto"
  ];
  const valores = [
    dados.solicitacoesPendentes,
    dados.aprovacaoFinanceira,
    dados.cotacoesAbertas,
    dados.pedidosAbertos
  ];
  const cores = ["#0f766e", "#0ea5e9", "#f59e0b", "#8b5cf6"];

  const barrasEl = byId("chartStatusBarras");
  const roscaEl = byId("chartStatusRosca");
  if (!barrasEl || !roscaEl) return;

  if (chartStatusBarras) chartStatusBarras.destroy();
  if (chartStatusRosca) chartStatusRosca.destroy();

  chartStatusBarras = new Chart(barrasEl, {
    type: "bar",
    data: {
      labels,
      datasets: [{
        label: "Quantidade",
        data: valores,
        backgroundColor: cores,
        borderRadius: 6
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
    }
  });

  chartStatusRosca = new Chart(roscaEl, {
    type: "doughnut",
    data: {
      labels,
      datasets: [{
        data: valores,
        backgroundColor: cores
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { position: "bottom" } }
    }
  });
}

function setupNav() {
  const buttons = document.querySelectorAll(".nav-btn");
  const screens = document.querySelectorAll(".screen");
  buttons.forEach((btn) => {
    btn.addEventListener("click", () => {
      buttons.forEach((b) => b.classList.remove("active"));
      screens.forEach((s) => s.classList.remove("active"));
      btn.classList.add("active");
      byId(btn.dataset.screen).classList.add("active");
    });
  });
}

function renderDashboard() {
  const dados = obterDadosDashboard();
  byId("mSolicitacoesPendentes").textContent = dados.solicitacoesPendentes;
  byId("mAprovacaoFinanceira").textContent = dados.aprovacaoFinanceira;
  byId("mCotacoesAbertas").textContent = dados.cotacoesAbertas;
  byId("mPedidosAbertos").textContent = dados.pedidosAbertos;
  renderDashboardCharts(dados);
}

function renderSolicitacoes() {
  const currentUser = getCurrentUser();
  const isAdmin = currentUser?.perfil === "ADMIN";
  byId("tbSolicitacoes").innerHTML = state.solicitacoes
    .map((s) => `
      <tr>
        <td>${s.id_solicitacao}</td>
        <td>${new Date(s.data_solicitacao).toLocaleString("pt-BR")}</td>
        <td>${s.setor_nome}</td>
        <td>${s.justificativa ?? "-"}</td>
        <td>-</td>
        <td>${s.status}</td>
        <td class="action-row">
          ${isAdmin
            ? `<button class="small warn" onclick="cancelarSolicitacao(${s.id_solicitacao})">Cancelar</button>
               <button class="small" onclick="excluirSolicitacao(${s.id_solicitacao})">Excluir (teste)</button>`
            : "-"}
        </td>
      </tr>
    `)
    .join("");
}

function renderAprovacoes() {
  const currentUser = getCurrentUser();
  const canDecideFinanceiro = currentUser?.perfil === "FINANCEIRO" || currentUser?.perfil === "ADMIN";
  const pendentes = state.aprovacoes.filter((a) => a.status === "PENDENTE");

  byId("tbAprovacoes").innerHTML = state.aprovacoes
    .map((a) => `
      <tr>
        <td>${a.id_solicitacao}</td>
        <td>${a.nivel}</td>
        <td>${a.usuario_nome}</td>
        <td>${a.status}</td>
        <td class="action-row">
          ${canDecideFinanceiro && a.status === "PENDENTE"
            ? `<button class="small ok" onclick="aprovar(${a.id_aprovacao})">Aprovar</button>
               <button class="small warn" onclick="rejeitar(${a.id_aprovacao})">Rejeitar</button>`
            : "-"}
        </td>
      </tr>
    `)
    .join("");

  // feedback de UX: quando não houver pendentes, fica claro o motivo de não aparecer botão
  const hint = document.querySelector("#aprovacoes .hint");
  if (hint) {
    if (pendentes.length === 0) {
      hint.textContent = "Regra: todas as compras devem passar pela aprovação do Financeiro. No momento não há aprovações pendentes.";
    } else {
      hint.textContent = "Regra: todas as compras devem passar pela aprovação do Financeiro. Financeiro/Admin pode aprovar/rejeitar quando estiver PENDENTE.";
    }
  }
}

function renderCotacoes() {
  byId("tbCotacoes").innerHTML = state.cotacoes
    .map((c) => `
      <tr>
        <td>${c.id_item}</td>
        <td>${c.id_solicitacao}</td>
        <td>${c.produto_nome}</td>
        <td>${c.fornecedor_nome}</td>
        <td>${brl(Number(c.preco_unitario))}</td>
        <td>${c.prazo_entrega} dias</td>
        <td>
          <input type="checkbox" ${c.selecionado ? "checked" : ""} onchange="toggleSelecionado(${c.id_item}, this.checked)" />
        </td>
      </tr>
    `)
    .join("");
}

function renderPedidos() {
  byId("tbPedidos").innerHTML = state.pedidos
    .map((p) => `
      <tr>
        <td>${p.id_pedido}</td>
        <td>${p.fornecedor_nome}</td>
        <td>${new Date(p.data_pedido).toLocaleString("pt-BR")}</td>
        <td>${p.status}</td>
        <td>${brl(Number(p.valor_total ?? 0))}</td>
      </tr>
    `)
    .join("");
}

function renderRecebimentos() {
  byId("tbRecebimentos").innerHTML = state.pedidos
    .map((p) => `
      <tr>
        <td>${p.id_pedido}</td>
        <td>${p.fornecedor_nome}</td>
        <td>${p.status}</td>
        <td>${p.status === "RECEBIDO" ? "CONFERIDO" : "PENDENTE"}</td>
        <td>
          ${p.status !== "RECEBIDO" ? `<button class="small" onclick="receberPedido(${p.id_pedido})">Receber pedido</button>` : "-"}
        </td>
      </tr>
    `)
    .join("");
}

function renderFinanceiro() {
  byId("tbFinanceiro").innerHTML = state.contasPagar
    .map((c) => `
      <tr>
        <td>${c.id_conta}</td>
        <td>${c.id_pedido}</td>
        <td>${c.id_nota ?? "-"}</td>
        <td>${c.fornecedor_nome}</td>
        <td>${brl(Number(c.valor))}</td>
        <td>${new Date(c.data_vencimento).toLocaleDateString("pt-BR")}</td>
        <td>${c.status}</td>
      </tr>
    `)
    .join("");
}

function renderFornecedores() {
  byId("tbFornecedores").innerHTML = state.fornecedores
    .map((f) => `
      <tr>
        <td>${f.id_fornecedor}</td>
        <td>${f.razao_social}</td>
        <td>${f.cnpj}</td>
        <td>${f.email}</td>
        <td>${f.telefone}</td>
      </tr>
    `)
    .join("");
}

function renderIntegracaoEstoque() {
  const tb = byId("tbIntegracaoEstoque");
  if (!tb) return;
  tb.innerHTML = state.integracaoEstoqueRetornos.map((r) => `
    <tr>
      <td>${r.id_retorno}</td>
      <td>${r.tipo}</td>
      <td>${r.referencia ?? "-"}</td>
      <td><code>${JSON.stringify(r.payload ?? {})}</code></td>
      <td>${new Date(r.recebido_em).toLocaleString("pt-BR")}</td>
    </tr>
  `).join("");
}

function renderAdmin() {
  const setorById = new Map(state.setores.map((s) => [s.id_setor, s.nome]));

  const mUsuarios = byId("mUsuarios");
  const mProdutos = byId("mProdutos");
  const mFornecedores = byId("mFornecedores");
  const mSetores = byId("mSetores");
  if (mUsuarios) mUsuarios.textContent = String(state.usuarios.length);
  if (mProdutos) mProdutos.textContent = String(state.produtos.length);
  if (mFornecedores) mFornecedores.textContent = String(state.fornecedores.length);
  if (mSetores) mSetores.textContent = String(state.setores.length);

  const tbU = byId("tbAdminUsuarios");
  if (tbU) {
    tbU.innerHTML = state.usuarios.map((u) => `
      <tr>
        <td>${u.id_usuario}</td>
        <td>${u.nome}</td>
        <td>${u.perfil}</td>
        <td>${setorById.get(u.id_setor) ?? "-"}</td>
        <td class="action-row">
          <button class="small" onclick="adminEditarUsuario(${u.id_usuario})">Editar</button>
          <button class="small ${u.ativo ? "warn" : "ok"}" onclick="adminToggleUsuario(${u.id_usuario}, ${u.ativo ? "false" : "true"})">${u.ativo ? "Inativar" : "Ativar"}</button>
        </td>
      </tr>
    `).join("");
  }

  const tbP = byId("tbAdminProdutos");
  if (tbP) {
    tbP.innerHTML = state.produtos.map((p) => `
      <tr>
        <td>${p.id_produto}</td>
        <td>${p.nome}</td>
        <td>${p.unidade ?? "-"}</td>
        <td>${Number(p.estoque_atual ?? 0).toLocaleString("pt-BR")}</td>
        <td class="action-row">
          <button class="small" onclick="adminEditarProduto(${p.id_produto})">Editar</button>
          <button class="small ${p.ativo ? "warn" : "ok"}" onclick="adminToggleProduto(${p.id_produto}, ${p.ativo ? "false" : "true"})">${p.ativo ? "Inativar" : "Ativar"}</button>
        </td>
      </tr>
    `).join("");
  }

  const tbF = byId("tbAdminFornecedores");
  if (tbF) {
    tbF.innerHTML = state.fornecedores.map((f) => `
      <tr>
        <td>${f.id_fornecedor}</td>
        <td>${f.razao_social}</td>
        <td>${f.cnpj}</td>
        <td>${[f.email, f.telefone].filter(Boolean).join(" / ") || "-"}</td>
        <td>${f.ativo ? "SIM" : "NÃO"}</td>
        <td class="action-row">
          <button class="small" onclick="adminEditarFornecedor(${f.id_fornecedor})">Editar</button>
          <button class="small ${f.ativo ? "warn" : "ok"}" onclick="adminToggleFornecedor(${f.id_fornecedor}, ${f.ativo ? "false" : "true"})">${f.ativo ? "Inativar" : "Ativar"}</button>
        </td>
      </tr>
    `).join("");
  }
}

function rerender() {
  renderDashboard();
  renderSolicitacoes();
  renderAprovacoes();
  renderCotacoes();
  renderPedidos();
  renderRecebimentos();
  renderFinanceiro();
  renderFornecedores();
  renderIntegracaoEstoque();
  renderAdmin();
}

window.aprovar = function aprovar(idAprovacao) {
  apiPatch(`/aprovacoes/${idAprovacao}`, { status: "APROVADO" }).then(loadAll).catch((err) => alert(String(err)));
};

window.rejeitar = function rejeitar(idAprovacao) {
  apiPatch(`/aprovacoes/${idAprovacao}`, { status: "REJEITADO" }).then(loadAll).catch((err) => alert(String(err)));
};

window.toggleSelecionado = function toggleSelecionado(idCotacaoItem, checked) {
  apiPatch(`/cotacao-itens/${idCotacaoItem}`, { selecionado: checked }).then(loadAll).catch((err) => alert(String(err)));
};

window.receberPedido = function receberPedido(idPedido) {
  apiPost(`/pedidos/${idPedido}/receber`, { conferido_por: 0, status: "CONFERIDO" }).then(loadAll).catch((err) => alert(String(err)));
};

window.excluirSolicitacao = function excluirSolicitacao(idSolicitacao) {
  const ok = confirm(`Excluir a solicitação #${idSolicitacao}?\n\nIsso removerá aprovações e cotações relacionadas.`);
  if (!ok) return;
  fetch(`${API_BASE}/solicitacoes/${idSolicitacao}`, { method: "DELETE", headers: authHeaders() })
    .then(async (r) => {
      if (!r.ok) throw new Error(await r.text());
      return r.json();
    })
    .then(() => loadAll())
    .catch((e) => alert(String(e)));
};

window.cancelarSolicitacao = function cancelarSolicitacao(idSolicitacao) {
  const motivo = prompt(`Cancelar a solicitação #${idSolicitacao}.\n\nMotivo (obrigatório):`);
  if (!motivo || motivo.trim() === "") return;
  apiPost(`/solicitacoes/${idSolicitacao}/cancelar`, { motivo: motivo.trim() })
    .then(loadAll)
    .catch((e) => alert(String(e)));
};

async function loadAll() {
  const [setores, usuarios, produtos, fornecedores, solicitacoes, aprovacoes, cotacoes, pedidos, contas, retornosEstoque] = await Promise.all([
    apiGet("/setores"),
    apiGet("/usuarios"),
    apiGet("/produtos"),
    apiGet("/fornecedores"),
    apiGet("/solicitacoes"),
    apiGet("/aprovacoes"),
    apiGet("/cotacoes"),
    apiGet("/pedidos"),
    apiGet("/contas-pagar"),
    apiGet("/integracoes/estoque/retornos?limit=100")
  ]);
  state.setores = setores;
  state.usuarios = usuarios;
  state.produtos = produtos;
  state.fornecedores = fornecedores;
  state.solicitacoes = solicitacoes;
  state.aprovacoes = aprovacoes;
  state.cotacoes = cotacoes;
  state.pedidos = pedidos;
  state.contasPagar = contas;
  state.integracaoEstoqueRetornos = retornosEstoque;

  // garante um usuário válido na sessão
  let current = Number(localStorage.getItem("currentUserId") ?? 0);
  if (!usuarios.some((u) => u.id_usuario === current)) {
    current = usuarios[0]?.id_usuario ?? 0;
    if (current > 0) localStorage.setItem("currentUserId", String(current));
  }

  fillSelect(byId("usuarioSelect"), usuarios, (u) => u.id_usuario, (u) => `${u.nome} (${u.perfil})`, "Selecione o usuário", current || null);
  const usuarioSelect = byId("usuarioSelect");
  if (usuarioSelect) {
    if (current > 0) usuarioSelect.value = String(current);
  }

  fillSelect(byId("solSetor"), setores, (s) => s.id_setor, (s) => `Setor: ${s.nome}`, "Selecione o setor");
  fillSelect(byId("solSolicitante"), usuarios, (u) => u.id_usuario, (u) => `Solicitante: ${u.nome}`, "Selecione o solicitante");
  fillSelect(byId("solProduto"), produtos, (p) => p.id_produto, (p) => `Produto: ${p.nome}`, "Selecione o produto");
  fillSelect(byId("cotProduto"), produtos, (p) => p.id_produto, (p) => `Produto: ${p.nome}`, "Selecione o produto");
  fillSelect(byId("cotFornecedor"), fornecedores, (f) => f.id_fornecedor, (f) => `Fornecedor: ${f.razao_social}`, "Selecione o fornecedor");
  fillSelect(byId("admUserSetor"), setores, (s) => s.id_setor, (s) => s.nome, "Setor do usuário");

  // Solicitação sempre usa usuário logado e setor dele (evita inconsistência entre setores)
  const currentUser = getCurrentUser();
  if (currentUser) {
    const solSetor = byId("solSetor");
    const solSolicitante = byId("solSolicitante");
    if (solSetor) {
      solSetor.value = String(currentUser.id_setor);
      solSetor.disabled = true;
    }
    if (solSolicitante) {
      solSolicitante.value = String(currentUser.id_usuario);
      solSolicitante.disabled = true;
    }
  }

  applyPermissions();
  rerender();
}

function resetAdminForms() {
  adminEdit.usuarioId = null;
  adminEdit.produtoId = null;
  adminEdit.fornecedorId = null;

  byId("formAdminUsuario")?.reset();
  byId("formAdminProduto")?.reset();
  byId("formAdminFornecedor")?.reset();

  const a1 = byId("admUserAtivo"); if (a1) a1.checked = true;
  const a2 = byId("admProdAtivo"); if (a2) a2.checked = true;
  const a3 = byId("admForAtivo"); if (a3) a3.checked = true;
}

window.adminEditarUsuario = function adminEditarUsuario(id) {
  const u = state.usuarios.find((x) => x.id_usuario === id);
  if (!u) return;
  adminEdit.usuarioId = id;
  byId("admUserNome").value = u.nome ?? "";
  byId("admUserEmail").value = u.email ?? "";
  byId("admUserSenha").value = "";
  byId("admUserPerfil").value = u.perfil ?? "SOLICITANTE";
  byId("admUserSetor").value = String(u.id_setor ?? "");
  byId("admUserAtivo").checked = !!u.ativo;
};

window.adminToggleUsuario = function adminToggleUsuario(id, ativo) {
  apiPatch(`/usuarios/${id}`, { ativo }).then(loadAll).catch((e) => alert(String(e)));
};

window.adminEditarProduto = function adminEditarProduto(id) {
  const p = state.produtos.find((x) => x.id_produto === id);
  if (!p) return;
  adminEdit.produtoId = id;
  byId("admProdNome").value = p.nome ?? "";
  byId("admProdUnidade").value = p.unidade ?? "";
  byId("admProdDescricao").value = p.descricao ?? "";
  byId("admProdAtivo").checked = !!p.ativo;
};

window.adminToggleProduto = function adminToggleProduto(id, ativo) {
  apiPatch(`/produtos/${id}`, { ativo }).then(loadAll).catch((e) => alert(String(e)));
};

window.adminEditarFornecedor = function adminEditarFornecedor(id) {
  const f = state.fornecedores.find((x) => x.id_fornecedor === id);
  if (!f) return;
  adminEdit.fornecedorId = id;
  byId("admForRazao").value = f.razao_social ?? "";
  byId("admForCnpj").value = f.cnpj ?? "";
  byId("admForEmail").value = f.email ?? "";
  byId("admForTelefone").value = f.telefone ?? "";
  byId("admForEndereco").value = f.endereco ?? "";
  byId("admForAtivo").checked = !!f.ativo;
};

window.adminToggleFornecedor = function adminToggleFornecedor(id, ativo) {
  apiPatch(`/fornecedores/${id}`, { ativo }).then(loadAll).catch((e) => alert(String(e)));
};

function setupForms() {
  byId("formSolicitacao").addEventListener("submit", (e) => {
    e.preventDefault();
    const currentUser = getCurrentUser();
    if (!currentUser) return alert("Selecione um usuário da sessão para criar a solicitação.");
    apiPost("/solicitacoes", {
      // backend já usa o usuário autenticado; enviado apenas para compatibilidade.
      id_setor: Number(currentUser.id_setor),
      id_usuario: Number(currentUser.id_usuario),
      justificativa: byId("solJustificativa").value,
      itens: [{
        id_produto: Number(byId("solProduto").value),
        quantidade: Number(byId("solQuantidade").value),
        observacao: null
      }]
    }).then(() => {
      byId("formSolicitacao").reset();
      loadAll();
    }).catch((err) => alert(String(err)));
  });

  byId("formCotacao").addEventListener("submit", (e) => {
    e.preventDefault();
    apiPost("/cotacoes/propostas", {
      id_solicitacao: Number(byId("cotSolicitacaoId").value),
      id_produto: Number(byId("cotProduto").value),
      id_fornecedor: Number(byId("cotFornecedor").value),
      preco_unitario: Number(byId("cotPreco").value),
      prazo_entrega: Number(byId("cotPrazo").value)
    }).then(() => {
      byId("formCotacao").reset();
      loadAll();
    }).catch((err) => alert(String(err)));
  });

  byId("formFornecedor").addEventListener("submit", (e) => {
    e.preventDefault();
    apiPost("/fornecedores", {
      razao_social: byId("forRazao").value,
      cnpj: byId("forCnpj").value,
      email: byId("forEmail").value,
      telefone: byId("forTelefone").value
    }).then(() => {
      byId("formFornecedor").reset();
      loadAll();
    }).catch((err) => alert(String(err)));
  });

  byId("btnGerarPedidos").addEventListener("click", () => {
    apiPost("/pedidos/gerar", {}).then(loadAll).catch((err) => alert(String(err)));
  });
  byId("btnAtualizarRetornosEstoque")?.addEventListener("click", () => {
    loadAll().catch((err) => alert(String(err)));
  });

  byId("btnEnviarFinanceiro")?.addEventListener("click", () => {
    const id = Number(byId("cotEnviarSolicitacaoId").value || 0);
    if (!id) return alert("Informe o ID da solicitação.");
    apiPost(`/solicitacoes/${id}/enviar-financeiro`, {}).then(loadAll).catch((e) => alert(String(e)));
  });

  byId("formNotaFiscal")?.addEventListener("submit", (e) => {
    e.preventDefault();
    const pedidoId = Number(byId("nfPedidoId").value || 0);
    if (!pedidoId) return alert("Informe o ID do pedido.");
    const fd = new FormData();
    fd.append("numero_nota", byId("nfNumero").value);
    fd.append("chave_acesso", byId("nfChave").value);
    fd.append("data_emissao", byId("nfEmissao").value);
    fd.append("valor_total", byId("nfValor").value);
    const pdf = byId("nfPdf").files?.[0];
    const xml = byId("nfXml").files?.[0];
    if (pdf) fd.append("pdf", pdf);
    if (xml) fd.append("xml", xml);
    apiUpload(`/pedidos/${pedidoId}/notas-fiscais`, fd)
      .then(() => { byId("formNotaFiscal").reset(); loadAll(); })
      .catch((err) => alert(String(err)));
  });

  // Admin CRUD
  byId("admUserCancelar")?.addEventListener("click", resetAdminForms);
  byId("admProdCancelar")?.addEventListener("click", resetAdminForms);
  byId("admForCancelar")?.addEventListener("click", resetAdminForms);

  byId("formAdminUsuario")?.addEventListener("submit", (e) => {
    e.preventDefault();
    const body = {
      nome: byId("admUserNome").value,
      email: byId("admUserEmail").value,
      senha: byId("admUserSenha").value || undefined,
      perfil: byId("admUserPerfil").value,
      id_setor: Number(byId("admUserSetor").value),
      ativo: byId("admUserAtivo").checked
    };
    const p = adminEdit.usuarioId
      ? apiPatch(`/usuarios/${adminEdit.usuarioId}`, body)
      : apiPost("/usuarios", body);
    p.then(() => { resetAdminForms(); return loadAll(); }).catch((err) => alert(String(err)));
  });

  byId("formAdminProduto")?.addEventListener("submit", (e) => {
    e.preventDefault();
    const body = {
      nome: byId("admProdNome").value,
      unidade: byId("admProdUnidade").value || null,
      descricao: byId("admProdDescricao").value || null,
      ativo: byId("admProdAtivo").checked
    };
    const p = adminEdit.produtoId
      ? apiPatch(`/produtos/${adminEdit.produtoId}`, body)
      : apiPost("/produtos", body);
    p.then(() => { resetAdminForms(); return loadAll(); }).catch((err) => alert(String(err)));
  });

  byId("formAdminFornecedor")?.addEventListener("submit", (e) => {
    e.preventDefault();
    const body = {
      razao_social: byId("admForRazao").value,
      cnpj: byId("admForCnpj").value,
      email: byId("admForEmail").value || null,
      telefone: byId("admForTelefone").value || null,
      endereco: byId("admForEndereco").value || null,
      ativo: byId("admForAtivo").checked
    };
    const p = adminEdit.fornecedorId
      ? apiPatch(`/fornecedores/${adminEdit.fornecedorId}`, body)
      : apiPost("/fornecedores", body);
    p.then(() => { resetAdminForms(); return loadAll(); }).catch((err) => alert(String(err)));
  });
}

setupNav();
setupForms();

const usuarioSelect = byId("usuarioSelect");
if (usuarioSelect) {
  usuarioSelect.addEventListener("change", () => {
    const id = Number(usuarioSelect.value ?? 0);
    if (id > 0) localStorage.setItem("currentUserId", String(id));
    loadAll().catch((err) => alert("Erro ao carregar API/banco: " + String(err)));
  });
}

// Default: Admin (id 5) se existir no seed; senão, resolve via loadAll().
if (!localStorage.getItem("currentUserId")) localStorage.setItem("currentUserId", "5");
loadAll().catch((err) => alert("Erro ao carregar API/banco: " + String(err)));
