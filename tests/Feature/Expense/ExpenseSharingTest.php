<?php

declare(strict_types=1);

namespace Tests\Feature\Expense;

use App\Models\Activity\Activity;
use App\Models\Catalog\ActivityCategory;
use App\Models\User\User;
use App\Services\Activity\MembershipService;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithPortals;
use Tests\TestCase;

/** Phase 7B acceptance with the blueprint's Ram/Sita/Hari/Gita example (amounts in paisa). */
final class ExpenseSharingTest extends TestCase
{
    use InteractsWithPortals, RefreshDatabase;

    private Activity $trip;

    /** @var array<string, User> */
    private array $p = [];

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed(CatalogSeeder::class);

        foreach (['ram', 'sita', 'hari', 'gita'] as $name) {
            $this->p[$name] = $this->member("{$name}@example.test");
        }
        $this->trip = Activity::factory()->published()->create([
            'host_user_id' => $this->p['ram']->id, 'capacity' => 6,
            'activity_category_id' => ActivityCategory::query()->where('slug', 'trip-sharing')->value('id'),
        ]);
        $m = app(MembershipService::class);
        foreach (['sita', 'hari', 'gita'] as $name) {
            $m->accept($this->p['ram'], $this->trip, $m->requestToJoin($this->p[$name], $this->trip, null));
        }
    }

    private function url(string $path = ''): string
    {
        return $this->userUrl("api/v1/user/activities/{$this->trip->id}/".ltrim($path, '/'));
    }

    private function pays(string $who, int $amount): void
    {
        $this->loginAs($this->p[$who]);
        $this->postJson($this->url('expenses'), [
            'title' => "Paid by {$who}", 'amount_minor' => $amount, 'paid_by_user_id' => $this->p[$who]->id,
            'participant_ids' => collect($this->p)->pluck('id')->all(), 'consent_confirmed' => true,
        ])->assertCreated();
    }

    public function test_blueprint_example_balances_and_greedy_suggestions(): void
    {
        $this->pays('ram', 200_000);
        $this->pays('sita', 100_000);
        $this->pays('hari', 50_000);
        $this->pays('gita', 50_000);

        $ledger = $this->getJson($this->url('expenses'))->assertOk()->json('data');
        $balances = collect($ledger['balances'])->pluck('balance_minor', 'user_id');
        $this->assertSame(0, $balances->sum(), 'balances always sum to zero');
        $this->assertSame([100_000, 0, -50_000, -50_000], [
            $balances[$this->p['ram']->id], $balances[$this->p['sita']->id], $balances[$this->p['hari']->id], $balances[$this->p['gita']->id],
        ]);

        $this->assertSame([
            ['from' => $this->p['hari']->id, 'to' => $this->p['ram']->id, 'amount' => 50_000],
            ['from' => $this->p['gita']->id, 'to' => $this->p['ram']->id, 'amount' => 50_000],
        ], $this->getJson($this->url('settlement-suggestions'))->assertOk()->json('data'));
    }

    public function test_settlement_lifecycle_prevents_over_settlement_and_double_confirmation(): void
    {
        $this->pays('ram', 200_000);
        $this->pays('sita', 100_000);
        $this->pays('hari', 50_000);
        $this->pays('gita', 50_000);

        $this->loginAs($this->p['hari']);
        $this->postJson($this->url('settlements'), ['to_user_id' => $this->p['ram']->id, 'amount_minor' => 50_001])->assertConflict()->assertJsonPath('code', 'OVER_SETTLEMENT');
        $id = $this->postJson($this->url('settlements'), ['to_user_id' => $this->p['ram']->id, 'amount_minor' => 50_000])->assertCreated()->json('data.id');
        $this->postJson($this->url('settlements'), ['to_user_id' => $this->p['ram']->id, 'amount_minor' => 1])
            ->assertConflict()->assertJsonPath('code', 'OVER_SETTLEMENT'); // pending proposal already covers the debt

        // Ledger freezes once a settlement is proposed.
        $this->postJson($this->url('expenses'), ['title' => 'late', 'amount_minor' => 400, 'paid_by_user_id' => $this->p['hari']->id,
            'participant_ids' => [$this->p['hari']->id], 'consent_confirmed' => true])->assertConflict()->assertJsonPath('code', 'LEDGER_FROZEN');

        $this->postJson($this->url("settlements/{$id}/confirm"))->assertForbidden(); // payer cannot confirm
        $this->loginAs($this->p['sita']);
        $this->postJson($this->url("settlements/{$id}/confirm"))->assertForbidden();
        $this->loginAs($this->p['ram']);
        $this->postJson($this->url("settlements/{$id}/confirm"))->assertOk()->assertJsonPath('data.status', 'confirmed');
        $this->postJson($this->url("settlements/{$id}/confirm"))->assertConflict();
        $this->postJson($this->url("settlements/{$id}/cancel"))->assertConflict(); // confirmed records are never reversed

        $balances = collect($this->getJson($this->url('expenses'))->json('data.balances'))->pluck('balance_minor', 'user_id');
        $this->assertSame(0, $balances[$this->p['hari']->id]);
        $this->assertSame(50_000, $balances[$this->p['ram']->id]);
        $this->assertSame(0, $balances->sum());
        $this->assertSame([['from' => $this->p['gita']->id, 'to' => $this->p['ram']->id, 'amount' => 50_000]],
            $this->getJson($this->url('settlement-suggestions'))->json('data'));
    }

    public function test_shares_must_match_exactly_and_involve_only_members(): void
    {
        $outsider = $this->member('outsider@example.test');
        $this->loginAs($this->p['ram']);
        $base = ['title' => 'Bus', 'amount_minor' => 1_000, 'paid_by_user_id' => $this->p['ram']->id, 'consent_confirmed' => true];

        $this->postJson($this->url('expenses'), $base + ['shares' => [['user_id' => $this->p['ram']->id, 'amount_minor' => 600], ['user_id' => $this->p['sita']->id, 'amount_minor' => 300]]])
            ->assertUnprocessable()->assertJsonPath('code', 'SHARES_MISMATCH');
        $this->postJson($this->url('expenses'), $base + ['shares' => [['user_id' => $outsider->id, 'amount_minor' => 1_000]]])
            ->assertUnprocessable()->assertJsonPath('code', 'NOT_A_MEMBER');
        $this->postJson($this->url('expenses'), ['participant_ids' => [$this->p['ram']->id], 'consent_confirmed' => false] + $base)->assertJsonValidationErrors('consent_confirmed');

        // Equal split with deterministic remainder: 1001 paisa over 3 → 334 + 334 + 333.
        $shares = $this->postJson($this->url('expenses'), ['amount_minor' => 1_001, 'participant_ids' => [$this->p['gita']->id, $this->p['ram']->id, $this->p['sita']->id]] + $base)
            ->assertCreated()->json('data.shares');
        $this->assertSame(1_001, array_sum(array_column($shares, 'amount_minor')));
        $this->assertSame([334, 334, 333], array_column(collect($shares)->sortBy('user_id')->values()->all(), 'amount_minor'));

        $this->loginAs($outsider);
        $this->getJson($this->url('expenses'))->assertNotFound();
        $this->getJson($this->url('settlement-suggestions'))->assertNotFound();
    }

    public function test_only_trips_support_expenses_and_only_creators_void(): void
    {
        $this->pays('ram', 4_000);
        $expenseId = $this->getJson($this->url('expenses'))->json('data.expenses.0.id');

        $this->loginAs($this->p['sita']);
        $this->postJson($this->url("expenses/{$expenseId}/void"))->assertForbidden();
        $this->loginAs($this->p['ram']);
        $this->postJson($this->url("expenses/{$expenseId}/void"))->assertOk()->assertJsonPath('data.status', 'voided');
        $this->assertSame([], $this->getJson($this->url('settlement-suggestions'))->json('data'));

        $walk = Activity::factory()->published()->create(['host_user_id' => $this->p['ram']->id,
            'activity_category_id' => ActivityCategory::query()->where('slug', 'morning-walk')->value('id')]);
        $this->postJson($this->userUrl("api/v1/user/activities/{$walk->id}/expenses"), ['title' => 'Snacks', 'amount_minor' => 100,
            'paid_by_user_id' => $this->p['ram']->id, 'participant_ids' => [$this->p['ram']->id], 'consent_confirmed' => true])
            ->assertConflict()->assertJsonPath('code', 'EXPENSES_NOT_AVAILABLE');
    }
}
