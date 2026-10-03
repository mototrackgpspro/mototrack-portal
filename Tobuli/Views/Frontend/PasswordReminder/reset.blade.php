@extends('Frontend.Layouts.frontend')

@section('content')
    <h1 class="sign-in-text text-center">{{ trans('front.reset_password') }}</h1>

    <div class="panel">
        <div class="panel-background"></div>
        <div class="panel-body">

            @if ( Appearance::assetFileExists('logo-main') )
            <a href="{{ route('home') }}">
                <img class="img-responsive center-block" src="{{ Appearance::getAssetFileUrl('logo-main') }}" alt="Logo">
            </a>
            @endif

            <hr>

            @if (Session::has('success'))
                <div class="alert alert-success alert-dismissible">
                    {!! Session::get('success') !!}
                </div>
            @endif

            @if (Session::has('message'))
                <div class="alert alert-danger alert-dismissible">
                    {!! Session::get('message') !!}
                </div>
            @endif

            {!! Form::open(array('route' => ['password.update', 'otp'], 'class' => 'form')) !!}

            <p class="text-center">Enter the code sent to <strong>{{ $phone }}</strong></p>

            <div class="form-group">
                {!! Form::text('code', null, ['class' => 'form-control input-lg', 'placeholder' => 'OTP code', 'inputmode' => 'numeric', 'autocomplete' => 'one-time-code', 'maxlength' => 6, 'required' => 'required']) !!}
                {!! error_for('code', $errors) !!}
            </div>

            <div class="form-group">
                {!! Form::password('password', ['class' => 'form-control input-lg', 'placeholder' => trans('validation.attributes.password')]) !!}
            </div>

            <div class="form-group">
                {!! Form::password('password_confirmation', ['class' => 'form-control input-lg', 'placeholder' => trans('validation.attributes.password_confirmation')]) !!}
            </div>

            <button type="submit" class="btn btn-lg btn-primary btn-block">{{ trans('front.reset') }}</button>

            <hr>

            <div class="form-group">
<<<<<<< HEAD
=======
                <a href="{!! route('password_reminder.create') !!}" class="btn btn-block btn-lg btn-default">Resend code</a>
            </div>

            <div class="form-group">
>>>>>>> e737ef33e7acf0196b71ed2563e3a30d0205310f
                <a href="{!! route('authentication.create') !!}" class="btn btn-block btn-lg btn-default">{!! trans('front.sign_in') !!}</a>
            </div>
            @if (settings('main_settings.allow_users_registration'))
                <div class="form-group">
                    <a href="{!! route('registration.create') !!}" class="btn btn-block btn-lg btn-default">{!! trans('front.not_a_member') !!}</a>
                </div>
            @endif
            {!! Form::close() !!}
        </div>
    </div>
@stop