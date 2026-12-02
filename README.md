# server-dashboard

Dashboard web em PHP para acompanhar CPU, memória, discos, uptime e serviços de um servidor Windows, com atualização automática.

![CI](https://github.com/Luca-css/server-dashboard/actions/workflows/ci.yml/badge.svg)
![PHP](https://img.shields.io/badge/PHP-8.2%20%7C%208.3-777BB4?logo=php&logoColor=white)
![License](https://img.shields.io/badge/license-MIT-00d4ff)

## Visão geral

O **server-dashboard** é uma página única (`index.php`) que coleta métricas do próprio host Windows via PowerShell/CIM e as exibe em cards com barras de uso coloridas por faixa de alerta. A mesma coleta está disponível em JSON (`?format=json`) para integração com outras ferramentas.

## Funcionalidades

- **CPU**: carga atual (%) e modelo do processador.
- **Memória RAM**: usada/total em GB e percentual.
- **Uptime** desde o último boot.
- **Disco C:** em destaque e tabela com todos os volumes quando houver mais de um.
- **Serviços**: até 20 serviços não desabilitados, com indicador de execução.
- **Alertas visuais**: CPU em alerta a partir de 70% e crítica a partir de 90%; RAM e discos em alerta a partir de 75% e críticos a partir de 90%.
- **Atualização automática** da página a cada 10 segundos.
- **Endpoint JSON**: `index.php?format=json`.

## Arquitetura

```
Navegador ──► index.php ──► Collector ──► PowerShell (-EncodedCommand) ──► CIM/WMI do Windows
                              │
                              └── Metrics (normalização, cálculos e faixas de alerta)
```

- **`src/`** (namespace `LucaCss\ServerDashboard`, PSR-4):
  - `Collector`: executa scripts PowerShell fixos e monta o array de métricas; o executor é injetável, o que permite testar sem Windows;
  - `Metrics`: funções puras (conversão de bytes/KB para GB, percentuais, uptime, normalização do JSON do `ConvertTo-Json`, status de serviço e faixas de alerta);
  - `PowerShell`: codifica o script em Base64 UTF-16LE e o executa com `-EncodedCommand`.
- **`bootstrap.php`** usa o autoload do Composer quando presente; sem `vendor/`, registra um autoloader PSR-4 mínimo.

Exemplo de resposta de `?format=json`:

```json
{
  "cpu": { "Name": "Intel(R) Xeon(R) ...", "LoadPercentage": 23 },
  "ram": { "total_gb": 16, "free_gb": 8.2, "used_gb": 7.8, "pct": 49 },
  "disks": [{ "name": "C", "used_gb": 280, "free_gb": 220, "total_gb": 500, "pct": 56 }],
  "uptime": "5d 12h 30m",
  "services": [{ "Name": "EventLog", "DisplayName": "Log de Eventos do Windows", "running": true }],
  "hostname": "SERVIDOR-01",
  "generated": "23/04/2026 14:30:00"
}
```

## Requisitos

- Windows 10/11 ou Windows Server com Windows PowerShell 5.1 (`powershell.exe` no PATH)
- PHP 8.1+ (CI em 8.2 e 8.3) com `shell_exec` habilitado e a extensão `mbstring`
- Composer (apenas para rodar os testes)

## Configuração

Nenhuma variável de ambiente é necessária: o dashboard não usa banco de dados nem credenciais e lê apenas o host local.

| Item | Valor |
|------|-------|
| Variáveis de ambiente | nenhuma |
| `disable_functions` (php.ini) | não pode incluir `shell_exec` |
| Conta do processo PHP | precisa de permissão para consultar CIM e listar serviços |

## Como executar

```powershell
php -S localhost:8000
```

Acesse `http://localhost:8000` (ou `http://localhost:8000/?format=json` para o JSON). Também funciona em IIS ou Apache no Windows, publicando a pasta do projeto.

## Testes

```bash
composer install
vendor/bin/phpunit
```

Os testes (PHPUnit 10) cobrem as faixas de alerta, conversões e percentuais, formatação de uptime, a normalização do JSON do PowerShell (objeto único × lista, drives vazios, status de serviço numérico ou textual), a montagem completa do `Collector` com um executor simulado e a codificação do `-EncodedCommand`. Rodam em Linux, sem PowerShell. O workflow `ci` executa lint (`php -l`) e testes em PHP 8.2 e 8.3.

## Estrutura

```
server-dashboard/
├── .github/workflows/ci.yml  # Lint + PHPUnit (PHP 8.2 e 8.3)
├── src/
│   ├── Collector.php         # Coleta das métricas
│   ├── Metrics.php           # Funções puras de cálculo/normalização
│   └── PowerShell.php        # Execução via -EncodedCommand
├── tests/                    # Testes PHPUnit
├── bootstrap.php             # Autoload
├── index.php                 # Dashboard + endpoint JSON
├── composer.json
└── phpunit.xml.dist
```

## Segurança

- **Sem injeção de comandos**: apenas scripts PowerShell fixos são executados, nenhum dado da requisição chega ao shell, e o envio via `-EncodedCommand` evita que aspas, pipes ou `$_` sejam reinterpretados pelo `cmd.exe`.
- **XSS**: todo texto vindo do sistema (hostname, nomes de serviços, modelo da CPU, unidades) é escapado com `htmlspecialchars` (`ENT_QUOTES | ENT_SUBSTITUTE`); valores numéricos são normalizados e limitados antes de irem para o HTML/CSS.
- **Configuração**: não há segredos nem credenciais no projeto.
- **Limitação conhecida**: a página **não possui autenticação** e expõe informações do host (nome, serviços, uso de recursos). Use-a em rede interna ou atrás de um proxy com controle de acesso.

## Licença

Distribuído sob a licença MIT. Veja [LICENSE](LICENSE).
