# Client: Inventory Trading Group – Automated Inventory Matching Platform

**Project Duration:** 3 months
**Status:** Completed

## Project Overview

An inventory brokering company wanted a platform to automatically match surplus and shortfall inventory across a portfolio of traders, minimising the labour of current manual sourcing processes and transaction delays.

## Key Achievements

### 1. Centralized Data Lake & Recommendation Engine
Built a centralized data lake (Blob + Delta Lake) with automated ELT for 100K+ SKUs across 50+ incoming systems, and trained a recommendation engine (SVD++ based) to predict demand and optimize stock levels.

### 2. Two-Sided Marketplace & AI Contract Generation
Developed a two-sided marketplace with Azure authentication and an AI workflow that auto-generated and validated trade contracts, reducing settlement time from 3 days to under 24 hours.

### 3. PCI-Compliant Escrow Payment System
Engineered a PCI-compliant escrow payment system integrating Stripe, NPP, and credit gateways with webhook automation and human-in-the-loop approvals, dramatically reducing payment friction and ensuring compliance.

### 4. Enhanced Product Catalog
Enhanced a 60K+ SKU catalog using Python web scraping pipelines, and generated Algolia embeddings for semantic search, duplicate detection, and geo-optimized product discovery.

## Technologies Used

- **Backend:** PHP (Laravel)
- **Project Management:** Jira
- **Cloud Infrastructure:** Azure
  - Blob Storage
  - Synapse
  - Data Factory
  - Key Vault
  - DevOps
  - Entra ID
- **Search:** Algolia
- **Analytics:** Google Analytics
- **Monitoring:** Datadog
- **Machine Learning:** Python (scikit-learn, BeautifulSoup)

## Impact

- **Settlement Time:** Reduced from 3 days to under 24 hours
- **SKU Coverage:** 100K+ SKUs across 50+ systems
- **Automation:** Eliminated manual sourcing processes
- **Compliance:** PCI-DSS compliant payment system
