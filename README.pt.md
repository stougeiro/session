[English](README.md) | [Português](README.pt.md)

![PHP](https://img.shields.io/badge/PHP-%20^8.3-777BB4)
![PHPStan-Level](https://img.shields.io/badge/PHPStan-Level%209-224488)
![Pest-php](https://img.shields.io/badge/Tests-Passed-019733)
![License](https://img.shields.io/badge/License-MIT-777)

# Session

Um gerenciador de sessões leve, previsível e otimizado para aplicações PHP-FPM.
Este pacote oferece uma implementação completa e pronta para produção de sessões
PHP com:
- ciclo de vida customizado
- expiração automática
- regeneração segura
- handlers de armazenamento plugáveis
- backend SQLite otimizado
- padrões estritos e seguros
  
Ele é construído sobre `session_start()` e `$_SESSION` nativos do PHP, mas
adiciona uma arquitetura limpa, moderna e extensível que evita as armadilhas do
sistema de sessões padrão.

## ✨ Recursos

- **Substituto direto para sessões nativas do PHP**  
  Usa `session_start()` e `$_SESSION`, mas com ciclo de vida previsível e
  padrões mais seguros.

- **Ciclo de vida customizado**  
  Expiração automática baseada na última atividade, intervalo de regeneração
  configurável e modo estrito habilitado por padrão.

- **Handlers de armazenamento plugáveis**  
  Escolha entre:
    - Armazenamento em arquivos (otimizado)
    - Armazenamento SQLite (alta performance, WAL, mmap, I/O preguiçoso, cache interno)

- **Handler SQLite otimizado**  
  Modo WAL, mmap, prepared statements, escritas preguiçosas, cache interno em
  RAM, tabelas `WITHOUT ROWID` e GC indexado.

- **Padrões seguros**  
  Modo estrito, sessões apenas via cookie, suporte a SameSite, cookies seguros
  quando HTTPS é detectado.

- **Comportamento previsível**  
  Sem mágica. Sem lock-in de framework. Sem efeitos colaterais ocultos.

- **Integração simples**  
  Funciona com qualquer router, pipeline de middleware ou container de DI em
  ambientes PHP-FPM.

---

## 📦 Instalação

Instale via Composer:

```bash
composer require stougeiro/session
```

## 🚀 Exemplo de uso

### Uso básico

```php
use STDW\Session\SessionConfig;
use STDW\Session\Session;

$config = new SessionConfig([
    'name' => 'MYSESSID',
    'handler' => 'sqlite', // ou "file"
    'storage' => __DIR__ .'/path/to/storage',

    'gc' => [
        'maxlifetime' => 1800, // 30 minutos
        'probability' => 1,
        'divisor' => 100,
    ],

    'cookie' => [
        'lifetime' => 0,
        'same_site' => 'Lax',
    ],

    'guard' => [
        'regeneration' => 300, // 5 minutos
    ],

    'extra' => [],
]);

$session = new Session($config);
$session->start();

// armazenar dados
$session->set('user_id', 42);

// recuperar dados
$userId = $session->get('user_id');

// regenerar id explicitamente
$session->regenerate();

// remover dados
$session->remove('user_id');

// destruir sessão
$session->destroy();
```

### Exemplo de middleware

```php
$session->start();

if ( ! $session->has('user_id')) {
    return redirect('/login');
}

// área autenticada...
```

## 📊 Benchmark exploratório

O benchmark usa `stougeiro/bench` (Simple Bench), uma ferramenta de medição, não um gate de CI. Ele serve para
comparar cenários, identificar gargalos e avaliar tradeoffs de
segurança/performance na mesma máquina e versão do PHP.

```bash
composer bench
composer bench -- --filter=session
composer bench -- --json
composer bench -- --save=bench-baseline.json
composer bench -- --baseline=bench-baseline.json
composer bench -- --include-optional --filter=native
```

Roda sem PCOV/Xdebug e reporta média, mediana, p95, ops/s e pico de memória por
cenário. Arquivos de baseline são locais e não são versionados.

---

---

## 🧠 Por quê?

O sistema de sessões nativo do PHP é poderoso, mas seu comportamento padrão é:
- imprevisível
- difícil de controlar
- inconsistente entre ambientes
- preso ao armazenamento em filesystem
- inseguro sem configuração manual

Este pacote resolve esses problemas oferecendo:
- um ciclo de vida de sessão limpo
- expiração automática baseada na última atividade
- regeneração segura
- modo estrito sempre habilitado
- sessões apenas via cookie
- drivers de armazenamento plugáveis
- backend SQLite otimizado
- zero mágica e zero lock-in de framework

Ele mantém a simplicidade de `$_SESSION`, mas adiciona a estrutura e a
confiabilidade esperadas em aplicações PHP-FPM modernas.

Em resumo:
- Você mantém a API nativa de sessões do PHP.
- Você ganha um sistema de sessões previsível, seguro e extensível.

---

## 🤝 Contribuições

Contribuições são bem-vindas.
Fique à vontade para abrir issues ou enviar pull requests.

<br>

[<img src="https://cdn.buymeacoffee.com/buttons/v2/default-yellow.png" width="170"/>](https://www.buymeacoffee.com/stougeiro)
