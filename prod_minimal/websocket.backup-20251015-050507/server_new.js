const express = require('express');
const http = require('http');
const socketIo = require('socket.io');
const cors = require('cors');

const config = require('./config');
const { handleSocketEvents, deviceCache } = require('./socketHandlers');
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

const io = socketIo(server, {
    cors: {
        origin: config.corsOrigins,
        methods: ['GET', 'POST'],
        credentials: true
    }
});

app.use(express.json());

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
                console.log(`🔄 推送配置预览至设备房间 ${roomName}: config_id=${cfgId}, supplier=${supplierCount}, merchant=${merchantCount}`);
            }
        } catch (e) {
            console.warn('⚠️ 推送配置预览失败（不中断抽奖）:', e && e.message ? e.message : e);
        }

        // 设置设备占用状态
        const orderAmount = typeof amount === 'number' ? amount : parseFloat(amount || 0) || 0;
        const userInfo = {
            device_id,
            user_id: user_id || openid || 'user_php',
            openid: openid || 'wx_php',
            game_type: 'lottery',
            config_id: cfgId,
            order_id: order_id || 'ORDER_FROM_PHP',
            order_amount: orderAmount,
            socket_id: null,
            joined_at: new Date()
        };
        console.log(`🎮 接收到抽奖请求: device=${device_id}, user=${userInfo.user_id}, config=${cfgId}`);
        setDeviceBusy(device_id, userInfo);

        // 组装并广播抽奖启动事件
        const payload = {
            device_id,
            order_id: userInfo.order_id,
            user_id: userInfo.user_id,
            openid: userInfo.openid,
            amount: orderAmount,
            order_amount: orderAmount,
            lottery_type,
            config_id: cfgId,
            game_type: 'lottery',
            user_name,
            timestamp: Date.now()
        };

        console.log(`🎮 接收到抽奖请求: device=${device_id}, config=${cfgId}, order=${userInfo.order_id}, amount=${orderAmount}`);
        io.to(roomName).emit('lottery_start', payload);
        console.log(`📤 已推送 lottery_start 到房间 ${roomName}`);

        return res.json({ success: true, message: 'lottery_start emitted', room: roomName, config_id: cfgId });
    } catch (error) {
        console.error('❌ 处理抽奖启动请求失败:', error);
        return res.status(500).json({ success: false, message: error.message || 'server error' });
    }
}

app.post('/api/start-lottery', handleStartLottery);
app.post('/lottery-start', handleStartLottery);

// Socket连接处理
io.on('connection', (socket) => {
    console.log(`🔗 新连接: ${socket.id} (来自 ${socket.handshake.address})`);
    
    // 处理所有Socket事件
    handleSocketEvents(io, socket);
});

// 启动服务器
const PORT = config.port;
server.listen(PORT, () => {
    console.log(`🚀 WebSocket服务器启动成功！`);
    console.log(`📡 端口: ${PORT}`);
    console.log(`🌐 CORS允许来源: ${Array.isArray(config.corsOrigins) ? config.corsOrigins.join(', ') : config.corsOrigins}`);
    console.log(`📊 服务器状态: http://127.0.0.1:${PORT}/health`);
    console.log(`⏰ 启动时间: ${new Date().toISOString()}`);
    
    // 在 Socket.IO 工作前预热设备配置缓存
    preloadDeviceConfigs().catch((e) => console.error('❌ 预热任务异常:', e));
    
    // 启动心跳检查服务（仅监控超时，不主动发送）
    startHeartbeatCheck(io, updateDeviceOnlineStatus);
    console.log(`💓 心跳监控服务已启动 (客户端主动发送模式)`);
});

// 移除旧的定期清理代码，已在 deviceManager 中实现

// 优雅关闭
process.on('SIGTERM', () => {
    console.log('🛑 收到SIGTERM信号，准备关闭服务器...');
    server.close(() => {
        console.log('✅ 服务器已关闭');
        process.exit(0);
    });
});

process.on('SIGINT', () => {
    console.log('🛑 收到SIGINT信号，准备关闭服务器...');
    server.close(() => {
        console.log('✅ 服务器已关闭');
        process.exit(0);
    });
});

module.exports = { app, server, io };