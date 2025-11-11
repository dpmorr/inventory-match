<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Database schema for 100K+ SKUs across 50+ systems
     */
    public function up(): void
    {
        // Traders table
        Schema::create('traders', function (Blueprint $table) {
            $table->id();
            $table->string('trader_id')->unique();
            $table->string('trader_name');
            $table->string('email')->unique();
            $table->string('location');
            $table->string('state');
            $table->enum('status', ['active', 'inactive', 'suspended'])->default('active');
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('trader_id');
            $table->index('location');
        });

        // Products catalog (60K+ SKUs)
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('sku')->unique();
            $table->string('product_name');
            $table->text('description');
            $table->string('category');
            $table->string('subcategory')->nullable();
            $table->string('unit_of_measure')->default('units');
            $table->enum('condition', ['new', 'refurbished', 'used'])->default('new');
            $table->string('quality_grade')->default('A');
            $table->json('specifications')->nullable();
            $table->json('algolia_embeddings')->nullable(); // For semantic search
            $table->decimal('avg_price', 10, 2)->nullable();
            $table->integer('popularity_score')->default(0);
            $table->timestamps();

            $table->index('sku');
            $table->index('category');
            $table->index('popularity_score');
            $table->fullText(['product_name', 'description']);
        });

        // Inventory positions (surplus/shortfall)
        Schema::create('inventory', function (Blueprint $table) {
            $table->id();
            $table->string('trader_id');
            $table->string('sku');
            $table->integer('quantity');
            $table->enum('position', ['surplus', 'shortfall']);
            $table->decimal('unit_price', 10, 2);
            $table->string('location');
            $table->string('warehouse_id')->nullable();
            $table->date('available_from')->nullable();
            $table->date('needed_by')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->foreign('trader_id')->references('trader_id')->on('traders')->onDelete('cascade');
            $table->foreign('sku')->references('sku')->on('products')->onDelete('cascade');

            $table->index(['trader_id', 'sku']);
            $table->index('position');
            $table->index('location');
        });

        // Transactions (for ML training)
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_id')->unique();
            $table->string('trader_id');
            $table->string('sku');
            $table->integer('quantity');
            $table->decimal('unit_price', 10, 2);
            $table->decimal('total_value', 12, 2);
            $table->enum('transaction_type', ['buy', 'sell']);
            $table->timestamp('transaction_date');
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->foreign('trader_id')->references('trader_id')->on('traders');
            $table->foreign('sku')->references('sku')->on('products');

            $table->index('transaction_date');
            $table->index(['trader_id', 'sku']);
        });

        // AI-generated contracts
        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            $table->string('contract_id')->unique();
            $table->string('seller_id');
            $table->string('buyer_id');
            $table->string('sku');
            $table->integer('quantity');
            $table->decimal('unit_price', 10, 2);
            $table->decimal('total_value', 12, 2);
            $table->text('contract_text');
            $table->string('contract_hash');
            $table->string('digital_signature');
            $table->enum('risk_level', ['LOW', 'MEDIUM', 'HIGH']);
            $table->enum('validation_status', ['APPROVED', 'PENDING_REVIEW', 'REQUIRES_HUMAN_REVIEW']);
            $table->json('compliance_checks')->nullable();
            $table->enum('status', ['draft', 'pending_approval', 'approved', 'in_escrow', 'completed', 'cancelled'])->default('pending_approval');
            $table->timestamp('seller_approval')->nullable();
            $table->timestamp('buyer_approval')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('generated_at');
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->foreign('seller_id')->references('trader_id')->on('traders');
            $table->foreign('buyer_id')->references('trader_id')->on('traders');
            $table->foreign('sku')->references('sku')->on('products');

            $table->index('contract_id');
            $table->index('status');
            $table->index('risk_level');
            $table->index(['seller_id', 'buyer_id']);
        });

        // PCI-compliant escrow system
        Schema::create('escrows', function (Blueprint $table) {
            $table->id();
            $table->string('escrow_id')->unique();
            $table->foreignId('contract_id')->constrained('contracts')->onDelete('cascade');
            $table->decimal('amount', 12, 2);
            $table->decimal('platform_fee', 10, 2);
            $table->decimal('net_to_seller', 12, 2);
            $table->enum('payment_method', ['stripe', 'npp', 'credit']);
            $table->enum('status', ['awaiting_payment', 'processing', 'funded', 'released', 'refunded', 'payment_failed', 'requires_action']);
            $table->string('stripe_intent_id')->nullable();
            $table->string('npp_transaction_id')->nullable();
            $table->text('client_secret')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamp('funded_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->string('approved_by')->nullable();
            $table->timestamps();

            $table->index('escrow_id');
            $table->index('status');
            $table->index('payment_method');
        });

        // Data integration tracking (50+ systems)
        Schema::create('data_sources', function (Blueprint $table) {
            $table->id();
            $table->string('system_id')->unique();
            $table->string('system_name');
            $table->string('system_type'); // ERP, WMS, Legacy, etc.
            $table->string('connection_type'); // API, SFTP, Database, etc.
            $table->enum('status', ['active', 'inactive', 'error'])->default('active');
            $table->timestamp('last_sync_at')->nullable();
            $table->integer('total_skus')->default(0);
            $table->json('sync_config')->nullable();
            $table->json('error_log')->nullable();
            $table->timestamps();

            $table->index('system_id');
            $table->index('status');
        });

        // ML recommendation matches
        Schema::create('ml_matches', function (Blueprint $table) {
            $table->id();
            $table->string('match_id')->unique();
            $table->string('sku');
            $table->string('shortfall_trader');
            $table->string('surplus_trader');
            $table->integer('quantity');
            $table->decimal('confidence_score', 5, 4); // 0.0000 to 1.0000
            $table->decimal('demand_prediction', 8, 2);
            $table->decimal('supply_prediction', 8, 2);
            $table->enum('status', ['pending', 'accepted', 'rejected', 'expired'])->default('pending');
            $table->timestamp('generated_at');
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->index('match_id');
            $table->index('sku');
            $table->index(['shortfall_trader', 'surplus_trader']);
            $table->index('confidence_score');
        });

        // Web scraping jobs for catalog enrichment
        Schema::create('scraping_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('job_id')->unique();
            $table->string('source_url');
            $table->string('sku')->nullable();
            $table->enum('status', ['pending', 'running', 'completed', 'failed']);
            $table->json('scraped_data')->nullable();
            $table->json('enrichment_data')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index('job_id');
            $table->index('status');
        });

        // Analytics & performance tracking
        Schema::create('analytics_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_type'); // contract_generated, payment_released, match_accepted
            $table->string('trader_id')->nullable();
            $table->string('contract_id')->nullable();
            $table->json('event_data');
            $table->timestamp('event_timestamp');
            $table->timestamps();

            $table->index('event_type');
            $table->index('event_timestamp');
            $table->index('trader_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('analytics_events');
        Schema::dropIfExists('scraping_jobs');
        Schema::dropIfExists('ml_matches');
        Schema::dropIfExists('data_sources');
        Schema::dropIfExists('escrows');
        Schema::dropIfExists('contracts');
        Schema::dropIfExists('transactions');
        Schema::dropIfExists('inventory');
        Schema::dropIfExists('products');
        Schema::dropIfExists('traders');
    }
};
