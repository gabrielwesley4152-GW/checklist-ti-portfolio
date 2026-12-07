# Checklist Diário de TI

Painel web para a rotina diária da equipe de TI: em vez de uma planilha que alguém preenche de memória, o sistema **testa sozinho** servidores, gravadores de câmeras (NVR/DVR), links e serviços, e deixa para o técnico só o que precisa de olho humano ("as câmeras estão com imagem?", "o backup da noite terminou?").

> Este projeto foi desenvolvido para uso real no departamento de TI de uma empresa. Nesta versão pública, IPs, nomes de servidores e sistemas internos foram trocados por exemplos genéricos, e o banco de dados não está incluído.

![Diagrama: como o Checklist Diário de TI funciona](docs/diagrama.svg)

## O problema

A conferência diária era feita "no olho": abrir cada servidor, pingar cada gravador, lembrar de quais TVs mostram as câmeras. Quando algo caía, ninguém sabia desde quando, e não havia histórico do que foi verificado.

## O que o sistema faz

- **Testes automáticos** rodando em paralelo na primeira abertura do dia:
  - **Ping** (lê a saída do `ping` do Windows procurando `TTL=`);
  - **Porta TCP** (`fsockopen`), útil para equipamentos que bloqueiam ICMP, como NVRs (porta 37777) e TVs com VNC (5900);
  - **Página web** (cURL; `401/403` conta como "no ar", porque o serviço respondeu).
- **Itens manuais** com OK / Falha / N/A e observação, para o que não dá para automatizar.
- **Painel escuro estilo NOC**: indicadores de andamento, OK, falhas e pendentes que funcionam também como filtro, e cartões por equipamento com borda colorida de status.
- **Atalhos de acesso** em cada equipamento: baixa um `.rdp` (assinado digitalmente), abre `sftp://` no WinSCP ou `vnc://` no TightVNC, ou abre a página web.
- **Histórico** por dia: o que passou, o que falhou e a observação do dia.
- **Cadastro** de equipamentos com verificações sugeridas por tipo (servidor, NVR, TV, link, impressora...).
- **App de desktop**: PWA instalável pelo Edge e um script que cria um atalho em modo `--app` com ícone próprio.

## Stack

- **PHP 8** puro, sem framework
- **SQLite** em modo WAL (zero instalação de banco; os testes paralelos gravam ao mesmo tempo)
- **JavaScript** puro no front-end
- **PowerShell** para os instaladores (atalho, handler `vnc://`, certificado de assinatura de `.rdp`)

## Decisões técnicas

- **Roda dentro da rede (XAMPP/Apache)**, não na nuvem: só um servidor dentro da LAN consegue pingar e testar portas de IPs internos.
- **SQLite + WAL**: os testes disparam várias requisições ao mesmo tempo. Consultas de uma linha fecham o cursor na hora (`uma_linha()`) para evitar `database is locked`.
- **`.rdp` assinado** com `rdpsign` e um certificado próprio confiado na máquina: o Windows abre a conexão sem o aviso de "editor desconhecido".
- **Sem guardar senhas**: o acesso remoto usa as credenciais que o próprio Windows já guarda (Gerenciador de Credenciais). O sistema nunca vê nem armazena senha.

## Instalação

1. Copie a pasta para o `htdocs` do XAMPP (ou outro Apache com PHP 8 e extensões `pdo_sqlite` e `curl`).
2. Acesse `http://localhost/checklist-ti/`. O banco é criado sozinho em `data/` com um cadastro de exemplo (função `semear()` em `inc/app.php`).
3. Opcional, no PowerShell:
   - `ferramentas/instalar-atalho.ps1`: cria o atalho de app na Área de Trabalho;
   - `ferramentas/instalar-vnc.ps1`: registra o handler `vnc://`;
   - `ferramentas/instalar-assinatura-rdp.ps1` (como administrador): cria o certificado que assina os `.rdp`.

> Pensado para rede interna: não há login. Para expor fora da LAN, coloque autenticação na frente (Apache/proxy).

## Estrutura

```
├── index.php            # Tela "Hoje": KPIs, filtros e cartões
├── cadastro.php         # Equipamentos e verificações
├── historico.php        # Dias anteriores
├── api.php              # Endpoints JSON (testar, marcar status, observações)
├── acesso.php           # Gera e assina o .rdp
├── inc/
│   ├── app.php          # Banco, constantes, cadastro inicial
│   ├── testes.php       # Ping / porta TCP / HTTP
│   └── visual.php       # Layout e componentes
├── assets/              # CSS, JS e ícones
├── ferramentas/         # Instaladores PowerShell
├── manifest.webmanifest + sw.js   # PWA
└── data/                # Banco SQLite (fora do Git)
```

---

Quer um sistema parecido para a sua empresa? Fale comigo pelo **[WhatsApp (82) 99602-1569](https://wa.me/5582996021569)** ou por **[e-mail](mailto:gabrielwesley4152@gmail.com)**: me conte o problema e eu digo como resolveria.

Desenvolvido por **Gabriel Wesley**: sistemas sob medida, automação e monitoramento. Veja outros projetos no [meu perfil](https://github.com/gabrielwesley4152-GW).
