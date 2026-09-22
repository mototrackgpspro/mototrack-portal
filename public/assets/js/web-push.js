(function () {
    'use strict';

    if (!('serviceWorker' in navigator)) {
        return;
    }

    if (!('Notification' in window)) {
        return;
    }

    var isSecureContext = window.isSecureContext || location.hostname === 'localhost' || location.hostname === '127.0.0.1';

    if (!isSecureContext) {
        console.warn('[WebPush] Disabled: requires HTTPS or localhost. Current origin: ' + location.origin);
        return;
    }

    fetch(app.urls.asset + 'web_push/config', {
        credentials: 'same-origin',
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
        }
    })
        .then(function (response) {
            return response.json();
        })
        .then(function (data) {
            if (!data || data.status !== 1 || !data.items) {
                return;
            }

            var config = data.items;

            if (!config.enabled || !config.apiKey || !config.vapidKey) {
                console.warn('[WebPush] Disabled: missing FCM config (enabled=' + config.enabled + ')');
                return;
            }

            initFirebase(config);
        })
        .catch(function (err) {
            console.error('[WebPush] Failed to load config:', err);
        });

    function initFirebase(config) {
        loadScript('https://www.gstatic.com/firebasejs/9.23.0/firebase-app-compat.js')
            .then(function () {
                return loadScript('https://www.gstatic.com/firebasejs/9.23.0/firebase-messaging-compat.js');
            })
            .then(function () {
                registerFirebase(config);
            })
            .catch(function (err) {
                console.error('[WebPush] Failed to load Firebase SDK:', err);
            });
    }

    function loadScript(src) {
        return new Promise(function (resolve, reject) {
            var script = document.createElement('script');
            script.src = src;
            script.onload = resolve;
            script.onerror = reject;
            document.head.appendChild(script);
        });
    }

    function registerFirebase(config) {
        var swUrl = app.urls.asset + 'firebase-messaging-sw.js';

        navigator.serviceWorker
            .register(swUrl, { scope: app.urls.asset })
            .then(function (registration) {
                var firebaseConfig = {
                    apiKey: config.apiKey,
                    authDomain: config.authDomain,
                    projectId: config.projectId,
                    storageBucket: config.storageBucket,
                    messagingSenderId: config.messagingSenderId,
                    appId: config.appId,
                };

                if (firebase.apps.length === 0) {
                    firebase.initializeApp(firebaseConfig);
                }

                const messaging = firebase.messaging();

                messaging.onMessage(function (payload) {
                    var title = payload.notification ? payload.notification.title : 'Notification';
                    var options = {
                        body: payload.notification ? payload.notification.body : '',
                        icon: payload.notification && payload.notification.icon ? payload.notification.icon : '/images/favicon.png',
                    };

                    if (typeof Notifications !== 'undefined') {
                        new Notifications().notify(title, options.body, options.icon);
                    } else if (Notification.permission === 'granted') {
                        new Notification(title, options);
                    }
                });

                return Notification.requestPermission()
                    .then(function (permission) {
                        if (permission === 'denied') {
                            console.warn('[WebPush] Notification permission denied. Reset in browser: Settings > Privacy > Notifications');
                            return null;
                        }

                        if (permission !== 'granted') {
                            console.warn('[WebPush] Notification permission not granted:', permission);
                            return null;
                        }

                        return messaging.getToken({ vapidKey: config.vapidKey });
                    })
                    .then(function (currentToken) {
                        if (!currentToken) {
                            return;
                        }

                        console.log('[WebPush] Token obtained:', currentToken.substring(0, 20) + '...');
                        sendTokenToServer(currentToken, config);

                        messaging.onTokenRefresh(function () {
                            messaging.getToken({ vapidKey: config.vapidKey })
                                .then(function (refreshedToken) {
                                    if (refreshedToken) {
                                        sendTokenToServer(refreshedToken, config);
                                    }
                                });
                        });
                    });
            })
            .catch(function (err) {
                console.error('[WebPush] Service worker registration failed:', err);
            });
    }

    function sendTokenToServer(token, config) {
        fetch(app.urls.asset + 'web_push/token', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
            },
            body: JSON.stringify({ token: token })
        }).then(function (response) {
            console.log('[WebPush] Token sent to server, status:', response.status);
        }).catch(function (err) {
            console.error('[WebPush] Failed to send token:', err);
        });
    }
})();