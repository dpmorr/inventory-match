# Inventory Matching Platform - ML & AI Components

This repository contains the Machine Learning recommendation engine and AI contract generation system developed for an automated inventory trading platform.

## 🎯 Project Overview

**Client:** Inventory Trading Group
**Duration:** 3 months (Completed)
**Impact:** Reduced settlement time from 3 days to under 24 hours

### Problem Statement
An inventory brokering company needed a platform to automatically match surplus and shortfall inventory across a portfolio of traders, minimizing the labor of manual sourcing processes and transaction delays.

## 🚀 Key Components

### 1. ML Recommendation Engine (`ml_recommendation_engine.py`)
SVD++ based recommendation system for predicting demand and optimizing stock levels across 100K+ SKUs.

**Features:**
- Analyzes 50+ incoming data systems
- Predicts demand patterns using collaborative filtering
- Generates optimal match recommendations between surplus and shortfall positions
- Calculates confidence scores for each match
- Optimizes stock levels with safety stock calculations

**Technologies:**
- Python (scikit-learn)
- Truncated SVD (SVD++)
- Pandas for data processing
- NumPy for numerical operations

### 2. AI Contract Generator (`ai_contract_generator.py`)
Automated contract generation and validation system that creates legally binding trade contracts.

**Features:**
- Auto-generates standardized trade contracts
- AI-powered validation and compliance checking
- Risk assessment (LOW/MEDIUM/HIGH)
- Fraud detection and duplicate checking
- Digital signatures and contract hashing
- Human-in-the-loop for high-risk transactions

**Impact:**
- Settlement time: 3 days → 24 hours
- Automated validation of all contracts
- PCI-compliant escrow integration

### 3. Frontend Demo (`index.html`, `styles.css`)
Non-functional UI demonstration showcasing the platform's features in a traditional inventory trading style.

## 📊 Architecture

```
Data Lake (Azure Blob + Delta Lake)
    ↓
Automated ELT Pipeline (100K+ SKUs, 50+ systems)
    ↓
ML Recommendation Engine (SVD++)
    ↓
Two-Sided Marketplace
    ↓
AI Contract Generation + Validation
    ↓
Escrow Payment System (Stripe/NPP/Credit)
```

## 🛠️ Technologies Used

### Backend & ML
- **Language:** Python 3.x
- **ML Libraries:** scikit-learn, pandas, numpy
- **Web Scraping:** BeautifulSoup

### Cloud Infrastructure (Production)
- **Platform:** Microsoft Azure
  - Blob Storage (Data Lake)
  - Synapse Analytics
  - Data Factory (ELT)
  - Key Vault (Secrets)
  - Entra ID (Authentication)
  - DevOps (CI/CD)

### Additional Services
- **Search:** Algolia (semantic search, embeddings)
- **Backend Framework:** PHP (Laravel)
- **Analytics:** Google Analytics
- **Monitoring:** Datadog
- **Project Management:** Jira

## 📈 Key Achievements

- **100K+ SKUs** processed across 50+ incoming systems
- **Settlement time** reduced from 3 days to <24 hours
- **PCI-DSS compliant** payment processing
- **Automated matching** eliminating manual sourcing
- **Semantic search** with geo-optimization and duplicate detection
- **60K+ product catalog** enhanced with AI embeddings

## 🔧 Usage

### ML Recommendation Engine

```python
from ml_recommendation_engine import InventoryRecommendationEngine
import pandas as pd

# Initialize engine
engine = InventoryRecommendationEngine(n_components=50)

# Train on historical transactions
transactions_df = pd.read_csv('transactions.csv')
engine.train(transactions_df)

# Generate match recommendations
inventory_df = pd.read_csv('current_inventory.csv')
matches = engine.generate_matches(inventory_df, top_n=100)

# Calculate optimal stock levels
optimal_levels = engine.calculate_optimal_stock_levels(
    trader_id='TR-4582',
    sku_list=['SKU-89234', 'SKU-45671'],
    forecast_days=30
)
```

### AI Contract Generator

```python
from ai_contract_generator import AIContractGenerator

# Initialize generator
generator = AIContractGenerator()

# Match data from recommendation engine
match_data = {
    'seller_id': 'TR-7821',
    'buyer_id': 'TR-4582',
    'sku': 'SKU-89234',
    'product_description': 'Tasmanian Oak Finger Joint Board',
    'quantity': 2500,
    'unit_price': 19.00,
    'seller_location': 'Melbourne, VIC',
    'buyer_location': 'Sydney, NSW'
}

# Generate contract
result = generator.generate_contract(match_data)

if result['success']:
    print(f"Contract {result['contract_id']} generated")
    print(f"Risk Level: {result['risk_level']}")
    print(f"Settlement: {result['estimated_settlement']}")
```

## 📦 Installation

```bash
# Clone repository
git clone https://github.com/yourusername/inventory-matching.git
cd inventory-matching

# Install dependencies
pip install -r requirements.txt

# Run demos
python ml_recommendation_engine.py
python ai_contract_generator.py
```

## 📋 Requirements

```
numpy>=1.21.0
pandas>=1.3.0
scikit-learn>=1.0.0
```

## 🎨 Frontend Demo

Open `index.html` in a browser to view the UI demonstration. Note: This is a non-functional frontend mockup showing the platform's design and features.

## 📝 License

This code is provided as a portfolio demonstration. Please contact for licensing inquiries.

## 👤 Contact

For questions about this project or collaboration opportunities, please reach out via GitHub.

---

**Note:** This repository contains demonstration code showcasing the ML and AI components. Production code includes additional security, scalability, and compliance features not shown here.
