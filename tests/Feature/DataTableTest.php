<?php

use App\Models\Activity;
use App\Models\BusinessRecord;
use App\Models\Role;
use App\Models\User;

test('role data table searches every row and sorts before pagination', function () {
    $admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();
    Role::factory()->count(13)->sequence(fn ($sequence) => ['name' => sprintf('Table role %02d', $sequence->index + 1)])->create();

    $this->actingAs($admin)->get(route('access.index', ['module' => 'roles', 'search' => 'Table role', 'sort' => 'name', 'direction' => 'desc', 'per_page' => 10]))
        ->assertOk()->assertViewHas('entries', fn ($entries): bool => $entries->total() === 13 && $entries->first()->name === 'Table role 13' && $entries->count() === 10)
        ->assertSee('Rows per page')->assertSee('aria-sort="descending"', false);
    $this->get(route('access.index', ['module' => 'roles', 'search' => 'Table role 13']))->assertOk()->assertViewHas('entries', fn ($entries): bool => $entries->total() === 1);
    $this->get(route('access.index', ['module' => 'roles', 'search' => 'Table role', 'per_page' => 10, 'page' => 2]))
        ->assertOk()->assertViewHas('entries', fn ($entries): bool => $entries->count() === 3 && $entries->first()->name === 'Table role 11');
});

test('workspace data table keeps ownership scope while searching sorting and paging', function () {
    $role = Role::factory()->create(['permissions' => ['items' => ['view']]]);
    $user = User::factory()->for($role)->create();
    BusinessRecord::factory()->count(12)->sequence(fn ($sequence) => ['name' => sprintf('Visible device %02d', $sequence->index + 1)])->create(['created_by' => $user->id, 'updated_by' => $user->id]);
    BusinessRecord::factory()->create(['name' => 'Visible device 00 PRIVATE']);

    $this->actingAs($user)->get(route('workspace.index', ['module' => 'items', 'search' => 'Visible', 'sort' => 'name', 'direction' => 'asc', 'per_page' => 10, 'page' => 2]))
        ->assertOk()->assertViewHas('records', fn ($entries): bool => $entries->total() === 12 && $entries->count() === 2 && $entries->first()->name === 'Visible device 11')
        ->assertDontSee('PRIVATE');
});

test('invalid table sorting direction and page sizes are rejected', function (array $filters, string $field) {
    $admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();

    $this->actingAs($admin)->getJson(route('access.index', ['module' => 'roles'] + $filters))->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'sort injection' => [['sort' => 'name desc; drop table users'], 'sort'],
    'direction injection' => [['direction' => 'desc; drop table users'], 'direction'],
    'unbounded page size' => [['per_page' => 999999], 'per_page'],
    'array search' => [['search' => ['bad']], 'search'],
    'invalid page' => [['page' => -1], 'page'],
]);

test('edit only users cannot sort by hidden financial fields', function () {
    $role = Role::factory()->create(['permissions' => ['items' => ['edit']]]);
    $user = User::factory()->for($role)->create();

    $this->actingAs($user)->getJson(route('workspace.index', ['module' => 'items', 'sort' => 'total_paise']))->assertUnprocessable()->assertJsonValidationErrors('sort');
});

test('stock data table searches item names and sorts computed balances', function () {
    $admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();
    $first = BusinessRecord::factory()->create(['name' => 'Alpha tracker']);
    $second = BusinessRecord::factory()->create(['name' => 'Beta tracker']);
    BusinessRecord::factory()->posted()->create(['module' => 'purchase', 'item_id' => $first->id, 'quantity' => 8]);
    BusinessRecord::factory()->posted()->create(['module' => 'sales-invoice', 'item_id' => $first->id, 'quantity' => 3]);
    BusinessRecord::factory()->posted()->create(['module' => 'purchase', 'item_id' => $second->id, 'quantity' => 12]);

    $this->actingAs($admin)->get(route('workspace.index', ['module' => 'current-stocks', 'sort' => 'balance', 'direction' => 'desc']))
        ->assertOk()->assertViewHas('stockRows', fn ($rows): bool => $rows->first()['name'] === 'Beta tracker' && $rows->first()['balance'] === 12 && $rows->total() === 2);
    $this->get(route('workspace.index', ['module' => 'current-stocks', 'search' => 'Alpha']))
        ->assertOk()->assertSee('5 units')->assertViewHas('stockRows', fn ($rows): bool => $rows->total() === 1 && $rows->first()['name'] === 'Alpha tracker');
});

test('activity data table search respects the requesting users audit scope', function () {
    $role = Role::factory()->create(['permissions' => ['activity' => ['view']]]);
    $user = User::factory()->for($role)->create();
    Activity::factory()->create(['actor_id' => $user->id, 'actor_name' => $user->name, 'description' => 'Matched own activity']);
    Activity::factory()->create(['description' => 'Matched private activity']);

    $this->actingAs($user)->get(route('access.index', ['module' => 'activity', 'search' => 'Matched']))
        ->assertOk()->assertSee('Matched own activity')->assertDontSee('Matched private activity')->assertViewHas('entries', fn ($entries): bool => $entries->total() === 1);
});
