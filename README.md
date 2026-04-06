# ERP Café - Módulo de Compras (Funcional - PHP + MySQL)

Interface + API para fluxo completo de Compras (compatível com Estoque e Financeiro):

- Solicitação de compra por qualquer setor
- Aprovação (incluindo etapa financeira)
- Cotação com fornecedores
- Geração de pedido de compra
- Recebimento e conferência
- Geração automática para contas a pagar
- Cadastro de fornecedores

## Como executar

### 1) Criar o banco no MySQL Workbench

Execute o script:

- `db/schema.sql`

### 2) Configurar conexão do PHP com MySQL

Defina as variáveis de ambiente (exemplos):

- `DB_HOST=127.0.0.1`
- `DB_PORT=3306`
- `DB_NAME=erp_cafe`
- `DB_USER=root`
- `DB_PASSWORD=`

No Windows, você pode setar no PowerShell antes de rodar o PHP:

- `$env:DB_HOST="127.0.0.1"`
- `$env:DB_USER="root"`
- `$env:DB_PASSWORD=""`

### 3) Rodar o servidor PHP

Na raiz do projeto:

- `php -S localhost:8000`

Abra no navegador:

- `http://localhost:8000`

Os endpoints ficam em:

- `http://localhost:8000/api/health`

### Opção simples (apenas front)

1. Abra o arquivo `index.html` no navegador.

## Observação importante

Para o front funcionar 100%, use o servidor PHP (`php -S`) para servir o `api/` e permitir as chamadas AJAX.

## Integração com o grupo de Estoque

O módulo de Compras já está pronto para integração bidirecional:

> Modo simplificado para trabalho acadêmico: os endpoints abaixo não exigem chave.

### 1) Estoque consome eventos de Compras (pull + ACK)

- `GET /api/integracoes/estoque/eventos?since_id=0&limit=100&pendentes=1`
- `POST /api/integracoes/estoque/eventos/{id}/ack`
  - Marca evento como processado no lado Compras

### 2) Estoque envia retornos para Compras (push)

- `POST /api/integracoes/estoque/retornos`
  - Body JSON exemplo:
    - `{"tipo":"RECEBIMENTO_CONFERIDO","referencia":"id_pedido=12","payload":{"id_pedido":12,"status":"CONFERIDO","observacao":"Tudo ok"}}`

### 3) Compras consulta retornos recebidos

- `GET /api/integracoes/estoque/retornos?limit=100`
  - Usa autenticação normal por usuário (`X-User-Id`)
  - Também disponível na tela **Integração Estoque** da interface
