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

  // Also inject the official MotoTrack company pad into every report's "Print" popup (window.open('', '_blank', ...))
  var origOpen = window.open;
  window.open = function (url, name, specs) {
    var win = origOpen.apply(window, arguments);
    if (!win || (url && String(url).trim() !== '' && String(url).trim() !== 'about:blank')) {
      return win;
    }

    try {
      var origWrite = win.document.write.bind(win.document);
      var origPrint = win.print.bind(win);
      var padInjected = false;

      win.document.write = function (html) {
        var str = String(html || '');
        if (!padInjected && /<body[\s>]/i.test(str) && PAD_BG_URL) {
          padInjected = true;
          var padCss =
            '<style>' +
            '@page { size: A4 portrait; margin: 0; }' +
            'html, body { margin: 0 !important; padding: 0 !important; background: #fff !important; ' +
              '-webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; ' +
              'font-family: Arial, Helvetica, sans-serif !important; color: #1e293b !important; }' +
            '.mt-pad-bg { position: fixed; top: 0; left: 0; width: 100%; height: 100%; object-fit: fill; z-index: 0; pointer-events: none; }' +
            'table.mt-pad-frame { position: relative; z-index: 1; width: 100%; border-collapse: collapse; border: 0 !important; }' +
            'table.mt-pad-frame > thead td, table.mt-pad-frame > tfoot td, table.mt-pad-frame > tbody > tr > td { border: 0 !important; padding: 0 !important; background: transparent !important; }' +
            '.mt-pad-top-space { height: 42mm; }' +
            '.mt-pad-bot-space { height: 24mm; }' +
            '.mt-pad-content-cell { padding: 0 14mm !important; }' +
            '.mt-pad-content-cell h1, .mt-pad-content-cell h2 { margin: 0 0 4px !important; color: #0f172a !important; font-size: 17px !important; }' +
            '.mt-pad-content-cell .meta, .mt-pad-content-cell p { color: #475569 !important; font-size: 11px !important; margin: 0 0 10px !important; }' +
            '.mt-pad-content-cell table { width: 100% !important; border-collapse: collapse !important; margin-top: 6px !important; background: rgba(255,255,255,0.92) !important; }' +
            '.mt-pad-content-cell table thead { display: table-header-group; }' +
            '.mt-pad-content-cell table tr { page-break-inside: avoid; }' +
            '.mt-pad-content-cell table th { background: #e11d2e !important; color: #ffffff !important; border: 1px solid #c81927 !important; padding: 6px 7px !important; font-size: 11px !important; font-weight: 700 !important; text-align: left; }' +
            '.mt-pad-content-cell table td { border: 1px solid #cbd5e1 !important; padding: 5px 7px !important; font-size: 11px !important; color: #1e293b !important; }' +
            '.mt-pad-content-cell table tbody tr:nth-child(even) td { background: rgba(248,250,252,0.88) !important; }' +
            '</style>';

          str = str.replace(/<\/head>/i, padCss + '</head>');
          str = str.replace(
            /<body([^>]*)>/i,
            '<body$1><img class="mt-pad-bg" id="mtPadPrintImg" src="' + PAD_BG_URL + '" alt="">' +
            '<table class="mt-pad-frame">' +
              '<thead><tr><td><div class="mt-pad-top-space"></div></td></tr></thead>' +
              '<tfoot><tr><td><div class="mt-pad-bot-space"></div></td></tr></tfoot>' +
              '<tbody><tr><td class="mt-pad-content-cell">'
          );
          str = str.replace(/<\/body>/i, '</td></tr></tbody></table></body>');
        }
        return origWrite(str);
      };

      // Wait until the company pad image is loaded before triggering print so it never prints blank
      win.print = function () {
        try {
          var img = win.document.getElementById('mtPadPrintImg');
          if (img && !img.complete) {
            var printed = false;
            var go = function () {
              if (printed) return;
              printed = true;
              setTimeout(function () { origPrint(); }, 80);
            };
            img.addEventListener('load', go);
            img.addEventListener('error', go);
            setTimeout(go, 1500);
            return;
          }
        } catch (e) {}
        return origPrint();
      };
    } catch (e) {}

    return win;
  };
})();
</script>
