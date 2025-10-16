const express = require('express');
const http = require('http');
const socketIo = require('socket.io');
const cors = require('cors');
const axios = require('axios');
const mysql = require('mysql2/promise');
const config = require('./config');
const { updateDeviceOnlineStatus, verifyDevice: verifyDeviceDirect } = require('./database');
const { enqueueBindingTask } = require('./tasks/bindingTask');

// 全局生产级异常保护：避免未捕获异常导致进程退出（客户端表现为1005）
process.on('uncaughtException', (err) => {
    try {
        console.error('💥 [uncaughtException] 未捕获异常:', err && err.stack ? err.stack : err);
    } catch (_) {}
});
process.on('unhandledRejection', (reason, promise) => {
    try {
        console.error('💥 [unhandledRejection] 未处理的Promise拒绝:', reason);
    } catch (_) {}
});

const app = express();
const server = http.createServer(app);
// 线上通过 Nginx 反代，请信任代理头以正确获取客户端地址
app.set('trust proxy', true);

// MySQL数据库配置 - 从config.js获取
const dbConfig = config.database;

// 创建数据库连接池
const pool = mysql.createPool(dbConfig);

// 配置CORS - 从config.js获取
app.use(cors({
    origin: config.corsOrigins,
    credentials: true
}));

const io = socketIo(server, {
    cors: {
        origin: config.corsOrigins,
        methods: ['GET', 'POST'],
        credentials: true
    },
    // 统一通信规范：服务端固定使用 '/socket.io/'，线上通过 Nginx 反代 '/im/socket.io/'
    path: '/socket.io/',
    // 稳定性参数来自配置，可通过环境变量覆盖
    transports: (config.socketOptions && config.socketOptions.transports) || ['websocket', 'polling'],
    // 显式兼容 Engine.IO v3（Android 客户端与微信工具常见）
    allowEIO3: true,
    perMessageDeflate: (config.socketOptions && config.socketOptions.perMessageDeflate) || false,
    pingInterval: (config.socketOptions && config.socketOptions.pingInterval) || 25000,
    pingTimeout: (config.socketOptions && config.socketOptions.pingTimeout) || 120000,
    connectionStateRecovery: (config.socketOptions && config.socketOptions.connectionStateRecovery) || {
        maxDisconnectionDuration: 120000,
        skipMiddlewares: true
    }
});

app.use(express.json());

// 线上常驻健康检查与状态接口（不依赖调试开关）
app.get('/status', (req, res) => {
    try {
        res.json({
            success: true,
            server: 'TV Demo WebSocket Server',
            timestamp: new Date().toISOString(),
            connections: {
                total: (devices?.size || 0) + (users?.size || 0),
                devices: devices?.size || 0,
                users: users?.size || 0
            },
            rooms: Array.from(deviceRooms.keys())
        });
    } catch (e) {
        res.json({ success: true, timestamp: new Date().toISOString() });
    }
});

app.get('/health', (req, res) => {
    res.json({ status: 'ok', ts: new Date().toISOString() });
});

// 存储设备和用户连接信息
const devices = new Map(); // 设备连接信息
const users = new Map();   // 用户连接信息
const deviceRooms = new Map(); // 设备房间管理
const heartbeatWriteTs = new Map(); // 设备心跳写库时间戳限流
const heartbeatDbWriteTs = new Map(); // 直连数据库心跳写库时间戳限流

// 安全断开工具函数：避免使用强制关闭导致客户端 1005/no status rcvd
function safeDisconnect(socket, reason = 'server_initiated_close') {
    try {
        if (!socket) return;
        socket.emit('server_disconnect', { reason });
        socket.disconnect();
    } catch (e) {
        console.warn('⚠️ 安全断开失败（忽略继续）:', e && e.message ? e.message : e);
    }
}

// 数据库操作函数
async function saveOrderToDB(orderData) {
    const connection = await pool.getConnection();
    try {
        const {
            device_id,
            user_id,
            openid = '',
            prize_id = 0,
            prize_name = '',
            order_amount = 20.00, // 固定抽奖金额
            order_status = 1, // 1=已完成
            lottery_record_id
        } = orderData;

        const currentTime = Math.floor(Date.now() / 1000);
        
        const [result] = await connection.execute(
            `INSERT INTO fa_order (device_id, pay_user, openid, order_amount, balance, order_status, prize_id, prize_name, createtime, updatetime) 
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
            [device_id, user_id, openid, order_amount, 0.00, order_status, prize_id, prize_name, currentTime, currentTime]
        );
        
        console.log(`📦 订单保存成功: ID=${result.insertId}, 用户=${user_id}, openid=${openid}, 奖品=${prize_name}, 金额=${order_amount}`);
        return { success: true, order_id: result.insertId };
        
    } catch (error) {
        console.error('❌ 保存订单失败:', error);
        return { success: false, error: error.message };
    } finally {
        connection.release();
    }
}

// 更新订单奖品信息
async function updateOrderPrize(orderId, prizeInfo) {
    const connection = await pool.getConnection();
    try {
        const currentTime = Math.floor(Date.now() / 1000);
        
        await connection.execute(
            `UPDATE fa_order SET prize_id = ?, prize_name = ?, order_status = ?, updatetime = ? WHERE id = ?`,
            [prizeInfo.id || 0, prizeInfo.name || '未知奖品', 2, currentTime, orderId]
        );
        
        console.log(`🎁 订单奖品信息更新成功: 订单ID=${orderId}, 奖品=${prizeInfo.name}, 状态已更新为已完成(2)`);
        return { success: true };
        
    } catch (error) {
        console.error('❌ 更新订单奖品失败:', error);
        return { success: false, error: error.message };
    } finally {
        connection.release();
    }
}

// 获取抽奖金额配置
async function getLotteryAmount() {
    const connection = await pool.getConnection();
    try {
        const [rows] = await connection.execute(
            'SELECT value FROM fa_config WHERE name = "lottery_amount"'
        );
        return rows.length > 0 ? parseFloat(rows[0].value) : 20.00;
    } catch (error) {
        console.error('❌ 获取抽奖金额失败:', error);
        return 20.00; // 默认值
    } finally {
        connection.release();
    }
}

// 根据配置ID兜底选择一个有效奖品（优先供应商，其次商户）
async function resolveFallbackPrizeFromConfig(configId) {
    const connection = await pool.getConnection();
    try {
        const [rows] = await connection.execute(
            'SELECT config_data FROM fa_profit_config WHERE id = ? AND status = 1',
            [configId]
        );
        if (rows.length === 0 || !rows[0].config_data) {
            console.warn(`⚠️ 兜底奖品: 分润配置ID=${configId}不存在或无配置数据`);
            return null;
        }

        let data;
        try {
            data = JSON.parse(rows[0].config_data);
        } catch (e) {
            console.warn(`⚠️ 兜底奖品: 配置ID=${configId} 的 config_data 解析失败`, e && e.message ? e.message : e);
            return null;
        }

        const candidates = [];
        if (data && data.prizes) {
            if (data.prizes.supplier && Array.isArray(data.prizes.supplier.data)) {
                candidates.push(...data.prizes.supplier.data);
            }
            if (data.prizes.merchant && Array.isArray(data.prizes.merchant.data)) {
                candidates.push(...data.prizes.merchant.data);
            }
        }

        const firstValid = candidates.find(item => parseInt(item.id, 10) > 0);
        if (!firstValid) {
            console.warn(`⚠️ 兜底奖品: 配置ID=${configId} 未找到有效奖品条目`);
            return null;
        }

        const prizeId = parseInt(firstValid.id, 10);
        let prizeName = firstValid.name || firstValid.prize_name || '';

        if (!prizeName) {
            const [pRows] = await connection.execute(
                'SELECT prize_name FROM fa_prize WHERE id = ? AND status = 1',
                [prizeId]
            );
            if (pRows.length > 0) {
                prizeName = pRows[0].prize_name;
            }
        }

        return { id: prizeId, name: prizeName || '未命名奖品' };
    } catch (error) {
        console.warn('⚠️ 兜底奖品: 查询失败', error && error.message ? error.message : error);
        return null;
    } finally {
        connection.release();
    }
}

// 根据分润配置ID构建前端UI所需的奖品预览（合并供应商与商户）
async function buildUiPrizesFromConfig(configId) {
    const connection = await pool.getConnection();
    try {
        const [rows] = await connection.execute(
            'SELECT config_data FROM fa_profit_config WHERE id = ? AND status = 1',
            [configId]
        );
        if (!rows.length || !rows[0].config_data) {
            console.warn(`⚠️ UI兜底: 配置ID=${configId}不存在或无配置数据`);
            return { supplier: [], merchant: [], all: [] };
        }

        let data;
        try {
            data = JSON.parse(rows[0].config_data);
        } catch (e) {
            console.warn(`⚠️ UI兜底: 配置ID=${configId} 的 config_data 解析失败`, e && e.message ? e.message : e);
            return { supplier: [], merchant: [], all: [] };
        }

        const supplier = (data && data.prizes && data.prizes.supplier && Array.isArray(data.prizes.supplier.data)) ? data.prizes.supplier.data : [];
        const merchant = (data && data.prizes && data.prizes.merchant && Array.isArray(data.prizes.merchant.data)) ? data.prizes.merchant.data : [];
        const normalize = (arr) => (arr || []).map(item => ({
            id: parseInt(item.id, 10) || 0,
            name: item.name || item.prize_name || '',
            price: typeof item.price === 'number' ? item.price : (item.amount ? parseFloat(item.amount) : 0),
            image: item.image || item.pic || ''
        })).filter(p => p.id > 0);
        const s = normalize(supplier);
        const m = normalize(merchant);
        return { supplier: s, merchant: m, all: [...s, ...m] };
    } catch (error) {
        console.warn('⚠️ UI兜底: 查询失败', error && error.message ? error.message : error);
        return { supplier: [], merchant: [], all: [] };
    } finally {
        connection.release();
    }
}

// 获取设备绑定的角色用户（根据分润配置动态查询）
async function getDeviceRoleUsers(deviceId, profitConfig) {
    const connection = await pool.getConnection();
    try {
        // 首先获取设备表中的角色字段
        const [deviceRows] = await connection.execute(`
            SELECT d.sheng_daili_id, d.shi_daili_id, d.quxian_daili_id, 
                   d.shebei_goumaizhe_id, d.shebei_pushezhe_id, d.shiti_shangjia_id, d.jiangpin_gongyingshang_ids
            FROM fa_device d WHERE d.device_id = ?
        `, [deviceId]);
        
        if (deviceRows.length === 0) return {};
        
        const device = deviceRows[0];
        
        // 角色ID到设备字段的映射
        const roleFieldMapping = {
            1: null,  // 超级管理组 - 设备表无对应字段
            7: device.sheng_daili_id,     // 省代理
            8: device.shi_daili_id,       // 市代理
            9: device.quxian_daili_id,    // 区县代理
            10: device.shebei_goumaizhe_id,   // 设备购买者
            11: device.shebei_pushezhe_id,    // 设备铺设者
            12: device.shiti_shangjia_id,     // 实体商家
            13: device.jiangpin_gongyingshang_ids, // 奖品供应商（使用复数字段）
            14: null, // 游戏 - 设备表无对应字段
            15: null, // 运营团队 - 设备表无对应字段
            17: null, // 管理员 - 设备表无对应字段
        };
        
        // 根据分润配置中的角色构建返回结果
        const result = {};
        for (const [configKey, config] of Object.entries(profitConfig)) {
            const roleId = config.role_id;
            const deviceUserId = roleFieldMapping[roleId];
            
            // 只有当设备表中有绑定用户且用户ID > 0时，才分润给该角色
            if (deviceUserId && deviceUserId > 0) {
                result[configKey] = deviceUserId;
            }
            // 如果设备没有绑定该角色用户，就不加入result，不进行分润
        }
        
        console.log(`🔍 设备${deviceId}角色用户映射 (共${Object.keys(result).length}个角色):`, result);
        return result;
        
    } catch (error) {
        console.error('❌ 获取设备角色用户失败:', error);
        return {};
    } finally {
        connection.release();
    }
}

// 获取设备指定金额的分润配置（保留兼容性）
async function getProfitConfigByDeviceAndAmount(deviceId, lotteryAmount) {
    const connection = await pool.getConnection();
    try {
        // 1. 获取设备绑定的分润配置IDs
        const [deviceRows] = await connection.execute(
            'SELECT profit_config_ids FROM fa_device WHERE device_id = ?',
            [deviceId]
        );
        
        if (deviceRows.length === 0 || !deviceRows[0].profit_config_ids) {
            console.warn(`⚠️ 设备${deviceId}未绑定分润配置`);
            return null;
        }
        
        const profitConfigIds = JSON.parse(deviceRows[0].profit_config_ids);
        if (!Array.isArray(profitConfigIds) || profitConfigIds.length === 0) {
            console.warn(`⚠️ 设备${deviceId}分润配置ID数组为空`);
            return null;
        }
        
        // 2. 查询设备绑定的所有启用分润配置，再用两位小数进行金额匹配
        const [configRows] = await connection.execute(
            'SELECT id, config_name, lottery_amount, config_data FROM fa_profit_config WHERE id IN (' + 
            profitConfigIds.map(() => '?').join(',') + ') AND status = 1',
            [...profitConfigIds]
        );
        
        if (!configRows || configRows.length === 0) {
            console.warn(`⚠️ 设备${deviceId}绑定的分润配置均不可用或未找到`);
            return null;
        }
        
        const toFixed2 = (v) => Number(v).toFixed(2);
        const matched = configRows.find(row => toFixed2(row.lottery_amount) === toFixed2(lotteryAmount));
        if (!matched) {
            console.warn(`⚠️ 设备${deviceId}未找到金额为${lotteryAmount}的分润配置（按两位小数比较）`);
            return null;
        }
        
        const configData = JSON.parse(matched.config_data);
        
        // 3. 转换配置数据为分润角色映射
        const profitConfig = {};
        
        // 遍历config_data中的角色配置（排除prizes部分）
        Object.keys(configData).forEach(key => {
            if (key !== 'prizes' && configData[key].role_name && configData[key].amount !== undefined) {
                const roleData = configData[key];
                
                // 直接使用配置项的key作为角色标识，同时保存role_id
                if (parseFloat(roleData.amount) > 0) {
                    const roleAmount = parseFloat(roleData.amount);
                    
                    profitConfig[key] = {
                        role_id: roleData.role_id,
                        role_name: roleData.role_name,
                        amount: roleAmount // 统一使用decimal格式，不除以100
                    };
                }
            }
        });
        
        console.log(`✅ 根据金额${lotteryAmount}匹配到分润配置ID=${matched.id}`);
        return {
            config_id: matched.id,
            config_name: matched.config_name,
            lottery_amount: parseFloat(matched.lottery_amount),
            profit_config: profitConfig
        };
        
    } catch (error) {
        console.error(`❌ 获取设备${deviceId}分润配置失败:`, error);
        return null;
    } finally {
        connection.release();
    }
}

// 根据config_id获取设备分润配置（新增）
async function getProfitConfigById(deviceId, configId) {
    const connection = await pool.getConnection();
    try {
        // 1. 获取设备绑定的分润配置IDs
        const [deviceRows] = await connection.execute(
            'SELECT profit_config_ids FROM fa_device WHERE device_id = ?',
            [deviceId]
        );
        
        if (deviceRows.length === 0 || !deviceRows[0].profit_config_ids) {
            console.warn(`⚠️ 设备${deviceId}未绑定分润配置`);
            return null;
        }
        
        const profitConfigIds = JSON.parse(deviceRows[0].profit_config_ids);
        if (!Array.isArray(profitConfigIds) || profitConfigIds.length === 0) {
            console.warn(`⚠️ 设备${deviceId}分润配置ID数组为空`);
            return null;
        }
        
        console.log(`🔍 设备${deviceId}绑定的分润配置IDs:`, profitConfigIds);
        console.log(`🎯 验证config_id=${configId} (类型: ${typeof configId})`);
        
        // 2. 验证config_id是否在设备绑定的配置列表中
        // 处理字符串和数字的匹配问题
        const configIdNum = parseInt(configId);
        const configIdStr = String(configId);
        const isIncluded = profitConfigIds.includes(configIdNum) || profitConfigIds.includes(configIdStr);
        
        if (!isIncluded) {
            console.warn(`⚠️ 设备${deviceId}未绑定分润配置ID=${configId}, 绑定的配置: [${profitConfigIds.join(', ')}]`);
            return null;
        }
        
        // 3. 根据config_id直接查找分润配置
        const [configRows] = await connection.execute(
            'SELECT id, config_name, lottery_amount, config_data FROM fa_profit_config WHERE id = ? AND status = 1',
            [configId]
        );
        
        if (configRows.length === 0) {
            console.warn(`⚠️ 分润配置ID=${configId}不存在或已禁用`);
            return null;
        }
        
        const config = configRows[0];
        const configData = JSON.parse(config.config_data);
        
        // 4. 转换配置数据为分润角色映射
        const profitConfig = {};
        
        // 遍历config_data中的角色配置（排除prizes部分）
        Object.keys(configData).forEach(key => {
            if (key !== 'prizes' && configData[key].role_name && configData[key].amount !== undefined) {
                const roleData = configData[key];
                
                // 直接使用配置项的key作为角色标识，同时保存role_id
                if (parseFloat(roleData.amount) > 0) {
                    const roleAmount = parseFloat(roleData.amount);
                    
                    profitConfig[key] = {
                        role_id: roleData.role_id,
                        role_name: roleData.role_name,
                        amount: roleAmount // 统一使用decimal格式，不除以100
                    };
                }
            }
        });
        
        console.log(`✅ 获取设备${deviceId}分润配置ID=${configId}成功:`, profitConfig);
        return {
            config_id: config.id,
            config_name: config.config_name,
            lottery_amount: parseFloat(config.lottery_amount),
            profit_config: profitConfig
        };
        
    } catch (error) {
        console.error(`❌ 获取设备${deviceId}分润配置ID=${configId}失败:`, error);
        return null;
    } finally {
        connection.release();
    }
}

// 创建分润记录（支持config_id和金额两种方式）
async function createProfitRecords(orderId, deviceId, lotteryUserId, orderAmount, prizeInfo = null, configId = null) {
    const connection = await pool.getConnection();
    try {
        // 开启事务
        await connection.beginTransaction();
        
        let configResult = null;
        
        // 根据传入的configId或orderAmount获取分润配置
        if (configId) {
            // 优先使用config_id方式（新方式）
            configResult = await getProfitConfigById(deviceId, configId);
            if (!configResult) {
                console.warn(`⚠️ 设备${deviceId}分润配置ID=${configId}无效，跳过分润处理`);
                await connection.commit();
                return [];
            }
        } else {
            // 兼容原来的金额方式
            configResult = await getProfitConfigByDeviceAndAmount(deviceId, orderAmount);
            if (!configResult) {
                console.warn(`⚠️ 设备${deviceId}金额${orderAmount}无对应分润配置，跳过分润处理`);
                await connection.commit();
                return [];
            }
        }

        const { config_id, config_name, profit_config } = configResult;
        
        // 获取设备绑定的角色用户（传入分润配置）
        const roleUsers = await getDeviceRoleUsers(deviceId, profit_config);
        const currentTime = Math.floor(Date.now() / 1000);
        const profitRecords = [];
        
        console.log(`💰 开始处理分润: 配置ID=${config_id}, 配置名称=${config_name}, 订单金额=${orderAmount}${configId ? ', 使用config_id=' + configId : ''}`);
        if (prizeInfo) {
            console.log(`🎁 中奖奖品信息: ID=${prizeInfo.id}, 名称=${prizeInfo.name}, 供应商=${prizeInfo.supplier || '未知'}`);
        }
        
        // 为每个绑定的角色创建分润记录并更新余额
        for (const [roleKey, config] of Object.entries(profit_config)) {
            const profitUserId = roleUsers[roleKey];
            
            // 特殊处理奖品供应商：只有中奖且奖品有supplier_user_id时才分润给对应供应商
            if (config.role_name === '奖品供应商') {
                // 如果没有中奖，跳过奖品供应商分润
                if (!prizeInfo) {
                    console.log(`⚠️ 跳过奖品供应商分润: 没有中奖`);
                    continue;
                }
                
                // 根据中奖奖品的ID查找对应的supplier_user_id
                const [prizeRows] = await connection.execute(`
                    SELECT supplier_user_id FROM fa_prize WHERE id = ?
                `, [prizeInfo.id]);
                
                if (prizeRows.length === 0 || !prizeRows[0].supplier_user_id || prizeRows[0].supplier_user_id <= 0) {
                    console.log(`⚠️ 跳过奖品供应商分润: 奖品ID=${prizeInfo.id}没有supplier_user_id或为0`);
                    continue;
                }
                
                const prizeSupplierUserId = prizeRows[0].supplier_user_id;
                console.log(`🎯 奖品供应商分润: 奖品="${prizeInfo.name}" (ID=${prizeInfo.id}), 供应商用户ID=${prizeSupplierUserId}`);
                
                // 统一使用decimal格式
                const profitAmount = parseFloat(config.amount).toFixed(2);
                
                // 百分比只是用来显示的，设为0即可
                const percentage = "0.00";
                await connection.execute(`
                    INSERT INTO fa_profit_record 
                    (order_id, device_id, user_id, total_amount, profit_user_id, profit_role, profit_percentage, profit_amount, status, createtime)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                `, [
                    orderId,
                    deviceId, 
                    lotteryUserId,
                    orderAmount,
                    prizeSupplierUserId, // 使用中奖奖品的supplier_user_id
                    config.role_name, // 只显示"奖品供应商"
                    percentage,
                    profitAmount,
                    1,
                    currentTime
                ]);
                
                // 更新供应商余额
                await connection.execute(`
                    UPDATE fa_admin SET balance = balance + ? WHERE id = ?
                `, [profitAmount, prizeSupplierUserId]);
                
                profitRecords.push({
                    role: config.role_name,
                    user_id: prizeSupplierUserId,
                    amount: profitAmount,
                    percentage: percentage
                });
                
                console.log(`💰 奖品供应商分润成功: 用户${prizeSupplierUserId} 分得${profitAmount} (${percentage}%), 余额已更新`);
                continue;
            }
            
            // 其他角色的正常分润逻辑
            if (profitUserId && profitUserId > 0) {
                // 统一使用decimal格式
                const profitAmount = parseFloat(config.amount).toFixed(2);
                
                // 百分比只是用来显示的，设为0即可
                const percentage = "0.00";
                await connection.execute(`
                    INSERT INTO fa_profit_record 
                    (order_id, device_id, user_id, total_amount, profit_user_id, profit_role, profit_percentage, profit_amount, status, createtime)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                `, [
                    orderId,
                    deviceId, 
                    lotteryUserId, // 抽奖用户ID
                    orderAmount, // 统一decimal格式
                    profitUserId, // 分润用户ID
                    config.role_name,
                    percentage, // 百分比只是显示用，设为0
                    profitAmount, // 统一decimal格式
                    1, // 已结算
                    currentTime
                ]);
                
                // 更新用户余额（统一decimal格式）
                await connection.execute(`
                    UPDATE fa_admin SET balance = balance + ? WHERE id = ?
                `, [profitAmount, profitUserId]);
                
                profitRecords.push({
                    role: config.role_name,
                    user_id: profitUserId,
                    amount: profitAmount,
                    percentage: percentage
                });
                
                console.log(`💰 分润记录创建成功: ${config.role_name} 用户${profitUserId} 分得${profitAmount} (${percentage}%), 余额已更新`);
            }
        }
        
        // 计算平台留存并分给admin账户
        const totalDistributed = profitRecords.reduce((sum, record) => sum + parseFloat(record.amount), 0);
        const platformProfit = (orderAmount - totalDistributed).toFixed(2);
        
        if (parseFloat(platformProfit) > 0) {
            // 百分比只是用来显示的，设为0即可
            const platformPercentage = "0.00";
            await connection.execute(`
                INSERT INTO fa_profit_record 
                (order_id, device_id, user_id, total_amount, profit_user_id, profit_role, profit_percentage, profit_amount, status, createtime)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            `, [
                orderId,
                deviceId, 
                lotteryUserId, // 抽奖用户ID
                orderAmount, // 统一decimal格式
                1, // admin用户ID
                '平台留存',
                platformPercentage,
                platformProfit, // 统一decimal格式
                1, // 已结算
                currentTime
            ]);
            
            // 更新admin余额（统一decimal格式）
            await connection.execute(`
                UPDATE fa_admin SET balance = balance + ? WHERE id = 1
            `, [platformProfit]);
            
            profitRecords.push({
                role: '平台留存',
                user_id: 1,
                amount: platformProfit,
                percentage: platformPercentage
            });
            
            console.log(`🏦 平台留存创建成功: admin用户 分得${platformProfit} (${platformPercentage}%), 余额已更新`);
        }
        
        // 提交事务
        await connection.commit();
        console.log(`✅ 分润处理完成: 配置=${config_name}, 总金额=${orderAmount}, 已分配=${totalDistributed.toFixed(2)}, 平台留存=${platformProfit}`);
        return profitRecords;
        
    } catch (error) {
        // 回滚事务
        await connection.rollback();
        console.error('❌ 创建分润记录失败:', error);
        return [];
    } finally {
        connection.release();
    }
}

// 测试数据库连接
async function testDBConnection() {
    try {
        const connection = await pool.getConnection();
        await connection.execute('SELECT 1');
        connection.release();
        console.log('✅ 数据库连接测试成功');
    } catch (error) {
        console.error('❌ 数据库连接失败:', error);
    }
}

// 验证设备是否存在的函数
async function verifyDevice(deviceId) {
    // 全局兜底设备：允许 DEV_TEST_DEFAULT 始终通过
    if (deviceId === 'DEV_TEST_DEFAULT') {
        console.log('⚙️ 使用系统兜底设备 DEV_TEST_DEFAULT（跳过严格验证）');
        return true;
    }
    // 优先使用 Node 直连数据库验证（即装即见，不依赖PHP）
    if (config.enableNodeDirectHeartbeatWrite) {
        try {
            const ok = await verifyDeviceDirect(deviceId);
            if (ok) return true;
        } catch (e) {
            console.warn('⚠️ 直连数据库验证失败，回退到PHP接口:', e && e.message ? e.message : e);
        }
    }

    // 回退：通过 PHP 接口验证（线上保持一致）
    try {
        const params = new URLSearchParams();
        params.append('device_id', deviceId);
        params.append('device_code', deviceId);
        params.append('is_debug', '1');
        const response = await axios.post(`${config.apiBaseUrl}/device/info`, params, {
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' }
        });
        const ok = response && response.data && response.data.code === 1;
        if (!ok) {
            console.warn('⚠️ 设备验证未通过:', {
                deviceId,
                api: `${config.apiBaseUrl}/device/info`,
                resp: response && response.data
            });
        }
        return ok;
    } catch (error) {
        console.log(`设备验证失败: ${deviceId}`, error.message);
        // 开发模式容错：允许通过强制注册开关或数据直连不可用时跳过
        if (
            (process.env.NODE_ENV === 'development' && (process.env.FORCE_DEVICE_REGISTER === 'true' || process.env.FORCE_DEVICE_REGISTER === '1'))
        ) {
            console.warn('开发模式跳过设备验证（FORCE_DEVICE_REGISTER=true）');
            return true;
        }
        return false;
    }
}

// WebSocket连接处理
io.on('connection', (socket) => {
    console.log(`新连接: ${socket.id}`);

    // 统一事件日志，定位 user_join 后为何关闭（不改变线上逻辑，仅记录）
    try {
        socket.onAny((event, ...args) => {
            try {
                const sample = JSON.stringify((args && args[0]) || {});
                console.log(`🛰️ 事件: ${event}, 来自: ${socket.id}, 数据: ${sample.slice(0, 200)}`);
            } catch (_) {
                console.log(`🛰️ 事件: ${event}, 来自: ${socket.id}`);
            }
        });
    } catch (_) {}

    // 捕获连接层错误，便于定位断开原因
    socket.on('error', (err) => {
        console.log(`连接错误: ${socket.id}, 原因: ${err && err.message ? err.message : err}`);
    });

    // 后台管理端注册
    socket.on('admin_register', (data) => {
        console.log(`后台管理端连接: ${socket.id}`);
        socket.join('admin_room');
        socket.emit('admin_register_response', {
            success: true,
            message: '后台管理端连接成功'
        });
        
        // 发送当前设备状态
        const deviceList = Array.from(devices.values()).map(device => ({
            device_id: device.device_id,
            device_type: device.device_type,
            status: 'online',
            // 增加 is_online 字段，便于后台页面直接使用布尔/数值在线状态
            is_online: 1,
            connected_at: device.connected_at,
            last_heartbeat: device.last_heartbeat
        }));

        socket.emit('device_list_update', deviceList);
    });

    // 设备注册
    socket.on('device_register', async (data) => {
        const { device_id, device_type = 'android' } = data;
        
        // 标准化 device_id，避免前端携带空格导致房间映射异常
        const deviceId = (typeof device_id === 'string') ? device_id.trim() : String(device_id);

        if (!deviceId) {
            socket.emit('error', { message: '设备ID不能为空' });
            return;
        }

        // 开发模式放宽校验：允许临时设备注册，解除本地闭环阻塞（保持原逻辑）
        const DEV_FORCE = (process.env.NODE_ENV === 'development') && (data.force_test === true || process.env.FORCE_DEVICE_REGISTER === 'true');

        // 验证设备是否存在（非开发模式或未开启强制时严格校验）
        let isValidDevice = true;
        if (!DEV_FORCE) {
            isValidDevice = await verifyDevice(deviceId);
        }
        
        if (!isValidDevice) {
            socket.emit('device_register_response', {
                success: false,
                message: '设备未注册或不存在'
            });
            return;
        }

        // 注册设备（开发模式下允许临时设备信息）
        devices.set(socket.id, {
            device_id: deviceId,
            device_type,
            socket_id: socket.id,
            connected_at: new Date(),
            last_heartbeat: new Date()
        });

        // 加入设备房间
        const roomName = `device_${deviceId}`;
        socket.join(roomName);
        deviceRooms.set(deviceId, roomName);

        console.log(`设备注册成功${DEV_FORCE ? '（开发模式临时设备）' : ''}: ${deviceId} (${socket.id})`);
        
        socket.emit('device_register_response', {
            success: true,
            message: DEV_FORCE ? '设备注册成功（开发模式）' : '设备注册成功',
            device_id: deviceId,
            room: roomName
        });

        // 向后台管理端广播设备上线（包含 is_online 供后台表格直接更新）
        socket.to('admin_room').emit('device_status_change', {
            device_id,
            device_type,
            status: 'online',
            is_online: 1,
            connected_at: new Date(),
            last_heartbeat: new Date()
        });

        // 回调 PHP 接口：设备上线
        if (config.enablePhpHeartbeatCallback) {
            try {
                await axios.post(`${config.apiBaseUrl}${config.heartbeatEndpoint}`, {
                    device_id,
                    event: 'online',
                    timestamp: new Date().toISOString()
                });
            } catch (err) {
                console.error(`❌ 心跳回调失败(online): 设备=${device_id}`, err && err.message ? err.message : err);
            }
        }

        // 新设备自动绑定默认分润配置（本地默认开启，生产需显式开启）
        let justBoundDefault = false;
        if (config.autoBindNewDevice) {
            try {
                const connection = await pool.getConnection();
                try {
                    const [devRows] = await connection.execute(
                        'SELECT profit_config_ids FROM fa_device WHERE device_id = ? LIMIT 1',
                        [device_id]
                    );
                    let ids = [];
                    if (devRows && devRows.length) {
                        try { ids = JSON.parse(devRows[0].profit_config_ids || '[]') || []; } catch (_) { ids = []; }
                    }
                    const defId = config.autoBindDefaultConfigId || 26;
                    const hasDef = ids.includes(defId) || ids.includes(String(defId));
                    if (!hasDef) {
                        // 追加到末尾，避免覆盖设备自定义的首选配置
                        ids.push(defId);
                        const now = Math.floor(Date.now() / 1000);
                        await connection.execute(
                            'UPDATE fa_device SET profit_config_ids = ?, updatetime = ? WHERE device_id = ?',
                            [JSON.stringify(ids), now, device_id]
                        );
                        justBoundDefault = true;
                        console.log(`🔗 新设备自动绑定默认配置(末尾追加): 设备=${device_id}, 绑定列表=${JSON.stringify(ids)}`);
                    } else {
                        console.log(`ℹ️ 设备已包含默认配置: 设备=${device_id}, 绑定列表=${JSON.stringify(ids)}`);
                    }
                } finally {
                    connection.release();
                }
            } catch (e) {
                console.warn('⚠️ 自动绑定默认配置失败（忽略，不影响注册）:', e && e.message ? e.message : e);
            }
        }

        // UI兜底：设备注册后，推送默认奖品配置供前端显示
        try {
            let effectiveConfigId = null;
            // 从设备表读取绑定的分润配置ID（取第一个作为默认）
            try {
                const connection = await pool.getConnection();
                const [devRows] = await connection.execute(
                    'SELECT profit_config_ids FROM fa_device WHERE device_id = ? LIMIT 1',
                    [device_id]
                );
                connection.release();
                if (devRows && devRows.length && devRows[0].profit_config_ids) {
                    const ids = JSON.parse(devRows[0].profit_config_ids);
                    if (Array.isArray(ids) && ids.length) {
                        const defId = String(config.autoBindDefaultConfigId || 26);
                        const normalized = ids.map(x => String(x));
                        // 优先选择设备绑定的非默认配置，其次选择列表第一个
                        effectiveConfigId = normalized.find(id => id !== defId) || normalized[0];
                    }
                }
            } catch (e) {
                console.warn('⚠️ 读取设备分润配置失败（使用兜底26）:', e && e.message ? e.message : e);
            }
            if (!effectiveConfigId) {
                effectiveConfigId = String(config.autoBindDefaultConfigId || 26);
            }

            const uiPrizes = await buildUiPrizesFromConfig(effectiveConfigId);
            io.to(roomName).emit('config_preview', {
                device_id,
                config_id: effectiveConfigId,
                prizes: uiPrizes
            });
            console.log(`🖼️ 已推送兜底UI配置: 设备=${device_id}, config_id=${effectiveConfigId}, 奖品数=${uiPrizes.all.length}`);
        } catch (e) {
            console.warn('⚠️ 推送兜底UI失败:', e && e.message ? e.message : e);
        }
    });

    // 用户加入设备房间
    socket.on('user_join', async (data) => {
        console.log('📥 收到 user_join:', data);
        const { device_id, user_info } = data;
        // 与设备注册一致的开发模式强制通过开关（保持原逻辑，不依赖该开关）
        const DEV_FORCE = (process.env.NODE_ENV === 'development') && (((data && data.force_test === true)) || (process.env.FORCE_DEVICE_REGISTER === 'true'));

        // 标准化 device_id，避免前端携带空格/异常字符导致房间匹配失败
        const deviceId = (typeof device_id === 'string') ? device_id.trim() : String(device_id);

        if (!deviceId) {
            socket.emit('error', { message: '设备ID不能为空' });
            return;
        }

        // 优先使用内存映射，其次回退检查适配器房间是否存在；若映射缺失且设备已注册，重建房间映射
        let roomName = deviceRooms.get(deviceId);
        const expectedRoom = `device_${deviceId}`;
        try {
            const adapterRooms = io && io.sockets && io.sockets.adapter && io.sockets.adapter.rooms;
            const hasAdapterRoom = adapterRooms && adapterRooms.has && adapterRooms.has(expectedRoom);
            if (!roomName && hasAdapterRoom) {
                roomName = expectedRoom;
            }

            // 若仍无映射，尝试根据设备注册信息重建房间并同步映射
            if (!roomName) {
                let devSocketId = null;
                for (const [sid, dev] of devices.entries()) {
                    if (dev && dev.device_id === deviceId) { devSocketId = sid; break; }
                }
                if (devSocketId) {
                    const devSocket = io && io.sockets && io.sockets.sockets && io.sockets.sockets.get(devSocketId);
                    if (devSocket) {
                        try {
                            devSocket.join(expectedRoom);
                            deviceRooms.set(deviceId, expectedRoom);
                            roomName = expectedRoom;
                            console.log(`🔧 重建设备房间映射: device_id=${deviceId}, room=${expectedRoom}`);
                        } catch (e) {
                            console.warn('⚠️ 重建设备房间失败（忽略）:', e && e.message ? e.message : e);
                        }
                    }
                }
            }
        } catch (e) {
            console.warn('⚠️ 检查适配器房间失败（忽略）:', e && e.message ? e.message : e);
        }

        // 设备房间仍不存在，按生产逻辑返回离线/不存在
        if (!roomName) {
            console.log(`❌ user_join 失败：设备不在线或不存在，device_id=${deviceId}`);
            socket.emit('user_join_response', {
                success: false,
                message: '设备不在线或不存在'
            });
            return;
        }

        // 验证设备是否存在（生产逻辑：默认严格校验；仅在DEV_FORCE时跳过）
        let isValidDevice = true;
        if (!DEV_FORCE) {
            isValidDevice = await verifyDevice(deviceId);
        }
        if (!isValidDevice) {
            console.log(`❌ user_join 失败：设备未注册或不存在，device_id=${deviceId}`);
            socket.emit('user_join_response', {
                success: false,
                message: '设备未注册或不存在'
            });
            return;
        }

        // 注册用户
        users.set(socket.id, {
            device_id: deviceId,
            user_info: user_info || {},
            socket_id: socket.id,
            joined_at: new Date()
        });

        // 加入设备房间
        socket.join(roomName);

        console.log(`✅ 用户加入设备房间成功: ${deviceId} (${socket.id}), room=${roomName}`);

        const joinResp = {
            success: true,
            message: '成功连接到设备',
            device_id: deviceId,
            room: roomName
        };
        console.log('📤 发送 user_join_response:', joinResp);
        socket.emit('user_join_response', joinResp);

        // 通知设备有用户加入
        socket.to(roomName).emit('user_connected', {
            user_id: socket.id,
            user_info: user_info || {},
            message: '有用户加入游戏'
        });
    });

    // 用户发起抽奖
    socket.on('start_lottery', async (data) => {
        console.log('🎯 收到抽奖请求:', data);
        
        const { device_id, user_id, openid, game_type = 'lottery', config_id, order_id } = data;
        // 为稳健性：user_id 为空或非字符串时回退为当前连接的socket.id
        const effectiveUserId = (user_id && typeof user_id === 'string' && user_id.length > 0) ? user_id : socket.id;
        
        // 如果没有指定设备ID，返回错误
        if (!device_id) {
            socket.emit('error', { message: '缺少设备ID' });
            return;
        }
        
        // 验证config_id（如果提供）：无效时不直接报错，改为容错并走后续兜底逻辑
        let providedConfigValid = false;
        if (config_id) {
            try {
                const configResult = await getProfitConfigById(device_id, config_id);
                if (configResult) {
                    providedConfigValid = true;
                    console.log(`✅ 验证分润配置成功: ID=${config_id}, 名称=${configResult.config_name}, 金额=${configResult.lottery_amount}元`);
                } else {
                    // 不直接中断，记录警告并继续后续按金额或演示模板（ID=26）兜底
                    console.warn(`⚠️ 传入的分润配置ID=${config_id}无效或不属于设备${device_id}，将按金额或演示模板兜底`);
                }
            } catch (e) {
                console.warn(`⚠️ 验证分润配置ID=${config_id}时异常，忽略并继续兜底流程:`, e && e.message ? e.message : e);
            }
        }
        
        // 自动将用户加入到设备房间（简化流程）
        const roomName = `device_${device_id}`;
        socket.join(roomName);
        
        console.log(`用户 ${effectiveUserId} (openid: ${openid}) 自动加入设备 ${device_id}${config_id ? ', config_id=' + config_id : ''}`);
        
        // 查找已支付的订单（必须存在）
        const connection = await pool.getConnection();
        let existingOrder = null;
        try {
            // 统一设备标识：兼容前端传入的设备码（DEV_...）与数据库中的设备ID
            let effectiveDeviceId = device_id;
            try {
                const [devRows] = await connection.execute(
                    `SELECT device_id FROM fa_device WHERE device_id = ? OR device_code = ? LIMIT 1`,
                    [device_id, device_id]
                );
                if (devRows && devRows.length > 0) {
                    if (String(devRows[0].device_id) !== String(device_id)) {
                        console.log(`🔁 设备ID映射: 传入=${device_id} → 表device.device_id=${devRows[0].device_id}`);
                    }
                    effectiveDeviceId = devRows[0].device_id;
                } else {
                    console.warn(`⚠️ 未在设备表找到映射: device_id/device_code=${device_id}，继续使用传入值进行房间通信与订单查询`);
                }
            } catch (devErr) {
                console.warn('⚠️ 设备ID映射查询失败（忽略继续）:', devErr.message || devErr);
            }

            let rows = [];
            if (order_id) {
                // 优先按订单ID匹配（支持内部id或订单号），不再以 prize_id 作为过滤条件
                const [byOrderId] = await connection.execute(
                    `SELECT id, order_amount, order_id, device_id, openid, pay_status, order_status, prize_id 
                     FROM fa_order 
                     WHERE (order_id = ? OR id = ?) 
                     LIMIT 1`,
                    [order_id, order_id]
                );
                if (byOrderId && byOrderId.length > 0) {
                    const ord = byOrderId[0];
                    // 仅接受已支付订单，其余情况回退到openid+device查询
                    if (String(ord.pay_status) === 'paid') {
                        // 校验设备归属（如订单已绑定设备），否则仅记录告警但允许使用
                        if (ord.device_id && effectiveDeviceId && String(ord.device_id) !== String(effectiveDeviceId)) {
                            console.warn(`⚠️ 订单与设备不一致: order.device_id=${ord.device_id}, effectiveDeviceId=${effectiveDeviceId}，仍按显式order_id使用`);
                        }
                        // 校验openid（如存在），不一致则回退
                        if (ord.openid && openid && String(ord.openid) !== String(openid)) {
                            console.warn(`⚠️ 订单openid不匹配: order.openid=${ord.openid}, current.openid=${openid}，改为按openid+device回退查询`);
                        } else {
                            rows = [ord];
                        }
                    } else {
                        console.warn(`⚠️ 指定订单未支付或状态异常: order_id=${order_id}, pay_status=${ord.pay_status}, order_status=${ord.order_status}，回退查询`);
                    }
                } else {
                    console.warn(`⚠️ 指定订单未匹配到: order_id=${order_id}，尝试按openid+device_id回退查询`);
                }
            }
            if (!rows || rows.length === 0) {
                const [byOpenid] = await connection.execute(
                    `SELECT id, order_amount, order_id FROM fa_order 
                     WHERE openid = ? AND device_id = ? AND pay_status = 'paid' 
                       AND order_status IN (0,1) 
                       AND (prize_id = 0 OR prize_id IS NULL) 
                     ORDER BY createtime DESC LIMIT 1`,
                    [openid || '', effectiveDeviceId]
                );
                rows = byOpenid;
            }
            
            if (rows.length > 0) {
                existingOrder = rows[0];
                console.log(`🔍 找到已支付订单: ID=${existingOrder.id}, 订单号=${existingOrder.order_id}, 金额=${existingOrder.order_amount}元`);
            }
        } catch (error) {
            console.error('❌ 查询已支付订单失败:', error);
        } finally {
            connection.release();
        }
        
        // 开发环境强制测试模式：允许跳过支付校验，使用传入的订单参数
        if (!existingOrder && process.env.NODE_ENV !== 'production' && data && data.force_test === true) {
            const fakeId = data.order_id || Date.now();
            const fakeNo = `TEST_${Date.now()}`;
            const fakeAmount = parseFloat(data.order_amount || data.amount || 1.00);
            existingOrder = { id: fakeId, order_id: fakeNo, order_amount: fakeAmount };
            console.warn(`⚠️ 开发模式启用 force_test，使用模拟订单: ID=${fakeId}, 订单号=${fakeNo}, 金额=${fakeAmount}元`);
        }
        
        // 如果没有找到已支付订单，返回错误
        if (!existingOrder) {
            socket.emit('error', { 
                message: '未找到可用的已支付订单，请先支付再开始游戏',
                code: 'NO_PAID_ORDER'
            });
            console.warn(`⚠️ 用户${user_id}未找到已支付订单，openid=${openid}，device_id=${device_id}，order_id=${order_id || '未提供'}，查询条件：pay_status='paid' AND (prize_id=0 OR prize_id IS NULL)`);
            return;
        }
        
        // 使用已支付订单（统一为外部订单号）
        const saveResult = { success: true, order_id: existingOrder.order_id };
        const orderAmount = parseFloat(existingOrder.order_amount);
        console.log(`🎮 使用已支付订单: 订单ID=${existingOrder.id}, 订单号=${existingOrder.order_id}, 金额=${orderAmount}元`);
        
        // 抽奖时不立即分润，等中奖结果确定后再分润
        console.log(`⏰ 延迟分润: 等待抽奖结果确定后再进行分润处理`);

        // 统一确保抽奖指令包含有效的 config_id：
        // 1) 若传入且有效，使用传入；
        // 2) 其余情况按金额查找；
        // 3) 仍未命中则回退到演示模板ID=26。
        let effectiveConfigId = providedConfigValid ? config_id : null;
        try {
            if (!effectiveConfigId) {
                const byAmount = await getProfitConfigByDeviceAndAmount(device_id, orderAmount);
                if (byAmount && byAmount.config_id) {
                    effectiveConfigId = byAmount.config_id;
                    console.log(`🔁 按金额${orderAmount}匹配到分润配置ID=${effectiveConfigId}`);
                }
            }
            if (!effectiveConfigId) {
                // 优先使用设备绑定的非默认配置；若不存在，再回退到默认26
                try {
                    const conn = await pool.getConnection();
                    try {
                        const [devRows] = await conn.execute(
                            'SELECT profit_config_ids FROM fa_device WHERE device_id = ? LIMIT 1',
                            [device_id]
                        );
                        if (devRows && devRows.length && devRows[0].profit_config_ids) {
                            let ids = [];
                            try { ids = JSON.parse(devRows[0].profit_config_ids || '[]') || []; } catch (_) { ids = []; }
                            const defIdNum = parseInt(config.autoBindDefaultConfigId || 26, 10);
                            const normalized = ids.map(x => parseInt(x, 10)).filter(v => !isNaN(v));
                            const preferredId = normalized.find(id => id !== defIdNum) || normalized[0] || defIdNum;
                            const byId = await getProfitConfigById(device_id, preferredId);
                            if (byId && byId.config_id) {
                                effectiveConfigId = byId.config_id;
                                console.log(`🎯 使用设备绑定默认优先配置ID=${effectiveConfigId}`);
                            }
                        }
                    } finally {
                        conn.release();
                    }
                } catch (_) {}
                if (!effectiveConfigId) {
                    const demo = await getProfitConfigById(device_id, config.autoBindDefaultConfigId || 26);
                    if (demo && demo.config_id) {
                        effectiveConfigId = demo.config_id;
                        console.warn(`⚠️ 缺失config_id且金额未匹配，回退到系统演示模板ID=${config.autoBindDefaultConfigId || 26}`);
                    } else {
                        effectiveConfigId = (config.autoBindDefaultConfigId || 26);
                        console.warn(`⚠️ 未获取到演示模板详情，仍传递config_id=${config.autoBindDefaultConfigId || 26}用于端侧兜底`);
                    }
                }
            }
        } catch (e) {
            effectiveConfigId = 26;
            console.warn(`⚠️ 计算有效config_id异常，回退到26`, e && e.message ? e.message : e);
        }

        // 更新用户信息，包含订单ID、openid和config_id
        users.set(socket.id, {
            device_id: device_id,
            user_id: effectiveUserId,
            openid: openid || '',
            game_type: game_type,
            config_id: effectiveConfigId, // 保存最终分润配置ID（含兜底）
            order_id: saveResult.order_id, // 内部订单ID
            order_no: existingOrder.order_id, // 外部订单号
            order_amount: orderAmount, // 保存订单金额，用于后续分润
            joined_at: new Date()
        });
        
        const { lottery_type = 1, user_name, user_phone } = data;
        
        // 获取用户信息
        const user = users.get(socket.id);
        let targetRoomName = deviceRooms.get(device_id);
        
        // 如果设备不在线，仍然发送指令（可能是离线处理）
        if (!targetRoomName) {
            targetRoomName = roomName; // 使用当前房间名
            console.log(`设备 ${device_id} 离线，尝试发送指令到房间 ${targetRoomName}`);
        }

        const lotteryData = {
            user_id: user.user_id,
            device_id: device_id,
            lottery_type,
            user_name,
            user_phone,
            order_id: saveResult.order_id,
            order_amount: orderAmount,
            config_id: (data && data.config_id) ? data.config_id : (effectiveConfigId || String(config.autoBindDefaultConfigId || 26)), // 优先使用请求中的config_id，其次使用计算结果，最后兜底配置值
            timestamp: new Date().toISOString()
        };

        console.log(`用户发起抽奖: ${device_id}`, lotteryData);

        // 更明确的推送目标日志
        console.log(`📌 推送目标: 用户=${user.user_id}, 设备房间=${targetRoomName}, 用户房间=${roomName}`);

        // 发送抽奖指令给设备（房间为设备注册时的 roomName）
        try {
            console.info(`[lottery_start] 使用配置ID=${lotteryData.config_id}`);
            io.to(targetRoomName).emit('lottery_start', lotteryData);
            console.log(`✅ 已向设备房间 ${targetRoomName} 发送 lottery_start`);
        } catch (err) {
            console.error(`❌ 发送到设备房间失败: ${targetRoomName}`, err && err.message ? err.message : err);
        }

        // 精确推送“开始抽奖”反馈到发起用户连接（对齐 user_id/sid）
        try {
            io.to(user.user_id).emit('game_started', {
                device_id: device_id,
                user_id: user.user_id,
                order_id: saveResult.order_id,
                order_amount: orderAmount,
                message: '抽奖已开始，等待抽奖结果'
            });
            console.log(`✅ 已向用户 ${user.user_id} 推送 game_started`);
        } catch (err) {
            console.error(`❌ 向用户 ${user.user_id} 推送失败`, err && err.message ? err.message : err);
        }

        // 确认用户抽奖请求已发送
        socket.emit('lottery_sent', {
            success: true,
            message: '抽奖指令已发送到设备，使用已支付订单，等待抽奖结果',
            order_id: saveResult.order_id,
            order_amount: orderAmount,
            data: lotteryData
        });
    });

    // 设备返回抽奖结果（改造：停止直写库，改为调用后端回调；强制100%中奖）
    socket.on('lottery_result', async (data) => {
        const device = devices.get(socket.id);
        if (!device) {
            socket.emit('error', { message: '设备未注册' });
            return;
        }

        // 防御：payload 为空或类型不正确时不再崩溃
        if (!data || typeof data !== 'object') {
            console.warn('⚠️ 设备返回抽奖结果 payload 无效，忽略处理:', data);
            return;
        }

        const { user_id, result, prize_info, lottery_record_id } = data;
        const roomName = deviceRooms.get(device.device_id);

        console.log(`设备返回抽奖结果: ${device.device_id}`, data);

        // 查找对应的用户信息，获取订单ID、金额和config_id
        let targetOrderId = null;
        let orderAmount = null;
        let userInfo = null;
        let configId = null;
        for (const [socketId, info] of users.entries()) {
            if (info.user_id === user_id && info.device_id === device.device_id) {
                targetOrderId = info.order_id;
                orderAmount = info.order_amount;
                userInfo = info;
                configId = info.config_id;
                break;
            }
        }

        // 若未命中，回退到设备独占状态（deviceManager）
        if (!targetOrderId) {
            try {
                const { getDeviceStatus } = require('./deviceManager');
                const st = getDeviceStatus(device.device_id);
                if (st && st.currentUser && st.currentUser.user_id === user_id) {
                    targetOrderId = st.currentUser.order_id || 0;
                    orderAmount = st.currentUser.order_amount || 0;
                    userInfo = st.currentUser;
                    configId = st.currentUser.config_id || null;
                    console.log(`🔎 从设备状态匹配订单: user_id=${user_id}, order_id=${targetOrderId}, amount=${orderAmount}, config_id=${configId}`);
                }
            } catch (e) {
                console.warn('⚠️ 读取设备状态失败（忽略）:', e && e.message ? e.message : e);
            }
        }

        // 计算用于回调的有效配置ID（优先用户/设备状态，否则按金额回退，兜底26）
        let effectiveConfigIdForCallback = configId || null;
        try {
            if (!effectiveConfigIdForCallback) {
                const byAmount = await getProfitConfigByDeviceAndAmount(device.device_id, parseFloat(orderAmount) || 20.00);
                if (byAmount && byAmount.config_id) {
                    effectiveConfigIdForCallback = String(byAmount.config_id);
                }
            }
        } catch (_) {}
        if (!effectiveConfigIdForCallback) effectiveConfigIdForCallback = '26';

        // 构建回调Payload（透传设备真实结果）
        // 防御：当设备返回失败或未包含有效奖品信息时，不再使用 null，避免后续读取 id/name 抛错
        const ensuredPrize = (prize_info && Number(prize_info.id) > 0)
            ? prize_info
            : { id: 0, name: '' };
        const callbackPayload = {
            device_id: device.device_id,
            order_id: targetOrderId || 0,
            user_id: user_id || 0,
            lottery_record_id: lottery_record_id || undefined,
            prize_id: ensuredPrize ? (ensuredPrize.id || 0) : 0,
            prize_name: ensuredPrize ? (ensuredPrize.name || '') : '',
            amount: orderAmount || 0,
            result: result || 'error',
            // 透传抽奖时选用的分润配置ID，便于后端校验与容错修正
            config_id: effectiveConfigIdForCallback
        };

        try {
            const axios = require('axios');
            const cfg = require('./config');
            console.log(`📨 调用后端回调: ${cfg.apiBaseUrl}${cfg.lotteryCallbackEndpoint} payload=`, callbackPayload);
            const resp = await axios.post(`${cfg.apiBaseUrl}${cfg.lotteryCallbackEndpoint}`, callbackPayload, { timeout: 10000 });
            console.log('✅ 回调处理完成，后端返回:', resp && resp.data ? resp.data : resp.status);
            // 将订单ID传回用于前端展示（若后端回填则以回填为准）
            if (resp && resp.data && resp.data.order_id) {
                callbackPayload.order_id = resp.data.order_id;
            }
        } catch (err) {
            console.error('❌ 回调后端失败（将仍向前端推送结果，后端具备幂等）:', err && err.message ? err.message : err);
        }

        // 发送结果给指定用户
        if (user_id) {
            io.to(user_id).emit('lottery_result', {
                success: true,
                result,
                prize_info,
                lottery_record_id,
                device_id: device.device_id,
                order_id: callbackPayload.order_id || targetOrderId || 0,
                timestamp: new Date().toISOString()
            });
        }

        // 广播给房间内其他用户（用于大屏显示），排除发起抽奖的用户
        try {
            const broadcastPayload = {
                result,
                prize_info,
                device_id: device.device_id,
                order_id: callbackPayload.order_id || targetOrderId || 0,
                lottery_record_id: lottery_record_id,
                timestamp: new Date().toISOString()
            };
            // 使用 except 排除发起用户，避免其收到重复广播
            io.to(roomName).except(user_id).emit('lottery_broadcast', broadcastPayload);
        } catch (err) {
            console.error('❌ 广播抽奖结果失败:', err && err.message ? err.message : err);
        }

        // UI一致性：将实际中奖奖品合并到前端配置预览，避免“奖品不匹配”提示
        try {
            let effectiveConfigId = effectiveConfigIdForCallback || null;
            if (!effectiveConfigId) {
                // 若用户信息未携带configId，则按金额回退或使用演示模板26
                try {
                    const byAmount = await getProfitConfigByDeviceAndAmount(device.device_id, parseFloat(orderAmount) || 20.00);
                    if (byAmount && byAmount.config_id) {
                        effectiveConfigId = String(byAmount.config_id);
                    }
                } catch (_) {}
            }
            if (!effectiveConfigId) effectiveConfigId = '26';

            const uiPrizes = await buildUiPrizesFromConfig(effectiveConfigId);
            const shouldMergeActualPrize = ensuredPrize && Number(ensuredPrize.id) > 0;
            const exists = shouldMergeActualPrize && (uiPrizes && uiPrizes.all || []).some(p => String(p.id) === String(ensuredPrize.id));
            const merged = (() => {
                // 当奖品ID有效且不存在于UI列表时再合并；否则保持原样，避免将 id=0 的占位奖品加入UI
                if (!shouldMergeActualPrize) return uiPrizes;
                if (exists) return uiPrizes;
                const normalizedPrize = {
                    id: parseInt(ensuredPrize.id, 10) || 0,
                    name: ensuredPrize.name || '',
                    price: 0,
                    image: ''
                };
                return {
                    supplier: uiPrizes.supplier || [],
                    merchant: uiPrizes.merchant || [],
                    all: [...(uiPrizes.all || []), normalizedPrize]
                };
            })();
            io.to(roomName).emit('config_preview', {
                device_id: device.device_id,
                config_id: effectiveConfigId,
                prizes: merged
            });
            console.log(`🔁 UI奖品同步: device=${device.device_id}, config_id=${effectiveConfigId}, merged_count=${merged.all.length}`);
        } catch (syncErr) {
            console.warn('⚠️ UI奖品同步失败:', syncErr && syncErr.message ? syncErr.message : syncErr);
        }
    });

    // 设备可用性预检
    socket.on('precheck_device', async (data = {}) => {
        try {
            const { device_id } = data;
            if (!device_id) return socket.emit('precheck_result', { success: false, code: 'NO_DEVICE_ID' });
            const online = !!deviceRooms.get(device_id);
            const busyInfo = (() => {
                try { const { isDeviceBusy, getDeviceStatus } = require('./deviceManager'); return { busy: isDeviceBusy(device_id), status: getDeviceStatus(device_id) }; } catch (_) { return { busy: false, status: null }; }
            })();
            // 计算兜底配置与奖品列表（用于前端显示默认UI）
            let effectiveConfigId = null;
            try {
                const connection = await pool.getConnection();
                const [devRows] = await connection.execute(
                    'SELECT profit_config_ids FROM fa_device WHERE device_id = ? LIMIT 1',
                    [device_id]
                );
                connection.release();
                if (devRows && devRows.length && devRows[0].profit_config_ids) {
                    const ids = JSON.parse(devRows[0].profit_config_ids);
                    if (Array.isArray(ids) && ids.length) {
                        const defId = String(config.autoBindDefaultConfigId || 26);
                        const normalized = ids.map(x => String(x));
                        effectiveConfigId = normalized.find(id => id !== defId) || normalized[0];
                    }
                }
            } catch (e) {
                console.warn('⚠️ 预检读取设备分润配置失败（使用兜底26）:', e && e.message ? e.message : e);
            }
            if (!effectiveConfigId) {
                effectiveConfigId = String(config.autoBindDefaultConfigId || 26);
            }

            const uiPrizes = await buildUiPrizesFromConfig(effectiveConfigId);

            socket.emit('precheck_result', {
                success: true,
                device_id,
                is_online: online ? 1 : 0,
                is_busy: busyInfo.busy ? 1 : 0,
                current_user: busyInfo.status && busyInfo.status.currentUser ? busyInfo.status.currentUser.user_id : null,
                config_id: effectiveConfigId,
                ui_prizes: uiPrizes,
                ts: new Date().toISOString()
            });
        } catch (err) {
            socket.emit('precheck_result', { success: false, code: 'INTERNAL_ERROR' });
        }
    });

    // 30秒预约占位（在支付前使用）
    socket.on('reserve_device', async (data = {}) => {
        try {
            const cfg = require('./config');
            const { device_id, user_id = `user_${Date.now()}` } = data;
            if (!device_id) return socket.emit('reserve_result', { success: false, code: 'NO_DEVICE_ID' });
            const room = deviceRooms.get(device_id);
            if (!room) return socket.emit('reserve_result', { success: false, code: 'DEVICE_OFFLINE' });
            const { isDeviceBusy, setDeviceBusy, getDeviceStatus, releaseDevice } = require('./deviceManager');
            if (isDeviceBusy(device_id)) {
                const st = getDeviceStatus(device_id);
                return socket.emit('reserve_result', { success: false, code: 'DEVICE_BUSY', current_user: st && st.currentUser && st.currentUser.user_id });
            }
            const userInfo = { device_id, user_id, reservation_only: true, joined_at: new Date() };
            setDeviceBusy(device_id, userInfo);
            socket.emit('reserve_result', { success: true, device_id, user_id, ttl_seconds: cfg.reservationSeconds });
            // 预约超时释放
            setTimeout(() => {
                const st = getDeviceStatus(device_id);
                if (st && st.currentUser && st.currentUser.user_id === user_id && st.isBusy) {
                    releaseDevice(device_id);
                    // 推送统一进度态：超时
                    socket.emit('progress_update', { status: 'timeout', device_id, order_id: 0, ts: new Date().toISOString() });
                    socket.emit('reservation_timeout', { device_id, user_id });
                }
            }, (cfg.reservationSeconds || 30) * 1000);
        } catch (err) {
            socket.emit('reserve_result', { success: false, code: 'INTERNAL_ERROR' });
        }
    });

    // 心跳检测（带节流与直连写库）
    socket.on('heartbeat', async () => {
        const device = devices.get(socket.id);
        if (device) {
            device.last_heartbeat = new Date();
        }
        socket.emit('heartbeat_response', { timestamp: new Date().toISOString() });

        // 回调 PHP 接口：心跳
        if (config.enablePhpHeartbeatCallback && device && device.device_id) {
            // 最小写库间隔控制
            try {
                const nowMs = Date.now();
                const minIntervalMs = (config.heartbeatMinWriteIntervalSeconds || 30) * 1000;
                const lastTs = heartbeatWriteTs.get(device.device_id) || 0;
                if (nowMs - lastTs < minIntervalMs) {
                    // 仅更新内存标记，不触发回调，降低数据库压力
                    // 不直接return，后续仍可触发 Node 直连写库（与PHP回调解耦）
                } else {
                    heartbeatWriteTs.set(device.device_id, nowMs);
                }
            } catch (rateErr) {
                console.warn('⚠️ 心跳写库限流异常（忽略继续）:', rateErr && rateErr.message ? rateErr.message : rateErr);
            }
            try {
                await axios.post(`${config.apiBaseUrl}${config.heartbeatEndpoint}`, {
                    device_id: device.device_id,
                    event: 'heartbeat',
                    timestamp: new Date().toISOString()
                });
            } catch (err) {
                console.error(`❌ 心跳回调失败(heartbeat): 设备=${device.device_id}`, err && err.message ? err.message : err);
            }
        }

        // Node 直连数据库写库（节流）
        if (config.enableNodeDirectHeartbeatWrite && device && device.device_id) {
            try {
                const nowMs = Date.now();
                const minIntervalMs = (config.heartbeatMinWriteIntervalSeconds || 30) * 1000;
                const lastDbTs = heartbeatDbWriteTs.get(device.device_id) || 0;
                if (nowMs - lastDbTs >= minIntervalMs) {
                    await updateDeviceOnlineStatus(device.device_id, true, device.last_heartbeat || new Date());
                    heartbeatDbWriteTs.set(device.device_id, nowMs);
                    // 同步向管理端广播在线状态（提高后台“在线/离线”准确性）
                    socket.to('admin_room').emit('device_status_change', {
                        device_id: device.device_id,
                        device_type: device.device_type,
                        status: 'online',
                        is_online: 1,
                        last_heartbeat: device.last_heartbeat
                    });
                }
            } catch (err) {
                console.error(`❌ 心跳直连写库失败: 设备=${device && device.device_id}`, err && err.message ? err.message : err);
            }
        }
    });

    // 获取设备状态
    socket.on('get_device_status', () => {
        const device = devices.get(socket.id);
        if (device) {
            const roomName = deviceRooms.get(device.device_id);
            const roomUsers = Array.from(users.values()).filter(u => u.device_id === device.device_id);
            
            socket.emit('device_status', {
                device_info: device,
                room: roomName,
                connected_users: roomUsers.length,
                users: roomUsers.map(u => ({ user_id: u.socket_id, user_info: u.user_info }))
            });
        }
    });

    // 连接断开处理
    socket.on('disconnect', async (reason) => {
        const device = devices.get(socket.id);
        const user = users.get(socket.id);
        const type = device ? 'device' : (user ? 'user' : 'unknown');
        console.log(`连接断开: ${socket.id}, 类型: ${type}, 原因: ${reason}`);

        // 清理设备信息
        if (device) {
            const roomName = deviceRooms.get(device.device_id);
            if (roomName) {
                // 通知房间内的用户设备已断开
                socket.to(roomName).emit('device_disconnected', {
                    device_id: device.device_id,
                    message: '设备已断开连接'
                });
                deviceRooms.delete(device.device_id);
            }
            devices.delete(socket.id);
            console.log(`设备断开: ${device.device_id}`);
            
            // 向后台管理端广播设备下线（包含 is_online 供后台表格直接更新）
            socket.to('admin_room').emit('device_status_change', {
                device_id: device.device_id,
                device_type: device.device_type,
                status: 'offline',
                is_online: 0,
                disconnected_at: new Date()
            });

            // 回调 PHP 接口：设备离线
            if (config.enablePhpHeartbeatCallback) {
                try {
                    await axios.post(`${config.apiBaseUrl}${config.heartbeatEndpoint}`, {
                        device_id: device.device_id,
                        event: 'offline',
                        timestamp: new Date().toISOString()
                    });
                } catch (err) {
                    console.error(`❌ 心跳回调失败(offline): 设备=${device.device_id}`, err && err.message ? err.message : err);
                }
            }

            // Node 直连数据库：标记离线
            if (config.enableNodeDirectHeartbeatWrite) {
                try {
                    await updateDeviceOnlineStatus(device.device_id, false);
                } catch (err) {
                    console.error(`❌ 离线直连写库失败: 设备=${device.device_id}`, err && err.message ? err.message : err);
                }
            }
        }

        // 清理用户信息
        if (user) {
            const roomName = deviceRooms.get(user.device_id);
            if (roomName) {
                // 通知设备用户已断开
                socket.to(roomName).emit('user_disconnected', {
                    user_id: socket.id,
                    device_id: user.device_id,
                    message: '用户已断开连接'
                });
            }
            users.delete(socket.id);
            console.log(`用户断开: ${user.device_id}`);
        }
    });
});

// HTTP API接口（调试接口按环境开关）
// 默认关闭；仅当明确设置 ENABLE_DEBUG_ROUTES=true 时开启
const ENABLE_DEBUG_ROUTES = process.env.ENABLE_DEBUG_ROUTES === 'true' || process.env.ENABLE_DEBUG_ROUTES === '1';
if (ENABLE_DEBUG_ROUTES) {
    app.get('/devices', (req, res) => {
        try {
            const onlineDevices = Array.from(devices.values()).map(device => ({
                device_id: device.device_id,
                device_type: device.device_type || 'unknown',
                connected_at: device.connected_at ? device.connected_at.toISOString() : '',
                last_heartbeat: device.last_heartbeat ? device.last_heartbeat.toISOString() : '',
                is_online: 1
            }));
            res.json({
                success: true,
                count: onlineDevices.length,
                devices: onlineDevices,
                timestamp: new Date().toISOString()
            });
        } catch (error) {
            console.error('❌ 获取设备列表失败:', error && error.message ? error.message : error);
            res.status(500).json({ success: false, devices: [], error: 'internal_error' });
        }
    });
}

// 查询订单接口
app.get('/orders', async (req, res) => {
    try {
        const { device_id, user_id, limit = 50 } = req.query;
        
        let sql = 'SELECT * FROM fa_order WHERE 1=1';
        const params = [];
        
        if (device_id) {
            sql += ' AND device_id = ?';
            params.push(device_id);
        }
        
        if (user_id) {
            sql += ' AND pay_user = ?';
            params.push(user_id);
        }
        
        sql += ' ORDER BY createtime DESC LIMIT ?';
        params.push(parseInt(limit));
        
        const connection = await pool.getConnection();
        const [rows] = await connection.execute(sql, params);
        connection.release();
        
        res.json({
            success: true,
            orders: rows,
            total: rows.length
        });
        
    } catch (error) {
        console.error('查询订单失败:', error);
        res.status(500).json({
            success: false,
            message: '查询订单失败',
            error: error.message
        });
    }
});

// 查询单个订单接口
app.get('/orders/:id', async (req, res) => {
    try {
        const orderId = req.params.id;
        
        const connection = await pool.getConnection();
        const [rows] = await connection.execute(
            'SELECT * FROM fa_order WHERE id = ?',
            [orderId]
        );
        connection.release();
        
        if (rows.length === 0) {
            return res.status(404).json({
                success: false,
                message: '订单不存在'
            });
        }
        
        res.json({
            success: true,
            order: rows[0]
        });
        
    } catch (error) {
        console.error('查询订单详情失败:', error);
        res.status(500).json({
            success: false,
            message: '查询订单详情失败',
            error: error.message
        });
    }
});

// 异步绑定任务（即装即见，无需依赖PHP接口）
app.post('/task/bind', async (req, res) => {
    try {
        const { device_id, role_bindings = {}, area_bindings = {} } = req.body || {};
        if (!device_id) {
            return res.status(400).json({ success: false, message: '缺少设备ID' });
        }
        enqueueBindingTask(device_id, role_bindings, area_bindings);
        res.json({ success: true, message: '绑定任务已入队' });
    } catch (err) {
        console.error('❌ 绑定任务入队失败:', err);
        res.status(500).json({ success: false, message: '服务器内部错误' });
    }
});

// 启动服务器}

// HTTP API接口：接收PHP后端的抽奖指令
app.post('/api/start-lottery', async (req, res) => {
    try {
        const { device_id, order_id, user_id, openid, amount, timestamp, config_id } = req.body;
        
        if (!device_id) {
            return res.status(400).json({ success: false, message: '缺少设备ID' });
        }

        console.log(`🎯 收到PHP后端抽奖指令 - 设备: ${device_id}, 订单: ${order_id}`);

        // 查找设备房间并按房间投递（修复按socket.id索引导致的未连接误判）
        let roomName = deviceRooms.get(device_id);
        if (!roomName) {
            // 尝试回退到约定房间名 `device_${device_id}`，以兼容未写入 deviceRooms 的连接
            const fallbackRoom = `device_${device_id}`;
            const rooms = io && io.sockets && io.sockets.adapter && io.sockets.adapter.rooms;
            const hasFallback = !!(rooms && (rooms.get ? rooms.get(fallbackRoom) : rooms[fallbackRoom]));

            if (hasFallback) {
                roomName = fallbackRoom;
                console.log(`ℹ️ 未发现映射，使用回退房间 ${fallbackRoom} 发送抽奖指令`);
            } else {
                console.log(`❌ 设备 ${device_id} 未连接（未发现房间或回退房间无连接），无法发送抽奖指令`);
                return res.status(404).json({ success: false, message: '设备未连接' });
            }
        }

        // 计算有效的 config_id：优先使用传入，其次按金额匹配，最后回退到配置默认值
        let effectiveConfigId = (config_id && String(config_id)) || null;
        try {
            if (!effectiveConfigId) {
                const byAmount = await getProfitConfigByDeviceAndAmount(device_id, parseFloat(amount) || 20.00);
                if (byAmount && byAmount.config_id) {
                    effectiveConfigId = String(byAmount.config_id);
                    console.log(`根据 amount=${amount} 匹配 config_id=${effectiveConfigId}`);
                }
            }
            if (!effectiveConfigId) {
                // 尝试使用设备绑定的非默认配置
                try {
                    const conn = await pool.getConnection();
                    try {
                        const [devRows] = await conn.execute(
                            'SELECT profit_config_ids FROM fa_device WHERE device_id = ? LIMIT 1',
                            [device_id]
                        );
                        if (devRows && devRows.length && devRows[0].profit_config_ids) {
                            let ids = [];
                            try { ids = JSON.parse(devRows[0].profit_config_ids || '[]') || []; } catch (_) { ids = []; }
                            const defIdNum = parseInt(config.autoBindDefaultConfigId || 26, 10);
                            const normalized = ids.map(x => parseInt(x, 10)).filter(v => !isNaN(v));
                            const preferredId = normalized.find(id => id !== defIdNum) || normalized[0] || defIdNum;
                            const byId = await getProfitConfigById(device_id, preferredId);
                            if (byId && byId.config_id) {
                                effectiveConfigId = String(byId.config_id);
                                console.log(`🎯 HTTP: 使用设备绑定默认优先配置ID=${effectiveConfigId}`);
                            }
                        }
                    } finally {
                        conn.release();
                    }
                } catch (_) {}
                if (!effectiveConfigId) {
                    const demo = await getProfitConfigById(device_id, config.autoBindDefaultConfigId || 26);
                    if (demo && demo.config_id) {
                        effectiveConfigId = String(demo.config_id);
                        console.warn(`⚠️ HTTP: 缺失config_id且金额未匹配，回退到演示模板ID=${config.autoBindDefaultConfigId || 26}`);
                    } else {
                        effectiveConfigId = String(config.autoBindDefaultConfigId || 26);
                        console.warn(`⚠️ HTTP: 未获取到演示模板详情，仍传递config_id=${config.autoBindDefaultConfigId || 26}用于端侧兜底`);
                    }
                }
            }
        } catch (e) {
            effectiveConfigId = '26';
            console.warn(`⚠️ HTTP: 计算有效config_id异常，回退到26`, e && e.message ? e.message : e);
        }

        // 构建抽奖数据
        const configToSend = (req && req.body && req.body.config_id) ? req.body.config_id : (effectiveConfigId || String(config.autoBindDefaultConfigId || 26));
        const lotteryData = {
            device_id,
            order_id,
            user_id: user_id || 0,
            openid: openid || '',
            amount: parseFloat(amount) || 20.00,
            // 兼容客户端字段：同时提供 order_amount 与 lottery_type
            order_amount: parseFloat(amount) || 20.00,
            lottery_type: 1,
            config_id: configToSend,
            // 补充游戏类型，便于端上日志与分支判断
            game_type: 'lottery',
            user_name: '',
            timestamp: timestamp || Math.floor(Date.now() / 1000)
        };

        // 通过WebSocket向设备房间发送抽奖启动（对齐设备端监听的事件名）
        console.info(`[lottery_start] 使用配置ID=${configToSend}`);

        // 维护活跃订单映射与设备占用，确保设备返回 lottery_result 时能够补齐 order_id
        try {
            const httpKey = `http_${device_id}_${user_id || 0}`;
            users.set(httpKey, {
                device_id,
                user_id: user_id || 0,
                order_id: order_id || 0,
                order_amount: parseFloat(amount) || 20.00,
                config_id: lotteryData.config_id,
                joined_at: new Date(),
                source: 'http_api'
            });
            console.log(`🧩 HTTP映射写入: key=${httpKey}, order_id=${order_id}, amount=${amount}, config_id=${lotteryData.config_id}`);

            try {
                const { setDeviceBusy } = require('./deviceManager');
                const currentUser = {
                    device_id,
                    user_id: user_id || 0,
                    order_id: order_id || 0,
                    order_amount: parseFloat(amount) || 20.00,
                    config_id: lotteryData.config_id,
                    socket_id: null,
                    joined_at: new Date(),
                    source: 'http_api'
                };
                setDeviceBusy(device_id, currentUser);
                console.log(`🔒 设备占用登记: device=${device_id}, user_id=${currentUser.user_id}, order_id=${currentUser.order_id}`);
            } catch (e) {
                console.warn('⚠️ 设备占用登记失败（忽略）:', e && e.message ? e.message : e);
            }
        } catch (mapErr) {
            console.warn('⚠️ 写入HTTP活跃订单映射失败（非致命）:', mapErr && mapErr.message ? mapErr.message : mapErr);
        }

        io.to(roomName).emit('lottery_start', lotteryData);
        console.log(`🎯 向设备房间 ${roomName} 发送抽奖指令成功`);

        // 设备启动确认后再请求后端开奖（模拟设备准备完成，避免提前开奖）
        try {
            const axios = require('axios');
            setTimeout(async () => {
                try {
                    const confirmUrl = `${config.apiBaseUrl}/lottery/deviceConfirm`;
                    const payload = {
                        device_id,
                        user_id: user_id || 0,
                        config_id: configToSend
                    };
                    console.log('📨 设备确认启动，回调后端 deviceConfirm:', confirmUrl, payload);
                    const resp = await axios.post(confirmUrl, payload, { timeout: 10000 });
                    console.log('✅ deviceConfirm 响应:', resp && resp.data ? resp.data : resp.status);
                } catch (err) {
                    console.error('❌ deviceConfirm 调用失败:', err && err.message ? err.message : err);
                }
            }, 2000);
        } catch (e) {
            console.warn('⚠️ 安排设备确认调用失败（非致命）:', e && e.message ? e.message : e);
        }

        res.json({ success: true, message: '抽奖指令发送成功' });
    } catch (error) {
        console.error('❌ 处理抽奖指令异常:', error);
        res.status(500).json({ success: false, message: '服务器内部错误' });
    }
});

// 改为监听所有地址，便于本机局域网设备/模拟器访问
const HOST = process.env.WS_HOST || '0.0.0.0';
server.listen(config.port, HOST, async () => {
    console.log(`🌍 WebSocket服务器环境: ${config.IS_ONLINE ? '线上' : '本地'}`);
    console.log(`🚀 端口: ${config.port}`);
    console.log(`🔗 API地址: ${config.apiBaseUrl}`);
    console.log(`🚀 WebSocket服务器启动成功!`);
    console.log(`📡 端口: ${config.port}`);
    console.log(`🌐 本地访问: http://127.0.0.1:${config.port}/status`);
    try {
        const os = require('os');
        const ifs = os.networkInterfaces();
        const ips = [];
        Object.values(ifs).forEach(list => (list||[]).forEach(item => { if (item.family === 'IPv4' && !item.internal) ips.push(item.address); }));
        if (ips.length) {
            console.log(`🏠 局域网访问: http://${ips[0]}:${config.port}/status`);
        }
    } catch(_) {}
    console.log(`📱 模拟器访问: http://10.0.2.2:${config.port}/status`);
    console.log(`📱 设备列表: http://127.0.0.1:${config.port}/devices`);
    console.log(`⏰ 启动时间: ${new Date().toLocaleString('zh-CN')}`);
    
    // 测试数据库连接
    await testDBConnection();
});

// 定期清理心跳超时的连接
setInterval(() => {
    const now = new Date();
    const timeoutMs = (config.heartbeatOfflineTimeoutSeconds || 300) * 1000; // 默认5分钟
    const enforce = (typeof config.heartbeatEnforceDisconnect === 'boolean') ? config.heartbeatEnforceDisconnect : false;

    devices.forEach((device, socketId) => {
        const last = device.last_heartbeat || device.connected_at || new Date(0);
        const exceeded = (now - last) > timeoutMs;
        if (exceeded) {
            const socket = io.sockets.sockets.get(socketId);
            console.log(`设备心跳超时${enforce ? '（将断开）' : '（仅巡检离线标记）'}: ${device.device_id}, 超时阈值=${timeoutMs}ms`);
            // 巡检写库：标记离线，提升后台在线/离线准确性
            if (config.enableNodeDirectHeartbeatWrite) {
                updateDeviceOnlineStatus(device.device_id, false).catch(err => {
                    console.error(`❌ 巡检离线写库失败: 设备=${device.device_id}`, err && err.message ? err.message : err);
                });
            }
            if (socket && enforce) {
                safeDisconnect(socket, 'heartbeat_timeout');
            }
        }
    });
}, ((config.heartbeatSweepIntervalSeconds || 60) * 1000)); // 巡检间隔
