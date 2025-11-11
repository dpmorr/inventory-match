<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Contract;
use App\Models\Trade;
use App\Services\AIContractGenerator;
use App\Services\RiskAssessmentService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

class ContractController extends Controller
{
    protected $contractGenerator;
    protected $riskAssessment;

    public function __construct(
        AIContractGenerator $contractGenerator,
        RiskAssessmentService $riskAssessment
    ) {
        $this->contractGenerator = $contractGenerator;
        $this->riskAssessment = $riskAssessment;
    }

    /**
     * Generate AI-powered trade contract
     * Settlement time: 3 days -> 24 hours
     */
    public function generateContract(Request $request)
    {
        $validated = $request->validate([
            'seller_id' => 'required|string',
            'buyer_id' => 'required|string',
            'sku' => 'required|string',
            'quantity' => 'required|integer|min:1',
            'unit_price' => 'required|numeric|min:0',
            'product_description' => 'required|string',
            'seller_location' => 'required|string',
            'buyer_location' => 'required|string',
        ]);

        // AI Risk Assessment
        $riskLevel = $this->riskAssessment->assess($validated);

        // Generate contract using AI
        $contractData = $this->contractGenerator->generate($validated);

        // Perform automated validation checks
        $validationResults = $this->contractGenerator->validate($contractData);

        // Create contract record
        $contract = Contract::create([
            'contract_id' => $contractData['contract_id'],
            'seller_id' => $validated['seller_id'],
            'buyer_id' => $validated['buyer_id'],
            'sku' => $validated['sku'],
            'quantity' => $validated['quantity'],
            'unit_price' => $validated['unit_price'],
            'total_value' => $validated['quantity'] * $validated['unit_price'],
            'contract_text' => $contractData['contract_text'],
            'contract_hash' => $contractData['contract_hash'],
            'digital_signature' => $contractData['digital_signature'],
            'risk_level' => $riskLevel,
            'validation_status' => $validationResults['status'],
            'compliance_checks' => json_encode($validationResults['checks']),
            'status' => $riskLevel === 'HIGH' ? 'pending_review' : 'pending_approval',
            'generated_at' => now(),
            'expires_at' => now()->addDays(30),
        ]);

        // Log to Datadog
        Log::channel('datadog')->info('Contract generated', [
            'contract_id' => $contract->contract_id,
            'risk_level' => $riskLevel,
            'total_value' => $contract->total_value,
        ]);

        // Queue webhook notification
        if ($riskLevel === 'HIGH') {
            Queue::push(new \App\Jobs\NotifyHumanReview($contract));
        }

        return response()->json([
            'success' => true,
            'contract' => $contract,
            'risk_level' => $riskLevel,
            'validation_results' => $validationResults,
            'requires_review' => $riskLevel === 'HIGH',
            'estimated_settlement' => '18-24 hours',
        ], 201);
    }

    /**
     * Approve contract
     */
    public function approve(Request $request, $id)
    {
        $contract = Contract::findOrFail($id);
        $traderId = $request->user()->trader_id;

        if ($traderId === $contract->seller_id) {
            $contract->seller_approval = now();
        } elseif ($traderId === $contract->buyer_id) {
            $contract->buyer_approval = now();
        } else {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $contract->save();

        // Both parties approved - move to escrow
        if ($contract->seller_approval && $contract->buyer_approval) {
            $contract->status = 'approved';
            $contract->save();

            // Trigger escrow creation
            Queue::push(new \App\Jobs\CreateEscrow($contract));
        }

        return response()->json([
            'success' => true,
            'contract' => $contract,
        ]);
    }

    /**
     * Get contract details
     */
    public function show($id)
    {
        $contract = Contract::with(['seller', 'buyer', 'escrow'])
            ->findOrFail($id);

        return response()->json($contract);
    }

    /**
     * Validate contract with AI
     */
    public function validateContract($id)
    {
        $contract = Contract::findOrFail($id);

        $validationResults = $this->contractGenerator->validate([
            'contract_text' => $contract->contract_text,
            'seller_id' => $contract->seller_id,
            'buyer_id' => $contract->buyer_id,
            'sku' => $contract->sku,
        ]);

        return response()->json($validationResults);
    }

    /**
     * Get contract status and settlement ETA
     */
    public function getStatus($id)
    {
        $contract = Contract::findOrFail($id);

        $settlementEta = $this->calculateSettlementEta($contract);

        return response()->json([
            'contract_id' => $contract->contract_id,
            'status' => $contract->status,
            'settlement_eta' => $settlementEta,
            'seller_approval' => $contract->seller_approval ? true : false,
            'buyer_approval' => $contract->buyer_approval ? true : false,
        ]);
    }

    /**
     * Calculate estimated settlement time (target: <24 hours)
     */
    private function calculateSettlementEta(Contract $contract)
    {
        if (!$contract->seller_approval || !$contract->buyer_approval) {
            return 'Pending approval';
        }

        $hoursElapsed = $contract->approved_at?->diffInHours(now()) ?? 0;
        $remainingHours = max(0, 24 - $hoursElapsed);

        return $remainingHours > 0 ? "{$remainingHours} hours" : 'Ready for settlement';
    }

    /**
     * List contracts
     */
    public function index(Request $request)
    {
        $traderId = $request->user()->trader_id;

        $contracts = Contract::where('seller_id', $traderId)
            ->orWhere('buyer_id', $traderId)
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return response()->json($contracts);
    }
}
