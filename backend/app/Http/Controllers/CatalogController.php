<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\AlgoliaSearchService;
use App\Models\Product;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Product Catalog with Algolia Semantic Search
 * Enhanced 60K+ SKU catalog with embeddings, duplicate detection, and geo-optimization
 */
class CatalogController extends Controller
{
    protected $algolia;

    public function __construct(AlgoliaSearchService $algolia)
    {
        $this->algolia = $algolia;
    }

    /**
     * Semantic search across 60K+ SKUs
     * Uses Algolia embeddings for intelligent matching
     */
    public function semanticSearch(Request $request)
    {
        $query = $request->input('q');
        $location = $request->input('location');
        $filters = $request->input('filters', []);

        // Build Algolia query with semantic understanding
        $results = $this->algolia->semanticSearch($query, [
            'attributesToRetrieve' => ['sku', 'product_name', 'description', 'category', 'avg_price', 'location'],
            'hitsPerPage' => $request->input('limit', 20),
            'filters' => $this->buildFilters($filters),
            'aroundLatLng' => $location ? $this->getCoordinates($location) : null,
            'aroundRadius' => 50000, // 50km radius for geo-optimization
        ]);

        Log::channel('datadog')->info('Semantic search performed', [
            'query' => $query,
            'results_count' => $results['nbHits'],
            'processing_time_ms' => $results['processingTimeMS'],
        ]);

        return response()->json([
            'success' => true,
            'results' => $results['hits'],
            'total' => $results['nbHits'],
            'processing_time_ms' => $results['processingTimeMS'],
            'search_type' => 'semantic',
        ]);
    }

    /**
     * Standard keyword search
     */
    public function search(Request $request)
    {
        $query = $request->input('q');

        $results = $this->algolia->search($query, [
            'attributesToRetrieve' => ['*'],
            'hitsPerPage' => 50,
        ]);

        return response()->json([
            'success' => true,
            'results' => $results['hits'],
            'total' => $results['nbHits'],
        ]);
    }

    /**
     * Find similar products using embeddings
     * Helps identify alternative suppliers and substitute products
     */
    public function findSimilar(Request $request, $sku)
    {
        $product = Product::where('sku', $sku)->firstOrFail();

        // Use Algolia's "similar" API with embeddings
        $similar = $this->algolia->findSimilar([
            'objectID' => $product->id,
            'threshold' => 0.8, // Similarity threshold
            'maxRecommendations' => 10,
        ]);

        return response()->json([
            'sku' => $sku,
            'similar_products' => $similar,
            'count' => count($similar),
        ]);
    }

    /**
     * Duplicate detection across catalog
     * Critical for maintaining data quality across 50+ systems
     */
    public function detectDuplicates(Request $request)
    {
        $threshold = $request->input('threshold', 0.95);

        // Use cached results if available
        $cacheKey = "duplicates:threshold:{$threshold}";

        $duplicates = Cache::remember($cacheKey, 3600, function () use ($threshold) {
            return $this->algolia->detectDuplicates([
                'threshold' => $threshold,
                'attributes' => ['product_name', 'description', 'specifications'],
            ]);
        });

        return response()->json([
            'success' => true,
            'duplicate_groups' => $duplicates,
            'total_duplicates' => count($duplicates),
            'threshold' => $threshold,
        ]);
    }

    /**
     * Geo-optimized search
     * Finds products based on geographic proximity to reduce shipping costs
     */
    public function geoSearch(Request $request)
    {
        $validated = $request->validate([
            'q' => 'required|string',
            'latitude' => 'required|numeric',
            'longitude' => 'required|numeric',
            'radius' => 'integer|min:1|max:500',
        ]);

        $results = $this->algolia->search($validated['q'], [
            'aroundLatLng' => "{$validated['latitude']},{$validated['longitude']}",
            'aroundRadius' => ($validated['radius'] ?? 100) * 1000, // Convert km to meters
            'aroundPrecision' => 1000,
            'getRankingInfo' => true,
        ]);

        // Enhance results with distance information
        $enhancedResults = collect($results['hits'])->map(function ($hit) {
            return array_merge($hit, [
                'distance_km' => $hit['_rankingInfo']['geoDistance'] / 1000,
            ]);
        });

        return response()->json([
            'success' => true,
            'results' => $enhancedResults,
            'total' => $results['nbHits'],
            'search_center' => [
                'lat' => $validated['latitude'],
                'lng' => $validated['longitude'],
            ],
        ]);
    }

    /**
     * Enrich product data with scraped information
     */
    public function enrichProduct(Request $request)
    {
        $validated = $request->validate([
            'sku' => 'required|string',
        ]);

        $product = Product::where('sku', $validated['sku'])->firstOrFail();

        // Trigger web scraping job
        $job = \App\Jobs\EnrichProductJob::dispatch($product);

        return response()->json([
            'success' => true,
            'message' => 'Product enrichment job queued',
            'job_id' => $job->getJobId(),
        ]);
    }

    /**
     * Build Algolia filters from request
     */
    private function buildFilters(array $filters): string
    {
        $filterStrings = [];

        if (isset($filters['category'])) {
            $filterStrings[] = "category:{$filters['category']}";
        }

        if (isset($filters['min_price'])) {
            $filterStrings[] = "avg_price >= {$filters['min_price']}";
        }

        if (isset($filters['max_price'])) {
            $filterStrings[] = "avg_price <= {$filters['max_price']}";
        }

        if (isset($filters['condition'])) {
            $filterStrings[] = "condition:{$filters['condition']}";
        }

        if (isset($filters['location'])) {
            $filterStrings[] = "location:{$filters['location']}";
        }

        return implode(' AND ', $filterStrings);
    }

    /**
     * Convert location string to coordinates
     */
    private function getCoordinates(string $location): ?string
    {
        $coordinates = [
            'Melbourne, VIC' => '-37.8136,144.9631',
            'Sydney, NSW' => '-33.8688,151.2093',
            'Brisbane, QLD' => '-27.4698,153.0251',
            'Perth, WA' => '-31.9505,115.8605',
            'Adelaide, SA' => '-34.9285,138.6007',
        ];

        return $coordinates[$location] ?? null;
    }
}
