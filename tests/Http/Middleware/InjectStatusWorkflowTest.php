<?php

declare(strict_types=1);

namespace Igniter\Cart\Tests\Http\Middleware;

use Igniter\Cart\Http\Controllers\Menus;
use Igniter\Cart\Http\Middleware\InjectStatusWorkflow;
use Igniter\User\Models\User;
use Igniter\User\Models\UserRole;
use Illuminate\Support\Facades\Route;

it('injects status workflow modal into response when conditions are met', function(): void {
    Route::middleware(['web', InjectStatusWorkflow::class])
        ->get('/admin/test', [Menus::class, 'index']);

    $response = actingAsSuperUser()->get('/admin/test');

    $response->assertOk();

    $content = $response->getContent();
    expect($content)->toContain('data-control="status-workflow"')
        ->and(substr_count($content, 'data-control="status-workflow"'))->toBe(1)
        ->and(substr_count($content, '<html'))->toBe(1)
        ->and(rtrim($content))->toEndWith('</html>');
});

it('does not inject status workflow modal when conditions are not met', function(): void {
    Route::middleware(['web', InjectStatusWorkflow::class])
        ->post('/admin/test', [Menus::class, 'index']);

    $response = actingAsSuperUser()->post('/admin/test', [], [
        'X-Requested-With' => 'XMLHttpRequest',
        'X-IGNITER-REQUEST-HANDLER' => 'onSave',
    ]);

    $response->assertOk();

    expect($response->getContent())->not->toContain('data-control="order-workflow"');
});

it('does not inject status workflow modal outside the admin area', function(): void {
    Route::middleware(['web', InjectStatusWorkflow::class])
        ->get('/storefront-test', [Menus::class, 'index']);

    $response = actingAsSuperUser()->get('/storefront-test');

    $response->assertOk();

    expect($response->getContent())->not->toContain('data-control="status-workflow"');
});

it('does not inject status workflow modal for staff without the orders permission', function(): void {
    Route::middleware(['web', InjectStatusWorkflow::class])
        ->get('/admin/test', [Menus::class, 'index']);

    $role = UserRole::factory()->create(['permissions' => ['Admin.Menus' => 1]]);
    $response = $this->actingAs(User::factory()->for($role, 'role')->create(), 'igniter-admin')->get('/admin/test');

    $response->assertOk();

    expect($response->getContent())->not->toContain('data-control="status-workflow"');
});
