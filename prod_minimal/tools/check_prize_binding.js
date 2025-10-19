#!/usr/bin/env node

const path = require('path');
const { createRequire } = require('module');

// Resolve backend directory that already contains Node deps and DB config
const backendDir = path.resolve(__dirname, '../backend/prod_minimal/websocket.backup-20251015-050507');
const backendPkg = path.join(backendDir, 'package.json');
const backendRequire = createRequire(backendPkg);

let mysql;
let backendConfig;
try {
  mysql = backendRequire('mysql2/promise');
  backendConfig = backendRequire(path.join(backendDir, 'config.js'));
} catch (err) {
  console.error('❌ 无法加载后端依赖或配置：', err.message);
  console.error('请确保后端目录存在并已安装依赖：', backendDir);
  process.exit(1);
}

const deviceId = process.argv[2];
const overrideConfigId = process.argv[3] ? parseInt(process.argv[3], 10) : null;

if (!deviceId) {
  console.error('用法：node tools/check_prize_binding.js <device_id> [config_id]');
  process.exit(1);
}

const dbConf = backendConfig.database || backendConfig.mysql || {};
const localBaseUrl = 'http://127.0.0.1:8000/index.php';

async function main() {
  const pool = await mysql.createPool({
    host: dbConf.host,
    user: dbConf.user,
    password: dbConf.password,
    database: dbConf.database,
    port: dbConf.port || 3306,
    waitForConnections: true,
    connectionLimit: 5,
    charset: 'utf8mb4',
  });

  try {
    console.log(`✅ device_id: ${deviceId}`);

    // ① 查询设备绑定
    const [devRows] = await pool.query(
      'SELECT id, device_id, profit_config_ids, config_id FROM fa_device WHERE device_id = ?',
      [deviceId]
    );
    if (devRows.length === 0) {
      console.log('❌ 设备不存在于 fa_device');
      return;
    }
    const dev = devRows[0];

    let profitConfigIds = [];
    try {
      if (typeof dev.profit_config_ids === 'string') {
        profitConfigIds = JSON.parse(dev.profit_config_ids || '[]');
      } else if (Array.isArray(dev.profit_config_ids)) {
        profitConfigIds = dev.profit_config_ids;
      }
    } catch (e) {
      // ignore parse error
    }

    const currentConfigId = dev.config_id ? parseInt(dev.config_id, 10) : null;
    let configIdToUse = overrideConfigId || currentConfigId || (profitConfigIds[0] ? parseInt(profitConfigIds[0], 10) : null);

    console.log(`✅ bound profit_config_ids: ${JSON.stringify(profitConfigIds)}`);
    console.log(`✅ current config_id: ${currentConfigId ?? 'NULL'}${overrideConfigId ? ` (override=${overrideConfigId})` : ''}`);

    if (!configIdToUse) {
      console.log('❌ 无可用配置ID（config_id 为空且 profit_config_ids 为空）');
      return;
    }

    if (!currentConfigId) {
      await pool.query('UPDATE fa_device SET config_id = ? WHERE device_id = ?', [configIdToUse, deviceId]);
      console.log(`🔧 已修复空的 config_id -> ${configIdToUse}`);
    }

    // ② 查询配置有效性（移除 name 字段兼容不同数据库结构）
    const [cfgRows] = await pool.query(
      'SELECT id, status, config_data, lottery_amount FROM fa_profit_config WHERE id = ?',
      [configIdToUse]
    );
    if (cfgRows.length === 0) {
      console.log(`❌ 配置 ${configIdToUse} 不存在`);
      return;
    }
    const cfg = cfgRows[0];

    console.log(`✅ config_id: ${cfg.id}, status=${cfg.status}`);

    let cfgData; let prizesCount = 0;
    try {
      cfgData = cfg.config_data ? JSON.parse(cfg.config_data) : null;
      const merchant = (((cfgData || {}).prizes || {}).merchant || {}).data || [];
      const supplier = (((cfgData || {}).prizes || {}).supplier || {}).data || [];
      prizesCount = merchant.length + supplier.length;
    } catch (e) {
      console.log('⚠️ 配置 config_data JSON 解析失败');
    }
    console.log(`✅ config_data: ${cfgData ? 'valid' : 'empty'}, prizes count: ${prizesCount}`);

    // ③ 查询实际启用奖品（按活动价）
    const lotAmt = cfg.lottery_amount ?? null;
    if (lotAmt != null) {
      const [prizeRows] = await pool.query(
        'SELECT COUNT(*) AS c FROM fa_prize WHERE status=1 AND activity_price = ?',
        [lotAmt]
      );
      console.log(`✅ fa_prize 可用数量 (status=1 & activity_price=${lotAmt}): ${prizeRows[0].c}`);
    } else {
      console.log('⚠️ 配置未设置 lottery_amount，跳过 fa_prize 筛查');
    }

    // ④ 调用后端接口 list_fenrun（本地）
    const url = `${localBaseUrl}/api/prizeapi/list_fenrun?device_id=${encodeURIComponent(deviceId)}&config_id=${encodeURIComponent(configIdToUse)}&limit=16`;
    console.log(`🌐 请求: ${url}`);

    let listCount = 0;
    try {
      const resp = await fetch(url);
      const json = await resp.json();
      const dataList = (((json || {}).data || {}).list) || [];
      listCount = Array.isArray(dataList) ? dataList.length : 0;
      console.log(`✅ list_fenrun 返回: code=${json.code}, msg=${json.msg}, count=${listCount}`);
    } catch (e) {
      console.log(`❌ 接口调用失败: ${e.message}`);
    }

    console.log('——— 总结 ———');
    console.log(`device_id: ${deviceId}`);
    console.log(`config_id: ${configIdToUse}`);
    console.log(`config_data prizes: ${prizesCount}`);
    console.log(`list_fenrun count: ${listCount}`);
  } finally {
    await pool.end();
  }
}

main().catch(err => {
  console.error('脚本错误：', err);
  process.exit(1);
});