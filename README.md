# JC Pneus · Gestão

Sistema em PHP para cadastro e edição de veículos, fluxo Kanban, checklist técnico, fotos e ficha para impressão em PDF.

## Publicar na HostGator (hospedagem compartilhada)

O aplicativo PHP fica na raiz do projeto. Na HostGator, envie para `public_html` `index.php`, `api.php`, `media.php`, `.htaccess` e as pastas `assets/` e `includes/`. Crie o `config.php` diretamente na hospedagem.

1. No cPanel, crie um banco e um usuário MySQL e conceda todos os privilégios desse banco ao usuário.
2. Importe `schema.sql` pelo phpMyAdmin somente se o banco estiver vazio. Não importe sobre tabelas com dados; faça backup antes de qualquer alteração.
3. Crie `config.php` na raiz de `public_html`, seguindo `config.example.php`. Use `localhost` e os nomes completos do banco e do usuário, incluindo os prefixos mostrados no cPanel.
4. Selecione PHP 8.1 ou superior. O aplicativo precisa de PDO MySQL, Fileinfo e mbstring.
5. Envie os arquivos do aplicativo e confira o site por HTTPS. Não envie `.git/`, `.tools/`, `.env`, o `config.php` local, `config.example.php`, `schema.sql`, `router.php` ou arquivos de documentação. Mantenha `schema.sql` no computador para importar pelo phpMyAdmin.

O site está sem login, conforme solicitado: qualquer pessoa com o endereço pode ver e alterar os dados. Faça backups regulares do banco. As fotos são gravadas no próprio MySQL; os registros do banco local não são incluídos ao enviar os arquivos.

## Testar localmente no Windows

Com o MySQL local ativo e `config.php` configurado, execute na raiz do projeto:

```powershell
.\.tools\php\php.exe -S localhost:8001 router.php
```

Depois acesse `http://localhost:8001`.
