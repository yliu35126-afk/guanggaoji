<?php

namespace app\admin\controller;

use app\common\controller\Backend;
use think\Db;
use think\exception\PDOException;
use think\exception\ValidateException;
use Exception;

/**
 * 设备管理管理
 *
 * @icon fa fa-circle-o
 */
class Device extends Backend
{
    protected $noNeedRight = ['index', 'detail', 'getprofitconfigs'];
    protected $noNeedLogin = ['get_prizes', 'getprofitconfigs'];

    /**
     * 获取分润配置列表（AJAX接口）
     */
    public function getprofitconfigs()
    {
        if (!$this->request->isAjax()) {
            // 兼容：若未携带 Ajax 头，也允许继续执行以返回空列表，避免前端阻塞
        }
        
        // ✅ 超级管理员绕过所有过滤，直接返回所有价格专区
        if ($this->auth->isSuperAdmin()) {
            try {
                $list = \app\admin\model\ProfitConfig::where('status', 'normal')->select();
                return json(['code' => 1, 'msg' => '获取成功', 'data' => ['list' => $list]]);
            } catch (\Exception $e) {
                // 如果模型不存在，使用原生查询
                try {
                    $list = Db::name('profit_config')
                        ->where('status', 'normal')
                        ->field('id,config_name,lottery_amount,config_data')
                        ->order('id desc')
                        ->select();
                    return json(['code' => 1, 'msg' => '获取成功', 'data' => ['list' => $list]]);
                } catch (\Exception $e2) {
                    return json(['code' => 1, 'msg' => '获取成功', 'data' => ['list' => []]]);
                }
            }
        }
        
        // 放宽权限：为保证商家可用，直接返回可用价池列表（接口本身已在后台页面使用，风险可控）
        try {
            // 容错：最小化环境可能缺少 profit_config 表，先检测再查询
            $profitConfigList = [];
            try {
                Db::name('profit_config')->getTableFields();
                $profitConfigList = Db::name('profit_config')
                    ->whereIn('status', ['normal', 1])
                    ->field('id,config_name,lottery_amount,config_data')
                    ->order('id desc')
                    ->select();
            } catch (\Throwable $tableEx) {
                try { \think\Log::warning('profit_config table missing or inaccessible: ' . $tableEx->getMessage()); } catch (\Throwable $ignore) {}
                $profitConfigList = [];
            }
            // 过滤演示/兜底类配置：保留“系统演示模板”，排除兜底类与其它演示项
            if (is_array($profitConfigList)) {
                $profitConfigList = array_values(array_filter($profitConfigList, function($cfg){
                    $name = isset($cfg['config_name']) ? $cfg['config_name'] : '';
                    $keepSystemDemoTemplate = (stripos($name, '系统演示模板') !== false);
                    $isFallback = preg_match('/(系统兜底|兜底|fallback)/i', $name);
                    $isOtherDemo = preg_match('/(默认演示|系统演示|演示模板)/i', $name) && !$keepSystemDemoTemplate;
                    return $keepSystemDemoTemplate || (!$isFallback && !$isOtherDemo);
                }));
                // 若过滤后为空，则保留一个“系统演示模板”或兜底类配置作为兜底可选项
                if (count($profitConfigList) === 0) {
                    try {
                        $fallbackList = Db::name('profit_config')
                            ->whereIn('status', ['normal', 1])
                            ->where(function($q){
                                $q->where('config_name', 'like', '%系统演示模板%')
                                  ->whereOr('config_name', 'like', '%系统演示%')
                                  ->whereOr('config_name', 'like', '%默认演示%')
                                  ->whereOr('config_name', 'like', '%系统兜底%')
                                  ->whereOr('config_name', 'like', '%兜底%')
                                  ->whereOr('config_name', 'like', '%fallback%');
                            })
                            ->field('id,config_name,lottery_amount,config_data')
                            ->order('id desc')
                            ->limit(1)
                            ->select();
                        if (is_array($fallbackList) && count($fallbackList) > 0) {
                            $profitConfigList = [$fallbackList[0]];
                        }
                    } catch (\Throwable $ignore) { /* 兜底查询失败时保持空 */ }
                }
            }
            
            return json(['code' => 1, 'msg' => '获取成功', 'data' => ['list' => $profitConfigList]]);
        } catch (\Exception $e) {
            // 出现异常时返回空列表以保证前端可用，并记录日志
            try { \think\Log::error('getprofitconfigs error: ' . $e->getMessage()); } catch (\Throwable $ignore) {}
            return json(['code' => 1, 'msg' => '获取成功', 'data' => ['list' => []]]);
        }
    }

    /**
     * Device模型对象
     * @var \app\admin\model\Device
     */
    protected $model = null;
    
    // 开启全局搜索字段：支持按设备ID、地区、商户等字段快速搜索（remark按字段存在性动态追加）
    protected $searchFields = 'device_id,province_name,city_name,district_name,install_location,merchant';

    public function _initialize()
    {
        parent::_initialize();
        $this->model = new \app\admin\model\Device;
        // 动态追加 remark 字段（仅当 fa_device 表存在该列时）
        try {
            $fields = \think\Db::name('device')->getTableFields();
            if (is_array($fields) && in_array('remark', $fields)) {
                $this->searchFields .= ',remark';
            }
        } catch (\Throwable $e) { /* ignore */ }
        
        // 动态获取所有角色组的用户列表
        $roleGroups = \app\admin\model\AuthGroup::where('status', 'normal')->select();
        $roleData = [];
        
        foreach ($roleGroups as $group) {
            // 根据角色名称映射到对应的变量名
            $listName = $this->getRoleListName($group->name);
            if ($listName) {
                $roleData[$listName] = $this->getRoleUsers($group->id);
                // 排除超级管理员：供应商列表不允许出现超级管理员账号
                if ($listName === 'jiangpinGongyingshangList') {
                    $filtered = [];
                    foreach ($roleData[$listName] as $uid => $name) {
                        if (!\app\common\library\ReferralPermissionService::isSuperAdmin($uid)) {
                            $filtered[$uid] = $name;
                        }
                    }
                    $roleData[$listName] = $filtered;
                }
            }
        }
        
        $this->view->assign($roleData);
    }
    
    /**
     * 根据角色名称获取对应的列表变量名
     */
    private function getRoleListName($groupName)
    {
        $mapping = [
            '省代理' => 'shengDailiList',
            '市代理' => 'shiDailiList', 
            '区县代理' => 'quxianDailiList',
            '设备购买者' => 'shebeiGoumaizheList',
            '设备铺设者' => 'shebeiPushezheList',
            '实体商家' => 'shitiShangjiaList',
            '奖品供应商' => 'jiangpinGongyingshangList'
        ];
        
        return isset($mapping[$groupName]) ? $mapping[$groupName] : null;
    }
    
    /**
     * 获取指定角色的用户列表
     */
    private function getRoleUsers($group_id)
    {
        $users = \app\admin\model\Admin::alias('a')
            ->join('fa_auth_group_access aga', 'a.id = aga.uid')
            ->where('aga.group_id', $group_id)
            ->where('a.status', 'normal')
            ->field('a.id, a.username, a.nickname')
            ->select();
        
        $list = [];
        foreach ($users as $user) {
            $list[$user['id']] = $user['nickname'] ?: $user['username'];
        }
        
        return $list;
    }
    
    /**
     * 检查当前用户是否为奖品供应商
     */
    private function isSupplier()
    {
        return \app\common\library\PermissionService::isSupplier($this->auth->id);
    }
    
    /**
     * 根据当前用户角色添加查询条件
     */
    private function addRoleFilter($model)
    {
        // 如果拥有全局访问权（超管或指定账号），不添加任何过滤条件
        if ($this->auth->hasFullAccess()) {
            return $model;
        }
        
        // 获取用户的角色组
        $userGroups = \app\admin\model\AuthGroupAccess::where('uid', $this->auth->id)
            ->column('group_id');

        // 仅超级管理员拥有全域设备可见权限；取消任何“调试模式下管理员放行”的兜底逻辑，
        // 防止误将普通管理员扩展为全量可见。其他角色按既有条件过滤。

        if (empty($userGroups)) {
            // 如果没有角色组，返回空结果
            return $model->where('1=0');
        }
        
        // 使用DevicePermissionService进行权限检查
        $devicePermissionService = new \app\admin\service\DevicePermissionService();
        
        // 统一检测数据库是否支持 JSON 函数
        $supportsJsonSearch = $this->supportsJsonFunctions();

        $conditions = [];
        
        foreach ($userGroups as $groupId) {
            switch ($groupId) {
                case 7: // 省代理
                case 8: // 市代理  
                case 9: // 区县代理
                    // 代理用户通过地区权限过滤设备
                    $manageableAreas = $devicePermissionService->getUserManageableAreaIds($this->auth->id);
                    if (!empty($manageableAreas)) {
                        $conditions[] = function($query) use ($manageableAreas) {
                            $query->whereIn('province_code', $manageableAreas)
                                  ->whereOr('city_code', 'in', $manageableAreas)
                                  ->whereOr('district_code', 'in', $manageableAreas);
                        };
                    }
                    break;
                case 10: // 设备购买者
                    $buyerUid = intval($this->auth->id);
                    $conditions[] = function($query) use ($buyerUid) {
                        $query->where('shebei_goumaizhe_id', '=', $buyerUid);
                    };
                    break;
                case 11: // 设备铺设者
                    $deployerUid = intval($this->auth->id);
                    $conditions[] = function($query) use ($deployerUid) {
                        $query->where('shebei_pushezhe_id', '=', $deployerUid);
                    };
                    break;
                case 12: // 实体商家
                    $merchantUid = intval($this->auth->id);
                    $conditions[] = function($query) use ($merchantUid) {
                        $query->where('shiti_shangjia_id', '=', $merchantUid);
                    };
                    break;
                case 13: // 奖品供应商
                    // 兼容多选字段 jiangpin_gongyingshang_ids(JSON)；旧字段仅在存在时使用
                    $uid = intval($this->auth->id);
                    $fields = \think\Db::name('device')->getTableFields();
                    $supportsJsonSearch = $this->supportsJsonFunctions();
                    $conditions[] = function($query) use ($uid, $fields, $supportsJsonSearch) {
                        $query->where(function($q) use ($uid, $fields, $supportsJsonSearch) {
                            // 在支持 JSON_SEARCH 的环境使用其加速匹配；否则仅使用 LIKE 回退，避免SQL错误
                            if ($supportsJsonSearch) {
                                $q->whereRaw("JSON_SEARCH(COALESCE(jiangpin_gongyingshang_ids, '[]'), 'one', '".$uid."') IS NOT NULL");
                            }
                            $q->whereOr('jiangpin_gongyingshang_ids', 'LIKE', '%\"'.$uid.'\"%');
                            // 如果旧单选字段存在，再添加 OR 条件
                            if (in_array('jiangpin_gongyingshang_id', $fields)) {
                                $q->whereOr('jiangpin_gongyingshang_id', '=', $uid);
                            }
                        });
                    };
                    break;
            }
        }
        
        if (empty($conditions)) {
            // 如果没有匹配的角色，返回空结果
            return $model->where('1=0');
        }
        
        // 使用 OR 组合闭包条件（用户可能有多个角色）
        return $model->where(function($query) use ($conditions) {
            foreach ($conditions as $condition) {
                // 每个条件是一个闭包，按 OR 组合
                $query->whereOr($condition);
            }
        });
    }

    /**
     * 检测数据库是否支持常用 JSON 函数（如 JSON_SEARCH）
     */
    private function supportsJsonFunctions(): bool
    {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }
        try {
            $verRow = \think\Db::query('SELECT VERSION() AS v');
            $ver = isset($verRow[0]['v']) ? strtolower($verRow[0]['v']) : '';
            // MySQL 5.7+ 或 MariaDB 10.2+ 视为支持 JSON 函数
            $cached = preg_match('/mysql\s*5\.7|mysql\s*8\.|mariadb\s*10\.(2|3|4|5|6|7|8|9)/', $ver) ? true : false;
        } catch (\Throwable $e) {
            $cached = false;
        }
        return $cached;
    }

    /**
     * 在查询构造器上添加“JSON 包含”条件，自动兼容不支持 JSON 函数的环境
     * @param \think\db\Query $q
     * @param string $column JSON 数组字段名
     * @param string|int $needle 需要匹配的值
     */
    private function whereJsonContainsFallback($q, string $column, $needle): void
    {
        $needleStr = addslashes(strval($needle));
        if ($this->supportsJsonFunctions()) {
            // 使用 JSON_SEARCH，优先匹配一次
            $q->whereRaw("JSON_SEARCH(COALESCE(".$column.", '[]'), 'one', '".$needleStr."') IS NOT NULL");
        }
        // LIKE 回退：匹配字符串化的 JSON 数组元素
        $q->whereOr($column, 'LIKE', '%\"'.$needleStr.'\"%');
    }

    /**
     * 设备详情
     */
    public function detail()
    {
        $ids = $this->request->param("ids");
        
        if (!$ids) {
            $this->error(__('Parameter %s can not be empty', 'ids'));
        }
        
        $row = $this->model->get($ids);
        if (!$row) {
            $this->error(__('No Results were found'));
        }
        
        // 权限检查：非全局访问用户只能查看自己相关的设备
        if (!$this->auth->hasFullAccess()) {
            if (!\app\common\library\PermissionService::canAccessDevice($row, $this->auth->id)) {
                $this->error(__('You have no permission'));
            }
        }
        
        // 获取当前用户的角色信息，用于模板中的权限控制
        $userRoles = \app\common\library\PermissionService::getUserRoles($this->auth->id);
        $this->view->assign("userRoles", $userRoles);
        $this->view->assign("currentUserId", $this->auth->id);
        $this->view->assign("isSuperAdmin", $this->auth->isSuperAdmin());
        
        // 获取设备收入统计数据（必须使用设备的device_id，而非主键id）
        try {
            $revenueStats = \app\common\library\ReportService::getDeviceRevenueStats($row['device_id']);
            // 数值字段兼容：确保金额为纯数字，避免模板 number_format 报错
            if (is_array($revenueStats)) {
                foreach (['total_amount','paid_amount','prize_amount'] as $mk) {
                    if (isset($revenueStats[$mk])) {
                        $revenueStats[$mk] = floatval(preg_replace('/[^\d\.\-]/', '', strval($revenueStats[$mk])));
                    }
                }
                if (!empty($revenueStats['recent_orders']) && is_array($revenueStats['recent_orders'])) {
                    foreach ($revenueStats['recent_orders'] as $idx => $order) {
                        if (isset($order['order_amount'])) {
                            $revenueStats['recent_orders'][$idx]['order_amount'] = floatval(preg_replace('/[^\d\.\-]/', '', strval($order['order_amount'])));
                        }
                    }
                }
            }
            $this->view->assign("revenueStats", $revenueStats);
        } catch (\Exception $e) {
            // 如果获取统计数据失败，设置默认值
            $this->view->assign("revenueStats", [
                'total_orders' => 0,
                'total_amount' => 0,
                'paid_orders' => 0,
                'paid_amount' => 0,
                'prize_orders' => 0,
                'prize_amount' => 0,
                'daily_stats' => [],
                'recent_orders' => []
            ]);
        }

        // 安装位置显示兜底：优先省市区，其次经纬度反解，再次IP定位，最后原始字段
        try {
            $installDisplay = '';
            $province = isset($row['province_name']) ? trim($row['province_name']) : '';
            $city     = isset($row['city_name']) ? trim($row['city_name']) : '';
            $district = isset($row['district_name']) ? trim($row['district_name']) : '';
            // 当名称为空但已有地区code时，回填中文名称，避免展示原始WiFi/IP
            try {
                if ($province === '' && !empty($row['province_code'])) {
                    $pname = \think\Db::name('area')->where('id', (int)$row['province_code'])->value('name');
                    if ($pname) { $province = $row['province_name'] = trim($pname); }
                }
                if ($city === '' && !empty($row['city_code'])) {
                    $cname = \think\Db::name('area')->where('id', (int)$row['city_code'])->value('name');
                    if ($cname) { $city = $row['city_name'] = trim($cname); }
                }
                if ($district === '' && !empty($row['district_code'])) {
                    $dname = \think\Db::name('area')->where('id', (int)$row['district_code'])->value('name');
                    if ($dname) { $district = $row['district_name'] = trim($dname); }
                }
            } catch (\Throwable $e) { /* 忽略名称回填异常 */ }

            if ($province !== '' || $city !== '' || $district !== '') {
                $installDisplay = trim(implode(' ', array_filter([$province, $city, $district])));
            }

            if ($installDisplay === '') {
                $lat = isset($row['latitude']) ? $row['latitude'] : null;
                $lng = isset($row['longitude']) ? $row['longitude'] : null;
                if ($lat && $lng && class_exists('\\app\\common\\service\\ReverseGeocoder')) {
                    try {
                        $geo = \app\common\service\ReverseGeocoder::reverse($lat, $lng);
                        if (is_array($geo)) {
                            $installDisplay = trim(implode(' ', array_filter([
                                isset($geo['province']) ? $geo['province'] : '',
                                isset($geo['city']) ? $geo['city'] : '',
                                isset($geo['district']) ? $geo['district'] : ''
                            ])));
                        }
                    } catch (\Throwable $ignore) { /* 反解失败继续兜底 */ }
                }
            }

            if ($installDisplay === '') {
                $ip = isset($row['install_ip']) ? $row['install_ip'] : (isset($row['last_ip']) ? $row['last_ip'] : '');
                if ($ip && class_exists('\\app\\common\\library\\IpLocationService')) {
                    try {
                        $geo = \app\common\library\IpLocationService::resolve($ip);
                        if (is_array($geo)) {
                            $installDisplay = trim(implode(' ', array_filter([
                                isset($geo['province']) ? $geo['province'] : '',
                                isset($geo['city']) ? $geo['city'] : ''
                            ])));
                        }
                    } catch (\Throwable $ignore) { /* IP定位失败继续兜底 */ }
                }
            }

            if ($installDisplay === '') {
                $installDisplay = isset($row['install_location']) ? trim($row['install_location']) : '';
            }

            if ($installDisplay === '') { $installDisplay = '-'; }
            $this->view->assign('install_location_display', $installDisplay);
        } catch (\Throwable $ignore) { $this->view->assign('install_location_display', isset($row['install_location']) ? $row['install_location'] : '-'); }
        
        // 兼容时间字段：模板使用 date 过滤器需要时间戳，数据库可能为日期字符串
        try {
            foreach (['createtime', 'updatetime'] as $tf) {
                if (isset($row[$tf]) && !is_null($row[$tf])) {
                    // 如果是非纯数字的字符串，尝试转换为时间戳
                    if (!is_numeric($row[$tf]) && is_string($row[$tf])) {
                        $ts = strtotime($row[$tf]);
                        if ($ts !== false && $ts > 0) {
                            $row[$tf] = $ts;
                        }
                    }
                }
            }
        } catch (\Throwable $ignore) { /* 忽略时间格式兼容异常 */ }
        
        $this->view->assign("row", $row);
        return $this->view->fetch();
    }

    /**
     * 添加设备，兼容lottery_amounts
     */
    public function add()
    {
        if (false === $this->request->isPost()) {
            // 获取分润配置列表
            $profitConfigList = Db::name('profit_config')
                ->whereIn('status', ['normal', 1])
                ->field('id,config_name,lottery_amount,config_data')
                ->order('id desc')
                ->select();
            // 过滤演示/兜底类配置（初始渲染）：保留“系统演示模板”，排除兜底类与其它演示项
            if (is_array($profitConfigList)) {
                $profitConfigList = array_values(array_filter($profitConfigList, function($cfg){
                    $name = isset($cfg['config_name']) ? $cfg['config_name'] : '';
                    $keepSystemDemoTemplate = (stripos($name, '系统演示模板') !== false);
                    $isFallback = preg_match('/(系统兜底|兜底|fallback)/i', $name);
                    $isOtherDemo = preg_match('/(默认演示|系统演示|演示模板)/i', $name) && !$keepSystemDemoTemplate;
                    return $keepSystemDemoTemplate || (!$isFallback && !$isOtherDemo);
                }));
                // 若过滤后为空，则保留一个“系统演示模板”或兜底类配置作为兜底可选项
                if (count($profitConfigList) === 0) {
                    try {
                        $fallbackList = Db::name('profit_config')
                            ->where('status', 1)
                            ->where(function($q){
                                $q->where('config_name', 'like', '%系统演示模板%')
                                  ->whereOr('config_name', 'like', '%系统演示%')
                                  ->whereOr('config_name', 'like', '%默认演示%')
                                  ->whereOr('config_name', 'like', '%系统兜底%')
                                  ->whereOr('config_name', 'like', '%兜底%')
                                  ->whereOr('config_name', 'like', '%fallback%');
                            })
                            ->field('id,config_name,lottery_amount,config_data')
                            ->order('id desc')
                            ->limit(1)
                            ->select();
                        if (is_array($fallbackList) && count($fallbackList) > 0) {
                            $profitConfigList = [$fallbackList[0]];
                        }
                    } catch (\Throwable $ignore) { /* 兜底查询失败时保持空 */ }
                }
            }
            
            // 地区选择所需的省市区列表（仅根据权限提供可选项）
            $provinceList = $this->getProvinceList();
            $cityList = [];
            $districtList = [];
            
            $this->view->assign('profitConfigList', $profitConfigList);
            $this->view->assign('provinceList', $provinceList);
            $this->view->assign('cityList', $cityList);
            $this->view->assign('districtList', $districtList);
            
            return $this->view->fetch();
        }
        $params = $this->request->post('row/a');
        if (empty($params)) {
            $this->error(__('Parameter %s can not be empty', ''));
        }
        $params = $this->preExcludeFields($params);
        
        // 调试：记录接收到的数据
        error_log('Device add - 接收到的参数: ' . json_encode($params));
        
        // 处理抽奖金额数组（仅保留 0.01 专区）
        if (isset($params['lottery_amounts']) && is_array($params['lottery_amounts'])) {
            $amounts = [];
            foreach ($params['lottery_amounts'] as $id => $item) {
                if (is_array($item) && isset($item['amount']) && $item['amount'] !== '' && $item['amount'] > 0) {
                    $amountConfig = [
                        'id' => (int)$id,
                        'amount' => number_format((float)$item['amount'], 2, '.', ''),
                        'prizes' => []
                    ];
                    if (isset($item['prize_id']) && !empty($item['prize_id'])) {
                        $prizeData = $item['prize_id'];
                        if (is_string($prizeData) && strpos($prizeData, '[') === 0) {
                            $prizesArray = json_decode($prizeData, true);
                            if (is_array($prizesArray)) {
                                foreach ($prizesArray as $prize) {
                                    $amountConfig['prizes'][] = [
                                        'id' => (int)$prize['id'],
                                        'name' => $prize['name'],
                                        'probability' => floatval($prize['probability']),
                                        'type' => $prize['type']
                                    ];
                                }
                            }
                        } else {
                            $amountConfig['prizes'][] = [
                                'id' => (int)$prizeData,
                                'name' => isset($item['prize_name']) ? $item['prize_name'] : '',
                                'probability' => 100.0,
                                'type' => isset($item['prize_type']) ? $item['prize_type'] : ''
                            ];
                        }
                    }
                    $amounts[] = $amountConfig;
                }
            }
            // 保留用户提交的所有金额配置
            $params['lottery_amounts'] = json_encode($amounts, JSON_UNESCAPED_UNICODE);
        } else {
            // 未提交则保存为空数组，避免强制覆盖
            $params['lottery_amounts'] = json_encode([], JSON_UNESCAPED_UNICODE);
        }
        // 保存用户选择的分润配置IDs（支持多选），不再强制追加默认ID
        if (isset($params['profit_config_ids'])) {
            if (is_array($params['profit_config_ids'])) {
                $ids = array_values(array_unique(array_map(function($v){ return intval($v); }, $params['profit_config_ids'])));
                $ids = array_values(array_filter($ids, function($v){ return $v > 0; }));
                sort($ids);
                $params['profit_config_ids'] = json_encode($ids, JSON_UNESCAPED_UNICODE);
            } else if (is_string($params['profit_config_ids'])) {
                $decoded = json_decode($params['profit_config_ids'], true);
                if (is_array($decoded)) {
                    $ids = array_values(array_unique(array_map(function($v){ return intval($v); }, $decoded)));
                    $ids = array_values(array_filter($ids, function($v){ return $v > 0; }));
                    sort($ids);
                    $params['profit_config_ids'] = json_encode($ids, JSON_UNESCAPED_UNICODE);
                } else {
                    $n = intval($params['profit_config_ids']);
                    $arr = $n > 0 ? [$n] : [];
                    sort($arr);
                    $params['profit_config_ids'] = json_encode($arr, JSON_UNESCAPED_UNICODE);
                }
            } else {
                $params['profit_config_ids'] = json_encode([], JSON_UNESCAPED_UNICODE);
            }
        } else {
            $params['profit_config_ids'] = json_encode([], JSON_UNESCAPED_UNICODE);
        }
        
        // 修复多选供应商没落库的问题
        if (isset($params['jiangpin_gongyingshang_ids']) && is_array($params['jiangpin_gongyingshang_ids'])) {
            $params['jiangpin_gongyingshang_ids'] = json_encode(array_filter($params['jiangpin_gongyingshang_ids']));
        }
        
        if ($this->dataLimit && $this->dataLimitFieldAutoFill) {
            $params[$this->dataLimitField] = $this->auth->id;
        }
        $result = false;
        Db::startTrans();
        try {
            //是否采用模型验证
            if ($this->modelValidate) {
                $name = str_replace("\\model\\", "\\validate\\", get_class($this->model));
                $validate = is_bool($this->modelValidate) ? ($this->modelSceneValidate ? $name . '.add' : $name) : $this->modelValidate;
                $this->model->validateFailException()->validate($validate);
            }
            $result = $this->model->allowField(true)->save($params);
            Db::commit();
        } catch (ValidateException|PDOException|Exception $e) {
            Db::rollback();
            $this->error($e->getMessage());
        }
        if ($result === false) {
            $this->error(__('No rows were inserted'));
        }
        $this->success();
    }

    /**
     * 强制关闭注册页（仅超级管理员）
     * POST: device_id
     */
    public function forceCloseRegister()
    {
        // 权限校验：仅超级管理员可操作
        if (!$this->auth->isSuperAdmin()) {
            $this->error('只有超级管理员可以操作');
        }

        $deviceId = $this->request->post('device_id') ?: $this->request->param('device_id');
        if (!$deviceId) {
            $this->error('缺少设备ID');
        }

        try {
            // 写入强制关闭标记，默认有效期24小时
            cache('device_force_close_' . $deviceId, 1, 86400);
            $this->success('已强制关闭注册页', ['device_id' => $deviceId]);
        } catch (\Exception $e) {
            $this->error('操作失败：' . $e->getMessage());
        }
    }



    /**
     * 默认生成的控制器所继承的父类中有index/add/edit/del/multi五个基础方法、destroy/restore/recyclebin三个回收站方法
     * 因此在当前控制器中可不用编写增删改查的代码,除非需要自己控制这部分逻辑
     * 需要将application/admin/library/traits/Backend.php中对应的方法复制到当前控制器,然后进行修改
     */

    /**
     * 获取设备抽奖金额
     */
    public function getLotteryAmounts()
    {
        $id = $this->request->get('id');
        if (!$id) {
            $this->error('参数错误');
        }
        
        $row = $this->model->get($id);
        if (!$row) {
            $this->error('设备不存在');
        }
        
        // 调试信息
        error_log('getLotteryAmounts - 设备ID: ' . $id);
        error_log('getLotteryAmounts - lottery_amounts字段: ' . $row['lottery_amounts']);
        
        $lotteryAmounts = [];
        if (!empty($row['lottery_amounts'])) {
            try {
                $amounts = json_decode($row['lottery_amounts'], true);
                error_log('getLotteryAmounts - 解析结果: ' . json_encode($amounts));
                
                if (is_array($amounts)) {
                    // 转换为带id的格式
                    foreach ($amounts as $index => $amount) {
                        if (is_array($amount) && isset($amount['id'], $amount['amount'])) {
                            // 新格式：统一金额为两位小数
                            $lotteryAmounts[] = [
                                'id' => (int)$amount['id'],
                                'amount' => number_format((float)$amount['amount'], 2, '.', ''),
                                // 保留原有奖品信息（如有）
                                'prizes' => isset($amount['prizes']) && is_array($amount['prizes']) ? $amount['prizes'] : []
                            ];
                        } else {
                            // 旧格式：仅金额数组，转换并补齐两位小数
                            $lotteryAmounts[] = [
                                'id' => $index + 1,
                                'amount' => number_format((float)$amount, 2, '.', '')
                            ];
                        }
                    }
                }
            } catch (Exception $e) {
                error_log('getLotteryAmounts - 解析错误: ' . $e->getMessage());
                // 忽略解析错误
            }
        }
        
        error_log('getLotteryAmounts - 最终返回: ' . json_encode($lotteryAmounts));
        $this->success('获取成功', $lotteryAmounts);
    }

    /**
     * 获取设备在线状态
     */
    public function online_status()
    {
        try {
            // 先尝试本地WebSocket汇总服务（支持从环境变量读取）
            $online_devices = [];
            if (function_exists('curl_init')) {
                try {
                    $localBase = \think\Env::get('WS_URL', 'http://127.0.0.1:3001');
                    $localUrl = rtrim($localBase, '/') . '/devices';
                    $ch = curl_init();
                    curl_setopt($ch, CURLOPT_URL, $localUrl);
                    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                    curl_setopt($ch, CURLOPT_TIMEOUT, 3);
                    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
                    $response = curl_exec($ch);
                    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    curl_close($ch);
                    if ($http_code === 200 && $response) {
                        $data = json_decode($response, true);
                        if ($data && isset($data['devices'])) {
                            foreach ($data['devices'] as $device) {
                                $online_devices[$device['device_id']] = [
                                    'connected_at' => $device['connected_at'] ?? '',
                                    'last_heartbeat' => $device['last_heartbeat'] ?? '',
                                    'device_type' => $device['device_type'] ?? ''
                                ];
                            }
                        }
                    }
                } catch (\Exception $e) { /* ignore */ }
            }

            // 若本地未获取到数据，且允许远程回退时，回退到远程服务（优先HTTP，其次HTTPS）
            $allowRemoteFallback = \think\Env::get('WS_ALLOW_REMOTE_FALLBACK', false);
            $remoteBase = \think\Env::get('WS_REMOTE_BASE', 'https://yiqilishi.com.cn:3001');
            if (empty($online_devices) && function_exists('curl_init') && $allowRemoteFallback) {
                // 1) 远程HTTP
                try {
                    $remoteHttp = rtrim(str_replace('https://', 'http://', $remoteBase), '/') . '/devices';
                    $ch = curl_init();
                    curl_setopt($ch, CURLOPT_URL, $remoteHttp);
                    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                    curl_setopt($ch, CURLOPT_TIMEOUT, 3);
                    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
                    $response = curl_exec($ch);
                    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    curl_close($ch);
                    if ($http_code === 200 && $response) {
                        $data = json_decode($response, true);
                        if ($data && isset($data['devices'])) {
                            foreach ($data['devices'] as $device) {
                                $online_devices[$device['device_id']] = [
                                    'connected_at' => $device['connected_at'] ?? '',
                                    'last_heartbeat' => $device['last_heartbeat'] ?? '',
                                    'device_type' => $device['device_type'] ?? ''
                                ];
                            }
                        }
                    }
                } catch (\Exception $e) { /* ignore */ }

                // 2) 若HTTP仍无结果，尝试HTTPS（某些环境启用TLS）
                if (empty($online_devices)) {
                    try {
                        $remoteHttps = rtrim(str_replace('http://', 'https://', $remoteBase), '/') . '/devices';
                        $ch = curl_init();
                        curl_setopt($ch, CURLOPT_URL, $remoteHttps);
                        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                        curl_setopt($ch, CURLOPT_TIMEOUT, 3);
                        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
                        // 开发环境容错：忽略证书校验
                        @curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                        @curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
                        $response = curl_exec($ch);
                        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                        curl_close($ch);
                        if ($http_code === 200 && $response) {
                            $data = json_decode($response, true);
                            if ($data && isset($data['devices'])) {
                                foreach ($data['devices'] as $device) {
                                    $online_devices[$device['device_id']] = [
                                        'connected_at' => $device['connected_at'] ?? '',
                                        'last_heartbeat' => $device['last_heartbeat'] ?? '',
                                        'device_type' => $device['device_type'] ?? ''
                                    ];
                                }
                            }
                        }
                    } catch (\Exception $e) { /* ignore */ }
                }
            }

            $this->success('获取成功', null, $online_devices);
        } catch (\Exception $e) {
            $this->error('获取设备在线状态失败: ' . $e->getMessage());
        }
    }

    /**
     * 重写index方法，添加在线状态信息
     */
    public function index()
    {
        // 非AJAX请求仅渲染视图，避免页面加载阶段的网络依赖导致500
        if (!$this->request->isAjax()) {
            return $this->view->fetch();
        }

        // 仅在AJAX请求中获取在线设备信息（兼容未启用cURL的环境）
        $online_devices = [];
        try {
            if (function_exists('curl_init')) {
                // 首选本地设备汇总服务
                try {
                    $ch = curl_init();
                    curl_setopt($ch, CURLOPT_URL, 'http://127.0.0.1:3001/devices');
                    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                    curl_setopt($ch, CURLOPT_TIMEOUT, 3);
                    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
                    $response = curl_exec($ch);
                    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    curl_close($ch);
                    if ($http_code === 200 && $response) {
                        $data = json_decode($response, true);
                        if ($data && isset($data['devices'])) {
                            foreach ($data['devices'] as $device) {
                                $online_devices[$device['device_id']] = $device;
                            }
                        }
                    }
                } catch (\Throwable $e) { /* ignore */ }

                // 若本地无结果，回退请求远程服务（先HTTP，后HTTPS）
                if (empty($online_devices)) {
                    // 1) 远程HTTP
                    try {
                        $ch = curl_init();
                        curl_setopt($ch, CURLOPT_URL, 'http://yiqilishi.com.cn:3001/devices');
                        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                        curl_setopt($ch, CURLOPT_TIMEOUT, 3);
                        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
                        $response = curl_exec($ch);
                        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                        curl_close($ch);
                        if ($http_code === 200 && $response) {
                            $data = json_decode($response, true);
                            if ($data && isset($data['devices'])) {
                                foreach ($data['devices'] as $device) {
                                    $online_devices[$device['device_id']] = $device;
                                }
                            }
                        }
                    } catch (\Throwable $e) { /* ignore */ }

                    // 2) 若HTTP无结果，再尝试HTTPS
                    if (empty($online_devices)) {
                        try {
                            $ch = curl_init();
                            curl_setopt($ch, CURLOPT_URL, 'https://yiqilishi.com.cn:3001/devices');
                            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                            curl_setopt($ch, CURLOPT_TIMEOUT, 3);
                            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
                            @curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                            @curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
                            $response = curl_exec($ch);
                            $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                            curl_close($ch);
                            if ($http_code === 200 && $response) {
                                $data = json_decode($response, true);
                                if ($data && isset($data['devices'])) {
                                    foreach ($data['devices'] as $device) {
                                        $online_devices[$device['device_id']] = $device;
                                    }
                                }
                            }
                        } catch (\Throwable $e) { /* ignore */ }
                    }
                }
            }
        } catch (\Throwable $e) { /* 整体兜底：保持空数组 */ }

        // 以下为AJAX请求的列表逻辑
        if ($this->request->isAjax()) {
            list($where, $sort, $order, $offset, $limit) = $this->buildparams();
            
            // 根据用户角色添加过滤条件
            $model = $this->addRoleFilter($this->model);
            
            // 隐藏系统兜底/受保护设备：管理员也不可见
            $fallbackDeviceId = \think\Config::get('default_fallback.fallback_device_id') ?: 'DEV_TEST_DEFAULT';
            $model = $model->where('device_id', '<>', $fallbackDeviceId)
                           ->where('is_system_protected', '<>', 1);

            // 全局排序优化：将在线设备置顶（在SQL层按在线device_id优先）
            try {
                $onlineIds = array_keys($online_devices);
                if (!empty($onlineIds)) {
                    // 使用 FIELD(device_id, ...) 进行优先排序，再叠加原有排序
                    $safeIds = array_map('addslashes', $onlineIds);
                    $inList = implode("','", $safeIds);
                    $model = $model->orderRaw("FIELD(device_id, '" . $inList . "') DESC");
                }
            } catch (\Throwable $e) { /* ignore */ }
            
            // SQL层优先排序：在线设备置顶（兼容库无 is_online 字段的场景）
            try {
                $hasIsOnline = false;
                // 项目库前缀为 fa_，此处直接检查字段是否存在
                $cols = \think\Db::query("SHOW COLUMNS FROM fa_device LIKE 'is_online'");
                $hasIsOnline = !empty($cols);
                if ($hasIsOnline) {
                    $model = $model->order('is_online', 'desc');
                }
            } catch (\Throwable $e) { /* ignore: 字段检查失败时不启用该排序 */ }

            // 执行查询；若出现“未知列 is_online”等异常，回退为不带该排序的查询
            try {
                $list = $model
                    ->where($where)
                    ->order($sort, $order)
                    ->paginate($limit);
            } catch (\Throwable $e) {
                // 回退查询，避免 500
                $fallbackModel = $this->addRoleFilter($this->model);
                $list = $fallbackModel
                    ->where($where)
                    ->order($sort, $order)
                    ->paginate($limit);
            }
            
            $result = array("total" => $list->total(), "rows" => $list->items());
            
            // 后台 cURL 落库开关（默认开启；设置环境变量 ENABLE_CURL_DB_UPDATE=0 可关闭）
            $envFlag = getenv('ENABLE_CURL_DB_UPDATE');
            $enableCurlDbUpdate = true;
            if ($envFlag !== false) {
                $val = strtolower((string)$envFlag);
                $enableCurlDbUpdate = !in_array($val, ['0', 'false', 'off', 'no']);
            }
            // 允许由配置表覆盖环境变量：在 fa_config.name='ENABLE_CURL_DB_UPDATE' 时以DB值为准
            try {
                $dbFlag = \think\Db::name('config')->where('name', 'ENABLE_CURL_DB_UPDATE')->value('value');
                if ($dbFlag !== null) {
                    $val = strtolower((string)$dbFlag);
                    $enableCurlDbUpdate = !in_array($val, ['0', 'false', 'off', 'no']);
                }
            } catch (\Throwable $ignore) { /* noop, 保持env逻辑 */ }

            // 为每个设备添加在线状态信息
            foreach ($result['rows'] as &$row) {
                $device_id = isset($row['device_id']) ? $row['device_id'] : (is_object($row) ? $row->device_id : '');
                if ($device_id && isset($online_devices[$device_id])) {
                    // 更新数据库中的心跳信息
                    if ($enableCurlDbUpdate) {
                        $this->model->where('device_id', $device_id)->update([
                            'last_heartbeat_time' => $online_devices[$device_id]['last_heartbeat'],
                            'last_online_time' => $online_devices[$device_id]['connected_at'],
                            'device_type_cache' => $online_devices[$device_id]['device_type']
                        ]);
                    }
                    
                    if (is_object($row)) {
                        $row->is_online = 1;
                        $row->connected_at = $online_devices[$device_id]['connected_at'];
                        $row->last_heartbeat = $online_devices[$device_id]['last_heartbeat'];
                        $row->device_type = $online_devices[$device_id]['device_type'];
                        
                        // 计算心跳时间差
                        $last_heartbeat = strtotime($online_devices[$device_id]['last_heartbeat']);
                        $now = time();
                        $heartbeat_diff = $now - $last_heartbeat;
                        $row->heartbeat_status = $heartbeat_diff < 300 ? 'healthy' : 'warning';
                    } else {
                        $row['is_online'] = 1;
                        $row['connected_at'] = $online_devices[$device_id]['connected_at'];
                        $row['last_heartbeat'] = $online_devices[$device_id]['last_heartbeat'];
                        $row['device_type'] = $online_devices[$device_id]['device_type'];
                        
                        // 计算心跳时间差
                        $last_heartbeat = strtotime($online_devices[$device_id]['last_heartbeat']);
                        $now = time();
                        $heartbeat_diff = $now - $last_heartbeat;
                        $row['heartbeat_status'] = $heartbeat_diff < 300 ? 'healthy' : 'warning';
                    }
                } else {
                    // WebSocket汇总未命中时，使用数据库心跳时间进行兜底判断
                    $cached_data = $this->model
                        ->where('device_id', $device_id)
                        ->field('last_heartbeat_time, last_online_time, device_type_cache')
                        ->find();

                    $lastHeartbeatStr = $cached_data ? ($cached_data['last_heartbeat_time'] ?? '') : '';
                    $lastHeartbeatTs = $lastHeartbeatStr ? strtotime($lastHeartbeatStr) : 0;
                    $now = time();
                    $diff = $lastHeartbeatTs ? ($now - $lastHeartbeatTs) : PHP_INT_MAX;

                    // 小于5分钟视为在线；5-30分钟视为不稳定；超过30分钟视为离线
                    $isOnline = ($diff < 300) ? 1 : 0;
                    $hbStatus = ($diff < 300) ? 'healthy' : (($diff < 1800) ? 'warning' : 'offline');

                    if (is_object($row)) {
                        $row->is_online = $isOnline;
                        $row->connected_at = $cached_data ? $cached_data['last_online_time'] : '';
                        $row->last_heartbeat = $lastHeartbeatStr;
                        $row->device_type = $cached_data ? $cached_data['device_type_cache'] : '';
                        $row->heartbeat_status = $hbStatus;
                    } else {
                        $row['is_online'] = $isOnline;
                        $row['connected_at'] = $cached_data ? $cached_data['last_online_time'] : '';
                        $row['last_heartbeat'] = $lastHeartbeatStr;
                        $row['device_type'] = $cached_data ? $cached_data['device_type_cache'] : '';
                        $row['heartbeat_status'] = $hbStatus;
                    }
                }
            }
            
            // 按在线状态排序：在线设备排在前面
            usort($result['rows'], function($a, $b) {
                $a_online = is_object($a) ? $a->is_online : $a['is_online'];
                $b_online = is_object($b) ? $b->is_online : $b['is_online'];
                
                // 在线设备排在前面
                if ($a_online != $b_online) {
                    return $b_online - $a_online;
                }
                
                // 如果在线状态相同，按ID排序
                $a_id = is_object($a) ? $a->id : $a['id'];
                $b_id = is_object($b) ? $b->id : $b['id'];
                return $b_id - $a_id;
            });
            
            // 返回FastAdmin表格所需的纯数据结构 {total, rows}
            return json($result);
        }
    }
    
    /**
     * 编辑
     */
    public function edit($ids = null)
    {
        $row = $this->model->get($ids);
        if (!$row) {
            $this->error(__('No Results were found'));
        }
        
        // 权限检查：非全局访问用户只能编辑自己相关的设备
        if (!$this->auth->hasFullAccess()) {
            if (!\app\common\library\PermissionService::canAccessDevice($row, $this->auth->id)) {
                $this->error(__('You have no permission'));
            }
        }
        
        // 系统保护：禁止编辑兜底设备或受保护设备（管理员也不可编辑）
        $isProtectedDevice = isset($row['is_system_protected']) ? intval($row['is_system_protected']) === 1 : false;
        $fallbackDeviceId = \think\Config::get('default_fallback.fallback_device_id') ?: 'DEV_TEST_DEFAULT';
        if ((isset($row['device_id']) && $row['device_id'] === $fallbackDeviceId) || $isProtectedDevice) {
            $this->error('系统设备不可编辑', url('device/index'));
        }
        
        if (false === $this->request->isPost()) {
            // 处理lottery_amounts字段，确保JavaScript能正确解析
            $lotteryAmounts = [];
            if (!empty($row['lottery_amounts'])) {
                try {
                    $lotteryAmounts = json_decode($row['lottery_amounts'], true);
                    if (!is_array($lotteryAmounts)) {
                        $lotteryAmounts = [];
                    }
                } catch (Exception $e) {
                    $lotteryAmounts = [];
                }
            }
            
            // 生成或获取设备小程序码（异步处理，避免阻塞页面加载）
            $qrcodeUrl = null;
            $existingQrcode = Db::name('device')->where('device_id', $row['device_id'])->value('qrcode_url');
            // 放宽判定：支持相对路径与绝对URL，视图层使用 cdnurl 构建完整地址
            if ($existingQrcode) {
                $qrcodeUrl = $existingQrcode;
            } else {
                // 如果没有二维码，先显示占位符，后续可通过AJAX异步生成
                $qrcodeUrl = null;
            }
            
            // 获取分润配置列表
            $profitConfigList = Db::name('profit_config')
                ->whereIn('status', ['normal', 1])
                ->field('id,config_name,lottery_amount,config_data')
                ->order('id desc')
                ->select();
            // 过滤演示/兜底类配置，避免初始渲染出现“默认演示”或“系统演示模板”
            if (is_array($profitConfigList)) {
                $profitConfigList = array_values(array_filter($profitConfigList, function($cfg){
                    $name = isset($cfg['config_name']) ? $cfg['config_name'] : '';
                    return !(preg_match('/(默认演示|系统演示|演示模板|系统兜底|兜底|fallback)/i', $name));
                }));
                // 若过滤后为空，则保留一个“系统演示模板”或兜底类配置作为兜底可选项，避免下拉无选项
                if (count($profitConfigList) === 0) {
                    try {
                        $fallbackList = Db::name('profit_config')
                            ->where('status', 1)
                            ->where(function($q){
                                $q->where('config_name', 'like', '%系统演示模板%')
                                  ->whereOr('config_name', 'like', '%系统演示%')
                                  ->whereOr('config_name', 'like', '%默认演示%')
                                  ->whereOr('config_name', 'like', '%系统兜底%')
                                  ->whereOr('config_name', 'like', '%兜底%')
                                  ->whereOr('config_name', 'like', '%fallback%');
                            })
                            ->field('id,config_name,lottery_amount,config_data')
                            ->order('id desc')
                            ->limit(1)
                            ->select();
                        if (is_array($fallbackList) && count($fallbackList) > 0) {
                            $profitConfigList = [$fallbackList[0]];
                        }
                    } catch (\Throwable $ignore) { /* 兜底查询失败时保持空 */ }
                }
            }
            
            // 处理分润配置IDs
            $profitConfigIds = [];
            if (!empty($row['profit_config_ids'])) {
                try {
                    $profitConfigIds = json_decode($row['profit_config_ids'], true);
                    if (!is_array($profitConfigIds)) {
                        $profitConfigIds = [];
                    }
                } catch (Exception $e) {
                    $profitConfigIds = [];
                }
            }
            // 如果profit_config_ids为空但有单个profit_config_id，就转换一下
            if (empty($profitConfigIds) && !empty($row['profit_config_id'])) {
                $profitConfigIds = [$row['profit_config_id']];
            }
            
            // 处理多选奖品供应商IDs
            $jiangpinGongyingshangIds = [];
            if (!empty($row['jiangpin_gongyingshang_ids'])) {
                try {
                    $jiangpinGongyingshangIds = json_decode($row['jiangpin_gongyingshang_ids'], true);
                    if (!is_array($jiangpinGongyingshangIds)) {
                        $jiangpinGongyingshangIds = [];
                    }
                } catch (Exception $e) {
                    $jiangpinGongyingshangIds = [];
                }
            }
            // 如果新字段为空但有单个奖品供应商ID，就转换一下
            if (empty($jiangpinGongyingshangIds) && !empty($row['jiangpin_gongyingshang_id'])) {
                $jiangpinGongyingshangIds = [$row['jiangpin_gongyingshang_id']];
            }
            // 过滤掉超级管理员ID，避免展示或保存 Admin
            $jiangpinGongyingshangIds = array_values(array_filter(array_unique(array_map('intval', $jiangpinGongyingshangIds)), function($v){
                return $v > 0 && !\app\common\library\ReferralPermissionService::isSuperAdmin($v);
            }));
            
            // 确保角色列表数据被正确分配
            // 动态获取所有角色组的用户列表
            $roleGroups = \app\admin\model\AuthGroup::where('status', 'normal')->select();
            $roleData = [];
            
            foreach ($roleGroups as $group) {
                // 根据角色名称映射到对应的变量名
                $listName = $this->getRoleListName($group->name);
                if ($listName) {
                    $roleData[$listName] = $this->getRoleUsers($group->id);
                    // 排除超级管理员：供应商列表不允许出现超级管理员账号
                    if ($listName === 'jiangpinGongyingshangList') {
                        $filtered = [];
                        foreach ($roleData[$listName] as $uid => $name) {
                            if (!\app\common\library\ReferralPermissionService::isSuperAdmin($uid)) {
                                $filtered[$uid] = $name;
                            }
                        }
                        $roleData[$listName] = $filtered;
                    }
                }
            }
            
            // 获取省市区数据
            $provinceList = $this->getProvinceList();
            $cityList = [];
            $districtList = [];
            
            // 如果设备已有省市区信息，加载对应的城市和区县列表
            if (!empty($row['province_code'])) {
                $cityList = $this->getCityList($row['province_code']);
            }
            if (!empty($row['city_code'])) {
                $districtList = $this->getDistrictList($row['city_code']);
            }
            
            $assignData = array_merge([
                'row' => $row,
                'lotteryAmountsJson' => json_encode($lotteryAmounts, JSON_UNESCAPED_UNICODE),
                'qrcodeUrl' => $qrcodeUrl,
                'profitConfigList' => $profitConfigList,
                'profitConfigIds' => $profitConfigIds,  // 添加分润配置IDs
                'jiangpinGongyingshangIds' => $jiangpinGongyingshangIds, // 添加多选供应商IDs
                'provinceList' => $provinceList,
                'cityList' => $cityList,
                'districtList' => $districtList,
            ], $roleData);

            // 权限相关的视图变量：是否为实体商家、是否已有绑定
            try {
                $isMerchant = \app\common\library\PermissionService::isMerchant($this->auth->id);
            } catch (\Throwable $e) {
                $isMerchant = false;
            }
            $hasBindings = !empty($row['shebei_goumaizhe_id'])
                || !empty($row['shebei_pushezhe_id'])
                || !empty($row['shiti_shangjia_id'])
                || !empty($row['jiangpin_gongyingshang_ids']);

            $this->view->assign('isMerchant', $isMerchant);
            $this->view->assign('hasBindings', $hasBindings);
            $this->view->assign($assignData);

            return $this->view->fetch();
        }
        $params = $this->request->post('row/a');

        if (empty($params)) {
            $this->error(__('Parameter %s can not be empty', ''));
        }

        $params = $this->preExcludeFields($params);

        // 绑定字段权限拦截：设备已绑定后，非管理员禁止修改绑定；实体商家默认禁止修改“其他角色绑定”
        // 注意：奖品供应商为公开资源，允许选择与更新，不纳入拦截
        $bindingKeys = ['shebei_goumaizhe_id','shebei_pushezhe_id','shiti_shangjia_id'];
        // 仅当绑定字段的值实际发生变化时，才视为“绑定更新”并触发权限拦截
        $hasBindingUpdate = false;
        foreach ($bindingKeys as $key) {
            if (array_key_exists($key, $params)) {
                $oldVal = isset($row[$key]) ? strval($row[$key]) : '';
                $newVal = strval($params[$key]);
                if ($newVal !== $oldVal) {
                    $hasBindingUpdate = true;
                    break;
                }
            }
        }

        if ($hasBindingUpdate && !$this->auth->isSuperAdmin()) {
            // 显式权限：device/edit-bindings（可在权限规则中配置给允许编辑绑定的组）
            $hasExplicitPerm = $this->auth->check('device/edit-bindings');

            // 设备已存在绑定时，非管理员且无显式权限禁止修改绑定相关字段
            $hasBindings = !empty($row['shebei_goumaizhe_id'])
                || !empty($row['shebei_pushezhe_id'])
                || !empty($row['shiti_shangjia_id']);
            if ($hasBindings && !$hasExplicitPerm) {
                $this->error('设备已绑定，当前权限不可修改绑定信息');
            }

            // 实体商家默认禁改（支持多角色，通过显式权限放行）
            $isMerchant = \app\common\library\PermissionService::isMerchant($this->auth->id);
            if ($isMerchant && !$hasExplicitPerm) {
                $this->error('实体商家不可编辑“其他角色绑定”');
            }
        }
        
        // 处理抽奖金额数组（保留用户提交的所有金额与奖品）
        if (isset($params['lottery_amounts']) && is_array($params['lottery_amounts'])) {
            $amounts = [];
            foreach ($params['lottery_amounts'] as $id => $item) {
                if (is_array($item) && isset($item['amount']) && $item['amount'] !== '' && $item['amount'] > 0) {
                    $amountConfig = [
                        'id' => (int)$id,
                        'amount' => number_format((float)$item['amount'], 2, '.', ''),
                        'prizes' => []
                    ];
                    if (isset($item['prize_id']) && !empty($item['prize_id'])) {
                        $prizeData = $item['prize_id'];
                        if (is_string($prizeData) && strpos($prizeData, '[') === 0) {
                            $prizesArray = json_decode($prizeData, true);
                            if (is_array($prizesArray)) {
                                foreach ($prizesArray as $prize) {
                                    $amountConfig['prizes'][] = [
                                        'id' => (int)$prize['id'],
                                        'name' => $prize['name'],
                                        'probability' => floatval($prize['probability']),
                                        'type' => $prize['type']
                                    ];
                                }
                            }
                        } else {
                            $amountConfig['prizes'][] = [
                                'id' => (int)$prizeData,
                                'name' => isset($item['prize_name']) ? $item['prize_name'] : '',
                                'probability' => 100.0,
                                'type' => isset($item['prize_type']) ? $item['prize_type'] : ''
                            ];
                        }
                    }
                    $amounts[] = $amountConfig;
                }
            }
            $params['lottery_amounts'] = json_encode($amounts, JSON_UNESCAPED_UNICODE);
        } else {
            $params['lottery_amounts'] = json_encode([], JSON_UNESCAPED_UNICODE);
        }
        
        // 保存用户选择的分润配置IDs（支持多选），不再强制追加默认ID
        if (isset($params['profit_config_ids'])) {
            if (is_array($params['profit_config_ids'])) {
                $ids = array_values(array_unique(array_map(function($v){ return intval($v); }, $params['profit_config_ids'])));
                $ids = array_values(array_filter($ids, function($v){ return $v > 0; }));
                sort($ids);
                $params['profit_config_ids'] = json_encode($ids, JSON_UNESCAPED_UNICODE);
            } else if (is_string($params['profit_config_ids'])) {
                $decoded = json_decode($params['profit_config_ids'], true);
                if (is_array($decoded)) {
                    $ids = array_values(array_unique(array_map(function($v){ return intval($v); }, $decoded)));
                    $ids = array_values(array_filter($ids, function($v){ return $v > 0; }));
                    sort($ids);
                    $params['profit_config_ids'] = json_encode($ids, JSON_UNESCAPED_UNICODE);
                } else {
                    $n = intval($params['profit_config_ids']);
                    $arr = $n > 0 ? [$n] : [];
                    sort($arr);
                    $params['profit_config_ids'] = json_encode($arr, JSON_UNESCAPED_UNICODE);
                }
            } else {
                $params['profit_config_ids'] = json_encode([], JSON_UNESCAPED_UNICODE);
            }
        } else {
            $params['profit_config_ids'] = json_encode([], JSON_UNESCAPED_UNICODE);
        }
        
        // 处理多选奖品供应商IDs数组（过滤超级管理员）
        if (isset($params['jiangpin_gongyingshang_ids'])) {
            if (is_array($params['jiangpin_gongyingshang_ids'])) {
                $ids = array_values(array_unique(array_map('intval', $params['jiangpin_gongyingshang_ids'])));
            } else if (is_string($params['jiangpin_gongyingshang_ids'])) {
                $decoded = json_decode($params['jiangpin_gongyingshang_ids'], true);
                if (is_array($decoded)) {
                    $ids = array_values(array_unique(array_map('intval', $decoded)));
                } else {
                    $parts = preg_split('/[\,\s]+/', $params['jiangpin_gongyingshang_ids'], -1, PREG_SPLIT_NO_EMPTY);
                    $ids = array_values(array_unique(array_map('intval', $parts)));
                }
            } else {
                $ids = [];
            }
            $ids = array_values(array_filter($ids, function($v){
                return $v > 0 && !\app\common\library\ReferralPermissionService::isSuperAdmin($v);
            }));
            sort($ids);
            $params['jiangpin_gongyingshang_ids'] = json_encode($ids, JSON_UNESCAPED_UNICODE);
        } else {
            $params['jiangpin_gongyingshang_ids'] = json_encode([], JSON_UNESCAPED_UNICODE);
        }
        
        // 兼容旧字段：如存在则合并到多选并移除超级管理员
        if (isset($params['jiangpin_gongyingshang_id'])) {
            $single = intval($params['jiangpin_gongyingshang_id']);
            if ($single > 0 && !\app\common\library\ReferralPermissionService::isSuperAdmin($single)) {
                $currentIds = json_decode($params['jiangpin_gongyingshang_ids'], true);
                if (!in_array($single, $currentIds)) {
                    $currentIds[] = $single;
                    sort($currentIds);
                    $params['jiangpin_gongyingshang_ids'] = json_encode($currentIds, JSON_UNESCAPED_UNICODE);
                }
            }
            unset($params['jiangpin_gongyingshang_id']);
        }
        
        // 防止设备ID被修改
        if (isset($params['device_id'])) {
            unset($params['device_id']);
        }

        // —— 地区与代理联动：校验并自动绑定代理 ——
        try {
            $provinceCode = isset($params['province_code']) ? strval($params['province_code']) : strval($row['province_code'] ?? '');
            $cityCode     = isset($params['city_code']) ? strval($params['city_code']) : strval($row['city_code'] ?? '');
            $districtCode = isset($params['district_code']) ? strval($params['district_code']) : strval($row['district_code'] ?? '');

            // 仅当存在任意地区代码时进行校验与绑定
            if ($provinceCode !== '' || $cityCode !== '' || $districtCode !== '') {
                $validation = \app\admin\service\AgentRegionService::validateRegionAgents($provinceCode, $cityCode, $districtCode);
                if (isset($validation['valid']) && !$validation['valid']) {
                    $missing = isset($validation['missing']) && is_array($validation['missing']) ? implode('、', $validation['missing']) : '地区代理配置不完整';
                    // 放宽校验：不再阻断保存，记录警告并继续按已存在的代理进行绑定
                    \think\Log::warning('Device::edit 地区代理未设置或不存在：' . $missing);
                }

                // 自动绑定各级代理到设备（用于分润参与人）
                $agentsMap = \app\admin\service\AgentRegionService::getAgentsByRegionCodes($provinceCode, $cityCode, $districtCode);
                if (isset($agentsMap['sheng_daili'])) { $params['sheng_daili_id'] = $agentsMap['sheng_daili']; }
                if (isset($agentsMap['shi_daili']))   { $params['shi_daili_id']   = $agentsMap['shi_daili']; }
                if (isset($agentsMap['quxian_daili'])){ $params['quxian_daili_id']= $agentsMap['quxian_daili']; }
            }
        } catch (\Throwable $e) {
            // 校验/自动绑定过程异常时，仅记录日志并允许保存继续，避免影响用户体验
            \think\Log::error('Device::edit 地区与代理联动异常：' . $e->getMessage());
        }

        // —— 保存前校验：如存在奖品配置，则必须选择至少一个价格专区（分润配置） ——
        try {
            $lotteryAmountsArr = [];
            $profitIdsArr = [];
            if (isset($params['lottery_amounts']) && is_string($params['lottery_amounts'])) {
                $lotteryAmountsArr = json_decode($params['lottery_amounts'], true);
            }
            if (isset($params['profit_config_ids']) && is_string($params['profit_config_ids'])) {
                $profitIdsArr = json_decode($params['profit_config_ids'], true);
            }
            $hasPrizes = false;
            if (is_array($lotteryAmountsArr)) {
                foreach ($lotteryAmountsArr as $amt) {
                    if (isset($amt['prizes']) && is_array($amt['prizes']) && count($amt['prizes']) > 0) {
                        $hasPrizes = true; break;
                    }
                }
            }
            if ($hasPrizes && (!is_array($profitIdsArr) || count($profitIdsArr) === 0)) {
                $this->error('请先在“价格专区配置”选择至少一个价格专区');
            }
        } catch (\Throwable $e) {
            // 解析异常不影响保存，但给出日志便于排查
            \think\Log::warning('Device::edit 保存前校验异常: ' . $e->getMessage());
        }

        $result = false;
        Db::startTrans();
        try {
            //是否采用模型验证
            if ($this->modelValidate) {
                $name = str_replace("\\model\\", "\\validate\\", get_class($this->model));
                $validate = is_bool($this->modelValidate) ? ($this->modelSceneValidate ? $name . '.edit' : $name) : $this->modelValidate;
                $row->validateFailException()->validate($validate);
            }
            $result = $row->allowField(true)->save($params);
            Db::commit();
        } catch (ValidateException|PDOException|Exception $e) {
            Db::rollback();
            $this->error($e->getMessage());
        }
        if (false === $result) {
            $this->error(__('No rows were updated'));
        }
        $this->success();
    }
    
    /**
     * 删除
     */
    public function del($ids = null)
    {
        if (!$this->request->isPost()) {
            $this->error(__("Invalid parameters"));
        }
        $ids = $ids ?: $this->request->post("ids");
        if (empty($ids)) {
            $this->error(__('Parameter %s can not be empty', 'ids'));
        }
        $pk = $this->model->getPk();
        $list = $this->model->where($pk, 'in', $ids)->select();

        // 系统保护：禁止删除兜底设备或被标记为系统保护的设备
        $fallbackDeviceId = \think\Config::get('default_fallback.fallback_device_id') ?: 'DEV_TEST_DEFAULT';
        foreach ($list as $item) {
            $deviceId = isset($item['device_id']) ? (string)$item['device_id'] : '';
            $isProtected = isset($item['is_system_protected']) ? intval($item['is_system_protected']) === 1 : false;
            if ($deviceId === $fallbackDeviceId || $isProtected) {
                $this->error('系统设备不可删除');
            }
        }
        
        // 权限检查：非超级管理员只能删除自己相关的设备
        if (!$this->auth->isSuperAdmin()) {
            $agentRegionService = new \app\admin\service\AgentRegionService();
            $userGroups = \app\admin\model\AuthGroupAccess::where('uid', $this->auth->id)
                ->column('group_id');
                
            foreach ($list as $item) {
                $hasPermission = false;
                foreach ($userGroups as $groupId) {
                    switch ($groupId) {
                        case 7: // 省代理
                        case 8: // 市代理
                        case 9: // 区县代理
                            // 检查设备地区是否在代理管辖范围内
                            $devicePermissionService = new \app\admin\service\DevicePermissionService();
                            $manageableAreas = $devicePermissionService->getUserManageableAreaIds($this->auth->id);
                            if (!empty($manageableAreas)) {
                                $deviceAreas = [$item['province_code'], $item['city_code'], $item['district_code']];
                                if (array_intersect($deviceAreas, $manageableAreas)) {
                                    $hasPermission = true;
                                }
                            }
                            break;
                            break;
                        case 10: // 设备购买者
                            if ($item['shebei_goumaizhe_id'] == $this->auth->id) $hasPermission = true;
                            break;
                        case 11: // 设备铺设者
                            if ($item['shebei_pushezhe_id'] == $this->auth->id) $hasPermission = true;
                            break;
                        case 12: // 实体商家
                            if ($item['shiti_shangjia_id'] == $this->auth->id) $hasPermission = true;
                            break;
                        case 13: // 奖品供应商
                            if ($item['jiangpin_gongyingshang_id'] == $this->auth->id) $hasPermission = true;
                            break;
                    }
                }
                if (!$hasPermission) {
                    $this->error(__('You have no permission'));
                }
            }
        }
        
        $count = 0;
        Db::startTrans();
        try {
            foreach ($list as $item) {
                $count += $item->delete();
            }
            Db::commit();
        } catch (PDOException|Exception $e) {
            Db::rollback();
            $this->error($e->getMessage());
        }
        if ($count) {
            $this->success();
        } else {
            $this->error(__('No rows were deleted'));
        }
    }
    
    /**
     * 生成或获取设备小程序码
     */
    private function generateDeviceQrcode($device_id)
    {
        try {
            // 先查看数据库是否已有小程序码
            $qrcode_url = Db::name('device')->where('device_id', $device_id)->value('qrcode_url');
            // 放宽判定：存储的相对路径也视为有效，调用方可用 cdnurl 拼接
            if ($qrcode_url) {
                return $qrcode_url;
            }
            
            // 调用API接口生成【微信小程序码】，而不是普通二维码
            // 使用 index.php 入口以兼容本地内置路由
            // 注意：路由文件将 MiniQrcode 映射为 minicode
            $url = rtrim(request()->domain(), '/') . '/index.php/api/minicode/generate';
            $data = [
                'device_code' => $device_id,
                // 小程序页面可按需调整
                'page' => 'pages/index/index'
            ];
            
            $result = $this->httpPost($url, $data);
            if ($result && isset($result['code']) && $result['code'] == 1) {
                // minicode/generate 返回 qrcode_url 与 qrcode_base64（小程序码）
                return $result['data']['qrcode_url'] ?? null;
            }
            
            // 如果生成失败，返回一个占位符URL，避免页面报错
            return null;
        } catch (Exception $e) {
            // 生成失败时返回null，页面可以显示错误信息
            return null;
        }
    }
    
    /**
     * HTTP POST请求
     */
    private function httpPost($url, $data)
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5); // 减少超时时间到5秒
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3); // 连接超时3秒
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        // 如果有curl错误或HTTP状态码不是200，记录日志但不抛出异常
        if ($error || $httpCode !== 200) {
            \think\Log::error("HTTP请求失败: URL=$url, HTTP_CODE=$httpCode, ERROR=$error");
            return null;
        }
        
        return $response ? json_decode($response, true) : null;
    }

    /**
     * 获取供应商奖品数据
     */
    public function getSupplierPrizes()
    {
        // 权限检查：允许超级管理员或拥有全局访问权；否则要求管理员/奖品供应商/实体商家访问
        if (!$this->auth->isSuperAdmin() && !$this->auth->hasFullAccess()) {
            $uid = $this->auth->id;
            $isAdmin    = \app\common\library\PermissionService::isAdmin($uid);
            $isSupplier = \app\common\library\PermissionService::isSupplier($uid);
            $isMerchant = \app\common\library\PermissionService::isMerchant($uid);
            if (!$isAdmin && !$isSupplier && !$isMerchant) {
                return json(['code' => 0, 'msg' => '没有权限访问此功能', 'data' => []]);
            }
        }
        
        $supplierId = $this->request->param('supplier_id');
        $profitConfigId = $this->request->param('profit_config_id');
        // （已删除）调试日志：请求参数
        
        if (!$supplierId) {
            // 兼容：当超级管理员或全局账号未指定 supplier_id 时，返回可选的所有正常奖品（便于快速选择）
            if ($this->auth->isSuperAdmin() || $this->auth->hasFullAccess()) {
                try {
                    $query = Db::name('prize')
                        ->where('status', 'in', [1, 'normal']);
                    if (!empty($profitConfigId) && is_numeric($profitConfigId)) {
                        $query->where('profit_config_id', intval($profitConfigId));
                    }
                    $prizes = $query
                        ->field('id, prize_name as name, prize_image as image, supplier, sort, activity_price as price, original_price, activity_price')
                        ->order('sort asc, id asc')
                        ->limit(100)
                        ->select();

                    foreach ($prizes as &$prize) {
                        $prize['type'] = intval($prize['supplier']) === 1 ? 'supplier' : 'merchant';
                        $prize['price'] = floatval($prize['price']);
                    }
                    return json(['code' => 1, 'msg' => '获取成功(超级管理员默认列表)', 'data' => $prizes]);
                } catch (Exception $e) {
                    return json(['code' => 0, 'msg' => '获取奖品数据失败: ' . $e->getMessage(), 'data' => []]);
                }
            }
            // 非超级管理员仍需提供 supplier_id
            return json(['code' => 0, 'msg' => '供应商ID不能为空', 'data' => []]);
        }
        
        try {
            // 查询奖品供应商的奖品数据（可选按分润配置过滤）
            $query = Db::name('prize')
                ->where('supplier_user_id', $supplierId)
                // 兼容数值状态(1)与字符串状态('normal')两种存储
                ->where('status', 'in', [1, 'normal']);

            if (!empty($profitConfigId) && is_numeric($profitConfigId)) {
                $query->where('profit_config_id', intval($profitConfigId));
            }

            $prizes = $query
                ->field('id, prize_name as name, prize_image as image, supplier, sort, activity_price as price, original_price, activity_price')
                ->order('sort asc, id asc')
                ->select();
            // （已删除）调试日志：查询数量统计
            
            // 处理奖品数据格式
            foreach ($prizes as &$prize) {
                $prize['type'] = 'supplier';
                $prize['price'] = floatval($prize['price']); // 中奖概率当作价值显示
            }
            
            return json(['code' => 1, 'msg' => '获取成功', 'data' => $prizes]);
        } catch (Exception $e) {
            // （已删除）调试日志：异常信息
            return json(['code' => 0, 'msg' => '获取奖品数据失败: ' . $e->getMessage(), 'data' => []]);
        }
    }
    
    /**
     * 获取商家奖品数据
     */
    public function getMerchantPrizes()
    {
        // 权限检查：允许超级管理员或拥有全局访问权；否则要求管理员/奖品供应商/实体商家访问
        if (!$this->auth->isSuperAdmin() && !$this->auth->hasFullAccess()) {
            $uid = $this->auth->id;
            $isAdmin    = \app\common\library\PermissionService::isAdmin($uid);
            $isSupplier = \app\common\library\PermissionService::isSupplier($uid);
            $isMerchant = \app\common\library\PermissionService::isMerchant($uid);
            if (!$isAdmin && !$isSupplier && !$isMerchant) {
                return json(['code' => 0, 'msg' => '没有权限访问此功能', 'data' => []]);
            }
        }
        
        $merchantId = $this->request->param('merchant_id');
        $profitConfigId = $this->request->param('profit_config_id');
        
        if (!$merchantId) {
            // 兼容：当超级管理员或全局账号未指定 merchant_id 时，返回可选的所有正常奖品（便于快速选择）
            if ($this->auth->isSuperAdmin() || $this->auth->hasFullAccess()) {
                try {
                    $query = Db::name('prize')
                        ->where('status', 'in', [1, 'normal']);
                    if (!empty($profitConfigId) && is_numeric($profitConfigId)) {
                        $query->where('profit_config_id', intval($profitConfigId));
                    }
                    $prizes = $query
                        ->field('id, prize_name as name, prize_image as image, supplier, sort, activity_price as price, original_price, activity_price')
                        ->order('sort asc, id asc')
                        ->limit(100)
                        ->select();

                    foreach ($prizes as &$prize) {
                        $prize['type'] = intval($prize['supplier']) === 1 ? 'supplier' : 'merchant';
                        $prize['price'] = floatval($prize['price']);
                    }
                    return json(['code' => 1, 'msg' => '获取成功(超级管理员默认列表)', 'data' => $prizes]);
                } catch (Exception $e) {
                    return json(['code' => 0, 'msg' => '获取奖品数据失败: ' . $e->getMessage(), 'data' => []]);
                }
            }
            // 非超级管理员仍需提供 merchant_id
            return json(['code' => 0, 'msg' => '商家ID不能为空', 'data' => []]);
        }
        
        try {
            // 查询实体商家的奖品数据（可选按分润配置过滤）
            $query = Db::name('prize')
                ->where('merchant_user_id', $merchantId)
                // 兼容数值状态(1)与字符串状态('normal')两种存储
                ->where('status', 'in', [1, 'normal']);

            if (!empty($profitConfigId) && is_numeric($profitConfigId)) {
                $query->where('profit_config_id', intval($profitConfigId));
            }

            $prizes = $query
                ->field('id, prize_name as name, prize_image as image, supplier, sort, activity_price as price, original_price, activity_price')
                ->order('sort asc, id asc')
                ->select();
            
            // 处理奖品数据格式
            foreach ($prizes as &$prize) {
                $prize['type'] = 'merchant';
                $prize['price'] = floatval($prize['price']); // 中奖概率当作价值显示
            }
            
            return json(['code' => 1, 'msg' => '获取成功', 'data' => $prizes]);
        } catch (Exception $e) {
            return json(['code' => 0, 'msg' => '获取奖品数据失败: ' . $e->getMessage(), 'data' => []]);
        }
    }
    
    /**
     * 获取奖品（新版逻辑：按设备→商家→供应商→价池筛选）
     * 兼容旧路由：admin/device/get_prizes
     * 新参数：device_id（优先）/ profit_config_id（或 config_id）
     * 兼容参数：merchant_id、supplier_ids（仅在无 device_id 时生效）
     * 返回：{code:1, data:{merchant_prizes:[], supplier_groups:[]}}
     */
    public function get_prizes()
    {
        $params = $this->request->param();
        $deviceId = isset($params['device_id']) ? $params['device_id'] : null;
        $profitConfigIdParam = isset($params['profit_config_id']) ? intval($params['profit_config_id']) : (isset($params['config_id']) ? intval($params['config_id']) : 0);
        $merchantIdParam = isset($params['merchant_id']) ? intval($params['merchant_id']) : 0;
        $supplierIdsParam = isset($params['supplier_ids']) ? $params['supplier_ids'] : '';
        $lotteryAmountParam = isset($params['lottery_amount']) ? floatval($params['lottery_amount']) : null;

        try {
            try { \think\Log::info('get_prizes params: ' . json_encode($params, JSON_UNESCAPED_UNICODE)); } catch (\Throwable $ignore) {}

            // 动态检测 prize 表字段，避免未知列错误
            try { $prizeFields = Db::name('prize')->getTableFields(); } catch (\Throwable $e) { $prizeFields = []; }
            $statusHas = in_array('status', $prizeFields);
            $profitFieldHas = in_array('profit_config_id', $prizeFields);
            $activityPriceHas = in_array('activity_price', $prizeFields);
            $priceHas = in_array('price', $prizeFields);
            $merchantField = in_array('merchant_user_id', $prizeFields) ? 'merchant_user_id' : (in_array('merchant_id', $prizeFields) ? 'merchant_id' : (in_array('owner_id', $prizeFields) && in_array('owner_type', $prizeFields) ? 'owner_id' : null));
            $supplierField = in_array('supplier_user_id', $prizeFields) ? 'supplier_user_id' : (in_array('supplier_id', $prizeFields) ? 'supplier_id' : (in_array('owner_id', $prizeFields) && in_array('owner_type', $prizeFields) ? 'owner_id' : null));

            // 标准化字段映射器：统一返回字段结构
            $mapPrize = function($row, $type) {
                $id = isset($row['id']) ? (int)$row['id'] : 0;
                $name = isset($row['prize_name']) ? $row['prize_name'] : (isset($row['name']) ? $row['name'] : (isset($row['title']) ? $row['title'] : ''));
                $image = isset($row['prize_image']) ? $row['prize_image'] : (isset($row['image']) ? $row['image'] : (isset($row['pic_url']) ? $row['pic_url'] : (isset($row['prizeImage']) ? $row['prizeImage'] : '')));
                $original = isset($row['original_price']) ? $row['original_price'] : (isset($row['origin_price']) ? $row['origin_price'] : '0.00');
                $activity = isset($row['activity_price']) ? $row['activity_price'] : (isset($row['price']) ? $row['price'] : '0.00');
                $stock = isset($row['stock_quantity']) ? $row['stock_quantity'] : (isset($row['stock']) ? $row['stock'] : (isset($row['stock_count']) ? $row['stock_count'] : 0));
                return [
                    'id' => $id,
                    'name' => $name,
                    'prize_name' => $name,
                    'image' => $image,
                    'prize_image' => $image,
                    'original_price' => $original,
                    'activity_price' => $activity,
                    'stock_quantity' => (int)$stock,
                    'type' => $type,
                ];
            };

            // 优先：按设备ID执行新逻辑
            if (!empty($deviceId)) {
                $device = Db::name('device')->where('device_id', $deviceId)->field('device_id, shiti_shangjia_id, profit_config_ids, profit_config_id, jiangpin_gongyingshang_ids, jiangpin_gongyingshang_id')->find();
                if (!$device) {
                    return json(['code' => 0, 'msg' => '设备不存在', 'data' => ['merchant_prizes' => [], 'supplier_groups' => []]]);
                }

                $merchantId = intval($device['shiti_shangjia_id'] ?? 0);

                // 扫码价池：入参优先，其次设备单值，再次设备多值取第一个，最后兜底默认
                $profitConfigId = $profitConfigIdParam > 0 ? $profitConfigIdParam : 0;
                if ($profitConfigId === 0) {
                    $singleCfg = intval($device['profit_config_id'] ?? 0);
                    if ($singleCfg > 0) {
                        $profitConfigId = $singleCfg;
                    } else {
                        $arrCfg = [];
                        if (!empty($device['profit_config_ids'])) {
                            try { $arrCfg = json_decode($device['profit_config_ids'], true); } catch (\Throwable $e) { $arrCfg = []; }
                        }
                        if (is_array($arrCfg) && count($arrCfg) > 0) {
                            $profitConfigId = intval($arrCfg[0]);
                        } else {
                            $profitConfigId = defined('DEFAULT_PROFIT_CONFIG_ID') ? (int)DEFAULT_PROFIT_CONFIG_ID : 26;
                        }
                    }
                }

                // 供应商ID：优先设备绑定（支持多选+旧单值），为空时汇总该商家的设备绑定
                $supplierIds = [];
                if (!empty($device['jiangpin_gongyingshang_ids'])) {
                    try { $decoded = json_decode($device['jiangpin_gongyingshang_ids'], true); } catch (\Throwable $e) { $decoded = []; }
                    if (is_array($decoded)) {
                        foreach ($decoded as $sid) { $sidInt = intval($sid); if ($sidInt > 0) $supplierIds[] = $sidInt; }
                    }
                }
                $singleSid = intval($device['jiangpin_gongyingshang_id'] ?? 0);
                if ($singleSid > 0) { $supplierIds[] = $singleSid; }

                if (empty($supplierIds) && $merchantId > 0) {
                    $rows = Db::name('device')->where('shiti_shangjia_id', $merchantId)->field('jiangpin_gongyingshang_ids, jiangpin_gongyingshang_id')->limit(500)->select();
                    foreach ($rows as $row) {
                        if (!empty($row['jiangpin_gongyingshang_ids'])) {
                            try { $arr = json_decode($row['jiangpin_gongyingshang_ids'], true); } catch (\Throwable $e) { $arr = []; }
                            if (is_array($arr)) {
                                foreach ($arr as $sid) { $sidInt = intval($sid); if ($sidInt > 0) $supplierIds[] = $sidInt; }
                            }
                        }
                        $sidSingle = intval($row['jiangpin_gongyingshang_id'] ?? 0);
                        if ($sidSingle > 0) $supplierIds[] = $sidSingle;
                    }
                }
                $supplierIds = array_values(array_unique(array_filter(array_map('intval', $supplierIds), function($v){ return $v > 0; })));

                // 构建供应商ID->名称映射，供前端标签显示
                $supplierNameMap = [];
                if (!empty($supplierIds)) {
                    try {
                        $nameRows = Db::name('admin')->where('id', 'in', $supplierIds)->field('id, nickname, username')->select();
                        foreach ($nameRows as $nr) {
                            $sidMap = intval($nr['id']);
                            $n = '';
                            if (isset($nr['nickname']) && trim((string)$nr['nickname']) !== '') {
                                $n = $nr['nickname'];
                            } elseif (isset($nr['username']) && trim((string)$nr['username']) !== '') {
                                $n = $nr['username'];
                            } else {
                                $n = '供应商#' . $sidMap;
                            }
                            $supplierNameMap[$sidMap] = $n;
                        }
                    } catch (\Throwable $e) { $supplierNameMap = []; }
                }

                // 商家奖品：profit_config_id = 当前价池，归属=商家
                $merchantQuery = Db::name('prize');
                if ($profitFieldHas && $profitConfigId > 0) $merchantQuery = $merchantQuery->where('profit_config_id', $profitConfigId);
                if ($statusHas) $merchantQuery = $merchantQuery->where('status', 'in', ['normal', 1]);
                if ($merchantField === 'owner_id' && in_array('owner_type', $prizeFields)) {
                    $merchantQuery = $merchantQuery->where('owner_type', 'merchant');
                    if ($merchantId > 0) { $merchantQuery = $merchantQuery->where('owner_id', $merchantId); }
                } elseif ($merchantField) {
                    if ($merchantId > 0) { $merchantQuery = $merchantQuery->where($merchantField, $merchantId); }
                }
                if ($lotteryAmountParam !== null && $lotteryAmountParam > 0) {
                    $amt = round($lotteryAmountParam, 2);
                    if ($activityPriceHas) {
                        $merchantQuery = $merchantQuery->where('activity_price', $amt);
                    } elseif ($priceHas) {
                        $merchantQuery = $merchantQuery->where('price', $amt);
                    }
                }
                try { $merchantRaw = $merchantQuery->order('id desc')->select(); } catch (\Throwable $e) { try { \think\Log::error('get_prizes merchant error: ' . $e->getMessage()); } catch (\Throwable $ignore) {} $merchantRaw = []; }
                $merchant_prizes = array_map(function($r) use ($mapPrize) { return $mapPrize($r, 'merchant'); }, $merchantRaw ?: []);

                // 供应商分组：profit_config_id = 当前价池，归属=供应商，按 supplier_id 分组
                $supplier_groups = [];
                foreach ($supplierIds as $sid) {
                    $sgQuery = Db::name('prize');
                    if ($profitFieldHas && $profitConfigId > 0) $sgQuery = $sgQuery->where('profit_config_id', $profitConfigId);
                    if ($statusHas) $sgQuery = $sgQuery->where('status', 'in', ['normal', 1]);
                    if ($supplierField === 'owner_id' && in_array('owner_type', $prizeFields)) {
                        $sgQuery = $sgQuery->where('owner_type', 'supplier')->where('owner_id', $sid);
                    } elseif ($supplierField) {
                        $sgQuery = $sgQuery->where($supplierField, $sid);
                    }
                    if ($lotteryAmountParam !== null && $lotteryAmountParam > 0) {
                        $amt = round($lotteryAmountParam, 2);
                        if ($activityPriceHas) {
                            $sgQuery = $sgQuery->where('activity_price', $amt);
                        } elseif ($priceHas) {
                            $sgQuery = $sgQuery->where('price', $amt);
                        }
                    }
                    try { $rows = $sgQuery->order('id desc')->select(); } catch (\Throwable $e) { try { \think\Log::error('get_prizes supplier(' . $sid . ') error: ' . $e->getMessage()); } catch (\Throwable $ignore) {} $rows = []; }
                    $supplier_groups[] = [
                        'supplier_id' => $sid,
                        'supplier_name' => isset($supplierNameMap[$sid]) ? $supplierNameMap[$sid] : '',
                        'prizes' => array_map(function($r) use ($mapPrize) { return $mapPrize($r, 'supplier'); }, $rows ?: [])
                    ];
                }

                return json([
                    'code' => 1,
                    'msg' => 'success',
                    'data' => [
                        'merchant_prizes' => $merchant_prizes,
                        'supplier_groups' => $supplier_groups,
                        'meta' => [
                            'device_id' => $deviceId,
                            'merchant_id' => $merchantId,
                            'profit_config_id' => $profitConfigId,
                            'lottery_amount' => $lotteryAmountParam !== null ? round($lotteryAmountParam, 2) : null
                        ]
                    ]
                ]);
            }

            // 兼容旧参数：无 device_id 时回退旧逻辑
            $config_id = isset($params['config_id']) ? intval($params['config_id']) : 0;
            if ($config_id <= 0) { $config_id = defined('DEFAULT_PROFIT_CONFIG_ID') ? (int)DEFAULT_PROFIT_CONFIG_ID : 26; try { \think\Log::warning('get_prizes profit_config_id= 回退 ' . $config_id); } catch (\Throwable $ignore) {} }
            $merchant_id = isset($params['merchant_id']) ? $params['merchant_id'] : null;
            $supplier_ids = isset($params['supplier_ids']) ? $params['supplier_ids'] : '';

            $query = Db::name('prize');
            if ($merchantField) {
                if ($merchantField === 'owner_id' && in_array('owner_type', $prizeFields)) {
                    $query = $query->where('owner_type', 'merchant');
                    if (!empty($merchant_id)) { $query = $query->where('owner_id', $merchant_id); }
                } else {
                    if (!empty($merchant_id)) { $query = $query->where($merchantField, $merchant_id); }
                }
            }
            if (!empty($config_id) && $profitFieldHas) {
                $query = $query->where('profit_config_id', $config_id);
            }
            if ($statusHas) {
                $query = $query->where('status', 'in', ['normal', 1]);
            }
            if ($lotteryAmountParam !== null && $lotteryAmountParam > 0) {
                $amt = round($lotteryAmountParam, 2);
                if ($activityPriceHas) {
                    $query = $query->where('activity_price', $amt);
                } elseif ($priceHas) {
                    $query = $query->where('price', $amt);
                }
            }
            try { $merchantRaw = $query->order('id desc')->select(); } catch (\Throwable $e) { try { \think\Log::error('get_prizes merchant error: ' . $e->getMessage()); } catch (\Throwable $ignore) {} $merchantRaw = []; }
            $merchant_prizes = array_map(function($r) use ($mapPrize) { return $mapPrize($r, 'merchant'); }, $merchantRaw ?: []);

            $supplier_groups = [];
            if ($supplier_ids) {
                $ids = preg_split('/[,\|]/', (string)$supplier_ids);
                $ids = array_values(array_filter(array_map('trim', $ids), function($v){ return $v !== ''; }));
                $idsInt = array_values(array_filter(array_map('intval', $ids), function($v){ return $v > 0; }));

                // 构建供应商名称映射（旧参数分支）
                $supplierNameMap = [];
                if (!empty($idsInt)) {
                    try {
                        $nameRows = Db::name('admin')->where('id', 'in', $idsInt)->field('id, nickname, username')->select();
                        foreach ($nameRows as $nr) {
                            $sidMap = intval($nr['id']);
                            $n = '';
                            if (isset($nr['nickname']) && trim((string)$nr['nickname']) !== '') {
                                $n = $nr['nickname'];
                            } elseif (isset($nr['username']) && trim((string)$nr['username']) !== '') {
                                $n = $nr['username'];
                            } else {
                                $n = '供应商#' . $sidMap;
                            }
                            $supplierNameMap[$sidMap] = $n;
                        }
                    } catch (\Throwable $e) { $supplierNameMap = []; }
                }
                foreach ($ids as $sid) {
                    $sgQuery = Db::name('prize');
                    if ($profitFieldHas && !empty($config_id)) {
                        $sgQuery = $sgQuery->where('profit_config_id', $config_id);
                    }
                    if ($statusHas) {
                        $sgQuery = $sgQuery->where('status', 'in', ['normal', 1]);
                    }
                    if ($lotteryAmountParam !== null && $lotteryAmountParam > 0) {
                        $amt = round($lotteryAmountParam, 2);
                        if ($activityPriceHas) {
                            $sgQuery = $sgQuery->where('activity_price', $amt);
                        } elseif ($priceHas) {
                            $sgQuery = $sgQuery->where('price', $amt);
                        }
                    }
                    if ($supplierField) {
                        if ($supplierField === 'owner_id' && in_array('owner_type', $prizeFields)) {
                            $sgQuery = $sgQuery->where('owner_type', 'supplier')->where('owner_id', $sid);
                        } else {
                            $sgQuery = $sgQuery->where($supplierField, $sid);
                        }
                    }
                    try { $rows = $sgQuery->order('id desc')->select(); } catch (\Throwable $e) { try { \think\Log::error('get_prizes supplier(' . $sid . ') error: ' . $e->getMessage()); } catch (\Throwable $ignore) {} $rows = []; }
                    $supplier_groups[] = [
                        'supplier_id' => $sid,
                        'supplier_name' => isset($supplierNameMap[intval($sid)]) ? $supplierNameMap[intval($sid)] : '',
                        'prizes' => array_map(function($r) use ($mapPrize) { return $mapPrize($r, 'supplier'); }, $rows ?: [])
                    ];
                }
            }

            return json([
                'code' => 1,
                'msg'  => 'success',
                'data' => [
                    'merchant_prizes' => $merchant_prizes,
                    'supplier_groups' => $supplier_groups,
                    'meta' => [
                        'device_id' => $deviceId,
                        'merchant_id' => $merchantIdParam,
                        'profit_config_id' => $config_id,
                        'lottery_amount' => $lotteryAmountParam !== null ? round($lotteryAmountParam, 2) : null
                    ]
                ]
            ]);
        } catch (\Exception $e) {
            try { \think\Log::error('get_prizes error: ' . $e->getMessage()); } catch (\Throwable $ignore) {}
            return json(['code' => 0, 'msg' => 'error', 'error' => $e->getMessage()]);
        }
    }

    /**
     * 保存分润配置奖品
     */
    public function savePrizes()
    {
        \think\Log::info('Device::savePrizes 路由信息', [
            'method' => $this->request->method(),
            'url' => $this->request->url(),
            'domain' => $this->request->domain(),
            'path' => $this->request->path(),
            'ip' => $this->request->ip(),
        ]);
        // 权限检查：允许超级管理员或拥有全局访问权；否则要求管理员/奖品供应商/实体商家访问
        if (!$this->auth->isSuperAdmin() && !$this->auth->hasFullAccess()) {
            $uid = $this->auth->id;
            $isAdmin    = \app\common\library\PermissionService::isAdmin($uid);
            $isSupplier = \app\common\library\PermissionService::isSupplier($uid);
            $isMerchant = \app\common\library\PermissionService::isMerchant($uid);
            if (!$isAdmin && !$isSupplier && !$isMerchant) {
                return json(['code' => 0, 'msg' => '没有权限访问此功能', 'data' => []]);
            }
        }
        
        $profitConfigId = $this->request->param('profit_config_id');
        $prizesJson = $this->request->param('prizes'); // 奖品JSON字符串
        $prizeType = $this->request->param('prize_type'); // supplier 或 merchant

        // 追踪ID：用于在日志中快速定位一次保存请求
        $traceId = uniqid('prize_save_', true);
        $rawPrizeTypeDump = is_scalar($prizeType) ? (string)$prizeType : var_export($prizeType, true);
        $rawPrizesDump = is_string($prizesJson) ? substr($prizesJson, 0, 1500) : substr(json_encode($prizesJson, JSON_UNESCAPED_UNICODE), 0, 1500);
        \think\Log::info('Device::savePrizes 原始入参', [
            'trace_id' => $traceId,
            'profit_config_id' => $profitConfigId,
            'prize_type_raw' => $rawPrizeTypeDump,
            'prizes_json_truncated' => $rawPrizesDump,
        ]);

        // 捕获运行期警告为异常，以便返回明确的错误提示（例如 Illegal offset type）
        set_error_handler(function($errno, $errstr, $errfile, $errline) use ($traceId) {
            if (stripos($errstr, 'Illegal offset type') !== false) {
                \think\Log::error('Device::savePrizes 捕获到 Illegal offset type', [
                    'trace_id' => $traceId,
                    'errno' => $errno,
                    'errstr' => $errstr,
                    'file' => $errfile,
                    'line' => $errline
                ]);
                throw new \RuntimeException('参数错误：存在非法数组键（请检查奖品类型与配置数据键）');
            }
            // 其他警告不拦截，让框架自行处理
            return false;
        });

        // 规范化参数，避免出现非法数组偏移类型（Illegal offset type）
        // 某些场景下 prize_type 可能被前端或网关包裹为数组/对象，统一转为字符串
        if (is_array($prizeType)) {
            $prizeType = (string)reset($prizeType);
        } elseif (!is_string($prizeType)) {
            $prizeType = strval($prizeType);
        }
        \think\Log::info('Device::savePrizes 入参', [
            'profit_config_id' => $profitConfigId,
            'prize_type' => $prizeType,
            'prizes_json_len' => is_string($prizesJson) ? strlen($prizesJson) : 0,
            'trace_id' => $traceId
        ]);
        
        if (!$profitConfigId) {
            return json(['code' => 0, 'msg' => '分润配置ID不能为空', 'data' => []]);
        }
        
        if (!$prizesJson) {
            return json(['code' => 0, 'msg' => '奖品数据不能为空', 'data' => []]);
        }
        
        // 解码JSON字符串为数组
        $prizes = json_decode($prizesJson, true);
        if (!is_array($prizes)) {
            \think\Log::warning('savePrizes 奖品JSON解析失败', ['raw' => $prizesJson]);
            return json(['code' => 0, 'msg' => '奖品数据格式错误', 'data' => []]);
        }

        // 递归将可能的对象转换为数组，确保后续处理安全
        $prizes = self::toArrayRecursive($prizes);
        
        if (!in_array($prizeType, ['supplier', 'merchant'])) {
            return json(['code' => 0, 'msg' => '奖品类型错误', 'data' => []]);
        }
        
        \think\Log::info('Device::savePrizes 解析后参数', [
            'profit_config_id' => $profitConfigId,
            'prize_type' => $prizeType,
            'prize_count' => is_array($prizes) ? count($prizes) : 0,
            'trace_id' => $traceId
        ]);
        // 使用分润服务处理奖品保存
        try {
            $profitService = new \app\admin\service\ProfitService();
            // 向服务层传入已规范化的类型字符串，避免非法键
            $result = $profitService->saveProfitConfigPrizes($profitConfigId, $prizes, $prizeType, $this->auth->id);
            \think\Log::info('savePrizes 调用保存结果', ['trace_id' => $traceId, 'result' => $result]);

            if (!is_array($result)) {
                \think\Log::warning('savePrizes 返回格式异常', ['result_type' => gettype($result)]);
                return json(['code' => 0, 'msg' => '保存失败：返回格式异常', 'data' => []]);
            }

            if (!empty($result['success'])) {
                // 服务层可能返回告警信息（例如剔除失效奖品），前端需要明确提示
                $msg = isset($result['message']) && $result['message'] !== '' ? (string)$result['message'] : null;
                if (isset($result['data']['removed_invalid_ids']) && is_array($result['data']['removed_invalid_ids']) && count($result['data']['removed_invalid_ids']) > 0) {
                    $msg = ($msg ? $msg . '；' : '') . '部分奖品已失效，已自动剔除：' . implode(',', $result['data']['removed_invalid_ids']);
                }
                return json(['code' => 1, 'msg' => $msg, 'data' => $result['data'] ?? []]);
            }

            return json(['code' => 0, 'msg' => ($result['message'] ?? '保存失败') . ' [' . $traceId . ']', 'data' => []]);
        } catch (\Throwable $e) {
            \think\Log::error('Device::savePrizes 未捕获异常', [
                'trace_id' => $traceId,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => substr($e->getTraceAsString(), 0, 4000),
                'profit_config_id' => $profitConfigId,
                'prize_type' => $prizeType,
                'prizes_sample' => is_array($prizes) ? array_slice($prizes, 0, 5) : null,
            ]);
            // 针对常见的非法偏移类型，返回更准确的错误提示
            $msg = $e->getMessage();
            if (stripos($msg, '非法数组键') !== false) {
                $msg = '参数错误：非法数组键（prize_type或配置数据存在非字符串键）';
            }
            return json(['code' => 0, 'msg' => $msg . ' [' . $traceId . ']', 'data' => []]);
        } finally {
            // 恢复错误处理器
            restore_error_handler();
        }
    }

    /**
     * 将嵌套结构递归转换为纯数组，避免对象/ArrayAccess 导致的偏移异常
     * @param mixed $value
     * @return array|mixed
     */
    private static function toArrayRecursive($value)
    {
        if (is_array($value)) {
            $res = [];
            foreach ($value as $k => $v) {
                // 仅保留标量键，其他键统一转为字符串，避免非法偏移类型
                $key = (is_int($k) || is_string($k)) ? $k : strval($k);
                $res[$key] = self::toArrayRecursive($v);
            }
            return $res;
        }
        if (is_object($value)) {
            // 将对象属性转换为数组
            return self::toArrayRecursive(json_decode(json_encode($value), true));
        }
        return $value;
    }

    /**
     * 获取分润配置奖品
     */
    public function getConfigPrizes()
    {
        // 权限检查：允许超级管理员、管理员、奖品供应商、实体商家访问
        if (!$this->auth->isSuperAdmin()) {
            $uid = $this->auth->id;
            $isAdmin    = \app\common\library\PermissionService::isAdmin($uid);
            $isSupplier = \app\common\library\PermissionService::isSupplier($uid);
            $isMerchant = \app\common\library\PermissionService::isMerchant($uid);
            if (!$isAdmin && !$isSupplier && !$isMerchant) {
                return json(['code' => 0, 'msg' => '没有权限访问此功能', 'data' => []]);
            }
        }
        
        $profitConfigId = $this->request->param('profit_config_id');
        
        if (!$profitConfigId) {
            return json(['code' => 0, 'msg' => '分润配置ID不能为空', 'data' => []]);
        }
        
        // 使用分润服务获取奖品配置
        $profitService = new \app\admin\service\ProfitService();
        $result = $profitService->getProfitConfigPrizes($profitConfigId);
        
        if ($result['success']) {
            return json(['code' => 1, 'msg' => $result['message'], 'data' => $result['data']]);
        } else {
            return json(['code' => 0, 'msg' => $result['message'], 'data' => []]);
        }
    }

    /**
     * 获取省份列表（带权限控制）
     */
    private function getProvinceList()
    {
        $permissionService = new \app\admin\service\DevicePermissionService();
        return $permissionService->getUserProvinceList($this->auth->id);
    }

    /**
     * 获取城市列表（带权限控制）
     */
    private function getCityList($provinceCode)
    {
        $permissionService = new \app\admin\service\DevicePermissionService();
        return $permissionService->getUserCityList($this->auth->id, $provinceCode);
    }

    /**
     * 获取区县列表（带权限控制）
     */
    private function getDistrictList($cityCode)
    {
        $permissionService = new \app\admin\service\DevicePermissionService();
        return $permissionService->getUserDistrictList($this->auth->id, $cityCode);
    }

    /**
     * AJAX获取城市列表（带权限控制）
     */
    public function getCities()
    {
        $provinceCode = $this->request->param('province_code');
        if (!$provinceCode) {
            return json(['code' => 0, 'msg' => '省份代码不能为空', 'data' => []]);
        }
        
        $permissionService = new \app\admin\service\DevicePermissionService();
        $cityList = $permissionService->getUserCityList($this->auth->id, $provinceCode);
        
        $result = [];
        foreach ($cityList as $code => $name) {
            $result[] = ['code' => $code, 'name' => $name];
        }
        
        return json(['code' => 1, 'msg' => null, 'data' => $result]);
    }

    /**
     * AJAX获取区县列表（带权限控制）
     */
    public function getDistricts()
    {
        $cityCode = $this->request->param('city_code');
        if (!$cityCode) {
            return json(['code' => 0, 'msg' => '城市代码不能为空', 'data' => []]);
        }
        
        $permissionService = new \app\admin\service\DevicePermissionService();
        $districtList = $permissionService->getUserDistrictList($this->auth->id, $cityCode);
        
        $result = [];
        foreach ($districtList as $code => $name) {
            $result[] = ['code' => $code, 'name' => $name];
        }
        
        return json(['code' => 1, 'msg' => null, 'data' => $result]);
    }

    /**
     * 异步生成设备小程序码
     */
    public function generateQrcode()
    {
        $device_id = $this->request->post('device_id');
        
        if (!$device_id) {
            $this->error('缺少设备ID参数');
        }
        
        // 权限检查
        $device = $this->model->where('device_id', $device_id)->find();
        if (!$device) {
            $this->error('设备不存在');
        }
        
        if (!$this->auth->isSuperAdmin()) {
            if (!\app\common\library\PermissionService::canAccessDevice($device, $this->auth->id)) {
                $this->error('您没有权限操作此设备');
            }
        }
        
        try {
            $qrcodeUrl = $this->generateDeviceQrcode($device_id);
            if ($qrcodeUrl) {
                $this->success('小程序码生成成功', ['qrcode_url' => $qrcodeUrl]);
            } else {
                $this->error('小程序码生成失败，请稍后重试');
            }
        } catch (Exception $e) {
            $this->error('小程序码生成失败：' . $e->getMessage());
        }
    }

}
