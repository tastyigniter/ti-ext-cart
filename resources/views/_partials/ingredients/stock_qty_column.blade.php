@if($record->getTrackableStocks()->isNotEmpty())
    {{ trim($record->stock_qty.' '.$record->getStockableUnit()) }}
@else
    <span class="text-muted">&ndash;</span>
@endif
