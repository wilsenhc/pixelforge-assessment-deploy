<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Generations\SubmitFailureHandler;
use App\Actions\Generations\SubmitGeneration;
use App\Enums\GenerationStatus;
use App\Exceptions\InsufficientCreditsException;
use App\Http\Requests\StoreGenerationRequest;
use App\Jobs\SubmitGenerationJob;
use App\Models\Generation;
use App\Models\User;
use App\Services\Credit\CreditLedger;
use App\Services\Pixelforge\Exceptions\PixelforgeException;
use App\Services\Pricing\PricingService;
use App\Services\Pricing\Quote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GenerationController extends Controller
{
    public function __construct(
        private readonly PricingService $pricing,
        private readonly CreditLedger $ledger,
        private readonly SubmitGeneration $submit,
        private readonly SubmitFailureHandler $failures,
    ) {
        //
    }

    public function store(StoreGenerationRequest $request): RedirectResponse
    {
        $data = $request->validated();

        /** @var User $user */
        $user = $request->user();

        $quote = $this->pricing->calculator()->quote(
            prompt: $data['prompt'],
            size: $data['size'],
            quality: $data['quality'],
            referenceImages: array_values($data['reference_images'] ?? []),
        );

        try {
            $generation = $this->createWithHold(
                $user,
                $data['prompt'],
                $data['size'],
                $data['quality'],
                array_values($data['reference_images'] ?? []),
                $quote,
                attempt: 1,
                retryOf: null,
            );
        } catch (InsufficientCreditsException $exception) {
            return back()
                ->withInput()
                ->withErrors([
                    'prompt' => __('You need up to :amount for this generation, but your balance is :balance.', [
                        'amount' => $quote->priceMax->format(),
                        'balance' => $exception->balance->format(),
                    ]),
                ]);
        }

        $outcome = $this->submitOrQueue($generation);

        return to_route('generations.index')
            ->with('toast', $this->toastFor($outcome));
    }

    public function retry(Request $request, Generation $generation): RedirectResponse
    {
        abort_unless($generation->user_id === $request->user()->id, 403);
        abort_unless($generation->status === GenerationStatus::Failed, 422);

        /** @var User $user */
        $user = $request->user();

        $quote = $this->pricing->calculator()->quote(
            prompt: $generation->prompt,
            size: $generation->size,
            quality: $generation->quality,
            referenceImages: $generation->reference_images,
        );

        try {
            $retry = $this->createWithHold(
                $user,
                $generation->prompt,
                $generation->size,
                $generation->quality,
                $generation->reference_images,
                $quote,
                attempt: $generation->attempt + 1,
                retryOf: $generation->id,
            );
        } catch (InsufficientCreditsException $exception) {
            return back()->withErrors([
                'prompt' => __('You need up to :amount to retry this generation, but your balance is :balance.', [
                    'amount' => $quote->priceMax->format(),
                    'balance' => $exception->balance->format(),
                ]),
            ]);
        }

        $outcome = $this->submitOrQueue($retry);

        return to_route('generations.index')
            ->with('toast', $this->toastFor($outcome));
    }

    /**
     * @param  array<int, string>  $referenceImages
     */
    private function createWithHold(
        User $user,
        string $prompt,
        string $size,
        string $quality,
        array $referenceImages,
        Quote $quote,
        int $attempt,
        ?string $retryOf,
    ): Generation {
        return DB::transaction(function () use ($user, $prompt, $size, $quality, $referenceImages, $quote, $attempt, $retryOf): Generation {
            $generation = Generation::create([
                'user_id' => $user->id,
                'retry_of' => $retryOf,
                'attempt' => $attempt,
                'prompt' => $prompt,
                'size' => $size,
                'quality' => $quality,
                'reference_images' => $referenceImages,
                'status' => GenerationStatus::Waiting,
                'quote_min_cost_usd' => $quote->costMin->decimal(),
                'quote_cost_usd' => $quote->costEstimate->decimal(),
                'quote_max_cost_usd' => $quote->costMax->decimal(),
                'quote_min_price_usd' => $quote->priceMin->decimal(),
                'quote_price_usd' => $quote->priceEstimate->decimal(),
                'quote_max_price_usd' => $quote->priceMax->decimal(),
                'held_usd' => $quote->priceMax->decimal(),
            ]);

            $this->ledger->hold($user, $generation);

            return $generation;
        });
    }

    /**
     * @return 'submitted'|'queued'|'failed'
     */
    private function submitOrQueue(Generation $generation): string
    {
        try {
            if ($this->submit->handle($generation)) {
                return 'submitted';
            }
        } catch (PixelforgeException $exception) {
            $delay = $this->failures->handle($generation, $exception, attempt: 1);

            if ($delay === null) {
                return 'failed';
            }

            SubmitGenerationJob::dispatch($generation->id)->delay(now()->addSeconds($delay));

            return 'queued';
        }

        SubmitGenerationJob::dispatch($generation->id)->delay(now()->addSeconds(15));

        return 'queued';
    }

    /**
     * @return array{type: string, message: string}
     */
    private function toastFor(string $outcome): array
    {
        return match ($outcome) {
            'failed' => [
                'type' => 'error',
                'message' => 'The generation failed and nothing was charged. See the reason in your history.',
            ],
            'queued' => [
                'type' => 'info',
                'message' => 'Queued. It will start as soon as a generation slot is free.',
            ],
            default => [
                'type' => 'success',
                'message' => 'Generation queued.',
            ],
        };
    }
}
