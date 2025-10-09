// 简易模拟器：以指定设备ID注册到本地 WebSocket 并发送心跳
// 用法：WS_URL=http://127.0.0.1:3001 DEVICE_ID=DEV_TEST_DEFAULT node ws_dev_register.js

const io = require('socket.io-client');

const WS_URL = process.env.WS_URL || 'http://127.0.0.1:3001';
const DEVICE_ID = process.env.DEVICE_ID || 'DEV_TEST_DEFAULT';

console.log('Connecting to:', WS_URL);
console.log('Using DEVICE_ID:', DEVICE_ID);

const socket = io(WS_URL, {
  transports: ['websocket', 'polling'],
  reconnection: false,
});

function log(event, payload) {
  console.log(`[${new Date().toISOString()}] ${event}:`, typeof payload === 'string' ? payload : JSON.stringify(payload));
}

socket.on('connect', () => {
  log('connect', { id: socket.id });

  // 注册设备
  const devicePayload = { device_id: DEVICE_ID, device_type: 'android', platform: 'Android', force_test: true };
  log('emit:device_register', devicePayload);
  socket.emit('device_register', devicePayload);

  // 少许延迟后发送心跳
  setTimeout(() => {
    const hb = { device_id: DEVICE_ID, timestamp: Date.now(), connection_quality: '良好' };
    log('emit:heartbeat', hb);
    socket.emit('heartbeat', hb);
  }, 500);

  // 2秒后关闭
  setTimeout(() => {
    log('done', 'closing');
    try { socket.close(); } catch (_) {}
    process.exit(0);
  }, 2000);
});

socket.on('device_register_response', (data) => log('device_register_response', data));
socket.on('connect_error', (err) => log('connect_error', err && err.message ? err.message : err));
socket.on('error', (err) => log('error', err));
socket.on('disconnect', (reason) => log('disconnect', reason));