-- =========================================
-- ERP CAFÉ - BANCO DE DADOS (COMPRAS)
-- =========================================
-- Observação: este script segue o modelo fornecido pelo grupo
-- para garantir compatibilidade com Estoque e Financeiro.

DROP DATABASE IF EXISTS erp_cafe;
CREATE DATABASE erp_cafe;
USE erp_cafe;

-- =========================================
-- SETORES
-- =========================================

CREATE TABLE setores (
    id_setor INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL
);

-- =========================================
-- USUÁRIOS
-- =========================================

CREATE TABLE usuarios (
    id_usuario INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE,
    senha VARCHAR(255),
    perfil ENUM('SOLICITANTE','APROVADOR','COMPRADOR','FINANCEIRO','ADMIN'),
    id_setor INT,
    ativo BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (id_setor) REFERENCES setores(id_setor)
);

-- =========================================
-- PRODUTOS / MATERIAIS
-- =========================================

CREATE TABLE produtos (
    id_produto INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(150) NOT NULL,
    descricao TEXT,
    unidade VARCHAR(20),
    estoque_atual DECIMAL(10,2) DEFAULT 0,
    ativo BOOLEAN DEFAULT TRUE
);

-- =========================================
-- FORNECEDORES
-- =========================================

CREATE TABLE fornecedores (
    id_fornecedor INT AUTO_INCREMENT PRIMARY KEY,
    razao_social VARCHAR(150),
    nome_fantasia VARCHAR(150),
    cnpj VARCHAR(20) UNIQUE,
    email VARCHAR(100),
    telefone VARCHAR(20),
    endereco TEXT,
    ativo BOOLEAN DEFAULT TRUE
);

-- =========================================
-- SOLICITAÇÃO DE COMPRA
-- =========================================

CREATE TABLE solicitacoes_compra (
    id_solicitacao INT AUTO_INCREMENT PRIMARY KEY,
    data_solicitacao DATETIME DEFAULT CURRENT_TIMESTAMP,
    id_usuario INT,
    id_setor INT,
    justificativa TEXT,
    status ENUM(
        'PENDENTE',
        'CANCELADA',
        'EM_APROVACAO',
        'APROVADA',
        'REJEITADA',
        'EM_COTACAO',
        'CONCLUIDA'
    ) DEFAULT 'PENDENTE',

    FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario),
    FOREIGN KEY (id_setor) REFERENCES setores(id_setor)
);

-- Cancelamento (boa prática: não apagar, registrar motivo)
CREATE TABLE solicitacoes_cancelamentos (
    id_cancelamento INT AUTO_INCREMENT PRIMARY KEY,
    id_solicitacao INT NOT NULL,
    cancelado_por INT NOT NULL,
    motivo TEXT NOT NULL,
    data_cancelamento DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_solicitacao) REFERENCES solicitacoes_compra(id_solicitacao),
    FOREIGN KEY (cancelado_por) REFERENCES usuarios(id_usuario)
);

CREATE TABLE solicitacao_itens (
    id_item INT AUTO_INCREMENT PRIMARY KEY,
    id_solicitacao INT,
    id_produto INT,
    quantidade DECIMAL(10,2),
    observacao TEXT,

    FOREIGN KEY (id_solicitacao) REFERENCES solicitacoes_compra(id_solicitacao)
        ON DELETE CASCADE,
    FOREIGN KEY (id_produto) REFERENCES produtos(id_produto)
);

-- =========================================
-- FLUXO DE APROVAÇÃO
-- =========================================

CREATE TABLE aprovacoes (
    id_aprovacao INT AUTO_INCREMENT PRIMARY KEY,
    id_solicitacao INT,
    id_usuario INT,
    nivel INT,
    status ENUM('PENDENTE','APROVADO','REJEITADO') DEFAULT 'PENDENTE',
    data_aprovacao DATETIME,
    comentario TEXT,

    FOREIGN KEY (id_solicitacao) REFERENCES solicitacoes_compra(id_solicitacao),
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario)
);

-- =========================================
-- COTAÇÕES
-- =========================================

CREATE TABLE cotacoes (
    id_cotacao INT AUTO_INCREMENT PRIMARY KEY,
    id_solicitacao INT,
    data_cotacao DATETIME DEFAULT CURRENT_TIMESTAMP,
    status ENUM('ABERTA','FINALIZADA') DEFAULT 'ABERTA',

    FOREIGN KEY (id_solicitacao) REFERENCES solicitacoes_compra(id_solicitacao)
);

CREATE TABLE cotacao_itens (
    id_item INT AUTO_INCREMENT PRIMARY KEY,
    id_cotacao INT,
    id_produto INT,
    id_fornecedor INT,
    preco_unitario DECIMAL(10,2),
    prazo_entrega INT,
    selecionado BOOLEAN DEFAULT FALSE,

    FOREIGN KEY (id_cotacao) REFERENCES cotacoes(id_cotacao)
        ON DELETE CASCADE,
    FOREIGN KEY (id_produto) REFERENCES produtos(id_produto),
    FOREIGN KEY (id_fornecedor) REFERENCES fornecedores(id_fornecedor)
);

-- =========================================
-- PEDIDO DE COMPRA
-- =========================================

CREATE TABLE pedidos_compra (
    id_pedido INT AUTO_INCREMENT PRIMARY KEY,
    id_fornecedor INT,
    data_pedido DATETIME DEFAULT CURRENT_TIMESTAMP,
    status ENUM(
        'ABERTO',
        'ENVIADO',
        'RECEBIDO',
        'CANCELADO'
    ) DEFAULT 'ABERTO',
    valor_total DECIMAL(12,2),

    FOREIGN KEY (id_fornecedor) REFERENCES fornecedores(id_fornecedor)
);

CREATE TABLE pedido_itens (
    id_item INT AUTO_INCREMENT PRIMARY KEY,
    id_pedido INT,
    id_produto INT,
    quantidade DECIMAL(10,2),
    preco_unitario DECIMAL(10,2),

    FOREIGN KEY (id_pedido) REFERENCES pedidos_compra(id_pedido)
        ON DELETE CASCADE,
    FOREIGN KEY (id_produto) REFERENCES produtos(id_produto)
);

-- =========================================
-- RECEBIMENTO (ESTOQUE)
-- =========================================

CREATE TABLE recebimentos (
    id_recebimento INT AUTO_INCREMENT PRIMARY KEY,
    id_pedido INT,
    data_recebimento DATETIME DEFAULT CURRENT_TIMESTAMP,
    conferido_por INT,
    status ENUM('PENDENTE','CONFERIDO','DIVERGENTE') DEFAULT 'PENDENTE',

    FOREIGN KEY (id_pedido) REFERENCES pedidos_compra(id_pedido),
    FOREIGN KEY (conferido_por) REFERENCES usuarios(id_usuario)
);

-- =========================================
-- NOTAS FISCAIS
-- =========================================

CREATE TABLE notas_fiscais (
    id_nota INT AUTO_INCREMENT PRIMARY KEY,
    id_pedido INT,
    numero_nota VARCHAR(50),
    chave_acesso VARCHAR(44),
    data_emissao DATE,
    valor_total DECIMAL(12,2),
    arquivo VARCHAR(255),
    arquivo_xml VARCHAR(255),

    FOREIGN KEY (id_pedido) REFERENCES pedidos_compra(id_pedido)
);

-- =========================================
-- CONTAS A PAGAR (FINANCEIRO)
-- =========================================

CREATE TABLE contas_pagar (
    id_conta INT AUTO_INCREMENT PRIMARY KEY,
    id_pedido INT,
    id_nota INT,
    id_fornecedor INT,
    valor DECIMAL(12,2),
    data_vencimento DATE,
    status ENUM('PENDENTE','PAGO') DEFAULT 'PENDENTE',

    FOREIGN KEY (id_pedido) REFERENCES pedidos_compra(id_pedido),
    FOREIGN KEY (id_nota) REFERENCES notas_fiscais(id_nota),
    FOREIGN KEY (id_fornecedor) REFERENCES fornecedores(id_fornecedor)
);

-- =========================================
-- TABELAS AUXILIARES (INTEGRAÇÃO / AUDITORIA)
-- =========================================
-- Objetivo: facilitar integração entre módulos sem acoplamento forte.
-- Outros grupos podem consumir/ignorar essas tabelas sem quebrar o fluxo.

CREATE TABLE integracao_eventos (
    id_evento BIGINT AUTO_INCREMENT PRIMARY KEY,
    origem VARCHAR(50) NOT NULL, -- ex: 'COMPRAS'
    tipo VARCHAR(50) NOT NULL,   -- ex: 'PEDIDO_RECEBIDO', 'CONTA_GERADA'
    referencia VARCHAR(50),      -- ex: 'id_pedido=10'
    payload JSON,
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
    processado BOOLEAN DEFAULT FALSE,
    processado_em DATETIME
);

-- Retorno assíncrono do módulo de Estoque para Compras (consulta/histórico)
CREATE TABLE integracao_estoque_retorno (
    id_retorno BIGINT AUTO_INCREMENT PRIMARY KEY,
    tipo VARCHAR(60) NOT NULL,         -- ex: 'RECEBIMENTO_CONFERIDO', 'DIVERGENCIA_RECEBIMENTO'
    referencia VARCHAR(80),            -- ex: 'id_pedido=12'
    payload JSON,
    recebido_em DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE auditoria_log (
    id_log BIGINT AUTO_INCREMENT PRIMARY KEY,
    entidade VARCHAR(50) NOT NULL,  -- ex: 'solicitacoes_compra'
    id_entidade BIGINT NOT NULL,
    acao VARCHAR(30) NOT NULL,      -- ex: 'CREATE', 'UPDATE_STATUS'
    id_usuario INT,
    detalhes JSON,
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario)
);

-- =========================================
-- DADOS INICIAIS
-- =========================================

INSERT INTO setores (nome) VALUES
('Produção'),
('Financeiro'),
('Compras'),
('Estoque'),
('Administrativo');

INSERT INTO usuarios (nome, email, senha, perfil, id_setor) VALUES
('Ana (Produção)', 'ana@erp.local', '123', 'SOLICITANTE', 1),
('Carlos (Estoque)', 'carlos@erp.local', '123', 'SOLICITANTE', 4),
('Bruna (Compras)', 'bruna@erp.local', '123', 'COMPRADOR', 3),
('Fernanda (Financeiro)', 'fernanda@erp.local', '123', 'FINANCEIRO', 2),
('Admin', 'admin@erp.local', '123', 'ADMIN', 5);

INSERT INTO produtos (nome, descricao, unidade, estoque_atual, ativo) VALUES
('Saco de juta 60kg', 'Embalagem para café em grão', 'UN', 20, TRUE),
('Etiqueta térmica', 'Etiqueta para expedição', 'ROLO', 5, TRUE),
('Caixa de papelão 10kg', 'Caixa para café torrado/moído', 'UN', 50, TRUE);

INSERT INTO fornecedores (razao_social, nome_fantasia, cnpj, email, telefone, endereco, ativo) VALUES
('Juta Brasil Comércio', 'Juta Brasil', '12345678000199', 'contato@juta.com', '(11) 3000-0001', 'São Paulo - SP', TRUE),
('Label Tech Suprimentos', 'Label Tech', '22222222000110', 'vendas@label.com', '(31) 3555-9000', 'Belo Horizonte - MG', TRUE),
('Cafe Pack LTDA', 'Café Pack', '11111111000155', 'comercial@cafepack.com', '(21) 2111-9898', 'Rio de Janeiro - RJ', TRUE);

