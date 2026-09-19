(function () {
    'use strict';

    if (!('serviceWorker' in navigator)) {
        return;
    }

    if (!('Notification' in window)) {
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
                return;
            }

            initFirebase(config);
        })
        .catch(function () {
        });

    function initFirebase(config) {
        loadScript('https://www.gstatic.com/firebasejs/9.23.0/firebase-app-compat.js')
            .then(function () {
                return loadScript('https://www.gstatic.com/firebasejs/9.23.0/firebase-messaging-compat.js');
            })
            .then(function () {
                registerFirebase(config);
            })
            .catch(function () {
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
        navigator.serviceWorker
            .register(app.urls.asset + 'firebase-messaging-sw.js', { scope: app.urls.asset })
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
                        icon: payload.notification && payload.notification.icon ? payload.notification.icon : undefined,
                    };

                    if (typeof Notifications !== 'undefined') {
                        new Notifications().notify(title, options.body, options.icon);
                    } else if (Notification.permission === 'granted') {
                        new Notification(title, options);
                    }
                });

                return Notification.requestPermission()
                    .then(function (permission) {
                        if (permission !== 'granted') {
                            return null;
                        }

                        return messaging.getToken({ vapidKey: config.vapidKey });
                    })
                    .then(function (currentToken) {
                        if (!currentToken) {
                            return;
                        }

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
            .catch(function () {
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
        });
    }
})();