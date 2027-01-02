<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SavedRoute\StoreSavedRouteRequest;
use App\Services\RoutePathFinder;
use App\Services\SavedRouteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SavedRouteController extends Controller
{
    public function __construct(private readonly SavedRouteService $routes) {}

    public function index(Request $request): JsonResponse
    {
        return $this->success([
            'routes' => $this->routes->list($request->user())->map(SavedRouteService::format(...)),
        ], 'Routes retrieved successfully.');
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return $this->answer(fn () => $this->success(SavedRouteService::format($this->routes->find($request->user(), $id)), 'Route retrieved successfully.'));
    }

    public function store(StoreSavedRouteRequest $request): JsonResponse
    {
        return $this->answer(fn () => $this->success(
            SavedRouteService::format($this->routes->create($request->user(), $request->validated())), 'Route saved.', 201,
        ));
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'name' => 'sometimes|required|string|max:100',
            'activity_type' => ['sometimes', 'required', Rule::in(SavedRouteService::ACTIVITY_TYPES)],
        ]);

        return $this->answer(fn () => $this->success(SavedRouteService::format($this->routes->update($request->user(), $id, $data)), 'Route updated.'));
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        return $this->answer(function () use ($request, $id): JsonResponse {
            $this->routes->delete($request->user(), $id);

            return $this->success(null, 'Route deleted.');
        });
    }

    /**
     * The way along roads between two points of a route being drawn.
     */
    public function path(Request $request, RoutePathFinder $finder): JsonResponse
    {
        $data = $request->validate([
            'from' => 'required|array:0,1|size:2',
            'to' => 'required|array:0,1|size:2',
            'from.0' => 'required|numeric|between:-90,90',
            'to.0' => 'required|numeric|between:-90,90',
            'from.1' => 'required|numeric|between:-180,180',
            'to.1' => 'required|numeric|between:-180,180',
            'activity_type' => ['required', Rule::in(SavedRouteService::ACTIVITY_TYPES)],
        ]);
        $numbers = fn (array $p): array => [(float) $p[0], (float) $p[1]];

        return $this->answer(fn () => $this->success(
            ['points' => $finder->between($numbers($data['from']), $numbers($data['to']), $data['activity_type'])],
            'Path found.',
        ));
    }

    private function answer(callable $action): JsonResponse
    {
        try {
            return $action();
        } catch (ApiException $e) {
            return $this->error($e->getMessage(), $e->getStatusCode());
        }
    }
}
