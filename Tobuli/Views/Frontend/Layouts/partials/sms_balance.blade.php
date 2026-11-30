{{-- SMS gateway balance, right after the notification bell. Admins only, hidden until SMS_BALANCE_API_KEY is set. --}}
@if (Auth::check() && Auth::user()->isAdmin() && config('services.sms_balance.key'))
<li class="nav-sms" id="navSmsBalance" data-url="{{ route('sms_balance.show') }}" style="display:none">
    <span class="nav-sms-badge" title="SMS balance"></span>
</li>

<style>
    .top-nav .main-nav > li.nav-sms{ align-self:center; padding:0 8px; }
    /* admin: same flex order as the bell, so it stays between the bell and the account menu */
    .admin-layout .top-nav .main-nav.has-bell > li.nav-sms{ order:1; }
    .nav-sms .nav-sms-badge{
        display:inline-block; padding:5px 10px; border-radius:12px; white-space:nowrap;
        background:#2f9e44; color:#fff; font-size:12px; font-weight:700; line-height:1.2;
    }
    .nav-sms.is-low .nav-sms-badge{ background:#e5484d; }
    .nav-sms.is-unknown .nav-sms-badge{ background:#8a94a6; }
    @media (max-width: 767px){ .top-nav .main-nav > li.nav-sms{ align-self:flex-start; padding:8px 16px; } }
</style>

<script>
(function () {
    var root = document.getElementById('navSmsBalance');
    if (!root || root.getAttribute('data-ready')) return;
    root.setAttribute('data-ready', '1');
    var badge = root.querySelector('.nav-sms-badge');

    function load() {
        fetch(root.getAttribute('data-url'), { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : null; })
            .catch(function () { return null; })
            .then(function (res) {
                var ok = !!(res && res.status === 1);
                badge.textContent = 'SMS ' + (ok ? res.balance : '--');
                badge.title = !ok ? 'SMS balance could not be loaded' : (res.low ? 'Low SMS balance' : 'SMS balance');
                root.classList.toggle('is-low', ok && res.low);
                root.classList.toggle('is-unknown', !ok);
                root.style.display = '';
            });
    }

    load();
    setInterval(load, 5 * 60 * 1000);
})();
</script>
@endif
