{{-- MotoTrack: wraps web portal report results (everything after the filter form) inside the official company pad --}}
<style>
  .mt-pad-sheet {
    position: relative;
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    box-shadow: 0 6px 24px -12px rgba(15, 23, 42, 0.16);
    overflow: hidden;
    margin-top: 16px;
  }

  .mt-pad-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
    padding: 18px 24px 14px;
    background: #ffffff;
    border-bottom: 3px solid #e11d2e;
  }
  .mt-pad-brand {
    display: flex;
    align-items: center;
    gap: 12px;
  }
  .mt-pad-brand img {
    height: 44px;
    width: auto;
    display: block;
  }
  .mt-pad-brand-sub {
    font-size: 11px;
    font-weight: 700;
    color: #64748b;
    letter-spacing: 0.3px;
    margin-top: 2px;
  }
  .mt-pad-meta {
    text-align: right;
    font-size: 12px;
    color: #475569;
    line-height: 1.5;
  }
  .mt-pad-meta strong {
    color: #0f172a;
    font-weight: 700;
    display: block;
    font-size: 13px;
  }

  .mt-pad-body {
    position: relative;
    padding: 18px 22px 22px;
    min-height: 420px;
    background: #ffffff;
  }
  .mt-pad-watermark {
    position: absolute;
    inset: 0;
    background-repeat: no-repeat;
    background-position: right 24px center;
    background-size: 320px auto;
    opacity: 0.06;
    pointer-events: none;
    z-index: 0;
  }
  .mt-pad-inner {
    position: relative;
    z-index: 1;
  }
  /* Let the pad watermark gently show through inner report cards without altering table legibility */
  .mt-pad-inner > [class*="-card"],
  .mt-pad-inner > .card,
  .mt-pad-inner > .panel {
    background: rgba(255, 255, 255, 0.90) !important;
    box-shadow: none !important;
    border-color: #e8ebf0 !important;
  }

  .mt-pad-foot {
    background: #e11d2e;
    color: #ffffff;
    padding: 11px 24px;
    font-size: 12px;
    line-height: 1.5;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 8px 18px;
  }
  .mt-pad-foot i {
    margin-right: 5px;
    opacity: 0.9;
  }
  .mt-pad-foot-left {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 6px 16px;
    font-weight: 600;
  }
  .mt-pad-foot-right {
    font-weight: 600;
  }

  @media (max-width: 767px) {
    .mt-pad-head { padding: 14px 16px 12px; }
    .mt-pad-meta { text-align: left; }
    .mt-pad-body { padding: 14px 12px 16px; }
    .mt-pad-foot { padding: 10px 14px; font-size: 11px; }
  }

  @media print {
    #sidebar, #adminRail, .top-nav, #header, #footer,
    #dlrep > form, #mnrep > form, #hrrep > form, #lcrep > form,
    #egrep > form, #sprep > form, #tprep > form, #llrep > form,
    #actrep > form, #mvrep > form, #payrep > form, #duerep > form {
      display: none !important;
    }
    .mt-pad-sheet {
      border: 0 !important;
      box-shadow: none !important;
      margin: 0 !important;
      border-radius: 0 !important;
    }
  }
</style>

<script>
(function () {
  var REPORT_IDS = ['dlrep', 'mnrep', 'hrrep', 'lcrep', 'egrep', 'sprep', 'tprep', 'llrep', 'actrep', 'mvrep', 'payrep', 'duerep'];
  var LOGO_URL = @json(Appearance::assetFileExists('logo') ? Appearance::getAssetFileUrl('logo') : (is_file(public_path('images/logo.png')) ? asset('images/logo.png') : ''));
  var PAD_BG_URL = @json(is_file(public_path('images/report-pad.png')) ? asset('images/report-pad.png') : '');

  function wrapInCompanyPad() {
    var root = null;
    for (var i = 0; i < REPORT_IDS.length; i++) {
      var el = document.getElementById(REPORT_IDS[i]);
      if (el) { root = el; break; }
    }
    if (!root || root.querySelector('.mt-pad-sheet')) return;

    var form = root.querySelector(':scope > form');
    if (!form) return;

    // Collect every element sibling after the filter form (summary chips, charts, report table card)
    var toMove = [];
    var node = form.nextElementSibling;
    while (node) {
      var next = node.nextElementSibling;
      // Leave modals or scripts outside the pad
      if (node.tagName !== 'SCRIPT' && node.tagName !== 'STYLE' && !node.classList.contains('modal')) {
        toMove.push(node);
      }
      node = next;
    }
    if (!toMove.length) return;

    var sheet = document.createElement('div');
    sheet.className = 'mt-pad-sheet';

    var head = document.createElement('div');
    head.className = 'mt-pad-head';
    head.innerHTML =
      '<div class="mt-pad-brand">' +
        (LOGO_URL
          ? '<img src="' + LOGO_URL + '" alt="MotoTrack GPS">'
          : '<strong style="font-size:20px;color:#e11d2e;letter-spacing:.5px;">MOTOTRACK GPS</strong>') +
      '</div>' +
      '<div class="mt-pad-meta">' +
        '<strong>MOTOTRACK VTS SOLUTIONS</strong>' +
        'Official Fleet Report &middot; www.mototrack.com.bd' +
      '</div>';

    var body = document.createElement('div');
    body.className = 'mt-pad-body';

    if (PAD_BG_URL) {
      var wm = document.createElement('div');
      wm.className = 'mt-pad-watermark';
      wm.style.backgroundImage = 'url("' + PAD_BG_URL + '")';
      body.appendChild(wm);
    }

    var inner = document.createElement('div');
    inner.className = 'mt-pad-inner';
    for (var j = 0; j < toMove.length; j++) {
      inner.appendChild(toMove[j]);
    }
    body.appendChild(inner);

    var foot = document.createElement('div');
    foot.className = 'mt-pad-foot';
    foot.innerHTML =
      '<div class="mt-pad-foot-left">' +
        '<span><i class="fa fa-globe"></i>www.mototrack.com.bd</span>' +
        '<span><i class="fa fa-envelope"></i>hello@mototrack.com.bd</span>' +
        '<span><i class="fa fa-phone"></i>+88018 18668800, +88017 11788477</span>' +
      '</div>' +
      '<div class="mt-pad-foot-right">' +
        '<i class="fa fa-map-marker"></i>1st Floor 2029 (2), Charmatha, A.R Plaza, Bogura Sadar-5800, Bogura' +
      '</div>';

    sheet.appendChild(head);
    sheet.appendChild(body);
    sheet.appendChild(foot);

    form.parentNode.insertBefore(sheet, form.nextSibling);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', wrapInCompanyPad);
  } else {
    wrapInCompanyPad();
  }
})();
</script>
