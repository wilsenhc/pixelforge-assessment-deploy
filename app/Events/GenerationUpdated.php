<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Generation;
use App\Services\Generations\GenerationPresenter;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class GenerationUpdated implements ShouldBroadcast
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(public readonly Generation $generation)
    {
        //
    }

    #[\Override]
    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('user.'.$this->generation->user_id);
    }

    public function broadcastAs(): string
    {
        return 'generation.updated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return app(GenerationPresenter::class)->present($this->generation);
    }
}
