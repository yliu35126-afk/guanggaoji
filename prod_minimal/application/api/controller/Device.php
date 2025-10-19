<?php

namespace app\api\controller;

use app\common\controller\Api;
use app\admin\model\Device as DeviceModel;
use app\common\service\BusinessMonitorService;
use app\common\library\PrizeService;
use app\common\library\IpLocationService;
use app\common\service\RegionMatcher;
use app\common\service\WifiLocator;
use app\common\service\ReverseGeocoder;
use app\common\library\UnifiedResponse;
use app\common\validate\DeviceValidate;
use app\common\validate\PrizeValidate;
use think\Request;

/**
 * 设备接口
 */
class Device extends Api
{
    protected $noNeedLogin = ['register', 'info', 'devicelist', 'startgame', 'init', 'updateLocation', 'profitconfig', 'profitconfigdetail', 'currentConfig', 'setCurrentConfig', 'profitprizes', 'shareContent', 'smartLottery', 'roundLottery', 'randomLottery', 'heartbeat'];
    protected $noNeedRight = ['*'];

    /**
     * 设备注册接口
     * 用于接收设备访问请求，记录设备唯一标识码
     */
    public function register()
    {
        // 支持JSON和表单两种数据格式
        $device_id = $this->request->param('device_id') ?: $this->request->post('device_id');
        
        if (empty($device_id)) {
            return json([
                'code' => 0,
                'msg' => '设备ID不能为空',
                'data' => null,
                'timestamp' => time()
            ]);
        }
        
        // 查找设备是否已存在
        $device = DeviceModel::where('device_id', $device_id)->find();
        
        if ($device) {
            // 设备已存在，仅更新访问时间，保留用户已绑定的分润配置
            $device->updatetime = time();
            $device->save();

            // 首次地区绑定：根据当前请求的IP/WiFi自动匹配省市区
            try {
                $this->bindRegionFromRequestIfUnset($device);
            } catch (\Throwable $e) { /* 绑定失败不影响流程 */ }
            
            // 业务监控：检查设备离线状态
            try {
                BusinessMonitorService::checkDeviceOffline();
            } catch (\Exception $e) {
                \think\Log::error('设备离线监控异常: ' . $e->getMessage());
            }
            
            return json([
                'code' => 1,
                'msg' => '设备访问记录成功',
                'data' => [
                    'device_id' => $device_id,
                    'status' => 'updated',
                    'message' => '更新设备访问时间'
                ],
                'timestamp' => time()
            ]);
        } else {
                        // 新设备，创建记录
            $data = [
                'device_id' => $device_id,
                'install_location' => $this->request->param('install_location') ?: $this->request->post('install_location', ''),
                'merchant' => $this->request->param('merchant') ?: $this->request->post('merchant', ''),
                'is_debug' => $this->request->param('is_debug') ?: $this->request->post('is_debug', 0),
                'profit_config_ids' => json_encode([], JSON_UNESCAPED_UNICODE),
                'createtime' => time(),
                'updatetime' => time()
            ];
            
            $device = DeviceModel::create($data);

            // 新设备注册后尝试自动进行地区绑定
            try {
                $this->bindRegionFromRequestIfUnset($device);
            } catch (\Throwable $e) { /* 忽略绑定异常 */ }
            
            return json([
                'code' => 1,
                'msg' => '设备注册成功',
                'data' => [
                    'device_id' => $device_id,
                    'status' => 'created',
                    'message' => '新设备注册成功'
                ],
                'timestamp' => time()
            ]);
        }
    }
    
    /**
     * 设备初始化状态检测
     * POST /api/device/init
     */
    public function init()
    {
        $deviceId = $this->request->param('device_id', '');
        
        // 验证设备ID参数
        if (empty($deviceId)) {
            return json([
                'code' => 0,
                'msg' => '设备ID不能为空',
                'time' => date('Y-m-d H:i:s'),
                'data' => ''
            ]);
        }
        
        try {
            // 查询设备信息
            $device = \think\Db::name('device')->where('device_id', $deviceId)->find();
            
            if (!$device) {
                return json([
                    'code' => 0,
                    'msg' => '设备不存在，请先注册设备',
                    'time' => date('Y-m-d H:i:s'),
                    'data' => ''
                ]);
            }
            
            // 定义所有角色字段
            $roleFields = [
                'sheng_daili_id' => '省代理',
                'shi_daili_id' => '市代理',
                'quxian_daili_id' => '区县代理',
                'shebei_goumaizhe_id' => '设备购买者',
                'shebei_pushezhe_id' => '设备铺设者',
                'shiti_shangjia_id' => '实体商家'
            ];
            
            $boundRoles = [];
            $missingRoles = [];
            
            // 检查每个角色的绑定状态
            foreach ($roleFields as $field => $name) {
                if (!empty($device[$field]) && $device[$field] > 0) {
                    $boundRoles[] = [
                        'field' => $field,
                        'name' => $name,
                        'admin_id' => (int)$device[$field]
                    ];
                } else {
                    $missingRoles[] = [
                        'field' => $field,
                        'name' => $name
                    ];
                }
            }
            
            // 单独检查奖品供应商（支持多选）
            $jiangpinGongyingshangIds = [];
            if (!empty($device['jiangpin_gongyingshang_ids'])) {
                try {
                    $jiangpinGongyingshangIds = json_decode($device['jiangpin_gongyingshang_ids'], true);
                    if (!is_array($jiangpinGongyingshangIds)) {
                        $jiangpinGongyingshangIds = [];
                    }
                } catch (\Exception $e) {
                    $jiangpinGongyingshangIds = [];
                }
            }
            
            // 如果没有多选数据，检查单选字段
            if (empty($jiangpinGongyingshangIds) && !empty($device['jiangpin_gongyingshang_id']) && $device['jiangpin_gongyingshang_id'] > 0) {
                $jiangpinGongyingshangIds = [$device['jiangpin_gongyingshang_id']];
            }
            
            if (!empty($jiangpinGongyingshangIds)) {
                // 已绑定奖品供应商
                $boundRoles[] = [
                    'field' => 'jiangpin_gongyingshang_ids',
                    'name' => '奖品供应商',
                    'admin_ids' => $jiangpinGongyingshangIds
                ];
            } else {
                // 未绑定奖品供应商
                $missingRoles[] = [
                    'field' => 'jiangpin_gongyingshang_id',
                    'name' => '奖品供应商'
                ];
            }
            
            // 设备分润与奖品检测 - 检测是否绑定默认活动配置
            // 测试设备跳过奖品不足检查（register 时写入 is_debug=1）
            $isDebugDevice = !empty($device['is_debug']) && (int)$device['is_debug'] === 1;
            $prizeCheck = [
                'sufficient' => false,
                'current_count' => 0,
                'required_count' => 16,
                'message' => ''
            ];

            if ($isDebugDevice) {
                // 测试设备：不进行奖品数量与分润配置检查，直接视为充足
                $prizeCheck['sufficient'] = true;
                $prizeCheck['message'] = '测试设备模式（is_debug=1），已跳过奖品数量检查';
            } else {
                // 非测试设备，执行原有分润配置与奖品数量检测
                // 检查设备是否绑定了分润配置
                $profitConfigIds = [];
                if (!empty($device['profit_config_ids'])) {
                    try {
                        $profitConfigIds = json_decode($device['profit_config_ids'], true);
                        if (!is_array($profitConfigIds)) {
                            $profitConfigIds = [];
                        }
                    } catch (\Exception $e) {
                        $profitConfigIds = [];
                    }
                }

                // 检查设备绑定的任一分润配置是否有效，并统计奖品数量
                $totalPrizeCount = 0;
                $checkedConfigId = null;
                foreach ((array)$profitConfigIds as $cfgId) {
                    $profitConfig = \think\Db::name('profit_config')->where('id', intval($cfgId))->find();
                    if ($profitConfig && !empty($profitConfig['config_data'])) {
                        $checkedConfigId = intval($cfgId);
                        $configData = json_decode($profitConfig['config_data'], true);
                        if (isset($configData['prizes'])) {
                            if (isset($configData['prizes']['merchant']['data']) && is_array($configData['prizes']['merchant']['data'])) {
                                $totalPrizeCount += count($configData['prizes']['merchant']['data']);
                            }
                            if (isset($configData['prizes']['supplier']['data']) && is_array($configData['prizes']['supplier']['data'])) {
                                $totalPrizeCount += count($configData['prizes']['supplier']['data']);
                            }
                        }
                        if ($totalPrizeCount >= 16) { break; }
                    }
                }
                if ($checkedConfigId === null) {
                    $prizeCheck['message'] = '设备未绑定有效分润配置或配置数据为空';
                } elseif ($totalPrizeCount < 16) {
                    $prizeCheck['message'] = '当前有效配置奖品数量不足16个';
                }
                
                $prizeCheck['current_count'] = $totalPrizeCount;
                
                if ($totalPrizeCount >= 16) {
                    $prizeCheck['sufficient'] = true;
                    $prizeCheck['message'] = "默认活动奖品充足，当前有 {$totalPrizeCount} 个奖品";
                } else {
                    $prizeCheck['message'] = "默认活动奖品不足，当前有 {$totalPrizeCount} 个奖品，至少需要 16 个奖品";
                }
            }
            
            // 初始化判定（方案A）：商家已绑定 + 奖品数量充足
            // 说明：代理等其他角色允许后补，不再作为初始化的硬性条件
            $hasMerchantBound = !empty($device['shiti_shangjia_id']);
            $isInitialized = $hasMerchantBound && $prizeCheck['sufficient'];
            $status = $isInitialized ? 'ready' : 'incomplete';
            $message = $isInitialized ? '设备已初始化（最低要求），可以正常使用' : '设备初始化不完整，需要完善配置';
            
            // 构建设备基本信息
            $deviceInfo = [
                'install_location' => $device['install_location'],
                'merchant' => $device['merchant'],
                'is_debug' => (int)$device['is_debug'],
                'createtime' => $device['createtime'] ? date('Y-m-d H:i:s', $device['createtime']) : '',
                'updatetime' => $device['updatetime'] ? date('Y-m-d H:i:s', $device['updatetime']) : ''
            ];

            // 新增：是否需要位置授权（当安装位置为空或为占位值时）
            $needLocationPermission = empty($device['install_location']) || $device['install_location'] === 'Android设备';
            // 新增：是否应自动关闭弹窗（达到最低初始化要求时）
            $autoCloseDialog = $isInitialized ? true : false;

            // 管理端强制关闭注册页标记（覆盖自动关闭逻辑）
            try {
                $forceCloseOverride = cache('device_force_close_' . $deviceId);
                if (!empty($forceCloseOverride)) {
                    $autoCloseDialog = true;
                }
            } catch (\Throwable $e) { /* 忽略缓存异常 */ }

            // 返回设备绑定的分润配置ID列表以及推荐的配置ID（用于APP默认加载）
            $profitConfigIds = [];
            if (!empty($device['profit_config_ids'])) {
                try {
                    $profitConfigIds = json_decode($device['profit_config_ids'], true);
                    if (!is_array($profitConfigIds)) {
                        $profitConfigIds = [];
                    }
                } catch (\Exception $e) {
                    $profitConfigIds = [];
                }
            }
            // 推荐配置策略：优先使用设备已绑定的第一个配置；若未绑定则回退到 0.01 元默认配置
            $recommendedConfigId = null;
            if (!empty($profitConfigIds)) {
                $first = is_array($profitConfigIds) ? reset($profitConfigIds) : null;
                $recommendedConfigId = $first !== null ? (int)$first : null;
            }
            // 若无绑定配置，则保持推荐配置为null，由前端或currentConfig兜底
            if ($recommendedConfigId === null) {
                $recommendedConfigId = null;
            }
            
            // 更新设备心跳时间
            \think\Db::name('device')->where('device_id', $deviceId)->update([
                'last_heartbeat_time' => date('c'),
                'last_online_time' => date('c'),
                'updatetime' => time()
            ]);
            
            // 返回完整的初始化状态信息，增加 lottery_amount 字段
            return json([
                'code' => 1,
                'msg' => '设备初始化状态检测完成',
                'time' => date('Y-m-d H:i:s'),
                'data' => [
                    'device_id' => $device['device_id'],
                    'is_initialized' => $isInitialized,
                    'status' => $status,
                    'message' => $message,
                    'missing_roles' => $missingRoles,
                    'bound_roles' => $boundRoles,
                    'prize_check' => $prizeCheck,
                    'lottery_amount' => isset($device['lottery_amount']) ? (int)$device['lottery_amount'] : 0,
                    'device_info' => $deviceInfo,
                    'need_location_permission' => (bool)$needLocationPermission,
                    'auto_close_dialog' => (bool)$autoCloseDialog,
                    'profit_config_ids' => array_map('intval', (array)$profitConfigIds),
                    'recommended_config_id' => $recommendedConfigId === null ? null : (int)$recommendedConfigId
                ]
            ]);
            
        } catch (\Exception $e) {
            return json([
                'code' => 0,
                'msg' => '设备初始化状态检测失败：' . $e->getMessage(),
                'time' => date('Y-m-d H:i:s'),
                'data' => ''
            ]);
        }
    }

    /**
     * 心跳/上线/离线落库接口
     * POST /api/device/heartbeat
     * 参数：device_id(string, 必填), event(string, 可选: online|heartbeat|offline), timestamp(int|ISO字符串, 可选)
     */
    public function heartbeat()
    {
        $deviceId = $this->request->param('device_id', '');
        $event = strtolower($this->request->param('event', 'heartbeat'));
        $ts = $this->request->param('timestamp', '');

        if (empty($deviceId)) {
            return json(['code' => 0, 'msg' => '设备ID不能为空', 'time' => time(), 'data' => null]);
        }

        // 统一时间格式为 Y-m-d H:i:s
        $nowStr = date('Y-m-d H:i:s');
        if (!empty($ts)) {
            // 兼容 ISO8601 与 Unix 时间戳
            try {
                if (is_numeric($ts)) {
                    $nowStr = date('Y-m-d H:i:s', intval($ts));
                } else {
                    $parsed = strtotime($ts);
                    if ($parsed) { $nowStr = date('Y-m-d H:i:s', $parsed); }
                }
            } catch (\Throwable $e) {}
        }

        try {
            $device = \think\Db::name('device')->where('device_id', $deviceId)->find();
            if (!$device) {
                return json(['code' => 0, 'msg' => '设备不存在', 'time' => time(), 'data' => null]);
            }

            $update = [
                'updatetime' => time(),
            ];

            // 检测表字段，避免写入不存在的列
            $fields = \think\Db::name('device')->getTableFields();
            $hasHeartbeat = in_array('last_heartbeat_time', $fields);
            $hasOnline = in_array('last_online_time', $fields);
            $hasIsOnline = in_array('is_online', $fields);

            switch ($event) {
                case 'online':
                    if ($hasOnline) { $update['last_online_time'] = $nowStr; }
                    if ($hasHeartbeat) { $update['last_heartbeat_time'] = $nowStr; }
                    if ($hasIsOnline) { $update['is_online'] = 1; }
                    break;
                case 'offline':
                    if ($hasHeartbeat) { $update['last_heartbeat_time'] = $nowStr; }
                    if ($hasIsOnline) { $update['is_online'] = 0; }
                    break;
                case 'heartbeat':
                default:
                    if ($hasHeartbeat) { $update['last_heartbeat_time'] = $nowStr; }
                    if ($hasIsOnline) { $update['is_online'] = 1; }
                    break;
            }

            // 写入心跳日志（便于排查设备在线/离线问题）
            try {
                \think\Log::info('[device_heartbeat] ' . json_encode([
                    'device_id' => $deviceId,
                    'event' => $event,
                    'timestamp' => $nowStr,
                    'updated_fields' => $update,
                    'ip' => $this->request->ip(),
                    'ua' => $this->request->header('User-Agent')
                ], JSON_UNESCAPED_UNICODE));
            } catch (\Throwable $ignore) {}

            \think\Db::name('device')->where('device_id', $deviceId)->update($update);

            return json([
                'code' => 1,
                'msg' => '心跳信息更新成功',
                'time' => time(),
                'data' => [
                    'device_id' => $deviceId,
                    'event' => $event,
                    'updated' => $update
                ]
            ]);
        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '更新失败: ' . $e->getMessage(), 'time' => time(), 'data' => null]);
        }
    }

    /**
     * 更新设备安装位置
     * POST /api/device/updateLocation
     */
    public function updateLocation()
    {
        $deviceId = $this->request->param('device_id', '');
        $installLocation = $this->request->param('install_location', '');

        if (empty($deviceId)) {
            return json(['code' => 0, 'msg' => '设备ID不能为空', 'time' => date('Y-m-d H:i:s'), 'data' => null]);
        }
        if (empty($installLocation)) {
            return json(['code' => 0, 'msg' => '安装位置不能为空', 'time' => date('Y-m-d H:i:s'), 'data' => null]);
        }

        try {
            $device = \think\Db::name('device')->where('device_id', $deviceId)->find();
            if (!$device) {
                return json(['code' => 0, 'msg' => '设备不存在', 'time' => date('Y-m-d H:i:s'), 'data' => null]);
            }

            \think\Db::name('device')->where('device_id', $deviceId)->update([
                'install_location' => $installLocation,
                'updatetime' => time(),
            ]);

            // 若设备尚未绑定省市区，尝试依据本次请求的IP/WiFi进行自动绑定
            try {
                $fresh = DeviceModel::where('device_id', $deviceId)->find();
                if ($fresh) { $this->bindRegionFromRequestIfUnset($fresh); }
            } catch (\Throwable $e) { /* 忽略绑定异常 */ }

            return json([
                'code' => 1,
                'msg' => '安装位置已更新',
                'time' => date('Y-m-d H:i:s'),
                'data' => [
                    'device_id' => $deviceId,
                    'install_location' => $installLocation
                ]
            ]);
        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '更新失败：' . $e->getMessage(), 'time' => date('Y-m-d H:i:s'), 'data' => null]);
        }
    }

    /**
     * 获取设备信息
     */
    public function info()
    {
        // 兼容设备ID来源：优先路由参数，其次查询参数，最后设备码
        $identifier = $this->request->param('device_id');
        if (empty($identifier)) {
            $identifier = $this->request->request('device_id');
        }
        if (empty($identifier)) {
            $identifier = $this->request->param('device_code') ?: $this->request->request('device_code');
        }

        if (empty($identifier)) {
            return UnifiedResponse::error('设备ID不能为空');
        }

        try {
            // 优先按 device_id 查询
            $device = DeviceModel::where('device_id', $identifier)->find();

            // 若未找到，再尝试 device_code（捕获列不存在的异常）
            if (!$device) {
                try {
                    $device = DeviceModel::where('device_code', $identifier)->find();
                } catch (\Exception $e) {
                    // 忽略：在没有 device_code 列的库上兼容返回未找到
                }
            }
        } catch (\Throwable $e) {
            // 统一处理数据库连接/查询异常与致命错误，避免 500
            return UnifiedResponse::error('查询失败：' . $e->getMessage());
        }

        if (!$device) {
            return UnifiedResponse::error('设备不存在');
        }

        // 统一时间字段安全转换：支持时间戳或可解析字符串
        $createTs = is_numeric($device->createtime) ? intval($device->createtime) : (strtotime($device->createtime) ?: null);
        $updateTs = is_numeric($device->updatetime) ? intval($device->updatetime) : (strtotime($device->updatetime) ?: null);
        $heartbeatTs = isset($device->last_heartbeat_time) && $device->last_heartbeat_time !== null && $device->last_heartbeat_time !== ''
            ? (is_numeric($device->last_heartbeat_time) ? intval($device->last_heartbeat_time) : (strtotime($device->last_heartbeat_time) ?: null))
            : null;

        // 获取或生成设备小程序码URL（优先数据库，缺失时自动生成）
        $qrcodeUrl = null;
        try {
            $qrcodeUrl = isset($device->qrcode_url) ? (string)$device->qrcode_url : null;
            if (!($qrcodeUrl && stripos($qrcodeUrl, 'http') === 0 && strpos($qrcodeUrl, '/uploads/minicode/') !== false)) {
                $endpoint = rtrim(request()->domain(), '/') . '/index.php/api/minicode/generate';
                $payload = http_build_query([
                    'device_code' => $device->device_id,
                    'page' => 'pages/index/index'
                ]);
                $ctx = stream_context_create([
                    'http' => [
                        'method' => 'POST',
                        'header' => 'Content-Type: application/x-www-form-urlencoded',
                        'content' => $payload,
                        'timeout' => 3
                    ]
                ]);
                $resp = @file_get_contents($endpoint, false, $ctx);
                $json = $resp ? json_decode($resp, true) : null;
                if (is_array($json) && isset($json['code']) && intval($json['code']) === 1) {
                    $newUrl = $json['data']['qrcode_url'] ?? null;
                    if ($newUrl && stripos($newUrl, 'http') === 0) {
                        $qrcodeUrl = $newUrl;
                        // 持久化，避免下次重复生成
                        \think\Db::name('device')->where('device_id', $device->device_id)->update(['qrcode_url' => $qrcodeUrl, 'updatetime' => time()]);
                    }
                }
            }
        } catch (\Throwable $e) {
            // 生成失败不影响设备信息返回
        }

        return UnifiedResponse::success('获取设备信息成功', [
            'device_id' => $device->device_id,
            'install_location' => $device->install_location,
            'merchant' => $device->merchant,
            'is_debug' => $device->is_debug,
            'is_online' => isset($device->is_online) ? intval($device->is_online) : null,
            'last_heartbeat_time' => $heartbeatTs ? date('Y-m-d H:i:s', $heartbeatTs) : null,
            'createtime' => $createTs ? date('Y-m-d H:i:s', $createTs) : null,
            'updatetime' => $updateTs ? date('Y-m-d H:i:s', $updateTs) : null,
            'qrcode_url' => $qrcodeUrl
        ]);
    }
    
    /**
     * 获取设备列表
     */
    public function devicelist()
    {
        $page = $this->request->request('page', 1);
        $limit = $this->request->request('limit', 10);
        
        $devices = DeviceModel::order('updatetime', 'desc')
            ->paginate($limit, false, ['page' => $page]);
        
        $list = [];
        foreach ($devices as $device) {
            $createTs = is_numeric($device->createtime) ? intval($device->createtime) : (strtotime($device->createtime) ?: null);
            $updateTs = is_numeric($device->updatetime) ? intval($device->updatetime) : (strtotime($device->updatetime) ?: null);
            $heartbeatTs = isset($device->last_heartbeat_time) && $device->last_heartbeat_time !== null && $device->last_heartbeat_time !== ''
                ? (is_numeric($device->last_heartbeat_time) ? intval($device->last_heartbeat_time) : (strtotime($device->last_heartbeat_time) ?: null))
                : null;
            $list[] = [
                'device_id' => $device->device_id,
                'install_location' => $device->install_location,
                'merchant' => $device->merchant,
                'is_debug' => $device->is_debug,
                'is_online' => isset($device->is_online) ? intval($device->is_online) : null,
                'last_heartbeat_time' => $heartbeatTs ? date('Y-m-d H:i:s', $heartbeatTs) : null,
                'createtime' => $createTs ? date('Y-m-d H:i:s', $createTs) : null,
                'updatetime' => $updateTs ? date('Y-m-d H:i:s', $updateTs) : null
            ];
        }
        
        return UnifiedResponse::success('获取设备列表成功', [
            'list' => $list,
            'total' => $devices->total(),
            'page' => $page,
            'limit' => $limit
        ]);
    }
    
    /**
     * 启动游戏接口
     * 验证设备是否有权限启动游戏
     */
    public function startgame()
    {
        $device_id = $this->request->request('device_id');
        $ip_address = $this->request->request('ip_address');
        // 可选 WiFi 接入点信息（JSON 字符串或数组）
        $wifiJson = $this->request->request('wifi');
        $wifiAPsParam = $this->request->request('wifi_access_points');
        
        if (empty($device_id)) {
            return UnifiedResponse::error('设备ID不能为空');
        }
        
        // 当既没有 IP 又没有 WiFi 数据时，才报错
        if (empty($ip_address) && empty($wifiJson) && empty($wifiAPsParam)) {
            return UnifiedResponse::error('定位数据缺失（需提供IP或WiFi信息）');
        }
        
        // 查找设备是否存在
        $device = DeviceModel::where('device_id', $device_id)->find();
        
        if (!$device) {
            return UnifiedResponse::error('设备不存在，拒绝启动', [
                'device_id' => $device_id,
                'status' => 'denied',
                'reason' => '设备未注册',
                'ip_address' => $ip_address
            ]);
        }
        
        // 设备存在，允许启动游戏
        // 更新设备最后访问时间
        $device->updatetime = time();
        $device->save();

        // 解析IP归属地（用于展示）
        $loc = !empty($ip_address) ? IpLocationService::resolve($ip_address) : [];
        // 为后续日志使用的坐标/地理变量预设
        $coord = [];
        $geo = [];

        // 原始WiFi数据解析（统一为数组，便于后续日志落库）
        $wifiListRaw = [];
        try {
            if (!empty($wifiJson)) {
                $wifiListRaw = is_array($wifiJson) ? $wifiJson : json_decode($wifiJson, true);
            } elseif (!empty($wifiAPsParam)) {
                $wifiListRaw = is_array($wifiAPsParam) ? $wifiAPsParam : json_decode($wifiAPsParam, true);
            }
        } catch (\Throwable $e) { $wifiListRaw = []; }

        // 首次绑定：优先使用 WiFi 精准定位，其次使用 IP 归属地（不可覆盖）
        try {
            $alreadyBound = !empty($device->province_code) || !empty($device->city_code) || !empty($device->district_code);
            if (!$alreadyBound) {
                $update = [];

                // 1) 优先 WiFi -> 经纬度 -> 反向地理编码 -> 省市区
                $wifiList = $wifiListRaw;

                $sourceUsed = null;
                if (is_array($wifiList) && !empty($wifiList)) {
                    $coord = WifiLocator::locate($wifiList);
                    if (!empty($coord) && isset($coord['lat']) && isset($coord['lon'])) {
                        $geo = ReverseGeocoder::reverse((float)$coord['lat'], (float)$coord['lon']);
                        if (!empty($geo)) {
                            $codes = RegionMatcher::matchProvinceCityDistrict($geo['country'] ?? '', $geo['province'] ?? '', $geo['city'] ?? '', $geo['district'] ?? '');
                            if (!empty($codes['province_code'])) { $update['province_code'] = $codes['province_code']; }
                            if (!empty($codes['city_code'])) { $update['city_code'] = $codes['city_code']; }
                            if (!empty($codes['district_code'])) { $update['district_code'] = $codes['district_code']; }
                            if (!empty($update)) { $sourceUsed = 'wifi'; }
                        }
                    }
                }

                // 2) IP 归属地作为兜底（若 WiFi 未成功或未提供）
                if (empty($update) && !empty($loc)) {
                    $codes = RegionMatcher::matchProvinceCity($loc['country'] ?? '', $loc['province'] ?? '', $loc['city'] ?? '');
                    if (!empty($codes['province_code'])) { $update['province_code'] = $codes['province_code']; }
                    if (!empty($codes['city_code'])) { $update['city_code'] = $codes['city_code']; }
                    if (!empty($codes['district_code'])) { $update['district_code'] = $codes['district_code']; }
                    if (!empty($update)) { $sourceUsed = 'ip'; }
                }

                if (!empty($update)) {
                    // 可选记录绑定来源与时间（如果存在字段）
                    $fields = \think\Db::name('device')->getTableFields();
                    if (in_array('region_bind_source', $fields)) {
                        $update['region_bind_source'] = $sourceUsed ?: 'unknown';
                    }
                    if (in_array('region_bind_time', $fields)) {
                        $update['region_bind_time'] = date('c');
                    }

                    // 根据最新省市区编码自动绑定对应代理（参与分润）
                    try {
                        $prov = isset($update['province_code']) ? (string)$update['province_code'] : (string)\think\Db::name('device')->where('id', $device->id)->value('province_code');
                        $city = isset($update['city_code']) ? (string)$update['city_code'] : (string)\think\Db::name('device')->where('id', $device->id)->value('city_code');
                        $dist = isset($update['district_code']) ? (string)$update['district_code'] : (string)\think\Db::name('device')->where('id', $device->id)->value('district_code');
                        if ($prov !== '' || $city !== '' || $dist !== '') {
                            $agentsMap = \app\admin\service\AgentRegionService::getAgentsByRegionCodes($prov, $city, $dist);
                            if (isset($agentsMap['sheng_daili'])) { $update['sheng_daili_id'] = $agentsMap['sheng_daili']; }
                            if (isset($agentsMap['shi_daili']))   { $update['shi_daili_id']   = $agentsMap['shi_daili']; }
                            if (isset($agentsMap['quxian_daili'])){ $update['quxian_daili_id']= $agentsMap['quxian_daili']; }
                        }
                    } catch (\Throwable $e) { /* 代理绑定异常不阻塞地区更新 */ }
                    \think\Db::name('device')->where('id', $device->id)->update($update);
                }
            }
        } catch (\Throwable $e) { /* 绑定失败不影响启动 */ }

        // —— 将一次定位过程落库（无论是否首次绑定）——
        try {
            $this->saveLocationLog([
                'device_pkid'   => (int)$device->id,
                'device_id'     => (string)$device_id,
                'ip_address'    => (string)$ip_address,
                'wifi_payload'  => is_array($wifiListRaw) ? json_encode($wifiListRaw, JSON_UNESCAPED_UNICODE) : (string)$wifiJson,
                'source'        => isset($sourceUsed) ? (string)$sourceUsed : (!empty($wifiListRaw) ? 'wifi' : (!empty($ip_address) ? 'ip' : 'unknown')),
                'coord_lat'     => isset($coord['lat']) ? (float)$coord['lat'] : null,
                'coord_lon'     => isset($coord['lon']) ? (float)$coord['lon'] : null,
                'coord_acc'     => isset($coord['accuracy']) ? (float)$coord['accuracy'] : null,
                'country'       => isset($geo['country']) ? (string)$geo['country'] : ($loc['country'] ?? null),
                'province'      => isset($geo['province']) ? (string)$geo['province'] : ($loc['province'] ?? null),
                'city'          => isset($geo['city']) ? (string)$geo['city'] : ($loc['city'] ?? null),
                'district'      => isset($geo['district']) ? (string)$geo['district'] : null,
                'location'      => isset($geo['location']) ? (string)$geo['location'] : ($loc['location'] ?? null),
            ]);
        } catch (\Throwable $e) {
            \think\Log::warning('保存设备定位日志失败: ' . $e->getMessage());
        }

        return UnifiedResponse::success('允许启动游戏', [
            'device_id' => $device_id,
            'status' => 'allowed',
            'message' => '设备验证通过，允许启动游戏',
            'device_info' => [
                'install_location' => $device->install_location,
                'merchant' => $device->merchant,
                'is_debug' => $device->is_debug
            ],
            'ip_address' => $ip_address,
            'ip_location' => $loc['location'] ?? '-',
            'wifi_used' => isset($sourceUsed) ? ($sourceUsed === 'wifi') : false,
        'start_time' => date('Y-m-d H:i:s')
        ]);
    }

    /**
     * 保存设备定位日志（若表不存在则自动创建）
     */
    protected function saveLocationLog(array $payload)
    {
        $prefix = config('database.prefix') ?: '';
        $table = $prefix . 'device_location_log';

        // 自动建表（仅包含必要字段）
        $ddl = "CREATE TABLE IF NOT EXISTS `{$table}` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `device_pkid` INT UNSIGNED NULL,
            `device_id` VARCHAR(64) NOT NULL,
            `ip_address` VARCHAR(64) NULL,
            `wifi_payload` TEXT NULL,
            `source` VARCHAR(16) NULL,
            `coord_lat` DECIMAL(10,6) NULL,
            `coord_lon` DECIMAL(10,6) NULL,
            `coord_acc` DECIMAL(10,2) NULL,
            `country` VARCHAR(64) NULL,
            `province` VARCHAR(64) NULL,
            `city` VARCHAR(64) NULL,
            `district` VARCHAR(64) NULL,
            `location` VARCHAR(128) NULL,
            `created_at` DATETIME NOT NULL,
            PRIMARY KEY (`id`),
            INDEX `idx_device_id` (`device_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
        \think\Db::execute($ddl);

        $row = [
            'device_pkid' => $payload['device_pkid'] ?? null,
            'device_id'   => (string)($payload['device_id'] ?? ''),
            'ip_address'  => (string)($payload['ip_address'] ?? ''),
            'wifi_payload'=> (string)($payload['wifi_payload'] ?? ''),
            'source'      => (string)($payload['source'] ?? ''),
            'coord_lat'   => $payload['coord_lat'] ?? null,
            'coord_lon'   => $payload['coord_lon'] ?? null,
            'coord_acc'   => $payload['coord_acc'] ?? null,
            'country'     => (string)($payload['country'] ?? ''),
            'province'    => (string)($payload['province'] ?? ''),
            'city'        => (string)($payload['city'] ?? ''),
            'district'    => (string)($payload['district'] ?? ''),
            'location'    => (string)($payload['location'] ?? ''),
            'created_at'  => date('Y-m-d H:i:s')
        ];

        \think\Db::name('device_location_log')->insert($row);
    }

    /**
     * 首次地区绑定：根据当前请求的IP与可选WiFi列表，自动匹配省/市/区并写入设备。
     * 仅在设备尚未绑定任何地区编码时执行；并记录一次定位日志。
     */
    protected function bindRegionFromRequestIfUnset($device)
    {
        if (!$device) { return; }
        $alreadyBound = !empty($device->province_code) || !empty($device->city_code) || !empty($device->district_code);
        if ($alreadyBound) { return; }

        // 获取请求来源IP与可选WiFi信息（兼容JSON/数组与wifi_access_points）
        $ip_address = $this->request->request('ip_address') ?: $this->request->ip();
        $wifiJson = $this->request->request('wifi');
        $wifiAPsParam = $this->request->request('wifi_access_points');

        $loc = !empty($ip_address) ? IpLocationService::resolve($ip_address) : [];
        $wifiListRaw = [];
        try {
            if (!empty($wifiJson)) {
                $wifiListRaw = is_array($wifiJson) ? $wifiJson : json_decode($wifiJson, true);
            } elseif (!empty($wifiAPsParam)) {
                $wifiListRaw = is_array($wifiAPsParam) ? $wifiAPsParam : json_decode($wifiAPsParam, true);
            }
        } catch (\Throwable $e) { $wifiListRaw = []; }

        $update = [];
        $coord = [];
        $geo = [];
        $sourceUsed = null;

        // 优先 WiFi -> 反地理编码 -> 省市区
        if (is_array($wifiListRaw) && !empty($wifiListRaw)) {
            $coord = WifiLocator::locate($wifiListRaw);
            if (!empty($coord) && isset($coord['lat']) && isset($coord['lon'])) {
                $geo = ReverseGeocoder::reverse((float)$coord['lat'], (float)$coord['lon']);
                if (!empty($geo)) {
                    $codes = RegionMatcher::matchProvinceCityDistrict($geo['country'] ?? '', $geo['province'] ?? '', $geo['city'] ?? '', $geo['district'] ?? '');
                    if (!empty($codes['province_code'])) { $update['province_code'] = $codes['province_code']; }
                    if (!empty($codes['city_code'])) { $update['city_code'] = $codes['city_code']; }
                    if (!empty($codes['district_code'])) { $update['district_code'] = $codes['district_code']; }
                    if (!empty($update)) { $sourceUsed = 'wifi'; }
                }
            }
        }

        // IP 归属地兜底
        if (empty($update) && !empty($loc)) {
            $codes = RegionMatcher::matchProvinceCity($loc['country'] ?? '', $loc['province'] ?? '', $loc['city'] ?? '');
            if (!empty($codes['province_code'])) { $update['province_code'] = $codes['province_code']; }
            if (!empty($codes['city_code'])) { $update['city_code'] = $codes['city_code']; }
            if (!empty($codes['district_code'])) { $update['district_code'] = $codes['district_code']; }
            if (!empty($update)) { $sourceUsed = 'ip'; }
        }

        if (!empty($update)) {
            $fields = \think\Db::name('device')->getTableFields();
            if (in_array('region_bind_source', $fields)) {
                $update['region_bind_source'] = $sourceUsed ?: 'unknown';
            }
            if (in_array('region_bind_time', $fields)) {
                $update['region_bind_time'] = date('c');
            }
            // 根据首次绑定的省市区编码自动绑定对应代理（参与分润）
            try {
                $prov = isset($update['province_code']) ? (string)$update['province_code'] : '';
                $city = isset($update['city_code']) ? (string)$update['city_code'] : '';
                $dist = isset($update['district_code']) ? (string)$update['district_code'] : '';
                if ($prov !== '' || $city !== '' || $dist !== '') {
                    $agentsMap = \app\admin\service\AgentRegionService::getAgentsByRegionCodes($prov, $city, $dist);
                    if (isset($agentsMap['sheng_daili'])) { $update['sheng_daili_id'] = $agentsMap['sheng_daili']; }
                    if (isset($agentsMap['shi_daili']))   { $update['shi_daili_id']   = $agentsMap['shi_daili']; }
                    if (isset($agentsMap['quxian_daili'])){ $update['quxian_daili_id']= $agentsMap['quxian_daili']; }
                }
            } catch (\Throwable $e) { /* 代理绑定异常不阻塞地区更新 */ }
            \think\Db::name('device')->where('id', $device->id)->update($update);
        }

        // 记录一次定位过程
        try {
            $this->saveLocationLog([
                'device_pkid'   => (int)$device->id,
                'device_id'     => (string)$device->device_id,
                'ip_address'    => (string)$ip_address,
                'wifi_payload'  => is_array($wifiListRaw) ? json_encode($wifiListRaw, JSON_UNESCAPED_UNICODE) : (string)$wifiJson,
                'source'        => isset($sourceUsed) ? (string)$sourceUsed : (!empty($wifiListRaw) ? 'wifi' : (!empty($ip_address) ? 'ip' : 'unknown')),
                'coord_lat'     => isset($coord['lat']) ? (float)$coord['lat'] : null,
                'coord_lon'     => isset($coord['lon']) ? (float)$coord['lon'] : null,
                'coord_acc'     => isset($coord['accuracy']) ? (float)$coord['accuracy'] : null,
                'country'       => isset($geo['country']) ? (string)$geo['country'] : ($loc['country'] ?? null),
                'province'      => isset($geo['province']) ? (string)$geo['province'] : ($loc['province'] ?? null),
                'city'          => isset($geo['city']) ? (string)$geo['city'] : ($loc['city'] ?? null),
                'district'      => isset($geo['district']) ? (string)$geo['district'] : null,
                'location'      => isset($geo['location']) ? (string)$geo['location'] : ($loc['location'] ?? null),
            ]);
        } catch (\Throwable $e) { /* 忽略日志异常 */ }
    }
    
    /**
     * 获取设备绑定的分润配置金额列表
     *
     * @ApiTitle    (获取设备分润配置金额)
     * @ApiSummary  (获取指定设备绑定的所有分润配置的抽奖金额)
     * @ApiMethod   (GET)
     * @ApiParams   (name="device_id", type="string", required=true, description="设备ID")
     * @ApiReturn   ({
     *      "code": 1,
     *      "msg": "获取成功",
     *      "data": {
     *          "device_id": "DEV_D10CC325258AF761",
     *          "lottery_amounts": [20, 29.9, 99.9]
     *      }
     * })
     */
    public function profitconfig()
    {
        $deviceId = $this->request->param('device_id');
        
        if (empty($deviceId)) {
            return json([
                'code' => 0,
                'msg' => '设备ID不能为空',
                'time' => time(),
                'data' => null
            ]);
        }
        
        try {
            // 查询设备信息，获取绑定的分润配置IDs
            $device = \think\Db::name('device')
                ->where('device_id', $deviceId)
                ->field('device_id, profit_config_ids')
                ->find();
            
            // 若设备不存在，直接返回空的金额列表，避免模板价位回退
            if (!$device) {
                return json([
                    'code' => 1,
                    'msg' => '设备未找到',
                    'time' => time(),
                    'data' => [
                        'device_id' => (string)$deviceId,
                        'lottery_amounts' => []
                    ]
                ]);
            }
            
            $lotteryAmounts = [];
            
            // 解析分润配置IDs
            if (!empty($device['profit_config_ids'])) {
                $profitConfigIds = json_decode($device['profit_config_ids'], true);
                if (is_array($profitConfigIds) && !empty($profitConfigIds)) {
                    // 查询所有绑定的分润配置的抽奖金额
                    $profitConfigs = \think\Db::name('profit_config')
                        ->where('id', 'in', $profitConfigIds)
                        ->where('status', 1) // 只获取启用的配置
                        ->field('lottery_amount')
                        ->order('lottery_amount asc')
                        ->select();
                    
                    foreach ($profitConfigs as $config) {
                        $lotteryAmounts[] = floatval($config['lottery_amount']);
                    }
                }
            }
            // 若设备存在但未绑定任何分润配置，返回空的金额列表，避免模板价位回退
            // 前端将使用其自身的系统默认金额（例如0.01）进行展示
            
            return json([
                'code' => 1,
                'msg' => '获取成功',
                'time' => time(),
                'data' => [
                    'device_id' => $device['device_id'],
                    'lottery_amounts' => $lotteryAmounts
                ]
            ]);
            
        } catch (\Exception $e) {
            return json([
                'code' => 0,
                'msg' => '获取失败: ' . $e->getMessage(),
                'time' => time(),
                'data' => null
            ]);
        }
    }

    /**
     * 获取设备指定抽奖金额的奖品详情
     *
     * @ApiTitle    (获取设备指定抽奖金额的奖品详情)
     * @ApiSummary  (获取指定设备绑定的特定抽奖金额分润配置对应的奖品信息)
     * @ApiMethod   (GET)
     * @ApiParams   (name="device_id", type="string", required=true, description="设备ID")
     * @ApiParams   (name="lottery_amount", type="float", required=true, description="抽奖金额")
     * @ApiReturn   ({
     *      "code": 1,
     *      "msg": "获取成功",
     *      "data": {
     *          "device_id": "DEV_D10CC325258AF761",
     *          "lottery_amount": 20,
     *          "config_id": 7,
     *          "config_name": "0.01元专区活动",
     *          "supplier_prizes": [
     *              {
     *                  "id": 1,
     *                  "name": "苹果手机",
     *                  "price": 5000
     *              }
     *          ],
     *          "merchant_prizes": [
     *              {
     *                  "id": 2,
     *                  "name": "优惠券",
     *                  "price": 50
     *              }
     *          ]
     *      }
     * })
     */
    public function profitprizes()
    {
        $deviceId = $this->request->param('device_id');
        $lotteryAmount = $this->request->param('lottery_amount');
        $configId = $this->request->param('config_id'); // 新增：指定分润配置ID
        
        if (empty($deviceId)) {
            return json([
                'code' => 0,
                'msg' => '设备ID不能为空',
                'time' => time(),
                'data' => null
            ]);
        }
        
        try {
            // 如果指定了config_id，优先使用config_id查询
            if (!empty($configId)) {
                // 加载设备信息
                $device = \think\Db::name('device')
                    ->where('device_id', $deviceId)
                    ->field('device_id, profit_config_ids, is_debug')
                    ->find();
                if (!$device) {
                    return json(['code' => 0, 'msg' => '设备不存在', 'time' => time(), 'data' => null]);
                }

                // 查询指定配置
                $targetConfig = \think\Db::name('profit_config')
                    ->where('id', $configId)
                    ->where('status', 1)
                    ->field('id, config_name, lottery_amount, config_data')
                    ->find();
                if (!$targetConfig) {
                    return json(['code' => 0, 'msg' => '分润配置不存在或已禁用', 'time' => time(), 'data' => null]);
                }

                // 绑定校验与默认回退策略
                $profitConfigIds = json_decode($device['profit_config_ids'], true);
                $isDebugDevice = !empty($device['is_debug']) && intval($device['is_debug']) === 1;
                $hasBinding = is_array($profitConfigIds) && !empty($profitConfigIds);
                if ($hasBinding) {
                    $profitConfigIdsInt = array_map('intval', $profitConfigIds);
                    if (!in_array(intval($configId), $profitConfigIdsInt) && !$isDebugDevice) {
                        return json(['code' => 0, 'msg' => '该分润配置不属于此设备，请在设备管理中绑定后再使用', 'time' => time(), 'data' => null]);
                    }
                } else if (!$isDebugDevice) {
                    // 设备未绑定：仅允许访问被标记为默认的配置
                    $isDefault = false;
                    if (!empty($targetConfig['config_data'])) {
                        try { $cfgData = json_decode($targetConfig['config_data'], true) ?: []; } catch (\Throwable $e) { $cfgData = []; }
                        $isDefault = isset($cfgData['isDefault']) && $cfgData['isDefault'];
                    }
                    if (!$isDefault) {
                        return json(['code' => 0, 'msg' => '设备未绑定分润配置，仅允许默认配置访问', 'time' => time(), 'data' => null]);
                    }
                }
            } else {
                // 原有逻辑：通过抽奖金额查找
                if (empty($lotteryAmount)) {
                    return json([
                        'code' => 0,
                        'msg' => '抽奖金额不能为空',
                        'time' => time(),
                        'data' => null
                    ]);
                }
                
                // 查询设备信息，获取绑定的分润配置IDs
                $device = \think\Db::name('device')
                    ->where('device_id', $deviceId)
                    ->field('device_id, profit_config_ids, is_debug')
                    ->find();
                
                if (!$device) {
                    return json([
                        'code' => 0,
                        'msg' => '设备不存在',
                        'time' => time(),
                        'data' => null
                    ]);
                }
                
                $targetConfig = null;
                
                // 解析分润配置IDs
                if (!empty($device['profit_config_ids'])) {
                    $profitConfigIds = json_decode($device['profit_config_ids'], true);
                    if (is_array($profitConfigIds) && !empty($profitConfigIds)) {
                        // 查询匹配指定抽奖金额的分润配置
                        $targetConfig = \think\Db::name('profit_config')
                            ->where('id', 'in', $profitConfigIds)
                            ->where('lottery_amount', $lotteryAmount)
                            ->where('status', 1) // 只获取启用的配置
                            ->field('id, config_name, lottery_amount, config_data')
                            ->find();
                    }
                }
                
                if (!$targetConfig) {
                    // 新规则：设备未绑定时可按同价位的全局默认配置访问；已绑定则不回退
                    $deviceHasBinding = false;
                    if (!empty($device['profit_config_ids'])) {
                        $ids = json_decode($device['profit_config_ids'], true);
                        $deviceHasBinding = is_array($ids) && !empty($ids);
                    }
                    if (!$deviceHasBinding) {
                        $candidates = \think\Db::name('profit_config')
                            ->where('status', 1)
                            ->where('lottery_amount', $lotteryAmount)
                            ->field('id, config_name, lottery_amount, config_data')
                            ->order('id desc')
                            ->select();
                        foreach ($candidates as $cfg) {
                            $isDefault = false;
                            if (!empty($cfg['config_data'])) {
                                try { $data = json_decode($cfg['config_data'], true) ?: []; } catch (\Throwable $e) { $data = []; }
                                $isDefault = isset($data['isDefault']) && $data['isDefault'];
                            }
                            if ($isDefault) { $targetConfig = $cfg; break; }
                        }
                    }

                    // 若仍未命中，进入“待分类”并返回已绑定的抽奖金额用于引导
                    if (!$targetConfig) {
                        $availableAmounts = [];
                        if (!empty($device['profit_config_ids'])) {
                            $profitConfigIds = json_decode($device['profit_config_ids'], true);
                            if (is_array($profitConfigIds) && !empty($profitConfigIds)) {
                                $profitConfigs = \think\Db::name('profit_config')
                                    ->where('id', 'in', $profitConfigIds)
                                    ->where('status', 1)
                                    ->field('lottery_amount')
                                    ->order('lottery_amount asc')
                                    ->select();
                                foreach ($profitConfigs as $config) {
                                    $availableAmounts[] = floatval($config['lottery_amount']);
                                }
                            }
                        }

                        return json([
                            'code' => 1,
                            'msg' => '未匹配到对应抽奖金额的分润配置，已进入待分类',
                            'time' => time(),
                            'data' => [
                                'classification' => 'pending',
                                'category' => '待分类',
                                'device_id' => $deviceId,
                                'requested_amount' => floatval($lotteryAmount),
                                'available_amounts' => $availableAmounts,
                                'supplier_prizes' => [],
                                'merchant_prizes' => [],
                                'total_supplier_prizes' => 0,
                                'total_merchant_prizes' => 0,
                                'total_prizes' => 0
                            ]
                        ]);
                    }
                }
            }
            
            // 解析配置数据，提取奖品信息
            $supplierPrizes = [];
            $merchantPrizes = [];
            
            // 解析配置数据
            if (!empty($targetConfig['config_data'])) {
                $configData = json_decode($targetConfig['config_data'], true);
                if (is_array($configData) && isset($configData['prizes'])) {
                    // 处理供应商奖品
                    if (isset($configData['prizes']['supplier']) && isset($configData['prizes']['supplier']['data'])) {
                        foreach ($configData['prizes']['supplier']['data'] as $prize) {
                            $prizeId = isset($prize['id']) ? intval($prize['id']) : 0;
                            
                            // 查询奖品库存信息，并过滤停用/占位/默认产品
                            $stockInfo = \think\Db::name('prize')
                                ->where('id', $prizeId)
                                ->field('prize_name, prize_image, original_price, activity_price, stock_quantity, status')
                                ->find();
                            
                            $stockQuantity = $stockInfo ? intval($stockInfo['stock_quantity']) : 0;
                            if (!$stockInfo || intval($stockInfo['status']) !== 1) { continue; }
                            $isDepleted = $stockQuantity <= 0 ? 1 : 0;
                            
                            $supplierPrizes[] = [
                                'id' => $prizeId,
                                'name' => (!empty($prize['name']) ? $prize['name'] : ($stockInfo['prize_name'] ?? '')),
                                'price' => floatval($stockInfo['original_price'] ?? 0),
                                'original_price' => $stockInfo['original_price'] ?? '0.00',
                                'activity_price' => $stockInfo['activity_price'] ?? '0.00',
                                'image' => (!empty($prize['image']) ? $prize['image'] : ($stockInfo['prize_image'] ?? '')),
                                'description' => $prize['description'] ?? '',
                                'stock_quantity' => $stockQuantity,
                                'is_depleted' => $isDepleted
                            ];
                        }
                    }
                    
                    // 处理商户奖品
                    if (isset($configData['prizes']['merchant']) && isset($configData['prizes']['merchant']['data'])) {
                        foreach ($configData['prizes']['merchant']['data'] as $prize) {
                            $prizeId = isset($prize['id']) ? intval($prize['id']) : 0;
                            
                            // 查询奖品库存信息，并过滤停用/占位/默认产品
                            $stockInfo = \think\Db::name('prize')
                                ->where('id', $prizeId)
                                ->field('prize_name, prize_image, original_price, activity_price, stock_quantity, status')
                                ->find();
                            
                            $stockQuantity = $stockInfo ? intval($stockInfo['stock_quantity']) : 0;
                            if (!$stockInfo || intval($stockInfo['status']) !== 1) { continue; }
                            $isDepleted = $stockQuantity <= 0 ? 1 : 0;
                            
                            $merchantPrizes[] = [
                                'id' => $prizeId,
                                'name' => (!empty($prize['name']) ? $prize['name'] : ($stockInfo['prize_name'] ?? '')),
                                'price' => floatval($stockInfo['original_price'] ?? 0),
                                'original_price' => $stockInfo['original_price'] ?? '0.00',
                                'activity_price' => $stockInfo['activity_price'] ?? '0.00',
                                'image' => (!empty($prize['image']) ? $prize['image'] : ($stockInfo['prize_image'] ?? '')),
                                'description' => $prize['description'] ?? '',
                                'stock_quantity' => $stockQuantity,
                                'is_depleted' => $isDepleted
                            ];
                        }
                    }
                }
            }

            // 移除对系统演示模板（config_id=26）的兜底，遵循“绑定优先，默认仅在清空绑定时展示”
            
            return json([
                'code' => 1,
                'msg' => '获取成功',
                'time' => time(),
                'data' => [
                    'device_id' => $deviceId,
                    'lottery_amount' => floatval($targetConfig['lottery_amount']),
                    'config_id' => intval($targetConfig['id']),
                    'config_name' => $targetConfig['config_name'],
                    'supplier_prizes' => $supplierPrizes,
                    'merchant_prizes' => $merchantPrizes,
                    'total_supplier_prizes' => count($supplierPrizes),
                    'total_merchant_prizes' => count($merchantPrizes),
                    'total_prizes' => count($supplierPrizes) + count($merchantPrizes)
                ]
            ]);
            
        } catch (\Exception $e) {
            return json([
                'code' => 0,
                'msg' => '获取失败: ' . $e->getMessage(),
                'time' => time(),
                'data' => null
            ]);
        }
    }

    /**
     * 获取设备分润配置的角色分润明细（只读）
     *
     * @ApiTitle    (获取分润明细)
     * @ApiSummary  (返回指定设备与抽奖金额/配置ID的分润角色与金额汇总)
     * @ApiMethod   (GET)
     * @ApiParams   (name="device_id", type="string", required=true, description="设备ID")
     * @ApiParams   (name="lottery_amount", type="float", required=false, description="抽奖金额，与config_id二选一")
     * @ApiParams   (name="config_id", type="int", required=false, description="分润配置ID，与lottery_amount二选一")
     */
    public function profitconfigdetail()
    {
        $deviceId = $this->request->param('device_id');
        $lotteryAmount = $this->request->param('lottery_amount');
        $configId = $this->request->param('config_id');

        if (empty($deviceId)) {
            return json(['code' => 0, 'msg' => '设备ID不能为空', 'time' => time(), 'data' => null]);
        }

        try {
            // 查询设备与绑定的分润配置IDs
            $device = \think\Db::name('device')
                ->where('device_id', $deviceId)
                ->field('device_id, profit_config_ids, is_debug')
                ->find();
            if (!$device) {
                return json(['code' => 0, 'msg' => '设备不存在', 'time' => time(), 'data' => null]);
            }

            $profitConfigIds = [];
            if (!empty($device['profit_config_ids'])) {
                $profitConfigIds = json_decode($device['profit_config_ids'], true);
            }

            $targetConfig = null;
            if (!empty($configId)) {
                $isDebugDevice = !empty($device['is_debug']) && intval($device['is_debug']) === 1;
                if (!is_array($profitConfigIds) || !in_array(intval($configId), array_map('intval', $profitConfigIds))) {
                    if (!$isDebugDevice) {
                        return json(['code' => 0, 'msg' => '该分润配置不属于此设备', 'time' => time(), 'data' => null]);
                    }
                }
                $targetConfig = \think\Db::name('profit_config')
                    ->where('id', intval($configId))
                    ->where('status', 1)
                    ->field('id, config_name, lottery_amount, config_data')
                    ->find();
            } else {
                if (empty($lotteryAmount)) {
                    // 智能选择：有绑定配置→用第一个；否则回退到系统默认模板(26)并记录日志
                    if (is_array($profitConfigIds) && !empty($profitConfigIds)) {
                        $firstId = intval(array_values($profitConfigIds)[0]);
                        $targetConfig = \think\Db::name('profit_config')
                            ->where('id', $firstId)
                            ->where('status', 1)
                            ->field('id, config_name, lottery_amount, config_data')
                            ->find();
                    } else {
                        $targetConfig = \think\Db::name('profit_config')
                            ->where('id', 26)
                            ->where('status', 1)
                            ->field('id, config_name, lottery_amount, config_data')
                            ->find();
                        \think\Log::record("⚠️ 设备 {$deviceId} 未绑定价池，系统自动回退到默认模板(26)。", 'notice');
                    }
                }
                if (is_array($profitConfigIds) && !empty($profitConfigIds)) {
                    $targetConfig = \think\Db::name('profit_config')
                        ->where('id', 'in', $profitConfigIds)
                        ->where('lottery_amount', $lotteryAmount)
                        ->where('status', 1)
                        ->field('id, config_name, lottery_amount, config_data')
                        ->find();
                }
            }

            if (!$targetConfig) {
                return json(['code' => 0, 'msg' => '分润配置不存在或未绑定该金额', 'time' => time(), 'data' => ['guide' => '请绑定对应金额的配置或在测试设备下使用 0.01 专区配置']]);
            }

            $roles = [];
            $sumAmount = 0.0;
            if (!empty($targetConfig['config_data'])) {
                $configData = json_decode($targetConfig['config_data'], true);
                if (is_array($configData)) {
                    foreach ($configData as $key => $val) {
                        if ($key === 'prizes') { continue; }
                        if (is_array($val) && isset($val['role_name']) && isset($val['amount'])) {
                            $amount = floatval($val['amount']);
                            if ($amount > 0) {
                                $roles[] = [
                                    'key' => $key,
                                    'role_id' => intval($val['role_id'] ?? 0),
                                    'role_name' => $val['role_name'],
                                    'amount' => $amount
                                ];
                                $sumAmount += $amount;
                            }
                        }
                    }
                }
            }

            $lottery = floatval($targetConfig['lottery_amount']);
            $diff = round($lottery - $sumAmount, 2);

            return json([
                'code' => 1,
                'msg' => '获取成功',
                'time' => time(),
                'data' => [
                    'device_id' => $deviceId,
                    'config_id' => intval($targetConfig['id']),
                    'config_name' => $targetConfig['config_name'],
                    'lottery_amount' => $lottery,
                    'roles' => $roles,
                    'sum_amount' => round($sumAmount, 2),
                    'comparison' => [
                        'equals' => abs($diff) < 0.01,
                        'less' => $sumAmount < $lottery,
                        'greater' => $sumAmount > $lottery,
                        'diff' => $diff
                    ]
                ]
            ]);

        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '获取失败: ' . $e->getMessage(), 'time' => time(), 'data' => null]);
        }
    }

    /**
     * 返回设备当前APP展示的分润配置（用于后台高亮）
     * @ApiMethod   (GET)
     * @ApiParams   (name="device_id", type="string", required=true, description="设备ID")
     * @ApiReturn   ({
     *   "code": 1,
     *   "msg": "获取成功",
     *   "data": {"device_id": "dev123", "config_id": 7, "config_name": "0.01元专区活动", "lottery_amount": 0.01}
     * })
     */
    public function currentConfig()
    {
        $deviceId = $this->request->param('device_id', '');
        if (empty($deviceId)) {
            return json(['code' => 0, 'msg' => '设备ID不能为空', 'time' => time(), 'data' => null]);
        }

        try {
            // 读取运行时记录
            $runtimePath = defined('RUNTIME_PATH') ? RUNTIME_PATH : (defined('ROOT_PATH') ? ROOT_PATH . 'runtime' . DIRECTORY_SEPARATOR : __DIR__ . '/../../../runtime/');
            $storeDir = rtrim($runtimePath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'current_config';
            $filePath = $storeDir . DIRECTORY_SEPARATOR . 'device_' . md5((string)$deviceId) . '.json';
            $data = null;
            if (is_file($filePath)) {
                $content = @file_get_contents($filePath);
                if ($content) {
                    $data = @json_decode($content, true);
                }
            }

            // 新增校验：若运行时记录存在但已失效（设备未绑定或配置被禁用），则置空以触发兜底
            if ($data && !empty($data['config_id'])) {
                $currentCid = intval($data['config_id']);
                // 设备当前绑定的价池ID集合
                $deviceRow = \think\Db::name('device')->where('device_id', $deviceId)->field('device_id, profit_config_ids')->find();
                $boundIds = [];
                if ($deviceRow && !empty($deviceRow['profit_config_ids'])) {
                    $raw = $deviceRow['profit_config_ids'];
                    $ids = @json_decode($raw, true);
                    if (!is_array($ids) || empty($ids)) {
                        $raw = trim((string)$raw);
                        if ($raw !== '') {
                            $parts = preg_split('/[\s,，]+/', $raw);
                            $ids = array_filter(array_map(function($v){
                                $n = intval($v);
                                return $n > 0 ? $n : null;
                            }, $parts));
                            $ids = array_values(array_unique($ids));
                        } else {
                            $ids = [];
                        }
                    }
                    $boundIds = is_array($ids) ? array_values(array_unique(array_map('intval', $ids))) : [];
                }
                // 保留运行时记录的手动选择；仅在后续校验判定无效时再走兜底/默认逻辑

                $cfgRow = \think\Db::name('profit_config')
                    ->where('id', $currentCid)
                    ->where('status', 'in', [1, 'normal'])
                    ->field('id, config_data')
                    ->find();
                $isEnabled = !!$cfgRow;
                $hasEnoughPrizes = false;
                if ($cfgRow && !empty($cfgRow['config_data'])) {
                    try { $cfgData = json_decode($cfgRow['config_data'], true) ?: []; } catch (\Throwable $e) { $cfgData = []; }
                    $count = 0;
                    if (isset($cfgData['prizes']['merchant']['data']) && is_array($cfgData['prizes']['merchant']['data'])) { $count += count($cfgData['prizes']['merchant']['data']); }
                    if (isset($cfgData['prizes']['supplier']['data']) && is_array($cfgData['prizes']['supplier']['data'])) { $count += count($cfgData['prizes']['supplier']['data']); }
                    $hasEnoughPrizes = $count >= 16;
                }
                if (!in_array($currentCid, $boundIds, true) || !$isEnabled || !$hasEnoughPrizes) {
                    $data = null;
                }
            }

            // 如果没有记录，或记录中没有有效的 config_id，则回退到设备绑定的分润配置（兜底）
            if (!$data || empty($data['config_id'])) {
                $device = \think\Db::name('device')->where('device_id', $deviceId)->field('device_id, profit_config_ids')->find();
                if ($device && !empty($device['profit_config_ids'])) {
                    $raw = $device['profit_config_ids'];
                    $ids = @json_decode($raw, true);
                    if (!is_array($ids) || empty($ids)) {
                        // 兼容非JSON存储（逗号分隔或单值）
                        $raw = trim((string)$raw);
                        if ($raw !== '') {
                            $parts = preg_split('/[\s,，]+/', $raw);
                            $ids = array_filter(array_map(function($v){
                                $n = intval($v);
                                return $n > 0 ? $n : null;
                            }, $parts));
                            $ids = array_values(array_unique($ids));
                        } else {
                            $ids = [];
                        }
                    }

                    if (is_array($ids) && count($ids) > 0) {
                        // 优先默认：若绑定列表中存在 isDefault，则选择“最近设为默认”的那一个
                        $config = null;
                        $fallbackEnabled = null;
                        $defaults = [];
                        foreach ($ids as $cid) {
                            $cfg = \think\Db::name('profit_config')
                                ->where('id', intval($cid))
                                ->where('status', 'in', [1, 'normal'])
                                ->field('id, config_name, lottery_amount, config_data, updatetime')
                                ->find();
                            if ($cfg && !empty($cfg['config_data'])) {
                                try { $cfgData = json_decode($cfg['config_data'], true) ?: []; } catch (\Throwable $e) { $cfgData = []; }
                                if (!empty($cfgData['isDefault'])) { $defaults[] = $cfg; }
                            }
                        }
                        if (!empty($defaults)) {
                            usort($defaults, function($a, $b){
                                return intval($b['updatetime'] ?? 0) <=> intval($a['updatetime'] ?? 0);
                            });
                            $config = $defaults[0];
                        }

                        // 若没有默认，则智能选择：优先选择奖品数量≥16的启用配置；若全部不足则选择第一个启用配置
                        foreach ($ids as $cid) {
                            $cfg = \think\Db::name('profit_config')
                                ->where('id', intval($cid))
                                ->where('status', 'in', [1, 'normal'])
                                ->field('id, config_name, lottery_amount, config_data')
                                ->find();
                            if ($cfg) {
                                if ($fallbackEnabled === null) { $fallbackEnabled = $cfg; }
                                $count = 0;
                                if (!empty($cfg['config_data'])) {
                                    try { $cfgData = json_decode($cfg['config_data'], true) ?: []; } catch (\Throwable $e) { $cfgData = []; }
                                    if (isset($cfgData['prizes']['merchant']['data']) && is_array($cfgData['prizes']['merchant']['data'])) { $count += count($cfgData['prizes']['merchant']['data']); }
                                    if (isset($cfgData['prizes']['supplier']['data']) && is_array($cfgData['prizes']['supplier']['data'])) { $count += count($cfgData['prizes']['supplier']['data']); }
                                }
                                if (!$config && $count >= 16) { $config = $cfg; break; }
                            }
                        }

                        if (!$config && $fallbackEnabled) { $config = $fallbackEnabled; }

                        if ($config) {
                            $data = [
                                'device_id' => (string)$deviceId,
                                'config_id' => intval($config['id']),
                                'config_name' => (string)($config['config_name'] ?? ''),
                                'lottery_amount' => isset($config['lottery_amount']) ? floatval($config['lottery_amount']) : 0,
                                'updated_at' => time()
                            ];

                            // 将兜底结果写入运行时记录，提升后续体验
                            if (!is_dir($storeDir)) { @mkdir($storeDir, 0777, true); }
                            @file_put_contents($filePath, json_encode($data, JSON_UNESCAPED_UNICODE));
                        }
                    }
                }
            }

            if (!$data) {
                return json(['code' => 1, 'msg' => '暂无记录', 'time' => time(), 'data' => ['device_id' => (string)$deviceId, 'config_id' => null, 'config_name' => '', 'lottery_amount' => null]]);
            }

            return json(['code' => 1, 'msg' => '获取成功', 'time' => time(), 'data' => $data]);
        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '获取失败：' . $e->getMessage(), 'time' => time(), 'data' => null]);
        }
    }

    /**
     * 设备级设置当前APP展示的分润配置（不影响全局默认）
     * POST /api/device/setCurrentConfig
     * 参数：device_id, config_id
     */
    public function setCurrentConfig()
    {
        $deviceId = $this->request->param('device_id', '');
        $configId = intval($this->request->param('config_id', 0));

        if (empty($deviceId)) {
            return json(['code' => 0, 'msg' => '设备ID不能为空', 'time' => time(), 'data' => null]);
        }
        if ($configId <= 0) {
            return json(['code' => 0, 'msg' => '配置ID不合法', 'time' => time(), 'data' => null]);
        }

        try {
            // 校验设备存在
            $device = \think\Db::name('device')->where('device_id', $deviceId)->field('device_id, profit_config_ids')->find();
            if (!$device) {
                return json(['code' => 0, 'msg' => '设备不存在', 'time' => time(), 'data' => null]);
            }

            // 校验配置属于设备的已绑定集合
            $boundIds = [];
            if (!empty($device['profit_config_ids'])) {
                $raw = $device['profit_config_ids'];
                $ids = @json_decode($raw, true);
                if (!is_array($ids) || empty($ids)) {
                    $raw = trim((string)$raw);
                    if ($raw !== '') {
                        $parts = preg_split('/[\s,，]+/', $raw);
                        $ids = array_filter(array_map(function($v){
                            $n = intval($v);
                            return $n > 0 ? $n : null;
                        }, $parts));
                        $ids = array_values(array_unique($ids));
                    } else {
                        $ids = [];
                    }
                }
                $boundIds = is_array($ids) ? array_values(array_unique(array_map('intval', $ids))) : [];
            }
            if (!in_array($configId, $boundIds, true)) {
                // 兼容：若配置尚未绑定到设备，自动进行“使用即绑定”并继续设置当前展示
                try {
                    $newIds = $boundIds;
                    $newIds[] = $configId;
                    $newIds = array_values(array_unique(array_map('intval', $newIds)));
                    \think\Db::name('device')
                        ->where('device_id', $deviceId)
                        ->update(['profit_config_ids' => json_encode($newIds, JSON_UNESCAPED_UNICODE)]);
                } catch (\Throwable $e) {
                    // 写入失败不阻断设置，仍继续后续流程，仅记录日志
                    \think\Log::warning('[Device.setCurrentConfig] 软绑定失败 device_id=' . $deviceId . ' config_id=' . $configId . ' err=' . $e->getMessage());
                }
            }

            // 校验配置有效，读取必要信息
            $cfg = \think\Db::name('profit_config')
                ->where('id', $configId)
                ->where('status', 'in', [1, 'normal'])
                ->field('id, config_name, lottery_amount')
                ->find();
            if (!$cfg) {
                return json(['code' => 0, 'msg' => '配置不可用或已下架', 'time' => time(), 'data' => null]);
            }

            // 写入运行时记录（仅设备维度），不改动全局默认标记
            $runtimePath = defined('RUNTIME_PATH') ? RUNTIME_PATH : (defined('ROOT_PATH') ? ROOT_PATH . 'runtime' . DIRECTORY_SEPARATOR : __DIR__ . '/../../../runtime/');
            $storeDir = rtrim($runtimePath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'current_config';
            if (!is_dir($storeDir)) { @mkdir($storeDir, 0777, true); }
            $filePath = $storeDir . DIRECTORY_SEPARATOR . 'device_' . md5((string)$deviceId) . '.json';
            $payload = [
                'device_id' => $deviceId,
                'config_id' => intval($cfg['id']),
                'config_name' => (string)$cfg['config_name'],
                'lottery_amount' => isset($cfg['lottery_amount']) ? (float)$cfg['lottery_amount'] : null,
                'updated_at' => time(),
            ];
            @file_put_contents($filePath, json_encode($payload, JSON_UNESCAPED_UNICODE));

            // 同步更新设备表中的 config_id（供 Node/设备端读取），带字段存在性保护
            try {
                $fields = \think\Db::name('device')->getTableFields();
                if (in_array('config_id', $fields)) {
                    \think\Db::name('device')
                        ->where('device_id', $deviceId)
                        ->update(['config_id' => intval($cfg['id']), 'updatetime' => time()]);
                    \think\Log::info('[Device.setCurrentConfig] 已更新设备表config_id', [
                        'device_id' => $deviceId,
                        'config_id' => intval($cfg['id'])
                    ]);
                } else {
                    \think\Log::warning('[Device.setCurrentConfig] fa_device缺少config_id字段，未执行DB更新', [
                        'device_id' => $deviceId,
                        'config_id' => intval($cfg['id'])
                    ]);
                }
            } catch (\Throwable $e) {
                // DB 更新失败不阻断设置，仅记录日志以便排查
                try { \think\Log::error('[Device.setCurrentConfig] 更新设备表config_id失败: ' . $e->getMessage()); } catch (\Throwable $ignored) {}
            }

            return json(['code' => 1, 'msg' => '已设置为设备当前展示（不影响全局默认）', 'time' => time(), 'data' => $payload]);
        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '设置失败：' . $e->getMessage(), 'time' => time(), 'data' => null]);
        }
    }

    /**
     * 获取设备分享朋友圈内容
     *
     * @ApiTitle    (获取设备分享内容)
     * @ApiSummary  (根据设备ID获取分享到朋友圈的图片/视频、标题和文案)
     * @ApiMethod   (GET)
     * @ApiParams   (name="device_id", type="string", required=true, description="设备ID")
     * @ApiReturn   ({
     *      "code": 1,
     *      "msg": "获取成功",
     *      "data": {
     *          "device_id": "DEV_D10CC325258AF761",
     *          "share_media_url": "https://example.com/uploads/share/image.jpg",
     *          "share_title": "快来玩抓娃娃机！",
     *          "share_text": "快来体验精彩的抽奖游戏！",
     *          "media_type": "image",
     *          "has_share_content": true
     *      }
     * })
     */
    public function shareContent()
    {
        $deviceId = $this->request->param('device_id');
        
        if (empty($deviceId)) {
            return json([
                'code' => 0,
                'msg' => '设备ID不能为空',
                'time' => time(),
                'data' => null
            ]);
        }
        
        try {
            // 查询设备的分享内容
            $device = \think\Db::name('device')
                ->where('device_id', $deviceId)
                ->field('device_id, share_media_url, share_title, share_text, install_location, merchant')
                ->find();
            
            if (!$device) {
                return json([
                    'code' => 0,
                    'msg' => '设备不存在',
                    'time' => time(),
                    'data' => null
                ]);
            }
            
            // 判断媒体文件类型
            $mediaType = 'unknown';
            if (!empty($device['share_media_url'])) {
                $extension = strtolower(pathinfo($device['share_media_url'], PATHINFO_EXTENSION));
                if (in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp'])) {
                    $mediaType = 'image';
                } elseif (in_array($extension, ['mp4', 'avi', 'mov', 'wmv', 'flv', 'mkv'])) {
                    $mediaType = 'video';
                }
            }
            
            // 检查是否有分享内容
            $hasShareContent = !empty($device['share_media_url']) || !empty($device['share_title']) || !empty($device['share_text']);
            
            // 如果没有自定义分享标题，提供默认标题
            $shareTitle = $device['share_title'];
            if (empty($shareTitle)) {
                $location = $device['install_location'] ?: '这里';
                $shareTitle = "🎮 {$location}的精彩抽奖！";
            }
            
            // 如果没有自定义分享内容，提供默认内容
            $shareText = $device['share_text'];
            if (empty($shareText)) {
                $location = $device['install_location'] ?: '这里';
                $merchant = $device['merchant'] ?: '商家';
                $shareText = "🎉 {$location}的{$merchant}有精彩抽奖活动！快来参与吧！";
            }
            
            return json([
                'code' => 1,
                'msg' => '获取成功',
                'time' => time(),
                'data' => [
                    'device_id' => $device['device_id'],
                    'share_media_url' => $device['share_media_url'] ?: '',
                    'share_title' => $shareTitle,
                    'share_text' => $shareText,
                    'media_type' => $mediaType,
                    'has_share_content' => $hasShareContent,
                    'device_info' => [
                        'install_location' => $device['install_location'],
                        'merchant' => $device['merchant']
                    ]
                ]
            ]);
            
        } catch (\Exception $e) {
            return json([
                'code' => 0,
                'msg' => '获取失败: ' . $e->getMessage(),
                'time' => time(),
                'data' => null
            ]);
        }
    }

    /**
     * 智能抽奖接口
     *
     * @ApiTitle    (智能抽奖)
     * @ApiSummary  (基于设备概率类型(随机概率/库存概率)，返回本次抽奖的奖品)
     * @ApiMethod   (POST)
     * @ApiParams   (name="device_id", type="string", required=true, description="设备ID")
     * @ApiParams   (name="config_id", type="int", required=true, description="分润配置ID")
     * @ApiParams   (name="user_openid", type="string", required=false, description="用户openid（可选）")
     */
    public function smartLottery()
    {
        $deviceId = $this->request->param('device_id');
        $configId = intval($this->request->param('config_id', defined('DEFAULT_PROFIT_CONFIG_ID') ? DEFAULT_PROFIT_CONFIG_ID : 0));
        $userOpenid = $this->request->param('user_openid', '');
        
        if (empty($deviceId)) {
            return json([
                'code' => 0,
                'msg' => '设备ID不能为空',
                'time' => time(),
                'data' => null
            ]);
        }
        
        // 允许测试设备在未提供config_id时使用 0.01 专区默认配置
        
        try {
            // 1. 验证设备和分润配置的关联性，同时获取设备的概率类型
            $device = \think\Db::name('device')
                ->where('device_id', $deviceId)
                ->field('device_id, profit_config_ids, probability_type, is_debug')
                ->find();
                
            if (!$device) {
                return json([
                    'code' => 0,
                    'msg' => '设备不存在',
                    'time' => time(),
                    'data' => null
                ]);
            }
            
            $isDebugDevice = !empty($device['is_debug']) && intval($device['is_debug']) === 1;
            // 统一默认：缺省时回退到 DEFAULT_PROFIT_CONFIG_ID（不再按金额0.01查找）
            if (empty($configId)) {
                $configId = defined('DEFAULT_PROFIT_CONFIG_ID') ? (int)DEFAULT_PROFIT_CONFIG_ID : 26;
            }

            // 兼容多种绑定字段：profit_config_ids(JSON数组) / config_id(单值) / profit_config_id(单值)
            $profitConfigIdsInt = [];
            try {
                $cols = \think\Db::query("SHOW COLUMNS FROM fa_device LIKE 'profit_config_ids'");
                $colsSingle = \think\Db::query("SHOW COLUMNS FROM fa_device LIKE 'config_id'");
                $colsAlt = \think\Db::query("SHOW COLUMNS FROM fa_device LIKE 'profit_config_id'");
                if ($cols && count($cols) > 0) {
                    $profitConfigIds = json_decode(isset($device['profit_config_ids']) ? $device['profit_config_ids'] : '[]', true);
                    $profitConfigIdsInt = is_array($profitConfigIds) ? array_map('intval', $profitConfigIds) : [];
                } elseif ($colsSingle && count($colsSingle) > 0) {
                    $singleId = intval(isset($device['config_id']) ? $device['config_id'] : 0);
                    if ($singleId > 0) { $profitConfigIdsInt = [$singleId]; }
                } elseif ($colsAlt && count($colsAlt) > 0) {
                    $singleId = intval(isset($device['profit_config_id']) ? $device['profit_config_id'] : 0);
                    if ($singleId > 0) { $profitConfigIdsInt = [$singleId]; }
                }
            } catch (\Throwable $e) {
                // 日志记录但不中断流程，使用请求的config_id或默认值
                \think\Log::warning('[smartLottery] 列检测失败，使用请求config_id: ' . $e->getMessage());
            }
            if (!in_array(intval($configId), $profitConfigIdsInt)) {
                // 放宽校验：若请求的 config_id 对应分润配置存在且启用，则不再回退，直接使用请求的 config_id（与 list_fenrun 行为一致）
                $reqConfigRow = \think\Db::name('profit_config')
                    ->where('id', intval($configId))
                    ->where('status', 1)
                    ->field('id, lottery_amount')
                    ->find();

                if ($reqConfigRow) {
                    \think\Log::warning('分润配置不属于设备，但启用，按请求config_id返回：config_id=' . intval($configId) . ', 设备=' . $deviceId);
                    // 保持 $configId 不变，后续按该配置构建奖池
                } else {
                    // 原有智能回退逻辑（绑定优先，其次系统默认26）
                    // 金额来源顺序：配置ID金额 -> 请求金额 -> 当前订单金额（仅当前order_id）
                    $reqConfigId = intval($this->request->param('config_id'));
                    $reqAmount = floatval($this->request->param('amount', $this->request->param('order_amount', 0)));
                    $orderId = $this->request->param('order_id', '');

                    $currentOrder = null;
                    if (!empty($orderId)) {
                        try {
                            $currentOrder = \think\Db::name('order')
                                ->where(function($q) use ($orderId) { $q->whereOr(['order_id' => $orderId, 'id' => $orderId]); })
                                ->where('device_id', $deviceId)
                                ->field('id, order_id, order_amount, device_id, pay_status')
                                ->find();
                        } catch (\Throwable $e) {
                            $currentOrder = null;
                        }
                    }

                    $targetAmount = null; $amountSource = 'null';
                    // ① 优先用传入配置ID对应的金额
                    if ($reqConfigId > 0) {
                        try {
                            $cfgAmount = \think\Db::name('profit_config')->where('id', $reqConfigId)->value('lottery_amount');
                            if ($cfgAmount !== null) { $targetAmount = floatval($cfgAmount); $amountSource = 'config'; }
                        } catch (\Throwable $e) {}
                    }
                    // ② 没查到时，用请求传的金额
                    if ($targetAmount === null && $reqAmount > 0) { $targetAmount = $reqAmount; $amountSource = 'request'; }
                    // ③ 仍然没有，再看“当前订单”（仅当前order_id，不使用历史订单）
                    if ($targetAmount === null && $currentOrder) { $targetAmount = floatval($currentOrder['order_amount']); $amountSource = 'order'; }

                    // 日志：金额来源与绑定配置
                    \think\Log::info('[smartLottery] amount_source=' . $amountSource . ', target_amount=' . ($targetAmount !== null ? $targetAmount : 'null') . ', req_config_id=' . $reqConfigId . ', device_bindings=' . json_encode($profitConfigIdsInt, JSON_UNESCAPED_UNICODE));
                    if (!empty($orderId) && !$currentOrder) {
                        \think\Log::warning('指定订单未匹配到: ' . $orderId . '。已按 config_id/请求金额 决定抽奖金额，不使用历史订单金额。');
                    }

                    $fallbackConfigId = null;
                    if ($targetAmount !== null && !empty($profitConfigIdsInt)) {
                        $fallbackConfigId = \think\Db::name('profit_config')
                            ->where('id', 'in', $profitConfigIdsInt)
                            ->where('status', 1)
                            ->where('lottery_amount', $targetAmount)
                            ->order('id asc')
                            ->value('id');
                    }

                    // 若按金额仍未命中：统一回退（绑定优先，其次系统默认26）
                    if (!$fallbackConfigId) {
                        if (!empty($profitConfigIdsInt)) {
                            // 绑定优先：使用设备绑定的第一个配置ID
                            $firstBound = intval(reset($profitConfigIdsInt));
                            $fallbackConfigId = $firstBound > 0 ? $firstBound : null;
                        }
                        if (!$fallbackConfigId) {
                            // 无绑定 → 回退到系统默认模板(26)并写入日志
                            $fallbackConfigId = (int)\think\Db::name('profit_config')
                                ->where('id', 26)
                                ->where('status', 1)
                                ->value('id');
                            if ($fallbackConfigId) {
                                \think\Log::record("⚠️ 设备 {$deviceId} 未绑定价池，系统自动回退到默认模板(26)。", 'notice');
                            }
                        }
                    }

                    if ($fallbackConfigId) {
                        \think\Log::warning('分润配置不属于设备，自动回退: 请求config_id=' . intval($configId) . ', 使用fallback=' . $fallbackConfigId . ', 设备=' . $deviceId);
                        $configId = intval($fallbackConfigId);
                    } else if (!$isDebugDevice) {
                        // 无可用回退且非调试设备：保持原有错误提示
                        return json([
                            'code' => 0,
                            'msg' => '该分润配置不属于此设备，请先绑定；系统可回落到默认配置ID=26',
                            'time' => time(),
                            'data' => null
                        ]);
                    }
                }
            }
            
            // 获取设备概率类型：0=随机概率，1=库存概率
            $probabilityType = intval($device['probability_type'] ?? 0);
            // 新增：严格随机开关（设备字段不存在时默认开启严格随机）
            $strictRandom = intval($device['strict_random'] ?? 1);
            
            // 2. 获取分润配置和奖品信息
            $targetConfig = \think\Db::name('profit_config')
                ->where('id', $configId)
                ->where('status', 1)
                ->field('id, config_name, lottery_amount, config_data')
                ->find();
                
            if (!$targetConfig) {
                return json([
                    'code' => 0,
                    'msg' => '分润配置不存在或已禁用',
                    'time' => time(),
                    'data' => null
                ]);
            }
            
            // 3. 解析奖品配置，获取完整的奖品信息包括库存数据
            $allPrizes = [];
            if (!empty($targetConfig['config_data'])) {
                $configData = json_decode($targetConfig['config_data'], true);
                if (is_array($configData) && isset($configData['prizes'])) {
                    // 处理供应商奖品
                    if (isset($configData['prizes']['supplier']['data'])) {
                        foreach ($configData['prizes']['supplier']['data'] as $prize) {
                            $prizeId = intval($prize['id'] ?? 0);
                            if ($prizeId > 0) {
                                // 从数据库获取奖品的完整库存信息
                                $prizeInfo = \think\Db::name('prize')
                                    ->where('id', $prizeId)
                                    ->field('id, prize_name, prize_image, stock_quantity, stock_probability, random_probability')
                                    ->find();
                                
                                if ($prizeInfo) {
                                    // 优先使用分润配置中的名称、图片与活动价，避免前端校验不一致
                                    $configName = isset($prize['name']) ? (string)$prize['name'] : null;
                                    $configImage = isset($prize['image']) ? (string)$prize['image'] : null;
                                    $configPrice = isset($prize['activity_price']) ? floatval($prize['activity_price']) : (isset($prize['price']) ? floatval($prize['price']) : 0);

                                    $allPrizes[] = [
                                        'id' => $prizeInfo['id'],
                                        'name' => $configName !== null ? $configName : $prizeInfo['prize_name'],
                                        'type' => 'supplier',
                                        // 统一以“活动价/配置价”为抽奖价格，用于返回和算法中的高价值控制
                                        'price' => $configPrice,
                                        'image' => $configImage !== null ? $configImage : $prizeInfo['prize_image'],
                                        'stock_quantity' => intval($prizeInfo['stock_quantity'] ?? 0),
                                        'stock_probability' => floatval($prizeInfo['stock_probability'] ?? 0),
                                        'random_probability' => floatval($prizeInfo['random_probability'] ?? 0),
                                        // 新增：设备配置的概率（作为严格随机/基础权重）
                                        'config_probability' => isset($prize['probability']) ? floatval($prize['probability']) : null,
                                        // 附加快照：便于日志比对来源
                                        '_config_snapshot' => [
                                            'name' => $configName,
                                            'image' => $configImage,
                                            'activity_price' => isset($prize['activity_price']) ? floatval($prize['activity_price']) : null,
                                            'price' => isset($prize['price']) ? floatval($prize['price']) : null,
                                        ],
                                        '_db_snapshot' => [
                                            'name' => $prizeInfo['prize_name'],
                                            'image' => $prizeInfo['prize_image']
                                        ]
                                    ];
                                }
                            }
                        }
                    }
                    
                    // 处理商户奖品
                    if (isset($configData['prizes']['merchant']['data'])) {
                        foreach ($configData['prizes']['merchant']['data'] as $prize) {
                            $prizeId = intval($prize['id'] ?? 0);
                            if ($prizeId > 0) {
                                // 从数据库获取奖品的完整库存信息
                                $prizeInfo = \think\Db::name('prize')
                                    ->where('id', $prizeId)
                                    ->field('id, prize_name, prize_image, stock_quantity, stock_probability, random_probability')
                                    ->find();
                                
                                if ($prizeInfo) {
                                    // 优先使用分润配置中的名称、图片与活动价，避免前端校验不一致
                                    $configName = isset($prize['name']) ? (string)$prize['name'] : null;
                                    $configImage = isset($prize['image']) ? (string)$prize['image'] : null;
                                    $configPrice = isset($prize['activity_price']) ? floatval($prize['activity_price']) : (isset($prize['price']) ? floatval($prize['price']) : 0);

                                    $allPrizes[] = [
                                        'id' => $prizeInfo['id'],
                                        'name' => $configName !== null ? $configName : $prizeInfo['prize_name'],
                                        'type' => 'merchant',
                                        // 统一以“活动价/配置价”为抽奖价格，用于返回和算法中的高价值控制
                                        'price' => $configPrice,
                                        'image' => $configImage !== null ? $configImage : $prizeInfo['prize_image'],
                                        'stock_quantity' => intval($prizeInfo['stock_quantity'] ?? 0),
                                        'stock_probability' => floatval($prizeInfo['stock_probability'] ?? 0),
                                        'random_probability' => floatval($prizeInfo['random_probability'] ?? 0),
                                        // 新增：设备配置的概率（作为严格随机/基础权重）
                                        'config_probability' => isset($prize['probability']) ? floatval($prize['probability']) : null,
                                        // 附加快照：便于日志比对来源
                                        '_config_snapshot' => [
                                            'name' => $configName,
                                            'image' => $configImage,
                                            'activity_price' => isset($prize['activity_price']) ? floatval($prize['activity_price']) : null,
                                            'price' => isset($prize['price']) ? floatval($prize['price']) : null,
                                        ],
                                        '_db_snapshot' => [
                                            'name' => $prizeInfo['prize_name'],
                                            'image' => $prizeInfo['prize_image']
                                        ]
                                    ];
                                }
                            }
                        }
                    }
                }
            }
            
            if (empty($allPrizes)) {
                return json([
                    'code' => 0,
                    'msg' => '该分润配置下没有可用奖品',
                    'time' => time(),
                    'data' => null
                ]);
            }
            
            // 4. 根据设备概率类型执行不同的抽奖逻辑
            $selectedPrize = null;
            $algorithmType = '';
            $calculationDetails = [];
            
            if ($probabilityType == 1) {
                // 库存概率算法 - 修改为只抽取有库存的奖品
                $algorithmType = '库存概率(仅抽取有库存奖品)';
                
                // 只使用有库存的奖品参与抽奖
                $availablePrizes = array_filter($allPrizes, function($prize) {
                    return $prize['stock_quantity'] > 0;
                });
                
                // 如果没有有库存的奖品，返回错误
                if (empty($availablePrizes)) {
                    return json([
                        'code' => 0,
                        'msg' => '当前没有库存充足的奖品，请联系管理员补货',
                        'time' => time(),
                        'data' => null
                    ]);
                }
                
                // 计算库存概率：实际概率 = (奖品库存 × 奖品库存概率值) / 所有奖品库存总和
                // 只计算有库存的奖品
                $totalStockValue = 0;
                $stockCalculations = [];
                
                foreach ($availablePrizes as $prize) {
                    // 只有库存>0的奖品才参与计算
                    $stockValue = $prize['stock_quantity'] * $prize['stock_probability'];
                    
                    $stockCalculations[] = [
                        'prize' => $prize,
                        'stock_value' => $stockValue,
                        'calculation' => "{$prize['stock_quantity']} × {$prize['stock_probability']} = {$stockValue}"
                    ];
                    $totalStockValue += $stockValue;
                }
                
                // 计算每个奖品的实际概率并执行抽奖
                // 安全保护：当总库存值为0时直接返回提示，避免 mt_rand(1,0)
                if ($totalStockValue <= 0) {
                    return json(['code' => 0, 'msg' => '当前奖池库存值为0，无法抽奖，请检查库存配置', 'data' => null]);
                }
                $randomValue = mt_rand(1, (int)($totalStockValue * 100)) / 100;
                $currentSum = 0;
                
                foreach ($stockCalculations as $calculation) {
                    $actualProbability = ($calculation['stock_value'] / $totalStockValue) * 100;
                    $calculation['actual_probability'] = $actualProbability;
                    $calculationDetails[] = $calculation;
                    
                    $currentSum += $calculation['stock_value'];
                    if ($randomValue <= $currentSum && !$selectedPrize) {
                        $selectedPrize = $calculation;
                    }
                }
                
                if (!$selectedPrize) {
                    $selectedPrize = $calculationDetails[0];
                }
                
            } else {
                // 随机概率算法 - 修改为只抽取有库存的奖品
                // 当strict_random=1时，按严格随机模式：不做历史调整，直接以random_probability作为权重
                $algorithmType = $strictRandom == 1 ? '严格随机(仅抽取有库存奖品)' : '随机概率(仅抽取有库存奖品)';
                
                // 只使用有库存的奖品参与抽奖
                $availablePrizes = array_filter($allPrizes, function($prize) {
                    return $prize['stock_quantity'] > 0;
                });
                
                // 如果没有有库存的奖品，返回错误
                if (empty($availablePrizes)) {
                    return json([
                        'code' => 0,
                        'msg' => '当前没有库存充足的奖品，请联系管理员补货',
                        'time' => time(),
                        'data' => null
                    ]);
                }
                
                // 基于fa_order表分析历史中奖数据（即使严格随机也保留统计用于返回调试信息）
                $today = date('Y-m-d');
                $todayStart = strtotime($today . ' 00:00:00');
                $todayEnd = strtotime($today . ' 23:59:59');
                
                // 通过抽奖金额来筛选相关订单
                $lotteryAmount = $targetConfig['lottery_amount'];
                
                // 今日该设备该抽奖金额的总抽奖次数
                $totalPlaysToday = \think\Db::name('order')
                    ->where('device_id', $deviceId)
                    ->where('order_amount', $lotteryAmount)
                    ->where('createtime', 'between', [$todayStart, $todayEnd])
                    ->count();
                
                // 今日总中奖次数（prize_id > 0表示中奖）
                $totalWinsToday = \think\Db::name('order')
                    ->where('device_id', $deviceId)
                    ->where('order_amount', $lotteryAmount)
                    ->where('prize_id', '>', 0)
                    ->where('createtime', 'between', [$todayStart, $todayEnd])
                    ->count();
                
                // 智能概率调整算法 / 严格随机算法
                $adjustedPrizes = [];
                foreach ($availablePrizes as $prize) { // 只处理有库存的奖品
                    // 统计该奖品今日中奖次数
                    $prizeWinCount = \think\Db::name('order')
                        ->where('device_id', $deviceId)
                        ->where('order_amount', $lotteryAmount)
                        ->where('prize_id', $prize['id'])
                        ->where('createtime', 'between', [$todayStart, $todayEnd])
                        ->count();
                    
                    $actualRate = $totalPlaysToday > 0 ? ($prizeWinCount / $totalPlaysToday) * 100 : 0;
                    $expectedRate = isset($prize['config_probability']) && $prize['config_probability'] !== null
                        ? $prize['config_probability']
                        : $prize['random_probability'];
                    $deviation = $actualRate - $expectedRate;
                    
                    // 概率调整策略
                    $adjustmentFactor = 1.0;
                    $adjustmentReason = $strictRandom == 1 ? '严格随机（不调整）' : '正常概率';
                    
                    // 仅当非严格随机且有足够样本时才进行调整
                    if ($strictRandom != 1 && $totalPlaysToday >= 10) {
                        if ($deviation < -2) {
                            $adjustmentFactor = 1.3; // 提升30%
                            $adjustmentReason = '中奖率偏低，适当提升';
                        } elseif ($deviation > 2) {
                            $adjustmentFactor = 0.8; // 降低20%
                            $adjustmentReason = '中奖率偏高，适当降低';
                        }
                        
                        // 高价值奖品控制
                        if ($prize['price'] > 1000) {
                            $adjustmentFactor *= 0.9;
                            $adjustmentReason .= '(高价值控制)';
                        }
                    }
                    
                    // 使用设备配置的概率作为基础权重；若未配置则回退到奖品表的随机概率
                    $baseWeight = $expectedRate;
                    $adjustedProbability = $strictRandom == 1 ? $baseWeight : ($baseWeight * $adjustmentFactor);
                    $adjustedPrizes[] = [
                        'prize' => $prize,
                        'adjusted_probability' => $adjustedProbability,
                        'adjustment_reason' => $adjustmentReason,
                        'original_probability' => $baseWeight,
                        'today_win_count' => $prizeWinCount,
                        'actual_rate' => $actualRate,
                        'expected_rate' => $expectedRate
                    ];
                }
                
                // 执行概率抽奖
                $totalProbability = array_sum(array_column($adjustedPrizes, 'adjusted_probability'));
                // 兜底：总概率为0时，改为均分权重进行抽取，避免直接失败
                if ($totalProbability <= 0) {
                    $fallbackAdjusted = [];
                    foreach ($adjustedPrizes as $item) {
                        // 使用均等权重1，保留统计信息与原始概率，标记兜底原因
                        $fallbackAdjusted[] = [
                            'prize' => $item['prize'],
                            'adjusted_probability' => 1,
                            'adjustment_reason' => ($item['adjustment_reason'] ?? '正常概率') . ' + 兜底均分',
                            'original_probability' => $item['original_probability'] ?? 0,
                            'today_win_count' => $item['today_win_count'] ?? 0,
                            'actual_rate' => $item['actual_rate'] ?? 0,
                            'expected_rate' => $item['expected_rate'] ?? 0,
                        ];
                    }
                    // 若仍为空（理论上有库存奖品不应为空），返回库存提示
                    if (empty($fallbackAdjusted)) {
                        return json(['code' => 0, 'msg' => '当前没有库存充足的奖品，请联系管理员补货', 'data' => null]);
                    }
                    $adjustedPrizes = $fallbackAdjusted;
                    $totalProbability = count($fallbackAdjusted);
                }
                $randomValue = mt_rand(1, (int)($totalProbability * 100)) / 100;
                
                $currentSum = 0;
                foreach ($adjustedPrizes as $item) {
                    $currentSum += $item['adjusted_probability'];
                    if ($randomValue <= $currentSum) {
                        $selectedPrize = $item;
                        break;
                    }
                }
                
                if (!$selectedPrize) {
                    $selectedPrize = $adjustedPrizes[0];
                }
                
                $calculationDetails = $adjustedPrizes;
            }
            
            // 5. 扣减库存（事务处理）- 修改为100%中奖模式
            \think\Db::startTrans();
            try {
                // 检查并扣减奖品库存（如果有库存的话）
                $prizeId = $selectedPrize['prize']['id'];
                $currentStock = \think\Db::name('prize')
                    ->where('id', $prizeId)
                    ->value('stock_quantity');
                
                $stockDeducted = false;
                if ($currentStock > 0) {
                    // 有库存时才扣减
                    $updateResult = \think\Db::name('prize')
                        ->where('id', $prizeId)
                        ->where('stock_quantity', '>', 0) // 防止并发导致库存为负
                        ->setDec('stock_quantity', 1);
                    
                    if ($updateResult) {
                        $stockDeducted = true;
                        // 记录库存变更日志
                        \think\Db::name('prize_stock_log')->insert([
                            'prize_id' => $prizeId,
                            'device_id' => $deviceId,
                            'config_id' => intval($configId),
                            'change_type' => 'deduct',
                            'change_quantity' => 1,
                            'before_stock' => $currentStock,
                            'after_stock' => $currentStock - 1,
                            'reason' => '抽奖中奖扣减',
                            'algorithm_type' => $algorithmType,
                            'createtime' => time()
                        ]);
                        
                        \think\Log::info("库存扣减成功: 奖品ID={$prizeId}, 设备ID={$deviceId}, 库存: {$currentStock} -> " . ($currentStock - 1));
                    } else {
                        // 库存扣减失败，但仍然允许中奖（100%中奖模式）
                        \think\Log::warning("库存扣减失败但仍允许中奖: 奖品ID={$prizeId}, 设备ID={$deviceId}");
                    }
                } else {
                    // 库存为0，但仍然允许中奖（100%中奖模式）
                    \think\Log::info("虚拟中奖: 奖品ID={$prizeId} 库存为0但允许中奖(100%中奖模式)");
                    
                    // 记录虚拟中奖日志
                    \think\Db::name('prize_stock_log')->insert([
                        'prize_id' => $prizeId,
                        'device_id' => $deviceId,
                        'config_id' => intval($configId),
                        'change_type' => 'virtual_win',
                        'change_quantity' => 0,
                        'before_stock' => 0,
                        'after_stock' => 0,
                        'reason' => '虚拟中奖(100%中奖模式)',
                        'algorithm_type' => $algorithmType,
                        'createtime' => time()
                    ]);
                }
                
                \think\Db::commit();
            } catch (\Exception $e) {
                \think\Db::rollback();
                \think\Log::error("库存处理异常: " . $e->getMessage());
                // 即使库存处理异常，也不影响中奖结果（100%中奖模式）
                $stockDeducted = false;
            }

            // 6. 构建返回结果
            // 记录一次来源对比日志，便于排查“信息不匹配”
            try {
                $snapCfg = isset($selectedPrize['prize']['_config_snapshot']) ? $selectedPrize['prize']['_config_snapshot'] : [];
                $snapDb = isset($selectedPrize['prize']['_db_snapshot']) ? $selectedPrize['prize']['_db_snapshot'] : [];
                \think\Log::info('[smartLottery] prize_source_compare id=' . $selectedPrize['prize']['id'] . ' cfg=' . json_encode($snapCfg, JSON_UNESCAPED_UNICODE) . ' db=' . json_encode($snapDb, JSON_UNESCAPED_UNICODE));
            } catch (\Throwable $e) {}
            \think\Log::info('[smartLottery] result_select id=' . $selectedPrize['prize']['id'] . ' name=' . $selectedPrize['prize']['name'] . ' price=' . (isset($selectedPrize['prize']['price']) ? $selectedPrize['prize']['price'] : '0') . ' img=' . (isset($selectedPrize['prize']['image']) ? $selectedPrize['prize']['image'] : ''));
            $responseData = [
                'device_id' => $deviceId,
                'config_id' => intval($configId),
                'config_name' => $targetConfig['config_name'],
                'lottery_amount' => floatval($targetConfig['lottery_amount']),
                'probability_type' => $probabilityType,
                'algorithm_type' => $algorithmType,
                'prize_id' => $selectedPrize['prize']['id'],
                'prize_name' => $selectedPrize['prize']['name'],
                'prize_type' => $selectedPrize['prize']['type'],
                // 返回统一为“活动价/配置价”，确保与前端显示一致
                'prize_price' => $selectedPrize['prize']['price'],
                'prize_image' => isset($selectedPrize['prize']['image']) ? $selectedPrize['prize']['image'] : '',
                // 统一 prize 嵌套对象，前端按 prize.id 使用
                'prize' => [
                    'id' => $selectedPrize['prize']['id'],
                    'name' => $selectedPrize['prize']['name'],
                    'image' => cdnurl(isset($selectedPrize['prize']['image']) ? $selectedPrize['prize']['image'] : '', true),
                    'price' => $selectedPrize['prize']['price']
                ],
                'stock_deducted' => $stockDeducted, // 标识库存是否已扣减
                'win_mode' => $stockDeducted ? 'real_stock' : 'virtual_win' // 标识中奖模式
            ];
            
            // 根据不同算法类型添加特定的调试信息
            if ($probabilityType == 1) {
                // 库存概率算法的详细信息
                $responseData['stock_algorithm'] = [
                    'total_stock_value' => $totalStockValue,
                    'selected_prize_stock_value' => $selectedPrize['stock_value'],
                    'actual_probability' => $selectedPrize['actual_probability'],
                    'calculation_formula' => $selectedPrize['calculation'],
                    'all_calculations' => $calculationDetails
                ];
            } else {
                // 随机概率算法的详细信息
                $today = date('Y-m-d');
                $todayStart = strtotime($today . ' 00:00:00');
                $todayEnd = strtotime($today . ' 23:59:59');
                $lotteryAmount = $targetConfig['lottery_amount'];
                
                $totalPlaysToday = \think\Db::name('order')
                    ->where('device_id', $deviceId)
                    ->where('order_amount', $lotteryAmount)
                    ->where('createtime', 'between', [$todayStart, $todayEnd])
                    ->count();
                    
                $totalWinsToday = \think\Db::name('order')
                    ->where('device_id', $deviceId)
                    ->where('order_amount', $lotteryAmount)
                    ->where('prize_id', '>', 0)
                    ->where('createtime', 'between', [$todayStart, $todayEnd])
                    ->count();
                    
                $winRateToday = $totalPlaysToday > 0 ? round(($totalWinsToday / $totalPlaysToday) * 100, 2) : 0;
                
                $responseData['random_algorithm'] = [
                    'original_probability' => $selectedPrize['original_probability'],
                    'adjusted_probability' => $selectedPrize['adjusted_probability'],
                    'adjustment_reason' => $selectedPrize['adjustment_reason'],
                    'today_win_count' => $selectedPrize['today_win_count'],
                    'actual_rate' => $selectedPrize['actual_rate'],
                    'expected_rate' => $selectedPrize['expected_rate'],
                    'total_plays_today' => $totalPlaysToday,
                    'total_wins_today' => $totalWinsToday,
                    'win_rate_today' => $winRateToday
                ];
            }
            
            return json([
                'code' => 1,
                'msg' => '抽奖成功',
                'time' => time(),
                'data' => $responseData
            ]);
            
        } catch (\Exception $e) {
            return json([
                'code' => 0,
                'msg' => '抽奖失败: ' . $e->getMessage(),
                'time' => time(),
                'data' => null
            ]);
        }
    }

    /**
     * 只读调试接口：按金额来源优先级选择设备有效配置
     * GET/POST /index.php/api/device/debugConfigChoose
     * 参数：device_id, config_id(可选), amount(可选), order_id(可选)
     */
    public function debugConfigChoose()
    {
        $deviceId = $this->request->param('device_id');
        if (empty($deviceId)) {
            return json(['code' => 0, 'msg' => '缺少device_id', 'time' => time(), 'data' => null]);
        }

        $device = \think\Db::name('device')->where('device_id', $deviceId)->find();
        if (!$device) {
            return json(['code' => 0, 'msg' => '设备不存在', 'time' => time(), 'data' => null]);
        }

        $isDebugDevice = !empty($device['device_type']) && strtolower($device['device_type']) === 'debug';
        $profitConfigIds = json_decode($device['profit_config_ids'], true);
        $profitConfigIdsInt = is_array($profitConfigIds) ? array_map('intval', $profitConfigIds) : [];

        $reqConfigId = intval($this->request->param('config_id'));
        $reqAmount = floatval($this->request->param('amount', $this->request->param('order_amount', 0)));
        $orderId = $this->request->param('order_id', '');

        $currentOrder = null;
        if (!empty($orderId)) {
            try {
                $currentOrder = \think\Db::name('order')
                    ->where(function($q) use ($orderId) { $q->whereOr(['order_id' => $orderId, 'id' => $orderId]); })
                    ->where('device_id', $deviceId)
                    ->field('id, order_id, order_amount, device_id, pay_status')
                    ->find();
            } catch (\Throwable $e) {
                $currentOrder = null;
            }
        }

        $targetAmount = null; $amountSource = 'null';
        if ($reqConfigId > 0) {
            try {
                $cfgAmount = \think\Db::name('profit_config')->where('id', $reqConfigId)->value('lottery_amount');
                if ($cfgAmount !== null) { $targetAmount = floatval($cfgAmount); $amountSource = 'config'; }
            } catch (\Throwable $e) {}
        }
        if ($targetAmount === null && $reqAmount > 0) { $targetAmount = $reqAmount; $amountSource = 'request'; }
        if ($targetAmount === null && $currentOrder) { $targetAmount = floatval($currentOrder['order_amount']); $amountSource = 'order'; }

        $matchedConfigId = null; $fallbackType = 'none';
        if ($targetAmount !== null && !empty($profitConfigIdsInt)) {
            $matchedConfigId = \think\Db::name('profit_config')
                ->where('id', 'in', $profitConfigIdsInt)
                ->where('status', 1)
                ->where('lottery_amount', $targetAmount)
                ->order('id asc')
                ->value('id');
        }

        $effectiveConfigId = $matchedConfigId;
        if (!$effectiveConfigId) {
            // 智能兜底：绑定优先（取第一个），否则回退系统默认ID=26
            if (!empty($profitConfigIdsInt)) {
                $effectiveConfigId = intval(reset($profitConfigIdsInt));
                $fallbackType = 'first_bound';
            }
            if (!$effectiveConfigId) {
                $effectiveConfigId = (int)\think\Db::name('profit_config')
                    ->where('id', 26)
                    ->where('status', 1)
                    ->value('id');
                if ($effectiveConfigId) {
                    $fallbackType = 'system_26';
                    \think\Log::record("⚠️ 设备 {$deviceId} 未绑定价池，系统自动回退到默认模板(26)。", 'notice');
                }
            }
        } else {
            $fallbackType = 'by_amount';
        }

        $data = [
            'device_id' => $deviceId,
            'req_config_id' => $reqConfigId,
            'amount_source' => $amountSource,
            'target_amount' => $targetAmount,
            'bindings' => $profitConfigIdsInt,
            'matched_config_id' => $matchedConfigId ? intval($matchedConfigId) : null,
            'fallback_type' => $fallbackType,
            'effective_config_id' => $effectiveConfigId ? intval($effectiveConfigId) : null,
        ];

        return json(['code' => 1, 'msg' => '获取成功', 'time' => time(), 'data' => $data]);
    }

    /**
     * 轮次模式抽奖（增强版 - 支持left_qty动态扣减和重置）
     * POST /api/device/roundLottery
     */
    public function roundLottery()
    {
        $deviceId = $this->request->param('device_id', '');
        $configId = $this->request->param('config_id', '');
        
        // 使用验证器验证参数
        $validate = new DeviceValidate();
        $validateResult = $validate->scene('round_lottery')->check([
            'device_id' => $deviceId,
            'config_id' => $configId,
            'lottery_mode' => 'round'
        ]);
        
        if (!$validateResult) {
            return json(['code' => 0, 'msg' => $validate->getError(), 'data' => null]);
        }
        
        try {
            $prizeService = new PrizeService();
            $prizeValidate = new PrizeValidate();
            $roundQuotaService = new \app\common\library\RoundQuotaService();
            
            // 1. 验证设备状态
            $deviceValidation = $validate->validateDeviceStatus($deviceId);
            if ($deviceValidation['code'] !== 1) {
                return json($deviceValidation);
            }
            
            $device = $deviceValidation['data'];
            
            // 检查设备是否启用轮次模式
            if ($device['lottery_mode'] !== 'round') {
                return json(['code' => 0, 'msg' => '设备未启用轮次模式', 'data' => null]);
            }
            
            $profitConfigIds = json_decode($device['profit_config_ids'], true);
            $profitConfigIdsInt = is_array($profitConfigIds) ? array_map('intval', $profitConfigIds) : [];
            if (!in_array(intval($configId), $profitConfigIdsInt)) {
                return json(['code' => 0, 'msg' => '该分润配置不属于此设备', 'data' => null]);
            }
            
            // 2. 获取分润配置
            $targetConfig = \think\Db::name('profit_config')
                ->where('id', $configId)
                ->where('status', 1)
                ->field('id, config_name, lottery_amount, config_data')
                ->find();
                
            if (!$targetConfig) {
                return json(['code' => 0, 'msg' => '分润配置不存在或已禁用', 'data' => null]);
            }
            
            // 3. 解析奖品配置
            $prizeConfigs = [];
            if (!empty($targetConfig['config_data'])) {
                $configData = json_decode($targetConfig['config_data'], true);
                if (is_array($configData) && isset($configData['prizes'])) {
                    // 处理供应商奖品
                    if (isset($configData['prizes']['supplier']['data'])) {
                        foreach ($configData['prizes']['supplier']['data'] as $prize) {
                            $prizeId = intval($prize['id'] ?? 0);
                            if ($prizeId > 0) {
                                $prizeConfigs[] = [
                                    'prize_id' => $prizeId,
                                    'round_quota' => intval($prize['round_quota'] ?? 0),
                                    'stock' => intval($prize['stock'] ?? 0)
                                ];
                            }
                        }
                    }
                    
                    // 处理商户奖品
                    if (isset($configData['prizes']['merchant']['data'])) {
                        foreach ($configData['prizes']['merchant']['data'] as $prize) {
                            $prizeId = intval($prize['id'] ?? 0);
                            if ($prizeId > 0) {
                                $prizeConfigs[] = [
                                    'prize_id' => $prizeId,
                                    'round_quota' => intval($prize['round_quota'] ?? 0),
                                    'stock' => intval($prize['stock'] ?? 0)
                                ];
                            }
                        }
                    }
                }
            }
            
            if (empty($prizeConfigs)) {
                return json(['code' => 0, 'msg' => '该分润配置下没有可用奖品', 'data' => null]);
            }
            
            // 4. 初始化轮次配额（如果尚未初始化）
            $initResult = $roundQuotaService->initRoundQuota($deviceId, $configId, $prizeConfigs);
            if ($initResult['code'] !== 1) {
                return json(['code' => 0, 'msg' => '初始化轮次配额失败：' . $initResult['msg'], 'data' => null]);
            }
            
            // 5. 验证奖品配置
            $configValidation = $validate->validatePrizeConfigs($prizeConfigs, 'round');
            if ($configValidation['code'] !== 1) {
                return json($configValidation);
            }
            
            // 5. 验证奖品库存
            foreach ($prizeConfigs as $config) {
                $stockValidation = $prizeValidate->validateStock($config['prize_id'], 1);
                if ($stockValidation['code'] !== 1) {
                    return json([
                        'code' => 0,
                        'msg' => "奖品ID {$config['prize_id']} 库存不足",
                        'data' => $stockValidation['data']
                    ]);
                }
            }
            
            // 6. 获取当前轮次配额并计算概率分布
            $quotaResult = $roundQuotaService->getRoundQuotas($deviceId, $configId);
            if ($quotaResult['code'] !== 1) {
                return json($quotaResult);
            }
            
            $roundQuotas = $quotaResult['data'];
            
            // 检查是否需要重置轮次
            $resetResult = $roundQuotaService->checkAndResetRound($deviceId, $configId, $prizeConfigs);
            if ($resetResult['code'] !== 1) {
                return json($resetResult);
            }
            
            // 如果发生了重置，重新获取配额
            if ($resetResult['data']['reset']) {
                $quotaResult = $roundQuotaService->getRoundQuotas($deviceId, $configId);
                if ($quotaResult['code'] !== 1) {
                    return json($quotaResult);
                }
                $roundQuotas = $quotaResult['data'];
            }
            
            // 使用left_qty计算概率分布
            $probabilityResult = $roundQuotaService->calculateRoundProbability($deviceId, $configId);
            if ($probabilityResult['code'] !== 1) {
                return json($probabilityResult);
            }
            
            // 7. 执行抽奖
            $probabilities = $probabilityResult['data']['probabilities'];
            $totalQuota = $probabilityResult['data']['total_quota'];
            
            if ($totalQuota <= 0) {
                return json(['code' => 0, 'msg' => '当前轮次配额已用完，请等待下一轮次', 'data' => null]);
            }
            // 二次保护：避免并发下 $totalQuota 变为0
            $totalQuota = (int)$totalQuota;
            if ($totalQuota < 1) {
                return json(['code' => 0, 'msg' => '当前轮次配额不足，稍后重试', 'data' => null]);
            }
            
            $randomValue = mt_rand(1, $totalQuota);
            $currentSum = 0;
            $selectedPrize = null;
            
            foreach ($probabilities as $prob) {
                $currentSum += $prob['left_qty'];
                if ($randomValue <= $currentSum) {
                    $selectedPrize = $prob;
                    break;
                }
            }
            
            if (!$selectedPrize) {
                $selectedPrize = $probabilities[0];
            }
            
            // 7. 获取奖品详细信息并扣减库存
            \think\Db::startTrans();
            try {
                $prizeInfo = \think\Db::name('prize')
                    ->where('id', $selectedPrize['prize_id'])
                    ->field('id, prize_name, prize_image, stock_quantity, activity_price')
                    ->find();
                
                if (!$prizeInfo) {
                    \think\Db::rollback();
                    return json(['code' => 0, 'msg' => '奖品不存在', 'data' => null]);
                }
                
                if ($prizeInfo['stock_quantity'] <= 0) {
                    \think\Db::rollback();
                    return json(['code' => 0, 'msg' => '奖品库存不足', 'data' => null]);
                }
                
                // 扣减库存
                $updateResult = \think\Db::name('prize')
                    ->where('id', $selectedPrize['prize_id'])
                    ->where('stock_quantity', '>', 0)
                    ->setDec('stock_quantity', 1);
                
                if (!$updateResult) {
                    \think\Db::rollback();
                    return json(['code' => 0, 'msg' => '库存扣减失败，请重试', 'data' => null]);
                }
                
                // 扣减轮次配额
                $deductResult = $roundQuotaService->deductQuota($deviceId, $configId, $selectedPrize['prize_id']);
                if ($deductResult['code'] !== 1) {
                    \think\Db::rollback();
                    return json(['code' => 0, 'msg' => '轮次配额扣减失败：' . $deductResult['msg'], 'data' => null]);
                }
                
                \think\Db::commit();
                
            } catch (\Exception $e) {
                \think\Db::rollback();
                return json(['code' => 0, 'msg' => '抽奖失败：' . $e->getMessage(), 'data' => null]);
            }
            
            // 8. 返回结果
            return json([
                'code' => 1,
                'msg' => '抽奖成功',
                'data' => [
                    'device_id' => $deviceId,
                    'config_id' => intval($configId),
                    'config_name' => $targetConfig['config_name'],
                    'lottery_amount' => floatval($targetConfig['lottery_amount']),
                    'lottery_mode' => 'round',
                    'prize_id' => $prizeInfo['id'],
                    'prize_name' => $prizeInfo['prize_name'],
                    'prize_image' => $prizeInfo['prize_image'],
                    'prize_price' => floatval($prizeInfo['activity_price']),
                    'round_quota' => $selectedPrize['round_quota'],
                    'probability' => $selectedPrize['probability'],
                    'total_quota' => $totalQuota
                ]
            ]);
            
        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '抽奖失败：' . $e->getMessage(), 'data' => null]);
        }
    }
    
    /**
     * 随机模式抽奖（增强版）
     * POST /api/device/randomLottery
     */
    public function randomLottery()
    {
        $deviceId = $this->request->param('device_id', '');
        $configId = $this->request->param('config_id', '');
        
        // 使用验证器验证参数
        $validate = new DeviceValidate();
        $validateResult = $validate->scene('random_lottery')->check([
            'device_id' => $deviceId,
            'config_id' => $configId,
            'lottery_mode' => 'random'
        ]);
        
        if (!$validateResult) {
            return json(['code' => 0, 'msg' => $validate->getError(), 'data' => null]);
        }
        
        try {
            $prizeService = new PrizeService();
            $prizeValidate = new PrizeValidate();
            
            // 1. 验证设备状态
            $deviceValidation = $validate->validateDeviceStatus($deviceId);
            if ($deviceValidation['code'] !== 1) {
                return json($deviceValidation);
            }
            
            $device = $deviceValidation['data'];
            
            // 检查设备是否启用随机模式
            if ($device['lottery_mode'] !== 'random') {
                return json(['code' => 0, 'msg' => '设备未启用随机模式', 'data' => null]);
            }
            
            $profitConfigIds = json_decode($device['profit_config_ids'], true);
            $profitConfigIdsInt = is_array($profitConfigIds) ? array_map('intval', $profitConfigIds) : [];
            if (!in_array(intval($configId), $profitConfigIdsInt)) {
                return json(['code' => 0, 'msg' => '该分润配置不属于此设备', 'data' => null]);
            }
            
            // 2. 获取分润配置
            $targetConfig = \think\Db::name('profit_config')
                ->where('id', $configId)
                ->where('status', 1)
                ->field('id, config_name, lottery_amount, config_data')
                ->find();
                
            if (!$targetConfig) {
                return json(['code' => 0, 'msg' => '分润配置不存在或已禁用', 'data' => null]);
            }
            
            // 3. 解析奖品配置（同时记录配置中的名称、图片与活动价，用于返回统一字段）
            $prizeConfigs = [];
            $configPrizeMeta = [];
            if (!empty($targetConfig['config_data'])) {
                $configData = json_decode($targetConfig['config_data'], true);
                if (is_array($configData) && isset($configData['prizes'])) {
                    // 处理供应商奖品
                    if (isset($configData['prizes']['supplier']['data'])) {
                        foreach ($configData['prizes']['supplier']['data'] as $prize) {
                            $prizeId = intval($prize['id'] ?? 0);
                            if ($prizeId > 0) {
                                $prizeConfigs[] = [
                                    'prize_id' => $prizeId,
                                    'weight' => floatval($prize['weight'] ?? 0),
                                    'stock' => intval($prize['stock'] ?? 0)
                                ];
                                // 记录配置侧的字段快照
                                $configPrizeMeta[$prizeId] = [
                                    'name' => isset($prize['name']) ? (string)$prize['name'] : (isset($prize['prize_name']) ? (string)$prize['prize_name'] : null),
                                    'image' => isset($prize['image']) ? (string)$prize['image'] : (isset($prize['prize_image']) ? (string)$prize['prize_image'] : null),
                                    'activity_price' => isset($prize['activity_price']) ? floatval($prize['activity_price']) : (isset($prize['price']) ? floatval($prize['price']) : null),
                                ];
                            }
                        }
                    }
                    
                    // 处理商户奖品
                    if (isset($configData['prizes']['merchant']['data'])) {
                        foreach ($configData['prizes']['merchant']['data'] as $prize) {
                            $prizeId = intval($prize['id'] ?? 0);
                            if ($prizeId > 0) {
                                $prizeConfigs[] = [
                                    'prize_id' => $prizeId,
                                    'weight' => floatval($prize['weight'] ?? 0),
                                    'stock' => intval($prize['stock'] ?? 0)
                                ];
                                // 记录配置侧的字段快照（覆盖同ID，保持最新）
                                $configPrizeMeta[$prizeId] = [
                                    'name' => isset($prize['name']) ? (string)$prize['name'] : (isset($prize['prize_name']) ? (string)$prize['prize_name'] : null),
                                    'image' => isset($prize['image']) ? (string)$prize['image'] : (isset($prize['prize_image']) ? (string)$prize['prize_image'] : null),
                                    'activity_price' => isset($prize['activity_price']) ? floatval($prize['activity_price']) : (isset($prize['price']) ? floatval($prize['price']) : null),
                                ];
                            }
                        }
                    }
                }
            }
            
            if (empty($prizeConfigs)) {
                return json(['code' => 0, 'msg' => '该分润配置下没有可用奖品', 'data' => null]);
            }
            
            // 4. 验证配置
            $validationResult = $prizeService->validatePoolConfig($prizeConfigs, 'random');
            if ($validationResult['code'] !== 1) {
                return json($validationResult);
            }
            
            // 5. 计算概率分布
            $probabilityResult = $prizeService->calculateRandomModeProbability($prizeConfigs);
            if ($probabilityResult['code'] !== 1) {
                return json($probabilityResult);
            }
            
            // 6. 执行抽奖
            $probabilities = $probabilityResult['data']['probabilities'];
            $totalWeight = $probabilityResult['data']['total_weight'];
            
            // 安全保护：总权重为0时直接返回，避免 mt_rand(1,0)
            if ($totalWeight <= 0) {
                return json(['code' => 0, 'msg' => '当前奖池总权重为0，无法抽奖，请检查权重配置', 'data' => null]);
            }
            $randomValue = mt_rand(1, (int)($totalWeight * 100)) / 100;
            $currentSum = 0;
            $selectedPrize = null;
            
            foreach ($probabilities as $prob) {
                $currentSum += $prob['weight'];
                if ($randomValue <= $currentSum) {
                    $selectedPrize = $prob;
                    break;
                }
            }
            
            if (!$selectedPrize) {
                $selectedPrize = $probabilities[0];
            }
            
            // 7. 获取奖品详细信息并扣减库存（并统一返回的名称、图片与价格：配置优先，价格回退为配置金额）
            \think\Db::startTrans();
            try {
                $prizeInfo = \think\Db::name('prize')
                    ->where('id', $selectedPrize['prize_id'])
                    ->field('id, prize_name, prize_image, stock_quantity, activity_price')
                    ->find();
                
                if (!$prizeInfo) {
                    \think\Db::rollback();
                    return json(['code' => 0, 'msg' => '奖品不存在', 'data' => null]);
                }
                
                if ($prizeInfo['stock_quantity'] <= 0) {
                    \think\Db::rollback();
                    return json(['code' => 0, 'msg' => '奖品库存不足', 'data' => null]);
                }
                
                // 扣减库存
                $updateResult = \think\Db::name('prize')
                    ->where('id', $selectedPrize['prize_id'])
                    ->where('stock_quantity', '>', 0)
                    ->setDec('stock_quantity', 1);
                
                if (!$updateResult) {
                    \think\Db::rollback();
                    return json(['code' => 0, 'msg' => '库存扣减失败，请重试', 'data' => null]);
                }
                
                \think\Db::commit();
                
            } catch (\Exception $e) {
                \think\Db::rollback();
                return json(['code' => 0, 'msg' => '抽奖失败：' . $e->getMessage(), 'data' => null]);
            }
            
            // 统一返回字段（配置优先，价格补齐）
            $meta = isset($configPrizeMeta[$selectedPrize['prize_id']]) ? $configPrizeMeta[$selectedPrize['prize_id']] : [];
            $finalName = isset($meta['name']) && $meta['name'] !== null && $meta['name'] !== '' ? (string)$meta['name'] : (string)$prizeInfo['prize_name'];
            $finalImage = isset($meta['image']) && $meta['image'] !== null && $meta['image'] !== '' ? (string)$meta['image'] : (string)$prizeInfo['prize_image'];
            // 价格优先级：配置活动价>奖品表活动价>分润配置抽奖金额
            $cfgPrice = isset($meta['activity_price']) ? floatval($meta['activity_price']) : null;
            $dbPrice = isset($prizeInfo['activity_price']) ? floatval($prizeInfo['activity_price']) : null;
            $finalPrice = null;
            if (is_numeric($cfgPrice) && $cfgPrice > 0) {
                $finalPrice = $cfgPrice;
            } elseif (is_numeric($dbPrice) && $dbPrice > 0) {
                $finalPrice = $dbPrice;
            } else {
                $finalPrice = floatval($targetConfig['lottery_amount']);
            }

            // 记录一致性日志，便于排查
            \think\Log::info('[randomLottery] prize field normalized', [
                'device_id' => $deviceId,
                'config_id' => intval($configId),
                'prize_id' => $prizeInfo['id'],
                'name' => $finalName,
                'image' => $finalImage,
                'price' => $finalPrice,
                'config_meta' => $meta,
                'db_activity_price' => $dbPrice,
                'config_lottery_amount' => floatval($targetConfig['lottery_amount'])
            ]);

            // 8. 返回结果
            return json([
                'code' => 1,
                'msg' => '抽奖成功',
                'data' => [
                    'device_id' => $deviceId,
                    'config_id' => intval($configId),
                    'config_name' => $targetConfig['config_name'],
                    'lottery_amount' => floatval($targetConfig['lottery_amount']),
                    'lottery_mode' => 'random',
                    'prize_id' => $prizeInfo['id'],
                    'prize_name' => $finalName,
                    'prize_image' => $finalImage,
                    'prize_price' => floatval($finalPrice),
                    'weight' => $selectedPrize['weight'],
                    'probability' => $selectedPrize['probability'],
                    'total_weight' => $totalWeight
                ]
            ]);
            
        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '抽奖失败：' . $e->getMessage(), 'data' => null]);
        }
    }
}
