@extends('Admin.Layouts.default')

@section('styles')
<style>
    /* ===== Main server settings: sectioned, modern form ===== */
    .ms-page .panel-default{ border:1px solid #e8ebf0; border-radius:14px; overflow:hidden; box-shadow:0 1px 2px rgba(15,23,42,.04), 0 12px 30px -18px rgba(15,23,42,.22); }
    .ms-page .panel-default > .panel-heading{ background:#fff; padding:16px 20px; border-bottom:1px solid #eef0f4; }
    .ms-page .panel-default > .panel-heading .panel-title{ font-size:17px; font-weight:800; color:#1f2937; display:flex; align-items:center; gap:10px; }
    .ms-page .panel-default > .panel-body{ padding:6px 20px 18px; }
    .ms-page .panel-footer{ background:#fafbfd; border-top:1px solid #eef0f4; padding:14px 20px; position:sticky; bottom:0; z-index:5; }
    .ms-page .panel-footer .btn-action{ background:var(--mt-red, #e11d2e); border:0; color:#fff; font-weight:700; border-radius:9px; padding:9px 28px; box-shadow:0 8px 18px -6px rgba(225,29,46,.55); }
    .ms-page .panel-footer .btn-action:hover{ background:var(--mt-red-dark, #b8141f); }

    .ms-page .ms-section{ display:flex; align-items:center; gap:12px; margin:22px 0 12px; padding:12px 14px; border-radius:12px; background:var(--mt-red-soft2, #fff5f6); border:1px solid #fde2e4; }
    .ms-page .ms-section:first-of-type{ margin-top:12px; }
    .ms-page .ms-section .ms-ico{ width:36px; height:36px; border-radius:10px; flex-shrink:0; display:flex; align-items:center; justify-content:center; background:var(--mt-red, #e11d2e); color:#fff; font-size:15px; box-shadow:0 6px 14px -6px rgba(225,29,46,.6); }
    .ms-page .ms-section b{ display:block; font-size:14.5px; color:#1f2937; }
    .ms-page .ms-section small{ display:block; font-size:12px; color:#6b7280; margin-top:1px; }
    .ms-page .ms-hint{ font-size:12.5px; color:#475569; background:#f1f5f9; border-radius:10px; padding:9px 12px; margin:-2px 0 14px; }
    .ms-page .ms-hint i{ color:#2563eb; margin-right:5px; }

    .ms-page .form-group{ margin-bottom:14px; }
    .ms-page .control-label{ font-size:12.5px; font-weight:700; color:#374151; text-align:left !important; padding-top:9px; }
    .ms-page .form-control{ height:40px; border-radius:9px; border:1px solid #e3e7ee; background:#f8fafc; box-shadow:none; font-size:13.5px; transition:border-color .15s, box-shadow .15s, background .15s; }
    .ms-page textarea.form-control{ height:auto; }
    .ms-page .form-control:focus{ border-color:var(--mt-red, #e11d2e); background:#fff; box-shadow:0 0 0 3px rgba(225,29,46,.12); }
    .ms-page .input-group .form-control{ border-radius:9px 0 0 9px; }
    .ms-page .input-group-btn .btn{ height:40px; border-radius:0 9px 9px 0; }

    /* map layer checkboxes as a tidy grid of chips */
    .ms-page .checkboxes{ display:grid; grid-template-columns:repeat(auto-fill, minmax(190px, 1fr)); gap:8px; margin-top:8px; }
    .ms-page .checkboxes .checkbox{ margin:0 !important; padding:8px 10px; border:1px solid #eef0f4; border-radius:9px; background:#fff; width:auto !important; float:none !important; }
    .ms-page .checkboxes .checkbox:hover{ border-color:#fecdd3; background:#fffafa; }

    /* image upload tiles */
    .ms-page .form-image{ position:relative; border:2px dashed #e3e7ee; border-radius:12px; background:#fafbfd; min-height:170px; display:flex; align-items:center; justify-content:center; padding:14px; overflow:hidden; transition:border-color .15s, background .15s; }
    .ms-page .form-image:hover{ border-color:var(--mt-red, #e11d2e); background:#fffafa; }
    .ms-page .form-image img{ max-height:140px; width:auto; max-width:100%; object-fit:contain; margin:0 auto; }
    .ms-page .form-image .form-image-controls{ position:absolute; top:8px; right:8px; z-index:2; }
    .ms-page .form-image .form-image-controls .btn{ width:36px; height:36px; border-radius:9px; background:#fff; border:1px solid #e3e7ee; box-shadow:0 4px 10px -6px rgba(15,23,42,.35); }
    .ms-page .form-image .form-image-controls .btn:hover{ border-color:var(--mt-red, #e11d2e); background:var(--mt-red-soft, #fdecee); }
    .ms-page hr{ border-color:#eef0f4; }

    /* each section is its own card; the outer panel is just a frame with the title and Save bar */
    .ms-page .panel-default{ background:transparent; border:0; box-shadow:none; overflow:visible; }
    .ms-page .panel-default > .panel-heading{ background:transparent; border:0; padding:4px 2px 0; }
    .ms-page .panel-default > .panel-body{ padding:0; overflow:visible; }
    .ms-page .ms-card{ background:#fff; border:1px solid #e8ebf0; border-radius:14px; padding:4px 18px 10px; margin:14px 0 0;
        box-shadow:0 1px 2px rgba(15,23,42,.04), 0 12px 30px -18px rgba(15,23,42,.22); }
    .ms-page .ms-card > .ms-section{ margin:14px -4px 14px; }
    .ms-page .ms-card > .row{ margin-left:-15px; margin-right:-15px; }
    .ms-page .panel-footer{ margin-top:14px; border:1px solid #e8ebf0; border-radius:14px; box-shadow:0 10px 24px -16px rgba(15,23,42,.3); }
</style>
@stop

@section('content')
    @if (Session::has('errors'))
        <div class="alert alert-danger">
            <ul>
                @foreach (Session::get('errors')->all() as $error)
                    <li>{!! $error !!}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (Auth::User()->isReseller())
        <div class="alert alert-info">
            {{ trans('admin.your_branding_url') }}: {{ route('login', Auth::User()->id) }}
        </div>
    @endif

    <div class="row ms-page">
        <div class="col-sm-6">
            @if (Auth::User()->isAdmin())
                @include('Admin.MainServerSettings.partials.main')
            @else
                @include('Admin.MainServerSettings.partials.manager')
            @endif
        </div>

        <div class="col-sm-6">
            @include('Admin.MainServerSettings.partials.appearance')
        </div>
    </div>
@stop