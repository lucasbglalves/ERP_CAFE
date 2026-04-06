-- Migração para bancos já criados antes do CRUD Admin
-- Execute no MySQL Workbench (no schema erp_cafe)

USE erp_cafe;

-- Usuários: suporte a inativação
ALTER TABLE usuarios
  ADD COLUMN ativo BOOLEAN DEFAULT TRUE;

-- Solicitações: novo status e cancelamentos
ALTER TABLE solicitacoes_compra
  MODIFY status ENUM('PENDENTE','CANCELADA','EM_APROVACAO','APROVADA','REJEITADA','EM_COTACAO','CONCLUIDA') DEFAULT 'PENDENTE';

CREATE TABLE IF NOT EXISTS solicitacoes_cancelamentos (
  id_cancelamento INT AUTO_INCREMENT PRIMARY KEY,
  id_solicitacao INT NOT NULL,
  cancelado_por INT NOT NULL,
  motivo TEXT NOT NULL,
  data_cancelamento DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (id_solicitacao) REFERENCES solicitacoes_compra(id_solicitacao),
  FOREIGN KEY (cancelado_por) REFERENCES usuarios(id_usuario)
);

-- Documentos fiscais (NF-e)
ALTER TABLE notas_fiscais
  ADD COLUMN chave_acesso VARCHAR(44),
  ADD COLUMN arquivo_xml VARCHAR(255);

ALTER TABLE contas_pagar
  ADD COLUMN id_nota INT,
  ADD CONSTRAINT fk_contas_pagar_nota FOREIGN KEY (id_nota) REFERENCES notas_fiscais(id_nota);

-- Integração assíncrona: retorno do Estoque para Compras
CREATE TABLE IF NOT EXISTS integracao_estoque_retorno (
  id_retorno BIGINT AUTO_INCREMENT PRIMARY KEY,
  tipo VARCHAR(60) NOT NULL,
  referencia VARCHAR(80),
  payload JSON,
  recebido_em DATETIME DEFAULT CURRENT_TIMESTAMP
);

