<?php

declare(strict_types=1);

namespace Igniter\Cart\AutomationRules\Conditions;

use Igniter\Admin\Models\Status;
use Igniter\Automation\AutomationException;
use Igniter\Automation\Classes\BaseModelAttributesCondition;
use Igniter\Cart\Classes\OrderTypes;
use Igniter\Cart\Models\Order;
use Igniter\Local\Models\Location;
use Igniter\PayRegister\Models\Payment;
use Override;

class OrderAttribute extends BaseModelAttributesCondition
{
    protected $modelClass = Order::class;

    protected $modelAttributes;

    #[Override]
    public function conditionDetails(): array
    {
        return [
            'name' => 'Order attribute',
            'description' => 'Order attributes',
        ];
    }

    /**
     * Event groups this condition works with, used to filter the automation editor.
     * @return array<int, string>
     */
    public function eventGroups(): array
    {
        return ['order'];
    }

    #[Override]
    public function defineModelAttributes(): array
    {
        return [
            'first_name' => [
                'label' => 'First Name',
                'operators' => ['is', 'is_not', 'contains', 'does_not_contain', 'is_empty', 'is_not_empty'],
            ],
            'last_name' => [
                'label' => 'Last Name',
                'operators' => ['is', 'is_not', 'contains', 'does_not_contain', 'is_empty', 'is_not_empty'],
            ],
            'email' => [
                'label' => 'Email address',
                'operators' => ['is', 'is_not', 'contains', 'does_not_contain', 'is_empty', 'is_not_empty'],
            ],
            'location_id' => [
                'label' => 'Location ID',
                'input' => 'select',
                'values' => 'getLocationIdOptions',
                'multiple' => true,
                'operators' => ['in', 'not_in'],
            ],
            'status_id' => [
                'label' => 'Last order status ID',
                'input' => 'select',
                'values' => 'getStatusIdOptions',
                'multiple' => true,
                'operators' => ['in', 'not_in'],
            ],
            'total_items' => [
                'label' => 'Cart total items',
                'type' => 'number',
                'operators' => ['is', 'is_not', 'greater', 'less', 'equals_or_greater', 'equals_or_less'],
            ],
            'order_type' => [
                'label' => 'Order type (eg. delivery or collection)',
                'input' => 'select',
                'values' => 'getOrderTypeOptions',
                'multiple' => true,
                'operators' => ['in', 'not_in'],
            ],
            'payment' => [
                'label' => 'Payment Code (eg. cod or stripe)',
                'input' => 'select',
                'values' => 'getPaymentOptions',
                'multiple' => true,
                'operators' => ['in', 'not_in'],
            ],
            'hours_since' => [
                'label' => 'Hours since order delivery/collection time',
                'type' => 'number',
                'operators' => ['is', 'is_not', 'greater', 'less', 'equals_or_greater', 'equals_or_less'],
            ],
            'hours_until' => [
                'label' => 'Hours until order delivery/collection time',
                'type' => 'number',
                'operators' => ['is', 'is_not', 'greater', 'less', 'equals_or_greater', 'equals_or_less'],
            ],
            'days_since' => [
                'label' => 'Days since order delivery/collection time',
                'type' => 'number',
                'operators' => ['is', 'is_not', 'greater', 'less', 'equals_or_greater', 'equals_or_less'],
            ],
            'days_until' => [
                'label' => 'Days until order delivery/collection time',
                'type' => 'number',
                'operators' => ['is', 'is_not', 'greater', 'less', 'equals_or_greater', 'equals_or_less'],
            ],
            'history_status_id' => [
                'label' => 'Recent order status IDs (eg. 1,2,3)',
                'operators' => ['contains', 'does_not_contain'],
            ],
        ];
    }

    public function getLocationIdOptions(): array
    {
        return Location::getDropdownOptions()->all();
    }

    public function getStatusIdOptions(): array
    {
        return Status::getDropdownOptionsForOrder()->all();
    }

    public function getOrderTypeOptions(): array
    {
        return collect(resolve(OrderTypes::class)->listOrderTypes())->pluck('name', 'code')->all();
    }

    public function getPaymentOptions(): array
    {
        return Payment::query()->whereIsEnabled()->pluck('name', 'code')->all();
    }

    public function getHoursSinceAttribute($value, $order): float|int
    {
        $currentDateTime = now();

        return $currentDateTime->isAfter($order->order_datetime)
            ? floor($order->order_datetime->diffInUTCHour($currentDateTime))
            : 0;
    }

    public function getHoursUntilAttribute($value, $order): float|int
    {
        $currentDateTime = now();

        return $currentDateTime->isBefore($order->order_datetime)
            ? floor($currentDateTime->diffInUTCHour($order->order_datetime))
            : 0;
    }

    public function getDaysSinceAttribute($value, $order): float|int
    {
        $currentDateTime = now();

        return $currentDateTime->isAfter($order->order_datetime)
            ? floor($order->order_datetime->diffInDays($currentDateTime))
            : 0;
    }

    public function getDaysUntilAttribute($value, $order): float|int
    {
        $currentDateTime = now();

        return $currentDateTime->isBefore($order->order_datetime)
            ? floor($currentDateTime->diffInDays($order->order_datetime))
            : 0;
    }

    public function getHistoryStatusIdAttribute($value, $order)
    {
        return $order->status_history()->pluck('status_id')->implode(',');
    }

    /**
     * Checks whether the condition is TRUE for specified parameters
     * @param array $params Specifies a list of parameters as an associative array.
     * @return bool
     */
    #[Override]
    public function isTrue(&$params)
    {
        if (!$order = array_get($params, 'order')) {
            throw new AutomationException('Error evaluating the order attribute condition: the order object is not found in the condition parameters.');
        }

        return $this->evalIsTrue($order);
    }
}
