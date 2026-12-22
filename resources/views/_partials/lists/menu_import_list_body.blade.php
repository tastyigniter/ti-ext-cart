@if(!count($records) && ($importSuggestion = $this->controller->getMenuImportSuggestion($this->model)))
    <tr>
        <td colspan="99" class="text-center py-4" data-menu-import-suggestion>
            <h5 class="mb-2">{{ $emptyMessage }}</h5>
            <p class="lead mb-3">{{ $importSuggestion['message'] }}</p>
            <a
                href="{{ $importSuggestion['url'] }}"
                class="btn btn-light"
            ><i class="fa {{ $importSuggestion['icon'] }}"></i>&nbsp;&nbsp;{{ $importSuggestion['label'] }}</a>
        </td>
    </tr>
@else
    {!! $this->makePartial('igniter.admin::_partials.widgets.lists.list_body') !!}
@endif
