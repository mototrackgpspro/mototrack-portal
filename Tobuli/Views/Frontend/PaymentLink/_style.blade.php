<style>
    *{ box-sizing:border-box; }
    body{ margin:0; min-height:100vh; display:flex; align-items:center; justify-content:center; padding:16px;
          font-family:-apple-system,"Segoe UI",Roboto,"Noto Sans Bengali",Arial,sans-serif; background:#f5f6f8; color:#0f172a; }
    .pl-card{ width:100%; max-width:400px; background:#fff; border-radius:16px; overflow:hidden; box-shadow:0 12px 32px rgba(15,23,42,.12); }
    .pl-head{ text-align:center; background:#fff; }
    .pl-head img{ display:block; width:100%; height:auto; padding:18px 24px 10px; }
    .pl-head h1{ margin:0; padding:12px 20px; font-size:18px; color:#fff; background:linear-gradient(135deg,#ef4444,#b91c1c); }
    .pl-body{ padding:18px 20px; }
    .pl-row{ display:flex; justify-content:space-between; gap:12px; padding:10px 0; border-bottom:1px dashed #e2e8f0; font-size:14px; }
    .pl-row span:first-child{ color:#64748b; }
    .pl-row span:last-child{ font-weight:600; text-align:right; }
    .pl-amount{ margin:16px 0 4px; text-align:center; font-size:30px; font-weight:800; color:#b91c1c; }
    .pl-btn{ display:block; width:100%; margin-top:14px; padding:14px; border:0; border-radius:10px; font-size:16px; font-weight:700;
             color:#fff; background:#dc2626; cursor:pointer; text-align:center; text-decoration:none; }
    .pl-btn:hover{ background:#b91c1c; }
    .pl-note{ margin-top:10px; font-size:12px; color:#94a3b8; text-align:center; }
    .pl-icon{ width:64px; height:64px; margin:6px auto 10px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:34px; }
    .pl-ok{ background:#dcfce7; color:#16a34a; } .pl-fail{ background:#fee2e2; color:#dc2626; }
    .pl-msg{ text-align:center; font-size:16px; font-weight:600; }
</style>
