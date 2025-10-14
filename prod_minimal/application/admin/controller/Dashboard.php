<?php

namespace app\admin\controller;

use app\common\controller\Backend;
use think\Db;

class Dashboard extends Backend
{
    // 放行仪表盘的权限校验，所有登录用户可访问
    protected $noNeedRight = ['index'];

    public function index()
    {
        try {
            $uid = $this->auth->id;
            $isSuperAdmin = $this->auth->isSuperAdmin();
            $isAdmin = \app\common\library\PermissionService::isAdmin($uid);
            $isMerchant = \app\common\library\PermissionService::isMerchant($uid);
            $isSupplier = \app\common\library\PermissionService::isSupplier($uid);
            $isProvinceAgent = \app\common\library\PermissionService::hasRole($uid, \app\common\library\PermissionService::ROLE_PROVINCE_AGENT);
            $isCityAgent = \app\common\library\PermissionService::hasRole($uid, \app\common\library\PermissionService::ROLE_CITY_AGENT);
            $isCountyAgent = \app\common\library\PermissionService::hasRole($uid, \app\common\library\PermissionService::ROLE_COUNTY_AGENT);
            $isDeviceBuyer = \app\common\library\PermissionService::hasRole($uid, \app\common\library\PermissionService::ROLE_DEVICE_BUYER);
            $isDeviceDeployer = \app\common\library\PermissionService::hasRole($uid, \app\common\library\PermissionService::ROLE_DEVICE_DEPLOYER);
            // 统一供模板使用的代理标识，避免模板引用未定义变量导致报错
            $isAgent = ($isProvinceAgent || $isCityAgent || $isCountyAgent);

            $start = strtotime(date('Y-m-d 00:00:00'));
            $end = strtotime(date('Y-m-d 23:59:59'));

            $summary = null;
            if ($isSuperAdmin) {
                $summary = [
                    'total_devices' => (int)Db::name('device')->count(),
                    'orders_today' => (int)Db::name('order')->where('createtime', 'between', [$start, $end])->count(),
                    'paid_amount_today' => (float)Db::name('order')->where('pay_status', 'paid')->where('createtime', 'between', [$start, $end])->sum('order_amount'),
                    'enabled_prizes' => (int)Db::name('prize')->where('status', 1)->count(),
                ];
            } else {
                $summary = $this->getUserSummaryData($uid, $start, $end);
            }

            $merchant = null;
            if ($isMerchant) {
                $merchantDeviceCount = (int)Db::name('device')->where('shiti_shangjia_id', $uid)->count();
                $merchantOrdersToday = (int)Db::name('order')
                    ->alias('o')
                    ->join('device d', 'o.device_id = d.device_id', 'LEFT')
                    ->where('d.shiti_shangjia_id', $uid)
                    ->where('o.createtime', 'between', [$start, $end])
                    ->count();
                $merchantPaidAmountToday = (float)Db::name('order')
                    ->alias('o')
                    ->join('device d', 'o.device_id = d.device_id', 'LEFT')
                    ->where('d.shiti_shangjia_id', $uid)
                    ->where('o.pay_status', 'paid')
                    ->where('o.createtime', 'between', [$start, $end])
                    ->sum('o.order_amount');

                $merchant = [
                    'device_count' => $merchantDeviceCount,
                    'orders_today' => $merchantOrdersToday,
                    'paid_amount_today' => $merchantPaidAmountToday,
                ];
            } elseif ($isSuperAdmin) {
                $merchant = [
                    'device_count' => (int)Db::name('device')->where('shiti_shangjia_id', '>', 0)->count(),
                    'orders_today' => (int)Db::name('order')
                        ->alias('o')
                        ->join('device d', 'o.device_id = d.device_id', 'LEFT')
                        ->where('d.shiti_shangjia_id', '>', 0)
                        ->where('o.createtime', 'between', [$start, $end])
                        ->count(),
                    'paid_amount_today' => (float)Db::name('order')
                        ->alias('o')
                        ->join('device d', 'o.device_id = d.device_id', 'LEFT')
                        ->where('d.shiti_shangjia_id', '>', 0)
                        ->where('o.pay_status', 'paid')
                        ->where('o.createtime', 'between', [$start, $end])
                        ->sum('o.order_amount'),
                ];
            }

            $supplier = null;
            if ($isSupplier) {
                $supplierPrizeCount = (int)Db::name('prize')->where('supplier_user_id', $uid)->count();
                $supplierEnabledPrizeCount = (int)Db::name('prize')->where('supplier_user_id', $uid)->where('status', 1)->count();
                $supplierDeviceCount = (int)Db::name('device')
                    ->whereRaw("JSON_SEARCH(jiangpin_gongyingshang_ids, 'one', ?, NULL) IS NOT NULL", [$uid])
                    ->count();

                $supplier = [
                    'prize_count' => $supplierPrizeCount,
                    'enabled_prize_count' => $supplierEnabledPrizeCount,
                    'bound_device_count' => $supplierDeviceCount,
                ];
            } elseif ($isSuperAdmin) {
                $supplier = [
                    'prize_count' => (int)Db::name('prize')->where('supplier_user_id', '>', 0)->count(),
                    'enabled_prize_count' => (int)Db::name('prize')->where('supplier_user_id', '>', 0)->where('status', 1)->count(),
                    'bound_device_count' => (int)Db::name('device')->where('jiangpin_gongyingshang_ids', '<>', '')->count(),
                ];
            }

            $agent = null;
            if ($isProvinceAgent || $isCityAgent || $isCountyAgent) {
                $devicePermissionService = new \app\admin\service\DevicePermissionService();
                $manageableAreas = $devicePermissionService->getUserManageableAreaIds($uid);

                $agentDeviceCount = 0;
                $agentPaidAmountToday = 0.0;
                if (!empty($manageableAreas)) {
                    $agentDeviceCount = (int)Db::name('device')
                        ->where(function($query) use ($manageableAreas) {
                            $query->whereIn('province_code', $manageableAreas)
                                  ->whereOr('city_code', 'in', $manageableAreas)
                                  ->whereOr('district_code', 'in', $manageableAreas);
                        })
                        ->count();

                    $agentPaidAmountToday = (float)Db::name('order')
                        ->alias('o')
                        ->join('device d', 'o.device_id = d.device_id', 'LEFT')
                        ->where('o.pay_status', 'paid')
                        ->where('o.createtime', 'between', [$start, $end])
                        ->where(function($query) use ($manageableAreas) {
                            $query->whereIn('d.province_code', $manageableAreas)
                                  ->whereOr('d.city_code', 'in', $manageableAreas)
                                  ->whereOr('d.district_code', 'in', $manageableAreas);
                        })
                        ->sum('o.order_amount');
                }

                $agent = [
                    'device_count' => $agentDeviceCount,
                    'paid_amount_today' => $agentPaidAmountToday,
                ];
            } elseif ($isSuperAdmin) {
                $agent = [
                    'device_count' => (int)Db::name('device')->count(),
                    'paid_amount_today' => (float)Db::name('order')
                        ->where('pay_status', 'paid')
                        ->where('createtime', 'between', [$start, $end])
                        ->sum('order_amount'),
                ];
            }

            $buyer = null;
            if ($isDeviceBuyer) {
                $buyerDeviceCount = (int)Db::name('device')->where('shebei_goumaizhe_id', $uid)->count();
                $buyer = [ 'device_count' => $buyerDeviceCount ];
            } elseif ($isSuperAdmin) {
                $buyerDeviceCount = (int)Db::name('device')->where('shebei_goumaizhe_id', '>', 0)->count();
                $buyer = [ 'device_count' => $buyerDeviceCount ];
            }

            $deployer = null;
            if ($isDeviceDeployer) {
                $deployerDeviceCount = (int)Db::name('device')->where('shebei_pushezhe_id', $uid)->count();
                $deployer = [ 'device_count' => $deployerDeviceCount ];
            } elseif ($isSuperAdmin) {
                $deployerDeviceCount = (int)Db::name('device')->where('shebei_pushezhe_id', '>', 0)->count();
                $deployer = [ 'device_count' => $deployerDeviceCount ];
            }

            $this->view->assign([
                'summary' => $summary,
                'merchant' => $merchant,
                'supplier' => $supplier,
                'agent' => $agent,
                'buyer' => $buyer,
                'deployer' => $deployer,
                'isSuperAdmin' => $isSuperAdmin,
                'isAdmin' => $isAdmin,
                'isMerchant' => $isMerchant,
                'isSupplier' => $isSupplier,
                'isProvinceAgent' => $isProvinceAgent,
                'isCityAgent' => $isCityAgent,
                'isCountyAgent' => $isCountyAgent,
                'isAgent' => $isAgent,
                'isDeviceBuyer' => $isDeviceBuyer,
                'isDeviceDeployer' => $isDeviceDeployer,
            ]);

            return $this->view->fetch();
        } catch (\Throwable $e) {
            $this->view->assign([
                'summary' => [
                    'total_devices' => 0,
                    'orders_today' => 0,
                    'paid_amount_today' => 0.0,
                    'enabled_prizes' => 0,
                ],
                'merchant' => null,
                'supplier' => null,
                'agent' => null,
                'buyer' => null,
                'deployer' => null,
                'isSuperAdmin' => false,
                'isAdmin' => false,
                'isMerchant' => false,
                'isSupplier' => false,
                'isProvinceAgent' => false,
                'isCityAgent' => false,
                'isCountyAgent' => false,
                'isAgent' => false,
                'isDeviceBuyer' => false,
                'isDeviceDeployer' => false,
            ]);
            return $this->view->fetch();
        }
    }

    // 数据库 JSON 函数兼容检测（MySQL 5.7+/MariaDB 10.2+ 才支持）
    private function supportsJsonFunctions(): bool
    {
        try {
            \think\Db::query("SELECT JSON_EXTRACT('[1,2,3]', '$[0]') AS x");
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * 获取用户个人相关的汇总数据
     * @param int $uid 用户ID
     * @param int $start 开始时间戳
     * @param int $end 结束时间戳
     * @return array
     */
    private function getUserSummaryData($uid, $start, $end)
    {
        $summary = [
            'total_devices' => 0,
            'orders_today' => 0,
            'paid_amount_today' => 0.0,
            'enabled_prizes' => 0,
        ];

        // 商家数据
        if (\app\common\library\PermissionService::isMerchant($uid)) {
            $summary['total_devices'] += (int)Db::name('device')->where('shiti_shangjia_id', $uid)->count();
            $summary['orders_today'] += (int)Db::name('order')
                ->alias('o')
                ->join('device d', 'o.device_id = d.device_id', 'LEFT')
                ->where('d.shiti_shangjia_id', $uid)
                ->where('o.createtime', 'between', [$start, $end])
                ->count();
            $summary['paid_amount_today'] += (float)Db::name('order')
                ->alias('o')
                ->join('device d', 'o.device_id = d.device_id', 'LEFT')
                ->where('d.shiti_shangjia_id', $uid)
                ->where('o.pay_status', 'paid')
                ->where('o.createtime', 'between', [$start, $end])
                ->sum('o.order_amount');
        }

        // 供应商数据
        if (\app\common\library\PermissionService::isSupplier($uid)) {
            $summary['enabled_prizes'] += (int)Db::name('prize')->where('supplier_user_id', $uid)->where('status', 1)->count();
            // 供应商绑定的设备数量（兼容无JSON函数环境）
            $supportsJson = $this->supportsJsonFunctions();
            $supplierDeviceQuery = Db::name('device');
            if ($supportsJson) {
                $supplierDeviceQuery = $supplierDeviceQuery->whereRaw("JSON_SEARCH(COALESCE(jiangpin_gongyingshang_ids, '[]'), 'one', ?, NULL) IS NOT NULL", [$uid]);
            } else {
                $supplierDeviceQuery = $supplierDeviceQuery->where('jiangpin_gongyingshang_ids', 'LIKE', '%\\"'.$uid.'\\"%');
            }
            $summary['total_devices'] += (int)$supplierDeviceQuery->count();
        }

        // 代理数据
        $isProvinceAgent = \app\common\library\PermissionService::hasRole($uid, \app\common\library\PermissionService::ROLE_PROVINCE_AGENT);
        $isCityAgent = \app\common\library\PermissionService::hasRole($uid, \app\common\library\PermissionService::ROLE_CITY_AGENT);
        $isCountyAgent = \app\common\library\PermissionService::hasRole($uid, \app\common\library\PermissionService::ROLE_COUNTY_AGENT);
        
        if ($isProvinceAgent || $isCityAgent || $isCountyAgent) {
            $devicePermissionService = new \app\admin\service\DevicePermissionService();
            $manageableAreas = $devicePermissionService->getUserManageableAreaIds($uid);

            if (!empty($manageableAreas)) {
                $agentDeviceCount = (int)Db::name('device')
                    ->where(function($query) use ($manageableAreas) {
                        $query->whereIn('province_code', $manageableAreas)
                              ->whereOr('city_code', 'in', $manageableAreas)
                              ->whereOr('district_code', 'in', $manageableAreas);
                    })
                    ->count();
                $summary['total_devices'] += $agentDeviceCount;

                $agentPaidAmountToday = (float)Db::name('order')
                    ->alias('o')
                    ->join('device d', 'o.device_id = d.device_id', 'LEFT')
                    ->where('o.pay_status', 'paid')
                    ->where('o.createtime', 'between', [$start, $end])
                    ->where(function($query) use ($manageableAreas) {
                        $query->whereIn('d.province_code', $manageableAreas)
                              ->whereOr('d.city_code', 'in', $manageableAreas)
                              ->whereOr('d.district_code', 'in', $manageableAreas);
                    })
                    ->sum('o.order_amount');
                $summary['paid_amount_today'] += $agentPaidAmountToday;
            }
        }

        // 设备购买者数据
        if (\app\common\library\PermissionService::hasRole($uid, \app\common\library\PermissionService::ROLE_DEVICE_BUYER)) {
            $buyerDeviceCount = (int)Db::name('device')->where('shebei_goumaizhe_id', $uid)->count();
            $summary['total_devices'] += $buyerDeviceCount;
        }

        // 设备铺设者数据
        if (\app\common\library\PermissionService::hasRole($uid, \app\common\library\PermissionService::ROLE_DEVICE_DEPLOYER)) {
            $deployerDeviceCount = (int)Db::name('device')->where('shebei_pushezhe_id', $uid)->count();
            $summary['total_devices'] += $deployerDeviceCount;
        }

        return $summary;
    }
}
