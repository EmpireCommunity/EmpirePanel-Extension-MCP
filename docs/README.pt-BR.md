# EmpirePanel MCP

![EmpirePanel MCP](../marketing/readme/social-preview.png)

Uma extensão para o painel [Pterodactyl 2.0](https://pterodactyl.io) que transforma o seu painel em um servidor
[MCP](https://modelcontextprotocol.io) remoto. Os usuários do painel conectam um agente de IA (Claude Code, Claude
Desktop, Cursor, VS Code, Codex e outros) aos servidores de jogo que já podem usar. O login é feito no navegador
(OAuth) e cada usuário decide o que o seu agente pode fazer. O administrador tem uma página para controlar tudo.

> English: [../README.md](../README.md)

**Estado:** `0.1.3`, em desenvolvimento. Ainda não use em produção.

## Como funciona (para usuários)

1. Abra o painel, vá em **Conta → AI Agent** e clique em **Copy prompt** (copiar o texto).
2. Cole o texto no seu agente de IA. Ele adiciona o painel como servidor MCP nas configurações.
3. Na primeira vez que o agente usar, o navegador abre o painel. Confira o nome do agente e clique em **Aprovar**.
4. Peça coisas como "reinicie meu servidor de Minecraft" ou "faça um backup e depois atualize o modpack".

Na mesma tela você muda o que o agente pode fazer (quais servidores, quanto poder, quais grupos de ferramentas) ou
desconecta o agente quando quiser. As instruções de cada programa estão em [clients.md](clients.md) (em inglês).

## Imagens

As telas aparecem no idioma do painel; estas estão em inglês.

<p>
  <img src="../marketing/readme/connect.png" alt="Conectar o agente" width="49%">
  <img src="../marketing/readme/permissions.png" alt="O que o agente pode fazer" width="49%">
</p>
<p>
  <img src="../marketing/readme/consent.png" alt="Tela de autorizar no navegador" width="38%">
  <img src="../marketing/readme/agents-activity.png" alt="Agentes conectados e ações recentes" width="60%">
</p>

![Ferramentas disponíveis](../marketing/readme/tools.png)

<p>
  <img src="../marketing/readme/admin.png" alt="Admin: visão geral e configurações gerais" width="55%">
  <img src="../marketing/readme/admin-limits.png" alt="Admin: segurança e limites" width="43%">
</p>

## Recursos

- **57 ferramentas em 12 grupos** para os usuários (lista abaixo), mais **12 ferramentas de administrador** que vêm
  **desligadas**. Além do básico, o agente consegue ler arquivos grandes por partes ou com filtro, editar um arquivo com
  segurança (ele recusa se o arquivo mudou no meio do caminho), procurar texto nos arquivos do servidor, esperar uma
  linha do console depois de um comando ou de ligar/desligar, olhar dentro de um `.jar` de mod (qual mod é, do que
  depende, resumo de uma `.class`) e pegar um link pronto para enviar arquivos grandes.
- **Três níveis por usuário**: `read` (só olhar), `standard` (alterar, sem apagar dados) e `full` (apagar, restaurar,
  reinstalar, forçar parada). O administrador define o nível mais alto permitido.
- **Servidores permitidos por usuário**: "Todos os servidores (inclui os novos)" ou uma lista escolhida.
- **Grupos de ferramentas por usuário**: desligue áreas inteiras (por exemplo, bancos de dados) para o seu agente.
- **Lista de agentes conectados** com botão Desconectar, e lista das últimas ações do agente (auditoria).
- **Confirmação nas ferramentas de risco**: o agente precisa confirmar de forma explícita antes de alterar algo.
- **Página do administrador**: chave geral (liga/desliga), quem pode usar, limites, domínios de download e endereços
  mostrados aos usuários, além do resumo de uso e de todas as conexões.
- Tudo passa pela API de cliente do próprio painel, então as permissões do painel e o registro de atividade continuam
  valendo. O que o agente fizer aparece no registro de atividade do painel marcado como **via MCP**.
- Um servidor suspenso, instalando, restaurando backup, em transferência ou num nó em manutenção não é alterado pelo
  agente; ele recebe o motivo.
- **Aviso por e-mail** quando um agente novo se conecta à sua conta (precisa do e-mail do painel configurado).
- Respeita a **verificação em duas etapas** do painel: conta que precisa de 2FA não conecta agente sem ela.

### Ferramentas

| Grupo | Ferramentas |
|---|---|
| `servers` | `list_servers`, `server_details`, `server_status`, `server_activity`, `rename_server` |
| `power` | `power` (ligar, desligar, reiniciar, forçar; pode esperar o estado chegar) |
| `console` | `read_console`, `send_command`, `wait_for_console` |
| `startup` | `list_startup`, `set_startup_variable`, `set_docker_image` |
| `files` | `list_files`, `read_file`, `search_files`, `inspect_archive`, `write_file`, `edit_file`, `create_folder`, `move`, `copy_file`, `compress`, `decompress`, `chmod`, `delete_files`, `file_download_link`, `upload_file_url` |
| `mods` | `pull_url` |
| `backups` | `list_backups`, `create_backup`, `backup_download_link`, `lock_backup`, `restore_backup`, `delete_backup` |
| `databases` | `list_databases`, `create_database`, `rotate_database_password`, `delete_database` |
| `schedules` | `list_schedules`, `create_schedule`, `update_schedule`, `run_schedule`, `delete_schedule`, `create_task`, `update_task`, `delete_task` |
| `network` | `list_allocations`, `add_allocation`, `set_allocation_note`, `set_primary_allocation`, `remove_allocation` |
| `users` | `list_permissions`, `list_subusers`, `create_subuser`, `update_subuser`, `remove_subuser` |
| `reinstall` | `reinstall_server` |
| `admin` | `admin_list_nodes`, `admin_list_eggs`, `admin_list_users`, `admin_list_all_servers`, `admin_server_info`, `admin_create_server`, `admin_update_build`, `admin_update_startup`, `admin_suspend_server`, `admin_unsuspend_server`, `admin_reinstall_server`, `admin_delete_server` |

> **As ferramentas de administrador mexem no painel inteiro, não em um servidor só** (criar e apagar servidores, mudar
> limites, suspender, listar todos os usuários). Elas ficam escondidas e são recusadas, a não ser que **as três coisas**
> sejam verdade: a opção `allow_admin_tools` está ligada (padrão: **desligada**), o usuário é administrador root e ele
> ligou o grupo `admin` na própria tela AI Agent. Elas usam a chave do próprio usuário na API de aplicação, e apagar
> um servidor exige o nome exato dele. Só ligue se você quer mesmo que um agente administre o painel.
- Inglês e português do Brasil (segue o idioma do painel).

## Requisitos

- Painel Pterodactyl **2.0.0-beta.2 ou mais novo** (testado na 2.0.0-beta.4), PHP 8.3+.
- O painel precisa abrir por HTTPS no endereço `APP_URL`.
- É preciso fazer uma mudança pequena no nginx do próprio painel (veja "Obrigatório: o nginx do painel" abaixo).

## Instalação

Pegue o pacote `.pteroext`: o arquivo pronto para instalar é distribuído no BuiltByBit, ou gere você mesmo a partir
deste código com `scripts/package.sh` (veja [DEVELOPMENT.md](DEVELOPMENT.md)). As versões do GitHub trazem só o código.
Depois faça uma destas opções:

- **Admin → Extensions → Install**, escolha o arquivo e marque **Enable after install**; ou
- no servidor do painel:

  ```bash
  php artisan p:extension:install /caminho/para/empire-mcp.pteroext --enable
  chown -R www-data:www-data /var/www/pterodactyl/extensions /var/www/pterodactyl/public/assets/extensions
  ```

Para **atualizar** para uma versão nova, instale o arquivo novo com `--replace` (configurações, conexões e o estado
ligado/desligado são mantidos): `php artisan p:extension:install /caminho/para/empire-mcp-<nova>.pteroext --replace`.
Na imagem Docker oficial o usuário do servidor web é `nginx`: use `chown -R nginx:nginx /app/extensions /app/public/assets/extensions`.

Se o painel roda em Docker, mantenha `/app/extensions` e `/app/public/assets/extensions` em volumes, senão a extensão
some quando o contêiner for recriado (o exemplo de Compose do painel já faz isso). Os usuários precisam recarregar a
página do painel depois da instalação.

### Obrigatório: o nginx do painel

Alguns programas MCP procuram os documentos de login (OAuth) na **raiz do site** (`/.well-known/oauth-protected-resource/mcp`,
`/.well-known/oauth-authorization-server/mcp`, `/.well-known/openid-configuration/mcp` e os dois primeiros sem `/mcp`). A
extensão responde essas rotas sozinha, mas o nginx do próprio painel (a imagem oficial do Docker e a configuração
documentada para instalação nativa) tem a regra `location ~ /\. { deny all; }`, que devolve **403** para `/.well-known/...`
e `/mcp/.well-known/...` antes de chegar no PHP. O `/mcp` em si funciona; só o login (OAuth) falha. Coloque estes blocos
na configuração do nginx do painel, **antes** do bloco `location ~ \.php$`:

```nginx
    # EmpirePanel MCP: OAuth discovery and MCP routes. Prefix (^~) matches skip the dotfile deny below,
    # which would otherwise block /.well-known/ and /mcp/.well-known/. Everything still goes to PHP.
    location ^~ /.well-known/oauth- {
        try_files $uri /index.php?$query_string;
    }
    location ^~ /.well-known/openid-configuration {
        try_files $uri /index.php?$query_string;
    }
    location ^~ /mcp/ {
        try_files $uri /index.php?$query_string;
    }
```

Depois teste e recarregue (imagem Docker: `docker exec <painel> nginx -t && docker exec <painel> nginx -s reload`). Onde fica
o arquivo e os detalhes estão em [reverse-proxy.md](reverse-proxy.md) (em inglês). Para conferir:

```bash
curl -s https://painel.exemplo.com/.well-known/oauth-authorization-server/mcp
```

Tem que voltar um JSON com o `issuer`. Se voltar 403, HTML ou 404, falta este passo. As regras para um proxy na frente do
painel (Traefik, Caddy, Apache) são opcionais e estão no mesmo arquivo.

### Primeira configuração

Por padrão, só **administradores root** podem usar o MCP (`access_mode = admins`). Abra **Admin → MCP**, escolha quem
pode usar, confira os limites e salve.

## Configuração

Admin → MCP. Valores padrão na segunda coluna.

| Opção | Padrão | O que faz |
|---|---|---|
| `enabled` | ligado | Chave geral. Desligado: `/mcp` responde 503 e nenhuma conexão nova é aceita. |
| `access_mode` | `admins` | Quem pode usar: `all` (todos), `listed` (lista) ou `admins` (só administradores). |
| `allowed_users` | vazio | Usuários ou e-mails (separados por vírgula ou linha) para o modo `listed`. |
| `max_level` | `full` | Nível mais alto que qualquer usuário pode escolher: `read`, `standard` ou `full`. |
| `enabled_groups` | todos | Grupos de ferramentas disponíveis. |
| `accept_api_keys` | ligado | Aceita também uma chave `ptlc_` da API de cliente (para programas sem OAuth). |
| `access_token_ttl` | 3600 s | Duração do token de acesso (300-86400). |
| `refresh_token_ttl_days` | 30 | Duração do token de renovação, renovada a cada uso (1-365). |
| `max_connections_per_user` | 10 | Conexões ativas por usuário (1-100). |
| `rate_limit_per_minute` | 120 | Chamadas de ferramenta por usuário por minuto. |
| `max_read_kb` | 256 | Maior arquivo que `read_file` devolve. |
| `max_write_kb` | 512 | Maior arquivo que `write_file` grava. |
| `download_domains` | hosts do Modrinth, CurseForge, GitHub, NeoForge, Forge e Fabric | Sites aceitos pela ferramenta de baixar por link (exato ou subdomínio). Vazio desliga a ferramenta. |
| `sftp_host` | vazio | Troca o endereço SFTP mostrado aos usuários (`host` ou `host:porta`). |
| `database_host_note` | vazio | Texto extra após o endereço do banco, ex.: "só interno". |
| `server_name` | `pterodactyl` | Nome do servidor MCP nos textos e instruções. |
| `extra_instructions` | vazio | Texto extra enviado aos agentes. |
| `internal_api_url` | vazio (= `APP_URL`) | Endereço que a extensão usa para falar com a API do próprio painel, ex.: `http://127.0.0.1`. |
| `internal_api_host` | vazio (= host do `APP_URL`) | Cabeçalho `Host` dessas chamadas quando `internal_api_url` é um IP. |
| `audit_retention_days` | 180 | Registros de auditoria mais antigos são apagados. |
| `allow_admin_tools` | desligado | Deixa os administradores root usarem as 12 ferramentas `admin` (eles também precisam ligar o grupo). Desligado: ninguém vê essas ferramentas. |
| `notify_on_connect` | ligado | Manda e-mail ao usuário quando um agente novo se conecta. Se o e-mail do painel não está configurado, não manda nada e não dá erro. |

## Segurança

- **OAuth 2.1 com PKCE (S256)**, registro dinâmico só de clientes públicos, endereço de retorno exato, tokens de
  renovação que giram (reusar um antigo revoga a conexão; os tokens de acesso antigos morrem a cada renovação). Os tokens
  ficam guardados **com hash**. A identificação do emissor (RFC 9207) e o recurso exato (RFC 8707) são exigidos.
- Aprovar uma conexão cria **uma chave da API de cliente** do usuário. Ela aparece em **Conta → Credenciais de API**
  (nota `MCP — <programa>`) e some ao desconectar.
- A aprovação só funciona numa sessão de navegador logada, nunca por chave de API.
- **As permissões do painel sempre valem**: o agente só faz o que aquele usuário já pode fazer, e ainda limitado pelas
  escolhas do usuário e pelos limites do administrador.
- Ferramentas que alteram ou apagam exigem confirmação explícita; forçar parada, apagar, restaurar e reinstalar exigem
  o nível `full`.
- Textos que vêm dos servidores de jogo (arquivos, logs, console, atividade) são marcados como **não confiáveis**, para
  o agente não obedecer ordens escondidas ali.
- Nenhuma chamada para fora, só para o próprio painel (loopback), verificações `HEAD` em sites permitidos e uma
  exceção: `inspect_archive` baixa o arquivo uma vez pelo link assinado que o painel devolve para o nó daquele servidor
  (sem redirecionamento, no máximo 16 MB, fica só na memória, nunca é executado nem gravado em disco).
- Expressões regulares, arquivos compactados e caminhos que vêm do agente são validados e têm limite (tamanho, tempo).
- Pedidos com cabeçalho `Origin` de outro site são recusados. O corpo do pedido é limitado a 1 MB.
- A auditoria guarda usuário, ferramenta, servidor e resultado, nunca argumentos nem conteúdo de arquivos.

Para avisar sobre uma falha de segurança, veja [../SECURITY.md](../SECURITY.md).

## Limitações

- `read_console` devolve no máximo as **últimas 100 linhas** (limite do Wings); não é uma transmissão ao vivo.
- O painel limita as rotas raiz a **120 pedidos por minuto por IP**. Atrás da Cloudflare ou de outro proxy, configure os
  proxies confiáveis do painel para ele ver o IP real; senão todos os usuários dividem o mesmo limite.
- As respostas são JSON simples (sem eventos SSE); GET em `/mcp` responde 405.
- O Pterodactyl 2.0 está em beta; a API de extensões pode mudar.

## Desinstalar

Admin → Extensions → remover, ou `php artisan p:extension:remove empire-mcp`. As tabelas `ext_empire_mcp_*` e as
configurações **ficam guardadas**, para voltarem se você reinstalar. Para apagar os dados, apague as tabelas à mão. As
chaves de API chamadas `MCP — …` podem ser apagadas em Credenciais de API.

## Desenvolvimento

Veja [DEVELOPMENT.md](DEVELOPMENT.md) e [SPEC.md](SPEC.md) (em inglês).

## Ajuda

Discord: <https://empirecommunity.org/discord>. Problemas: o rastreador de issues do GitHub. Segurança: veja
[../SECURITY.md](../SECURITY.md).

## Licença

GNU General Public License v3.0. Feito pela [EmpireCommunity](https://github.com/EmpireCommunity).
