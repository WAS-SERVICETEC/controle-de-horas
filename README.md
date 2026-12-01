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
