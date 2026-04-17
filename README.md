# Architectural Model for Building Replicable Agentic AI Applications: Prototype

This project is a prototype of the Architecture Definition for the Model of Architectural Software Development for Replicable Agentic AI Applications. It is built with Symfony and explores a layered agentic runtime that coordinates orchestration, workers, MCP-backed operative tools, persistence, and evaluation workflows.

## What It Depends On

- PHP `>= 8.4`
- [Composer](https://getcomposer.org/)
- [Symfony CLI](https://symfony.com/download)
- [Ollama](https://ollama.com/)
- MySQL `8.x`

## Local Setup

1. Install PHP dependencies:

```bash
composer install
```

2. Create a local environment file if you do not already have one:

```bash
cp .env .env.local
```

3. Configure MySQL in `.env.local`:

```dotenv
DATABASE_URL="mysql://root:root@127.0.0.1:3306/agentic_ai_prototype?serverVersion=8.0.32&charset=utf8mb4"
DATABASE_HOST=127.0.0.1:3306
DATABASE_USERNAME=root
DATABASE_PASSWORD=root
DATABASE_NAME=agentic_ai_prototype
```

4. Create the database and run migrations:

```bash
php bin/console doctrine:database:create
php bin/console doctrine:migrations:migrate
```

## Ollama Configuration

This prototype depends on Ollama for LLM execution.

Start Ollama locally and make sure the model you want to use is available:

```bash
ollama serve
ollama pull gemma4
```

The default LLM runtime is configured through environment variables. The current defaults in the project are:

```dotenv
LLM_ENDPOINT=http://localhost:11434/api/chat
SUPERVISOR_MODEL=gemma4
WORKER_MODEL=gemma4
```

To change the default LLM, update `.env.local` with the model you want the supervisor and workers to use:

```dotenv
LLM_ENDPOINT=http://localhost:11434/api/chat
SUPERVISOR_MODEL=llama3.1
WORKER_MODEL=llama3.1
```

You can also point `LLM_ENDPOINT` at a different compatible chat endpoint if needed.

## Running The Prototype

Run the system as standalone processes in separate terminals.

### 1. Boot the worker fleet and MCP clients

```bash
php bin/console system:boot
```

This command registers agents, connects MCP clients, and starts the Symfony Messenger worker fleet.

### 2. Start the Symfony web server

```bash
symfony serve --no-tls
```

### 3. Submit an orchestration objective

```bash
php bin/console masdr3a:orchestrate
```

You can also pass the objective directly:

```bash
php bin/console masdr3a:orchestrate "Summarize the current candidate pool and recommend the top match."
```

## Testing

Run the full test suite with:

```bash
php bin/phpunit
```

The test environment is configured separately and primarily uses a SQLite fixture database, so local MySQL is mainly required for development and standalone runtime execution.

## Notes

- The application default service configuration resolves LLM settings from `LLM_ENDPOINT`, `SUPERVISOR_MODEL`, and `WORKER_MODEL`.
- Doctrine resolves the database connection from `DATABASE_URL`.
- The repository includes a `compose.yaml`, but the current local prototype workflow in this project is configured around MySQL via `.env.local`.

## Copyright And Licensing

### Project Source

The source code in `./src` is copyrighted:
`© 2026, FABIAN NINO`

License for `./src`: [CC BY-NC-ND 4.0](by-nc-nd-4.0.txt)

### Third-Party Dependencies

The Symfony packages used by this project are MIT licensed. The installed Composer dependencies in this repository resolve to the following license set based on `composer.lock`.

For more Licensing information: [License](./LICENSE.md)
