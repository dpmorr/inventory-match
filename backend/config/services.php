<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    */

    // AWS Configuration
    'aws' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
        's3' => [
            'data_lake_bucket' => env('AWS_S3_DATA_LAKE_BUCKET', 'inventory-data-lake-production'),
            'delta_lake_bucket' => env('AWS_S3_DELTA_LAKE_BUCKET', 'inventory-delta-lake-production'),
            'ml_models_bucket' => env('AWS_S3_ML_MODELS_BUCKET', 'inventory-ml-models-production'),
        ],
        'glue' => [
            'database' => env('AWS_GLUE_DATABASE', 'inventory_data_lake'),
            'crawler' => env('AWS_GLUE_CRAWLER', 'inventory-data-crawler'),
        ],
        'lambda' => [
            'data_ingestion' => env('AWS_LAMBDA_DATA_INGESTION', 'inventory-data-ingestion-production'),
            'ml_training' => env('AWS_LAMBDA_ML_TRAINING', 'inventory-ml-training-production'),
        ],
        'cognito' => [
            'user_pool_id' => env('AWS_COGNITO_USER_POOL_ID'),
            'client_id' => env('AWS_COGNITO_CLIENT_ID'),
            'client_secret' => env('AWS_COGNITO_CLIENT_SECRET'),
            'region' => env('AWS_COGNITO_REGION', 'us-east-1'),
        ],
    ],

    // Algolia Search & Embeddings
    'algolia' => [
        'app_id' => env('ALGOLIA_APP_ID'),
        'secret' => env('ALGOLIA_SECRET'),
        'indexes' => [
            'products' => env('ALGOLIA_INDEX_PRODUCTS', 'inventory_products'),
            'traders' => env('ALGOLIA_INDEX_TRADERS', 'inventory_traders'),
        ],
        'semantic_search_enabled' => env('ALGOLIA_SEMANTIC_SEARCH', true),
    ],

    // Stripe Payment Processing (PCI Compliant)
    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'currency' => env('STRIPE_CURRENCY', 'aud'),
        'platform_fee_percent' => env('PLATFORM_FEE_PERCENT', 2.5),
    ],

    // NPP (New Payments Platform) - Australian instant payments
    'npp' => [
        'api_url' => env('NPP_API_URL'),
        'api_key' => env('NPP_API_KEY'),
        'institution_id' => env('NPP_INSTITUTION_ID'),
    ],

    // Credit Gateway
    'credit_gateway' => [
        'api_url' => env('CREDIT_GATEWAY_API_URL'),
        'merchant_id' => env('CREDIT_GATEWAY_MERCHANT_ID'),
        'api_key' => env('CREDIT_GATEWAY_API_KEY'),
    ],

    // Datadog Monitoring
    'datadog' => [
        'api_key' => env('DATADOG_API_KEY'),
        'app_key' => env('DATADOG_APP_KEY'),
        'site' => env('DATADOG_SITE', 'datadoghq.com'),
        'apm_enabled' => env('DATADOG_APM_ENABLED', true),
        'log_level' => env('DATADOG_LOG_LEVEL', 'info'),
    ],

    // Google Analytics
    'google_analytics' => [
        'tracking_id' => env('GA_TRACKING_ID'),
        'measurement_id' => env('GA_MEASUREMENT_ID'),
    ],

    // Jira Integration (Project Management)
    'jira' => [
        'host' => env('JIRA_HOST'),
        'email' => env('JIRA_EMAIL'),
        'api_token' => env('JIRA_API_TOKEN'),
        'project_key' => env('JIRA_PROJECT_KEY', 'INV'),
    ],

    // ML Model Configuration
    'ml' => [
        'svd_components' => env('ML_SVD_COMPONENTS', 50),
        'training_schedule' => env('ML_TRAINING_SCHEDULE', 'daily'),
        'min_confidence_score' => env('ML_MIN_CONFIDENCE', 0.70),
        'model_path' => env('ML_MODEL_PATH', '/models/svd-latest.model'),
    ],

    // Settlement Configuration
    'settlement' => [
        'target_hours' => env('SETTLEMENT_TARGET_HOURS', 24),
        'auto_release_threshold' => env('AUTO_RELEASE_THRESHOLD', 50000),
        'human_review_required_above' => env('HUMAN_REVIEW_THRESHOLD', 50000),
    ],

];
