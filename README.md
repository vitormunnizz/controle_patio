# JC Pneus · Gestão

Aplicação Next.js para acompanhar veículos na oficina, registrar checklist técnico e fotos e emitir a ficha em PDF.

## Hospedagem na Hostinger

O projeto usa Next.js com Node.js, MySQL e armazenamento persistente das fotos no próprio banco, como texto Base64 em uma coluna `LONGTEXT`. Isso evita depender do disco temporário do servidor.

1. Crie um banco MySQL pelo hPanel e anote o host, porta, usuário, senha e nome do banco.
2. Abra o phpMyAdmin desse banco vazio e execute o conteúdo de `db/production-schema.sql` uma única vez. O SQL cria as tabelas e os oito status usados pelo sistema.
3. Importe o repositório na hospedagem de aplicativos Node.js da Hostinger e configure a variável `DATABASE_URL` com o formato `mysql://USUARIO:SENHA@127.0.0.1:3306/NOME_DO_BANCO`, substituindo pelos valores do hPanel. Para esse ambiente, use `127.0.0.1` como host. Se a senha tiver caracteres especiais, codifique-os para URL.
4. Configure Node.js 22 (também indicado no `package.json`), o comando de build `npm run build` e o comando de inicialização `npm run start` (ou mantenha os comandos detectados pelo painel, se forem equivalentes). O build usa Webpack, já validado neste projeto.
5. Faça o primeiro deploy e teste cadastro, edição, checklist, inclusão/visualização/remoção de fotos e geração do PDF.

Não é necessário importar os registros nem as fotos antigas: o banco novo começa vazio e os veículos/fotos poderão ser cadastrados novamente.

## Rodar localmente

Requisitos: Node.js 22 e um banco MySQL 8+ acessível.

1. Instale as dependências com `npm ci`.
2. Copie `.env.example` para `.env.local` e preencha `DATABASE_URL` com a conexão MySQL local.
3. Execute `db/production-schema.sql` uma vez no banco vazio.
4. Inicie com `npm run dev` e abra `http://localhost:3000`.

## Dados e fotos

- O site é público e não possui login. Qualquer pessoa com o endereço pode visualizar, cadastrar, editar e excluir veículos e fotos.
- Veículos podem repetir a placa, pois um carro pode voltar à oficina em outra ocasião.
- Cada foto WebP (até 2 MB após compressão) fica no MySQL junto do registro da foto e é exibida pela rota `/media/...`.
- Excluir uma foto ou veículo remove os dados relacionados; mantenha backups do banco habilitados.
- Os veículos e fotos da antiga hospedagem não são copiados. Refaça os cadastros no novo site conforme combinado.

## Comandos

```bash
npm run lint
npx tsc --noEmit
npm run build
```
