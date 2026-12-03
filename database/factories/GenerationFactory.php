<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use App\Services\Pricing\PricingCalculator;
use App\Services\Pricing\Rates;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Generation>
 */
class GenerationFactory extends Factory
{
    protected $model = Generation::class;

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    public function definition(): array
    {
        $prompt = fake()->sentence();
        $size = '1024x1024';
        $quality = 'medium';

        $quote = PricingCalculator::fromConfig()->quote($prompt, $size, $quality);

        return [
            'user_id' => User::factory(),
            'prompt' => $prompt,
            'size' => $size,
            'quality' => $quality,
            'reference_images' => [],
            'status' => GenerationStatus::Waiting,
            'quote_min_cost_usd' => $quote->costMin->decimal(),
            'quote_cost_usd' => $quote->costEstimate->decimal(),
            'quote_max_cost_usd' => $quote->costMax->decimal(),
            'quote_min_price_usd' => $quote->priceMin->decimal(),
            'quote_price_usd' => $quote->priceEstimate->decimal(),
            'quote_max_price_usd' => $quote->priceMax->decimal(),
            'held_usd' => $quote->priceMax->decimal(),
            'submit_attempts' => 0,
        ];
    }

    public function forUser(User $user): static
    {
        return $this->state(fn (): array => ['user_id' => $user->id]);
    }

    public function queued(): static
    {
        return $this->state(fn (): array => [
            'status' => GenerationStatus::Queued,
            'provider_id' => 'gen_'.Str::random(24),
            'submitted_at' => now(),
        ]);
    }

    public function processing(): static
    {
        return $this->state(fn (): array => [
            'status' => GenerationStatus::Processing,
            'provider_id' => 'gen_'.Str::random(24),
            'submitted_at' => now()->subSeconds(45),
            'started_at' => now()->subSeconds(30),
        ]);
    }

    public function succeeded(): static
    {
        return $this->state(function (): array {
            $rates = Rates::fallback();

            $usage = [
                'input_text_tokens' => 250,
                'input_image_tokens' => 0,
                'output_tokens' => 1100,
                'reasoning_tokens' => 1100,
                'total_tokens' => 2450,
            ];

            $cost = $rates->costFor($usage);
            $price = $cost->withMarkup((int) config('pixelforge.markup_basis_points'));

            return [
                'status' => GenerationStatus::Succeeded,
                'provider_id' => 'gen_'.Str::random(24),
                'usage' => $usage,
                'rates' => $rates->toArray(),
                'provider_cost_usd' => $cost->decimal(),
                'price_usd' => $price->decimal(),
                'submitted_at' => now()->subMinute(),
                'started_at' => now()->subSeconds(50),
                'completed_at' => now(),
                'charged_at' => now(),
                'image_url' => 'https://images.pixelforge.test/'.Str::random(12).'.png',
                'image_url_expires_at' => now()->addDay(),
            ];
        });
    }

    public function failed(): static
    {
        return $this->state(fn (): array => [
            'status' => GenerationStatus::Failed,
            'provider_id' => 'gen_'.Str::random(24),
            'error_code' => 'generation_failed',
            'error_message' => 'The model could not produce an image for this prompt.',
            'submitted_at' => now()->subMinute(),
            'completed_at' => now(),
        ]);
    }
}
