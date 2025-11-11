<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Escrow;
use App\Models\Contract;
use App\Services\StripeService;
use App\Services\NPPService;
use App\Services\CreditGatewayService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * PCI-Compliant Escrow Payment System
 * Integrates: Stripe, NPP, Credit Gateways
 * With webhook automation and human-in-the-loop approvals
 */
class EscrowController extends Controller
{
    protected $stripe;
    protected $npp;
    protected $creditGateway;

    public function __construct(
        StripeService $stripe,
        NPPService $npp,
        CreditGatewayService $creditGateway
    ) {
        $this->stripe = $stripe;
        $this->npp = $npp;
        $this->creditGateway = $creditGateway;
    }

    /**
     * Create escrow account for contract
     */
    public function createEscrow(Request $request)
    {
        $validated = $request->validate([
            'contract_id' => 'required|exists:contracts,id',
            'payment_method' => 'required|in:stripe,npp,credit',
        ]);

        $contract = Contract::findOrFail($validated['contract_id']);

        // Create escrow account
        $escrow = Escrow::create([
            'escrow_id' => 'ESC-' . strtoupper(uniqid()),
            'contract_id' => $contract->id,
            'amount' => $contract->total_value,
            'platform_fee' => $contract->total_value * 0.025, // 2.5%
            'net_to_seller' => $contract->total_value * 0.975,
            'payment_method' => $validated['payment_method'],
            'status' => 'awaiting_payment',
            'created_at' => now(),
        ]);

        Log::channel('datadog')->info('Escrow created', [
            'escrow_id' => $escrow->escrow_id,
            'amount' => $escrow->amount,
            'payment_method' => $validated['payment_method'],
        ]);

        return response()->json([
            'success' => true,
            'escrow' => $escrow,
        ], 201);
    }

    /**
     * Create Stripe payment intent
     */
    public function createStripeIntent(Request $request)
    {
        $validated = $request->validate([
            'escrow_id' => 'required|exists:escrows,escrow_id',
        ]);

        $escrow = Escrow::where('escrow_id', $validated['escrow_id'])->firstOrFail();

        $intent = $this->stripe->createPaymentIntent(
            $escrow->amount * 100, // Convert to cents
            'aud',
            [
                'escrow_id' => $escrow->escrow_id,
                'contract_id' => $escrow->contract->contract_id,
            ]
        );

        $escrow->update([
            'stripe_intent_id' => $intent->id,
            'client_secret' => $intent->client_secret,
        ]);

        return response()->json([
            'client_secret' => $intent->client_secret,
            'intent_id' => $intent->id,
        ]);
    }

    /**
     * Stripe webhook handler
     * Webhook automation for payment status updates
     */
    public function stripeWebhook(Request $request)
    {
        $payload = $request->getContent();
        $signature = $request->header('Stripe-Signature');

        try {
            $event = $this->stripe->constructWebhookEvent(
                $payload,
                $signature,
                config('services.stripe.webhook_secret')
            );

            switch ($event->type) {
                case 'payment_intent.succeeded':
                    $this->handlePaymentSuccess($event->data->object);
                    break;

                case 'payment_intent.payment_failed':
                    $this->handlePaymentFailure($event->data->object);
                    break;

                case 'payment_intent.requires_action':
                    $this->handleRequiresAction($event->data->object);
                    break;
            }

            return response()->json(['status' => 'success']);

        } catch (\Exception $e) {
            Log::error('Stripe webhook failed', ['error' => $e->getMessage()]);
            return response()->json(['error' => 'Webhook handling failed'], 400);
        }
    }

    /**
     * Initiate NPP (New Payments Platform) payment
     */
    public function initiateNPP(Request $request)
    {
        $validated = $request->validate([
            'escrow_id' => 'required|exists:escrows,escrow_id',
            'payer_account_bsb' => 'required|string',
            'payer_account_number' => 'required|string',
        ]);

        $escrow = Escrow::where('escrow_id', $validated['escrow_id'])->firstOrFail();

        $nppTransaction = $this->npp->initiatePayment([
            'amount' => $escrow->amount,
            'payer_bsb' => $validated['payer_account_bsb'],
            'payer_account' => $validated['payer_account_number'],
            'reference' => $escrow->escrow_id,
        ]);

        $escrow->update([
            'npp_transaction_id' => $nppTransaction['transaction_id'],
            'status' => 'processing',
        ]);

        return response()->json([
            'success' => true,
            'transaction_id' => $nppTransaction['transaction_id'],
        ]);
    }

    /**
     * Fund escrow account
     */
    public function fundEscrow(Request $request, $id)
    {
        $escrow = Escrow::where('escrow_id', $id)->firstOrFail();

        // Update escrow status
        $escrow->update([
            'status' => 'funded',
            'funded_at' => now(),
        ]);

        // Update contract status
        $escrow->contract->update([
            'status' => 'in_escrow',
        ]);

        Log::channel('datadog')->info('Escrow funded', [
            'escrow_id' => $escrow->escrow_id,
            'amount' => $escrow->amount,
        ]);

        return response()->json([
            'success' => true,
            'escrow' => $escrow,
        ]);
    }

    /**
     * Release payment to seller
     * Human-in-the-loop approval for high-value transactions
     */
    public function releasePayment(Request $request, $id)
    {
        $escrow = Escrow::where('escrow_id', $id)->firstOrFail();

        // Check if requires manual approval
        if ($escrow->amount > 50000 && !$request->input('human_approved')) {
            return response()->json([
                'success' => false,
                'error' => 'High-value transaction requires human approval',
                'requires_approval' => true,
            ], 403);
        }

        DB::transaction(function () use ($escrow, $request) {
            // Release funds
            $escrow->update([
                'status' => 'released',
                'released_at' => now(),
                'approved_by' => $request->user()->id ?? 'system',
            ]);

            // Update contract
            $escrow->contract->update([
                'status' => 'completed',
                'completed_at' => now(),
            ]);

            // Calculate settlement time
            $settlementTime = $escrow->contract->created_at->diffInHours(now());

            // Log metrics
            Log::channel('datadog')->info('Payment released', [
                'escrow_id' => $escrow->escrow_id,
                'amount' => $escrow->net_to_seller,
                'settlement_time_hours' => $settlementTime,
            ]);
        });

        return response()->json([
            'success' => true,
            'escrow' => $escrow,
            'settlement_time' => $escrow->contract->created_at->diffForHumans($escrow->released_at),
        ]);
    }

    /**
     * Get escrow status
     */
    public function getStatus($id)
    {
        $escrow = Escrow::where('escrow_id', $id)
            ->with('contract')
            ->firstOrFail();

        return response()->json($escrow);
    }

    /**
     * Get trader balance
     */
    public function getTraderBalance($traderId)
    {
        $awaitingPayment = Escrow::whereHas('contract', function ($q) use ($traderId) {
            $q->where('buyer_id', $traderId);
        })->where('status', 'awaiting_payment')->sum('amount');

        $inEscrow = Escrow::whereHas('contract', function ($q) use ($traderId) {
            $q->where('buyer_id', $traderId)->orWhere('seller_id', $traderId);
        })->where('status', 'funded')->sum('amount');

        $releasedToday = Escrow::whereHas('contract', function ($q) use ($traderId) {
            $q->where('seller_id', $traderId);
        })
        ->where('status', 'released')
        ->whereDate('released_at', today())
        ->sum('net_to_seller');

        return response()->json([
            'trader_id' => $traderId,
            'awaiting_payment' => $awaitingPayment,
            'in_escrow' => $inEscrow,
            'released_today' => $releasedToday,
        ]);
    }

    /**
     * Handle successful payment
     */
    private function handlePaymentSuccess($paymentIntent)
    {
        $escrow = Escrow::where('stripe_intent_id', $paymentIntent->id)->first();

        if ($escrow) {
            $escrow->update([
                'status' => 'funded',
                'funded_at' => now(),
            ]);
        }
    }

    /**
     * Handle payment failure
     */
    private function handlePaymentFailure($paymentIntent)
    {
        $escrow = Escrow::where('stripe_intent_id', $paymentIntent->id)->first();

        if ($escrow) {
            $escrow->update([
                'status' => 'payment_failed',
                'failure_reason' => $paymentIntent->last_payment_error->message ?? 'Unknown',
            ]);
        }
    }

    /**
     * Handle requires action (3D Secure, etc.)
     */
    private function handleRequiresAction($paymentIntent)
    {
        $escrow = Escrow::where('stripe_intent_id', $paymentIntent->id)->first();

        if ($escrow) {
            $escrow->update([
                'status' => 'requires_action',
            ]);
        }
    }
}
