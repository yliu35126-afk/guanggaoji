// 配置文件
module.exports = {
    // 服务器配置
    server: {
        port: 2346,
        apiBaseUrl: 'http://127.0.0.1:8000/api'
    },
    
    // 数据库配置
    database: {
        host: 'localhost',
        user: 'tv923',
        password: '123456',
        database: 'tv923',
        charset: 'utf8mb4',
        timezone: '+08:00'
    },
    
    // CORS配置
    cors: {
        origins: [
            'https://yiqilishi.com.cn', 
            'https://yiqilishi.com.cn', 
            'http://localhost:3000'
        ]
    }
};