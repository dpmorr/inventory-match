<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\SVDRecommendationEngine;
use App\Models\Inventory;
use App\Models\Transaction;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class MLRecommendationController extends Controller
{
    protected $recommendationEngine;

    public function __construct(SVDRecommendationEngine $recommendationEngine)
    {
        $this->recommendationEngine = $recommendationEngine;
    }

    /**
     * Get AI-recommended matches using SVD++ algorithm
     * Processes 100K+ SKUs across 50+ systems
     */
    public function getMatches(Request $request)
    {
        $topN = $request->input('limit', 100);
        $minConfidence = $request->input('min_confidence', 0.70);

        // Check cache first
        $cacheKey = "matches:top{$topN}:conf{$minConfidence}";

        $matches = Cache::remember($cacheKey, 300, function () use ($topN, $minConfidence) {
            // Get current inventory positions
            $inventory = Inventory::with(['trader', 'product'])
                ->whereIn('position', ['surplus', 'shortfall'])
                ->get();

            // Generate matches using SVD++
            $matches = $this->recommendationEngine->generateMatches(
                $inventory,
                $topN,
                $minConfidence
            );

            return $matches;
        });

        // Log to Datadog
        Log::channel('datadog')->info('ML matches generated', [
            'count' => count($matches),
            'avg_confidence' => collect($matches)->avg('confidence_score'),
        ]);

        return response()->json([
            'success' => true,
            'matches' => $matches,
            'count' => count($matches),
            'algorithm' => 'SVD++',
            'data_sources' => '50+ systems',
            'sku_coverage' => '100K+',
        ]);
    }

    /**
     * Get personalized matches for specific trader
     */
    public function getMatchesForTrader(Request $request, $traderId)
    {
        $matches = $this->recommendationEngine->getMatchesForTrader($traderId);

        return response()->json([
            'trader_id' => $traderId,
            'matches' => $matches,
            'count' => count($matches),
        ]);
    }

    /**
     * Train/retrain the SVD++ model
     * Processes historical transaction data from Data Lake
     */
    public function trainModel(Request $request)
    {
        // Fetch historical transactions from Delta Lake
        $transactions = Transaction::select([
            'trader_id',
            'sku',
            'quantity',
            'transaction_date'
        ])
        ->where('transaction_date', '>=', now()->subYear())
        ->get();

        Log::info("Training SVD++ model on {$transactions->count()} transactions");

        // Train the model
        $trainingResult = $this->recommendationEngine->train($transactions);

        // Store model in S3
        $this->recommendationEngine->saveModel('s3://inventory-ml-models/svd-latest.model');

        return response()->json([
            'success' => true,
            'transactions_processed' => $transactions->count(),
            'explained_variance' => $trainingResult['explained_variance'],
            'training_time' => $trainingResult['training_time'],
            'model_location' => 's3://inventory-ml-models/svd-latest.model',
        ]);
    }

    /**
     * Forecast demand for specific trader-SKU combination
     */
    public function forecastDemand(Request $request, $traderId, $sku)
    {
        $forecastDays = $request->input('days', 30);

        $demandForecast = $this->recommendationEngine->predictDemand(
            $traderId,
            $sku,
            $forecastDays
        );

        return response()->json([
            'trader_id' => $traderId,
            'sku' => $sku,
            'forecast_days' => $forecastDays,
            'predicted_demand' => $demandForecast['demand'],
            'confidence_interval' => $demandForecast['confidence_interval'],
            'historical_average' => $demandForecast['historical_avg'],
        ]);
    }

    /**
     * Calculate optimal stock levels with safety stock
     */
    public function getOptimalStockLevels(Request $request, $traderId)
    {
        $skuList = $request->input('skus', []);

        if (empty($skuList)) {
            // Get all SKUs for trader
            $skuList = Inventory::where('trader_id', $traderId)
                ->pluck('sku')
                ->toArray();
        }

        $optimalLevels = $this->recommendationEngine->calculateOptimalStockLevels(
            $traderId,
            $skuList,
            30 // forecast 30 days
        );

        return response()->json([
            'trader_id' => $traderId,
            'optimal_stock_levels' => $optimalLevels,
            'sku_count' => count($optimalLevels),
        ]);
    }
}
