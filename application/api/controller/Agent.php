<?php

namespace app\api\controller;

use app\common\controller\Api;
use app\common\library\UnifiedResponse;
use app\admin\service\UserAgentService;
use app\common\library\PermissionService;
use think\Db;
use think\Exception;

/**
 * 代理相关接口
 */
class Agent extends Api
{
    protected $noNeedLogin = ['setAgent', 'verifyOrder'];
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
                return UnifiedResponse::error('未找到绑定的后台用户', null, 404);
            }

            $userId = (int)$admin['id'];
            $isSupplier = PermissionService::isSupplier($userId);
            $isMerchant = PermissionService::isMerchant($userId);
            $isAdmin = PermissionService::isAdmin($userId);

            return UnifiedResponse::success('获取角色信息成功', [
                'user_id' => $userId,
                'is_supplier' => $isSupplier ? 1 : 0,
                'is_merchant' => $isMerchant ? 1 : 0,
                'is_admin' => $isAdmin ? 1 : 0
            ]);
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
        if (!$this->request->isPost()) {
            return UnifiedResponse::error('请求方法错误', null, 405);
        }

        $verificationCode = $this->request->post('verification_code', '');
        $agentId = $this->request->post('agent_id/d', 0);
        $openid = $this->request->post('openid', '');
        $pin = $this->request->post('pin', '');

        if (empty($verificationCode)) {
            return UnifiedResponse::error('核销码不能为空', null, 400);
        }

        try {
            // 查找订单
            $order = Db::name('order')
                ->alias('o')
                ->join('prize p', 'o.prize_id = p.id', 'LEFT')
                ->join('device d', 'o.device_id = d.device_id', 'LEFT')
                ->field('o.*, p.prize_name, d.install_location')
                ->where('o.verification_code', $verificationCode)
                ->find();

            if (!$order) {
                return UnifiedResponse::error('核销码无效或不存在', null, 404);
            }

            // 检查订单状态
            if ($order['pay_status'] !== 'paid') {
                return UnifiedResponse::error('订单未支付，无法核销', null, 400);
            }

            // 100%中奖模式：移除未中奖检查，所有已支付订单都可以核销
            if (empty($order['prize_id']) || $order['prize_id'] <= 0) {
                \think\Log::warning("代理核销：订单 {$order['order_id']} 缺少奖品信息但允许核销(100%中奖模式)");
            }

            if ($order['verification_status'] == 1) {
                return UnifiedResponse::error('订单已核销，请勿重复核销', null, 400);
            }

            // 权限校验：支持 agent_id 或 openid 映射到管理员->代理
            $currentAdmin = null;
            $currentAdminId = 0;
            if (!empty($openid)) {
                $currentAdmin = Db::name('admin')->where('openid', $openid)->field('id,username,nickname,status')->find();
                if ($currentAdmin) {
                    $currentAdminId = (int)$currentAdmin['id'];
                }
            }

            $hasPermission = false;
            if ($agentId > 0) {
                $agent = Db::name('agent')->where('id', $agentId)->find();
                if (!$agent) {
                    return UnifiedResponse::error('代理不存在', null, 404);
                }
                $hasPermission = true;
            } elseif ($currentAdminId > 0) {
                $bindAgent = Db::name('agent')->where('admin_id', $currentAdminId)->find();
                if ($bindAgent) {
                    $agentId = (int)$bindAgent['id'];
                    $hasPermission = true;
                }
            }

            if (!$hasPermission) {
                return UnifiedResponse::error('无核销权限，请联系管理员开通', null, 403);
            }

            // 店员 PIN 二次确认（如果存在表则强制）
            $needPinCheck = false;
            try {
                $tables = Db::query("SHOW TABLES LIKE 'fa_staff_pin'");
                if (!empty($tables)) { $needPinCheck = true; }
            } catch (\Throwable $e) { $needPinCheck = false; }
            if ($needPinCheck) {
                if (empty($pin)) {
                    return UnifiedResponse::error('请提供店员PIN进行二次确认', null, 403);
                }
                $pinRow = Db::name('staff_pin')->where(['admin_id' => $currentAdminId, 'pin' => $pin, 'status' => 'normal'])->find();
                if (!$pinRow) {
                    return UnifiedResponse::error('PIN不正确或未授权', null, 403);
                }
            }

            // 执行核销
            $updateResult = Db::name('order')
                ->where('id', $order['id'])
                ->update([
                    'verification_status' => 1,
                    'verification_time' => time(),
                    'updatetime' => time()
                ]);

            if ($updateResult) {
                // 记录核销日志（代理/管理员维度）
                $this->logVerification($order, $agentId, $currentAdminId, $currentAdmin['username'] ?? 'system');

                return UnifiedResponse::success('核销成功', [
                    'order_id' => $order['order_id'],
                    'verification_code' => $order['verification_code'],
                    'prize_name' => $order['prize_name'],
                    'install_location' => $order['install_location'],
                    'verification_time' => time(),
                    'verification_time_text' => date('Y-m-d H:i:s')
                ]);
            } else {
                return UnifiedResponse::error('核销失败，请重试');
            }

        } catch (Exception $e) {
            return UnifiedResponse::error('核销失败: ' . $e->getMessage());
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
}