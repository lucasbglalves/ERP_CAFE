const state = {
  seq: { solicitacao: 3, aprovacao: 2, cotacao: 3, pedido: 1, conta: 1, fornecedor: 2 },
  solicitacoes: [
    {
      id: 1,
      data: new Date().toLocaleDateString("pt-BR"),
      setor: "Produção",
      solicitante: "Ana",
      produto: "Saco de juta 60kg",
      quantidade: 100,
      justificativa: "Embalagem para lote safra abril",
      status: "EM_APROVACAO"
    },
    {
      id: 2,
      data: new Date().toLocaleDateString("pt-BR"),
      setor: "Estoque",
      solicitante: "Carlos",
      produto: "Etiqueta térmica",
      quantidade: 50,
      justificativa: "Reposição de etiquetas de expedição",
      status: "PENDENTE"
    }
  ],
  aprovacoes: [
    { id: 1, solicitacaoId: 1, nivel: 1, responsavel: "Gestor Produção", status: "APROVADO" },
    { id: 2, solicitacaoId: 1, nivel: 2, responsavel: "Financeiro", status: "PENDENTE" }
  ],
  cotacoes: [
    { id: 1, solicitacaoId: 1, fornecedor: "Café Pack LTDA", preco: 9.8, prazo: 7, selecionado: false },
    { id: 2, solicitacaoId: 1, fornecedor: "Juta Brasil", preco: 9.3, prazo: 10, selecionado: true },
    { id: 3, solicitacaoId: 2, fornecedor: "Label Tech", preco: 18.2, prazo: 4, selecionado: false }
  ],
  pedidos: [],
  contasPagar: [],
  fornecedores: [
    { id: 1, razao: "Juta Brasil Comércio", cnpj: "12.345.678/0001-99", email: "contato@juta.com", telefone: "(11) 3000-0001" },
    { id: 2, razao: "Label Tech Suprimentos", cnpj: "22.222.222/0001-10", email: "vendas@label.com", telefone: "(31) 3555-9000" }
  ]
};

function byId(id) {
  return document.getElementById(id);
}

function brl(valor) {
  return valor.toLocaleString("pt-BR", { style: "currency", currency: "BRL" });
}

let chartStatusBarras;
let chartStatusRosca;

function obterDadosDashboard() {
  return {
    solicitacoesPendentes: state.solicitacoes.filter((s) => s.status === "PENDENTE").length,
    aprovacaoFinanceira: state.aprovacoes.filter((a) => a.responsavel === "Financeiro" && a.status === "PENDENTE").length,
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
  byId("tbSolicitacoes").innerHTML = state.solicitacoes
    .map((s) => `
      <tr>
        <td>${s.id}</td>
        <td>${s.data}</td>
        <td>${s.setor}</td>
        <td>${s.produto}</td>
        <td>${s.quantidade}</td>
        <td>${s.status}</td>
      </tr>
    `)
    .join("");
}

function renderAprovacoes() {
  byId("tbAprovacoes").innerHTML = state.aprovacoes
    .map((a) => `
      <tr>
        <td>${a.solicitacaoId}</td>
        <td>${a.nivel}</td>
        <td>${a.responsavel}</td>
        <td>${a.status}</td>
        <td class="action-row">
          <button class="small ok" onclick="aprovar(${a.id})">Aprovar</button>
          <button class="small warn" onclick="rejeitar(${a.id})">Rejeitar</button>
        </td>
      </tr>
    `)
    .join("");
}

function renderCotacoes() {
  byId("tbCotacoes").innerHTML = state.cotacoes
    .map((c) => `
      <tr>
        <td>${c.id}</td>
        <td>${c.solicitacaoId}</td>
        <td>${c.fornecedor}</td>
        <td>${brl(c.preco)}</td>
        <td>${c.prazo} dias</td>
        <td>
          <input type="checkbox" ${c.selecionado ? "checked" : ""} onchange="toggleSelecionado(${c.id}, this.checked)" />
        </td>
      </tr>
    `)
    .join("");
}

function renderPedidos() {
  byId("tbPedidos").innerHTML = state.pedidos
    .map((p) => `
      <tr>
        <td>${p.id}</td>
        <td>${p.fornecedor}</td>
        <td>${p.data}</td>
        <td>${p.status}</td>
        <td>${brl(p.valor)}</td>
      </tr>
    `)
    .join("");
}

function renderRecebimentos() {
  byId("tbRecebimentos").innerHTML = state.pedidos
    .map((p) => `
      <tr>
        <td>${p.id}</td>
        <td>${p.fornecedor}</td>
        <td>${p.status}</td>
        <td>${p.status === "RECEBIDO" ? "CONFERIDO" : "PENDENTE"}</td>
        <td>
          ${p.status !== "RECEBIDO" ? `<button class="small" onclick="receberPedido(${p.id})">Receber pedido</button>` : "-"}
        </td>
      </tr>
    `)
    .join("");
}

function renderFinanceiro() {
  byId("tbFinanceiro").innerHTML = state.contasPagar
    .map((c) => `
      <tr>
        <td>${c.id}</td>
        <td>${c.pedidoId}</td>
        <td>${c.fornecedor}</td>
        <td>${brl(c.valor)}</td>
        <td>${c.vencimento}</td>
        <td>${c.status}</td>
      </tr>
    `)
    .join("");
}

function renderFornecedores() {
  byId("tbFornecedores").innerHTML = state.fornecedores
    .map((f) => `
      <tr>
        <td>${f.id}</td>
        <td>${f.razao}</td>
        <td>${f.cnpj}</td>
        <td>${f.email}</td>
        <td>${f.telefone}</td>
      </tr>
    `)
    .join("");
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
}

window.aprovar = function aprovar(idAprovacao) {
  const aprovacao = state.aprovacoes.find((a) => a.id === idAprovacao);
  if (!aprovacao) return;
  aprovacao.status = "APROVADO";
  const solicitacao = state.solicitacoes.find((s) => s.id === aprovacao.solicitacaoId);
  if (solicitacao && aprovacao.responsavel === "Financeiro") {
    solicitacao.status = "APROVADA";
  }
  rerender();
};

window.rejeitar = function rejeitar(idAprovacao) {
  const aprovacao = state.aprovacoes.find((a) => a.id === idAprovacao);
  if (!aprovacao) return;
  aprovacao.status = "REJEITADO";
  const solicitacao = state.solicitacoes.find((s) => s.id === aprovacao.solicitacaoId);
  if (solicitacao) solicitacao.status = "REJEITADA";
  rerender();
};

window.toggleSelecionado = function toggleSelecionado(idCotacao, checked) {
  const cotacao = state.cotacoes.find((c) => c.id === idCotacao);
  if (!cotacao) return;
  cotacao.selecionado = checked;
  rerender();
};

window.receberPedido = function receberPedido(idPedido) {
  const pedido = state.pedidos.find((p) => p.id === idPedido);
  if (!pedido) return;
  pedido.status = "RECEBIDO";

  const vencimento = new Date();
  vencimento.setDate(vencimento.getDate() + 30);
  state.contasPagar.push({
    id: ++state.seq.conta,
    pedidoId: pedido.id,
    fornecedor: pedido.fornecedor,
    valor: pedido.valor,
    vencimento: vencimento.toLocaleDateString("pt-BR"),
    status: "PENDENTE"
  });
  rerender();
};

function setupForms() {
  byId("formSolicitacao").addEventListener("submit", (e) => {
    e.preventDefault();
    const nova = {
      id: ++state.seq.solicitacao,
      data: new Date().toLocaleDateString("pt-BR"),
      setor: byId("solSetor").value,
      solicitante: byId("solSolicitante").value,
      produto: byId("solProduto").value,
      quantidade: Number(byId("solQuantidade").value),
      justificativa: byId("solJustificativa").value,
      status: "PENDENTE"
    };
    state.solicitacoes.push(nova);
    byId("formSolicitacao").reset();
    rerender();
  });

  byId("formCotacao").addEventListener("submit", (e) => {
    e.preventDefault();
    state.cotacoes.push({
      id: ++state.seq.cotacao,
      solicitacaoId: Number(byId("cotSolicitacaoId").value),
      fornecedor: byId("cotFornecedor").value,
      preco: Number(byId("cotPreco").value),
      prazo: Number(byId("cotPrazo").value),
      selecionado: false
    });
    byId("formCotacao").reset();
    rerender();
  });

  byId("formFornecedor").addEventListener("submit", (e) => {
    e.preventDefault();
    state.fornecedores.push({
      id: ++state.seq.fornecedor,
      razao: byId("forRazao").value,
      cnpj: byId("forCnpj").value,
      email: byId("forEmail").value,
      telefone: byId("forTelefone").value
    });
    byId("formFornecedor").reset();
    rerender();
  });

  byId("btnGerarPedidos").addEventListener("click", () => {
    const selecionadas = state.cotacoes.filter((c) => c.selecionado);
    selecionadas.forEach((c) => {
      state.pedidos.push({
        id: ++state.seq.pedido,
        fornecedor: c.fornecedor,
        data: new Date().toLocaleDateString("pt-BR"),
        status: "ENVIADO",
        valor: c.preco * 100
      });
      const solicitacao = state.solicitacoes.find((s) => s.id === c.solicitacaoId);
      if (solicitacao) solicitacao.status = "CONCLUIDA";
    });
    state.cotacoes = state.cotacoes.filter((c) => !c.selecionado);
    rerender();
  });
}

setupNav();
setupForms();
rerender();
