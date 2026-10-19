{{-- MotoTrack: shared look for every modal (added to all base modal layouts via the "mt-modal" class).
     Styles only: no markup or behaviour changes. Modals using the step wizard add their own styles on top. --}}
<style>
    .mt-modal{--mt:#e5323e;--mt-soft:rgba(229,50,62,.10);--mt-line:#e4e7ec;--mt-text:#1f2633;--mt-muted:#7b8494;--mt-bg:#f6f7f9}

    /* frame */
    .mt-modal .modal-content{border:0;border-radius:14px;box-shadow:0 24px 60px rgba(16,24,40,.22)}
    .mt-modal .modal-header{padding:16px 24px;border-bottom:1px solid var(--mt-line);background:#fff;border-radius:14px 14px 0 0}
    .mt-modal .modal-header .close{margin-top:4px;opacity:.45;font-size:24px}
    .mt-modal .modal-header .close:hover{opacity:.8}
    .mt-modal .modal-title{display:flex;align-items:center;gap:12px;font-size:17px;font-weight:700;color:var(--mt-text);line-height:1.3}
    .mt-modal .modal-title>i:first-child{width:36px;height:36px;flex:0 0 36px;border-radius:10px;background:var(--mt-soft);color:var(--mt)!important;display:inline-flex;align-items:center;justify-content:center;font-size:15px;margin:0}
    .mt-modal .modal-body{padding:20px 24px;background:#fff}
    .mt-modal .modal-footer{padding:14px 24px;border-top:1px solid var(--mt-line);background:#fafbfc;border-radius:0 0 14px 14px}
    .mt-modal .modal-footer .buttons{display:flex;align-items:center;gap:8px;justify-content:flex-end;flex-wrap:wrap}
    .mt-modal .modal-footer .btn{height:38px;padding:0 18px;border-radius:8px;font-weight:600;margin:0!important}
    .mt-modal .modal-footer .btn-default{background:#fff;border:1px solid var(--mt-line);color:var(--mt-text)}
    .mt-modal.modal-full .modal-content,.mt-modal.modal-full .modal-header{border-radius:0}

    /* tabs (plain modals — the step wizard overrides these) */
    .mt-modal .modal-body>.nav-tabs{border-bottom:1px solid var(--mt-line);margin:-4px 0 18px}
    .mt-modal .modal-body>.nav-tabs>li>a{border:0!important;border-bottom:2px solid transparent!important;background:transparent!important;color:var(--mt-muted);font-weight:600;padding:10px 14px;margin:0;border-radius:0}
    .mt-modal .modal-body>.nav-tabs>li>a:hover{color:var(--mt-text)}
    .mt-modal .modal-body>.nav-tabs>li.active>a,.mt-modal .modal-body>.nav-tabs>li.active>a:hover,.mt-modal .modal-body>.nav-tabs>li.active>a:focus{color:var(--mt);border-bottom-color:var(--mt)!important}

    /* fields */
    .mt-modal .modal-body .form-group>label,.mt-modal .modal-body .form-group>.control-label{display:block;font-size:12px;font-weight:600;color:#4a5262;margin-bottom:6px}
    .mt-modal .modal-body .form-control,.mt-modal .modal-body .bootstrap-select>.dropdown-toggle{height:40px;border:1px solid #dde1e8;border-radius:8px;background:#fff;box-shadow:none;font-size:13px;color:var(--mt-text);transition:border-color .15s,box-shadow .15s}
    .mt-modal .modal-body textarea.form-control,.mt-modal .modal-body select[multiple].form-control{height:auto;min-height:90px}
    .mt-modal .modal-body .form-control:focus,.mt-modal .modal-body .bootstrap-select.open>.dropdown-toggle,.mt-modal .modal-body .bootstrap-select>.dropdown-toggle:focus{border-color:var(--mt);box-shadow:0 0 0 3px var(--mt-soft);outline:0!important}
    .mt-modal .modal-body .form-control[disabled],.mt-modal .modal-body .form-control[readonly]{background:var(--mt-bg)}
    .mt-modal .modal-body .input-group>.form-control{border-radius:0 8px 8px 0}
    .mt-modal .modal-body .input-group>.form-control:first-child{border-radius:8px 0 0 8px}
    .mt-modal .modal-body .input-group>.form-control:only-child{border-radius:8px}
    .mt-modal .modal-body .input-group>.checkbox.input-group-btn{background:var(--mt-bg);border:1px solid #dde1e8;border-right:0;border-radius:8px 0 0 8px;vertical-align:middle;padding:0 10px 0 12px;width:1%}
    .mt-modal .modal-body .input-group-btn>.btn{height:40px;border:1px solid #dde1e8;border-radius:0 8px 8px 0;background:var(--mt-bg);color:var(--mt-muted)}
    .mt-modal .modal-body .input-group-addon{background:var(--mt-bg);border:1px solid #dde1e8;border-left:0;border-radius:0 8px 8px 0}
    .mt-modal .modal-body small,.mt-modal .modal-body .help-block{color:var(--mt-muted);font-size:12px}
    .mt-modal .modal-body .alert{border-radius:8px}

    /* always-open multi-select lists (users, devices...): their wrapper also has the .form-control class,
       so it must NOT get the fixed 40px input height above, otherwise the list spills over the fields below */
    .mt-modal .modal-body .bootstrap-select.form-control.multiexpand,
    .mt-modal .modal-body .bootstrap-select.form-control:has(> select[multiple]){
        height:auto!important; padding:0!important; border:0!important; box-shadow:none!important; background:transparent!important;
    }
    .mt-modal .modal-body .bootstrap-select.form-control.multiexpand > .dropdown-menu{
        position:relative!important; float:none!important; width:100%!important; margin:0!important;
        border:1px solid var(--mt-line)!important; border-radius:8px!important; box-shadow:none!important; overflow:hidden;
    }

    /* card section (used by the redesigned modals) */
    .mt-modal .mt-section{border:1px solid var(--mt-line);border-radius:12px;padding:16px 18px 4px;margin-bottom:16px;background:#fff}
    .mt-modal .mt-section-head{display:flex;align-items:center;gap:10px;margin:0 0 14px}
    .mt-modal .mt-section-icon{width:30px;height:30px;border-radius:8px;background:var(--mt-soft);color:var(--mt);display:inline-flex;align-items:center;justify-content:center;font-size:14px;flex:0 0 30px}
    .mt-modal .mt-section-title{font-size:14px;font-weight:700;color:var(--mt-text);margin:0;line-height:1.2}
    .mt-modal .mt-section-sub{font-size:12px;color:var(--mt-muted);margin-top:2px}

    @media (max-width:767px){
        .mt-modal .modal-header,.mt-modal .modal-body,.mt-modal .modal-footer{padding-left:14px;padding-right:14px}
    }
</style>
