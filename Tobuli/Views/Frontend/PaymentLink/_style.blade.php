<style>
    *{ box-sizing:border-box; }
    body{ margin:0; min-height:100vh; display:flex; align-items:center; justify-content:center; padding:16px;
          font-family:-apple-system,"Segoe UI",Roboto,"Noto Sans Bengali",Arial,sans-serif; background:#f1f3f6; color:#0f172a; }
    .pl-card{ width:100%; max-width:380px; background:#fff; border-radius:18px; overflow:hidden;
              border:1px solid #e5e9f0; box-shadow:0 10px 30px rgba(15,23,42,.10); }

    /* logo: small, centred, never stretched */
    .pl-logo{ text-align:center; padding:20px 24px 16px; }
    .pl-logo img{ display:inline-block; max-width:190px; max-height:56px; width:auto; height:auto; object-fit:contain; }

    .pl-head h1{ margin:0; padding:10px 20px; font-size:13px; font-weight:700; letter-spacing:1.4px; text-transform:uppercase;
                 text-align:center; color:#fff; background:linear-gradient(135deg,#ef4444,#b91c1c); }

    .pl-body{ padding:18px 20px 16px; }

    .pl-vehicle{ text-align:center; margin-bottom:14px; }
    .pl-vehicle small{ display:block; font-size:11px; letter-spacing:.8px; text-transform:uppercase; color:#94a3b8; }
    .pl-vname{ margin-top:3px; font-size:22px; font-weight:800; line-height:1.25; color:#0f172a; word-break:break-word; }
    .pl-plate{ display:inline-block; margin-top:6px; padding:2px 10px; border-radius:999px; background:#f1f5f9;
               font-size:12px; font-weight:600; color:#475569; }

    .pl-grid{ display:flex; gap:10px; }
    .pl-tile{ flex:1; min-width:0; padding:10px 12px; border:1px solid #e5e9f0; border-radius:12px; background:#fafbfc; }
    .pl-tile small{ display:block; font-size:11px; letter-spacing:.6px; text-transform:uppercase; color:#94a3b8; }
    .pl-tile b{ display:block; margin-top:3px; font-size:14px; font-weight:700; color:#0f172a; word-break:break-word; }
    .pl-tile .pl-exp{ display:inline-block; margin-left:4px; padding:0 6px; border-radius:999px; background:#fee2e2;
                      font-size:10px; font-weight:700; color:#b91c1c; text-transform:uppercase; vertical-align:middle; }

    .pl-amount{ margin:14px 0 0; padding:12px; text-align:center; border-radius:12px; background:#fef2f2; border:1px solid #fecaca;
                font-size:30px; font-weight:800; line-height:1.1; color:#b91c1c; }
    .pl-amount small{ display:block; margin-bottom:4px; font-size:11px; font-weight:700; letter-spacing:.8px; text-transform:uppercase; color:#ef4444; }

    .pl-btn{ display:block; width:100%; margin-top:14px; padding:14px; border:0; border-radius:12px; font-size:16px; font-weight:700;
             color:#fff; background:#dc2626; cursor:pointer; text-align:center; text-decoration:none; box-shadow:0 6px 16px rgba(220,38,38,.28); }
    .pl-btn:hover{ background:#b91c1c; }
    .pl-btn-bkash{ background:#e2136e; box-shadow:0 6px 16px rgba(226,19,110,.28); }
    .pl-btn-bkash:hover{ background:#b80f59; }
    .pl-note{ margin-top:10px; font-size:12px; color:#94a3b8; text-align:center; }

    /* result page */
    .pl-row{ display:flex; justify-content:space-between; gap:12px; padding:10px 0; border-bottom:1px dashed #e2e8f0; font-size:14px; }
    .pl-row span:first-child{ color:#64748b; }
    .pl-row span:last-child{ font-weight:600; text-align:right; }
    .pl-icon{ width:64px; height:64px; margin:6px auto 10px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:34px; }
    .pl-ok{ background:#dcfce7; color:#16a34a; } .pl-fail{ background:#fee2e2; color:#dc2626; }
    .pl-msg{ text-align:center; font-size:16px; font-weight:600; }
</style>
