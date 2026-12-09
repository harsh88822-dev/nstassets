<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UserController extends Controller
{
    public function __construct(private readonly UserService $users) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', User::class);

        $sort = in_array($request->input('sort'), ['name', 'email', 'created_at'], true)
            ? $request->string('sort')->toString()
            : 'name';
        $direction = $request->input('direction') === 'desc' ? 'desc' : 'asc';
        $perPage = min(100, max(1, $request->integer('per_page', 15)));

        $users = User::query()
            ->with(['roles.permissions'])
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->string('search')->toString();
                $query->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->orderBy($sort, $direction)
            ->paginate($perPage);

        return UserResource::collection($users);
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $user = $this->users->create($request->validated(), $actor);
        $user->load(['roles', 'locations', 'projects']);

        return (new UserResource($user))
            ->response()
            ->setStatusCode(201);
    }

    public function show(User $user): UserResource
    {
        $this->authorize('view', $user);
        $user->load(['roles', 'locations', 'projects']);

        return new UserResource($user);
    }

    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        /** @var User $actor */
        $actor = $request->user();
        $user = $this->users->update($user, $request->validated(), $actor);
        $user->load(['roles', 'locations', 'projects']);

        return new UserResource($user);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $this->authorize('delete', $user);

        /** @var User $actor */
        $actor = $request->user();
        $this->users->delete($user, $actor);

        return response()->json(['message' => 'User deleted.']);
    }
}
