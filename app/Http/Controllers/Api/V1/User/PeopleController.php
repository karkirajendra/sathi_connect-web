<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\PeopleSearchRequest;
use App\Http\Resources\User\PublicProfileResource;
use App\Services\Social\PeopleDiscoveryService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class PeopleController extends Controller
{
    public function __construct(private readonly PeopleDiscoveryService $people) {}

    public function index(PeopleSearchRequest $request): AnonymousResourceCollection
    {
        $page = $this->people->search($request->user(), $request->toDto());

        return PublicProfileResource::collectionWithConnections($page, $this->people->connectionStates($request->user(), $page->items()));
    }

    public function show(Request $request, int $user): PublicProfileResource
    {
        $person = $this->people->show($request->user(), $user);
        $resource = new PublicProfileResource($person);
        $resource->connection = $this->people->connectionStates($request->user(), [$person])[$person->id] ?? null;

        return $resource;
    }
}
