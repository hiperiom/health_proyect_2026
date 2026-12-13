<?php

namespace App\Http\Controllers\Sidebar;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sidebar\UpdateSidebarVisibilityRequest;
use App\Models\User;
use App\Services\Sidebar\SidebarVisibilityService;
use Illuminate\Http\RedirectResponse;

class SidebarVisibilityController extends Controller
{
    public function __construct(
        protected SidebarVisibilityService $service,
    ) {}

    public function update(UpdateSidebarVisibilityRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array<int, mixed> $hiddenItems */
        $hiddenItems = $request->validated('hidden_items');

        $this->service->syncHiddenKeys($hiddenItems, $user);

        return back(fallback: route('dashboard'));
    }
}
