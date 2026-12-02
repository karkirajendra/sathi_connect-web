<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Chat;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ChatPageController extends Controller
{
    public function __invoke(Request $request): Response
    {
        return Inertia::render('chat/Index', [
            'currentUser' => [
                'id' => (int) $request->user()->getKey(),
                'displayName' => (string) $request->user()->first_name,
            ],
        ]);
    }
}
