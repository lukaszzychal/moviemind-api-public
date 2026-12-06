# 🎬 MovieMind API

**AI-powered Film & Series Metadata API**

[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](https://opensource.org/licenses/MIT)
[![PHP Version](https://img.shields.io/badge/PHP-8.3-blue.svg)](https://php.net)
[![Laravel](https://img.shields.io/badge/Laravel-12.x-ff2d20.svg)](https://laravel.com)
[![CI](https://github.com/lukaszzychal/moviemind-api-public/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/lukaszzychal/moviemind-api-public/actions/workflows/ci.yml)
[![CodeQL](https://github.com/lukaszzychal/moviemind-api-public/actions/workflows/codeql.yml/badge.svg?branch=main)](https://github.com/lukaszzychal/moviemind-api-public/actions/workflows/codeql.yml)
[![Code Security Scan](https://github.com/lukaszzychal/moviemind-api-public/actions/workflows/code-security-scan.yml/badge.svg?branch=main)](https://github.com/lukaszzychal/moviemind-api-public/actions/workflows/code-security-scan.yml)
[![Docker Security Scan](https://github.com/lukaszzychal/moviemind-api-public/actions/workflows/docker-security-scan.yml/badge.svg?branch=main)](https://github.com/lukaszzychal/moviemind-api-public/actions/workflows/docker-security-scan.yml)

> 🇵🇱 **Wersja polska:** [`README.pl.md`](README.pl.md)

## 🎯 Project Overview

MovieMind API is a **portfolio/demo project** that demonstrates a RESTful service for generating and storing unique descriptions for movies, series, and actors using AI technology. Unlike traditional movie databases that copy content from IMDb or TMDb, MovieMind creates original, AI-generated content with support for multiple languages and contextual styling.

**Note:** This is a portfolio project with full functionality for demonstration purposes. For production deployment, commercial licenses may be required (see [Third-Party API Licenses](#-third-party-api-licenses) below).

### 📸 Screenshots

**Public site** ([moviemind.lukaszzychal.dev](https://moviemind.lukaszzychal.dev)):
<div align="center">
  <img src="docs/img/screenshots/app-01-home.webp" width="49%" alt="Home page with search" />
  <img src="docs/img/screenshots/app-02-search.webp" width="49%" alt="Search: local catalogue first, then TMDb" />
  <img src="docs/img/screenshots/app-04-movie-polish.webp" width="49%" alt="Movie page with a description generated in Polish" />
  <img src="docs/img/screenshots/app-08-compare.webp" width="49%" alt="Two movies compared side by side" />
</div>

**Admin panel (Filament):**
<div align="center">
  <img src="docs/img/screenshots/admin-01-dashboard.webp" width="49%" alt="Admin dashboard" />
  <img src="docs/img/screenshots/admin-02-jobs-dashboard.webp" width="49%" alt="AI jobs by status" />
  <img src="docs/img/screenshots/admin-04-movie-edit.webp" width="49%" alt="Movie with its AI descriptions" />
  <img src="docs/img/screenshots/admin-09-api-keys.webp" width="49%" alt="API keys with plans, prefixes blurred" />
</div>

<sub>Recorded on local demo data; emails and API keys are blurred. Scripts: <code>scripts/portfolio-media/</code>.</sub>

## ✨ Key Features

- 🤖 **AI-Generated Content**: Creates unique descriptions using OpenAI/LLM APIs
- 🌍 **Multi-language Support**: Content generation in multiple locales
- 🎨 **Contextual Styling**: Different description styles (modern, critical, humorous)
- ⚡ **Smart Caching**: Redis-based caching to avoid redundant AI calls
- 🔄 **Async Processing**: Background job processing for AI generation
- 📊 **RESTful API**: Clean, well-documented REST endpoints

## 🏗️ Architecture

### Technology Stack

| Component | Technology | Purpose |
|-----------|------------|---------|
| **Backend** | Laravel 12 (PHP 8.3) | API (public demo) |
| **Database** | PostgreSQL | Data persistence |
| **Cache** | Redis | Performance optimization |
| **AI Integration** | OpenAI API | Content generation |
| **Queue System** | Laravel Horizon + Queues | Async processing |
| **Documentation** | OpenAPI/Swagger | API documentation |

### Database Schema

#### Core Tables

**Movies**
```sql
movies
├── id (PK)
├── title
├── release_year
├── director
├── genres (array)
└── default_description_id (FK)
```

**Movie Descriptions**
```sql
movie_descriptions
├── id (PK)
├── movie_id (FK)
├── locale (pl-PL, en-US)
├── text
├── context_tag (modern, critical, humorous)
├── origin (GENERATED/TRANSLATED)
├── ai_model (gpt-4o-mini)
└── created_at
```

**People & Bios**
```sql
people
├── id (PK, UUIDv7)
├── name
├── slug
├── birth_date
├── birthplace
├── tmdb_id
└── default_bio_id (FK, UUIDv7)

person_bios
├── id (PK, UUIDv7)
├── person_id (FK, UUIDv7)
├── locale
├── text
├── context_tag
├── origin
├── ai_model
└── created_at
```

**Jobs (Async Processing)**
```sql
jobs
├── id (PK)
├── entity_type (MOVIE, PERSON)
├── entity_id
├── locale
├── status (PENDING, DONE, FAILED)
├── payload_json
└── created_at
```

## 🚀 API Endpoints

### Core Endpoints

| Method | Endpoint              | Description                                                  |
| ------ | --------------------- | ------------------------------------------------------------ |
| `GET`  | `/v1/movies?q=`       | Search movies by title, year, genre                          |
| `GET`  | `/v1/movies/{slug}`   | Get movie details + AI description (queues generation if missing) |
| `GET`  | `/v1/people/{slug}`   | Get person (actor, director, etc.) with bios and roles       |
| `POST` | `/v1/generate`        | Trigger new AI generation                                     |
| `GET`  | `/v1/jobs/{id}`       | Check generation job status                                   |

### Example Usage

```bash
# Search for movies
curl -H "X-API-Key: <REPLACE_ME>" \
     "https://api.moviemind.com/v1/movies?q=matrix"

# Get movie details
curl -H "X-API-Key: <REPLACE_ME>" \
     "https://api.moviemind.com/v1/movies/the-matrix"

# Trigger AI generation
curl -X POST \
     -H "X-API-Key: <REPLACE_ME>" \
     -H "Content-Type: application/json" \
     -d '{"entity_type": "MOVIE", "entity_id": 123, "locale": "pl-PL", "context_tag": "modern"}' \
     "https://api.moviemind.com/v1/generate"
```

## 🔄 Workflow

### Happy Path Flow

1. **Client Request**: `GET /v1/movies/the-matrix`
2. **Database Check**: System checks for existing description
3. **AI Generation** (if needed):
   - Creates job record with `PENDING` status
   - Dispatches a Laravel queue worker (Horizon container)
   - Worker calls OpenAI API with contextual prompt
   - Saves result to database and updates job status
4. **Response**: Returns movie data with AI-generated description
5. **Caching**: Subsequent requests served from cache

### AI Prompt Example

```
Napisz zwięzły, unikalny opis filmu {title} z roku {year}.
Styl: {context_tag}.
Długość: 2–3 zdania, naturalny język, bez spoilera.
Język: {locale}.
Zwróć tylko czysty tekst.
```

## 🔌 MCP Server (Model Context Protocol)

The application includes a built-in MCP server (located in the `/mcp-server` directory) that allows AI agents to interface directly with MovieMind.

### 🔌 Integrating with IDEs (Cursor, Antigravity, ModeLLM)
For detailed instructions on how to connect this MCP server to IDEs like **Cursor**, **Antigravity**, **ModeLLM**, or **Claude Desktop** via `stdio`, please refer to the dedicated guide:
👉 **[MCP Server Configuration & Course](docs/en/MCP_SERVER_COURSE.md)**.

### How to invoke MCP manually (e.g., via Postman / HTTP client)

Communication with the MCP server uses an SSE (Server-Sent Events) architecture and **JSON-RPC 2.0**. Performing a manual request from a client like Postman requires two concurrent connections:

**Step 1: Open the background listener (SSE)**
Open a tab supporting Server-Sent Events (or make an ongoing `GET` request) to establish the session.
- **Method:** `GET`
- **URL:** `https://your-mcp-domain/sse`
- **Headers:** `Authorization: Bearer your_very_strong_token`

The first message you receive on this stream will be an `endpoint` event with a parameter like:
`data: /message?sessionId=SESSION-ID`
This connection **must remain open**, as this is where you will receive the responses.

**Step 2: Sending the actual JSON-RPC 2.0 requests**
In a new tab, you must send MCP commands as a standard POST request to the endpoint received in Step 1. The server will immediately respond with `202 Accepted` without data, and the actual response will appear in the tab from Step 1.
- **Method:** `POST`
- **URL:** `https://your-mcp-domain/message?sessionId=SESSION-ID` (ID from Step 1)
- **Headers:** `Authorization: Bearer your_very_strong_token`, `Content-Type: application/json`

**Example initialization payload (must be sent first before calling tools):**
```json
{
  "jsonrpc": "2.0",
  "id": 1,
  "method": "initialize",
  "params": { 
     "protocolVersion": "2024-11-05", 
     "capabilities": {}, 
     "clientInfo": { "name": "postman", "version": "1.0" } 
  }
}
```

## 🐳 Quick Start

> **⚠️ IMPORTANT: Always use Docker for local development!**  
> The application requires PostgreSQL and Redis. Using `php artisan serve` locally may cause inconsistencies between local and production environments. **Always use Docker Compose.**

### Prerequisites

- **Docker & Docker Compose** (REQUIRED)
- OpenAI API Key (optional, can use mock mode)

### Installation

1. **Clone the repository**
   ```bash
   git clone https://github.com/lukaszzychal/moviemind-api-public.git
   cd moviemind-api-public
   ```

2. **Environment Setup**
   ```bash
   # Copy template into the Laravel app directory
   cp env/local.env.example api/.env
   # Edit api/.env and add your OpenAI API key
   ```

3. **Start Services (Docker)**
   ```bash
   docker compose up -d --build
   ```

4. **Install backend dependencies**
   ```bash
   docker compose exec php composer install
   ```

5. **Generate application key**
   ```bash
   docker compose exec php php artisan key:generate
   ```

6. **Run database migrations & seed demo data**
   ```bash
   docker compose exec php php artisan migrate --seed
   ```

7. **Follow Horizon logs (queues run in dedicated container)**
   ```bash
   docker compose logs -f horizon
   ```

### 🚀 Automatyczne przygotowanie środowiska

Możesz użyć skryptu `setup-local-testing.sh`, który automatycznie przygotuje środowisko:

```bash
# Podstawowe użycie (tryb mock)
./scripts/setup-local-testing.sh

# Z trybem real (OpenAI)
./scripts/setup-local-testing.sh --ai-service real

# Z rebuild kontenerów
./scripts/setup-local-testing.sh --rebuild
```

**Szczegółowe instrukcje:** [`scripts/README.md`](scripts/README.md)

### Docker Compose Configuration

See compose.yml in repo for full configuration (PHP-FPM, Nginx, Postgres, Redis, Horizon).

## ☁️ Deployment (Docker)

Production runs on a VPS with Docker Compose behind Caddy; the frontend is on Vercel. See [docs/deployment/VPS.md](docs/deployment/VPS.md) for the runbook and [docs/deployment/BACKUP.md](docs/deployment/BACKUP.md) for backups. The images also run on any Docker host or PaaS.

### Deploying from Pre-built Images (GHCR) - Recommended 🚀
Thanks to GitHub Actions, frontend and backend images are built and published automatically whenever code gets pushed to the `main` branch. 
To speed up deployment and save build minutes, deploy these images rather than building from source code:
- **Frontend**: `ghcr.io/your-username/moviemind-api-public-frontend:latest`
- **Backend**: `ghcr.io/your-username/moviemind-api-public-backend:latest`

### Deploying from Source (Alternative)
If you prefer building directly from the repository source:

#### Frontend Deployment (Vue/Vite)
The frontend is configured as a Single Page Application (SPA).
1. Create a new service from your GitHub repository on your platform.
2. Set the **Root Directory** to `/frontend`.
3. The platform uses the provided `Dockerfile` which builds the Node.js application and serves it via Nginx with proper SPA routing.
4. Set necessary environment variables (e.g., `VITE_API_URL`).

### Backend Deployment (Laravel & Admin Panel)
You can deploy the backend securely by separating the public API from the Filament Admin Panel using environment variables. 
1. Create a service from your repository with the **Root Directory** set to `/api`.
2. **Public API Instance**:
   - Set `ADMIN_PANEL_ENABLED=false` in the environment variables.
   - The `RestrictAdminPanel` middleware will block all access to the `/admin` routes (returns 404 Not Found), keeping your public API secure.
3. **Private Admin Instance** (Optional):
   - Create a second service pointing to the same `/api` directory.
   - Set `ADMIN_PANEL_ENABLED=true`.
   - Use a private or unguessable domain for this instance to access the Filament Admin Panel.

## 📋 Feature Overview

| Area | Public Demo (this repo) | Commercial Edition (private) |
|------|-------------------------|-------------------------------|
| API | REST endpoints for movies, people, async jobs | Extended SLA tooling, partner integrations |
| AI generation | `AI_SERVICE=mock` (deterministic showcase) and `AI_SERVICE=real` using OpenAI | Multi-provider routing, cost controls, hallucination guardrails |
| Admin experience | Admin UI with feature flags, content CRUD, demo accounts | Full operations console with billing, analytics, audit trails |
| Authentication | Demo auth for admin + open public API for easy testing | API keys per plan, OAuth/JWT, rate limiting by tier |
| Webhooks | Simulator endpoints + request inspector for demos | Production billing/webhook processors (Stripe, PayPal, partner events) |
| Monitoring | Telescope dashboards, sample Grafana dashboards | Advanced metrics, SLA monitors, on-call alerting |
| Localization | Sample multilingual content + glossary showcase | Full translation pipeline, locale-specific prompts |
| Documentation | OpenAPI spec, architecture notes, portfolio walkthrough | Commercial runbooks, deployment playbooks, vendor docs |

> 💡 The public repository focuses on demonstrating implementation skills without exposing proprietary integrations. The private repository contains production credentials, billing, compliance, and partner contracts.

## 🔐 Authentication & Access

- **Public demo:** API endpoints remain open to simplify local testing and workshops. The Admin UI uses Laravel authentication with demo users (credentials in `.env.demo`). This keeps the focus on showcasing feature flags, CRUD, and queue monitoring without distributing secrets.
- **Commercial edition:** Adds per-customer API keys, OAuth/JWT support, subscription-aware rate limits, billing hooks, and detailed audit trails. These live in the private repository alongside the payment/webhook integrations.

When you need to preview authenticated flows locally, set up the demo users and sign in to the Admin UI. For production integrations, request access to the private repository.

## 📚 Documentation

- **API Documentation**: Available at `/api/doc` when running locally
- **OpenAPI Spec**: `docs/openapi.yaml`
- **Architecture Diagrams**: `docs/c4/` (C4 model diagrams)
- **GitHub Projects Setup**: [`docs/GITHUB_PROJECTS_SETUP.md`](docs/GITHUB_PROJECTS_SETUP.md) - Przewodnik zarządzania zadaniami
- **Portfolio Recommendations**: [`docs/PUBLIC_REPO_PORTFOLIO_RECOMMENDATIONS.md`](docs/PUBLIC_REPO_PORTFOLIO_RECOMMENDATIONS.md) - Funkcje do dodania dla portfolio
- **MCP Server Course & IDE Setup**: [`docs/en/MCP_SERVER_COURSE.md`](docs/en/MCP_SERVER_COURSE.md) - Konfiguracja narzędzia i integracja z IDE (Cursor, Antigravity)
- **MCP Servers Management**: [`docs/en/MCP_SERVERS_MANAGEMENT_STRATEGY.md`](docs/en/MCP_SERVERS_MANAGEMENT_STRATEGY.md) - Strategia zarządzania dużą ilością serwerów (limit 80-narzędzi)
- **MCP File System Server**: [`docs/en/MCP_FILESYSTEM_SERVER_SETUP.md`](docs/en/MCP_FILESYSTEM_SERVER_SETUP.md) - Konfiguracja MCP File System Server dla Cursor/Claude Desktop

## 🧪 Testing

### PHPUnit Tests

```bash
# Run the full test suite
docker compose exec php php artisan test

# Run only feature tests
docker compose exec php php artisan test --testsuite=feature
```

### Postman/Newman API Tests

The project includes Postman collections for API testing:

- **Collection**: `docs/postman/moviemind-api.postman_collection.json`
- **Environment**: `docs/postman/environments/local.postman_environment.json`

#### Running tests locally with Newman

```bash
# Install Newman
npm install -g newman

# Run tests
newman run docs/postman/moviemind-api.postman_collection.json \
  -e docs/postman/environments/local.postman_environment.json \
  --env-var "baseUrl=http://localhost:8000"
```

#### CI Integration

Newman tests run automatically in CI on every push to `main` or `develop` branches. Test results are published as JUnit XML reports.

## 🤖 AI Service Modes

The application can switch between deterministic demo data and real OpenAI calls:

- Set `AI_SERVICE=mock` (default) for predictable showcase data generated by `MockGenerateMovieJob` / `MockGeneratePersonJob`.
- Set `AI_SERVICE=real` together with `OPENAI_API_KEY`, `OPENAI_MODEL`, and optional `OPENAI_URL` to enable the `RealGenerate*Job` classes. The jobs resolve `OpenAiClientInterface` and hit the real API.

After changing the environment variables, run `php artisan config:clear` (or restart the container) so the selector picks up the new mode.

## 📈 Performance Considerations

- **Caching Strategy**: Redis cache for frequently accessed content
- **Async Processing**: AI generation doesn't block API responses
- **Database Optimization**: Proper indexing on search fields
- **Rate Limiting**: Built-in protection against abuse

## 🤝 Contributing

This is a **portfolio/demo repository** showcasing full API functionality with local API key management. All features are available for demonstration, including subscription plans, rate limiting, and webhook systems. For production deployment, billing providers (Stripe, PayPal) can be integrated.

### Development Workflow (Trunk-Based)

1. **Sync `main` frequently** – keep the trunk clean, releasable, and up to date.
2. **Use short-lived topic branches (optional)** – create a branch only if needed, keep it alive for hours rather than days, or pair/mob directly on `main`.
3. **Ship in small slices** – break features into incremental, production-safe changes guarded by feature flags or runtime config.
4. **Run the full test/CI suite** – both locally and in the pipeline; merges happen only when CI is green.
5. **Merge back to `main` immediately** – integrate without long-lived PRs; rely on lightweight reviews (pair review) or auto-merge once CI passes.

## 📄 License

This project is licensed under the MIT License - see the [LICENSE](LICENSE) file for details.

---

## ⚠️ Third-Party API Licenses

### TMDB (The Movie Database)

**Portfolio/Demo Use:**
- ✅ Non-commercial use allowed (with attribution)
- Attribution required: TMDB logo + text + link

**Production Use:**
- ❌ **Commercial license REQUIRED**
- Contact: sales@themoviedb.org
- Estimated costs: ~$149/month (small apps) to $42,000/year (enterprise)
- See: [`docs/LEGAL_TMDB_LICENSE.md`](docs/LEGAL_TMDB_LICENSE.md) for full details

### TVmaze

**Portfolio & Production Use:**
- ✅ Commercial use allowed (free, CC BY-SA license)
- Attribution required: Link to TVmaze
- See: [`docs/LEGAL_TVMAZE_LICENSE.md`](docs/LEGAL_TVMAZE_LICENSE.md) for full details

## 🔗 Related Projects

- **Private Repository**: Full commercial version with billing, webhooks, and admin panel
- **API Gateway** (optional): Production API deployment through API Gateway (Kong, Tyk, etc.)
- **Documentation Site**: Comprehensive API documentation

## 📞 Support

- **Issues**: [GitHub Issues](https://github.com/lukaszzychal/moviemind-api-public/issues)
- **Discussions**: [GitHub Discussions](https://github.com/lukaszzychal/moviemind-api-public/discussions) *(enable in repository Settings → Features)*
- **Email**: lukasz.zychal.dev@gmail.com

## 🏆 Roadmap

- [ ] Admin panel for content management
- [ ] Webhook system for real-time notifications
- [ ] Advanced analytics and metrics
- [ ] Multi-tenant support
- [ ] Content versioning and A/B testing
- [ ] Integration with popular movie databases

---

**Built with ❤️ by [Łukasz Zychal](https://github.com/lukaszzychal)**

*This is the public demonstration version. For production features, contact us for access to the private repository.*
