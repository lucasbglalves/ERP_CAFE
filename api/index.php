<?php

declare(strict_types=1);

require __DIR__ . '/config.php';

cors();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$path = is_string($path) ? $path : '/';

// Serve apenas /api/*
if (!str_starts_with($path, '/api')) {
  json_response(['error' => 'rota inválida'], 404);
}

// Remove prefixo /api
$route = substr($path, 4);
if ($route === '') $route = '/';

function audit(string $entidade, int $idEntidade, string $acao, ?int $idUsuario, array $detalhes = []): void {
  $pdo = db();
  $stmt = $pdo->prepare("INSERT INTO auditoria_log (entidade, id_entidade, acao, id_usuario, detalhes) VALUES (?,?,?,?,?)");
  $stmt->execute([$entidade, $idEntidade, $acao, $idUsuario, json_encode($detalhes)]);
}

function evento(string $tipo, string $referencia, array $payload = []): void {
  $pdo = db();
  $stmt = $pdo->prepare("INSERT INTO integracao_eventos (origem, tipo, referencia, payload) VALUES ('COMPRAS',?,?,?)");
  $stmt->execute([$tipo, $referencia, json_encode($payload)]);
}

try {
  $pdo = db();
  $user = current_user($pdo); // pode ser null (rotas públicas)

  // ---------- health ----------
  if ($method === 'GET' && $route === '/health') {
    $pdo->query("SELECT 1");
    json_response(['ok' => true]);
  }

  // ---------- integração com estoque ----------
  // Modelo pull: Estoque consulta eventos de Compras e faz ACK de processamento.
  if ($method === 'GET' && $route === '/integracoes/estoque/eventos') {
    require_integration_key();
    $sinceId = isset($_GET['since_id']) ? (int)$_GET['since_id'] : 0;
    $limit = isset($_GET['limit']) ? max(1, min(200, (int)$_GET['limit'])) : 100;
    $somentePendentes = !isset($_GET['pendentes']) || $_GET['pendentes'] !== '0';

    $sql = "SELECT id_evento, origem, tipo, referencia, payload, criado_em, processado, processado_em
              FROM integracao_eventos
             WHERE id_evento > ?";
    $params = [$sinceId];
    if ($somentePendentes) {
      $sql .= " AND processado = FALSE";
    }
    $sql .= " ORDER BY id_evento ASC LIMIT ?";
    $params[] = $limit;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    json_response($rows);
  }

  if ($method === 'POST' && preg_match('#^/integracoes/estoque/eventos/(\d+)/ack$#', $route, $m)) {
    require_integration_key();
    $idEvento = (int)$m[1];
    $stmt = $pdo->prepare("UPDATE integracao_eventos SET processado=TRUE, processado_em=NOW() WHERE id_evento=?");
    $stmt->execute([$idEvento]);
    json_response(['ok' => true]);
  }

  // Modelo push: Estoque envia retorno para Compras armazenar e consultar.
  if ($method === 'POST' && $route === '/integracoes/estoque/retornos') {
    require_integration_key();
    if (!table_exists($pdo, 'integracao_estoque_retorno')) {
      json_response(['error' => 'tabela de integração não existe; execute db/migrations.sql'], 400);
    }
    $b = read_json_body();
    $tipo = strtoupper(trim((string)($b['tipo'] ?? '')));
    $ref = trim((string)($b['referencia'] ?? ''));
    $payload = $b['payload'] ?? null;
    if ($tipo === '') json_response(['error' => 'tipo é obrigatório'], 400);

    $stmt = $pdo->prepare("INSERT INTO integracao_estoque_retorno (tipo, referencia, payload) VALUES (?,?,?)");
    $stmt->execute([$tipo, $ref !== '' ? $ref : null, json_encode($payload)]);
    $idRet = (int)$pdo->lastInsertId();
    evento('ESTOQUE_RETORNO_RECEBIDO', "id_retorno={$idRet}", ['id_retorno' => $idRet, 'tipo' => $tipo, 'referencia' => $ref]);
    json_response(['id_retorno' => $idRet], 201);
  }

  if ($method === 'GET' && $route === '/integracoes/estoque/retornos') {
    $u = require_user($pdo);
    require_role($u, ['COMPRADOR', 'ADMIN', 'FINANCEIRO']);
    if (!table_exists($pdo, 'integracao_estoque_retorno')) {
      json_response([]);
    }
    $limit = isset($_GET['limit']) ? max(1, min(200, (int)$_GET['limit'])) : 100;
    $stmt = $pdo->prepare("SELECT id_retorno, tipo, referencia, payload, recebido_em
                             FROM integracao_estoque_retorno
                         ORDER BY id_retorno DESC
                            LIMIT ?");
    $stmt->execute([$limit]);
    json_response($stmt->fetchAll());
  }

  // ---------- setores ----------
  if ($method === 'GET' && $route === '/setores') {
    require_user($pdo);
    $rows = $pdo->query("SELECT * FROM setores ORDER BY nome")->fetchAll();
    json_response($rows);
  }

  // ---------- usuarios ----------
  if ($method === 'GET' && $route === '/usuarios') {
    require_user($pdo);
    $hasAtivo = column_exists($pdo, 'usuarios', 'ativo');
    $sql = $hasAtivo
      ? "SELECT id_usuario, nome, email, perfil, id_setor, ativo FROM usuarios ORDER BY nome"
      : "SELECT id_usuario, nome, email, perfil, id_setor, 1 as ativo FROM usuarios ORDER BY nome";
    $rows = $pdo->query($sql)->fetchAll();
    json_response($rows);
  }

  if ($method === 'POST' && $route === '/usuarios') {
    $u = require_user($pdo);
    require_role($u, ['ADMIN']);
    $b = read_json_body();

    $nome = trim((string)($b['nome'] ?? ''));
    $email = trim((string)($b['email'] ?? ''));
    $senha = (string)($b['senha'] ?? '');
    $perfil = strtoupper(trim((string)($b['perfil'] ?? '')));
    $idSetor = (int)($b['id_setor'] ?? 0);
    $ativo = array_key_exists('ativo', $b) ? ((bool)$b['ativo'] ? 1 : 0) : 1;

    if ($nome === '' || $email === '' || $perfil === '' || $idSetor <= 0) json_response(['error' => 'dados obrigatórios ausentes'], 400);
    if (!in_array($perfil, ['SOLICITANTE','APROVADOR','COMPRADOR','FINANCEIRO','ADMIN'], true)) json_response(['error' => 'perfil inválido'], 400);

    $hasAtivo = column_exists($pdo, 'usuarios', 'ativo');
    if ($hasAtivo) {
      $stmt = $pdo->prepare("INSERT INTO usuarios (nome, email, senha, perfil, id_setor, ativo) VALUES (?,?,?,?,?,?)");
      $stmt->execute([$nome, $email, $senha !== '' ? $senha : null, $perfil, $idSetor, $ativo]);
    } else {
      $stmt = $pdo->prepare("INSERT INTO usuarios (nome, email, senha, perfil, id_setor) VALUES (?,?,?,?,?)");
      $stmt->execute([$nome, $email, $senha !== '' ? $senha : null, $perfil, $idSetor]);
    }
    $id = (int)$pdo->lastInsertId();
    audit('usuarios', $id, 'CREATE', (int)$u['id_usuario'], ['nome' => $nome, 'perfil' => $perfil]);
    json_response(['id_usuario' => $id], 201);
  }

  if ($method === 'PATCH' && preg_match('#^/usuarios/(\d+)$#', $route, $m)) {
    $u = require_user($pdo);
    require_role($u, ['ADMIN']);
    $id = (int)$m[1];
    $b = read_json_body();

    $perfil = isset($b['perfil']) ? strtoupper(trim((string)$b['perfil'])) : null;
    if ($perfil !== null && !in_array($perfil, ['SOLICITANTE','APROVADOR','COMPRADOR','FINANCEIRO','ADMIN'], true)) {
      json_response(['error' => 'perfil inválido'], 400);
    }
    $hasAtivo = column_exists($pdo, 'usuarios', 'ativo');
    $ativo = ($hasAtivo && array_key_exists('ativo', $b)) ? ((bool)$b['ativo'] ? 1 : 0) : null;
    $idSetor = array_key_exists('id_setor', $b) ? (int)$b['id_setor'] : null;

    $sql = $hasAtivo
      ? "UPDATE usuarios SET
            nome=COALESCE(?, nome),
            email=COALESCE(?, email),
            senha=CASE WHEN ? IS NULL THEN senha ELSE ? END,
            perfil=COALESCE(?, perfil),
            id_setor=COALESCE(?, id_setor),
            ativo=COALESCE(?, ativo)
          WHERE id_usuario=?"
      : "UPDATE usuarios SET
            nome=COALESCE(?, nome),
            email=COALESCE(?, email),
            senha=CASE WHEN ? IS NULL THEN senha ELSE ? END,
            perfil=COALESCE(?, perfil),
            id_setor=COALESCE(?, id_setor)
          WHERE id_usuario=?";
    $stmt = $pdo->prepare($sql);
    $senha = array_key_exists('senha', $b) ? (string)$b['senha'] : null;
    $params = [$b['nome'] ?? null, $b['email'] ?? null, $senha, $senha, $perfil, $idSetor];
    if ($hasAtivo) $params[] = $ativo;
    $params[] = $id;
    $stmt->execute($params);
    audit('usuarios', $id, 'UPDATE', (int)$u['id_usuario'], $b);
    json_response(['ok' => true]);
  }

  // ---------- produtos ----------
  if ($method === 'GET' && $route === '/produtos') {
    require_user($pdo);
    $rows = $pdo->query("SELECT id_produto, nome, descricao, unidade, estoque_atual, ativo FROM produtos ORDER BY nome")->fetchAll();
    json_response($rows);
  }

  if ($method === 'POST' && $route === '/produtos') {
    $u = require_user($pdo);
    require_role($u, ['ADMIN']);
    $b = read_json_body();
    $nome = trim((string)($b['nome'] ?? ''));
    if ($nome === '') json_response(['error' => 'nome é obrigatório'], 400);
    $stmt = $pdo->prepare("INSERT INTO produtos (nome, descricao, unidade, estoque_atual, ativo) VALUES (?,?,?,?,?)");
    $stmt->execute([$nome, $b['descricao'] ?? null, $b['unidade'] ?? null, 0, array_key_exists('ativo', $b) ? ((bool)$b['ativo'] ? 1 : 0) : 1]);
    $id = (int)$pdo->lastInsertId();
    audit('produtos', $id, 'CREATE', (int)$u['id_usuario'], ['nome' => $nome]);
    json_response(['id_produto' => $id], 201);
  }

  if ($method === 'PATCH' && preg_match('#^/produtos/(\d+)$#', $route, $m)) {
    $u = require_user($pdo);
    require_role($u, ['ADMIN']);
    $id = (int)$m[1];
    $b = read_json_body();
    $ativo = array_key_exists('ativo', $b) ? ((bool)$b['ativo'] ? 1 : 0) : null;
    $stmt = $pdo->prepare(
      "UPDATE produtos SET
         nome=COALESCE(?, nome),
         descricao=COALESCE(?, descricao),
         unidade=COALESCE(?, unidade),
         ativo=COALESCE(?, ativo)
       WHERE id_produto=?"
    );
    $stmt->execute([$b['nome'] ?? null, $b['descricao'] ?? null, $b['unidade'] ?? null, $ativo, $id]);
    audit('produtos', $id, 'UPDATE', (int)$u['id_usuario'], $b);
    json_response(['ok' => true]);
  }

  // ---------- fornecedores ----------
  if ($method === 'GET' && $route === '/fornecedores') {
    require_user($pdo);
    $rows = $pdo->query("SELECT * FROM fornecedores ORDER BY razao_social")->fetchAll();
    json_response($rows);
  }

  if ($method === 'POST' && $route === '/fornecedores') {
    $u = require_user($pdo);
    require_role($u, ['ADMIN']);
    $b = read_json_body();
    $razao = trim((string)($b['razao_social'] ?? ''));
    $cnpj = trim((string)($b['cnpj'] ?? ''));
    if ($razao === '' || $cnpj === '') json_response(['error' => 'razao_social e cnpj são obrigatórios'], 400);

    $stmt = $pdo->prepare("INSERT INTO fornecedores (razao_social, nome_fantasia, cnpj, email, telefone, endereco, ativo) VALUES (?,?,?,?,?,?,TRUE)");
    $stmt->execute([
      $razao,
      $b['nome_fantasia'] ?? null,
      $cnpj,
      $b['email'] ?? null,
      $b['telefone'] ?? null,
      $b['endereco'] ?? null
    ]);
    $id = (int)$pdo->lastInsertId();
    audit('fornecedores', $id, 'CREATE', (int)$u['id_usuario'], ['razao_social' => $razao]);
    json_response(['id_fornecedor' => $id], 201);
  }

  if ($method === 'PATCH' && preg_match('#^/fornecedores/(\d+)$#', $route, $m)) {
    $u = require_user($pdo);
    require_role($u, ['ADMIN']);
    $id = (int)$m[1];
    $b = read_json_body();
    $stmt = $pdo->prepare("UPDATE fornecedores SET razao_social=COALESCE(?, razao_social),
                                           nome_fantasia=COALESCE(?, nome_fantasia),
                                           cnpj=COALESCE(?, cnpj),
                                           email=COALESCE(?, email),
                                           telefone=COALESCE(?, telefone),
                                           endereco=COALESCE(?, endereco),
                                           ativo=COALESCE(?, ativo)
                             WHERE id_fornecedor=?");
    $ativo = array_key_exists('ativo', $b) ? ((bool)$b['ativo'] ? 1 : 0) : null;
    $stmt->execute([
      $b['razao_social'] ?? null,
      $b['nome_fantasia'] ?? null,
      $b['cnpj'] ?? null,
      $b['email'] ?? null,
      $b['telefone'] ?? null,
      $b['endereco'] ?? null,
      $ativo,
      $id
    ]);
    audit('fornecedores', $id, 'UPDATE', (int)$u['id_usuario'], $b);
    json_response(['ok' => true]);
  }

  // ---------- solicitacoes ----------
  if ($method === 'GET' && $route === '/solicitacoes') {
    require_user($pdo);
    $sql = "SELECT sc.id_solicitacao, sc.data_solicitacao, sc.id_usuario, u.nome AS usuario_nome, sc.id_setor, s.nome AS setor_nome, sc.justificativa, sc.status
              FROM solicitacoes_compra sc
              JOIN usuarios u ON u.id_usuario = sc.id_usuario
              JOIN setores s ON s.id_setor = sc.id_setor
          ORDER BY sc.id_solicitacao DESC";
    $rows = $pdo->query($sql)->fetchAll();
    json_response($rows);
  }

  if ($method === 'DELETE' && preg_match('#^/solicitacoes/(\d+)$#', $route, $m)) {
    $u = require_user($pdo);
    require_role($u, ['ADMIN']);
    $idSol = (int)$m[1];

    $pdo->beginTransaction();

    // valida existência
    $stmt = $pdo->prepare("SELECT id_solicitacao, status FROM solicitacoes_compra WHERE id_solicitacao=?");
    $stmt->execute([$idSol]);
    $sol = $stmt->fetch();
    if (!$sol) {
      $pdo->rollBack();
      json_response(['error' => 'solicitação não encontrada'], 404);
    }

    // remove dependências (FKs sem cascade)
    $pdo->prepare("DELETE FROM aprovacoes WHERE id_solicitacao=?")->execute([$idSol]);

    // cotação_itens depende de cotacoes
    $cotIds = $pdo->prepare("SELECT id_cotacao FROM cotacoes WHERE id_solicitacao=?");
    $cotIds->execute([$idSol]);
    $cotacoes = $cotIds->fetchAll();
    foreach ($cotacoes as $c) {
      $idCot = (int)$c['id_cotacao'];
      $pdo->prepare("DELETE FROM cotacao_itens WHERE id_cotacao=?")->execute([$idCot]);
    }
    $pdo->prepare("DELETE FROM cotacoes WHERE id_solicitacao=?")->execute([$idSol]);

    // itens da solicitação apagam por cascade; remove a solicitação
    $pdo->prepare("DELETE FROM solicitacoes_compra WHERE id_solicitacao=?")->execute([$idSol]);

    audit('solicitacoes_compra', $idSol, 'DELETE', (int)$u['id_usuario'], ['id_solicitacao' => $idSol, 'status' => $sol['status']]);
    evento('SOLICITACAO_EXCLUIDA', "id_solicitacao={$idSol}", ['id_solicitacao' => $idSol]);

    $pdo->commit();
    json_response(['ok' => true]);
  }

  if ($method === 'GET' && preg_match('#^/solicitacoes/(\d+)$#', $route, $m)) {
    require_user($pdo);
    $id = (int)$m[1];
    $stmt = $pdo->prepare("SELECT * FROM solicitacoes_compra WHERE id_solicitacao = ?");
    $stmt->execute([$id]);
    $sol = $stmt->fetch();
    if (!$sol) json_response(['error' => 'solicitação não encontrada'], 404);

    $it = $pdo->prepare("SELECT si.id_item, si.id_produto, p.nome AS produto_nome, si.quantidade, si.observacao
                           FROM solicitacao_itens si
                           JOIN produtos p ON p.id_produto = si.id_produto
                          WHERE si.id_solicitacao = ?
                       ORDER BY si.id_item");
    $it->execute([$id]);
    $itens = $it->fetchAll();
    json_response(['solicitacao' => $sol, 'itens' => $itens]);
  }

  if ($method === 'POST' && $route === '/solicitacoes') {
    $u = require_user($pdo);
    $b = read_json_body();
    // Regra: solicitação sempre pertence ao usuário autenticado (qualquer setor pode solicitar).
    $idUsuario = (int)($u['id_usuario'] ?? 0);
    $idSetor = (int)($u['id_setor'] ?? 0);
    $just = $b['justificativa'] ?? null;
    $itens = $b['itens'] ?? null;
    if ($idUsuario <= 0 || $idSetor <= 0) json_response(['error' => 'usuário autenticado inválido para solicitação'], 400);
    if (!is_array($itens) || count($itens) === 0) json_response(['error' => 'itens é obrigatório'], 400);

    $pdo->beginTransaction();
    // Fluxo ERP: Solicitação nasce PENDENTE e vai para COTAÇÃO antes de aprovação financeira.
    $stmt = $pdo->prepare("INSERT INTO solicitacoes_compra (id_usuario, id_setor, justificativa, status) VALUES (?,?,?,'PENDENTE')");
    $stmt->execute([$idUsuario, $idSetor, $just]);
    $idSol = (int)$pdo->lastInsertId();

    $stmtItem = $pdo->prepare("INSERT INTO solicitacao_itens (id_solicitacao, id_produto, quantidade, observacao) VALUES (?,?,?,?)");
    foreach ($itens as $it) {
      $idProd = (int)($it['id_produto'] ?? 0);
      $qtd = (float)($it['quantidade'] ?? 0);
      if ($idProd <= 0 || $qtd <= 0) {
        $pdo->rollBack();
        json_response(['error' => 'item inválido'], 400);
      }
      $stmtItem->execute([$idSol, $idProd, $qtd, $it['observacao'] ?? null]);
    }

    audit('solicitacoes_compra', $idSol, 'CREATE', $idUsuario, ['status' => 'PENDENTE']);
    evento('SOLICITACAO_CRIADA', "id_solicitacao={$idSol}", ['id_solicitacao' => $idSol]);

    $pdo->commit();
    json_response(['id_solicitacao' => $idSol], 201);
  }

  if ($method === 'POST' && preg_match('#^/solicitacoes/(\d+)/cancelar$#', $route, $m)) {
    $u = require_user($pdo);
    require_role($u, ['ADMIN']);
    $idSol = (int)$m[1];
    $b = read_json_body();
    $motivo = trim((string)($b['motivo'] ?? ''));
    if ($motivo === '') json_response(['error' => 'motivo é obrigatório'], 400);

    $pdo->beginTransaction();
    $stmt = $pdo->prepare("SELECT status FROM solicitacoes_compra WHERE id_solicitacao=?");
    $stmt->execute([$idSol]);
    $sol = $stmt->fetch();
    if (!$sol) {
      $pdo->rollBack();
      json_response(['error' => 'solicitação não encontrada'], 404);
    }
    if (in_array($sol['status'], ['CONCLUIDA'], true)) {
      $pdo->rollBack();
      json_response(['error' => 'não é permitido cancelar uma solicitação concluída'], 400);
    }
    $pdo->prepare("UPDATE solicitacoes_compra SET status='CANCELADA' WHERE id_solicitacao=?")->execute([$idSol]);
    $pdo->prepare("INSERT INTO solicitacoes_cancelamentos (id_solicitacao, cancelado_por, motivo) VALUES (?,?,?)")
      ->execute([$idSol, (int)$u['id_usuario'], $motivo]);
    audit('solicitacoes_compra', $idSol, 'CANCEL', (int)$u['id_usuario'], ['motivo' => $motivo]);
    evento('SOLICITACAO_CANCELADA', "id_solicitacao={$idSol}", ['id_solicitacao' => $idSol, 'motivo' => $motivo]);
    $pdo->commit();
    json_response(['ok' => true], 201);
  }

  // ---------- aprovacoes ----------
  if ($method === 'GET' && $route === '/aprovacoes') {
    require_user($pdo);
    $sql = "SELECT a.id_aprovacao, a.id_solicitacao, a.id_usuario, u.nome AS usuario_nome, a.nivel, a.status, a.data_aprovacao, a.comentario
              FROM aprovacoes a
              JOIN usuarios u ON u.id_usuario = a.id_usuario
          ORDER BY a.id_aprovacao DESC";
    $rows = $pdo->query($sql)->fetchAll();
    json_response($rows);
  }

  if ($method === 'PATCH' && preg_match('#^/aprovacoes/(\d+)$#', $route, $m)) {
    $u = require_user($pdo);
    // Boas práticas ERP: aprovação de pagamento é responsabilidade do FINANCEIRO.
    require_role($u, ['FINANCEIRO', 'ADMIN']);
    $idAp = (int)$m[1];
    $b = read_json_body();
    $status = strtoupper(trim((string)($b['status'] ?? '')));
    if (!in_array($status, ['APROVADO', 'REJEITADO'], true)) json_response(['error' => 'status inválido'], 400);

    $stmt = $pdo->prepare("SELECT * FROM aprovacoes WHERE id_aprovacao = ?");
    $stmt->execute([$idAp]);
    $ap = $stmt->fetch();
    if (!$ap) json_response(['error' => 'aprovação não encontrada'], 404);
    if (($u['perfil'] ?? null) === 'FINANCEIRO' && (int)$ap['id_usuario'] !== (int)$u['id_usuario']) {
      json_response(['error' => 'aprovação não atribuída a este usuário financeiro'], 403);
    }

    $pdo->beginTransaction();
    $upd = $pdo->prepare("UPDATE aprovacoes SET status=?, data_aprovacao=NOW(), comentario=? WHERE id_aprovacao=?");
    $upd->execute([$status, $b['comentario'] ?? null, $idAp]);

    // Atualiza status da solicitação
    $idSol = (int)$ap['id_solicitacao'];
    if ($status === 'REJEITADO') {
      $pdo->prepare("UPDATE solicitacoes_compra SET status='REJEITADA' WHERE id_solicitacao=?")->execute([$idSol]);
      evento('SOLICITACAO_REJEITADA', "id_solicitacao={$idSol}", ['id_solicitacao' => $idSol]);
    } else {
      // como a etapa financeira é obrigatória, APROVADO => solicitação APROVADA
      $pdo->prepare("UPDATE solicitacoes_compra SET status='APROVADA' WHERE id_solicitacao=?")->execute([$idSol]);
      evento('SOLICITACAO_APROVADA', "id_solicitacao={$idSol}", ['id_solicitacao' => $idSol]);
    }

    $pdo->commit();
    json_response(['ok' => true]);
  }

  // ---------- cotações / propostas ----------
  if ($method === 'GET' && $route === '/cotacoes') {
    require_user($pdo);
    $sql = "SELECT ci.id_item, c.id_cotacao, c.id_solicitacao, c.status AS cotacao_status,
                   ci.id_produto, p.nome AS produto_nome,
                   ci.id_fornecedor, f.razao_social AS fornecedor_nome,
                   ci.preco_unitario, ci.prazo_entrega, ci.selecionado
              FROM cotacao_itens ci
              JOIN cotacoes c ON c.id_cotacao = ci.id_cotacao
              JOIN produtos p ON p.id_produto = ci.id_produto
              JOIN fornecedores f ON f.id_fornecedor = ci.id_fornecedor
          ORDER BY ci.id_item DESC";
    $rows = $pdo->query($sql)->fetchAll();
    json_response($rows);
  }

  if ($method === 'POST' && $route === '/cotacoes/propostas') {
    $u = require_user($pdo);
    require_role($u, ['COMPRADOR', 'ADMIN']);
    $b = read_json_body();
    $idSol = (int)($b['id_solicitacao'] ?? 0);
    $idProd = (int)($b['id_produto'] ?? 0);
    $idFor = (int)($b['id_fornecedor'] ?? 0);
    $preco = (float)($b['preco_unitario'] ?? 0);
    $prazo = (int)($b['prazo_entrega'] ?? 0);
    if ($idSol <= 0 || $idProd <= 0 || $idFor <= 0 || $preco <= 0 || $prazo <= 0) json_response(['error' => 'dados inválidos'], 400);

    $pdo->beginTransaction();
    // usa uma cotação ABERTA por solicitação (para simplificar)
    $stmt = $pdo->prepare("SELECT id_cotacao FROM cotacoes WHERE id_solicitacao=? AND status='ABERTA' ORDER BY id_cotacao DESC LIMIT 1");
    $stmt->execute([$idSol]);
    $row = $stmt->fetch();
    if ($row) {
      $idCot = (int)$row['id_cotacao'];
    } else {
      $pdo->prepare("INSERT INTO cotacoes (id_solicitacao, status) VALUES (?, 'ABERTA')")->execute([$idSol]);
      $idCot = (int)$pdo->lastInsertId();
      // Ao entrar em cotação, só muda se ainda estiver pendente.
      $pdo->prepare("UPDATE solicitacoes_compra SET status='EM_COTACAO' WHERE id_solicitacao=? AND status='PENDENTE'")->execute([$idSol]);
    }

    $ins = $pdo->prepare("INSERT INTO cotacao_itens (id_cotacao, id_produto, id_fornecedor, preco_unitario, prazo_entrega, selecionado) VALUES (?,?,?,?,?,FALSE)");
    $ins->execute([$idCot, $idProd, $idFor, $preco, $prazo]);

    evento('PROPOSTA_CRIADA', "id_solicitacao={$idSol}", ['id_solicitacao' => $idSol, 'id_cotacao' => $idCot]);
    $pdo->commit();
    json_response(['id_cotacao' => $idCot], 201);
  }

  if ($method === 'POST' && preg_match('#^/solicitacoes/(\d+)/enviar-financeiro$#', $route, $m)) {
    $u = require_user($pdo);
    require_role($u, ['COMPRADOR', 'ADMIN']);
    $idSol = (int)$m[1];

    $pdo->beginTransaction();
    $stmt = $pdo->prepare("SELECT status FROM solicitacoes_compra WHERE id_solicitacao=?");
    $stmt->execute([$idSol]);
    $sol = $stmt->fetch();
    if (!$sol) { $pdo->rollBack(); json_response(['error' => 'solicitação não encontrada'], 404); }
    if ($sol['status'] !== 'EM_COTACAO') { $pdo->rollBack(); json_response(['error' => 'solicitação precisa estar EM_COTACAO'], 400); }

    // exige pelo menos uma proposta selecionada
    $q = $pdo->prepare("SELECT COUNT(*) as c
                          FROM cotacao_itens ci
                          JOIN cotacoes c ON c.id_cotacao = ci.id_cotacao
                         WHERE c.id_solicitacao=? AND ci.selecionado=TRUE");
    $q->execute([$idSol]);
    if ((int)($q->fetch()['c'] ?? 0) <= 0) { $pdo->rollBack(); json_response(['error' => 'selecione ao menos uma proposta para enviar ao financeiro'], 400); }

    // finaliza cotação(ões) abertas
    $pdo->prepare("UPDATE cotacoes SET status='FINALIZADA' WHERE id_solicitacao=? AND status='ABERTA'")->execute([$idSol]);
    $pdo->prepare("UPDATE solicitacoes_compra SET status='EM_APROVACAO' WHERE id_solicitacao=?")->execute([$idSol]);

    // cria aprovação para financeiro
    $fin = $pdo->query("SELECT id_usuario FROM usuarios WHERE perfil='FINANCEIRO' AND (ativo = TRUE OR ativo IS NULL) ORDER BY id_usuario LIMIT 1")->fetch();
    if (!$fin) { $pdo->rollBack(); json_response(['error' => 'Nenhum usuário FINANCEIRO cadastrado'], 400); }
    $idFinanceiro = (int)$fin['id_usuario'];
    $pdo->prepare("INSERT INTO aprovacoes (id_solicitacao, id_usuario, nivel, status) VALUES (?,?,1,'PENDENTE')")
      ->execute([$idSol, $idFinanceiro]);

    audit('solicitacoes_compra', $idSol, 'SEND_FINANCE', (int)$u['id_usuario'], ['id_financeiro' => $idFinanceiro]);
    evento('APROVACAO_FINANCEIRO_PENDENTE', "id_solicitacao={$idSol}", ['id_solicitacao' => $idSol, 'id_financeiro' => $idFinanceiro]);
    $pdo->commit();
    json_response(['ok' => true], 201);
  }

  if ($method === 'PATCH' && preg_match('#^/cotacao-itens/(\d+)$#', $route, $m)) {
    $u = require_user($pdo);
    require_role($u, ['COMPRADOR', 'ADMIN']);
    $idItem = (int)$m[1];
    $b = read_json_body();
    $sel = (bool)($b['selecionado'] ?? false);
    $stmt = $pdo->prepare("UPDATE cotacao_itens SET selecionado=? WHERE id_item=?");
    $stmt->execute([$sel ? 1 : 0, $idItem]);
    json_response(['ok' => true]);
  }

  // ---------- pedidos ----------
  if ($method === 'GET' && $route === '/pedidos') {
    require_user($pdo);
    $sql = "SELECT pc.id_pedido, pc.id_fornecedor, f.razao_social AS fornecedor_nome, pc.data_pedido, pc.status, pc.valor_total
              FROM pedidos_compra pc
              JOIN fornecedores f ON f.id_fornecedor = pc.id_fornecedor
          ORDER BY pc.id_pedido DESC";
    $rows = $pdo->query($sql)->fetchAll();
    json_response($rows);
  }

  if ($method === 'POST' && $route === '/pedidos/gerar') {
    $u = require_user($pdo);
    require_role($u, ['COMPRADOR', 'ADMIN']);
    // Gera pedidos a partir de itens de cotação selecionados.
    $pdo->beginTransaction();
    $b = read_json_body();
    $onlySol = (int)($b['id_solicitacao'] ?? 0);
    $sql = "SELECT ci.*, c.id_solicitacao
              FROM cotacao_itens ci
              JOIN cotacoes c ON c.id_cotacao = ci.id_cotacao
             WHERE ci.selecionado = TRUE";
    if ($onlySol > 0) {
      $stmt = $pdo->prepare($sql . " AND c.id_solicitacao=?");
      $stmt->execute([$onlySol]);
      $selecionados = $stmt->fetchAll();
    } else {
      $selecionados = $pdo->query($sql)->fetchAll();
    }
    if (count($selecionados) === 0) {
      $pdo->rollBack();
      json_response(['error' => 'nenhuma proposta selecionada'], 400);
    }

    // valida que a(s) solicitação(ões) está(ão) APROVADA(s)
    $solIds = array_values(array_unique(array_map(fn($r) => (int)$r['id_solicitacao'], $selecionados)));
    $in = implode(',', array_fill(0, count($solIds), '?'));
    $st = $pdo->prepare("SELECT id_solicitacao, status FROM solicitacoes_compra WHERE id_solicitacao IN ($in)");
    $st->execute($solIds);
    $statusBySol = [];
    foreach ($st->fetchAll() as $r) $statusBySol[(int)$r['id_solicitacao']] = $r['status'];
    foreach ($solIds as $sid) {
      if (($statusBySol[$sid] ?? null) !== 'APROVADA') { $pdo->rollBack(); json_response(['error' => "solicitação $sid não está APROVADA"], 400); }
    }

    // Agrupa por fornecedor
    $porFornecedor = [];
    foreach ($selecionados as $ci) {
      $porFornecedor[(int)$ci['id_fornecedor']][] = $ci;
    }

    foreach ($porFornecedor as $idFor => $itens) {
      $valorTotal = 0.0;

      $pdo->prepare("INSERT INTO pedidos_compra (id_fornecedor, status, valor_total) VALUES (?, 'ENVIADO', ?)")->execute([$idFor, $valorTotal]);
      $idPedido = (int)$pdo->lastInsertId();

      $insItem = $pdo->prepare("INSERT INTO pedido_itens (id_pedido, id_produto, quantidade, preco_unitario) VALUES (?,?,?,?)");
      foreach ($itens as $it) {
        // quantidade real vem da solicitação
        $qtdStmt = $pdo->prepare("SELECT quantidade FROM solicitacao_itens WHERE id_solicitacao=? AND id_produto=? LIMIT 1");
        $qtdStmt->execute([(int)$it['id_solicitacao'], (int)$it['id_produto']]);
        $qtdRow = $qtdStmt->fetch();
        $qtd = (float)($qtdRow['quantidade'] ?? 1);
        $preco = (float)$it['preco_unitario'];
        $valorTotal += $qtd * $preco;
        $insItem->execute([$idPedido, (int)$it['id_produto'], $qtd, $preco]);
      }
      $pdo->prepare("UPDATE pedidos_compra SET valor_total=? WHERE id_pedido=?")->execute([$valorTotal, $idPedido]);

      // conclusão da solicitação: pedido emitido
      foreach ($itens as $it) {
        $pdo->prepare("UPDATE solicitacoes_compra SET status='CONCLUIDA' WHERE id_solicitacao=?")->execute([(int)$it['id_solicitacao']]);
      }

      evento('PEDIDO_GERADO', "id_pedido={$idPedido}", ['id_pedido' => $idPedido, 'id_fornecedor' => $idFor]);
    }

    // limpa seleções
    $pdo->query("UPDATE cotacao_itens SET selecionado = FALSE WHERE selecionado = TRUE");
    $pdo->commit();
    json_response(['ok' => true], 201);
  }

  // ---------- recebimento (estoque) + contas a pagar (financeiro) ----------
  if ($method === 'POST' && preg_match('#^/pedidos/(\d+)/receber$#', $route, $m)) {
    $u = require_user($pdo);
    require_role($u, ['ESTOQUE', 'ADMIN', 'COMPRADOR', 'FINANCEIRO']);
    $idPedido = (int)$m[1];
    $b = read_json_body();
    $conferidoPor = (int)($b['conferido_por'] ?? 0);
    $statusRec = strtoupper(trim((string)($b['status'] ?? 'CONFERIDO')));
    if (!in_array($statusRec, ['CONFERIDO', 'DIVERGENTE'], true)) json_response(['error' => 'status inválido'], 400);

    $pdo->beginTransaction();
    $stmt = $pdo->prepare("SELECT * FROM pedidos_compra WHERE id_pedido=?");
    $stmt->execute([$idPedido]);
    $pedido = $stmt->fetch();
    if (!$pedido) {
      $pdo->rollBack();
      json_response(['error' => 'pedido não encontrado'], 404);
    }

    $pdo->prepare("INSERT INTO recebimentos (id_pedido, conferido_por, status) VALUES (?,?,?)")->execute([$idPedido, $conferidoPor > 0 ? $conferidoPor : null, $statusRec]);
    $pdo->prepare("UPDATE pedidos_compra SET status='RECEBIDO' WHERE id_pedido=?")->execute([$idPedido]);

    // atualiza estoque: soma itens do pedido
    $it = $pdo->prepare("SELECT id_produto, quantidade FROM pedido_itens WHERE id_pedido=?");
    $it->execute([$idPedido]);
    $itens = $it->fetchAll();
    $updEst = $pdo->prepare("UPDATE produtos SET estoque_atual = estoque_atual + ? WHERE id_produto=?");
    foreach ($itens as $i) {
      $updEst->execute([(float)$i['quantidade'], (int)$i['id_produto']]);
    }

    // cria contas a pagar (compatível com o módulo financeiro)
    evento('PEDIDO_RECEBIDO', "id_pedido={$idPedido}", ['id_pedido' => $idPedido, 'status_recebimento' => $statusRec]);

    $pdo->commit();
    json_response(['ok' => true], 201);
  }

  // ---------- NF-e (Brasil) + geração de contas a pagar ----------
  if ($method === 'POST' && preg_match('#^/pedidos/(\d+)/notas-fiscais$#', $route, $m)) {
    $u = require_user($pdo);
    require_role($u, ['FINANCEIRO', 'ADMIN']);
    $idPedido = (int)$m[1];

    // multipart/form-data
    $numero = trim((string)($_POST['numero_nota'] ?? ''));
    $dataEmissao = trim((string)($_POST['data_emissao'] ?? ''));
    $valorTotal = (float)($_POST['valor_total'] ?? 0);
    $chave = preg_replace('/\D+/', '', (string)($_POST['chave_acesso'] ?? ''));
    if ($numero === '' || $dataEmissao === '' || $valorTotal <= 0) json_response(['error' => 'dados obrigatórios ausentes'], 400);
    if ($chave !== '' && strlen($chave) !== 44) json_response(['error' => 'chave de acesso deve ter 44 dígitos'], 400);

    $pdo->beginTransaction();
    $pedido = $pdo->prepare("SELECT * FROM pedidos_compra WHERE id_pedido=?");
    $pedido->execute([$idPedido]);
    $p = $pedido->fetch();
    if (!$p) { $pdo->rollBack(); json_response(['error' => 'pedido não encontrado'], 404); }

    // 3-way match mínimo: pedido deve estar RECEBIDO e recebimento CONFERIDO
    if (($p['status'] ?? null) !== 'RECEBIDO') { $pdo->rollBack(); json_response(['error' => 'pedido ainda não foi recebido (3-way match)'], 400); }
    $rec = $pdo->prepare("SELECT status FROM recebimentos WHERE id_pedido=? ORDER BY id_recebimento DESC LIMIT 1");
    $rec->execute([$idPedido]);
    $r = $rec->fetch();
    if (($r['status'] ?? null) !== 'CONFERIDO') { $pdo->rollBack(); json_response(['error' => 'recebimento não está CONFERIDO (3-way match)'], 400); }

    // uploads
    $uploadDir = __DIR__ . '/uploads';
    ensure_upload_dir($uploadDir);
    $pdfPath = null;
    $xmlPath = null;
    if (!empty($_FILES['pdf']['name'])) {
      $name = preg_replace('/[^\w.\-]+/', '_', basename((string)$_FILES['pdf']['name']));
      $dest = $uploadDir . '/' . time() . '_nf_' . $name;
      if (!move_uploaded_file($_FILES['pdf']['tmp_name'], $dest)) { $pdo->rollBack(); json_response(['error' => 'falha ao salvar PDF'], 500); }
      $pdfPath = 'api/uploads/' . basename($dest);
    }
    if (!empty($_FILES['xml']['name'])) {
      $name = preg_replace('/[^\w.\-]+/', '_', basename((string)$_FILES['xml']['name']));
      $dest = $uploadDir . '/' . time() . '_nfe_' . $name;
      if (!move_uploaded_file($_FILES['xml']['tmp_name'], $dest)) { $pdo->rollBack(); json_response(['error' => 'falha ao salvar XML'], 500); }
      $xmlPath = 'api/uploads/' . basename($dest);
    }

    $pdo->prepare("INSERT INTO notas_fiscais (id_pedido, numero_nota, chave_acesso, data_emissao, valor_total, arquivo, arquivo_xml)
                   VALUES (?,?,?,?,?,?,?)")
      ->execute([$idPedido, $numero, $chave !== '' ? $chave : null, $dataEmissao, $valorTotal, $pdfPath, $xmlPath]);
    $idNota = (int)$pdo->lastInsertId();

    // gera contas a pagar (padrão: vencimento +30 dias; em ERP real viria da condição de pagamento)
    $idFor = (int)$p['id_fornecedor'];
    $venc = today_plus_days(30);
    $pdo->prepare("INSERT INTO contas_pagar (id_pedido, id_nota, id_fornecedor, valor, data_vencimento, status)
                   VALUES (?,?,?,?,?, 'PENDENTE')")
      ->execute([$idPedido, $idNota, $idFor, $valorTotal, $venc]);

    evento('NFE_LANCADA', "id_pedido={$idPedido}", ['id_pedido' => $idPedido, 'id_nota' => $idNota, 'chave_acesso' => $chave ?: null]);
    evento('CONTA_GERADA', "id_pedido={$idPedido}", ['id_pedido' => $idPedido, 'id_nota' => $idNota, 'data_vencimento' => $venc]);
    audit('notas_fiscais', $idNota, 'CREATE', (int)$u['id_usuario'], ['id_pedido' => $idPedido, 'numero_nota' => $numero]);

    $pdo->commit();
    json_response(['id_nota' => $idNota], 201);
  }

  // ---------- financeiro ----------
  if ($method === 'GET' && $route === '/contas-pagar') {
    require_user($pdo);
    $sql = "SELECT cp.*, f.razao_social AS fornecedor_nome
              FROM contas_pagar cp
              JOIN fornecedores f ON f.id_fornecedor = cp.id_fornecedor
          ORDER BY cp.id_conta DESC";
    $rows = $pdo->query($sql)->fetchAll();
    json_response($rows);
  }

  json_response(['error' => 'rota não encontrada'], 404);
} catch (Throwable $e) {
  json_response(['error' => $e->getMessage()], 500);
}

