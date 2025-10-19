const express = require('express');
const http = require('http');
const socketIo = require('socket.io');
const cors = require('cors');

const config = require('./config');
const { handleSocketEvents, deviceCache } = require('./socketHandlers');
const { getAllQueueStatus, clearDeviceQueue } = require('./queueManager');
const db = require('./database');
const { devices, deviceRooms, setDeviceBusy, releaseDevice, isDeviceBusy, getDeviceStatus, startHeartbeatCheck } = require('./deviceManager');
const { updateDeviceOnlineStatus, getDeviceConfigId, getProfitConfigPreview } = require('./database');

const app = express();
const server = http.createServer(app);

// 配置CORS
app.use(cors({
    origin: config.corsOrigins,
    credentials: true
}));

// ✅ 统一服务端 Socket.IO 初始化，打开 EIO3 兼容并指定路径/传输
const io = socketIo(server, {
    cors: {
        origin: config.corsOrigins,
        methods: ['GET', 'POST'],
        credentials: true
    },
    // 兼容旧版 Android Java 客户端（engine.io v3）
    allowEIO3: true,
    // 明确设置传输与心跳参数（来自 config.socketOptions 或默认值）
    transports: (config.socketOptions && config.socketOptions.transports) ? config.socketOptions.transports : ['websocket', 'polling'],
    pingInterval: (config.socketOptions && config.socketOptions.pingInterval) ? config.socketOptions.pingInterval : 25000,
    pingTimeout: (config.socketOptions && config.socketOptions.pingTimeout) ? config.socketOptions.pingTimeout : 120000,
    connectionStateRecovery: (config.socketOptions && config.socketOptions.connectionStateRecovery) ? config.socketOptions.connectionStateRecovery : { maxDisconnectionDuration: 120000, skipMiddlewares: true },
    perMessageDeflate: (config.socketOptions && typeof config.socketOptions.perMessageDeflate !== 'undefined') ? config.socketOptions.perMessageDeflate : false,
    // 服务端统一路径（与客户端 BuildConfig.SOCKET_PATH 保持一致）
    path: '/socket.io/'
});

// 获取设备队列状态的API
app.get('/api/queue-status', (req, res) => {
    try {
        const queueStatus = getAllQueueStatus();
        return res.json({ 
            success: true, 
            data: queueStatus,
            timestamp: new Date().toISOString()
        });
    } catch (error) {
        console.error('❌ 获取队列状态失败:', error);
        return res.status(500).json({ success: false, message: error.message || 'server error' });
    }
});

// 清空设备队列的API（紧急情况使用）
app.post('/api/clear-device-queue', (req, res) => {
    try {
        const { device_id } = req.body || {};
        if (!device_id) {
            return res.status(400).json({ success: false, message: '缺少 device_id' });
        }
        
        clearDeviceQueue(device_id);
        console.log(`🧹 管理员清空设备${device_id}队列`);
        
        return res.json({ 
            success: true, 
            message: `设备${device_id}队列已清空`
        });
    } catch (error) {
        console.error('❌ 清空设备队列失败:', error);
        return res.status(500).json({ success: false, message: error.message || 'server error' });
    }
});

app.use(express.json());
app.use(express.urlencoded({ extended: true }));

// 基础路由
app.get('/', (req, res) => {
    res.json({ 
        message: 'TV Game WebSocket Server',
        status: 'running',
        timestamp: new Date().toISOString()
    });
});

// 健康检查端点
app.get('/health', (req, res) => {
    res.json({
        status: 'healthy',
        uptime: process.uptime(),
        timestamp: new Date().toISOString()
    });
});

// 获取在线设备信息 - 给后端管理系统使用
app.get('/devices', (req, res) => {
    try {
        const onlineDevices = [];
        
        // 将devices Map转换为数组格式
        for (const [socketId, deviceInfo] of devices.entries()) {
            onlineDevices.push({
                device_id: deviceInfo.device_id,
                connected_at: deviceInfo.registered_at.toISOString(),
                last_heartbeat: deviceInfo.last_heartbeat.toISOString(),
                device_type: deviceInfo.device_type || 'unknown',
                socket_id: socketId,
                device_name: deviceInfo.device_name || ''
            });
        }
        
        res.json({
            success: true,
            count: onlineDevices.length,
            devices: onlineDevices,
            timestamp: new Date().toISOString()
        });
        
        console.log(`📊 返回在线设备信息: ${onlineDevices.length}台设备`);
    } catch (error) {
        console.error('❌ 获取设备信息失败:', error);
        res.status(500).json({
            success: false,
            error: error.message,
            devices: []
        });
    }
});

// --- 启动时全量预热设备缓存 ---
async function preloadDeviceConfigs() {
    console.log('🚀 开始预热设备配置缓存...');
    let connection;
    try {
        connection = await db.pool.getConnection();
        const [rows] = await connection.execute("SELECT device_id, config_id FROM fa_device WHERE config_id IS NOT NULL");
        let loaded = 0;
        for (const row of rows) {
            const device_id = row.device_id;
            const config_id_raw = row.config_id;
            const config_id = config_id_raw === null ? null : parseInt(config_id_raw, 10);
            if (!config_id || Number.isNaN(config_id)) continue;
            const [cfgRows] = await connection.execute("SELECT config_data FROM fa_profit_config WHERE id = ?", [config_id]);
            if (cfgRows && cfgRows[0]) {
                let config;
                try {
                    config = JSON.parse(cfgRows[0].config_data || '{}');
                } catch (_) {
                    config = {};
                }
                const supplierCount = (config && config.prizes && config.prizes.supplier && Array.isArray(config.prizes.supplier.data)) ? config.prizes.supplier.data.length : 0;
                const merchantCount = (config && config.prizes && config.prizes.merchant && Array.isArray(config.prizes.merchant.data)) ? config.prizes.merchant.data.length : 0;
                const totalCount = supplierCount + merchantCount;
                deviceCache[device_id] = {
                    config_id,
                    config,
                    updated_at: new Date(),
                };
                loaded++;
                console.log(`✅ 预热设备缓存 ${device_id} → 配置ID=${config_id} (奖品${totalCount}项)`);
            }
        }
        console.log(`🚀 预热完成，共加载 ${loaded} 台设备。`);
    } catch (err) {
        // 若出现字段错误（例如目标库缺少 config_id 列），给出明确提示但不阻断服务启动
        if (err && err.code === 'ER_BAD_FIELD_ERROR') {
            console.warn('⚠️ fa_device 表缺少 config_id 列，跳过预热。', err.sqlMessage || err.message);
        } else {
            console.error('❌ 预热设备配置缓存失败:', err);
        }
    } finally {
        if (connection) connection.release();
    }
}

// 抽奖启动HTTP入口（兼容两种路径）
async function handleStartLottery(req, res) {
    try {
        const { device_id, config_id, order_id, amount, user_id, openid, lottery_type = 1, user_name = '' } = req.body || {};

        if (!device_id) {
            return res.status(400).json({ success: false, message: '缺少device_id' });
        }

        // 查找设备房间
        const roomName = deviceRooms.get(device_id) || `device_${device_id}`;

        // 辅助：按设备ID查找设备信息
        const getDeviceInfoByDeviceId = (deviceId) => {
            for (const [, info] of devices.entries()) {
                if (info && info.device_id === deviceId) return info;
            }
            return null;
        };

        const devInfo = getDeviceInfoByDeviceId(device_id);
        let cfgId = parseInt(config_id, 10);
        if (Number.isNaN(cfgId) || cfgId <= 0) {
            const boundCfg = devInfo && devInfo.config_id ? devInfo.config_id : (await getDeviceConfigId(device_id));
            cfgId = boundCfg || 26; // 最终回退到26
        }

        // 推送分润配置预览，保证前端一致
        try {
            const preview = await getProfitConfigPreview(cfgId);
            if (preview) {
                io.to(roomName).emit('config_preview', preview);
                const supplierCount = (preview.prizes && preview.prizes.supplier && Array.isArray(preview.prizes.supplier.data)) ? preview.prizes.supplier.data.length : 0;
                const merchantCount = (preview.prizes && preview.prizes.merchant && Array.isArray(preview.prizes.merchant.data)) ? preview.prizes.merchant.data.length : 0;
                const totalCount = supplierCount + merchantCount;
                console.log(`📦 已推送分润配置预览（配置ID=${cfgId}，奖品${totalCount}项）到房间 ${roomName}`);
            }
        } catch (e) {
            console.warn('⚠️ 获取分润配置预览失败：', e.message);
        }

        // 将抽奖请求广播到指定设备房间
        io.to(roomName).emit('lottery_start', {
            device_id,
            config_id: cfgId,
            order_id,
            amount,
            user_id,
            openid,
            lottery_type,
            user_name,
            timestamp: new Date().toISOString()
        });

        return res.json({ success: true, message: 'lottery start pushed', device_id, config_id: cfgId });
    } catch (error) {
        console.error('❌ 抽奖启动失败:', error);
        return res.status(500).json({ success: false, message: error.message || 'server error' });
    }
}

// 兼容旧接口路径
app.post('/api/start-lottery', handleStartLottery);
app.post('/lottery-start', handleStartLottery);

// Socket.IO 连接事件
io.on('connection', (socket) => {
    console.log(`⚡ 客户端连接: ${socket.id}`);

    // 绑定事件处理
    handleSocketEvents(io, socket);

    socket.on('disconnect', (reason) => {
        console.log(`👋 客户端断开: ${socket.id}，原因: ${reason}`);
    });
});

const PORT = config.port;
server.listen(PORT, '0.0.0.0', () => {
    console.log(`🚀 WebSocket 服务器启动在端口 ${PORT}`);
    console.log('🔧 CORS Origins:', config.corsOrigins);
    console.log('🔧 Socket Options:', {
        transports: (config.socketOptions && config.socketOptions.transports) ? config.socketOptions.transports : ['websocket', 'polling'],
        pingInterval: (config.socketOptions && config.socketOptions.pingInterval) ? config.socketOptions.pingInterval : 25000,
        pingTimeout: (config.socketOptions && config.socketOptions.pingTimeout) ? config.socketOptions.pingTimeout : 120000,
        path: '/socket.io/'
    });

    // 启动心跳检查
    try {
        startHeartbeatCheck(io);
        console.log('❤️ 心跳检查已启动');
    } catch (e) {
        console.warn('⚠️ 启动心跳检查失败：', e.message);
    }

    // 启动时预热配置缓存
    preloadDeviceConfigs().catch(err => console.warn('⚠️ 预热失败：', err.message));
});

process.on('uncaughtException', (err) => {
    console.error('❌ 未捕获异常:', err);
});

process.on('unhandledRejection', (reason, promise) => {
    console.error('❌ 未处理的 Promise 拒绝:', reason);
});

process.on('SIGTERM', () => {
    console.log('🛑 收到 SIGTERM，准备关闭服务器...');
    server.close(() => {
        console.log('✅ 服务器已关闭');
        process.exit(0);
    });
});

process.on('SIGINT', () => {
    console.log('🛑 收到 SIGINT（Ctrl+C），准备关闭服务器...');
    server.close(() => {
        console.log('✅ 服务器已关闭');
        process.exit(0);
    });
});

module.exports = { app, server, io };

// 额外管理接口：清除设备忙碌/状态（用于紧急恢复）
app.post('/api/clear-device-status', (req, res) => {
    try {
        const { device_id } = req.body || {};
        if (!device_id) {
            return res.status(400).json({ success: false, message: '缺少 device_id' });
        }
        releaseDevice(device_id);
        return res.json({ success: true, message: `设备 ${device_id} 状态已清除` });
    } catch (error) {
        return res.status(500).json({ success: false, message: error.message || 'server error' });
    }
});

// 广播测试接口
app.post('/api/broadcast', (req, res) => {
    try {
        const { event = 'test_event', payload = {} } = req.body || {};
        io.emit(event, payload);
        return res.json({ success: true, message: 'broadcasted', event });
    } catch (error) {
        return res.status(500).json({ success: false, message: error.message || 'server error' });
    }
});