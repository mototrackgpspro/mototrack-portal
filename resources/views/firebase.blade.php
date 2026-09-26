<script src="https://www.gstatic.com/firebasejs/7.23.0/firebase.js"></script>
<script>
    var firebaseConfig = {
        apiKey: "AIzaSyCLGzys-u-HcHHM4jkqLfA2QVrkQb-mUSo",
        authDomain: "mototrackmainserver.firebaseapp.com",
        databaseURL: "https://mototrackmainserver-default-rtdb.firebaseio.com",
        projectId: "mototrackmainserver",
        storageBucket: "mototrackmainserver.firebasestorage.app",
        messagingSenderId: "977871972384",
        appId: "1:977871972384:web:061bbec4ddbb828d067445",
        measurementId: "G-W668DDY9BW"

    };

      

    firebase.initializeApp(firebaseConfig);
    const messaging = firebase.messaging();

    function initFirebaseMessagingRegistration() {
            messaging
            .requestPermission()
            .then(function () {
                return messaging.getToken()
            })

            .then(function(token) {
                console.log(token);

                $.ajaxSetup({
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    }
                });

                $.ajax({
                    url: '{{ route("save-token") }}',
                    type: 'POST',
                    data: {
                        token: token
                    },

                    dataType: 'JSON',
                    success: function (response) {
                        alert('Token saved successfully.');
                    },

                    error: function (err) {
                        console.log('User Chat Token Error'+ err);
                    },

                });

  

            }).catch(function (err) {
                console.log('User Chat Token Error'+ err);
            });

     }  

      

    messaging.onMessage(function(payload) {
        const noteTitle = payload.notification.title;
        const noteOptions = {
            body: payload.notification.body,
            icon: payload.notification.icon,
        };

        new Notification(noteTitle, noteOptions);

    });
</script>