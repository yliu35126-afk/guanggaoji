const io = require('socket.io-client');

const url = process.env.WS_URL || 'http://127.0.0.1:3010';
console.log('Self-test connecting to:', url);

const socket = io(url, {
  transports: ['websocket', 'polling'],
  timeout: 5000,
});

socket.on('connect', () => {
  console.log('✅ self_test connected:', socket.id);
  socket.emit('admin_register', {});
  socket.disconnect();
});

socket.on('connect_error', (err) => {
  console.error('❌ self_test connect_error:', err && err.message ? err.message : err);
  process.exit(2);
});

setTimeout(() => {
  console.error('❌ self_test timeout: no connection within 5s');
  process.exit(3);
}, 5000);