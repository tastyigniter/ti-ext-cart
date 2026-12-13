<?php

declare(strict_types=1);

use Igniter\Admin\Models\Status;
use Igniter\Admin\Models\StatusHistory;
use Igniter\Automation\AutomationException;
use Igniter\Automation\Models\RuleCondition;
use Igniter\Cart\AutomationRules\Conditions\OrderStatusAttribute;

it('returns correct condition details for order status attribute', function(): void {
    $result = (new OrderStatusAttribute)->conditionDetails();

    expect($result)->toBe([
        'name' => 'Order status attribute',
        'description' => 'Order status attributes',
    ]);
});

it('defines model attributes correctly', function(): void {
    $orderStatusAttribute = new OrderStatusAttribute;

    $attributes = $orderStatusAttribute->defineModelAttributes();

    expect($attributes)->toHaveKeys(['status_id', 'status_name', 'notify_customer']);
});

it('throws exception when no status in params', function(): void {
    $orderStatusAttribute = new OrderStatusAttribute;

    $this->expectException(AutomationException::class);

    $params = [];
    $orderStatusAttribute->isTrue($params);
});

it('evaluates isTrue correctly for status_id', function(): void {
    $status = Status::factory()->create();

    $orderStatusAttribute = new OrderStatusAttribute(new RuleCondition([
        'options' => [
            ['attribute' => 'status_id', 'operator' => 'is', 'value' => $status->getKey()],
        ],
    ]));

    $params = ['status' => $status];
    expect($orderStatusAttribute->isTrue($params))->toBeTrue();
});

it('evaluates isTrue correctly for status_name', function($attribute, $value): void {
    $status = Status::factory()->create([$attribute => $value]);

    $orderStatusAttribute = new OrderStatusAttribute(new RuleCondition([
        'options' => [
            ['attribute' => $attribute, 'operator' => 'is', 'value' => $value],
        ],
    ]));

    $params = ['status' => $status];
    expect($orderStatusAttribute->isTrue($params))->toBeTrue();
})->with([
    ['status_name', 'Pending'],
    ['notify_customer', true],
]);

it('reads notify customer from the status history entry', function(bool $notify): void {
    $status = Status::factory()->create(['notify_customer' => !$notify]);
    $history = StatusHistory::create(['status_id' => $status->getKey(), 'notify' => $notify]);

    $orderStatusAttribute = new OrderStatusAttribute(new RuleCondition([
        'options' => [
            ['attribute' => 'notify_customer', 'operator' => 'is', 'value' => '1'],
        ],
    ]));

    $params = ['status' => $history];
    expect($orderStatusAttribute->isTrue($params))->toBe($notify);
})->with([true, false]);

it('works with order events only', function(): void {
    expect((new OrderStatusAttribute)->eventGroups())->toBe(['order']);
});

it('lists order statuses as value options', function(): void {
    $status = Status::factory()->create(['status_name' => 'Test Order Status', 'status_for' => 'order']);
    $reservationStatus = Status::factory()->create(['status_name' => 'Test Reservation Status', 'status_for' => 'reservation']);

    $options = (new OrderStatusAttribute)->getStatusIdOptions();

    expect($options)->toHaveKey($status->getKey(), 'Test Order Status')
        ->and($options)->not->toHaveKey($reservationStatus->getKey());
});
