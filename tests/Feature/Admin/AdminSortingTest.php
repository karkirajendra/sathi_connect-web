<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Rbac\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithPortals;
use Tests\TestCase;

/** Admin lists accept only allow-listed `sort` columns (owner request 2026-12-03: proper pagination + sorting). */
final class AdminSortingTest extends TestCase
{
    use InteractsWithPortals, RefreshDatabase;

    public function test_lists_sort_by_allow_listed_columns_only(): void
    {
        $this->member('zed@example.test', 'beginner', ['username' => 'zed']);
        $this->member('amy@example.test', 'beginner', ['username' => 'amy']);
        [$admin, $secret] = $this->staff('root@example.test', Role::SUPER_ADMIN);
        $this->loginAdmin($admin, $secret);

        $asc = array_column($this->getJson($this->adminUrl('api/v1/admin/users?sort=username&direction=asc'))->assertOk()->json('data'), 'username');
        $this->assertSame(['amy', 'zed'], $asc);
        $desc = array_column($this->getJson($this->adminUrl('api/v1/admin/users?sort=username&direction=desc'))->assertOk()->json('data'), 'username');
        $this->assertSame(['zed', 'amy'], $desc);

        foreach (['users', 'activities', 'rides', 'reports', 'reviews', 'moderation-actions', 'audit-logs', 'admins', 'catalog/locations'] as $list) {
            $this->getJson($this->adminUrl("api/v1/admin/{$list}?sort=password_hash"))->assertUnprocessable()->assertJsonValidationErrors('sort');
            $this->getJson($this->adminUrl("api/v1/admin/{$list}?direction=sideways"))->assertUnprocessable()->assertJsonValidationErrors('direction');
        }
        $this->getJson($this->adminUrl('api/v1/admin/audit-logs?sort=occurred_at&direction=asc&from='.now('Asia/Kathmandu')->toDateString().'&to='.now('Asia/Kathmandu')->toDateString()))
            ->assertOk();
    }
}
