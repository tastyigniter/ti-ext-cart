<?php

declare(strict_types=1);

namespace Igniter\Cart\AutomationRules\Conditions;

use Igniter\Admin\Models\Status;
use Igniter\Admin\Models\StatusHistory;
use Igniter\Automation\AutomationException;
use Igniter\Automation\Classes\BaseModelAttributesCondition;
use Override;

class OrderStatusAttribute extends BaseModelAttributesCondition
{
    protected $modelClass = Status::class;

    protected $modelAttributes;

    #[Override]
    public function conditionDetails(): array
    {
        return [
            'name' => 'Order status attribute',
            'description' => 'Order status attributes',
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
            'status_id' => [
                'label' => 'Status ID',
                'input' => 'select',
                'values' => 'getStatusIdOptions',
                'multiple' => true,
                'operators' => ['in', 'not_in'],
            ],
            'status_name' => [
                'label' => 'Status Name',
                'operators' => ['is', 'is_not', 'contains', 'does_not_contain', 'is_empty', 'is_not_empty'],
            ],
            'notify_customer' => [
                'label' => 'Notify Customer',
                'type' => 'boolean',
                'operators' => ['is', 'is_not'],
            ],
        ];
    }

    /**
     * The order status events pass the status history entry, which stores the switch as "notify".
     */
    public function getNotifyCustomerAttribute($value, $model): bool
    {
        return (bool)($model instanceof StatusHistory ? $model->notify : $value);
    }

    public function getStatusIdOptions(): array
    {
        return Status::getDropdownOptionsForOrder()->all();
    }

    /**
     * Checks whether the condition is TRUE for specified parameters
     * @param array $params Specifies a list of parameters as an associative array.
     */
    #[Override]
    public function isTrue(&$params): bool
    {
        if (!$status = array_get($params, 'status')) {
            throw new AutomationException('Error evaluating the status attribute condition: the status object is not found in the condition parameters.');
        }

        return $this->evalIsTrue($status);
    }
}
