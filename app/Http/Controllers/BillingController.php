<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\CreditTransactionType;
use App\Http\Requests\PurchaseCreditsRequest;
use App\Models\CreditTransaction;
use App\Models\User;
use App\Services\Credit\CreditLedger;
use App\Support\Usd;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BillingController extends Controller
{
    public function __construct(private readonly CreditLedger $ledger)
    {
        //
    }

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $transactions = $user->creditTransactions()
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (CreditTransaction $transaction): array => [
                'id' => $transaction->id,
                'type' => $transaction->type->value,
                'type_label' => $this->label($transaction->type),
                'amount' => $transaction->amount_usd,
                'amount_display' => $transaction->amount()->format(),
                'balance_after' => $transaction->balance_after_usd,
                'balance_after_display' => $transaction->balanceAfter()->format(),
                'note' => $transaction->note,
                'created_at' => $transaction->created_at?->toIso8601String(),
                'generation_id' => $transaction->generation_id,
            ]);

        return Inertia::render('Billing', [
            'balance' => [
                'available' => $user->availableBalance()->decimal(),
                'available_display' => $user->availableBalance()->format(2),
            ],
            'transactions' => $transactions,
        ]);
    }

    public function purchase(PurchaseCreditsRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $amount = Usd::fromDecimal((string) $request->validated('amount'));

        $this->ledger->purchase($user, $amount, 'Demo credit purchase');

        return back()->with('toast', [
            'type' => 'success',
            'message' => sprintf('%s added to your balance.', $amount->format(2)),
        ]);
    }

    private function label(CreditTransactionType $type): string
    {
        return match ($type) {
            CreditTransactionType::Purchase => 'Purchase',
            CreditTransactionType::Hold => 'Reserved for generation',
            CreditTransactionType::HoldRelease => 'Reservation released',
            CreditTransactionType::Charge => 'Generation charge',
            CreditTransactionType::Refund => 'Refund',
            CreditTransactionType::Adjustment => 'Adjustment',
        };
    }
}
