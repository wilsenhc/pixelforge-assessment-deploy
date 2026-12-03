<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GenerateController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('Generate', [
            'balance' => [
                'available' => $user->availableBalance()->decimal(),
                'available_display' => $user->availableBalance()->format(2),
            ],
            'sizes' => config('pixelforge.sizes'),
            'qualities' => config('pixelforge.qualities'),
            'defaults' => ['size' => '1024x1024', 'quality' => 'medium'],
            'maxReferenceImages' => (int) config('pixelforge.tokens.max_reference_images'),
        ]);
    }
}
