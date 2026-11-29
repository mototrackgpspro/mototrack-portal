var dotenv = require('dotenv');

dotenv.config({ path: '../.env' });

var redis_host = process.env.REDIS_HOST || '127.0.0.1';
var redis_port = process.env.REDIS_PORT || 6379;
var socket_port = process.env.SOCKET_PORT || 9002;

var http = require('http');
var ioServer = require('socket.io');
var io = new ioServer();

// MotoTrack: Redis can be on another server with a password (REDIS_PASSWORD). Without it the socket got
// "NOAUTH" and the live map stopped updating. No password set (or "null") = connect without one, as before.
// Only for a Redis on another server: a local Redis is used exactly as before (no password sent).
var redis_local = ['127.0.0.1', 'localhost', '::1'].indexOf(String(redis_host).toLowerCase()) !== -1;
var redis_password = process.env.REDIS_PASSWORD;
if (redis_local || !redis_password || redis_password === 'null') {
    redis_password = undefined;
}

var redis = require('ioredis')({ port: redis_port, host: redis_host, password: redis_password });

redis.on('error', function(err) {
    console.log('Redis error:', err.message);
});

var httpServer;

try {
    httpServer = http.createServer();

    // SOCKET_HOST is set only by the local Docker setup; elsewhere it stays on 127.0.0.1
    httpServer.listen(socket_port, process.env.SOCKET_HOST || '127.0.0.1');

    io.attach(httpServer);

    console.log(
        'Socket.IO server running on 127.0.0.1:' + socket_port
    );
} catch (err) {
    console.log(err.message);
}

io.sockets.on('connection', function(socket) {
    socket.on('join', function(room) {
        socket.join(room);
    });
});

redis.psubscribe('*', function(err, count) {
    if (err) {
        console.log('Redis subscribe error:', err.message);
    }
});

redis.on('pmessage', function(subscribed, channel, message) {
    try {
        message = JSON.parse(message);

        io.sockets.in(channel).emit(
            message.event,
            message.data
        );
    } catch (err) {
        console.log('Redis message error:', err.message);
    }
});