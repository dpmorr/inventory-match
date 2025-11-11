<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\TradeController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\EscrowController;
use App\Http\Controllers\MLRecommendationController;
use App\Http\Controllers\CatalogController;

/*
|--------------------------------------------------------------------------
| API Routes - Inventory Trading Platform
|--------------------------------------------------------------------------
*/

// Authentication (AWS Cognito)
Route::middleware(['auth:cognito'])->group(function () {

    // Inventory Management
    Route::prefix('inventory')->group(function () {
        Route::get('/', [InventoryController::class, 'index']);
        Route::post('/', [InventoryController::class, 'store']);
        Route::get('/{id}', [InventoryController::class, 'show']);
        Route::put('/{id}', [InventoryController::class, 'update']);
        Route::delete('/{id}', [InventoryController::class, 'destroy']);
        Route::get('/trader/{traderId}', [InventoryController::class, 'byTrader']);
        Route::post('/bulk-upload', [InventoryController::class, 'bulkUpload']);
    });

    // ML Recommendation Engine
    Route::prefix('recommendations')->group(function () {
        Route::get('/matches', [MLRecommendationController::class, 'getMatches']);
        Route::get('/matches/{traderId}', [MLRecommendationController::class, 'getMatchesForTrader']);
        Route::post('/train', [MLRecommendationController::class, 'trainModel']);
        Route::get('/demand-forecast/{traderId}/{sku}', [MLRecommendationController::class, 'forecastDemand']);
        Route::get('/optimal-stock/{traderId}', [MLRecommendationController::class, 'getOptimalStockLevels']);
    });

    // Trade Contracts (AI Generated)
    Route::prefix('contracts')->group(function () {
        Route::get('/', [ContractController::class, 'index']);
        Route::post('/generate', [ContractController::class, 'generateContract']);
        Route::get('/{id}', [ContractController::class, 'show']);
        Route::post('/{id}/approve', [ContractController::class, 'approve']);
        Route::post('/{id}/reject', [ContractController::class, 'reject']);
        Route::get('/{id}/status', [ContractController::class, 'getStatus']);
        Route::post('/{id}/validate', [ContractController::class, 'validateContract']);
    });

    // Escrow & Payment System (PCI Compliant)
    Route::prefix('escrow')->group(function () {
        Route::post('/create', [EscrowController::class, 'createEscrow']);
        Route::get('/{id}', [EscrowController::class, 'getStatus']);
        Route::post('/{id}/fund', [EscrowController::class, 'fundEscrow']);
        Route::post('/{id}/release', [EscrowController::class, 'releasePayment']);
        Route::post('/{id}/refund', [EscrowController::class, 'refund']);
        Route::get('/trader/{traderId}/balance', [EscrowController::class, 'getTraderBalance']);
    });

    // Payment Methods
    Route::prefix('payments')->group(function () {
        Route::post('/stripe/intent', [EscrowController::class, 'createStripeIntent']);
        Route::post('/stripe/webhook', [EscrowController::class, 'stripeWebhook']);
        Route::post('/npp/initiate', [EscrowController::class, 'initiateNPP']);
        Route::post('/credit/process', [EscrowController::class, 'processCreditCard']);
        Route::get('/methods/{traderId}', [EscrowController::class, 'getPaymentMethods']);
    });

    // Product Catalog (Algolia Search)
    Route::prefix('catalog')->group(function () {
        Route::get('/search', [CatalogController::class, 'search']);
        Route::get('/semantic-search', [CatalogController::class, 'semanticSearch']);
        Route::get('/similar/{sku}', [CatalogController::class, 'findSimilar']);
        Route::get('/duplicates', [CatalogController::class, 'detectDuplicates']);
        Route::get('/geo-search', [CatalogController::class, 'geoSearch']);
        Route::post('/enrich', [CatalogController::class, 'enrichProduct']);
    });

    // Data Integration Status
    Route::prefix('integration')->group(function () {
        Route::get('/status', [InventoryController::class, 'getIntegrationStatus']);
        Route::get('/systems', [InventoryController::class, 'getConnectedSystems']);
        Route::post('/sync/{systemId}', [InventoryController::class, 'triggerSync']);
    });

    // Analytics & Reporting
    Route::prefix('analytics')->group(function () {
        Route::get('/dashboard', [TradeController::class, 'getDashboardStats']);
        Route::get('/settlement-times', [TradeController::class, 'getSettlementTimes']);
        Route::get('/trader-performance/{traderId}', [TradeController::class, 'getTraderPerformance']);
        Route::get('/sku-velocity', [InventoryController::class, 'getSkuVelocity']);
    });
});

// Public endpoints
Route::get('/health', function () {
    return response()->json(['status' => 'healthy', 'timestamp' => now()]);
});
