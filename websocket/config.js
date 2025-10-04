// 配置文件
module.exports = {
    // 服务器配置
    server: {
        port: 3001,
        apiBaseUrl: 'https://yiqilishi.com.cn/api'
    },
    
    // 数据库配置
    database: {
        host: 'yiqilishi.com.cn',
        user: '202510042239',
        password: '202510042239',
        database: '202510042239',
        charset: 'utf8mb4',
        timezone: '+08:00'
    },
    
    // CORS配置
    cors: {
        origins: [
            'https://yiqilishi.com.cn', 
            'http://localhost:3000',
            'http://127.0.0.1:8000',
            'http://localhost:8000',
            'http://127.0.0.1:8080',
            'http://localhost:8080',
            '*' // 开发环境允许所有来源
        ]
    }
};