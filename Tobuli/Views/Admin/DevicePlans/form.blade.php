{!! Form::hidden('id', $item->id ?? null) !!}

<div class="tab-content">
    <div id="plan-form-main" class="tab-pane active">
        <div class="form-group">
            <div class="checkbox">
                {!! Form::checkbox('active', 1, $item->active ?? 1) !!}
                {!! Form::label('active', trans('validation.attributes.active')) !!}
            </div>
        </div>

        <div class="form-group">
            {!! Form::label('title', trans('validation.attributes.title').':') !!}
            {!! Form::text('title', $item->title ?? null, ['class' => 'form-control']) !!}
        </div>

        {{-- MotoTrack: regular price + discount = the price the customer pays --}}
        <div class="row">
            <div class="col-sm-4">
                <div class="form-group">
                    {!! Form::label('regular_price', 'Regular price:') !!}
                    {!! Form::number('regular_price', $item->regular_price ?? ($item->price ?? null), ['class' => 'form-control', 'min' => '0', 'step' => '0.01', 'id' => 'plan-regular-price']) !!}
                </div>
            </div>
            <div class="col-sm-4">
                <div class="form-group">
                    {!! Form::label('discount_percent', 'Discount (%):') !!}
                    {!! Form::number('discount_percent', isset($item) ? (float) $item->discount_percent : 0, ['class' => 'form-control', 'min' => '0', 'max' => '100', 'step' => '0.01', 'id' => 'plan-discount']) !!}
                </div>
            </div>
            <div class="col-sm-4">
                <div class="form-group">
                    {!! Form::label('price', 'Customer pays:') !!}
                    {!! Form::number('price', $item->price ?? null, ['class' => 'form-control', 'readonly' => 'readonly', 'id' => 'plan-final-price']) !!}
                </div>
            </div>
        </div>


        <div class="row">
            <div class="col-sm-8">
                <div class="form-group">
                    {!! Form::label('duration_value', trans('validation.attributes.duration_value').':') !!}
                    <div class="row">
                        <div class="col-xs-6">
                            {!! Form::number('duration_value', $item->duration_value ?? null, ['class' => 'form-control', 'min' => '0', 'step' => '1']) !!}
                        </div>
                        <div class="col-xs-6">
                            {!! Form::select('duration_type', $durationTypes, $item->duration_type ?? null, ['class' => 'form-control']) !!}
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-sm-4">
                <div class="form-group">
                    {!! Form::label('bonus_value', 'Free months:') !!}
                    {!! Form::number('bonus_value', isset($item) ? (int) $item->bonus_value : 0, ['class' => 'form-control', 'min' => '0', 'step' => '1']) !!}
                </div>
            </div>
        </div>
        <p class="help-block" style="margin:-8px 0 14px">Free months are added on top of the duration. Example: Yearly Plan 1 year + 1 free month = 13 months. Leave 0 for none.</p>

        <div class="form-group">
            {!! Form::label('description', trans('validation.attributes.description').':') !!}
            {!! Form::textarea('description', $item->description ?? null, ['class' => 'form-control wysihtml5']) !!}
        </div>

        @if (!$deviceTypes->isEmpty())
            {!! Form::hidden('device_types', null) !!}
            <div class="form-group">
                {!! Form::label('device_types', trans('validation.attributes.device_type_id').':') !!}
                {!! Form::select('device_types[]', $deviceTypes->pluck('title', 'id')->all(), empty($item) ? null : $item->deviceTypes->pluck('id', 'id')->all(), ['class' => 'form-control multiexpand', 'multiple' => 'multiple', 'data-live-search' => 'true', 'data-actions-box' => 'true']) !!}
            </div>
        @endif
    </div>

    <div id="plan-form-template" class="tab-pane">
        <div class="form-group">
            {!! Form::label('template', trans('validation.attributes.template').':') !!}
            {!! Form::textarea('template', $item->template ?? null, ['class' => 'form-control']) !!}
        </div>

        <div class="alert alert-info row">
            @foreach($replacers as $key => $text)
                <div class="col-xs-6 col-sm-3">{{ $key }}</div>
                <div class="col-xs-6 col-sm-3">{{ $text }}</div>
            @endforeach
        </div>
    </div>
</div>

<script type="text/javascript">
    (function () {
        function updateFinalPrice() {
            var regular = parseFloat($('#plan-regular-price').val()) || 0;
            var discount = Math.min(100, Math.max(0, parseFloat($('#plan-discount').val()) || 0));
            $('#plan-final-price').val((Math.round(regular * (100 - discount)) / 100).toFixed(2));
        }
        $(document).on('input change', '#plan-regular-price, #plan-discount', updateFinalPrice);
        updateFinalPrice();
    })();

    $('.wysihtml5').wysihtml5({
        "image": false
    });
</script>