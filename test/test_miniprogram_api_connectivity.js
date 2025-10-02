// 小程序API联通性测试脚本
// 测试修复后的小程序API是否能正常连接后端

const config = {
  baseUrl: 'https://yiqilishi.com.cn/',
  apiUrl: 'https://yiqilishi.com.cn/api/',
  adminUrl: 'https://yiqilishi.com.cn/gWRGDVqZTd.php'
};

// 测试用例配置
const testCases = [
  {
    name: '设备分润配置接口',
    url: config.apiUrl + 'device/profitconfig',
    method: 'GET',
    params: { device_id: 'DEV_D10CC325258AF761' },
    expectedCode: 1
  },
  {
    name: '设备注册接口',
    url: config.apiUrl + 'device/register',
    method: 'POST',
    params: { 
      device_id: 'DEV_TEST_001',
      install_location: '测试位置',
      merchant: '测试商户'
    },
    expectedCode: 1
  },
  {
    name: '奖品列表接口',
    url: config.apiUrl + 'prizeapi/list',
    method: 'GET',
    params: { 
      device_id: 'DEV_D10CC325258AF761',
      config_id: 1
    },
    expectedCode: [0, 1] // 可能返回0（未配置）或1（成功）
  },
  {
    name: '二维码生成接口',
    url: config.apiUrl + 'qrcode/generate',
    method: 'POST',
    params: { 
      device_code: 'DEV_TEST_001',
      type: 'device'
    },
    expectedCode: 1
  },
  {
    name: '小程序码生成接口',
    url: config.apiUrl + 'minicode/generate',
    method: 'POST',
    params: { 
      device_code: 'DEV_TEST_001'
    },
    expectedCode: [0, 1] // 可能因为微信配置问题返回0
  },
  {
    name: '获取指定金额奖品接口',
    url: config.baseUrl + 'gWRGDVqZTd.php?addons=&controller=Device&action=profitprizes',
    method: 'GET',
    params: { 
      device_id: 'DEV_D10CC325258AF761',
      lottery_amount: 20
    },
    expectedCode: [0, 1]
  },
  {
    name: '智能抽奖接口',
    url: config.baseUrl + 'gWRGDVqZTd.php?addons=&controller=Device&action=smartLottery',
    method: 'POST',
    params: { 
      device_id: 'DEV_D10CC325258AF761',
      config_id: 1,
      user_openid: 'test_openid'
    },
    expectedCode: [0, 1]
  },
  {
    name: 'Token检查接口',
    url: config.baseUrl + 'gWRGDVqZTd.php?addons=&controller=Token&action=check',
    method: 'GET',
    params: {},
    expectedCode: [0, 401], // 未授权或token无效
    headers: { 'Authorization': 'Bearer test_token' }
  }
];

// 执行测试函数
async function runTest(testCase) {
  console.log(`\n🧪 测试: ${testCase.name}`);
  console.log(`📍 URL: ${testCase.url}`);
  
  try {
    const options = {
      method: testCase.method,
      headers: {
        'Content-Type': 'application/json',
        'User-Agent': 'MiniProgram-API-Test/1.0',
        ...(testCase.headers || {})
      }
    };

    let url = testCase.url;
    
    if (testCase.method === 'GET' && testCase.params) {
      const params = new URLSearchParams(testCase.params);
      url += (url.includes('?') ? '&' : '?') + params.toString();
    } else if (testCase.method === 'POST' && testCase.params) {
      options.body = JSON.stringify(testCase.params);
    }

    console.log(`🔗 完整URL: ${url}`);
    
    const response = await fetch(url, options);
    const data = await response.json();
    
    console.log(`📊 HTTP状态: ${response.status}`);
    console.log(`📋 响应数据:`, JSON.stringify(data, null, 2));
    
    // 验证响应格式
    const hasValidFormat = data.hasOwnProperty('code') && data.hasOwnProperty('msg');
    
    if (!hasValidFormat) {
      console.log(`❌ 响应格式不符合规范 - 缺少code或msg字段`);
      return false;
    }
    
    // 验证状态码
    const expectedCodes = Array.isArray(testCase.expectedCode) ? testCase.expectedCode : [testCase.expectedCode];
    const isValidCode = expectedCodes.includes(data.code) || expectedCodes.includes(response.status);
    
    if (isValidCode) {
      console.log(`✅ 测试通过 - 状态码: ${data.code}, 消息: ${data.msg}`);
      return true;
    } else {
      console.log(`⚠️  状态码不符合预期 - 实际: ${data.code}, 预期: ${expectedCodes.join('或')}`);
      return false;
    }
    
  } catch (error) {
    console.log(`❌ 请求失败:`, error.message);
    return false;
  }
}

// 主测试函数
async function runAllTests() {
  console.log('🚀 开始小程序API联通性测试');
  console.log('=' .repeat(60));
  
  let passedTests = 0;
  let totalTests = testCases.length;
  
  for (const testCase of testCases) {
    const result = await runTest(testCase);
    if (result) {
      passedTests++;
    }
    
    // 添加延迟避免请求过快
    await new Promise(resolve => setTimeout(resolve, 1000));
  }
  
  console.log('\n' + '=' .repeat(60));
  console.log(`📈 测试结果: ${passedTests}/${totalTests} 通过`);
  console.log(`📊 通过率: ${((passedTests / totalTests) * 100).toFixed(1)}%`);
  
  if (passedTests === totalTests) {
    console.log('🎉 所有测试通过！API联通性正常');
  } else {
    console.log('⚠️  部分测试失败，请检查API配置和后端服务');
  }
  
  // 生成测试报告
  const report = {
    timestamp: new Date().toISOString(),
    total: totalTests,
    passed: passedTests,
    failed: totalTests - passedTests,
    passRate: ((passedTests / totalTests) * 100).toFixed(1) + '%',
    details: testCases.map((testCase, index) => ({
      name: testCase.name,
      url: testCase.url,
      status: index < passedTests ? 'PASS' : 'FAIL'
    }))
  };
  
  console.log('\n📄 详细测试报告:');
  console.log(JSON.stringify(report, null, 2));
  
  return report;
}

// 如果是Node.js环境，直接运行测试
if (typeof module !== 'undefined' && module.exports) {
  // Node.js环境需要安装node-fetch: npm install node-fetch
  const fetch = require('node-fetch');
  runAllTests().catch(console.error);
  module.exports = { runAllTests, testCases };
} else {
  // 浏览器环境
  window.MiniProgramAPITest = { runAllTests, testCases };
}