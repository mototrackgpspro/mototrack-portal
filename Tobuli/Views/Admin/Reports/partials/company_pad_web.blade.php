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

  // Intercept report "Print" popups (window.open('', '_blank', ...)) and print via a hidden
  // same-page iframe on the official MotoTrack company pad (no extra browser window, crisp alignment).
  var origOpen = window.open;
  window.open = function (url, name, specs) {
    if (url && String(url).trim() !== '' && String(url).trim() !== 'about:blank') {
      return origOpen.apply(window, arguments);
    }

    var oldFrame = document.getElementById('mtPadPrintFrame');
    if (oldFrame && oldFrame.parentNode) oldFrame.parentNode.removeChild(oldFrame);

    var iframe = document.createElement('iframe');
    iframe.id = 'mtPadPrintFrame';
    iframe.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;visibility:hidden;pointer-events:none;';
    document.body.appendChild(iframe);

    var frameWin = iframe.contentWindow;
    var frameDoc = frameWin.document;
    var buffer = '';
    var padInjected = false;

    function injectPad(html) {
      var str = String(html || '');
      if (padInjected || !/<body[\s>]/i.test(str) || !PAD_BG_URL) return str;
      padInjected = true;

      var padCss =
        '<style>' +
        '@page { size: A4 portrait; margin: 0; }' +
        '* { box-sizing: border-box !important; }' +
        'html, body { margin: 0 !important; padding: 0 !important; width: 210mm; background: #fff !important; ' +
          '-webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; ' +
          'font-family: Arial, Helvetica, sans-serif !important; color: #1e293b !important; }' +
        '.mt-pad-bg { position: fixed; top: 0; left: 0; width: 210mm; height: 297mm; object-fit: fill; z-index: 0; pointer-events: none; }' +
        'table.mt-pad-frame { position: relative; z-index: 1; width: 100% !important; border-collapse: collapse !important; border: 0 !important; background: transparent !important; }' +
        'table.mt-pad-frame > thead > tr > td, table.mt-pad-frame > tfoot > tr > td, table.mt-pad-frame > tbody > tr > td { border: 0 !important; padding: 0 !important; background: transparent !important; }' +
        '.mt-pad-top-space { height: 46mm; }' +
        '.mt-pad-bot-space { height: 26mm; }' +
        '.mt-pad-inner-wrap { padding: 0 14mm !important; width: 100% !important; }' +
        '.mt-pad-inner-wrap h1, .mt-pad-inner-wrap h2 { margin: 0 0 4px !important; color: #0f172a !important; font-size: 16px !important; font-weight: 800 !important; line-height: 1.3 !important; }' +
        '.mt-pad-inner-wrap .meta, .mt-pad-inner-wrap p { color: #475569 !important; font-size: 11px !important; margin: 0 0 12px !important; padding-bottom: 8px !important; border-bottom: 2px solid #e11d2e !important; }' +
        '.mt-pad-inner-wrap table { width: 100% !important; border-collapse: collapse !important; margin-top: 8px !important; background: rgba(255,255,255,0.92) !important; }' +
        '.mt-pad-inner-wrap table thead { display: table-header-group; }' +
        '.mt-pad-inner-wrap table tr { page-break-inside: avoid; }' +
        '.mt-pad-inner-wrap table th { background: #e11d2e !important; color: #ffffff !important; border: 1px solid #c81927 !important; padding: 7px 8px !important; font-size: 11px !important; font-weight: 700 !important; text-align: left !important; white-space: nowrap; }' +
        '.mt-pad-inner-wrap table td { border: 1px solid #cbd5e1 !important; padding: 6px 8px !important; font-size: 11px !important; color: #1e293b !important; text-align: left !important; vertical-align: top; }' +
        '.mt-pad-inner-wrap table tbody tr:nth-child(even) td { background: rgba(248,250,252,0.88) !important; }' +
        '.mt-pad-inner-wrap table tfoot td { background: #fef2f2 !important; color: #991b1b !important; font-weight: 700 !important; border-top: 1.5px solid #e11d2e !important; }' +
        '</style>';

      str = str.replace(/<\/head>/i, padCss + '</head>');
      str = str.replace(
        /<body([^>]*)>/i,
        '<body$1><img class="mt-pad-bg" id="mtPadPrintImg" src="' + PAD_BG_URL + '" alt="">' +
        '<table class="mt-pad-frame">' +
          '<thead><tr><td><div class="mt-pad-top-space"></div></td></tr></thead>' +
          '<tfoot><tr><td><div class="mt-pad-bot-space"></div></td></tr></tfoot>' +
          '<tbody><tr><td><div class="mt-pad-inner-wrap">'
      );
      str = str.replace(/<\/body>/i, '</div></td></tr></tbody></table></body>');
      return str;
    }

    var printed = false;
    function triggerPrint() {
      if (printed) return;
      try {
        var img = frameDoc.getElementById('mtPadPrintImg');
        if (img && !img.complete) {
          var go = function () {
            if (printed) return;
            printed = true;
            setTimeout(function () {
              try { frameWin.focus(); frameWin.print(); } catch (e) {}
            }, 80);
          };
          img.addEventListener('load', go);
          img.addEventListener('error', go);
          setTimeout(go, 1500);
          return;
        }
      } catch (e) {}
      printed = true;
      try { frameWin.focus(); frameWin.print(); } catch (e) {}
    }

    return {
      document: {
        open: function () { buffer = ''; padInjected = false; },
        write: function (chunk) { buffer += String(chunk || ''); },
        writeln: function (chunk) { buffer += String(chunk || '') + '\n'; },
        close: function () {
          frameDoc.open();
          frameDoc.write(injectPad(buffer));
          frameDoc.close();
        }
      },
      focus: function () {},
      print: triggerPrint,
      close: function () {}
    };
  };
})();
</script>
