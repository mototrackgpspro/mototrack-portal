<style>
    .staff-cards { display: flex; flex-wrap: wrap; gap: 16px; margin-bottom: 20px; }
    .staff-card { flex: 1 1 180px; background: #fff; border-radius: 10px; padding: 18px 20px; box-shadow: 0 1px 4px rgba(0,0,0,.08); border-top: 4px solid #d32f2f; }
    .staff-card .n { font-size: 30px; font-weight: 700; line-height: 1.1; }
    .staff-card .t { font-size: 12px; text-transform: uppercase; letter-spacing: .5px; color: #777; margin-top: 4px; }
    .staff-card a { color: inherit; text-decoration: none; }
    .staff-filter { display: flex; flex-wrap: wrap; gap: 8px; align-items: flex-end; }
    .staff-filter .form-group { margin: 0; }
    .staff-filter label { font-size: 12px; color: #666; display: block; margin-bottom: 2px; }
    .badge-paid { background: #2e7d32; }
    .badge-due { background: #d32f2f; }
    .badge-state { background: #607d8b; }
    .badge-exp { background: #d32f2f; }
    .badge-soon { background: #ef8f00; }
    .badge-ok { background: #2e7d32; }
    .dot { display: inline-block; width: 10px; height: 10px; border-radius: 50%; background: #d32f2f; }
    .dot.on { background: #2e7d32; }
    .staff-icons { display: flex; flex-wrap: wrap; gap: 8px; }
    .staff-icons label { border: 2px solid #eee; border-radius: 8px; padding: 6px; cursor: pointer; margin: 0; }
    .staff-icons input { display: none; }
    .staff-icons input:checked + img { outline: 3px solid #d32f2f; outline-offset: 3px; border-radius: 4px; }
    .staff-icons img { width: 36px; height: 36px; object-fit: contain; }
    .staff-muted { color: #888; }
    .staff-dl dt { color: #777; font-weight: normal; }
    .staff-dl dd { margin-bottom: 8px; font-weight: 600; }
    .staff-actions { text-align: right !important; white-space: nowrap !important; }
    a.staff-btn, a.staff-btn:visited { display: inline-flex !important; align-items: center; gap: 6px; height: 30px; padding: 0 12px !important;
        font-size: 12px !important; font-weight: 600 !important; line-height: 30px !important; border-radius: 6px !important;
        border: 0 !important; color: #fff !important; text-decoration: none !important; margin-left: 6px;
        box-shadow: 0 2px 4px rgba(0,0,0,.15); transition: transform .1s ease, filter .15s ease; vertical-align: middle; }
    a.staff-btn:hover, a.staff-btn:focus { filter: brightness(.9); transform: translateY(-1px); color: #fff !important; }
    a.staff-btn i { font-size: 13px !important; color: #fff !important; margin: 0 !important; }
    a.staff-btn-edit { background: #1976d2 !important; }   /* blue   */
    a.staff-btn-pay  { background: #2e7d32 !important; }   /* green  */
    a.staff-btn-view { background: #6a1b9a !important; }   /* purple */
</style>
