<?php

declare(strict_types=1);

namespace Igniter\Cart\Tests\Classes;

use Igniter\Cart\Classes\StatusWorkflowManager;
use Igniter\User\Models\User;
use ReflectionMethod;

it('is disabled when status workflow setting is off', function(): void {
    setting()->set(['enable_status_workflow' => false]);

    expect((new StatusWorkflowManager)->isEnabledFor(1))->toBeFalse();
});

it('is enabled for every staff member when no user limit is set', function(): void {
    setting()->set([
        'enable_status_workflow' => true,
        'limit_users' => [],
    ]);
    $staff = User::factory()->create(['status' => true]);

    expect((new StatusWorkflowManager)->isEnabledFor($staff))->toBeTrue()
        ->and((new StatusWorkflowManager)->isEnabledFor((int)$staff->getKey()))->toBeTrue();
});

it('is enabled only for limited users', function(): void {
    $allowed = User::factory()->create(['status' => true]);
    $other = User::factory()->create(['status' => true]);
    setting()->set([
        'enable_status_workflow' => true,
        'limit_users' => [$allowed->getKey()],
    ]);

    $manager = new StatusWorkflowManager;

    expect($manager->isEnabledFor($allowed))->toBeTrue()
        ->and($manager->isEnabledFor((int)$allowed->getKey()))->toBeTrue()
        ->and($manager->isEnabledFor($other))->toBeFalse();
});

it('is disabled without a staff user', function(): void {
    setting()->set([
        'enable_status_workflow' => true,
        'limit_users' => [],
    ]);

    $manager = new StatusWorkflowManager;

    expect($manager->isEnabledFor(null))->toBeFalse()
        ->and($manager->isEnabledFor(0))->toBeFalse()
        ->and($manager->isEnabledFor(999999))->toBeFalse();
});

it('is disabled for disabled staff', function(): void {
    setting()->set([
        'enable_status_workflow' => true,
        'limit_users' => [],
    ]);

    expect((new StatusWorkflowManager)->isEnabledFor(User::factory()->create(['status' => false])))->toBeFalse();
});

it('returns null delay comment when minutes are not configured', function(): void {
    setting()->set(['delay_times' => []]);

    $method = new ReflectionMethod(StatusWorkflowManager::class, 'delayComment');

    expect($method->invoke(new StatusWorkflowManager, 15))->toBeNull();
});
