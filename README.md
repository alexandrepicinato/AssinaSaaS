# AssinaSaaS — Plataforma SaaS PHP/MySQL de assinatura eletrônica

Sistema SaaS em PHP puro + MySQL para gerenciar contratos e assinaturas eletrônicas com planos, limite mensal, módulos premium e controle administrativo total.

## Recursos implementados

### Cliente/SaaS

- Registro público de qualquer usuário.
- Todo novo usuário entra automaticamente no plano **Free**.
- Plano Free com **10 assinaturas por mês**.
- Dashboard do cliente com quota mensal, saldo restante, status da conta e módulos premium liberados.
- Upload de contrato PDF.
- Link único de assinatura por token seguro.
- Armazenamento privado do PDF fora da pasta pública.
- Hash SHA-256 do PDF.
- Assinatura desenhada ou digitada.
- Registro de IP, user-agent, aceite, data UTC e hash no ato da assinatura.
- Certificado de evidências imprimível/salvável em PDF.
- Trilha de auditoria encadeada por hash.

### Admin

- Rota `/setup-admin` para criar o primeiro administrador.
- Painel `/admin` com métricas gerais.
- Gestão de clientes em `/admin/users`.
- O admin pode alterar:
  - nome;
  - e-mail;
  - perfil `customer` ou `admin`;
  - status `active` ou `suspended`;
  - plano;
  - limite mensal manual;
  - vencimento premium;
  - liberação por permuta/acordo manual;
  - notas internas;
  - módulos premium liberados.
- Gestão de planos em `/admin/plans`.
- Gestão de módulos premium em `/admin/modules`.
- Suporte a plano ilimitado usando limite `-1`.
- Suporte a cliente liberado por permuta, com campo próprio de observação.

---

## Requisitos

- PHP 8.1 ou superior.
- MySQL 5.7+/8 ou MariaDB 10.4+.
- Extensões PHP:
  - `pdo_mysql`
  - `fileinfo`
  - `mbstring`
  - `json`
- Apache com rewrite ou Nginx com `try_files`.

---

## Instalação

### 1. Banco

Importe o schema:

```bash
mysql -u root -p < database/schema.sql
```

O arquivo cria:

- banco `assinaturas`;
- tabela de usuários;
- planos;
- módulos;
- vínculo cliente/módulos;
- documentos;
- signatários;
- logs de auditoria.

Planos iniciais:

- `Free`: 10 assinaturas/mês;
- `Premium 100`: 100 assinaturas/mês;
- `Business Ilimitado`: ilimitado.

### 2. Ambiente

```bash
cp .env.example .env
nano .env
```

Exemplo:

```env
APP_NAME="AssinaSaaS"
APP_URL="https://assinatura.seudominio.com.br"
APP_DEBUG=false

DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=assinaturas
DB_USERNAME=assinaturas_user
DB_PASSWORD="SENHA_FORTE_AQUI"

MAIL_ENABLED=false
MAIL_FROM="contratos@seudominio.com.br"
```

Com `MAIL_ENABLED=false`, os convites são gravados em:

```text
storage/mail/mail.log
```

### 3. Primeiro administrador

Depois de subir o sistema, acesse:

```text
https://assinatura.seudominio.com.br/setup-admin
```

Crie o primeiro admin. Depois disso, essa rota fica bloqueada automaticamente.

---

## Instalação no HestiaCP

Supondo domínio `assinatura.seudominio.com.br` e usuário `USUARIO`:

```bash
cd /home/USUARIO/web/assinatura.seudominio.com.br
unzip assinatura_saas_php_mysql.zip -d /tmp/assinatura_saas
cp -a /tmp/assinatura_saas/assinatura_saas_php_mysql/app ./app
cp -a /tmp/assinatura_saas/assinatura_saas_php_mysql/storage ./storage
cp -a /tmp/assinatura_saas/assinatura_saas_php_mysql/database ./database
cp /tmp/assinatura_saas/assinatura_saas_php_mysql/.env.example ./.env
cp -a /tmp/assinatura_saas/assinatura_saas_php_mysql/public/. ./public_html/
chown -R USUARIO:USUARIO app storage database public_html .env
chmod -R 750 storage
chmod 640 .env
```

Depois edite `.env` e importe `database/schema.sql` no MySQL.

---

## Regra de quota mensal

O consumo mensal é calculado pela quantidade de signatários/convites criados no mês atual para os documentos daquele cliente.

A regra efetiva é:

1. Admin tem uso ilimitado.
2. Se `monthly_signature_limit_override` estiver preenchido, ele prevalece.
3. Caso contrário, usa o limite do plano.
4. Valor `-1` significa ilimitado.
5. Se o cliente estiver com `premium_until` vencido e o plano não for Free, o sistema usa o Free como plano efetivo.

---

## Permuta/acordo manual

No editor de cliente, o admin pode marcar:

```text
Liberado por permuta/acordo manual
```

E preencher as notas, por exemplo:

```text
Cliente liberado no Premium 100 em troca de divulgação mensal no Instagram.
```

Isso não cobra nada automaticamente; é um controle administrativo/manual para acordos fora do pagamento normal.

---

## Segurança mínima recomendada

- Use HTTPS obrigatório.
- Mantenha `app/`, `storage/`, `database/` e `.env` fora do diretório público.
- Configure backup diário de banco + storage.
- Configure SMTP real para produção.
- Use senha forte no admin.
- Proteja o painel admin com 2FA futuramente.
- Integre provedor ICP-Brasil/GOV.BR se precisar de assinatura qualificada.

---

## Estrutura

```text
app/
  bootstrap.php
  helpers.php
public/
  index.php
  assets/style.css
database/
  schema.sql
storage/
  contracts/
  mail/mail.log
  logs/
```

---

## Próximas evoluções sugeridas

- Pagamento recorrente via Mercado Pago/Stripe.
- Página pública de preços.
- Webhook para mudar plano automaticamente após pagamento.
- API REST para gerar contratos.
- Múltiplos signatários por contrato.
- Templates de contrato.
- Assinatura com certificado digital.
- 2FA para admin.
- Exportação CSV/PDF do uso mensal por cliente.

## Estrutura separada

O sistema foi reorganizado para não concentrar tudo em um único `index.php`:

```text
app/
  bootstrap.php              # ambiente, sessão e conexão PDO
  helpers.php                # funções utilitárias, CSRF, sessão, quotas e auditoria
  routes.php                 # mapa de rotas HTTP
  Controllers/
    AuthController.php       # login, registro e criação do primeiro admin
    DashboardController.php  # painel do cliente
    AdminController.php      # clientes, planos e módulos
    DocumentController.php   # upload, visualização, cancelamento e download de PDF
    SignController.php       # assinatura pública e certificado
  Models/
    DocumentModel.php        # consultas de documentos e signatários
  Views/
    layout.php               # cabeçalho, menu, flash messages e rodapé
public/
  index.php                  # front controller leve
  assets/style.css           # CSS
```

### Fluxo rápido de uso

1. Importe `database/schema.sql` no MySQL.
2. Copie `.env.example` para `.env` e ajuste banco, URL e e-mail.
3. Aponte o domínio para a pasta `public/`.
4. Acesse `/setup-admin` para criar o primeiro administrador.
5. Crie planos, módulos e clientes pelo painel admin.

