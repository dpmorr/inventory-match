"""
Inventory Matching - ML Recommendation Engine
SVD++ based recommendation system for predicting demand and optimizing stock levels
"""

import numpy as np
import pandas as pd
from sklearn.decomposition import TruncatedSVD
from sklearn.preprocessing import StandardScaler
from datetime import datetime, timedelta
import json


class InventoryRecommendationEngine:
    """
    SVD++ based recommendation engine for inventory matching
    Predicts demand and generates match recommendations between traders
    """

    def __init__(self, n_components=50, random_state=42):
        """
        Initialize the recommendation engine

        Args:
            n_components: Number of latent features for SVD
            random_state: Random seed for reproducibility
        """
        self.n_components = n_components
        self.random_state = random_state
        self.svd_model = TruncatedSVD(n_components=n_components, random_state=random_state)
        self.scaler = StandardScaler()
        self.trader_features = None
        self.sku_features = None
        self.trader_index = {}
        self.sku_index = {}

    def prepare_transaction_matrix(self, transactions_df):
        """
        Prepare trader-SKU transaction matrix from historical data

        Args:
            transactions_df: DataFrame with columns [trader_id, sku, quantity, timestamp]

        Returns:
            Sparse matrix of trader-SKU interactions
        """
        # Create pivot table of trader x SKU
        pivot = transactions_df.pivot_table(
            index='trader_id',
            columns='sku',
            values='quantity',
            aggfunc='sum',
            fill_value=0
        )

        # Store indexes for lookup
        self.trader_index = {trader: idx for idx, trader in enumerate(pivot.index)}
        self.sku_index = {sku: idx for idx, sku in enumerate(pivot.columns)}

        return pivot.values

    def train(self, transactions_df):
        """
        Train the SVD++ model on historical transaction data

        Args:
            transactions_df: DataFrame with transaction history
        """
        print(f"Training recommendation engine on {len(transactions_df)} transactions...")

        # Prepare transaction matrix
        transaction_matrix = self.prepare_transaction_matrix(transactions_df)

        # Normalize the data
        normalized_matrix = self.scaler.fit_transform(transaction_matrix)

        # Train SVD model
        self.trader_features = self.svd_model.fit_transform(normalized_matrix)
        self.sku_features = self.svd_model.components_.T

        print(f"Model trained. Explained variance: {self.svd_model.explained_variance_ratio_.sum():.2%}")

    def predict_demand(self, trader_id, sku, historical_avg=None):
        """
        Predict demand for a specific trader-SKU combination

        Args:
            trader_id: Trader identifier
            sku: SKU identifier
            historical_avg: Optional historical average to boost prediction

        Returns:
            Predicted demand score
        """
        if trader_id not in self.trader_index or sku not in self.sku_index:
            return 0.0

        trader_idx = self.trader_index[trader_id]
        sku_idx = self.sku_index[sku]

        # SVD++ prediction
        base_prediction = np.dot(self.trader_features[trader_idx], self.sku_features[sku_idx])

        # Boost with historical average if available
        if historical_avg:
            prediction = 0.7 * base_prediction + 0.3 * historical_avg
        else:
            prediction = base_prediction

        return float(prediction)

    def generate_matches(self, inventory_df, top_n=100):
        """
        Generate top N inventory matches based on surplus/shortfall analysis

        Args:
            inventory_df: DataFrame with columns [trader_id, sku, quantity, position]
                         position = 'surplus' or 'shortfall'
            top_n: Number of top matches to return

        Returns:
            List of match recommendations with confidence scores
        """
        matches = []

        # Separate surplus and shortfall inventories
        surplus = inventory_df[inventory_df['position'] == 'surplus']
        shortfall = inventory_df[inventory_df['position'] == 'shortfall']

        print(f"Analyzing {len(surplus)} surplus and {len(shortfall)} shortfall positions...")

        # Generate matches
        for _, short_row in shortfall.iterrows():
            short_trader = short_row['trader_id']
            sku = short_row['sku']
            short_qty = short_row['quantity']

            # Find matching surplus for same SKU
            matching_surplus = surplus[surplus['sku'] == sku]

            for _, surplus_row in matching_surplus.iterrows():
                surplus_trader = surplus_row['trader_id']
                surplus_qty = surplus_row['quantity']

                # Skip if same trader
                if short_trader == surplus_trader:
                    continue

                # Calculate match score
                demand_score = self.predict_demand(short_trader, sku)
                supply_score = self.predict_demand(surplus_trader, sku)

                # Quantity match score (how well quantities align)
                qty_ratio = min(short_qty, surplus_qty) / max(short_qty, surplus_qty)

                # Combined confidence score
                confidence = (demand_score * 0.4 + supply_score * 0.3 + qty_ratio * 0.3)

                matches.append({
                    'sku': sku,
                    'shortfall_trader': short_trader,
                    'surplus_trader': surplus_trader,
                    'quantity': min(short_qty, surplus_qty),
                    'confidence_score': confidence,
                    'demand_prediction': demand_score,
                    'supply_prediction': supply_score
                })

        # Sort by confidence and return top N
        matches.sort(key=lambda x: x['confidence_score'], reverse=True)
        return matches[:top_n]

    def calculate_optimal_stock_levels(self, trader_id, sku_list, forecast_days=30):
        """
        Calculate optimal stock levels for a trader's SKU portfolio

        Args:
            trader_id: Trader identifier
            sku_list: List of SKUs to analyze
            forecast_days: Number of days to forecast

        Returns:
            Dictionary of SKU -> optimal stock level
        """
        optimal_levels = {}

        for sku in sku_list:
            demand_pred = self.predict_demand(trader_id, sku)

            # Simple safety stock calculation
            daily_demand = demand_pred / 30  # Assume monthly prediction
            forecast_demand = daily_demand * forecast_days
            safety_stock = daily_demand * 7  # 1 week safety stock

            optimal_levels[sku] = {
                'optimal_stock': forecast_demand + safety_stock,
                'daily_demand': daily_demand,
                'safety_stock': safety_stock
            }

        return optimal_levels

    def save_model(self, filepath):
        """Save the trained model to disk"""
        model_data = {
            'trader_features': self.trader_features.tolist(),
            'sku_features': self.sku_features.tolist(),
            'trader_index': self.trader_index,
            'sku_index': self.sku_index,
            'n_components': self.n_components
        }

        with open(filepath, 'w') as f:
            json.dump(model_data, f)

        print(f"Model saved to {filepath}")

    def load_model(self, filepath):
        """Load a trained model from disk"""
        with open(filepath, 'r') as f:
            model_data = json.load(f)

        self.trader_features = np.array(model_data['trader_features'])
        self.sku_features = np.array(model_data['sku_features'])
        self.trader_index = model_data['trader_index']
        self.sku_index = model_data['sku_index']
        self.n_components = model_data['n_components']

        print(f"Model loaded from {filepath}")


def generate_sample_data():
    """Generate sample transaction data for testing"""
    np.random.seed(42)

    traders = [f"TR-{i:04d}" for i in range(1, 51)]
    skus = [f"SKU-{i:05d}" for i in range(1, 1001)]

    transactions = []
    start_date = datetime.now() - timedelta(days=365)

    for _ in range(10000):
        trader = np.random.choice(traders)
        sku = np.random.choice(skus)
        quantity = np.random.randint(10, 1000)
        timestamp = start_date + timedelta(days=np.random.randint(0, 365))

        transactions.append({
            'trader_id': trader,
            'sku': sku,
            'quantity': quantity,
            'timestamp': timestamp
        })

    return pd.DataFrame(transactions)


def generate_sample_inventory():
    """Generate sample current inventory positions"""
    np.random.seed(43)

    traders = [f"TR-{i:04d}" for i in range(1, 51)]
    skus = [f"SKU-{i:05d}" for i in range(1, 1001)]

    inventory = []

    for _ in range(500):
        trader = np.random.choice(traders)
        sku = np.random.choice(skus)
        quantity = np.random.randint(100, 5000)
        position = np.random.choice(['surplus', 'shortfall'])

        inventory.append({
            'trader_id': trader,
            'sku': sku,
            'quantity': quantity,
            'position': position
        })

    return pd.DataFrame(inventory)


if __name__ == "__main__":
    # Example usage
    print("=== Inventory Recommendation Engine Demo ===\n")

    # Generate sample data
    print("Generating sample data...")
    transactions = generate_sample_data()
    inventory = generate_sample_inventory()

    # Initialize and train model
    engine = InventoryRecommendationEngine(n_components=50)
    engine.train(transactions)

    # Generate match recommendations
    print("\nGenerating match recommendations...")
    matches = engine.generate_matches(inventory, top_n=10)

    print(f"\nTop 10 Recommended Matches:")
    print("-" * 80)
    for i, match in enumerate(matches, 1):
        print(f"{i}. SKU: {match['sku']}")
        print(f"   Shortfall Trader: {match['shortfall_trader']}")
        print(f"   Surplus Trader: {match['surplus_trader']}")
        print(f"   Quantity: {match['quantity']}")
        print(f"   Confidence: {match['confidence_score']:.2%}")
        print()

    # Calculate optimal stock levels for a trader
    trader = "TR-0001"
    sample_skus = ["SKU-00001", "SKU-00002", "SKU-00003"]
    optimal = engine.calculate_optimal_stock_levels(trader, sample_skus)

    print(f"\nOptimal Stock Levels for {trader}:")
    print("-" * 80)
    for sku, levels in optimal.items():
        print(f"{sku}:")
        print(f"  Optimal Stock: {levels['optimal_stock']:.0f} units")
        print(f"  Daily Demand: {levels['daily_demand']:.1f} units")
        print(f"  Safety Stock: {levels['safety_stock']:.0f} units")
        print()

    # Save model
    engine.save_model("recommendation_model.json")
