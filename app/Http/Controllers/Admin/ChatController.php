<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AdminPermissionEnum;
use App\Enums\SettingTypeEnum;
use App\Http\Controllers\Controller;
use App\Models\Seller;
use App\Models\User;
use App\Services\SettingService;
use App\Traits\ChecksPermissions;
use App\Types\Api\ApiResponseType;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ChatController extends Controller
{
    use AuthorizesRequests, ChecksPermissions;

    protected SettingService $settingService;

    public function __construct(SettingService $settingService)
    {
        $this->settingService = $settingService;
    }

    /**
     * Chat icon button; opens the front-end chat screen for the row.
     */
    protected function chatButton(int $id, string $name, string $type, ?string $avatar): string
    {
        return '<button type="button" class="btn btn-icon btn-ghost-primary chat-open"'
            . ' data-chat-id="' . $id . '" data-chat-type="' . $type . '"'
            . ' data-chat-name="' . e($name) . '" data-chat-avatar="' . e((string)$avatar) . '" title="Chat">'
            . '<i class="ti ti-message-circle fs-2"></i></button>';
    }

    /**
     * Name cell: circular profile image (or initials) followed by the name.
     */
    protected function nameCell(string $name, ?string $avatar): string
    {
        $initial = mb_strtoupper(mb_substr(trim($name) ?: '?', 0, 1));
        $letter = '<span class="chat-avatar chat-avatar-letter">' . e($initial) . '</span>';
        // If the image fails to load, swap it for the first letter.
        $image = $avatar
            ? '<img src="' . e($avatar) . '" alt="' . e($initial) . '" class="chat-avatar"'
              . ' onerror="this.replaceWith(Object.assign(document.createElement(&quot;span&quot;),{className:&quot;chat-avatar chat-avatar-letter&quot;,textContent:this.alt}))">'
            : $letter;
        return '<div class="d-flex align-items-center gap-2">' . $image . '<span>' . e($name) . '</span></div>';
    }

    protected function isDemoModeEnabled(): bool
    {
        try {
            $resource = $this->settingService->getSettingByVariable(SettingTypeEnum::SYSTEM());
            $settings = $resource ? ($resource->toArray(request())['value'] ?? []) : [];
            return (bool)($settings['demoMode'] ?? false);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Chats inbox: list of all user/seller conversations with the chat pane on the right.
     */
    public function inbox(): View
    {
        return view('admin.chats.index');
    }

    /**
     * List of all app users (customers) for user chat.
     */
    public function users(): View
    {
        if (!$this->hasPermission(AdminPermissionEnum::CUSTOMER_VIEW())) {
            abort(403, trans('labels.permission_denied'));
        }

        $columns = [
            ['data' => 'id', 'name' => 'id', 'title' => __('labels.id')],
            ['data' => 'name', 'name' => 'name', 'title' => __('labels.name')],
            ['data' => 'email', 'name' => 'email', 'title' => __('labels.email')],
            ['data' => 'mobile', 'name' => 'mobile', 'title' => __('labels.mobile')],
            ['data' => 'created_at', 'name' => 'created_at', 'title' => __('labels.created_at')],
            ['data' => 'action', 'name' => 'action', 'title' => __('labels.action'), 'orderable' => false, 'searchable' => false],
        ];

        return view('admin.chat.users', compact('columns'));
    }

    public function usersDatatable(Request $request): JsonResponse
    {
        if (!$this->hasPermission(AdminPermissionEnum::CUSTOMER_VIEW())) {
            return ApiResponseType::sendJsonResponse(false, 'labels.permission_denied', [], 403);
        }

        $draw = $request->get('draw');
        $start = (int)$request->get('start', 0);
        $length = (int)$request->get('length', 10);
        $searchValue = $request->input('search.value', '');

        $orderColumnIndex = $request->input('order.0.column', 0);
        $orderDirection = $request->input('order.0.dir', 'asc');

        $columns = ['id', 'name', 'email', 'mobile', 'created_at'];
        $orderColumn = $columns[$orderColumnIndex] ?? 'id';

        // Same user set as the customers list: users without admin/seller panel access
        $query = User::query()
            ->where(function ($q) {
                $q->whereNull('access_panel')
                    ->orWhere('access_panel', 'web');
            });

        $totalRecords = (clone $query)->count();

        if (!empty($searchValue)) {
            $query->where(function ($q) use ($searchValue) {
                $q->where('name', 'like', "%{$searchValue}%")
                    ->orWhere('email', 'like', "%{$searchValue}%")
                    ->orWhere('mobile', 'like', "%{$searchValue}%");
            });
        }

        $filteredRecords = (clone $query)->count();

        $demo = $this->isDemoModeEnabled();
        $data = $query
            ->orderBy($orderColumn, $orderDirection)
            ->skip($start)
            ->take($length)
            ->get()
            ->map(function (User $user) use ($demo) {
                $email = $user->email ?? '';
                $mobile = $user->mobile ?? '';
                return [
                    'id' => $user->id,
                    'name' => $this->nameCell($user->name ?? '', $user->profile_image),
                    'email' => $demo ? Str::mask($email, '****', 3, 4) : $email,
                    'mobile' => $demo ? Str::mask($mobile, '****', 3, 4) : $mobile,
                    'created_at' => $user->created_at?->format('Y-m-d'),
                    'action' => $this->chatButton($user->id, $user->name ?? '', 'user', $user->profile_image),
                ];
            })
            ->toArray();

        return response()->json([
            'draw' => intval($draw),
            'recordsTotal' => $totalRecords,
            'recordsFiltered' => $filteredRecords,
            'data' => $data,
        ]);
    }

    /**
     * List of all sellers for seller chat.
     */
    public function sellers(): View
    {
        $this->authorize('viewAny', Seller::class);

        $columns = [
            ['data' => 'id', 'name' => 'id', 'title' => __('labels.id')],
            ['data' => 'seller', 'name' => 'seller', 'title' => __('labels.seller')],
            ['data' => 'email', 'name' => 'email', 'title' => __('labels.email')],
            ['data' => 'mobile', 'name' => 'mobile', 'title' => __('labels.mobile')],
            ['data' => 'created_at', 'name' => 'created_at', 'title' => __('labels.created_at')],
            ['data' => 'action', 'name' => 'action', 'title' => __('labels.action'), 'orderable' => false, 'searchable' => false],
        ];

        return view('admin.chat.sellers', compact('columns'));
    }

    public function sellersDatatable(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Seller::class);

        $draw = $request->get('draw');
        $start = (int)$request->get('start', 0);
        $length = (int)$request->get('length', 10);
        $searchValue = $request->input('search.value', '');

        $orderColumnIndex = $request->input('order.0.column', 0);
        $orderDirection = $request->input('order.0.dir', 'asc');

        $columns = ['id', 'seller', 'email', 'mobile', 'created_at'];
        $orderColumn = $columns[$orderColumnIndex] ?? 'id';

        $query = Seller::query()->with('user');
        $totalRecords = Seller::count();

        if (!empty($searchValue)) {
            $query->whereHas('user', function ($uq) use ($searchValue) {
                $uq->where('name', 'like', "%{$searchValue}%")
                    ->orWhere('email', 'like', "%{$searchValue}%")
                    ->orWhere('mobile', 'like', "%{$searchValue}%");
            });
        }

        $filteredRecords = (clone $query)->count();

        if (in_array($orderColumn, ['seller', 'email', 'mobile'], true)) {
            $userColumn = $orderColumn === 'seller' ? 'name' : $orderColumn;
            $query->join('users', 'sellers.user_id', '=', 'users.id')
                ->orderBy("users.{$userColumn}", $orderDirection)
                ->select('sellers.*');
        } else {
            $query->orderBy("sellers.{$orderColumn}", $orderDirection);
        }

        $demo = $this->isDemoModeEnabled();
        $data = $query
            ->skip($start)
            ->take($length)
            ->get()
            ->map(function (Seller $seller) use ($demo) {
                $email = $seller->user->email ?? '';
                $mobile = $seller->user->mobile ?? '';
                return [
                    'id' => $seller->id,
                    'seller' => $this->nameCell($seller->user->name ?? '', $seller->user->profile_image ?? null),
                    'email' => $demo ? Str::mask($email, '****', 3, 4) : $email,
                    'mobile' => $demo ? Str::mask($mobile, '****', 3, 4) : $mobile,
                    'created_at' => $seller->created_at?->format('Y-m-d'),
                    'action' => $this->chatButton($seller->id, $seller->user->name ?? '', 'seller', $seller->user->profile_image ?? null),
                ];
            })
            ->toArray();

        return response()->json([
            'draw' => intval($draw),
            'recordsTotal' => $totalRecords,
            'recordsFiltered' => $filteredRecords,
            'data' => $data,
        ]);
    }
}
