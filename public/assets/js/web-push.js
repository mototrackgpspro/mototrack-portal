(function () {
    'use strict';

    if (!('Notification' in window)) {
        return;
    }

    var FAVICON = app.urls.asset + 'images/push-icon.png';

    // Replaces app.js Notifications (loaded before this file): the web app's own alert popups now use
    // the MotoTrack favicon (was the map marker icon) and a tag. A push for the same alert uses the same
    // tag (mt-event-{id}), so the browser keeps ONE notification instead of two.
    window.Notifications = function () {
        this.notify = function (title, body, icon, tag) {
            if (Notification.permission !== 'granted') {
                return;
            }

            var options = { body: body || '', icon: icon || FAVICON };

            if (tag) {
                options.tag = tag;
            }

            try {
                var notification = new Notification(title, options);
                notification.onclick = function () { window.focus(); };
            } catch (e) {}
        };
    };

    if (!('serviceWorker' in navigator)) {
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

                // push while the page is open & focused: always the favicon, same tag as the app popup
                messaging.onMessage(function (payload) {
                    var title = payload.notification ? payload.notification.title : 'Notification';
                    var body = payload.notification ? payload.notification.body : '';
                    var tag = payload.data && payload.data.notification_tag ? payload.data.notification_tag : null;

                    new window.Notifications().notify(title, body, FAVICON, tag);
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

                        // use OUR service worker; without this Firebase registers a second one
                        // (firebase-cloud-messaging-push-scope) and every push is shown twice
                        return removeExtraFirebaseWorkers(registration).then(function () {
                            return messaging.getToken({
                                vapidKey: config.vapidKey,
                                serviceWorkerRegistration: registration,
                            });
                        });
                    })
                    .then(function (currentToken) {
                        if (!currentToken) {
                            return;
                        }

                        console.log('[WebPush] Token obtained:', currentToken.substring(0, 20) + '...');
                        sendTokenToServer(currentToken, config);
                    });
            })
            .catch(function (err) {
                console.error('[WebPush] Service worker registration failed:', err);
            });
    }

    // unregister the default Firebase worker left over from before, so only one worker receives pushes
    function removeExtraFirebaseWorkers(keep) {
        if (!navigator.serviceWorker.getRegistrations) {
            return Promise.resolve();
        }

        return navigator.serviceWorker.getRegistrations()
            .then(function (registrations) {
                return Promise.all(registrations
                    .filter(function (r) {
                        return r !== keep && r.scope.indexOf('firebase-cloud-messaging-push-scope') !== -1;
                    })
                    .map(function (r) {
                        console.log('[WebPush] Removing extra service worker:', r.scope);
                        return r.unregister();
                    }));
            })
            .catch(function () {});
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