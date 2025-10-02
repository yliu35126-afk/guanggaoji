// 配置文件
module.exports = {
    // 服务器配置
    server: {
        port: 3001,
        apiBaseUrl: 'https://yiqilishi.com.cn/index.php/api'
    },
    
    // 数据库配置
    database: {
        host: 'localhost',
        user: '10_1test',
        password: '6yswCY4CaHsjGZzn',
        database: '10_1test',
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