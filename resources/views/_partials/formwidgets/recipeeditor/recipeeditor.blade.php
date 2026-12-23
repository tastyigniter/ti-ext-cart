<div
    id="{{ $field->getId('container') }}"
    class="input-group"
>
    <input
        type="text"
        id="{{ $field->getId() }}"
        value="{{ $previewMode && !$this->model->exists ? lang('igniter.cart::default.ingredients.text_save_first') : ($summary ?: lang('igniter.cart::default.ingredients.text_no_ingredients')) }}"
        class="form-control"
        autocomplete="off"
        disabled
        {!! $field->getAttributes() !!}
    />
    <button
        type="button"
        class="btn btn-light {{ $previewMode ? 'disabled' : '' }}"
        data-toggle="record-editor"
        data-handler="{{ $this->getEventHandler('onLoadRecord') }}"
        title="{{ __('igniter.cart::default.ingredients.button_manage_ingredients') }}"
        @if($previewMode) disabled @endif
    ><i class="fa fa-pencil"></i></button>
</div>
