const mysql = require('mysql2/promise');

// 监控类型常量
const MONITOR_TYPES = {
    ORDER_STATUS_ABNORMAL: 'order_status_abnormal',
    STOCK_INSUFFICIENT: 'stock_insufficient', 
    PAYMENT_FAILED: 'payment_failed',
    DEVICE_OFFLINE: 'device_offline',
    LOTTERY_TIMEOUT: 'lottery_timeout',
    VERIFICATION_OVERDUE: 'verification_overdue'
};

// 告警级别常量
const ALERT_LEVELS = {
    INFO: 'info',
    WARNING: 'warning', 
    ERROR: 'error',
    CRITICAL: 'critical'
};

class BusinessMonitorService {
    constructor() {
        // MySQL数据库配置
        this.dbConfig = {
            host: 'localhost',
            user: 'root',
            password: '123456',
            database: 'tv923',
            charset: 'utf8',
            timezone: '+08:00'
        };
        
        this.pool = mysql.createPool(this.dbConfig);
    }

    /**
     * 记录监控事件
     */
    async recordEvent(type, level, title, content, relatedId = 0, deviceId = 0) {
        try {
            const connection = await this.pool.getConnection();
            
            await connection.execute(`
                INSERT INTO fa_business_monitor_log 
                (type, level, title, content, related_id, device_id, status, createtime)
                VALUES (?, ?, ?, ?, ?, ?, 0, ?)
            `, [type, level, title, content, relatedId, deviceId, Math.floor(Date.now() / 1000)]);
            
            connection.release();
            console.log(`📊 业务监控记录: ${title} - ${content}`);
        } catch (error) {
            console.error('记录监控事件失败:', error);
        }
    }

    /**
     * 检查抽奖超时
     */
    async checkLotteryTimeout() {
        try {
            const connection = await this.pool.getConnection();
            
            // 查找超过5分钟未完成的抽奖订单
            const [rows] = await connection.execute(`
                SELECT id, order_id, device_id, createtime, pay_user
                FROM fa_order 
                WHERE order_status = 2 
                AND prize_id = 0 
                AND createtime < ?
            `, [Math.floor(Date.now() / 1000) - 300]); // 5分钟前
            
            for (const order of rows) {
                await this.recordEvent(
                    MONITOR_TYPES.LOTTERY_TIMEOUT,
                    ALERT_LEVELS.WARNING,
                    '抽奖超时',
                    `订单${order.order_id}抽奖超过5分钟未完成，用户：${order.pay_user}`,
                    order.id,
                    order.device_id
                );
            }
            
            connection.release();
        } catch (error) {
            console.error('检查抽奖超时失败:', error);
        }
    }

    /**
     * 检查设备离线状态
     */
    async checkDeviceOffline() {
        try {
            const connection = await this.pool.getConnection();
            
            // 查找超过10分钟未更新的设备
            const [rows] = await connection.execute(`
                SELECT id, device_id, install_location, updatetime
                FROM fa_device 
                WHERE updatetime < ?
            `, [Math.floor(Date.now() / 1000) - 600]); // 10分钟前
            
            for (const device of rows) {
                await this.recordEvent(
                    MONITOR_TYPES.DEVICE_OFFLINE,
                    ALERT_LEVELS.ERROR,
                    '设备离线',
                    `设备${device.device_id}(${device.install_location})超过10分钟未上线`,
                    0,
                    device.id
                );
            }
            
            connection.release();
        } catch (error) {
            console.error('检查设备离线状态失败:', error);
        }
    }

    /**
     * 检查验证超期
     */
    async checkVerificationOverdue() {
        try {
            const connection = await this.pool.getConnection();
            
            // 查找超过24小时未验证的中奖订单
            const [rows] = await connection.execute(`
                SELECT id, order_id, device_id, prize_name, pay_user, createtime
                FROM fa_order 
                WHERE prize_id > 0 
                AND verification_status = 0 
                AND createtime < ?
            `, [Math.floor(Date.now() / 1000) - 86400]); // 24小时前
            
            for (const order of rows) {
                await this.recordEvent(
                    MONITOR_TYPES.VERIFICATION_OVERDUE,
                    ALERT_LEVELS.WARNING,
                    '验证超期',
                    `订单${order.order_id}中奖${order.prize_name}超过24小时未验证，用户：${order.pay_user}`,
                    order.id,
                    order.device_id
                );
            }
            
            connection.release();
        } catch (error) {
            console.error('检查验证超期失败:', error);
        }
    }

    /**
     * 运行全面监控检查
     */
    async runFullCheck() {
        console.log('🔍 开始业务监控检查...');
        
        await Promise.all([
            this.checkLotteryTimeout(),
            this.checkDeviceOffline(), 
            this.checkVerificationOverdue()
        ]);
        
        console.log('✅ 业务监控检查完成');
    }

    /**
     * 获取监控统计
     */
    async getMonitorStats() {
        try {
            const connection = await this.pool.getConnection();
            
            const [stats] = await connection.execute(`
                SELECT 
                    type,
                    level,
                    COUNT(*) as count,
                    COUNT(CASE WHEN status = 0 THEN 1 END) as unhandled_count
                FROM fa_business_monitor_log 
                WHERE createtime > ?
                GROUP BY type, level
                ORDER BY count DESC
            `, [Math.floor(Date.now() / 1000) - 86400]); // 最近24小时
            
            connection.release();
            return stats;
        } catch (error) {
            console.error('获取监控统计失败:', error);
            return [];
        }
    }
}

module.exports = BusinessMonitorService;