<div class="panel panel-default">
    <div class="panel-heading">
        <div class="panel-title"><i class="icon stylize-1"></i> {{ trans('validation.attributes.logo') }}</div>
    </div>

    <div class="panel-body">
        {!! Form::open(array('route' => 'admin.main_server_settings.logo_save', 'method' => 'POST', 'class' => 'form form-horizontal', 'enctype' => 'multipart/form-data', 'id' => 'logos-form')) !!}

        <div class="ms-card">
        <div class="ms-section"><span class="ms-ico"><i class="fa fa-picture-o"></i></span><div><b>Brand</b><small>Portal logo, favicon and colour theme</small></div></div>
        <div class="ms-hint"><i class="fa fa-info-circle"></i> High-quality logos are welcome: PNG, JPG, GIF, SVG or WEBP up to 20 MB, any pixel size. A PNG with a transparent background looks best.</div>

            <div class="row">
                <div class="col-xs-6">
                    <div class="form-group">
                        {!! Form::label(null, trans('validation.attributes.frontpage_logo'), ['class' => 'col-xs-12 control-label"']) !!}
                        <div class="col-xs-12">
                            <div class="form-image">
                                <div class="form-image-controls">
                                    <label for="frontpage_logo" class="btn btn-default"><i class="icon upload"></i></label>
                                    {{--
                                    <button class="btn btn-default"><i class="icon delete"></i></button>
                                    --}}
                                </div>
                                @if (Appearance::getAssetFilePath('logo'))
                                    <img src="{{ Appearance::getAssetFileUrl('logo') }}" alt="Logo" class="img-responsive" id="img-frontpage-logo">
                                @endif
                                <img src="{{ asset('assets/images/no-image.jpg') }}" class="no-image img-responsive">
                                {!! Form::file('frontpage_logo', ['class' => 'hidden', 'accept' => 'image/*', 'id' => 'frontpage_logo', 'onChange' => 'readImage(this, "#img-frontpage-logo")']) !!}
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-xs-6">
                    <div class="form-group">
                        {!! Form::label(null, trans('validation.attributes.favicon'), ['class' => 'col-xs-12 control-label"']) !!}
                        <div class="col-xs-12">
                            <div class="form-image">
                                <div class="form-image-controls">
                                    <label for="favicon" class="btn btn-default"><i class="icon upload"></i></label>
                                    {{--
                                    <button class="btn btn-default"><i class="icon delete"></i></button>
                                    --}}
                                </div>
                                @if (Appearance::getAssetFilePath('favicon'))
                                    <img src="{{ Appearance::getAssetFileUrl('favicon') }}" alt="Logo" class="img-responsive" id="img-favicon">
                                @endif
                                <img src="{{ asset('assets/images/no-image.jpg') }}" class="no-image img-responsive">
                                {!! Form::file('favicon', ['class' => 'hidden', 'accept' => 'image/*', 'id' => 'favicon', 'onChange' => 'readImage(this, "#img-favicon")']) !!}
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-xs-6">
                    <div class="form-group">
                        {!! Form::label('template_color', trans('validation.attributes.template_color'), ['class' => 'col-xs-12 control-label"']) !!}
                        <div class="col-xs-12">
                            {!! Form::select('template_color', config('tobuli.template_colors'), Appearance::getSetting('template_color'), ['class' => 'form-control']) !!}
                        </div>
                    </div>
                </div>
            </div>

        </div>
        <div class="ms-card">
        <div class="ms-section"><span class="ms-ico"><i class="fa fa-sign-in"></i></span><div><b>Login Page</b><small>Logo, background image and colours of the sign-in page</small></div></div>

            <div class="row">
                <div class="col-xs-6">
                    <div class="form-group">
                        {!! Form::label(null, trans('validation.attributes.login_page_logo'), ['class' => 'col-xs-12 control-label"']) !!}
                        <div class="col-xs-12">
                            <div class="form-image">
                                <div class="form-image-controls">
                                    <label for="login_page_logo" class="btn btn-default"><i class="icon upload"></i></label>
                                    {{--
                                    <button class="btn btn-default"><i class="icon delete"></i></button>
                                    --}}
                                </div>
                                @if (Appearance::getAssetFilePath('logo-main'))
                                <img src="{{ Appearance::getAssetFileUrl('logo-main') }}" alt="Logo" class="img-responsive" id="img-login-page-logo">
                                @endif
                                <img src="{{ asset('assets/images/no-image.jpg') }}" class="no-image img-responsive">
                                {!! Form::file('login_page_logo', ['class' => 'hidden', 'accept' => 'image/*', 'id' => 'login_page_logo', 'onChange' => 'readImage(this, "#img-login-page-logo")']) !!}
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-xs-6">
                    <div class="form-group">
                        {!! Form::label(null, trans('validation.attributes.background'), ['class' => 'col-xs-12 control-label"']) !!}
                        <div class="col-xs-12">
                            <div class="form-image">
                                <div class="form-image-controls">
                                    <label for="background" class="btn btn-default"><i class="icon upload"></i></label>
                                    {{--
                                    <button class="btn btn-default"><i class="icon delete"></i></button>
                                    --}}
                                </div>
                                @if (Appearance::getAssetFilePath('background'))
                                <img src="{{ Appearance::getAssetFileUrl('background') }}" alt="Logo" class="img-responsive" id="img-backgroud">
                                @endif
                                <img src="{{ asset('assets/images/no-image.jpg') }}" class="no-image img-responsive">
                                {!! Form::file('background', ['class' => 'hidden', 'accept' => 'image/*', 'id' => 'background', 'onChange' => 'readImage(this, "#img-backgroud")']) !!}
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-xs-6">
                    <div class="form-group">
                        {!! Form::label('login_page_text_color', trans('validation.attributes.login_page_text_color'), ['class' => 'col-xs-12 control-label"']) !!}
                        <div class="col-xs-12">
                            {!! Form::text('login_page_text_color', Appearance::getSetting('login_page_text_color'), ['class' => 'form-control colorpicker']) !!}
                        </div>
                    </div>
                </div>

                <div class="col-xs-6">
                    <div class="form-group">
                        {!! Form::label('login_page_background_color', trans('validation.attributes.login_page_background_color'), ['class' => 'col-xs-12 control-label"']) !!}
                        <div class="col-xs-12">
                            {!! Form::text('login_page_background_color', Appearance::getSetting('login_page_background_color'), ['class' => 'form-control colorpicker']) !!}
                        </div>
                    </div>
                </div>

                <div class="col-xs-6">
                    <div class="form-group">
                        {!! Form::label('login_page_panel_background_color', trans('validation.attributes.login_page_panel_background_color'), ['class' => 'col-xs-12 control-label"']) !!}
                        <div class="col-xs-12">
                            {!! Form::text('login_page_panel_background_color', Appearance::getSetting('login_page_panel_background_color'), ['class' => 'form-control colorpicker']) !!}
                        </div>
                    </div>
                </div>

                <div class="col-xs-6">
                    <div class="form-group">
                        {!! Form::label('login_page_panel_transparency', trans('validation.attributes.login_page_panel_transparency'), ['class' => 'col-xs-12 control-label"']) !!}
                        <div class="col-xs-12">
                            {!! Form::selectRange('login_page_panel_transparency', 0, 100, Appearance::getSetting('login_page_panel_transparency'), ['class' => 'form-control']) !!}
                        </div>
                    </div>
                </div>
            </div>

        </div>
        <div class="ms-card">
        <div class="ms-section"><span class="ms-ico"><i class="fa fa-font"></i></span><div><b>Texts &amp; App Links</b><small>Welcome text, footer text and mobile app store links</small></div></div>
            <div class="form-group">
                {!! Form::label('welcome_text', trans('validation.attributes.welcome_text'), ['class' => 'col-xs-12 control-label"']) !!}
                <div class="col-xs-12">
                    {!! Form::text('welcome_text', Appearance::getSetting('welcome_text'), ['class' => 'form-control']) !!}
                </div>
            </div>

            <div class="form-group">
                {!! Form::label('bottom_text', trans('validation.attributes.bottom_text'), ['class' => 'col-xs-12 control-label"']) !!}
                <div class="col-xs-12">
                    {!! Form::text('bottom_text', Appearance::getSetting('bottom_text'), ['class' => 'form-control']) !!}
                </div>
            </div>

            <div class="form-group">
                {!! Form::label('apple_store_link', trans('validation.attributes.apple_store_link'), ['class' => 'col-xs-12 control-label"']) !!}
                <div class="col-xs-12">
                    {!! Form::text('apple_store_link', Appearance::getSetting('apple_store_link'), ['class' => 'form-control', 'placeholder' => 'http://']) !!}
                </div>
            </div>

            <div class="form-group">
                {!! Form::label('google_play_link', trans('validation.attributes.google_play_link'), ['class' => 'col-xs-12 control-label"']) !!}
                <div class="col-xs-12">
                    {!! Form::text('google_play_link', Appearance::getSetting('google_play_link'), ['class' => 'form-control', 'placeholder' => 'http://']) !!}
                </div>
            </div>
        </div>
        {!! Form::close() !!}
    </div>

    <div class="panel-footer">
        <button type="submit" class="btn btn-action" onClick="$('#logos-form').submit();">{{ trans('global.save') }}</button>
    </div>
</div>

@push('javascript')
<script>
    $(document).ready(function() {
        $(document).on('change', 'select[name="template_color"]', function () {
            _url = '{{ asset('assets/css') }}/' + $(this).val() + '.css';

            $("head").append('<link id="new-css" href="'+_url+'" type="text/css" rel="stylesheet" />');
        });
    });
</script>
@endpush
