# 🛒 MicroWeb Technology E-commerce Website

![Release](https://img.shields.io/github/v/release/webservice24org/mwt-ecommerce?color=blue)
![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.5-777BB4?logo=php&logoColor=white)
![React](https://img.shields.io/badge/React-18-61DAFB?logo=react&logoColor=black)
![TypeScript](https://img.shields.io/badge/TypeScript-3178C6?logo=typescript&logoColor=white)
![Inertia.js](https://img.shields.io/badge/Inertia.js-2-9553E9)
![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-3-06B6D4?logo=tailwindcss&logoColor=white)
![Tests](https://img.shields.io/badge/Local_Tests-4431_Passed-success)

**A modern, feature-rich, customizable and performance-focused e-commerce platform built with Laravel, Inertia.js, React and TypeScript.**

Developed and maintained by **MicroWeb**.

MWT E-commerce provides an integrated solution for online retail businesses, combining storefront management, product catalogs, inventory, customer management, order processing, payment and courier integrations, visual website builders, advanced SEO, AI-assisted content optimization and business reporting.

---

## 🔗 Quick Links

- **GitHub Repository:** [MWT E-commerce](https://github.com/webservice24org/mwt-ecommerce)
- **Current Release:** [v2.0.0](https://github.com/webservice24org/mwt-ecommerce/releases/tag/v2.0.0)
- **Live Store Implementation:** [Tajuka](https://tajuka.com/) — currently running an earlier application release.
- **Rich Text Editor:** [MicroWeb Laravel Tiptap Editor](https://github.com/webservice24org/laravel-tiptap-editor)
- **Issue Tracker:** [GitHub Issues](https://github.com/webservice24org/mwt-ecommerce/issues)

---

## ✨ Core Features

### 1. Product & Catalog Management

- Simple and variable products
- Product categories and hierarchical organization
- Brand management
- Product attributes and attribute values
- Product variant combinations
- SKU and pricing management
- Regular and promotional prices
- Product image galleries
- Product video management
- Rich-text product descriptions
- Product publication and visibility controls
- Scheduled product publishing
- Product search and search suggestions
- Advanced filtering and sorting
- Related product recommendations
- Product availability and stock management

### 2. Customer Storefront

- Responsive desktop, tablet and mobile layouts
- Dynamic homepage sections
- Product listing and product detail pages
- Category and brand landing pages
- Responsive product galleries
- Shopping cart and cart drawer
- Customer wishlist
- Product reviews and ratings
- Promotional banners
- Newsletter subscription
- Custom content pages
- Configurable product card appearance
- Dynamic navigation and mega menus

### 3. Shopping Cart & Checkout

- Simple and variable product purchasing
- Cart quantity and item management
- Cart price validation
- Promotional code integration
- Customer address management
- Shipping charge calculation
- Checkout validation
- Server-authoritative order pricing
- Inventory availability verification
- Order placement and confirmation
- Protection against duplicate or inconsistent order operations

### 4. Order & Inventory Management

- Centralized order management
- Order lifecycle and status management
- Order details and history
- Inventory deduction and restoration
- Transaction-safe stock operations
- Order cancellation handling
- Order trash management
- Invoice generation
- Configurable invoice appearance
- PDF invoice support
- Inventory operations and low-stock reporting

### 5. Payment Management

- Configurable payment methods
- Cash on delivery support
- Payment configuration management
- Order payment status tracking
- Payment-related order workflows
- COD operations reporting

Payment provider availability depends on the configured integrations and merchant account requirements.

### 6. Shipping & Courier Integration

- Shipping zone management
- Configurable shipping rates
- Courier provider account management
- Pathao merchant integration
- Steadfast courier integration
- Shipment submission workflows
- Consignment reference management
- Shipment tracking
- Provider connection verification
- Courier operation audit and reconciliation
- Automated recovery of stale shipment operations

Live courier services require valid and active merchant accounts.

### 7. Customer Account Management

- Customer registration and authentication
- Email verification
- Password recovery
- Customer dashboard
- Profile and avatar management
- Saved customer addresses
- Customer order history
- Invoice access
- Shipment tracking
- Customer account status controls
- Customer data anonymization workflows

### 8. Promotions & Marketing

- Promotion management
- Promotional code management
- Discount eligibility rules
- Promotional usage tracking
- Product-level promotional pricing
- Promotion scheduling
- Homepage promotional sections
- Call-to-action banners
- Newsletter subscriber management

### 9. Product Reviews & Ratings

- Customer product reviews
- Review submission and editing
- Administrative moderation
- Approved review display
- Product rating summaries
- Aggregate rating calculations
- Review-related structured data
- Review visibility and authorization controls

---

## 🎨 Visual Website Builder

MWT E-commerce includes configurable website-building tools designed to reduce the need for direct source-code modifications.

### Homepage & Page Builder

- Dynamic homepage composition
- Custom CMS pages
- Classic rich-text pages
- Section-based visual page builder
- Configurable section ordering
- Static hero sections
- Image and content sliders
- Product collection sections
- Category and brand sections
- Brand logo strips and marquees
- Image and text content sections
- Features and benefits sections
- Promotional banners
- Call-to-action sections
- FAQ sections
- Testimonials
- Responsive section layouts

### Header Builder

- Configurable header layouts
- Desktop and mobile navigation
- Mega menu functionality
- Search interface
- Customer account controls
- Wishlist and cart controls
- Custom branding and appearance

### Footer Builder

- Multiple footer layouts
- Configurable footer content
- Newsletter sections
- Footer navigation
- Localization and trust sections
- Branding and social information

### Global Website Appearance

- Logo and branding management
- Administrative branding
- Theme configuration
- Typography and color controls
- Product card appearance settings
- Storefront layout customization
- Responsive website presentation

---

## 📝 MicroWeb Tiptap Editor

MWT E-commerce integrates the standalone **MicroWeb Laravel Tiptap Editor v1.1.0**, providing rich-text editing capabilities for product descriptions and CMS content.

The editor is distributed through Composer and npm.

**Composer package:**

```bash
composer require microweb/laravel-tiptap-editor:1.1.0
```

**npm package:**

```bash
npm install @webservice24org/laravel-tiptap-editor@1.1.0
```

These dependencies are already included in MWT E-commerce. Separate installation is not required when installing the complete project from its lock files.

---

## 🔍 Advanced SEO & Search Optimization

MWT E-commerce includes an extensive SEO management architecture for product discovery, search engine indexing and organic search optimization.

### Technical SEO

- Global SEO settings
- Product, category, brand and CMS page metadata
- Meta title and description management
- Canonical URL management
- Indexation controls
- Robots.txt management
- XML sitemap index
- Segmented product, category, brand and page sitemaps
- Sitemap cache invalidation
- Redirect management
- Technical SEO health checks
- SEO audit workflows
- Internal linking analysis

### Structured Data

- Organization schema
- WebSite schema
- BreadcrumbList schema
- Product schema
- Offer schema
- ProductGroup schema
- Product variant structured data
- Product availability structured data
- Review and AggregateRating structured data
- Merchant organization policy structured data

Structured data is resolved from authoritative application data and published content.

### Social Media Optimization

- Open Graph metadata
- Social sharing titles and descriptions
- Social sharing images
- Entity-specific sharing metadata
- Social metadata fallback resolution

### AI-Powered SEO

- AI-assisted meta title generation
- AI-assisted meta description generation
- Product and content SEO suggestions
- SEO analysis enrichment
- Bulk AI SEO operations
- SEO suggestion review workspace
- Controlled application of AI-generated content
- AI token and cost governance
- AI usage and retry management
- AI audit history
- AI crawler policy management
- Generative search entity answerability support

AI-powered features require appropriate provider credentials and configuration.

### Google Search Console & Analytics

- Google Search Console integration
- Google Analytics integration
- Service account credential validation
- Connection verification
- Search analytics data retrieval
- Landing page performance analysis
- Queued synchronization
- SEO performance dashboards
- Technical SEO and optimization workspaces

### Merchant Feed Management

- Product merchant feed generation
- Product availability synchronization
- Product variant information
- Product pricing data
- Merchant readiness validation
- Merchant policy configuration

External services require valid account permissions and must be configured before use.

---

## ⚡ Performance Optimization

Version 2.0.0 introduces substantial backend, frontend, media and caching improvements.

### Backend Optimization

- Optimized storefront database queries
- Database indexing improvements
- Reduced redundant data retrieval
- Shared storefront request memoization
- Optimized product card payloads
- Compact pagination responses
- Filter boundary optimization
- Durable storefront cache generations
- Transaction-aware cache invalidation
- Cache mutation coverage
- Sitemap cache epoch integration
- External cache resilience contracts

### JavaScript Optimization

- Optimized Vite asset delivery
- Reduced global asset prefetching
- Lazy-loaded rich-text editor
- Dynamic header and navigation runtimes
- Lazy-loaded storefront component families
- Shared subscription optimization
- Memoized product rendering
- Optimized price formatting
- Reduced unnecessary component rendering

### CSS Optimization

- Storefront-specific CSS delivery
- Optional stylesheet splitting
- Critical asset coordination
- Responsive rendering optimization
- Reduced unnecessary stylesheet processing
- Selective content visibility optimization

### Image & WebP Optimization

- WebP derivative generation
- Responsive image candidates
- Product image optimization
- Category and brand image optimization
- Website branding optimization
- Homepage hero image optimization
- Promotional banner optimization
- CMS and editor image optimization
- Responsive `srcset` and `sizes` support
- Lazy loading
- Critical image priority
- Layout stability controls

### Image Lifecycle Management

- Private derivative storage
- Image source identity verification
- Background image processing
- Idempotent derivative generation
- Retry and work ledger management
- Existing image backfill
- Orphan derivative discovery
- Derivative reclamation
- Controlled storefront delivery

### Cache & CDN Architecture

- Database cache support
- Optional Redis cache integration
- Durable cache epoch architecture
- Cache recovery and invalidation
- Static asset allowlist policy
- CDN integration foundations
- Private media cache isolation
- Origin fallback and security considerations

Advanced performance switches are intentionally disabled by default and should be enabled only after environment-specific verification.

---

## 📊 Business Reporting & Administration

- Administrative dashboard
- Sales reports
- Product performance reports
- Inventory operations reports
- Low-stock monitoring
- COD operations reports
- Graphical reporting
- CSV report exports
- Administrative action queues
- Customer management
- Administrator account management
- Role-based administrative authorization
- Business and website configuration

---

## 🔐 Security & Reliability

- Separate administrative and customer authentication
- Administrative role-based authorization
- Account activity restrictions
- Customer email verification
- CSRF protection
- Request validation
- Rate limiting
- Server-authoritative pricing
- Transaction-safe inventory operations
- Private media delivery controls
- Upload validation
- Content sanitization
- Credential management boundaries
- Cache visibility protection
- SEO publication consistency
- Regression-tested authorization boundaries

---

## 🛠️ Technology Stack

| Technology | Version / Purpose |
|---|---|
| Laravel | 13.44.1 |
| PHP | Tested on 8.5.13 |
| Inertia.js | 2.x |
| React | 18.x |
| TypeScript | 5.x |
| Tailwind CSS | 3.x |
| Vite | 7.x |
| MicroWeb Tiptap Editor | 1.1.0 |
| MySQL / MariaDB | Primary e-commerce database |
| SQLite | Local development and automated testing |
| Redis | Optional external cache |
| Recharts | Business reporting charts |
| Lucide React | Interface icons |
| Puppeteer | Browser-based PDF processing |
| Spatie Laravel PDF | PDF generation |
| PHPUnit | 12.x |
| Larastan / PHPStan | Static analysis |
| Laravel Pint | PHP code formatting |
| ESLint / Prettier | Frontend code quality |

---

# 🚀 Installation Guide

## 1. System Requirements

Before installation, ensure your environment meets the following requirements:

| Requirement | Recommended |
|---|---|
| PHP | 8.5.x |
| Effective minimum PHP for locked dependencies | 8.4.1 |
| Composer | 2.x |
| Node.js | 24 LTS, or 22.13+ within Node 22 |
| npm | Compatible with installed Node.js |
| Database | MySQL or MariaDB |
| Web server | Apache or Nginx |
| Git | Installed |
| Redis | Optional |
| PHP OPcache | Recommended for production |
| GD with WebP support | Required for WebP generation |
| Chromium / Chrome | Required for browser-based PDF generation |

### PHP Extensions

Ensure the required PHP extensions are installed, including:

- BCMath where required
- Ctype
- cURL
- DOM
- Fileinfo
- Filter
- GD
- Hash
- LibXML
- Mbstring
- OpenSSL
- PDO
- PDO MySQL
- PDO SQLite for automated tests
- Session
- SimpleXML
- Tokenizer
- XML
- XMLWriter

The Redis extension is required when using the configured PhpRedis client.

The exact dependency requirements can be checked using:

```bash
composer check-platform-reqs
```

Do not bypass platform requirements.

---

## 2. Clone the Repository

### Install the tagged v2.0.0 release

```bash
git clone --branch v2.0.0 https://github.com/webservice24org/mwt-ecommerce.git

cd mwt-ecommerce
```

### Alternatively, install the current main branch

```bash
git clone https://github.com/webservice24org/mwt-ecommerce.git

cd mwt-ecommerce
```

For reproducible installations, prefer a specific release tag instead of the continuously changing main branch.

---

## 3. Configure the Environment

For a new installation, create the environment file.

**Windows CMD:**

```bat
copy .env.example .env
```

**Linux / macOS:**

```bash
cp .env.example .env
```

Do not overwrite an existing `.env` file when upgrading an installed application.

---

## 4. Install PHP Dependencies

```bash
composer install
```

Verify the installed dependencies:

```bash
composer check-platform-reqs
```

Use `composer install` rather than `composer update` to preserve the tested dependency versions recorded in `composer.lock`.

---

## 5. Generate the Application Key

For a fresh installation only:

```bash
php artisan key:generate
```

**Important:** Never regenerate the application key during an existing production upgrade. Doing so can invalidate encrypted application data and credentials.

---

## 6. Create the Database

Create an empty MySQL or MariaDB database:

```sql
CREATE DATABASE mwt_ecommerce
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;
```

Create a dedicated database user and grant the privileges needed by the application and its migrations.

Update the `.env` configuration:

```dotenv
APP_NAME="MWT E-commerce"
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=mwt_ecommerce
DB_USERNAME=your_database_user
DB_PASSWORD=your_database_password

SESSION_DRIVER=database
CACHE_STORE=database
STOREFRONT_CACHE_STORE=database
QUEUE_CONNECTION=database

STORE_CURRENCY=BDT
```

Replace the example database credentials with your own local configuration.

Never commit the actual `.env` file to GitHub.

---

## 7. Run Database Migrations

For a newly created, empty database:

```bash
php artisan migrate
```

Verify the migration status:

```bash
php artisan migrate:status
```

Database migrations create the required tables, indexes and supporting database structures.

The release includes database-specific sitemap epoch triggers. Verify that your migration account has the necessary privileges and that your database configuration supports their creation.

The default database seeder creates a development test user. It is not intended to provision a production administrator.

Do not use the default seeder on a live store.

---

## 8. Install Frontend Dependencies

```bash
npm ci
```

Using `npm ci` ensures that frontend dependencies follow the committed `package-lock.json`.

---

## 9. Compile Frontend Assets

For a compiled application build:

```bash
npm run build
```

For active frontend development with hot reload:

```bash
npm run dev
```

Keep the Vite development server running in a separate terminal when using development mode.

---

## 10. Create the Public Storage Link

```bash
php artisan storage:link
```

This creates the configured public storage link for publicly accessible media.

Never expose private media or the entire storage directory through a public symbolic link.

---

## 11. Start the Application

```bash
php artisan serve
```

Open the application in your browser:

| Area | URL |
|---|---|
| Storefront | http://127.0.0.1:8000 |
| Product listing | http://127.0.0.1:8000/products |
| Shopping cart | http://127.0.0.1:8000/cart |
| Wishlist | http://127.0.0.1:8000/wishlist |
| Customer account | http://127.0.0.1:8000/account |
| Administrative login | http://127.0.0.1:8000/admin/login |
| Health endpoint | http://127.0.0.1:8000/up |
| XML sitemap | http://127.0.0.1:8000/sitemap.xml |
| Robots.txt | http://127.0.0.1:8000/robots.txt |

The Laravel development server is intended for local development, not production hosting.

---

## 12. Administrative Account Setup

MWT E-commerce uses a dedicated administrative authentication system.

The default database seeder does not create an administrator account. A fresh installation must provision its first authorized administrator using a reviewed administrator bootstrap procedure appropriate to the installed release.

Do not use publicly shared default passwords or manually bypass administrator authorization.

After provisioning an administrator, access the administration panel at:

```text
/admin/login
```

Configure the store's general settings, branding, catalog, payment methods, shipping providers and SEO settings from the administrative interface.

---

# 🪟 Installation Using XAMPP on Windows

MWT E-commerce can also run in a Windows development environment using XAMPP.

Clone the project into the XAMPP document directory:

```bat
cd /d C:\xampp\htdocs

git clone --branch v2.0.0 https://github.com/webservice24org/mwt-ecommerce.git

cd mwt-ecommerce

copy .env.example .env

composer install

php artisan key:generate
```

Create the MySQL or MariaDB database and configure the `.env` file before continuing.

```bat
php artisan migrate

npm ci

npm run build

php artisan storage:link

php artisan serve
```

For Apache-based local hosting, configure a virtual host whose document root points to:

```text
C:\xampp\htdocs\mwt-ecommerce\public
```

Ensure Apache's URL rewriting is available and the appropriate PHP version is configured.

Do not expose the complete Laravel project directory as the public document root.

---

# 🔄 Queue & Scheduler Configuration

## Queue Worker

Background operations require an active queue worker when using an asynchronous queue connection.

For local development:

```bash
php artisan queue:work --tries=3
```

Inspect failed jobs:

```bash
php artisan queue:failed
```

Restart workers after an application deployment:

```bash
php artisan queue:restart
```

Use Supervisor, systemd or an appropriate hosting process manager to maintain production queue workers.

## Task Scheduler

For local scheduler development:

```bash
php artisan schedule:work
```

For Linux production environments, configure a cron entry using the correct PHP binary and application path:

```cron
* * * * * cd /path/to/mwt-ecommerce && php artisan schedule:run >> /dev/null 2>&1
```

The scheduler includes automatic recovery of stale shipping provider operations.

---

# 🧠 Redis Configuration

Redis is optional. Database-backed caching is supported and is the default configuration in the example environment file.

After installing and verifying Redis and the PHP Redis extension, configure:

```dotenv
CACHE_STORE=redis
STOREFRONT_CACHE_STORE=redis

REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379

REDIS_DB=0
REDIS_CACHE_DB=1
```

Verify connectivity, cache isolation, authentication, recovery and cache invalidation before enabling Redis on a production installation.

Do not expose Redis directly to the public internet.

---

# 🖼️ Image Optimization Configuration

Image derivative generation and storefront delivery are controlled by separate configuration switches.

The following example preserves the default disabled state:

```dotenv
MWT_STOREFRONT_IMAGE_DERIVATIVES=false
MWT_IMAGE_DERIVATIVE_QUEUE=false

MWT_PRODUCT_IMAGE_DERIVATIVES=false
MWT_CATALOG_IMAGE_DERIVATIVES=false
MWT_BRANDING_IMAGE_DERIVATIVES=false
MWT_BANNER_IMAGE_DERIVATIVES=false
MWT_HERO_IMAGE_DERIVATIVES=false
MWT_SECTION_IMAGE_DERIVATIVES=false

MWT_CLASSIC_PAGE_IMAGE_DERIVATIVES=false
MWT_PRODUCT_DESCRIPTION_IMAGE_DERIVATIVES=false
```

Before enabling these features:

1. Verify GD and WebP encoding support.
2. Complete the database migrations.
3. Verify private media storage permissions.
4. Review queue and backfill configuration.
5. Test derivative generation and delivery.
6. Verify original-image fallback behavior.
7. Enable the required modules incrementally.

Existing images should be processed using the application's controlled backfill workflow.

Inspect the available Artisan commands and their options:

```bash
php artisan list
```

Review the relevant command's help before executing image backfill, queue or reclamation operations.

---

# 🌐 Frontend Asset Optimization

Optional advanced asset-delivery settings:

```dotenv
MWT_COORDINATE_APP_PRELOAD=false
MWT_STOREFRONT_CSS_SPLIT=false
```

Enable these features only after compiling the frontend assets and verifying storefront rendering, authored content, responsive layouts and actual HTTP delivery.

---

# 🧪 Testing & Code Quality

Always execute automated tests in a dedicated development or testing environment, never against a live business database.

## Run Automated Tests

```bash
php artisan test
```

## PHP Static Analysis

```bash
composer analyse
```

## Laravel Pint

```bash
php vendor/bin/pint --test
```

## TypeScript Validation

```bash
npm run typecheck
```

## JavaScript and TypeScript Linting

```bash
npm run lint
```

## Frontend Formatting Validation

```bash
npm run format:check
```

## Production Build Verification

```bash
npm run build
```

## Dependency Security Audits

```bash
composer audit

npm audit
```

Review security findings before changing dependencies. Dependency upgrades must be followed by appropriate regression testing.

---

# ✅ Release Verification

The Phase 11 final local regression recorded the following results:

| Verification | Result |
|---|---:|
| PHPUnit tests | 4,431 passed |
| Assertions | 32,696 |
| Executed test classes | 744 |
| Failed tests | 0 |
| Skipped tests | 0 |
| PHPStan | Passed |
| Laravel Pint | Passed |
| TypeScript | Passed |
| Verified source fingerprints | 1,965 |
| Verified compiled assets | 235 |
| Local Lighthouse audits | 42 |

## Performance Results

The optimization phase recorded substantial improvements in local storefront performance.

- Homepage mobile LCP reduced by approximately 72%.
- Homepage mobile Total Blocking Time reduced by approximately 70%.
- Shop mobile Total Blocking Time reduced by approximately 80%.
- All 14 CLS targets achieved.
- All desktop LCP targets achieved.
- 24 of 42 numerical performance targets achieved.

These results represent local laboratory measurements. The remaining 18 performance targets require production revalidation.

Production performance depends on hosting infrastructure, database workload, media content, network conditions and cache configuration.

---

# 📁 Project Structure

```text
mwt-ecommerce/
├── app/
│   ├── Console/
│   ├── Domain/
│   ├── Http/
│   ├── Jobs/
│   ├── Models/
│   ├── Providers/
│   └── Support/
├── bootstrap/
├── config/
├── database/
│   ├── factories/
│   ├── migrations/
│   └── seeders/
├── public/
├── resources/
│   ├── css/
│   ├── js/
│   │   ├── Components/
│   │   ├── Pages/
│   │   ├── lib/
│   │   ├── types/
│   │   └── app.tsx
│   └── views/
├── routes/
│   ├── admin.php
│   ├── auth.php
│   ├── console.php
│   ├── customer.php
│   └── web.php
├── storage/
├── tests/
│   ├── Feature/
│   ├── Fixtures/
│   └── Unit/
├── .env.example
├── artisan
├── composer.json
├── composer.lock
├── package.json
├── package-lock.json
├── phpstan.neon
├── phpunit.xml
├── tailwind.config.js
├── tailwind.storefront.config.js
└── vite.config.js
```

The project follows a domain-oriented Laravel architecture, separating business operations, queries, services, data objects, HTTP controllers and frontend presentation.

---

# 🌍 Production Deployment

Production deployment must be performed using a verified release and a controlled environment.

## Production Environment

Configure the production `.env` appropriately:

```dotenv
APP_NAME="MWT E-commerce"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain.com

SESSION_SECURE_COOKIE=true

LOG_LEVEL=warning

DB_CONNECTION=mysql

CACHE_STORE=database
STOREFRONT_CACHE_STORE=database
QUEUE_CONNECTION=database
```

Configure the remaining database, mail, payment, shipping and external service settings securely.

## Prepare Production Dependencies

In an isolated release workspace:

```bash
composer install --no-dev --prefer-dist --optimize-autoloader

composer check-platform-reqs --no-dev

npm ci

npm run build
```

The production server must have the compiled frontend assets and PHP runtime dependencies. GitHub source archives do not contain these generated dependencies and assets.

## Production Server Configuration

- Point the document root to the application's `public` directory.
- Configure HTTPS.
- Disable application debugging.
- Enable PHP OPcache.
- Configure appropriate PHP memory and upload limits.
- Make `storage` and `bootstrap/cache` writable by the application.
- Protect environment files and private storage.
- Configure queue supervision and the scheduler.
- Configure email delivery.
- Configure browser-based PDF generation.
- Enable appropriate static asset compression and caching.
- Verify optional Redis and CDN integrations.

## Database Migration & Release Activation

For existing installations, complete backups and a successful migration rehearsal before activating the new release.

During the approved maintenance and deployment window:

```bash
php artisan down

php artisan optimize:clear

php artisan migrate --force

php artisan config:cache

php artisan route:cache

php artisan view:cache

php artisan queue:restart
```

Bring the application online only after the migration, cache generation and release smoke checks have completed successfully:

```bash
php artisan up
```

Coordinate these commands with the deployment strategy, scheduler and queue worker management.

---

# ⚠️ Upgrading from an Earlier Version

When upgrading an existing MWT E-commerce installation:

1. Back up the entire production database.
2. Back up public and private media.
3. Preserve the existing `.env`.
4. Preserve the original `APP_KEY`.
5. Record the currently deployed source version.
6. Verify the server's PHP and database compatibility.
7. Test migrations against a separate restored database.
8. Prepare the new application release.
9. Pause or coordinate background workers.
10. Apply pending migrations during a controlled maintenance window.
11. Deploy compiled frontend assets.
12. Rebuild application caches.
13. Restart queue workers.
14. Verify storefront, administration, customer accounts and checkout.
15. Verify SEO, sitemap, media delivery and external integrations.
16. Revalidate production performance.
17. Retain a tested rollback procedure.

Never execute the following commands on an existing production store:

```text
php artisan migrate:fresh
php artisan db:wipe
php artisan migrate:reset
php artisan key:generate
```

These commands can destroy existing data or invalidate encrypted information.

---

# 🔒 Security Policy

Never publish the following information or files:

- Production `.env` files
- Database credentials
- Production application keys
- Payment gateway credentials
- Courier merchant credentials
- AI provider API keys
- Google service account credentials
- Production database backups
- Customer personal information
- Private media files
- Sensitive application logs

Report security vulnerabilities privately to the repository maintainer. Do not publish exploitable details or actual credentials in public GitHub issues.

---

# 🤝 Contributing

Contributions, improvements and bug reports are welcome.

To contribute:

1. Fork the repository.
2. Create a feature or fix branch.
3. Follow the existing domain architecture and coding conventions.
4. Add appropriate regression tests.
5. Run PHPStan, Pint and TypeScript checks.
6. Verify the frontend production build.
7. Submit a pull request describing the changes and verification results.

Use descriptive commit messages such as:

```text
feat: add new ecommerce feature
fix: resolve checkout validation issue
perf: optimize storefront queries
docs: improve installation documentation
test: extend media regression coverage
refactor: improve catalog service architecture
```

---

# 🏷️ Version History

## v2.0.0 — Laravel 13, SEO & Performance Optimization

- Laravel 13 framework upgrade
- PHP 8.5 compatibility verification
- MicroWeb Tiptap Editor 1.1.0
- Advanced SEO and AI SEO integration
- Durable storefront and sitemap caching
- Responsive WebP image infrastructure
- Storefront JavaScript and CSS optimization
- Database, security and media lifecycle improvements
- Expanded automated regression coverage

Release details:

https://github.com/webservice24org/mwt-ecommerce/releases/tag/v2.0.0

The source release has completed local regression verification. Deployment-specific production acceptance remains separate.

---

# 📄 License

The Composer project metadata currently declares the MIT license. A dedicated repository license file should be provided to clarify the licensing terms for MWT E-commerce and its distributed source code.

Third-party packages remain subject to their respective licenses.

---

# 👨‍💻 Developer & Maintainer

**MicroWeb**

Developing modern web applications, e-commerce platforms, content management systems and reusable Laravel packages.

- GitHub: [webservice24org](https://github.com/webservice24org)
- E-commerce Platform: [MWT E-commerce](https://github.com/webservice24org/mwt-ecommerce)
- Rich Text Editor: [MicroWeb Laravel Tiptap Editor](https://github.com/webservice24org/laravel-tiptap-editor)

---

## ⭐ Support the Project

If you find MWT E-commerce useful, consider starring the repository, reporting issues and contributing improvements.

**Built with Laravel, React, TypeScript and Inertia.js.**

**Developed by MicroWeb.**
