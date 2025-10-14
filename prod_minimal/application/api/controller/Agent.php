<?php

namespace app\api\controller;

use app\common\controller\Api;
use app\common\library\UnifiedResponse;
use app\admin\service\UserAgentService;
use app\common\library\PermissionService;
use app\admin\model\Admin;
use app\admin\library\Auth;
use think\Db;
use think\Exception;

/**
 * 代理相关接口
 */
class Agent extends Api
{
    protected $noNeedLogin = ['setAgent', 'bindwechat', 'verifyOrder'];
    protected $noNeedRight = '*';

    /**
     * 设置用户为代理
     * 
     * @ApiMethod (POST)
     * @ApiParams (name="user_id", type="integer", required=true, description="用户ID")
     * @ApiParams (name="agent_name", type="string", required=false, description="代理名称")
     * @ApiParams (name="contact_person", type="string", required=false, description="联系人")
     * @ApiParams (name="contact_phone", type="string", required=false, description="联系电话")
     * @ApiParams (name="province_id", type="integer", required=false, description="省份ID")
     * @ApiParams (name="city_id", type="integer", required=false, description="城市ID")
     * @ApiParams (name="district_id", type="integer", required=false, description="区县ID")
     * @ApiParams (name="address", type="string", required=false, description="详细地址")
     * @ApiParams (name="remark", type="string", required=false, description="备注")
     */
    public function setAgent()
    {
        if (!$this->request->isPost()) {
            return UnifiedResponse::error('请求方法错误', null, 405);
        }

        $userId = $this->request->post('user_id/d', 0);
        $agentName = $this->request->post('agent_name', '');
        $contactPerson = $this->request->post('contact_person', '');
        $contactPhone = $this->request->post('contact_phone', '');
        $provinceId = $this->request->post('province_id/d', 0);
        $cityId = $this->request->post('city_id/d', 0);
        $districtId = $this->request->post('district_id/d', 0);
        $address = $this->request->post('address', '');
        $remark = $this->request->post('remark', '');
        
        // 新增必要字段
        $agentType = $this->request->post('agent_type', '');
        $provinceCode = $this->request->post('province_code', '');
        $provinceName = $this->request->post('province_name', '');
        $cityCode = $this->request->post('city_code', '');
        $cityName = $this->request->post('city_name', '');
        $districtCode = $this->request->post('district_code', '');
        $districtName = $this->request->post('district_name', '');
        $parentId = $this->request->post('parent_id/d', 0);
        $contactEmail = $this->request->post('contact_email', '');

        if ($userId <= 0) {
            return UnifiedResponse::error('用户ID不能为空', null, 400);
        }

        try {
            $userAgentService = new UserAgentService();
            
            $agentData = [
                'user_id' => $userId,
                'agent_name' => $agentName,
                'contact_person' => $contactPerson,
                'contact_phone' => $contactPhone,
                'province_id' => $provinceId,
                'city_id' => $cityId,
                'district_id' => $districtId,
                'address' => $address,
                'remark' => $remark,
                'agent_type' => $agentType,
                'province_code' => $provinceCode,
                'province_name' => $provinceName,
                'city_code' => $cityCode,
                'city_name' => $cityName,
                'district_code' => $districtCode,
                'district_name' => $districtName,
                'parent_id' => $parentId,
                'contact_email' => $contactEmail
            ];

            $result = $userAgentService->setUserAsAgent($userId, $agentData);
            
            if ($result) {
                return UnifiedResponse::success('设置代理成功', ['message' => '用户设置为代理成功']);
            } else {
                return UnifiedResponse::error('设置代理失败: 缺少必要的代理信息: agent_type');
            }
        } catch (Exception $e) {
            return UnifiedResponse::error('设置代理失败: ' . $e->getMessage());
        }
    }

    /**
     * 获取代理信息
     * 
     * @ApiMethod (GET)
     * @ApiParams (name="user_id", type="integer", required=true, description="用户ID")
     */
    public function getAgentInfo()
    {
        $userId = $this->request->get('user_id/d', 0);
        
        if ($userId <= 0) {
            return UnifiedResponse::error('用户ID不能为空', null, 400);
        }

        try {
            $agent = Db::name('agent')->where('user_id', $userId)->find();
            
            if ($agent) {
                return UnifiedResponse::success('获取代理信息成功', $agent);
            } else {
                return UnifiedResponse::error('该用户不是代理', null, 404);
            }
        } catch (Exception $e) {
            return UnifiedResponse::error('获取代理信息失败: ' . $e->getMessage());
        }
    }

    /**
     * 检查用户是否为代理
     * 
     * @ApiMethod (GET)
     * @ApiParams (name="user_id", type="integer", required=true, description="用户ID")
     */
    public function checkAgent()
    {
        $userId = $this->request->get('user_id/d', 0);
        
        if ($userId <= 0) {
            return UnifiedResponse::error('用户ID不能为空', null, 400);
        }

        try {
            $agent = Db::name('agent')->where('user_id', $userId)->find();
            
            return UnifiedResponse::success('检查完成', [
                'is_agent' => !empty($agent),
                'agent_info' => $agent ?: null
            ]);
        } catch (Exception $e) {
            return UnifiedResponse::error('检查失败: ' . $e->getMessage());
        }
    }

    /**
     * 通过 openid 获取后台角色信息（商家/供应商/管理员）
     * 
     * @ApiMethod (GET)
     * @ApiParams (name="openid", type="string", required=true, description="微信openid")
     */
    public function getRoleByOpenId()
    {
        $openid = $this->request->get('openid', '');
        if (empty($openid)) {
            $openid = $this->request->post('openid', '');
        }

        if (empty($openid)) {
            return UnifiedResponse::error('openid不能为空', null, 400);
        }

        try {
            $admin = Db::name('admin')->where('openid', $openid)->field('id,username,nickname,status')->find();
            if (!$admin) {
                // 兜底0：如果admin表未找到，但绑定表存在记录，则按绑定表识别管理员
                try {
                    $appid = config('wechat.miniprogram.appid');
                    $bindAdmin = Db::name('admin_wechat_binds')->where([
                        'appid'  => $appid,
                        'openid' => $openid,
                    ])->find();
                    if ($bindAdmin && !empty($bindAdmin['admin_id'])) {
                        $userId = (int)$bindAdmin['admin_id'];
                        $isSupplier = PermissionService::isSupplier($userId);
                        $isMerchant = PermissionService::isMerchant($userId);
                        // 绑定即视为管理员
                        $isAdmin = true;

                        return UnifiedResponse::success([
                            'user_id'     => $userId,
                            'is_supplier' => $isSupplier ? 1 : 0,
                            'is_merchant' => $isMerchant ? 1 : 0,
                            'is_admin'    => $isAdmin ? 1 : 0,
                        ], '获取角色信息成功');
                    }
                } catch (\Throwable $e) {
                    // 忽略异常，继续走原404
                }
                return UnifiedResponse::error('未找到绑定的后台用户', null, 404);
            }

            $userId = (int)$admin['id'];
            $isSupplier = PermissionService::isSupplier($userId);
            $isMerchant = PermissionService::isMerchant($userId);
            $isAdmin = PermissionService::isAdmin($userId);

            // 兜底1：存在 admin_wechat_binds 绑定则认定为管理员（与核销一致）
            try {
                $appid = config('wechat.miniprogram.appid');
                $bind = Db::name('admin_wechat_binds')->where([
                    'admin_id' => $userId,
                    'appid'    => $appid,
                    'openid'   => $openid,
                ])->find();
                if ($bind) {
                    $isAdmin = true;
                }
            } catch (\Throwable $e) {
                // 忽略表不存在或其他异常
            }

            // 兜底2：即使未配置管理员组，但只要后台账号与该 openid 绑定，也视为管理员
            // 目的：前端身份展示与后台绑定保持一致，避免“已可核销但仍显示普通用户”的困扰
            if (!$isAdmin && !empty($admin['openid']) && $admin['openid'] === $openid) {
                $isAdmin = true;
            }

            return UnifiedResponse::success([
                'user_id' => $userId,
                'is_supplier' => $isSupplier ? 1 : 0,
                'is_merchant' => $isMerchant ? 1 : 0,
                'is_admin' => $isAdmin ? 1 : 0
            ], '获取角色信息成功');
        } catch (Exception $e) {
            return UnifiedResponse::error('获取角色信息失败: ' . $e->getMessage());
        }
    }

    /**
     * 扫码核销接口
     * 
     * @ApiMethod (POST)
     * @ApiParams (name="verification_code", type="string", required=true, description="核销码")
     * @ApiParams (name="agent_id", type="integer", required=false, description="代理ID，用于权限验证")
     */
    public function verifyOrder()
    {
        $code   = $this->request->post('verification_code');
        $openid = $this->request->post('openid');
        $pin    = $this->request->post('pin');

        if (!$code) $this->error('缺少核销码');

        Db::startTrans();
        try {
            // ✅ 行级锁，防并发重复核销
            $order = Db::name('order')->where('verification_code', $code)->lock(true)->find();
            if (!$order) $this->error('订单不存在');

            // ✅ 状态校验
            if ($order['pay_status'] !== 'paid') {
                Db::rollback(); $this->error('未支付订单不可核销');
            }

            // ✅ 幂等：已核销直接返回成功态详情
            if (intval($order['verification_status']) === 1) {
                Db::rollback();
                return $this->success('已核销', $this->buildVerifyDetail($order));
            }

            // ✅ 权限：优先用后台登录态；否则用 openid → staff/admin 绑定兜底
            if (!$this->hasVerifyPermission($openid, $order)) {
                Db::rollback(); $this->error('无核销权限');
            }

            // （可选）PIN 二次确认
            if ($this->needPin()) {
                if (!$pin || !$this->checkPin($pin, $openid)) {
                    Db::rollback(); $this->error('PIN 校验失败');
                }
            }

            // ✅ 更新核销状态
            Db::name('order')->where('order_id', $order['order_id'])->update([
                'verification_status' => 1,
                'verification_time'   => time(),
                'updatetime'          => time(),
            ]);

            // ✅ 审计日志（存在才写）
            if ($this->tableExists('fa_order_status_log')) {
                Db::name('order_status_log')->insert([
                    'order_id'    => $order['order_id'],
                    'from_status' => $order['order_status'] ?? 'paid',
                    'to_status'   => 'verified',
                    'reason'      => 'verify',
                    'createtime'  => time(),
                ]);
            }

            Db::commit();
            $order = Db::name('order')->where('order_id', $order['order_id'])->find();
            return $this->success('核销成功', $this->buildVerifyDetail($order));

        } catch (\Throwable $e) {
            Db::rollback();
            $this->error('核销失败：' . $e->getMessage());
        }
    }

    /**
     * 查询核销记录
     * 
     * @ApiMethod (GET)
     * @ApiParams (name="agent_id", type="integer", required=false, description="代理ID")
     * @ApiParams (name="start_date", type="string", required=false, description="开始日期")
     * @ApiParams (name="end_date", type="string", required=false, description="结束日期")
     * @ApiParams (name="page", type="integer", required=false, description="页码")
     * @ApiParams (name="limit", type="integer", required=false, description="每页数量")
     */
    public function getVerificationRecords()
    {
        $agentId = $this->request->get('agent_id/d', 0);
        $startDate = $this->request->get('start_date', '');
        $endDate = $this->request->get('end_date', '');
        $page = $this->request->get('page/d', 1);
        $limit = $this->request->get('limit/d', 20);

        try {
            $where = ['o.verification_status' => 1]; // 只查询已核销的订单

            // 日期筛选
            if ($startDate) {
                $where['o.verification_time'] = ['>=', strtotime($startDate)];
            }
            if ($endDate) {
                $where['o.verification_time'] = ['<=', strtotime($endDate . ' 23:59:59')];
            }

            // 如果指定了代理ID，可以根据设备区域等进行筛选（需要根据实际业务逻辑调整）
            if ($agentId > 0) {
                // 这里可以添加代理权限相关的筛选条件
                // 例如：根据代理管辖的区域筛选设备
            }

            $offset = ($page - 1) * $limit;

            $records = Db::name('order')
                ->alias('o')
                ->join('prize p', 'o.prize_id = p.id', 'LEFT')
                ->join('device d', 'o.device_id = d.device_id', 'LEFT')
                ->field('o.order_id, o.verification_code, o.verification_time, o.order_amount, p.prize_name, d.install_location')
                ->where($where)
                ->order('o.verification_time DESC')
                ->limit($offset, $limit)
                ->select();

            $total = Db::name('order')
                ->alias('o')
                ->where($where)
                ->count();

            // 格式化数据
            $list = [];
            foreach ($records as $record) {
                $list[] = [
                    'order_id' => $record['order_id'],
                    'verification_code' => $record['verification_code'],
                    'verification_time' => date('Y-m-d H:i:s', $record['verification_time']),
                    'order_amount' => $record['order_amount'],
                    'prize_name' => $record['prize_name'],
                    'install_location' => $record['install_location']
                ];
            }

            return UnifiedResponse::success('查询成功', [
                'list' => $list,
                'total' => $total,
                'page' => $page,
                'limit' => $limit,
                'pages' => ceil($total / $limit)
            ]);

        } catch (Exception $e) {
            return UnifiedResponse::error('查询失败: ' . $e->getMessage());
        }
    }

    /**
     * 记录核销日志
     */
    private function logVerification($order, $agentId = 0, $operatorId = 0, $operatorName = 'system')
    {
        try {
            // 这里可以记录核销日志到专门的日志表
            // 或者使用系统日志记录核销操作
            \think\Log::info("订单核销成功", [
                'order_id' => $order['order_id'],
                'verification_code' => $order['verification_code'],
                'agent_id' => $agentId,
                'operator_id' => $operatorId,
                'operator_name' => $operatorName,
                'verification_time' => time()
            ]);

            // 写入审计日志：fa_order_status_log（如存在该表）
            try {
                $tables = Db::query("SHOW TABLES LIKE 'fa_order_status_log'");
                if (!empty($tables)) {
                    Db::name('order_status_log')->insert([
                        'order_id' => (int)$order['id'],
                        'old_order_status' => (int)$order['order_status'],
                        'new_order_status' => (int)$order['order_status'],
                        'old_pay_status' => $order['pay_status'],
                        'new_pay_status' => $order['pay_status'],
                        'reason' => 'verify',
                        'operator_id' => (int)$operatorId,
                        'operator_name' => $operatorName,
                        'operator_type' => 'api',
                        'extra_data' => json_encode(['verification_code' => $order['verification_code'], 'agent_id' => $agentId]),
                        'ip_address' => request()->ip() ?? '',
                        'user_agent' => request()->header('user-agent') ?? '',
                        'createtime' => time()
                    ]);
                }
            } catch (\Throwable $e) {
                // 审计日志失败不影响主流程
            }
        } catch (Exception $e) {
            // 日志记录失败不影响主流程
        }
    }

    /**
     * 绑定微信OpenID到管理员账户
     * 
     * @ApiMethod (POST)
     * @ApiParams (name="openid", type="string", required=true, description="微信OpenID")
     * @ApiParams (name="admin_id", type="integer", required=false, description="管理员ID（可选，用于直接指定）")
     * @ApiParams (name="username", type="string", required=false, description="管理员用户名（可选，用于验证）")
     * @ApiParams (name="password", type="string", required=false, description="管理员密码（可选，用于验证）")
     */
    public function bindwechat()
    {
        if (!$this->request->isPost()) {
            return UnifiedResponse::error('请求方法错误', null, 405);
        }

        $openid = $this->request->post('openid', '');
        $adminId = $this->request->post('admin_id/d', 0);
        $username = $this->request->post('username', '');
        $password = $this->request->post('password', '');
        
        if (empty($openid)) {
            return UnifiedResponse::error('OpenID不能为空');
        }

        // 验证OpenID格式（微信OpenID通常是28位字符）
        if (strlen($openid) < 20 || strlen($openid) > 50) {
            return UnifiedResponse::error('OpenID格式不正确');
        }

        // 多种认证方式
        if ($this->auth->isLogin()) {
            // 方式1：已登录用户
            $adminId = $this->auth->id;
        } elseif ($adminId > 0) {
            // 方式2：直接指定管理员ID（用于测试）
            $admin = Db::name('admin')->where('id', $adminId)->find();
            if (!$admin) {
                return UnifiedResponse::error('指定的管理员不存在');
            }
        } elseif (!empty($username) && !empty($password)) {
            // 方式3：用户名密码验证
            $admin = Db::name('admin')->where('username', $username)->find();
            if (!$admin) {
                return UnifiedResponse::error('管理员不存在');
            }
            
            // 验证密码
            $salt = $admin['salt'];
            $hashedPassword = md5(md5($password) . $salt);
            if ($hashedPassword !== $admin['password']) {
                return UnifiedResponse::error('密码错误');
            }
            
            $adminId = $admin['id'];
        } else {
            return UnifiedResponse::error('请提供有效的认证信息：登录token、管理员ID或用户名密码', null, 401);
        }
        
        try {
            // 检查该OpenID是否已被其他管理员绑定
            $existingAdmin = Db::name('admin')
                ->where('openid', $openid)
                ->where('id', '<>', $adminId)
                ->field('id,username,nickname')
                ->find();
            
            if ($existingAdmin) {
                return UnifiedResponse::error('该微信已被其他管理员绑定');
            }

            // 更新当前管理员的OpenID
            $result = Db::name('admin')
                ->where('id', $adminId)
                ->update([
                    'openid' => $openid,
                    'updatetime' => time()
                ]);

            if ($result !== false) {
                // 获取管理员信息
                $admin = Db::name('admin')
                    ->where('id', $adminId)
                    ->field('id,username,nickname,openid')
                    ->find();

                return UnifiedResponse::success('绑定成功', [
                    'admin_id' => $adminId,
                    'username' => $admin['username'],
                    'nickname' => $admin['nickname'],
                    'openid' => $openid
                ]);
            } else {
                return UnifiedResponse::error('绑定失败，请稍后重试');
            }
        } catch (Exception $e) {
            return UnifiedResponse::error('绑定失败：' . $e->getMessage());
        }
    }

    /**
     * 解绑微信
     */
    public function unbindwechat()
    {
        // 检查登录状态
        if (!$this->auth->isLogin()) {
            return json(['code' => 0, 'msg' => '请先登录']);
        }
        
        $admin_id = $this->auth->id;
        $admin = Admin::get($admin_id);
        
        if (!$admin) {
            return json(['code' => 0, 'msg' => '管理员不存在']);
        }
        
        if (!$admin->openid) {
            return json(['code' => 0, 'msg' => '您还未绑定微信']);
        }
        
        // 清空OpenID
        $admin->openid = '';
        $result = $admin->save();
        
        if ($result) {
            return json(['code' => 1, 'msg' => '解绑成功']);
        } else {
            return json(['code' => 0, 'msg' => '解绑失败']);
        }
    }

    /**
     * ✅ 权限兜底：允许"免登录"，但必须是已绑定的 staff/admin 才能核销
     */
    private function hasVerifyPermission($openid, $order)
    {
        // 设备商家归属（订单内通常仅有 device_id，需要查设备以取实体商家ID）
        $deviceMerchantId = 0;
        try {
            if (!empty($order['device_id'])) {
                $dev = Db::name('device')->where('device_id', $order['device_id'])->field('shiti_shangjia_id')->find();
                $deviceMerchantId = intval($dev['shiti_shangjia_id'] ?? 0);
            }
        } catch (\Throwable $e) { /* 忽略 */ }

        // ① 后台已登录（FastAdmin）
        $auth = new Auth();
        if ($auth->isLogin()) {
            // 超级管理员放行
            if (method_exists($auth, 'isSuperAdmin') && $auth->isSuperAdmin()) {
                return true;
            }
            // 登录管理员需同商家归属（管理员ID与设备实体商家ID一致）
            if ($deviceMerchantId > 0) {
                return intval($auth->id) === $deviceMerchantId;
            }
            // 无法判定设备归属时，默认拒绝
            return false;
        }

        // ② openid → staff/admin 绑定（同一 appid 下，使用小程序 appid）
        $appid = config('wechat.miniprogram.appid');

        // staff 绑定表：必须匹配门店/商家归属
        try {
            $staff = Db::name('staff_wechat_binds')->where([
                'appid'  => $appid,
                'openid' => $openid,
            ])->find();
        } catch (\Throwable $e) { $staff = null; }
        if ($staff) {
            $staffStoreId = intval($staff['store_id'] ?? 0);
            if ($deviceMerchantId > 0 && $staffStoreId > 0) {
                return $staffStoreId === $deviceMerchantId;
            }
            // 无 store_id 或无法判定设备归属则拒绝
            return false;
        }

        // admin 绑定表：管理员必须与设备商家ID一致；平台超级管理员可在登录态下放行
        try {
            $adminBind = Db::name('admin_wechat_binds')->where([
                'appid'  => $appid,
                'openid' => $openid,
            ])->find();
        } catch (\Throwable $e) { $adminBind = null; }
        if ($adminBind) {
            $adminId = intval($adminBind['admin_id'] ?? 0);
            if ($deviceMerchantId > 0 && $adminId > 0) {
                return $adminId === $deviceMerchantId;
            }
            return false;
        }

        return false;
    }

    /**
     * 你已有 prize/device 关联就按现有 join 返回；这里只保留占位
     */
    private function buildVerifyDetail($o)
    {
        // 获取奖品和设备信息
        $orderDetail = Db::name('order')
            ->alias('o')
            ->join('prize p', 'o.prize_id = p.id', 'LEFT')
            ->join('device d', 'o.device_id = d.device_id', 'LEFT')
            ->field('o.*, p.prize_name, d.install_location, d.device_code')
            ->where('o.order_id', $o['order_id'])
            ->find();

        return [
            'order_no'         => $orderDetail['order_no'] ?? $orderDetail['order_id'],
            'prize_name'       => $orderDetail['prize_name'] ?? '',
            'device_code'      => $orderDetail['device_code'] ?? '',
            'install_location' => $orderDetail['install_location'] ?? '',
            'verified_at'      => $orderDetail['verification_time'] ? date('Y-m-d H:i:s', $orderDetail['verification_time']) : '',
        ];
    }

    // 可选：按你已有配置返回是否需要PIN
    private function needPin(){ return false; }
    private function checkPin($pin, $openid){ return true; }

    // 工具：表存在性检测（避免没有日志表时报错）
    private function tableExists($name)
    {
        try {
            Db::query("SELECT 1 FROM {$name} LIMIT 1"); return true;
        } catch (\Throwable $e) { return false; }
    }
}