<?php

declare(strict_types=1);

namespace Igniter\Cart\Tests\Models\Concerns;

use Igniter\Cart\Classes\OrderManager;
use Igniter\Cart\Models\Ingredient;
use Igniter\Cart\Models\Menu;
use Igniter\Cart\Models\Order;
use Igniter\Cart\Models\OrderMenu;
use Igniter\Cart\Models\Stock;
use Igniter\Cart\Models\StockHistory;
use Igniter\Flame\Exception\ApplicationException;
use Igniter\Local\Models\Location;
use Igniter\PayRegister\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Mockery;

beforeEach(function(): void {
    Mail::fake();
    $this->location = Location::factory()->create();
    $this->menu = Menu::factory()->hasAttached($this->location)->create();
    $this->stock = Stock::factory()
        ->for($this->location)
        ->for($this->menu, 'stockable')
        ->create(['quantity' => 1, 'is_tracked' => true, 'low_stock_alert' => false]);

    $this->createOrder = function(int $quantity = 1, ?Menu $menu = null): Order {
        $order = Order::factory()->for($this->location)->create([
            'processed' => false,
            'payment' => 'offsite',
            'order_total' => 10,
        ]);
        OrderMenu::create([
            'order_id' => $order->getKey(),
            'menu_id' => ($menu ?? $this->menu)->getKey(),
            'quantity' => $quantity,
            'price' => 10,
            'subtotal' => 10 * $quantity,
        ]);

        return $order;
    };

    // An offsite gateway (e.g. PayPal): processPaymentForm() only redirects the
    // customer, the order is marked as paid later when the customer returns.
    $this->offsiteOrderManager = function(): OrderManager {
        $paymentMethod = Mockery::mock(Payment::class)->makePartial();
        $paymentMethod->shouldReceive('extendableGet')->with('status')->andReturn(true);
        $paymentMethod->shouldReceive('isApplicable')->andReturn(true);
        $paymentMethod->shouldReceive('hasApplicableFee')->andReturn(false);
        $paymentMethod->shouldReceive('processPaymentForm')->andReturn('redirect-to-gateway');

        $orderManager = Mockery::mock(OrderManager::class)->makePartial();
        $orderManager->shouldReceive('getPayment')->with('offsite')->andReturn($paymentMethod);

        return $orderManager;
    };
});

it('does not oversell low stock when staged checkouts are paid later', function(): void {
    $orderManager = ($this->offsiteOrderManager)();
    $orders = collect(range(1, 3))->map(fn(): Order => ($this->createOrder)());

    // All three customers passed cart validation against stock=1 and proceed to the gateway.
    $results = $orders->map(function(Order $order) use ($orderManager): string {
        try {
            return $orderManager->processPayment($order, []);
        } catch (ApplicationException) {
            return 'rejected';
        }
    });

    // Customers come back from the gateway and their payments are processed.
    $orders->each(function(Order $order, int $index) use ($results): void {
        if ($results[$index] !== 'rejected') {
            $order->markAsPaymentProcessed();
        }
    });

    expect($results->all())->toBe(['redirect-to-gateway', 'rejected', 'rejected'])
        ->and($orders->map(fn(Order $order): bool => (bool)$order->fresh()->processed)->all())->toBe([true, false, false])
        ->and($this->stock->fresh()->quantity)->toBe(0)
        ->and($this->stock->history()->where('state', Stock::STATE_SOLD)->count())->toBe(1);
});

it('reserves stock when checkout proceeds to payment', function(): void {
    $this->stock->updateStock(4, Stock::STATE_RESTOCK);
    $order = ($this->createOrder)(2);

    expect(($this->offsiteOrderManager)()->processPayment($order, []))->toBe('redirect-to-gateway')
        ->and($this->stock->fresh()->quantity)->toBe(3)
        ->and($order->hasStockReservation())->toBeTrue()
        ->and(StockHistory::where('order_id', $order->getKey())->value('quantity'))->toBe(2);
});

it('does not subtract reserved stock again when the payment is processed', function(): void {
    $order = ($this->createOrder)();
    $order->reserveStock();

    $order->markAsPaymentProcessed();

    expect($this->stock->fresh()->quantity)->toBe(0)
        ->and($this->stock->history()->where('order_id', $order->getKey())->count())->toBe(1);
});

it('reserves stock only once when an order is sent to payment again', function(): void {
    $this->stock->updateStock(4, Stock::STATE_RESTOCK);
    $order = ($this->createOrder)();

    $order->reserveStock();
    $order->reserveStock();

    expect($this->stock->fresh()->quantity)->toBe(4)
        ->and($this->stock->history()->where('order_id', $order->getKey())->count())->toBe(1);
});

it('rejects the reservation when the combined demand on one stock exceeds it', function(): void {
    $this->stock->updateStock(2, Stock::STATE_RESTOCK);
    $order = ($this->createOrder)(2);
    OrderMenu::create([
        'order_id' => $order->getKey(),
        'menu_id' => $this->menu->getKey(),
        'quantity' => 2,
        'price' => 10,
        'subtotal' => 20,
    ]);

    expect(fn() => $order->reserveStock())->toThrow(ApplicationException::class)
        ->and($this->stock->fresh()->quantity)->toBe(3)
        ->and($order->hasStockReservation())->toBeFalse();
});

it('rejects the reservation when an ingredient runs out', function(): void {
    $this->stock->updateStock(10, Stock::STATE_RESTOCK);
    $flour = Ingredient::factory()->create(['name' => 'Flour']);
    $this->menu->syncIngredientUsage([['ingredient_id' => $flour->getKey(), 'quantity' => 3]]);
    $flourStock = Stock::factory()
        ->for($this->location)
        ->for($flour, 'stockable')
        ->create(['quantity' => 5, 'is_tracked' => true, 'low_stock_alert' => false]);

    $first = ($this->createOrder)();
    $first->reserveStock();
    $second = ($this->createOrder)();

    expect(fn() => $second->reserveStock())->toThrow(ApplicationException::class)
        ->and($flourStock->fresh()->quantity)->toBe(2)
        ->and($this->stock->fresh()->quantity)->toBe(10)
        ->and($second->hasStockReservation())->toBeFalse();
});

it('rejects the reservation when the stock has an out of stock override', function(): void {
    $this->stock->updateStock(10, Stock::STATE_RESTOCK);
    $this->stock->applyOutOfStockOverride(Stock::OOS_INDEFINITELY);
    $order = ($this->createOrder)();

    expect(fn() => $order->reserveStock())->toThrow(ApplicationException::class);
});

it('does not reserve stock when the order was processed by another request', function(): void {
    $order = ($this->createOrder)();
    // Another request marks the order processed after this copy of it was loaded.
    Order::query()->whereKey($order->getKey())->update(['processed' => true]);

    $order->reserveStock();

    expect($this->stock->fresh()->quantity)->toBe(1)
        ->and($order->hasStockReservation())->toBeFalse();
});

it('does not limit orders for untracked stock', function(): void {
    $this->stock->is_tracked = false;
    $this->stock->saveQuietly();
    $order = ($this->createOrder)(5);

    $order->reserveStock();

    expect($this->stock->fresh()->quantity)->toBe(1)
        ->and($order->hasStockReservation())->toBeFalse();
});

it('still subtracts stock at payment for orders that were not reserved at checkout', function(): void {
    $order = ($this->createOrder)(3);

    $order->markAsPaymentProcessed();

    expect($this->stock->fresh()->quantity)->toBe(-2)
        ->and($this->stock->history()->where('order_id', $order->getKey())->count())->toBe(1);
});

it('releases reserved stock and its history', function(): void {
    $order = ($this->createOrder)();
    $order->reserveStock();

    expect($order->releaseStockReservation())->toBeTrue()
        ->and($this->stock->fresh()->quantity)->toBe(1)
        ->and($order->hasStockReservation())->toBeFalse()
        ->and($order->releaseStockReservation())->toBeFalse()
        ->and($this->stock->fresh()->quantity)->toBe(1);
});

it('does not release stock for an order that is not saved', function(): void {
    expect((new Order)->releaseStockReservation())->toBeFalse();
});

it('does not release stock once the order is paid', function(): void {
    $order = ($this->createOrder)();
    $order->reserveStock();
    $order->markAsPaymentProcessed();

    expect($order->releaseStockReservation())->toBeFalse()
        ->and($this->stock->fresh()->quantity)->toBe(0)
        ->and($order->hasStockReservation())->toBeTrue();
});

it('releases reserved stock when an unpaid order is canceled', function(): void {
    $order = ($this->createOrder)();
    $order->reserveStock();

    $order->markAsCanceled();

    expect($this->stock->fresh()->quantity)->toBe(1)
        ->and($order->hasStockReservation())->toBeFalse();
});

it('releases reserved stock when an unpaid order is deleted', function(): void {
    $order = ($this->createOrder)();
    $order->reserveStock();

    $order->delete();

    expect($this->stock->fresh()->quantity)->toBe(1)
        ->and(StockHistory::where('order_id', $order->getKey())->exists())->toBeFalse();
});

it('releases reserved stock when the checkout order is saved again', function(): void {
    $order = ($this->createOrder)();
    $order->reserveStock();

    resolve('location')->setModel($this->location);
    (new OrderManager)->saveOrder($order, []);

    expect($this->stock->fresh()->quantity)->toBe(1)
        ->and($order->hasStockReservation())->toBeFalse();
});

it('releases expired reservations of unpaid orders only', function(): void {
    $this->stock->updateStock(9, Stock::STATE_RESTOCK);
    $expired = ($this->createOrder)(2);
    $expired->reserveStock();
    $paid = ($this->createOrder)(3);
    $paid->reserveStock();
    $paid->markAsPaymentProcessed();
    StockHistory::query()->update(['created_at' => now()->subMinutes(61)]);
    $recent = ($this->createOrder)(1);
    $recent->reserveStock();

    expect(Order::releaseExpiredStockReservations(60))->toBe(1)
        ->and($this->stock->fresh()->quantity)->toBe(6)
        ->and($expired->hasStockReservation())->toBeFalse()
        ->and($paid->hasStockReservation())->toBeTrue()
        ->and($recent->hasStockReservation())->toBeTrue()
        ->and(Order::releaseExpiredStockReservations(0))->toBe(0);
});

it('rejects checkout before payment listeners run when stock ran out', function(): void {
    $first = ($this->createOrder)();
    $first->reserveStock();
    $second = ($this->createOrder)();

    $dispatched = false;
    Event::listen('igniter.checkout.beforePayment', function() use (&$dispatched): void {
        $dispatched = true;
    });

    expect(fn() => ($this->offsiteOrderManager)()->processPayment($second, []))->toThrow(ApplicationException::class)
        ->and($dispatched)->toBeFalse();
});

it('locks the order then its stock rows in id order when reserving', function(): void {
    $order = ($this->createOrder)();

    $queries = [];
    DB::listen(function($query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    $order->reserveStock();

    $locks = collect($queries)->filter(fn(string $sql): bool => str_contains($sql, 'for update'))->values();

    expect($locks)->toHaveCount(2)
        ->and($locks[0])->toContain((new Order)->getTable())
        ->and($locks[1])->toContain((new Stock)->getTable())
        ->and($locks[1])->toContain('order by `id` asc');
});
