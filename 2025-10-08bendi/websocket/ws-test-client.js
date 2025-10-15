// Quick Socket.IO connectivity test client
// Connects to local server and reports connect or connect_error

const io = require('socket.io-client');

const URL = process.env.WS_URL || 'http://127.0.0.1:3001';
const PATH = process.env.WS_PATH || '/socket.io/';

console.log(`Testing Socket.IO connection to ${URL} with path ${PATH}`);

const socket = io(URL, {
  path: PATH,
  transports: ['websocket', 'polling'],
  reconnection: false,
  timeout: 8000,
});

socket.on('connect', () => {
  console.log('✅ Connected, socket.id =', socket.id);
  process.exit(0);
});

socket.on('connect_error', (err) => {
  console.error('❌ connect_error:', err && err.message ? err.message : err);
  process.exit(1);
});

socket.on('error', (err) => {
  console.error('❌ error:', err && err.message ? err.message : err);
});

setTimeout(() => {
  console.log('⏱️ Timeout reached. connected =', socket.connected);
  process.exit(socket.connected ? 0 : 2);
}, 10000);