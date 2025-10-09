// WebSocket 事件批量测试脚本
// 运行：$env:WS_URL='http://127.0.0.1:3001'; node websocket/test_suite.js

const io = require('socket.io-client');

const WS_URL = process.env.WS_URL || 'http://127.0.0.1:3001';
console.log('Connecting to:', WS_URL);

const socket = io(WS_URL, {
  transports: ['websocket', 'polling'],
  reconnection: false,
});

function log(event, payload) {
  console.log(`[${new Date().toISOString()}] ${event}:`, typeof payload === 'string' ? payload : JSON.stringify(payload));
}

socket.on('connect', () => {
  log('connect', { id: socket.id });

  // 1) 设备注册
  const devicePayload = { device_id: 'DEV_TEST_001' };
  log('emit:device_register', devicePayload);
  socket.emit('device_register', devicePayload);

  // 2) 用户加入
  const userPayload = { user_id: 'U_TEST_001' };
  log('emit:user_join', userPayload);
  socket.emit('user_join', userPayload);

  // 3) 后台注册
  const adminPayload = { admin_id: 'A_TEST_001' };
  log('emit:admin_register', adminPayload);
  socket.emit('admin_register', adminPayload);
});

socket.on('device_list_update', (data) => log('device_list_update', data));

socket.on('connect_error', (err) => log('connect_error', err.message || err));
socket.on('error', (err) => log('error', err));
socket.on('disconnect', (reason) => log('disconnect', reason));

setTimeout(() => {
  log('done', 'closing');
  socket.close();
  process.exit(0);
}, 5000);