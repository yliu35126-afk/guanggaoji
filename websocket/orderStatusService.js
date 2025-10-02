const mysql = require('mysql2/promise');

// 数据库连接配置
const dbConfig = {
    host: 'localhost',
    user: 'root',
    password: 'root',
    database: 'tv923',
    charset: 'utf8'
};

// 订单状态常量
const ORDER_STATUS = {
    PENDING: 0,      // 待处理
    PROCESSED: 1,    // 已处理
    COMPLETED: 2,    // 已完成
    CANCELLED: 3,    // 已取消
    REFUNDED: 4      // 已退款
};

const PAY_STATUS = {
    PENDING: 'pending',    // 待支付
    PAID: 'paid',         // 已支付
    CANCELLED: 'cancelled', // 已取消
    REFUNDED: 'refunded'   // 已退款
};

const VERIFICATION_STATUS = {
    PENDING: 0,  // 待核销
    VERIFIED: 1  // 已核销
};

/**
 * 统一的订单状态管理服务 (Node.js版本)
 */
class OrderStatusService {
    
    /**
     * 获取数据库连接
     */
    static async getConnection() {
        return await mysql.createConnection(dbConfig);
    }
    
    /**
     * 计算实际订单状态
     */
    static getActualOrderStatus(order) {
        // 如果有中奖信息且订单状态是已取消，需要修正
        if (order.prize_id > 0 && order.order_status == ORDER_STATUS.CANCELLED) {
            // 根据核销状态返回正确状态
            return order.verification_status == VERIFICATION_STATUS.VERIFIED 
                ? ORDER_STATUS.COMPLETED 
                : ORDER_STATUS.PROCESSED;
        }
        
        return parseInt(order.order_status);
    }
    
    /**
     * 记录状态变更日志
     */
    static async logStatusChange(connection, orderId, oldOrderStatus, newOrderStatus, oldPayStatus, newPayStatus, reason) {
        try {
            const currentTime = Math.floor(Date.now() / 1000);
            await connection.execute(
                `INSERT INTO fa_order_status_log 
                (order_id, old_order_status, new_order_status, old_pay_status, new_pay_status, reason, createtime) 
                VALUES (?, ?, ?, ?, ?, ?, ?)`,
                [orderId, oldOrderStatus, newOrderStatus, oldPayStatus, newPayStatus, reason, currentTime]
            );
        } catch (error) {
            console.error('记录状态变更日志失败:', error);
        }
    }
    
    /**
     * 统一更新订单状态
     */
    static async updateOrderStatus(orderId, newOrderStatus, newPayStatus = null, reason = '', additionalFields = {}) {
        const connection = await this.getConnection();
        
        try {
            await connection.beginTransaction();
            
            // 获取当前订单信息
            const [rows] = await connection.execute(
                'SELECT order_status, pay_status FROM fa_order WHERE id = ?',
                [orderId]
            );
            
            if (rows.length === 0) {
                throw new Error('订单不存在');
            }
            
            const currentOrder = rows[0];
            const oldOrderStatus = currentOrder.order_status;
            const oldPayStatus = currentOrder.pay_status;
            
            // 构建更新字段
            const updateFields = {
                order_status: newOrderStatus,
                updatetime: Math.floor(Date.now() / 1000),
                ...additionalFields
            };
            
            if (newPayStatus !== null) {
                updateFields.pay_status = newPayStatus;
            }
            
            // 构建SQL
            const fieldNames = Object.keys(updateFields);
            const placeholders = fieldNames.map(() => '?').join(', ');
            const setClause = fieldNames.map(field => `${field} = ?`).join(', ');
            
            await connection.execute(
                `UPDATE fa_order SET ${setClause} WHERE id = ?`,
                [...Object.values(updateFields), orderId]
            );
            
            // 记录状态变更日志
            await this.logStatusChange(
                connection, 
                orderId, 
                oldOrderStatus, 
                newOrderStatus, 
                oldPayStatus, 
                newPayStatus || oldPayStatus, 
                reason
            );
            
            await connection.commit();
            
            return {
                success: true,
                message: '订单状态更新成功'
            };
            
        } catch (error) {
            await connection.rollback();
            return {
                success: false,
                message: error.message
            };
        } finally {
            await connection.end();
        }
    }
    
    /**
     * 处理支付成功
     */
    static async handlePaymentSuccess(orderId, transactionId = '') {
        return await this.updateOrderStatus(
            orderId,
            ORDER_STATUS.PROCESSED,
            PAY_STATUS.PAID,
            '支付成功',
            transactionId ? { wx_transaction_id: transactionId } : {}
        );
    }
    
    /**
     * 处理抽奖完成
     */
    static async handleLotteryComplete(orderId, prizeId, prizeInfo) {
        const additionalFields = {
            prize_id: prizeId,
            prize_name: prizeInfo.name || '未知奖品',
            prize_image: prizeInfo.image || ''
        };
        
        return await this.updateOrderStatus(
            orderId,
            ORDER_STATUS.COMPLETED,
            null,
            '抽奖完成',
            additionalFields
        );
    }
    
    /**
     * 处理核销完成
     */
    static async handleVerificationComplete(orderId) {
        return await this.updateOrderStatus(
            orderId,
            ORDER_STATUS.COMPLETED,
            null,
            '核销完成',
            {
                verification_status: VERIFICATION_STATUS.VERIFIED,
                verification_time: Math.floor(Date.now() / 1000)
            }
        );
    }
    
    /**
     * 处理退款
     */
    static async handleRefund(orderId, refundId = '') {
        return await this.updateOrderStatus(
            orderId,
            ORDER_STATUS.REFUNDED,
            PAY_STATUS.REFUNDED,
            '订单退款',
            refundId ? { refund_id: refundId } : {}
        );
    }
    
    /**
     * 处理取消
     */
    static async handleCancel(orderId, reason = '用户取消') {
        return await this.updateOrderStatus(
            orderId,
            ORDER_STATUS.CANCELLED,
            PAY_STATUS.CANCELLED,
            reason
        );
    }
}

module.exports = OrderStatusService;