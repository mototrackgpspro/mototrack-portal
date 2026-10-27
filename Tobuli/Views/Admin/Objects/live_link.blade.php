{{-- MotoTrack: QR code and live tracking link of one device (Devices list action). ObjectsController@liveLinkModal --}}
@extends('admin::Layouts.modal')

@section('modal_class', 'modal-sm')

@section('title')
    <i class="icon fa fa-qrcode"></i> Live tracking link
@stop

@section('body')
    <style>
        .mt-live-link { text-align: center; }
        .mt-live-link .mt-live-device { margin-bottom: 12px; font-weight: 600; }
        .mt-live-link .mt-live-qr { display: inline-block; padding: 8px; background: #fff; border: 1px solid #e5e7eb; border-radius: 10px; }
        .mt-live-link .mt-live-qr img { display: block; width: 220px; height: 220px; }
        .mt-live-link .mt-live-hint { margin: 10px 0 14px; color: #6b7280; font-size: 12px; }
        .mt-live-link .mt-live-copy { display: flex; gap: 6px; }
        .mt-live-link .mt-live-copy input { flex: 1; min-width: 0; font-size: 12px; background: #f9fafb; }
        .mt-live-link .mt-live-copied { visibility: hidden; margin-top: 6px; color: #16a34a; font-size: 12px; }
        .mt-live-link .mt-live-copied.is-shown { visibility: visible; }
    </style>

    <div class="mt-live-link">
        <div class="mt-live-device">
            {{ $device->name }}@if($device->plate_number) ({{ $device->plate_number }})@endif
        </div>

        @if($error)
            <div class="alert alert-warning" style="text-align:left">{{ $error }}</div>
        @else
            <div class="mt-live-qr">
                <img src="{{ $qrImage }}" alt="QR code of the live tracking link">
            </div>
            <div class="mt-live-hint">Scan to see where this vehicle is now. The link does not expire.</div>

            <div class="mt-live-copy">
                <input type="text" class="form-control" id="mt-live-url" value="{{ $url }}" readonly onclick="this.select()">
                <button type="button" class="btn btn-default" id="mt-live-copy-btn" title="Copy link">
                    <i class="fa fa-copy"></i> Copy
                </button>
            </div>
            <div class="mt-live-copied" id="mt-live-copied">Link copied</div>

            <script>
                (function () {
                    var input = document.getElementById('mt-live-url');
                    var note = document.getElementById('mt-live-copied');

                    function showCopied() {
                        note.classList.add('is-shown');
                        setTimeout(function () { note.classList.remove('is-shown'); }, 1800);
                    }

                    // the old way: works on http pages and older browsers, where navigator.clipboard is missing
                    function copyBySelection() {
                        input.select();
                        input.setSelectionRange(0, input.value.length);
                        try {
                            if (document.execCommand('copy')) {
                                showCopied();
                            }
                        } catch (e) {}
                    }

                    $('#mt-live-copy-btn').off('click').on('click', function () {
                        if (navigator.clipboard && window.isSecureContext) {
                            navigator.clipboard.writeText(input.value).then(showCopied, copyBySelection);
                        } else {
                            copyBySelection();
                        }
                    });
                })();
            </script>
        @endif
    </div>
@stop

@section('footer')
    @if(!$error)
        <a href="{{ $qrImage }}" download="{{ $fileName }}" class="btn btn-action">
            <i class="fa fa-download"></i> Download QR code
        </a>
    @endif
    <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
@stop
