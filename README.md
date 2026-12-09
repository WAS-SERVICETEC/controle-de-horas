# Controle de Horas

Sistema web para solicitação e aprovação de horas extras.

- **Gestor**: solicita horas extras para um colaborador (data, início, fim, motivo) e acompanha o status.
- **Aprovadora**: aprova ou recusa as solicitações pendentes. Recusa exige observação.
- **Administrador**: faz tudo acima e cadastra usuários (cada usuário entra com e-mail e senha).
- Histórico com filtros por mês, status, gestor e colaborador, e exportação para planilha (CSV).

PHP 8.1+ e MySQL/MariaDB, sem dependências externas.

## Estrutura

| Arquivo | O que faz |
|---|---|
| `login.php`, `logout.php`, `senha.php` | Entrada, saída e troca de senha |
| `nova.php` | Formulário de solicitação |
| `minhas.php` | Solicitações do gestor logado (pode cancelar as pendentes) |
| `aprovacao.php` | Fila de pendentes para aprovar/recusar |
| `historico.php` | Histórico com filtros e CSV |
| `usuarios.php` | Cadastro de usuários (só administrador) |
| `colaboradores.php` | Lista de colaboradores e importação da planilha (só administrador) |
| `colaboradores_busca.php` | Busca por parte do nome usada no formulário |
| `instalar.php` | Cria o primeiro administrador (só funciona com o banco vazio) |
| `inc/` | Conexão, sessão, segurança e layout |
| `database/schema.sql` | Estrutura do banco |

## Instalação no Plesk

1. Criar o subdomínio (ex.: `horas.unilentes.com.br`).
2. Em **Git**, apontar para `git@github.com:WAS-SERVICETEC/controle-de-horas.git`, branch `main`, chave Default.
   Caminho de implantação: `/<subdominio>/httpdocs` (a partir da raiz da assinatura).
3. Ativar implantação automática e cadastrar a URL do webhook do Plesk no GitHub (Settings → Webhooks, `application/json`, push).
4. Criar banco e usuário MySQL no Plesk e rodar `database/schema.sql` no phpMyAdmin.
5. No Gerenciador de Arquivos, copiar `config.exemplo.php` para `config.php` no httpdocs e preencher os dados do banco.
   O `config.php` nunca vai para o Git.
6. Ativar SSL (Let's Encrypt) no subdomínio.
7. Abrir `https://<subdominio>/instalar.php` e criar o administrador.
8. Entrar, ir em **Usuários** e cadastrar os gestores e a aprovadora. O sistema mostra uma senha temporária, que a pessoa troca no primeiro acesso.

## Colaboradores

Em **Colaboradores** (administrador), copie no Excel as colunas matrícula e nome (e, opcionalmente, setor) e cole no quadro de importação, ou envie um CSV. A importação atualiza quem já existe pela matrícula. Depois disso, na solicitação o gestor digita parte do nome ou a matrícula e escolhe na lista.

A planilha de colaboradores tem dados pessoais: ela nunca vai para o Git. O banco é atualizado sozinho quando uma versão nova precisa de tabelas novas.

## Rodar no computador

```
copy config.exemplo.php config.php   (e preencher com um MySQL local)
php -S localhost:8090
```

## Painel de horas (horas extras pagas na folha do Domínio)

Aba **Painel de horas** (administrador e aprovadora): total geral de horas extras e valor pago, por departamento,
mês a mês, por tipo de hora extra e por funcionário, com a comparação entre o que a folha pagou e o que foi
solicitado e aprovado aqui. Empresa fixa: **58** (`folha_empresa`).

O banco do Domínio fica na rede interna, então quem lê é o servidor **Apoio** — mesmo modelo do envio da produção do
Lensware para o CRM (`enviar-producao.pl`): script só de terminal/cron, que só LÊ o banco e manda por HTTPS com chave.

1. No `config.php` do Plesk, preencha `folha_chave` com uma chave longa (40 letras e números).
2. No Apoio, crie `/opt/crm/horas-extras.conf` (chmod 600, fora do SVN):
   ```
   chave = A_MESMA_folha_chave_DO_config.php
   url   = https://<subdominio-do-controle-de-horas>/api_folha.php
   dsn   = dbi:ODBC:DSN=DOMINIO
   usuario = ...
   senha   = ...
   ```
   Sem `dsn` no arquivo, o script usa `$bancoDominio`, `$usuarioDominio` e `$passwordDominio` do `/var/www/cgi-bin/db_acessos.cfg`.
3. Coloque `apoio/enviar-horas-extras.pl` no SVN dos painéis → `/var/www/cgi-bin/enviar-horas-extras.pl`
   (pelo navegador ele recusa: só terminal e cron).
4. Teste sem enviar: `perl /var/www/cgi-bin/enviar-horas-extras.pl --teste` (total por mês e os eventos encontrados).
5. Cron no Apoio, de hora em hora no horário comercial:
   `15 7-19 * * 1-6 /usr/bin/perl /var/www/cgi-bin/enviar-horas-extras.pl >> /var/log/horas-extras.log 2>&1`

Hora extra = evento cujo nome tem "EXTRA" ou "H.E." (50%, 100%, noturna, DSR s/ horas extras).
A quantidade de horas vem da coluna `coluna_horas` (padrão `fm.VALOR_INF`, troque no .conf se for outra); o valor é `VALOR_CAL`.
Cada envio manda tudo desde `desde` (padrão 2025-01-01) e o sistema substitui esse período: envio repetido não duplica.
