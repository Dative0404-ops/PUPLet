<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateUserRoleRequest;
use App\Http\Resources\AdminUserResource;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UserController extends Controller
{
    public function __construct(private readonly UserService $users)
    {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', User::class);

        return AdminUserResource::collection(
            User::query()->orderBy('name')->orderBy('id')->paginate(20)->withQueryString(),
        );
    }

    public function updateRole(UpdateUserRoleRequest $request, User $user): AdminUserResource
    {
        $this->authorize('updateRole', $user);

        return new AdminUserResource(
            $this->users->changeRole($user, $request->role()),
        );
    }

    public function suspend(User $user): AdminUserResource
    {
        $this->authorize('suspend', $user);

        return new AdminUserResource($this->users->suspend($user));
    }

    public function unsuspend(User $user): AdminUserResource
    {
        $this->authorize('unsuspend', $user);

        return new AdminUserResource($this->users->unsuspend($user));
    }
}
