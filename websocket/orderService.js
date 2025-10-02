const { pool } = require('./database');

// 订单服务模块

async function findAvailableOrder(openid) {
    const connection = await pool.getConnection();
    let existingOrder = null;
    try {
        await connection.beginTransaction();
        
        // 查找可用的已支付订单
        console.log(`🔍 查找订单条件: openid=${openid}`);
        
        // 先查看该用户的所有订单
        const [allOrders] = await connection.execute(
            `SELECT id, order_id, pay_status, order_status, prize_id, order_amount, config_id, createtime FROM fa_order 
             WHERE openid = ? ORDER BY createtime DESC LIMIT 5`,
            [openid]
        );
        console.log(`📋 该用户所有订单:`, allOrders);
        
        // 再查找可用订单
        const [rows] = await connection.execute(
            `SELECT id, order_amount, config_id FROM fa_order 
             WHERE openid = ? AND pay_status = 'paid' AND order_status IN (0, 1) AND prize_id = 0 
             ORDER BY createtime DESC LIMIT 1 FOR UPDATE`,
            [openid]
        );
        console.log(`🎯 可用订单查询结果:`, rows);
        
        if (rows.length > 0) {
            existingOrder = rows[0];
            
            // 立即标记该订单为正在使用
            await connection.execute(
                `UPDATE fa_order SET order_status = 2, updatetime = ? WHERE id = ?`,
                [Math.floor(Date.now() / 1000), existingOrder.id]
            );
            
            console.log(`🔒 锁定订单: ID=${existingOrder.id}, 金额=${existingOrder.order_amount}元`);
        }
        
        await connection.commit();
        return existingOrder;
    } catch (error) {
        await connection.rollback();
        console.error('❌ 查询或锁定订单失败:', error);
        throw error;
    } finally {
        connection.release();
    }
}

async function updateOrderStatus(orderId, status, prizeId = 0) {
    const connection = await pool.getConnection();
    try {
        await connection.execute(
            `UPDATE fa_order SET order_status = ?, prize_id = ?, updatetime = ? WHERE id = ?`,
            [status, prizeId, Math.floor(Date.now() / 1000), orderId]
        );
        console.log(`📝 订单状态更新: 订单ID=${orderId}, 状态=${status}`);
        return { success: true };
    } catch (error) {
        console.error('❌ 更新订单状态失败:', error);
        return { success: false, error: error.message };
    } finally {
        connection.release();
    }
}

async function getOrderStatus(orderId) {
    const connection = await pool.getConnection();
    try {
        const [rows] = await connection.execute(
            'SELECT order_status, prize_id FROM fa_order WHERE id = ?',
            [orderId]
        );
        
        if (rows.length > 0) {
            return rows[0];
        }
        return null;
    } catch (error) {
        console.error('❌ 查询订单状态失败:', error);
        return null;
    } finally {
        connection.release();
    }
}

module.exports = {
    findAvailableOrder,
    updateOrderStatus,
    getOrderStatus
};