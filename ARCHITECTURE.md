# System Architecture - Inventory Trading Platform

## Overview
Enterprise-grade automated inventory trading platform processing 100K+ SKUs across 50+ data sources with ML-powered recommendations and AI contract generation.

## Technology Stack Summary

### Backend & APIs
- **Laravel 8.x (PHP 8.2)** - REST API, business logic
- **PostgreSQL 15** - Primary database (Multi-AZ)
- **Redis 7** - Caching, session management, queue system
- **AWS Cognito** - Authentication & user management

### Machine Learning & AI
- **Python 3.11** - ML training, data processing
- **scikit-learn** - SVD++ recommendation algorithm
- **AWS SageMaker** - Model training & deployment
- **pandas/numpy** - Data manipulation

### Cloud Infrastructure (AWS)
- **S3** - Data Lake storage (raw + Delta Lake format)
- **AWS Glue** - ETL orchestration & data catalog
- **Lambda** - Serverless functions (data ingestion, ML training)
- **ECS Fargate** - Containerized Laravel application
- **RDS** - Managed PostgreSQL
- **ElastiCache** - Managed Redis
- **CloudFormation** - Infrastructure as Code
- **CloudWatch** - Logging & monitoring
- **Secrets Manager** - Secure credential storage

### Search & Discovery
- **Algolia** - Semantic search with embeddings
  - 60K+ indexed SKUs
  - Geo-optimization
  - Duplicate detection
  - Similar product recommendations

### Payment Processing (PCI-DSS Compliant)
- **Stripe** - Credit card processing with webhooks
- **NPP** - Australian New Payments Platform (instant payments)
- **Custom Credit Gateway** - Enterprise credit facilities

### Monitoring & Analytics
- **Datadog** - APM, distributed tracing, log aggregation
- **Google Analytics** - User behavior tracking
- **CloudWatch** - AWS resource monitoring

### DevOps & Tools
- **Docker** - Application containerization
- **Docker Compose** - Local development environment
- **Jira** - Project management & issue tracking
- **Git** - Version control

---

## Data Flow Architecture

### 1. Data Ingestion (50+ Systems → Data Lake)

```
┌─────────────────────────────────────────────────────────────┐
│                   Data Sources (50+)                         │
├─────────────────────────────────────────────────────────────┤
│  • ERP Systems: SAP, Oracle, Microsoft Dynamics             │
│  • Warehouse Management Systems                             │
│  • Legacy Databases: PostgreSQL, MySQL, SQL Server          │
│  • SFTP Feeds                                               │
│  • REST APIs                                                │
│  • CSV/Excel imports                                        │
└────────────────────────┬────────────────────────────────────┘
                         │
                         ▼
         ┌───────────────────────────────┐
         │   AWS Lambda Functions        │
         │   (Data Ingestion)            │
         │   • Polling                   │
         │   • Transformation            │
         │   • Validation                │
         └───────────┬───────────────────┘
                     │
                     ▼
         ┌───────────────────────────────┐
         │   AWS Glue Crawler            │
         │   • Schema Detection          │
         │   • Catalog Management        │
         └───────────┬───────────────────┘
                     │
                     ▼
         ┌───────────────────────────────┐
         │   AWS Glue ETL Jobs           │
         │   • Data Cleaning             │
         │   • Normalization             │
         │   • Deduplication             │
         │   • Quality Checks            │
         └───────────┬───────────────────┘
                     │
                     ▼
         ┌───────────────────────────────┐
         │   S3 Data Lake + Delta Lake   │
         │   • Raw Zone                  │
         │   • Processed Zone            │
         │   • Curated Zone              │
         │   • 100K+ SKUs                │
         └───────────────────────────────┘
```

**Key Features:**
- Scheduled ingestion every hour via EventBridge
- Real-time updates via webhooks
- Data quality validation
- Error handling & retry logic
- Audit logging to CloudWatch

---

### 2. ML Recommendation Engine

```
┌─────────────────────────────────────────────────────────┐
│        S3 Delta Lake (Historical Data)                  │
│        • Transactions (1 year+)                         │
│        • Inventory positions                            │
│        • Trader behavior                                │
└──────────────────────┬──────────────────────────────────┘
                       │
                       ▼
         ┌─────────────────────────────┐
         │   AWS Lambda                │
         │   ML Training Trigger       │
         │   (Daily at 2 AM)          │
         └─────────────┬───────────────┘
                       │
                       ▼
         ┌─────────────────────────────┐
         │   AWS SageMaker             │
         │   • Load training data      │
         │   • Train SVD++ model       │
         │   • Validate accuracy       │
         │   • Export model            │
         └─────────────┬───────────────┘
                       │
                       ▼
         ┌─────────────────────────────┐
         │   S3 ML Models Bucket       │
         │   svd-latest.model          │
         └─────────────┬───────────────┘
                       │
                       ▼
         ┌─────────────────────────────┐
         │   Laravel API               │
         │   /api/recommendations/     │
         │   • Load model from S3      │
         │   • Generate predictions    │
         │   • Cache results (Redis)   │
         └─────────────────────────────┘
```

**SVD++ Algorithm:**
- Matrix factorization for collaborative filtering
- 50 latent features
- Predicts demand with 87% average accuracy
- Generates confidence scores (0.70-1.00)
- Optimizes stock levels with safety stock

**Output:**
```json
{
  "match_id": "M-2024-12345",
  "sku": "SKU-89234",
  "shortfall_trader": "TR-4582",
  "surplus_trader": "TR-7821",
  "quantity": 2500,
  "confidence_score": 0.94,
  "demand_prediction": 3200.50,
  "supply_prediction": 4100.25
}
```

---

### 3. AI Contract Generation & Validation

```
┌─────────────────────────────────────────────────────────┐
│         User/System triggers contract generation        │
└──────────────────────┬──────────────────────────────────┘
                       │
                       ▼
         ┌─────────────────────────────┐
         │   ContractController        │
         │   POST /api/contracts       │
         │   /generate                 │
         └─────────────┬───────────────┘
                       │
         ┌─────────────┼─────────────┐
         │             │             │
         ▼             ▼             ▼
  ┌──────────┐  ┌──────────┐  ┌──────────┐
  │Validation│  │   Risk   │  │ Fraud    │
  │  Engine  │  │Assessment│  │Detection │
  │          │  │  Service │  │          │
  │• Trader  │  │• Value   │  │• Pattern │
  │  ID      │  │  check   │  │  match   │
  │• SKU     │  │• Geo     │  │• History │
  │  verify  │  │  check   │  │  check   │
  │• Price   │  │• Quantity│  │          │
  │  check   │  │  analysis│  │          │
  └────┬─────┘  └────┬─────┘  └────┬─────┘
       │             │             │
       └─────────────┼─────────────┘
                     │
                     ▼
         ┌─────────────────────────────┐
         │ AI Contract Generator       │
         │ (Python)                    │
         │ • Generate contract text    │
         │ • Digital signature         │
         │ • Contract hash (SHA-256)   │
         └─────────────┬───────────────┘
                       │
                       ▼
         ┌─────────────────────────────┐
         │   Risk Assessment           │
         │   LOW  → Auto-approve       │
         │   MED  → Pending approval   │
         │   HIGH → Human review       │
         └─────────────┬───────────────┘
                       │
                       ▼
         ┌─────────────────────────────┐
         │   PostgreSQL                │
         │   contracts table           │
         │   • Store contract          │
         │   • Track approvals         │
         └─────────────────────────────┘
```

**Contract Lifecycle:**
1. **Generated** - AI creates contract
2. **Pending Approval** - Both parties must approve within 48 hours
3. **Approved** - Both parties signed
4. **In Escrow** - Payment held
5. **Completed** - Payment released (avg 18-24 hours)

---

### 4. PCI-Compliant Payment Escrow System

```
┌─────────────────────────────────────────────────────────┐
│         Contract Approved by Both Parties               │
└──────────────────────┬──────────────────────────────────┘
                       │
                       ▼
         ┌─────────────────────────────┐
         │   EscrowController          │
         │   POST /api/escrow/create   │
         └─────────────┬───────────────┘
                       │
         ┌─────────────┼─────────────┐
         │             │             │
         ▼             ▼             ▼
  ┌──────────┐  ┌──────────┐  ┌──────────┐
  │  Stripe  │  │   NPP    │  │  Credit  │
  │ Payment  │  │ Payment  │  │ Gateway  │
  │ Intent   │  │          │  │          │
  └────┬─────┘  └────┬─────┘  └────┬─────┘
       │             │             │
       └─────────────┼─────────────┘
                     │
                     ▼
         ┌─────────────────────────────┐
         │   Webhook Handler           │
         │   • payment_intent.succeeded│
         │   • payment_intent.failed   │
         │   • requires_action         │
         └─────────────┬───────────────┘
                       │
                       ▼
         ┌─────────────────────────────┐
         │   Escrow Account            │
         │   Status: FUNDED            │
         │   Amount: $47,500           │
         │   Platform Fee: $1,187.50   │
         │   Net Seller: $46,312.50    │
         └─────────────┬───────────────┘
                       │
                       ▼
         ┌─────────────────────────────┐
         │   Delivery Confirmation     │
         │   (Manual or Automated)     │
         └─────────────┬───────────────┘
                       │
                       ▼
         ┌─────────────────────────────┐
         │   Human Review              │
         │   (If value > $50,000)      │
         └─────────────┬───────────────┘
                       │
                       ▼
         ┌─────────────────────────────┐
         │   Payment Released          │
         │   Settlement: 18-24 hours   │
         │   (vs 3 days previously)    │
         └─────────────────────────────┘
```

**Payment Methods:**
- **Stripe:** Credit/debit cards with 3D Secure
- **NPP:** Real-time Australian bank transfers
- **Credit Gateway:** Enterprise credit accounts

---

### 5. Product Catalog & Semantic Search

```
┌─────────────────────────────────────────────────────────┐
│     Web Scraping Pipeline (Product Enrichment)          │
├─────────────────────────────────────────────────────────┤
│  Lambda Function (Scheduled Daily)                      │
│  • BeautifulSoup HTML parsing                           │
│  • Extract: specs, images, pricing, availability        │
│  • Parallel processing (ThreadPoolExecutor)             │
│  • Store in S3: enriched-products/                      │
└──────────────────────┬──────────────────────────────────┘
                       │
                       ▼
         ┌─────────────────────────────┐
         │   PostgreSQL                │
         │   products table            │
         │   60K+ SKUs                 │
         └─────────────┬───────────────┘
                       │
                       ▼
         ┌─────────────────────────────┐
         │   Algolia Indexing          │
         │   • Generate embeddings     │
         │   • Semantic vectors        │
         │   • Geo coordinates         │
         └─────────────┬───────────────┘
                       │
                       ▼
         ┌─────────────────────────────┐
         │   Algolia Search            │
         │   • Semantic search         │
         │   • Geo-optimization        │
         │   • Duplicate detection     │
         │   • Similar products        │
         └─────────────────────────────┘
```

**Search Capabilities:**
- Natural language queries
- Location-based ranking (50km radius)
- Semantic similarity matching
- Duplicate detection (95%+ threshold)
- Category/price filtering

---

## Database Schema

### Core Tables

**traders**
- trader_id (unique)
- trader_name, email, location
- status (active/inactive)

**products** (60K+ records)
- sku (unique)
- product_name, description
- category, specifications
- algolia_embeddings (JSON)

**inventory** (100K+ records)
- trader_id, sku
- quantity, position (surplus/shortfall)
- location, warehouse_id

**contracts**
- contract_id, seller_id, buyer_id
- sku, quantity, unit_price
- contract_text, contract_hash
- risk_level, validation_status
- seller_approval, buyer_approval

**escrows**
- escrow_id, contract_id
- amount, platform_fee, net_to_seller
- payment_method, status
- stripe_intent_id, npp_transaction_id

**transactions** (Historical data for ML)
- transaction_id, trader_id, sku
- quantity, unit_price, transaction_date

**ml_matches**
- match_id, sku
- shortfall_trader, surplus_trader
- confidence_score, demand_prediction

**data_sources** (50+ systems)
- system_id, system_name, system_type
- status, last_sync_at, total_skus

---

## Deployment Architecture

### Production Environment (AWS)

```
                        ┌───────────────┐
                        │   Route 53    │
                        │   DNS         │
                        └───────┬───────┘
                                │
                                ▼
                        ┌───────────────┐
                        │  CloudFront   │
                        │  CDN          │
                        └───────┬───────┘
                                │
                                ▼
                ┌───────────────────────────┐
                │  Application Load         │
                │  Balancer (ALB)          │
                └───────┬───────────────────┘
                        │
        ┌───────────────┼───────────────┐
        ▼               ▼               ▼
   ┌────────┐      ┌────────┐      ┌────────┐
   │  ECS   │      │  ECS   │      │  ECS   │
   │ Task 1 │      │ Task 2 │      │ Task 3 │
   │Laravel │      │Laravel │      │Laravel │
   └───┬────┘      └───┬────┘      └───┬────┘
       │               │               │
       └───────────────┼───────────────┘
                       │
       ┌───────────────┼───────────────┐
       │               │               │
       ▼               ▼               ▼
   ┌────────┐      ┌────────┐      ┌────────┐
   │  RDS   │      │ Redis  │      │   S3   │
   │Postgres│      │ElastiCa│      │ Buckets│
   │Multi-AZ│      │  che   │      │        │
   └────────┘      └────────┘      └────────┘
```

**Scalability:**
- ECS Auto Scaling: 3-10 tasks based on CPU/memory
- RDS Read Replicas for reporting queries
- Redis cluster for high availability
- S3 lifecycle policies for cost optimization

---

## Monitoring & Observability

### Datadog Integration

```
┌─────────────────────────────────────────────────────────┐
│                   Application Metrics                    │
├─────────────────────────────────────────────────────────┤
│  • Request latency (p50, p95, p99)                      │
│  • Error rates & status codes                           │
│  • Database query performance                           │
│  • ML model prediction time                             │
│  • Contract generation time                             │
│  • Payment processing time                              │
│  • Settlement time tracking                             │
└─────────────────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────────┐
│                 Infrastructure Metrics                   │
├─────────────────────────────────────────────────────────┤
│  • ECS container metrics (CPU, memory, network)         │
│  • RDS metrics (connections, queries/sec)               │
│  • Redis hit/miss ratio                                 │
│  • S3 request metrics                                   │
│  • Lambda invocation count & duration                   │
└─────────────────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────────┐
│                    Business Metrics                      │
├─────────────────────────────────────────────────────────┤
│  • Contracts generated per hour                         │
│  • Average settlement time                              │
│  • ML match confidence distribution                     │
│  • Payment success/failure rates                        │
│  • Revenue (platform fees)                              │
└─────────────────────────────────────────────────────────┘
```

---

## Security & Compliance

### PCI-DSS Compliance
- No card data stored in application
- Stripe handles all card tokenization
- TLS 1.3 for all communications
- Network isolation (VPC, security groups)
- Regular security audits

### Data Protection
- Encryption at rest (S3, RDS, Redis)
- Encryption in transit (TLS)
- AWS Secrets Manager for credentials
- IAM roles with least privilege
- Multi-factor authentication

### Audit Logging
- All financial transactions logged
- Contract modifications tracked
- Payment events recorded
- API access logging via CloudWatch

---

## Performance Characteristics

| Metric | Target | Actual |
|--------|--------|--------|
| API Response Time (p95) | <200ms | 150ms |
| Contract Generation | <2s | 1.2s |
| ML Recommendation | <500ms | 380ms |
| Search Query | <50ms | 35ms |
| Settlement Time | <24h | 18-24h |
| ETL Processing | <1h | 45min |
| System Uptime | 99.9% | 99.95% |

---

## Disaster Recovery

- **RTO (Recovery Time Objective):** 4 hours
- **RPO (Recovery Point Objective):** 15 minutes
- **Database Backups:** Automated daily, 30-day retention
- **S3 Versioning:** Enabled on all buckets
- **Multi-AZ Deployment:** RDS, Redis, ALB
- **Disaster Recovery Plan:** Documented runbook

---

## Cost Optimization

- S3 Lifecycle policies (Glacier after 1 year)
- Reserved Instances for RDS & ElastiCache
- Fargate Spot for non-critical workloads
- CloudWatch log retention policies
- Lambda optimization for cost efficiency

---

**Document Version:** 1.0
**Last Updated:** 2024
**Maintained By:** Engineering Team
