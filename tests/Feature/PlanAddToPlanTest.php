<?php

namespace Tests\Feature;

use App\Models\PlanItem;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Services\Plan\AddToPlanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PlanAddToPlanTest extends TestCase
{
    use RefreshDatabase;

    private function task(User $user, array $attrs = []): Task
    {
        return Task::factory()->create(array_merge([
            'user_id' => $user->id,
            'project_id' => Project::factory()->create(['user_id' => $user->id])->id,
            'status' => 'to_do',
        ], $attrs));
    }

    private function family(User $user, int $leaves, ?string $parentTitle = 'Chapter 6'): array
    {
        $parent = $this->task($user, ['title' => $parentTitle]);
        $kids = [];
        for ($i = 0; $i < $leaves; $i++) {
            $kids[] = $this->task($user, ['parent_id' => $parent->id, 'title' => 'Topic '.($i + 1)]);
        }

        return [$parent, $kids];
    }

    public function test_add_parent_creates_one_bundle_with_open_leaves(): void
    {
        $user = User::factory()->create();
        [$parent, $kids] = $this->family($user, 3);
        $doneKid = $this->task($user, ['parent_id' => $parent->id, 'status' => 'completed']);

        $res = $this->actingAs($user)->postJson(route('plans.add'), [
            'task_ids' => [$parent->id],
            'date' => today()->toDateString(),
        ])->assertCreated()->assertJsonPath('ok', true)->assertJsonPath('bundle', true);

        $this->assertCount(1, $res->json('items'));
        $bundle = PlanItem::forUser($user->id)->where('is_bundle', true)->first();
        $this->assertNotNull($bundle);
        $this->assertSame('Chapter 6', $bundle->title);
        $this->assertEqualsCanonicalizing(
            collect($kids)->pluck('id')->all(),
            $bundle->members()->pluck('task_id')->all()
        );
        $this->assertTrue(collect($res->json('items.0.html'))->isNotEmpty());
        $this->assertStringContainsString('Chapter 6', (string) $res->json('items.0.html'));

        $parent->refresh();
        $this->assertNull($parent->due_date, 'parent due_date must stay untouched');
        $this->assertSame(0, PlanItem::forUser($user->id)->where('task_id', $parent->id)->count());
        unset($doneKid);
    }

    public function test_parent_with_one_open_leaf_becomes_single_item(): void
    {
        $user = User::factory()->create();
        [$parent, $kids] = $this->family($user, 2, 'Almost done chapter');
        $kids[1]->update(['status' => 'completed']);

        $this->actingAs($user)->postJson(route('plans.add'), [
            'task_ids' => [$parent->id],
            'date' => today()->toDateString(),
        ])->assertCreated()->assertJsonPath('bundle', false);

        $this->assertSame(0, PlanItem::forUser($user->id)->where('is_bundle', true)->count());
        $item = PlanItem::forUser($user->id)->where('task_id', $kids[0]->id)->first();
        $this->assertNotNull($item);
    }

    public function test_multiple_same_parent_leaves_become_one_bundle(): void
    {
        $user = User::factory()->create();
        [$parent, $kids] = $this->family($user, 3);

        $this->actingAs($user)->postJson(route('plans.add'), [
            'task_ids' => collect($kids)->pluck('id')->all(),
            'date' => today()->toDateString(),
        ])->assertCreated()->assertJsonPath('bundle', true)->assertJsonPath('count', 1);

        $bundle = PlanItem::forUser($user->id)->where('is_bundle', true)->first();
        $this->assertNotNull($bundle);
        $this->assertEqualsCanonicalizing(collect($kids)->pluck('id')->all(), $bundle->members()->pluck('task_id')->all());
        $this->assertStringContainsString($parent->title, (string) $bundle->title);
    }

    public function test_unrelated_leaves_stay_single_items(): void
    {
        $user = User::factory()->create();
        $a = $this->task($user);
        $b = $this->task($user);

        $this->actingAs($user)->postJson(route('plans.add'), [
            'task_ids' => [$a->id, $b->id],
            'date' => today()->toDateString(),
        ])->assertCreated()->assertJsonPath('bundle', false)->assertJsonPath('count', 2);

        $this->assertSame(0, PlanItem::forUser($user->id)->where('is_bundle', true)->count());
        $this->assertSame(2, PlanItem::forUser($user->id)->count());
    }

    public function test_old_paths_accept_parent_without_422(): void
    {
        $user = User::factory()->create();
        [$parent, $kids] = $this->family($user, 2, 'Planner parent');
        $date = today()->toDateString();

        // Planner schedule (blAddSelected's old endpoint).
        $this->actingAs($user)->postJson(route('planner.tasks.schedule', $parent), [
            'due_date' => $date, 'view' => 'day',
        ])->assertOk()->assertJsonPath('bundle', true);

        // plans.items.store with a parent task id.
        [$parent2] = $this->family($user, 2, 'Store parent');
        $this->actingAs($user)->postJson(route('plans.items.store'), [
            'week_start' => WeeklyPlan::weekStartFor($date)->toDateString(),
            'date' => $date,
            'task_id' => $parent2->id,
        ])->assertCreated()->assertJsonPath('bundle', true);

        // storeBulk with a parent + an unrelated leaf.
        [$parent3] = $this->family($user, 2, 'Bulk parent');
        $loose = $this->task($user);
        $this->actingAs($user)->postJson(route('plans.items.bulk'), [
            'week_start' => WeeklyPlan::weekStartFor($date)->toDateString(),
            'date' => $date,
            'task_ids' => [$parent3->id, $loose->id],
        ])->assertCreated()->assertJsonPath('bundle', true);

        $this->assertSame(3, PlanItem::forUser($user->id)->where('is_bundle', true)->count());
        unset($kids);
    }

    public function test_add_foreign_task_is_forbidden(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $foreign = $this->task($other);

        $this->actingAs($user)->postJson(route('plans.add'), [
            'task_ids' => [$foreign->id],
            'date' => today()->toDateString(),
        ])->assertForbidden();

        $this->assertSame(0, PlanItem::query()->count());
    }

    public function test_merge_bundle_endpoint_excludes_actuals_and_is_idempotent(): void
    {
        $user = User::factory()->create();
        [$parent, $kids] = $this->family($user, 3);
        $date = today()->toDateString();

        $items = AddToPlanService::add($user, collect($kids)->pluck('id')->all(), $date, null, null, null, 'single');
        $this->assertCount(3, $items);

        TimeEntry::create([
            'user_id' => $user->id,
            'task_id' => $kids[2]->id,
            'plan_item_id' => $items[2]->id,
            'started_at' => $date.' 09:00:00',
            'ended_at' => $date.' 09:30:00',
            'duration_seconds' => 1800,
            'status' => TimeEntry::STATUS_STOPPED,
        ]);

        $ids = collect($items)->pluck('id')->all();
        $res = $this->actingAs($user)->postJson(route('plans.day.merge-bundle', ['date' => $date]), [
            'item_ids' => $ids,
        ])->assertOk();

        $this->assertEqualsCanonicalizing([$items[0]->id, $items[1]->id], $res->json('merged'));
        $this->assertSame($items[2]->id, $res->json('skipped.0.id'));
        $this->assertSame('has_actuals', $res->json('skipped.0.reason'));
        $this->assertCount(1, $res->json('bundles'));

        $bundle = PlanItem::forUser($user->id)->where('is_bundle', true)->first();
        $this->assertNotNull($bundle);
        $this->assertEqualsCanonicalizing([$kids[0]->id, $kids[1]->id], $bundle->members()->pluck('task_id')->all());
        $this->assertTrue($bundle->moves()->where('reason', 'merge_bundle')->exists());
        $this->assertFalse(PlanItem::whereIn('id', [$items[0]->id, $items[1]->id])->exists());
        $this->assertTrue(PlanItem::whereKey($items[2]->id)->exists(), 'item with actuals stays');

        // Idempotent: merging again changes nothing.
        $this->actingAs($user)->postJson(route('plans.day.merge-bundle', ['date' => $date]), [
            'item_ids' => $ids,
        ])->assertOk()->assertJsonPath('merged', []);
        $this->assertSame(1, PlanItem::forUser($user->id)->where('is_bundle', true)->count());
    }

    public function test_artisan_merge_siblings_dry_run_then_run(): void
    {
        $user = User::factory()->create();
        [, $kids] = $this->family($user, 3);
        $date = today()->toDateString();
        AddToPlanService::add($user, collect($kids)->pluck('id')->all(), $date, null, null, null, 'single');

        $this->artisan('plans:merge-siblings', ['--user' => $user->id, '--dry-run' => true])
            ->expectsOutputToContain('would merge 1 sibling groups')
            ->assertOk();
        $this->assertSame(3, PlanItem::forUser($user->id)->where('is_bundle', false)->count());
        $this->assertSame(0, PlanItem::forUser($user->id)->where('is_bundle', true)->count());

        $this->artisan('plans:merge-siblings', ['--user' => $user->id])->assertOk();
        $this->assertSame(1, PlanItem::forUser($user->id)->where('is_bundle', true)->count());
        $this->assertSame(0, PlanItem::forUser($user->id)->where('is_bundle', false)->count());

        // Idempotent second run.
        $this->artisan('plans:merge-siblings', ['--user' => $user->id])->assertOk();
        $this->assertSame(1, PlanItem::forUser($user->id)->where('is_bundle', true)->count());
    }

    public function test_add_bundle_select_query_count_stays_flat(): void
    {
        $countSelects = function (callable $fn): int {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $fn();
            $log = DB::getQueryLog();
            DB::disableQueryLog();

            return collect($log)->filter(fn ($q) => str_starts_with(strtolower(ltrim($q['query'])), 'select'))->count();
        };

        $userA = User::factory()->create();
        [$parentA] = $this->family($userA, 3, 'Small');
        $small = $countSelects(function () use ($userA, $parentA) {
            AddToPlanService::add($userA, [$parentA->id], today()->toDateString());
        });

        $userB = User::factory()->create();
        [$parentB] = $this->family($userB, 9, 'Large');
        $large = $countSelects(function () use ($userB, $parentB) {
            AddToPlanService::add($userB, [$parentB->id], today()->toDateString());
        });

        // Read queries must not grow per member (writes may).
        $this->assertLessThanOrEqual(6, abs($large - $small), "selects small={$small} large={$large}");
    }
}

