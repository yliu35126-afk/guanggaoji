const mysql = require('mysql2/promise');
const OrderStatusService = require('./orderStatusService');

// 数据库连接池配置
const pool = mysql.createPool({
    host: 'localhost',
    user: 'root',
    password: 'root',
    database: 'tv923',
    waitForConnections: true,
    connectionLimit: 10,
    queueLimit: 0,
    charset: 'utf8'
});

/**
 * 查找并锁定可用订单
 */
async function findAndLockAvailableOrder(deviceId) {
    const connection = await pool.getConnection();
    try {
        await connection.beginTransaction();
        
        // 查找可用订单（已支付但未完成的订单）
        const [orders] = await connection.execute(
            `SELECT id, order_id, device_id, pay_status, order_status, prize_id 
             FROM fa_order 
             WHERE device_id = ? AND pay_status = 'paid' AND order_status = 1 AND prize_id = 0
             ORDER BY createtime ASC 
             LIMIT 1 FOR UPDATE`,
            [deviceId]
        );
        
        if (orders.length === 0) {
            await connection.rollback();
            return null;
        }
        
        const order = orders[0];
        
        // 使用统一的订单状态服务更新状态为处理中
        const statusService = new OrderStatusService();
        const result = await statusService.updateOrderStatus(
            order.id,
            2, // 设置为已完成状态，表示正在处理
            null,
            '开始抽奖处理'
        );
        
        if (!result.success) {
            await connection.rollback();
            throw new Error('更新订单状态失败: ' + result.message);
        }
        
        await connection.commit();
        return order;
        
    } catch (error) {
        await connection.rollback();
        throw error;
    } finally {
        connection.release();
    }
}

/**
 * 更新订单状态
 */
async function updateOrderStatus(orderId, status, prizeId = null) {
    try {
        // 使用统一的订单状态服务
        const statusService = new OrderStatusService();
        
        if (prizeId) {
            // 如果有奖品ID，调用抽奖完成处理
            return await statusService.handleLotteryComplete(orderId, prizeId, {
                name: '奖品', // 这里可以根据prizeId查询具体奖品信息
                image: ''
            });
        } else {
            // 普通状态更新
            return await statusService.updateOrderStatus(orderId, status, null, '状态更新');
        }
    } catch (error) {
        console.error('更新订单状态失败:', error);
        return { success: false, message: error.message };
    }
}

/**
 * 获取订单状态
 */
async function getOrderStatus(orderId) {
    try {
        const [rows] = await pool.execute(
            'SELECT order_status, pay_status, prize_id, verification_status FROM fa_order WHERE id = ?',
            [orderId]
        );
        
        if (rows.length === 0) {
            return null;
        }
        
        const order = rows[0];
        
        // 使用统一的订单状态服务计算实际状态
        const actualStatus = OrderStatusService.getActualOrderStatus(order);
        
        return {
            ...order,
            actual_order_status: actualStatus
        };
    } catch (error) {
        console.error('获取订单状态失败:', error);
        return null;
    }
}

module.exports = {
    findAndLockAvailableOrder,
    updateOrderStatus,
    getOrderStatus
};