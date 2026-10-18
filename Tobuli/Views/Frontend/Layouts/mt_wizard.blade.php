{{-- Shared step-wizard look for modals. Usage: @section('modal_class','modal-lg mt-wizard-modal'), wrap body in <div class="mt-wizard">, add class mt-stepper to the nav-tabs, @include('Frontend.Layouts.mt_wizard') at the end of the body and add the buttons from Frontend.Layouts.mt_wizard_buttons. --}}
<style>
    .mt-wizard-modal{--mt:#e5323e;--mt-soft:rgba(229,50,62,.10);--mt-line:#e4e7ec;--mt-text:#1f2633;--mt-muted:#7b8494;--mt-bg:#f6f7f9}
    @media (min-width:992px){.mt-wizard-modal.modal-lg{width:880px}}
    .mt-wizard-modal .modal-content{border:0;border-radius:14px;overflow:visible;box-shadow:0 24px 60px rgba(16,24,40,.22)}
    .mt-wizard-modal .modal-header{padding:18px 24px;border-bottom:1px solid var(--mt-line);background:#fff;border-radius:14px 14px 0 0}
    .mt-wizard-modal .modal-title{display:flex;align-items:center;gap:12px;font-size:17px;font-weight:700;color:var(--mt-text)}
    .mt-wizard-modal .mt-title-icon{width:38px;height:38px;border-radius:10px;background:var(--mt-soft);color:var(--mt);display:inline-flex;align-items:center;justify-content:center;font-size:16px}
    .mt-wizard-modal .mt-title-text small{display:block;font-size:12px;font-weight:400;color:var(--mt-muted);margin-top:2px}
    .mt-wizard-modal .modal-body{padding:0 24px 8px;background:#fff}
    .mt-wizard-modal .modal-footer{padding:14px 24px;border-top:1px solid var(--mt-line);background:#fafbfc;border-radius:0 0 14px 14px}
    .mt-wizard-modal .modal-footer .buttons{display:flex;align-items:center;gap:8px;justify-content:flex-end;flex-wrap:wrap}
    .mt-wizard-modal .modal-footer .btn{height:38px;padding:0 18px;border-radius:8px;font-weight:600;margin:0!important}
    .mt-wizard-modal .mt-step-counter{margin-right:auto;font-size:12px;color:var(--mt-muted)}
    .mt-wizard-modal .mt-step-counter b{color:var(--mt-text)}
    .mt-wizard-modal .mt-btn-next{background:#fff;border:1px solid var(--mt);color:var(--mt)}
    .mt-wizard-modal .mt-btn-next:hover{background:var(--mt-soft);color:var(--mt)}
    .mt-wizard-modal .mt-btn-prev{background:#fff;border:1px solid var(--mt-line);color:var(--mt-text)}

    /* Stepper (restyled tab nav — same links, same behaviour) */
    .mt-wizard-modal .mt-stepper{display:flex;flex-wrap:nowrap;overflow-x:auto;border:0;margin:0 -24px 22px;padding:20px 24px 16px;background:#fafbfc;border-bottom:1px solid var(--mt-line);counter-reset:mtstep}
    .mt-wizard-modal .mt-stepper::before,.mt-wizard-modal .mt-stepper::after{display:none}
    .mt-wizard-modal .mt-stepper>li{float:none;flex:1 1 0;min-width:92px;margin:0;position:relative;counter-increment:mtstep}
    .mt-wizard-modal .mt-stepper>li:not(:last-child)::after{content:'';position:absolute;top:16px;left:calc(50% + 24px);right:calc(-50% + 24px);height:2px;border-radius:2px;background:var(--mt-line);transition:background .25s}
    .mt-wizard-modal .mt-stepper>li.mt-done::after{background:var(--mt)}
    .mt-wizard-modal .mt-stepper>li>a,.mt-wizard-modal .mt-stepper>li>a:hover,.mt-wizard-modal .mt-stepper>li>a:focus,.mt-wizard-modal .mt-stepper>li.active>a,.mt-wizard-modal .mt-stepper>li.active>a:hover,.mt-wizard-modal .mt-stepper>li.active>a:focus{display:flex;flex-direction:column;align-items:center;gap:8px;padding:0 4px;margin:0;border:0;background:transparent;color:var(--mt-muted);font-size:12px;font-weight:600;line-height:1.3;text-align:center;box-shadow:none;outline:0}
    .mt-wizard-modal .mt-step-num{width:34px;height:34px;flex:0 0 34px;border-radius:50%;border:2px solid var(--mt-line);background:#fff;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:700;color:var(--mt-muted);transition:all .25s}
    .mt-wizard-modal .mt-step-num::before{content:counter(mtstep)}
    .mt-wizard-modal .mt-stepper>li>a:hover .mt-step-num{border-color:var(--mt)}
    .mt-wizard-modal .mt-stepper>li.active>a{color:var(--mt-text)}
    .mt-wizard-modal .mt-stepper>li.active .mt-step-num{border-color:var(--mt);background:var(--mt);color:#fff;box-shadow:0 0 0 5px var(--mt-soft)}
    .mt-wizard-modal .mt-stepper>li.mt-done>a{color:var(--mt-text)}
    .mt-wizard-modal .mt-stepper>li.mt-done .mt-step-num{border-color:var(--mt);color:var(--mt)}
    .mt-wizard-modal .mt-stepper>li.mt-done .mt-step-num::before{content:'';width:11px;height:6px;border-left:2px solid currentColor;border-bottom:2px solid currentColor;transform:translateY(-2px) rotate(-45deg)}

    /* Section cards */
    .mt-wizard .tab-content{padding-bottom:6px}
    .mt-wizard .mt-section{border:1px solid var(--mt-line);border-radius:12px;padding:16px 18px 4px;margin-bottom:16px;background:#fff}
    .mt-wizard .mt-section-head{display:flex;align-items:center;gap:10px;margin:0 0 14px}
    .mt-wizard .mt-section-icon{width:30px;height:30px;border-radius:8px;background:var(--mt-soft);color:var(--mt);display:inline-flex;align-items:center;justify-content:center;font-size:14px;flex:0 0 30px}
    .mt-wizard .mt-section-title{font-size:14px;font-weight:700;color:var(--mt-text);margin:0;line-height:1.2}
    .mt-wizard .mt-section-sub{font-size:12px;color:var(--mt-muted);margin-top:2px}
    .mt-wizard .mt-section-head .mt-head-right{margin-left:auto}
    .mt-wizard .mt-section-head .mt-head-right .form-group,.mt-wizard .mt-section-head .mt-head-right .checkbox{margin:0}
    .mt-wizard .mt-active-pill{border:1px solid var(--mt-line);border-radius:999px;padding:5px 12px 5px 10px;background:var(--mt-bg)}

    /* Fields */
    .mt-wizard .form-group{margin-bottom:14px}
    .mt-wizard .form-group>label,.mt-wizard .form-group>.control-label{display:block;font-size:12px;font-weight:600;color:#4a5262;margin-bottom:6px}
    .mt-wizard .form-control,.mt-wizard .bootstrap-select>.dropdown-toggle{height:40px;border:1px solid #dde1e8;border-radius:8px;background:#fff;box-shadow:none;font-size:13px;color:var(--mt-text);transition:border-color .15s,box-shadow .15s}
    .mt-wizard textarea.form-control{height:auto;min-height:90px}
    .mt-wizard .form-control:focus,.mt-wizard .bootstrap-select.open>.dropdown-toggle,.mt-wizard .bootstrap-select>.dropdown-toggle:focus{border-color:var(--mt);box-shadow:0 0 0 3px var(--mt-soft);outline:0!important}
    .mt-wizard .form-control[disabled],.mt-wizard .form-control[readonly]{background:var(--mt-bg)}
    .mt-wizard .mt-input-icon{position:relative}
    .mt-wizard .mt-input-icon>i{position:absolute;left:13px;top:50%;transform:translateY(-50%);color:var(--mt-muted);font-size:14px;pointer-events:none;z-index:3}
    .mt-wizard .mt-input-icon>.form-control{padding-left:36px}
    .mt-wizard .input-group>.form-control{border-radius:0 8px 8px 0}
    .mt-wizard .input-group>.form-control:first-child{border-radius:8px 0 0 8px}
    .mt-wizard .input-group>.checkbox.input-group-btn{background:var(--mt-bg);border:1px solid #dde1e8;border-right:0;border-radius:8px 0 0 8px;vertical-align:middle;padding:0 10px 0 12px;width:1%}
    .mt-wizard .input-group-btn>.btn{height:40px;border:1px solid #dde1e8;border-left:0;border-radius:0 8px 8px 0;background:var(--mt-bg);color:var(--mt-muted)}
    .mt-wizard .help-block{font-size:12px;color:var(--mt-muted)}

    /* Map tiles */
    .mt-wizard .mt-maps{display:grid!important;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;column-count:auto;columns:auto;width:100%}
    .mt-wizard .mt-maps::before,.mt-wizard .mt-maps::after{display:none!important;content:none!important}
    .mt-wizard .mt-maps>.checkbox{float:none!important;width:auto!important;min-width:0;margin:0!important;display:flex;align-items:center;min-height:44px;padding:10px 12px;border:1px solid var(--mt-line);border-radius:8px;background:#fff;box-sizing:border-box;transition:border-color .15s,background .15s}
    .mt-wizard .mt-maps>.checkbox>label{margin:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-weight:500;color:var(--mt-text);line-height:20px}
    .mt-wizard .mt-maps>.checkbox:has(input:checked){border-color:rgba(229,50,62,.45);background:rgba(229,50,62,.04)}
    @media (max-width:991px){.mt-wizard .mt-maps{grid-template-columns:repeat(3,minmax(0,1fr))}}
    @media (max-width:767px){.mt-wizard .mt-maps{grid-template-columns:repeat(2,minmax(0,1fr))}}

    /* Option chips (password mode) */
    .mt-wizard .mt-options{display:flex;gap:10px;flex-wrap:wrap}
    .mt-wizard .mt-options>.checkbox-inline{margin:0;padding:9px 14px 9px 12px;border:1px solid var(--mt-line);border-radius:8px;background:#fff}
    .mt-wizard .mt-options>.checkbox-inline:has(input:checked){border-color:rgba(229,50,62,.45);background:rgba(229,50,62,.04)}
    .mt-wizard .mt-notify .checkbox{margin:0 0 10px}

    .mt-wizard .input-group-addon{background:var(--mt-bg);border:1px solid #dde1e8;border-left:0;border-radius:0 8px 8px 0}
    .mt-wizard .mt-section small{display:block;margin-top:5px;font-size:12px;color:var(--mt-muted)}
    .mt-wizard .mt-section .action-block{margin-bottom:12px}
    .mt-wizard .mt-section-head .mt-head-right.action-block{margin-bottom:0}
    .mt-wizard .mt-section .icon-list{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:14px}
    .mt-wizard .mt-section .icon-list>.checkbox-inline{margin:0;padding:6px;border:1px solid var(--mt-line);border-radius:8px}
    .mt-wizard .mt-section .icon-list>.checkbox-inline:has(input:checked){border-color:var(--mt);background:var(--mt-soft)}
    @media (max-width:767px){
        .mt-wizard-modal .modal-body{padding:0 14px 6px}
        .mt-wizard-modal .mt-stepper{margin:0 -14px 18px;padding:16px 14px 12px}
        .mt-wizard-modal .mt-stepper>li{min-width:80px}
        .mt-wizard .mt-section{padding:14px 14px 2px}
    }
</style>
    @php $mtWizardId = 'mtw' . uniqid(); @endphp
    <span id="{{ $mtWizardId }}" style="display:none"></span>
    <script>
        $(function () {
            var $modal   = $('#{{ $mtWizardId }}').closest('.modal-dialog');
            var $stepper = $modal.find('.mt-stepper');
            var $prev    = $modal.find('.mt-btn-prev');
            var $next    = $modal.find('.mt-btn-next');
            var $counter = $modal.find('.mt-step-counter');

            function steps() { return $stepper.children('li').filter(function () { return this.style.display !== 'none' && !$(this).hasClass('mt-skip'); }); }

            function refresh() {
                var $s = steps(), idx = $s.index($s.filter('.active'));
                if (idx < 0) idx = 0;
                $s.each(function (i) { $(this).toggleClass('mt-done', i < idx); });
                $counter.html('Step <b>' + (idx + 1) + '</b> of ' + $s.length);
                $prev.toggle(idx > 0);
                $next.toggle(idx < $s.length - 1);
                var el = $stepper.get(0), act = $s.eq(idx).get(0);
                if (el && act) el.scrollLeft = act.offsetLeft - (el.clientWidth - act.offsetWidth) / 2;
            }

            function go(delta) {
                var $s = steps(), idx = $s.index($s.filter('.active'));
                var $target = $s.eq(idx + delta);
                if ($target.length) $target.children('a').trigger('click');
            }

            $prev.on('click', function () { go(-1); });
            $next.on('click', function () { go(1); });
            $stepper.on('shown.bs.tab', 'a', function () {
                refresh();
                $modal.find('.modal-body').scrollTop(0);
            });

            refresh();
        });
    </script>
